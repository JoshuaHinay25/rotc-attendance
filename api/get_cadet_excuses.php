<?php
// api/get_cadet_excuses.php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
header('Content-Type: application/json');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

$cadet_id = isset($_GET['cadet_id']) ? intval($_GET['cadet_id']) : 0;
$status = isset($_GET['status']) ? $_GET['status'] : null;

if (!$cadet_id) {
    echo json_encode([
        'success' => false, 
        'message' => 'Missing cadet ID', 
        'excuses' => []
    ]);
    exit;
}

try {
    $sql = "SELECT 
                ce.*, 
                ca.first_name, 
                ca.last_name, 
                ca.middle_name,
                ca.email as username,
                ca.email,
                ca.platoon, 
                ca.company, 
                ca.course,
                CONCAT(ca.first_name, ' ', ca.last_name) as full_name,
                e.id as event_id,
                e.event_name,
                e.event_date,
                COALESCE(a.full_name, '') as reviewed_by
            FROM cadet_excuses ce
            JOIN cadet_accounts ca ON ce.cadet_id = ca.id AND ca.is_archived = 0
            LEFT JOIN events e ON ce.event_id = e.id
            LEFT JOIN admins a ON ce.reviewed_by = a.id
            WHERE ce.cadet_id = ? AND (ce.is_archived IS NULL OR ce.is_archived = 0)";
    
    $params = [$cadet_id];
    
    if ($status && $status !== 'all' && $status !== '') {
        $sql .= " AND ce.status = ?";
        $params[] = $status;
    }
    
    $sql .= " ORDER BY ce.created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $excuses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Parse attachment_path JSON for each excuse
    foreach ($excuses as &$excuse) {
        if (isset($excuse['attachment_path'])) {
            $attachments = json_decode($excuse['attachment_path'], true);
            if (is_array($attachments)) {
                $excuse['attachment_paths'] = $attachments;
                $excuse['attachment_count'] = count($attachments);
            } else {
                // Backward compatibility for single attachment
                $excuse['attachment_paths'] = [$excuse['attachment_path']];
                $excuse['attachment_count'] = 1;
            }
        } else {
            $excuse['attachment_paths'] = [];
            $excuse['attachment_count'] = 0;
        }
    }
    
    echo json_encode([
        'success' => true,
        'excuses' => $excuses,
        'count' => count($excuses)
    ]);
    
} catch (Exception $e) {
    error_log("Database error: " . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'message' => 'Database error: ' . $e->getMessage(),
        'excuses' => []
    ]);
}
?>
