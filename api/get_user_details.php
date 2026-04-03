<?php
// api/get_user_details.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once '../config/database1.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

function buildLegacyCadetAddress(?string $present_address, ?string $permanent_address): string {
    $present = trim((string)$present_address);
    $permanent = trim((string)$permanent_address);

    if ($present !== '' && $permanent !== '') {
        return $present === $permanent
            ? $present
            : "Present Address: {$present}\nPermanent Address: {$permanent}";
    }

    return $present !== '' ? $present : $permanent;
}

function buildFullName($firstName, $middleName, $lastName) {
    $parts = [];

    foreach ([$firstName, $middleName, $lastName] as $part) {
        $trimmed = trim((string)$part);
        if ($trimmed !== '') {
            $parts[] = $trimmed;
        }
    }

    return implode(' ', $parts);
}

function formatReadableDate($value) {
    if (empty($value)) {
        return '';
    }

    try {
        $date = new DateTime((string)$value);
        return $date->format('F j, Y');
    } catch (Exception $e) {
        return (string)$value;
    }
}

try {
    $pdo = getDBConnection();

    if (!$pdo) {
        throw new Exception('Database connection failed');
    }

    $requestData = $_GET;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $decoded = json_decode(file_get_contents('php://input'), true);
        if (is_array($decoded)) {
            $requestData = $decoded;
        } elseif (!empty($_POST)) {
            $requestData = $_POST;
        }
    }

    $user_id = isset($requestData['user_id']) ? (int)$requestData['user_id'] : 0;
    $user_type = trim((string)($requestData['user_type'] ?? 'cadet'));

    if ($user_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'User ID required']);
        exit();
    }

    if ($user_type === 'cadet') {
        $stmt = $pdo->prepare("
            SELECT
                id,
                email,
                first_name,
                last_name,
                middle_name,
                gender,
                course,
                platoon,
                company,
                dob,
                place_of_birth,
                cp_number,
                present_address,
                permanent_address,
                mothers_name,
                fathers_name,
                emergency_name,
                emergency_address,
                emergency_cp,
                profile_image,
                status,
                created_at,
                updated_at
            FROM cadet_accounts
            WHERE id = ? AND is_archived = 0
        ");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'User not found']);
            exit();
        }

        echo json_encode([
            'success' => true,
            'user' => [
                'id' => (int)$user['id'],
                'username' => $user['email'],
                'email' => $user['email'],
                'first_name' => $user['first_name'],
                'last_name' => $user['last_name'],
                'middle_name' => $user['middle_name'],
                'full_name' => buildFullName(
                    $user['first_name'],
                    $user['middle_name'] ?? '',
                    $user['last_name']
                ),
                'gender' => $user['gender'],
                'course' => $user['course'],
                'full_address' => buildLegacyCadetAddress(
                    $user['present_address'] ?? '',
                    $user['permanent_address'] ?? ''
                ),
                'present_address' => $user['present_address'],
                'permanent_address' => $user['permanent_address'],
                'platoon' => $user['platoon'],
                'company' => $user['company'],
                'dob' => formatReadableDate($user['dob']),
                'dob_raw' => $user['dob'],
                'place_of_birth' => $user['place_of_birth'],
                'cp_number' => $user['cp_number'],
                'mothers_name' => $user['mothers_name'],
                'fathers_name' => $user['fathers_name'],
                'emergency_name' => $user['emergency_name'],
                'emergency_address' => $user['emergency_address'],
                'emergency_cp' => $user['emergency_cp'],
                'profile_image' => $user['profile_image'],
                'status' => $user['status'],
                'user_type' => 'cadet',
                'created_at' => $user['created_at'],
                'updated_at' => $user['updated_at'],
            ],
        ]);
        exit();
    }

    if ($user_type === 'mp') {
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

        echo json_encode([
            'success' => true,
            'user' => [
                'id' => (int)$user['id'],
                'username' => $user['username'],
                'email' => $user['email'],
                'full_name' => $user['full_name'],
                'profile_image' => $user['profile_image'],
                'role' => $user['role'],
                'status' => $user['status'],
                'user_type' => 'mp',
                'rank' => $user['role'] ?? 'MP',
                'created_at' => $user['created_at'],
            ],
        ]);
        exit();
    }

    echo json_encode(['success' => false, 'message' => 'Invalid user type']);
} catch (Exception $e) {
    error_log('Get User Details Error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to fetch user details: ' . $e->getMessage(),
    ]);
}
?>
