<?php
// check_email.php
require_once 'config/database.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    $email = sanitize_input($_POST['email']);
    $response = ['valid' => true, 'message' => ''];
    
    // Validate email format
    if (!validate_email($email)) {
        $response['valid'] = false;
        $response['message'] = 'Invalid email format';
        echo json_encode($response);
        exit();
    }
    
    // Extract domain
    $domain = substr(strrchr($email, "@"), 1);
    
    // Check if domain has MX records
    if (!checkdnsrr($domain, 'MX') && !checkdnsrr($domain, 'A')) {
        $response['valid'] = false;
        $response['message'] = 'Email domain does not appear to be valid';
        echo json_encode($response);
        exit();
    }
    
    // Check if email already exists in database
    try {
        $stmt = $pdo->prepare("SELECT id FROM admins WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->rowCount() > 0) {
            $response['valid'] = false;
            $response['message'] = 'Email already registered';
            echo json_encode($response);
            exit();
        }
    } catch (PDOException $e) {
        error_log("Email check error: " . $e->getMessage());
    }
    
    // Check if email is from allowed domains (optional)
    $allowed_domains = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'bisu.edu.ph'];
    if (!in_array($domain, $allowed_domains)) {
        // This is optional - you can enable if you want to restrict domains
        // $response['valid'] = false;
        // $response['message'] = 'Please use an email from: ' . implode(', ', $allowed_domains);
        // echo json_encode($response);
        // exit();
    }
    
    echo json_encode($response);
} else {
    echo json_encode(['valid' => false, 'message' => 'Invalid request']);
}
?>