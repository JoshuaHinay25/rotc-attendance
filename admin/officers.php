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
        // Cadet ranks (new standard abbreviations)
        'Cadet Second Lieutenant' => 'CDT 2LT',
        'Cadet First Lieutenant' => 'CDT 1LT',
        'Cadet Captain' => 'CDT CPT',
        'Cadet Major' => 'CDT MAJ',
        'Cadet Lieutenant Colonel' => 'CDT LTC',
        'Cadet Colonel' => 'CDT COL',
        'Private' => 'PVT',
        'Private First Class' => 'PFC',
        'Corporal' => 'CPL',
        'Sergeant' => 'SGT',
        'Technical Sergeant' => 'TSG',
        'Master Sergeant' => 'MSG',
        'Senior Master Sergeant' => 'SMS',
        'Chief Master Sergeant' => 'CMS',
        'Second Lieutenant' => '2LT',
        'First Lieutenant' => '1LT',
        '2nd Lieutenant' => '2LT', 
        '1st Lieutenant' => '1LT',
        'Captain' => 'CPT',
        'Major' => 'MAJ',
        'Lieutenant Colonel' => 'LTC',
        'Colonel' => 'COL',
        'Brigadier General' => 'BGEN',
        'Major General' => 'MGEN',
        'Lieutenant General' => 'LTGEN',
        'General' => 'GEN',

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
        $formatted_name = $firstname . ' ' . $middle_initial . ' ' . $lastname;
    } elseif (count($name_parts) == 2) {
        $firstname = $name_parts[0];
        $lastname = $name_parts[1];
        $formatted_name = $firstname . ' ' . $lastname;
    } else {
        $formatted_name = $name;
    }

    if (!empty($rank_abbr)) {
        $formatted_name = trim($rank_abbr . ' ' . $formatted_name);
    }
    
    if (!empty($class)) {
        $class_abbr = str_replace(['PA(RET)','PA','(Inf) PA','PA(RES)','1st Class', '2nd Class', '3rd Class', '4th Class', '4rth Class', '5th Class'], 
                                   ['PA(RET)','PA','(Inf) PA','PA(RES)','1CL', '2CL', '3CL', '4CL', '4CL', '5CL'], $class);
        $formatted_name .= !empty($rank_abbr) ? ', ' . $class_abbr : ' ' . $class_abbr;
    }
    
    return trim($formatted_name);
}

// Define rank options
$rank_options = [
    'Cadet Second Lieutenant',
    'Cadet First Lieutenant',
    'Cadet Captain',
    'Cadet Major',
    'Cadet Lieutenant Colonel',
    'Cadet Colonel',
    'Private',
    'Private First Class',
    'Corporal',
    'Sergeant',
    'Technical Sergeant',
    'Master Sergeant',
    'Senior Master Sergeant',
    'Chief Master Sergeant',
    'Second Lieutenant',
    'First Lieutenant',
    'Captain',
    'Major',
    'Lieutenant Colonel',
    'Colonel',
    'Brigadier General',
    'Major General',
    'Lieutenant General',
    'General'
];
$rank_abbr_map = [];
foreach ($rank_options as $rank_option) {
    $rank_abbr_map[$rank_option] = getRankAbbreviation($rank_option);
}

// Define position options
$position_options = [
    // 1. ROTC Unit Leadership
    'Commandant',
    'Assistant Commandant',
    'NSTP Director',
    'ROTC Coordinator',
    'Training NCO',
    'Tactical NCO',
    'Administrative NCO',
    'Graduate Military Assistant (GMA)',

    // 2. Brigade Command
    'Brigade Commander',
    'Brigade Executive Officer (Brigade XO)',
    'Brigade Staff',
    'Brigade Staff-1',
    'Brigade Staff-2',
    'Brigade Staff-3',
    'Brigade Staff-4',
    'Brigade Staff-5',
    'Brigade Staff-6',
    'Brigade Staff-7',

    // 3. 1st Battalion Command
    '1st Battalion Commander',
    '1st Battalion Executive Officer (XO)',
    '1st Battalion Staff',
    '1st Battalion Staff-1',
    '1st Battalion Staff-2',
    '1st Battalion Staff-3',
    '1st Battalion Staff-4',
    '1st Battalion Staff-5',
    '1st Battalion Staff-6',
    '1st Battalion Staff-7',

    // 4. 2nd Battalion Command
    '2nd Battalion Commander',
    '2nd Battalion Executive Officer (XO)',
    '2nd Battalion Staff',
    '2nd Battalion Staff-1',
    '2nd Battalion Staff-2',
    '2nd Battalion Staff-3',
    '2nd Battalion Staff-4',
    '2nd Battalion Staff-5',
    '2nd Battalion Staff-6',
    '2nd Battalion Staff-7',

    // 5. Alpha Company
    'Alpha Company Commander',
    'Alpha Company Executive Officer (XO)',
    'Alpha Company Guidon Bearer',
    'Alpha Platoon Leaders',
    'Alpha 1st Platoon Leader',
    'Alpha 2nd Platoon Leader',
    'Alpha 3rd Platoon Leader',
    'Alpha Platoon Sergeants',
    'Alpha 1st Platoon Sergeant',
    'Alpha 2nd Platoon Sergeant',
    'Alpha 3rd Platoon Sergeant',

    // 6. Bravo Company
    'Bravo Company Commander',
    'Bravo Company Executive Officer (XO)',
    'Bravo Company Guidon Bearer',
    'Bravo Platoon Leaders',
    'Bravo 1st Platoon Leader',
    'Bravo 2nd Platoon Leader',
    'Bravo 3rd Platoon Leader',
    'Bravo Platoon Sergeants',
    'Bravo 1st Platoon Sergeant',
    'Bravo 2nd Platoon Sergeant',
    'Bravo 3rd Platoon Sergeant',

    // 7. Charlie Company
    'Charlie Company Commander',
    'Charlie Company Executive Officer (XO)',
    'Charlie Company Guidon Bearer',
    'Charlie Platoon Leaders',
    'Charlie 1st Platoon Leader',
    'Charlie 2nd Platoon Leader',
    'Charlie 3rd Platoon Leader',
    'Charlie Platoon Sergeants',
    'Charlie 1st Platoon Sergeant',
    'Charlie 2nd Platoon Sergeant',
    'Charlie 3rd Platoon Sergeant',

    // 8. Delta Company
    'Delta Company Commander',
    'Delta Company Executive Officer (XO)',
    'Delta Company Guidon Bearer',
    'Delta Platoon Leaders',
    'Delta 1st Platoon Leader',
    'Delta 2nd Platoon Leader',
    'Delta 3rd Platoon Leader',
    'Delta Platoon Sergeants',
    'Delta 1st Platoon Sergeant',
    'Delta 2nd Platoon Sergeant',
    'Delta 3rd Platoon Sergeant',

    // 9. Echo Company
    'Echo Company Commander',
    'Echo Company Executive Officer (XO)',
    'Echo Company Guidon Bearer',
    'Echo Platoon Leaders',
    'Echo 1st Platoon Leader',
    'Echo 2nd Platoon Leader',
    'Echo 3rd Platoon Leader',
    'Echo Platoon Sergeants',
    'Echo 1st Platoon Sergeant',
    'Echo 2nd Platoon Sergeant',
    'Echo 3rd Platoon Sergeant',

    // 10. Foxtrot Company
    'Foxtrot Company Commander',
    'Foxtrot Company Executive Officer (XO)',
    'Foxtrot Company Guidon Bearer',
    'Foxtrot Platoon Leaders',
    'Foxtrot 1st Platoon Leader',
    'Foxtrot 2nd Platoon Leader',
    'Foxtrot 3rd Platoon Leader',
    'Foxtrot Platoon Sergeants',
    'Foxtrot 1st Platoon Sergeant',
    'Foxtrot 2nd Platoon Sergeant',
    'Foxtrot 3rd Platoon Sergeant'
];

