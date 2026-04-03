<?php
// events.php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
require_once '../includes/event_status_helper.php';
requireAdminLogin();

// Run automatic status updates at the beginning of the script
$auto_update_result = ensureEventStatusesAreCurrent($pdo);

$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$message = isset($_SESSION['message']) ? $_SESSION['message'] : '';
$error = isset($_SESSION['error']) ? $_SESSION['error'] : '';
unset($_SESSION['message'], $_SESSION['error']);
$show_conflict_error_modal = false;
$conflict_error_message = '';

// List filters (GET)
$filter_search = isset($_GET['search']) ? trim(sanitize_input($_GET['search'])) : '';
$filter_status = isset($_GET['status']) ? trim(sanitize_input($_GET['status'])) : '';
$show_deleted = isset($_GET['show_deleted']) && $_GET['show_deleted'] == '1';

$allowed_status_filters = ['scheduled', 'ongoing', 'completed', 'cancelled'];
if ($filter_status !== '' && !in_array($filter_status, $allowed_status_filters, true)) {
    $filter_status = '';
}

// Include QR code library
require_once '../includes/phpqrcode/qrlib.php';

// Function to generate QR code for check-in or check-out
function generateEventQRCode($event_id, $qr_type = 'in', $regenerate = false) {
    global $pdo;
    
    try {
        // Get event details
        $stmt = $pdo->prepare("SELECT * FROM events WHERE id = ?");
        $stmt->execute([$event_id]);
        $event = $stmt->fetch();
        
        if (!$event) {
            throw new Exception("Event not found");
        }
        
        // Create QR expiration based on event schedule.
        $start_timestamp = strtotime($event['event_date'] . ' ' . $event['start_time']);
        $end_timestamp = strtotime($event['event_date'] . ' ' . $event['end_time']);
        if ($end_timestamp <= $start_timestamp) {
            $end_timestamp = strtotime('+1 day', $end_timestamp);
        }
        
        // Check-in QR expires when the event ends; check-out stays valid for a grace window.
        $check_in_expires_at = date('Y-m-d H:i:s', $end_timestamp);
        $check_out_expires_at = date('Y-m-d H:i:s', strtotime('+7 days', $end_timestamp));
        $expires_at = ($qr_type === 'in') ? $check_in_expires_at : $check_out_expires_at;

        $unique_hash = md5($event_id . $event['event_name'] . time() . uniqid() . $qr_type);
        
        // Include early check-in and late threshold settings in QR data
        $qr_data = json_encode([
            'event_id' => $event_id,
            'event_name' => $event['event_name'],
            'date' => $event['event_date'],
            'time' => $event['start_time'],
            'qr_type' => $qr_type,
            'hash' => $unique_hash,
            'expires' => $expires_at,
            'late_threshold' => $event['late_threshold'] ?? 30,
            'early_checkin_minutes' => $event['early_checkin_minutes'] ?? 60
        ]);
        
        // Create directories if they don't exist
        $qr_dir = '../assets/qrcodes/events/';
        if (!file_exists($qr_dir)) {
            mkdir($qr_dir, 0777, true);
        }
        
        // Generate QR code filename
        $filename = 'event_' . $event_id . '_' . $qr_type . '_' . time() . '.png';
        $filepath = $qr_dir . $filename;
        
        // Generate QR code with error correction level M (15% error correction)
        QRcode::png($qr_data, $filepath, QR_ECLEVEL_M, 10, 2);
        
        // Update event with QR code data based on type
        if ($qr_type === 'in') {
            $stmt = $pdo->prepare("UPDATE events SET 
                qr_in_data = ?, 
                qr_in_path = ?,
                updated_at = NOW()
                WHERE id = ?");
        } else {
            $stmt = $pdo->prepare("UPDATE events SET 
                qr_out_data = ?, 
                qr_out_path = ?,
                updated_at = NOW()
                WHERE id = ?");
        }
        
        $stmt->execute([$qr_data, $filename, $event_id]);
        
        // Log QR code generation
        if ($regenerate) {
            // Deactivate old QR codes of this type
            $stmt = $pdo->prepare("UPDATE event_qr_logs SET is_active = FALSE 
                                   WHERE event_id = ? AND qr_type = ?");
            $stmt->execute([$event_id, $qr_type]);
        }
        
        // Create new QR log entry
        $stmt = $pdo->prepare("INSERT INTO event_qr_logs 
            (event_id, qr_type, qr_code_data, qr_code_path, generated_by, expires_at) 
            VALUES (?, ?, ?, ?, ?, ?)");
        
        $stmt->execute([
            $event_id,
            $qr_type,
            $qr_data,
            $filename,
            $_SESSION['admin_id'],
            $expires_at
        ]);
        
        return [
            'success' => true,
            'filepath' => $filepath,
            'filename' => $filename,
            'qr_type' => $qr_type
        ];
        
    } catch (Exception $e) {
        error_log("QR Generation Error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

function findScheduleConflict(PDO $pdo, $event_date, $start_time, $end_time, $exclude_event_id = null) {
    $new_start_timestamp = strtotime($event_date . ' ' . $start_time);
    $new_end_timestamp = strtotime($event_date . ' ' . $end_time);

    if ($new_start_timestamp === false || $new_end_timestamp === false) {
        return false;
    }

    // Overnight event support (end time next day).
    if ($new_end_timestamp <= $new_start_timestamp) {
        $new_end_timestamp = strtotime('+1 day', $new_end_timestamp);
    }

    $new_start_datetime = date('Y-m-d H:i:s', $new_start_timestamp);
    $new_end_datetime = date('Y-m-d H:i:s', $new_end_timestamp);

    $sql = "
        SELECT id, event_name, event_date, start_time, end_time
        FROM events
        WHERE deleted_at IS NULL
          AND status != 'cancelled'
          AND event_date BETWEEN DATE_SUB(?, INTERVAL 1 DAY) AND DATE_ADD(?, INTERVAL 1 DAY)
          AND TIMESTAMP(event_date, start_time) <= ?
          AND (
                CASE
                    WHEN end_time >= start_time THEN TIMESTAMP(event_date, end_time)
                    ELSE DATE_ADD(TIMESTAMP(event_date, end_time), INTERVAL 1 DAY)
                END
              ) >= ?
    ";

    $params = [$event_date, $event_date, $new_end_datetime, $new_start_datetime];

    if ($exclude_event_id !== null) {
        $sql .= " AND id != ?";
        $params[] = $exclude_event_id;
    }

    $sql .= " ORDER BY event_date ASC, start_time ASC LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch();
}

function buildScheduleConflictMessage($conflict_event) {
    $start_timestamp = strtotime($conflict_event['event_date'] . ' ' . $conflict_event['start_time']);
    $end_timestamp = strtotime($conflict_event['event_date'] . ' ' . $conflict_event['end_time']);

    if ($end_timestamp <= $start_timestamp) {
        $end_timestamp = strtotime('+1 day', $end_timestamp);
    }

    $start_text = date('F j, Y g:i A', $start_timestamp);
    $end_text = date('F j, Y g:i A', $end_timestamp);

    return "Schedule conflict detected. \"" . $conflict_event['event_name'] . "\" is already scheduled from {$start_text} to {$end_text}.";
}

function hasUnavailableEventDate(PDO $pdo, $event_date, $exclude_event_id = null) {
    $sql = "
        SELECT COUNT(*)
        FROM events
        WHERE event_date = ?
          AND deleted_at IS NULL
          AND status IN ('scheduled', 'ongoing', 'completed')
    ";

    $params = [$event_date];

    if ($exclude_event_id !== null) {
        $sql .= " AND id != ?";
        $params[] = $exclude_event_id;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn() > 0;
}

function getUnavailableEventDates(PDO $pdo, $exclude_event_id = null) {
    $sql = "
        SELECT DISTINCT event_date
        FROM events
        WHERE event_date >= CURDATE()
          AND deleted_at IS NULL
          AND status IN ('scheduled', 'ongoing', 'completed')
    ";

    $params = [];

    if ($exclude_event_id !== null) {
        $sql .= " AND id != ?";
        $params[] = $exclude_event_id;
    }

    $sql .= " ORDER BY event_date ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
}

function getFirstAvailableEventDate(array $unavailable_dates, $start_date = null) {
    $blocked_dates = array_fill_keys($unavailable_dates, true);
    $current_date = new DateTime($start_date ?: date('Y-m-d'));

    for ($i = 0; $i < 730; $i++) {
        $candidate = $current_date->format('Y-m-d');
        if (!isset($blocked_dates[$candidate])) {
            return $candidate;
        }
        $current_date->modify('+1 day');
    }

    return '';
}

function validateEventTimeRange($start_time, $end_time) {
    $start_timestamp = strtotime('1970-01-01 ' . $start_time);
    $end_timestamp = strtotime('1970-01-01 ' . $end_time);

    if ($start_timestamp === false || $end_timestamp === false) {
        return "Please select valid start and end times.";
    }

    if ($end_timestamp <= $start_timestamp) {
        return "End time must be later than start time.";
    }

    return null;
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_event'])) {
        // Add new event
        $event_name = sanitize_input($_POST['event_name']);
        $description = sanitize_input($_POST['description']);
        $event_date = sanitize_input($_POST['event_date']);
        $start_time = sanitize_input($_POST['start_time']);
        $end_time = sanitize_input($_POST['end_time']);
        $location = sanitize_input($_POST['location']);
        $check_out_enabled = 1;
        $late_threshold = isset($_POST['late_threshold']) ? (int)$_POST['late_threshold'] : 30;
        $early_checkin_minutes = isset($_POST['early_checkin_minutes']) ? (int)$_POST['early_checkin_minutes'] : 60;

        // Validate thresholds
        if ($late_threshold < 0 || $late_threshold > 60) {
            $late_threshold = 30;
        }
        if ($early_checkin_minutes < 0 || $early_checkin_minutes > 60) {
            $early_checkin_minutes = 60;
        }

        $time_validation_error = validateEventTimeRange($start_time, $end_time);
        if ($location === '') {
            $error = "Location is required.";
        } elseif ($time_validation_error !== null) {
            $error = $time_validation_error;
        } else {
            // Block events with overlapping date/time schedule.
            $conflict_event = findScheduleConflict($pdo, $event_date, $start_time, $end_time);
            if ($conflict_event) {
                $error = buildScheduleConflictMessage($conflict_event);
                $show_conflict_error_modal = true;
                $conflict_error_message = $error;
            } else {
            
                // Set initial status using the same automatic rules used by auto-update.
                $status = getAutomaticEventStatus($event_date, $start_time, $end_time);
                
                try {
                    $stmt = $pdo->prepare("INSERT INTO events 
                        (event_name, description, event_date, start_time, end_time, location, 
                         check_out_enabled, status, created_by, late_threshold, early_checkin_minutes) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    
                    if ($stmt->execute([
                        $event_name, $description, $event_date, $start_time, $end_time, 
                        $location, $check_out_enabled, $status, $_SESSION['admin_id'],
                        $late_threshold, $early_checkin_minutes
                    ])) {
                        $event_id = $pdo->lastInsertId();
                        
                        // Generate check-in QR code
                        $result_in = generateEventQRCode($event_id, 'in');
                        
                        // Always generate check-out QR code for new events
                        $result_out = generateEventQRCode($event_id, 'out');
                        
                        $message = "Event created successfully! ";
                        if ($result_in['success']) {
                            $message .= "Check-in QR generated. ";
                        }
                        if ($result_out['success']) {
                            $message .= "Check-out QR generated.";
                        } elseif (!$result_out['success']) {
                            $message .= "Check-out QR generation failed: " . $result_out['error'];
                        }
                        
                        $_SESSION['message'] = $message;
                        header('Location: events.php');
                        exit();
                    }
                } catch (PDOException $e) {
                    $error = "Failed to create event: " . $e->getMessage();
                }
            }
        }
        
    } elseif (isset($_POST['edit_event'])) {
        // Edit event
        $id = $_POST['id'];
        $event_name = sanitize_input($_POST['event_name']);
        $description = sanitize_input($_POST['description']);
        $event_date = sanitize_input($_POST['event_date']);
        $start_time = sanitize_input($_POST['start_time']);
        $end_time = sanitize_input($_POST['end_time']);
        $location = sanitize_input($_POST['location']);
        $current_status = sanitize_input($_POST['current_status'] ?? '');
        $check_out_enabled = isset($_POST['check_out_enabled']) ? 1 : 0;
        $late_threshold = isset($_POST['late_threshold']) ? (int)$_POST['late_threshold'] : 30;
        $early_checkin_minutes = isset($_POST['early_checkin_minutes']) ? (int)$_POST['early_checkin_minutes'] : 60;

        // Validate thresholds
        if ($late_threshold < 0 || $late_threshold > 60) {
            $late_threshold = 30;
        }
        if ($early_checkin_minutes < 0 || $early_checkin_minutes > 60) {
            $early_checkin_minutes = 60;
        }

        $time_validation_error = validateEventTimeRange($start_time, $end_time);
        if ($location === '') {
            $error = "Location is required.";
        } elseif ($time_validation_error !== null) {
            $error = $time_validation_error;
        } else {
            // Block updates that overlap another event's date/time schedule.
            $conflict_event = findScheduleConflict($pdo, $event_date, $start_time, $end_time, $id);
            if ($conflict_event) {
                $error = buildScheduleConflictMessage($conflict_event);
                $show_conflict_error_modal = true;
                $conflict_error_message = $error;
            } else {
                // Preserve cancelled events; otherwise keep status automatic based on schedule.
                $status = ($current_status === 'cancelled')
                    ? 'cancelled'
                    : getAutomaticEventStatus($event_date, $start_time, $end_time);
                
                try {
                    $stmt = $pdo->prepare("UPDATE events SET 
                        event_name = ?, description = ?, event_date = ?, start_time = ?, 
                        end_time = ?, location = ?, status = ?, check_out_enabled = ?, 
                        late_threshold = ?, early_checkin_minutes = ?, updated_at = NOW() 
                        WHERE id = ? AND deleted_at IS NULL");
                    
                    if ($stmt->execute([
                        $event_name, $description, $event_date, $start_time, 
                        $end_time, $location, $status, $check_out_enabled,
                        $late_threshold, $early_checkin_minutes, $id
                    ])) {
                        $_SESSION['message'] = "Event updated successfully!";
                        header('Location: events.php');
                        exit();
                    } else {
                        $error = "Failed to update event.";
                    }
                } catch (PDOException $e) {
                    $error = "Error: " . $e->getMessage();
                }
            }
        }
        
    } elseif (isset($_POST['bulk_soft_delete'])) {
        // Bulk soft delete - move multiple events to Archives
        $ids = isset($_POST['bulk_ids']) ? explode(',', $_POST['bulk_ids']) : [];
        $ids = array_filter(array_map('intval', $ids));

        if (empty($ids)) {
            $_SESSION['error'] = "No events were selected for bulk delete.";
            header('Location: events.php');
            exit();
        }

        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $params = array_merge([$_SESSION['admin_id']], $ids);
            $stmt = $pdo->prepare("UPDATE events SET deleted_at = NOW(), deleted_by = ? WHERE id IN ($placeholders) AND deleted_at IS NULL");
            if ($stmt->execute($params)) {
                $_SESSION['message'] = "Selected events moved to Archives successfully!";
            } else {
                $_SESSION['error'] = "Failed to move selected events to Archives.";
            }
        } catch (PDOException $e) {
            $_SESSION['error'] = "Error: " . $e->getMessage();
        }

        header('Location: events.php');
        exit();

    } elseif (isset($_POST['bulk_permanent_delete'])) {
        // Bulk permanent delete
        $ids = isset($_POST['bulk_ids']) ? explode(',', $_POST['bulk_ids']) : [];
        $ids = array_filter(array_map('intval', $ids));

        if (empty($ids)) {
            $_SESSION['error'] = "No events were selected for permanent deletion.";
            header('Location: events.php?show_deleted=1');
            exit();
        }

        try {
            // Retrieve QR paths for selected events
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("SELECT qr_in_path, qr_out_path FROM events WHERE id IN ($placeholders)");
            $stmt->execute($ids);
            $events = $stmt->fetchAll();

            foreach ($events as $event) {
                if (!empty($event['qr_in_path'])) {
                    $qr_file = '../assets/qrcodes/events/' . $event['qr_in_path'];
                    if (file_exists($qr_file)) unlink($qr_file);
                }
                if (!empty($event['qr_out_path'])) {
                    $qr_file = '../assets/qrcodes/events/' . $event['qr_out_path'];
                    if (file_exists($qr_file)) unlink($qr_file);
                }
            }

            // Delete from database
            $stmt = $pdo->prepare("DELETE FROM events WHERE id IN ($placeholders)");
            if ($stmt->execute($ids)) {
                $_SESSION['message'] = "Selected events permanently deleted!";
            } else {
                $_SESSION['error'] = "Failed to permanently delete selected events.";
            }
        } catch (PDOException $e) {
            $_SESSION['error'] = "Error: " . $e->getMessage();
        }

        header('Location: events.php?show_deleted=1');
        exit();

    } elseif (isset($_POST['bulk_restore'])) {
        // Bulk restore from Archives
        $ids = isset($_POST['bulk_ids']) ? explode(',', $_POST['bulk_ids']) : [];
        $ids = array_filter(array_map('intval', $ids));

        if (empty($ids)) {
            $_SESSION['error'] = "No events were selected for restore.";
            header('Location: events.php?show_deleted=1');
            exit();
        }

        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("UPDATE events SET deleted_at = NULL, deleted_by = NULL, updated_at = NOW() WHERE id IN ($placeholders)");
            if ($stmt->execute($ids)) {
                $_SESSION['message'] = "Selected events restored successfully!";
            } else {
                $_SESSION['error'] = "Failed to restore selected events.";
            }
        } catch (PDOException $e) {
            $_SESSION['error'] = "Error: " . $e->getMessage();
        }

        header('Location: events.php?show_deleted=1');
        exit();

    } elseif (isset($_POST['restore_event'])) {
        // Restore from Archives
        $id = $_POST['id'];
        
        try {
            $stmt = $pdo->prepare("UPDATE events SET 
                deleted_at = NULL, 
                deleted_by = NULL,
                updated_at = NOW()
                WHERE id = ?");
            
            if ($stmt->execute([$id])) {
                $_SESSION['message'] = "Event restored successfully!";
            } else {
                $_SESSION['error'] = "Failed to restore event.";
            }
        } catch (PDOException $e) {
            $_SESSION['error'] = "Error: " . $e->getMessage();
        }
        
        header('Location: events.php' . ($show_deleted ? '?show_deleted=1' : ''));
        exit();
        
    } elseif (isset($_POST['generate_qr_in'])) {
        // Regenerate check-in QR code
        $event_id = $_POST['event_id'];
        $result = generateEventQRCode($event_id, 'in', true);
        
        if ($result['success']) {
            $_SESSION['message'] = "Check-in QR code regenerated successfully!";
        } else {
            $_SESSION['error'] = "Failed to regenerate check-in QR: " . $result['error'];
        }
        
        header('Location: events.php?action=edit&id=' . $event_id);
        exit();
        
    } elseif (isset($_POST['generate_qr_out'])) {
        // Regenerate check-out QR code
        $event_id = $_POST['event_id'];
        $result = generateEventQRCode($event_id, 'out', true);
        
        if ($result['success']) {
            $_SESSION['message'] = "Check-out QR code regenerated successfully!";
        } else {
            $_SESSION['error'] = "Failed to regenerate check-out QR: " . $result['error'];
        }
        
        header('Location: events.php?action=edit&id=' . $event_id);
        exit();
        
    } elseif (isset($_POST['cancel_event'])) {
        // Cancel event
        $id = $_POST['id'];
        
        try {
            $stmt = $pdo->prepare("UPDATE events SET status = 'cancelled', updated_at = NOW() WHERE id = ? AND deleted_at IS NULL");
            if ($stmt->execute([$id])) {
                $_SESSION['message'] = "Event cancelled successfully!";
            } else {
                $_SESSION['error'] = "Failed to cancel event.";
            }
        } catch (PDOException $e) {
            $_SESSION['error'] = "Error: " . $e->getMessage();
        }
        
        header('Location: events.php');
        exit();
    }
    
    elseif (isset($_POST['auto_update_all'])) {
        // Manual trigger for auto-update
        $result = updateEventStatusesAdvanced($pdo);
        if ($result['success']) {
            $_SESSION['message'] = "Auto-update completed! " . 
                                 ($result['ongoing'] ?? 0) . " events set to ongoing, " . 
                                 ($result['completed'] ?? 0) . " events set to completed, " .
                                 ($result['scheduled'] ?? 0) . " events set to scheduled.";
        } else {
            $_SESSION['error'] = "Failed to auto-update event statuses: " . $result['error'];
        }
        header('Location: events.php');
        exit();
    }
}

// Get event data for edit
$event = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM events WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$_GET['id']]);
    $event = $stmt->fetch();
    if (!$event) {
        $action = 'list';
        $error = "Event not found or has been moved to Archives.";
    }
}

// Get event for QR view
if ($action === 'view_qr' && isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM events WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$_GET['id']]);
    $qr_event = $stmt->fetch();
    
    if (!$qr_event) {
        header('Location: events.php');
        exit();
    }
}

$unavailable_event_dates = [];
$default_form_event_date = '';

if ($action === 'add') {
    $default_form_event_date = date('Y-m-d');
} elseif ($action === 'edit' && $event) {
    $default_form_event_date = $event['event_date'];
}

// Collect time blocks for all non-cancelled, non-deleted events to prevent overlaps on the same date.
$event_time_blocks_by_date = [];
try {
    $time_stmt = $pdo->prepare("
        SELECT id, event_name, event_date, start_time, end_time
        FROM events
        WHERE deleted_at IS NULL
          AND status != 'cancelled'
    ");
    $time_stmt->execute();
    while ($row = $time_stmt->fetch(PDO::FETCH_ASSOC)) {
        $date = $row['event_date'];
        $start = substr($row['start_time'], 0, 5);
        $end = substr($row['end_time'], 0, 5);
        $is_overnight = $end <= $start;

        $event_time_blocks_by_date[$date][] = [
            'id' => (int)$row['id'],
            'name' => $row['event_name'],
            'start' => $start,
            'end' => $is_overnight ? '24:00' : $end
        ];

        if ($is_overnight) {
            $next_date = date('Y-m-d', strtotime($date . ' +1 day'));
            $event_time_blocks_by_date[$next_date][] = [
                'id' => (int)$row['id'],
                'name' => $row['event_name'],
                'start' => '00:00',
                'end' => $end
            ];
        }
    }
} catch (PDOException $e) {
    $event_time_blocks_by_date = [];
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Management | ROTC System</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        .glass-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        
        .table-row-hover:hover {
            background-color: rgba(59, 130, 246, 0.05);
        }

        .events-table-wrap {
            overflow-x: auto;
            border-top: 1px solid #e5e7eb;
            padding-bottom: 0.25rem;
        }

        .events-table {
            width: 100%;
            min-width: 1140px;
            border-collapse: separate;
            border-spacing: 0;
            table-layout: fixed;
        }

        .events-table.events-table-archives {
            min-width: 960px;
        }

        .events-table thead th {
            background: #f8fafc;
            color: #6b7280;
            font-size: 0.875rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            padding: 0.9rem 1rem;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: middle;
            line-height: 1.25;
        }

        .events-table tbody td {
            padding: 1rem;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: middle;
            font-size: 1rem;
            line-height: 1.35;
        }

        .events-table tbody .event-name-text,
        .events-table tbody .event-location-text,
        .events-table tbody .table-stack .text-sm {
            font-size: 1rem;
        }

        .events-table tbody .table-stack.text-xs,
        .events-table tbody .table-stack .text-xs {
            font-size: 0.9375rem;
        }

        .events-table tbody tr:last-child td {
            border-bottom: none;
        }

        .events-table .col-checkbox {
            width: 3.5rem;
            text-align: center;
            vertical-align: middle;
        }

        .events-table .col-details {
            width: 18rem;
        }

        .events-table .col-datetime {
            width: 12.5rem;
        }

        .events-table .col-location {
            width: 12rem;
        }

        .events-table .col-status {
            width: 10rem;
        }

        .events-table th.col-status,
        .events-table td.col-status {
            text-align: center;
            vertical-align: middle;
        }

        .events-table td.col-status .table-stack {
            align-items: center;
            justify-content: center;
        }

        .events-table .col-settings {
            width: 9rem;
        }

        .events-table .col-qr {
            width: 9.5rem;
        }

        .events-table .col-actions {
            width: 9.5rem;
        }

        .events-table.events-table-archives .col-checkbox {
            width: 6%;
        }

        .events-table.events-table-archives .col-details {
            width: 26%;
        }

        .events-table.events-table-archives .col-datetime {
            width: 19%;
        }

        .events-table.events-table-archives .col-location {
            width: 19%;
        }

        .events-table.events-table-archives .col-status {
            width: 14%;
        }

        .events-table.events-table-archives .col-settings {
            width: 16%;
        }

        .events-table-checkbox {
            width: 1.15rem;
            height: 1.15rem;
            display: block;
            margin: 0 auto;
            cursor: pointer;
        }

        .event-details-cell {
            min-width: 0;
        }

        .event-name-text {
            line-height: 1.35;
            word-break: break-word;
        }

        .event-details-content {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            min-width: 0;
        }

        .event-details-body {
            min-width: 0;
            flex: 1;
        }

        .event-location-text {
            line-height: 1.35;
            word-break: break-word;
        }

        .table-stack {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .table-stack-inline {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }

        .table-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem;
        }

        .event-status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 7rem;
            padding: 0.38rem 0.72rem;
            border-radius: 0.6rem;
            border: 1px solid transparent;
            font-size: 0.875rem;
            font-weight: 700;
            line-height: 1;
            text-transform: capitalize;
        }

        .event-status-badge.status-scheduled {
            background: #dbeafe;
            border-color: #bfdbfe;
            color: #1d4ed8;
        }

        .event-status-badge.status-ongoing {
            background: #fef3c7;
            border-color: #fde68a;
            color: #b45309;
        }

        .event-status-badge.status-completed {
            background: #dcfce7;
            border-color: #bbf7d0;
            color: #15803d;
        }

        .event-status-badge.status-cancelled {
            background: #fee2e2;
            border-color: #fecaca;
            color: #b91c1c;
        }

        .event-status-badge.status-archived {
            background: #f3e8ff;
            border-color: #e9d5ff;
            color: #7e22ce;
        }

        .event-status-badge.status-default {
            background: #f3f4f6;
            border-color: #e5e7eb;
            color: #374151;
        }

        /* ── QR View Page ── */
        .qr-page-wrapper {
            background: linear-gradient(135deg, #f0f4ff 0%, #faf5ff 50%, #f0fdf4 100%);
            border-radius: 20px;
            padding: 2rem;
        }

        .qr-page-header {
            text-align: center;
            margin-bottom: 2rem;
        }

        .qr-page-header .event-label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            color: white;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            padding: 5px 14px;
            border-radius: 999px;
            margin-bottom: 0.75rem;
        }

        .qr-page-header h3 {
            font-size: 1.6rem;
            font-weight: 800;
            color: #1e1b4b;
            margin-bottom: 0.3rem;
            letter-spacing: -0.02em;
        }

        .qr-page-header p {
            color: #6b7280;
            font-size: 0.9rem;
        }

        /* Print action bar */
        .qr-print-bar {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 2rem;
            padding: 1rem 1.25rem;
            background: rgba(255,255,255,0.7);
            border: 1px solid rgba(99,102,241,0.15);
            border-radius: 14px;
            backdrop-filter: blur(6px);
        }

        .qr-print-btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 14px 28px;
            border-radius: 12px;
            font-size: 15px;
            font-weight: 600;
            transition: all 0.2s;
            text-decoration: none;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
        }

        .qr-print-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.12);
        }

        .qr-print-btn.both  { background: linear-gradient(135deg, #4f46e5, #7c3aed); color: white; }
        .qr-print-btn.in    { background: linear-gradient(135deg, #059669, #10b981); color: white; }
        .qr-print-btn.out   { background: linear-gradient(135deg, #dc2626, #ef4444); color: white; }

        /* QR Card panels */
        .qr-cards-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.25rem;
        }

        @media (max-width: 640px) {
            .qr-cards-grid { grid-template-columns: 1fr; }
        }

        .qr-card {
            background: white;
            border-radius: 18px;
            padding: 1.75rem 1.5rem 1.5rem;
            box-shadow: 0 2px 16px rgba(0,0,0,0.07);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 1rem;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .qr-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 28px rgba(0,0,0,0.1);
        }

        .qr-card.checkin  { border-top: 4px solid #6366f1; }
        .qr-card.checkout { border-top: 4px solid #ef4444; }

        .qr-card-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 14px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }

        .qr-card-badge.in  { background: #ede9fe; color: #4338ca; }
        .qr-card-badge.out { background: #fee2e2; color: #b91c1c; }

        .qr-image-frame {
            position: relative;
            background: #f8fafc;
            border: 2px solid #e5e7eb;
            border-radius: 14px;
            padding: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .qr-image-frame img {
            width: 176px;
            height: 176px;
            display: block;
        }

        .qr-corner {
            position: absolute;
            width: 12px;
            height: 12px;
            border-color: #6366f1;
            border-style: solid;
        }
        .qr-card.checkout .qr-corner { border-color: #ef4444; }
        .qr-corner.tl { top: 6px; left: 6px;  border-width: 2px 0 0 2px; }
        .qr-corner.tr { top: 6px; right: 6px; border-width: 2px 2px 0 0; }
        .qr-corner.bl { bottom: 6px; left: 6px;  border-width: 0 0 2px 2px; }
        .qr-corner.br { bottom: 6px; right: 6px; border-width: 0 2px 2px 0; }

        .qr-meta-table {
            width: 100%;
            font-size: 13px;
            border-collapse: collapse;
        }

        .qr-meta-table td {
            padding: 5px 0;
            vertical-align: top;
            line-height: 1.4;
        }

        .qr-meta-table td:first-child {
            color: #9ca3af;
            font-weight: 600;
            white-space: nowrap;
            padding-right: 10px;
            width: 44%;
        }

        .qr-meta-table td:last-child {
            color: #374151;
            font-weight: 500;
        }

        .qr-meta-divider {
            width: 100%;
            border: none;
            border-top: 1px dashed #e5e7eb;
            margin: 4px 0;
        }

        .qr-download-btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            justify-content: center;
            padding: 14px 0;
            border-radius: 12px;
            font-size: 15px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s;
            margin-top: auto;
        }

        .qr-download-btn.in  { background: #ede9fe; color: #4338ca; }
        .qr-download-btn.in:hover  { background: #6366f1; color: white; }
        .qr-download-btn.out { background: #fee2e2; color: #b91c1c; }
        .qr-download-btn.out:hover { background: #ef4444; color: white; }

        .qr-empty-state {
            grid-column: 1 / -1;
            text-align: center;
            padding: 3rem 1rem;
            color: #9ca3af;
        }

        .qr-empty-state i {
            font-size: 2.5rem;
            margin-bottom: 0.75rem;
            opacity: 0.4;
        }

        /* Keep legacy .qr-preview and badge classes for inline table usage */
        .qr-preview {
            border: 2px dashed #d1d5db;
            padding: 20px;
            border-radius: 12px;
            background: white;
            display: inline-block;
        }

        .qr-in-badge {
            background: #ede9fe;
            color: #4338ca;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .qr-out-badge {
            background: #fee2e2;
            color: #991b1b;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .animate-fade-in {
            animation: fadeIn 0.3s ease-out;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .input-field {
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            padding: 10px 14px;
            width: 100%;
            transition: all 0.2s;
        }
        
        .input-field:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        
        .select-field {
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            padding: 10px 14px;
            width: 100%;
            background: white;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%236b7280'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
        }

        .filter-action-button {
            min-height: 46px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .event-calendar {
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            background: #ffffff;
            padding: 1rem;
        }

        .event-calendar-popup {
            position: absolute;
            top: calc(100% + 0.75rem);
            left: 50%;
            transform: translateX(-50%);
            width: min(100%, 24rem);
            z-index: 40;
        }

        .event-calendar-nav {
            width: 2.25rem;
            height: 2.25rem;
            border-radius: 9999px;
            border: 1px solid #d1d5db;
            background: #ffffff;
            color: #374151;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .event-calendar-nav:hover:not(:disabled) {
            background: #eff6ff;
            border-color: #93c5fd;
            color: #1d4ed8;
        }

        .event-calendar-nav:disabled {
            opacity: 0.4;
            cursor: not-allowed;
        }

        .event-calendar-day {
            aspect-ratio: 1 / 1;
            border-radius: 10px;
            border: 1px solid transparent;
            font-size: 0.875rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .event-calendar-day.available {
            background: #dcfce7;
            color: #166534;
            cursor: pointer;
        }

        .event-calendar-day.available:hover {
            background: #bbf7d0;
            border-color: #4ade80;
        }

        .event-calendar-day.unavailable {
            background: #e5e7eb;
            color: #9ca3af;
            cursor: not-allowed;
        }

        .event-calendar-day.selected {
            background: #16a34a;
            color: #ffffff;
            border-color: #15803d;
            box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.2);
        }

        .event-calendar-day.empty {
            visibility: hidden;
        }

        .event-calendar-legend {
            width: 0.9rem;
            height: 0.9rem;
            border-radius: 9999px;
            display: inline-block;
        }

        .event-calendar-legend.available {
            background: #22c55e;
        }

        .event-calendar-legend.unavailable {
            background: #9ca3af;
        }
        
        .modal-overlay {
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
        }
        
        .tab-button {
            padding: 10px 20px;
            font-weight: 500;
            border-radius: 8px 8px 0 0;
            transition: all 0.2s;
        }
        
        .tab-button.active {
            background: white;
            color: #2563eb;
            border-bottom: 2px solid #2563eb;
        }
        
        .auto-update-badge {
            background: #818cf8;
            color: white;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .auto-update-badge i {
            font-size: 8px;
        }

        .status-switch-tab {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 10px 14px;
            background: #ffffff;
            color: #4b5563;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.2s ease;
            white-space: nowrap;
            width: 100%;
            height: 100%;
        }

        .status-switch-tab:hover {
            border-color: #cbd5e1;
            background: #f8fafc;
            color: #1f2937;
        }

        .status-switch-tab.active {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            border-color: #1d4ed8;
            color: #ffffff;
            box-shadow: 0 6px 14px rgba(37, 99, 235, 0.2);
        }

        .status-count-chip {
            border-radius: 999px;
            padding: 2px 8px;
            font-size: 11px;
            font-weight: 700;
            background: #f1f5f9;
            color: #1f2937;
            line-height: 1.4;
        }

        .status-switch-tab.active .status-count-chip {
            background: rgba(255, 255, 255, 0.2);
            color: #ffffff;
        }
        
        .completed-highlight {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }
        
        .draft-row {
            background-color: #f9fafb;
            opacity: 0.8;
        }
        
        .draft-row:hover {
            opacity: 1;
        }

        .threshold-info {
            background: #f0f9ff;
            border-left: 5px solid #3b82f6;
            padding: 16px 18px;
            border-radius: 12px;
            font-size: 15px;
            line-height: 1.65;
        }

        .threshold-info p {
            font-size: 1rem;
            font-weight: 700;
            color: #1e40af;
        }

        .threshold-info ul {
            margin-top: 0.5rem;
            font-size: 0.95rem;
            color: #1d4ed8;
            line-height: 1.7;
        }

        .threshold-info li + li {
            margin-top: 0.35rem;
        }

        .threshold-info i {
            color: #3b82f6;
            font-size: 1.15rem;
            margin-top: 0.125rem;
        }

        .event-helper-note {
            margin-top: 0.5rem;
            font-size: 0.95rem;
            line-height: 1.6;
            color: #475569;
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
        }

        .event-helper-note i {
            font-size: 0.95rem;
            margin-top: 0.18rem;
            color: #2563eb;
            flex-shrink: 0;
        }

        .event-create-btn {
            background: #2563eb; /* match Apply button */
            color: #ffffff;
        }

        .event-create-btn:hover {
            background: #1d4ed8;
        }

        .time-picker-trigger {
            width: 100%;
            min-height: 84px;
            padding: 0.9rem 1rem;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            text-align: left;
            transition: all 0.2s ease;
        }

        .time-picker-trigger:hover {
            border-color: #cbd5e1;
            box-shadow: 0 10px 20px rgba(15, 23, 42, 0.08);
        }

        .time-picker-trigger:focus {
            outline: none;
            border-color: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1);
        }

        .time-picker-trigger.input-field-error {
            border-color: #ef4444;
            background: #fef2f2;
        }

        .time-picker-trigger-meta {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .time-picker-trigger-label {
            font-size: 0.72rem;
            font-weight: 600;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #64748b;
        }

        .time-picker-trigger-value {
            font-size: 1.15rem;
            font-weight: 700;
            color: #19222f;
        }

        .time-picker-trigger-icon {
            width: 2.75rem;
            height: 2.75rem;
            border-radius: 9999px;
            background: #19222f;
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 10px 18px rgba(25, 34, 47, 0.18);
        }

        .time-picker-dialog {
            width: min(100%, 430px);
            background: #ffffff;
            border-radius: 26px;
            box-shadow: 0 28px 60px rgba(15, 23, 42, 0.25);
            overflow: hidden;
        }

        .time-picker-dialog-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
            padding: 1.5rem 1.5rem 0.75rem;
        }

        .time-picker-dialog-title {
            font-size: 1.4rem;
            font-weight: 700;
            color: #19222f;
            margin: 0;
        }

        .time-picker-dialog-subtitle {
            font-size: 0.85rem;
            color: #64748b;
            margin: 0.2rem 0 0;
        }

        .time-picker-close {
            width: 2.5rem;
            height: 2.5rem;
            border: none;
            border-radius: 9999px;
            background: #f1f5f9;
            color: #334155;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .time-picker-close:hover {
            background: #e2e8f0;
        }

        .time-picker-dialog-body {
            padding: 0 1.5rem 1.5rem;
        }

        .time-picker-digital {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            margin-bottom: 1rem;
        }

        .time-picker-segment {
            border: none;
            background: transparent;
            font-size: 2.5rem;
            font-weight: 700;
            color: #94a3b8;
            line-height: 1;
            padding: 0;
            cursor: pointer;
            transition: color 0.2s ease;
        }

        .time-picker-segment.active {
            color: #19222f;
        }

        .time-picker-separator {
            font-size: 2.2rem;
            font-weight: 700;
            color: #94a3b8;
        }

        .time-picker-ampm {
            display: inline-flex;
            gap: 0.5rem;
            margin-bottom: 1rem;
            padding: 0.35rem;
            border-radius: 9999px;
            background: #f1f5f9;
        }

        .time-picker-ampm button {
            min-width: 72px;
            border: none;
            border-radius: 9999px;
            padding: 0.55rem 0.9rem;
            background: transparent;
            color: #475569;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .time-picker-ampm button.active {
            background: #19222f;
            color: #ffffff;
            box-shadow: 0 10px 18px rgba(25, 34, 47, 0.18);
        }

        .time-picker-mode-hint {
            text-align: center;
            font-size: 0.85rem;
            color: #64748b;
            margin-bottom: 1rem;
        }

        .clock-face {
            position: relative;
            width: 260px;
            height: 260px;
            margin: 0 auto 1.25rem;
            border-radius: 9999px;
            background: radial-gradient(circle at center, #ffffff 0%, #f8fafc 64%, #e2e8f0 100%);
            border: 10px solid #eef2f7;
            box-shadow: inset 0 8px 18px rgba(148, 163, 184, 0.22), 0 20px 40px rgba(15, 23, 42, 0.12);
        }

        .clock-options {
            position: absolute;
            inset: 0;
        }

        .clock-option {
            position: absolute;
            width: 44px;
            height: 44px;
            border: none;
            border-radius: 9999px;
            background: transparent;
            color: #334155;
            font-size: 0.95rem;
            font-weight: 700;
            transform: translate(-50%, -50%);
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .clock-option:hover {
            background: rgba(25, 34, 47, 0.08);
        }

        .clock-option.active {
            background: #19222f;
            color: #ffffff;
            box-shadow: 0 10px 18px rgba(25, 34, 47, 0.2);
        }

        .clock-hand {
            position: absolute;
            left: calc(50% - 1.5px);
            top: calc(50% - 84px);
            width: 3px;
            height: 84px;
            border-radius: 9999px;
            background: linear-gradient(180deg, #19222f 0%, #4b5563 100%);
            transform-origin: center bottom;
            transition: transform 0.2s ease;
            z-index: 1;
        }

        .clock-center {
            position: absolute;
            left: 50%;
            top: 50%;
            width: 14px;
            height: 14px;
            border-radius: 9999px;
            background: #19222f;
            transform: translate(-50%, -50%);
            box-shadow: 0 0 0 6px rgba(25, 34, 47, 0.12);
            z-index: 2;
        }

        .time-picker-minute-input-group {
            display: flex;
            flex-direction: column;
            gap: 0.4rem;
            margin-bottom: 1.25rem;
        }

        .time-picker-minute-input-group label {
            font-size: 0.82rem;
            font-weight: 600;
            color: #475569;
        }

        .time-picker-actions {
            display: flex;
            justify-content: flex-end;
            gap: 0.75rem;
        }

        .time-picker-action-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            padding: 0.75rem 1.25rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.95rem;
            transition: all 0.2s ease;
        }

        .time-picker-action-button.secondary {
            background: transparent;
            border: 2px solid #e5e7eb;
            color: #475569;
        }

        .time-picker-action-button.secondary:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
        }

        .time-picker-action-button.primary {
            background: #19222f;
            color: #ffffff;
            box-shadow: 0 10px 18px rgba(25, 34, 47, 0.18);
        }

        .time-picker-action-button.primary:hover {
            background: #121924;
        }

        @media (max-width: 640px) {
            .time-picker-dialog {
                width: min(100%, 360px);
            }

            .clock-face {
                width: 220px;
                height: 220px;
            }

            .clock-hand {
                top: calc(50% - 70px);
                height: 70px;
            }
        }
    
        /* ==== Redesigned Events Table (layout + spacing, keeps existing hooks intact) ==== */
        .events-table-wrap {
            position: relative;
            overflow-x: auto;
            padding: 0.75rem;
            background: #f8fafc;
            border-top: 0;
        }

        .events-table {
            border-collapse: separate;
            border-spacing: 0 0.65rem;
            min-width: 1100px;
        }

        .events-table.events-table-archives {
            min-width: 900px;
        }

        .events-table thead th {
            position: sticky;
            top: 0;
            z-index: 5;
            padding: 0.75rem 1rem;
            border-bottom: 0;
            background: #f8fafc;
            box-shadow: 0 1px 0 #e5e7eb;
        }

        .events-table thead th:first-child {
            border-top-left-radius: 0.85rem;
            border-bottom-left-radius: 0.85rem;
        }

        .events-table thead th:last-child {
            border-top-right-radius: 0.85rem;
            border-bottom-right-radius: 0.85rem;
        }

        .events-table tbody td {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-left-width: 0;
            border-right-width: 0;
            padding: 0.95rem 1rem;
            font-size: 0.95rem;
            line-height: 1.35;
        }

        .events-table tbody tr td:first-child {
            border-left-width: 1px;
            border-top-left-radius: 0.85rem;
            border-bottom-left-radius: 0.85rem;
        }

        .events-table tbody tr td:last-child {
            border-right-width: 1px;
            border-top-right-radius: 0.85rem;
            border-bottom-right-radius: 0.85rem;
        }

        .table-row-hover:hover td {
            background-color: rgba(59, 130, 246, 0.04);
        }

        .events-table tbody tr.bg-green-50 td {
            background: #f0fdf4;
            border-color: #bbf7d0;
        }

        .events-table tbody tr.bg-green-50:hover td {
            background: #dcfce7;
        }

        .draft-row { background: transparent; opacity: 1; }

        .draft-row td {
            background: #f9fafb;
            opacity: 0.92;
        }

        .draft-row:hover td {
            opacity: 1;
            background: #f3f4f6;
        }

        .events-table .col-checkbox { width: 3.25rem; }
        .events-table .col-details { width: 22rem; }
        .events-table .col-datetime { width: 14rem; }
        .events-table .col-location { width: 14rem; }
        .events-table .col-status { width: 10rem; }
        .events-table .col-settings { width: 11rem; }
        .events-table .col-qr { width: 10rem; }
        .events-table .col-actions { width: 10rem; }

        .events-table-checkbox {
            width: 1.1rem;
            height: 1.1rem;
        }

        .table-actions {
            gap: 0.5rem;
        }

        @media (max-width: 1024px) {
            .events-table { min-width: 980px; }
            .events-table.events-table-archives { min-width: 860px; }
        }

    </style>
</head>
<body class="bg-gray-50">
    <?php include 'dashboard_header.php'; ?>
    
    <div class="main-content ml-72 min-h-screen">
        <!-- Header -->
        <header class="bg-white shadow-sm border-b border-gray-200 px-8 py-6 mb-6">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Event Management</h2>
                    <p class="text-gray-600">Create and manage ROTC events with IN/OUT QR codes</p>
                </div>
                <div class="flex gap-3">
                    <?php if ($action === 'list'): ?>
                        <a href="?action=add" class="event-create-btn px-6 py-3 rounded-lg font-medium flex items-center gap-2 transition-colors">
                            <i class="fas fa-calendar-plus"></i>
                            <span>Create New Event</span>
                        </a>
                    <?php else: ?>
                        <a href="events.php" class="event-create-btn px-6 py-3 rounded-lg font-medium flex items-center gap-2 transition-colors">
                            <i class="fas fa-arrow-left"></i>
                            <span>Back to Events</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
    
            
            <!-- Auto-Update Result Message -->
            <?php if ($action === 'list' && isset($auto_update_result) && $auto_update_result['success'] && (($auto_update_result['ongoing'] + $auto_update_result['completed'] + ($auto_update_result['scheduled'] ?? 0)) > 0)): ?>
                <div class="mt-3 bg-green-50 border border-green-200 rounded-lg p-2 text-xs text-green-700 flex items-center gap-2">
                    <i class="fas fa-check-circle"></i>
                    <span>
                        <?php echo $auto_update_result['ongoing']; ?> to ONGOING,
                        <?php echo $auto_update_result['completed']; ?> to COMPLETED,
                        <?php echo ($auto_update_result['scheduled'] ?? 0); ?> to SCHEDULED
                    </span>
                </div>
            <?php endif; ?>
        </header>
        
        <main class="px-8 pb-8">
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="mb-6 animate-fade-in">
                    <div class="bg-green-50 border border-green-200 rounded-xl p-4 flex items-center gap-3">
                        <div class="w-8 h-8 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0">
                            <i class="fas fa-check-circle text-green-600"></i>
                        </div>
                        <div class="flex-1">
                            <p class="text-green-800 font-medium"><?php echo htmlspecialchars($message); ?></p>
                        </div>
                        <button onclick="this.parentElement.remove()" class="text-green-500 hover:text-green-700">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="mb-6 animate-fade-in">
                    <div class="bg-red-50 border border-red-200 rounded-xl p-4 flex items-center gap-3">
                        <div class="w-8 h-8 rounded-full bg-red-100 flex items-center justify-center flex-shrink-0">
                            <i class="fas fa-exclamation-circle text-red-600"></i>
                        </div>
                        <div class="flex-1">
                            <p class="text-red-800 font-medium"><?php echo htmlspecialchars($error); ?></p>
                        </div>
                        <button onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-700">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Add/Edit Form -->
            <?php if ($action === 'add' || $action === 'edit'): ?>
                <div class="glass-card rounded-xl p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-6 flex items-center gap-2">
                        <i class="fas fa-<?php echo $action === 'add' ? 'plus-circle' : 'edit'; ?> text-blue-600"></i>
                        <?php echo $action === 'add' ? 'Create New Event' : 'Edit Event'; ?>
                    </h3>
                    
                    <form method="POST" action="" class="space-y-6">
                        <?php if ($action === 'edit'): ?>
                            <input type="hidden" name="id" value="<?php echo $event['id']; ?>">
                            <input type="hidden" name="edit_event" value="1">
                        <?php else: ?>
                            <input type="hidden" name="add_event" value="1">
                        <?php endif; ?>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Event Name -->
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    Event Name <span class="text-red-500">*</span>
                                </label>
                                <input type="text" name="event_name" required
                                       value="<?php echo $action === 'edit' ? htmlspecialchars($event['event_name']) : ''; ?>"
                                       class="input-field"
                                       placeholder="Enter event name">
                            </div>
                            
                            <!-- Date and Time -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    Event Date <span class="text-red-500">*</span>
                                </label>
                                <div class="space-y-3 relative">
                                    <input type="hidden" name="event_date" id="eventDateHidden" value="<?php echo htmlspecialchars($default_form_event_date); ?>">
                                    <button
                                        type="button"
                                        id="toggleEventCalendarButton"
                                        aria-controls="eventCalendarPanel"
                                        aria-expanded="false"
                                        class="input-field bg-white flex items-center justify-between w-full text-left cursor-pointer"
                                    >
                                        <span class="min-w-0 flex-1">
                                            <span id="eventDateDisplay" class="<?php echo $default_form_event_date !== '' ? 'text-gray-900' : 'text-gray-400'; ?>">
                                                <?php echo $default_form_event_date !== '' ? date('F j, Y', strtotime($default_form_event_date)) : 'No available date'; ?>
                                            </span>
                                        </span>
                                        <span class="ml-4 inline-flex items-center gap-3 text-gray-400">
                                            <i class="fas fa-calendar-alt"></i>
                                            <i id="toggleEventCalendarIcon" class="fas fa-chevron-down text-xs transition-transform"></i>
                                        </span>
                                    </button>
                                    <div id="eventCalendarPanel" class="event-calendar-popup space-y-3 hidden">
                                        <div class="event-calendar shadow-xl">
                                            <div class="flex items-center justify-between mb-4">
                                                <button type="button" id="eventCalendarPrev" class="event-calendar-nav">
                                                    <i class="fas fa-chevron-left"></i>
                                                </button>
                                                <div id="eventCalendarMonthLabel" class="text-sm font-semibold text-gray-800"></div>
                                                <button type="button" id="eventCalendarNext" class="event-calendar-nav">
                                                    <i class="fas fa-chevron-right"></i>
                                                </button>
                                            </div>
                                            <div class="grid grid-cols-7 gap-2 text-[11px] font-semibold uppercase tracking-wide text-gray-500 text-center mb-2">
                                                <span>Sun</span>
                                                <span>Mon</span>
                                                <span>Tue</span>
                                                <span>Wed</span>
                                                <span>Thu</span>
                                                <span>Fri</span>
                                                <span>Sat</span>
                                            </div>
                                            <div id="eventDateCalendar" class="grid grid-cols-7 gap-2"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-2 gap-4">
                                <?php
                                    $eventStartTimeValue = $action === 'edit' ? substr($event['start_time'], 0, 5) : '08:00';
                                    $eventEndTimeValue = $action === 'edit' ? substr($event['end_time'], 0, 5) : '17:00';
                                ?>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Start Time <span class="text-red-500">*</span>
                                    </label>
                                    <input type="hidden"
                                           name="start_time"
                                           id="eventStartTime"
                                           value="<?php echo htmlspecialchars($eventStartTimeValue); ?>">
                                    <button type="button"
                                            id="eventStartTimeDisplay"
                                            class="time-picker-trigger"
                                            onclick="openEventTimePicker('eventStartTime', 'eventStartTimeDisplay', 'Start Time')">
                                        <span class="time-picker-trigger-meta">
                                            <span class="time-picker-trigger-label">Start Time</span>
                                            <span class="time-picker-trigger-value"><?php echo date('g:i A', strtotime($eventStartTimeValue)); ?></span>
                                        </span>
                                        <span class="time-picker-trigger-icon">
                                            <i class="fas fa-clock"></i>
                                        </span>
                                    </button>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        End Time <span class="text-red-500">*</span>
                                    </label>
                                    <input type="hidden"
                                           name="end_time"
                                           id="eventEndTime"
                                           value="<?php echo htmlspecialchars($eventEndTimeValue); ?>">
                                    <button type="button"
                                            id="eventEndTimeDisplay"
                                            class="time-picker-trigger"
                                            onclick="openEventTimePicker('eventEndTime', 'eventEndTimeDisplay', 'End Time')">
                                        <span class="time-picker-trigger-meta">
                                            <span class="time-picker-trigger-label">End Time</span>
                                            <span class="time-picker-trigger-value"><?php echo date('g:i A', strtotime($eventEndTimeValue)); ?></span>
                                        </span>
                                        <span class="time-picker-trigger-icon">
                                            <i class="fas fa-clock"></i>
                                        </span>
                                    </button>
                                    <p class="event-helper-note">
                                        <i class="fas fa-info-circle"></i>
                                        Event will be auto-marked as COMPLETED when this time is reached
                                    </p>
                                </div>
                                <div class="col-span-2">
                                    <p id="eventTimeValidationMessage" class="hidden text-sm text-red-600 font-medium"></p>
                                </div>
                            </div>
                            
                            <!-- New: Late Threshold and Early Check-in Settings -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Late Threshold (minutes) <span class="text-red-500">*</span>
                                    </label>
                                    <input type="number" name="late_threshold" required
                                           value="<?php echo $action === 'edit' ? ($event['late_threshold'] ?? 30) : 30; ?>"
                                           min="0" max="60" step="5"
                                           class="input-field"
                                           title="Minutes after start time to be considered late (0-60)">
                                    <p class="event-helper-note">
                                        <i class="fas fa-clock"></i>
                                        Cadets checking in after this time will be marked as LATE
                                    </p>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Early Check-in (minutes) <span class="text-red-500">*</span>
                                    </label>
                                    <input type="number" name="early_checkin_minutes" required
                                           value="<?php echo $action === 'edit' ? ($event['early_checkin_minutes'] ?? 60) : 60; ?>"
                                           min="0" max="60" step="5"
                                           class="input-field"
                                           title="Minutes before event start allowed for check-in (0-60)">
                                    <p class="event-helper-note">
                                        <i class="fas fa-hourglass-start"></i>
                                        Cadets can check in up to this many minutes before the event starts
                                    </p>
                                </div>
                            </div>
                            
                            <!-- Location -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    Location <span class="text-red-500">*</span>
                                </label>
                                <input type="text" name="location" required
                                       value="<?php echo $action === 'edit' ? htmlspecialchars($event['location']) : ''; ?>"
                                       class="input-field"
                                       placeholder="Enter event location">
                            </div>
                            
                            <?php if ($action === 'edit'): ?>
                            <!-- Check-out enabled -->
                            <div class="flex items-center">
                                <input type="checkbox" name="check_out_enabled" id="check_out_enabled" 
                                       class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500"
                                       <?php echo $event['check_out_enabled'] ? 'checked' : ''; ?>>
                                <label for="check_out_enabled" class="ml-2 text-sm text-gray-700">
                                    Enable check-out QR code
                                </label>
                            </div>
                            <?php endif; ?>

                            <!-- Status (for edit only) -->
                            <?php if ($action === 'edit'): ?>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Status
                                    </label>
                                    <input type="hidden" name="current_status" value="<?php echo htmlspecialchars($event['status']); ?>">
                                    <input type="text"
                                           value="<?php echo htmlspecialchars(ucfirst($event['status'])); ?>"
                                           class="input-field bg-gray-100 text-gray-600 cursor-not-allowed"
                                           readonly>
                                    <p class="text-xs text-gray-500 mt-1">
                                        <i class="fas fa-info-circle"></i>
                                        Status is not editable here.
                                    </p>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Description -->
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    Description (Optional)
                                </label>
                                <textarea name="description" rows="4"
                                          class="input-field"
                                          placeholder="Enter event description"><?php echo $action === 'edit' ? htmlspecialchars($event['description']) : ''; ?></textarea>
                            </div>
                            
                            <!-- Threshold Information Summary (for display) -->
                            <div class="md:col-span-2 threshold-info">
                                <div class="flex items-start gap-3">
                                    <i class="fas fa-info-circle mt-1"></i>
                                    <div>
                                        <p class="font-medium text-blue-800">Attendance Rules Summary:</p>
                                        <ul class="text-xs text-blue-700 mt-1 list-disc list-inside">
                                            <li>Early check-in allowed: <strong><?php echo $action === 'edit' ? ($event['early_checkin_minutes'] ?? 60) : 60; ?> minutes</strong> before start time</li>
                                            <li>Late threshold: <strong><?php echo $action === 'edit' ? ($event['late_threshold'] ?? 30) : 30; ?> minutes</strong> after start time</li>
                                            <li>Check-in after start time + <?php echo $action === 'edit' ? ($event['late_threshold'] ?? 30) : 30; ?> minutes = LATE</li>
                                            <li>No check-in after event end time</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Form Actions -->
                        <div class="flex justify-end gap-4 pt-6 border-t border-gray-200">
                            <a href="events.php" class="px-6 py-3 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors font-medium">
                                Cancel
                            </a>
                            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-lg font-medium flex items-center gap-2 transition-colors">
                                <i class="fas fa-<?php echo $action === 'add' ? 'save' : 'sync-alt'; ?>"></i>
                                <?php echo $action === 'add' ? 'Create Event' : 'Update Event'; ?>
                            </button>
                        </div>
                    </form>
                    
                    <!-- QR Code Section (for edit only) -->
                    <?php if ($action === 'edit' && ($event['qr_in_path'] || $event['qr_out_path'])): ?>
                        <div class="mt-8 pt-8 border-t border-gray-200">
                            <h4 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                                <i class="fas fa-qrcode text-green-600"></i>
                                Event QR Codes
                            </h4>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Check-in QR Code -->
                                <div class="border rounded-xl p-4">
                                    <div class="flex items-center justify-between mb-3">
                                        <h5 class="font-medium text-gray-800 flex items-center gap-2">
                                            <span class="qr-in-badge">
                                                <i class="fas fa-sign-in-alt"></i> CHECK-IN QR
                                            </span>
                                        </h5>
                                        <?php if (!$event['qr_in_path']): ?>
                                            <form method="POST" action="">
                                                <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                                <input type="hidden" name="generate_qr_in" value="1">
                                                <button type="submit" class="text-xs px-3 py-1 bg-blue-600 text-white rounded-lg">
                                                    Generate
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if ($event['qr_in_path']): ?>
                                        <div class="flex flex-col items-center">
                                            <div class="qr-preview mb-3">
                                                <img src="../assets/qrcodes/events/<?php echo htmlspecialchars($event['qr_in_path']); ?>" 
                                                     alt="Check-in QR Code" 
                                                     class="w-32 h-32 mx-auto">
                                            </div>
                                            
                                            <div class="flex gap-2 mt-2">
                                                <a href="../assets/qrcodes/events/<?php echo htmlspecialchars($event['qr_in_path']); ?>" 
                                                   download="event_<?php echo $event['id']; ?>_checkin.png"
                                                   class="bg-green-600 hover:bg-green-700 text-white px-3 py-1 rounded-lg text-sm flex items-center gap-1">
                                                    <i class="fas fa-download"></i>
                                                    Download
                                                </a>
                                                
                                                <form method="POST" action="" class="inline" 
                                                      onsubmit="return confirm('Generate new check-in QR? Old QR will be deactivated.')">
                                                    <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                                    <input type="hidden" name="generate_qr_in" value="1">
                                                    <button type="submit" class="bg-yellow-600 hover:bg-yellow-700 text-white px-3 py-1 rounded-lg text-sm flex items-center gap-1">
                                                        <i class="fas fa-sync"></i>
                                                        Regenerate
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-sm text-gray-500 text-center py-4">No check-in QR generated yet</p>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Check-out QR Code -->
                                <div class="border rounded-xl p-4">
                                    <div class="flex items-center justify-between mb-3">
                                        <h5 class="font-medium text-gray-800 flex items-center gap-2">
                                            <span class="qr-out-badge">
                                                <i class="fas fa-sign-out-alt"></i> CHECK-OUT QR
                                            </span>
                                        </h5>
                                        <?php if ($event['check_out_enabled'] && !$event['qr_out_path']): ?>
                                            <form method="POST" action="">
                                                <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                                <input type="hidden" name="generate_qr_out" value="1">
                                                <button type="submit" class="text-xs px-3 py-1 bg-blue-600 text-white rounded-lg">
                                                    Generate
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if ($event['qr_out_path']): ?>
                                        <div class="flex flex-col items-center">
                                            <div class="qr-preview mb-3">
                                                <img src="../assets/qrcodes/events/<?php echo htmlspecialchars($event['qr_out_path']); ?>" 
                                                     alt="Check-out QR Code" 
                                                     class="w-32 h-32 mx-auto">
                                            </div>
                                            
                                            <div class="flex gap-2 mt-2">
                                                <a href="../assets/qrcodes/events/<?php echo htmlspecialchars($event['qr_out_path']); ?>" 
                                                   download="event_<?php echo $event['id']; ?>_checkout.png"
                                                   class="bg-green-600 hover:bg-green-700 text-white px-3 py-1 rounded-lg text-sm flex items-center gap-1">
                                                    <i class="fas fa-download"></i>
                                                    Download
                                                </a>
                                                
                                                <form method="POST" action="" class="inline" 
                                                      onsubmit="return confirm('Generate new check-out QR? Old QR will be deactivated.')">
                                                    <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                                    <input type="hidden" name="generate_qr_out" value="1">
                                                    <button type="submit" class="bg-yellow-600 hover:bg-yellow-700 text-white px-3 py-1 rounded-lg text-sm flex items-center gap-1">
                                                        <i class="fas fa-sync"></i>
                                                        Regenerate
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    <?php elseif ($event['check_out_enabled']): ?>
                                        <p class="text-sm text-gray-500 text-center py-4">No check-out QR generated yet</p>
                                    <?php else: ?>
                                        <p class="text-sm text-gray-400 text-center py-4">Check-out not enabled for this event</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="mt-4 text-sm text-gray-500 bg-gray-50 p-3 rounded-lg">
                                <i class="fas fa-info-circle text-blue-500 mr-2"></i>
                                <span class="font-medium">QR Code Information:</span> 
                                Check-in QR for attendance entry, Check-out QR for attendance exit. 
                                Check-in QR expires at event end time; check-out QR remains valid after event completion.
                            </div>
                            
                            <!-- Display threshold info in QR section -->
                            <div class="mt-4 text-sm bg-blue-50 p-3 rounded-lg border border-blue-200">
                                <div class="flex items-start gap-2">
                                    <i class="fas fa-cog text-blue-500 mt-1"></i>
                                    <div>
                                        <span class="font-medium text-blue-700">Event Settings:</span><br>
                                        <span class="text-blue-600">Late Threshold: <?php echo $event['late_threshold'] ?? 30; ?> minutes</span><br>
                                        <span class="text-blue-600">Early Check-in: <?php echo $event['early_checkin_minutes'] ?? 60; ?> minutes before start</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
    
            <?php elseif ($action === 'view_qr' && isset($qr_event)): ?>
                <div class="glass-card rounded-xl p-6">
                    <div class="qr-page-wrapper">

                        <!-- Header -->
                        <div class="qr-page-header">
                            <div class="event-label">
                                <i class="fas fa-qrcode"></i> Attendance QR Codes
                            </div>
                            <h3><?php echo htmlspecialchars($qr_event['event_name']); ?></h3>
                            <p>Scan or print the QR codes below to record attendance</p>
                        </div>

                        <!-- Print / Action Bar -->
                        <div class="qr-print-bar no-print">
                            <a href="print_qr.php?id=<?php echo $qr_event['id']; ?>&type=both"
                               target="_blank"
                               class="qr-print-btn both">
                                <i class="fas fa-print"></i> Print Both
                            </a>
                            <?php if ($qr_event['qr_in_path']): ?>
                            <a href="print_qr.php?id=<?php echo $qr_event['id']; ?>&type=in"
                               target="_blank"
                               class="qr-print-btn in">
                                <i class="fas fa-print"></i> Print Check-in
                            </a>
                            <?php endif; ?>
                            <?php if ($qr_event['qr_out_path']): ?>
                            <a href="print_qr.php?id=<?php echo $qr_event['id']; ?>&type=out"
                               target="_blank"
                               class="qr-print-btn out">
                                <i class="fas fa-print"></i> Print Check-out
                            </a>
                            <?php endif; ?>
                        </div>

                        <!-- QR Cards -->
                        <div class="qr-cards-grid">

                            <!-- Check-in QR Card -->
                            <?php if ($qr_event['qr_in_path']): ?>
                            <div class="qr-card checkin">
                                <span class="qr-card-badge in">
                                    <i class="fas fa-sign-in-alt"></i> Check-in QR
                                </span>

                                <div class="qr-image-frame">
                                    <span class="qr-corner tl"></span>
                                    <span class="qr-corner tr"></span>
                                    <span class="qr-corner bl"></span>
                                    <span class="qr-corner br"></span>
                                    <img src="../assets/qrcodes/events/<?php echo htmlspecialchars($qr_event['qr_in_path']); ?>"
                                         alt="Check-in QR Code">
                                </div>

                                <table class="qr-meta-table">
                                    <tr>
                                        <td>Event</td>
                                        <td><?php echo htmlspecialchars($qr_event['event_name']); ?></td>
                                    </tr>
                                    <tr>
                                        <td>Date</td>
                                        <td><?php echo date('F j, Y', strtotime($qr_event['event_date'])); ?></td>
                                    </tr>
                                    <tr>
                                        <td>Start Time</td>
                                        <td><?php echo date('g:i A', strtotime($qr_event['start_time'])); ?></td>
                                    </tr>
                                    <tr><td colspan="2"><hr class="qr-meta-divider"></td></tr>
                                    <tr>
                                        <td>Early Check-in</td>
                                        <td><?php echo $qr_event['early_checkin_minutes'] ?? 60; ?> min before start</td>
                                    </tr>
                                    <tr>
                                        <td>Late Threshold</td>
                                        <td><?php echo $qr_event['late_threshold'] ?? 30; ?> min after start</td>
                                    </tr>
                                </table>

                                <a href="../assets/qrcodes/events/<?php echo htmlspecialchars($qr_event['qr_in_path']); ?>"
                                   download="event_<?php echo $qr_event['id']; ?>_checkin.png"
                                   class="qr-download-btn in">
                                    <i class="fas fa-download"></i> Download QR
                                </a>
                            </div>
                            <?php endif; ?>

                            <!-- Check-out QR Card -->
                            <?php if ($qr_event['qr_out_path']): ?>
                            <div class="qr-card checkout">
                                <span class="qr-card-badge out">
                                    <i class="fas fa-sign-out-alt"></i> Check-out QR
                                </span>

                                <div class="qr-image-frame">
                                    <span class="qr-corner tl"></span>
                                    <span class="qr-corner tr"></span>
                                    <span class="qr-corner bl"></span>
                                    <span class="qr-corner br"></span>
                                    <img src="../assets/qrcodes/events/<?php echo htmlspecialchars($qr_event['qr_out_path']); ?>"
                                         alt="Check-out QR Code">
                                </div>

                                <table class="qr-meta-table">
                                    <tr>
                                        <td>Event</td>
                                        <td><?php echo htmlspecialchars($qr_event['event_name']); ?></td>
                                    </tr>
                                    <tr>
                                        <td>Date</td>
                                        <td><?php echo date('F j, Y', strtotime($qr_event['event_date'])); ?></td>
                                    </tr>
                                    <tr>
                                        <td>End Time</td>
                                        <td><?php echo date('g:i A', strtotime($qr_event['end_time'])); ?></td>
                                    </tr>
                                </table>

                                <a href="../assets/qrcodes/events/<?php echo htmlspecialchars($qr_event['qr_out_path']); ?>"
                                   download="event_<?php echo $qr_event['id']; ?>_checkout.png"
                                   class="qr-download-btn out">
                                    <i class="fas fa-download"></i> Download QR
                                </a>
                            </div>
                            <?php endif; ?>

                            <!-- Empty state -->
                            <?php if (!$qr_event['qr_in_path'] && !$qr_event['qr_out_path']): ?>
                            <div class="qr-empty-state">
                                <div><i class="fas fa-qrcode"></i></div>
                                <p>No QR codes have been generated for this event yet.</p>
                            </div>
                            <?php endif; ?>

                        </div><!-- /qr-cards-grid -->
                    </div><!-- /qr-page-wrapper -->
                </div>
            
            <!-- Events List -->
            <?php else: ?>
                <?php
                try {
                    $tab_counts = $pdo->query("
                        SELECT
                            COALESCE(SUM(CASE WHEN deleted_at IS NULL THEN 1 ELSE 0 END), 0) AS total,
                            COALESCE(SUM(CASE WHEN deleted_at IS NULL AND status = 'scheduled' THEN 1 ELSE 0 END), 0) AS scheduled,
                            COALESCE(SUM(CASE WHEN deleted_at IS NULL AND status = 'ongoing' THEN 1 ELSE 0 END), 0) AS ongoing,
                            COALESCE(SUM(CASE WHEN deleted_at IS NULL AND status = 'completed' THEN 1 ELSE 0 END), 0) AS completed,
                            COALESCE(SUM(CASE WHEN deleted_at IS NULL AND status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled,
                            COALESCE(SUM(CASE WHEN deleted_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS Archives
                        FROM events
                    ")->fetch();
                } catch (PDOException $e) {
                    $tab_counts = [
                        'total' => 0,
                        'scheduled' => 0,
                        'ongoing' => 0,
                        'completed' => 0,
                        'cancelled' => 0,
                        'Archives' => 0
                    ];
                }

                $status_tabs = [
                    ['label' => 'All', 'value' => '', 'icon' => 'layer-group', 'count' => (int)$tab_counts['total']],
                    ['label' => 'Scheduled', 'value' => 'scheduled', 'icon' => 'clock', 'count' => (int)$tab_counts['scheduled']],
                    ['label' => 'Ongoing', 'value' => 'ongoing', 'icon' => 'play', 'count' => (int)$tab_counts['ongoing']],
                    ['label' => 'Completed', 'value' => 'completed', 'icon' => 'check-circle', 'count' => (int)$tab_counts['completed']],
                    ['label' => 'Cancelled', 'value' => 'cancelled', 'icon' => 'times-circle', 'count' => (int)$tab_counts['cancelled']],
                    ['label' => 'Archives', 'value' => 'Archives', 'icon' => 'archive', 'count' => (int)$tab_counts['Archives'], 'show_deleted' => true]
                ];
                ?>

                <div class="mb-6 bg-white rounded-xl shadow p-4">
                    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 items-stretch">
                        <?php foreach ($status_tabs as $tab): ?>
                            <?php
                            $tab_params = ['action' => 'list'];
                            if ($filter_search !== '') {
                                $tab_params['search'] = $filter_search;
                            }
                            
                            if (isset($tab['show_deleted']) && $tab['show_deleted']) {
                                $tab_params['show_deleted'] = 1;
                                $tab_params['status'] = '';
                            } elseif ($tab['value'] !== '') {
                                $tab_params['status'] = $tab['value'];
                                $tab_params['show_deleted'] = 0;
                            } else {
                                $tab_params['show_deleted'] = 0;
                            }
                            
                            $tab_url = 'events.php?' . http_build_query($tab_params);
                            $is_active_tab = ($tab['show_deleted'] ?? false) ? $show_deleted : (!$show_deleted && $tab['value'] === $filter_status);
                            ?>
                            <a href="<?php echo htmlspecialchars($tab_url); ?>" class="status-switch-tab <?php echo $is_active_tab ? 'active' : ''; ?>">
                                <i class="fas fa-<?php echo htmlspecialchars($tab['icon']); ?>"></i>
                                <span><?php echo htmlspecialchars($tab['label']); ?></span>
                                <span class="status-count-chip"><?php echo (int)$tab['count']; ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Bulk Actions -->
                <?php if (!$show_deleted): ?>
                    <form id="bulkDeleteForm" method="POST" action="events.php">
                        <input type="hidden" name="bulk_soft_delete" value="1">
                        <input type="hidden" name="bulk_ids" id="bulkIdsInput">
                    </form>
                    <div class="mb-4 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                        <div class="text-sm text-gray-600">Select events using the checkboxes to move them to Archives.</div>
                        <button type="button" id="bulkDeleteButton" disabled class="inline-flex items-center justify-center gap-2 bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors opacity-50 cursor-not-allowed">
                            <i class="fas fa-trash-alt"></i>
                            Move Selected to Archives
                        </button>
                    </div>
                <?php else: ?>
                    <form id="bulkRestoreForm" method="POST" action="events.php">
                        <input type="hidden" name="bulk_restore" value="1">
                        <input type="hidden" name="bulk_ids" id="bulkRestoreIdsInput">
                    </form>
                    <form id="bulkPermanentDeleteForm" method="POST" action="events.php">
                        <input type="hidden" name="bulk_permanent_delete" value="1">
                        <input type="hidden" name="bulk_ids" id="bulkPermanentIdsInput">
                    </form>
                    <div class="mb-4 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                        <div class="text-sm text-gray-600">Select archives events using the checkboxes to restore or permanently delete them.</div>
                        <div class="flex flex-col sm:flex-row gap-2">
                            <button type="button" id="bulkRestoreButton" disabled class="inline-flex items-center justify-center gap-2 bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors opacity-50 cursor-not-allowed">
                                <i class="fas fa-undo-alt"></i>
                                Restore Selected
                            </button>
                            <button type="button" id="bulkPermanentDeleteButton" disabled class="inline-flex items-center justify-center gap-2 bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors opacity-50 cursor-not-allowed">
                                <i class="fas fa-trash-alt"></i>
                                Delete Selected Permanently
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Events Table -->
                <div class="bg-white rounded-xl shadow overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-200 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <h3 class="text-lg font-semibold text-gray-800">
                            <?php echo $show_deleted ? 'Archives Events' : 'All Events'; ?>
                        </h3>
                        <div class="flex flex-wrap items-center gap-2 text-sm text-gray-600">
                            <i class="fas fa-filter"></i>
                            <span><?php echo $show_deleted ? 'Events in Archives can be restored or permanently deleted' : 'Filter events by status or keyword'; ?></span>
                        </div>
                    </div>

                    <?php if (!$show_deleted): ?>
                    <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                        <form method="GET" action="events.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end w-full">
                            <input type="hidden" name="action" value="list">
                            <input type="hidden" name="show_deleted" value="0">
                            <div class="sm:col-span-2 lg:col-span-8 w-full">
                                <label class="block text-xs font-medium text-gray-600 mb-1">Search</label>
                                <input type="text" name="search" class="input-field" placeholder="Event name, description, location, creator"
                                       value="<?php echo htmlspecialchars($filter_search); ?>">
                            </div>
                            <div class="lg:col-span-2 w-full">
                                <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
                                <select name="status" class="select-field">
                                    <option value="">All Status</option>
                                    <option value="scheduled" <?php echo $filter_status === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                    <option value="ongoing" <?php echo $filter_status === 'ongoing' ? 'selected' : ''; ?>>Ongoing</option>
                                    <option value="completed" <?php echo $filter_status === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                    <option value="cancelled" <?php echo $filter_status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                </select>
                            </div>
                            <div class="sm:col-span-2 lg:col-span-2 w-full">
                                <div class="grid grid-cols-2 gap-2 w-full">
                                <button type="submit" class="filter-action-button w-full bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                                    Apply
                                </button>
                                <a href="events.php?action=list" class="filter-action-button w-full text-center bg-gray-200 hover:bg-gray-300 text-gray-700 px-4 py-2 rounded-lg text-sm font-medium">
                                    Reset
                                </a>
                                </div>
                            </div>
                        </form>
                    </div>
                    <?php endif; ?>
                    
                    <div class="events-table-wrap">
                        <table class="events-table<?php echo $show_deleted ? ' events-table-archives' : ''; ?>">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="col-checkbox">
                                        <input type="checkbox" id="selectAllCheckbox" class="events-table-checkbox text-blue-600 border-gray-300 rounded">
                                    </th>
                                    <th class="col-details text-left">Event Name</th>
                                    <th class="col-datetime text-left">Date &amp; Time</th>
                                    <th class="col-location text-left">Location</th>
                                    <th class="col-status text-center">Status</th>
                                    <th class="col-settings text-left">Settings</th>
                                    <?php if (!$show_deleted): ?>
                                    <th class="col-qr text-left">QR Codes</th>
                                    <th class="col-actions text-left">Actions</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody class="bg-white">
                                <?php
                                try {
                                    $where_clauses = $show_deleted ? ["e.deleted_at IS NOT NULL"] : ["e.deleted_at IS NULL"];
                                    $query_params = [];
                                    
                                    if (!$show_deleted) {
                                        if ($filter_status !== '') {
                                            $where_clauses[] = "e.status = ?";
                                            $query_params[] = $filter_status;
                                        }
                                        
                                        if ($filter_search !== '') {
                                            $where_clauses[] = "(e.event_name LIKE ? OR e.description LIKE ? OR e.location LIKE ? OR a.full_name LIKE ?)";
                                            $search_term = '%' . $filter_search . '%';
                                            $query_params[] = $search_term;
                                            $query_params[] = $search_term;
                                            $query_params[] = $search_term;
                                            $query_params[] = $search_term;
                                        }
                                    }
                                    
                                    $where_sql = 'WHERE ' . implode(' AND ', $where_clauses);
                                    
                                    if ($show_deleted) {
                                        $order_sql = "ORDER BY e.deleted_at DESC";
                                    } else {
                                        $order_sql = "ORDER BY 
                                            CASE e.status 
                                                WHEN 'ongoing' THEN 1
                                                WHEN 'scheduled' THEN 2
                                                WHEN 'completed' THEN 3
                                                WHEN 'cancelled' THEN 4
                                            END,
                                            e.event_date DESC, 
                                            e.start_time DESC";
                                    }
                                    
                                    $stmt = $pdo->prepare("
                                        SELECT e.*, a.full_name as creator, d.full_name as deleted_by_name
                                        FROM events e 
                                        LEFT JOIN admins a ON e.created_by = a.id
                                        LEFT JOIN admins d ON e.deleted_by = d.id
                                        $where_sql
                                        $order_sql
                                    ");
                                    $stmt->execute($query_params);
                                    $events = $stmt->fetchAll();
                                    $filtered_count = count($events);
                                } catch (PDOException $e) {
                                    $events = [];
                                    $filtered_count = 0;
                                    $error = "Error loading events: " . $e->getMessage();
                                }
                                
                                if (empty($events)): ?>
                                    <tr>
                                        <td colspan="<?php echo $show_deleted ? '6' : '8'; ?>" class="px-6 py-12 text-center">
                                            <div class="mx-auto w-24 h-24 mb-4 rounded-full bg-gradient-to-br from-gray-100 to-gray-200 flex items-center justify-center">
                                                <i class="fas fa-<?php echo $show_deleted ? 'archive' : 'calendar-times'; ?> text-gray-400 text-3xl"></i>
                                            </div>
                                            <h3 class="text-lg font-semibold text-gray-700 mb-2">
                                                <?php echo $show_deleted ? 'No Archives Events' : 'No Events Found'; ?>
                                            </h3>
                                            <p class="text-gray-500 max-w-md mx-auto mb-6">
                                                <?php echo $show_deleted 
                                                    ? 'Your Archives is empty. Events you delete will appear here.' 
                                                    : 'No events match your current filters. Try adjusting status or search.'; ?>
                                            </p>
                                            <?php if (!$show_deleted): ?>
                                            <a href="?action=add" class="event-create-btn inline-flex items-center gap-2 px-6 py-3 rounded-lg font-medium">
                                                <i class="fas fa-calendar-plus"></i>
                                                Create Your First Event
                                            </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($events as $event): ?>
                                        <tr class="<?php echo $show_deleted ? 'draft-row' : 'table-row-hover'; ?> <?php echo (!$show_deleted && $event['status'] == 'completed') ? 'bg-green-50' : ''; ?>">
                                            <td class="col-checkbox">
                                                <input type="checkbox" class="bulk-select-checkbox events-table-checkbox text-blue-600 border-gray-300 rounded" 
                                                       value="<?php echo $event['id']; ?>"
                                                       data-event-name="<?php echo htmlspecialchars($event['event_name']); ?>">
                                            </td>
                                            <td class="col-details event-details-cell">
                                                <div class="table-stack">
                                                    <div class="event-name-text font-semibold text-gray-900">
                                                        <?php echo htmlspecialchars($event['event_name']); ?>
                                                    </div>
                                                    <div class="text-xs text-gray-500 table-stack-inline">
                                                        <span class="inline-flex items-center gap-2">
                                                            <i class="fas fa-user text-[11px]"></i>
                                                            <span><?php echo htmlspecialchars($event['creator'] ?? '—'); ?></span>
                                                        </span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="col-datetime">
                                                <div class="table-stack">
                                                    <div class="text-sm font-medium text-gray-900">
                                                        <?php echo date('M j, Y', strtotime($event['event_date'])); ?>
                                                    </div>
                                                    <div class="text-sm text-gray-600">
                                                        <?php echo date('g:i A', strtotime($event['start_time'])); ?> - 
                                                        <?php echo date('g:i A', strtotime($event['end_time'])); ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="col-location">
                                                <div class="event-location-text text-sm text-gray-900"><?php echo htmlspecialchars($event['location'] ?: '—'); ?></div>
                                            </td>
                                            <td class="col-status">
                                                <div class="table-stack">
                                                    <?php
                                                        $status_badge_class = 'status-default';
                                                        $status_label = ucfirst($event['status']);

                                                        if ($show_deleted) {
                                                            $status_badge_class = 'status-archived';
                                                            $status_label = 'Archived';
                                                        } elseif (in_array($event['status'], ['scheduled', 'ongoing', 'completed', 'cancelled'], true)) {
                                                            $status_badge_class = 'status-' . $event['status'];
                                                        }
                                                    ?>
                                                    <span class="event-status-badge <?php echo $status_badge_class; ?>">
                                                        <?php echo htmlspecialchars($status_label); ?>
                                                    </span>
                                                </div>
                                            </td>
                                            <td class="col-settings">
                                                <div class="table-stack text-xs">
                                                    <div>
                                                        <span class="font-medium text-gray-600">Late:</span>
                                                        <span class="ml-1 px-2 py-0.5 bg-yellow-100 text-yellow-800 rounded-full">
                                                            <?php echo $event['late_threshold'] ?? 30; ?> min
                                                        </span>
                                                    </div>
                                                    <div>
                                                        <span class="font-medium text-gray-600">Early:</span>
                                                        <span class="ml-1 px-2 py-0.5 bg-blue-100 text-blue-800 rounded-full">
                                                            <?php echo $event['early_checkin_minutes'] ?? 60; ?> min
                                                        </span>
                                                    </div>
                                                </div>
                                            </td>
                                            <?php if (!$show_deleted): ?>
                                            <td class="col-qr">
                                                <div class="table-stack">
                                                <div>
                                                    <a href="events.php?action=view_qr&id=<?php echo $event['id']; ?>" 
                                                       class="text-sm font-medium text-blue-600 hover:text-blue-800">
                                                        View QR Codes
                                                    </a>
                                                </div>
                                                </div>
                                            </td>
                                            <?php endif; ?>
                                            <?php if (!$show_deleted): ?>
                                            <td class="col-actions">
                                                <div class="table-actions">
                                                        <!-- Active Event Actions -->
                                                        <a href="?action=edit&id=<?php echo $event['id']; ?>" 
                                                           class="w-8 h-8 rounded-lg bg-blue-100 hover:bg-blue-200 text-blue-600 flex items-center justify-center transition-colors" 
                                                           title="Edit">
                                                            <i class="fas fa-edit text-sm"></i>
                                                        </a>
                                                        
                                                        <a href="event_attendance.php?event_id=<?php echo $event['id']; ?>" 
                                                        class="w-8 h-8 rounded-lg bg-green-100 hover:bg-green-200 text-green-600 flex items-center justify-center transition-colors"
                                                        title="View Attendance">
                                                            <i class="fas fa-users text-sm"></i>
                                                        </a>

                                                        <?php if (in_array($event['status'], ['scheduled', 'ongoing'], true)): ?>
                                                            <button type="button"
                                                                    class="w-8 h-8 rounded-lg bg-red-100 hover:bg-red-200 text-red-600 flex items-center justify-center transition-colors"
                                                                    title="Cancel Event"
                                                                    data-event-id="<?php echo (int)$event['id']; ?>"
                                                                    data-event-name="<?php echo htmlspecialchars($event['event_name']); ?>"
                                                                    onclick="showCancelEventModal(this.dataset.eventId, this.dataset.eventName)">
                                                                <i class="fas fa-ban text-sm"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                </div>
                                            </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
    
    
    <!-- Time Picker Modal -->
    <div id="eventTimePickerModal" class="fixed inset-0 modal-overlay hidden z-50 flex items-center justify-center p-4">
        <div class="time-picker-dialog">
            <div class="time-picker-dialog-header">
                <div>
                    <h3 class="time-picker-dialog-title">Clock Time Picker</h3>
                    <p id="eventTimePickerContext" class="time-picker-dialog-subtitle">Select a time</p>
                </div>
                <button type="button" class="time-picker-close" onclick="closeEventTimePicker()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="time-picker-dialog-body">
                <div class="time-picker-digital">
                    <button type="button" id="eventTimePickerHourDisplay" class="time-picker-segment active" onclick="setEventTimePickerMode('hour')">08</button>
                    <span class="time-picker-separator">:</span>
                    <button type="button" id="eventTimePickerMinuteDisplay" class="time-picker-segment" onclick="setEventTimePickerMode('minute')">00</button>
                </div>

                <div class="flex justify-center">
                    <div class="time-picker-ampm">
                        <button type="button" id="eventTimePickerAmButton" class="active" onclick="setEventTimePickerMeridiem('AM')">AM</button>
                        <button type="button" id="eventTimePickerPmButton" onclick="setEventTimePickerMeridiem('PM')">PM</button>
                    </div>
                </div>

                <p id="eventTimePickerModeHint" class="time-picker-mode-hint">Pick the hour on the clock face</p>

                <div class="clock-face" id="eventClockFace">
                    <div id="eventClockOptions" class="clock-options"></div>
                    <div id="eventClockHand" class="clock-hand"></div>
                    <div class="clock-center"></div>
                </div>

                <div class="time-picker-minute-input-group">
                    <label for="eventTimePickerMinuteInput">Exact minute</label>
                    <input type="number" id="eventTimePickerMinuteInput" min="0" max="59" class="input-field" value="0">
                </div>

                <div class="time-picker-actions">
                    <button type="button" class="time-picker-action-button secondary" onclick="closeEventTimePicker()">Cancel</button>
                    <button type="button" class="time-picker-action-button primary" onclick="confirmEventTimePicker()">Apply Time</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Cancel Event Modal -->
<div id="cancelEventModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
            <div class="bg-gradient-to-r from-red-600 to-red-700 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                            <i class="fas fa-ban text-white text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-white">Cancel Event</h3>
                            <p class="text-red-100 text-sm mt-1">Cancel scheduled or ongoing event</p>
                        </div>
                    </div>
                    <button onclick="closeCancelEventModal()" class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-8">
                <div class="text-center mb-6">
                    <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-red-50 mb-4 border-4 border-red-100">
                        <i class="fas fa-calendar-times text-red-600 text-3xl"></i>
                    </div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-3" id="cancelEventTitle">
                        Confirm Event Cancellation
                    </h4>
                    <p class="text-gray-600 text-sm max-w-md mx-auto" id="cancelEventMessage">
                        Are you sure you want to cancel the event <span id="cancelEventName" class="font-bold text-red-600"></span>?
                    </p>
                </div>
                
                <form id="cancelEventForm" method="POST" class="space-y-6">
                    <input type="hidden" name="id" id="cancelEventId">
                    <input type="hidden" name="cancel_event" value="1">
                    
                    <div class="space-y-2">
                        <div class="bg-red-50 rounded-xl p-5 border border-red-200">
                            <div class="flex items-start gap-3">
                                <i class="fas fa-exclamation-circle text-red-600 text-lg mt-0.5"></i>
                                <div class="text-sm text-red-800">
                                    <p class="font-semibold mb-2">What happens when you cancel an event?</p>
                                    <ul class="space-y-2 list-disc list-inside text-red-700">
                                        <li>The event status will be changed to <span class="font-semibold">'cancelled'</span></li>
                                        <li>No further check-ins or check-outs will be allowed</li>
                                        <li>Existing attendance records will be preserved</li>
                                        <li>QR codes will become inactive</li>
                                        <li>This action can be reversed by editing the event status later</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Important Notice -->
                    <div class="mt-6 p-5 bg-amber-50 rounded-xl border border-amber-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-shield-alt text-amber-600 text-lg mt-0.5"></i>
                            <div class="text-sm text-amber-800">
                                <p class="font-semibold mb-2">Please Confirm</p>
                                <p>Are you sure you want to cancel this event? This will prevent cadets from checking in or out. You can change the status back to scheduled or ongoing later if needed.</p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="flex gap-4 pt-6 border-t border-gray-200">
                        <button type="button" 
                                onclick="closeCancelEventModal()" 
                                class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                            <i class="fas fa-times"></i>
                            Back
                        </button>
                        <button type="submit" 
                                class="flex-1 px-6 py-4 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-xl hover:from-red-700 hover:to-red-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl">
                            <i class="fas fa-ban"></i>
                            Yes, Cancel Event
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
    
    
   <!-- Restore Modal -->
<div id="restoreModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
            <div class="bg-gradient-to-r from-green-600 to-green-700 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                            <i class="fas fa-undo-alt text-white text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-white">Restore Event</h3>
                            <p class="text-green-100 text-sm mt-1">Restore event from Archives</p>
                        </div>
                    </div>
                    <button onclick="closeRestoreModal()" class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-8">
                <div class="text-center mb-6">
                    <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-green-50 mb-4 border-4 border-green-100">
                        <i class="fas fa-calendar-check text-green-600 text-3xl"></i>
                    </div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-3" id="restoreTitle">
                        Confirm Event Restoration
                    </h4>
                    <p class="text-gray-600 text-sm max-w-md mx-auto" id="restoreMessage">
                        Are you sure you want to restore the event <span id="restoreEventName" class="font-bold text-green-600"></span>?
                    </p>
                </div>
                
                <form id="restoreForm" method="POST" class="space-y-6">
                    <input type="hidden" name="id" id="restoreId">
                    <input type="hidden" name="restore_event" value="1">
                    
                    <div class="space-y-2">
                        <div class="bg-green-50 rounded-xl p-5 border border-green-200">
                            <div class="flex items-start gap-3">
                                <i class="fas fa-info-circle text-green-600 text-lg mt-0.5"></i>
                                <div class="text-sm text-green-800">
                                    <p class="font-semibold mb-2">What happens when you restore an event?</p>
                                    <ul class="space-y-2 list-disc list-inside text-green-700">
                                        <li>The event will be moved from Archives back to active events</li>
                                        <li>Its status will be automatically recalculated based on date/time</li>
                                        <li>All attendance records will be preserved</li>
                                        <li>QR codes will become active again</li>
                                        <li>Cadets can resume checking in/out</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Important Notice -->
                    <div class="mt-6 p-5 bg-amber-50 rounded-xl border border-amber-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-shield-alt text-amber-600 text-lg mt-0.5"></i>
                            <div class="text-sm text-amber-800">
                                <p class="font-semibold mb-2">Please Confirm</p>
                                <p>Are you sure you want to restore this event? It will reappear in the active events list with its appropriate status.</p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="flex gap-4 pt-6 border-t border-gray-200">
                        <button type="button" 
                                onclick="closeRestoreModal()" 
                                class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                            <i class="fas fa-times"></i>
                            Cancel
                        </button>
                        <button type="submit" 
                                class="flex-1 px-6 py-4 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl hover:from-green-700 hover:to-green-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl">
                            <i class="fas fa-undo-alt"></i>
                            Restore Event
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Schedule Conflict Error Modal -->
<div id="conflictErrorModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
            <div class="bg-gradient-to-r from-red-600 to-red-700 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                            <i class="fas fa-calendar-times text-white text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-white">Schedule Conflict Detected</h3>
                            <p class="text-red-100 text-sm mt-1">Event scheduling conflict</p>
                        </div>
                    </div>
                    <button onclick="closeConflictErrorModal()" class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-8">
                <div class="text-center mb-6">
                    <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-red-50 mb-4 border-4 border-red-100">
                        <i class="fas fa-exclamation-triangle text-red-600 text-3xl"></i>
                    </div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-3">
                        Event Overlap Detected
                    </h4>
                    <div class="bg-red-50 border border-red-200 rounded-xl p-5 mb-4">
                        <p class="text-sm text-red-800 leading-relaxed" id="conflictErrorMessage">
                            <?php echo htmlspecialchars($conflict_error_message); ?>
                        </p>
                    </div>
                    <p class="text-gray-600 text-sm max-w-md mx-auto">
                        Please choose a different date or time to avoid overlapping with existing events.
                    </p>
                </div>
                
                <div class="space-y-4">
                    <div class="bg-amber-50 rounded-xl p-4 border border-amber-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-lightbulb text-amber-600 text-lg mt-0.5"></i>
                            <div class="text-sm text-amber-800">
                                <p class="font-semibold mb-1">Suggestions:</p>
                                <ul class="space-y-1 list-disc list-inside text-amber-700">
                                    <li>Choose a different date for your event</li>
                                    <li>Adjust the start or end time</li>
                                    <li>Consider a different venue/location</li>
                                    <li>Check the events calendar for available slots</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Action Buttons -->
                <div class="flex justify-center pt-6 border-t border-gray-200 mt-6">
                    <button type="button" 
                            onclick="closeConflictErrorModal()"
                            class="px-8 py-4 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-xl hover:from-red-700 hover:to-red-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl">
                        <i class="fas fa-check-circle"></i>
                        OK, I Understand
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Delete Confirmation Modal -->
<div id="bulkDeleteModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
            <div class="bg-gradient-to-r from-red-600 to-red-700 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                            <i class="fas fa-trash-alt text-white text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-white">Move to Archives</h3>
                            <p class="text-red-100 text-sm mt-1">Move selected events to Archives</p>
                        </div>
                    </div>
                    <button onclick="closeBulkDeleteModal()" class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-8">
                <div class="text-center mb-6">
                    <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-red-50 mb-4 border-4 border-red-100">
                        <i class="fas fa-archive text-red-600 text-3xl"></i>
                    </div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-3">
                        Confirm Move to Archives
                    </h4>
                    <p class="text-gray-600 text-sm max-w-md mx-auto" id="bulkDeleteMessage">
                        Are you sure you want to move <span id="bulkDeleteCount" class="font-bold text-red-600">0</span> selected event(s) to Archives?
                    </p>
                </div>
                
                <div class="space-y-4">
                    <!-- Selected Events List -->
                    <div id="bulkDeleteNames" class="bg-gray-50 rounded-xl p-4 border border-gray-200 max-h-48 overflow-auto hidden">
                        <p class="text-sm font-semibold text-gray-700 mb-2 flex items-center gap-2">
                            <i class="fas fa-list"></i>
                            Selected Events:
                        </p>
                        <div class="text-sm text-gray-600 space-y-1"></div>
                    </div>
                    
                    <div class="bg-amber-50 rounded-xl p-5 border border-amber-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-info-circle text-amber-600 text-lg mt-0.5"></i>
                            <div class="text-sm text-amber-800">
                                <p class="font-semibold mb-2">What happens when you move events to Archives?</p>
                                <ul class="space-y-2 list-disc list-inside text-amber-700">
                                    <li>Events will be hidden from the main event list</li>
                                    <li>No further check-ins or check-outs will be allowed</li>
                                    <li>Attendance records will be preserved</li>
                                    <li>You can restore them later from the Archives tab</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Action Buttons -->
                <div class="flex gap-4 pt-6 border-t border-gray-200 mt-6">
                    <button type="button" 
                            onclick="closeBulkDeleteModal()" 
                            class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                        <i class="fas fa-times"></i>
                        Cancel
                    </button>
                    <button type="button" 
                            onclick="submitBulkDelete()" 
                            class="flex-1 px-6 py-4 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-xl hover:from-red-700 hover:to-red-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl">
                        <i class="fas fa-archive"></i>
                        Yes, Move to Archives
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Restore Confirmation Modal -->
<div id="bulkRestoreModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
            <div class="bg-gradient-to-r from-green-600 to-green-700 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                            <i class="fas fa-undo-alt text-white text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-white">Restore Selected Events</h3>
                            <p class="text-green-100 text-sm mt-1">Restore events from Archives</p>
                        </div>
                    </div>
                    <button onclick="closeBulkRestoreModal()" class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-8">
                <div class="text-center mb-6">
                    <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-green-50 mb-4 border-4 border-green-100">
                        <i class="fas fa-calendar-check text-green-600 text-3xl"></i>
                    </div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-3">
                        Confirm Bulk Restore
                    </h4>
                    <p class="text-gray-600 text-sm max-w-md mx-auto" id="bulkRestoreMessage">
                        Are you sure you want to restore <span id="bulkRestoreCount" class="font-bold text-green-600">0</span> selected event(s)?
                    </p>
                </div>
                
                <div class="space-y-4">
                    <!-- Selected Events List -->
                    <div id="bulkRestoreNames" class="bg-gray-50 rounded-xl p-4 border border-gray-200 max-h-48 overflow-auto hidden">
                        <p class="text-sm font-semibold text-gray-700 mb-2 flex items-center gap-2">
                            <i class="fas fa-list"></i>
                            Selected Events:
                        </p>
                        <div class="text-sm text-gray-600 space-y-1"></div>
                    </div>
                    
                    <div class="bg-green-50 rounded-xl p-5 border border-green-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-info-circle text-green-600 text-lg mt-0.5"></i>
                            <div class="text-sm text-green-800">
                                <p class="font-semibold mb-2">What happens when you restore events?</p>
                                <ul class="space-y-2 list-disc list-inside text-green-700">
                                    <li>Events will be moved back to the active events list</li>
                                    <li>Their status will be recalculated based on date/time</li>
                                    <li>All attendance records will be preserved</li>
                                    <li>QR codes will become active again</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Action Buttons -->
                <div class="flex gap-4 pt-6 border-t border-gray-200 mt-6">
                    <button type="button" 
                            onclick="closeBulkRestoreModal()" 
                            class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                        <i class="fas fa-times"></i>
                        Cancel
                    </button>
                    <button type="button" 
                            onclick="submitBulkRestore()" 
                            class="flex-1 px-6 py-4 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl hover:from-green-700 hover:to-green-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl">
                        <i class="fas fa-undo-alt"></i>
                        Yes, Restore
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Permanent Delete Confirmation Modal -->
<div id="bulkPermanentDeleteModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
            <div class="bg-gradient-to-r from-red-600 to-red-700 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                            <i class="fas fa-exclamation-triangle text-white text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-white">Permanently Delete Events</h3>
                            <p class="text-red-100 text-sm mt-1">This action cannot be undone</p>
                        </div>
                    </div>
                    <button onclick="closeBulkPermanentDeleteModal()" class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-8">
                <div class="text-center mb-6">
                   
                    <h4 class="text-lg font-semibold text-gray-900 mb-3 text-red-600">
                        ⚠️ WARNING: IRREVERSIBLE ACTION ⚠️
                    </h4>
                    <p class="text-gray-600 text-sm max-w-md mx-auto" id="bulkPermanentDeleteMessage">
                        Are you sure you want to permanently delete <span id="bulkPermanentDeleteCount" class="font-bold text-red-600">0</span> selected event(s)?
                    </p>
                </div>
                
                <div class="space-y-4">
                    <!-- Selected Events List -->
                    <div id="bulkPermanentDeleteNames" class="bg-gray-50 rounded-xl p-4 border border-gray-200 max-h-48 overflow-auto hidden">
                        <p class="text-sm font-semibold text-gray-700 mb-2 flex items-center gap-2">
                            <i class="fas fa-list"></i>
                            Selected Events:
                        </p>
                        <div class="text-sm text-gray-600 space-y-1"></div>
                    </div>
                    
                    <div class="bg-red-100 rounded-xl p-5 border border-red-300">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-ban text-red-600 text-lg mt-0.5"></i>
                            <div class="text-sm text-red-800">
                                <p class="font-semibold mb-2">⚠️ Permanent Deletion Warning ⚠️</p>
                                <ul class="space-y-2 list-disc list-inside text-red-700">
                                    <li><span class="font-bold">All event data will be permanently erased</span></li>
                                    <li>Attendance records will be deleted</li>
                                    <li>QR codes will be removed from the system</li>
                                    <li><span class="font-bold uppercase">This action cannot be reversed</span></li>
                                    <li>Events cannot be recovered after deletion</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Confirmation Checkbox -->
                    <div class="flex items-start gap-3 p-4 bg-gray-50 rounded-xl border border-gray-200">
                        <input type="checkbox" id="confirmPermanentDeleteCheck" class="mt-1 w-5 h-5 rounded border-gray-300 text-red-600 focus:ring-red-500">
                        <label for="confirmPermanentDeleteCheck" class="text-sm text-gray-700 leading-relaxed">
                            I understand that this action is <span class="font-bold text-red-600">permanent and irreversible</span>. The selected events and all associated data will be <span class="font-bold">permanently deleted</span> from the system.
                        </label>
                    </div>
                </div>
                
                <!-- Action Buttons -->
                <div class="flex gap-4 pt-6 border-t border-gray-200 mt-6">
                    <button type="button" 
                            onclick="closeBulkPermanentDeleteModal()" 
                            class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                        <i class="fas fa-times"></i>
                        Cancel
                    </button>
                    <button type="button" 
                            id="confirmPermanentDeleteBtn"
                            onclick="submitBulkPermanentDelete()" 
                            class="flex-1 px-6 py-4 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-xl hover:from-red-700 hover:to-red-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl opacity-50 cursor-not-allowed" 
                            disabled>
                        <i class="fas fa-trash-alt"></i>
                        Yes, Delete Permanently
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
    
<script>
const unavailableEventDates = new Set(<?php echo json_encode($unavailable_event_dates); ?>);
const eventTimeBlocksByDate = <?php echo json_encode($event_time_blocks_by_date); ?>;
const todayEventDate = <?php echo json_encode(date('Y-m-d')); ?>;
const hasCustomEventDatePicker = <?php echo ($action === 'add' || $action === 'edit') ? 'true' : 'false'; ?>;
const currentEventId = <?php echo isset($event['id']) ? (int)$event['id'] : 'null'; ?>;
let eventCalendarCursor = null;
let isEventCalendarOpen = false;
const eventTimePickerState = {
    targetInputId: null,
    targetDisplayId: null,
    mode: 'hour',
    hour24: 8,
    minute: 0
};

function createLocalDateFromYmd(dateString) {
    if (!dateString) return null;
    const parts = dateString.split('-').map(Number);
    return new Date(parts[0], parts[1] - 1, parts[2]);
}

function formatDateToYmd(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function formatEventDateDisplay(dateString) {
    const date = createLocalDateFromYmd(dateString);
    if (!date) {
        return 'No available date';
    }

    return date.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    });
}

function parseTimeToMinutes(timeValue) {
    if (!timeValue) return null;
    const [hourStr, minuteStr] = timeValue.split(':').map((v) => parseInt(v, 10));
    if (Number.isNaN(hourStr) || Number.isNaN(minuteStr)) return null;
    if (hourStr === 24 && minuteStr === 0) return 1440;
    return hourStr * 60 + minuteStr;
}

function minutesToTimeString(minutes) {
    const clamped = Math.max(0, Math.min(1440, minutes));
    const h = Math.floor(clamped / 60);
    const m = clamped % 60;
    return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}

function findTimeConflict(dateString, startValue, endValue) {
    const blocks = eventTimeBlocksByDate[dateString] || [];
    const startMinutes = parseTimeToMinutes(startValue);
    const endMinutes = parseTimeToMinutes(endValue);
    if (startMinutes === null || endMinutes === null) return null;

    for (const block of blocks) {
        if (currentEventId && block.id === currentEventId) continue;
        const blockStart = parseTimeToMinutes(block.start);
        const blockEnd = parseTimeToMinutes(block.end);
        if (blockStart === null || blockEnd === null) continue;
        if (startMinutes <= blockEnd && blockStart <= endMinutes) {
            return {
                name: block.name || 'another event',
                start: block.start,
                end: block.end
            };
        }
    }
    return null;
}

function shiftTimesToNextAvailable(dateString) {
    const startInput = document.getElementById('eventStartTime');
    const endInput = document.getElementById('eventEndTime');
    if (!startInput || !endInput || !dateString) return;

    let startMinutes = parseTimeToMinutes(startInput.value);
    if (startMinutes === null) startMinutes = 480; // default 08:00

    let endMinutes = parseTimeToMinutes(endInput.value);
    if (endMinutes === null) endMinutes = startMinutes + 60;

    let guard = 0;
    let conflict = findTimeConflict(dateString, minutesToTimeString(startMinutes), minutesToTimeString(endMinutes));

    while (conflict && guard < 20) {
        const conflictEnd = parseTimeToMinutes(conflict.end);
        if (conflictEnd === null) break;
        startMinutes = Math.max(startMinutes, conflictEnd + 1);
        endMinutes = Math.max(endMinutes, startMinutes + 30);
        if (startMinutes >= 1440) break;
        conflict = findTimeConflict(dateString, minutesToTimeString(startMinutes), minutesToTimeString(endMinutes));
        guard += 1;
    }

    startInput.value = minutesToTimeString(Math.min(startMinutes, 1439));
    endInput.value = minutesToTimeString(Math.min(endMinutes, 1440));
    updateEventTimeTriggerDisplay('eventStartTimeDisplay', startInput.value);
    updateEventTimeTriggerDisplay('eventEndTimeDisplay', endInput.value);
}

function findFirstAvailableEventDate(startDateString = todayEventDate) {
    let currentDate = createLocalDateFromYmd(startDateString);
    if (!currentDate) {
        currentDate = createLocalDateFromYmd(todayEventDate);
    }

    for (let i = 0; i < 730; i += 1) {
        const candidate = formatDateToYmd(currentDate);
        if (!unavailableEventDates.has(candidate) && candidate >= todayEventDate) {
            return candidate;
        }
        currentDate.setDate(currentDate.getDate() + 1);
    }

    return '';
}

function setEventCalendarVisibility(isOpen) {
    const calendarPanel = document.getElementById('eventCalendarPanel');
    const toggleButton = document.getElementById('toggleEventCalendarButton');
    const toggleIcon = document.getElementById('toggleEventCalendarIcon');

    if (!calendarPanel || !toggleButton || !toggleIcon) {
        return;
    }

    isEventCalendarOpen = isOpen;
    calendarPanel.classList.toggle('hidden', !isOpen);
    toggleButton.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    toggleIcon.classList.toggle('fa-chevron-up', isOpen);
    toggleIcon.classList.toggle('fa-chevron-down', !isOpen);
}

function setSelectedEventDate(dateString) {
    const hiddenInput = document.getElementById('eventDateHidden');
    const display = document.getElementById('eventDateDisplay');
    if (!hiddenInput || !display) return;

    hiddenInput.value = dateString;
    display.textContent = formatEventDateDisplay(dateString);
    display.classList.remove('text-gray-400');
    display.classList.add('text-gray-900');

    const selectedDate = createLocalDateFromYmd(dateString);
    if (selectedDate) {
        eventCalendarCursor = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);
    }

    shiftTimesToNextAvailable(dateString);
    validateEventTimeInputs();
    setEventCalendarVisibility(false);

    renderEventDateCalendar();
}

function renderEventDateCalendar() {
    if (!hasCustomEventDatePicker) return;

    const calendar = document.getElementById('eventDateCalendar');
    const monthLabel = document.getElementById('eventCalendarMonthLabel');
    const prevButton = document.getElementById('eventCalendarPrev');
    const nextButton = document.getElementById('eventCalendarNext');
    const hiddenInput = document.getElementById('eventDateHidden');

    if (!calendar || !monthLabel || !prevButton || !nextButton || !hiddenInput) {
        return;
    }

    const todayDate = createLocalDateFromYmd(todayEventDate);
    if (!eventCalendarCursor) {
        const selectedDate = createLocalDateFromYmd(hiddenInput.value || todayEventDate);
        eventCalendarCursor = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);
    }

    const currentMonth = new Date(eventCalendarCursor.getFullYear(), eventCalendarCursor.getMonth(), 1);
    const firstDayIndex = currentMonth.getDay();
    const daysInMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() + 1, 0).getDate();

    monthLabel.textContent = currentMonth.toLocaleDateString('en-US', {
        month: 'long',
        year: 'numeric'
    });

    prevButton.disabled =
        currentMonth.getFullYear() === todayDate.getFullYear() &&
        currentMonth.getMonth() === todayDate.getMonth();

    calendar.innerHTML = '';

    for (let i = 0; i < firstDayIndex; i += 1) {
        const spacer = document.createElement('div');
        spacer.className = 'event-calendar-day empty';
        calendar.appendChild(spacer);
    }

    for (let day = 1; day <= daysInMonth; day += 1) {
        const date = new Date(currentMonth.getFullYear(), currentMonth.getMonth(), day);
        const dateString = formatDateToYmd(date);
        const isUnavailable = dateString < todayEventDate;

        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = String(day);
        button.className = `event-calendar-day ${isUnavailable ? 'unavailable' : 'available'}`;

        if (hiddenInput.value === dateString) {
            button.classList.add('selected');
        }

        if (isUnavailable) {
            button.disabled = true;
        } else {
            button.addEventListener('click', function () {
                setSelectedEventDate(dateString);
            });
        }

        calendar.appendChild(button);
    }
}

function initEventDatePicker() {
    if (!hasCustomEventDatePicker) return;

    const hiddenInput = document.getElementById('eventDateHidden');
    const display = document.getElementById('eventDateDisplay');
    const toggleButton = document.getElementById('toggleEventCalendarButton');
    const prevButton = document.getElementById('eventCalendarPrev');
    const nextButton = document.getElementById('eventCalendarNext');
    const form = hiddenInput ? hiddenInput.closest('form') : null;

    if (!hiddenInput || !display || !toggleButton || !prevButton || !nextButton) {
        return;
    }

    if (!hiddenInput.value) {
        hiddenInput.value = findFirstAvailableEventDate();
    }

    if (hiddenInput.value) {
        display.textContent = formatEventDateDisplay(hiddenInput.value);
        display.classList.remove('text-gray-400');
        display.classList.add('text-gray-900');
        const selectedDate = createLocalDateFromYmd(hiddenInput.value);
        eventCalendarCursor = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);
    } else {
        display.textContent = 'No available date';
        display.classList.remove('text-gray-900');
        display.classList.add('text-gray-400');
        const todayDate = createLocalDateFromYmd(todayEventDate);
        eventCalendarCursor = new Date(todayDate.getFullYear(), todayDate.getMonth(), 1);
    }

    setEventCalendarVisibility(false);

    toggleButton.addEventListener('click', function () {
        setEventCalendarVisibility(!isEventCalendarOpen);
    });

    prevButton.addEventListener('click', function () {
        if (prevButton.disabled) return;
        eventCalendarCursor = new Date(eventCalendarCursor.getFullYear(), eventCalendarCursor.getMonth() - 1, 1);
        renderEventDateCalendar();
    });

    nextButton.addEventListener('click', function () {
        eventCalendarCursor = new Date(eventCalendarCursor.getFullYear(), eventCalendarCursor.getMonth() + 1, 1);
        renderEventDateCalendar();
    });

    if (form) {
        form.addEventListener('submit', function (event) {
            if (!hiddenInput.value || unavailableEventDates.has(hiddenInput.value)) {
                event.preventDefault();
                alert('Please select an available event date.');
            }
        });
    }

    renderEventDateCalendar();
}

function formatEventClockTime(timeString) {
    if (!timeString) return '';
    try {
        const [hours, minutes] = timeString.split(':');
        const hour = parseInt(hours, 10);
        const ampm = hour >= 12 ? 'PM' : 'AM';
        const hour12 = hour % 12 || 12;
        return `${hour12}:${minutes} ${ampm}`;
    } catch (error) {
        return timeString;
    }
}

function parseEventTimeValue(timeValue, fallback = '08:00') {
    const safeValue = typeof timeValue === 'string' && /^\d{2}:\d{2}$/.test(timeValue)
        ? timeValue
        : fallback;
    const [rawHour, rawMinute] = safeValue.split(':');
    return {
        hour24: Math.min(Math.max(parseInt(rawHour, 10) || 0, 0), 23),
        minute: Math.min(Math.max(parseInt(rawMinute, 10) || 0, 0), 59)
    };
}

function eventTimePickerTo24Hour(hour12, meridiem) {
    if (hour12 === 12) {
        return meridiem === 'AM' ? 0 : 12;
    }
    return meridiem === 'PM' ? hour12 + 12 : hour12;
}

function getEventTimePickerHour12() {
    const hour12 = eventTimePickerState.hour24 % 12;
    return hour12 === 0 ? 12 : hour12;
}

function getEventTimePickerMeridiem() {
    return eventTimePickerState.hour24 >= 12 ? 'PM' : 'AM';
}

function buildEventTimeValue(hour24, minute) {
    return `${String(hour24).padStart(2, '0')}:${String(minute).padStart(2, '0')}`;
}

function updateEventTimeTriggerDisplay(displayId, timeValue) {
    const displayButton = document.getElementById(displayId);
    if (!displayButton) return;
    const valueEl = displayButton.querySelector('.time-picker-trigger-value');
    if (valueEl) {
        valueEl.textContent = formatEventClockTime(timeValue);
    }
}

function renderEventClockOptions() {
    const clockOptions = document.getElementById('eventClockOptions');
    const clockFace = document.getElementById('eventClockFace');
    if (!clockOptions || !clockFace) return;

    clockOptions.innerHTML = '';
    const size = clockFace.clientWidth || 260;
    const center = size / 2;
    const radius = size * 0.35;
    const values = eventTimePickerState.mode === 'hour'
        ? [12, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11]
        : [0, 5, 10, 15, 20, 25, 30, 35, 40, 45, 50, 55];

    values.forEach((value, index) => {
        const angle = index * 30;
        const radians = ((angle - 90) * Math.PI) / 180;
        const option = document.createElement('button');
        const isActive = eventTimePickerState.mode === 'hour'
            ? getEventTimePickerHour12() === value
            : eventTimePickerState.minute === value;

        option.type = 'button';
        option.className = `clock-option${isActive ? ' active' : ''}`;
        option.textContent = eventTimePickerState.mode === 'hour'
            ? String(value)
            : String(value).padStart(2, '0');
        option.style.left = `${center + Math.cos(radians) * radius}px`;
        option.style.top = `${center + Math.sin(radians) * radius}px`;
        option.addEventListener('click', () => selectEventClockValue(value));
        clockOptions.appendChild(option);
    });
}

function renderEventClockHand() {
    const hand = document.getElementById('eventClockHand');
    if (!hand) return;
    const angle = eventTimePickerState.mode === 'hour'
        ? getEventTimePickerHour12() * 30
        : eventTimePickerState.minute * 6;
    hand.style.transform = `rotate(${angle}deg)`;
}

function renderEventTimePicker() {
    const hourDisplay = document.getElementById('eventTimePickerHourDisplay');
    const minuteDisplay = document.getElementById('eventTimePickerMinuteDisplay');
    const amButton = document.getElementById('eventTimePickerAmButton');
    const pmButton = document.getElementById('eventTimePickerPmButton');
    const minuteInput = document.getElementById('eventTimePickerMinuteInput');
    const modeHint = document.getElementById('eventTimePickerModeHint');
    const meridiem = getEventTimePickerMeridiem();

    if (hourDisplay) {
        hourDisplay.textContent = String(getEventTimePickerHour12()).padStart(2, '0');
        hourDisplay.classList.toggle('active', eventTimePickerState.mode === 'hour');
    }
    if (minuteDisplay) {
        minuteDisplay.textContent = String(eventTimePickerState.minute).padStart(2, '0');
        minuteDisplay.classList.toggle('active', eventTimePickerState.mode === 'minute');
    }
    if (amButton) amButton.classList.toggle('active', meridiem === 'AM');
    if (pmButton) pmButton.classList.toggle('active', meridiem === 'PM');
    if (minuteInput) minuteInput.value = String(eventTimePickerState.minute).padStart(2, '0');
    if (modeHint) {
        modeHint.textContent = eventTimePickerState.mode === 'hour'
            ? 'Pick the hour on the clock face'
            : 'Pick the minute on the clock face or enter an exact minute';
    }

    renderEventClockOptions();
    renderEventClockHand();
}

function openEventTimePicker(inputId, displayId, label) {
    const hiddenInput = document.getElementById(inputId);
    const fallback = inputId === 'eventEndTime' ? '17:00' : '08:00';
    const parsed = parseEventTimeValue(hiddenInput?.value || '', fallback);
    const modal = document.getElementById('eventTimePickerModal');
    const context = document.getElementById('eventTimePickerContext');
    const displayButton = document.getElementById(displayId);

    eventTimePickerState.targetInputId = inputId;
    eventTimePickerState.targetDisplayId = displayId;
    eventTimePickerState.mode = 'hour';
    eventTimePickerState.hour24 = parsed.hour24;
    eventTimePickerState.minute = parsed.minute;

    if (context) context.textContent = label;
    if (displayButton) displayButton.classList.remove('input-field-error');
    if (modal) modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
    renderEventTimePicker();
}

function closeEventTimePicker() {
    const modal = document.getElementById('eventTimePickerModal');
    if (modal) modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

function setEventTimePickerMode(mode) {
    eventTimePickerState.mode = mode === 'minute' ? 'minute' : 'hour';
    renderEventTimePicker();
}

function setEventTimePickerMeridiem(meridiem) {
    eventTimePickerState.hour24 = eventTimePickerTo24Hour(
        getEventTimePickerHour12(),
        meridiem === 'PM' ? 'PM' : 'AM'
    );
    renderEventTimePicker();
}

function selectEventClockValue(value) {
    if (eventTimePickerState.mode === 'hour') {
        eventTimePickerState.hour24 = eventTimePickerTo24Hour(value, getEventTimePickerMeridiem());
        eventTimePickerState.mode = 'minute';
    } else {
        eventTimePickerState.minute = value;
    }
    renderEventTimePicker();
}

function confirmEventTimePicker() {
    const hiddenInput = document.getElementById(eventTimePickerState.targetInputId);
    if (!hiddenInput) return;

    const timeValue = buildEventTimeValue(eventTimePickerState.hour24, eventTimePickerState.minute);
    hiddenInput.value = timeValue;
    updateEventTimeTriggerDisplay(eventTimePickerState.targetDisplayId, timeValue);

    const displayButton = document.getElementById(eventTimePickerState.targetDisplayId);
    if (displayButton) displayButton.classList.remove('input-field-error');

    hiddenInput.dispatchEvent(new Event('input', { bubbles: true }));
    hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));

    if (!validateEventTimeInputs()) {
        return;
    }

    closeEventTimePicker();
}

function normalizeEventTimeValue(timeValue) {
    return timeValue ? timeValue.slice(0, 5) : '';
}

function validateEventTimeInputs() {
    const startInput = document.getElementById('eventStartTime');
    const endInput = document.getElementById('eventEndTime');
    const startDisplay = document.getElementById('eventStartTimeDisplay');
    const endDisplay = document.getElementById('eventEndTimeDisplay');
    const validationMessage = document.getElementById('eventTimeValidationMessage');

    if (!startInput || !endInput || !validationMessage) {
        return true;
    }

    const startValue = normalizeEventTimeValue(startInput.value);
    const endValue = normalizeEventTimeValue(endInput.value);
    const errorMessage = 'End time must be later than start time.';

    validationMessage.textContent = '';
    validationMessage.classList.add('hidden');
    if (startDisplay) startDisplay.classList.remove('input-field-error');
    if (endDisplay) endDisplay.classList.remove('input-field-error');

    if (!startValue || !endValue) {
        return true;
    }

    if (endValue <= startValue) {
        validationMessage.textContent = errorMessage;
        validationMessage.classList.remove('hidden');
        if (endDisplay) endDisplay.classList.add('input-field-error');
        return false;
    }

    const dateInput = document.getElementById('eventDateHidden');
    const selectedDate = dateInput ? dateInput.value : '';
    const conflict = selectedDate ? findTimeConflict(selectedDate, startValue, endValue) : null;

    if (conflict) {
        validationMessage.textContent = `Selected time overlaps with ${conflict.name} (${formatEventClockTime(conflict.start)} - ${formatEventClockTime(conflict.end)}). Please choose another time.`;
        validationMessage.classList.remove('hidden');
        if (startDisplay) startDisplay.classList.add('input-field-error');
        if (endDisplay) endDisplay.classList.add('input-field-error');
        return false;
    }

    return true;
}

function initEventTimeValidation() {
    const startInput = document.getElementById('eventStartTime');
    const endInput = document.getElementById('eventEndTime');
    const startDisplay = document.getElementById('eventStartTimeDisplay');
    const endDisplay = document.getElementById('eventEndTimeDisplay');
    const form = startInput ? startInput.closest('form') : null;

    if (!startInput || !endInput) {
        return;
    }

    [startInput, endInput].forEach((input) => {
        input.addEventListener('input', validateEventTimeInputs);
        input.addEventListener('change', validateEventTimeInputs);
    });

    updateEventTimeTriggerDisplay('eventStartTimeDisplay', startInput.value || '08:00');
    updateEventTimeTriggerDisplay('eventEndTimeDisplay', endInput.value || '17:00');

    const dateInput = document.getElementById('eventDateHidden');
    if (dateInput && dateInput.value) {
        shiftTimesToNextAvailable(dateInput.value);
    }

    [startDisplay, endDisplay].forEach((display) => {
        if (!display) return;
        display.addEventListener('click', function () {
            display.classList.remove('input-field-error');
        });
    });

    const minuteInput = document.getElementById('eventTimePickerMinuteInput');
    if (minuteInput) {
        minuteInput.addEventListener('input', function () {
            let minute = parseInt(this.value, 10);
            if (Number.isNaN(minute)) {
                minute = 0;
            }
            eventTimePickerState.minute = Math.max(0, Math.min(59, minute));
            renderEventTimePicker();
        });
    }

    if (form) {
        form.addEventListener('submit', function (event) {
            if (!validateEventTimeInputs()) {
                event.preventDefault();
                if (endDisplay) {
                    endDisplay.focus();
                }
            }
        });
    }

    validateEventTimeInputs();
}

// Update the showCancelEventModal function
function showCancelEventModal(id, name) {
    const cancelEventId = document.getElementById('cancelEventId');
    const cancelEventName = document.getElementById('cancelEventName');
    const cancelEventModal = document.getElementById('cancelEventModal');

    if (cancelEventId) {
        cancelEventId.value = id;
    }

    if (cancelEventName) {
        cancelEventName.textContent = `"${name}"`;
    }

    if (cancelEventModal) {
        cancelEventModal.classList.remove('hidden');
    }
}

function closeCancelEventModal() {
    const cancelEventModal = document.getElementById('cancelEventModal');
    const cancelEventForm = document.getElementById('cancelEventForm');
    const cancelEventId = document.getElementById('cancelEventId');
    const cancelEventName = document.getElementById('cancelEventName');

    if (cancelEventModal) {
        cancelEventModal.classList.add('hidden');
    }

    if (cancelEventForm) {
        cancelEventForm.reset();
    }

    if (cancelEventId) {
        cancelEventId.value = '';
    }

    if (cancelEventName) {
        cancelEventName.textContent = '';
    }
}

        // Restore Modal Functions
        function showRestoreModal(id, name) {
            document.getElementById('restoreId').value = id;
            document.getElementById('restoreMessage').innerHTML = 
                `Are you sure you want to restore the event <strong>"${name}"</strong>?`;
            document.getElementById('restoreModal').classList.remove('hidden');
        }
        
        function closeRestoreModal() {
            document.getElementById('restoreModal').classList.add('hidden');
        }
        // Conflict Error Modal Functions
        function showConflictErrorModal() {
            const modal = document.getElementById('conflictErrorModal');
            if (modal) {
                modal.classList.remove('hidden');
            }
        }

        function closeConflictErrorModal() {
            const modal = document.getElementById('conflictErrorModal');
            if (modal) {
                modal.classList.add('hidden');
            }
        }

        // Bulk Delete Helpers
        function getSelectedEventIds() {
            return Array.from(document.querySelectorAll('.bulk-select-checkbox:checked'))
                .map(checkbox => checkbox.value)
                .filter(v => v);
        }

        function getSelectedEventNames() {
            return Array.from(document.querySelectorAll('.bulk-select-checkbox:checked'))
                .map(checkbox => checkbox.dataset.eventName || '')
                .filter(name => name);
        }

        function renderSelectedNames(names, elementId) {
            const container = document.getElementById(elementId);
            if (!container) return;
            if (!names.length) {
                container.classList.add('hidden');
                container.innerHTML = '';
                return;
            }

            const maxShown = 10;
            const shown = names.slice(0, maxShown);
            const moreCount = names.length - shown.length;

            const listItems = shown.map(name => `<li class="pl-3 list-disc">${name}</li>`).join('');
            const moreText = moreCount > 0 ? `<li class="pl-3 list-disc text-gray-500">and ${moreCount} more...</li>` : '';
            container.innerHTML = `<ul class="space-y-1">${listItems}${moreText}</ul>`;
            container.classList.remove('hidden');
        }

        function updateBulkActionState() {
            const hasSelection = getSelectedEventIds().length > 0;

            const bulkDeleteBtn = document.getElementById('bulkDeleteButton');
            const bulkRestoreBtn = document.getElementById('bulkRestoreButton');
            const bulkPermanentDeleteBtn = document.getElementById('bulkPermanentDeleteButton');

            [bulkDeleteBtn, bulkRestoreBtn, bulkPermanentDeleteBtn].forEach(btn => {
                if (!btn) return;
                btn.disabled = !hasSelection;
                btn.classList.toggle('opacity-50', !hasSelection);
                btn.classList.toggle('cursor-not-allowed', !hasSelection);
            });
        }

        function updateSelectAllCheckbox() {
            const all = Array.from(document.querySelectorAll('.bulk-select-checkbox'));
            const checked = all.filter(cb => cb.checked);
            const selectAll = document.getElementById('selectAllCheckbox');
            if (!selectAll) return;
            selectAll.checked = all.length > 0 && checked.length === all.length;
            selectAll.indeterminate = checked.length > 0 && checked.length < all.length;
            updateBulkActionState();
        }

        function showBulkDeleteModal() {
            const selectedIds = getSelectedEventIds();
            if (selectedIds.length === 0) {
                alert('Please select at least one event to move to Archives.');
                return;
            }

            const names = getSelectedEventNames();
            document.getElementById('bulkDeleteCount').textContent = selectedIds.length;
            renderSelectedNames(names, 'bulkDeleteNames');
            document.getElementById('bulkDeleteModal').classList.remove('hidden');
        }

        function closeBulkDeleteModal() {
            document.getElementById('bulkDeleteModal').classList.add('hidden');
        }

        function submitBulkDelete() {
            const selectedIds = getSelectedEventIds();
            if (selectedIds.length === 0) return;
            document.getElementById('bulkIdsInput').value = selectedIds.join(',');
            document.getElementById('bulkDeleteForm').submit();
        }

        function showBulkRestoreModal() {
            const selectedIds = getSelectedEventIds();
            if (selectedIds.length === 0) {
                alert('Please select at least one event to restore.');
                return;
            }

            const names = getSelectedEventNames();
            document.getElementById('bulkRestoreCount').textContent = selectedIds.length;
            renderSelectedNames(names, 'bulkRestoreNames');
            document.getElementById('bulkRestoreModal').classList.remove('hidden');
        }

        function closeBulkRestoreModal() {
            document.getElementById('bulkRestoreModal').classList.add('hidden');
        }

        function submitBulkRestore() {
            const selectedIds = getSelectedEventIds();
            if (selectedIds.length === 0) return;
            document.getElementById('bulkRestoreIdsInput').value = selectedIds.join(',');
            document.getElementById('bulkRestoreForm').submit();
        }

        function showBulkPermanentDeleteModal() {
            const selectedIds = getSelectedEventIds();
            if (selectedIds.length === 0) {
                alert('Please select at least one event to permanently delete.');
                return;
            }

            const names = getSelectedEventNames();
            document.getElementById('bulkPermanentDeleteCount').textContent = selectedIds.length;
            renderSelectedNames(names, 'bulkPermanentDeleteNames');
            
            // Reset confirmation checkbox
            const confirmCheck = document.getElementById('confirmPermanentDeleteCheck');
            const confirmBtn = document.getElementById('confirmPermanentDeleteBtn');
            if (confirmCheck) {
                confirmCheck.checked = false;
            }
            if (confirmBtn) {
                confirmBtn.disabled = true;
                confirmBtn.classList.add('opacity-50', 'cursor-not-allowed');
            }
            
            document.getElementById('bulkPermanentDeleteModal').classList.remove('hidden');
        }

        function closeBulkPermanentDeleteModal() {
            document.getElementById('bulkPermanentDeleteModal').classList.add('hidden');
        }

        function submitBulkPermanentDelete() {
            const selectedIds = getSelectedEventIds();
            if (selectedIds.length === 0) return;
            document.getElementById('bulkPermanentIdsInput').value = selectedIds.join(',');
            document.getElementById('bulkPermanentDeleteForm').submit();
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const eventTimePickerModal = document.getElementById('eventTimePickerModal');
            const cancelEventModal = document.getElementById('cancelEventModal');
            const restoreModal = document.getElementById('restoreModal');
            const conflictErrorModal = document.getElementById('conflictErrorModal');
            const bulkDeleteModal = document.getElementById('bulkDeleteModal');
            const bulkRestoreModal = document.getElementById('bulkRestoreModal');
            const bulkPermanentDeleteModal = document.getElementById('bulkPermanentDeleteModal');

            if (event.target == eventTimePickerModal) {
                closeEventTimePicker();
            }
            if (event.target == cancelEventModal) {
                closeCancelEventModal();
            }
            if (event.target == restoreModal) {
                closeRestoreModal();
            }
            if (event.target == conflictErrorModal) {
                closeConflictErrorModal();
            }
            if (event.target == bulkDeleteModal) {
                closeBulkDeleteModal();
            }
            if (event.target == bulkRestoreModal) {
                closeBulkRestoreModal();
            }
            if (event.target == bulkPermanentDeleteModal) {
                closeBulkPermanentDeleteModal();
            }
        }

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeEventTimePicker();
    }
});
        
document.addEventListener('DOMContentLoaded', function() {
    initEventDatePicker();
    initEventTimeValidation();

    // Add fade-in animation to table rows
    const tableRows = document.querySelectorAll('tbody tr');
    tableRows.forEach((row, index) => {
        row.style.animationDelay = `${index * 0.05}s`;
        row.classList.add('animate-fade-in');
    });

    // Bulk select handling
    document.querySelectorAll('.bulk-select-checkbox').forEach(checkbox => {
        checkbox.addEventListener('change', () => {
            updateSelectAllCheckbox();
        });
    });

    const selectAll = document.getElementById('selectAllCheckbox');
    if (selectAll) {
        selectAll.addEventListener('change', function() {
            const all = document.querySelectorAll('.bulk-select-checkbox');
            all.forEach(cb => {
                cb.checked = this.checked;
            });
            updateSelectAllCheckbox();
        });
    }

    const bulkDeleteBtn = document.getElementById('bulkDeleteButton');
    if (bulkDeleteBtn) {
        bulkDeleteBtn.addEventListener('click', showBulkDeleteModal);
    }

    const bulkRestoreBtn = document.getElementById('bulkRestoreButton');
    if (bulkRestoreBtn) {
        bulkRestoreBtn.addEventListener('click', showBulkRestoreModal);
    }

    const bulkPermanentDeleteBtn = document.getElementById('bulkPermanentDeleteButton');
    if (bulkPermanentDeleteBtn) {
        bulkPermanentDeleteBtn.addEventListener('click', showBulkPermanentDeleteModal);
    }

    // Permanent delete confirmation checkbox
    const confirmPermanentCheck = document.getElementById('confirmPermanentDeleteCheck');
    const confirmPermanentBtn = document.getElementById('confirmPermanentDeleteBtn');
    
    if (confirmPermanentCheck && confirmPermanentBtn) {
        confirmPermanentCheck.addEventListener('change', function() {
            if (this.checked) {
                confirmPermanentBtn.disabled = false;
                confirmPermanentBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                confirmPermanentBtn.classList.add('hover:from-red-700', 'hover:to-red-800');
            } else {
                confirmPermanentBtn.disabled = true;
                confirmPermanentBtn.classList.add('opacity-50', 'cursor-not-allowed');
                confirmPermanentBtn.classList.remove('hover:from-red-700', 'hover:to-red-800');
            }
        });
    }

    // Ensure the bulk actions button is properly enabled/disabled on load
    updateBulkActionState();

    // Check for events that should be completed every minute
    setInterval(function() {
        // Reload the page to trigger auto-update
        // This ensures events are marked as completed exactly when end time is reached
        window.location.reload();
    }, 60000); // Check every minute

    <?php if ($show_conflict_error_modal): ?>
    showConflictErrorModal();
    <?php endif; ?>
});

// Also update the showBulkPermanentDeleteModal function to reset the checkbox when modal opens
function showBulkPermanentDeleteModal() {
    const selectedIds = getSelectedEventIds();
    if (selectedIds.length === 0) {
        alert('Please select at least one event to permanently delete.');
        return;
    }

    const names = getSelectedEventNames();
    document.getElementById('bulkPermanentDeleteCount').textContent = selectedIds.length;
    renderSelectedNames(names, 'bulkPermanentDeleteNames');
    
    // Reset confirmation checkbox
    const confirmCheck = document.getElementById('confirmPermanentDeleteCheck');
    const confirmBtn = document.getElementById('confirmPermanentDeleteBtn');
    if (confirmCheck) {
        confirmCheck.checked = false;
    }
    if (confirmBtn) {
        confirmBtn.disabled = true;
        confirmBtn.classList.add('opacity-50', 'cursor-not-allowed');
        confirmBtn.classList.remove('hover:from-red-700', 'hover:to-red-800');
    }
    
    document.getElementById('bulkPermanentDeleteModal').classList.remove('hidden');
}

// Also update the closeBulkPermanentDeleteModal function to reset the checkbox when modal closes
function closeBulkPermanentDeleteModal() {
    // Reset confirmation checkbox
    const confirmCheck = document.getElementById('confirmPermanentDeleteCheck');
    const confirmBtn = document.getElementById('confirmPermanentDeleteBtn');
    if (confirmCheck) {
        confirmCheck.checked = false;
    }
    if (confirmBtn) {
        confirmBtn.disabled = true;
        confirmBtn.classList.add('opacity-50', 'cursor-not-allowed');
        confirmBtn.classList.remove('hover:from-red-700', 'hover:to-red-800');
    }
    
    document.getElementById('bulkPermanentDeleteModal').classList.add('hidden');
}

        // Validate threshold inputs
        document.querySelectorAll('input[name="late_threshold"], input[name="early_checkin_minutes"]').forEach(input => {
            input.addEventListener('change', function() {
                let value = parseInt(this.value);
                if (isNaN(value)) {
                    this.value = this.name === 'late_threshold' ? 30 : 60;
                } else if (value < 0) {
                    this.value = 0;
                } else if (value > 60) {
                    this.value = 60;
                }
            });
        });
    </script>
</body>
</html>