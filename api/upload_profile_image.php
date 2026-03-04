<?php
// api/upload_profile_image.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once '../config/database1.php';
global $pdo;

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

// Check if PDO connection exists
if (!isset($pdo) || $pdo === null) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit();
}

// Get POST data
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['image_data']) || !isset($input['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid input data']);
    exit();
}

$user_id = intval($input['user_id']);
$user_type = isset($input['user_type']) ? $input['user_type'] : 'cadet';
$image_data = $input['image_data'];

// Remove data:image/png;base64, prefix if present
if (strpos($image_data, 'base64,') !== false) {
    $image_data = explode('base64,', $image_data)[1];
}

// Decode base64 image
$image_binary = base64_decode($image_data);

if (!$image_binary) {
    echo json_encode(['success' => false, 'message' => 'Invalid image data']);
    exit();
}

// Create upload directory if it doesn't exist
$upload_dir = '../uploads/profile_images/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// Generate unique filename
$filename = 'profile_' . $user_id . '_' . time() . '.jpg';
$filepath = $upload_dir . $filename;

// Save image
if (file_put_contents($filepath, $image_binary)) {
    // Get the base URL
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'];
    $base_url = $protocol . $host . '/rotc/';
    
    // Create full URL for the image (for Flutter)
    $image_url = $base_url . 'uploads/profile_images/' . $filename;
    
    // Store ONLY the filename in database (not the full path)
    $db_filename = $filename;
    
    try {
        if ($user_type === 'cadet') {
            $stmt = $pdo->prepare("UPDATE cadet_accounts SET profile_image = ? WHERE id = ?");
        } else {
            $stmt = $pdo->prepare("UPDATE mp_accounts SET profile_image = ? WHERE id = ?");
        }
        
        if ($stmt->execute([$db_filename, $user_id])) {
            echo json_encode([
                'success' => true,
                'message' => 'Profile image uploaded successfully',
                'image_url' => $image_url, // Full URL for immediate display
                'filename' => $filename // Just the filename
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update database']);
        }
    } catch (Exception $e) {
        error_log("Upload Profile Image Error: " . $e->getMessage());
        echo json_encode([
            'success' => false, 
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to save file']);
}
?>