<?php
// api/login.php - CADET ONLY LOGIN FOR FLUTTER APP
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

ob_start();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

function sendResponse($success, $message, $data = []) {
    if (ob_get_length()) {
        ob_clean();
    }

    $response = array_merge(['success' => $success, 'message' => $message], $data);
    echo json_encode($response);
    exit();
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

require_once '../config/database1.php';

try {
    $input = json_decode(file_get_contents('php://input'), true);

    if (!is_array($input)) {
        $input = $_POST;
    }

    if (!is_array($input) || empty($input)) {
        throw new Exception('Invalid input');
    }

    $email = strtolower(trim((string)($input['email'] ?? ($input['username'] ?? ''))));
    $password = (string)($input['password'] ?? '');
    $userType = trim((string)($input['user_type'] ?? ''));

    if ($email === '' || $password === '' || $userType === '') {
        throw new Exception('All fields are required');
    }

    if ($userType !== 'cadet') {
        throw new Exception('Invalid user type. Only cadet login is allowed.');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Please enter a valid email address');
    }

    $pdo = getDBConnection();

    if (!$pdo) {
        throw new Exception('Database connection failed');
    }

    $stmt = $pdo->prepare("
        SELECT
            id,
            email,
            password,
            first_name,
            last_name,
            middle_name,
            course,
            platoon,
            company,
            profile_image,
            status
        FROM cadet_accounts
        WHERE email = ? AND is_archived = 0
        LIMIT 1
    ");
    $stmt->execute([$email]);
    $cadet = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$cadet) {
        throw new Exception('Invalid email or password');
    }

    $status = $cadet['status'] ?? 'approved';
    if ($status === 'pending') {
        throw new Exception('Your account is pending approval from admin');
    }
    if ($status === 'denied') {
        throw new Exception('Your account has been denied. Please contact admin');
    }
    if ($status !== 'approved') {
        throw new Exception('Your account is not approved yet');
    }

    if (!password_verify($password, $cadet['password'])) {
        throw new Exception('Invalid email or password');
    }

    try {
        $updateStmt = $pdo->prepare(
            "UPDATE cadet_accounts SET last_login = NOW() WHERE id = ? AND is_archived = 0"
        );
        $updateStmt->execute([$cadet['id']]);
    } catch (Exception $e) {
        error_log('Login last_login update warning: ' . $e->getMessage());
    }

    $token = bin2hex(random_bytes(32));

    sendResponse(true, 'Login successful', [
        'user' => [
            'id' => (int)$cadet['id'],
            'username' => $cadet['email'],
            'email' => $cadet['email'],
            'first_name' => $cadet['first_name'],
            'last_name' => $cadet['last_name'],
            'middle_name' => $cadet['middle_name'],
            'full_name' => buildFullName(
                $cadet['first_name'],
                $cadet['middle_name'] ?? '',
                $cadet['last_name']
            ),
            'course' => $cadet['course'] ?? '',
            'platoon' => $cadet['platoon'] ?? '',
            'company' => $cadet['company'] ?? '',
            'profile_image' => $cadet['profile_image'] ?? null,
            'status' => $status,
            'user_type' => 'cadet',
        ],
        'token' => $token,
    ]);
} catch (Exception $e) {
    sendResponse(false, $e->getMessage());
}

ob_end_flush();
?>
