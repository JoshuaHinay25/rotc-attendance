<?php
// test_officers.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

error_reporting(E_ALL);
ini_set('display_errors', 1);

$response = [
    'success' => false,
    'tests' => []
];

try {
    // Test 1: Check if database.php exists and loads
    $dbPath = '../config/database.php';
    $response['tests'][] = [
        'name' => 'Database file exists',
        'passed' => file_exists($dbPath),
        'details' => file_exists($dbPath) ? 'Found' : 'Not found at: ' . realpath('../config')
    ];
    
    if (!file_exists($dbPath)) {
        throw new Exception('Database configuration file not found');
    }
    
    // Test 2: Include database file
    require_once $dbPath;
    $response['tests'][] = [
        'name' => 'Database file loaded',
        'passed' => true,
        'details' => 'Successfully loaded'
    ];
    
    // Test 3: Check if $pdo exists
    $response['tests'][] = [
        'name' => 'PDO connection exists',
        'passed' => isset($pdo),
        'details' => isset($pdo) ? 'Connected' : 'Not connected'
    ];
    
    if (!isset($pdo)) {
        throw new Exception('PDO connection not established');
    }
    
    // Test 4: Check if officers table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'officers'");
    $tableExists = $stmt->rowCount() > 0;
    $response['tests'][] = [
        'name' => 'Officers table exists',
        'passed' => $tableExists,
        'details' => $tableExists ? 'Found' : 'Not found'
    ];
    
    // Test 5: Check table structure
    if ($tableExists) {
        $stmt = $pdo->query("DESCRIBE officers");
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $response['tests'][] = [
            'name' => 'Table structure',
            'passed' => true,
            'details' => 'Columns: ' . implode(', ', $columns)
        ];
        
        // Test 6: Count records
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM officers");
        $count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        $response['tests'][] = [
            'name' => 'Record count',
            'passed' => true,
            'details' => "$count total records"
        ];
        
        // Test 7: Check for is_archived column
        $stmt = $pdo->query("SHOW COLUMNS FROM officers LIKE 'is_archived'");
        $hasArchived = $stmt->rowCount() > 0;
        $response['tests'][] = [
            'name' => 'is_archived column',
            'passed' => $hasArchived,
            'details' => $hasArchived ? 'Exists' : 'Missing - will use fallback'
        ];
        
        // Test 8: Try to fetch active officers
        if ($hasArchived) {
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM officers WHERE is_archived = FALSE");
        } else {
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM officers");
        }
        $activeCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        $response['tests'][] = [
            'name' => 'Active officers',
            'passed' => true,
            'details' => "$activeCount active officers"
        ];
        
        // Test 9: Fetch sample officer
        $stmt = $pdo->query("SELECT id, name, rank FROM officers LIMIT 1");
        $sample = $stmt->fetch(PDO::FETCH_ASSOC);
        $response['tests'][] = [
            'name' => 'Sample data',
            'passed' => $sample !== false,
            'details' => $sample ? 'Found: ' . json_encode($sample) : 'No data'
        ];
    }
    
    $response['success'] = true;
    $response['message'] = 'All tests completed';
    
} catch (Exception $e) {
    $response['message'] = 'Test failed: ' . $e->getMessage();
    $response['error'] = [
        'message' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ];
}

echo json_encode($response, JSON_PRETTY_PRINT);
?>