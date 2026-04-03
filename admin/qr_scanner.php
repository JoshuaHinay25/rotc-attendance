<?php
// qr_scanner.php - API endpoint for scanning QR codes
require_once '../config/database.php';
require_once '../includes/event_status_helper.php';

header('Content-Type: application/json');

function getEventTimeWindow($event_date, $start_time, $end_time) {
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($data['qr_data']) || !isset($data['cadet_id'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid request']);
        exit();
    }
    
    try {
        $qr_data = json_decode((string)$data['qr_data'], true);
        $cadet_id = $data['cadet_id'];
        $mp_id = $data['mp_id'] ?? null;

        // Ensure event statuses reflect current server time.
        ensureEventStatusesAreCurrent($pdo);
        
        // Validate QR data
        if (!isset($qr_data['event_id']) || !isset($qr_data['hash'])) {
            throw new Exception('Invalid QR code data');
        }
        
        $event_id = $qr_data['event_id'];
        $qr_type = $qr_data['qr_type'] ?? 'in';
        $now_timestamp = time();

        // Check expiration
        if (isset($qr_data['expires']) && strtotime($qr_data['expires']) < $now_timestamp) {
            throw new Exception('QR code has expired');
        }
        
        // Check if event exists and is not deleted/cancelled
        $stmt = $pdo->prepare("SELECT * FROM events WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$event_id]);
        $event = $stmt->fetch();
        
        if (!$event) {
            throw new Exception('Event not found');
        }

        if ($event['status'] === 'cancelled') {
            throw new Exception('Event is cancelled');
        }

        $late_threshold = getEventLateThresholdMinutes($event, isset($qr_data['late_threshold']) ? (int)$qr_data['late_threshold'] : 30);
        $early_checkin_minutes = getEventEarlyCheckinMinutes($event, isset($qr_data['early_checkin_minutes']) ? (int)$qr_data['early_checkin_minutes'] : 60);
        $event_window = getEventTimeWindow($event['event_date'], $event['start_time'], $event['end_time']);
        
        // Calculate allowed check-in start time (with early check-in)
        $allowed_checkin_start = $event_window['start'] - ($early_checkin_minutes * 60);
        
        // Check-in specific validations
        if ($qr_type === 'in') {
            // Check if too early (before early check-in window)
            if ($now_timestamp < $allowed_checkin_start) {
                $minutes_until = ceil(($event_window['start'] - $now_timestamp) / 60);
                throw new Exception("Check-in not yet allowed. You can check in {$minutes_until} minutes before the event starts (Early check-in: {$early_checkin_minutes} minutes before start).");
            }
            
            // Check if event has ended
            if ($event['status'] === 'completed' || $now_timestamp >= $event_window['end']) {
                throw new Exception('Check-in not allowed. Event has already ended.');
            }
        } elseif ($qr_type === 'out') {
            // Check-out logic
            if ($now_timestamp < $event_window['start']) {
                throw new Exception('Check-out not allowed. Event has not started yet.');
            }
            
            // Check if event has ended (but allow check-out for grace period)
            $grace_period_end = $event_window['end'] + (7 * 24 * 60 * 60); // 7 days grace period
            if ($now_timestamp > $grace_period_end) {
                throw new Exception('Check-out grace period has expired (7 days after event).');
            }
        } else {
            throw new Exception('Unsupported QR type');
        }
        
        // Check if cadet exists and is approved
        $stmt = $pdo->prepare("SELECT * FROM cadet_accounts WHERE id = ? AND status = 'approved' AND is_archived = FALSE");
        $stmt->execute([$cadet_id]);
        $cadet = $stmt->fetch();
        
        if (!$cadet) {
            throw new Exception('Cadet not found or not approved');
        }
        
        // Check for existing attendance record
        $stmt = $pdo->prepare("SELECT * FROM event_attendance WHERE event_id = ? AND cadet_id = ?");
        $stmt->execute([$event_id, $cadet_id]);
        $existing_attendance = $stmt->fetch();
        
        if ($qr_type === 'in') {
            // Check-in logic
            if ($existing_attendance) {
                if ($existing_attendance['check_in_time']) {
                    throw new Exception('Already checked in for this event');
                }
            }
            
            // Determine if late check-in
            $check_in_time = date('Y-m-d H:i:s', $now_timestamp);
            $is_late = isCheckInLateForEvent($check_in_time, $event, $late_threshold);
            $attendance_status = $is_late ? 'late' : 'present';
            
            // Record attendance
            if ($existing_attendance) {
                // Update existing record
                $stmt = $pdo->prepare("UPDATE event_attendance SET 
                    check_in_time = NOW(), 
                    attendance_status = ?,
                    qr_code_verified = TRUE, 
                    verification_method = 'qr_scan',
                    mp_id = COALESCE(?, mp_id)
                    WHERE event_id = ? AND cadet_id = ?");
                $stmt->execute([$attendance_status, $mp_id, $event_id, $cadet_id]);
            } else {
                // Insert new record
                $stmt = $pdo->prepare("INSERT INTO event_attendance 
                    (event_id, cadet_id, mp_id, check_in_time, attendance_status, qr_code_verified, verification_method) 
                    VALUES (?, ?, ?, NOW(), ?, TRUE, 'qr_scan')");
                $stmt->execute([$event_id, $cadet_id, $mp_id, $attendance_status]);
            }
            
            // Update or insert into summary table
            $stmt = $pdo->prepare("INSERT INTO event_attendance_summary 
                (event_id, cadet_id, check_in_time, check_in_status, is_late_check_in) 
                VALUES (?, ?, NOW(), ?, ?)
                ON DUPLICATE KEY UPDATE 
                check_in_time = VALUES(check_in_time),
                check_in_status = VALUES(check_in_status),
                is_late_check_in = VALUES(is_late_check_in),
                updated_at = NOW()");
            $stmt->execute([$event_id, $cadet_id, $attendance_status, $is_late ? 1 : 0]);
            
            // Update QR log
            $stmt = $pdo->prepare("UPDATE event_qr_logs SET 
                scan_count = scan_count + 1, 
                last_scan_at = NOW() 
                WHERE event_id = ? AND qr_type = 'in' AND is_active = TRUE");
            $stmt->execute([$event_id]);
            
            $late_message = $is_late ? " (LATE - exceeded {$late_threshold} minute threshold)" : "";
            
            echo json_encode([
                'success' => true,
                'message' => 'Check-in recorded successfully' . $late_message,
                'data' => [
                    'event_name' => $event['event_name'],
                    'event_date' => $event['event_date'],
                    'check_in_time' => $check_in_time,
                    'attendance_status' => $attendance_status,
                    'late_threshold' => $late_threshold,
                    'is_late' => $is_late
                ]
            ]);
            
        } elseif ($qr_type === 'out') {
            // Check-out logic
            if (!$existing_attendance) {
                throw new Exception('Cannot check out. No check-in record found.');
            }
            
            if ($existing_attendance['check_out_time']) {
                throw new Exception('Already checked out for this event');
            }
            
            // Calculate duration
            $check_in_time = strtotime($existing_attendance['check_in_time']);
            $duration_minutes = round(($now_timestamp - $check_in_time) / 60);
            
            // Update attendance record
            $stmt = $pdo->prepare("UPDATE event_attendance SET 
                check_out_time = NOW(),
                qr_code_verified = TRUE,
                verification_method = 'qr_scan'
                WHERE event_id = ? AND cadet_id = ?");
            $stmt->execute([$event_id, $cadet_id]);
            
            // Update summary table
            $stmt = $pdo->prepare("UPDATE event_attendance_summary SET 
                check_out_time = NOW(),
                check_out_status = 'present',
                total_duration_minutes = TIMESTAMPDIFF(MINUTE, check_in_time, NOW())
                WHERE event_id = ? AND cadet_id = ?");
            $stmt->execute([$event_id, $cadet_id]);
            
            // Update QR log
            $stmt = $pdo->prepare("UPDATE event_qr_logs SET 
                scan_count = scan_count + 1, 
                last_scan_at = NOW() 
                WHERE event_id = ? AND qr_type = 'out' AND is_active = TRUE");
            $stmt->execute([$event_id]);
            
            echo json_encode([
                'success' => true,
                'message' => 'Check-out recorded successfully',
                'data' => [
                    'event_name' => $event['event_name'],
                    'event_date' => $event['event_date'],
                    'check_out_time' => date('Y-m-d H:i:s'),
                    'duration_minutes' => $duration_minutes
                ]
            ]);
        }
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}
?>
