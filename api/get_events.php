<?php
// api/get_events.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once '../config/database.php';
require_once '../includes/event_attendance_api_helper.php';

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

// Get optional filters
$filter_type = isset($_GET['type']) ? $_GET['type'] : 'all'; // upcoming, past, all
$cadet_id = isset($_GET['cadet_id']) ? intval($_GET['cadet_id']) : 0;

try {
    $where_clauses = ["e.deleted_at IS NULL", "e.status != 'cancelled'"];
    $params = [];
    
    // Filter by type
    $now = date('Y-m-d H:i:s');
    
    if ($filter_type === 'upcoming') {
        // Events that haven't started yet or are ongoing
        $where_clauses[] = "CONCAT(e.event_date, ' ', e.end_time) >= ?";
        $params[] = $now;
    } elseif ($filter_type === 'past') {
        // Events that have ended
        $where_clauses[] = "CONCAT(e.event_date, ' ', e.end_time) < ?";
        $params[] = $now;
    }
    
    $where_sql = 'WHERE ' . implode(' AND ', $where_clauses);
    
    // Get events with attendance stats if cadet_id provided
    if ($cadet_id > 0) {
        $sql = "
            SELECT 
                e.*,
                a.full_name as creator_name,
                eas.id as attendance_summary_id,
                eas.check_in_time,
                eas.check_in_status,
                eas.is_late_check_in,
                eas.check_out_time,
                eas.check_out_status,
                eas.is_early_check_out,
                eas.remarks,
                eas.total_duration_minutes,
                CASE 
                    WHEN e.status = 'cancelled' THEN 'cancelled'
                    WHEN NOW() < CONCAT(e.event_date, ' ', e.start_time) THEN 'upcoming'
                    WHEN NOW() BETWEEN CONCAT(e.event_date, ' ', e.start_time) AND
                        CASE
                            WHEN e.end_time >= e.start_time THEN CONCAT(e.event_date, ' ', e.end_time)
                            ELSE DATE_ADD(CONCAT(e.event_date, ' ', e.end_time), INTERVAL 1 DAY)
                        END THEN 'ongoing'
                    ELSE 'ended'
                END as event_state
            FROM events e
            LEFT JOIN admins a ON e.created_by = a.id
            LEFT JOIN event_attendance_summary eas ON e.id = eas.event_id AND eas.cadet_id = ?
            $where_sql
            ORDER BY 
                CASE 
                    WHEN e.status = 'ongoing' THEN 1
                    WHEN CONCAT(e.event_date, ' ', e.start_time) > NOW() THEN 2
                    ELSE 3
                END,
                e.event_date ASC,
                e.start_time ASC
        ";
        array_unshift($params, $cadet_id);
    } else {
        $sql = "
            SELECT 
                e.*,
                a.full_name as creator_name
            FROM events e
            LEFT JOIN admins a ON e.created_by = a.id
            $where_sql
            ORDER BY 
                e.event_date DESC,
                e.start_time DESC
        ";
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format events for Flutter app
    $formatted_events = [];
    foreach ($events as $event) {
        // Format date and time
        $event_date = new DateTime($event['event_date']);
        $start_time = new DateTime($event['start_time']);
        $end_time = new DateTime($event['end_time']);
        
        // Create formatted strings
        $formatted_event = [
            'id' => intval($event['id']),
            'event_name' => $event['event_name'],
            'description' => $event['description'] ?? '',
            'event_date' => $event['event_date'],
            'date_formatted' => $event_date->format('F j, Y'),
            'start_time' => $event['start_time'],
            'end_time' => $event['end_time'],
            'time_formatted' => $start_time->format('g:i A') . ' - ' . $end_time->format('g:i A'),
            'location' => $event['location'] ?? 'TBA',
            'status' => $event['status'],
            'check_out_enabled' => (bool)$event['check_out_enabled'],
            'has_qr_in' => !empty($event['qr_in_path']),
            'has_qr_out' => !empty($event['qr_out_path']),
            'created_by' => $event['creator_name'] ?? 'Unknown',
            'created_at' => $event['created_at'],
        ];
        
        // Add attendance data if available
        if ($cadet_id > 0) {
            $formatted_event['user_attendance'] = buildCadetAttendancePayloadForApi($event);
            $formatted_event['event_state'] = $event['event_state'] ?? $event['status'];
        }
        
        $formatted_events[] = $formatted_event;
    }
    
    echo json_encode([
        'success' => true,
        'events' => $formatted_events,
        'count' => count($formatted_events)
    ]);
    
} catch (Exception $e) {
    error_log("Get Events Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to fetch events',
        'error' => $e->getMessage()
    ]);
}
?>
