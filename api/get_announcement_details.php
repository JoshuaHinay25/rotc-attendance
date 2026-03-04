<?php
// api/get_announcement_details.php

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once '../config/database.php';

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only accept GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

$announcement_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
$user_type = isset($_GET['user_type']) ? $_GET['user_type'] : null;

if (!$announcement_id) {
    echo json_encode(['success' => false, 'message' => 'Announcement ID required']);
    exit();
}

try {
    // Get announcement details
    $sql = "
        SELECT 
            a.*,
            ad.full_name as creator_name
        FROM announcements a
        LEFT JOIN admins ad ON a.created_by = ad.id
        WHERE a.id = ?
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$announcement_id]);
    $announcement = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$announcement) {
        echo json_encode(['success' => false, 'message' => 'Announcement not found']);
        exit();
    }
    
    // Check if announcement is expired
    $now = new DateTime();
    $expires_at = new DateTime($announcement['expires_at']);
    $is_expired = $now > $expires_at;
    
    // Log read if user is viewing (only if not expired)
    if ($user_id > 0 && $user_type && $announcement['status'] === 'published' && !$is_expired) {
        // Check if already logged
        $check_stmt = $pdo->prepare("
            SELECT id FROM announcement_read_logs 
            WHERE announcement_id = ? AND user_id = ? AND user_type = ?
        ");
        $check_stmt->execute([$announcement_id, $user_id, $user_type]);
        
        if (!$check_stmt->fetch()) {
            // Log the read
            $log_stmt = $pdo->prepare("
                INSERT INTO announcement_read_logs 
                (announcement_id, user_id, user_type, read_at, ip_address) 
                VALUES (?, ?, ?, NOW(), ?)
            ");
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $log_stmt->execute([$announcement_id, $user_id, $user_type, $ip]);
        }
    }
    
    // Get read statistics
    $stats_stmt = $pdo->prepare("
        SELECT 
            COUNT(CASE WHEN user_type = 'cadet' THEN 1 END) as cadets_read,
            COUNT(CASE WHEN user_type = 'mp' THEN 1 END) as mp_read,
            COUNT(*) as total_read
        FROM announcement_read_logs 
        WHERE announcement_id = ?
    ");
    $stats_stmt->execute([$announcement_id]);
    $read_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Format announcement data
    $announcement_date = new DateTime($announcement['announcement_date']);
    $announcement_time = new DateTime($announcement['announcement_time']);
    $end_time = new DateTime($announcement['end_time']);
    
    // Format time properly
    $time_formatted = $announcement_time->format('g:i A') . ' - ' . $end_time->format('g:i A');
    
    $formatted_announcement = [
        'id' => intval($announcement['id']),
        'title' => $announcement['title'],
        'content' => $announcement['content'],
        'announcement_date' => $announcement['announcement_date'],
        'date_formatted' => $announcement_date->format('F j, Y'),
        'announcement_time' => $announcement['announcement_time'],
        'end_time' => $announcement['end_time'],
        'time_formatted' => $time_formatted,
        'location' => $announcement['location'] ?? '',
        'dress_code' => $announcement['dress_code'] ?? '',
        'notes' => $announcement['notes'] ?? '',
        'target_audience' => $announcement['target_audience'],
        'priority' => $announcement['priority'],
        'status' => $is_expired ? 'expired' : $announcement['status'],
        'created_by_name' => $announcement['creator_name'] ?? 'Admin',
        'created_at' => $announcement['created_at'],
        'published_at' => $announcement['published_at'],
        'expires_at' => $announcement['expires_at'],
        'is_expired' => $is_expired,
        'read_stats' => [
            'cadets' => intval($read_stats['cadets_read'] ?? 0),
            'mp' => intval($read_stats['mp_read'] ?? 0),
            'total' => intval($read_stats['total_read'] ?? 0)
        ]
    ];
    
    echo json_encode([
        'success' => true,
        'announcement' => $formatted_announcement
    ]);
    
} catch (Exception $e) {
    error_log("Get Announcement Details Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to fetch announcement details: ' . $e->getMessage()
    ]);
}
?>