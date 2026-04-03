<?php
// api/upload_profile_image.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once '../config/database1.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

function fetchCurrentProfileImage(PDO $pdo, string $user_type, int $user_id): ?string
{
    if ($user_type === 'cadet') {
        $stmt = $pdo->prepare('SELECT profile_image FROM cadet_accounts WHERE id = ? AND is_archived = 0 LIMIT 1');
    } else {
        $stmt = $pdo->prepare('SELECT profile_image FROM mp_accounts WHERE id = ? LIMIT 1');
    }

    $stmt->execute([$user_id]);
    $profileImage = $stmt->fetchColumn();

    if ($profileImage === false) {
        return null;
    }

    $profileImage = trim((string)$profileImage);
    return $profileImage === '' ? null : $profileImage;
}

function resolveProfileImagePath(?string $storedValue, string $uploadDir): ?string
{
    $storedValue = trim((string)$storedValue);
    if ($storedValue === '') {
        return null;
    }

    $pathPart = $storedValue;
    if (filter_var($storedValue, FILTER_VALIDATE_URL)) {
        $parsedPath = parse_url($storedValue, PHP_URL_PATH);
        $pathPart = is_string($parsedPath) ? $parsedPath : '';
    }

    $basename = basename(str_replace('\\', '/', $pathPart));
    if ($basename === '' || $basename === '.' || $basename === '..') {
        return null;
    }

    $candidate = $uploadDir . DIRECTORY_SEPARATOR . $basename;
    if (!is_file($candidate)) {
        return null;
    }

    $resolvedUploadDir = realpath($uploadDir);
    $resolvedCandidate = realpath($candidate);

    if ($resolvedUploadDir === false || $resolvedCandidate === false) {
        return null;
    }

    $normalizedUploadDir = rtrim(str_replace('\\', '/', $resolvedUploadDir), '/');
    $normalizedCandidate = str_replace('\\', '/', $resolvedCandidate);

    if (strpos($normalizedCandidate, $normalizedUploadDir . '/') !== 0) {
        return null;
    }

    return $resolvedCandidate;
}

// Check if PDO connection exists
$pdo = getDBConnection();
if (!$pdo) {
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

if (!in_array($user_type, ['cadet', 'mp'], true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid user type']);
    exit();
}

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
$upload_dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profile_images';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0775, true);
}

// Generate unique filename
$filename = 'profile_' . $user_id . '_' . time() . '.jpg';
$filepath = $upload_dir . DIRECTORY_SEPARATOR . $filename;
$current_profile_image = fetchCurrentProfileImage($pdo, $user_type, $user_id);
$new_file_saved = false;

// Save image
if (file_put_contents($filepath, $image_binary)) {
    $new_file_saved = true;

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
            $stmt = $pdo->prepare("UPDATE cadet_accounts SET profile_image = ? WHERE id = ? AND is_archived = 0");
        } else {
            $stmt = $pdo->prepare("UPDATE mp_accounts SET profile_image = ? WHERE id = ?");
        }
        
        if ($stmt->execute([$db_filename, $user_id])) {
            if ($stmt->rowCount() === 0) {
                if ($new_file_saved && is_file($filepath)) {
                    unlink($filepath);
                }

                echo json_encode(['success' => false, 'message' => 'User not found or archived']);
                exit();
            }

            $old_profile_path = resolveProfileImagePath($current_profile_image, $upload_dir);
            $new_profile_path = realpath($filepath);

            if (
                $old_profile_path !== null &&
                $new_profile_path !== false &&
                $old_profile_path !== $new_profile_path
            ) {
                unlink($old_profile_path);
            }

            echo json_encode([
                'success' => true,
                'message' => 'Profile image uploaded successfully',
                'image_url' => $image_url, // Full URL for immediate display
                'filename' => $filename // Just the filename
            ]);
        } else {
            if ($new_file_saved && is_file($filepath)) {
                unlink($filepath);
            }

            echo json_encode(['success' => false, 'message' => 'Failed to update database']);
        }
    } catch (Exception $e) {
        if ($new_file_saved && is_file($filepath)) {
            unlink($filepath);
        }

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
