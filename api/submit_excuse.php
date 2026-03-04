<?php
// api/submit_excuse.php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
header('Content-Type: application/json');

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Invalid JSON input']);
    exit;
}

// Extract fields with proper validation
$cadet_id = isset($input['cadet_id']) ? intval($input['cadet_id']) : null;
$excuse_type = isset($input['excuse_type']) ? trim($input['excuse_type']) : null;
$reason = isset($input['reason']) ? trim($input['reason']) : null;
$event_id = isset($input['event_id']) ? intval($input['event_id']) : null;
$attachment_path = isset($input['attachment_path']) ? $input['attachment_path'] : null;

// Validate required fields
if (!$cadet_id || !$excuse_type || !$reason || !$event_id) {
    echo json_encode([
        'success' => false, 
        'message' => 'Missing required fields',
        'received' => $input
    ]);
    exit;
}

// Validate attachment
if (!$attachment_path) {
    echo json_encode([
        'success' => false,
        'message' => 'Attachment is required'
    ]);
    exit;
}

try {
    $pdo->beginTransaction();
    
    $sql = "INSERT INTO cadet_excuses 
            (cadet_id, excuse_type, reason, event_id, attachment_path, status, created_at) 
            VALUES (?, ?, ?, ?, ?, 'pending', NOW())";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $cadet_id, 
        $excuse_type, 
        $reason, 
        $event_id, 
        $attachment_path
    ]);
    
    $excuse_id = $pdo->lastInsertId();
    
    $pdo->commit();
    
    // Parse attachment paths to count images
    $attachments = json_decode($attachment_path, true);
    $attachment_count = is_array($attachments) ? count($attachments) : 1;
    
    echo json_encode([
        'success' => true,
        'message' => 'Excuse submitted successfully with ' . $attachment_count . ' attachment(s)',
        'excuse_id' => $excuse_id,
        'attachment_count' => $attachment_count
    ]);
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false, 
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>