// Define officer class options
$class_options = [
    'PA(RET)',
    'PA',
    '(Inf) PA',
    'PA(RES)',
    '1st Class',
    '2nd Class',
    '3rd Class',
    '4th Class',
    '5th Class'
];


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
        
        // Prevent upscaling small images; only downscale when larger than limits
        $ratio = min(1, min($max_width / $width, $max_height / $height));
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
    
    // Crop and replace profile picture (AJAX)
    if (isset($_POST['crop_upload'])) {
        header('Content-Type: application/json');
        
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid officer id.']);
            exit();
        }
        
        if (!isset($_FILES['cropped_image']) || $_FILES['cropped_image']['error'] !== 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'No image received.']);
            exit();
        }
        
        // Get current picture for cleanup
        $stmt = $pdo->prepare("SELECT profile_picture FROM officers WHERE id = ?");
        $stmt->execute([$id]);
        $current_picture = $stmt->fetchColumn();
        
        $upload_result = uploadProfilePicture($_FILES['cropped_image']);
        
        if ($upload_result['success']) {
            $new_filename = $upload_result['filename'];
            
            // Remove old picture if it exists
            if ($current_picture && file_exists("../uploads/officers/" . $current_picture)) {
                unlink("../uploads/officers/" . $current_picture);
            }
            
            $stmt = $pdo->prepare("UPDATE officers SET profile_picture = ?, updated_by = ? WHERE id = ?");
            $stmt->execute([$new_filename, $_SESSION['admin_id'] ?? null, $id]);
            
            echo json_encode([
                'success' => true,
                'filename' => $new_filename,
                'url' => "../uploads/officers/" . $new_filename
            ]);
        } else {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $upload_result['message']]);
        }
        exit();
    }
    
    // Add Officer
    if (isset($_POST['add_officer'])) {
        $name = sanitize_input($_POST['name']);
        $rank = trim(sanitize_input($_POST['rank'] ?? ''));
        $rank = $rank === '' ? null : $rank;
        $officer_class = trim(sanitize_input($_POST['class'] ?? ''));
        $officer_class = $officer_class === '' ? null : $officer_class;
        $position = sanitize_input($_POST['position']);
        $contact_number = sanitize_input($_POST['contact_number']);
        $facebook_name = sanitize_input($_POST['facebook_name']);
        $facebook_link = sanitize_input($_POST['facebook_link']);
        $email = sanitize_input($_POST['email']);
        $date_commissioned = !empty($_POST['date_commissioned']) ? sanitize_input($_POST['date_commissioned']) : null;
        $specialization = sanitize_input($_POST['specialization']);
        $bio = sanitize_input($_POST['bio']);
        $order_number_stmt = $pdo->query("
            SELECT COALESCE(MAX(order_number), -1) + 1
            FROM officers
            WHERE is_archived = 0 OR is_archived IS NULL
        ");
        $order_number = (int) $order_number_stmt->fetchColumn();
        
        if ($officer_class !== null && !in_array($officer_class, $class_options, true)) {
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
        $rank = trim(sanitize_input($_POST['rank'] ?? ''));
        $rank = $rank === '' ? null : $rank;
        $officer_class = trim(sanitize_input($_POST['class'] ?? ''));
        $officer_class = $officer_class === '' ? null : $officer_class;
        $position = sanitize_input($_POST['position']);
        $contact_number = sanitize_input($_POST['contact_number']);
        $facebook_name = sanitize_input($_POST['facebook_name']);
        $facebook_link = sanitize_input($_POST['facebook_link']);
        $email = sanitize_input($_POST['email']);
        $date_commissioned = !empty($_POST['date_commissioned']) ? sanitize_input($_POST['date_commissioned']) : null;
        $specialization = sanitize_input($_POST['specialization']);
        $bio = sanitize_input($_POST['bio']);
        $order_number = intval($_POST['order_number']);
        
        if ($officer_class !== null && !in_array($officer_class, $class_options, true)) {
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
        header('Content-Type: application/json');
        
        $orders = json_decode($_POST['orders'] ?? '[]', true);
        if (!is_array($orders)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid payload']);
            exit();
        }

        $success = true;
        
        foreach ($orders as $order) {
            if (!isset($order['order'], $order['id'])) {
                $success = false;
                break;
            }
            
            $stmt = $pdo->prepare("UPDATE officers SET order_number = ? WHERE id = ?");
            if (!$stmt->execute([$order['order'], $order['id']])) {
                $success = false;
                break;
            }
        }
        
        if ($success) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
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
    } elseif (!empty($officer['rank']) && !in_array($officer['rank'], $rank_options, true)) {
        // Keep legacy rank labels selectable when editing existing records
        $rank_options[] = $officer['rank'];
    }
    if ($officer && !empty($officer['class']) && !in_array($officer['class'], $class_options, true)) {
        // Keep legacy class labels selectable when editing existing records
        $class_options[] = $officer['class'];
    }
    if ($officer && !empty($officer['position']) && !in_array($officer['position'], $position_options, true)) {
        // Keep legacy position labels selectable when editing existing records
        $position_options[] = $officer['position'];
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

// Get archive count
$archive_stats = $pdo->query("
    SELECT 
        COUNT(*) as total_archived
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
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/cropperjs@1.5.13/dist/cropper.min.css">
    <style>
        /* ===== CSS VARIABLES - KEEPING ALL ORIGINAL COLORS ===== */
        :root {
            --primary-military: #1a365d;
            --secondary-military: #2d3748;
            --accent-gold: #d4af37;
            --accent-green: #38a169;
            --accent-red: #e53e3e;
            --accent-blue: #357af3;
            --accent-bronze: #cd7f32;
            --button-primary: #357af3;
            --button-primary-hover: #2c69d6;
            /* Enhanced design tokens */
            --surface-0: #f0f4f8;
            --surface-1: #ffffff;
            --surface-2: #f8fafc;
            --border-subtle: #e2e8f0;
            --text-primary: #0f172a;
            --text-secondary: #475569;
            --text-muted: #94a3b8;
            --shadow-card: 0 1px 3px rgba(0,0,0,0.06), 0 4px 16px rgba(0,0,0,0.08);
            --shadow-card-hover: 0 4px 8px rgba(0,0,0,0.08), 0 16px 40px rgba(0,0,0,0.14);
            --shadow-modal: 0 25px 60px rgba(0,0,0,0.25);
            --radius-card: 14px;
            --radius-btn: 8px;
            --font-sans: ui-sans-serif, system-ui, sans-serif, "Apple Color Emoji", "Segoe UI Emoji", "Segoe UI Symbol", "Noto Color Emoji";
        }

        /* ===== BASE ===== */
        * { box-sizing: border-box; }

        body {
            font-family: var(--font-sans);
            background: var(--surface-0);
            color: var(--text-primary);
            min-height: 100vh;
        }

        .header-font {
            font-family: var(--font-sans);
            letter-spacing: 0.01em;
        }

        /* ===== PAGE LAYOUT ===== */
        .main-content {
            margin-left: 288px;
            min-height: 100vh;
            transition: margin-left 0.3s ease;
        }

        /* ===== PAGE HEADER ===== */
        .page-header {
            background: var(--surface-1);
            border-bottom: 1px solid var(--border-subtle);
            padding: 0 2rem;
            position: sticky;
            top: 0;
            z-index: 30;
            box-shadow: 0 1px 0 rgba(0,0,0,0.04), 0 2px 8px rgba(0,0,0,0.04);
        }

        .page-header-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 72px;
            gap: 1.5rem;
        }

        .page-title-block {
            display: flex;
            align-items: center;
            gap: 0.875rem;
        }

        .page-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--accent-gold) 0%, #b8860b 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 2px 8px rgba(212,175,55,0.35);
        }

        .page-title {
            font-family: var(--font-sans);
            font-size: 1.6rem;
            font-weight: 700;
            color: var(--text-primary);
            line-height: 1.1;
            letter-spacing: 0.01em;
        }

        .page-subtitle {
            font-size: 0.8125rem;
            color: var(--text-secondary);
            margin-top: 1px;
        }

        /* ===== TAB NAV ===== */
        .tab-nav {
            display: flex;
            gap: 0;
            border-bottom: 2px solid var(--border-subtle);
            padding: 0 2rem;
            background: var(--surface-1);
        }

        .tab-btn {
            font-family: var(--font-sans);
            font-size: 0.9375rem;
            font-weight: 600;
            letter-spacing: 0.03em;
            padding: 0.75rem 1.5rem;
            border-bottom: 2px solid transparent;
            margin-bottom: -2px;
            color: var(--text-secondary);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.2s;
            white-space: nowrap;
        }

        .tab-btn:hover {
            color: var(--primary-military);
            background: rgba(26,54,93,0.04);
        }

        .tab-btn.active {
            color: var(--primary-military);
            border-bottom-color: var(--accent-blue);
            background: transparent;
        }

        .tab-count {
            background: var(--primary-military);
            color: white;
            font-size: 0.7rem;
            font-weight: 700;
            padding: 1px 6px;
            border-radius: 99px;
            font-family: var(--font-sans);
            letter-spacing: 0;
        }

        .tab-btn.active .tab-count {
            background: var(--accent-blue);
        }

        /* ===== MAIN CONTENT AREA ===== */
        .content-area {
            padding: 1.75rem 2rem 3rem;
        }

        /* ===== STAT BADGE ===== */
        .stat-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.625rem;
            background: var(--surface-1);
            border: 1px solid var(--border-subtle);
            border-radius: 10px;
            padding: 0.5rem 1rem 0.5rem 0.625rem;
            box-shadow: 0 1px 4px rgba(0,0,0,0.06);
        }

        .stat-badge-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .stat-badge-val {
            font-family: var(--font-sans);
            font-size: 1.5rem;
            font-weight: 700;
            line-height: 1;
        }

        .stat-badge-label {
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--text-muted);
        }

        /* ===== BUTTONS ===== */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-family: var(--font-sans);
            font-size: 0.875rem;
            font-weight: 600;
            padding: 0.625rem 1.25rem;
            border-radius: var(--radius-btn);
            border: none;
            cursor: pointer;
            transition: all 0.18s ease;
            white-space: nowrap;
            text-decoration: none;
        }

        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            pointer-events: none;
        }

        .btn-primary {
            background: var(--button-primary);
            color: #fff;
            box-shadow: 0 1px 3px rgba(53,122,243,0.3);
        }

        .btn-primary:hover {
            background: var(--button-primary-hover);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(53,122,243,0.35);
            color: #fff;
        }

        .btn-military {
            background: linear-gradient(135deg, var(--primary-military) 0%, var(--secondary-military) 100%);
            color: #fff;
            box-shadow: 0 1px 3px rgba(26,54,93,0.25);
        }

        .btn-military:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 14px rgba(26,54,93,0.35);
            color: #fff;
        }

        .btn-ghost {
            background: transparent;
            color: var(--text-secondary);
            border: 1.5px solid var(--border-subtle);
        }

        .btn-ghost:hover {
            background: var(--surface-2);
            border-color: #cbd5e0;
            color: var(--text-primary);
        }

        .btn-danger {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            color: #fff;
            box-shadow: 0 1px 3px rgba(220,38,38,0.3);
        }

        .btn-danger:hover {
            background: linear-gradient(135deg, #b91c1c 0%, #991b1b 100%);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(220,38,38,0.35);
            color: #fff;
        }

        .btn-success {
            background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);
            color: #fff;
            box-shadow: 0 1px 3px rgba(22,163,74,0.3);
        }

        .btn-success:hover {
            background: linear-gradient(135deg, #15803d 0%, #166534 100%);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(22,163,74,0.35);
            color: #fff;
        }

        .btn-sm {
            padding: 0.375rem 0.75rem;
            font-size: 0.8125rem;
        }

        .btn-lg {
            padding: 0.75rem 1.75rem;
            font-size: 0.9375rem;
        }

        /* ===== ACTION ICON BUTTONS ===== */
        .action-btn {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.18s;
            background: var(--surface-2);
            border: 1.5px solid var(--border-subtle);
            color: var(--text-secondary);
            cursor: pointer;
            font-size: 0.8125rem;
        }

        .action-btn:hover { transform: translateY(-1px); box-shadow: 0 3px 10px rgba(0,0,0,0.12); }
        .action-btn.edit:hover { background: var(--accent-blue); color: #fff; border-color: var(--accent-blue); }
        .action-btn.view:hover { background: var(--accent-green); color: #fff; border-color: var(--accent-green); }
        .action-btn.archive:hover { background: var(--accent-bronze); color: #fff; border-color: var(--accent-bronze); }
        .action-btn.restore:hover { background: var(--accent-green); color: #fff; border-color: var(--accent-green); }
        .action-btn.delete:hover { background: var(--accent-red); color: #fff; border-color: var(--accent-red); }

        /* ===== SEARCH BAR ===== */
        .search-bar {
            background: var(--surface-1);
            border: 1.5px solid var(--border-subtle);
            border-radius: 10px;
            padding: 1rem 1.25rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
            margin-bottom: 1.25rem;
        }

        .search-input {
            flex: 1;
            border: none;
            outline: none;
            font-family: var(--font-sans);
            font-size: 0.9rem;
            color: var(--text-primary);
            background: transparent;
        }

        .search-input::placeholder { color: var(--text-muted); }

        /* ===== OFFICER CARD ===== */
        .officer-card {
            background: var(--surface-1);
            border-radius: var(--radius-card);
            border: 1px solid var(--border-subtle);
            box-shadow: var(--shadow-card);
            transition: transform 0.22s ease, box-shadow 0.22s ease;
            position: relative;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            animation: cardIn 0.35s ease both;
        }

        @keyframes cardIn {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .officer-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-card-hover);
        }

        /* Color accent stripe on top */
        .officer-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-military) 0%, var(--accent-gold) 50%, var(--accent-blue) 100%);
        }

        /* Card header gradient area */
        .card-header-bg {
            height: 72px;
            background: linear-gradient(135deg, var(--primary-military) 0%, var(--secondary-military) 100%);
            position: relative;
            flex-shrink: 0;
        }

        /* Subtle dot pattern on card header */
        .card-header-bg::after {
            content: '';
            position: absolute;
            inset: 0;
            background-image: radial-gradient(circle, rgba(255,255,255,0.08) 1px, transparent 1px);
            background-size: 16px 16px;
        }

        /* Profile Image */
        .profile-image-container {
            width: 88px;
            height: 88px;
            margin: -44px auto 10px;
            border-radius: 50%;
            overflow: hidden;
            border: 4px solid var(--surface-1);
            box-shadow: 0 4px 14px rgba(0,0,0,0.18);
            background: linear-gradient(135deg, var(--primary-military) 0%, var(--secondary-military) 100%);
            position: relative;
            z-index: 10;
            flex-shrink: 0;
        }

        /* Bigger on actual officer cards */
        .officer-card .profile-image-container {
            width: 108px;
            height: 108px;
            margin-top: -54px;
        }

        .profile-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
            transition: transform 0.4s ease;
        }

        .officer-card:hover .profile-image { transform: scale(1.04); }

        .profile-image-container.default-bg {
            background: linear-gradient(135deg, var(--primary-military) 0%, #2d3748 100%);
        }

        .profile-image-container.default-bg::after {
            content: '\f007';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            font-size: 36px;
            color: rgba(255,255,255,0.25);
            position: absolute;
            top: 50%; left: 50%;
            transform: translate(-50%, -50%);
            pointer-events: none;
        }

        /* View profile size */
        .profile-image-container.view-profile {
            width: 160px;
            height: 160px;
            margin: 0 auto;
        }

        /* Card body */
        .card-content {
            padding: 0 1.125rem 1rem;
            flex: 1;
            text-align: center;
        }

        .officer-name {
            font-family: var(--font-sans);
            font-size: 1.0625rem;
            font-weight: 700;
            color: var(--text-primary);
            line-height: 1.3;
            letter-spacing: 0.01em;
            margin-bottom: 0.25rem;
        }

        .officer-position {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin-bottom: 0.875rem;
        }

        /* Info list items */
        .info-grid {
            display: flex;
            flex-direction: column;
            gap: 0.375rem;
            text-align: left;
            margin-top: 0.75rem;
        }

        .info-item {
            display: flex;
            align-items: flex-start;
            gap: 0.625rem;
            padding: 0.4375rem 0.625rem;
            background: var(--surface-2);
            border-radius: 7px;
            border-left: 2.5px solid var(--primary-military);
        }

        .info-icon {
            width: 16px;
            color: var(--primary-military);
            margin-top: 2px;
            flex-shrink: 0;
            font-size: 0.8rem;
        }

        .info-content { flex: 1; min-width: 0; }

        .info-label {
            font-size: 0.625rem;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.07em;
            margin-bottom: 1px;
        }

        .info-value {
            font-size: 0.8125rem;
            font-weight: 500;
            color: var(--text-primary);
            word-break: break-word;
        }

        .info-value.empty {
            color: var(--text-muted);
            font-style: italic;
        }

        /* Card footer */
        .card-footer {
            background: var(--surface-2);
            padding: 0.75rem 1.125rem;
            border-top: 1px solid var(--border-subtle);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        /* Rank badge */
        .rank-badge {
            background: linear-gradient(135deg, var(--primary-military), var(--secondary-military));
            color: white;
            padding: 3px 10px;
            border-radius: 99px;
            font-size: 0.6875rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            font-family: var(--font-sans);
        }

        /* Class badge */
        .class-badge {
            background: linear-gradient(135deg, var(--accent-gold), #b8860b);
            color: white;
            padding: 2px 8px;
            border-radius: 99px;
            font-size: 0.6875rem;
            font-weight: 700;
            letter-spacing: 0.04em;
        }

        /* Archive badge */
        .archive-badge {
            position: absolute;
            top: 12px;
            right: 10px;
            background: rgba(229,62,62,0.92);
            color: white;
            padding: 3px 8px;
            border-radius: 5px;
            font-size: 0.6875rem;
            font-weight: 700;
            z-index: 20;
            display: flex;
            align-items: center;
            gap: 4px;
            backdrop-filter: blur(4px);
            letter-spacing: 0.03em;
        }

        /* Archive info items */
        .archive-info-item {
            display: flex;
            align-items: flex-start;
            gap: 0.625rem;
            padding: 0.4375rem 0.625rem;
            background: rgba(255,237,213,0.5);
            border-radius: 7px;
            border-left: 2.5px solid var(--accent-bronze);
        }

        /* ===== FORM STYLES ===== */
        .form-card {
            background: var(--surface-1);
            border-radius: var(--radius-card);
            border: 1px solid var(--border-subtle);
            overflow: hidden;
            box-shadow: var(--shadow-card);
        }

        .form-section-header {
            background: linear-gradient(135deg, var(--primary-military) 0%, var(--secondary-military) 100%);
            color: white;
            padding: 1.125rem 1.5rem;
        }

        .form-section-title {
            font-family: var(--font-sans);
            font-size: 1.25rem;
            font-weight: 700;
            letter-spacing: 0.02em;
        }

        .form-section-subtitle {
            font-size: 0.8rem;
            opacity: 0.75;
            margin-top: 2px;
        }

        .form-body { padding: 1.75rem; }

        .form-section-inner {
            background: var(--surface-1);
            border: 1px solid var(--border-subtle);
            border-radius: 10px;
            padding: 1.25rem 1.25rem 1.375rem;
            margin-bottom: 1.25rem;
        }

        .form-section-inner-title {
            font-family: var(--font-sans);
            font-size: 1rem;
            font-weight: 700;
            letter-spacing: 0.03em;
            color: var(--primary-military);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-section-inner-title::after {
            content: '';
            flex: 1;
            height: 1px;
            background: var(--border-subtle);
            margin-left: 0.5rem;
        }

        .field-label {
            display: block;
            font-size: 0.8125rem;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 0.375rem;
        }

        .input-field, .select-field {
            width: 100%;
            border: 1.5px solid var(--border-subtle);
            border-radius: 8px;
            padding: 0.625rem 0.875rem;
            font-size: 0.875rem;
            font-family: var(--font-sans);
            color: var(--text-primary);
            background: var(--surface-1);
            transition: border-color 0.18s, box-shadow 0.18s;
            outline: none;
        }

        .input-field:focus, .select-field:focus {
            border-color: var(--accent-blue);
            box-shadow: 0 0 0 3px rgba(53,122,243,0.1);
        }

        .input-field.error { border-color: var(--accent-red); }
        .input-field.error:focus { border-color: var(--accent-red); box-shadow: 0 0 0 3px rgba(229,62,62,0.1); }

        .select-field {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%234a5568'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 10px center;
            background-size: 16px;
            padding-right: 34px;
        }

        .field-with-icon { position: relative; }

        .field-with-icon .field-icon {
            position: absolute;
            left: 11px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            pointer-events: none;
            font-size: 0.8125rem;
            z-index: 1;
        }

        .field-with-icon .input-field,
        .field-with-icon .select-field {
            padding-left: 36px;
        }

        .field-with-icon.textarea-icon .field-icon {
            top: 12px;
            transform: none;
        }

        .field-with-icon.textarea-icon .input-field {
            padding-left: 36px;
        }

        .error-message {
            color: var(--accent-red);
            font-size: 0.75rem;
            margin-top: 0.25rem;
            display: none;
        }

        .error-message.show { display: block; }

        .validation-hint {
            font-size: 0.7rem;
            color: var(--text-muted);
            margin-top: 0.25rem;
        }

        .name-preview-box {
            margin-top: 0.5rem;
            padding: 0.5rem 0.75rem;
            background: var(--surface-2);
            border-radius: 7px;
            border: 1px solid var(--border-subtle);
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        .name-preview-box strong {
            font-family: var(--font-sans);
            font-size: 0.9rem;
            color: var(--text-primary);
            font-weight: 700;
        }

        /* ===== UPLOAD AREA ===== */
        .upload-zone {
            border: 2px dashed var(--border-subtle);
            border-radius: 10px;
            padding: 1.25rem;
            text-align: center;
            background: var(--surface-2);
            transition: all 0.2s;
        }

        .upload-zone:hover {
            border-color: var(--accent-blue);
            background: rgba(53,122,243,0.03);
        }

        /* ===== VIEW OFFICER ===== */
        .view-profile-card {
            background: var(--surface-1);
            border-radius: var(--radius-card);
            border: 1px solid var(--border-subtle);
            overflow: hidden;
            box-shadow: var(--shadow-card);
        }

        .view-profile-header {
            background: linear-gradient(135deg, var(--primary-military) 0%, var(--secondary-military) 60%, #3a4a6b 100%);
            padding: 2rem 2rem 3.5rem;
            position: relative;
        }

        .view-profile-header::after {
            content: '';
            position: absolute;
            inset: 0;
            background-image: radial-gradient(circle at 70% 50%, rgba(212,175,55,0.08) 0%, transparent 60%),
                              radial-gradient(circle, rgba(255,255,255,0.06) 1px, transparent 1px);
            background-size: 100% 100%, 18px 18px;
        }

        .view-profile-body { padding: 0 2rem 2rem; }

        .view-profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 5px solid var(--surface-1);
            overflow: hidden;
            box-shadow: 0 8px 24px rgba(0,0,0,0.2);
            margin: -60px auto 0;
            position: relative;
            z-index: 5;
            background: linear-gradient(135deg, var(--primary-military), var(--secondary-military));
        }

        .detail-section-title {
            font-family: var(--font-sans);
            font-size: 0.8125rem;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.1em;
            margin-bottom: 0.875rem;
            padding-bottom: 0.5rem;
            border-bottom: 1.5px solid var(--border-subtle);
        }

        .detail-row {
            display: flex;
            align-items: flex-start;
            gap: 0.875rem;
            padding: 0.625rem 0;
            border-bottom: 1px solid rgba(226,232,240,0.5);
        }

        .detail-row:last-child { border-bottom: none; }

        .detail-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 0.8125rem;
        }

        .detail-info { flex: 1; min-width: 0; }

        .detail-label {
            font-size: 0.7rem;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin-bottom: 2px;
        }

        .detail-value {
            font-size: 0.9rem;
            font-weight: 500;
            color: var(--text-primary);
        }

        /* ===== GLASS CARD (for search area) ===== */
        .glass-card {
            background: var(--surface-1);
            border: 1px solid var(--border-subtle);
            border-radius: var(--radius-card);
            box-shadow: var(--shadow-card);
        }

        /* ===== ALERT MESSAGES ===== */
        .alert {
            border-radius: 10px;
            padding: 0.875rem 1rem;
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
            animation: alertIn 0.3s ease both;
        }

        @keyframes alertIn {
            from { opacity: 0; transform: translateY(-8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .alert-success {
            background: linear-gradient(135deg, #f0fdf4, #dcfce7);
            border: 1px solid #bbf7d0;
        }

        .alert-error {
            background: linear-gradient(135deg, #fff5f5, #fed7d7);
            border: 1px solid #feb2b2;
        }

        .alert-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        /* ===== TOAST ===== */
        .toast {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
            max-width: 380px;
            padding: 14px 16px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
            transform: translateX(120%);
            opacity: 0;
            transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
            box-shadow: 0 8px 24px rgba(0,0,0,0.15);
        }

        .toast.show { transform: translateX(0); opacity: 1; }

        .toast-success {
            background: linear-gradient(135deg, rgba(72,187,120,0.97) 0%, rgba(56,161,105,0.97) 100%);
            color: white;
            border-left: 4px solid #38a169;
        }

        .toast-error {
            background: linear-gradient(135deg, rgba(245,101,101,0.97) 0%, rgba(229,62,62,0.97) 100%);
            color: white;
            border-left: 4px solid #e53e3e;
        }

        .toast-info {
            background: linear-gradient(135deg, rgba(66,153,225,0.97) 0%, rgba(49,130,206,0.97) 100%);
            color: white;
            border-left: 4px solid #3182ce;
        }

        .toast-warning {
            background: linear-gradient(135deg, rgba(236,201,75,0.97) 0%, rgba(214,158,46,0.97) 100%);
            color: white;
            border-left: 4px solid #d69e2e;
        }

        /* ===== MODALS ===== */
        .modal-overlay {
            background: rgba(0,0,0,0.55);
            backdrop-filter: blur(3px);
        }

        .modal-content {
            animation: modalIn 0.28s cubic-bezier(0.34, 1.3, 0.64, 1);
        }

        @keyframes modalIn {
            from { opacity: 0; transform: translateY(-16px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .modal-panel {
            background: var(--surface-1);
            border-radius: 14px;
            box-shadow: var(--shadow-modal);
            overflow: hidden;
            border: 1px solid var(--border-subtle);
        }

        .modal-header {
            padding: 1.25rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .modal-header-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: rgba(255,255,255,0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .modal-header-text h3 {
            font-family: var(--font-sans);
            font-size: 1.25rem;
            font-weight: 700;
            color: white;
            letter-spacing: 0.02em;
        }

        .modal-header-text p {
            font-size: 0.8rem;
            opacity: 0.8;
            margin-top: 2px;
            color: white;
        }

        .modal-body { padding: 1.5rem; }

        .modal-close-btn {
            background: transparent;
            border: none;
            color: rgba(255,255,255,0.7);
            cursor: pointer;
            padding: 4px;
            border-radius: 6px;
            transition: all 0.15s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-close-btn:hover {
            color: white;
            background: rgba(255,255,255,0.15);
        }

        .modal-cancel-btn {
            background: var(--surface-1);
            border: 1.5px solid var(--border-subtle);
            color: var(--text-secondary);
            cursor: pointer;
            padding: 0.75rem 1.5rem;
            border-radius: 9px;
            font-family: var(--font-sans);
            font-size: 0.9rem;
            font-weight: 600;
            transition: all 0.18s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            flex: 1;
        }

        .modal-cancel-btn:hover {
            background: var(--surface-2);
            border-color: #cbd5e0;
            color: var(--text-primary);
        }

        .impact-notice {
            border-radius: 10px;
            padding: 1rem 1.125rem;
        }

        /* ===== BULK SELECTOR ===== */
        .bulk-selector {
            background: var(--surface-1);
            border: 1.5px solid var(--border-subtle);
            border-radius: 10px;
            padding: 0.75rem 1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .bulk-actions-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        /* ===== UPLOAD PROGRESS ===== */
        .upload-progress {
            display: none;
            position: fixed;
            top: 50%; left: 50%;
            transform: translate(-50%, -50%);
            background: var(--surface-1);
            padding: 24px 28px;
            border-radius: 14px;
            box-shadow: var(--shadow-modal);
            z-index: 10000;
            text-align: center;
            border: 1px solid var(--border-subtle);
            min-width: 280px;
        }

        .upload-progress.show { display: block; }

        .progress-bar {
            width: 100%;
            height: 6px;
            background: var(--border-subtle);
            border-radius: 99px;
            overflow: hidden;
            margin: 12px 0 8px;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--primary-military), var(--accent-blue));
            width: 0%;
            transition: width 0.3s ease;
            border-radius: 99px;
        }

        /* ===== EMPTY STATE ===== */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
        }

        .empty-state-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: var(--surface-2);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.25rem;
            font-size: 2rem;
            color: var(--text-muted);
        }

        /* ===== FILE INPUT ===== */
        input[type="file"]::file-selector-button {
            background: var(--button-primary);
            color: #fff;
            border: none;
            padding: 0.4rem 0.875rem;
            border-radius: 6px;
            font-family: var(--font-sans);
            font-size: 0.8125rem;
            font-weight: 600;
            cursor: pointer;
            margin-right: 0.75rem;
            transition: background 0.18s;
        }

        input[type="file"]::file-selector-button:hover {
            background: var(--button-primary-hover);
        }

        /* ===== OFFICERS GRID ===== */
        #officersGrid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
            gap: 1.25rem;
        }

        /* ===== CROP MODAL ===== */
        .crop-modal-inner {
            background: var(--surface-1);
            border-radius: 14px;
            box-shadow: var(--shadow-modal);
            overflow: hidden;
        }

        /* ===== FORM DIVIDER ===== */
        .form-divider {
            border: none;
            border-top: 1px solid var(--border-subtle);
            margin: 1.25rem 0;
        }

        /* ===== LARGER PAGE SCALE ===== */
        .page-header {
            padding: 0 2.5rem;
        }

        .page-header-inner {
            height: 88px;
            gap: 2rem;
        }

        .page-title-block {
            gap: 1rem;
        }

        .page-icon {
            width: 52px;
            height: 52px;
            border-radius: 14px;
        }

        .page-icon i {
            font-size: 1.3rem !important;
        }

        .page-title {
            font-size: 1.95rem;
        }

        .page-subtitle {
            font-size: 0.95rem;
            margin-top: 0.2rem;
        }

        .tab-nav {
            padding: 0 2.5rem;
        }

        .tab-btn {
            font-size: 1rem;
            padding: 0.95rem 1.7rem;
            gap: 0.625rem;
        }

        .tab-count {
            font-size: 0.8rem;
            padding: 2px 8px;
        }

        .stat-badge {
            gap: 0.875rem;
            padding: 0.75rem 1.25rem 0.75rem 0.875rem;
            border-radius: 14px;
        }

        .stat-badge-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
        }

        .stat-badge-icon i {
            font-size: 1rem !important;
        }

        .stat-badge-val {
            font-size: 1.85rem;
        }

        .stat-badge-label {
            font-size: 0.8rem;
        }

        .btn {
            font-size: 1rem;
            padding: 0.85rem 1.5rem;
            border-radius: 10px;
            gap: 0.625rem;
        }

        .btn-sm {
            padding: 0.75rem 1.05rem;
            font-size: 0.95rem;
        }

        .btn-lg {
            padding: 1rem 1.9rem;
            font-size: 1.08rem;
        }

        .action-btn {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            font-size: 0.95rem;
        }

        .search-bar {
            padding: 1.15rem 1.35rem;
            gap: 0.9rem;
            border-radius: 14px;
            margin-bottom: 1.35rem;
        }

        .search-bar > i {
            font-size: 1rem !important;
        }

        .search-input {
            font-size: 1rem;
        }

        .bulk-selector {
            padding: 1rem 1.2rem !important;
            gap: 1.1rem;
            border-radius: 14px;
        }

        .bulk-selector label span {
            font-size: 0.95rem !important;
        }

        #selectedCountText {
            font-size: 0.9rem !important;
        }

        #selectAll,
        .item-checkbox {
            transform: scale(1.12);
            transform-origin: center;
        }

        #officersGrid {
            grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
            gap: 1.5rem;
        }

        .officer-card {
            border-radius: 18px;
        }

        .card-header-bg {
            height: 96px;
        }

        .profile-image-container {
            width: 104px;
            height: 104px;
            margin: -52px auto 14px;
            border-width: 5px;
        }

        .officer-card .profile-image-container {
            width: 138px;
            height: 138px;
            margin-top: -69px;
        }

        .form-section-inner .profile-image-container {
            width: 118px !important;
            height: 118px !important;
        }

        .profile-image-container.default-bg::after {
            font-size: 44px;
        }

        .profile-image-container.view-profile {
            width: 210px;
            height: 210px;
        }

        .card-content {
            padding: 0 1.5rem 1.35rem;
        }

        .officer-name {
            font-size: 1.2rem;
            margin-bottom: 0.35rem;
        }

        .officer-position {
            font-size: 0.85rem;
            margin-bottom: 1rem;
        }

        .info-grid {
            gap: 0.55rem;
            margin-top: 0.95rem;
        }

        .info-item {
            gap: 0.8rem;
            padding: 0.65rem 0.85rem;
            border-radius: 10px;
        }

        .info-icon {
            width: 18px;
            font-size: 0.95rem;
        }

        .info-label {
            font-size: 0.72rem;
            margin-bottom: 3px;
        }

        .info-value {
            font-size: 0.94rem;
            line-height: 1.45;
        }

        .card-footer {
            padding: 0.95rem 1.25rem;
        }

        .rank-badge,
        .class-badge {
            font-size: 0.78rem;
            padding: 4px 10px;
        }

        .archive-badge {
            top: 14px;
            right: 12px;
            padding: 5px 10px;
            font-size: 0.76rem;
            border-radius: 7px;
        }

        .form-card,
        .view-profile-card,
        .glass-card,
        .modal-panel,
        .crop-modal-inner {
            border-radius: 18px;
        }

        .form-section-header {
            padding: 1.4rem 1.8rem;
        }

        .form-section-title {
            font-size: 1.45rem;
        }

        .form-section-subtitle {
            font-size: 0.92rem;
        }

        .form-body {
            padding: 2rem;
        }

        .form-section-inner {
            border-radius: 14px;
            padding: 1.5rem 1.5rem 1.65rem;
            margin-bottom: 1.5rem;
        }

        .form-section-inner-title {
            font-size: 1.12rem;
            margin-bottom: 1.15rem;
        }

        .field-label {
            font-size: 0.95rem;
            margin-bottom: 0.5rem;
        }

        .input-field,
        .select-field {
            border-radius: 10px;
            padding: 0.8rem 1rem;
            font-size: 0.98rem;
        }

        .field-with-icon .field-icon {
            left: 13px;
            font-size: 0.95rem;
        }

        .field-with-icon .input-field,
        .field-with-icon .select-field {
            padding-left: 42px;
        }

        .field-with-icon.textarea-icon .field-icon {
            top: 14px;
        }

        .field-with-icon.textarea-icon .input-field {
            padding-left: 42px;
        }

        .validation-hint,
        .error-message,
        .name-preview-box {
            font-size: 0.86rem;
        }

        .name-preview-box {
            margin-top: 0.65rem;
            padding: 0.7rem 0.9rem;
            border-radius: 10px;
        }

        .name-preview-box strong {
            font-size: 1rem;
        }

        .upload-zone {
            border-radius: 14px;
            padding: 1.5rem;
        }

        input[type="file"]::file-selector-button {
            padding: 0.55rem 1rem;
            border-radius: 8px;
            font-size: 0.9rem;
        }

        .view-profile-header {
            padding: 2.4rem 2.4rem 4.2rem;
        }

        .view-profile-body {
            padding: 0 2.4rem 2.4rem;
        }

        .view-profile-avatar {
            width: 148px;
            height: 148px;
            margin-top: -74px;
        }

        .detail-section-title {
            font-size: 0.92rem;
            margin-bottom: 1rem;
            padding-bottom: 0.6rem;
        }

        .detail-row {
            gap: 1rem;
            padding: 0.8rem 0;
        }

        .detail-icon {
            width: 38px;
            height: 38px;
            font-size: 0.95rem;
        }

        .detail-label {
            font-size: 0.78rem;
        }

        .detail-value {
            font-size: 1rem;
        }

        .modal-header {
            padding: 1.5rem 1.75rem;
        }

        .modal-header-icon {
            width: 56px;
            height: 56px;
            border-radius: 14px;
        }

        .modal-header-text h3 {
            font-size: 1.45rem;
        }

        .modal-header-text p {
            font-size: 0.95rem;
        }

        .modal-body {
            padding: 1.85rem;
        }

        .modal-cancel-btn {
            padding: 0.9rem 1.5rem;
            font-size: 1rem;
            border-radius: 11px;
        }

        .impact-notice {
            border-radius: 12px;
            padding: 1.15rem 1.25rem;
        }

        .upload-progress {
            min-width: 340px;
            padding: 30px 32px;
            border-radius: 18px;
        }

        .progress-bar {
            height: 8px;
            margin: 14px 0 10px;
        }

        .toast {
            min-width: 340px;
            max-width: 430px;
            padding: 16px 18px;
            border-radius: 12px;
        }

        .empty-state {
            padding: 4.5rem 2.5rem;
        }

        .empty-state-icon {
            width: 92px;
            height: 92px;
            font-size: 2.2rem;
            margin-bottom: 1.4rem;
        }

        .empty-state h3 {
            font-size: 1.45rem !important;
        }

        .empty-state p {
            font-size: 1rem !important;
            max-width: 380px !important;
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 768px) {
            .main-content { margin-left: 0; }
            .content-area { padding: 1.25rem 1rem 2rem; }
            #officersGrid { grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 1rem; }
        }
    </style>
</head>
<body>
    <?php include 'dashboard_header.php'; ?>

    <div id="toastContainer"></div>

    <!-- Upload Progress Overlay -->
    <div id="uploadProgress" class="upload-progress">
        <i class="fas fa-cloud-upload-alt text-3xl mb-3" style="color: var(--accent-blue);"></i>
        <h3 class="font-semibold" style="color: var(--text-primary); font-family: var(--font-sans); font-size: 1.1rem;">Uploading Image</h3>
        <p class="text-sm mt-1" style="color: var(--text-muted);">Processing your image...</p>
        <div class="progress-bar">
            <div class="progress-fill" id="progressFill"></div>
        </div>
        <p class="text-xs" id="progressText" style="color: var(--text-muted);">Compressing and optimizing</p>
    </div>

    <div class="main-content officers-page">

        <!-- ======= PAGE HEADER ======= -->
        <header class="page-header">
            <div class="page-header-inner">
                <!-- Title -->
                <div class="page-title-block">
                    <div class="page-icon">
                        <i class="fas fa-chess-queen text-white" style="font-size: 1.125rem;"></i>
                    </div>
                    <div>
                        <h1 class="page-title">Officer Directory</h1>
                        <p class="page-subtitle">Manage ROTC officers, ranks &amp; contact details</p>
                    </div>
                </div>

                <!-- Right side: stat + CTA -->
                <div class="flex items-center gap-3">
                    <?php if ($action === 'list'): ?>
                        <?php
                        $stats = $pdo->query("SELECT COUNT(*) as total FROM officers WHERE is_archived = 0")->fetch();
                        ?>
                        <div class="stat-badge">
                            <div class="stat-badge-icon" style="background: rgba(53,122,243,0.1);">
                                <i class="fas fa-users-cog" style="color: var(--accent-blue); font-size: 0.9rem;"></i>
                            </div>
                            <div>
                                <div class="stat-badge-label">Total Officers</div>
                                <div class="stat-badge-val" style="color: var(--accent-blue);"><?php echo $stats['total']; ?></div>
                            </div>
                        </div>
                        <a href="?action=add" class="btn btn-primary">
                            <i class="fas fa-user-plus"></i>
                            Add New Officer
                        </a>

                    <?php elseif ($action === 'archive'): ?>
                        <div class="stat-badge">
                            <div class="stat-badge-icon" style="background: rgba(205,127,50,0.12);">
                                <i class="fas fa-archive" style="color: var(--accent-bronze); font-size: 0.9rem;"></i>
                            </div>
                            <div>
                                <div class="stat-badge-label">Archived</div>
                                <div class="stat-badge-val" style="color: var(--accent-bronze);"><?php echo $archive_stats['total_archived']; ?></div>
                            </div>
                        </div>
                        <a href="officers.php" class="btn btn-ghost">
                            <i class="fas fa-arrow-left"></i>
                            Back to Active
                        </a>

                    <?php elseif ($action === 'view'): ?>
                        <a href="officers.php" class="btn btn-ghost">
                            <i class="fas fa-arrow-left"></i>
                            Back to Directory
                        </a>

                    <?php else: ?>
                        <a href="officers.php" class="btn btn-ghost">
                            <i class="fas fa-arrow-left"></i>
                            Cancel
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <!-- Tab Navigation (list view only) -->
        <?php if ($action === 'list'): ?>
        <nav class="tab-nav">
            <a href="officers.php" class="tab-btn active">
                <i class="fas fa-id-card" style="font-size: 0.8rem;"></i>
                Active Officers
            </a>
            <a href="?action=archive" class="tab-btn">
                <i class="fas fa-archive" style="font-size: 0.8rem;"></i>
                Archive
                <?php if ($archive_stats['total_archived'] > 0): ?>
                    <span class="tab-count"><?php echo $archive_stats['total_archived']; ?></span>
                <?php endif; ?>
            </a>
        </nav>
        <?php endif; ?>

        <!-- ======= CONTENT AREA ======= -->
        <div class="content-area">

            <!-- Alert Messages -->
            <?php if ($message): ?>
            <div class="alert alert-success">
                <div class="alert-icon" style="background: #dcfce7;">
                    <i class="fas fa-check-circle" style="color: #16a34a;"></i>
                </div>
                <div style="flex: 1;">
                    <p style="font-size: 0.95rem; font-weight: 600; color: #15803d;"><?php echo htmlspecialchars($message); ?></p>
                </div>
                <button onclick="this.closest('.alert').remove()" style="background: none; border: none; color: #16a34a; cursor: pointer; padding: 0 4px;">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <?php endif; ?>

            <?php if ($error): ?>
            <div class="alert alert-error">
                <div class="alert-icon" style="background: #fee2e2;">
                    <i class="fas fa-exclamation-circle" style="color: #dc2626;"></i>
                </div>
                <div style="flex: 1;">
                    <p style="font-size: 0.95rem; font-weight: 600; color: #b91c1c;"><?php echo htmlspecialchars($error); ?></p>
                </div>
                <button onclick="this.closest('.alert').remove()" style="background: none; border: none; color: #dc2626; cursor: pointer; padding: 0 4px;">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <?php endif; ?>

            <!-- ============================================================
                 VIEW OFFICER PROFILE
                 ============================================================ -->
            <?php if ($action === 'view' && $view_officer):
                $formatted_view_name = formatOfficerName($view_officer['name'], $view_officer['rank'], $view_officer['class'] ?? '');
            ?>
            <div class="view-profile-card">
                <!-- Header banner -->
                <div class="view-profile-header">
                    <div style="position: relative; z-index: 2;">
                        <span class="rank-badge" style="font-size: 0.75rem; padding: 4px 12px;"><?php echo htmlspecialchars($view_officer['rank']); ?></span>
                        <?php if (!empty($view_officer['class'])): ?>
                        <span class="class-badge" style="margin-left: 6px;"><?php echo htmlspecialchars($view_officer['class']); ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="view-profile-body">
                    <!-- Avatar & Name centered -->
                    <div class="view-profile-avatar <?php echo (!$view_officer['profile_picture'] || !file_exists("../uploads/officers/" . $view_officer['profile_picture'])) ? 'default-bg' : ''; ?>">
                        <?php if ($view_officer['profile_picture'] && file_exists("../uploads/officers/" . $view_officer['profile_picture'])): ?>
                            <img src="../uploads/officers/<?php echo htmlspecialchars($view_officer['profile_picture']); ?>" alt="Profile" class="profile-image">
                        <?php else: ?>
                            <div style="position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;">
                                <span style="font-family: var(--font-sans); font-size: 3rem; font-weight: 800; color: rgba(255,255,255,0.4);">
                                    <?php echo strtoupper(substr($view_officer['name'], 0, 1)); ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div style="text-align: center; margin: 1rem 0 1.75rem;">
                        <h2 style="font-family: var(--font-sans); font-size: 1.625rem; font-weight: 800; color: var(--text-primary); letter-spacing: 0.02em;">
                            <?php echo htmlspecialchars($formatted_view_name); ?>
                        </h2>
                        <p style="font-size: 0.9rem; color: var(--text-secondary); margin-top: 4px;">
                            <?php echo htmlspecialchars($view_officer['position']); ?>
                        </p>
                        <div style="display: flex; align-items: center; justify-content: center; gap: 0.5rem; margin-top: 0.75rem;">
                            <a href="?action=edit&id=<?php echo $view_officer['id']; ?>" class="action-btn edit" title="Edit Officer">
                                <i class="fas fa-edit"></i>
                            </a>
                            <button type="button" onclick="confirmArchive(event, <?php echo (int)$view_officer['id']; ?>, <?php echo json_encode($formatted_view_name); ?>)"
                                    class="action-btn archive" title="Archive Officer">
                                <i class="fas fa-archive"></i>
                            </button>
                        </div>
                    </div>

                    <!-- 2-col detail grid -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem;">
                        <!-- Contact Information -->
                        <div>
                            <div class="detail-section-title"><i class="fas fa-address-book mr-2" style="color: var(--accent-blue);"></i>Contact Information</div>
                            <div>
                                <div class="detail-row">
                                    <div class="detail-icon" style="background: rgba(53,122,243,0.1);">
                                        <i class="fas fa-phone" style="color: var(--accent-blue);"></i>
                                    </div>
                                    <div class="detail-info">
                                        <div class="detail-label">Contact Number</div>
                                        <div class="detail-value"><?php echo htmlspecialchars($view_officer['contact_number']); ?></div>
                                    </div>
                                </div>

                                <div class="detail-row">
                                    <div class="detail-icon" style="background: rgba(67,97,238,0.1);">
                                        <i class="fab fa-facebook" style="color: #4361ee;"></i>
                                    </div>
                                    <div class="detail-info">
                                        <div class="detail-label">Facebook Name</div>
                                        <div class="detail-value"><?php echo htmlspecialchars($view_officer['facebook_name']); ?></div>
                                    </div>
                                </div>

                                <?php if ($view_officer['facebook_link']): ?>
                                <div class="detail-row">
                                    <div class="detail-icon" style="background: rgba(126,34,206,0.1);">
                                        <i class="fas fa-link" style="color: #7e22ce;"></i>
                                    </div>
                                    <div class="detail-info">
                                        <div class="detail-label">Facebook Link</div>
                                        <div class="detail-value">
                                            <a href="<?php echo htmlspecialchars($view_officer['facebook_link']); ?>" target="_blank" style="color: var(--accent-blue); text-decoration: none; font-weight: 600;">
                                                View Profile <i class="fas fa-external-link-alt" style="font-size: 0.7rem;"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <?php if ($view_officer['email']): ?>
                                <div class="detail-row">
                                    <div class="detail-icon" style="background: rgba(229,62,62,0.1);">
                                        <i class="fas fa-envelope" style="color: var(--accent-red);"></i>
                                    </div>
                                    <div class="detail-info">
                                        <div class="detail-label">Email</div>
                                        <div class="detail-value"><?php echo htmlspecialchars($view_officer['email']); ?></div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Military Information -->
                        <div>
                            <div class="detail-section-title"><i class="fas fa-shield-alt mr-2" style="color: var(--accent-gold);"></i>Military Information</div>
                            <div>
                                <?php if ($view_officer['date_commissioned']): ?>
                                <div class="detail-row">
                                    <div class="detail-icon" style="background: rgba(212,175,55,0.12);">
                                        <i class="fas fa-calendar-check" style="color: var(--accent-gold);"></i>
                                    </div>
                                    <div class="detail-info">
                                        <div class="detail-label">Date Commissioned</div>
                                        <div class="detail-value"><?php echo date('F j, Y', strtotime($view_officer['date_commissioned'])); ?></div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>

                            <?php if ($view_officer['specialization']): ?>
                            <div style="margin-top: 1.5rem;">
                                <div class="detail-section-title"><i class="fas fa-star mr-2" style="color: var(--accent-bronze);"></i>Specialization</div>
                                <p style="font-size: 1rem; color: var(--text-secondary); line-height: 1.6;"><?php echo nl2br(htmlspecialchars($view_officer['specialization'])); ?></p>
                            </div>
                            <?php endif; ?>

                            <?php if ($view_officer['bio']): ?>
                            <div style="margin-top: 1.5rem;">
                                <div class="detail-section-title"><i class="fas fa-align-left mr-2" style="color: var(--text-muted);"></i>Biography</div>
                                <p style="font-size: 1rem; color: var(--text-secondary); line-height: 1.6;"><?php echo nl2br(htmlspecialchars($view_officer['bio'])); ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============================================================
                 ADD / EDIT FORM
                 ============================================================ -->
            <?php elseif ($action === 'add' || $action === 'edit'): ?>
            <div class="form-card">
                <!-- Form header -->
                <div class="form-section-header">
                    <div class="form-section-title">
                        <i class="fas fa-<?php echo $action === 'add' ? 'user-plus' : 'user-edit'; ?> mr-2"></i>
                        <?php echo $action === 'add' ? 'Add New Officer' : 'Edit Officer Information'; ?>
                    </div>
                    <p class="form-section-subtitle">
                        <?php echo $action === 'add' ? 'Fill in all required fields to add an officer to the directory.' : 'Update the officer\'s information below.'; ?>
                    </p>
                </div>

                <div class="form-body">
                    <form method="POST" action="" enctype="multipart/form-data" id="officerForm">
                        <?php if ($action === 'edit'): ?>
                            <input type="hidden" name="id" value="<?php echo $officer['id']; ?>">
                            <input type="hidden" name="edit_officer" value="1">
                        <?php else: ?>
                            <input type="hidden" name="add_officer" value="1">
                        <?php endif; ?>

                        <!-- ---- Profile Picture ---- -->
                        <div class="form-section-inner">
                            <div class="form-section-inner-title">
                                <i class="fas fa-camera" style="color: var(--accent-blue);"></i>
                                Profile Picture
                            </div>
                            <div style="display: flex; align-items: center; gap: 1.75rem; flex-wrap: wrap;">
                                <div class="profile-image-container <?php echo ($action === 'edit' && $officer['profile_picture'] && file_exists("../uploads/officers/" . $officer['profile_picture'])) ? '' : 'default-bg'; ?>"
                                     style="width: 90px; height: 90px; margin: 0; flex-shrink: 0;">
                                    <?php if ($action === 'edit' && $officer['profile_picture'] && file_exists("../uploads/officers/" . $officer['profile_picture'])): ?>
                                        <img src="../uploads/officers/<?php echo htmlspecialchars($officer['profile_picture']); ?>"
                                             alt="Profile" class="profile-image" id="profilePreview">
                                    <?php else: ?>
                                        <div style="position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;" id="profilePreviewContainer">
                                            <i class="fas fa-user" style="font-size: 2rem; color: rgba(255,255,255,0.35);"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div style="flex: 1; min-width: 220px;">
                                    <label class="field-label">Upload Photo</label>
                                    <input type="file" name="profile_picture" id="profilePicture"
                                           accept="image/jpeg,image/png,image/gif,image/webp"
                                           class="block w-full text-sm text-gray-500">
                                    <div style="margin-top: 0.5rem; display: flex; flex-direction: column; gap: 2px;">
                                        <span style="font-size: 0.75rem; color: var(--text-muted);">Max 20MB · JPG, PNG, GIF, WEBP</span>
                                        <span style="font-size: 0.75rem; color: var(--accent-green);"><i class="fas fa-check-circle mr-1"></i>Auto compression &amp; optimization applied</span>
                                        <span style="font-size: 0.75rem; color: var(--accent-blue);"><i class="fas fa-magic mr-1"></i>Background removal simulation</span>
                                    </div>
                                    <div id="fileSizeWarning" class="hidden" style="font-size: 0.75rem; color: #d97706; margin-top: 4px;">
                                        <i class="fas fa-exclamation-triangle mr-1"></i>Large file detected – will be compressed.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- ---- Officer Details Grid ---- -->
                        <div class="form-section-inner">
                            <div class="form-section-inner-title">
                                <i class="fas fa-id-badge" style="color: var(--accent-blue);"></i>
                                Officer Details
                            </div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">

                                <!-- Full Name -->
                                <div style="grid-column: 1 / -1;">
                                    <label class="field-label" for="name">Full Name <span style="color: var(--accent-red);">*</span></label>
                                    <div class="field-with-icon">
                                        <span class="field-icon"><i class="fas fa-user"></i></span>
                                        <input type="text" name="name" id="name" required
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['name']) : ''; ?>"
                                               class="input-field" placeholder="e.g., Juan S Dela Cruz"
                                               onkeyup="validateName(this)" onblur="validateName(this)">
                                    </div>
                                    <div id="nameError" class="error-message">Name should contain only letters and spaces.</div>
                                    <p class="validation-hint">Type the full name; a preview will show how it appears with rank and class abbreviation.</p>
                                    <div class="name-preview-box">
                                        Formatted preview: <strong id="namePreview">
                                            <?php echo $action === 'edit' ? htmlspecialchars(formatOfficerName($officer['name'], $officer['rank'], $officer['class'] ?? '')) : '—'; ?>
                                        </strong>
                                    </div>
                                </div>

                                <!-- Rank -->
                                <div>
                                    <label class="field-label" for="rank">Rank</label>
                                    <div class="field-with-icon">
                                        <span class="field-icon"><i class="fas fa-chess-queen"></i></span>
                                        <select name="rank" id="rank" class="select-field">
                                            <option value="">No Rank</option>
                                            <?php foreach ($rank_options as $ro): ?>
                                                <option value="<?php echo htmlspecialchars((string)$ro); ?>"
                                                    <?php echo ($action === 'edit' && $officer['rank'] == $ro) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars((string)$ro); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <!-- Class -->
                                <div>
                                    <label class="field-label" for="class">Class</label>
                                    <div class="field-with-icon">
                                        <span class="field-icon"><i class="fas fa-layer-group"></i></span>
                                        <select name="class" id="class" class="select-field">
                                            <option value="">No Class</option>
                                            <?php foreach ($class_options as $co): ?>
                                                <option value="<?php echo htmlspecialchars((string)$co); ?>"
                                                    <?php echo ($action === 'edit' && ($officer['class'] ?? '') === $co) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars((string)$co); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <!-- Position -->
                                <div style="grid-column: 1 / -1;">
                                    <label class="field-label">Position <span style="color: var(--accent-red);">*</span></label>
                                    <div class="field-with-icon">
                                        <span class="field-icon"><i class="fas fa-briefcase"></i></span>
                                        <select name="position" required class="select-field">
                                            <option value="">Select Position</option>
                                            <?php foreach ($position_options as $po): ?>
                                                <option value="<?php echo htmlspecialchars((string)$po); ?>"
                                                    <?php echo ($action === 'edit' && $officer['position'] == $po) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars((string)$po); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <!-- Contact Number -->
                                <div>
                                    <label class="field-label" for="contact_number">Contact Number <span style="color: var(--accent-red);">*</span></label>
                                    <div class="field-with-icon">
                                        <span class="field-icon"><i class="fas fa-phone"></i></span>
                                        <input type="tel" name="contact_number" id="contact_number" required
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['contact_number']) : ''; ?>"
                                               class="input-field" placeholder="e.g., 09123456789" maxlength="11"
                                               onkeyup="validateContactNumber(this)" onblur="validateContactNumber(this)">
                                    </div>
                                    <div id="contactError" class="error-message">Contact number must be exactly 11 digits.</div>
                                </div>

                                <!-- Facebook Name -->
                                <div>
                                    <label class="field-label">Facebook Name <span style="color: var(--accent-red);">*</span></label>
                                    <div class="field-with-icon">
                                        <span class="field-icon"><i class="fab fa-facebook"></i></span>
                                        <input type="text" name="facebook_name" required
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['facebook_name']) : ''; ?>"
                                               class="input-field" placeholder="e.g., Juan Dela Cruz">
                                    </div>
                                </div>

                                <!-- Facebook Link -->
                                <div>
                                    <label class="field-label">Facebook Profile Link</label>
                                    <div class="field-with-icon">
                                        <span class="field-icon"><i class="fas fa-link"></i></span>
                                        <input type="url" name="facebook_link"
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['facebook_link']) : ''; ?>"
                                               class="input-field" placeholder="https://facebook.com/username">
                                    </div>
                                </div>

                                <!-- Email -->
                                <div>
                                    <label class="field-label">Email Address</label>
                                    <div class="field-with-icon">
                                        <span class="field-icon"><i class="fas fa-envelope"></i></span>
                                        <input type="email" name="email"
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['email']) : ''; ?>"
                                               class="input-field" placeholder="officer@rotc.edu">
                                    </div>
                                </div>

                                <!-- Date Commissioned -->
                                <div>
                                    <label class="field-label">Date Commissioned</label>
                                    <div class="field-with-icon">
                                        <span class="field-icon"><i class="fas fa-calendar-alt"></i></span>
                                        <input type="date" name="date_commissioned"
                                               value="<?php echo $action === 'edit' ? htmlspecialchars($officer['date_commissioned']) : ''; ?>"
                                               class="input-field">
                                    </div>
                                </div>

                                <!-- Display Order -->
                                <div>
                                    <label class="field-label">Display Order</label>
                                    <?php if ($action === 'edit'): ?>
                                        <div class="field-with-icon">
                                            <span class="field-icon"><i class="fas fa-sort-numeric-down"></i></span>
                                            <input type="number" name="order_number" min="0"
                                                   value="<?php echo htmlspecialchars($officer['order_number']); ?>"
                                                   class="input-field">
                                        </div>
                                        <p style="font-size: 0.82rem; color: var(--text-muted); margin-top: 4px;">Lower numbers appear first.</p>
                                    <?php else: ?>
                                        <div class="field-with-icon">
                                            <span class="field-icon"><i class="fas fa-sort-numeric-down"></i></span>
                                            <input type="text" value="Automatically placed last" class="input-field" readonly>
                                        </div>
                                        <p style="font-size: 0.82rem; color: var(--text-muted); margin-top: 4px;">New officers are added to the end of the active list. You can reorder them later.</p>
                                    <?php endif; ?>
                                </div>

                            </div>
                        </div>

                        <!-- ---- Additional Information ---- -->
                        <div class="form-section-inner">
                            <div class="form-section-inner-title">
                                <i class="fas fa-info-circle" style="color: var(--accent-green);"></i>
                                Additional Information
                            </div>
                            <div style="display: grid; gap: 1rem;">
                                <!-- Specialization -->
                                <div>
                                    <label class="field-label">Specialization / Areas of Expertise</label>
                                    <div class="field-with-icon textarea-icon">
                                        <span class="field-icon"><i class="fas fa-star"></i></span>
                                        <textarea name="specialization" rows="3" class="input-field"
                                                  placeholder="e.g., Tactical Operations, Leadership Training, Physical Fitness..."><?php echo $action === 'edit' ? htmlspecialchars($officer['specialization']) : ''; ?></textarea>
                                    </div>
                                </div>

                                <!-- Biography -->
                                <div>
                                    <label class="field-label">Biography / Background</label>
                                    <div class="field-with-icon textarea-icon">
                                        <span class="field-icon"><i class="fas fa-align-left"></i></span>
                                        <textarea name="bio" rows="4" class="input-field"
                                                  placeholder="Brief background, achievements, and qualifications..."><?php echo $action === 'edit' ? htmlspecialchars($officer['bio']) : ''; ?></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Form Actions -->
                        <div style="display: flex; justify-content: flex-end; gap: 0.75rem; padding-top: 0.75rem; border-top: 1px solid var(--border-subtle);">
                            <a href="officers.php" class="btn btn-ghost">
                                <i class="fas fa-times"></i>
                                Cancel
                            </a>
                            <button type="submit" onclick="return validateForm()" class="btn btn-primary btn-lg">
                                <i class="fas fa-<?php echo $action === 'add' ? 'user-plus' : 'save'; ?>"></i>
                                <?php echo $action === 'add' ? 'Add Officer' : 'Save Changes'; ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ============================================================
                 ARCHIVE VIEW
                 ============================================================ -->
            <?php elseif ($action === 'archive'): ?>

            <!-- Bulk controls row -->
            <div class="bulk-actions-row">
                <div class="bulk-selector" style="margin: 0; padding: 0.625rem 0.875rem;">
                    <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                        <input type="checkbox" id="selectAll" onchange="toggleSelectAll()"
                               style="width: 17px; height: 17px; accent-color: var(--accent-blue);">
                        <span style="font-size: 0.875rem; font-weight: 600; color: var(--text-secondary);">Select All</span>
                    </label>
                    <span style="font-size: 0.8125rem; color: var(--text-muted); padding-left: 0.75rem;" id="selectedCountText">0 items selected</span>
                </div>
                <div style="display: flex; gap: 0.625rem;">
                    <button id="bulkRestoreButton" type="button" onclick="bulkRestore()" disabled
                            class="btn btn-success archive-restore-btn">
                        <i class="fas fa-undo-alt"></i>
                        Restore Selected
                    </button>
                    <button id="bulkDeleteButton" type="button" onclick="showBulkDeleteModal()" disabled
                            class="btn btn-danger archive-delete-btn">
                        <i class="fas fa-trash-alt"></i>
                        Delete Selected
                    </button>
                </div>
            </div>

            <!-- Search -->
            <div class="search-bar">
                <i class="fas fa-search" style="color: var(--text-muted); font-size: 0.9rem;"></i>
                <input type="text" id="searchInput" class="search-input" placeholder="Search archived officers by name, rank, position, or reason…">
                <button onclick="resetFilters()" class="btn btn-ghost btn-sm" title="Reset filters">
                    <i class="fas fa-redo"></i>
                </button>
            </div>

            <!-- Archived Cards Grid -->
            <div id="officersGrid">
                <?php
                $stmt = $pdo->query("
                    SELECT o.*, a.username as archived_by_name
                    FROM officers o
                    LEFT JOIN admins a ON o.archived_by = a.id
                    WHERE o.is_archived = 1
                    ORDER BY o.archived_at DESC
                ");
                $archived_officers = $stmt->fetchAll();

                if (empty($archived_officers)): ?>
                    <div class="empty-state" style="grid-column: 1 / -1;">
                        <div class="empty-state-icon"><i class="fas fa-archive"></i></div>
                        <h3 style="font-family: var(--font-sans); font-size: 1.25rem; font-weight: 700; color: var(--text-secondary); margin-bottom: 0.5rem;">No Archived Officers</h3>
                        <p style="font-size: 0.875rem; color: var(--text-muted); max-width: 340px; margin: 0 auto;">The archive is empty. Archived officers will appear here for restore or permanent deletion.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($archived_officers as $officer):
                        $formatted_name = formatOfficerName($officer['name'], $officer['rank'], $officer['class'] ?? '');
                        $card_name = htmlspecialchars(strtolower($formatted_name), ENT_QUOTES, 'UTF-8');
                        $card_rank = htmlspecialchars(strtolower((string)($officer['rank'] ?? '')), ENT_QUOTES, 'UTF-8');
                        $card_position = htmlspecialchars(strtolower((string)($officer['position'] ?? '')), ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="officer-card"
                         data-id="<?php echo $officer['id']; ?>"
                         data-name="<?php echo $card_name; ?>"
                         data-rank="<?php echo $card_rank; ?>"
                         data-position="<?php echo $card_position; ?>">

                        <!-- Archive badge -->
                        <div class="archive-badge">
                            <i class="fas fa-archive"></i> Archived
                        </div>

                        <!-- Checkbox -->
                        <div style="position: absolute; top: 14px; left: 10px; z-index: 20;">
                            <input type="checkbox" class="item-checkbox" value="<?php echo $officer['id']; ?>"
                                   onchange="updateSelection()"
                                   style="width: 16px; height: 16px; accent-color: var(--accent-blue);">
                        </div>

                        <div class="card-header-bg"></div>

                        <div class="profile-image-container <?php echo (!$officer['profile_picture'] || !file_exists("../uploads/officers/" . $officer['profile_picture'])) ? 'default-bg' : ''; ?>">
                            <?php if ($officer['profile_picture'] && file_exists("../uploads/officers/" . $officer['profile_picture'])): ?>
                                <img src="../uploads/officers/<?php echo htmlspecialchars($officer['profile_picture']); ?>"
                                     alt="Profile" class="profile-image">
                            <?php endif; ?>
                        </div>

                        <div class="card-content">
                            <h3 class="officer-name"><?php echo htmlspecialchars($formatted_name); ?></h3>
                            <p class="officer-position"><?php echo htmlspecialchars($officer['position']); ?></p>

                            <div class="info-grid">
                                <div class="info-item" style="border-left-color: var(--accent-bronze); background: rgba(205,127,50,0.06);">
                                    <i class="fas fa-calendar-alt info-icon" style="color: var(--accent-bronze);"></i>
                                    <div class="info-content">
                                        <div class="info-label">Archived On</div>
                                        <div class="info-value"><?php echo date('M d, Y', strtotime($officer['archived_at'])); ?></div>
                                    </div>
                                </div>

                                <?php if ($officer['archive_reason']): ?>
                                <div class="info-item" style="border-left-color: #94a3b8; background: rgba(148,163,184,0.06);">
                                    <i class="fas fa-comment info-icon" style="color: #94a3b8;"></i>
                                    <div class="info-content">
                                        <div class="info-label">Reason</div>
                                        <div class="info-value"><?php echo htmlspecialchars($officer['archive_reason']); ?></div>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <div class="info-item" style="border-left-color: var(--accent-blue); background: rgba(53,122,243,0.05);">
                                    <i class="fas fa-user-shield info-icon" style="color: var(--accent-blue);"></i>
                                    <div class="info-content">
                                        <div class="info-label">Archived By</div>
                                        <div class="info-value"><?php echo htmlspecialchars($officer['archived_by_name'] ?? 'Unknown'); ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card-footer">
                            <span class="rank-badge"><?php echo htmlspecialchars(getRankAbbreviation($officer['rank'])); ?></span>
                            <div style="display: flex; gap: 0.375rem;">
                                <button type="button"
                                        onclick="confirmRestore(<?php echo $officer['id']; ?>, '<?php echo addslashes($formatted_name); ?>')"
                                        class="action-btn restore" title="Restore Officer">
                                    <i class="fas fa-undo-alt"></i>
                                </button>
                                <button type="button"
                                        onclick="confirmDelete(<?php echo $officer['id']; ?>, '<?php echo addslashes($formatted_name); ?>')"
                                        class="action-btn delete" title="Permanently Delete">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- ============================================================
                 ACTIVE OFFICERS LIST (default view)
                 ============================================================ -->
            <?php else: ?>

            <!-- Bulk controls row -->
            <div class="bulk-actions-row">
                <div class="bulk-selector" style="margin: 0; padding: 0.625rem 0.875rem;">
                    <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                        <input type="checkbox" id="selectAll" onchange="toggleSelectAll()"
                               style="width: 17px; height: 17px; accent-color: var(--accent-blue);">
                        <span style="font-size: 0.875rem; font-weight: 600; color: var(--text-secondary);">Select All</span>
                    </label>
                    <span style="font-size: 0.8125rem; color: var(--text-muted); padding-left: 0.75rem;" id="selectedCountText">0 items selected</span>
                </div>
                <button id="activeBulkArchiveButton" type="button" onclick="showBulkArchiveModal()" disabled
                        class="btn btn-danger bulk-archive-btn">
                    <i class="fas fa-archive"></i>
                    Archive Selected
                </button>
            </div>

            <!-- Search -->
            <div class="search-bar">
                <i class="fas fa-search" style="color: var(--text-muted); font-size: 0.9rem;"></i>
                <input type="text" id="searchInput" class="search-input" placeholder="Search officers by name, rank, position, or class…">
                <button onclick="resetFilters()" class="btn btn-ghost btn-sm" title="Reset">
                    <i class="fas fa-redo"></i>
                </button>
            </div>

            <!-- Officers Grid -->
            <div id="officersGrid">
                <?php
                $stmt = $pdo->query("SELECT * FROM officers WHERE is_archived = 0 ORDER BY order_number ASC, name ASC");
                $officers = $stmt->fetchAll();

                if (empty($officers)): ?>
                    <div class="empty-state" style="grid-column: 1 / -1;">
                        <div class="empty-state-icon"><i class="fas fa-users"></i></div>
                        <h3 style="font-family: var(--font-sans); font-size: 1.25rem; font-weight: 700; color: var(--text-secondary); margin-bottom: 0.5rem;">No Officers Found</h3>
                        <p style="font-size: 0.875rem; color: var(--text-muted); max-width: 340px; margin: 0 auto 1.25rem;">Start building the directory by adding your first officer.</p>
                        <a href="?action=add" class="btn btn-primary">
                            <i class="fas fa-user-plus"></i>
                            Add First Officer
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($officers as $officer):
                        $formatted_name = formatOfficerName($officer['name'], $officer['rank'], $officer['class'] ?? '');
                        $card_name = htmlspecialchars(strtolower($formatted_name), ENT_QUOTES, 'UTF-8');
                        $card_rank = htmlspecialchars(strtolower((string)($officer['rank'] ?? '')), ENT_QUOTES, 'UTF-8');
                        $card_position = htmlspecialchars(strtolower((string)($officer['position'] ?? '')), ENT_QUOTES, 'UTF-8');
                        $card_class = htmlspecialchars(strtolower((string)($officer['class'] ?? '')), ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="officer-card"
                         data-id="<?php echo $officer['id']; ?>"
                         data-name="<?php echo $card_name; ?>"
                         data-rank="<?php echo $card_rank; ?>"
                         data-position="<?php echo $card_position; ?>"
                         data-class="<?php echo $card_class; ?>"
                         data-edit-url="?action=edit&id=<?php echo $officer['id']; ?>"
                         role="link"
                         tabindex="0"
                         aria-label="Edit <?php echo htmlspecialchars($formatted_name); ?>">

                        <!-- Checkbox -->
                        <div style="position: absolute; top: 14px; left: 10px; z-index: 20;">
                            <input type="checkbox" class="item-checkbox" value="<?php echo $officer['id']; ?>"
                                   onchange="updateSelection()"
                                   style="width: 16px; height: 16px; accent-color: var(--accent-blue);">
                        </div>

                        <div class="card-header-bg"></div>

                        <div class="profile-image-container <?php echo (!$officer['profile_picture'] || !file_exists("../uploads/officers/" . $officer['profile_picture'])) ? 'default-bg' : ''; ?>">
                            <?php if ($officer['profile_picture'] && file_exists("../uploads/officers/" . $officer['profile_picture'])): ?>
                                <img src="../uploads/officers/<?php echo htmlspecialchars($officer['profile_picture']); ?>"
                                     alt="Profile" class="profile-image">
                            <?php endif; ?>
                        </div>

                        <div class="card-content">
                            <h3 class="officer-name"><?php echo htmlspecialchars($formatted_name); ?></h3>
                            <p class="officer-position"><?php echo htmlspecialchars($officer['position']); ?></p>

                            <div class="info-grid">
                                <div class="info-item">
                                    <i class="fas fa-phone-alt info-icon"></i>
                                    <div class="info-content">
                                        <div class="info-label">Contact</div>
                                        <div class="info-value"><?php echo htmlspecialchars($officer['contact_number']); ?></div>
                                    </div>
                                </div>

                                <div class="info-item">
                                    <i class="fab fa-facebook info-icon" style="color: #4361ee;"></i>
                                    <div class="info-content">
                                        <div class="info-label">Facebook</div>
                                        <div class="info-value"><?php echo htmlspecialchars($officer['facebook_name']); ?></div>
                                    </div>
                                </div>

                                <?php if (!empty($officer['facebook_link'])): ?>
                                <div class="info-item" style="border-left-color: #7e22ce;">
                                    <i class="fas fa-link info-icon" style="color: #7e22ce;"></i>
                                    <div class="info-content">
                                        <div class="info-label">Profile Link</div>
                                        <div class="info-value" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <a href="<?php echo htmlspecialchars($officer['facebook_link']); ?>"
                                               target="_blank" style="color: var(--accent-blue); text-decoration: none;">View Profile</a>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <?php if (!empty($officer['email'])): ?>
                                <div class="info-item" style="border-left-color: var(--accent-red);">
                                    <i class="fas fa-envelope info-icon" style="color: var(--accent-red);"></i>
                                    <div class="info-content">
                                        <div class="info-label">Email</div>
                                        <div class="info-value" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <?php echo htmlspecialchars($officer['email']); ?>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div><!-- /content-area -->
    </div><!-- /main-content -->

    <!-- ============================================================
         MODALS
         ============================================================ -->

    <!-- Crop/Edit Photo Modal -->
    <div id="cropModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-10 mx-auto p-5 w-full max-w-4xl modal-content">
            <div class="crop-modal-inner">
                <div style="display: flex; align-items: center; justify-content: space-between; padding: 1rem 1.25rem; border-bottom: 1px solid var(--border-subtle);">
                    <div>
                        <h3 style="font-family: var(--font-sans); font-size: 1.125rem; font-weight: 700; color: var(--text-primary);">Edit Profile Photo</h3>
                        <p style="font-size: 0.8125rem; color: var(--text-muted); margin-top: 2px;">Drag to reposition · Scroll to zoom · Save when ready</p>
                    </div>
                    <button id="cropCloseX" style="background: none; border: none; color: var(--text-muted); cursor: pointer; padding: 4px; border-radius: 6px; font-size: 1rem;">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <div style="padding: 1.25rem; display: grid; grid-template-columns: 1fr 280px; gap: 1.25rem;">
                    <div style="background: var(--surface-2); border-radius: 10px; overflow: hidden; display: flex; align-items: center; justify-content: center; min-height: 300px;">
                        <img id="cropImage" src="" alt="Crop target" style="max-height: 65vh; width: 100%; object-fit: contain; user-select: none;">
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 1rem;">
                        <div>
                            <label class="field-label">Replace photo (optional)</label>
                            <input type="file" id="cropFile" accept="image/*" class="block w-full text-sm text-gray-600">
                        </div>
                        <div style="background: var(--surface-2); border-radius: 8px; padding: 0.875rem; font-size: 0.8125rem; color: var(--text-secondary);">
                            <p style="font-weight: 600; margin-bottom: 0.5rem; color: var(--text-primary);">Tips:</p>
                            <ul style="list-style: disc; padding-left: 1.125rem; display: flex; flex-direction: column; gap: 4px;">
                                <li>Scroll to zoom in/out</li>
                                <li>Click and drag to reposition</li>
                                <li>Result is saved as a square frame</li>
                            </ul>
                        </div>
                        <div style="display: flex; gap: 0.625rem; margin-top: auto;">
                            <button id="cropCancel" class="btn btn-ghost" style="flex: 1;">Cancel</button>
                            <button id="cropSave" class="btn btn-primary" style="flex: 1;">
                                <i class="fas fa-crop-alt"></i>
                                Save Crop
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Archive Confirmation Modal -->
    <div id="archiveModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 w-full max-w-md modal-content">
            <div class="modal-panel">
                <div style="padding: 1.5rem; text-align: center;">
                    <div style="width: 56px; height: 56px; background: #fee2e2; border-radius: 14px; display: flex; align-items: center; justify-content: center; margin: 0 auto 1rem;">
                        <i class="fas fa-archive" style="color: var(--accent-red); font-size: 1.375rem;"></i>
                    </div>
                    <h3 style="font-family: var(--font-sans); font-size: 1.3rem; font-weight: 700; color: var(--text-primary); margin-bottom: 0.375rem;">Archive Officer</h3>
                    <p style="font-size: 1rem; color: var(--text-secondary); margin-bottom: 1.25rem;" id="archiveMessage"></p>

                    <form id="archiveForm" method="POST" onsubmit="return validateArchiveForm()">
                        <input type="hidden" name="id" id="archiveId">
                        <input type="hidden" name="archive_officer" value="1">

                        <div style="text-align: left; margin-bottom: 1rem;">
                            <label class="field-label">Reason for Archiving <span style="font-weight: 400; color: var(--text-muted);">(optional)</span></label>
                            <textarea name="archive_reason" id="archiveReason" rows="3"
                                      class="input-field"
                                      placeholder="Provide a reason for archiving this officer…"
                                      oninput="validateArchiveReason(this)"></textarea>
                            <div id="archiveReasonError" class="error-message">Reason must be at least 10 characters if provided.</div>
                        </div>

                        <div style="display: flex; gap: 0.625rem;">
                            <button type="button" onclick="closeArchiveModal()" class="modal-cancel-btn">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                            <button type="submit" class="btn btn-danger" style="flex: 1; padding: 0.95rem;">
                                <i class="fas fa-archive"></i> Archive Officer
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Archive Modal -->
    <div id="bulkArchiveModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
            <div class="modal-panel">
                <div class="modal-header" style="background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <div class="modal-header-icon">
                            <i class="fas fa-archive text-white" style="font-size: 1.25rem;"></i>
                        </div>
                        <div class="modal-header-text">
                            <h3>Bulk Archive Officers</h3>
                            <p>Move selected officers to archive storage</p>
                        </div>
                    </div>
                    <button onclick="closeBulkArchiveModal()" class="modal-close-btn bulk-archive-close-btn">
                        <i class="fas fa-times" style="font-size: 1rem;"></i>
                    </button>
                </div>

                <div class="modal-body">
                    <div style="text-align: center; margin-bottom: 1.25rem;">
                        <div style="width: 64px; height: 64px; background: #fee2e2; border: 3px solid #fecaca; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 0.875rem;">
                            <i class="fas fa-exclamation-triangle" style="color: #dc2626; font-size: 1.5rem;"></i>
                        </div>
                        <h4 style="font-family: var(--font-sans); font-size: 1.125rem; font-weight: 700; color: var(--text-primary);" id="bulkArchiveMessage">
                            Are you sure you want to archive the selected officers?
                        </h4>
                        <p style="font-size: 0.8125rem; color: var(--text-secondary); margin-top: 0.375rem; max-width: 380px; margin-left: auto; margin-right: auto;">
                            They will be removed from the active list but can be restored later.
                        </p>
                    </div>

                    <form id="bulkArchiveForm" method="POST">
                        <input type="hidden" name="selected_ids" id="bulkArchiveIds">
                        <input type="hidden" name="bulk_archive" value="1">

                        <div style="margin-bottom: 1rem;">
                            <label class="field-label">Reason for Archiving <span style="font-weight: 400; color: var(--text-muted);">(optional)</span></label>
                            <textarea name="bulk_archive_reason" id="bulkArchiveReason" rows="3" class="input-field"
                                      placeholder="Provide a reason for archiving these officers…"></textarea>
                            <p style="font-size: 0.7rem; color: var(--text-muted); margin-top: 4px;">
                                <i class="fas fa-info-circle mr-1"></i>Stored with the archived records for future reference.
                            </p>
                        </div>

                        <div class="impact-notice" style="background: #fffbeb; border: 1px solid #fde68a; margin-bottom: 1.25rem;">
                            <div style="display: flex; align-items: flex-start; gap: 0.75rem;">
                                <i class="fas fa-clock" style="color: #d97706; font-size: 1rem; margin-top: 2px;"></i>
                                <div style="font-size: 0.8125rem; color: #92400e;">
                                    <p style="font-weight: 700; margin-bottom: 0.375rem;">What happens?</p>
                                    <ul style="list-style: disc; padding-left: 1.125rem; display: flex; flex-direction: column; gap: 3px; color: #b45309;">
                                        <li>Selected officers move to the archive section</li>
                                        <li>They no longer appear in the active list</li>
                                        <li>Archive date, reason, and history are preserved</li>
                                        <li>They can be restored or permanently deleted later</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; gap: 0.625rem; padding-top: 1rem; border-top: 1px solid var(--border-subtle);">
                            <button type="button" onclick="closeBulkArchiveModal()" class="modal-cancel-btn bulk-archive-cancel-btn">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                            <button type="submit" class="btn btn-danger bulk-archive-btn" style="flex: 1; padding: 0.95rem;">
                                <i class="fas fa-archive"></i> Archive Selected Officers
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Restore Confirmation Modal -->
    <div id="restoreModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
            <div class="modal-panel">
                <div class="modal-header" style="background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <div class="modal-header-icon">
                            <i class="fas fa-undo-alt text-white" style="font-size: 1.25rem;"></i>
                        </div>
                        <div class="modal-header-text">
                            <h3>Restore Officer</h3>
                            <p>Move officer back to the active directory</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeRestoreModal()" class="modal-close-btn archive-modal-close-btn">
                        <i class="fas fa-times" style="font-size: 1rem;"></i>
                    </button>
                </div>

                <div class="modal-body">
                    <div style="text-align: center; margin-bottom: 1.25rem;">
                        <div style="width: 64px; height: 64px; background: #dcfce7; border: 3px solid #bbf7d0; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 0.875rem;">
                            <i class="fas fa-undo-alt" style="color: #16a34a; font-size: 1.5rem;"></i>
                        </div>
                        <h4 style="font-family: var(--font-sans); font-size: 1.125rem; font-weight: 700; color: var(--text-primary);" id="restoreMessage">
                            Are you sure you want to restore this officer?
                        </h4>
                        <p style="font-size: 0.8125rem; color: var(--text-secondary); margin-top: 0.375rem;">
                            This action will return the officer to the active list and clear the archived details.
                        </p>
                    </div>

                    <form id="restoreForm" method="POST">
                        <input type="hidden" name="id" id="restoreId">
                        <input type="hidden" name="restore_officer" value="1">

                        <div class="impact-notice" style="background: #f0fdf4; border: 1px solid #bbf7d0; margin-bottom: 1.25rem;">
                            <div style="display: flex; align-items: flex-start; gap: 0.75rem;">
                                <i class="fas fa-check-circle" style="color: #16a34a; font-size: 1rem; margin-top: 2px;"></i>
                                <div style="font-size: 0.8125rem; color: #14532d;">
                                    <p style="font-weight: 700; margin-bottom: 0.375rem;">What happens?</p>
                                    <ul style="list-style: disc; padding-left: 1.125rem; display: flex; flex-direction: column; gap: 3px; color: #166534;">
                                        <li>The officer returns to the active officers list</li>
                                        <li>Archive date, reason &amp; archived-by details are cleared</li>
                                        <li>The officer can be edited and archived again later</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; gap: 0.625rem; padding-top: 1rem; border-top: 1px solid var(--border-subtle);">
                            <button type="button" onclick="closeRestoreModal()" class="modal-cancel-btn archive-modal-cancel-btn">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                            <button type="submit" class="btn btn-success archive-restore-btn" style="flex: 1; padding: 0.95rem;">
                                <i class="fas fa-undo-alt"></i> Restore Officer
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
            <div class="modal-panel">
                <div class="modal-header" style="background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <div class="modal-header-icon">
                            <i class="fas fa-trash-alt text-white" style="font-size: 1.25rem;"></i>
                        </div>
                        <div class="modal-header-text">
                            <h3>Permanently Delete Officer</h3>
                            <p>Remove archived officer from the system</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeDeleteModal()" class="modal-close-btn archive-modal-close-btn">
                        <i class="fas fa-times" style="font-size: 1rem;"></i>
                    </button>
                </div>

                <div class="modal-body">
                    <div style="text-align: center; margin-bottom: 1.25rem;">
                        <div style="width: 64px; height: 64px; background: #fee2e2; border: 3px solid #fecaca; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 0.875rem;">
                            <i class="fas fa-exclamation-triangle" style="color: #dc2626; font-size: 1.5rem;"></i>
                        </div>
                        <h4 style="font-family: var(--font-sans); font-size: 1.125rem; font-weight: 700; color: var(--text-primary);" id="deleteMessage">
                            Are you sure you want to permanently delete this officer?
                        </h4>
                        <p style="font-size: 0.8125rem; color: var(--text-secondary); margin-top: 0.375rem;">
                            This action permanently removes the archived officer from the system and cannot be undone.
                        </p>
                    </div>

                    <form id="deleteForm" method="POST">
                        <input type="hidden" name="id" id="deleteId">
                        <input type="hidden" name="delete_officer" value="1">

                        <div class="impact-notice" style="background: #fff5f5; border: 1px solid #fecaca; margin-bottom: 1.25rem;">
                            <div style="display: flex; align-items: flex-start; gap: 0.75rem;">
                                <i class="fas fa-exclamation-circle" style="color: #dc2626; font-size: 1rem; margin-top: 2px;"></i>
                                <div style="font-size: 0.8125rem; color: #7f1d1d;">
                                    <p style="font-weight: 700; margin-bottom: 0.375rem;">What happens?</p>
                                    <ul style="list-style: disc; padding-left: 1.125rem; display: flex; flex-direction: column; gap: 3px; color: #991b1b;">
                                        <li>The officer record is permanently removed from the system</li>
                                        <li>Any uploaded profile picture is also deleted</li>
                                        <li>This action cannot be undone or restored from the archive</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; gap: 0.625rem; padding-top: 1rem; border-top: 1px solid var(--border-subtle);">
                            <button type="button" onclick="closeDeleteModal()" class="modal-cancel-btn archive-modal-cancel-btn">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                            <button type="submit" class="btn btn-danger archive-delete-btn" style="flex: 1; padding: 0.95rem;">
                                <i class="fas fa-trash-alt"></i> Delete Permanently
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Delete Modal -->
    <div id="bulkDeleteModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
            <div class="modal-panel">
                <div class="modal-header" style="background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <div class="modal-header-icon">
                            <i class="fas fa-trash-alt text-white" style="font-size: 1.25rem;"></i>
                        </div>
                        <div class="modal-header-text">
                            <h3>Bulk Delete Officers</h3>
                            <p>Permanently remove selected archived officers</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeBulkDeleteModal()" class="modal-close-btn archive-modal-close-btn">
                        <i class="fas fa-times" style="font-size: 1rem;"></i>
                    </button>
                </div>

                <div class="modal-body">
                    <div style="text-align: center; margin-bottom: 1.25rem;">
                        <div style="width: 64px; height: 64px; background: #fee2e2; border: 3px solid #fecaca; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 0.875rem;">
                            <i class="fas fa-exclamation-triangle" style="color: #dc2626; font-size: 1.5rem;"></i>
                        </div>
                        <h4 style="font-family: var(--font-sans); font-size: 1.125rem; font-weight: 700; color: var(--text-primary);" id="bulkDeleteMessage">
                            Are you sure you want to permanently delete selected officers?
                        </h4>
                        <p style="font-size: 0.8125rem; color: var(--text-secondary); margin-top: 0.375rem;">
                            This action will permanently remove all selected officers. It cannot be undone.
                        </p>
                    </div>

                    <form id="bulkDeleteForm" method="POST">
                        <input type="hidden" name="selected_ids" id="bulkDeleteIds">
                        <input type="hidden" name="bulk_delete" value="1">

                        <div class="impact-notice" style="background: #fff5f5; border: 1px solid #fecaca; margin-bottom: 1.25rem;">
                            <div style="display: flex; align-items: flex-start; gap: 0.75rem;">
                                <i class="fas fa-exclamation-circle" style="color: #dc2626; font-size: 1rem; margin-top: 2px;"></i>
                                <div style="font-size: 0.8125rem; color: #7f1d1d;">
                                    <p style="font-weight: 700; margin-bottom: 0.375rem;">What happens?</p>
                                    <ul style="list-style: disc; padding-left: 1.125rem; display: flex; flex-direction: column; gap: 3px; color: #991b1b;">
                                        <li>Selected officer records are permanently removed from the system</li>
                                        <li>Any uploaded profile pictures for those officers are also deleted</li>
                                        <li>This action cannot be undone or reversed from the archive list</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; gap: 0.625rem; padding-top: 1rem; border-top: 1px solid var(--border-subtle);">
                            <button type="button" onclick="closeBulkDeleteModal()" class="modal-cancel-btn archive-modal-cancel-btn">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                            <button type="submit" class="btn btn-danger archive-delete-btn" style="flex: 1; padding: 0.95rem;">
                                <i class="fas fa-trash-alt"></i> Delete Selected
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================
         JAVASCRIPT — 100% IDENTICAL LOGIC TO ORIGINAL
         ============================================================ -->
    <script src="https://cdn.jsdelivr.net/npm/cropperjs@1.5.13/dist/cropper.min.js"></script>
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
                    <div class="toast-icon" style="font-size: 1.1rem; margin-right: 2px;">
                        <i class="fas ${icons[type]}"></i>
                    </div>
                    <div class="toast-content" style="font-size: 0.95rem; font-weight: 600; flex: 1;">${message}</div>
                    <button class="toast-close" onclick="closeToast('${toastId}')"
                            style="background: none; border: none; color: rgba(255,255,255,0.8); cursor: pointer; padding: 0 2px; margin-left: 8px;">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;

            toastContainer.insertAdjacentHTML('beforeend', toastHTML);
            const toast = document.getElementById(toastId);
            setTimeout(() => toast.classList.add('show'), 10);
            setTimeout(() => closeToast(toastId), 5000);
        }

        function closeToast(toastId) {
            const toast = document.getElementById(toastId);
            if (toast) {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 300);
            }
        }

        // Upload progress indicator
        function showUploadProgress() {
            document.getElementById('uploadProgress').classList.add('show');
            let progress = 0;
            const interval = setInterval(() => {
                progress += 5;
                document.getElementById('progressFill').style.width = progress + '%';
                if (progress <= 30)       document.getElementById('progressText').innerHTML = 'Compressing image…';
                else if (progress <= 60)  document.getElementById('progressText').innerHTML = 'Optimizing quality…';
                else if (progress <= 90)  document.getElementById('progressText').innerHTML = 'Applying background removal…';
                if (progress >= 100) clearInterval(interval);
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
            if ((!contactRegex.test(input.value) && input.value.trim() !== '') ||
                (input.value.trim() !== '' && input.value.length !== 11)) {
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

            if (nameInput.value.trim() === '') {
                showToast('Name is required', 'error');
                nameInput.classList.add('error');
                return false;
            }
            if (contactInput.value.trim() === '') {
                showToast('Contact number is required', 'error');
                contactInput.classList.add('error');
                return false;
            }
            if (!/^\d{11}$/.test(contactInput.value)) {
                showToast('Contact number must be exactly 11 digits', 'error');
                contactInput.classList.add('error');
                document.getElementById('contactError').classList.add('show');
                return false;
            }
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

        // Basic HTML escaping
        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str ?? '';
            return div.innerHTML;
        }

        // Live formatted name preview
        function updateNamePreview() {
            const nameInput = document.getElementById('name');
            const rankSelect = document.getElementById('rank');
            const classSelect = document.getElementById('class');
            const previewEl = document.getElementById('namePreview');
            if (!nameInput || !rankSelect || !classSelect || !previewEl) return;
            const formatted = formatNamePreview(nameInput.value, rankSelect.value, classSelect.value);
            previewEl.textContent = formatted || '—';
        }

        // Archive modal functions
        function confirmArchive(eventOrId, maybeId, maybeName) {
            let id = eventOrId;
            let name = maybeId;
            if (eventOrId && typeof eventOrId.preventDefault === 'function') {
                eventOrId.preventDefault();
                eventOrId.stopPropagation();
                id = maybeId;
                name = maybeName;
            }
            document.getElementById('archiveId').value = id;
            document.getElementById('archiveMessage').innerHTML =
                `Are you sure you want to archive <strong>${escapeHtml(name)}</strong>? This will remove them from the active directory.`;
            document.getElementById('archiveModal').classList.remove('hidden');
            document.getElementById('archiveForm').reset();
            document.getElementById('archiveReason').classList.remove('error');
            document.getElementById('archiveReasonError').classList.remove('show');
        }

        function closeArchiveModal() { document.getElementById('archiveModal').classList.add('hidden'); }

        // Restore modal functions
        function confirmRestore(id, name) {
            document.getElementById('restoreId').value = id;
            document.getElementById('restoreMessage').innerHTML =
                `Are you sure you want to restore <strong>${escapeHtml(name)}</strong>? This will move them back to the active directory.`;
            document.getElementById('restoreModal').classList.remove('hidden');
        }

        function closeRestoreModal() { document.getElementById('restoreModal').classList.add('hidden'); }

        // Delete modal functions
        function confirmDelete(id, name) {
            document.getElementById('deleteId').value = id;
            document.getElementById('deleteMessage').innerHTML =
                `Are you sure you want to permanently delete <strong>${escapeHtml(name)}</strong>?`;
            document.getElementById('deleteModal').classList.remove('hidden');
        }

        function closeDeleteModal() { document.getElementById('deleteModal').classList.add('hidden'); }

        // Bulk selection
        let selectedItems = new Set();

        function toggleSelectAll() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.item-checkbox');
            checkboxes.forEach(cb => {
                cb.checked = selectAll.checked;
                selectAll.checked ? selectedItems.add(cb.value) : selectedItems.delete(cb.value);
            });
            updateSelection();
        }

        function updateSelection() {
            const checkboxes = document.querySelectorAll('.item-checkbox');
            const selectAll = document.getElementById('selectAll');
            const selectedCount = document.getElementById('selectedCount');
            const selectedCountText = document.getElementById('selectedCountText');

            selectedItems.clear();
            checkboxes.forEach(cb => { if (cb.checked) selectedItems.add(cb.value); });

            const count = selectedItems.size;
            if (selectAll) selectAll.checked = count === checkboxes.length && checkboxes.length > 0;
            if (selectedCount) selectedCount.innerHTML = `${count} selected`;
            if (selectedCountText) selectedCountText.innerHTML = `${count} item${count !== 1 ? 's' : ''} selected`;

            const activeBulkArchiveButton = document.getElementById('activeBulkArchiveButton');
            if (activeBulkArchiveButton) activeBulkArchiveButton.disabled = count === 0;

            const bulkRestoreButton = document.getElementById('bulkRestoreButton');
            if (bulkRestoreButton) bulkRestoreButton.disabled = count === 0;

            const bulkDeleteButton = document.getElementById('bulkDeleteButton');
            if (bulkDeleteButton) bulkDeleteButton.disabled = count === 0;
        }

        function clearSelection() {
            selectedItems.clear();
            document.querySelectorAll('.item-checkbox').forEach(cb => cb.checked = false);
            const selectAll = document.getElementById('selectAll');
            if (selectAll) selectAll.checked = false;
            updateSelection();
        }

        // Bulk archive functions
        function showBulkArchiveModal() {
            if (selectedItems.size === 0) { showToast('No items selected', 'warning'); return; }
            document.getElementById('bulkArchiveIds').value = Array.from(selectedItems).join(',');
            document.getElementById('bulkArchiveMessage').innerHTML =
                `Are you sure you want to archive <strong>${selectedItems.size}</strong> selected officer(s)?`;
            document.getElementById('bulkArchiveModal').classList.remove('hidden');
        }

        function closeBulkArchiveModal() {
            document.getElementById('bulkArchiveModal').classList.add('hidden');
            document.getElementById('bulkArchiveForm').reset();
        }

        // Bulk restore
        function bulkRestore() {
            if (selectedItems.size === 0) { showToast('No items selected', 'warning'); return; }
            const form = document.createElement('form');
            form.method = 'POST'; form.action = '';
            const idsInput = document.createElement('input');
            idsInput.type = 'hidden'; idsInput.name = 'selected_ids';
            idsInput.value = Array.from(selectedItems).join(',');
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden'; actionInput.name = 'bulk_restore'; actionInput.value = '1';
            form.appendChild(idsInput); form.appendChild(actionInput);
            document.body.appendChild(form); form.submit();
        }

        // Bulk delete
        function showBulkDeleteModal() {
            if (selectedItems.size === 0) { showToast('No items selected', 'warning'); return; }
            document.getElementById('bulkDeleteIds').value = Array.from(selectedItems).join(',');
            document.getElementById('bulkDeleteMessage').innerHTML =
                `Are you sure you want to permanently delete <strong>${selectedItems.size}</strong> selected officer(s)? This action cannot be undone!`;
            document.getElementById('bulkDeleteModal').classList.remove('hidden');
        }

        function closeBulkDeleteModal() { document.getElementById('bulkDeleteModal').classList.add('hidden'); }

        // Profile picture preview
        document.getElementById('profilePicture')?.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;
            const fileSizeMB = file.size / (1024 * 1024);
            const fileSizeWarning = document.getElementById('fileSizeWarning');
            if (fileSizeMB > 5) {
                fileSizeWarning.classList.remove('hidden');
                showToast(`Large file detected (${fileSizeMB.toFixed(1)}MB). Will be compressed automatically.`, 'info');
            } else {
                fileSizeWarning.classList.add('hidden');
            }
            const progressInterval = showUploadProgress();
            const reader = new FileReader();
            reader.onload = function(e) {
                setTimeout(() => {
                    const existingPreview = document.getElementById('profilePreview');
                    if (existingPreview) {
                        existingPreview.src = e.target.result;
                        existingPreview.classList.add('profile-image');
                    } else {
                        const container = document.querySelector('.profile-image-container');
                        container.innerHTML = '';
                        container.classList.remove('default-bg');
                        const preview = document.createElement('img');
                        preview.id = 'profilePreview';
                        preview.className = 'profile-image';
                        preview.src = e.target.result;
                        container.appendChild(preview);
                    }
                    clearInterval(progressInterval);
                    document.getElementById('progressFill').style.width = '100%';
                    document.getElementById('progressText').innerHTML = 'Complete!';
                    setTimeout(() => {
                        hideUploadProgress();
                        showToast('Image uploaded and optimized successfully!', 'success');
                    }, 500);
                }, 2000);
            };
            reader.readAsDataURL(file);
        });

        // Search / filter
        const searchInput = document.getElementById('searchInput');
        const rankAbbrMap = <?php echo json_encode($rank_abbr_map); ?>;

        function formatNamePreview(name, rank, cls) {
            name = (name || '').trim(); rank = rank || ''; cls = cls || '';
            const abbrValues = Object.values(rankAbbrMap);
            const alreadyFormatted = abbrValues.some(abbr => name.toUpperCase().startsWith((abbr || '').toUpperCase() + ' '));
            if (alreadyFormatted) return name;
            const parts = name.split(/\s+/);
            let formattedName = '';
            if (parts.length >= 3) {
                const first = parts[0], middle = parts[1], last = parts.slice(2).join(' ');
                const middleInitial = middle ? `${middle.charAt(0).toUpperCase()}.` : '';
                formattedName = `${first} ${middleInitial} ${last}`.trim();
            } else if (parts.length === 2) {
                formattedName = `${parts[0]} ${parts[1]}`;
            } else {
                formattedName = name;
            }
            const rankAbbr = rankAbbrMap[rank] || rank;
            const classAbbr = cls
                                  .replace('1st Class','1CL')
                                  .replace('2nd Class','2CL')
                                  .replace('3rd Class','3CL')
                                  .replace('4th Class','4CL')
                                  .replace('4rth Class','4CL')
                                  .replace('5th Class','5CL');
            const rankPrefix = rankAbbr ? `${rankAbbr} ` : '';
            const classSuffix = cls ? `${rankAbbr ? ', ' : ' '}${classAbbr}` : '';
            return `${rankPrefix}${formattedName}${classSuffix}`.trim();
        }

        function filterOfficers() {
            const searchTerm = (searchInput?.value || '').toLowerCase();
            document.querySelectorAll('.officer-card').forEach(card => {
                const name = card.dataset.name || '';
                const rank = card.dataset.rank || '';
                const position = card.dataset.position || '';
                const officerClass = card.dataset.class || '';
                const matches = name.includes(searchTerm) || rank.includes(searchTerm) ||
                                position.includes(searchTerm) || officerClass.includes(searchTerm);
                card.style.display = matches ? '' : 'none';
            });
        }

        function resetFilters() {
            if (searchInput) searchInput.value = '';
            filterOfficers();
        }

        searchInput?.addEventListener('input', filterOfficers);

        // Crop/replace profile photo on card click
        let cropper = null;
        let activeOfficerId = null;
        const cropModal = document.getElementById('cropModal');
        const cropImage = document.getElementById('cropImage');
        const cropFile = document.getElementById('cropFile');
        const cropSaveBtn = document.getElementById('cropSave');
        const cropCancelBtn = document.getElementById('cropCancel');
        const cropCloseX = document.getElementById('cropCloseX');

        function openCropModal(officerId, imgSrc) {
            if (cropper) { cropper.destroy(); cropper = null; }
            activeOfficerId = officerId;
            cropImage.src = '';
            if (imgSrc) {
                cropImage.onload = function() {
                    cropper = new Cropper(cropImage, { aspectRatio: 1, viewMode: 1, autoCropArea: 1, background: false });
                    cropImage.onload = null;
                };
                cropImage.src = imgSrc + (imgSrc.includes('?') ? '&' : '?') + 't=' + Date.now();
            } else {
                showToast('Upload a photo to start cropping.', 'info');
            }
            cropModal.classList.remove('hidden');
        }

        function closeCropModal() {
            if (cropper) { cropper.destroy(); cropper = null; }
            activeOfficerId = null;
            if (cropFile) cropFile.value = '';
            cropModal.classList.add('hidden');
        }

        cropCancelBtn?.addEventListener('click', closeCropModal);
        cropCloseX?.addEventListener('click', closeCropModal);

        cropFile?.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;
            const url = URL.createObjectURL(file);
            if (cropper) {
                cropper.replace(url);
            } else {
                cropImage.onload = function() {
                    cropper = new Cropper(cropImage, { aspectRatio: 1, viewMode: 1, autoCropArea: 1, background: false });
                    cropImage.onload = null;
                };
                cropImage.src = url;
            }
        });

        cropSaveBtn?.addEventListener('click', function() {
            if (!activeOfficerId) { closeCropModal(); return; }
            if (!cropper) { showToast('Select or upload a photo first.', 'warning'); return; }
            cropper.getCroppedCanvas({ width: 800, height: 800, imageSmoothingQuality: 'high' })
                .toBlob(function(blob) {
                    const formData = new FormData();
                    formData.append('crop_upload', '1');
                    formData.append('id', activeOfficerId);
                    formData.append('cropped_image', blob, 'crop.jpg');
                    fetch('officers.php', { method: 'POST', body: formData })
                        .then(res => res.json())
                        .then(data => {
                            if (data.success) {
                                document.querySelectorAll(`.officer-card[data-id="${activeOfficerId}"] .profile-image`).forEach(img => {
                                    img.src = data.url + '?t=' + Date.now();
                                });
                                showToast('Profile photo updated.', 'success');
                            } else {
                                showToast(data.message || 'Failed to save cropped photo.', 'error');
                            }
                            closeCropModal();
                        })
                        .catch(() => { showToast('Upload failed. Please try again.', 'error'); closeCropModal(); });
                }, 'image/jpeg', 0.9);
        });

        // Make avatars in archive view clickable for cropping
        document.querySelectorAll('.officer-card .profile-image-container').forEach(container => {
            const card = container.closest('.officer-card');
            if (!card) return;
            if (card.dataset.editUrl) {
                container.title = 'Click anywhere on this card to edit';
                return;
            }
            container.classList.add('cursor-pointer');
            container.title = 'Click to crop or replace photo';
            container.addEventListener('click', () => {
                const officerId = card.dataset.id;
                const imgEl = container.querySelector('img');
                const src = imgEl ? imgEl.getAttribute('src') : '';
                openCropModal(officerId, src);
            });
        });

        // Prevent card click/drag from hijacking action buttons
        document.querySelectorAll('.officer-card .action-btn, .officer-card .item-checkbox, .officer-card .info-item a').forEach(control => {
            control.setAttribute('draggable', 'false');
            control.addEventListener('click', e => e.stopPropagation());
            control.addEventListener('mousedown', e => e.stopPropagation());
            control.addEventListener('dragstart', e => { e.preventDefault(); e.stopPropagation(); });
        });

        // Open edit form when active officer card is clicked
        document.querySelectorAll('.officer-card[data-edit-url]').forEach(card => {
            card.addEventListener('click', event => {
                if (card.dataset.justDragged === 'true') return;
                const editUrl = card.dataset.editUrl;
                if (editUrl) window.location.href = editUrl;
            });
            card.addEventListener('keydown', event => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                if (card.dataset.justDragged === 'true') return;
                const editUrl = card.dataset.editUrl;
                if (editUrl) window.location.href = editUrl;
            });
        });

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = ['archiveModal', 'bulkArchiveModal', 'restoreModal', 'deleteModal', 'bulkDeleteModal', 'cropModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (event.target == modal) {
                    if (modalId === 'archiveModal') closeArchiveModal();
                    if (modalId === 'bulkArchiveModal') closeBulkArchiveModal();
                    if (modalId === 'restoreModal') closeRestoreModal();
                    if (modalId === 'deleteModal') closeDeleteModal();
                    if (modalId === 'bulkDeleteModal') closeBulkDeleteModal();
                    if (modalId === 'cropModal') closeCropModal();
                }
            });
        };

        // Init
        document.addEventListener('DOMContentLoaded', function() {
            const successMessage = document.querySelector('.alert-success');
            const errorMessage = document.querySelector('.alert-error');
            if (successMessage) {
                const t = successMessage.querySelector('p')?.textContent;
                if (t) { showToast(t, 'success'); setTimeout(() => successMessage.remove(), 3000); }
            }
            if (errorMessage) {
                const t = errorMessage.querySelector('p')?.textContent;
                if (t) { showToast(t, 'error'); setTimeout(() => errorMessage.remove(), 3000); }
            }

            const nameInput = document.getElementById('name');
            const contactInput = document.getElementById('contact_number');
            if (nameInput && nameInput.value) validateName(nameInput);
            if (contactInput && contactInput.value) validateContactNumber(contactInput);

            updateSelection();

            // Drag & drop reordering (active list only)
            const grid = document.getElementById('officersGrid');
            const isArchive = window.location.href.includes('action=archive');

            if (grid && grid.children.length > 0 && !isArchive) {
                let draggedItem = null;
                grid.querySelectorAll('.officer-card').forEach(card => {
                    card.dataset.justDragged = 'false';
                    card.setAttribute('draggable', 'true');
                    card.classList.add('cursor-move');

                    card.addEventListener('dragstart', function(e) {
                        if (e.target.closest('.action-btn, .item-checkbox, .info-item a')) { e.preventDefault(); return; }
                        draggedItem = this;
                        this.dataset.justDragged = 'true';
                        this.classList.add('opacity-50');
                        e.dataTransfer.effectAllowed = 'move';
                    });

                    card.addEventListener('dragend', function() {
                        this.classList.remove('opacity-50');
                        setTimeout(() => { this.dataset.justDragged = 'false'; }, 200);
                    });

                    card.addEventListener('dragover', function(e) { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; });

                    card.addEventListener('drop', function(e) {
                        e.preventDefault();
                        if (draggedItem !== this) {
                            const items = [...grid.children];
                            const di = items.indexOf(draggedItem), ti = items.indexOf(this);
                            di < ti ? grid.insertBefore(draggedItem, this.nextSibling) : grid.insertBefore(draggedItem, this);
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
                const id = items[i].dataset.id;
                if (id) {
                    orders.push({ id: id, order: i });
                }
            }
            fetch('officers.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'update_order=1&orders=' + encodeURIComponent(JSON.stringify(orders))
            })
            .then(r => r.json())
            .then(data => { if (data.success) showToast('Order updated successfully', 'success'); });
        }

        // Restrict contact number to digits
        document.getElementById('contact_number')?.addEventListener('keypress', function(e) {
            if (!/^\d+$/.test(String.fromCharCode(e.charCode))) e.preventDefault();
        });

        // Restrict name to letters/spaces
        document.getElementById('name')?.addEventListener('keypress', function(e) {
            const char = String.fromCharCode(e.charCode);
            if (!/^[A-Za-z\s]+$/.test(char) && char !== ' ') e.preventDefault();
        });

        // Hook live preview events
        document.getElementById('name')?.addEventListener('input', updateNamePreview);
        document.getElementById('rank')?.addEventListener('change', updateNamePreview);
        document.getElementById('class')?.addEventListener('change', updateNamePreview);
        updateNamePreview();
    </script>
</body>
</html>
