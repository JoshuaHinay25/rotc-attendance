<?php
// config/database1.php
// Database configuration and connection

// Database configuration
define('DB_HOST', 'localhost:3306');
define('DB_NAME', 'rotc_attendance1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Keep API-generated attendance timestamps in Manila time.
date_default_timezone_set('Asia/Manila');

// Create global PDO connection variable
$pdo = null;
// Create global MySQLi connection variable (for backward compatibility)
$conn = null;

try {
    // Create PDO connection
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . DB_CHARSET,
        PDO::ATTR_TIMEOUT => 5
    ];
    
    // Create global $pdo variable
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    $pdo->exec("SET time_zone = '+08:00'");
    
    // Also create MySQLi connection for compatibility with existing code
    $hostParts = explode(':', DB_HOST);
    $host = $hostParts[0];
    $port = isset($hostParts[1]) ? (int)$hostParts[1] : 3306;
    
    $conn = new mysqli($host, DB_USER, DB_PASS, DB_NAME, $port);
    
    if ($conn->connect_error) {
        error_log("MySQLi Connection Error: " . $conn->connect_error);
        $conn = null;
    } else {
        $conn->set_charset(DB_CHARSET);
        $conn->query("SET time_zone = '+08:00'");
    }
    
} catch (PDOException $e) {
    error_log("Database Connection Error: " . $e->getMessage());
    
    // Try MySQLi as fallback for PDO
    try {
        $hostParts = explode(':', DB_HOST);
        $host = $hostParts[0];
        $port = isset($hostParts[1]) ? (int)$hostParts[1] : 3306;
        
        $conn = new mysqli($host, DB_USER, DB_PASS, DB_NAME, $port);
        
        if ($conn->connect_error) {
            error_log("MySQLi Connection Error: " . $conn->connect_error);
            $conn = null;
        } else {
            $conn->set_charset(DB_CHARSET);
            $conn->query("SET time_zone = '+08:00'");
        }
    } catch (Exception $ex) {
        error_log("Fallback MySQLi Connection Error: " . $ex->getMessage());
        $conn = null;
    }
}

/**
 * Get database connection using PDO
 * @return PDO|null
 */
function getDBConnection() {
    global $pdo;
    
    if (!isset($pdo) || $pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . DB_CHARSET,
                PDO::ATTR_TIMEOUT => 5
            ];
            
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            $pdo->exec("SET time_zone = '+08:00'");
            return $pdo;
            
        } catch (PDOException $e) {
            error_log("Database Connection Error in function: " . $e->getMessage());
            return null;
        }
    }
    
    return $pdo;
}

/**
 * Get MySQLi connection (for backward compatibility)
 * @return mysqli|null
 */
function getMysqliConnection() {
    global $conn;
    
    if (!isset($conn) || $conn === null || $conn->connect_error) {
        try {
            $hostParts = explode(':', DB_HOST);
            $host = $hostParts[0];
            $port = isset($hostParts[1]) ? (int)$hostParts[1] : 3306;
            
            $conn = new mysqli($host, DB_USER, DB_PASS, DB_NAME, $port);
            
            if ($conn->connect_error) {
                error_log("MySQLi Connection Error in function: " . $conn->connect_error);
                return null;
            }
            
            $conn->set_charset(DB_CHARSET);
            $conn->query("SET time_zone = '+08:00'");
            return $conn;
            
        } catch (Exception $e) {
            error_log("MySQLi Connection Error in function: " . $e->getMessage());
            return null;
        }
    }
    
    return $conn;
}

// Test connection immediately to ensure $pdo and $conn are set
if (!isset($pdo) || $pdo === null) {
    $pdo = getDBConnection();
}

if (!isset($conn) || $conn === null || (isset($conn->connect_error) && $conn->connect_error)) {
    $conn = getMysqliConnection();
}

/**
 * Alternative connection method using mysqli (maintained for backward compatibility)
 * @return mysqli
 * @throws Exception
 */
