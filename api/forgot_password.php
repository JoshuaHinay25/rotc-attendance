<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

require_once 'config/database.php';

// Get posted data
$data = json_decode(file_get_contents("php://input"));

if (
    !empty($data->email)
) {
    $email = mysqli_real_escape_string($conn, $data->email);
    
    // Check if email exists in cadets table
    $query = "SELECT id, username, first_name, last_name FROM cadets WHERE email = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $user_id = $user['id'];
        $full_name = $user['first_name'] . ' ' . $user['last_name'];
        
        // Generate reset token
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
        
        // Delete any existing tokens for this user
        $delete_query = "DELETE FROM password_resets WHERE user_id = ? AND user_type = 'cadet'";
        $delete_stmt = $conn->prepare($delete_query);
        $delete_stmt->bind_param("i", $user_id);
        $delete_stmt->execute();
        $delete_stmt->close();
        
        // Insert new token
        $insert_query = "INSERT INTO password_resets (user_id, user_type, token, expires_at) VALUES (?, 'cadet', ?, ?)";
        $insert_stmt = $conn->prepare($insert_query);
        $insert_stmt->bind_param("iss", $user_id, $token, $expires);
        
        if ($insert_stmt->execute()) {
            // Send email with reset link
            $reset_link = "http://192.168.1.33/rotc/reset_password.php?token=" . $token;
            
            // Email configuration
            $to = $email;
            $subject = "ROTC Password Reset Request";
            
            $message = "
            <html>
            <head>
                <title>Password Reset</title>
            </head>
            <body>
                <h2>Password Reset Request</h2>
                <p>Dear $full_name,</p>
                <p>We received a request to reset your password for your ROTC account.</p>
                <p>Click the link below to reset your password:</p>
                <p><a href='$reset_link'>$reset_link</a></p>
                <p>This link will expire in 1 hour.</p>
                <p>If you didn't request this, please ignore this email.</p>
                <br>
                <p>Best regards,</p>
                <p>ROTC System</p>
            </body>
            </html>
            ";
            
            // For email headers
            $headers = "MIME-Version: 1.0" . "\r\n";
            $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
            $headers .= 'From: noreply@rotc-system.com' . "\r\n";
            
            // Send email (you might need to configure your server's mail settings)
            if (mail($to, $subject, $message, $headers)) {
                http_response_code(200);
                echo json_encode(array(
                    "success" => true,
                    "message" => "Password reset instructions have been sent to your email."
                ));
            } else {
                // For development, return success even if email fails
                http_response_code(200);
                echo json_encode(array(
                    "success" => true,
                    "message" => "Reset link: $reset_link (DEV MODE - Email would be sent in production)"
                ));
            }
        } else {
            http_response_code(500);
            echo json_encode(array(
                "success" => false,
                "message" => "Unable to generate reset token."
            ));
        }
        
        $insert_stmt->close();
    } else {
        // For security, don't reveal if email exists or not
        http_response_code(200);
        echo json_encode(array(
            "success" => true,
            "message" => "If the email exists in our system, you will receive reset instructions."
        ));
    }
    
    $stmt->close();
} else {
    http_response_code(400);
    echo json_encode(array(
        "success" => false,
        "message" => "Email is required."
    ));
}

$conn->close();
?>