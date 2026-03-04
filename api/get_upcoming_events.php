<?php
// api/get_upcoming_events.php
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

try {
    $now = date('Y-m-d H:i:s');
    
    $sql = "
        SELECT 
            e.*,
            CASE 
                WHEN NOW() < CONCAT(e.event_date, ' ', e.start_time) THEN 'upcoming'
                WHEN NOW() BETWEEN CONCAT(e.event_date, ' ', e.start_time) AND 
                    CASE 
                        WHEN e.end_time >= e.start_time THEN CONCAT(e.event_date, ' ', e.end_time)
                        ELSE DATE_ADD(CONCAT(e.event_date, ' ', e.end_time), INTERVAL 1 DAY)
                    END THEN 'ongoing'
                ELSE 'ended'
            END as event_state
        FROM events e
        WHERE e.deleted_at IS NULL 
        AND e.status != 'cancelled'
        AND CASE 
            WHEN e.end_time >= e.start_time THEN CONCAT(e.event_date, ' ', e.end_time)
            ELSE DATE_ADD(CONCAT(e.event_date, ' ', e.end_time), INTERVAL 1 DAY)
        END >= ?
        ORDER BY 
            CASE 
                WHEN e.status = 'ongoing' THEN 1
                WHEN CONCAT(e.event_date, ' ', e.start_time) > NOW() THEN 2
                ELSE 3
            END,
            e.event_date ASC,
            e.start_time ASC
        LIMIT 5
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$now]);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $formatted_events = [];
    foreach ($events as $event) {
        $event_date = new DateTime($event['event_date']);
        $start_time = new DateTime($event['start_time']);
        $end_time = new DateTime($event['end_time']);
        
        $formatted_events[] = [
            'id' => intval($event['id']),
            'event_name' => $event['event_name'],
            'event_date' => $event['event_date'],
            'date_formatted' => $event_date->format('F j, Y'),
            'start_time' => $event['start_time'],
            'end_time' => $event['end_time'],
            'time_formatted' => $start_time->format('g:i A') . ' - ' . $end_time->format('g:i A'),
            'location' => $event['location'] ?? 'TBA',
            'status' => $event['status'],
            'event_state' => $event['event_state'],
        ];
    }
    
    echo json_encode([
        'success' => true,
        'events' => $formatted_events
    ]);
    
} catch (Exception $e) {
    error_log("Get Upcoming Events Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to fetch upcoming events',
        'events' => []
    ]);
}
?>