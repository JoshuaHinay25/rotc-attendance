<?php
// announcements.php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
requireAdminLogin();

// CSRF Protection - Generate token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Auto-expire announcements (run this on every page load)
try {
    $pdo->prepare("
        UPDATE announcements 
        SET status = 'expired' 
        WHERE status = 'published' 
        AND expires_at < NOW()
    ")->execute();
} catch (PDOException $e) {
    // Log error but don't disrupt user experience
    error_log("Auto-expire failed: " . $e->getMessage());
}

$action = isset($_GET['action']) ? sanitize_input($_GET['action']) : 'list';
$allowed_actions = ['list', 'add', 'edit', 'view'];
if (!in_array($action, $allowed_actions, true)) {
    $action = 'list';
}
$message = isset($_SESSION['message']) ? $_SESSION['message'] : '';
$error = isset($_SESSION['error']) ? $_SESSION['error'] : '';
unset($_SESSION['message'], $_SESSION['error']);

// Handle actions with CSRF protection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (
        !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $_SESSION['error'] = "Security validation failed. Please try again.";
        header('Location: announcements.php');
        exit();
    }
    
    if (isset($_POST['publish_announcement'])) {
        // Validate required fields
        $errors = [];
        
        if (empty($_POST['title'])) $errors[] = "Title is required";
        if (empty($_POST['content'])) $errors[] = "Content is required";
        if (empty($_POST['announcement_date'])) $errors[] = "Date is required";
        if (empty($_POST['announcement_time'])) $errors[] = "Start time is required";
        if (empty($_POST['end_time'])) $errors[] = "End time is required";
        if (empty($_POST['location'])) $errors[] = "Location is required";
        if (empty($_POST['dress_code'])) $errors[] = "Dress code is required";
        
        // Validate time range
        if (!empty($_POST['announcement_time']) && !empty($_POST['end_time'])) {
            if (strtotime($_POST['end_time']) <= strtotime($_POST['announcement_time'])) {
                $errors[] = "End time must be after start time";
            }
        }
        
        // Validate date is not in the past (for new announcements)
        if (!empty($_POST['announcement_date'])) {
            $today = date('Y-m-d');
            if ($_POST['announcement_date'] < $today) {
                $errors[] = "Announcement date cannot be in the past";
            }
        }
        
        if (!empty($errors)) {
            $_SESSION['error'] = implode("\n", $errors);
            header('Location: announcements.php?action=add');
            exit();
        }
        
        // Sanitize and validate inputs
        $title = substr(sanitize_input($_POST['title']), 0, 255);
        $content = sanitize_input($_POST['content']);
        $announcement_date = sanitize_input($_POST['announcement_date']);
        $announcement_time = sanitize_input($_POST['announcement_time']);
        $end_time = sanitize_input($_POST['end_time']);
        $location = substr(sanitize_input($_POST['location']), 0, 255);
        $dress_code = substr(sanitize_input($_POST['dress_code']), 0, 255);
        $notes = isset($_POST['notes']) ? substr(sanitize_input($_POST['notes']), 0, 500) : '';
        
        // Force publish immediately
        $status = 'published';
        
        // Calculate expires_at (default 7 days, can be customized)
        $expiry_days = normalizeExpiryDays($_POST['expiry_days'] ?? 7);
        $expires_at = calculateAnnouncementExpiry($announcement_date, $end_time, $expiry_days);
        if ($expires_at === null) {
            $_SESSION['error'] = "Invalid announcement schedule. Please review the date and time.";
            header('Location: announcements.php?action=add');
            exit();
        }
        
        try {
            $stmt = $pdo->prepare("INSERT INTO announcements 
                (title, content, announcement_date, announcement_time, end_time, 
                 location, dress_code, notes, status, created_by, published_at, expires_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            $published_at = date('Y-m-d H:i:s');
            
            if ($stmt->execute([
                $title, $content, $announcement_date, $announcement_time, $end_time,
                $location, $dress_code, $notes, $status,
                $_SESSION['admin_id'], $published_at, $expires_at
            ])) {
                $announcement_id = $pdo->lastInsertId();
                
                // Log admin action
                logAdminAction($_SESSION['admin_id'], 'CREATE_ANNOUNCEMENT', "Created announcement ID: $announcement_id");
                
                $_SESSION['message'] = "Announcement published successfully!";
                header('Location: announcements.php?action=edit&id=' . $announcement_id);
                exit();
            }
        } catch (PDOException $e) {
            error_log("Announcement creation failed: " . $e->getMessage());
            $_SESSION['error'] = "Failed to create announcement. Please try again.";
            header('Location: announcements.php?action=add');
            exit();
        }
        
    } elseif (isset($_POST['edit_announcement'])) {
        // Similar validation for edit
        $id = (int)$_POST['id'];
        if ($id <= 0) {
            $_SESSION['error'] = "Invalid announcement selected.";
            header('Location: announcements.php');
            exit();
        }
        
        // Validate required fields
        $errors = [];
        if (empty($_POST['title'])) $errors[] = "Title is required";
        if (empty($_POST['content'])) $errors[] = "Content is required";
        if (empty($_POST['announcement_date'])) $errors[] = "Date is required";
        if (empty($_POST['end_time']) || empty($_POST['announcement_time'])) $errors[] = "Times are required";
        if (empty($_POST['location'])) $errors[] = "Location is required";
        if (empty($_POST['dress_code'])) $errors[] = "Dress code is required";
        
        // Validate time range
        if (!empty($_POST['announcement_time']) && !empty($_POST['end_time'])) {
            if (strtotime($_POST['end_time']) <= strtotime($_POST['announcement_time'])) {
                $errors[] = "End time must be after start time";
            }
        }

        // Check if publish button was clicked
        $is_publishing = isset($_POST['publish_now']);
        $status = $is_publishing
            ? 'published'
            : normalizeAnnouncementStatus(sanitize_input($_POST['status'] ?? ''), null);
        if (!$is_publishing && $status === null) {
            $errors[] = "Invalid status selected";
        }
        
        if (!empty($errors)) {
            $_SESSION['error'] = implode("\n", $errors);
            header('Location: announcements.php?action=edit&id=' . $id);
            exit();
        }
        
        $title = substr(sanitize_input($_POST['title']), 0, 255);
        $content = sanitize_input($_POST['content']);
        $announcement_date = sanitize_input($_POST['announcement_date']);
        $announcement_time = sanitize_input($_POST['announcement_time']);
        $end_time = sanitize_input($_POST['end_time']);
        $location = substr(sanitize_input($_POST['location']), 0, 255);
        $dress_code = substr(sanitize_input($_POST['dress_code']), 0, 255);
        $notes = isset($_POST['notes']) ? substr(sanitize_input($_POST['notes']), 0, 500) : '';
        
        // Get current status to check if we need to update published_at
        $stmt = $pdo->prepare("SELECT status FROM announcements WHERE id = ?");
        $stmt->execute([$id]);
        $current_status = $stmt->fetchColumn();
        if ($current_status === false || !in_array($current_status, ['draft', 'published', 'expired', 'cancelled'], true)) {
            $_SESSION['error'] = "Announcement not found.";
            header('Location: announcements.php');
            exit();
        }
        
        $published_at = null;
        if (($status === 'published' && $current_status !== 'published') || $is_publishing) {
            $published_at = date('Y-m-d H:i:s');
        }
        
        // Update expires_at
        $expiry_days = normalizeExpiryDays($_POST['expiry_days'] ?? 7);
        $expires_at = calculateAnnouncementExpiry($announcement_date, $end_time, $expiry_days);
        if ($expires_at === null) {
            $_SESSION['error'] = "Invalid announcement schedule. Please review the date and time.";
            header('Location: announcements.php?action=edit&id=' . $id);
            exit();
        }
        
        try {
            $query = "UPDATE announcements SET 
                title = ?, content = ?, announcement_date = ?, announcement_time = ?, 
                end_time = ?, location = ?, dress_code = ?, notes = ?, 
                status = ?, updated_at = NOW(), expires_at = ?";
            
            $params = [
                $title, $content, $announcement_date, $announcement_time, $end_time,
                $location, $dress_code, $notes, $status, $expires_at
            ];
            
            if ($published_at) {
                $query .= ", published_at = ?";
                $params[] = $published_at;
            }
            
            $query .= " WHERE id = ?";
            $params[] = $id;
            
            $stmt = $pdo->prepare($query);
            
            if ($stmt->execute($params)) {
                logAdminAction($_SESSION['admin_id'], 'UPDATE_ANNOUNCEMENT', "Updated announcement ID: $id");
                
                $success_message = $is_publishing ? 
                    "Announcement published successfully!" : 
                    "Announcement updated successfully!";
                    
                $_SESSION['message'] = $success_message;
                header('Location: announcements.php');
                exit();
            }
        } catch (PDOException $e) {
            error_log("Announcement update failed: " . $e->getMessage());
            $_SESSION['error'] = "Failed to update announcement. Please try again.";
            header('Location: announcements.php?action=edit&id=' . $id);
            exit();
        }
        
    } elseif (isset($_POST['bulk_delete'])) {
        // Handle bulk deletion of selected announcements
        $ids = isset($_POST['ids']) && is_array($_POST['ids'])
            ? array_values(array_filter(array_map('intval', $_POST['ids']), static function ($value) {
                return $value > 0;
            }))
            : [];
        if (!empty($ids)) {
            try {
                $pdo->beginTransaction();
                // delete read logs for all selected announcements
                $placeholders = rtrim(str_repeat('?,', count($ids)), ',');
                $pdo->prepare("DELETE FROM announcement_read_logs WHERE announcement_id IN ($placeholders)")->execute($ids);

                $stmt = $pdo->prepare("DELETE FROM announcements WHERE id IN ($placeholders)");
                if (!$stmt->execute($ids) || $stmt->rowCount() === 0) {
                    throw new RuntimeException("No announcements were deleted.");
                }

                logAdminAction($_SESSION['admin_id'], 'BULK_DELETE_ANNOUNCEMENTS', 'Deleted announcements IDs: ' . implode(',', $ids));
                $pdo->commit();
                $_SESSION['message'] = "Selected announcements deleted successfully!";
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Bulk deletion failed: " . $e->getMessage());
                $_SESSION['error'] = "Error deleting selected announcements. Please try again.";
            }
        } else {
            $_SESSION['error'] = "No announcements selected for deletion.";
        }

        header('Location: announcements.php');
        exit();
        
    } elseif (isset($_POST['quick_publish'])) {
        $id = (int)$_POST['id'];
        if ($id <= 0) {
            $_SESSION['error'] = "Invalid announcement selected.";
            header('Location: announcements.php');
            exit();
        }
        
        try {
            $stmt = $pdo->prepare("UPDATE announcements SET 
                status = 'published', 
                published_at = NOW(),
                updated_at = NOW(),
                expires_at = CASE
                    WHEN expires_at IS NULL OR expires_at < NOW()
                        THEN DATE_ADD(CONCAT(announcement_date, ' ', end_time), INTERVAL 7 DAY)
                    ELSE expires_at
                END
                WHERE id = ? AND status = 'draft'");
            
            if ($stmt->execute([$id]) && $stmt->rowCount() > 0) {
                logAdminAction($_SESSION['admin_id'], 'PUBLISH_ANNOUNCEMENT', "Published announcement ID: $id");
                $_SESSION['message'] = "Announcement published successfully!";
            } else {
                $_SESSION['error'] = "Failed to publish announcement or already published.";
            }
        } catch (PDOException $e) {
            error_log("Announcement publish failed: " . $e->getMessage());
            $_SESSION['error'] = "Error publishing announcement.";
        }
        
        header('Location: announcements.php');
        exit();
        
    }
}

// Get announcement data for edit/view
$announcement = null;
if (($action === 'edit' || $action === 'view') && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $stmt = $pdo->prepare("SELECT a.*, ad.full_name as creator_name 
                          FROM announcements a 
                          LEFT JOIN admins ad ON a.created_by = ad.id 
                          WHERE a.id = ? AND a.status IN ('draft', 'published', 'expired', 'cancelled')");
    $stmt->execute([$id]);
    $announcement = $stmt->fetch();
    
    if (!$announcement) {
        $action = 'list';
        $error = "Announcement not found.";
    }
}


// Helper function for logging admin actions
function logAdminAction($admin_id, $action, $details) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, details, ip_address, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->execute([$admin_id, $action, $details, $_SERVER['REMOTE_ADDR']]);
    } catch (PDOException $e) {
        error_log("Failed to log admin action: " . $e->getMessage());
    }
}


function normalizeAnnouncementStatus($status, $default = null) {
    $allowed_statuses = ['draft', 'published', 'expired', 'cancelled'];
    return in_array($status, $allowed_statuses, true) ? $status : $default;
}


function normalizeAnnouncementFilterStatus($status, $default = null) {
    $allowed_statuses = ['published', 'expired'];
    return in_array($status, $allowed_statuses, true) ? $status : $default;
}


function normalizeExpiryDays($value) {
    $allowed_days = [3, 7, 14, 30];
    $days = (int)$value;
    return in_array($days, $allowed_days, true) ? $days : 7;
}


function calculateAnnouncementExpiry($announcement_date, $end_time, $expiry_days) {
    $event_end = strtotime(trim($announcement_date . ' ' . $end_time));
    if ($event_end === false) {
        return null;
    }

    return date('Y-m-d H:i:s', strtotime('+' . $expiry_days . ' days', $event_end));
}


function inferExpiryDaysFromAnnouncement($announcement) {
    if (
        empty($announcement['announcement_date']) ||
        empty($announcement['end_time']) ||
        empty($announcement['expires_at'])
    ) {
        return 7;
    }

    $event_end = strtotime($announcement['announcement_date'] . ' ' . $announcement['end_time']);
    $expires_at = strtotime($announcement['expires_at']);
    if ($event_end === false || $expires_at === false) {
        return 7;
    }

    $days = (int) round(($expires_at - $event_end) / 86400);
    return normalizeExpiryDays($days);
}


function formatNullableDateTime($value, $format, $fallback = 'Not set') {
    if (empty($value)) {
        return $fallback;
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return $fallback;
    }

    return date($format, $timestamp);
}


function getFilteredAnnouncements($pdo) {
    $where_clauses = ["a.status IN ('draft', 'published', 'expired', 'cancelled')"];
    $params = [];
    
    // Status filter
    if (isset($_GET['status']) && $_GET['status'] !== 'all') {
        $status = normalizeAnnouncementFilterStatus(sanitize_input($_GET['status']), null);
        if ($status !== null) {
            $where_clauses[] = "a.status = ?";
            $params[] = $status;
        }
    }
    
    // Search filter
    if (isset($_GET['search']) && !empty($_GET['search'])) {
        $search = '%' . sanitize_input($_GET['search']) . '%';
        $where_clauses[] = "(title LIKE ? OR content LIKE ? OR location LIKE ?)";
        $params[] = $search;
        $params[] = $search;
        $params[] = $search;
    }
    
    $query = "
        SELECT a.*
        FROM announcements a
        WHERE " . implode(" AND ", $where_clauses) . "
        ORDER BY 
            CASE 
                WHEN a.status = 'published' THEN 1
                WHEN a.status = 'draft' THEN 2
                WHEN a.status = 'expired' THEN 3
                ELSE 4
            END,
            a.announcement_date DESC,
            a.created_at DESC
    ";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// Get statistics
try {
    $stats = $pdo->query("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft,
            SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published,
            SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) as expired,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
            SUM(CASE WHEN announcement_date = CURDATE() THEN 1 ELSE 0 END) as today,
            SUM(CASE WHEN announcement_date > CURDATE() THEN 1 ELSE 0 END) as upcoming
        FROM announcements
        WHERE status IN ('draft', 'published', 'expired', 'cancelled')
    ")->fetch();
} catch (PDOException $e) {
    $stats = ['total' => 0, 'draft' => 0, 'published' => 0, 'expired' => 0, 'cancelled' => 0, 'today' => 0, 'upcoming' => 0];
}

$selected_expiry_days = ($announcement && $action === 'edit') ? inferExpiryDaysFromAnnouncement($announcement) : 7;
$announcements = [];
$announcement_count = 0;
if ($action === 'list') {
    $announcements = getFilteredAnnouncements($pdo);
    $announcement_count = count($announcements);
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcement Management | ROTC System</title>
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
        
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .status-draft { background: #d1d5db; color: #374151; }
        .status-published { background: #dcfce7; color: #166534; }
        .status-expired { background: #fef3c7; color: #92400e; }
        .status-cancelled { background: #fee2e2; color: #991b1b; }
        
        .announcement-card {
            border-left: 4px solid transparent;
            transition: all 0.3s ease;
        }
        
        .announcement-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        }
        
        .table-row-hover:hover {
            background-color: rgba(59, 130, 246, 0.05);
        }
        
        .modal-overlay {
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
        }
        
        /* Modern Form Styles */
        .form-container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .form-section {
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
            overflow: hidden;
            transition: all 0.3s ease;
        }
        
        .form-section-header {
            background: #19222f;
            color: white;
            padding: 1.5rem 2rem;
        }

        .form-section-header-edit {
            background: #1c2634;
        }
        
        .form-section-header h3 {
            font-size: 1.5rem;
            font-weight: 600;
            margin: 0;
        }
        
        .form-section-header p {
            opacity: 0.9;
            font-size: 0.95rem;
            margin-top: 0.25rem;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
            padding: 2rem;
        }
        
        .form-group {
            margin-bottom: 0;
        }
        
        .form-group.full-width {
            grid-column: span 2;
        }
        
        .form-label {
            display: block;
            font-size: 0.875rem;
            font-weight: 600;
            color: #374151;
            margin-bottom: 0.5rem;
        }
        
        .form-label span.required {
            color: #ef4444;
            margin-left: 0.25rem;
        }
        
        .form-input {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 0.95rem;
            transition: all 0.2s ease;
            background: white;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1);
        }
        
        .form-input.error {
            border-color: #ef4444;
            background-color: #fef2f2;
        }
        
        .form-textarea {
            min-height: 120px;
            resize: vertical;
        }
        
        .input-hint {
            font-size: 0.75rem;
            color: #6b7280;
            margin-top: 0.375rem;
        }
        
        /* Modern Button Styles */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            cursor: pointer;
            border: none;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #059669 0%, #10b981 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(5, 150, 105, 0.4);
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(5, 150, 105, 0.5);
        }

        .btn-publish-announcement {
            background: #2563eb;
            color: white;
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.35);
        }

        .btn-publish-announcement:hover {
            transform: translateY(-2px);
            background: #1d4ed8;
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.45);
        }

        .btn-create-announcement {
            background: #2563eb;
            color: white;
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.35);
        }

        .btn-create-announcement:hover {
            transform: translateY(-2px);
            background: #1d4ed8;
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.45);
        }

        .btn-edit-announcement {
            background: #2563eb;
            color: white;
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.35);
        }

        .btn-edit-announcement:hover {
            transform: translateY(-2px);
            background: #1d4ed8;
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.45);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.4);
        }
        
        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.5);
        }
        
        .btn-secondary {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.35);
        }
        
        .btn-secondary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.45);
        }
        
        .btn-outline {
            background: transparent;
            border: 2px solid #e5e7eb;
            color: #4b5563;
        }
        
        .btn-outline:hover {
            border-color: #10b981;
            color: #10b981;
            background: rgba(16, 185, 129, 0.05);
        }
        
        /* Preview Card */
        .preview-card {
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            border-radius: 20px;
            padding: 2rem;
            margin-top: 2rem;
        }
        
        .preview-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #374151;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .preview-content {
            background: white;
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            overflow: hidden;
        }

        .preview-shell {
            min-width: 0;
        }

        .preview-summary {
            min-width: 0;
            width: 100%;
        }

        .preview-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.75rem;
            margin-top: 0.75rem;
        }

        .preview-badge {
            max-width: 100%;
        }

        .preview-grid {
            align-items: start;
        }

        .preview-field {
            min-width: 0;
        }

        .preview-text-wrap {
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .preview-scrollable-copy {
            max-height: 20rem;
            overflow-y: auto;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .preview-note-copy {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        
        /* Publish Badge */
        .publish-badge {
            background: rgba(16, 185, 129, 0.1);
            color: #059669;
            padding: 0.5rem 1rem;
            border-radius: 50px;
            font-size: 0.875rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border: 1px solid rgba(16, 185, 129, 0.2);
        }
        
        /* Floating Action Buttons */
        .floating-actions {
            position: sticky;
            bottom: 2rem;
            right: 2rem;
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
            margin-top: 2rem;
            padding: 1rem;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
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

        .time-picker-trigger.form-input-error {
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
        
        /* Animation */
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .animate-slide-in {
            animation: slideIn 0.3s ease-out;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .form-group.full-width {
                grid-column: span 1;
            }
            
            .floating-actions {
                flex-direction: column;
                position: static;
                background: transparent;
                backdrop-filter: none;
            }
        }
        
        /* Tooltip */
        .tooltip {
            position: relative;
            display: inline-block;
        }
        
        .tooltip:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }
        
        .tooltip-text {
            visibility: hidden;
            opacity: 0;
            width: 200px;
            background: #1f2937;
            color: white;
            text-align: center;
            border-radius: 6px;
            padding: 0.5rem;
            position: absolute;
            z-index: 1;
            bottom: 125%;
            left: 50%;
            transform: translateX(-50%);
            transition: opacity 0.3s;
            font-size: 0.75rem;
            pointer-events: none;
        }
        
        .tooltip-text::after {
            content: "";
            position: absolute;
            top: 100%;
            left: 50%;
            margin-left: -5px;
            border-width: 5px;
            border-style: solid;
            border-color: #1f2937 transparent transparent transparent;
        }
        
        .announcement-table {
            border-collapse: separate;
            border-spacing: 0;
            width: 100%;
            background: #ffffff;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 12px 30px rgba(0,0,0,0.08);
        }
        
        .announcement-table thead th {
            position: sticky;
            top: 0;
            z-index: 5;
            background: linear-gradient(90deg, #1e3a5f 0%, #2d5a7a 100%);
            color: #f8fafc;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            font-size: 12px;
            padding: 14px 16px;
        }
        
        .announcement-table tbody tr:nth-child(even) {
            background: #f8fafc;
        }
        
        .announcement-table tbody tr:hover {
            background: #eef2ff;
            transform: translateY(-1px);
            transition: background 0.18s ease, transform 0.18s ease;
        }
        
        .announcement-table tbody td {
            padding: 14px 16px;
            vertical-align: top;
        }
        
        .announcement-table th:first-child,
        .announcement-table td:first-child {
            border-left: 3px solid transparent;
        }
        
        .announcement-table tbody tr:hover td:first-child {
            border-left-color: #c49a6c;
        }
        
        .announcement-table th:first-child { border-top-left-radius: 14px; }
        .announcement-table th:last-child { border-top-right-radius: 14px; }
        .announcement-table tbody tr:last-child td:first-child { border-bottom-left-radius: 14px; }
        .announcement-table tbody tr:last-child td:last-child { border-bottom-right-radius: 14px; }
        
        @media (max-width: 768px) {
            .announcement-table {
                display: block;
                overflow-x: auto;
                white-space: nowrap;
            }
        }
        
        .animate-fade-in {
            animation: fadeIn 0.3s ease-in;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .form-input-error {
            border-color: #ef4444;
        }
        
        .error-message {
            color: #ef4444;
            font-size: 12px;
            margin-top: 4px;
        }
        
        /* Success Animation */
        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
        }
        
        .publish-pulse {
            animation: pulse 2s infinite;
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

    </style>
</head>
<body class="bg-gray-50">
    <?php include 'dashboard_header.php'; ?>
    
    <div class="main-content ml-72 min-h-screen">
        <!-- Header -->
        <header class="bg-white shadow-sm border-b border-gray-200 px-8 py-6 mb-6">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Announcement Management</h2>
                    <p class="text-gray-600">Create and manage ROTC announcements for cadets</p>
                </div>
                <?php if ($action === 'list'): ?>
                    <a href="?action=add" class="btn btn-create-announcement">
                        <i class="fas fa-bullhorn"></i>
                        <span>Create Announcement</span>
                    </a>
                <?php else: ?>
                    <a href="announcements.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i>
                        <span>Back to Announcements</span>
                    </a>
                <?php endif; ?>
            </div>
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
            
            <!-- Add/Edit Form - Modern Redesign (Publish Only) -->
            <?php if ($action === 'add' || $action === 'edit'): ?>
                <div class="form-container">
                    <!-- Publish Badge -->
                    <div class="flex justify-end mb-4">
                        <div class="publish-badge">
                            <i class="fas fa-globe-asia"></i>
                            <span><?php echo $action === 'add' ? 'Will be published immediately' : 'Status: ' . ucfirst($announcement['status']); ?></span>
                        </div>
                    </div>
                    
                    <!-- Main Form Section -->
                    <div class="form-section animate-slide-in">
                        <div class="form-section-header <?php echo $action === 'edit' ? 'form-section-header-edit' : ''; ?>">
                            <h3>
                                <i class="fas fa-<?php echo $action === 'add' ? 'plus-circle' : 'edit'; ?> mr-2"></i>
                                <?php echo $action === 'add' ? 'Create New Announcement' : 'Edit Announcement'; ?>
                            </h3>
                            <p><?php echo $action === 'add' ? 'Fill in the details below to publish a new announcement' : 'Update the announcement details below'; ?></p>
                        </div>
                        
                        <form method="POST" action="" id="announcementForm" onsubmit="return validateForm()">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            
                            <?php if ($action === 'edit'): ?>
                                <input type="hidden" name="id" value="<?php echo $announcement['id']; ?>">
                                <input type="hidden" name="edit_announcement" value="1">
                            <?php else: ?>
                                <input type="hidden" name="publish_announcement" value="1">
                            <?php endif; ?>
                            
                            <div class="form-grid">
                                <!-- Basic Information Section -->
                                <div class="form-group full-width">
                                    <h4 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                                        <i class="fas fa-info-circle text-green-500"></i>
                                        Basic Information
                                    </h4>
                                </div>
                                
                                <!-- Title -->
                                <div class="form-group full-width">
                                    <label class="form-label">
                                        Announcement Title
                                        <span class="required">*</span>
                                        <span class="tooltip ml-2">
                                            <i class="fas fa-question-circle text-gray-400"></i>
                                            <span class="tooltip-text">Enter a clear, descriptive title for your announcement</span>
                                        </span>
                                    </label>
                                    <input type="text" 
                                           name="title" 
                                           id="title" 
                                           required 
                                           maxlength="255"
                                           value="<?php echo $action === 'edit' ? htmlspecialchars($announcement['title']) : ''; ?>"
                                           class="form-input"
                                           placeholder="e.g., ROTC Field Training Exercise"
                                           autocomplete="off">
                                    <div class="input-hint">
                                        <i class="fas fa-info-circle mr-1"></i>
                                        Max 255 characters. Make it specific and attention-grabbing.
                                    </div>
                                </div>
                                
                                <!-- Schedule Section -->
                                <div class="form-group full-width mt-4">
                                    <h4 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                                        <i class="fas fa-calendar-alt text-green-500"></i>
                                        Schedule Details
                                    </h4>
                                </div>
                                
                                <!-- Date -->
                                <div class="form-group">
                                    <label class="form-label">
                                        Announcement Date
                                        <span class="required">*</span>
                                    </label>
                                    <input type="date" 
                                           name="announcement_date" 
                                           id="announcement_date" 
                                           required
                                           min="<?php echo $action === 'add' ? date('Y-m-d') : ''; ?>"
                                           value="<?php echo $action === 'edit' ? htmlspecialchars($announcement['announcement_date']) : date('Y-m-d'); ?>"
                                           class="form-input">
                                    <div class="input-hint">Select the date of the event</div>
                                </div>
                                
                                <!-- Time Range -->
                                <div class="form-group">
                                    <label class="form-label">
                                        Time Range
                                        <span class="required">*</span>
                                    </label>
                                    <div class="grid grid-cols-2 gap-3">
                                        <div>
                                            <?php $startTimeValue = $action === 'edit' ? htmlspecialchars($announcement['announcement_time']) : '07:00'; ?>
                                            <input type="hidden"
                                                   name="announcement_time"
                                                   id="announcement_time"
                                                   value="<?php echo $startTimeValue; ?>">
                                            <button type="button"
                                                    id="start_time_display"
                                                    class="time-picker-trigger"
                                                    onclick="openTimePicker('announcement_time', 'start_time_display', 'Start Time')">
                                                <span class="time-picker-trigger-meta">
                                                    <span class="time-picker-trigger-label">Start Time</span>
                                                    <span class="time-picker-trigger-value"><?php echo date('g:i A', strtotime($startTimeValue)); ?></span>
                                                </span>
                                                <span class="time-picker-trigger-icon">
                                                    <i class="fas fa-clock"></i>
                                                </span>
                                            </button>
                                            <div class="input-hint text-center">Start</div>
                                        </div>
                                        <div>
                                            <?php $endTimeValue = $action === 'edit' ? htmlspecialchars($announcement['end_time']) : '17:00'; ?>
                                            <input type="hidden"
                                                   name="end_time"
                                                   id="end_time"
                                                   value="<?php echo $endTimeValue; ?>">
                                            <button type="button"
                                                    id="end_time_display"
                                                    class="time-picker-trigger"
                                                    onclick="openTimePicker('end_time', 'end_time_display', 'End Time')">
                                                <span class="time-picker-trigger-meta">
                                                    <span class="time-picker-trigger-label">End Time</span>
                                                    <span class="time-picker-trigger-value"><?php echo date('g:i A', strtotime($endTimeValue)); ?></span>
                                                </span>
                                                <span class="time-picker-trigger-icon">
                                                    <i class="fas fa-clock"></i>
                                                </span>
                                            </button>
                                            <div class="input-hint text-center">End</div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Location & Dress Section -->
                                <div class="form-group full-width mt-4">
                                    <h4 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                                        <i class="fas fa-map-marker-alt text-green-500"></i>
                                        Location & Dress Code
                                    </h4>
                                </div>
                                
                                <!-- Location -->
                                <div class="form-group">
                                    <label class="form-label">
                                        Location
                                        <span class="required">*</span>
                                    </label>
                                    <input type="text" 
                                           name="location" 
                                           id="location" 
                                           required 
                                           maxlength="255"
                                           value="<?php echo $action === 'edit' ? htmlspecialchars($announcement['location']) : ''; ?>"
                                           class="form-input"
                                           placeholder="e.g., ROTC Ground, Gymnasium"
                                           autocomplete="off">
                                    <div class="input-hint">Where will this event take place?</div>
                                </div>
                                
                                <!-- Dress Code -->
                                <div class="form-group">
                                    <label class="form-label">
                                        Dress Code
                                        <span class="required">*</span>
                                    </label>
                                    <input type="text" 
                                           name="dress_code" 
                                           id="dress_code" 
                                           required 
                                           maxlength="255"
                                           value="<?php echo $action === 'edit' ? htmlspecialchars($announcement['dress_code']) : ''; ?>"
                                           class="form-input"
                                           placeholder="e.g., Complete Uniform, PT Uniform"
                                           autocomplete="off">
                                    <div class="input-hint">What should participants wear?</div>
                                </div>
                                
                                <!-- Expiry -->
                                <div class="form-group">
                                    <label class="form-label">
                                        Expiry Period
                                    </label>
                                    <select name="expiry_days" class="form-input">
                                        <option value="3">3 days after event</option>
                                        <option value="7" <?php echo $selected_expiry_days == 7 ? 'selected' : ''; ?>>7 days after event</option>
                                        <option value="14" <?php echo $selected_expiry_days == 14 ? 'selected' : ''; ?>>14 days after event</option>
                                        <option value="30" <?php echo $selected_expiry_days == 30 ? 'selected' : ''; ?>>30 days after event</option>
                                    </select>
                                    <div class="input-hint">How long should this announcement be visible?</div>
                                </div>
                                
                                <!-- Status (Edit only) -->
                                <?php if ($action === 'edit'): ?>
                                    <div class="form-group">
                                        <label class="form-label">
                                            Status
                                            <span class="required">*</span>
                                        </label>
                                        <select name="status" required class="form-input">
                                            <option value="draft" <?php echo $announcement['status'] == 'draft' ? 'selected' : ''; ?>>Draft</option>
                                            <option value="published" <?php echo $announcement['status'] == 'published' ? 'selected' : ''; ?>>Published</option>
                                            <option value="cancelled" <?php echo $announcement['status'] == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                        </select>
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Content Section -->
                                <div class="form-group full-width mt-4">
                                    <h4 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                                        <i class="fas fa-file-alt text-green-500"></i>
                                        Announcement Content
                                    </h4>
                                </div>
                                
                                <!-- Notes -->
                                <div class="form-group full-width">
                                    <label class="form-label">
                                        Notes (Optional)
                                        <span class="tooltip ml-2">
                                            <i class="fas fa-question-circle text-gray-400"></i>
                                            <span class="tooltip-text">Add any additional instructions or important notes</span>
                                        </span>
                                    </label>
                                    <textarea name="notes" 
                                              id="notes" 
                                              rows="3" 
                                              maxlength="500"
                                              class="form-input form-textarea"
                                              placeholder="Any additional notes or special instructions..."><?php echo $action === 'edit' ? htmlspecialchars($announcement['notes']) : ''; ?></textarea>
                                    <div class="input-hint">Max 500 characters. Optional but recommended for important details.</div>
                                </div>
                                
                                <!-- Main Content -->
                                <div class="form-group full-width">
                                    <label class="form-label">
                                        Announcement Content
                                        <span class="required">*</span>
                                        <span class="tooltip ml-2">
                                            <i class="fas fa-question-circle text-gray-400"></i>
                                            <span class="tooltip-text">Provide detailed information about the event</span>
                                        </span>
                                    </label>
                                    <textarea name="content" 
                                              id="content" 
                                              required 
                                              rows="8"
                                              class="form-input form-textarea"
                                              placeholder="Provide detailed information about the event including purpose, requirements, and any special instructions..."><?php echo $action === 'edit' ? htmlspecialchars($announcement['content']) : ''; ?></textarea>
                                    <div class="input-hint">
                                        <i class="fas fa-lightbulb text-yellow-500 mr-1"></i>
                                        Tip: Include: What, Who, When, Where, What to Wear, Special Instructions
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Live Preview -->
                            <div class="preview-card">
                                <div class="preview-title">
                                    <i class="fas fa-eye text-green-500"></i>
                                    Live Preview
                                </div>
                                <div class="preview-content">
                                    <div class="announcement-card preview-shell">
                                        <div class="flex flex-wrap items-start gap-4 mb-4">
                                            <div class="preview-summary">
                                                <h4 id="previewTitle" class="preview-text-wrap text-xl font-bold text-gray-800">
                                                    <?php echo $action === 'edit' ? htmlspecialchars($announcement['title']) : 'Announcement Title'; ?>
                                                </h4>
                                                <div class="preview-meta">
                                                    <span class="preview-badge text-sm bg-green-100 text-green-800 px-3 py-1 rounded-full">
                                                        <i class="far fa-calendar mr-1"></i>
                                                        <span id="previewDate"><?php echo $action === 'edit' ? date('j F Y', strtotime($announcement['announcement_date'])) : date('j F Y'); ?></span>
                                                    </span>
                                                    <span class="preview-badge text-sm bg-green-100 text-green-800 px-3 py-1 rounded-full">
                                                        <i class="far fa-clock mr-1"></i>
                                                        <span id="previewTime">
                                                            <?php 
                                                            if ($action === 'edit') {
                                                                echo date('g:i A', strtotime($announcement['announcement_time'])) . ' - ' . date('g:i A', strtotime($announcement['end_time']));
                                                            } else {
                                                                echo '7:00 AM - 5:00 PM';
                                                            }
                                                            ?>
                                                        </span>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="preview-grid grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                            <div class="preview-field flex items-start gap-2">
                                                <i class="fas fa-map-marker-alt text-purple-500 mt-1"></i>
                                                <div class="min-w-0 flex-1">
                                                    <div class="text-sm font-medium text-gray-700">Location:</div>
                                                    <div id="previewLocation" class="preview-text-wrap text-sm text-gray-600">
                                                        <?php echo $action === 'edit' ? htmlspecialchars($announcement['location']) : 'ROTC Ground'; ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="preview-field flex items-start gap-2">
                                                <i class="fas fa-tshirt text-yellow-500 mt-1"></i>
                                                <div class="min-w-0 flex-1">
                                                    <div class="text-sm font-medium text-gray-700">Dress Code:</div>
                                                    <div id="previewDress" class="preview-text-wrap text-sm text-gray-600">
                                                        <?php echo $action === 'edit' ? htmlspecialchars($announcement['dress_code']) : 'Complete Uniform'; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-4">
                                            <div class="text-sm font-medium text-gray-700 mb-2">Content:</div>
                                            <div id="previewContent" class="preview-scrollable-copy text-gray-700 bg-gray-50 p-4 rounded-lg">
                                                <?php echo $action === 'edit' ? htmlspecialchars($announcement['content']) : 'Announcement details will appear here...'; ?>
                                            </div>
                                        </div>
                                        
                                        <div id="previewNotesContainer" class="<?php echo ($action === 'edit' && !empty($announcement['notes'])) ? '' : 'hidden'; ?>">
                                            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                                                <div class="flex items-start gap-2">
                                                    <i class="fas fa-exclamation-circle text-yellow-600 mt-1"></i>
                                                    <div>
                                                        <div class="text-sm font-medium text-yellow-800">Important Note:</div>
                                                        <div id="previewNotes" class="preview-note-copy text-sm text-yellow-700 mt-1">
                                                            <?php echo $action === 'edit' ? htmlspecialchars($announcement['notes']) : ''; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Floating Action Buttons -->
                            <div class="floating-actions">
                                <a href="announcements.php" class="btn btn-outline">
                                    <i class="fas fa-times"></i>
                                    Cancel
                                </a>
                                
                                <?php if ($action === 'add'): ?>
                                    <button type="submit" class="btn btn-publish-announcement publish-pulse">
                                        <i class="fas fa-paper-plane"></i>
                                        Publish Announcement
                                    </button>
                                <?php else: ?>
                                    <?php if ($announcement['status'] === 'draft'): ?>
                                        <button type="submit" name="publish_now" value="1" class="btn btn-success publish-pulse">
                                            <i class="fas fa-paper-plane"></i>
                                            Publish Now
                                        </button>
                                    <?php endif; ?>
                                    <button type="submit" name="edit_announcement" value="1" class="btn btn-edit-announcement">
                                        <i class="fas fa-sync-alt"></i>
                                        Update
                                    </button>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
            
            <!-- View Announcement -->
            <?php elseif ($action === 'view' && $announcement): ?>
                <div class="glass-card rounded-xl p-6">
                    <div class="flex justify-between items-start mb-6">
                        <div>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo htmlspecialchars($announcement['title']); ?></h3>
                            <div class="flex items-center gap-4 mt-2 flex-wrap">
                                <span class="status-badge status-<?php echo $announcement['status']; ?>">
                                    <?php echo ucfirst($announcement['status']); ?>
                                </span>
                                <span class="text-sm text-gray-600">
                                    Created by: <?php echo htmlspecialchars($announcement['creator_name']); ?>
                                </span>
                                <span class="text-sm text-gray-600">
                                    Created: <?php echo date('M j, Y g:i A', strtotime($announcement['created_at'])); ?>
                                </span>
                                <?php if ($announcement['published_at']): ?>
                                    <span class="text-sm text-gray-600">
                                        Published: <?php echo date('M j, Y g:i A', strtotime($announcement['published_at'])); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="flex gap-2">
                            <a href="?action=edit&id=<?php echo $announcement['id']; ?>" 
                               class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center gap-2">
                                <i class="fas fa-edit"></i>
                                Edit
                            </a>
                            <a href="announcements.php" 
                               class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center gap-2">
                                <i class="fas fa-arrow-left"></i>
                                Back
                            </a>
                        </div>
                    </div>
                    
                    <!-- Announcement Details -->
                    <div class="announcement-card bg-white rounded-lg p-8 shadow-lg mb-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                            <!-- Left Column -->
                            <div>
                                <div class="space-y-6">
                                    <div>
                                        <h4 class="text-lg font-semibold text-gray-800 mb-2">Event Details</h4>
                                        <div class="space-y-3">
                                            <div class="flex items-start gap-3">
                                                <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center flex-shrink-0">
                                                    <i class="fas fa-calendar-day text-blue-600"></i>
                                                </div>
                                                <div>
                                                    <div class="text-sm font-medium text-gray-700">Date</div>
                                                    <div class="text-lg font-bold text-gray-900">
                                                        <?php echo date('j F Y', strtotime($announcement['announcement_date'])); ?>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="flex items-start gap-3">
                                                <div class="w-8 h-8 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0">
                                                    <i class="fas fa-clock text-green-600"></i>
                                                </div>
                                                <div>
                                                    <div class="text-sm font-medium text-gray-700">Time</div>
                                                    <div class="text-lg font-bold text-gray-900">
                                                        <?php echo date('g:i A', strtotime($announcement['announcement_time'])) . ' - ' . date('g:i A', strtotime($announcement['end_time'])); ?>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="flex items-start gap-3">
                                                <div class="w-8 h-8 rounded-full bg-purple-100 flex items-center justify-center flex-shrink-0">
                                                    <i class="fas fa-map-marker-alt text-purple-600"></i>
                                                </div>
                                                <div>
                                                    <div class="text-sm font-medium text-gray-700">Location</div>
                                                    <div class="text-lg font-bold text-gray-900">
                                                        <?php echo htmlspecialchars($announcement['location']); ?>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="flex items-start gap-3">
                                                <div class="w-8 h-8 rounded-full bg-orange-100 flex items-center justify-center flex-shrink-0">
                                                    <i class="fas fa-clock text-orange-600"></i>
                                                </div>
                                                <div>
                                                    <div class="text-sm font-medium text-gray-700">Expires</div>
                                                    <div class="text-lg font-bold text-gray-900">
                                                        <?php echo date('j F Y', strtotime($announcement['expires_at'])); ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                </div>
                            </div>
                            
                            <!-- Right Column -->
                            <div>
                                <div class="space-y-6">
                                    <div>
                                        <h4 class="text-lg font-semibold text-gray-800 mb-2">Dress Code</h4>
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-full bg-yellow-100 flex items-center justify-center flex-shrink-0">
                                                <i class="fas fa-tshirt text-yellow-600"></i>
                                            </div>
                                            <div class="text-2xl font-bold text-gray-900">
                                                <?php echo htmlspecialchars($announcement['dress_code']); ?>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <?php if ($announcement['notes']): ?>
                                    <div>
                                        <h4 class="text-lg font-semibold text-gray-800 mb-2">Important Notes</h4>
                                        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                                            <div class="text-yellow-800 whitespace-pre-line"><?php echo htmlspecialchars($announcement['notes']); ?></div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    

                                </div>
                            </div>
                        </div>
                        
                        <!-- Content -->
                        <div class="mt-8 pt-8 border-t border-gray-200">
                            <h4 class="text-lg font-semibold text-gray-800 mb-4">Announcement Content</h4>
                            <div class="prose max-w-none">
                                <div class="text-gray-700 whitespace-pre-line text-lg leading-relaxed">
                                    <?php echo nl2br(htmlspecialchars($announcement['content'])); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="flex justify-between items-center pt-6 border-t border-gray-200">
                        <div>
                            <?php if ($announcement['status'] === 'draft'): ?>
                                <form method="POST" action="" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <input type="hidden" name="id" value="<?php echo $announcement['id']; ?>">
                                    <input type="hidden" name="quick_publish" value="1">
                                    <button type="submit" 
                                            class="btn btn-publish-announcement">
                                        <i class="fas fa-paper-plane"></i>
                                        Publish Announcement
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                        

                    </div>
                </div>
            
            <!-- Announcements List -->
            <?php else: ?>
                <!-- Stats Overview -->
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6 mb-6">
                    <div class="bg-white rounded-xl shadow p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Total Announcements</p>
                                <p class="text-2xl font-bold text-gray-800"><?php echo $stats['total']; ?></p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center">
                                <i class="fas fa-bullhorn text-blue-600"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white rounded-xl shadow p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Published</p>
                                <p class="text-2xl font-bold text-green-600"><?php echo $stats['published']; ?></p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center">
                                <i class="fas fa-paper-plane text-green-600"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white rounded-xl shadow p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-gray-600">Expired Announcements</p>
                                <p class="text-2xl font-bold text-red-600"><?php echo $stats['expired']; ?></p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-red-100 flex items-center justify-center">
                                <i class="fas fa-calendar-times text-red-600"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Filter Section -->
                <div class="glass-card rounded-xl p-6 mb-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Filter Announcements</h3>
                    <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                            <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                                <option value="all" <?php echo (!isset($_GET['status']) || $_GET['status'] == 'all') ? 'selected' : ''; ?>>All Status</option>
                                <option value="published" <?php echo (isset($_GET['status']) && $_GET['status'] == 'published') ? 'selected' : ''; ?>>Published</option>
                                <option value="expired" <?php echo (isset($_GET['status']) && $_GET['status'] == 'expired') ? 'selected' : ''; ?>>Expired</option>
                            </select>
                        </div>
                        
                        <div class="md:col-span-1 lg:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 mb-2">Search</label>
                            <div class="flex gap-2">
                                <input type="text" name="search" value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>" 
                                       placeholder="Search by title, content, or location..."
                                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg">
                                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg">
                                    <i class="fas fa-search"></i>
                                </button>
                                <a href="announcements.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
                                    <i class="fas fa-redo"></i>
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
                
                <!-- Announcements Table -->
                <!-- Bulk delete form wraps the table -->
                <form method="POST" id="bulkForm">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="bulk_delete" value="1">
                    <div class="glass-card rounded-xl overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center">
                            <h3 class="text-lg font-semibold text-gray-800">All Announcements</h3>
                            <div class="flex items-center gap-4">
                                <span class="text-sm text-gray-600">
                                    <?php 
                                    $filtered = getFilteredAnnouncements($pdo);
                                    echo count($filtered); ?> announcements found
                                </span>
                                <button type="button" id="bulkDeleteBtn" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg disabled:opacity-50" disabled>
                                    <i class="fas fa-trash mr-1"></i> Delete Selected
                                </button>
                            </div>
                        </div>
                        
                        <div class="overflow-x-auto">
                            <table class="w-full table-auto bg-white shadow-md rounded-lg overflow-hidden">
                                <thead class="bg-gray-800 text-white">
                                    <tr>
                                        <th class="px-6 py-3 text-center">
                                            <input type="checkbox" id="selectAll" class="form-checkbox text-green-600 mx-auto w-5 h-5">
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider">Announcement Title</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider">Date &amp; Time</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider">Status</th>
                                    </tr>
                                </thead>
                            <tbody class="divide-y divide-gray-200 odd:bg-white even:bg-gray-50">
                                <?php
                                $announcements = getFilteredAnnouncements($pdo);
                                
                                if (empty($announcements)): ?>
                                    <tr>
                                        <td colspan="4" class="px-6 py-12 text-center">
                                            <div class="mx-auto w-24 h-24 mb-4 rounded-full bg-gradient-to-br from-gray-100 to-gray-200 flex items-center justify-center">
                                                <i class="fas fa-bullhorn text-gray-400 text-3xl"></i>
                                            </div>
                                            <h3 class="text-lg font-semibold text-gray-700 mb-2">No Announcements Found</h3>
                                            <p class="text-gray-500 max-w-md mx-auto mb-6">
                                                <?php 
                                                if (isset($_GET['status']) || isset($_GET['search'])) {
                                                    echo "No announcements match your filters. Try adjusting your search criteria.";
                                                } else {
                                                    echo "You haven't created any announcements yet. Start by creating your first announcement.";
                                                }
                                                ?>
                                            </p>
                                            <a href="?action=add" class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-lg font-medium">
                                                <i class="fas fa-bullhorn"></i>
                                                Create First Announcement
                                            </a>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($announcements as $ann): ?>
                                        <tr class="announcement-row hover:bg-gray-100 transition-colors cursor-pointer"
                                            onclick="window.location.href='?action=edit&id=<?php echo $ann['id']; ?>'">
                                            <td class="px-6 py-4 text-center">
                                                <input type="checkbox" class="rowCheckbox form-checkbox text-green-600 mx-auto w-5 h-5" name="ids[]" value="<?php echo $ann['id']; ?>" onclick="event.stopPropagation();">
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="flex items-center">
                                                    <div class="flex-shrink-0 w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center">
                                                        <i class="fas fa-bullhorn text-blue-600"></i>
                                                    </div>
                                                    <div class="ml-4 text-sm font-semibold text-gray-900">
                                                        <?php echo htmlspecialchars($ann['title']); ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="text-sm font-medium text-gray-900">
                                                    <?php echo date('j F Y', strtotime($ann['announcement_date'])); ?>
                                                </div>
                                                <div class="text-sm text-gray-600">
                                                    <?php echo date('g:i A', strtotime($ann['announcement_time'])) . ' - ' . date('g:i A', strtotime($ann['end_time'])); ?>
                                                </div>
                                                <div class="text-xs text-gray-500 mt-1">
                                                    Expires: <?php echo date('M j, Y', strtotime($ann['expires_at'])); ?>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="space-y-2">
                                                    <span class="status-badge status-<?php echo $ann['status']; ?>">
                                                        <?php echo ucfirst($ann['status']); ?>
                                                    </span>
                                                    <?php if ($ann['status'] === 'published' && $ann['published_at']): ?>
                                                        <div class="text-xs text-gray-500">
                                                            <?php echo date('M j, g:i A', strtotime($ann['published_at'])); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>
            <?php endif; ?>
        </main>
    </div>
    

    <!-- Time Picker Modal -->
    <div id="timePickerModal" class="fixed inset-0 modal-overlay hidden z-50 flex items-center justify-center p-4">
        <div class="time-picker-dialog">
            <div class="time-picker-dialog-header">
                <div>
                    <h3 class="time-picker-dialog-title">Clock Time Picker</h3>
                    <p id="timePickerContext" class="time-picker-dialog-subtitle">Select a time</p>
                </div>
                <button type="button" class="time-picker-close" onclick="closeTimePicker()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="time-picker-dialog-body">
                <div class="time-picker-digital">
                    <button type="button" id="timePickerHourDisplay" class="time-picker-segment active" onclick="setTimePickerMode('hour')">07</button>
                    <span class="time-picker-separator">:</span>
                    <button type="button" id="timePickerMinuteDisplay" class="time-picker-segment" onclick="setTimePickerMode('minute')">00</button>
                </div>

                <div class="flex justify-center">
                    <div class="time-picker-ampm">
                        <button type="button" id="timePickerAmButton" class="active" onclick="setTimePickerMeridiem('AM')">AM</button>
                        <button type="button" id="timePickerPmButton" onclick="setTimePickerMeridiem('PM')">PM</button>
                    </div>
                </div>

                <p id="timePickerModeHint" class="time-picker-mode-hint">Pick the hour on the clock face</p>

                <div class="clock-face" id="clockFace">
                    <div id="clockOptions" class="clock-options"></div>
                    <div id="clockHand" class="clock-hand"></div>
                    <div class="clock-center"></div>
                </div>

                <div class="time-picker-minute-input-group">
                    <label for="timePickerMinuteInput">Exact minute</label>
                    <input type="number" id="timePickerMinuteInput" min="0" max="59" class="form-input" value="0">
                </div>

                <div class="time-picker-actions">
                    <button type="button" class="btn btn-outline" onclick="closeTimePicker()">Cancel</button>
                    <button type="button" class="btn btn-publish-announcement" onclick="confirmTimePicker()">Apply Time</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Validation Modal -->
    <div id="validationModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-[34rem] max-w-full">
            <div class="bg-white rounded-xl shadow-xl overflow-hidden">
                <div class="p-6 flex items-start justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <div class="h-12 w-12 rounded-full bg-amber-100 flex items-center justify-center">
                            <i class="fas fa-circle-exclamation text-amber-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900">Please fix these issues</h3>
                            <p class="text-sm text-gray-600">Your announcement is missing some required details.</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeValidationModal()" class="text-gray-400 hover:text-gray-600 transition-colors">
                        <i class="fas fa-times text-lg"></i>
                    </button>
                </div>
                <div class="px-6 pb-6">
                    <div id="validationErrorList" class="space-y-2 text-sm text-gray-700"></div>
                    <div class="flex justify-end mt-6">
                        <button type="button" onclick="closeValidationModal()" 
                                class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors font-medium">
                            Back to form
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
                                <h3 class="text-xl font-bold text-white">Delete Announcements</h3>
                                <p class="text-red-100 text-sm mt-1">Permanently remove selected announcements</p>
                            </div>
                        </div>
                        <button onclick="closeBulkModal()" class="text-white/80 hover:text-white transition-colors">
                            <i class="fas fa-times text-xl"></i>
                        </button>
                    </div>
                </div>
                
                <div class="p-8">
                    <div class="text-center mb-6">
                        <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-red-50 mb-4 border-4 border-red-100">
                            <i class="fas fa-exclamation-triangle text-red-600 text-3xl"></i>
                        </div>
                        <h4 class="text-lg font-semibold text-gray-900 mb-3" id="bulkDeleteTitle">
                            Confirm Permanent Deletion
                        </h4>
                        <p class="text-gray-600 text-sm max-w-md mx-auto" id="bulkDeleteMessage">
                            Are you sure you want to delete the selected announcements? This action cannot be undone.
                        </p>
                    </div>
                    
                    <div class="space-y-4">
                        <!-- Selected Items Count -->
                        <div class="bg-gray-50 rounded-xl p-4 border border-gray-200">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full bg-red-100 flex items-center justify-center">
                                    <i class="fas fa-file-alt text-red-600"></i>
                                </div>
                                <div>
                                    <p class="text-sm font-semibold text-gray-700">Selected Announcements</p>
                                    <p id="selectedAnnouncementsCount" class="text-2xl font-bold text-red-600">0</p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Selected Items List -->
                        <div id="selectedAnnouncementsList" class="bg-gray-50 rounded-xl p-4 border border-gray-200 max-h-48 overflow-auto hidden">
                            <p class="text-sm font-semibold text-gray-700 mb-2 flex items-center gap-2">
                                <i class="fas fa-list"></i>
                                Selected Announcements:
                            </p>
                            <div id="selectedAnnouncementsItems" class="text-sm text-gray-600 space-y-1"></div>
                        </div>
                        
                        <!-- Confirmation Checkbox -->
                        <div class="flex items-start gap-3 p-4 bg-gray-50 rounded-xl border border-gray-200">
                            <input type="checkbox" id="confirmBulkDeleteCheck" class="mt-1 w-5 h-5 rounded border-gray-300 text-red-600 focus:ring-red-500">
                            <label for="confirmBulkDeleteCheck" class="text-sm text-gray-700 leading-relaxed">
                                I understand that this action is <span class="font-bold text-red-600">permanent and irreversible</span>. The selected announcements and all associated data will be <span class="font-bold">permanently deleted</span> from the system.
                            </label>
                        </div>
                    </div>
                    
                    <div class="flex gap-4 pt-6 border-t border-gray-200 mt-6">
                        <button type="button" 
                                onclick="closeBulkModal()" 
                                class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                            <i class="fas fa-times"></i>
                            Cancel
                        </button>
                        <button type="button" 
                                id="bulkConfirmBtn" 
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
        const timePickerState = {
            targetInputId: null,
            targetDisplayId: null,
            mode: 'hour',
            hour24: 7,
            minute: 0
        };

        function parseTimeValue(timeValue, fallback = '07:00') {
            const safeValue = typeof timeValue === 'string' && /^\d{2}:\d{2}$/.test(timeValue)
                ? timeValue
                : fallback;
            const [rawHour, rawMinute] = safeValue.split(':');
            return {
                hour24: Math.min(Math.max(parseInt(rawHour, 10) || 0, 0), 23),
                minute: Math.min(Math.max(parseInt(rawMinute, 10) || 0, 0), 59)
            };
        }

        function to24Hour(hour12, meridiem) {
            if (hour12 === 12) {
                return meridiem === 'AM' ? 0 : 12;
            }
            return meridiem === 'PM' ? hour12 + 12 : hour12;
        }

        function getTimePickerHour12() {
            const hour12 = timePickerState.hour24 % 12;
            return hour12 === 0 ? 12 : hour12;
        }

        function getTimePickerMeridiem() {
            return timePickerState.hour24 >= 12 ? 'PM' : 'AM';
        }

        function buildTimeValue(hour24, minute) {
            return `${String(hour24).padStart(2, '0')}:${String(minute).padStart(2, '0')}`;
        }

        function updateTimeTriggerDisplay(displayId, timeValue) {
            const displayButton = document.getElementById(displayId);
            if (!displayButton) return;
            const valueEl = displayButton.querySelector('.time-picker-trigger-value');
            if (valueEl) valueEl.textContent = formatTime(timeValue);
        }

        function renderClockOptions() {
            const clockOptions = document.getElementById('clockOptions');
            const clockFace = document.getElementById('clockFace');
            if (!clockOptions || !clockFace) return;

            clockOptions.innerHTML = '';
            const size = clockFace.clientWidth || 260;
            const center = size / 2;
            const radius = size * 0.35;
            const values = timePickerState.mode === 'hour'
                ? [12, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11]
                : [0, 5, 10, 15, 20, 25, 30, 35, 40, 45, 50, 55];

            values.forEach((value, index) => {
                const angle = index * 30;
                const radians = ((angle - 90) * Math.PI) / 180;
                const option = document.createElement('button');
                const isActive = timePickerState.mode === 'hour'
                    ? getTimePickerHour12() === value
                    : timePickerState.minute === value;

                option.type = 'button';
                option.className = `clock-option${isActive ? ' active' : ''}`;
                option.textContent = timePickerState.mode === 'hour'
                    ? String(value)
                    : String(value).padStart(2, '0');
                option.style.left = `${center + Math.cos(radians) * radius}px`;
                option.style.top = `${center + Math.sin(radians) * radius}px`;
                option.addEventListener('click', () => selectClockValue(value));
                clockOptions.appendChild(option);
            });
        }

        function renderClockHand() {
            const hand = document.getElementById('clockHand');
            if (!hand) return;
            const angle = timePickerState.mode === 'hour'
                ? getTimePickerHour12() * 30
                : timePickerState.minute * 6;
            hand.style.transform = `rotate(${angle}deg)`;
        }

        function renderTimePicker() {
            const hourDisplay = document.getElementById('timePickerHourDisplay');
            const minuteDisplay = document.getElementById('timePickerMinuteDisplay');
            const amButton = document.getElementById('timePickerAmButton');
            const pmButton = document.getElementById('timePickerPmButton');
            const minuteInput = document.getElementById('timePickerMinuteInput');
            const modeHint = document.getElementById('timePickerModeHint');
            const meridiem = getTimePickerMeridiem();

            if (hourDisplay) {
                hourDisplay.textContent = String(getTimePickerHour12()).padStart(2, '0');
                hourDisplay.classList.toggle('active', timePickerState.mode === 'hour');
            }
            if (minuteDisplay) {
                minuteDisplay.textContent = String(timePickerState.minute).padStart(2, '0');
                minuteDisplay.classList.toggle('active', timePickerState.mode === 'minute');
            }
            if (amButton) amButton.classList.toggle('active', meridiem === 'AM');
            if (pmButton) pmButton.classList.toggle('active', meridiem === 'PM');
            if (minuteInput) minuteInput.value = String(timePickerState.minute).padStart(2, '0');
            if (modeHint) {
                modeHint.textContent = timePickerState.mode === 'hour'
                    ? 'Pick the hour on the clock face'
                    : 'Pick the minute on the clock face or enter an exact minute';
            }

            renderClockOptions();
            renderClockHand();
        }

        function openTimePicker(inputId, displayId, label) {
            const hiddenInput = document.getElementById(inputId);
            const parsed = parseTimeValue(hiddenInput?.value || '');
            const modal = document.getElementById('timePickerModal');
            const context = document.getElementById('timePickerContext');
            const displayButton = document.getElementById(displayId);

            timePickerState.targetInputId = inputId;
            timePickerState.targetDisplayId = displayId;
            timePickerState.mode = 'hour';
            timePickerState.hour24 = parsed.hour24;
            timePickerState.minute = parsed.minute;

            if (context) context.textContent = label;
            if (displayButton) displayButton.classList.remove('form-input-error');
            if (modal) modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
            renderTimePicker();
        }

        function closeTimePicker() {
            const modal = document.getElementById('timePickerModal');
            if (modal) modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        function setTimePickerMode(mode) {
            timePickerState.mode = mode === 'minute' ? 'minute' : 'hour';
            renderTimePicker();
        }

        function setTimePickerMeridiem(meridiem) {
            timePickerState.hour24 = to24Hour(getTimePickerHour12(), meridiem === 'PM' ? 'PM' : 'AM');
            renderTimePicker();
        }

        function selectClockValue(value) {
            if (timePickerState.mode === 'hour') {
                timePickerState.hour24 = to24Hour(value, getTimePickerMeridiem());
                timePickerState.mode = 'minute';
            } else {
                timePickerState.minute = value;
            }
            renderTimePicker();
        }

        function confirmTimePicker() {
            const hiddenInput = document.getElementById(timePickerState.targetInputId);
            if (!hiddenInput) return;

            const timeValue = buildTimeValue(timePickerState.hour24, timePickerState.minute);
            hiddenInput.value = timeValue;
            updateTimeTriggerDisplay(timePickerState.targetDisplayId, timeValue);

            const displayButton = document.getElementById(timePickerState.targetDisplayId);
            if (displayButton) displayButton.classList.remove('form-input-error');

            hiddenInput.dispatchEvent(new Event('input', { bubbles: true }));
            hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
            closeTimePicker();
        }

        // Live preview update
        function updatePreview() {
            const title = document.querySelector('input[name="title"]')?.value || 'Announcement Title';
            const date = document.querySelector('input[name="announcement_date"]')?.value;
            const startTime = document.querySelector('input[name="announcement_time"]')?.value || '07:00';
            const endTime = document.querySelector('input[name="end_time"]')?.value || '17:00';
            const location = document.querySelector('input[name="location"]')?.value || 'ROTC Ground';
            const dressCode = document.querySelector('input[name="dress_code"]')?.value || 'Complete Uniform';
            const content = document.querySelector('textarea[name="content"]')?.value || 'Announcement details will appear here...';
            const notes = document.querySelector('textarea[name="notes"]')?.value || '';
            
            // Update preview elements
            const previewTitle = document.getElementById('previewTitle');
            const previewDate = document.getElementById('previewDate');
            const previewTime = document.getElementById('previewTime');
            const previewLocation = document.getElementById('previewLocation');
            const previewDress = document.getElementById('previewDress');
            const previewContent = document.getElementById('previewContent');
            const previewNotes = document.getElementById('previewNotes');
            const previewNotesContainer = document.getElementById('previewNotesContainer');
            
            if (previewTitle) previewTitle.textContent = title || 'Announcement Title';
            if (previewDate) previewDate.textContent = date ? formatDate(date) : 'Select a date';
            if (previewTime) previewTime.textContent = formatTime(startTime) + ' - ' + formatTime(endTime);
            if (previewLocation) previewLocation.textContent = location || 'Not specified';
            if (previewDress) previewDress.textContent = dressCode || 'Not specified';
            if (previewContent) previewContent.textContent = content || 'No content provided';
            
            if (previewNotes) {
                previewNotes.textContent = notes || '';
                if (previewNotesContainer) {
                    previewNotesContainer.style.display = notes ? 'block' : 'none';
                }
            }
        }
        
        function formatDate(dateString) {
            try {
                const date = new Date(dateString);
                if (isNaN(date.getTime())) return 'Invalid date';
                
                const day = date.getDate();
                const month = date.toLocaleString('default', { month: 'long' });
                const year = date.getFullYear();
                return `${day} ${month} ${year}`;
            } catch (e) {
                return 'Invalid date';
            }
        }
        
        function formatTime(timeString) {
            if (!timeString) return '';
            try {
                const [hours, minutes] = timeString.split(':');
                const hour = parseInt(hours);
                const ampm = hour >= 12 ? 'PM' : 'AM';
                const hour12 = hour % 12 || 12;
                return `${hour12}:${minutes} ${ampm}`;
            } catch (e) {
                return timeString;
            }
        }
        
        // Field helpers for validation state
        function clearFieldErrors() {
            document.querySelectorAll('.form-input-error').forEach(el => el.classList.remove('form-input-error'));
        }
        
        function markFieldError(fieldId) {
            const el = document.getElementById(fieldId);
            if (el) el.classList.add('form-input-error');
            return el;
        }
        
        // Form validation
        function validateForm() {
            const formEl = document.getElementById('announcementForm');
            const titleEl = document.getElementById('title');
            const dateEl = document.getElementById('announcement_date');
            const startTimeEl = document.getElementById('announcement_time');
            const endTimeEl = document.getElementById('end_time');
            const locationEl = document.getElementById('location');
            const dressCodeEl = document.getElementById('dress_code');
            const contentEl = document.getElementById('content');
            
            clearFieldErrors();
            const errors = [];
            let firstInvalid = null;
            
            if (!titleEl || !titleEl.value.trim()) {
                errors.push('Title is required');
                firstInvalid = firstInvalid || markFieldError('title');
            }
            if (!dateEl || !dateEl.value) {
                errors.push('Date is required');
                firstInvalid = firstInvalid || markFieldError('announcement_date');
            }
            if (!startTimeEl || !startTimeEl.value) {
                errors.push('Start time is required');
                firstInvalid = firstInvalid || markFieldError('start_time_display');
            }
            if (!endTimeEl || !endTimeEl.value) {
                errors.push('End time is required');
                firstInvalid = firstInvalid || markFieldError('end_time_display');
            }
            if (!locationEl || !locationEl.value.trim()) {
                errors.push('Location is required');
                firstInvalid = firstInvalid || markFieldError('location');
            }
            if (!dressCodeEl || !dressCodeEl.value.trim()) {
                errors.push('Dress code is required');
                firstInvalid = firstInvalid || markFieldError('dress_code');
            }
            if (!contentEl || !contentEl.value.trim()) {
                errors.push('Content is required');
                firstInvalid = firstInvalid || markFieldError('content');
            }
            
            // Validate time range
            if (startTimeEl?.value && endTimeEl?.value) {
                const start = new Date(`2000-01-01T${startTimeEl.value}`);
                const end = new Date(`2000-01-01T${endTimeEl.value}`);
                if (end <= start) {
                    errors.push('End time must be after start time');
                    firstInvalid = firstInvalid || markFieldError('end_time_display');
                }
            }
            
            // Validate date is not in the past for new announcements
            <?php if ($action === 'add'): ?>
            if (dateEl?.value) {
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                const selectedDate = new Date(dateEl.value);
                if (selectedDate < today) {
                    errors.push('Announcement date cannot be in the past');
                    firstInvalid = firstInvalid || markFieldError('announcement_date');
                }
            }
            <?php endif; ?>
            
            if (errors.length > 0) {
                if (firstInvalid) firstInvalid.focus();
                if (formEl) formEl.dataset.hasValidationError = '1';
                showValidationModal(errors);
                return false;
            }
            
            if (formEl) formEl.dataset.hasValidationError = '';
            return true;
        }
        
        // Get selected announcement titles for display
        function getSelectedAnnouncementTitles() {
            const titles = [];
            document.querySelectorAll('.rowCheckbox:checked').forEach(cb => {
                const row = cb.closest('tr');
                if (row) {
                    const titleCell = row.querySelector('td:nth-child(2) .font-semibold');
                    if (titleCell) {
                        titles.push(titleCell.textContent.trim());
                    }
                }
            });
            return titles;
        }
        
        // Escape HTML helper
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        // Add event listeners for live preview
        document.addEventListener('DOMContentLoaded', function() {
            const formInputs = document.querySelectorAll('#announcementForm input, #announcementForm select, #announcementForm textarea');
            formInputs.forEach(input => {
                input.addEventListener('input', updatePreview);
                input.addEventListener('change', updatePreview);
                input.addEventListener('input', () => input.classList.remove('form-input-error'));
                input.addEventListener('change', () => input.classList.remove('form-input-error'));
            });
            
            // Initial preview update
            updatePreview();

            updateTimeTriggerDisplay('start_time_display', document.getElementById('announcement_time')?.value || '07:00');
            updateTimeTriggerDisplay('end_time_display', document.getElementById('end_time')?.value || '17:00');

            const minuteInput = document.getElementById('timePickerMinuteInput');
            if (minuteInput) {
                minuteInput.addEventListener('input', function() {
                    let minute = parseInt(this.value, 10);
                    if (Number.isNaN(minute)) {
                        minute = 0;
                    }
                    timePickerState.minute = Math.max(0, Math.min(59, minute));
                    renderTimePicker();
                });
            }
            
            // Add fade-in animation to table rows
            const tableRows = document.querySelectorAll('tbody tr');
            tableRows.forEach((row, index) => {
                row.style.animation = `fadeIn 0.3s ease-in ${index * 0.05}s both`;
            });

            // Bulk delete helpers
            const selectAllCheckbox = document.getElementById('selectAll');
            const rowCheckboxes = document.querySelectorAll('.rowCheckbox');
            const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');
            const bulkForm = document.getElementById('bulkForm');
            const bulkModal = document.getElementById('bulkDeleteModal');
            const bulkConfirmBtn = document.getElementById('bulkConfirmBtn');
            const confirmBulkDeleteCheck = document.getElementById('confirmBulkDeleteCheck');

            function updateBulkButton() {
                const anyChecked = Array.from(rowCheckboxes).some(ch => ch.checked);
                if (bulkDeleteBtn) bulkDeleteBtn.disabled = !anyChecked;
                if (selectAllCheckbox) {
                    selectAllCheckbox.checked = rowCheckboxes.length > 0 && Array.from(rowCheckboxes).every(ch => ch.checked);
                }
            }

            if (selectAllCheckbox) {
                selectAllCheckbox.addEventListener('change', function() {
                    rowCheckboxes.forEach(ch => {
                        ch.checked = this.checked;
                    });
                    updateBulkButton();
                });
            }

            rowCheckboxes.forEach(ch => {
                ch.addEventListener('change', function() {
                    if (!this.checked && selectAllCheckbox) selectAllCheckbox.checked = false;
                    updateBulkButton();
                });
            });

            if (bulkDeleteBtn) {
                bulkDeleteBtn.addEventListener('click', function() {
                    if (!bulkModal) return;
                    const selectedCheckboxes = Array.from(rowCheckboxes).filter(ch => ch.checked);
                    const count = selectedCheckboxes.length;
                    
                    if (count === 0) return;
                    
                    // Update count display
                    document.getElementById('selectedAnnouncementsCount').textContent = count;
                    
                    // Populate selected announcements list
                    const titles = getSelectedAnnouncementTitles();
                    const selectedListDiv = document.getElementById('selectedAnnouncementsList');
                    const selectedItemsContainer = document.getElementById('selectedAnnouncementsItems');
                    
                    if (selectedListDiv && selectedItemsContainer && titles.length > 0) {
                        let listHtml = '';
                        const maxShow = 10;
                        const shown = titles.slice(0, maxShow);
                        const moreCount = titles.length - shown.length;
                        
                        shown.forEach((title, idx) => {
                            listHtml += `<div class="flex items-center gap-2 py-2 border-b border-gray-100 last:border-0">
                                <span class="w-6 h-6 rounded-full bg-red-100 flex items-center justify-center text-xs font-bold text-red-600">${idx + 1}</span>
                                <span class="font-medium">${escapeHtml(title)}</span>
                            </div>`;
                        });
                        
                        if (moreCount > 0) {
                            listHtml += `<div class="text-gray-500 text-xs pt-2">and ${moreCount} more...</div>`;
                        }
                        
                        selectedItemsContainer.innerHTML = listHtml;
                        selectedListDiv.classList.remove('hidden');
                    }
                    
                    // Reset confirmation checkbox
                    if (confirmBulkDeleteCheck) {
                        confirmBulkDeleteCheck.checked = false;
                    }
                    if (bulkConfirmBtn) {
                        bulkConfirmBtn.disabled = true;
                        bulkConfirmBtn.classList.add('opacity-50', 'cursor-not-allowed');
                        bulkConfirmBtn.classList.remove('hover:from-red-700', 'hover:to-red-800');
                    }
                    
                    document.getElementById('bulkDeleteMessage').innerHTML = 
                        `Are you sure you want to permanently delete <span class="font-bold text-red-600">${count}</span> selected announcement${count > 1 ? 's' : ''}? This action cannot be undone.`;
                    
                    bulkModal.classList.remove('hidden');
                });
            }

            if (bulkConfirmBtn) {
                bulkConfirmBtn.addEventListener('click', function() {
                    // Check if confirmation checkbox is checked
                    if (!confirmBulkDeleteCheck || !confirmBulkDeleteCheck.checked) {
                        showToast('Please confirm that you understand this action is permanent.', 'warning');
                        return;
                    }
                    
                    if (bulkForm) bulkForm.submit();
                });
            }
            
            // Add confirmation checkbox handler
            if (confirmBulkDeleteCheck && bulkConfirmBtn) {
                confirmBulkDeleteCheck.addEventListener('change', function() {
                    if (this.checked) {
                        bulkConfirmBtn.disabled = false;
                        bulkConfirmBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                        bulkConfirmBtn.classList.add('hover:from-red-700', 'hover:to-red-800');
                    } else {
                        bulkConfirmBtn.disabled = true;
                        bulkConfirmBtn.classList.add('opacity-50', 'cursor-not-allowed');
                        bulkConfirmBtn.classList.remove('hover:from-red-700', 'hover:to-red-800');
                    }
                });
            }
        });
        
        // Validation modal functions
        function showValidationModal(errors) {
            const errorList = document.getElementById('validationErrorList');
            if (errorList) {
                errorList.innerHTML = errors.map(err => `
                    <div class="flex items-start gap-2">
                        <span class="mt-1 h-2.5 w-2.5 rounded-full bg-amber-500 flex-shrink-0"></span>
                        <span>${err}</span>
                    </div>
                `).join('');
            }
            document.getElementById('validationModal').classList.remove('hidden');
        }
        
        function closeValidationModal() {
            document.getElementById('validationModal').classList.add('hidden');
        }

        function closeBulkModal() {
            const modal = document.getElementById('bulkDeleteModal');
            if (modal) modal.classList.add('hidden');
            
            // Reset confirmation checkbox
            const confirmCheck = document.getElementById('confirmBulkDeleteCheck');
            const confirmBtn = document.getElementById('bulkConfirmBtn');
            if (confirmCheck) {
                confirmCheck.checked = false;
            }
            if (confirmBtn) {
                confirmBtn.disabled = true;
                confirmBtn.classList.add('opacity-50', 'cursor-not-allowed');
            }
            
            // Reset selected list
            const selectedListDiv = document.getElementById('selectedAnnouncementsList');
            if (selectedListDiv) {
                selectedListDiv.classList.add('hidden');
            }
        }
        
        // Toast notification function
        function showToast(message, type = 'info') {
            const toastContainer = document.getElementById('toastContainer');
            if (!toastContainer) {
                // Create toast container if not exists
                const container = document.createElement('div');
                container.id = 'toastContainer';
                container.className = 'fixed top-4 right-4 z-50 space-y-2';
                document.body.appendChild(container);
            }
            
            const toastId = 'toast-' + Date.now();
            const toastContainerEl = document.getElementById('toastContainer');
            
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
            
            toastContainerEl.insertAdjacentHTML('beforeend', toastHTML);
            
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
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const timePickerModal = document.getElementById('timePickerModal');
            const validationModal = document.getElementById('validationModal');
            const bulkModal = document.getElementById('bulkDeleteModal');
            if (event.target === timePickerModal) closeTimePicker();
            if (event.target === validationModal) closeValidationModal();
            if (event.target === bulkModal) closeBulkModal();
        }

        // Close modals on ESC key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeTimePicker();
                closeValidationModal();
                closeBulkModal();
            }
        });
        
        // Prevent double form submission
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function(event) {
                const submitButton = this.querySelector('button[type="submit"]');
                requestAnimationFrame(() => {
                    if (this.dataset.hasValidationError === '1' || event.defaultPrevented) {
                        if (submitButton) {
                            submitButton.disabled = false;
                            if (submitButton.dataset.originalLabel) {
                                submitButton.innerHTML = submitButton.dataset.originalLabel;
                            }
                        }
                        return;
                    }
                    
                    if (submitButton) {
                        if (!submitButton.dataset.originalLabel) {
                            submitButton.dataset.originalLabel = submitButton.innerHTML;
                        }
                        submitButton.disabled = true;
                        submitButton.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Publishing...';
                    }
                });
            });
        });
        
        // Auto-dismiss messages after 5 seconds
        setTimeout(function() {
            const messages = document.querySelectorAll('.animate-fade-in');
            messages.forEach(msg => {
                msg.style.transition = 'opacity 0.5s';
                msg.style.opacity = '0';
                setTimeout(() => msg.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>
