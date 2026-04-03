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

// Keep original file data unchanged: no image resizing, no compression, no conversion.
// We only validate and move the uploaded file as-is.
if (!is_uploaded_file($file['tmp_name'])) {
    echo json_encode(['success' => false, 'message' => 'Potential upload attack detected']);
    exit;
}

// Enforce a reasonable max file size (e.g., 30 MB) to avoid accidentally truncating large uploads.
$maxBytes = 30 * 1024 * 1024; // 30 MB
if ($file['size'] > $maxBytes) {
    echo json_encode(['success' => false, 'message' => 'File is too large (max 30MB)']);
    exit;
}

// Validate file type (do not modify content)
$allowedMimeTypes = [
    'image/jpeg',
    'image/png',
    'image/gif',
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
];

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $finfo->file($file['tmp_name']);

if (!in_array($mimeType, $allowedMimeTypes, true)) {
    echo json_encode(['success' => false, 'message' => 'Unsupported file type']);
    exit;
}

$file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$file_name = 'excuse_' . $cadet_id . '_' . time() . '_' . uniqid() . '.' . $file_extension;
$file_path = $upload_dir . $file_name;

// Move uploaded file (preserve original bytes)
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