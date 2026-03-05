<?php
// C:\xampp\htdocs\rotc\api\forgot_password.php

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// Load database configuration
require_once __DIR__ . '/../config/database1.php';

// Get database connection
$pdo = getDBConnection();

if (!$pdo) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}

// Get posted data
$input = file_get_contents("php://input");
$data = json_decode($input);

if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid JSON format"
    ]);
    exit;
}

if (empty($data->email)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Email is required"
    ]);
    exit;
}

$email = trim($data->email);

try {
    // Check if email exists in cadet_accounts table and account is approved
    $query = "SELECT id, username, first_name, last_name, email FROM cadet_accounts WHERE email = ? AND status = 'approved'";
    $stmt = $pdo->prepare($query);
    $stmt->execute([$email]);
    
    if ($stmt->rowCount() > 0) {
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $user_id = $user['id'];
        $full_name = $user['first_name'] . ' ' . $user['last_name'];
        
        // Generate reset token using your existing generateToken function
        $token = generateToken(32);
        $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));
        
        // Check if password_reset_tokens table exists, if not create it
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS password_reset_tokens (
                id INT AUTO_INCREMENT PRIMARY KEY,
                email VARCHAR(100) NOT NULL,
                token VARCHAR(255) NOT NULL,
                expires_at DATETIME NOT NULL,
                used TINYINT DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_token (token),
                INDEX idx_email (email),
                INDEX idx_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        } catch (PDOException $e) {
            // Table might already exist, continue
        }
        
        // Delete any existing tokens for this email
        $delete_query = "DELETE FROM password_reset_tokens WHERE email = ?";
        $delete_stmt = $pdo->prepare($delete_query);
        $delete_stmt->execute([$email]);
        
        // Insert new token
        $insert_query = "INSERT INTO password_reset_tokens (email, token, expires_at) VALUES (?, ?, ?)";
        $insert_stmt = $pdo->prepare($insert_query);
        
        if ($insert_stmt->execute([$email, $token, $expires_at])) {
            // Create reset link
            $reset_link = "http://" . $_SERVER['HTTP_HOST'] . "/rotc/reset_password.php?token=" . $token;
            
            // For development, return the reset link directly
            // In production, you would send an email here
            
            http_response_code(200);
            echo json_encode([
                "success" => true,
                "message" => "Password reset instructions have been sent to your email.",
                "reset_link" => $reset_link, // Remove this in production
                "debug" => "Token generated for user: " . $user['username']
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                "success" => false,
                "message" => "Failed to generate reset token"
            ]);
        }
    } else {
        // For security, don't reveal if email exists or not
        http_response_code(200);
        echo json_encode([
            "success" => true,
            "message" => "If the email exists in our system, you will receive reset instructions."
        ]);
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Database error occurred",
        "debug" => $e->getMessage()
    ]);
}
?>