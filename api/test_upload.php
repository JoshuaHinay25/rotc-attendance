<?php
// api/test_upload.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

require_once '../config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Test database connection and check for profile images
try {
    // Check if cadet_accounts table exists and has profile_image column
    $stmt = $pdo->query("SHOW COLUMNS FROM cadet_accounts LIKE 'profile_image'");
    $columnExists = $stmt->fetch();
    
    if (!$columnExists) {
        echo json_encode(['error' => 'profile_image column does not exist in cadet_accounts']);
        exit();
    }
    
    // Get users with profile images
    $stmt = $pdo->query("
        SELECT id, username, first_name, last_name, profile_image 
        FROM cadet_accounts 
        WHERE profile_image IS NOT NULL AND profile_image != ''
        ORDER BY id DESC
        LIMIT 5
    ");
    $usersWithImages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Check upload directory
    $upload_dir = '../uploads/profile_images/';
    $dir_exists = file_exists($upload_dir);
    $dir_writable = is_writable($upload_dir);
    
    // List files in upload directory
    $files = [];
    if ($dir_exists) {
        $files = scandir($upload_dir);
        $files = array_diff($files, ['.', '..']);
    }
    
    echo json_encode([
        'success' => true,
        'database' => [
            'connected' => true,
            'profile_image_column' => 'exists',
            'users_with_images' => $usersWithImages,
            'count' => count($usersWithImages)
        ],
        'upload_directory' => [
            'exists' => $dir_exists,
            'writable' => $dir_writable,
            'files' => array_values($files),
            'file_count' => count($files)
        ],
        'base_url' => (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . '/rotc/'
    ]);
    
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>