<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET");
header("Access-Control-Max-Age: 3600");

require_once 'config/database.php';

if (isset($_GET['token'])) {
    $token = mysqli_real_escape_string($conn, $_GET['token']);
    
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
            http_response_code(200);
            echo json_encode(array(
                "success" => true,
                "message" => "Token is valid",
                "user_id" => $reset['user_id'],
                "user_type" => $reset['user_type']
            ));
        } else {
            http_response_code(400);
            echo json_encode(array(
                "success" => false,
                "message" => "Token has expired"
            ));
        }
    } else {
        http_response_code(400);
        echo json_encode(array(
            "success" => false,
            "message" => "Invalid token"
        ));
    }
    
    $stmt->close();
} else {
    http_response_code(400);
    echo json_encode(array(
        "success" => false,
        "message" => "Token is required"
    ));
}

$conn->close();
?>