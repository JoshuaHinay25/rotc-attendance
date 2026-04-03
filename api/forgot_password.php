<?php
// C:\xampp\htdocs\rotc\api\forgot_password.php

// Disable error display in production
error_reporting(0);
ini_set('display_errors', 0);

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// Load configuration
require_once __DIR__ . '/../config/database1.php';
require_once __DIR__ . '/../config/mail_config1.php'; // Create this file

// Load PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require_once __DIR__ . '/../vendor/autoload.php';

// Rate limiting using file-based storage (simple alternative to session)
function checkRateLimit($ip) {
    $limitFile = __DIR__ . '/../cache/rate_limits/' . md5($ip) . '.txt';
    $maxAttempts = 5;
    $timeWindow = 3600; // 1 hour
    
    // Create cache directory if not exists
    $cacheDir = __DIR__ . '/../cache/rate_limits/';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0755, true);
    }
    
    $attempts = 0;
    if (file_exists($limitFile)) {
        $data = json_decode(file_get_contents($limitFile), true);
        if ($data['timestamp'] > time() - $timeWindow) {
            $attempts = $data['attempts'];
        }
    }
    
    if ($attempts >= $maxAttempts) {
        return false;
    }
    
    // Update attempts
    file_put_contents($limitFile, json_encode([
        'attempts' => $attempts + 1,
        'timestamp' => time()
    ]));
    
    return true;
}

// Get client IP
$clientIP = $_SERVER['HTTP_CLIENT_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'];

// Check rate limit
if (!checkRateLimit($clientIP)) {
    http_response_code(429);
    echo json_encode([
        "success" => false,
        "message" => "Too many attempts. Please try again later."
    ]);
    exit;
}

// Get database connection
$pdo = getDBConnection();

if (!$pdo) {
    error_log("Database connection failed in forgot_password.php");
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Service unavailable. Please try again later."
    ]);
    exit;
}

// Get and validate input
$input = file_get_contents("php://input");
$data = json_decode($input);

if (json_last_error() !== JSON_ERROR_NONE || empty($data->email)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request. Please provide a valid email address."
    ]);
    exit;
}

$email = strtolower(trim($data->email));

// Basic email validation
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Please provide a valid email address."
    ]);
    exit;
}

try {
    // Check if email exists in cadet_accounts table and account is approved
    $query = "SELECT id, first_name, last_name FROM cadet_accounts WHERE email = ? AND status = 'approved' AND is_archived = 0";
    $stmt = $pdo->prepare($query);
    $stmt->execute([$email]);
    
    if ($stmt->rowCount() > 0) {
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $full_name = $user['first_name'] . ' ' . $user['last_name'];
        
        // Generate secure reset token
        $token = bin2hex(random_bytes(32));
        $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));
        
        // Create password reset tokens table if not exists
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
        
        // Begin transaction
        $pdo->beginTransaction();
        
        try {
            // Delete any existing tokens for this email
            $delete_stmt = $pdo->prepare("DELETE FROM password_reset_tokens WHERE email = ?");
            $delete_stmt->execute([$email]);
            
            // Insert new token
            $insert_stmt = $pdo->prepare("INSERT INTO password_reset_tokens (email, token, expires_at) VALUES (?, ?, ?)");
            $insert_stmt->execute([$email, $token, $expires_at]);
            
            $pdo->commit();
            
            // Create reset link
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
            $reset_link = $protocol . "://" . $_SERVER['HTTP_HOST'] . "/rotc/reset_password.php?token=" . $token;
            
            // Send email
            $mail = new PHPMailer(true);
            
            // Server settings
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USER;
            $mail->Password   = SMTP_PASS;
            $mail->SMTPSecure = SMTP_SECURE;
            $mail->Port       = SMTP_PORT;
            $mail->CharSet    = 'UTF-8';
            
            // Recipients
            $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
            $mail->addAddress($email, $full_name);
            $mail->addReplyTo(SMTP_REPLY_TO, SMTP_FROM_NAME);
            
            // Content
            $mail->isHTML(true);
            $mail->Subject = 'Password Reset Request - ROTC Attendance System';
            $mail->Body    = getEmailTemplate($full_name, $reset_link);
            $mail->AltBody = getPlainTextTemplate($full_name, $reset_link);
            
            $mail->send();
            
            // Log success (without sensitive data)
            error_log("Password reset email sent successfully to: $email");
            
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
    
    // Always return success (don't reveal if email exists)
    http_response_code(200);
    echo json_encode([
        "success" => true,
        "message" => "If your email exists in our system, you will receive password reset instructions."
    ]);
    
} catch (PDOException $e) {
    error_log("Database error in forgot_password.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "An error occurred. Please try again later."
    ]);
} catch (Exception $e) {
    error_log("Email error in forgot_password.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Unable to send email at this time. Please try again later."
    ]);
}

/**
 * Get HTML email template
 */
/**
 * Get HTML email template with smaller text sizes
 */
