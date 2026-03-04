<?php
// api/update_profile.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once '../config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

// Get POST data
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Invalid input data']);
    exit();
}

$user_id = isset($input['user_id']) ? intval($input['user_id']) : 0;
$user_type = isset($input['user_type']) ? $input['user_type'] : 'cadet';
$data = isset($input['data']) ? $input['data'] : null;

if (!$user_id || !$data) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

try {
    if ($user_type === 'cadet') {
        // Build update query dynamically based on provided fields
        $updates = [];
        $params = [];
        
        $allowed_fields = [
            'first_name', 'last_name', 'middle_name', 'email',
            'course', 'full_address', 'platoon', 'company', 'dob',
            'mothers_name', 'fathers_name'
        ];
        
        foreach ($allowed_fields as $field) {
            if (isset($data[$field]) && $data[$field] !== null) {
                $updates[] = "$field = ?";
                $params[] = trim($data[$field]);
            }
        }
        
        if (empty($updates)) {
            echo json_encode(['success' => false, 'message' => 'No fields to update']);
            exit();
        }
        
        // Add updated_at timestamp
        $updates[] = "updated_at = NOW()";
        
        // Add user_id to params
        $params[] = $user_id;
        
        $sql = "UPDATE cadet_accounts SET " . implode(', ', $updates) . " WHERE id = ?";
        
        $stmt = $pdo->prepare($sql);
        
        if ($stmt->execute($params)) {
            // Fetch updated user data
            $fetch_stmt = $pdo->prepare("
                SELECT 
                    id, username, email, first_name, last_name, middle_name,
                    course, full_address, platoon, company, dob,
                    mothers_name, fathers_name, profile_image, status
                FROM cadet_accounts 
                WHERE id = ?
            ");
            $fetch_stmt->execute([$user_id]);
            $updated_user = $fetch_stmt->fetch(PDO::FETCH_ASSOC);
            
            // Format date of birth
            $dob = new DateTime($updated_user['dob']);
            
            // Format full name
            $full_name = trim($updated_user['first_name'] . ' ' . $updated_user['middle_name'] . ' ' . $updated_user['last_name']);
            $full_name = preg_replace('/\s+/', ' ', $full_name);
            
            echo json_encode([
                'success' => true,
                'message' => 'Profile updated successfully',
                'user' => [
                    'id' => intval($updated_user['id']),
                    'username' => $updated_user['username'],
                    'email' => $updated_user['email'],
                    'first_name' => $updated_user['first_name'],
                    'last_name' => $updated_user['last_name'],
                    'middle_name' => $updated_user['middle_name'],
                    'full_name' => $full_name,
                    'course' => $updated_user['course'],
                    'full_address' => $updated_user['full_address'],
                    'platoon' => $updated_user['platoon'],
                    'company' => $updated_user['company'],
                    'dob' => $dob->format('F j, Y'),
                    'dob_raw' => $updated_user['dob'],
                    'mothers_name' => $updated_user['mothers_name'],
                    'fathers_name' => $updated_user['fathers_name'],
                    'profile_image' => $updated_user['profile_image'],
                    'status' => $updated_user['status'],
                ]
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update profile']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid user type']);
    }
    
} catch (Exception $e) {
    error_log("Update Profile Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to update profile: ' . $e->getMessage()
    ]);
}
?>