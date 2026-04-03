<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
header('Content-Type: application/json');

$userId = $_GET['user_id'] ?? null;
$userType = $_GET['user_type'] ?? null;
$status = $_GET['status'] ?? null;

if (!$userId || !$userType) {
    echo json_encode(['success' => false, 'message' => 'Missing user information', 'excuses' => []]);
    exit;
}

try {
    if ($userType === 'cadet') {
        $sql = "SELECT ce.*, ca.first_name, ca.last_name, 
                CONCAT(ca.first_name, ' ', ca.last_name) as full_name
                FROM cadet_excuses ce
                JOIN cadet_accounts ca ON ce.cadet_id = ca.id AND ca.is_archived = 0
                WHERE ce.cadet_id = ? AND (ce.is_archived IS NULL OR ce.is_archived = FALSE)";
        $params = [$userId];
        
        if ($status && $status !== 'all') {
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
                    $excuse['attachment_paths'] = [$excuse['attachment_path']];
                    $excuse['attachment_count'] = 1;
                }
            } else {
                $excuse['attachment_paths'] = [];
                $excuse['attachment_count'] = 0;
            }
        }
    } else {
        $sql = "SELECT me.*, ma.first_name, ma.last_name,
                CONCAT(ma.first_name, ' ', ma.last_name) as full_name
                FROM mp_excuses me
                JOIN mp_accounts ma ON me.mp_id = ma.id
                WHERE me.mp_id = ? AND (me.is_archived IS NULL OR me.is_archived = FALSE)";
        $params = [$userId];
        
        if ($status && $status !== 'all') {
            $sql .= " AND me.status = ?";
            $params[] = $status;
        }
        
        $sql .= " ORDER BY me.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $excuses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    echo json_encode([
        'success' => true,
        'excuses' => $excuses
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage(), 'excuses' => []]);
}
?>
