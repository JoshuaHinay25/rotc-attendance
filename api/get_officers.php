<?php
// get_officers.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Enable error reporting for debugging (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    // Include database configuration
    require_once '../config/database.php';
    
    if (!isset($pdo)) {
        throw new Exception('Database connection not established');
    }
    
    // Check if officers table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'officers'");
    if ($tableCheck->rowCount() == 0) {
        throw new Exception('Officers table does not exist');
    }
    
    // Get all active officers, ordered by order_number and then name
    $query = "
        SELECT 
            id,
            profile_picture,
            name,
            `rank`,
            `class`,
            position,
            contact_number,
            facebook_name,
            facebook_link,
            email,
            date_commissioned,
            specialization,
            bio,
            order_number,
            status,
            created_at,
            updated_at
        FROM officers 
        WHERE (is_archived = FALSE OR is_archived IS NULL)
        ORDER BY 
            COALESCE(order_number, 999999) ASC, 
            name ASC
    ";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute();
    
    $officers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Process each officer to ensure proper data types
    foreach ($officers as &$officer) {
        // Convert empty strings to null for optional fields
        $optionalFields = ['profile_picture', 'facebook_link', 'email', 'specialization', 'bio'];
        foreach ($optionalFields as $field) {
            if (isset($officer[$field]) && $officer[$field] === '') {
                $officer[$field] = null;
            }
        }
        
        // Ensure numeric fields are proper integers
        if (isset($officer['id'])) {
            $officer['id'] = (int)$officer['id'];
        }
        if (isset($officer['order_number'])) {
            $officer['order_number'] = (int)$officer['order_number'];
        }
    }
    
    echo json_encode([
        'success' => true,
        'officers' => $officers,
        'count' => count($officers),
        'message' => 'Officers retrieved successfully'
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage(),
        'error_code' => $e->getCode(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ]);
}
?>