function getEmailTemplate($name, $link) {
    $year = date('Y');
    return <<<HTML
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <style>
            /* Reset styles */
            body, table, td, p, a {
                -webkit-text-size-adjust: 100%;
                -ms-text-size-adjust: 100%;
                margin: 0;
                padding: 0;
            }
            
            /* Email body */
            body {
                font-family: Arial, sans-serif;
                background-color: #f4f4f4;
                margin: 0;
                padding: 15px;
            }
            
            /* Container */
            .container {
                max-width: 500px;
                margin: 0 auto;
                background-color: #ffffff;
                border-radius: 8px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            }
            
            /* Header */
            .header {
                background-color: #1a365d;
                color: white;
                padding: 20px 15px;
                border-radius: 8px 8px 0 0;
                text-align: center;
            }
            
            .header h1 {
                font-size: 20px;
                margin: 0;
                color: white;
                font-weight: 600;
            }
            
            /* Content */
            .content {
                padding: 20px 18px;
            }
            
            h2 {
                font-size: 18px;
                color: #333333;
                margin-top: 0;
                margin-bottom: 12px;
                font-weight: 600;
            }
            
            p {
                font-size: 13px;
                line-height: 1.5;
                color: #555555;
                margin-bottom: 12px;
            }
            
            strong {
                font-weight: 600;
                color: #333333;
            }
            
            /* Button */
            .button {
                display: inline-block;
                padding: 10px 25px;
                background-color: #1a365d;
                color: white;
                text-decoration: none;
                border-radius: 5px;
                font-weight: 600;
                font-size: 13px;
                margin: 10px 0;
            }
            
            .button:hover {
                background-color: #2d4a7c;
            }
            
            /* Link box */
            .link-box {
                background-color: #f8f9fa;
                padding: 10px 12px;
                border-radius: 5px;
                word-break: break-all;
                font-size: 11px;
                color: #666666;
                margin: 12px 0;
                border: 1px solid #e9ecef;
            }
            
            /* Warning message */
            .warning {
                color: #dc3545;
                font-size: 12px;
                margin-top: 15px;
                padding: 8px 10px;
                background-color: #fff5f5;
                border-radius: 5px;
                border-left: 3px solid #dc3545;
            }
            
            /* List */
            ul {
                margin: 10px 0 15px;
                padding-left: 20px;
            }
            
            li {
                font-size: 12px;
                line-height: 1.5;
                color: #555555;
                margin-bottom: 5px;
            }
            
            /* Footer */
            .footer {
                padding: 15px;
                background-color: #f8f9fa;
                border-radius: 0 0 8px 8px;
                text-align: center;
                border-top: 1px solid #e9ecef;
            }
            
            .footer p {
                font-size: 11px;
                color: #888888;
                margin: 3px 0;
                line-height: 1.4;
            }
            
            /* Divider */
            hr {
                border: none;
                border-top: 1px solid #e9ecef;
                margin: 20px 0;
            }
            
            /* Small text */
            .small-text {
                font-size: 11px;
                color: #888888;
            }
            
            h3 {
                font-size: 15px;
                color: #333333;
                margin: 15px 0 8px;
                font-weight: 600;
            }
            
            /* Mobile styles (even smaller) */
            @media screen and (max-width: 480px) {
                body {
                    padding: 10px;
                }
                
                .header h1 {
                    font-size: 18px;
                }
                
                h2 {
                    font-size: 16px;
                }
                
                p {
                    font-size: 12px;
                }
                
                .button {
                    font-size: 12px;
                    padding: 8px 20px;
                }
                
                .link-box {
                    font-size: 10px;
                }
                
                .warning {
                    font-size: 11px;
                }
                
                li {
                    font-size: 11px;
                }
                
                .footer p {
                    font-size: 10px;
                }
                
                h3 {
                    font-size: 14px;
                }
            }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h1>ROTC Attendance System</h1>
            </div>
            
            <div class="content">
                <h2>Password Reset Request</h2>
                <p>Hello <strong>$name</strong>,</p>
                <p>We received a request to reset your password. Click the button below to create a new password. This link will expire in <strong>1 hour</strong>.</p>
                
                <div style="text-align: center;">
                    <a href="$link" class="button">Reset Password</a>
                </div>
                
                <p>If the button doesn't work, copy this link:</p>
                <div class="link-box">$link</div>
                
                <div class="warning">
                    <strong>⚠️ Important:</strong> If you didn't request this, please ignore this email.
                </div>
                
                <hr>
                
                <h3>Security Tips:</h3>
                <ul>
                    <li>Never share your password</li>
                    <li>Use a strong, unique password</li>
                    <li>Enable two-factor authentication</li>
                </ul>
            </div>
            
            <div class="footer">
                <p>&copy; $year ROTC Attendance System</p>
                <p class="small-text">This is an automated message</p>
            </div>
        </div>
    </body>
    </html>
    HTML;
}

/**
 * Get plain text email template
 */
function getPlainTextTemplate($name, $link) {
    return "Hello $name,\n\n" .
           "We received a request to reset your password for your ROTC Attendance System account.\n\n" .
           "Click this link to reset your password: $link\n\n" .
           "This link will expire in 1 hour.\n\n" .
           "If you didn't request this password reset, please ignore this email.\n\n" .
           "Security Tips:\n" .
           "- Never share your password with anyone\n" .
           "- Use a strong, unique password\n" .
           "- Enable two-factor authentication if available\n\n" .
           "© " . date('Y') . " ROTC Attendance System";
}
?>
