<?php
// logout.php
session_start();

// Check if it's a POST request (for security)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (isset($_POST['csrf_token']) && isset($_SESSION['csrf_token']) && 
        hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        
        // Log the logout activity (optional)
        if (isset($_SESSION['admin_id'])) {
            try {
                require_once 'config/database.php';
                $stmt = $pdo->prepare("INSERT INTO admin_activity_logs (admin_id, action, details, ip_address, user_agent) VALUES (?, 'logout', 'User logged out', ?, ?)");
                $stmt->execute([$_SESSION['admin_id'], $_SERVER['REMOTE_ADDR'] ?? '', $_SERVER['HTTP_USER_AGENT'] ?? '']);
            } catch (Exception $e) {
                // Silently fail
            }
        }
        
        // Clear all session variables
        $_SESSION = array();
        
        // Destroy the session cookie
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time()-3600, '/');
        }
        
        // Destroy the session
        session_destroy();
        
        // Redirect to login page with success message
        header('Location: login.php?success=' . urlencode('You have been successfully logged out.'));
        exit();
    } else {
        // Invalid CSRF token
        header('Location: login.php?error=' . urlencode('Invalid logout request.'));
        exit();
    }
} else {
    // Not a POST request - redirect to login
    header('Location: login.php');
    exit();
}
?>