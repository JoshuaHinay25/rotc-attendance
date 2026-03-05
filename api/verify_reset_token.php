<?php
// C:\xampp\htdocs\rotc\api\verify_reset_token.php

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET");
header("Access-Control-Max-Age: 3600");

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

if (!isset($_GET['token'])) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Token is required"
    ]);
    exit;
}

$token = $_GET['token'];

try {
    $query = "SELECT email, expires_at, used FROM password_reset_tokens WHERE token = ?";
    $stmt = $pdo->prepare($query);
    $stmt->execute([$token]);
    
    if ($stmt->rowCount() > 0) {
        $reset = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Check if token is already used
        if ($reset['used'] == 1) {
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
        
        if ($now <= $expires) {
            http_response_code(200);
            echo json_encode([
                "success" => true,
                "message" => "Token is valid",
                "email" => $reset['email']
            ]);
        } else {
            http_response_code(400);
            echo json_encode([
                "success" => false,
                "message" => "Token has expired"
            ]);
        }
    } else {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Invalid token"
        ]);
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Database error occurred"
    ]);
}
?>