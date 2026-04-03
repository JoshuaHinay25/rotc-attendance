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
    
    // Function to get rank abbreviation (matching officers.php)
    function getRankAbbreviation($rank) {
        $rank_abbreviations = [
            // Cadet ranks
            'Cadet Second Lieutenant' => 'CDT 2LT',
            'Cadet First Lieutenant' => 'CDT 1LT',
            'Cadet Captain' => 'CDT CPT',
            'Cadet Major' => 'CDT MAJ',
            'Cadet Lieutenant Colonel' => 'CDT LTC',
            'Cadet Colonel' => 'CDT COL',
            // Enlisted ranks
            'Private' => 'PVT',
            'Private First Class' => 'PFC',
            'Corporal' => 'CPL',
            'Sergeant' => 'SGT',
            'Technical Sergeant' => 'TSG',
            'Master Sergeant' => 'MSG',
            'Senior Master Sergeant' => 'SMS',
            'Chief Master Sergeant' => 'CMS',
            // Officer ranks
            'Second Lieutenant' => '2LT',
            'First Lieutenant' => '1LT',
            '2nd Lieutenant' => '2LT', 
            '1st Lieutenant' => '1LT',
            'Captain' => 'CPT',
            'Major' => 'MAJ',
            'Lieutenant Colonel' => 'LTC',
            'Colonel' => 'COL',
            'Brigadier General' => 'BGEN',
            'Major General' => 'MGEN',
            'Lieutenant General' => 'LTGEN',
            'General' => 'GEN',
        ];
        
        return isset($rank_abbreviations[$rank]) ? $rank_abbreviations[$rank] : $rank;
    }
    
    // Function to format officer name with rank abbreviation (matching officers.php)
    function formatOfficerName($name, $rank, $class) {
        $rank_abbr = getRankAbbreviation($rank);
        $name_parts = explode(' ', trim($name));
        
        if (count($name_parts) >= 3) {
            $firstname = $name_parts[0];
            $middlename = $name_parts[1];
            $lastname = implode(' ', array_slice($name_parts, 2));
            $middle_initial = strtoupper(substr($middlename, 0, 1)) . '.';
            $formatted_name = $firstname . ' ' . $middle_initial . ' ' . $lastname;
        } elseif (count($name_parts) == 2) {
            $firstname = $name_parts[0];
            $lastname = $name_parts[1];
            $formatted_name = $firstname . ' ' . $lastname;
        } else {
            $formatted_name = $name;
        }

        if (!empty($rank_abbr)) {
            $formatted_name = trim($rank_abbr . ' ' . $formatted_name);
        }
        
        if (!empty($class)) {
            $class_abbr = str_replace(
                ['PA(RET)','PA','(Inf) PA','PA(RES)','1st Class', '2nd Class', '3rd Class', '4th Class', '4rth Class', '5th Class'], 
                ['PA(RET)','PA','(Inf) PA','PA(RES)','1CL', '2CL', '3CL', '4CL', '4CL', '5CL'], 
                $class
            );
            $formatted_name .= !empty($rank_abbr) ? ', ' . $class_abbr : ' ' . $class_abbr;
        }
        
        return trim($formatted_name);
    }
    
    // Get the base URL for images - FIXED for Flutter
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    
    // IMPORTANT: This constructs the correct URL for your Flutter app
    // Remove /api from the path if present and add the correct base
    $script_name = $_SERVER['SCRIPT_NAME']; // /rotc_navigator/api/get_officers.php
    $base_path = str_replace('/api/get_officers.php', '', $script_name);
    $base_url = $protocol . '://' . $host . $base_path; // http://localhost/rotc_navigator
    
    // Get all active officers (not archived)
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
            updated_at,
            is_archived
        FROM officers 
        WHERE is_archived = 0 OR is_archived IS NULL
        ORDER BY 
            COALESCE(order_number, 999999) ASC, 
            name ASC
    ";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute();
    
    $officers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get total count for stats
    $stats_query = "
        SELECT 
            COUNT(CASE WHEN (is_archived = 0 OR is_archived IS NULL) THEN 1 END) as total_active,
            COUNT(CASE WHEN is_archived = 1 THEN 1 END) as total_archived
        FROM officers
    ";
    $stats_stmt = $pdo->query($stats_query);
    $stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Process each officer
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
        if (isset($officer['is_archived'])) {
            $officer['is_archived'] = (bool)$officer['is_archived'];
        }
        
        // FORMATTED NAME FOR DISPLAY - This matches what officers.php shows
        $officer['formatted_name'] = formatOfficerName(
            $officer['name'], 
            $officer['rank'], 
            $officer['class'] ?? ''
        );
        
        // PROFILE PICTURE URL - FIXED for Flutter
        // Your Flutter app uses: '${ApiService.baseUrl.replaceAll('/api', '')}/uploads/officers/$profilePicture'
        if ($officer['profile_picture']) {
            // This matches exactly what your Flutter app expects
            $officer['profile_picture_url'] = $base_url . '/uploads/officers/' . $officer['profile_picture'];
            
            // Also keep the original profile_picture field for backward compatibility
            // But ensure it's just the filename
            $officer['profile_picture'] = $officer['profile_picture'];
        } else {
            $officer['profile_picture_url'] = null;
        }
        
        // Add rank abbreviation separately
        $officer['rank_abbreviation'] = getRankAbbreviation($officer['rank']);
        
        // Format date for display if needed
        if ($officer['date_commissioned']) {
            $officer['date_commissioned_formatted'] = date('F j, Y', strtotime($officer['date_commissioned']));
        }
    }
    
    // Prepare the response - SIMPLE and CLEAN like your original
    $response = [
        'success' => true,
        'officers' => $officers,
        'count' => count($officers),
        'stats' => [
            'total_active' => (int)($stats['total_active'] ?? 0),
            'total_archived' => (int)($stats['total_archived'] ?? 0),
        ],
        'message' => 'Officers retrieved successfully'
    ];
    
    echo json_encode($response);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ]);
}
?>
