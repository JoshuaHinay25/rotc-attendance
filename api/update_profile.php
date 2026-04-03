<?php
// api/update_profile.php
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

function normalizeNullableText($value) {
    if ($value === null) {
        return null;
    }

    $trimmed = trim((string)$value);
    return $trimmed === '' ? null : $trimmed;
}

function isValidDateString($value) {
    $date = DateTime::createFromFormat('Y-m-d', (string)$value);
    return $date && $date->format('Y-m-d') === (string)$value;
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

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$user_id = isset($input['user_id']) ? (int)$input['user_id'] : 0;
$user_type = trim((string)($input['user_type'] ?? 'cadet'));
$data = $input['data'] ?? null;

if ($user_id <= 0 || !is_array($data)) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

try {
    $pdo = getDBConnection();

    if (!$pdo) {
        throw new Exception('Database connection failed');
    }

    if ($user_type !== 'cadet') {
        echo json_encode(['success' => false, 'message' => 'Invalid user type']);
        exit();
    }

    if (!array_key_exists('present_address', $data) && array_key_exists('full_address', $data)) {
        $data['present_address'] = $data['full_address'];
    }
    if (!array_key_exists('permanent_address', $data) && array_key_exists('full_address', $data)) {
        $data['permanent_address'] = $data['full_address'];
    }

    $allowed_fields = [
        'first_name', 'last_name', 'middle_name', 'email',
        'gender', 'course', 'platoon', 'company', 'dob',
        'place_of_birth', 'cp_number', 'present_address', 'permanent_address',
        'mothers_name', 'fathers_name', 'emergency_name', 'emergency_address', 'emergency_cp',
    ];
    $required_fields = ['first_name', 'last_name', 'email', 'course', 'platoon', 'company', 'dob'];
    $optional_fields = [
        'middle_name', 'gender', 'place_of_birth', 'cp_number', 'present_address',
        'permanent_address', 'mothers_name', 'fathers_name', 'emergency_name',
        'emergency_address', 'emergency_cp',
    ];
    $allowed_genders = ['Male', 'Female'];
    $allowed_platoons = ['1', '2', '3'];
    $allowed_companies = [
        'Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot',
        'HQ', 'SPONSORS', 'MEDICS', 'MP',
    ];

    $updates = [];
    $params = [];
    $normalizedData = [];

    foreach ($allowed_fields as $field) {
        if (!array_key_exists($field, $data)) {
            continue;
        }

        $value = $data[$field];

        if ($field === 'email') {
            $value = strtolower(trim((string)$value));
            if ($value === '' || !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Please provide a valid email address');
            }
        } elseif ($field === 'dob') {
            $value = trim((string)$value);
            if ($value === '' || !isValidDateString($value)) {
                throw new Exception('Invalid date of birth format');
            }
        } elseif ($field === 'gender') {
            $value = normalizeNullableText($value);
            if ($value !== null && !in_array($value, $allowed_genders, true)) {
                throw new Exception('Invalid gender value');
            }
        } elseif ($field === 'platoon') {
            $value = trim((string)$value);
            if (!in_array($value, $allowed_platoons, true)) {
                throw new Exception('Invalid platoon value');
            }
        } elseif ($field === 'company') {
            $value = trim((string)$value);
            if (!in_array($value, $allowed_companies, true)) {
                throw new Exception('Invalid company value');
            }
        } elseif (in_array($field, $required_fields, true)) {
            $value = trim((string)$value);
            if ($value === '') {
                throw new Exception(ucwords(str_replace('_', ' ', $field)) . ' is required');
            }
        } elseif (in_array($field, $optional_fields, true)) {
            $value = normalizeNullableText($value);
        } else {
            $value = normalizeNullableText($value);
        }

        $normalizedData[$field] = $value;
        $updates[] = "{$field} = ?";
        $params[] = $value;
    }

    if (empty($updates)) {
        echo json_encode(['success' => false, 'message' => 'No fields to update']);
        exit();
    }

    if (array_key_exists('email', $normalizedData)) {
        $emailCheck = $pdo->prepare(
            'SELECT id FROM cadet_accounts WHERE email = ? AND id <> ? AND is_archived = 0 LIMIT 1'
        );
        $emailCheck->execute([$normalizedData['email'], $user_id]);

        if ($emailCheck->fetch(PDO::FETCH_ASSOC)) {
            throw new Exception('Email already exists');
        }
    }

    $updates[] = 'updated_at = NOW()';
    $params[] = $user_id;

    $sql = 'UPDATE cadet_accounts SET ' . implode(', ', $updates) . ' WHERE id = ? AND is_archived = 0';
    $stmt = $pdo->prepare($sql);

    if (!$stmt->execute($params)) {
        echo json_encode(['success' => false, 'message' => 'Failed to update profile']);
        exit();
    }

    $fetch_stmt = $pdo->prepare("
        SELECT
            id, email, first_name, last_name, middle_name,
            gender, course, platoon, company, dob, place_of_birth,
            cp_number, present_address, permanent_address, mothers_name,
            fathers_name, emergency_name, emergency_address, emergency_cp,
            profile_image, status, created_at, updated_at
        FROM cadet_accounts
        WHERE id = ? AND is_archived = 0
    ");
    $fetch_stmt->execute([$user_id]);
    $updated_user = $fetch_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$updated_user) {
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit();
    }

    echo json_encode([
        'success' => true,
        'message' => 'Profile updated successfully',
        'user' => [
            'id' => (int)$updated_user['id'],
            'username' => $updated_user['email'],
            'email' => $updated_user['email'],
            'first_name' => $updated_user['first_name'],
            'last_name' => $updated_user['last_name'],
            'middle_name' => $updated_user['middle_name'],
            'full_name' => buildFullName(
                $updated_user['first_name'],
                $updated_user['middle_name'] ?? '',
                $updated_user['last_name']
            ),
            'gender' => $updated_user['gender'],
            'course' => $updated_user['course'],
            'full_address' => buildLegacyCadetAddress(
                $updated_user['present_address'] ?? '',
                $updated_user['permanent_address'] ?? ''
            ),
            'present_address' => $updated_user['present_address'],
            'permanent_address' => $updated_user['permanent_address'],
            'platoon' => $updated_user['platoon'],
            'company' => $updated_user['company'],
            'dob' => formatReadableDate($updated_user['dob']),
            'dob_raw' => $updated_user['dob'],
            'place_of_birth' => $updated_user['place_of_birth'],
            'cp_number' => $updated_user['cp_number'],
            'mothers_name' => $updated_user['mothers_name'],
            'fathers_name' => $updated_user['fathers_name'],
            'emergency_name' => $updated_user['emergency_name'],
            'emergency_address' => $updated_user['emergency_address'],
            'emergency_cp' => $updated_user['emergency_cp'],
            'profile_image' => $updated_user['profile_image'],
            'status' => $updated_user['status'],
            'created_at' => $updated_user['created_at'],
            'updated_at' => $updated_user['updated_at'],
        ],
    ]);
} catch (Exception $e) {
    error_log('Update Profile Error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to update profile: ' . $e->getMessage(),
    ]);
}
?>