function getMysqliConnectionLegacy() {
    try {
        // Parse host and port
        $hostParts = explode(':', DB_HOST);
        $host = $hostParts[0];
        $port = isset($hostParts[1]) ? (int)$hostParts[1] : 3307;
        
        $mysqli = new mysqli($host, DB_USER, DB_PASS, DB_NAME, $port);
        
        if ($mysqli->connect_error) {
            throw new Exception("Connection failed: " . $mysqli->connect_error);
        }
        
        $mysqli->set_charset(DB_CHARSET);
        $mysqli->query("SET time_zone = '+08:00'");
        return $mysqli;
        
    } catch (Exception $e) {
        error_log("MySQLi Connection Error: " . $e->getMessage());
        throw new Exception("Database connection failed. Please try again later.");
    }
}

/**
 * Test database connection
 * @return array
 */
function testDBConnection() {
    $result = [
        'success' => false,
        'message' => '',
        'details' => []
    ];
    
    try {
        // Test PDO connection
        $pdo = getDBConnection();
        $pdo->query("SELECT 1");
        
        // Get MySQL version
        $version = $pdo->query("SELECT VERSION() as version")->fetch();
        
        // Test MySQLi connection
        $mysqli = getMysqliConnection();
        $mysqliWorking = ($mysqli !== null && !$mysqli->connect_error);
        
        $result['success'] = true;
        $result['message'] = 'Database connection successful';
        $result['details'] = [
            'host' => DB_HOST,
            'database' => DB_NAME,
            'mysql_version' => $version['version'],
            'pdo_drivers' => PDO::getAvailableDrivers(),
            'pdo_connection' => 'OK',
            'mysqli_connection' => $mysqliWorking ? 'OK' : 'Failed',
            'connection_type' => 'PDO + MySQLi'
        ];
        
    } catch (PDOException $e) {
        $result['message'] = 'PDO Connection failed: ' . $e->getMessage();
        $result['details']['pdo_error'] = $e->getMessage();
        
        // Try mysqli as fallback
        try {
            $mysqli = getMysqliConnection();
            if ($mysqli && !$mysqli->connect_error) {
                $result['success'] = true;
                $result['message'] = 'Database connection successful (using MySQLi only)';
                $result['details']['connection_type'] = 'MySQLi';
                $result['details']['mysqli_connection'] = 'OK';
            } else {
                $result['details']['mysqli_error'] = $mysqli ? $mysqli->connect_error : 'Connection failed';
            }
        } catch (Exception $mysqliError) {
            $result['details']['mysqli_error'] = $mysqliError->getMessage();
        }
    }
    
    return $result;
}

/**
 * Sanitize input data
 * @param string $data
 * @return string
 */
function sanitize_input($data) {
    if ($data === null || $data === '') {
        return '';
    }
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Generate a secure random token
 * @param int $length
 * @return string
 */
function generateToken($length = 32) {
    return bin2hex(random_bytes($length));
}

/**
 * Check if tables exist
 * @param PDO $pdo
 * @return array
 */
function checkTables($pdo) {
    $requiredTables = ['cadet_accounts', 'mp_accounts', 'admins'];
    $existingTables = [];
    $missingTables = [];
    
    try {
        $stmt = $pdo->query("SHOW TABLES");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($requiredTables as $table) {
            if (in_array($table, $tables)) {
                $existingTables[] = $table;
            } else {
                $missingTables[] = $table;
            }
        }
        
        return [
            'existing' => $existingTables,
            'missing' => $missingTables
        ];
        
    } catch (PDOException $e) {
        error_log("Error checking tables: " . $e->getMessage());
        return [
            'existing' => [],
            'missing' => $requiredTables,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Execute a query using MySQLi (for backward compatibility)
 * @param string $sql
 * @param string $types
 * @param array $params
 * @return mixed
 */
function executeQuery($sql, $types = '', $params = []) {
    global $conn;
    
    $mysqli = getMysqliConnection();
    if (!$mysqli) {
        error_log("No database connection available");
        return false;
    }
    
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        error_log("Prepare failed: " . $mysqli->error);
        return false;
    }
    
    if (!empty($types) && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    if (!$stmt->execute()) {
        error_log("Execute failed: " . $stmt->error);
        return false;
    }
    
    return $stmt;
}

// Initialize connection status for debugging (optional)
$db_status = [
    'pdo' => ($pdo !== null) ? 'Connected' : 'Failed',
    'mysqli' => ($conn !== null && !$conn->connect_error) ? 'Connected' : 'Failed'
];

// Log connection status (optional, comment out in production)
// error_log("Database Connection Status: PDO: {$db_status['pdo']}, MySQLi: {$db_status['mysqli']}");
?>
