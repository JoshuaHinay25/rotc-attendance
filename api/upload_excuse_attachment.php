<?php
// api/upload_excuse_attachment.php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
header('Content-Type: application/json');

// Check if file was uploaded
if (!isset($_FILES['attachment']) || $_FILES['attachment']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'No file uploaded or upload error']);
    exit;
}

$cadet_id = isset($_POST['cadet_id']) ? intval($_POST['cadet_id']) : 0;

if (!$cadet_id) {
    echo json_encode(['success' => false, 'message' => 'Missing cadet ID']);
    exit;
}

$upload_dir = '../../uploads/excuses/';

// Create directory if it doesn't exist
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

$file = $_FILES['attachment'];
$file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
$file_name = 'excuse_' . $cadet_id . '_' . time() . '_' . uniqid() . '.' . $file_extension;
$file_path = $upload_dir . $file_name;

// Move uploaded file
if (move_uploaded_file($file['tmp_name'], $file_path)) {
    echo json_encode([
        'success' => true,
        'message' => 'File uploaded successfully',
        'file_path' => $file_name
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to move uploaded file'
    ]);
}
?>