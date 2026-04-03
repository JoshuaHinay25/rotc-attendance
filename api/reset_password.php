<?php
// C:\xampp\htdocs\rotc\api\reset_password.php

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

require_once __DIR__ . '/../config/database1.php';

$pdo = getDBConnection();

if (!$pdo) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}

$data = json_decode(file_get_contents("php://input"));

if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid JSON format"
    ]);
    exit;
}

if (empty($data->token) || empty($data->new_password)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Token and new password are required"
    ]);
    exit;
}

$token = $data->token;
$raw_password = (string)$data->new_password;
if (strlen($raw_password) < 8) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Password must be at least 8 characters"
    ]);
    exit;
}

$new_password = password_hash($raw_password, PASSWORD_DEFAULT);

try {
    // Begin transaction
    $pdo->beginTransaction();
    
    // Verify token and lock row for update
    $query = "SELECT email, expires_at, used FROM password_reset_tokens WHERE token = ? FOR UPDATE";
    $stmt = $pdo->prepare($query);
    $stmt->execute([$token]);
    
    if ($stmt->rowCount() == 0) {
        $pdo->rollBack();
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Invalid token"
        ]);
        exit;
    }
    
    $reset = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Check if token is already used
    if ($reset['used'] == 1) {
        $pdo->rollBack();
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Token has already been used"
        ]);
        exit;
    }
    
    // Check if token is expired
    $expires = strtotime($reset['expires_at']);
    $now = time();
    
    if ($now > $expires) {
        $pdo->rollBack();
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Token has expired"
        ]);
        exit;
    }
    
    $email = $reset['email'];
    
    // Update password in cadet_accounts
    $update_query = "UPDATE cadet_accounts SET password = ? WHERE email = ? AND is_archived = 0";
    $update_stmt = $pdo->prepare($update_query);
    $update_result = $update_stmt->execute([$new_password, $email]);
    
    if (!$update_result || $update_stmt->rowCount() === 0) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode([
            "success" => false,
            "message" => "Failed to update password"
        ]);
        exit;
    }
    
    // Mark token as used
    $used_query = "UPDATE password_reset_tokens SET used = 1 WHERE token = ?";
    $used_stmt = $pdo->prepare($used_query);
    $used_result = $used_stmt->execute([$token]);
    
    if (!$used_result) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode([
            "success" => false,
            "message" => "Failed to update token status"
        ]);
        exit;
    }
    
    // Commit transaction
    $pdo->commit();
    
    http_response_code(200);
    echo json_encode([
        "success" => true,
        "message" => "Password has been reset successfully. You can now login with your new password."
    ]);
    
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Database error in reset_password.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Database error occurred"
    ]);
}
?>
