<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

require_once 'config/database.php';

$data = json_decode(file_get_contents("php://input"));

if (
    !empty($data->token) &&
    !empty($data->new_password)
) {
    $token = mysqli_real_escape_string($conn, $data->token);
    $new_password = password_hash($data->new_password, PASSWORD_DEFAULT);
    
    // Verify token
    $query = "SELECT user_id, user_type, expires_at FROM password_resets WHERE token = ? AND used = 0";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $reset = $result->fetch_assoc();
        $expires = strtotime($reset['expires_at']);
        $now = time();
        
        if ($now <= $expires) {
            $user_id = $reset['user_id'];
            $user_type = $reset['user_type'];
            
            // Update password in appropriate table
            if ($user_type == 'cadet') {
                $update_query = "UPDATE cadets SET password = ? WHERE id = ?";
            } else {
                $update_query = "UPDATE mp_users SET password = ? WHERE id = ?";
            }
            
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bind_param("si", $new_password, $user_id);
            
            if ($update_stmt->execute()) {
                // Mark token as used
                $used_query = "UPDATE password_resets SET used = 1 WHERE token = ?";
                $used_stmt = $conn->prepare($used_query);
                $used_stmt->bind_param("s", $token);
                $used_stmt->execute();
                $used_stmt->close();
                
                http_response_code(200);
                echo json_encode(array(
                    "success" => true,
                    "message" => "Password has been reset successfully."
                ));
            } else {
                http_response_code(500);
                echo json_encode(array(
                    "success" => false,
                    "message" => "Unable to update password."
                ));
            }
            
            $update_stmt->close();
        } else {
            http_response_code(400);
            echo json_encode(array(
                "success" => false,
                "message" => "Token has expired."
            ));
        }
    } else {
        http_response_code(400);
        echo json_encode(array(
            "success" => false,
            "message" => "Invalid token."
        ));
    }
    
    $stmt->close();
} else {
    http_response_code(400);
    echo json_encode(array(
        "success" => false,
        "message" => "Token and new password are required."
    ));
}

$conn->close();
?>