<?php
// api/qr_scan.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once '../config/database1.php';
require_once '../includes/event_status_helper.php';
require_once '../includes/qr_attendance_helper.php';

function getApiEventTimeWindow($event_date, $start_time, $end_time): array {
    $start_timestamp = strtotime($event_date . ' ' . $start_time);
    $end_timestamp = strtotime($event_date . ' ' . $end_time);

    if ($end_timestamp <= $start_timestamp) {
        $end_timestamp = strtotime('+1 day', $end_timestamp);
    }

    return [
        'start' => $start_timestamp,
        'end' => $end_timestamp
    ];
}

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

// Get POST data
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request data']);
    exit();
}

$cadet_id = isset($input['cadet_id']) ? intval($input['cadet_id']) : 0;
$qr_data = isset($input['qr_data']) ? trim($input['qr_data']) : '';

if (!$cadet_id || !$qr_data) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

try {
    // Parse QR data
    $qr_info = parseEventQRData($qr_data);
    
    if (!$qr_info['valid']) {
        echo json_encode(['success' => false, 'message' => $qr_info['error']]);
        exit();
    }
    
    $event_id = $qr_info['event_id'];
    $qr_type = $qr_info['qr_type']; // 'in' or 'out'
    
    // Check if event exists and is valid
    $stmt = $pdo->prepare("
        SELECT e.*, 
               CASE 
                   WHEN e.status = 'cancelled' THEN 'cancelled'
                   WHEN e.deleted_at IS NOT NULL THEN 'deleted'
                   WHEN NOW() < TIMESTAMP(e.event_date, e.start_time) THEN 'not_started'
                   WHEN NOW() > TIMESTAMP(e.event_date, e.end_time) AND e.end_time >= e.start_time THEN 'ended'
                   WHEN NOW() > DATE_ADD(TIMESTAMP(e.event_date, e.end_time), INTERVAL 1 DAY) AND e.end_time < e.start_time THEN 'ended'
                   ELSE 'active'
               END as event_state
        FROM events e
        WHERE e.id = ? AND e.deleted_at IS NULL
    ");
    $stmt->execute([$event_id]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$event) {
        echo json_encode(['success' => false, 'message' => 'Event not found']);
        exit();
    }
    
    // Check event state
    if ($event['event_state'] === 'cancelled') {
        echo json_encode(['success' => false, 'message' => 'This event has been cancelled']);
        exit();
    }
    
    if ($event['event_state'] === 'deleted') {
        echo json_encode(['success' => false, 'message' => 'Event no longer exists']);
        exit();
    }

    $qr_payload = $qr_info['data'] ?? [];
    $late_threshold = getEventLateThresholdMinutes($event, isset($qr_payload['late_threshold']) ? (int)$qr_payload['late_threshold'] : 30);
    $early_checkin_minutes = getEventEarlyCheckinMinutes($event, isset($qr_payload['early_checkin_minutes']) ? (int)$qr_payload['early_checkin_minutes'] : 60);
    $event_window = getApiEventTimeWindow($event['event_date'], $event['start_time'], $event['end_time']);
    $allowed_checkin_start = $event_window['start'] - ($early_checkin_minutes * 60);
    $now_timestamp = time();

    if ($qr_type === 'in') {
        if ($now_timestamp < $allowed_checkin_start) {
            $minutes_until = max(1, (int)ceil(($allowed_checkin_start - $now_timestamp) / 60));
            echo json_encode([
                'success' => false,
                'message' => "Check-in is not allowed yet. It opens {$early_checkin_minutes} minutes before the event starts. Please try again in {$minutes_until} minute(s)."
            ]);
            exit();
        }

        if (($event['status'] ?? '') === 'completed' || $now_timestamp >= $event_window['end']) {
            echo json_encode(['success' => false, 'message' => 'Event has already ended. Check-in is no longer allowed.']);
            exit();
        }
    }

    // Check if check-out is enabled for this event
    if ($qr_type === 'out' && !$event['check_out_enabled']) {
        echo json_encode(['success' => false, 'message' => 'Check-out is not enabled for this event']);
        exit();
    }

    if ($qr_type === 'out') {
        $grace_period_end = $event_window['end'] + (7 * 24 * 60 * 60);
        if ($now_timestamp > $grace_period_end) {
            echo json_encode(['success' => false, 'message' => 'Check-out grace period has expired (7 days after event).']);
            exit();
        }
    }
    
    // Begin transaction
    $pdo->beginTransaction();
    
    // Check if cadet exists and is approved
    $cadet_stmt = $pdo->prepare("
        SELECT id, first_name, last_name 
        FROM cadet_accounts 
        WHERE id = ? AND status = 'approved' AND is_archived = FALSE
    ");
    $cadet_stmt->execute([$cadet_id]);
    $cadet = $cadet_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$cadet) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Invalid or unapproved cadet account']);
        exit();
    }

    // Block scans when an approved excuse exists for this event and cadet
    $excuse_stmt = $pdo->prepare("
        SELECT id, status
        FROM cadet_excuses
        WHERE cadet_id = ? 
          AND event_id = ? 
          AND status = 'approved'
          AND (is_archived IS NULL OR is_archived = 0)
        ORDER BY updated_at DESC
        LIMIT 1
    ");
    $excuse_stmt->execute([$cadet_id, $event_id]);
    $approved_excuse = $excuse_stmt->fetch(PDO::FETCH_ASSOC);

    if ($approved_excuse) {
        $pdo->rollBack();
        echo json_encode([
            'success' => false,
            'message' => 'You have already marked as excused for this event',
            'status'  => 'excused',
            'event'   => [
                'id' => $event['id'],
                'event_name' => $event['event_name'],
                'event_date' => $event['event_date'],
                'start_time' => $event['start_time'],
                'end_time' => $event['end_time'],
            ],
            'cadet'   => [
                'id' => $cadet['id'],
                'name' => $cadet['first_name'] . ' ' . $cadet['last_name']
            ]
        ]);
        exit();
    }
    
    // Get current attendance record
    $attendance_stmt = $pdo->prepare("
        SELECT * FROM event_attendance_summary 
        WHERE event_id = ? AND cadet_id = ?
        FOR UPDATE
    ");
    $attendance_stmt->execute([$event_id, $cadet_id]);
    $attendance = $attendance_stmt->fetch(PDO::FETCH_ASSOC);
    
    $now = date('Y-m-d H:i:s');
    $response_message = '';
    $response_data = [
        'event' => [
            'id' => $event['id'],
            'event_name' => $event['event_name'],
            'event_date' => $event['event_date'],
            'start_time' => $event['start_time'],
            'end_time' => $event['end_time']
        ],
        'cadet' => [
            'id' => $cadet['id'],
            'name' => $cadet['first_name'] . ' ' . $cadet['last_name']
        ],
        'timestamp' => $now,
        'qr_type' => $qr_type
    ];
    
    if ($qr_type === 'in') {
        // Handle check-in
        if ($attendance && $attendance['check_in_time']) {
            $pdo->rollBack();
            echo json_encode([
                'success' => false, 
                'message' => 'You have already checked in for this event',
                'check_in_time' => $attendance['check_in_time']
            ]);
            exit();
        }
        
        // Determine if late using the event's configured late threshold.
        $is_late = isCheckInLateForEvent($now, $event, $late_threshold) ? 1 : 0;
        $check_in_status = $is_late ? 'late' : 'present';
        
        if (!$attendance) {
            // Insert new attendance record
            $insert_stmt = $pdo->prepare("
                INSERT INTO event_attendance_summary 
                (event_id, cadet_id, check_in_time, check_in_status, is_late_check_in, remarks, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $remarks = "Checked in via QR code";
            $insert_stmt->execute([$event_id, $cadet_id, $now, $check_in_status, $is_late, $remarks]);
        } else {
            // Update existing record
            $update_stmt = $pdo->prepare("
                UPDATE event_attendance_summary
                SET check_in_time = ?,
                    check_in_status = ?,
                    is_late_check_in = ?,
                    remarks = CONCAT(IFNULL(remarks, ''), '; Checked in via QR'),
                    updated_at = NOW()
                WHERE event_id = ? AND cadet_id = ?
            ");
            $update_stmt->execute([$now, $check_in_status, $is_late, $event_id, $cadet_id]);
        }
        
        // Log to attendance audit table
        logAttendanceAudit($pdo, $event_id, $cadet_id, $check_in_status, "QR check-in", 'check_in');
        
        $response_message = $is_late ? 'Late check-in recorded successfully' : 'Check-in recorded successfully';
        $response_data['check_in_status'] = $check_in_status;
        $response_data['is_late'] = $is_late == 1;
        $response_data['late_threshold'] = $late_threshold;
        
    } else {
        // Handle check-out
        if (!$attendance || !$attendance['check_in_time']) {
            $pdo->rollBack();
            echo json_encode([
                'success' => false, 
                'message' => 'You must check in first before checking out'
            ]);
            exit();
        }
        
        if ($attendance['check_out_time']) {
            $pdo->rollBack();
            echo json_encode([
                'success' => false, 
                'message' => 'You have already checked out for this event',
                'check_out_time' => $attendance['check_out_time']
            ]);
            exit();
        }
        
        // Calculate duration
        $check_in_timestamp = strtotime($attendance['check_in_time']);
        $check_out_timestamp = $now_timestamp;
        $duration = round(($check_out_timestamp - $check_in_timestamp) / 60);
        
        // Determine if early checkout
        $is_early = ($check_out_timestamp < $event_window['end']) ? 1 : 0;
        
        // Update attendance record
        $update_stmt = $pdo->prepare("
            UPDATE event_attendance_summary
            SET check_out_time = ?,
                check_out_status = 'present',
                total_duration_minutes = ?,
                is_early_check_out = ?,
                remarks = CONCAT(IFNULL(remarks, ''), '; Checked out via QR'),
                updated_at = NOW()
            WHERE event_id = ? AND cadet_id = ?
        ");
        $update_stmt->execute([$now, $duration, $is_early, $event_id, $cadet_id]);
        
        // Log to attendance audit table
        logAttendanceAudit($pdo, $event_id, $cadet_id, 'present', "QR check-out. Duration: {$duration} mins", 'check_out');
        
        $response_message = 'Check-out recorded successfully';
        $response_data['duration'] = $duration;
        $response_data['is_early'] = $is_early == 1;
    }
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true,
        'message' => $response_message,
        'data' => $response_data
    ]);
    
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    
    error_log("QR Scan Error: " . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => 'An error occurred while processing your request',
        'debug' => $e->getMessage()
    ]);
}
?>
