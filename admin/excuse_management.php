<?php
// excuse_management.php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
requireAdminLogin();

$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$message = isset($_SESSION['message']) ? $_SESSION['message'] : '';
$error = isset($_SESSION['error']) ? $_SESSION['error'] : '';
unset($_SESSION['message'], $_SESSION['error']);

// Function to mark attendance as excused when excuse is approved
function markAttendanceExcused(PDO $pdo, $excuse_id, $cadet_id, $event_id, $admin_id) {
    $startedTransaction = false;

    try {
        // Check if event exists and is not deleted
        $event_stmt = $pdo->prepare("SELECT id FROM events WHERE id = ? AND deleted_at IS NULL");
        $event_stmt->execute([$event_id]);
        if (!$event_stmt->fetch()) {
            error_log("Event ID {$event_id} not found for excuse #{$excuse_id}");
            return false;
        }

        // Start a new transaction only if not already in one.
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }

        // Check if attendance summary exists
        $check_stmt = $pdo->prepare("
            SELECT id, check_in_status, check_out_status 
            FROM event_attendance_summary 
            WHERE event_id = ? AND cadet_id = ?
            FOR UPDATE
        ");
        $check_stmt->execute([$event_id, $cadet_id]);
        $exists = $check_stmt->fetch(PDO::FETCH_ASSOC);

        $current_time = date('Y-m-d H:i:s');
        $remarks = "Automatically excused via approved excuse request #{$excuse_id} on {$current_time}";

        if ($exists) {
            // Update existing attendance record
            $update_stmt = $pdo->prepare("
                UPDATE event_attendance_summary 
                SET check_in_status = 'excuse',
                    check_out_status = 'excuse',
                    is_late_check_in = 0,
                    is_early_check_out = 0,
                    remarks = CONCAT(IFNULL(remarks, ''), '; ', ?),
                    updated_at = NOW()
                WHERE event_id = ? AND cadet_id = ?
            ");
            $update_result = $update_stmt->execute([$remarks, $event_id, $cadet_id]);
            
            if (!$update_result) {
                throw new Exception("Failed to update attendance summary");
            }
            
            error_log("Updated existing attendance for cadet {$cadet_id} in event {$event_id} to excuse");
        } else {
            // Insert new attendance record
            $insert_stmt = $pdo->prepare("
                INSERT INTO event_attendance_summary 
                (event_id, cadet_id, check_in_status, check_out_status, is_late_check_in, is_early_check_out, remarks, updated_at) 
                VALUES (?, ?, 'excuse', 'excuse', 0, 0, ?, NOW())
            ");
            $insert_result = $insert_stmt->execute([$event_id, $cadet_id, $remarks]);
            
            if (!$insert_result) {
                throw new Exception("Failed to insert attendance summary");
            }
            
            error_log("Created new attendance record for cadet {$cadet_id} in event {$event_id} as excused");
        }

        // Write to attendance audit log
        writeAttendanceAudit($pdo, $event_id, $cadet_id, 'excuse', 
            'Automatically excused due to approved excuse request #' . $excuse_id, 'check_in', $admin_id);
        
        writeAttendanceAudit($pdo, $event_id, $cadet_id, 'excuse', 
            'Automatically excused due to approved excuse request #' . $excuse_id, 'check_out', $admin_id);

        // Log the action in excuse_action_logs
        $log_stmt = $pdo->prepare("
            INSERT INTO excuse_action_logs 
            (excuse_id, user_type, action, performed_by_admin_id, details) 
            VALUES (?, 'system', 'attendance_marked_excused', ?, ?)
        ");
        $log_stmt->execute([
            $excuse_id,
            $admin_id,
            "Attendance automatically marked as excused for event ID: {$event_id}"
        ]);

        // Commit only if this function started the transaction.
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->commit();
        }

        return true;

    } catch (Exception $e) {
        // Rollback only if this function started the transaction.
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Failed to mark attendance as excused: " . $e->getMessage());
        return false;
    }
}

// Helper function to write attendance audit
function writeAttendanceAudit(PDO $pdo, $event_id, $cadet_id, $status, $remarks, $action, $admin_id) {
    try {
        $normalized_status = ($status === 'excuse') ? 'excused' : $status;

        // Check table structure
        $columns = [];
        $stmt = $pdo->query("SHOW COLUMNS FROM event_attendance");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
            $columns[$col['Field']] = true;
        }

        if (empty($columns)) {
            return false;
        }

        // Legacy schema
        if (isset($columns['scan_type'])) {
            $scanType = ($action === 'check_out') ? 'out' : 'in';
            $dummyHash = md5($event_id . $cadet_id . time() . $scanType);
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

            $stmt = $pdo->prepare("
                INSERT INTO event_attendance
                (event_id, cadet_id, scan_type, scan_time, status, remarks, scanned_by_ip, qr_code_hash)
                VALUES (?, ?, ?, NOW(), ?, ?, ?, ?)
            ");
            return $stmt->execute([$event_id, $cadet_id, $scanType, $normalized_status, $remarks, $ip, $dummyHash]);
        }

        // Current schema
        if (!isset($columns['mp_id']) || !isset($columns['check_in_time']) || !isset($columns['attendance_status'])) {
            return false;
        }

        $mp_stmt = $pdo->query("SELECT id FROM mp_accounts ORDER BY id ASC LIMIT 1");
        $mp_id = $mp_stmt->fetchColumn();
        if (!$mp_id) {
            error_log("Attendance audit skipped: no MP account available for event {$event_id}, cadet {$cadet_id}");
            return false;
        }

        $verification_method = isset($columns['verification_method']) ? 'system' : null;
        $qr_verified = isset($columns['qr_code_verified']) ? 1 : null;
        $setCheckoutNow = ($action === 'check_out') ? "NOW()" : "NULL";

        $sql = "
            INSERT INTO event_attendance
            (event_id, cadet_id, mp_id, check_in_time, check_out_time, attendance_status, remarks" .
                (isset($columns['qr_code_verified']) ? ", qr_code_verified" : "") .
                (isset($columns['verification_method']) ? ", verification_method" : "") . ")
            VALUES (?, ?, ?, NOW(), {$setCheckoutNow}, ?, ?" .
                (isset($columns['qr_code_verified']) ? ", ?" : "") .
                (isset($columns['verification_method']) ? ", ?" : "") . ")
            ON DUPLICATE KEY UPDATE
                attendance_status = VALUES(attendance_status),
                remarks = CONCAT(IFNULL(event_attendance.remarks, ''), '; ', VALUES(remarks)),
                check_in_time = COALESCE(event_attendance.check_in_time, NOW())" .
                ($action === 'check_out' ? ",
                check_out_time = NOW()" : "");

        $params = [$event_id, $cadet_id, $mp_id, $normalized_status, $remarks];
        if (isset($columns['qr_code_verified'])) {
            $params[] = $qr_verified;
        }
        if (isset($columns['verification_method'])) {
            $params[] = $verification_method;
        }

        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (Exception $e) {
        error_log("Failed to write attendance audit: " . $e->getMessage());
        return false;
    }
}

// Handle excuse status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_excuse_status'])) {
        $excuse_id = intval($_POST['excuse_id']);
        $status = isset($_POST['status']) ? trim($_POST['status']) : '';
        $remarks = isset($_POST['remarks']) ? trim($_POST['remarks']) : '';
        
        try {
            // Get excuse details before update
            $get_excuse = $pdo->prepare("
                SELECT ce.*, ca.first_name, ca.last_name 
                FROM cadet_excuses ce
                JOIN cadet_accounts ca ON ce.cadet_id = ca.id
                WHERE ce.id = ?
            ");
            $get_excuse->execute([$excuse_id]);
            $excuse = $get_excuse->fetch();
            
            if (!$excuse) {
                throw new Exception("Excuse request not found");
            }
            
            // Start transaction
            $pdo->beginTransaction();
            
            // Update excuse status
            $stmt = $pdo->prepare("UPDATE cadet_excuses SET 
                status = ?, 
                reviewed_by = ?, 
                reviewed_at = NOW(), 
                remarks = CONCAT(IFNULL(remarks, ''), ?) 
                WHERE id = ?");
            
            $admin_remarks = $remarks ? " | Admin remarks: " . $remarks : "";
            
            if (!$stmt->execute([$status, $_SESSION['admin_id'], $admin_remarks, $excuse_id])) {
                throw new Exception("Failed to update excuse status");
            }
            
            // Log the action in excuse_action_logs
            $log_stmt = $pdo->prepare("INSERT INTO excuse_action_logs 
                (excuse_id, user_type, action, performed_by_admin_id, details) 
                VALUES (?, 'admin', ?, ?, ?)");
            $log_stmt->execute([
                $excuse_id, 
                $status, 
                $_SESSION['admin_id'],
                "Status updated to {$status}" . ($remarks ? " with remarks: {$remarks}" : "")
            ]);
            
            // If status is approved and there's an associated event, mark attendance as excused
            if ($status === 'approved' && !empty($excuse['event_id'])) {
                error_log("Attempting to mark attendance as excused for excuse #{$excuse_id}, cadet {$excuse['cadet_id']}, event {$excuse['event_id']}");
                
                $attendance_marked = markAttendanceExcused(
                    $pdo, 
                    $excuse_id, 
                    $excuse['cadet_id'], 
                    $excuse['event_id'], 
                    $_SESSION['admin_id']
                );
                
                if ($attendance_marked) {
                    $_SESSION['message'] = "Excuse request approved and attendance automatically marked as excused for " . 
                                          htmlspecialchars($excuse['first_name'] . ' ' . $excuse['last_name']);
                    error_log("Successfully marked attendance as excused for excuse #{$excuse_id}");
                } else {
                    $_SESSION['message'] = "Excuse request approved but failed to mark attendance automatically. " .
                                          "Please check attendance manually.";
                    error_log("Failed to mark attendance as excused for excuse #{$excuse_id}");
                }
            } else {
                $_SESSION['message'] = "Excuse request has been " . strtoupper($status) . " successfully!";
            }
            
            // Commit transaction
            $pdo->commit();
            
        } catch (Exception $e) {
            // Rollback if transaction is active
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['error'] = "Error: " . $e->getMessage();
            error_log("Excuse update error: " . $e->getMessage());
        }
        
        header('Location: excuse_management.php');
        exit();
    }
    
    // Handle delete action
    if (isset($_POST['delete_excuse'])) {
        $excuse_id = intval($_POST['excuse_id']);
        $permanent = isset($_POST['permanent']) && $_POST['permanent'] == '1';
        
        try {
            if ($permanent) {
                // Permanently delete
                // Get attachment paths to delete files
                $stmt = $pdo->prepare("SELECT attachment_path FROM cadet_excuses WHERE id = ?");
                $stmt->execute([$excuse_id]);
                $excuse = $stmt->fetch();
                
                if ($excuse && !empty($excuse['attachment_path'])) {
                    $attachments = json_decode($excuse['attachment_path'], true);
                    if (is_array($attachments)) {
                        foreach ($attachments as $attachment) {
                            $file_path = '../../uploads/excuses/' . $attachment;
                            if (file_exists($file_path)) {
                                unlink($file_path);
                            }
                        }
                    } else {
                        // Backward compatibility for single attachment
                        $file_path = '../../uploads/excuses/' . $excuse['attachment_path'];
                        if (file_exists($file_path)) {
                            unlink($file_path);
                        }
                    }
                }
                
                // Delete from database
                $stmt = $pdo->prepare("DELETE FROM cadet_excuses WHERE id = ?");
                $stmt->execute([$excuse_id]);
                $_SESSION['message'] = "Excuse request permanently deleted successfully!";
            } else {
                // Soft delete (archive)
                $stmt = $pdo->prepare("UPDATE cadet_excuses SET is_archived = 1, archived_at = NOW() WHERE id = ?");
                $stmt->execute([$excuse_id]);
                $_SESSION['message'] = "Excuse request moved to trash successfully!";
            }
        } catch (Exception $e) {
            $_SESSION['error'] = "Failed to delete excuse request: " . $e->getMessage();
            error_log("Delete error: " . $e->getMessage());
        }
        
        header('Location: excuse_management.php');
        exit();
    }

    // Handle restore action
    if (isset($_POST['restore_excuse'])) {
        $excuse_id = intval($_POST['excuse_id']);

        try {
            $stmt = $pdo->prepare("UPDATE cadet_excuses SET is_archived = 0, archived_at = NULL WHERE id = ?");
            if ($stmt->execute([$excuse_id])) {
                // Log the action
                $log_stmt = $pdo->prepare("INSERT INTO excuse_action_logs 
                    (excuse_id, user_type, action, performed_by_admin_id) 
                    VALUES (?, 'admin', 'restored', ?)");
                $log_stmt->execute([$excuse_id, $_SESSION['admin_id']]);
                
                $_SESSION['message'] = "Excuse request restored from trash successfully!";
            } else {
                $_SESSION['error'] = "Failed to restore excuse request.";
            }
        } catch (Exception $e) {
            $_SESSION['error'] = "Failed to restore excuse request: " . $e->getMessage();
            error_log("Restore error: " . $e->getMessage());
        }

        header('Location: excuse_management.php?show_archived=1');
        exit();
    }

    // Handle bulk restore all (trash)
    if (isset($_POST['bulk_action']) && $_POST['bulk_action'] === 'restore_all') {
        try {
            $excuse_ids = $_POST['excuse_ids'] ?? [];
            if (!is_array($excuse_ids)) {
                $excuse_ids = [];
            }

            $excuse_ids = array_values(array_unique(array_map('intval', $excuse_ids)));
            $excuse_ids = array_values(array_filter($excuse_ids, function ($id) {
                return $id > 0;
            }));

            if (empty($excuse_ids)) {
                $_SESSION['error'] = "Please select at least one archived excuse request to restore.";
                header('Location: excuse_management.php?show_archived=1');
                exit();
            }

            $placeholders = implode(',', array_fill(0, count($excuse_ids), '?'));
            $stmt = $pdo->prepare("SELECT id FROM cadet_excuses WHERE is_archived = 1 AND id IN ($placeholders)");
            $stmt->execute($excuse_ids);
            $archived_excuse_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

            if (empty($archived_excuse_ids)) {
                $_SESSION['error'] = "Selected excuse requests are not available in trash.";
            } else {
                $pdo->beginTransaction();

                $restore_placeholders = implode(',', array_fill(0, count($archived_excuse_ids), '?'));
                $restore_stmt = $pdo->prepare("UPDATE cadet_excuses SET is_archived = 0, archived_at = NULL WHERE id IN ($restore_placeholders) AND is_archived = 1");
                $restore_stmt->execute($archived_excuse_ids);

                foreach ($archived_excuse_ids as $excuse_id) {
                    $log_stmt = $pdo->prepare("INSERT INTO excuse_action_logs 
                        (excuse_id, user_type, action, performed_by_admin_id) 
                        VALUES (?, 'admin', 'restored', ?)");
                    $log_stmt->execute([$excuse_id, $_SESSION['admin_id']]);
                }

                $pdo->commit();
                $restored_count = count($archived_excuse_ids);
                $_SESSION['message'] = "$restored_count excuse requests restored from trash successfully!";
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['error'] = "Failed to restore archived excuse requests: " . $e->getMessage();
            error_log("Bulk restore error: " . $e->getMessage());
        }

        header('Location: excuse_management.php?show_archived=1');
        exit();
    }
    
    // Handle bulk actions
    if (isset($_POST['bulk_action']) && $_POST['bulk_action'] === 'update_status') {
        $bulk_status = $_POST['bulk_status'];
        $excuse_ids = $_POST['excuse_ids'] ?? [];
        
        if (empty($excuse_ids)) {
            $_SESSION['error'] = "No excuses selected";
            header('Location: excuse_management.php');
            exit();
        }
        
        $success_count = 0;
        $fail_count = 0;
        $attendance_marked_count = 0;
        $errors = [];
        
        // Start transaction
        $pdo->beginTransaction();
        
        try {
            foreach ($excuse_ids as $excuse_id) {
                $excuse_id = intval($excuse_id);
                
                // Get excuse details first
                $get_excuse = $pdo->prepare("
                    SELECT ce.*, ca.first_name, ca.last_name 
                    FROM cadet_excuses ce
                    JOIN cadet_accounts ca ON ce.cadet_id = ca.id
                    WHERE ce.id = ?
                ");
                $get_excuse->execute([$excuse_id]);
                $excuse = $get_excuse->fetch();
                
                if (!$excuse) {
                    $fail_count++;
                    $errors[] = "Excuse #{$excuse_id} not found";
                    continue;
                }
                
                // Update excuse status
                $stmt = $pdo->prepare("UPDATE cadet_excuses SET 
                    status = ?, reviewed_by = ?, reviewed_at = NOW() 
                    WHERE id = ?");
                
                if (!$stmt->execute([$bulk_status, $_SESSION['admin_id'], $excuse_id])) {
                    $fail_count++;
                    $errors[] = "Failed to update excuse #{$excuse_id}";
                    continue;
                }
                
                // Log the action
                $log_stmt = $pdo->prepare("INSERT INTO excuse_action_logs 
                    (excuse_id, user_type, action, performed_by_admin_id) 
                    VALUES (?, 'admin', ?, ?)");
                $log_stmt->execute([$excuse_id, $bulk_status, $_SESSION['admin_id']]);
                
                // If bulk approving and event exists, mark attendance as excused
                if ($bulk_status === 'approved' && !empty($excuse['event_id'])) {
                    error_log("Bulk approving excuse #{$excuse_id} for event {$excuse['event_id']}");
                    
                    $attendance_marked = markAttendanceExcused(
                        $pdo, 
                        $excuse_id, 
                        $excuse['cadet_id'], 
                        $excuse['event_id'], 
                        $_SESSION['admin_id']
                    );
                    
                    if ($attendance_marked) {
                        $attendance_marked_count++;
                        error_log("Successfully marked attendance for bulk approved excuse #{$excuse_id}");
                    } else {
                        error_log("Failed to mark attendance for bulk approved excuse #{$excuse_id}");
                    }
                }
                
                $success_count++;
            }
            
            // Commit transaction
            $pdo->commit();
            
            if ($success_count > 0) {
                $message = "$success_count excuse requests updated to " . strtoupper($bulk_status) . " successfully!";
                if ($attendance_marked_count > 0) {
                    $message .= " $attendance_marked_count attendance records automatically marked as excused.";
                }
                $_SESSION['message'] = $message;
            }
            if ($fail_count > 0) {
                $_SESSION['error'] = "$fail_count requests failed to update. " . implode("; ", $errors);
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['error'] = "Bulk update failed: " . $e->getMessage();
            error_log("Bulk update error: " . $e->getMessage());
        }
        
        header('Location: excuse_management.php');
        exit();
    }
    
    // Handle bulk delete
    if (isset($_POST['bulk_action']) && $_POST['bulk_action'] === 'delete') {
        $excuse_ids = $_POST['excuse_ids'] ?? [];
        $permanent = isset($_POST['permanent_delete']) && $_POST['permanent_delete'] == '1';
        
        if (empty($excuse_ids)) {
            $_SESSION['error'] = "No excuses selected";
            header('Location: excuse_management.php');
            exit();
        }
        
        $success_count = 0;
        $fail_count = 0;
        $errors = [];
        
        foreach ($excuse_ids as $excuse_id) {
            try {
                $excuse_id = intval($excuse_id);
                
                if ($permanent) {
                    // Get attachment paths to delete files
                    $stmt = $pdo->prepare("SELECT attachment_path FROM cadet_excuses WHERE id = ?");
                    $stmt->execute([$excuse_id]);
                    $excuse = $stmt->fetch();
                    
                    if ($excuse && !empty($excuse['attachment_path'])) {
                        $attachments = json_decode($excuse['attachment_path'], true);
                        if (is_array($attachments)) {
                            foreach ($attachments as $attachment) {
                                $file_path = '../../uploads/excuses/' . $attachment;
                                if (file_exists($file_path)) {
                                    unlink($file_path);
                                }
                            }
                        } else {
                            $file_path = '../../uploads/excuses/' . $excuse['attachment_path'];
                            if (file_exists($file_path)) {
                                unlink($file_path);
                            }
                        }
                    }
                    
                    $stmt = $pdo->prepare("DELETE FROM cadet_excuses WHERE id = ?");
                    $stmt->execute([$excuse_id]);
                } else {
                    $stmt = $pdo->prepare("UPDATE cadet_excuses SET is_archived = 1, archived_at = NOW() WHERE id = ?");
                    $stmt->execute([$excuse_id]);
                }
                $success_count++;
            } catch (Exception $e) {
                $fail_count++;
                $errors[] = "Excuse #{$excuse_id}: " . $e->getMessage();
                error_log("Delete error for excuse ID {$excuse_id}: " . $e->getMessage());
            }
        }
        
        if ($success_count > 0) {
            $action_type = $permanent ? "permanently deleted" : "moved to trash";
            $_SESSION['message'] = "$success_count excuse requests $action_type successfully!";
        }
        if ($fail_count > 0) {
            $_SESSION['error'] = "$fail_count requests failed to delete. " . implode("; ", $errors);
        }
        
        header('Location: excuse_management.php');
        exit();
    }
}

// Get stats
try {
    $total_pending = $pdo->query("SELECT COUNT(*) FROM cadet_excuses WHERE status = 'pending' AND (is_archived IS NULL OR is_archived = 0)")->fetchColumn();
} catch (Exception $e) {
    $total_pending = 0;
}

try {
    $approved_today = $pdo->query("
        SELECT COUNT(*) FROM cadet_excuses 
        WHERE DATE(created_at) = CURDATE() 
        AND status = 'approved'
        AND (is_archived IS NULL OR is_archived = 0)
    ")->fetchColumn();
} catch (Exception $e) {
    $approved_today = 0;
}

try {
    $total_excuses = $pdo->query("
        SELECT COUNT(*) FROM cadet_excuses 
        WHERE is_archived IS NULL OR is_archived = 0
    ")->fetchColumn();
} catch (Exception $e) {
    $total_excuses = 0;
}

try {
    $archived_count = $pdo->query("
        SELECT COUNT(*) FROM cadet_excuses 
        WHERE is_archived = 1
    ")->fetchColumn();
} catch (Exception $e) {
    $archived_count = 0;
}

// Get courses and platoons for filters
$courses = [];
try {
    $courses = $pdo->query("SELECT DISTINCT course FROM cadet_accounts WHERE course IS NOT NULL ORDER BY course")->fetchAll();
} catch (Exception $e) {
    $courses = [];
}

$platoons = [];
try {
    $platoons = $pdo->query("SELECT DISTINCT platoon FROM cadet_accounts WHERE platoon IS NOT NULL ORDER BY platoon")->fetchAll();
} catch (Exception $e) {
    $platoons = [];
}

$companies = [];
try {
    $companies = $pdo->query("SELECT DISTINCT company FROM cadet_accounts WHERE company IS NOT NULL ORDER BY company")->fetchAll();
} catch (Exception $e) {
    $companies = [];
}

// Get events for filter
$events = [];
try {
    $events = $pdo->query("SELECT id, event_name, event_date FROM events WHERE status != 'cancelled' ORDER BY event_date DESC")->fetchAll();
} catch (Exception $e) {
    $events = [];
}

// Determine if showing archived
$show_archived = isset($_GET['show_archived']) && $_GET['show_archived'] == '1';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Excuse Management | ROTC Command Center</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #1e3a5f;
            --secondary: #2d5a7a;
            --accent: #c49a6c;
            --success: #2e7d32;
            --warning: #b76e1e;
            --danger: #b71c1c;
            --info: #0d47a1;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #e9edf2 100%);
        }
        
        .header-font {
            font-family: 'Space Grotesk', sans-serif;
        }
        
        .military-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border-radius: 16px;
        }
        
        .status-badge {
            padding: 6px 14px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0.5px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-transform: uppercase;
            border: 1px solid transparent;
        }
        
        .status-pending {
            background: linear-gradient(135deg, #fff3e0 0%, #ffe0b2 100%);
            color: #b76e1e;
            border-color: #ffb74d;
        }
        
        .status-approved {
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
            color: #2e7d32;
            border-color: #81c784;
        }
        
        .status-denied {
            background: linear-gradient(135deg, #ffebee 0%, #ffcdd2 100%);
            color: #b71c1c;
            border-color: #e57373;
        }
        
        .status-archived {
            background: linear-gradient(135deg, #e0e0e0 0%, #bdbdbd 100%);
            color: #424242;
            border-color: #9e9e9e;
        }
        
        .filter-section {
            background: white;
            border-radius: 12px;
            padding: 20px;
            border: 1px solid #e0e7ff;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        
        .table-container {
            max-height: 700px;
            overflow-y: auto;
            border-radius: 12px;
            scrollbar-width: thin;
            scrollbar-color: var(--primary) #e0e0e0;
        }
        
        .table-container::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        
        .table-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        
        .table-container::-webkit-scrollbar-thumb {
            background: var(--primary);
            border-radius: 10px;
        }
        
        .table-container::-webkit-scrollbar-thumb:hover {
            background: var(--primary);
        }
        
        .excuse-card {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border-left: 4px solid transparent;
        }
        
        .excuse-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 24px rgba(0, 0, 0, 0.1);
            border-left-color: var(--accent);
        }
        
        .excuse-card.archived {
            background-color: #f5f5f5;
            opacity: 0.8;
        }
        
        .excuse-card.archived:hover {
            opacity: 1;
        }
        
        .stat-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border-radius: 16px;
            padding: 24px;
            border: 1px solid #e2e8f0;
            transition: all 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
        }
        
        .modal-content {
            animation: modalSlideIn 0.3s ease-out;
        }
        
        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .file-preview {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border: 2px dashed #cbd5e1;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
        }
        
        .military-btn {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary) 100%);
            color: white;
            padding: 12px 24px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s;
            border: 1px solid rgba(255,255,255,0.2);
        }
        
        .military-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 16px rgba(30, 58, 95, 0.3);
        }
        
        .filter-tag {
            background: #f1f5f9;
            border-radius: 20px;
            padding: 4px 12px;
            font-size: 12px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            color: #475569;
        }
        
        .filter-tag i {
            color: var(--primary);
        }
        
        .nav-tabs {
            border-bottom: 2px solid #e2e8f0;
            display: flex;
            gap: 4px;
            padding: 0 16px;
        }
        
        .nav-tab {
            padding: 12px 24px;
            font-weight: 600;
            color: #64748b;
            position: relative;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .nav-tab.active {
            color: var(--primary);
        }
        
        .nav-tab.active::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary), var(--accent));
            border-radius: 3px 3px 0 0;
        }
        
        .nav-tab:hover:not(.active) {
            color: var(--primary);
            background: rgba(45, 90, 122, 0.05);
            border-radius: 8px 8px 0 0;
        }
        
        .priority-high {
            background: #fee2e2;
            color: #991b1b;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .priority-medium {
            background: #fef3c7;
            color: #92400e;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .priority-low {
            background: #dcfce7;
            color: #166534;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .attachment-preview {
            max-width: 100%;
            max-height: 200px;
            object-fit: contain;
            border-radius: 8px;
            cursor: pointer;
            transition: transform 0.2s;
        }
        
        .attachment-preview:hover {
            transform: scale(1.02);
        }
        
        .empty-state {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-radius: 16px;
            padding: 48px 24px;
            text-align: center;
        }
        
        @keyframes pulse-ring {
            0% {
                transform: scale(0.95);
                box-shadow: 0 0 0 0 rgba(30, 58, 95, 0.7);
            }
            70% {
                transform: scale(1);
                box-shadow: 0 0 0 10px rgba(30, 58, 95, 0);
            }
            100% {
                transform: scale(0.95);
                box-shadow: 0 0 0 0 rgba(30, 58, 95, 0);
            }
        }
        
        .pulse {
            animation: pulse-ring 2s infinite;
        }
        
        .badge-cadet {
            background: #dbeafe;
            color: #1e40af;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
        }
        
        .event-badge {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .event-warning {
            background: #fef3c7;
            color: #92400e;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .action-button {
            transition: all 0.2s;
        }
        
        .action-button:hover {
            transform: translateY(-2px);
        }
        
        .delete-button {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
        }
        
        .delete-button:hover {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
        }

        .status-dropdown {
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.2s;
            cursor: pointer;
            background-color: white;
        }
        
        .status-dropdown:hover {
            border-color: var(--primary);
        }
        
        .status-dropdown.pending {
            color: #b76e1e;
            background-color: #fff3e0;
        }
        
        .status-dropdown.approved {
            color: #2e7d32;
            background-color: #e8f5e9;
        }
        
        .status-dropdown.denied {
            color: #b71c1c;
            background-color: #ffebee;
        }
        
        .status-dropdown:focus {
            outline: none;
            border-color: var(--primary);
            ring: 2px solid var(--primary);
        }

        /* Multiple attachments gallery styles */
        .attachment-gallery {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 5px;
        }
        
        .attachment-thumbnail {
            width: 50px;
            height: 50px;
            border-radius: 8px;
            object-fit: cover;
            border: 2px solid #e2e8f0;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .attachment-thumbnail:hover {
            transform: scale(1.1);
            border-color: var(--primary);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .attachment-count-badge {
            background-color: var(--primary);
            color: white;
            border-radius: 16px;
            padding: 2px 8px;
            font-size: 11px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .modal-gallery {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 16px;
            margin-top: 16px;
        }
        
        .modal-gallery-item {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            overflow: hidden;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .modal-gallery-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 16px rgba(0,0,0,0.1);
        }
        
        .modal-gallery-item img {
            width: 100%;
            height: 150px;
            object-fit: cover;
        }
        
        .modal-gallery-item .filename {
            padding: 8px;
            font-size: 11px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .auto-excused-badge {
            background: linear-gradient(135deg, #8b5cf6 0%, #6d28d9 100%);
            color: white;
            padding: 4px 8px;
            border-radius: 16px;
            font-size: 10px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-left: 8px;
        }

        .success-message {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            color: white;
            padding: 12px 16px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 16px;
        }
    </style>
</head>
<body class="bg-gray-50">
    <?php include 'dashboard_header.php'; ?>
    
    <!-- Toast Container -->
    <div id="toastContainer" class="fixed top-4 right-4 z-9999 space-y-2"></div>
    
    <div class="main-content ml-64 min-h-screen transition-all duration-300">
        <!-- Hero Header -->
        <div class="bg-[#213656] px-8 py-8 mb-8">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <div class="w-16 h-16 rounded-2xl bg-white/10 backdrop-blur-lg flex items-center justify-center border border-white/20">
                        <i class="fas fa-file-signature text-3xl text-white"></i>
                    </div>
                    <div>
                        <h1 class="text-3xl header-font font-bold text-white flex items-center gap-3">
                        Excuse Management
                        </h1>
                        <p class="text-blue-100 mt-1 flex items-center gap-2">
                            <i class="fas fa-shield-alt"></i>
                            Review, approve, deny, and manage excuse requests from cadets
                        </p>
                    </div>
                </div>
                <div class="flex gap-3">
                    <div class="bg-white/10 backdrop-blur-lg rounded-lg px-4 py-2 border border-white/20">
                        <span class="text-white text-sm">Today's Date</span>
                        <p class="text-white font-semibold text-lg"><?php echo date('F d, Y'); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Quick Stats -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mt-8">
                <div class="bg-white/10 backdrop-blur-lg rounded-xl p-5 border border-white/20">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-blue-100 text-sm">Pending Review</p>
                            <p class="text-white text-2xl font-bold mt-1"><?php echo $total_pending; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-yellow-400/20 flex items-center justify-center">
                            <i class="fas fa-clock text-yellow-300 text-xl"></i>
                        </div>
                    </div>
                    <span class="text-xs text-blue-200 mt-2 block">Awaiting your action</span>
                </div>
                
                <div class="bg-white/10 backdrop-blur-lg rounded-xl p-5 border border-white/20">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-blue-100 text-sm">Approved Today</p>
                            <p class="text-white text-2xl font-bold mt-1"><?php echo $approved_today; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-green-400/20 flex items-center justify-center">
                            <i class="fas fa-check-circle text-green-300 text-xl"></i>
                        </div>
                    </div>
                    <span class="text-xs text-blue-200 mt-2 block">+<?php echo $approved_today; ?> since midnight</span>
                </div>
                
                <div class="bg-white/10 backdrop-blur-lg rounded-xl p-5 border border-white/20">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-blue-100 text-sm">Total Excuses</p>
                            <p class="text-white text-2xl font-bold mt-1"><?php echo $total_excuses; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-blue-400/20 flex items-center justify-center">
                            <i class="fas fa-file-alt text-blue-300 text-xl"></i>
                        </div>
                    </div>
                    <span class="text-xs text-blue-200 mt-2 block">Active records</span>
                </div>
                
                <div class="bg-white/10 backdrop-blur-lg rounded-xl p-5 border border-white/20">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-blue-100 text-sm">In Trash</p>
                            <p class="text-white text-2xl font-bold mt-1"><?php echo $archived_count; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-gray-400/20 flex items-center justify-center">
                            <i class="fas fa-trash-alt text-gray-300 text-xl"></i>
                        </div>
                    </div>
                    <span class="text-xs text-blue-200 mt-2 block">Archived records</span>
                </div>
            </div>
        </div>
        
        <main class="px-8 pb-12">
            <?php if ($message): ?>
                <div class="mb-6 animate-fade-in">
                    <div class="bg-gradient-to-r from-green-50 to-emerald-50 border border-green-200 rounded-xl p-4 flex items-center gap-3 shadow-lg">
                        <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center">
                            <i class="fas fa-check-circle text-green-600 text-xl"></i>
                        </div>
                        <div class="flex-1">
                            <p class="text-green-800 font-medium"><?php echo htmlspecialchars($message); ?></p>
                        </div>
                        <button onclick="this.parentElement.remove()" class="text-green-600 hover:text-green-800">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="mb-6 animate-fade-in">
                    <div class="bg-gradient-to-r from-red-50 to-rose-50 border border-red-200 rounded-xl p-4 flex items-center gap-3 shadow-lg">
                        <div class="w-10 h-10 rounded-full bg-red-100 flex items-center justify-center">
                            <i class="fas fa-exclamation-circle text-red-600 text-xl"></i>
                        </div>
                        <div class="flex-1">
                            <p class="text-red-800 font-medium"><?php echo htmlspecialchars($error); ?></p>
                        </div>
                        <button onclick="this.parentElement.remove()" class="text-red-600 hover:text-red-800">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- View Toggle -->
            <div class="mb-4 flex justify-end">
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-1 flex gap-1">
                    <a href="excuse_management.php<?php echo isset($_GET['show_archived']) ? '?' . http_build_query(array_diff_key($_GET, ['show_archived' => ''])) : ''; ?>" 
                       class="px-4 py-2 rounded-md text-sm font-medium transition-all <?php echo !$show_archived ? 'bg-[#1e3a5f] text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">
                        <i class="fas fa-list mr-2"></i>Active Excuses
                    </a>
                    <a href="excuse_management.php?show_archived=1<?php echo isset($_GET) && !empty($_GET) ? '&' . http_build_query(array_diff_key($_GET, ['show_archived' => ''])) : ''; ?>" 
                       class="px-4 py-2 rounded-md text-sm font-medium transition-all <?php echo $show_archived ? 'bg-[#1e3a5f] text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">
                        <i class="fas fa-trash-alt mr-2"></i>Trash (<?php echo $archived_count; ?>)
                    </a>
                </div>
            </div>
            
            <!-- Advanced Filter Section - Hide when viewing archived -->
            <?php if (!$show_archived): ?>
            <div class="bg-white rounded-xl shadow-lg border border-gray-200 overflow-hidden mb-6">
                <div class="p-6 border-b border-gray-200 bg-white">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                            <i class="fas fa-filter text-[#1e3a5f]"></i>
                            Filter Excuse Requests
                        </h3>
                        <div class="flex items-center gap-2">
                            <span class="filter-tag">
                                <i class="fas fa-sliders-h"></i>
                                Active Filters: <span id="activeFilterCount" class="font-bold">0</span>
                            </span>
                            <button onclick="resetAllFilters()" class="text-sm text-gray-500 hover:text-gray-700 flex items-center gap-1">
                                <i class="fas fa-undo-alt"></i>
                                Reset All
                            </button>
                        </div>
                    </div>
                    
                    <form id="filterForm" method="GET" action="excuse_management.php">
                        <div class="grid grid-cols-1 lg:grid-cols-4 gap-4">
                            <!-- Search by Name -->
                            <div class="col-span-1 lg:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-search text-gray-400 mr-1"></i>
                                    Search by Cadet Name
                                </label>
                                <div class="relative">
                                    <input type="text" name="search" id="searchName" 
                                           placeholder="Enter cadet name..."
                                           value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>"
                                           class="w-full pl-12 pr-4 py-3 border-2 border-gray-200 rounded-xl focus:border-[#1e3a5f] focus:ring-2 focus:ring-[#1e3a5f]/20 transition-all text-sm">
                                    <div class="absolute left-4 top-1/2 transform -translate-y-1/2 text-gray-400">
                                        <i class="fas fa-user"></i>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Platoon Filter -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-flag text-gray-400 mr-1"></i>
                                    Platoon
                                </label>
                                <select name="platoon" id="filterPlatoon" class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-[#1e3a5f] focus:ring-2 focus:ring-[#1e3a5f]/20 transition-all text-sm bg-white">
                                    <option value="">All Platoons</option>
                                    <?php foreach ($platoons as $p): ?>
                                        <option value="<?php echo htmlspecialchars($p['platoon']); ?>" <?php echo (isset($_GET['platoon']) && $_GET['platoon'] == $p['platoon']) ? 'selected' : ''; ?>>
                                            Platoon <?php echo htmlspecialchars($p['platoon']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <!-- Company Filter -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-building text-gray-400 mr-1"></i>
                                    Company
                                </label>
                                <select name="company" id="filterCompany" class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-[#1e3a5f] focus:ring-2 focus:ring-[#1e3a5f]/20 transition-all text-sm bg-white">
                                    <option value="">All Companies</option>
                                    <?php foreach ($companies as $c): ?>
                                        <option value="<?php echo htmlspecialchars($c['company']); ?>" <?php echo (isset($_GET['company']) && $_GET['company'] == $c['company']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($c['company']); ?> Company
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mt-4">
                            <!-- Event Filter -->
                            <?php if (!empty($events)): ?>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-calendar-alt text-gray-400 mr-1"></i>
                                    Event
                                </label>
                                <select name="event_id" id="filterEvent" class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-[#1e3a5f] focus:ring-2 focus:ring-[#1e3a5f]/20 transition-all text-sm bg-white">
                                    <option value="">All Events</option>
                                    <?php foreach ($events as $e): ?>
                                        <option value="<?php echo $e['id']; ?>" <?php echo (isset($_GET['event_id']) && $_GET['event_id'] == $e['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($e['event_name']); ?> (<?php echo date('M d, Y', strtotime($e['event_date'])); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Status Filter -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-circle text-gray-400 mr-1"></i>
                                    Status
                                </label>
                                <select name="status" id="filterStatus" class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-[#1e3a5f] focus:ring-2 focus:ring-[#1e3a5f]/20 transition-all text-sm bg-white">
                                    <option value="">All Status</option>
                                    <option value="pending" <?php echo (isset($_GET['status']) && $_GET['status'] == 'pending') ? 'selected' : ''; ?>>Pending</option>
                                    <option value="approved" <?php echo (isset($_GET['status']) && $_GET['status'] == 'approved') ? 'selected' : ''; ?>>Approved</option>
                                    <option value="denied" <?php echo (isset($_GET['status']) && $_GET['status'] == 'denied') ? 'selected' : ''; ?>>Denied</option>
                                </select>
                            </div>
                            
                            <!-- Course Filter -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-graduation-cap text-gray-400 mr-1"></i>
                                    Course
                                </label>
                                <select name="course" id="filterCourse" class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-[#1e3a5f] focus:ring-2 focus:ring-[#1e3a5f]/20 transition-all text-sm bg-white">
                                    <option value="">All Courses</option>
                                    <?php foreach ($courses as $c): ?>
                                        <option value="<?php echo htmlspecialchars($c['course']); ?>" <?php echo (isset($_GET['course']) && $_GET['course'] == $c['course']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($c['course']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <!-- Date Range Filter -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-calendar-alt text-gray-400 mr-1"></i>
                                    From Date
                                </label>
                                <input type="date" name="date_from" id="dateFrom" value="<?php echo isset($_GET['date_from']) ? htmlspecialchars($_GET['date_from']) : ''; ?>" 
                                       class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-[#1e3a5f] focus:ring-2 focus:ring-[#1e3a5f]/20 transition-all text-sm">
                            </div>
                            
                            <!-- Attachment Filter -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-paperclip text-gray-400 mr-1"></i>
                                    Attachments
                                </label>
                                <select name="attachment" id="filterAttachment" class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-[#1e3a5f] focus:ring-2 focus:ring-[#1e3a5f]/20 transition-all text-sm bg-white">
                                    <option value="">All</option>
                                    <option value="with" <?php echo (isset($_GET['attachment']) && $_GET['attachment'] == 'with') ? 'selected' : ''; ?>>With Attachments</option>
                                    <option value="without" <?php echo (isset($_GET['attachment']) && $_GET['attachment'] == 'without') ? 'selected' : ''; ?>>Without Attachments</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="flex justify-end mt-4 gap-2">
                            <button type="submit" class="px-6 py-2.5 bg-[#1e3a5f] text-white rounded-lg hover:bg-[#2d5a7a] transition-all flex items-center gap-2">
                                <i class="fas fa-search"></i>
                                Apply Filters
                            </button>
                            <a href="excuse_management.php" class="px-6 py-2.5 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-all">
                                Clear
                            </a>
                        </div>
                    </form>
                    
                    <!-- Active Filters Display -->
                    <div id="activeFilters" class="mt-4 flex flex-wrap gap-2"></div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Excuses Table -->
            <div class="bg-white rounded-xl shadow-lg border border-gray-200 overflow-hidden">
                <div class="table-container">
                    <table class="w-full" id="excusesTable">
                        <thead class="bg-gray-50 sticky top-0 z-10">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                    <div class="flex items-center gap-2">
                                        <input type="checkbox" id="selectAll" class="w-4 h-4 rounded border-gray-300 text-[#1e3a5f] focus:ring-[#1e3a5f]">
                                        <span>Name</span>
                                    </div>
                                </th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Type / Reason</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Event</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Company & Platoon</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Date Filed</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Attachments</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200" id="tableBody">
                            <?php
                            // Pagination
                            $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
                            $limit = 15;
                            $offset = ($page - 1) * $limit;
                            
                            // Build query with filters
                            $search = isset($_GET['search']) ? "%{$_GET['search']}%" : '%%';
                            $platoon = isset($_GET['platoon']) && $_GET['platoon'] !== '' ? $_GET['platoon'] : null;
                            $company = isset($_GET['company']) && $_GET['company'] !== '' ? $_GET['company'] : null;
                            $status = isset($_GET['status']) && $_GET['status'] !== '' ? $_GET['status'] : null;
                            $course = isset($_GET['course']) && $_GET['course'] !== '' ? $_GET['course'] : null;
                            $event_id = isset($_GET['event_id']) && $_GET['event_id'] !== '' ? $_GET['event_id'] : null;
                            $date_from = isset($_GET['date_from']) ? $_GET['date_from'] : null;
                            $date_to = isset($_GET['date_to']) ? $_GET['date_to'] : null;
                            $attachment = isset($_GET['attachment']) ? $_GET['attachment'] : null;
                            
                            // Build cadet query
                            $query = "SELECT 
                                ce.*, 
                                ca.first_name, ca.last_name, ca.middle_name, ca.username,
                                ca.platoon, ca.company, ca.course,
                                CONCAT(ca.first_name, ' ', ca.last_name) as full_name,
                                e.id as event_id,
                                e.event_name,
                                e.event_date,
                                (SELECT COUNT(*) FROM event_attendance_summary WHERE event_id = ce.event_id AND cadet_id = ce.cadet_id) as has_attendance
                            FROM cadet_excuses ce
                            JOIN cadet_accounts ca ON ce.cadet_id = ca.id
                            LEFT JOIN events e ON ce.event_id = e.id
                            WHERE 1=1";
                            
                            // Add archived filter based on view
                            if ($show_archived) {
                                $query .= " AND ce.is_archived = 1";
                            } else {
                                $query .= " AND (ce.is_archived IS NULL OR ce.is_archived = 0)";
                            }
                            
                            $params = [];
                            
                            if ($search !== '%%') {
                                $query .= " AND (ca.first_name LIKE ? OR ca.last_name LIKE ? OR CONCAT(ca.first_name, ' ', ca.last_name) LIKE ?)";
                                $params[] = $search;
                                $params[] = $search;
                                $params[] = $search;
                            }
                            if ($platoon) {
                                $query .= " AND ca.platoon = ?";
                                $params[] = $platoon;
                            }
                            if ($company) {
                                $query .= " AND ca.company = ?";
                                $params[] = $company;
                            }
                            if ($course) {
                                $query .= " AND ca.course = ?";
                                $params[] = $course;
                            }
                            if ($event_id) {
                                $query .= " AND ce.event_id = ?";
                                $params[] = $event_id;
                            }
                            if ($status && !$show_archived) {
                                $query .= " AND ce.status = ?";
                                $params[] = $status;
                            }
                            if ($date_from) {
                                $query .= " AND DATE(ce.created_at) >= ?";
                                $params[] = $date_from;
                            }
                            if ($date_to) {
                                $query .= " AND DATE(ce.created_at) <= ?";
                                $params[] = $date_to;
                            }
                            if ($attachment === 'with') {
                                $query .= " AND ce.attachment_path IS NOT NULL AND ce.attachment_path != '' AND ce.attachment_path != 'null' AND ce.attachment_path != '[]'";
                            } elseif ($attachment === 'without') {
                                $query .= " AND (ce.attachment_path IS NULL OR ce.attachment_path = '' OR ce.attachment_path = 'null' OR ce.attachment_path = '[]')";
                            }
                            
                            // Add pagination
                            $query .= " ORDER BY ce.created_at DESC LIMIT ? OFFSET ?";
                            
                            $stmt = $pdo->prepare($query);
                            
                            // Bind parameters
                            $param_index = 1;
                            foreach ($params as $param) {
                                $stmt->bindValue($param_index++, $param);
                            }
                            $stmt->bindValue($param_index++, $limit, PDO::PARAM_INT);
                            $stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);
                            
                            $stmt->execute();
                            $excuses = $stmt->fetchAll();
                                            
                            if (empty($excuses)): ?>
                                <tr>
                                    <td colspan="8" class="px-6 py-16">
                                        <div class="empty-state">
                                            <div class="mx-auto w-24 h-24 mb-6 rounded-full bg-gradient-to-br from-gray-100 to-gray-200 flex items-center justify-center">
                                                <i class="fas fa-file-signature text-gray-400 text-4xl"></i>
                                            </div>
                                            <h3 class="text-xl font-semibold text-gray-900 mb-2">
                                                <?php echo $show_archived ? 'No Excuses in Trash' : 'No Excuse Requests Found'; ?>
                                            </h3>
                                            <p class="text-gray-600 max-w-md mx-auto mb-8">
                                                <?php echo $show_archived 
                                                    ? 'The trash is empty. Deleted excuses will appear here.' 
                                                    : 'No excuse requests match your current filters. Try adjusting your search criteria or clear filters to see all requests.'; ?>
                                            </p>
                                            <?php if (!$show_archived): ?>
                                            <button onclick="resetAllFilters()" class="inline-flex items-center gap-2 px-6 py-3 bg-[#1e3a5f] text-white rounded-xl hover:bg-[#2d5a7a] transition-all">
                                                <i class="fas fa-undo-alt"></i>
                                                Clear All Filters
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($excuses as $excuse): 
                                    // Parse attachment paths
                                    $attachments = [];
                                    $attachment_count = 0;
                                    if (!empty($excuse['attachment_path'])) {
                                        $decoded = json_decode($excuse['attachment_path'], true);
                                        if (is_array($decoded)) {
                                            $attachments = $decoded;
                                            $attachment_count = count($attachments);
                                        } elseif (is_string($excuse['attachment_path']) && $excuse['attachment_path'] !== 'null' && $excuse['attachment_path'] !== '') {
                                            // Backward compatibility for single attachment
                                            $attachments = [$excuse['attachment_path']];
                                            $attachment_count = 1;
                                        }
                                    }
                                ?>
                                    <tr class="excuse-card hover:bg-gray-50/50 transition-all <?php echo $excuse['is_archived'] ? 'archived' : ''; ?>" data-excuse-id="<?php echo $excuse['id']; ?>">
                                        <td class="px-6 py-4">
                                            <div class="flex items-start gap-3">
                                                <input type="checkbox" class="row-checkbox w-4 h-4 mt-2 rounded border-gray-300 text-[#1e3a5f] focus:ring-[#1e3a5f]" value="<?php echo $excuse['id']; ?>" <?php echo (!$show_archived && $excuse['is_archived']) ? 'disabled' : ''; ?>>
                                                <div>
                                                    <div class="flex items-center gap-2">
                                                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-[#1e3a5f] to-[#2d5a7a] flex items-center justify-center text-white font-semibold text-sm shadow-lg">
                                                            <?php echo strtoupper(substr($excuse['first_name'], 0, 1) . substr($excuse['last_name'], 0, 1)); ?>
                                                        </div>
                                                        <div>
                                                            <div class="font-semibold text-gray-900">
                                                                <?php echo htmlspecialchars($excuse['first_name'] . ' ' . $excuse['last_name']); ?>
                                                                <?php if (!$show_archived && $excuse['status'] === 'approved' && !empty($excuse['event_id']) && $excuse['has_attendance'] == 0): ?>
                                                                    <span class="auto-excused-badge" title="Attendance will be marked as excused upon approval">
                                                                        <i class="fas fa-clock"></i> Pending Attendance
                                                                    </span>
                                                                <?php elseif (!$show_archived && $excuse['status'] === 'approved' && !empty($excuse['event_id']) && $excuse['has_attendance'] > 0): ?>
                                                                    <span class="auto-excused-badge" title="Attendance marked as excused">
                                                                        <i class="fas fa-check"></i> Excused
                                                                    </span>
                                                                <?php endif; ?>
                                                            </div>
                                                            <div class="flex items-center gap-2 mt-1">
                                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-700">
                                                                    <i class="fas fa-user-graduate mr-1"></i>
                                                                    CADET
                                                                </span>
                                                                <span class="text-xs text-gray-500">
                                                                    @<?php echo htmlspecialchars($excuse['username']); ?>
                                                                </span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="space-y-2">
                                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-purple-100 text-purple-800">
                                                    <i class="fas fa-tag mr-1"></i>
                                                    <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $excuse['excuse_type'] ?? 'General'))); ?>
                                                </span>
                                                <div class="text-sm text-gray-700 line-clamp-2">
                                                    <?php echo htmlspecialchars($excuse['reason']); ?>
                                                </div>
                                                <?php if (!empty($excuse['remarks'])): ?>
                                                    <div class="text-xs text-gray-500 bg-gray-50 p-2 rounded-lg mt-1">
                                                        <span class="font-medium">Remarks:</span> 
                                                        <?php echo htmlspecialchars($excuse['remarks']); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if (!empty($excuse['event_name'])): ?>
                                                <div class="event-badge">
                                                    <i class="fas fa-calendar-day mr-1"></i>
                                                    <?php echo htmlspecialchars($excuse['event_name']); ?>
                                                </div>
                                                <?php if (!empty($excuse['event_date'])): ?>
                                                    <div class="text-xs text-gray-500 mt-2">
                                                        <?php echo date('M d, Y', strtotime($excuse['event_date'])); ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="event-warning">
                                                    <i class="fas fa-exclamation-triangle mr-1"></i>
                                                    No event specified
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="space-y-2">
                                                <div class="flex items-center gap-2">
                                                    <div class="w-6 h-6 rounded-full bg-indigo-100 flex items-center justify-center">
                                                        <i class="fas fa-building text-indigo-600 text-xs"></i>
                                                    </div>
                                                    <span class="text-sm text-gray-600">
                                                        <?php echo htmlspecialchars($excuse['company'] ?? 'N/A'); ?> Company
                                                    </span>
                                                </div>
                                                <div class="flex items-center gap-2">
                                                    <div class="w-6 h-6 rounded-full bg-blue-100 flex items-center justify-center">
                                                        <i class="fas fa-flag text-blue-600 text-xs"></i>
                                                    </div>
                                                    <span class="text-sm font-medium text-gray-900">
                                                        Platoon <?php echo htmlspecialchars($excuse['platoon'] ?? 'N/A'); ?>
                                                    </span>
                                                </div>
                                                <?php if (!empty($excuse['course'])): ?>
                                                    <div class="text-xs text-gray-500 mt-1">
                                                        <i class="fas fa-graduation-cap mr-1"></i>
                                                        <?php echo htmlspecialchars($excuse['course']); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="space-y-1">
                                                <div class="flex items-center gap-2">
                                                    <div class="w-6 h-6 rounded-full bg-gray-100 flex items-center justify-center">
                                                        <i class="fas fa-calendar text-gray-600 text-xs"></i>
                                                    </div>
                                                    <span class="text-sm font-medium text-gray-900">
                                                        <?php echo date('M d, Y', strtotime($excuse['created_at'])); ?>
                                                    </span>
                                                </div>
                                                <div class="flex items-center gap-2">
                                                    <div class="w-6 h-6 rounded-full bg-gray-100 flex items-center justify-center">
                                                        <i class="fas fa-clock text-gray-600 text-xs"></i>
                                                    </div>
                                                    <span class="text-xs text-gray-600">
                                                        <?php echo date('h:i A', strtotime($excuse['created_at'])); ?>
                                                    </span>
                                                </div>
                                                <?php if (!empty($excuse['reviewed_at'])): ?>
                                                    <div class="text-xs text-gray-500 mt-1 pt-1 border-t border-gray-100">
                                                        <i class="fas fa-check-circle text-green-600 mr-1"></i>
                                                        Reviewed: <?php echo date('M d, Y', strtotime($excuse['reviewed_at'])); ?>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ($excuse['is_archived']): ?>
                                                    <div class="text-xs text-gray-500 mt-1">
                                                        <i class="fas fa-trash-alt text-gray-400 mr-1"></i>
                                                        Archived
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if (!$excuse['is_archived']): ?>
                                                <!-- Status Dropdown for active excuses -->
                                                <select class="status-dropdown <?php echo $excuse['status']; ?>" 
                                                        onchange="showStatusUpdateModal(this.value, <?php echo $excuse['id']; ?>, '<?php echo htmlspecialchars($excuse['first_name'] . ' ' . $excuse['last_name']); ?>', '<?php echo htmlspecialchars($excuse['event_id']); ?>')"
                                                        data-current-status="<?php echo $excuse['status']; ?>">
                                                    <option value="pending" <?php echo $excuse['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                    <option value="approved" <?php echo $excuse['status'] == 'approved' ? 'selected' : ''; ?>>Approved</option>
                                                    <option value="denied" <?php echo $excuse['status'] == 'denied' ? 'selected' : ''; ?>>Denied</option>
                                                </select>
                                                <?php if ($excuse['status'] === 'approved' && !empty($excuse['event_id'])): ?>
                                                    <div class="text-xs text-green-600 mt-2 flex items-center gap-1">
                                                        <i class="fas fa-check-circle"></i>
                                                        Attendance will be marked as excused
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <!-- Status badge for archived excuses -->
                                                <span class="status-badge status-archived">
                                                    <i class="fas fa-trash-alt"></i>
                                                    Archived
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if ($attachment_count > 0): ?>
                                                <div class="flex flex-col items-start gap-2">
                                                    <span class="attachment-count-badge">
                                                        <i class="fas fa-paperclip"></i>
                                                        <?php echo $attachment_count; ?> image<?php echo $attachment_count > 1 ? 's' : ''; ?>
                                                    </span>
                                                    <div class="attachment-gallery">
                                                        <?php 
                                                        $display_count = min(3, $attachment_count);
                                                        for ($i = 0; $i < $display_count; $i++): 
                                                            $attachment = $attachments[$i];
                                                            $file_ext = strtolower(pathinfo($attachment, PATHINFO_EXTENSION));
                                                            $is_image = in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif']);
                                                        ?>
                                                            <?php if ($is_image): ?>
                                                                <img src="../../uploads/excuses/<?php echo $attachment; ?>" 
                                                                     alt="Attachment" 
                                                                     class="attachment-thumbnail"
                                                                     onclick="viewAttachment('<?php echo '../../uploads/excuses/' . $attachment; ?>', '<?php echo htmlspecialchars($excuse['first_name'] . ' ' . $excuse['last_name']); ?>')"
                                                                     title="<?php echo $attachment; ?>">
                                                            <?php else: ?>
                                                                <div class="w-[50px] h-[50px] rounded-lg bg-gray-100 flex items-center justify-center cursor-pointer hover:bg-gray-200 transition-all"
                                                                     onclick="viewAttachment('<?php echo '../../uploads/excuses/' . $attachment; ?>', '<?php echo htmlspecialchars($excuse['first_name'] . ' ' . $excuse['last_name']); ?>')"
                                                                     title="<?php echo $attachment; ?>">
                                                                    <i class="fas fa-file text-gray-500 text-xl"></i>
                                                                </div>
                                                            <?php endif; ?>
                                                        <?php endfor; ?>
                                                        
                                                        <?php if ($attachment_count > 3): ?>
                                                            <div class="w-[50px] h-[50px] rounded-lg bg-gray-100 flex items-center justify-center cursor-pointer hover:bg-gray-200 transition-all"
                                                                 onclick="viewAllAttachments(<?php echo htmlspecialchars(json_encode($attachments)); ?>, '<?php echo htmlspecialchars($excuse['first_name'] . ' ' . $excuse['last_name']); ?>')"
                                                                 title="View all <?php echo $attachment_count; ?> images">
                                                                <span class="text-sm font-bold text-gray-600">+<?php echo $attachment_count - 3; ?></span>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-sm text-gray-400 flex items-center gap-2">
                                                    <i class="fas fa-paperclip"></i>
                                                    No attachments
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex items-center gap-2">
                                                <button onclick="viewDetails(<?php echo $excuse['id']; ?>)"
                                                        class="p-2 bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200 transition-all action-button"
                                                        title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                
                                                <?php if (!$excuse['is_archived']): ?>
                                                    <button onclick="showDeleteModal(<?php echo $excuse['id']; ?>, '<?php echo htmlspecialchars($excuse['first_name'] . ' ' . $excuse['last_name']); ?>', false)"
                                                            class="p-2 bg-gradient-to-r from-yellow-500 to-yellow-600 text-white rounded-lg hover:from-yellow-600 hover:to-yellow-700 transition-all shadow-sm hover:shadow-md action-button"
                                                            title="Move to Trash">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <button onclick="showRestoreModal(<?php echo $excuse['id']; ?>, '<?php echo htmlspecialchars($excuse['first_name'] . ' ' . $excuse['last_name']); ?>')"
                                                            class="p-2 bg-gradient-to-r from-green-600 to-emerald-700 text-white rounded-lg hover:from-green-700 hover:to-emerald-800 transition-all shadow-sm hover:shadow-md action-button"
                                                            title="Restore">
                                                        <i class="fas fa-undo"></i>
                                                    </button>
                                                    <button onclick="showDeleteModal(<?php echo $excuse['id']; ?>, '<?php echo htmlspecialchars($excuse['first_name'] . ' ' . $excuse['last_name']); ?>', true)"
                                                            class="p-2 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-lg hover:from-red-700 hover:to-red-800 transition-all shadow-sm hover:shadow-md action-button delete-button"
                                                            title="Permanently Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Bulk Actions & Pagination -->
                <div class="px-6 py-4 border-t border-gray-200 bg-gray-50 flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center gap-2">
                            <span class="text-sm text-gray-700" id="selectedCount">0 selected</span>
                            <button onclick="selectAll()" class="text-xs text-blue-600 hover:text-blue-800 font-medium">Select All</button>
                            <button onclick="deselectAll()" class="text-xs text-gray-600 hover:text-gray-800 font-medium">Clear</button>
                        </div>
                        
                        <div class="h-4 w-px bg-gray-300"></div>
                        
                        <?php if (!$show_archived): ?>
                        <select id="bulkAction" class="text-sm border-2 border-gray-200 rounded-lg px-3 py-1.5 focus:border-[#1e3a5f] focus:ring-2 focus:ring-[#1e3a5f]/20">
                            <option value="">Bulk Actions</option>
                            <option value="approve">Approve Selected</option>
                            <option value="deny">Deny Selected</option>
                            <option value="delete">Move to Trash</option>
                        </select>
                        <?php else: ?>
                        <select id="bulkAction" class="text-sm border-2 border-gray-200 rounded-lg px-3 py-1.5 focus:border-[#1e3a5f] focus:ring-2 focus:ring-[#1e3a5f]/20">
                            <option value="">Bulk Actions</option>
                            <option value="restore_all">Restore All</option>
                            <option value="delete">Permanently Delete</option>
                        </select>
                        <input type="hidden" id="permanentDelete" value="1">
                        <?php endif; ?>
                        
                        <button onclick="executeBulkAction()" class="px-4 py-1.5 bg-[#1e3a5f] text-white rounded-lg text-sm hover:bg-[#2d5a7a] transition-all">
                            Apply
                        </button>
                    </div>
                    
                    <!-- Pagination -->
                    <?php
                    // Get total count for pagination
                    $count_query = "SELECT COUNT(*) FROM cadet_excuses ce 
                                    JOIN cadet_accounts ca ON ce.cadet_id = ca.id 
                                    WHERE 1=1";
                    
                    if ($show_archived) {
                        $count_query .= " AND ce.is_archived = 1";
                    } else {
                        $count_query .= " AND (ce.is_archived IS NULL OR ce.is_archived = 0)";
                    }
                    
                    $count_params = [];
                    if ($search !== '%%') {
                        $count_query .= " AND (ca.first_name LIKE ? OR ca.last_name LIKE ? OR CONCAT(ca.first_name, ' ', ca.last_name) LIKE ?)";
                        $count_params = [$search, $search, $search];
                    }
                    if ($platoon) {
                        $count_query .= " AND ca.platoon = ?";
                        $count_params[] = $platoon;
                    }
                    if ($company) {
                        $count_query .= " AND ca.company = ?";
                        $count_params[] = $company;
                    }
                    if ($course) {
                        $count_query .= " AND ca.course = ?";
                        $count_params[] = $course;
                    }
                    if ($event_id) {
                        $count_query .= " AND ce.event_id = ?";
                        $count_params[] = $event_id;
                    }
                    if ($status && !$show_archived) {
                        $count_query .= " AND ce.status = ?";
                        $count_params[] = $status;
                    }
                    
                    if (!empty($count_params)) {
                        $stmt = $pdo->prepare($count_query);
                        $stmt->execute($count_params);
                        $total_items = $stmt->fetchColumn();
                    } else {
                        $total_items = $pdo->query($count_query)->fetchColumn();
                    }
                    
                    $total_pages = ceil($total_items / $limit);
                    ?>
                    
                    <div class="flex items-center gap-2">
                        <span class="text-sm text-gray-700">
                            Page <?php echo $page; ?> of <?php echo max(1, $total_pages); ?>
                        </span>
                        <div class="flex items-center gap-1">
                            <?php if ($page > 1): ?>
                                <a href="?page=<?php echo $page - 1; ?>&<?php echo http_build_query($_GET); ?>" 
                                   class="px-3 py-1.5 border border-gray-300 rounded-lg bg-white hover:bg-gray-50 transition-all text-sm">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            <?php endif; ?>
                            
                            <?php if ($page < $total_pages): ?>
                                <a href="?page=<?php echo $page + 1; ?>&<?php echo http_build_query($_GET); ?>" 
                                   class="px-3 py-1.5 border border-gray-300 rounded-lg bg-white hover:bg-gray-50 transition-all text-sm">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Status Update Modal -->
    <div id="statusUpdateModal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-full max-w-md modal-content">
            <div class="bg-white rounded-2xl shadow-2xl overflow-hidden">
                <div class="p-6">
                    <div class="text-center">
                        <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-gradient-to-r from-blue-100 to-indigo-100 mb-4">
                            <i class="fas fa-edit text-blue-600 text-4xl"></i>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-2" id="statusModalTitle">Update Status</h3>
                        <p class="text-gray-600 mb-6" id="statusModalMessage">
                            Are you sure you want to update this excuse request status?
                        </p>
                        <div id="attendanceNotice" class="hidden mb-4 p-3 bg-purple-50 border border-purple-200 rounded-lg text-sm text-purple-700">
                            <i class="fas fa-info-circle mr-2"></i>
                            <span id="attendanceNoticeText">Approving this excuse will automatically mark attendance as excused for the associated event.</span>
                        </div>
                    </div>
                    
                    <form id="statusUpdateForm" method="POST" class="space-y-4">
                        <input type="hidden" name="excuse_id" id="statusExcuseId">
                        <input type="hidden" name="status" id="statusValue">
                        <input type="hidden" name="update_excuse_status" value="1">
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="fas fa-pen mr-1"></i>
                                Remarks (Optional)
                            </label>
                            <textarea name="remarks" id="statusRemarks" rows="3"
                                      class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 transition-all text-sm"
                                      placeholder="Add any remarks or notes..."></textarea>
                        </div>
                        
                        <div class="bg-blue-50 rounded-xl p-4 text-sm text-blue-700" id="statusInfo">
                            <i class="fas fa-info-circle mr-2"></i>
                            <span id="statusInfoText">The status will be updated and the cadet will be notified.</span>
                        </div>
                        
                        <div class="flex gap-3 pt-4">
                            <button type="button" onclick="closeStatusUpdateModal()" 
                                    class="flex-1 px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-all font-medium">
                                Cancel
                            </button>
                            <button type="submit" id="statusConfirmBtn"
                                    class="flex-1 px-4 py-3 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-xl hover:from-blue-600 hover:to-indigo-700 transition-all font-medium shadow-lg">
                                <i class="fas fa-check mr-2"></i>
                                Confirm Update
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Delete Modal -->
    <div id="deleteModal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-full max-w-md modal-content">
            <div class="bg-white rounded-2xl shadow-2xl overflow-hidden">
                <div class="p-6">
                    <div class="text-center">
                        <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-gradient-to-r from-red-100 to-rose-100 mb-4">
                            <i class="fas fa-exclamation-triangle text-red-600 text-4xl"></i>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-2" id="deleteModalTitle">Delete Excuse Request</h3>
                        <p class="text-gray-600 mb-6" id="deleteMessage">
                            Are you sure you want to delete this excuse request?
                        </p>
                    </div>
                    
                    <form id="deleteForm" method="POST" class="space-y-4">
                        <input type="hidden" name="excuse_id" id="deleteExcuseId">
                        <input type="hidden" name="delete_excuse" value="1">
                        <input type="hidden" name="permanent" id="deletePermanent" value="0">
                        
                        <div id="deleteWarning" class="bg-red-50 rounded-xl p-4 text-sm text-red-700 hidden">
                            <i class="fas fa-exclamation-triangle mr-2"></i>
                            <span id="deleteWarningText">This action cannot be undone. The excuse request will be permanently deleted.</span>
                        </div>
                        
                        <div class="flex gap-3 pt-4">
                            <button type="button" onclick="closeDeleteModal()" 
                                    class="flex-1 px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-all font-medium">
                                Cancel
                            </button>
                            <button type="submit" id="deleteConfirmBtn"
                                    class="flex-1 px-4 py-3 bg-gradient-to-r from-red-500 to-red-600 text-white rounded-xl hover:from-red-600 hover:to-red-700 transition-all font-medium shadow-lg">
                                <i class="fas fa-trash mr-2"></i>
                                <span id="deleteBtnText">Move to Trash</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Restore Modal -->
    <div id="restoreModal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-full max-w-md modal-content">
            <div class="bg-white rounded-2xl shadow-2xl overflow-hidden">
                <div class="p-6">
                    <div class="text-center">
                        <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-gradient-to-r from-green-100 to-emerald-100 mb-4">
                            <i class="fas fa-rotate-left text-green-700 text-4xl"></i>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-2">Restore Excuse Request</h3>
                        <p class="text-gray-600 mb-6" id="restoreMessage">
                            Are you sure you want to restore this excuse request from trash?
                        </p>
                    </div>

                    <form id="restoreForm" method="POST" class="space-y-4">
                        <input type="hidden" name="excuse_id" id="restoreExcuseId">
                        <input type="hidden" name="restore_excuse" value="1">

                        <div class="bg-green-50 rounded-xl p-4 text-sm text-green-800">
                            <i class="fas fa-circle-info mr-2"></i>
                            The excuse request will be returned to the active list.
                        </div>

                        <div class="flex gap-3 pt-4">
                            <button type="button" onclick="closeRestoreModal()"
                                    class="flex-1 px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-all font-medium">
                                Cancel
                            </button>
                            <button type="submit"
                                    class="flex-1 px-4 py-3 bg-gradient-to-r from-green-600 to-emerald-700 text-white rounded-xl hover:from-green-700 hover:to-emerald-800 transition-all font-medium shadow-lg">
                                <i class="fas fa-undo mr-2"></i>
                                Restore
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Restore All Modal -->
    <div id="bulkRestoreAllModal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-full max-w-md modal-content">
            <div class="bg-white rounded-2xl shadow-2xl overflow-hidden">
                <div class="p-6">
                    <div class="text-center">
                        <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-gradient-to-r from-green-100 to-emerald-100 mb-4">
                            <i class="fas fa-rotate-left text-green-700 text-4xl"></i>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-2">Restore Selected Requests</h3>
                        <p class="text-gray-600 mb-6" id="bulkRestoreAllMessage">
                            Are you sure you want to restore the selected excuse requests from trash?
                        </p>
                    </div>

                    <form id="bulkRestoreAllForm" method="POST" action="excuse_management.php?show_archived=1" class="space-y-4">
                        <input type="hidden" name="bulk_action" value="restore_all">
                        <div id="bulkRestoreAllIds"></div>

                        <div class="bg-green-50 rounded-xl p-4 text-sm text-green-800">
                            <i class="fas fa-circle-info mr-2"></i>
                            Selected excuse requests will be returned to the active list.
                        </div>

                        <div class="flex gap-3 pt-4">
                            <button type="button" onclick="closeBulkRestoreAllModal()"
                                    class="flex-1 px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-all font-medium">
                                Cancel
                            </button>
                            <button type="submit"
                                    class="flex-1 px-4 py-3 bg-gradient-to-r from-green-600 to-emerald-700 text-white rounded-xl hover:from-green-700 hover:to-emerald-800 transition-all font-medium shadow-lg">
                                <i class="fas fa-undo mr-2"></i>
                                Restore Selected
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- View Details Modal -->
    <div id="detailsModal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-full max-w-3xl modal-content">
            <div class="bg-white rounded-2xl shadow-2xl overflow-hidden">
                <div class="bg-gradient-to-r from-[#1e3a5f] to-[#2d5a7a] px-6 py-5">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xl font-bold text-white flex items-center gap-2">
                            <i class="fas fa-file-alt"></i>
                            Excuse Request Details
                        </h3>
                        <button onclick="closeDetailsModal()" class="text-white/80 hover:text-white">
                            <i class="fas fa-times text-xl"></i>
                        </button>
                    </div>
                </div>
                
                <div class="p-6" id="detailsContent">
                    <!-- Content will be loaded dynamically -->
                    <div class="text-center py-8">
                        <i class="fas fa-spinner fa-spin text-3xl text-gray-400"></i>
                        <p class="text-gray-500 mt-2">Loading details...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Attachment Preview Modal -->
    <div id="attachmentModal" class="fixed inset-0 bg-gray-900/75 backdrop-blur-sm overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-10 mx-auto p-5 w-full max-w-4xl modal-content">
            <div class="bg-white rounded-2xl shadow-2xl overflow-hidden">
                <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                    <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                        <i class="fas fa-paperclip text-[#1e3a5f]"></i>
                        Attachment Preview - <span id="attachmentUserName" class="font-bold"></span>
                    </h3>
                    <button onclick="closeAttachmentModal()" class="text-gray-500 hover:text-gray-700">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                <div class="p-6" id="attachmentPreviewContent">
                    <!-- Content will be loaded dynamically -->
                </div>
                <div class="bg-gray-50 px-6 py-4 border-t border-gray-200 flex justify-end gap-3">
                    <button onclick="downloadAttachment()" class="px-4 py-2 bg-[#1e3a5f] text-white rounded-lg hover:bg-[#2d5a7a] transition-all flex items-center gap-2">
                        <i class="fas fa-download"></i>
                        Download File
                    </button>
                    <button onclick="closeAttachmentModal()" class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-100 transition-all">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Multiple Attachments View Modal -->
    <div id="multipleAttachmentsModal" class="fixed inset-0 bg-gray-900/75 backdrop-blur-sm overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-10 mx-auto p-5 w-full max-w-4xl modal-content">
            <div class="bg-white rounded-2xl shadow-2xl overflow-hidden">
                <div class="bg-gray-50 px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                    <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                        <i class="fas fa-images text-[#1e3a5f]"></i>
                        All Attachments - <span id="multiAttachmentUserName" class="font-bold"></span>
                    </h3>
                    <button onclick="closeMultipleAttachmentsModal()" class="text-gray-500 hover:text-gray-700">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                <div class="p-6 max-h-[70vh] overflow-y-auto" id="multipleAttachmentsContent">
                    <!-- Content will be loaded dynamically -->
                </div>
                <div class="bg-gray-50 px-6 py-4 border-t border-gray-200 flex justify-end">
                    <button onclick="closeMultipleAttachmentsModal()" class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-100 transition-all">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Global variables for current attachment
        let currentAttachmentPath = '';
        let currentAttachmentUser = '';
        let currentDeleteId = '';
        let currentDeleteName = '';
        let currentDeletePermanent = false;
        
        // Apply filters
        function applyFilters() {
            document.getElementById('filterForm').submit();
        }
        
        // Reset all filters
        function resetAllFilters() {
            window.location.href = 'excuse_management.php';
        }
        
        // Show active filters
        function updateActiveFilters() {
            const params = new URLSearchParams(window.location.search);
            const container = document.getElementById('activeFilters');
            let count = 0;
            
            if (!container) return;
            
            container.innerHTML = '';
            
            if (params.has('search')) {
                container.innerHTML += `<span class="filter-tag"><i class="fas fa-search"></i> Search: ${params.get('search')} <button onclick="removeFilter('search')"><i class="fas fa-times ml-1"></i></button></span>`;
                count++;
            }
            if (params.has('platoon')) {
                container.innerHTML += `<span class="filter-tag"><i class="fas fa-flag"></i> Platoon ${params.get('platoon')} <button onclick="removeFilter('platoon')"><i class="fas fa-times ml-1"></i></button></span>`;
                count++;
            }
            if (params.has('company')) {
                container.innerHTML += `<span class="filter-tag"><i class="fas fa-building"></i> ${params.get('company')} Co. <button onclick="removeFilter('company')"><i class="fas fa-times ml-1"></i></button></span>`;
                count++;
            }
            if (params.has('course')) {
                container.innerHTML += `<span class="filter-tag"><i class="fas fa-graduation-cap"></i> ${params.get('course')} <button onclick="removeFilter('course')"><i class="fas fa-times ml-1"></i></button></span>`;
                count++;
            }
            if (params.has('event_id')) {
                container.innerHTML += `<span class="filter-tag"><i class="fas fa-calendar-alt"></i> Event selected <button onclick="removeFilter('event_id')"><i class="fas fa-times ml-1"></i></button></span>`;
                count++;
            }
            if (params.has('status')) {
                container.innerHTML += `<span class="filter-tag"><i class="fas fa-circle"></i> ${params.get('status')} <button onclick="removeFilter('status')"><i class="fas fa-times ml-1"></i></button></span>`;
                count++;
            }
            if (params.has('date_from') || params.has('date_to')) {
                let dateRange = '';
                if (params.has('date_from')) dateRange += params.get('date_from');
                if (params.has('date_to')) dateRange += ` to ${params.get('date_to')}`;
                container.innerHTML += `<span class="filter-tag"><i class="fas fa-calendar"></i> ${dateRange} <button onclick="removeFilter('date_from'); removeFilter('date_to')"><i class="fas fa-times ml-1"></i></button></span>`;
                count++;
            }
            if (params.has('attachment')) {
                container.innerHTML += `<span class="filter-tag"><i class="fas fa-paperclip"></i> ${params.get('attachment')} attachments <button onclick="removeFilter('attachment')"><i class="fas fa-times ml-1"></i></button></span>`;
                count++;
            }
            
            document.getElementById('activeFilterCount').textContent = count;
        }
        
        // Remove specific filter
        function removeFilter(filterName) {
            let params = new URLSearchParams(window.location.search);
            params.delete(filterName);
            window.location.href = 'excuse_management.php?' + params.toString();
        }
        
        // Toast notification
        function showToast(message, type = 'info') {
            const toastContainer = document.getElementById('toastContainer');
            const toastId = 'toast-' + Date.now();
            
            const colors = {
                success: 'bg-gradient-to-r from-green-500 to-emerald-600',
                error: 'bg-gradient-to-r from-red-500 to-rose-600',
                info: 'bg-gradient-to-r from-blue-500 to-indigo-600',
                warning: 'bg-gradient-to-r from-yellow-500 to-amber-600'
            };
            
            const icons = {
                success: 'fa-check-circle',
                error: 'fa-exclamation-circle',
                info: 'fa-info-circle',
                warning: 'fa-exclamation-triangle'
            };
            
            const toastHTML = `
                <div id="${toastId}" class="flex items-center gap-3 px-6 py-4 ${colors[type]} text-white rounded-xl shadow-2xl transform transition-all duration-500 translate-x-full opacity-0">
                    <i class="fas ${icons[type]} text-xl"></i>
                    <p class="text-sm font-medium">${message}</p>
                    <button onclick="closeToast('${toastId}')" class="ml-4 text-white/80 hover:text-white">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;
            
            toastContainer.insertAdjacentHTML('beforeend', toastHTML);
            
            setTimeout(() => {
                const toast = document.getElementById(toastId);
                if (toast) {
                    toast.classList.remove('translate-x-full', 'opacity-0');
                }
            }, 100);
            
            setTimeout(() => {
                closeToast(toastId);
            }, 5000);
        }
        
        function closeToast(toastId) {
            const toast = document.getElementById(toastId);
            if (toast) {
                toast.classList.add('translate-x-full', 'opacity-0');
                setTimeout(() => {
                    toast.remove();
                }, 500);
            }
        }
        
        // Modal functions for status update
        function showStatusUpdateModal(newStatus, id, name, eventId) {
            const selectElement = event.target;
            const currentStatus = selectElement ? selectElement.dataset.currentStatus : '';
            
            if (newStatus === currentStatus) {
                showToast('Status is already set to ' + newStatus, 'info');
                if (selectElement) selectElement.value = currentStatus;
                return;
            }
            
            document.getElementById('statusExcuseId').value = id;
            document.getElementById('statusValue').value = newStatus;
            
            const statusCapitalized = newStatus.charAt(0).toUpperCase() + newStatus.slice(1);
            document.getElementById('statusModalTitle').textContent = `Update Status to ${statusCapitalized}`;
            document.getElementById('statusModalMessage').innerHTML = `Are you sure you want to update the status for <span class="font-bold">${name}</span> to <span class="font-bold">${statusCapitalized}</span>?`;
            
            const statusInfo = document.getElementById('statusInfoText');
            const attendanceNotice = document.getElementById('attendanceNotice');
            const attendanceNoticeText = document.getElementById('attendanceNoticeText');
            
            if (newStatus === 'approved') {
                statusInfo.textContent = 'Approved excuses will be marked as resolved and the cadet will be notified.';
                document.getElementById('statusConfirmBtn').className = 'flex-1 px-4 py-3 bg-gradient-to-r from-green-500 to-green-600 text-white rounded-xl hover:from-green-600 hover:to-green-700 transition-all font-medium shadow-lg';
                
                if (eventId && eventId !== '' && eventId !== '0' && eventId !== 'null') {
                    attendanceNotice.classList.remove('hidden');
                    attendanceNoticeText.textContent = 'Note: Approving this excuse will automatically mark attendance as excused for the associated event.';
                } else {
                    attendanceNotice.classList.add('hidden');
                }
            } else if (newStatus === 'denied') {
                statusInfo.textContent = 'Please provide a reason for denial. The cadet will be notified with your remarks.';
                document.getElementById('statusConfirmBtn').className = 'flex-1 px-4 py-3 bg-gradient-to-r from-red-500 to-red-600 text-white rounded-xl hover:from-red-600 hover:to-red-700 transition-all font-medium shadow-lg';
                attendanceNotice.classList.add('hidden');
            } else {
                statusInfo.textContent = 'The status will be updated and the cadet will be notified.';
                document.getElementById('statusConfirmBtn').className = 'flex-1 px-4 py-3 bg-gradient-to-r from-yellow-500 to-yellow-600 text-white rounded-xl hover:from-yellow-600 hover:to-yellow-700 transition-all font-medium shadow-lg';
                attendanceNotice.classList.add('hidden');
            }
            
            document.getElementById('statusRemarks').value = '';
            document.getElementById('statusUpdateModal').classList.remove('hidden');
        }
        
        function closeStatusUpdateModal() {
            document.getElementById('statusUpdateModal').classList.add('hidden');
            document.getElementById('statusUpdateForm').reset();
            document.getElementById('attendanceNotice').classList.add('hidden');
        }
        
        // Modal functions for delete
        function showDeleteModal(id, name, permanent) {
            currentDeleteId = id;
            currentDeleteName = name;
            currentDeletePermanent = permanent;
            
            document.getElementById('deleteExcuseId').value = id;
            document.getElementById('deletePermanent').value = permanent ? '1' : '0';
            
            if (permanent) {
                document.getElementById('deleteModalTitle').textContent = 'Permanently Delete Excuse Request';
                document.getElementById('deleteMessage').innerHTML = `Are you sure you want to permanently delete the excuse request from <span class="font-bold">${name}</span>?`;
                document.getElementById('deleteWarning').classList.remove('hidden');
                document.getElementById('deleteWarningText').textContent = 'This action cannot be undone. The excuse request and any attached files will be permanently deleted.';
                document.getElementById('deleteBtnText').textContent = 'Permanently Delete';
            } else {
                document.getElementById('deleteModalTitle').textContent = 'Move to Trash';
                document.getElementById('deleteMessage').innerHTML = `Are you sure you want to move the excuse request from <span class="font-bold">${name}</span> to trash?`;
                document.getElementById('deleteWarning').classList.add('hidden');
                document.getElementById('deleteBtnText').textContent = 'Move to Trash';
            }
            
            document.getElementById('deleteModal').classList.remove('hidden');
        }
        
        function closeDeleteModal() {
            document.getElementById('deleteModal').classList.add('hidden');
            document.getElementById('deleteForm').reset();
        }

        // Modal functions for restore
        function showRestoreModal(id, name) {
            document.getElementById('restoreExcuseId').value = id;
            document.getElementById('restoreMessage').innerHTML = `Are you sure you want to restore the excuse request from <span class="font-bold">${name}</span>?`;
            document.getElementById('restoreModal').classList.remove('hidden');
        }

        function closeRestoreModal() {
            document.getElementById('restoreModal').classList.add('hidden');
            document.getElementById('restoreForm').reset();
        }
        
        // View details function
        function viewDetails(id) {
            document.getElementById('detailsModal').classList.remove('hidden');
            
            // AJAX request to get details
            fetch(`get_excuse_details.php?id=${id}`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('detailsContent').innerHTML = html;
                })
                .catch(error => {
                    console.error('Error:', error);
                    document.getElementById('detailsContent').innerHTML = `
                        <div class="text-center py-8 text-red-600">
                            <i class="fas fa-exclamation-circle text-4xl mb-3"></i>
                            <p>Failed to load details. Please try again.</p>
                        </div>
                    `;
                    showToast('Failed to load details', 'error');
                });
        }
        
        function closeDetailsModal() {
            document.getElementById('detailsModal').classList.add('hidden');
        }
        
        // Attachment functions
        function viewAttachment(path, userName) {
            currentAttachmentPath = path;
            currentAttachmentUser = userName;
            document.getElementById('attachmentUserName').textContent = userName;
            
            const previewContent = document.getElementById('attachmentPreviewContent');
            const fileExtension = path.split('.').pop().toLowerCase();
            
            if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(fileExtension)) {
                previewContent.innerHTML = `<img src="${path}" alt="Attachment" class="max-w-full max-h-[60vh] mx-auto rounded-lg shadow-lg">`;
            } else if (fileExtension === 'pdf') {
                previewContent.innerHTML = `<iframe src="${path}" class="w-full h-[60vh] rounded-lg border border-gray-200" frameborder="0"></iframe>`;
            } else {
                previewContent.innerHTML = `
                    <div class="file-preview">
                        <i class="fas fa-file-alt text-5xl text-gray-400 mb-3"></i>
                        <p class="text-gray-600">This file type cannot be previewed.</p>
                        <p class="text-sm text-gray-500 mt-2">${path.split('/').pop()}</p>
                    </div>
                `;
            }
            
            document.getElementById('attachmentModal').classList.remove('hidden');
        }
        
        function viewAllAttachments(attachments, userName) {
            document.getElementById('multiAttachmentUserName').textContent = userName;
            
            const content = document.getElementById('multipleAttachmentsContent');
            let html = '<div class="modal-gallery">';
            
            attachments.forEach(attachment => {
                const path = '../../uploads/excuses/' + attachment;
                const fileExtension = attachment.split('.').pop().toLowerCase();
                
                if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(fileExtension)) {
                    html += `
                        <div class="modal-gallery-item" onclick="viewAttachment('${path}', '${userName}')">
                            <img src="${path}" alt="${attachment}">
                            <div class="filename">${attachment}</div>
                        </div>
                    `;
                } else {
                    html += `
                        <div class="modal-gallery-item" onclick="viewAttachment('${path}', '${userName}')">
                            <div class="h-[150px] bg-gray-100 flex items-center justify-center">
                                <i class="fas fa-file text-4xl text-gray-400"></i>
                            </div>
                            <div class="filename">${attachment}</div>
                        </div>
                    `;
                }
            });
            
            html += '</div>';
            content.innerHTML = html;
            
            document.getElementById('multipleAttachmentsModal').classList.remove('hidden');
        }
        
        function downloadAttachment() {
            if (currentAttachmentPath) {
                window.open(currentAttachmentPath, '_blank');
            }
        }
        
        function closeAttachmentModal() {
            document.getElementById('attachmentModal').classList.add('hidden');
            currentAttachmentPath = '';
            currentAttachmentUser = '';
        }
        
        function closeMultipleAttachmentsModal() {
            document.getElementById('multipleAttachmentsModal').classList.add('hidden');
        }
        
        // Bulk actions
        function selectAll() {
            document.querySelectorAll('.row-checkbox:not(:disabled)').forEach(cb => cb.checked = true);
            updateSelectedCount();
        }
        
        function deselectAll() {
            document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = false);
            updateSelectedCount();
        }
        
        function updateSelectedCount() {
            const count = document.querySelectorAll('.row-checkbox:checked').length;
            document.getElementById('selectedCount').textContent = count + ' selected';
        }
        
        function executeBulkAction() {
            const action = document.getElementById('bulkAction').value;
            if (!action) {
                showToast('Please select an action', 'warning');
                return;
            }
            
            const selected = [];
            document.querySelectorAll('.row-checkbox:checked').forEach(cb => {
                selected.push(cb.value);
            });

            if (action === 'restore_all') {
                if (selected.length === 0) {
                    showToast('Please select at least one item to restore', 'warning');
                    return;
                }
                showBulkRestoreAllModal(selected);
                return;
            }

            if (selected.length === 0) {
                showToast('Please select at least one item', 'warning');
                return;
            }
            
            if (action === 'approve') {
                if (confirm(`Are you sure you want to approve ${selected.length} excuse request(s)? This will mark attendance as excused for any associated events.`)) {
                    bulkUpdateStatus(selected, 'approved');
                }
            } else if (action === 'deny') {
                if (confirm(`Are you sure you want to deny ${selected.length} excuse request(s)?`)) {
                    bulkUpdateStatus(selected, 'denied');
                }
            } else if (action === 'delete') {
                const permanent = document.getElementById('permanentDelete') ? document.getElementById('permanentDelete').value === '1' : false;
                const actionText = permanent ? 'permanently delete' : 'move to trash';
                if (confirm(`Are you sure you want to ${actionText} ${selected.length} excuse request(s)?`)) {
                    bulkDelete(selected, permanent);
                }
            }
        }
        
        function bulkUpdateStatus(excuseIds, status) {
            // Create form and submit
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'excuse_management.php';
            
            excuseIds.forEach((id, index) => {
                const idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.name = `excuse_ids[${index}]`;
                idInput.value = id;
                form.appendChild(idInput);
            });
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'bulk_action';
            actionInput.value = 'update_status';
            form.appendChild(actionInput);
            
            const statusInput = document.createElement('input');
            statusInput.type = 'hidden';
            statusInput.name = 'bulk_status';
            statusInput.value = status;
            form.appendChild(statusInput);
            
            document.body.appendChild(form);
            form.submit();
        }
        
        function bulkDelete(excuseIds, permanent) {
            // Create form and submit
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'excuse_management.php';
            
            excuseIds.forEach((id, index) => {
                const idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.name = `excuse_ids[${index}]`;
                idInput.value = id;
                form.appendChild(idInput);
            });
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'bulk_action';
            actionInput.value = 'delete';
            form.appendChild(actionInput);
            
            if (permanent) {
                const permanentInput = document.createElement('input');
                permanentInput.type = 'hidden';
                permanentInput.name = 'permanent_delete';
                permanentInput.value = '1';
                form.appendChild(permanentInput);
            }
            
            document.body.appendChild(form);
            form.submit();
        }

        function showBulkRestoreAllModal(excuseIds) {
            const idsContainer = document.getElementById('bulkRestoreAllIds');
            idsContainer.innerHTML = '';

            excuseIds.forEach((id, index) => {
                const idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.name = `excuse_ids[${index}]`;
                idInput.value = id;
                idsContainer.appendChild(idInput);
            });

            const count = excuseIds.length;
            const message = count === 1
                ? 'Are you sure you want to restore 1 selected excuse request from trash?'
                : `Are you sure you want to restore ${count} selected excuse requests from trash?`;
            document.getElementById('bulkRestoreAllMessage').textContent = message;

            document.getElementById('bulkRestoreAllModal').classList.remove('hidden');
        }

        function closeBulkRestoreAllModal() {
            document.getElementById('bulkRestoreAllModal').classList.add('hidden');
            document.getElementById('bulkRestoreAllIds').innerHTML = '';
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Update active filters display
            updateActiveFilters();
            
            // Add event listeners for checkboxes
            document.querySelectorAll('.row-checkbox').forEach(cb => {
                cb.addEventListener('change', updateSelectedCount);
            });
            
            document.getElementById('selectAll')?.addEventListener('change', function(e) {
                if (e.target.checked) {
                    selectAll();
                } else {
                    deselectAll();
                }
            });
            
            // Check for pending items and show notification
            const pendingCount = <?php echo $total_pending; ?>;
            if (pendingCount > 0 && !<?php echo json_encode($show_archived); ?>) {
                showToast(`You have ${pendingCount} pending excuse request${pendingCount > 1 ? 's' : ''} to review`, 'info');
            }
        });
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = ['statusUpdateModal', 'deleteModal', 'restoreModal', 'bulkRestoreAllModal', 'detailsModal', 'attachmentModal', 'multipleAttachmentsModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (event.target == modal) {
                    if (modalId === 'statusUpdateModal') closeStatusUpdateModal();
                    if (modalId === 'deleteModal') closeDeleteModal();
                    if (modalId === 'restoreModal') closeRestoreModal();
                    if (modalId === 'bulkRestoreAllModal') closeBulkRestoreAllModal();
                    if (modalId === 'detailsModal') closeDetailsModal();
                    if (modalId === 'attachmentModal') closeAttachmentModal();
                    if (modalId === 'multipleAttachmentsModal') closeMultipleAttachmentsModal();
                }
            });
        };
    </script>
</body>
</html>
