<?php
// includes/mail_helper.php
require_once __DIR__ . '/../config/mail_config.php';
require_once __DIR__ . '/../PHPMailer/src/Exception.php';
require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Send password reset email to admin
 * 
 * @param string $to Recipient email
 * @param string $username Recipient username
 * @param string $resetLink Password reset link
 * @return array ['success' => bool, 'message' => string]
 */
function sendPasswordResetEmail($to, $username, $resetLink) {
    $mail = new PHPMailer(true);
    $response = ['success' => false, 'message' => ''];
    
    try {
        // Server settings
        if (MAIL_DEBUG) {
            $mail->SMTPDebug = SMTP::DEBUG_SERVER; // Enable verbose debug output
        } else {
            $mail->SMTPDebug = SMTP::DEBUG_OFF; // Disable debug output
        }
        
        $mail->isSMTP();                                      // Send using SMTP
        $mail->Host       = MAIL_HOST;                        // Set the SMTP server to send through
        $mail->SMTPAuth   = true;                             // Enable SMTP authentication
        $mail->Username   = MAIL_USERNAME;                    // SMTP username
        $mail->Password   = MAIL_PASSWORD;                    // SMTP password
        $mail->SMTPSecure = MAIL_ENCRYPTION;                  // Enable TLS encryption
        $mail->Port       = MAIL_PORT;                        // TCP port to connect to

        // Recipients
        $mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
        $mail->addAddress($to, $username);                    // Add a recipient
        $mail->addReplyTo(MAIL_REPLY_TO, MAIL_FROM_NAME);     // Reply-to address

        // Content
        $mail->isHTML(true);                                   // Set email format to HTML
        $mail->Subject = 'Password Reset Request - ROTC Attendance System (Admin)';
        
        // Current year for copyright
        $currentYear = date('Y');
        
        // HTML Email Body
        $mail->Body = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Password Reset</title>
            <style>
                * {
                    margin: 0;
                    padding: 0;
                    box-sizing: border-box;
                }
                body {
                    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
                    line-height: 1.6;
                    background-color: #f5f5f5;
                }
                .container {
                    max-width: 600px;
                    margin: 20px auto;
                    background: white;
                    border-radius: 10px;
                    overflow: hidden;
                    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
                }
                .header {
                    background: linear-gradient(135deg, #1e3c72, #2a5298);
                    color: white;
                    padding: 30px;
                    text-align: center;
                }
                .header h1 {
                    font-size: 28px;
                    margin-bottom: 10px;
                }
                .header h2 {
                    font-size: 18px;
                    font-weight: 300;
                    opacity: 0.9;
                }
                .content {
                    padding: 40px 30px;
                    background: white;
                }
                .content h3 {
                    color: #333;
                    margin-bottom: 20px;
                    font-size: 22px;
                }
                .content p {
                    color: #666;
                    margin-bottom: 15px;
                    font-size: 16px;
                }
                .button-container {
                    text-align: center;
                    margin: 30px 0;
                }
                .button {
                    display: inline-block;
                    padding: 14px 35px;
                    background: linear-gradient(135deg, #1e3c72, #2a5298);
                    color: white;
                    text-decoration: none;
                    border-radius: 50px;
                    font-weight: 600;
                    font-size: 16px;
                    letter-spacing: 0.5px;
                    box-shadow: 0 4px 10px rgba(30, 60, 114, 0.3);
                    transition: transform 0.3s ease;
                }
                .button:hover {
                    transform: translateY(-2px);
                }
                .link-info {
                    background: #f8f9fa;
                    padding: 20px;
                    border-radius: 8px;
                    margin: 20px 0;
                }
                .link-info p {
                    margin-bottom: 10px;
                    font-size: 14px;
                }
                .reset-link {
                    word-break: break-all;
                    color: #1e3c72;
                    font-family: monospace;
                    font-size: 14px;
                    padding: 10px;
                    background: white;
                    border: 1px solid #ddd;
                    border-radius: 5px;
                }
                .warning {
                    background: #fff3cd;
                    border-left: 4px solid #ffc107;
                    padding: 15px;
                    margin: 20px 0;
                    border-radius: 5px;
                }
                .warning p {
                    color: #856404;
                    margin-bottom: 0;
                    font-size: 14px;
                }
                .footer {
                    background: #f8f9fa;
                    padding: 20px 30px;
                    text-align: center;
                    border-top: 1px solid #eee;
                }
                .footer p {
                    color: #999;
                    font-size: 13px;
                    margin-bottom: 5px;
                }
                .footer .unit {
                    color: #666;
                    font-weight: 600;
                    font-size: 14px;
                }
                @media only screen and (max-width: 600px) {
                    .container {
                        margin: 10px;
                        width: auto;
                    }
                    .content {
                        padding: 20px;
                    }
                }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>ROTC Attendance System</h1>
                    <h2>Admin Portal - Password Reset</h2>
                </div>
                
                <div class='content'>
                    <h3>Hello, " . htmlspecialchars($username) . "!</h3>
                    
                    <p>We received a request to reset the password for your admin account. Don't worry, we're here to help you get back into your account securely.</p>
                    
                    <div class='button-container'>
                        <a href='" . $resetLink . "' class='button'>Reset Your Password</a>
                    </div>
                    
                    <div class='link-info'>
                        <p><strong>📋 Link Details:</strong></p>
                        <p>• This link will expire in <strong>1 hour</strong></p>
                        <p>• For security, this link can only be used once</p>
                        <p>• If you didn't request this, you can safely ignore this email</p>
                    </div>
                    
                    <p><strong>Can't click the button?</strong> Copy and paste this link into your browser:</p>
                    <div class='reset-link'>" . $resetLink . "</div>
                    
                    <div class='warning'>
                        <p><strong>⚠️ Security Notice:</strong> Never share this link with anyone. Our staff will never ask for your password or this reset link.</p>
                    </div>
                    
                    <p>If you didn't request a password reset, please contact our support team immediately as someone may be trying to access your account.</p>
                </div>
                
                <div class='footer'>
                    <p class='unit'>BISU BALILIHAN ROTC 'BLACKNIGHT' UNIT</p>
                    <p>&copy; " . $currentYear . " ROTC Attendance System. All rights reserved.</p>
                    <p>This is an automated message, please do not reply to this email.</p>
                </div>
            </div>
        </body>
        </html>
        ";
        
        // Plain text alternative for email clients that don't support HTML
        $mail->AltBody = "Hello $username,\n\n" .
                        "We received a request to reset your admin account password.\n\n" .
                        "Click this link to reset your password: $resetLink\n\n" .
                        "This link will expire in 1 hour and can only be used once.\n\n" .
                        "If you didn't request this, please ignore this email or contact support.\n\n" .
                        "BISU BALILIHAN ROTC 'BLACKNIGHT' UNIT\n" .
                        "ROTC Attendance System";
        
        $mail->send();
        $response['success'] = true;
        $response['message'] = 'Email sent successfully';
        
    } catch (Exception $e) {
        $response['success'] = false;
        $response['message'] = "Mailer Error: " . $mail->ErrorInfo;
        error_log("PHPMailer Error: " . $mail->ErrorInfo);
    }
    
    return $response;
}

/**
 * Send test email to verify configuration
 * 
 * @param string $testEmail Email address to send test to
 * @return array ['success' => bool, 'message' => string]
 */
function sendTestEmail($testEmail) {
    $testLink = "http://" . $_SERVER['HTTP_HOST'] . "/reset_password_admin.php?token=test-token-123&type=admin";
    return sendPasswordResetEmail($testEmail, 'Test User', $testLink);
}

/**
 * Get email configuration status
 * 
 * @return array
 */
function getMailConfigStatus() {
    $status = [
        'host' => MAIL_HOST,
        'port' => MAIL_PORT,
        'encryption' => MAIL_ENCRYPTION,
        'from_address' => MAIL_FROM_ADDRESS,
        'from_name' => MAIL_FROM_NAME,
        'username_set' => !empty(MAIL_USERNAME),
        'password_set' => !empty(MAIL_PASSWORD),
        'debug_mode' => MAIL_DEBUG
    ];
    
    return $status;
}
?>