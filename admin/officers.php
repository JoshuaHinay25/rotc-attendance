<?php
// officers.php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
require_once 'archive_functions.php';
requireAdminLogin();

$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$message = isset($_SESSION['message']) ? $_SESSION['message'] : '';
$error = isset($_SESSION['error']) ? $_SESSION['error'] : '';
unset($_SESSION['message'], $_SESSION['error']);

// Function to get rank abbreviation
function getRankAbbreviation($rank) {
    $rank_abbreviations = [
        'Cadet Officer' => 'C/Off',
        'Cadet Sergeant' => 'C/Sgt',
        'Cadet Lieutenant' => 'C/Lt',
        'Cadet Captain' => 'C/Capt',
        'Cadet Major' => 'C/Maj',
        'Cadet Colonel' => 'C/Col',
        'Training Officer' => 'TO',
        'Executive Officer' => 'XO',
        'Commandant' => 'Comdt',
        'Battalion Commander' => 'BC',
        'Company Commander' => 'CC',
        'Platoon Leader' => 'PL',
        'Squad Leader' => 'SL'
    ];
    
    return isset($rank_abbreviations[$rank]) ? $rank_abbreviations[$rank] : $rank;
}

// Function to format officer name with rank abbreviation
function formatOfficerName($name, $rank, $class) {
    $rank_abbr = getRankAbbreviation($rank);
    $name_parts = explode(' ', trim($name));
    
    if (count($name_parts) >= 3) {
        $firstname = $name_parts[0];
        $middlename = $name_parts[1];
        $lastname = implode(' ', array_slice($name_parts, 2));
        $middle_initial = strtoupper(substr($middlename, 0, 1)) . '.';
        $formatted_name = $rank_abbr . ' ' . $firstname . ' ' . $middle_initial . ' ' . $lastname;
    } elseif (count($name_parts) == 2) {
        $firstname = $name_parts[0];
        $lastname = $name_parts[1];
        $formatted_name = $rank_abbr . ' ' . $firstname . ' ' . $lastname;
    } else {
        $formatted_name = $rank_abbr . ' ' . $name;
    }
    
    if (!empty($class)) {
        $class_abbr = str_replace(['1st Class', '2nd Class', '3rd Class', '4rth Class', '5th Class'], 
                                   ['1CL', '2CL', '3CL', '4CL', '5CL'], $class);
        $formatted_name .= ', ' . $class_abbr;
    }
    
    return $formatted_name;
}

// Define rank options
$rank_options = [
    'Cadet Officer',
    'Cadet Sergeant',
    'Cadet Lieutenant',
    'Cadet Captain',
    'Cadet Major',
    'Cadet Colonel',
    'Training Officer',
    'Executive Officer',
    'Commandant',
    'Battalion Commander',
    'Company Commander',
    'Platoon Leader',
    'Squad Leader'
];

// Define position options
$position_options = [
    'Battalion Commander',
    'Battalion Executive Officer',
    'Battalion Sergeant Major',
    'Company Commander',
    'Company Executive Officer',
    'Company First Sergeant',
    'Platoon Leader',
    'Platoon Sergeant',
    'Squad Leader',
    'Assistant Squad Leader',
    'Training NCO',
    'Administrative NCO',
    'Logistics NCO',
    'Operations NCO',
    'Intelligence NCO',
    'Communication NCO',
    'Medical NCO',
    'Public Affairs Officer'
];

// Define officer class options
$class_options = [
    '1st Class',
    '2nd Class',
    '3rd Class',
    '4rth Class',
    '5th Class'
];

// Enhanced file upload with background removal and compression
function uploadProfilePicture($file) {
    $target_dir = "../uploads/officers/";
    
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    
    $file_extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    
    if (!in_array($file_extension, $allowed_extensions)) {
        return ['success' => false, 'message' => 'Only JPG, JPEG, PNG, GIF & WEBP files are allowed.'];
    }
    
    if ($file["size"] > 20000000) {
        return ['success' => false, 'message' => 'File is too large. Maximum size is 20MB.'];
    }
    
    $new_filename = uniqid() . '_' . time() . '.' . $file_extension;
    $target_file = $target_dir . $new_filename;
    
    $result = processAndCompressImage($file["tmp_name"], $target_file, $file_extension);
    
    if ($result['success']) {
        return ['success' => true, 'filename' => $result['filename']];
    } else {
        return ['success' => false, 'message' => $result['message']];
    }
}

