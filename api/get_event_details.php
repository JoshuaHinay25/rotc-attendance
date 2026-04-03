<?php
// api/get_event_details.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once '../config/database.php';
require_once '../includes/event_attendance_api_helper.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

$event_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$cadet_id = isset($_GET['cadet_id']) ? intval($_GET['cadet_id']) : 0;

if (!$event_id) {
    echo json_encode(['success' => false, 'message' => 'Event ID required']);
    exit();
}

try {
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
            WHERE e.id = ? AND e.deleted_at IS NULL
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$cadet_id, $event_id]);
    } else {
        $sql = "
            SELECT 
                e.*,
                a.full_name as creator_name,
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
            WHERE e.id = ? AND e.deleted_at IS NULL
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$event_id]);
    }
    
    $event = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$event) {
        echo json_encode(['success' => false, 'message' => 'Event not found']);
        exit();
    }
    
    // Format event data
    $event_date = new DateTime($event['event_date']);
    $start_time = new DateTime($event['start_time']);
    $end_time = new DateTime($event['end_time']);
    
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
        'event_state' => $event['event_state'] ?? $event['status'],
        'check_out_enabled' => (bool)$event['check_out_enabled'],
        'qr_in_path' => $event['qr_in_path'] ? '../assets/qrcodes/events/' . $event['qr_in_path'] : null,
        'qr_out_path' => $event['qr_out_path'] ? '../assets/qrcodes/events/' . $event['qr_out_path'] : null,
        'created_by' => $event['creator_name'] ?? 'Unknown',
        'created_at' => $event['created_at'],
    ];
    
    // Add attendance data if available
    if ($cadet_id > 0) {
        $formatted_event['user_attendance'] = buildCadetAttendancePayloadForApi($event);
    }
    
    echo json_encode([
        'success' => true,
        'event' => $formatted_event
    ]);
    
} catch (Exception $e) {
    error_log("Get Event Details Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to fetch event details'
    ]);
}
?>
