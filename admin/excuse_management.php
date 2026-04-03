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
            
            // Check if excuse is already approved - prevent editing
            if ($excuse['status'] === 'approved') {
                $_SESSION['error'] = "Cannot modify an approved excuse request. Approved excuses are locked and cannot be changed.";
                header('Location: excuse_management.php');
                exit();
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
            
            $existing_remarks = trim((string)($excuse['remarks'] ?? ''));
            $admin_remarks = $remarks
                ? ($existing_remarks !== '' ? ' | ' : '') . $remarks
                : '';
            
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

// Get platoons for filters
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

        .modal-overlay {
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
        }
    </style>
</head>
<body class="bg-gray-50">
    <?php include 'dashboard_header.php'; ?>
    
    <!-- Toast Container -->
    <div id="toastContainer" class="fixed top-4 right-4 z-50 space-y-2"></div>
    
    <div class="main-content ml-72 min-h-screen transition-all duration-300">
        <!-- Hero Header -->
        <div class="relative overflow-hidden rounded-[28px] border border-slate-200 bg-gradient-to-br from-white via-slate-50 to-gray-100 px-8 py-8 mb-8 shadow-sm">
            <div class="absolute -top-12 right-10 h-32 w-32 rounded-full bg-slate-200/70 blur-3xl"></div>
            <div class="absolute bottom-0 left-0 h-24 w-24 rounded-full bg-blue-100/50 blur-2xl"></div>

            <div class="relative flex items-center">
                <div class="flex items-center gap-4">
                    <div class="w-16 h-16 rounded-2xl bg-white border border-slate-200 shadow-sm flex items-center justify-center">
                        <i class="fas fa-file-signature text-3xl text-[#1e3a5f]"></i>
                    </div>
                    <div>
                        <h1 class="text-3xl header-font font-bold text-gray-900 flex items-center gap-3">
                        Excuse Management
                        </h1>
                        <p class="text-gray-600 mt-1 flex items-center gap-2">
                            <i class="fas fa-shield-alt text-[#1e3a5f]"></i>
                            Review, approve, deny, and manage excuse requests from cadets
                        </p>
                    </div>
                </div>
            </div>
            
            <!-- Quick Stats -->
            <div class="relative grid grid-cols-1 md:grid-cols-4 gap-6 mt-8">
                <div class="rounded-2xl border border-slate-200 bg-white/90 p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-500 text-sm">Pending Review</p>
                            <p class="text-gray-900 text-2xl font-bold mt-1"><?php echo $total_pending; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-yellow-100 flex items-center justify-center">
                            <i class="fas fa-clock text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                    <span class="text-xs text-gray-500 mt-2 block">Awaiting your action</span>
                </div>
                
                <div class="rounded-2xl border border-slate-200 bg-white/90 p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-500 text-sm">Approved Today</p>
                            <p class="text-gray-900 text-2xl font-bold mt-1"><?php echo $approved_today; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center">
                            <i class="fas fa-check-circle text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <span class="text-xs text-gray-500 mt-2 block">+<?php echo $approved_today; ?> since midnight</span>
                </div>
                
                <div class="rounded-2xl border border-slate-200 bg-white/90 p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-500 text-sm">Total Excuses</p>
                            <p class="text-gray-900 text-2xl font-bold mt-1"><?php echo $total_excuses; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center">
                            <i class="fas fa-file-alt text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <span class="text-xs text-gray-500 mt-2 block">Active records</span>
                </div>
                
                <div class="rounded-2xl border border-slate-200 bg-white/90 p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-500 text-sm">In Trash</p>
                            <p class="text-gray-900 text-2xl font-bold mt-1"><?php echo $archived_count; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-gray-100 flex items-center justify-center">
                            <i class="fas fa-trash-alt text-gray-600 text-xl"></i>
                        </div>
                    </div>
                    <span class="text-xs text-gray-500 mt-2 block">Archived records</span>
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
                       class="px-4 py-2 rounded-md text-sm font-medium transition-all <?php echo !$show_archived ? 'bg-[#2563eb] text-white shadow-sm' : 'text-gray-600 hover:bg-blue-50 hover:text-[#2563eb]'; ?>">
                        <i class="fas fa-list mr-2"></i>Active Excuses
                    </a>
                    <a href="excuse_management.php?show_archived=1<?php echo isset($_GET) && !empty($_GET) ? '&' . http_build_query(array_diff_key($_GET, ['show_archived' => ''])) : ''; ?>" 
                       class="px-4 py-2 rounded-md text-sm font-medium transition-all <?php echo $show_archived ? 'bg-[#2563eb] text-white shadow-sm' : 'text-gray-600 hover:bg-blue-50 hover:text-[#2563eb]'; ?>">
                        <i class="fas fa-trash-alt mr-2"></i>Trash (<?php echo $archived_count; ?>)
                    </a>
                </div>
            </div>
            
            <!-- Advanced Filter Section - Hide when viewing archived -->
            <?php if (!$show_archived): ?>
            <div class="bg-white rounded-xl shadow-lg border border-gray-200 overflow-hidden mb-6">
                <div class="p-6 border-b border-gray-200 bg-white">
                    <div class="flex items-center mb-4">
                        <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                            <i class="fas fa-filter text-[#1e3a5f]"></i>
                            Filter Excuse Requests
                        </h3>
                    </div>
                    
                    <form id="filterForm" method="GET" action="excuse_management.php">
                        <div class="grid grid-cols-1 lg:grid-cols-5 gap-4">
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
                        </div>
                        
                        <div class="flex justify-end mt-4 gap-2">
                            <button type="submit" class="px-6 py-2.5 bg-[#2563eb] text-white rounded-lg hover:bg-[#1d4ed8] transition-all flex items-center gap-2">
                                <i class="fas fa-search"></i>
                                Apply Filters
                            </button>
                            <a href="excuse_management.php" class="px-6 py-2.5 bg-[#2563eb] text-white rounded-lg hover:bg-[#1d4ed8] transition-all">
                                Clear
                            </a>
                        </div>
                    </form>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Excuses Table -->
            <div class="bg-white rounded-xl shadow-lg border border-gray-200 overflow-hidden">
                <!-- Bulk Actions -->
                <div class="px-6 py-4 border-b border-gray-200 bg-gray-50 flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                    <div class="flex flex-wrap items-center gap-4">
                        <div class="flex items-center gap-2">
                            <span class="text-sm text-gray-700" id="selectedCount">0 selected</span>
                            <button type="button" onclick="selectAll()" class="text-xs text-blue-600 hover:text-blue-800 font-medium">Select All</button>
                            <button type="button" onclick="deselectAll()" class="text-xs text-gray-600 hover:text-gray-800 font-medium">Clear</button>
                        </div>
                    </div>

                    <?php if (!$show_archived): ?>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="bulkApproveBtn"
                                onclick="showBulkActionConfirmModal('approve')" disabled
                                class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white transition-all hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">
                            <i class="fas fa-check-circle"></i>
                            Approve Selected
                        </button>
                        <button type="button" id="bulkDenyBtn"
                                onclick="showBulkActionConfirmModal('deny')" disabled
                                class="inline-flex items-center gap-2 rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white transition-all hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-50">
                            <i class="fas fa-ban"></i>
                            Deny Selected
                        </button>
                        <button type="button" id="bulkTrashBtn"
                                onclick="showBulkActionConfirmModal('trash')" disabled
                                class="inline-flex items-center gap-2 rounded-lg bg-slate-700 px-4 py-2 text-sm font-semibold text-white transition-all hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-50">
                            <i class="fas fa-trash-alt"></i>
                            Move to Trash
                        </button>
                    </div>
                    <?php else: ?>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="bulkRestoreBtn"
                                onclick="showBulkRestoreAllModal()" disabled
                                class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white transition-all hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">
                            <i class="fas fa-undo-alt"></i>
                            Restore Selected
                        </button>
                        <button type="button" id="bulkPermanentDeleteBtn"
                                onclick="showBulkPermanentDeleteModal()" disabled
                                class="inline-flex items-center gap-2 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white transition-all hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50">
                            <i class="fas fa-trash-alt"></i>
                            Permanently Delete
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="table-container">
                    <table class="w-full" id="excusesTable">
                        <thead class="bg-gray-50 sticky top-0 z-10">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                    <div class="flex items-center gap-2">
                                        <input type="checkbox" id="selectAll" class="w-4 h-4 rounded border-gray-300 text-[#1e3a5f] focus:ring-[#1e3a5f]">
                                        <span>Full name</span>
                                    </div>
                                </th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Type</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Event</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Company & Platoon</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Date Filed</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Status</th>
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
                            
                            // Build cadet query
                            $query = "SELECT 
                                ce.*, 
                                ca.first_name, ca.last_name, ca.middle_name, ca.email,
                                ca.platoon, ca.company,
                                TRIM(CONCAT_WS(' ', ca.first_name, NULLIF(TRIM(ca.middle_name), ''), ca.last_name)) as full_name,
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
                                $query .= " AND (ca.first_name LIKE ? OR ca.middle_name LIKE ? OR ca.last_name LIKE ? OR TRIM(CONCAT_WS(' ', ca.first_name, NULLIF(TRIM(ca.middle_name), ''), ca.last_name)) LIKE ?)";
                                $params[] = $search;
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
                            if ($status && !$show_archived) {
                                $query .= " AND ce.status = ?";
                                $params[] = $status;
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
                                    <td colspan="6" class="px-6 py-16">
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
                                <?php foreach ($excuses as $excuse): ?>
                                    <tr class="excuse-card hover:bg-gray-50/50 transition-all cursor-pointer <?php echo $excuse['is_archived'] ? 'archived' : ''; ?>"
                                        data-excuse-id="<?php echo $excuse['id']; ?>"
                                        onclick="handleExcuseRowClick(event, <?php echo $excuse['id']; ?>)">
                                        <td class="px-6 py-4">
                                            <div class="flex items-center gap-3">
                                                <input type="checkbox" class="row-checkbox w-4 h-4 rounded border-gray-300 text-[#1e3a5f] focus:ring-[#1e3a5f]" value="<?php echo $excuse['id']; ?>" <?php echo (!$show_archived && $excuse['is_archived']) ? 'disabled' : ''; ?>>
                                                <div class="font-semibold text-gray-900">
                                                    <?php echo htmlspecialchars($excuse['full_name']); ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="text-sm font-medium text-gray-900">
                                                <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $excuse['excuse_type'] ?? 'General'))); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if (!empty($excuse['event_name'])): ?>
                                                <div class="text-sm font-medium text-gray-900">
                                                    <?php echo htmlspecialchars($excuse['event_name']); ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-sm text-gray-500">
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
                                                <?php if ($excuse['status'] === 'approved'): ?>
                                                    <!-- Locked status badge for approved excuses -->
                                                    <div class="flex items-center gap-2">
                                                        <span class="status-badge status-approved">
                                                            <i class="fas fa-check-circle"></i>
                                                            Approved
                                                        </span>
                                                        <span class="text-xs text-gray-500 flex items-center gap-1">
                                                            <i class="fas fa-lock"></i>
                                                            Locked
                                                        </span>
                                                    </div>
                                                <?php else: ?>
                                                    <!-- Status Dropdown for non-approved excuses -->
                                                    <select class="status-dropdown <?php echo $excuse['status']; ?>" 
                                                            onchange="showStatusUpdateModal(this.value, <?php echo $excuse['id']; ?>, <?php echo htmlspecialchars(json_encode($excuse['full_name']), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode($excuse['event_id']), ENT_QUOTES, 'UTF-8'); ?>, this)"
                                                            data-current-status="<?php echo $excuse['status']; ?>">
                                                        <option value="pending" <?php echo $excuse['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                        <option value="approved" <?php echo $excuse['status'] == 'approved' ? 'selected' : ''; ?>>Approved</option>
                                                        <option value="denied" <?php echo $excuse['status'] == 'denied' ? 'selected' : ''; ?>>Denied</option>
                                                    </select>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <!-- Status badge for archived excuses -->
                                                <span class="status-badge status-archived">
                                                    <i class="fas fa-trash-alt"></i>
                                                    Archived
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <div class="px-6 py-4 border-t border-gray-200 bg-gray-50 flex justify-end">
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
                        $count_query .= " AND (ca.first_name LIKE ? OR ca.middle_name LIKE ? OR ca.last_name LIKE ? OR TRIM(CONCAT_WS(' ', ca.first_name, NULLIF(TRIM(ca.middle_name), ''), ca.last_name)) LIKE ?)";
                        $count_params = [$search, $search, $search, $search];
                    }
                    if ($platoon) {
                        $count_query .= " AND ca.platoon = ?";
                        $count_params[] = $platoon;
                    }
                    if ($company) {
                        $count_query .= " AND ca.company = ?";
                        $count_params[] = $company;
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
    <div id="statusUpdateModal" class="fixed inset-0 modal-overlay hidden z-50 flex items-center justify-center overflow-y-auto p-4 sm:p-6">
        <div class="modal-content w-full max-w-2xl">
            <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
                <div id="statusModalHeader" class="bg-blue-600 px-8 py-6">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-4">
                            <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                                <i id="statusModalHeaderIcon" class="fas fa-pen text-white text-2xl"></i>
                            </div>
                            <div>
                                <h3 id="statusModalTitle" class="text-xl font-bold text-white">Update Status</h3>
                                <p id="statusModalSubtitle" class="text-blue-100 text-sm mt-1">Review the details before proceeding</p>
                            </div>
                        </div>
                        <button type="button" onclick="closeStatusUpdateModal()" class="text-white/80 hover:text-white transition-colors">
                            <i class="fas fa-times text-xl"></i>
                        </button>
                    </div>
                </div>

                <form id="statusUpdateForm" method="POST">
                    <input type="hidden" name="excuse_id" id="statusExcuseId">
                    <input type="hidden" name="status" id="statusValue">
                    <input type="hidden" name="update_excuse_status" value="1">

                    <div class="p-8">
                        <div class="text-center mb-6">
                            <div id="statusModalIconWrap" class="mx-auto flex items-center justify-center h-20 w-20 rounded-full mb-4 border-4">
                                <i id="statusModalIcon" class="fas text-3xl"></i>
                            </div>
                            <h4 id="statusModalTitleText" class="text-lg font-semibold text-gray-900 mb-3">
                                Individual Status Update
                            </h4>
                            <p id="statusModalMessage" class="text-gray-600 text-sm max-w-md mx-auto">
                                Are you sure you want to update this excuse request status?
                            </p>
                        </div>

                        <div class="space-y-4">
                            <div class="grid gap-4 md:grid-cols-2">
                                <div class="bg-gray-50 rounded-xl p-4 border border-gray-200">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center">
                                            <i class="fas fa-user text-blue-600"></i>
                                        </div>
                                        <div>
                                            <p class="text-sm font-semibold text-gray-700">Cadet</p>
                                            <p id="statusCadetName" class="text-base font-semibold text-gray-900">-</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="bg-gray-50 rounded-xl p-4 border border-gray-200">
                                    <div class="flex items-center gap-3">
                                        <div id="statusTargetIconWrap" class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center">
                                            <i id="statusTargetIcon" class="fas fa-pen text-blue-600"></i>
                                        </div>
                                        <div>
                                            <p class="text-sm font-semibold text-gray-700">New Status</p>
                                            <p id="statusTargetLabel" class="text-2xl font-bold text-blue-600">Pending</p>
                                            <p class="text-xs text-gray-500 mt-1">
                                                Current:
                                                <span id="statusCurrentLabel" class="font-semibold text-gray-700">Pending</span>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div id="attendanceNotice" class="hidden rounded-xl p-5 border">
                                <div class="flex items-start gap-3">
                                    <i id="attendanceNoticeIcon" class="fas fa-info-circle text-lg mt-0.5"></i>
                                    <div class="text-sm">
                                        <p id="attendanceNoticeTitle" class="font-semibold mb-1">Attendance Update</p>
                                        <p id="attendanceNoticeText" class="leading-relaxed">
                                            Approving this excuse will automatically mark attendance as excused for the associated event.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div id="statusInfo" class="rounded-xl p-5 border">
                                <div class="flex items-start gap-3">
                                    <i id="statusInfoIcon" class="fas fa-info-circle text-lg mt-0.5"></i>
                                    <div class="text-sm">
                                        <p id="statusInfoTitle" class="font-semibold mb-1">Status Information</p>
                                        <p id="statusInfoText" class="leading-relaxed">The status will be updated and the cadet will be notified.</p>
                                    </div>
                                </div>
                            </div>

                            <div class="bg-gray-50 rounded-xl p-5 border border-gray-200">
                                <label for="statusRemarks" class="block text-sm font-semibold text-gray-700 mb-3">
                                    <i class="fas fa-pen mr-2 text-gray-500"></i>
                                    Remarks (Optional)
                                </label>
                                <textarea name="remarks" id="statusRemarks" rows="4"
                                          class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 transition-all text-sm resize-none"
                                          placeholder="Add any remarks or notes..."></textarea>
                            </div>
                        </div>

                        <div class="flex gap-4 pt-6 border-t border-gray-200 mt-6">
                            <button type="button" onclick="closeStatusUpdateModal()"
                                    class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                                <i class="fas fa-times"></i>
                                Cancel
                            </button>
                            <button type="submit" id="statusConfirmBtn"
                                    class="flex-1 px-6 py-4 text-white rounded-xl transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl">
                                <i id="statusConfirmBtnIcon" class="fas fa-check-circle"></i>
                                <span id="statusConfirmBtnText">Confirm Update</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Delete Modal -->
    <div id="deleteModal" class="fixed inset-0 hidden z-50 flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4 backdrop-blur-sm sm:p-6">
        <div class="modal-content w-full max-w-md">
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
    <div id="restoreModal" class="fixed inset-0 hidden z-50 flex items-center justify-center overflow-y-auto bg-gray-900/50 p-4 backdrop-blur-sm sm:p-6">
        <div class="modal-content w-full max-w-md">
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

    <!-- Bulk Action Confirmation Modal -->
    <div id="bulkActionConfirmModal" class="fixed inset-0 modal-overlay hidden z-50 flex items-center justify-center overflow-y-auto p-4 sm:p-6">
        <div class="modal-content w-full max-w-2xl">
            <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
                <div id="bulkActionConfirmHeader" class="bg-blue-600 px-8 py-6">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-4">
                            <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                                <i id="bulkActionHeaderIcon" class="fas fa-tasks text-white text-2xl"></i>
                            </div>
                            <div>
                                <h3 id="bulkActionConfirmTitle" class="text-xl font-bold text-white">Confirm Bulk Action</h3>
                                <p id="bulkActionConfirmSubtitle" class="text-blue-100 text-sm mt-1">Review the details before proceeding</p>
                            </div>
                        </div>
                        <button onclick="closeBulkActionConfirmModal()" class="text-white/80 hover:text-white transition-colors">
                            <i class="fas fa-times text-xl"></i>
                        </button>
                    </div>
                </div>
                
                <div class="p-8">
                    <div class="text-center mb-6">
                        <div id="bulkActionConfirmIconWrap" class="mx-auto flex items-center justify-center h-20 w-20 rounded-full mb-4 border-4">
                            <i id="bulkActionConfirmIcon" class="fas text-3xl"></i>
                        </div>
                        <h4 id="bulkActionConfirmTitleText" class="text-lg font-semibold text-gray-900 mb-3">
                            Bulk Status Update
                        </h4>
                        <p class="text-gray-600 text-sm max-w-md mx-auto" id="bulkActionConfirmMessage">
                            Are you sure you want to proceed with this bulk action?
                        </p>
                    </div>
                    
                    <div class="space-y-4">
                        <!-- Selected Items Count -->
                        <div class="bg-gray-50 rounded-xl p-4 border border-gray-200">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center">
                                    <i class="fas fa-check-square text-blue-600"></i>
                                </div>
                                <div>
                                    <p class="text-sm font-semibold text-gray-700">Selected Items</p>
                                    <p id="selectedItemsCount" class="text-2xl font-bold text-blue-600">0</p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Selected Items List -->
                        <div id="bulkSelectedList" class="bg-gray-50 rounded-xl p-4 border border-gray-200 max-h-48 overflow-auto hidden">
                            <p class="text-sm font-semibold text-gray-700 mb-2 flex items-center gap-2">
                                <i class="fas fa-list"></i>
                                Selected Excuse Requests:
                            </p>
                            <div id="selectedItemsList" class="text-sm text-gray-600 space-y-1"></div>
                        </div>
                        
                        <!-- Notice Area -->
                        <div id="bulkActionConfirmNotice" class="rounded-xl p-5 border hidden">
                            <div class="flex items-start gap-3">
                                <i id="noticeIcon" class="fas fa-info-circle text-lg mt-0.5"></i>
                                <div class="text-sm">
                                    <p class="font-semibold mb-1" id="noticeTitle">Information</p>
                                    <p id="noticeText" class="leading-relaxed"></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="flex gap-4 pt-6 border-t border-gray-200 mt-6">
                        <button type="button" 
                                onclick="closeBulkActionConfirmModal()" 
                                class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                            <i class="fas fa-times"></i>
                            Cancel
                        </button>
                        <button type="button" id="bulkActionConfirmBtn" 
                                onclick="submitBulkActionConfirmation()" 
                                class="flex-1 px-6 py-4 text-white rounded-xl transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl">
                            <i id="confirmBtnIcon" class="fas"></i>
                            <span id="confirmBtnText">Confirm</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Restore All Modal -->
    <div id="bulkRestoreAllModal" class="fixed inset-0 modal-overlay hidden z-50 flex items-center justify-center overflow-y-auto p-4 sm:p-6">
        <div class="modal-content w-full max-w-2xl">
            <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
                <div class="bg-gradient-to-r from-green-600 to-green-700 px-8 py-6">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-4">
                            <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                                <i class="fas fa-undo-alt text-white text-2xl"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-white">Restore Selected Requests</h3>
                                <p class="text-green-100 text-sm mt-1">Restore items from trash</p>
                            </div>
                        </div>
                        <button onclick="closeBulkRestoreAllModal()" class="text-white/80 hover:text-white transition-colors">
                            <i class="fas fa-times text-xl"></i>
                        </button>
                    </div>
                </div>
                
                <div class="p-8">
                    <div class="text-center mb-6">
                        <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-green-50 mb-4 border-4 border-green-100">
                            <i class="fas fa-folder-open text-green-600 text-3xl"></i>
                        </div>
                        <h4 class="text-lg font-semibold text-gray-900 mb-3">
                            Confirm Bulk Restore
                        </h4>
                        <p class="text-gray-600 text-sm max-w-md mx-auto" id="bulkRestoreAllMessage">
                            Are you sure you want to restore the selected excuse requests from trash?
                        </p>
                    </div>
                    
                    <form id="bulkRestoreAllForm" method="POST" action="excuse_management.php?show_archived=1" class="space-y-6">
                        <input type="hidden" name="bulk_action" value="restore_all">
                        <div id="bulkRestoreAllIds"></div>
                        
                        <!-- Selected Items List -->
                        <div id="bulkRestoreSelectedList" class="bg-gray-50 rounded-xl p-4 border border-gray-200 max-h-48 overflow-auto hidden">
                            <p class="text-sm font-semibold text-gray-700 mb-2 flex items-center gap-2">
                                <i class="fas fa-list"></i>
                                Selected Excuse Requests:
                            </p>
                            <div class="text-sm text-gray-600 space-y-1"></div>
                        </div>
                        
                        <div class="bg-green-50 rounded-xl p-5 border border-green-200">
                            <div class="flex items-start gap-3">
                                <i class="fas fa-info-circle text-green-600 text-lg mt-0.5"></i>
                                <div class="text-sm text-green-800">
                                    <p class="font-semibold mb-2">What happens when you restore items?</p>
                                    <ul class="space-y-2 list-disc list-inside text-green-700">
                                        <li>Excuse requests will be moved back to the active list</li>
                                        <li>Their original status will be preserved</li>
                                        <li>All attachments and details will remain intact</li>
                                        <li>Restored items will appear in the active excuses tab</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        
                        <div class="flex gap-4 pt-6 border-t border-gray-200">
                            <button type="button" 
                                    onclick="closeBulkRestoreAllModal()" 
                                    class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                                <i class="fas fa-times"></i>
                                Cancel
                            </button>
                            <button type="submit" 
                                    class="flex-1 px-6 py-4 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl hover:from-green-700 hover:to-green-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl">
                                <i class="fas fa-undo-alt"></i>
                                Restore Selected
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Permanent Delete Modal -->
    <div id="bulkPermanentDeleteModal" class="fixed inset-0 modal-overlay hidden z-50 flex items-center justify-center overflow-y-auto p-4 sm:p-6">
        <div class="modal-content w-full max-w-2xl">
            <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
                <div class="bg-gradient-to-r from-red-600 to-red-700 px-8 py-6">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-4">
                            <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                                <i class="fas fa-exclamation-triangle text-white text-2xl"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-white">Permanently Delete</h3>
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
                        <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-red-50 mb-4 border-4 border-red-100">
                            <i class="fas fa-trash-alt text-red-600 text-3xl"></i>
                        </div>
                        <h4 class="text-lg font-semibold text-gray-900 mb-3 text-red-600">
                            ⚠️ WARNING: IRREVERSIBLE ACTION ⚠️
                        </h4>
                        <p class="text-gray-600 text-sm max-w-md mx-auto" id="bulkPermanentDeleteMessage">
                            Are you sure you want to permanently delete the selected excuse requests?
                        </p>
                    </div>
                    
                    <div class="space-y-4">
                        <!-- Selected Items List -->
                        <div id="bulkPermanentDeleteSelectedList" class="bg-gray-50 rounded-xl p-4 border border-gray-200 max-h-48 overflow-auto hidden">
                            <p class="text-sm font-semibold text-gray-700 mb-2 flex items-center gap-2">
                                <i class="fas fa-list"></i>
                                Selected Excuse Requests:
                            </p>
                            <div class="text-sm text-gray-600 space-y-1"></div>
                        </div>
                        
                        <div class="bg-red-100 rounded-xl p-5 border border-red-300">
                            <div class="flex items-start gap-3">
                                <i class="fas fa-ban text-red-600 text-lg mt-0.5"></i>
                                <div class="text-sm text-red-800">
                                    <p class="font-semibold mb-2">⚠️ Permanent Deletion Warning ⚠️</p>
                                    <ul class="space-y-2 list-disc list-inside text-red-700">
                                        <li><span class="font-bold">All excuse request data will be permanently erased</span></li>
                                        <li>Any attached files will be deleted from the server</li>
                                        <li>Related attendance records may be affected</li>
                                        <li><span class="font-bold uppercase">This action cannot be reversed</span></li>
                                        <li>Deleted requests cannot be recovered</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Confirmation Checkbox -->
                        <div class="flex items-start gap-3 p-4 bg-gray-50 rounded-xl border border-gray-200">
                            <input type="checkbox" id="confirmPermanentDeleteCheck" class="mt-1 w-5 h-5 rounded border-gray-300 text-red-600 focus:ring-red-500">
                            <label for="confirmPermanentDeleteCheck" class="text-sm text-gray-700 leading-relaxed">
                                I understand that this action is <span class="font-bold text-red-600">permanent and irreversible</span>. The selected excuse requests and all associated data will be <span class="font-bold">permanently deleted</span> from the system.
                            </label>
                        </div>
                    </div>
                    
                    <form id="bulkPermanentDeleteForm" method="POST" action="excuse_management.php?show_archived=1" class="space-y-4">
                        <input type="hidden" name="bulk_action" value="delete">
                        <input type="hidden" name="permanent_delete" value="1">
                        <div id="bulkPermanentDeleteIds"></div>
                        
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
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- View Details Modal -->
    <div id="detailsModal" class="fixed inset-0 hidden z-50 bg-slate-900/50 backdrop-blur-[2px]">
        <div class="flex min-h-full items-center justify-center p-4 sm:p-6 lg:p-8">
            <div class="modal-content w-full max-w-5xl">
                <div class="flex max-h-[90vh] flex-col overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-slate-200">
                    <div class="border-b border-slate-200 px-6 py-5 sm:px-8">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Excuse Management</p>
                                <h3 class="mt-2 text-2xl font-semibold text-slate-900">Excuse Request Details</h3>
                                <p class="mt-1 text-sm text-slate-500">Review submitted details, remarks, and supporting files.</p>
                            </div>
                            <button onclick="closeDetailsModal()" class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-slate-200 text-slate-500 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-700">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="overflow-y-auto px-6 py-6 sm:px-8 sm:py-7" id="detailsContent">
                        <!-- Content will be loaded dynamically -->
                        <div class="py-12 text-center">
                            <i class="fas fa-spinner fa-spin text-4xl text-slate-400"></i>
                            <p class="mt-4 text-sm text-slate-500">Loading excuse request details...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Attachment Preview Modal -->
    <div id="attachmentModal" class="fixed inset-0 hidden z-50 flex items-center justify-center overflow-y-auto bg-gray-900/75 p-4 backdrop-blur-sm sm:p-6">
        <div class="modal-content w-full max-w-4xl">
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
    <div id="multipleAttachmentsModal" class="fixed inset-0 hidden z-50 flex items-center justify-center overflow-y-auto bg-gray-900/75 p-4 backdrop-blur-sm sm:p-6">
        <div class="modal-content w-full max-w-4xl">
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
        let currentBulkActionType = '';
        let currentBulkActionIds = [];
        let currentStatusSelect = null;
        
        // Apply filters
        function applyFilters() {
            document.getElementById('filterForm').submit();
        }
        
        // Reset all filters
        function resetAllFilters() {
            window.location.href = 'excuse_management.php';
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
        function showStatusUpdateModal(newStatus, id, name, eventId, selectElement = null) {
            const currentStatus = selectElement ? selectElement.dataset.currentStatus : '';
            
            if (newStatus === currentStatus) {
                showToast('Status is already set to ' + newStatus, 'info');
                if (selectElement) selectElement.value = currentStatus;
                return;
            }

            currentStatusSelect = selectElement;
            
            document.getElementById('statusExcuseId').value = id;
            document.getElementById('statusValue').value = newStatus;
            
            const statusCapitalized = newStatus.charAt(0).toUpperCase() + newStatus.slice(1);
            const currentStatusCapitalized = currentStatus
                ? currentStatus.charAt(0).toUpperCase() + currentStatus.slice(1)
                : 'Pending';
            const safeName = escapeHtml(name);
            const statusModalHeader = document.getElementById('statusModalHeader');
            const statusModalHeaderIcon = document.getElementById('statusModalHeaderIcon');
            const statusModalSubtitle = document.getElementById('statusModalSubtitle');
            const statusModalTitleText = document.getElementById('statusModalTitleText');
            const statusModalIconWrap = document.getElementById('statusModalIconWrap');
            const statusModalIcon = document.getElementById('statusModalIcon');
            const statusCadetName = document.getElementById('statusCadetName');
            const statusTargetIconWrap = document.getElementById('statusTargetIconWrap');
            const statusTargetIcon = document.getElementById('statusTargetIcon');
            const statusTargetLabel = document.getElementById('statusTargetLabel');
            const statusCurrentLabel = document.getElementById('statusCurrentLabel');
            const statusInfoBox = document.getElementById('statusInfo');
            const statusInfoIcon = document.getElementById('statusInfoIcon');
            const statusInfoTitle = document.getElementById('statusInfoTitle');
            const statusInfoText = document.getElementById('statusInfoText');
            const attendanceNotice = document.getElementById('attendanceNotice');
            const attendanceNoticeIcon = document.getElementById('attendanceNoticeIcon');
            const attendanceNoticeTitle = document.getElementById('attendanceNoticeTitle');
            const attendanceNoticeText = document.getElementById('attendanceNoticeText');
            const statusConfirmBtn = document.getElementById('statusConfirmBtn');
            const statusConfirmBtnIcon = document.getElementById('statusConfirmBtnIcon');
            const statusConfirmBtnText = document.getElementById('statusConfirmBtnText');

            const statusConfig = {
                approved: {
                    showInfo: false,
                    headerClass: 'bg-emerald-600 px-8 py-6',
                    subtitleClass: 'text-emerald-100 text-sm mt-1',
                    title: 'Approve Excuse Request',
                    subtitle: 'Review the approval details before proceeding',
                    titleText: 'Approval Confirmation',
                    message: `Are you sure you want to approve <span class="font-semibold text-gray-900">${safeName}</span>'s excuse request?`,
                    iconWrapClass: 'mx-auto flex items-center justify-center h-20 w-20 rounded-full mb-4 border-4 bg-emerald-50 border-emerald-100',
                    iconClass: 'fas fa-check-circle text-emerald-600 text-3xl',
                    headerIconClass: 'fas fa-check-circle text-white text-2xl',
                    targetWrapClass: 'w-10 h-10 rounded-full bg-emerald-100 flex items-center justify-center',
                    targetIconClass: 'fas fa-check-circle text-emerald-600',
                    targetLabelClass: 'text-2xl font-bold text-emerald-600',
                    infoClass: 'rounded-xl p-5 border bg-emerald-50 border-emerald-200',
                    infoIconClass: 'fas fa-check-circle text-emerald-600 text-lg mt-0.5',
                    infoTitle: 'Approval Information',
                    infoText: 'Approved excuses are marked as resolved, locked from further edits, and the cadet will be notified.',
                    confirmBtnClass: 'flex-1 px-6 py-4 bg-gradient-to-r from-emerald-600 to-green-700 text-white rounded-xl hover:from-emerald-700 hover:to-green-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl',
                    confirmBtnIconClass: 'fas fa-check-circle',
                    confirmBtnText: 'Approve Request'
                },
                denied: {
                    showInfo: true,
                    headerClass: 'bg-rose-600 px-8 py-6',
                    subtitleClass: 'text-rose-100 text-sm mt-1',
                    title: 'Deny Excuse Request',
                    subtitle: 'Review the denial details before proceeding',
                    titleText: 'Denial Confirmation',
                    message: `Are you sure you want to deny <span class="font-semibold text-gray-900">${safeName}</span>'s excuse request?`,
                    iconWrapClass: 'mx-auto flex items-center justify-center h-20 w-20 rounded-full mb-4 border-4 bg-rose-50 border-rose-100',
                    iconClass: 'fas fa-ban text-rose-600 text-3xl',
                    headerIconClass: 'fas fa-ban text-white text-2xl',
                    targetWrapClass: 'w-10 h-10 rounded-full bg-rose-100 flex items-center justify-center',
                    targetIconClass: 'fas fa-ban text-rose-600',
                    targetLabelClass: 'text-2xl font-bold text-rose-600',
                    infoClass: 'rounded-xl p-5 border bg-rose-50 border-rose-200',
                    infoIconClass: 'fas fa-info-circle text-rose-600 text-lg mt-0.5',
                    infoTitle: 'Denial Information',
                    infoText: 'Please add a clear reason for denial so the cadet understands why the request was not approved.',
                    confirmBtnClass: 'flex-1 px-6 py-4 bg-gradient-to-r from-rose-600 to-red-700 text-white rounded-xl hover:from-rose-700 hover:to-red-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl',
                    confirmBtnIconClass: 'fas fa-ban',
                    confirmBtnText: 'Deny Request'
                },
                pending: {
                    showInfo: true,
                    headerClass: 'bg-amber-500 px-8 py-6',
                    subtitleClass: 'text-amber-100 text-sm mt-1',
                    title: 'Return Request to Pending',
                    subtitle: 'Send this excuse request back to the review queue',
                    titleText: 'Pending Status Confirmation',
                    message: `Are you sure you want to move <span class="font-semibold text-gray-900">${safeName}</span>'s excuse request back to pending review?`,
                    iconWrapClass: 'mx-auto flex items-center justify-center h-20 w-20 rounded-full mb-4 border-4 bg-amber-50 border-amber-100',
                    iconClass: 'fas fa-clock text-amber-600 text-3xl',
                    headerIconClass: 'fas fa-clock text-white text-2xl',
                    targetWrapClass: 'w-10 h-10 rounded-full bg-amber-100 flex items-center justify-center',
                    targetIconClass: 'fas fa-clock text-amber-600',
                    targetLabelClass: 'text-2xl font-bold text-amber-600',
                    infoClass: 'rounded-xl p-5 border bg-amber-50 border-amber-200',
                    infoIconClass: 'fas fa-clock text-amber-600 text-lg mt-0.5',
                    infoTitle: 'Pending Information',
                    infoText: 'Returning a request to pending places it back in the review queue so it can be assessed again later.',
                    confirmBtnClass: 'flex-1 px-6 py-4 bg-gradient-to-r from-amber-500 to-yellow-600 text-white rounded-xl hover:from-amber-600 hover:to-yellow-700 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl',
                    confirmBtnIconClass: 'fas fa-clock',
                    confirmBtnText: 'Mark as Pending'
                }
            };

            const config = statusConfig[newStatus] || statusConfig.pending;

            document.getElementById('statusModalTitle').textContent = config.title;
            document.getElementById('statusModalMessage').innerHTML = config.message;
            statusModalHeader.className = config.headerClass;
            statusModalHeaderIcon.className = config.headerIconClass;
            statusModalSubtitle.className = config.subtitleClass;
            statusModalSubtitle.textContent = config.subtitle;
            statusModalTitleText.textContent = config.titleText;
            statusModalIconWrap.className = config.iconWrapClass;
            statusModalIcon.className = config.iconClass;
            statusCadetName.textContent = name;
            statusTargetIconWrap.className = config.targetWrapClass;
            statusTargetIcon.className = config.targetIconClass;
            statusTargetLabel.className = config.targetLabelClass;
            statusTargetLabel.textContent = statusCapitalized;
            statusCurrentLabel.textContent = currentStatusCapitalized;
            statusInfoBox.className = config.infoClass;
            statusInfoIcon.className = config.infoIconClass;
            statusInfoTitle.textContent = config.infoTitle;
            statusInfoText.textContent = config.infoText;
            if (config.showInfo === false) {
                statusInfoBox.classList.add('hidden');
            } else {
                statusInfoBox.classList.remove('hidden');
            }
            statusConfirmBtn.className = config.confirmBtnClass;
            statusConfirmBtnIcon.className = config.confirmBtnIconClass;
            statusConfirmBtnText.textContent = config.confirmBtnText;

            if (newStatus === 'approved' && eventId && eventId !== '' && eventId !== '0' && eventId !== 'null') {
                attendanceNotice.className = 'rounded-xl p-5 border bg-emerald-50 border-emerald-200';
                attendanceNotice.classList.remove('hidden');
                attendanceNoticeIcon.className = 'fas fa-calendar-check text-emerald-600 text-lg mt-0.5';
                attendanceNoticeTitle.textContent = 'Attendance Update';
                attendanceNoticeText.textContent = 'Approving this excuse will automatically mark attendance as excused for the associated event.';
            } else {
                attendanceNotice.classList.add('hidden');
            }
            
            document.getElementById('statusRemarks').value = '';
            document.getElementById('statusUpdateModal').classList.remove('hidden');
        }
        
        function closeStatusUpdateModal() {
            document.getElementById('statusUpdateModal').classList.add('hidden');
            document.getElementById('statusUpdateForm').reset();
            document.getElementById('attendanceNotice').classList.add('hidden');
            if (currentStatusSelect) {
                currentStatusSelect.value = currentStatusSelect.dataset.currentStatus || '';
                currentStatusSelect = null;
            }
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

        function getSelectedExcuseIds() {
            return Array.from(document.querySelectorAll('.row-checkbox:checked:not(:disabled)')).map(cb => cb.value);
        }

        function getSelectedExcuseNames() {
            const names = [];
            document.querySelectorAll('.row-checkbox:checked:not(:disabled)').forEach(cb => {
                const row = cb.closest('tr');
                if (row) {
                    const nameCell = row.querySelector('td:first-child .font-semibold');
                    if (nameCell) {
                        names.push(nameCell.textContent.trim());
                    }
                }
            });
            return names;
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function formatSelectedExcuseText(count) {
            return count === 1 ? '1 selected excuse request' : `${count} selected excuse requests`;
        }

        function updateSelectedCount() {
            let count = 0;
            document.querySelectorAll('.row-checkbox:not(:disabled)').forEach(cb => {
                if (cb.checked) {
                    count++;
                }
            });

            document.getElementById('selectedCount').textContent = count + ' selected';
            
            // Update buttons based on view
            const isArchived = <?php echo json_encode($show_archived); ?>;
            
            if (!isArchived) {
                // Active view buttons
                const approveBtn = document.getElementById('bulkApproveBtn');
                const denyBtn = document.getElementById('bulkDenyBtn');
                const trashBtn = document.getElementById('bulkTrashBtn');
                
                if (approveBtn) approveBtn.disabled = count === 0;
                if (denyBtn) denyBtn.disabled = count === 0;
                if (trashBtn) trashBtn.disabled = count === 0;
            } else {
                // Trash view buttons
                const restoreBtn = document.getElementById('bulkRestoreBtn');
                const permanentDeleteBtn = document.getElementById('bulkPermanentDeleteBtn');
                
                if (restoreBtn) restoreBtn.disabled = count === 0;
                if (permanentDeleteBtn) permanentDeleteBtn.disabled = count === 0;
            }
        }

        function showBulkActionConfirmModal(actionType) {
            const selected = getSelectedExcuseIds();
            if (selected.length === 0) {
                showToast('Please select at least one item', 'warning');
                return;
            }

            currentBulkActionType = actionType;
            currentBulkActionIds = selected;

            const count = selected.length;
            const modal = document.getElementById('bulkActionConfirmModal');
            const header = document.getElementById('bulkActionConfirmHeader');
            const title = document.getElementById('bulkActionConfirmTitle');
            const subtitle = document.getElementById('bulkActionConfirmSubtitle');
            const titleText = document.getElementById('bulkActionConfirmTitleText');
            const message = document.getElementById('bulkActionConfirmMessage');
            const notice = document.getElementById('bulkActionConfirmNotice');
            const noticeTitle = document.getElementById('noticeTitle');
            const noticeText = document.getElementById('noticeText');
            const iconWrap = document.getElementById('bulkActionConfirmIconWrap');
            const icon = document.getElementById('bulkActionConfirmIcon');
            const headerIcon = document.getElementById('bulkActionHeaderIcon');
            const confirmBtn = document.getElementById('bulkActionConfirmBtn');
            const confirmBtnIcon = document.getElementById('confirmBtnIcon');
            const confirmBtnText = document.getElementById('confirmBtnText');
            const selectedCountSpan = document.getElementById('selectedItemsCount');
            const selectedListDiv = document.getElementById('bulkSelectedList');
            const selectedListContent = document.getElementById('selectedItemsList');
            
            selectedCountSpan.textContent = count;
            
            // Populate selected items list
            if (selected.length > 0) {
                selectedListDiv.classList.remove('hidden');
                const names = getSelectedExcuseNames();
                let listHtml = '';
                const maxShow = 10;
                const shown = names.slice(0, maxShow);
                const moreCount = names.length - shown.length;
                
                shown.forEach((name, idx) => {
                    listHtml += `<div class="flex items-center gap-2 py-1 border-b border-gray-100 last:border-0">
                        <span class="w-6 h-6 rounded-full bg-blue-100 flex items-center justify-center text-xs font-bold text-blue-600">${idx + 1}</span>
                        <span class="font-medium">${escapeHtml(name)}</span>
                    </div>`;
                });
                
                if (moreCount > 0) {
                    listHtml += `<div class="text-gray-500 text-xs pt-1">and ${moreCount} more...</div>`;
                }
                
                selectedListContent.innerHTML = listHtml;
            }

            if (actionType === 'approve') {
                header.className = 'bg-emerald-600 px-8 py-6';
                title.textContent = 'Approve Selected Requests';
                subtitle.textContent = 'Approve multiple excuse requests at once';
                subtitle.className = 'text-emerald-100 text-sm mt-1';
                titleText.textContent = 'Bulk Approval Confirmation';
                message.textContent = `Are you sure you want to approve ${count} selected excuse request${count > 1 ? 's' : ''}?`;
                
                notice.classList.remove('hidden');
                notice.classList.remove('bg-red-50', 'bg-amber-50', 'border-red-200', 'border-amber-200');
                notice.classList.add('bg-emerald-50', 'border-emerald-200');
                noticeTitle.innerHTML = '<i class="fas fa-check-circle mr-2"></i>Approval Information';
                noticeText.innerHTML = 'Approved excuses will be marked as resolved. If associated with an event, attendance will be automatically marked as excused.';
                
                iconWrap.className = 'mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-emerald-50 border-4 border-emerald-100';
                icon.className = 'fas fa-check-circle text-emerald-600 text-3xl';
                headerIcon.className = 'fas fa-check-circle text-white text-2xl';
                
                confirmBtn.className = 'flex-1 px-6 py-4 bg-gradient-to-r from-emerald-600 to-green-700 text-white rounded-xl hover:from-emerald-700 hover:to-green-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl';
                confirmBtnIcon.className = 'fas fa-check-circle';
                confirmBtnText.textContent = 'Approve Selected';
                
            } else if (actionType === 'deny') {
                header.className = 'bg-rose-600 px-8 py-6';
                title.textContent = 'Deny Selected Requests';
                subtitle.textContent = 'Deny multiple excuse requests at once';
                subtitle.className = 'text-rose-100 text-sm mt-1';
                titleText.textContent = 'Bulk Denial Confirmation';
                message.textContent = `Are you sure you want to deny ${count} selected excuse request${count > 1 ? 's' : ''}?`;
                
                notice.classList.remove('hidden');
                notice.classList.remove('bg-emerald-50', 'bg-amber-50', 'border-emerald-200', 'border-amber-200');
                notice.classList.add('bg-rose-50', 'border-rose-200');
                noticeTitle.innerHTML = '<i class="fas fa-ban mr-2"></i>Denial Information';
                noticeText.innerHTML = 'Denied requests will stay in the records with their updated review status. Provide a reason for denial to inform cadets.';
                
                iconWrap.className = 'mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-rose-50 border-4 border-rose-100';
                icon.className = 'fas fa-ban text-rose-600 text-3xl';
                headerIcon.className = 'fas fa-ban text-white text-2xl';
                
                confirmBtn.className = 'flex-1 px-6 py-4 bg-gradient-to-r from-rose-600 to-red-700 text-white rounded-xl hover:from-rose-700 hover:to-red-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl';
                confirmBtnIcon.className = 'fas fa-ban';
                confirmBtnText.textContent = 'Deny Selected';
                
            } else if (actionType === 'trash') {
                header.className = 'bg-slate-700 px-8 py-6';
                title.textContent = 'Move to Trash';
                subtitle.textContent = 'Move selected items to trash';
                subtitle.className = 'text-slate-200 text-sm mt-1';
                titleText.textContent = 'Confirm Move to Trash';
                message.textContent = `Are you sure you want to move ${count} selected excuse request${count > 1 ? 's' : ''} to trash?`;
                
                notice.classList.remove('hidden');
                notice.classList.remove('bg-emerald-50', 'bg-rose-50', 'border-emerald-200', 'border-rose-200');
                notice.classList.add('bg-amber-50', 'border-amber-200');
                noticeTitle.innerHTML = '<i class="fas fa-trash-alt mr-2"></i>Trash Information';
                noticeText.innerHTML = 'Items moved to trash can be restored later from the Trash tab. You can also permanently delete them from trash.';
                
                iconWrap.className = 'mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-amber-50 border-4 border-amber-100';
                icon.className = 'fas fa-trash-alt text-amber-600 text-3xl';
                headerIcon.className = 'fas fa-trash-alt text-white text-2xl';
                
                confirmBtn.className = 'flex-1 px-6 py-4 bg-gradient-to-r from-slate-700 to-slate-800 text-white rounded-xl hover:from-slate-800 hover:to-slate-900 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl';
                confirmBtnIcon.className = 'fas fa-trash-alt';
                confirmBtnText.textContent = 'Move to Trash';
            }

            modal.classList.remove('hidden');
        }

        function closeBulkActionConfirmModal() {
            document.getElementById('bulkActionConfirmModal').classList.add('hidden');
            currentBulkActionType = '';
            currentBulkActionIds = [];
        }

        function submitBulkActionConfirmation() {
            if (!currentBulkActionIds.length) {
                closeBulkActionConfirmModal();
                showToast('Please select at least one item', 'warning');
                return;
            }

            if (currentBulkActionType === 'approve') {
                bulkUpdateStatus(currentBulkActionIds, 'approved');
            } else if (currentBulkActionType === 'deny') {
                bulkUpdateStatus(currentBulkActionIds, 'denied');
            } else if (currentBulkActionType === 'trash') {
                bulkDelete(currentBulkActionIds, false);
            }
            
            closeBulkActionConfirmModal();
        }

        function showBulkRestoreAllModal() {
            const selected = getSelectedExcuseIds();
            if (selected.length === 0) {
                showToast('Please select at least one item to restore', 'warning');
                return;
            }
            
            const modal = document.getElementById('bulkRestoreAllModal');
            const message = document.getElementById('bulkRestoreAllMessage');
            const idsContainer = document.getElementById('bulkRestoreAllIds');
            const selectedList = document.getElementById('bulkRestoreSelectedList');
            const selectedListContent = selectedList.querySelector('div:last-child');
            
            // Clear previous hidden inputs
            idsContainer.innerHTML = '';
            
            // Create hidden inputs for each selected ID
            selected.forEach((id, index) => {
                const idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.name = `excuse_ids[${index}]`;
                idInput.value = id;
                idsContainer.appendChild(idInput);
            });
            
            const count = selected.length;
            message.textContent = count === 1
                ? 'Are you sure you want to restore 1 selected excuse request from trash?'
                : `Are you sure you want to restore ${count} selected excuse requests from trash?`;
            
            // Populate selected items list
            if (selectedList && selectedListContent) {
                const names = getSelectedExcuseNames();
                let listHtml = '<div class="space-y-2">';
                const maxShow = 10;
                const shown = names.slice(0, maxShow);
                const moreCount = names.length - shown.length;
                
                shown.forEach((name, idx) => {
                    listHtml += `<div class="flex items-center gap-2 py-2 border-b border-gray-100 last:border-0">
                        <span class="w-6 h-6 rounded-full bg-green-100 flex items-center justify-center text-xs font-bold text-green-600">${idx + 1}</span>
                        <span class="font-medium">${escapeHtml(name)}</span>
                    </div>`;
                });
                
                if (moreCount > 0) {
                    listHtml += `<div class="text-gray-500 text-xs pt-2">and ${moreCount} more...</div>`;
                }
                
                listHtml += '</div>';
                selectedListContent.innerHTML = listHtml;
                selectedList.classList.remove('hidden');
            }
            
            modal.classList.remove('hidden');
        }

        function closeBulkRestoreAllModal() {
            document.getElementById('bulkRestoreAllModal').classList.add('hidden');
            document.getElementById('bulkRestoreAllIds').innerHTML = '';
            const selectedList = document.getElementById('bulkRestoreSelectedList');
            if (selectedList) {
                selectedList.classList.add('hidden');
            }
        }

        function showBulkPermanentDeleteModal() {
            const selected = getSelectedExcuseIds();
            if (selected.length === 0) {
                showToast('Please select at least one item to delete', 'warning');
                return;
            }
            
            const modal = document.getElementById('bulkPermanentDeleteModal');
            const message = document.getElementById('bulkPermanentDeleteMessage');
            const idsContainer = document.getElementById('bulkPermanentDeleteIds');
            const selectedList = document.getElementById('bulkPermanentDeleteSelectedList');
            const selectedListContent = selectedList.querySelector('div:last-child');
            const confirmCheck = document.getElementById('confirmPermanentDeleteCheck');
            const confirmBtn = document.getElementById('confirmPermanentDeleteBtn');
            
            // Clear previous hidden inputs
            idsContainer.innerHTML = '';
            
            // Create hidden inputs for each selected ID
            selected.forEach((id, index) => {
                const idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.name = `excuse_ids[${index}]`;
                idInput.value = id;
                idsContainer.appendChild(idInput);
            });
            
            const count = selected.length;
            message.textContent = `Are you sure you want to permanently delete ${count} selected excuse request${count > 1 ? 's' : ''}? This action cannot be undone.`;
            
            // Reset confirmation checkbox
            if (confirmCheck) {
                confirmCheck.checked = false;
            }
            if (confirmBtn) {
                confirmBtn.disabled = true;
                confirmBtn.classList.add('opacity-50', 'cursor-not-allowed');
            }
            
            // Populate selected items list
            if (selectedList && selectedListContent) {
                const names = getSelectedExcuseNames();
                let listHtml = '<div class="space-y-2">';
                const maxShow = 10;
                const shown = names.slice(0, maxShow);
                const moreCount = names.length - shown.length;
                
                shown.forEach((name, idx) => {
                    listHtml += `<div class="flex items-center gap-2 py-2 border-b border-gray-100 last:border-0">
                        <span class="w-6 h-6 rounded-full bg-red-100 flex items-center justify-center text-xs font-bold text-red-600">${idx + 1}</span>
                        <span class="font-medium">${escapeHtml(name)}</span>
                    </div>`;
                });
                
                if (moreCount > 0) {
                    listHtml += `<div class="text-gray-500 text-xs pt-2">and ${moreCount} more...</div>`;
                }
                
                listHtml += '</div>';
                selectedListContent.innerHTML = listHtml;
                selectedList.classList.remove('hidden');
            }
            
            modal.classList.remove('hidden');
        }

        function closeBulkPermanentDeleteModal() {
            document.getElementById('bulkPermanentDeleteModal').classList.add('hidden');
            document.getElementById('bulkPermanentDeleteIds').innerHTML = '';
            const selectedList = document.getElementById('bulkPermanentDeleteSelectedList');
            if (selectedList) {
                selectedList.classList.add('hidden');
            }
            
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
        }

        function submitBulkPermanentDelete() {
            const selected = getSelectedExcuseIds();
            if (selected.length === 0) {
                showToast('No items selected for deletion', 'warning');
                closeBulkPermanentDeleteModal();
                return;
            }
            
            // Create form and submit
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'excuse_management.php?show_archived=1';
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'bulk_action';
            actionInput.value = 'delete';
            form.appendChild(actionInput);
            
            const permanentInput = document.createElement('input');
            permanentInput.type = 'hidden';
            permanentInput.name = 'permanent_delete';
            permanentInput.value = '1';
            form.appendChild(permanentInput);
            
            selected.forEach((id, index) => {
                const idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.name = `excuse_ids[${index}]`;
                idInput.value = id;
                form.appendChild(idInput);
            });
            
            document.body.appendChild(form);
            form.submit();
        }
        
        // View details function
        function handleExcuseRowClick(event, id) {
            if (event.target.closest('button, a, input, select, textarea, label')) {
                return;
            }

            viewDetails(id);
        }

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
            closeMultipleAttachmentsModal();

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
                const link = document.createElement('a');
                link.href = currentAttachmentPath;
                const parts = currentAttachmentPath.split('/');
                link.download = parts[parts.length - 1] || 'attachment';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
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
            document.querySelectorAll('.row-checkbox:not(:disabled)').forEach(cb => cb.checked = false);
            updateSelectedCount();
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
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Add event listeners for checkboxes
            document.querySelectorAll('.row-checkbox:not(:disabled)').forEach(cb => {
                cb.addEventListener('change', updateSelectedCount);
            });
            
            document.getElementById('selectAll')?.addEventListener('change', function(e) {
                if (e.target.checked) {
                    selectAll();
                } else {
                    deselectAll();
                }
            });
            
            // Permanent delete confirmation checkbox handler
            const confirmPermanentCheck = document.getElementById('confirmPermanentDeleteCheck');
            const confirmPermanentBtn = document.getElementById('confirmPermanentDeleteBtn');
            
            if (confirmPermanentCheck && confirmPermanentBtn) {
                confirmPermanentCheck.addEventListener('change', function() {
                    if (this.checked) {
                        confirmPermanentBtn.disabled = false;
                        confirmPermanentBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                    } else {
                        confirmPermanentBtn.disabled = true;
                        confirmPermanentBtn.classList.add('opacity-50', 'cursor-not-allowed');
                    }
                });
            }
            
            // Check for pending items and show notification
            const pendingCount = <?php echo $total_pending; ?>;
            if (pendingCount > 0 && !<?php echo json_encode($show_archived); ?>) {
                showToast(`You have ${pendingCount} pending excuse request${pendingCount > 1 ? 's' : ''} to review`, 'info');
            }

            updateSelectedCount();
        });
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = ['statusUpdateModal', 'deleteModal', 'restoreModal', 'bulkActionConfirmModal', 'bulkRestoreAllModal', 'bulkPermanentDeleteModal', 'detailsModal', 'attachmentModal', 'multipleAttachmentsModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (event.target == modal) {
                    if (modalId === 'statusUpdateModal') closeStatusUpdateModal();
                    if (modalId === 'deleteModal') closeDeleteModal();
                    if (modalId === 'restoreModal') closeRestoreModal();
                    if (modalId === 'bulkActionConfirmModal') closeBulkActionConfirmModal();
                    if (modalId === 'bulkRestoreAllModal') closeBulkRestoreAllModal();
                    if (modalId === 'bulkPermanentDeleteModal') closeBulkPermanentDeleteModal();
                    if (modalId === 'detailsModal') closeDetailsModal();
                    if (modalId === 'attachmentModal') closeAttachmentModal();
                    if (modalId === 'multipleAttachmentsModal') closeMultipleAttachmentsModal();
                }
            });
        };
    </script>
</body>
</html>