// Process and compress images
function processAndCompressImage($source, $destination, $extension) {
    try {
        $max_width = 1200;
        $max_height = 1200;
        $quality = 85;
        
        list($width, $height) = getimagesize($source);
        
        $ratio = min($max_width / $width, $max_height / $height);
        $new_width = round($width * $ratio);
        $new_height = round($height * $ratio);
        
        switch($extension) {
            case 'jpg':
            case 'jpeg':
                $image = imagecreatefromjpeg($source);
                break;
            case 'png':
                $image = imagecreatefrompng($source);
                break;
            case 'gif':
                $image = imagecreatefromgif($source);
                break;
            case 'webp':
                $image = imagecreatefromwebp($source);
                break;
            default:
                return ['success' => false, 'message' => 'Unsupported image type'];
        }
        
        if (!$image) {
            return ['success' => false, 'message' => 'Failed to create image resource'];
        }
        
        $new_image = imagecreatetruecolor($new_width, $new_height);
        
        if ($extension == 'png') {
            imagealphablending($new_image, false);
            imagesavealpha($new_image, true);
            $transparent = imagecolorallocatealpha($new_image, 255, 255, 255, 127);
            imagefilledrectangle($new_image, 0, 0, $new_width, $new_height, $transparent);
        }
        
        imagecopyresampled($new_image, $image, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
        
        if ($extension == 'png') {
            $png_filename = pathinfo($destination, PATHINFO_FILENAME) . '.png';
            $png_file = dirname($destination) . '/' . $png_filename;
            imagepng($new_image, $png_file, 9);
            $final_filename = $png_filename;
        } else {
            $jpeg_filename = pathinfo($destination, PATHINFO_FILENAME) . '.jpg';
            $jpeg_file = dirname($destination) . '/' . $jpeg_filename;
            imagejpeg($new_image, $jpeg_file, $quality);
            $final_filename = $jpeg_filename;
        }
        
        imagedestroy($image);
        imagedestroy($new_image);
        
        return ['success' => true, 'filename' => $final_filename];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error processing image: ' . $e->getMessage()];
    }
}

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Add Officer
    if (isset($_POST['add_officer'])) {
        $name = sanitize_input($_POST['name']);
        $rank = sanitize_input($_POST['rank']);
        $officer_class = sanitize_input($_POST['class'] ?? '');
        $position = sanitize_input($_POST['position']);
        $contact_number = sanitize_input($_POST['contact_number']);
        $facebook_name = sanitize_input($_POST['facebook_name']);
        $facebook_link = sanitize_input($_POST['facebook_link']);
        $email = sanitize_input($_POST['email']);
        $date_commissioned = !empty($_POST['date_commissioned']) ? sanitize_input($_POST['date_commissioned']) : null;
        $specialization = sanitize_input($_POST['specialization']);
        $bio = sanitize_input($_POST['bio']);
        $order_number = intval($_POST['order_number']);
        
        if (!in_array($officer_class, $class_options, true)) {
            $error = "Please select a valid class.";
        }
        
        $profile_picture = null;
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == 0) {
            $upload_result = uploadProfilePicture($_FILES['profile_picture']);
            if ($upload_result['success']) {
                $profile_picture = $upload_result['filename'];
            } else {
                $error = $upload_result['message'];
            }
        }
        
        if (empty($error)) {
            $stmt = $pdo->prepare("INSERT INTO officers 
                (profile_picture, name, `rank`, `class`, position, contact_number, facebook_name, 
                 facebook_link, email, date_commissioned, specialization, bio, order_number, 
                 status, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)");
            
            if ($stmt->execute([
                $profile_picture, $name, $rank, $officer_class, $position, $contact_number, 
                $facebook_name, $facebook_link, $email, $date_commissioned, 
                $specialization, $bio, $order_number, $_SESSION['admin_id']
            ])) {
                $_SESSION['message'] = "Officer added successfully!";
                header('Location: officers.php');
                exit();
            } else {
                $error = "Failed to add officer. Please try again.";
            }
        }
    }
    
    // Edit Officer
    elseif (isset($_POST['edit_officer'])) {
        $id = $_POST['id'];
        $name = sanitize_input($_POST['name']);
        $rank = sanitize_input($_POST['rank']);
        $officer_class = sanitize_input($_POST['class'] ?? '');
        $position = sanitize_input($_POST['position']);
        $contact_number = sanitize_input($_POST['contact_number']);
        $facebook_name = sanitize_input($_POST['facebook_name']);
        $facebook_link = sanitize_input($_POST['facebook_link']);
        $email = sanitize_input($_POST['email']);
        $date_commissioned = !empty($_POST['date_commissioned']) ? sanitize_input($_POST['date_commissioned']) : null;
        $specialization = sanitize_input($_POST['specialization']);
        $bio = sanitize_input($_POST['bio']);
        $order_number = intval($_POST['order_number']);
        
        if (!in_array($officer_class, $class_options, true)) {
            $error = "Please select a valid class.";
        }
        
        $stmt = $pdo->prepare("SELECT profile_picture FROM officers WHERE id = ?");
        $stmt->execute([$id]);
        $current_picture = $stmt->fetchColumn();
        $profile_picture = $current_picture;
        
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == 0) {
            $upload_result = uploadProfilePicture($_FILES['profile_picture']);
            if ($upload_result['success']) {
                if ($current_picture && file_exists("../uploads/officers/" . $current_picture)) {
                    unlink("../uploads/officers/" . $current_picture);
                }
                $profile_picture = $upload_result['filename'];
            } else {
                $error = $upload_result['message'];
            }
        }
        
        if (empty($error)) {
            $stmt = $pdo->prepare("UPDATE officers SET 
                profile_picture = ?, name = ?, `rank` = ?, `class` = ?, position = ?, contact_number = ?,
                facebook_name = ?, facebook_link = ?, email = ?, date_commissioned = ?,
                specialization = ?, bio = ?, order_number = ?, updated_by = ?
                WHERE id = ?");
            
            if ($stmt->execute([
                $profile_picture, $name, $rank, $officer_class, $position, $contact_number,
                $facebook_name, $facebook_link, $email, $date_commissioned,
                $specialization, $bio, $order_number, $_SESSION['admin_id'], $id
            ])) {
                $_SESSION['message'] = "Officer updated successfully!";
                header('Location: officers.php');
                exit();
            } else {
                $error = "Failed to update officer. Please try again.";
            }
        }
    }
    
    // Archive Officer
    elseif (isset($_POST['archive_officer'])) {
        $id = $_POST['id'];
        $reason = isset($_POST['archive_reason']) ? sanitize_input($_POST['archive_reason']) : '';
        
        $stmt = $pdo->prepare("UPDATE officers SET 
            is_archived = 1, 
            archived_at = NOW(), 
            archived_by = ?, 
            archive_reason = ? 
            WHERE id = ?");
        
        if ($stmt->execute([$_SESSION['admin_id'], $reason, $id])) {
            $_SESSION['message'] = "Officer archived successfully!";
        } else {
            $_SESSION['error'] = "Failed to archive officer.";
        }
        header('Location: officers.php');
        exit();
    }
    
    // Bulk Archive
    elseif (isset($_POST['bulk_archive'])) {
        $ids = isset($_POST['selected_ids']) ? explode(',', $_POST['selected_ids']) : [];
        $reason = isset($_POST['bulk_archive_reason']) ? sanitize_input($_POST['bulk_archive_reason']) : 'Bulk archive operation';
        $success_count = 0;
        $fail_count = 0;
        
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $params = array_merge([$_SESSION['admin_id'], $reason], $ids);
            
            $stmt = $pdo->prepare("UPDATE officers SET 
                is_archived = 1, 
                archived_at = NOW(), 
                archived_by = ?, 
                archive_reason = ? 
                WHERE id IN ($placeholders)");
            
            if ($stmt->execute($params)) {
                $success_count = $stmt->rowCount();
                $fail_count = count($ids) - $success_count;
                
                if ($success_count > 0) {
                    $_SESSION['message'] = "$success_count officer(s) archived successfully. $fail_count failed.";
                } else {
                    $_SESSION['error'] = "Failed to archive officers.";
                }
            } else {
                $_SESSION['error'] = "Failed to archive officers.";
            }
        } else {
            $_SESSION['error'] = "No officers selected.";
        }
        
        header('Location: officers.php?action=archive');
        exit();
    }
    
    // Restore Officer
    elseif (isset($_POST['restore_officer'])) {
        $id = $_POST['id'];
        
        $stmt = $pdo->prepare("UPDATE officers SET 
            is_archived = 0, 
            archived_at = NULL, 
            archived_by = NULL, 
            archive_reason = NULL
            WHERE id = ?");
        
        if ($stmt->execute([$id])) {
            $_SESSION['message'] = "Officer restored successfully!";
        } else {
            $_SESSION['error'] = "Failed to restore officer.";
        }
        header('Location: officers.php?action=archive');
        exit();
    }
    
    // Bulk Restore
    elseif (isset($_POST['bulk_restore'])) {
        $ids = isset($_POST['selected_ids']) ? explode(',', $_POST['selected_ids']) : [];
        $success_count = 0;
        $fail_count = 0;
        
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            
            $stmt = $pdo->prepare("UPDATE officers SET 
                is_archived = 0, 
                archived_at = NULL, 
                archived_by = NULL, 
                archive_reason = NULL
                WHERE id IN ($placeholders)");
            
            if ($stmt->execute($ids)) {
                $success_count = $stmt->rowCount();
                $fail_count = count($ids) - $success_count;
                
                if ($success_count > 0) {
                    $_SESSION['message'] = "$success_count officer(s) restored successfully. $fail_count failed.";
                } else {
                    $_SESSION['error'] = "Failed to restore officers.";
                }
            } else {
                $_SESSION['error'] = "Failed to restore officers.";
            }
        } else {
            $_SESSION['error'] = "No officers selected.";
        }
        
        header('Location: officers.php?action=archive');
        exit();
    }
    
    // Delete Officer (Permanent)
    elseif (isset($_POST['delete_officer'])) {
        $id = $_POST['id'];
        
        // Get profile picture to delete
        $stmt = $pdo->prepare("SELECT profile_picture FROM officers WHERE id = ?");
        $stmt->execute([$id]);
        $picture = $stmt->fetchColumn();
        
        if ($picture && file_exists("../uploads/officers/" . $picture)) {
            unlink("../uploads/officers/" . $picture);
        }
        
        $stmt = $pdo->prepare("DELETE FROM officers WHERE id = ?");
        
        if ($stmt->execute([$id])) {
            $_SESSION['message'] = "Officer permanently deleted!";
        } else {
            $_SESSION['error'] = "Failed to delete officer.";
        }
        header('Location: officers.php?action=archive');
        exit();
    }
    
    // Bulk Delete (Permanent)
    elseif (isset($_POST['bulk_delete'])) {
        $ids = isset($_POST['selected_ids']) ? explode(',', $_POST['selected_ids']) : [];
        $success_count = 0;
        $fail_count = 0;
        
        if (!empty($ids)) {
            // Get all profile pictures to delete
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("SELECT profile_picture FROM officers WHERE id IN ($placeholders)");
            $stmt->execute($ids);
            $pictures = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            foreach ($pictures as $picture) {
                if ($picture && file_exists("../uploads/officers/" . $picture)) {
                    unlink("../uploads/officers/" . $picture);
                }
            }
            
            // Delete officers
            $stmt = $pdo->prepare("DELETE FROM officers WHERE id IN ($placeholders)");
            if ($stmt->execute($ids)) {
                $success_count = $stmt->rowCount();
                $fail_count = count($ids) - $success_count;
                
                if ($success_count > 0) {
                    $_SESSION['message'] = "$success_count officer(s) permanently deleted. $fail_count failed.";
                } else {
                    $_SESSION['error'] = "Failed to delete officers.";
                }
            } else {
                $_SESSION['error'] = "Failed to delete officers.";
            }
        } else {
            $_SESSION['error'] = "No officers selected.";
        }
        
        header('Location: officers.php?action=archive');
        exit();
    }
    
    // Update Order
    elseif (isset($_POST['update_order'])) {
        $orders = json_decode($_POST['orders'], true);
        $success = true;
        
        foreach ($orders as $order) {
            $stmt = $pdo->prepare("UPDATE officers SET order_number = ? WHERE id = ?");
            if (!$stmt->execute([$order['order'], $order['id']])) {
                $success = false;
                break;
            }
        }
        
        if ($success) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update order']);
        }
        exit();
    }
}

// Get officer for editing
$officer = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM officers WHERE id = ? AND is_archived = 0");
    $stmt->execute([$_GET['id']]);
    $officer = $stmt->fetch();
    if (!$officer) {
        $action = 'list';
        $error = "Officer not found.";
    }
}

// Get officer for viewing
$view_officer = null;
if ($action === 'view' && isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM officers WHERE id = ? AND is_archived = 0");
    $stmt->execute([$_GET['id']]);
    $view_officer = $stmt->fetch();
    if (!$view_officer) {
        $action = 'list';
        $error = "Officer not found.";
    }
}

