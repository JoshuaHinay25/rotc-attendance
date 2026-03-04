<?php
// api/get_user_details.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once '../config/database.php';

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only accept GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
$user_type = isset($_GET['user_type']) ? $_GET['user_type'] : 'cadet';

if (!$user_id) {
    echo json_encode(['success' => false, 'message' => 'User ID required']);
    exit();
}

try {
    if ($user_type === 'cadet') {
        // Get cadet details
        $stmt = $pdo->prepare("
            SELECT 
                id,
                username,
                email,
                first_name,
                last_name,
                middle_name,
                course,
                full_address,
                platoon,
                company,
                dob,
                mothers_name,
                fathers_name,
                profile_image,
                status,
                created_at,
                updated_at
            FROM cadet_accounts 
            WHERE id = ? AND is_archived = FALSE
        ");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'User not found']);
            exit();
        }
        
        // Format date of birth
        $dob = new DateTime($user['dob']);
        
        // Format full name
        $full_name = trim($user['first_name'] . ' ' . $user['middle_name'] . ' ' . $user['last_name']);
        $full_name = preg_replace('/\s+/', ' ', $full_name);
        
        $response = [
            'success' => true,
            'user' => [
                'id' => intval($user['id']),
                'username' => $user['username'],
                'email' => $user['email'],
                'first_name' => $user['first_name'],
                'last_name' => $user['last_name'],
                'middle_name' => $user['middle_name'],
                'full_name' => $full_name,
                'course' => $user['course'],
                'full_address' => $user['full_address'],
                'platoon' => $user['platoon'],
                'company' => $user['company'],
                'dob' => $dob->format('F j, Y'),
                'dob_raw' => $user['dob'],
                'mothers_name' => $user['mothers_name'],
                'fathers_name' => $user['fathers_name'],
                'profile_image' => $user['profile_image'],
                'status' => $user['status'],
                'user_type' => 'cadet',
                'rank' => 'Cadet', // Default rank for cadets
                'created_at' => $user['created_at'],
            ]
        ];
        
        echo json_encode($response);
        
    } elseif ($user_type === 'mp') {
        // Get MP details (if you have MP table)
        $stmt = $pdo->prepare("
            SELECT 
                id,
                username,
                email,
                full_name,
                profile_image,
                role,
                status,
                created_at
            FROM mp_accounts 
            WHERE id = ?
        ");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'User not found']);
            exit();
        }
        
        $response = [
            'success' => true,
            'user' => [
                'id' => intval($user['id']),
                'username' => $user['username'],
                'email' => $user['email'],
                'full_name' => $user['full_name'],
                'profile_image' => $user['profile_image'],
                'role' => $user['role'],
                'status' => $user['status'],
                'user_type' => 'mp',
                'rank' => $user['role'] ?? 'MP',
                'created_at' => $user['created_at'],
            ]
        ];
        
        echo json_encode($response);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid user type']);
    }
    
} catch (Exception $e) {
    error_log("Get User Details Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to fetch user details: ' . $e->getMessage()
    ]);
}
?>