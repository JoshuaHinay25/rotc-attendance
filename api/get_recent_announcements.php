<?php
// api/get_recent_announcements.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once '../config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

$user_type = isset($_GET['user_type']) ? $_GET['user_type'] : null;
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

try {
    $where_clauses = ["a.status = 'published'", "a.announcement_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)"];
    $params = [];
    
    // Filter by target audience based on user type
    if ($user_type === 'cadet') {
        $where_clauses[] = "(a.target_audience IN ('all', 'cadets', 'both'))";
    } elseif ($user_type === 'mp') {
        $where_clauses[] = "(a.target_audience IN ('all', 'mp', 'both'))";
    }
    
    $where_sql = 'WHERE ' . implode(' AND ', $where_clauses);
    
    // Get recent announcements with read status if user_id provided
    if ($user_id > 0 && $user_type) {
        $sql = "
            SELECT 
                a.*,
                ad.full_name as creator_name,
                CASE 
                    WHEN arl.id IS NOT NULL THEN 1 
                    ELSE 0 
                END as is_read
            FROM announcements a
            LEFT JOIN admins ad ON a.created_by = ad.id
            LEFT JOIN announcement_read_logs arl ON a.id = arl.announcement_id 
                AND arl.user_id = ? AND arl.user_type = ?
            $where_sql
            ORDER BY 
                CASE a.priority
                    WHEN 'urgent' THEN 1
                    WHEN 'high' THEN 2
                    WHEN 'medium' THEN 3
                    WHEN 'low' THEN 4
                END,
                a.announcement_date DESC,
                a.announcement_time DESC
            LIMIT 5
        ";
        array_unshift($params, $user_id, $user_type);
    } else {
        $sql = "
            SELECT 
                a.*,
                ad.full_name as creator_name
            FROM announcements a
            LEFT JOIN admins ad ON a.created_by = ad.id
            $where_sql
            ORDER BY 
                CASE a.priority
                    WHEN 'urgent' THEN 1
                    WHEN 'high' THEN 2
                    WHEN 'medium' THEN 3
                    WHEN 'low' THEN 4
                END,
                a.announcement_date DESC,
                a.announcement_time DESC
            LIMIT 5
        ";
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $formatted_announcements = [];
    foreach ($announcements as $ann) {
        $announcement_date = new DateTime($ann['announcement_date']);
        $announcement_time = new DateTime($ann['announcement_time']);
        $end_time = new DateTime($ann['end_time']);
        
        $formatted = [
            'id' => intval($ann['id']),
            'title' => $ann['title'],
            'content' => substr($ann['content'], 0, 100) . (strlen($ann['content']) > 100 ? '...' : ''),
            'announcement_date' => $ann['announcement_date'],
            'date_formatted' => $announcement_date->format('F j, Y'),
            'time_formatted' => $announcement_time->format('g:i A') . ' - ' . $end_time->format('g:i A'),
            'location' => $ann['location'] ?? '',
            'dress_code' => $ann['dress_code'] ?? '',
            'priority' => $ann['priority'],
            'created_by_name' => $ann['creator_name'] ?? 'Admin',
        ];
        
        if (isset($ann['is_read'])) {
            $formatted['is_read'] = (bool)$ann['is_read'];
        }
        
        $formatted_announcements[] = $formatted;
    }
    
    echo json_encode([
        'success' => true,
        'announcements' => $formatted_announcements
    ]);
    
} catch (Exception $e) {
    error_log("Get Recent Announcements Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to fetch recent announcements',
        'announcements' => []
    ]);
}
?>