// Get archive statistics
$archive_stats = $pdo->query("
    SELECT 
        COUNT(*) as total_archived,
        COUNT(CASE WHEN DATE(archived_at) = CURDATE() THEN 1 END) as archived_today,
        COUNT(CASE WHEN archived_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as archived_week
    FROM officers 
    WHERE is_archived = 1
")->fetch();
?>

<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Officer Directory | ROTC Command Center</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-military: #1a365d;
            --secondary-military: #2d3748;
            --accent-gold: #d4af37;
            --accent-green: #38a169;
            --accent-red: #e53e3e;
            --accent-blue: #3182ce;
            --accent-bronze: #cd7f32;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f7fafc 0%, #edf2f7 100%);
        }
        
        .header-font {
            font-family: 'Space Grotesk', sans-serif;
            letter-spacing: -0.025em;
        }
        
        .glass-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
        }
        
        .military-btn {
            background: linear-gradient(135deg, var(--primary-military) 0%, #2d3748 100%);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        
        .military-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }
        
        .officer-card {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            transition: all 0.3s ease;
            border: 1px solid #e2e8f0;
            position: relative;
            display: flex;
            flex-direction: column;
        }
        
        .officer-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 30px -10px rgba(0, 0, 0, 0.2);
        }
        
        .officer-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-military), var(--accent-gold));
        }
        
        .profile-image-container {
            width: 120px;
            height: 120px;
            margin: -40px auto 10px;
            border-radius: 50%;
            overflow: hidden;
            border: 4px solid white;
            box-shadow: 0 8px 16px -4px rgba(0, 0, 0, 0.2);
            background: linear-gradient(135deg, #e2e8f0, #cbd5e0);
            position: relative;
            z-index: 10;
        }
        
        .profile-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
            transition: transform 0.5s ease;
        }
        
        .profile-image-container.default-bg {
            background: linear-gradient(135deg, #1a365d 0%, #2d3748 100%);
            position: relative;
        }
        
        .profile-image-container.default-bg::after {
            content: '\f007';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            font-size: 48px;
            color: rgba(255, 255, 255, 0.3);
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            pointer-events: none;
        }
        
        .officer-card:hover .profile-image {
            transform: scale(1.05);
        }
        
        .rank-badge {
            background: linear-gradient(135deg, var(--primary-military), var(--secondary-military));
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
            letter-spacing: 0.025em;
        }
        
        .input-field {
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            transition: all 0.2s;
            background: white;
        }
        
        .input-field:focus {
            outline: none;
            border-color: var(--accent-blue);
            box-shadow: 0 0 0 3px rgba(49, 130, 206, 0.1);
        }
        
        .input-field.error {
            border-color: var(--accent-red);
        }
        
        .input-field.error:focus {
            border-color: var(--accent-red);
            box-shadow: 0 0 0 3px rgba(229, 62, 62, 0.1);
        }
        
        .select-field {
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            transition: all 0.2s;
            background: white;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%234a5568'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
            padding-right: 36px;
        }
        
        .select-field:focus {
            outline: none;
            border-color: var(--accent-blue);
            box-shadow: 0 0 0 3px rgba(49, 130, 206, 0.1);
        }
        
        .field-with-icon {
            position: relative;
        }
        
        .field-with-icon .field-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
            pointer-events: none;
            z-index: 1;
        }
        
        .field-with-icon .input-field,
        .field-with-icon .select-field {
            padding-left: 42px;
        }
        
        .field-with-icon.textarea-icon .field-icon {
            top: 12px;
            transform: none;
        }
        
        .field-with-icon.textarea-icon .input-field {
            padding-left: 42px;
        }
        
        .error-message {
            color: var(--accent-red);
            font-size: 0.75rem;
            margin-top: 0.25rem;
            display: none;
        }
        
        .error-message.show {
            display: block;
        }
        
        .modal-overlay {
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
        }
        
        .modal-content {
            animation: modalSlideIn 0.3s ease-out;
        }
        
        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .animate-fade-in {
            animation: fadeIn 0.3s ease-out forwards;
        }
        
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .toast {
            position: fixed;
            top: 24px;
            right: 24px;
            z-index: 9999;
            min-width: 320px;
            max-width: 400px;
            padding: 16px;
            border-radius: 12px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            display: flex;
            align-items: center;
            transform: translateX(120%);
            opacity: 0;
            transition: all 0.5s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            backdrop-filter: blur(10px);
        }
        
        .toast.show {
            transform: translateX(0);
            opacity: 1;
        }
        
        .toast-success {
            background: linear-gradient(135deg, rgba(72, 187, 120, 0.95) 0%, rgba(56, 161, 105, 0.95) 100%);
            color: white;
            border-left: 4px solid #38a169;
        }
        
        .toast-error {
            background: linear-gradient(135deg, rgba(245, 101, 101, 0.95) 0%, rgba(229, 62, 62, 0.95) 100%);
            color: white;
            border-left: 4px solid #e53e3e;
        }
        
        .toast-info {
            background: linear-gradient(135deg, rgba(66, 153, 225, 0.95) 0%, rgba(49, 130, 206, 0.95) 100%);
            color: white;
            border-left: 4px solid #3182ce;
        }
        
        .toast-warning {
            background: linear-gradient(135deg, rgba(236, 201, 75, 0.95) 0%, rgba(214, 158, 46, 0.95) 100%);
            color: white;
            border-left: 4px solid #d69e2e;
        }
        
        .action-btn {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            background: white;
            border: 1px solid #e2e8f0;
            color: #4a5568;
        }
        
        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .action-btn.edit:hover {
            background: var(--accent-blue);
            color: white;
            border-color: var(--accent-blue);
        }
        
        .action-btn.view:hover {
            background: var(--accent-green);
            color: white;
            border-color: var(--accent-green);
        }
        
        .action-btn.archive:hover {
            background: var(--accent-bronze);
            color: white;
            border-color: var(--accent-bronze);
        }
        
        .action-btn.restore:hover {
            background: var(--accent-green);
            color: white;
            border-color: var(--accent-green);
        }
        
        .action-btn.delete:hover {
            background: var(--accent-red);
            color: white;
            border-color: var(--accent-red);
        }
        
        .drag-handle {
            cursor: move;
            cursor: grab;
        }
        
        .drag-handle:active {
            cursor: grabbing;
        }
        
        .section-header {
            background: linear-gradient(90deg, var(--primary-military) 0%, var(--secondary-military) 100%);
            color: white;
            padding: 20px;
            border-radius: 12px 12px 0 0;
        }
        
        .stats-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            border: 1px solid #e2e8f0;
            transition: transform 0.3s ease;
        }
        
        .stats-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        }
        
        .avatar-initial {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 20px;
            background: linear-gradient(135deg, var(--primary-military) 0%, var(--accent-blue) 100%);
            color: white;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        
        .card-content {
            padding: 1.5rem 1.5rem 1rem;
            flex: 1;
            text-align: center;
        }
        
        .info-grid {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            margin-top: 1rem;
        }
        
        .info-item {
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            padding: 0.5rem;
            background: #f8fafc;
            border-radius: 8px;
            border-left: 3px solid var(--primary-military);
            text-align: left;
        }
        
        .info-icon {
            width: 20px;
            color: var(--primary-military);
            margin-top: 2px;
        }
        
        .info-content {
            flex: 1;
        }
        
        .info-label {
            font-size: 0.7rem;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            margin-bottom: 2px;
        }
        
        .info-value {
            font-size: 0.85rem;
            font-weight: 500;
            color: #1e293b;
            word-break: break-word;
        }
        
        .info-value.empty {
            color: #94a3b8;
            font-style: italic;
        }
        
        .class-badge {
            background: linear-gradient(135deg, #fbbf24, #d97706);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .card-footer {
            background: #f8fafc;
            padding: 1rem 1.5rem;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .profile-image-container.view-profile {
            width: 200px;
            height: 200px;
            margin: 0 auto;
            border-radius: 50%;
        }
        
        .bg-pattern {
            background-image: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%239C92AC' fill-opacity='0.05'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
        
        .card-header-bg {
            height: 80px;
            background: linear-gradient(135deg, var(--primary-military) 0%, var(--secondary-military) 100%);
            position: relative;
        }
        
        .name-title {
            text-align: center;
            margin-bottom: 0.75rem;
            padding: 0 0.5rem;
        }
        
        .name-title h3 {
            font-size: 1rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.4;
            word-break: break-word;
        }
        
        .formatted-name {
            font-size: 1rem;
            font-weight: 700;
            color: #1e293b;
            line-height: 1.4;
            letter-spacing: -0.01em;
        }
        
        .rank-abbr {
            font-weight: 800;
            color: var(--primary-military);
        }
        
        .class-suffix {
            font-weight: 600;
            color: var(--accent-gold);
            font-size: 0.9rem;
        }
        
        .validation-hint {
            font-size: 0.7rem;
            color: #64748b;
            margin-top: 0.25rem;
        }

        .upload-progress {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
            z-index: 10000;
            text-align: center;
        }

        .upload-progress.show {
            display: block;
        }

        .progress-bar {
            width: 300px;
            height: 8px;
            background: #e2e8f0;
            border-radius: 4px;
            overflow: hidden;
            margin: 15px 0 10px;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--primary-military), var(--accent-blue));
            width: 0%;
            transition: width 0.3s ease;
        }
        
        .archive-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            background: rgba(229, 62, 62, 0.9);
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            z-index: 20;
            display: flex;
            align-items: center;
            gap: 4px;
            backdrop-filter: blur(4px);
        }
        
        .bulk-selector {
            background: white;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 16px;
        }
        
        .bulk-actions-bar {
            position: fixed;
            bottom: 0;
            left: 256px;
            right: 0;
            background: white;
            border-top: 2px solid #e2e8f0;
            padding: 16px 32px;
            transform: translateY(100%);
            transition: transform 0.3s ease;
            z-index: 40;
            box-shadow: 0 -4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .bulk-actions-bar.show {
            transform: translateY(0);
        }
        
        .bulk-actions-bar .content {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .selection-indicator {
            background: var(--primary-military);
            color: white;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 600;
        }
        
        .tab-button {
            padding: 12px 24px;
            font-weight: 600;
            border-radius: 8px;
            transition: all 0.2s;
        }
        
        .tab-button.active {
            background: var(--primary-military);
            color: white;
        }
        
        .tab-button:not(.active) {
            background: white;
            color: var(--primary-military);
            border: 2px solid var(--primary-military);
        }
        
        .tab-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
    </style>
</head>
<body class="bg-gray-50">
    <?php include 'dashboard_header.php'; ?>
    
    <div id="toastContainer"></div>
    <div id="uploadProgress" class="upload-progress">
        <i class="fas fa-cloud-upload-alt text-4xl text-blue-600 mb-3"></i>
        <h3 class="font-semibold text-gray-800">Uploading Image</h3>
        <p class="text-sm text-gray-600 mb-3">Processing your image...</p>
        <div class="progress-bar">
            <div class="progress-fill" id="progressFill"></div>
        </div>
        <p class="text-xs text-gray-500" id="progressText">Compressing and optimizing</p>
    </div>
    
    <div class="main-content ml-64 min-h-screen">
        <!-- Header -->
        <header class="glass-card border-b border-gray-200 px-8 py-6 mb-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <h2 class="text-2xl header-font font-bold text-gray-900 flex items-center gap-3">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-yellow-600 to-amber-800 flex items-center justify-center">
                            <i class="fas fa-chess-queen text-white"></i>
                        </div>
                        <span>Officer Directory</span>
                    </h2>
                    <p class="text-gray-600 mt-1">Manage ROTC officers, their ranks, and contact information</p>
                </div>
                <div>
                    <?php if ($action === 'list'): ?>
                        <?php
                        $stats = $pdo->query("
                            SELECT COUNT(*) as total
                            FROM officers
                            WHERE is_archived = 0
                        ")->fetch();
                        ?>
                        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                            <div class="stats-card">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center">
                                        <i class="fas fa-users-cog text-blue-600"></i>
                                    </div>
                                    <div>
                                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Total Officers</p>
                                        <p class="text-2xl font-bold text-blue-600 leading-none mt-1"><?php echo $stats['total']; ?></p>
                                    </div>
                                </div>
                            </div>
                            <a href="?action=add" class="military-btn flex items-center gap-2">
                                <i class="fas fa-user-plus"></i>
                                <span>Add New Officer</span>
                            </a>
                        </div>
                    <?php elseif ($action === 'archive'): ?>
                        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                            <div class="stats-card">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full bg-amber-100 flex items-center justify-center">
                                        <i class="fas fa-archive text-amber-600"></i>
                                    </div>
                                    <div>
                                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Archived</p>
                                        <p class="text-2xl font-bold text-amber-600 leading-none mt-1"><?php echo $archive_stats['total_archived']; ?></p>
                                    </div>
                                </div>
                            </div>
                            <a href="officers.php" class="military-btn flex items-center gap-2 bg-gray-700 hover:bg-gray-800">
                                <i class="fas fa-arrow-left"></i>
                                <span>Back to Active</span>
                            </a>
                        </div>
                    <?php elseif ($action === 'view'): ?>
                        <a href="officers.php" class="military-btn flex items-center gap-2 bg-gray-700 hover:bg-gray-800">
                            <i class="fas fa-arrow-left"></i>
                            <span>Back to Directory</span>
                        </a>
                    <?php else: ?>
                        <a href="officers.php" class="military-btn flex items-center gap-2 bg-gray-700 hover:bg-gray-800">
                            <i class="fas fa-arrow-left"></i>
                            <span>Cancel</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Tab Navigation -->
            <?php if ($action === 'list'): ?>
            <div class="flex gap-4 mt-6">
                <a href="officers.php" class="tab-button active">Active Officers</a>
                <a href="?action=archive" class="tab-button">Archive (<?php echo $archive_stats['total_archived']; ?>)</a>
            </div>
            <?php endif; ?>
        </header>
        
        <main class="px-8 pb-8">
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="mb-6 animate-fade-in">
                    <div class="bg-gradient-to-r from-green-50 to-emerald-50 border border-green-200 rounded-xl p-4 flex items-center gap-3">
                        <div class="w-8 h-8 rounded-full bg-green-100 flex items-center justify-center">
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
                    <div class="bg-gradient-to-r from-red-50 to-rose-50 border border-red-200 rounded-xl p-4 flex items-center gap-3">
                        <div class="w-8 h-8 rounded-full bg-red-100 flex items-center justify-center">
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
            
            <!-- View Officer Profile -->
            <?php if ($action === 'view' && $view_officer): 
                $formatted_view_name = formatOfficerName($view_officer['name'], $view_officer['rank'], $view_officer['class'] ?? '');
            ?>
                <div class="glass-card rounded-xl overflow-hidden">
                    <div class="section-header">
                        <h3 class="text-lg font-semibold">Officer Profile</h3>
                        <p class="text-blue-100 text-sm mt-1">Detailed information and contact details</p>
                    </div>
                    
                    <div class="p-8">
                        <div class="flex flex-col md:flex-row gap-8">
                            <!-- Profile Picture -->
                            <div class="md:w-1/3">
                                <div class="profile-image-container view-profile mx-auto">
                                    <?php if ($view_officer['profile_picture'] && file_exists("../uploads/officers/" . $view_officer['profile_picture'])): ?>
                                        <img src="../uploads/officers/<?php echo htmlspecialchars($view_officer['profile_picture']); ?>" 
                                             alt="Profile" class="profile-image">
                                    <?php else: ?>
                                        <div class="w-full h-full default-bg bg-pattern">
                                            <div class="absolute inset-0 flex items-center justify-center">
                                                <span class="text-4xl font-bold text-white opacity-50">
                                                    <?php echo strtoupper(substr($view_officer['name'], 0, 1)); ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="text-center mt-4">
                                    <h2 class="text-xl font-bold text-gray-900"><?php echo htmlspecialchars($formatted_view_name); ?></h2>
                                    <p class="text-md text-gray-600 mt-1"><?php echo htmlspecialchars($view_officer['position']); ?></p>
                                </div>
                                
                                <div class="mt-6 flex justify-center gap-2">
                                    <a href="?action=edit&id=<?php echo $view_officer['id']; ?>" 
                                       class="action-btn edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <button onclick="confirmArchive(<?php echo $view_officer['id']; ?>, '<?php echo htmlspecialchars(addslashes($view_officer['name'])); ?>')"
                                            class="action-btn archive">
                                        <i class="fas fa-archive"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Officer Details -->
                            <div class="md:w-2/3">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wider mb-4">Contact Information</h3>
                                        <div class="space-y-3">
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center">
                                                    <i class="fas fa-phone text-blue-600"></i>
                                                </div>
                                                <div>
                                                    <p class="text-xs text-gray-500">Contact Number</p>
                                                    <p class="font-medium"><?php echo htmlspecialchars($view_officer['contact_number']); ?></p>
                                                </div>
                                            </div>
                                            
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full bg-indigo-100 flex items-center justify-center">
                                                    <i class="fab fa-facebook text-indigo-600"></i>
                                                </div>
                                                <div>
                                                    <p class="text-xs text-gray-500">Facebook Name</p>
                                                    <p class="font-medium"><?php echo htmlspecialchars($view_officer['facebook_name']); ?></p>
                                                </div>
                                            </div>
                                            
                                            <?php if ($view_officer['facebook_link']): ?>
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full bg-purple-100 flex items-center justify-center">
                                                    <i class="fas fa-link text-purple-600"></i>
                                                </div>
                                                <div>
                                                    <p class="text-xs text-gray-500">Facebook Link</p>
                                                    <a href="<?php echo htmlspecialchars($view_officer['facebook_link']); ?>" 
                                                       target="_blank" class="font-medium text-blue-600 hover:underline">
                                                        <?php echo htmlspecialchars($view_officer['facebook_link']); ?>
                                                    </a>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if ($view_officer['email']): ?>
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full bg-red-100 flex items-center justify-center">
                                                    <i class="fas fa-envelope text-red-600"></i>
                                                </div>
                                                <div>
                                                    <p class="text-xs text-gray-500">Email</p>
                                                    <p class="font-medium"><?php echo htmlspecialchars($view_officer['email']); ?></p>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wider mb-4">Military Information</h3>
                                        <div class="space-y-3">
                                            <?php if ($view_officer['date_commissioned']): ?>
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full bg-amber-100 flex items-center justify-center">
                                                    <i class="fas fa-calendar-check text-amber-600"></i>
                                                </div>
                                                <div>
                                                    <p class="text-xs text-gray-500">Date Commissioned</p>
                                                    <p class="font-medium"><?php echo date('F j, Y', strtotime($view_officer['date_commissioned'])); ?></p>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                            
                                        </div>
                                    </div>
                                </div>
                                
                                <?php if ($view_officer['specialization']): ?>
                                <div class="mt-8">
                                    <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wider mb-2">Specialization</h3>
                                    <p class="text-gray-700"><?php echo nl2br(htmlspecialchars($view_officer['specialization'])); ?></p>
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($view_officer['bio']): ?>
                                <div class="mt-6">
                                    <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wider mb-2">Biography</h3>
                                    <p class="text-gray-700"><?php echo nl2br(htmlspecialchars($view_officer['bio'])); ?></p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            
            <!-- Add/Edit Form -->
            <?php elseif ($action === 'add' || $action === 'edit'): ?>
                <div class="glass-card rounded-xl overflow-hidden">
                    <div class="section-header">
                        <h3 class="text-lg font-semibold">
                            <?php echo $action === 'add' ? 'Add New Officer' : 'Edit Officer Information'; ?>
                        </h3>
                        <p class="text-blue-100 text-sm mt-1">
                            <?php echo $action === 'add' ? 'Fill in the officer details below' : 'Update officer information'; ?>
                        </p>
                    </div>
                    
                    <div class="p-6">
                        <form method="POST" action="" enctype="multipart/form-data" class="space-y-8" id="officerForm">
                            <?php if ($action === 'edit'): ?>
                                <input type="hidden" name="id" value="<?php echo $officer['id']; ?>">
                                <input type="hidden" name="edit_officer" value="1">
                            <?php else: ?>
                                <input type="hidden" name="add_officer" value="1">
                            <?php endif; ?>
                            
                            <!-- Profile Picture Upload -->
                            <div class="form-section bg-white p-6 rounded-xl border border-gray-200">
                                <h4 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                                    <i class="fas fa-camera text-blue-600"></i>
                                    Profile Picture
                                </h4>
                                
                                <div class="flex flex-col md:flex-row items-center gap-8">
                                    <div class="profile-image-container w-32 h-32">
                                        <?php if ($action === 'edit' && $officer['profile_picture'] && file_exists("../uploads/officers/" . $officer['profile_picture'])): ?>
                                            <img src="../uploads/officers/<?php echo htmlspecialchars($officer['profile_picture']); ?>" 
                                                 alt="Profile" class="profile-image" id="profilePreview">
                                        <?php else: ?>
                                            <div class="w-full h-full default-bg bg-pattern flex items-center justify-center" id="profilePreviewContainer">
                                                <i class="fas fa-user text-4xl text-white opacity-50"></i>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="flex-1">
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Upload New Picture
                                        </label>
                                        <input type="file" name="profile_picture" id="profilePicture" 
                                               accept="image/jpeg,image/png,image/gif,image/webp"
                                               class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                                        <p class="text-xs text-gray-500 mt-2">Maximum file size: 20MB. Allowed formats: JPG, PNG, GIF, WEBP</p>
                                        <p class="text-xs text-green-600 mt-1">✓ Auto compression and optimization applied</p>
                                        <p class="text-xs text-blue-600">✓ Auto background removal simulation</p>
                                        <div id="fileSizeWarning" class="text-xs text-amber-600 mt-1 hidden">
                                            <i class="fas fa-exclamation-triangle"></i> Large file detected. Will be compressed.
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Personal Information -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Full Name <span class="text-red-500">*</span>
                                    </label>
                                    <div class="field-with-icon">
                                        <input type="text" name="name" id="name" required
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['name']) : ''; ?>"
                                               class="input-field w-full pl-10"
                                               placeholder="e.g., Juan S Dela Cruz"
                                               onkeyup="validateName(this)"
                                               onblur="validateName(this)">
                                        <div class="field-icon">
                                            <i class="fas fa-user"></i>
                                        </div>
                                    </div>
                                    <div id="nameError" class="error-message">Name should contain only letters and spaces</div>
                                    <p class="validation-hint">Format: Firstname Middlename Lastname (Middle initial will be extracted automatically)</p>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Rank <span class="text-red-500">*</span>
                                    </label>
                                    <div class="field-with-icon">
                                        <select name="rank" required class="select-field w-full pl-10">
                                            <option value="">Select Rank</option>
                                            <?php foreach ($rank_options as $rank_option): ?>
                                                <option value="<?php echo htmlspecialchars($rank_option); ?>"
                                                    <?php echo ($action === 'edit' && $officer['rank'] == $rank_option) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($rank_option); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="field-icon">
                                            <i class="fas fa-chess-queen"></i>
                                        </div>
                                    </div>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Position <span class="text-red-500">*</span>
                                    </label>
                                    <div class="field-with-icon">
                                        <select name="position" required class="select-field w-full pl-10">
                                            <option value="">Select Position</option>
                                            <?php foreach ($position_options as $position_option): ?>
                                                <option value="<?php echo htmlspecialchars($position_option); ?>"
                                                    <?php echo ($action === 'edit' && $officer['position'] == $position_option) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($position_option); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="field-icon">
                                            <i class="fas fa-briefcase"></i>
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Class <span class="text-red-500">*</span>
                                    </label>
                                    <div class="field-with-icon">
                                        <select name="class" required class="select-field w-full pl-10">
                                            <option value="">Select Class</option>
                                            <?php foreach ($class_options as $class_option): ?>
                                                <option value="<?php echo htmlspecialchars($class_option); ?>"
                                                    <?php echo ($action === 'edit' && ($officer['class'] ?? '') === $class_option) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($class_option); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="field-icon">
                                            <i class="fas fa-layer-group"></i>
                                        </div>
                                    </div>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Contact Number <span class="text-red-500">*</span>
                                    </label>
                                    <div class="field-with-icon">
                                        <input type="tel" name="contact_number" id="contact_number" required
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['contact_number']) : ''; ?>"
                                               class="input-field w-full pl-10"
                                               placeholder="e.g., 09123456789"
                                               maxlength="11"
                                               onkeyup="validateContactNumber(this)"
                                               onblur="validateContactNumber(this)">
                                        <div class="field-icon">
                                            <i class="fas fa-phone"></i>
                                        </div>
                                    </div>
                                    <div id="contactError" class="error-message">Contact number must be exactly 11 digits</div>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Facebook Name <span class="text-red-500">*</span>
                                    </label>
                                    <div class="field-with-icon">
                                        <input type="text" name="facebook_name" required
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['facebook_name']) : ''; ?>"
                                               class="input-field w-full pl-10"
                                               placeholder="e.g., Juan Dela Cruz">
                                        <div class="field-icon">
                                            <i class="fab fa-facebook"></i>
                                        </div>
                                    </div>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Facebook Profile Link
                                    </label>
                                    <div class="field-with-icon">
                                        <input type="url" name="facebook_link"
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['facebook_link']) : ''; ?>"
                                               class="input-field w-full pl-10"
                                               placeholder="https://facebook.com/username">
                                        <div class="field-icon">
                                            <i class="fas fa-link"></i>
                                        </div>
                                    </div>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Email Address
                                    </label>
                                    <div class="field-with-icon">
                                        <input type="email" name="email"
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['email']) : ''; ?>"
                                               class="input-field w-full pl-10"
                                               placeholder="officer@rotc.edu">
                                        <div class="field-icon">
                                            <i class="fas fa-envelope"></i>
                                        </div>
                                    </div>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Date Commissioned
                                    </label>
                                    <div class="field-with-icon">
                                        <input type="date" name="date_commissioned"
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['date_commissioned']) : ''; ?>"
                                               class="input-field w-full pl-10">
                                        <div class="field-icon">
                                            <i class="fas fa-calendar-alt"></i>
                                        </div>
                                    </div>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Display Order
                                    </label>
                                    <div class="field-with-icon">
                                        <input type="number" name="order_number" min="0"
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['order_number']) : '0'; ?>"
                                               class="input-field w-full pl-10">
                                        <div class="field-icon">
                                            <i class="fas fa-sort-numeric-down"></i>
                                        </div>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-1">Lower numbers appear first</p>
                                </div>
                                
                            </div>
                            
                            <!-- Additional Information -->
                            <div class="space-y-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Specialization / Areas of Expertise
                                    </label>
                                    <div class="field-with-icon textarea-icon">
                                        <textarea name="specialization" rows="3"
                                                  class="input-field w-full pl-10"
                                                  placeholder="e.g., Tactical Operations, Leadership Training, Physical Fitness..."><?php echo $action === 'edit' ? htmlspecialchars($officer['specialization']) : ''; ?></textarea>
                                        <div class="field-icon">
                                            <i class="fas fa-star"></i>
                                        </div>
                                    </div>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Biography / Background
                                    </label>
                                    <div class="field-with-icon textarea-icon">
                                        <textarea name="bio" rows="4"
                                                  class="input-field w-full pl-10"
                                                  placeholder="Brief background, achievements, and qualifications..."><?php echo $action === 'edit' ? htmlspecialchars($officer['bio']) : ''; ?></textarea>
                                        <div class="field-icon">
                                            <i class="fas fa-align-left"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Form Actions -->
                            <div class="flex justify-end space-x-4 pt-6 border-t border-gray-200">
                                <a href="officers.php" class="px-6 py-3 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors font-medium">
                                    Cancel
                                </a>
                                <button type="submit" onclick="return validateForm()" class="military-btn px-6 py-3 flex items-center gap-2">
                                    <i class="fas fa-<?php echo $action === 'add' ? 'save' : 'sync-alt'; ?>"></i>
                                    <?php echo $action === 'add' ? 'Add Officer' : 'Update Officer'; ?>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            
            <!-- Archive View -->
            <?php elseif ($action === 'archive'): ?>
                <!-- Archive Statistics -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                    <div class="stats-card">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 rounded-full bg-amber-100 flex items-center justify-center">
                                <i class="fas fa-archive text-amber-600 text-xl"></i>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Total Archived</p>
                                <p class="text-2xl font-bold text-amber-600"><?php echo $archive_stats['total_archived']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center">
                                <i class="fas fa-calendar-day text-blue-600 text-xl"></i>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Archived Today</p>
                                <p class="text-2xl font-bold text-blue-600"><?php echo $archive_stats['archived_today']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 rounded-full bg-purple-100 flex items-center justify-center">
                                <i class="fas fa-calendar-week text-purple-600 text-xl"></i>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">This Week</p>
                                <p class="text-2xl font-bold text-purple-600"><?php echo $archive_stats['archived_week']; ?></p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Bulk Actions Bar -->
                <div id="bulkActionsBar" class="bulk-actions-bar">
                    <div class="content">
                        <div class="flex items-center gap-4">
                            <span class="selection-indicator" id="selectedCount">0 selected</span>
                            <div class="flex gap-2">
                                <button onclick="bulkRestore()" class="military-btn bg-green-600 hover:bg-green-700 flex items-center gap-2">
                                    <i class="fas fa-undo-alt"></i>
                                    Restore Selected
                                </button>
                                <button onclick="showBulkDeleteModal()" class="military-btn bg-red-600 hover:bg-red-700 flex items-center gap-2">
                                    <i class="fas fa-trash-alt"></i>
                                    Delete Selected
                                </button>
                            </div>
                        </div>
                        <button onclick="clearSelection()" class="text-gray-600 hover:text-gray-800">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                
                <!-- Bulk Selector -->
                <div class="bulk-selector flex items-center gap-4">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" id="selectAll" onchange="toggleSelectAll()" class="w-5 h-5 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span class="text-sm font-medium text-gray-700">Select All</span>
                    </label>
                    <span class="text-sm text-gray-500" id="selectedCountText">0 items selected</span>
                </div>
                
                <!-- Search and Filter -->
                <div class="glass-card rounded-xl p-6 mb-6">
                    <div class="flex flex-col md:flex-row gap-4">
                        <div class="flex-1">
                            <input type="text" id="searchInput" placeholder="Search archived officers by name, rank, position, or reason..." 
                                   class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all">
                        </div>
                        <div>
                            <button onclick="resetFilters()" class="px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors">
                                <i class="fas fa-redo"></i>
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Archived Officers Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6" id="officersGrid">
                    <?php
                    // Fixed query using admins table with username column
                    $stmt = $pdo->query("
                        SELECT o.*, 
                               a.username as archived_by_name
                        FROM officers o
                        LEFT JOIN admins a ON o.archived_by = a.id
                        WHERE o.is_archived = 1 
                        ORDER BY o.archived_at DESC
                    ");
                    $archived_officers = $stmt->fetchAll();
                    
                    if (empty($archived_officers)): ?>
                        <div class="col-span-full text-center py-12">
                            <div class="mx-auto w-24 h-24 mb-4 rounded-full bg-gradient-to-br from-gray-100 to-gray-200 flex items-center justify-center">
                                <i class="fas fa-archive text-gray-400 text-3xl"></i>
                            </div>
                            <h3 class="text-lg font-semibold text-gray-700 mb-2">No Archived Officers</h3>
                            <p class="text-gray-500 max-w-md mx-auto">
                                The archive is empty. Archived officers will appear here.
                            </p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($archived_officers as $officer): 
                            $formatted_name = formatOfficerName($officer['name'], $officer['rank'], $officer['class'] ?? '');
                        ?>
                            <div class="officer-card animate-fade-in relative" data-id="<?php echo $officer['id']; ?>" data-name="<?php echo strtolower($officer['name']); ?>" data-rank="<?php echo strtolower($officer['rank']); ?>" data-position="<?php echo strtolower($officer['position']); ?>">
                                <div class="archive-badge">
                                    <i class="fas fa-archive"></i>
                                    Archived
                                </div>
                                
                                <div class="absolute top-10 left-2 z-20">
                                    <input type="checkbox" class="item-checkbox w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" 
                                           value="<?php echo $officer['id']; ?>" onchange="updateSelection()">
                                </div>
                                
                                <!-- Header with gradient background -->
                                <div class="card-header-bg"></div>
                                
                                <!-- Profile Image - Circular -->
                                <div class="profile-image-container <?php echo (!$officer['profile_picture'] || !file_exists("../uploads/officers/" . $officer['profile_picture'])) ? 'default-bg' : ''; ?>">
                                    <?php if ($officer['profile_picture'] && file_exists("../uploads/officers/" . $officer['profile_picture'])): ?>
                                        <img src="../uploads/officers/<?php echo htmlspecialchars($officer['profile_picture']); ?>" 
                                             alt="Profile" class="profile-image">
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Content with Formatted Name -->
                                <div class="card-content">
                                    <div class="name-title">
                                        <h3 class="formatted-name"><?php echo htmlspecialchars($formatted_name); ?></h3>
                                    </div>
                                    
                                    <!-- Position -->
                                    <div class="text-center mb-3">
                                        <span class="text-xs font-medium text-gray-500">POSITION</span>
                                        <p class="text-sm font-semibold text-gray-800"><?php echo htmlspecialchars($officer['position']); ?></p>
                                    </div>
                                    
                                    <!-- Archive Info -->
                                    <div class="info-grid">
                                        <div class="info-item">
                                            <i class="fas fa-calendar-alt info-icon text-amber-600"></i>
                                            <div class="info-content">
                                                <div class="info-label">ARCHIVED ON</div>
                                                <div class="info-value"><?php echo date('M d, Y', strtotime($officer['archived_at'])); ?></div>
                                            </div>
                                        </div>
                                        
                                        <?php if ($officer['archive_reason']): ?>
                                        <div class="info-item">
                                            <i class="fas fa-comment info-icon text-gray-600"></i>
                                            <div class="info-content">
                                                <div class="info-label">REASON</div>
                                                <div class="info-value"><?php echo htmlspecialchars($officer['archive_reason']); ?></div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <div class="info-item">
                                            <i class="fas fa-user-shield info-icon text-blue-600"></i>
                                            <div class="info-content">
                                                <div class="info-label">ARCHIVED BY</div>
                                                <div class="info-value"><?php echo htmlspecialchars($officer['archived_by_name'] ?? 'Unknown'); ?></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Footer -->
                                <div class="card-footer">
                                    <div class="flex gap-2">
                                        <button onclick="confirmRestore(<?php echo $officer['id']; ?>, '<?php echo htmlspecialchars(addslashes($officer['name'])); ?>')" 
                                                class="action-btn restore" title="Restore">
                                            <i class="fas fa-undo-alt"></i>
                                        </button>
                                        <button onclick="confirmDelete(<?php echo $officer['id']; ?>, '<?php echo htmlspecialchars(addslashes($officer['name'])); ?>')" 
                                                class="action-btn delete" title="Delete Permanently">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            
            <!-- Officers Grid View (Active) -->
            <?php else: ?>
                <!-- Bulk Actions Bar for Active -->
                <div id="bulkActionsBar" class="bulk-actions-bar">
                    <div class="content">
                        <div class="flex items-center gap-4">
                            <span class="selection-indicator" id="selectedCount">0 selected</span>
                            <div class="flex gap-2">
                                <button onclick="showBulkArchiveModal()" class="military-btn bg-amber-600 hover:bg-amber-700 flex items-center gap-2">
                                    <i class="fas fa-archive"></i>
                                    Archive Selected
                                </button>
                            </div>
                        </div>
                        <button onclick="clearSelection()" class="text-gray-600 hover:text-gray-800">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                
                <!-- Bulk Selector for Active -->
                <div class="bulk-selector flex items-center gap-4 mb-4">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" id="selectAll" onchange="toggleSelectAll()" class="w-5 h-5 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span class="text-sm font-medium text-gray-700">Select All</span>
                    </label>
                    <span class="text-sm text-gray-500" id="selectedCountText">0 items selected</span>
                </div>
                
                <!-- Search and Filter -->
                <div class="glass-card rounded-xl p-6 mb-6">
                    <div class="flex flex-col md:flex-row gap-4">
                        <div class="flex-1">
                            <input type="text" id="searchInput" placeholder="Search officers by name, rank, position, or class..." 
                                   class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all">
                        </div>
                        <div>
                            <button onclick="resetFilters()" class="px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors">
                                <i class="fas fa-redo"></i>
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Officers Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6" id="officersGrid">
                    <?php
                    $stmt = $pdo->query("SELECT * FROM officers WHERE is_archived = 0 ORDER BY order_number ASC, name ASC");
                    $officers = $stmt->fetchAll();
                    
                    if (empty($officers)): ?>
                        <div class="col-span-full text-center py-12">
                            <div class="mx-auto w-24 h-24 mb-4 rounded-full bg-gradient-to-br from-gray-100 to-gray-200 flex items-center justify-center">
                                <i class="fas fa-users text-gray-400 text-3xl"></i>
                            </div>
                            <h3 class="text-lg font-semibold text-gray-700 mb-2">No Officers Found</h3>
                            <p class="text-gray-500 max-w-md mx-auto mb-6">
                                Start by adding officers to the directory.
                            </p>
                            <a href="?action=add" class="inline-flex items-center gap-2 military-btn">
                                <i class="fas fa-user-plus"></i>
                                Add First Officer
                            </a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($officers as $officer): 
                            $formatted_name = formatOfficerName($officer['name'], $officer['rank'], $officer['class'] ?? '');
                        ?>
                            <div class="officer-card animate-fade-in" data-id="<?php echo $officer['id']; ?>" data-name="<?php echo strtolower($officer['name']); ?>" data-rank="<?php echo strtolower($officer['rank']); ?>" data-position="<?php echo strtolower($officer['position']); ?>" data-class="<?php echo strtolower($officer['class'] ?? ''); ?>">
                                <div class="absolute top-10 left-2 z-20">
                                    <input type="checkbox" class="item-checkbox w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" 
                                           value="<?php echo $officer['id']; ?>" onchange="updateSelection()">
                                </div>
                                
                                <!-- Header with gradient background -->
                                <div class="card-header-bg"></div>
                                
                                <!-- Profile Image - Circular -->
                                <div class="profile-image-container <?php echo (!$officer['profile_picture'] || !file_exists("../uploads/officers/" . $officer['profile_picture'])) ? 'default-bg' : ''; ?>">
                                    <?php if ($officer['profile_picture'] && file_exists("../uploads/officers/" . $officer['profile_picture'])): ?>
                                        <img src="../uploads/officers/<?php echo htmlspecialchars($officer['profile_picture']); ?>" 
                                             alt="Profile" class="profile-image">
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Content with Formatted Name (with rank abbreviation) -->
                                <div class="card-content">
                                    <div class="name-title">
                                        <h3 class="formatted-name"><?php echo htmlspecialchars($formatted_name); ?></h3>
                                    </div>
                                    
                                    <!-- Position -->
                                    <div class="text-center mb-3">
                                        <span class="text-xs font-medium text-gray-500">POSITION</span>
                                        <p class="text-sm font-semibold text-gray-800"><?php echo htmlspecialchars($officer['position']); ?></p>
                                    </div>
                                    
                                    <!-- Information Grid with Labels -->
                                    <div class="info-grid">
                                        <!-- Contact Number -->
                                        <div class="info-item">
                                            <i class="fas fa-phone-alt info-icon"></i>
                                            <div class="info-content">
                                                <div class="info-label">CONTACT NUMBER</div>
                                                <div class="info-value"><?php echo htmlspecialchars($officer['contact_number']); ?></div>
                                            </div>
                                        </div>
                                        
                                        <!-- Facebook Name -->
                                        <div class="info-item">
                                            <i class="fab fa-facebook info-icon text-blue-600"></i>
                                            <div class="info-content">
                                                <div class="info-label">FACEBOOK NAME</div>
                                                <div class="info-value"><?php echo htmlspecialchars($officer['facebook_name']); ?></div>
                                            </div>
                                        </div>
                                        
                                        <!-- Facebook Link (if exists) -->
                                        <?php if (!empty($officer['facebook_link'])): ?>
                                        <div class="info-item">
                                            <i class="fas fa-link info-icon text-purple-600"></i>
                                            <div class="info-content">
                                                <div class="info-label">FACEBOOK LINK</div>
                                                <div class="info-value truncate">
                                                    <a href="<?php echo htmlspecialchars($officer['facebook_link']); ?>" 
                                                       target="_blank" class="text-blue-600 hover:underline">
                                                        View Profile
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- Email (if exists) -->
                                        <?php if (!empty($officer['email'])): ?>
                                        <div class="info-item">
                                            <i class="fas fa-envelope info-icon text-red-600"></i>
                                            <div class="info-content">
                                                <div class="info-label">EMAIL</div>
                                                <div class="info-value truncate"><?php echo htmlspecialchars($officer['email']); ?></div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Footer -->
                                <div class="card-footer">
                                    <div class="flex gap-2">
                                        <a href="?action=view&id=<?php echo $officer['id']; ?>" class="action-btn view" title="View Profile">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="?action=edit&id=<?php echo $officer['id']; ?>" class="action-btn edit" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <button onclick="confirmArchive(<?php echo $officer['id']; ?>, '<?php echo htmlspecialchars(addslashes($officer['name'])); ?>')" 
                                                class="action-btn archive" title="Archive">
                                            <i class="fas fa-archive"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Drag to Reorder Info -->
                <div class="mt-6 text-center text-sm text-gray-500">
                    <i class="fas fa-arrows-alt mr-1"></i>
                    Drag cards to reorder (Admin only)
                </div>
            <?php endif; ?>
        </main>
    </div>
    
    <!-- Archive Confirmation Modal -->
    <div id="archiveModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-96 modal-content">
            <div class="bg-white rounded-xl shadow-xl overflow-hidden">
                <div class="p-6">
                    <div class="text-center">
                        <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-red-100 mb-4">
                            <i class="fas fa-archive text-red-600 text-2xl"></i>
                        </div>
                        <h3 class="text-lg font-semibold text-gray-900 mb-2">Archive Officer</h3>
                        <p class="text-sm text-gray-600 mb-6" id="archiveMessage"></p>
                    </div>
                    
                    <form id="archiveForm" method="POST" onsubmit="return validateArchiveForm()" class="space-y-4">
                        <input type="hidden" name="id" id="archiveId">
                        <input type="hidden" name="archive_officer" value="1">
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Reason for Archiving (Optional)
                            </label>
                            <textarea name="archive_reason" id="archiveReason" rows="3"
                                      class="input-field w-full text-sm"
                                      placeholder="Provide a reason for archiving this officer..."
                                      oninput="validateArchiveReason(this)"></textarea>
                            <div id="archiveReasonError" class="error-message">Reason must be at least 10 characters if provided</div>
                        </div>
                        
                        <div class="flex gap-3 pt-4">
                            <button type="button" onclick="closeArchiveModal()" 
                                    class="flex-1 px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors font-medium">
                                Cancel
                            </button>
                            <button type="submit" 
                                    class="flex-1 px-4 py-3 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-lg hover:from-red-700 hover:to-red-800 transition-colors font-medium">
                                Archive Officer
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bulk Archive Modal -->
    <div id="bulkArchiveModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-96 modal-content">
            <div class="bg-white rounded-xl shadow-xl overflow-hidden">
                <div class="p-6">
                    <div class="text-center">
                        <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-red-100 mb-4">
                            <i class="fas fa-archive text-red-600 text-2xl"></i>
                        </div>
                        <h3 class="text-lg font-semibold text-gray-900 mb-2">Bulk Archive Officers</h3>
                        <p class="text-sm text-gray-600 mb-6" id="bulkArchiveMessage"></p>
                    </div>
                    
                    <form id="bulkArchiveForm" method="POST" class="space-y-4">
                        <input type="hidden" name="selected_ids" id="bulkArchiveIds">
                        <input type="hidden" name="bulk_archive" value="1">
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Reason for Archiving (Optional)
                            </label>
                            <textarea name="bulk_archive_reason" id="bulkArchiveReason" rows="3"
                                      class="input-field w-full text-sm"
                                      placeholder="Provide a reason for archiving these officers..."></textarea>
                        </div>
                        
                        <div class="flex gap-3 pt-4">
                            <button type="button" onclick="closeBulkArchiveModal()" 
                                    class="flex-1 px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors font-medium">
                                Cancel
                            </button>
                            <button type="submit" 
                                    class="flex-1 px-4 py-3 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-lg hover:from-red-700 hover:to-red-800 transition-colors font-medium">
                                Archive Selected
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Restore Confirmation Modal -->
    <div id="restoreModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-96 modal-content">
            <div class="bg-white rounded-xl shadow-xl overflow-hidden">
                <div class="p-6">
                    <div class="text-center">
                        <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-green-100 mb-4">
                            <i class="fas fa-undo-alt text-green-600 text-2xl"></i>
                        </div>
                        <h3 class="text-lg font-semibold text-gray-900 mb-2">Restore Officer</h3>
                        <p class="text-sm text-gray-600 mb-6" id="restoreMessage"></p>
                    </div>
                    
                    <form id="restoreForm" method="POST" class="space-y-4">
                        <input type="hidden" name="id" id="restoreId">
                        <input type="hidden" name="restore_officer" value="1">
                        
                        <div class="flex gap-3 pt-4">
                            <button type="button" onclick="closeRestoreModal()" 
                                    class="flex-1 px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors font-medium">
                                Cancel
                            </button>
                            <button type="submit" 
                                    class="flex-1 px-4 py-3 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-lg hover:from-green-700 hover:to-green-800 transition-colors font-medium">
                                Restore Officer
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-96 modal-content">
            <div class="bg-white rounded-xl shadow-xl overflow-hidden">
                <div class="p-6">
                    <div class="text-center">
                        <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-red-100 mb-4">
                            <i class="fas fa-exclamation-triangle text-red-600 text-2xl"></i>
                        </div>
                        <h3 class="text-lg font-semibold text-gray-900 mb-2">Permanently Delete Officer</h3>
                        <p class="text-sm text-gray-600 mb-6" id="deleteMessage"></p>
                        <p class="text-xs text-red-600 font-semibold">This action cannot be undone!</p>
                    </div>
                    
                    <form id="deleteForm" method="POST" class="space-y-4">
                        <input type="hidden" name="id" id="deleteId">
                        <input type="hidden" name="delete_officer" value="1">
                        
                        <div class="flex gap-3 pt-4">
                            <button type="button" onclick="closeDeleteModal()" 
                                    class="flex-1 px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors font-medium">
                                Cancel
                            </button>
                            <button type="submit" 
                                    class="flex-1 px-4 py-3 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-lg hover:from-red-700 hover:to-red-800 transition-colors font-medium">
                                Delete Permanently
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bulk Delete Modal -->
    <div id="bulkDeleteModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-96 modal-content">
            <div class="bg-white rounded-xl shadow-xl overflow-hidden">
                <div class="p-6">
                    <div class="text-center">
                        <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-red-100 mb-4">
                            <i class="fas fa-exclamation-triangle text-red-600 text-2xl"></i>
                        </div>
                        <h3 class="text-lg font-semibold text-gray-900 mb-2">Bulk Delete Officers</h3>
                        <p class="text-sm text-gray-600 mb-6" id="bulkDeleteMessage"></p>
                        <p class="text-xs text-red-600 font-semibold">This action cannot be undone!</p>
                    </div>
                    
                    <form id="bulkDeleteForm" method="POST" class="space-y-4">
                        <input type="hidden" name="selected_ids" id="bulkDeleteIds">
                        <input type="hidden" name="bulk_delete" value="1">
                        
                        <div class="flex gap-3 pt-4">
                            <button type="button" onclick="closeBulkDeleteModal()" 
                                    class="flex-1 px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors font-medium">
                                Cancel
                            </button>
                            <button type="submit" 
                                    class="flex-1 px-4 py-3 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-lg hover:from-red-700 hover:to-red-800 transition-colors font-medium">
                                Delete Selected
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Toast notification functions
        function showToast(message, type = 'success') {
            const toastContainer = document.getElementById('toastContainer');
            const toastId = 'toast-' + Date.now();
            
            const icons = {
                success: 'fa-check-circle',
                error: 'fa-exclamation-circle',
                info: 'fa-info-circle',
                warning: 'fa-exclamation-triangle'
            };
            
            const toastHTML = `
                <div id="${toastId}" class="toast toast-${type}">
                    <div class="toast-icon text-xl mr-3">
                        <i class="fas ${icons[type]}"></i>
                    </div>
                    <div class="toast-content text-sm font-medium flex-1">
                        ${message}
                    </div>
                    <button class="toast-close ml-3" onclick="closeToast('${toastId}')">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;
            
            toastContainer.insertAdjacentHTML('beforeend', toastHTML);
            
            const toast = document.getElementById(toastId);
            setTimeout(() => {
                toast.classList.add('show');
            }, 10);
            
            setTimeout(() => {
                closeToast(toastId);
            }, 5000);
        }
        
        function closeToast(toastId) {
            const toast = document.getElementById(toastId);
            if (toast) {
                toast.classList.remove('show');
                setTimeout(() => {
                    toast.remove();
                }, 300);
            }
        }
        
        // Upload progress indicator
        function showUploadProgress() {
            document.getElementById('uploadProgress').classList.add('show');
            let progress = 0;
            const interval = setInterval(() => {
                progress += 5;
                document.getElementById('progressFill').style.width = progress + '%';
                
                if (progress <= 30) {
                    document.getElementById('progressText').innerHTML = 'Compressing image...';
                } else if (progress <= 60) {
                    document.getElementById('progressText').innerHTML = 'Optimizing quality...';
                } else if (progress <= 90) {
                    document.getElementById('progressText').innerHTML = 'Applying background removal...';
                }
                
                if (progress >= 100) {
                    clearInterval(interval);
                }
            }, 100);
            return interval;
        }
        
        function hideUploadProgress() {
            setTimeout(() => {
                document.getElementById('uploadProgress').classList.remove('show');
                document.getElementById('progressFill').style.width = '0%';
            }, 500);
        }
        
        // Name validation
        function validateName(input) {
            const nameRegex = /^[A-Za-z\s]+$/;
            const errorElement = document.getElementById('nameError');
            
            if (!nameRegex.test(input.value) && input.value.trim() !== '') {
                input.classList.add('error');
                errorElement.classList.add('show');
                return false;
            } else {
                input.classList.remove('error');
                errorElement.classList.remove('show');
                return true;
            }
        }
        
        // Contact number validation
        function validateContactNumber(input) {
            const contactRegex = /^\d{11}$/;
            const errorElement = document.getElementById('contactError');
            
            if (!contactRegex.test(input.value) && input.value.trim() !== '') {
                input.classList.add('error');
                errorElement.classList.add('show');
                return false;
            } else if (input.value.trim() !== '' && input.value.length !== 11) {
                input.classList.add('error');
                errorElement.classList.add('show');
                return false;
            } else {
                input.classList.remove('error');
                errorElement.classList.remove('show');
                return true;
            }
        }
        
        // Archive reason validation
        function validateArchiveReason(textarea) {
            const reason = textarea.value.trim();
            const errorElement = document.getElementById('archiveReasonError');
            
            if (reason !== '' && reason.length < 10) {
                textarea.classList.add('error');
                errorElement.classList.add('show');
                return false;
            } else {
                textarea.classList.remove('error');
                errorElement.classList.remove('show');
                return true;
            }
        }
        
        // Form validation
        function validateForm() {
            const nameInput = document.getElementById('name');
            const contactInput = document.getElementById('contact_number');
            
            const isNameValid = validateName(nameInput);
            const isContactValid = validateContactNumber(contactInput);
            
            // Check if name is empty
            if (nameInput.value.trim() === '') {
                showToast('Name is required', 'error');
                nameInput.classList.add('error');
                return false;
            }
            
            // Check if contact number is empty
            if (contactInput.value.trim() === '') {
                showToast('Contact number is required', 'error');
                contactInput.classList.add('error');
                return false;
            }
            
            // Check if contact number is exactly 11 digits
            if (!/^\d{11}$/.test(contactInput.value)) {
                showToast('Contact number must be exactly 11 digits', 'error');
                contactInput.classList.add('error');
                document.getElementById('contactError').classList.add('show');
                return false;
            }
            
            // Check if name contains only letters and spaces
            if (!/^[A-Za-z\s]+$/.test(nameInput.value)) {
                showToast('Name should contain only letters and spaces', 'error');
                nameInput.classList.add('error');
                document.getElementById('nameError').classList.add('show');
                return false;
            }
            
            return isNameValid && isContactValid;
        }
        
        // Archive form validation
        function validateArchiveForm() {
            const reasonTextarea = document.getElementById('archiveReason');
            const reason = reasonTextarea.value.trim();
            
            if (reason !== '' && reason.length < 10) {
                showToast('Archive reason must be at least 10 characters if provided', 'warning');
                reasonTextarea.classList.add('error');
                document.getElementById('archiveReasonError').classList.add('show');
                return false;
            }
            
            return true;
        }
        
        // Archive modal functions
        function confirmArchive(id, name) {
            document.getElementById('archiveId').value = id;
            document.getElementById('archiveMessage').innerHTML = 
                `Are you sure you want to archive <strong>${name}</strong>? This will remove them from the active directory.`;
            document.getElementById('archiveModal').classList.remove('hidden');
            
            // Reset form
            document.getElementById('archiveForm').reset();
            document.getElementById('archiveReason').classList.remove('error');
            document.getElementById('archiveReasonError').classList.remove('show');
        }
        
        function closeArchiveModal() {
            document.getElementById('archiveModal').classList.add('hidden');
        }
        
        // Restore modal functions
        function confirmRestore(id, name) {
            document.getElementById('restoreId').value = id;
            document.getElementById('restoreMessage').innerHTML = 
                `Are you sure you want to restore <strong>${name}</strong>? This will move them back to the active directory.`;
            document.getElementById('restoreModal').classList.remove('hidden');
        }
        
        function closeRestoreModal() {
            document.getElementById('restoreModal').classList.add('hidden');
        }
        
        // Delete modal functions
        function confirmDelete(id, name) {
            document.getElementById('deleteId').value = id;
            document.getElementById('deleteMessage').innerHTML = 
                `Are you sure you want to permanently delete <strong>${name}</strong>?`;
            document.getElementById('deleteModal').classList.remove('hidden');
        }
        
        function closeDeleteModal() {
            document.getElementById('deleteModal').classList.add('hidden');
        }
        
        // Bulk selection functions
        let selectedItems = new Set();
        
        function toggleSelectAll() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.item-checkbox');
            
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll.checked;
                if (selectAll.checked) {
                    selectedItems.add(checkbox.value);
                } else {
                    selectedItems.delete(checkbox.value);
                }
            });
            
            updateSelection();
        }
        
        function updateSelection() {
            const checkboxes = document.querySelectorAll('.item-checkbox');
            const selectAll = document.getElementById('selectAll');
            const selectedCount = document.getElementById('selectedCount');
            const selectedCountText = document.getElementById('selectedCountText');
            
            selectedItems.clear();
            checkboxes.forEach(checkbox => {
                if (checkbox.checked) {
                    selectedItems.add(checkbox.value);
                }
            });
            
            const count = selectedItems.size;
            selectAll.checked = count === checkboxes.length && checkboxes.length > 0;
            
            if (selectedCount) {
                selectedCount.innerHTML = `${count} selected`;
            }
            
            if (selectedCountText) {
                selectedCountText.innerHTML = `${count} item${count !== 1 ? 's' : ''} selected`;
            }
            
            // Show/hide bulk actions bar
            const bulkBar = document.getElementById('bulkActionsBar');
            if (bulkBar) {
                if (count > 0) {
                    bulkBar.classList.add('show');
                } else {
                    bulkBar.classList.remove('show');
                }
            }
        }
        
        function clearSelection() {
            selectedItems.clear();
            const checkboxes = document.querySelectorAll('.item-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = false;
            });
            
            const selectAll = document.getElementById('selectAll');
            if (selectAll) {
                selectAll.checked = false;
            }
            
            updateSelection();
        }
        
        // Bulk archive functions
        function showBulkArchiveModal() {
            if (selectedItems.size === 0) {
                showToast('No items selected', 'warning');
                return;
            }
            
            document.getElementById('bulkArchiveIds').value = Array.from(selectedItems).join(',');
            document.getElementById('bulkArchiveMessage').innerHTML = 
                `Are you sure you want to archive <strong>${selectedItems.size}</strong> selected officer(s)?`;
            document.getElementById('bulkArchiveModal').classList.remove('hidden');
        }
        
        function closeBulkArchiveModal() {
            document.getElementById('bulkArchiveModal').classList.add('hidden');
            document.getElementById('bulkArchiveForm').reset();
        }
        
        // Bulk restore function
        function bulkRestore() {
            if (selectedItems.size === 0) {
                showToast('No items selected', 'warning');
                return;
            }
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '';
            
            const idsInput = document.createElement('input');
            idsInput.type = 'hidden';
            idsInput.name = 'selected_ids';
            idsInput.value = Array.from(selectedItems).join(',');
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'bulk_restore';
            actionInput.value = '1';
            
            form.appendChild(idsInput);
            form.appendChild(actionInput);
            document.body.appendChild(form);
            form.submit();
        }
        
        // Bulk delete functions
        function showBulkDeleteModal() {
            if (selectedItems.size === 0) {
                showToast('No items selected', 'warning');
                return;
            }
            
            document.getElementById('bulkDeleteIds').value = Array.from(selectedItems).join(',');
            document.getElementById('bulkDeleteMessage').innerHTML = 
                `Are you sure you want to permanently delete <strong>${selectedItems.size}</strong> selected officer(s)? This action cannot be undone!`;
            document.getElementById('bulkDeleteModal').classList.remove('hidden');
        }
        
        function closeBulkDeleteModal() {
            document.getElementById('bulkDeleteModal').classList.add('hidden');
        }
        
        // Profile picture preview with compression and background removal
        document.getElementById('profilePicture')?.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                // Check file size
                const fileSizeMB = file.size / (1024 * 1024);
                const fileSizeWarning = document.getElementById('fileSizeWarning');
                
                if (fileSizeMB > 5) {
                    fileSizeWarning.classList.remove('hidden');
                    showToast(`Large file detected (${fileSizeMB.toFixed(1)}MB). Will be compressed automatically.`, 'info');
                } else {
                    fileSizeWarning.classList.add('hidden');
                }
                
                // Show upload progress
                const progressInterval = showUploadProgress();
                
                const reader = new FileReader();
                reader.onload = function(e) {
                    // Simulate processing time
                    setTimeout(() => {
                        const previewContainer = document.querySelector('.profile-image-container');
                        const existingPreview = document.getElementById('profilePreview');
                        
                        if (existingPreview) {
                            existingPreview.src = e.target.result;
                            existingPreview.classList.add('profile-image');
                        } else {
                            // Create new preview
                            const container = document.querySelector('.profile-image-container');
                            container.innerHTML = '';
                            container.classList.remove('default-bg');
                            
                            const preview = document.createElement('img');
                            preview.id = 'profilePreview';
                            preview.className = 'profile-image';
                            preview.src = e.target.result;
                            
                            container.appendChild(preview);
                        }
                        
                        // Clear progress interval and hide progress
                        clearInterval(progressInterval);
                        document.getElementById('progressFill').style.width = '100%';
                        document.getElementById('progressText').innerHTML = 'Complete!';
                        
                        setTimeout(() => {
                            hideUploadProgress();
                            showToast('Image uploaded and optimized successfully!', 'success');
                        }, 500);
                    }, 2000);
                }
                reader.readAsDataURL(file);
            }
        });
        
        // Search and filter functionality
        const searchInput = document.getElementById('searchInput');
        
        function filterOfficers() {
            const searchTerm = (searchInput?.value || '').toLowerCase();
            
            const cards = document.querySelectorAll('.officer-card');
            
            cards.forEach(card => {
                const name = card.dataset.name;
                const rank = card.dataset.rank;
                const position = card.dataset.position;
                const officerClass = card.dataset.class || '';
                
                const matchesSearch = name.includes(searchTerm) || 
                                     rank.includes(searchTerm) || 
                                     position.includes(searchTerm) ||
                                     officerClass.includes(searchTerm);
                
                if (matchesSearch) {
                    card.style.display = '';
                } else {
                    card.style.display = 'none';
                }
            });
        }
        
        function resetFilters() {
            if (searchInput) {
                searchInput.value = '';
            }
            filterOfficers();
        }
        
        searchInput?.addEventListener('input', filterOfficers);
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = ['archiveModal', 'bulkArchiveModal', 'restoreModal', 'deleteModal', 'bulkDeleteModal'];
            
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (event.target == modal) {
                    if (modalId === 'archiveModal') closeArchiveModal();
                    if (modalId === 'bulkArchiveModal') closeBulkArchiveModal();
                    if (modalId === 'restoreModal') closeRestoreModal();
                    if (modalId === 'deleteModal') closeDeleteModal();
                    if (modalId === 'bulkDeleteModal') closeBulkDeleteModal();
                }
            });
        }
        
        // Initialize animations and validations
        document.addEventListener('DOMContentLoaded', function() {
            // Show success/error messages as toasts
            const successMessage = document.querySelector('.bg-green-50');
            const errorMessage = document.querySelector('.bg-red-50');
            
            if (successMessage) {
                const messageText = successMessage.querySelector('p').textContent;
                showToast(messageText, 'success');
                setTimeout(() => {
                    successMessage.remove();
                }, 3000);
            }
            
            if (errorMessage) {
                const messageText = errorMessage.querySelector('p').textContent;
                showToast(messageText, 'error');
                setTimeout(() => {
                    errorMessage.remove();
                }, 3000);
            }
            
            // Initial validation for edit form
            const nameInput = document.getElementById('name');
            const contactInput = document.getElementById('contact_number');
            
            if (nameInput && nameInput.value) {
                validateName(nameInput);
            }
            
            if (contactInput && contactInput.value) {
                validateContactNumber(contactInput);
            }
            
            // Add drag and drop reordering (only for active list)
            const grid = document.getElementById('officersGrid');
            const isArchive = window.location.href.includes('action=archive');
            
            if (grid && grid.children.length > 0 && !isArchive) {
                let draggedItem = null;
                
                grid.querySelectorAll('.officer-card').forEach(card => {
                    card.setAttribute('draggable', 'true');
                    card.classList.add('cursor-move');
                    
                    card.addEventListener('dragstart', function(e) {
                        draggedItem = this;
                        this.classList.add('opacity-50');
                        e.dataTransfer.effectAllowed = 'move';
                    });
                    
                    card.addEventListener('dragend', function(e) {
                        this.classList.remove('opacity-50');
                    });
                    
                    card.addEventListener('dragover', function(e) {
                        e.preventDefault();
                        e.dataTransfer.dropEffect = 'move';
                    });
                    
                    card.addEventListener('drop', function(e) {
                        e.preventDefault();
                        
                        if (draggedItem !== this) {
                            const items = [...grid.children];
                            const draggedIndex = items.indexOf(draggedItem);
                            const targetIndex = items.indexOf(this);
                            
                            if (draggedIndex < targetIndex) {
                                grid.insertBefore(draggedItem, this.nextSibling);
                            } else {
                                grid.insertBefore(draggedItem, this);
                            }
                            
                            // Save new order
                            saveOrder();
                        }
                    });
                });
            }
        });
        
        // Save order function
        function saveOrder() {
            const grid = document.getElementById('officersGrid');
            const items = grid.children;
            const orders = [];
            
            for (let i = 0; i < items.length; i++) {
                const viewBtn = items[i].querySelector('a[href*="view"]');
                if (viewBtn) {
                    const id = viewBtn.href.split('=').pop();
                    orders.push({
                        id: id,
                        order: i
                    });
                }
            }
            
            fetch('officers.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'update_order=1&orders=' + encodeURIComponent(JSON.stringify(orders))
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Order updated successfully', 'success');
                }
            });
        }
        
        // Restrict contact number input to numbers only
        document.getElementById('contact_number')?.addEventListener('keypress', function(e) {
            const char = String.fromCharCode(e.charCode);
            if (!/^\d+$/.test(char)) {
                e.preventDefault();
            }
        });
        
        // Restrict name input to letters and spaces only
        document.getElementById('name')?.addEventListener('keypress', function(e) {
            const char = String.fromCharCode(e.charCode);
            if (!/^[A-Za-z\s]+$/.test(char) && char !== ' ') {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>