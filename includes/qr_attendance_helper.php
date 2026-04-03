<?php
// includes/qr_attendance_helper.php

require_once __DIR__ . '/attendance_status_helper.php';

/**
 * Parse and validate event QR code data
 */
function parseEventQRData($qr_data) {
    $result = [
        'valid' => false,
        'event_id' => null,
        'qr_type' => null,
        'error' => null
    ];
    
    // Try to decode JSON
    $data = json_decode($qr_data, true);
    
    if (!$data) {
        // Try to parse as URL parameter format
        parse_str($qr_data, $params);
        if (isset($params['event_id'])) {
            $data = $params;
        }
    }
    
    if (!$data) {
        $result['error'] = 'Invalid QR code format';
        return $result;
    }
    
    // Check for required fields
    if (!isset($data['event_id'])) {
        $result['error'] = 'QR code missing event information';
        return $result;
    }
    
    // Determine QR type
    $qr_type = isset($data['qr_type']) ? $data['qr_type'] : 'in';
    if (!in_array($qr_type, ['in', 'out'])) {
        $qr_type = 'in';
    }
    
    // Check expiration if present
    if (isset($data['expires'])) {
        $expires = strtotime($data['expires']);
        if ($expires !== false && time() > $expires) {
            $result['error'] = 'QR code has expired';
            return $result;
        }
    }
    
    $result['valid'] = true;
    $result['event_id'] = intval($data['event_id']);
    $result['qr_type'] = $qr_type;
    $result['data'] = $data;
    
    return $result;
}

/**
 * Log attendance to audit table
 */
function logAttendanceAudit($pdo, $event_id, $cadet_id, $status, $remarks, $action = 'check_in') {
    try {
        // Check if event_attendance table exists
        $stmt = $pdo->query("SHOW TABLES LIKE 'event_attendance'");
        if ($stmt->rowCount() == 0) {
            return;
        }
        
        // Insert into event_attendance table for audit trail
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $hash = md5($event_id . $cadet_id . time() . $action);
        
        $insert_stmt = $pdo->prepare("
            INSERT INTO event_attendance 
            (event_id, cadet_id, scan_type, scan_time, status, remarks, scanned_by_ip, qr_code_hash)
            VALUES (?, ?, ?, NOW(), ?, ?, ?, ?)
        ");
        
        $scan_type = ($action === 'check_out') ? 'out' : 'in';
        $insert_stmt->execute([$event_id, $cadet_id, $scan_type, $status, $remarks, $ip, $hash]);
        
    } catch (Exception $e) {
        error_log("Failed to log attendance audit: " . $e->getMessage());
    }
}

/**
 * Get attendance summary for cadet
 */
function getCadetAttendanceStats($pdo, $cadet_id) {
    $stats = [
        'total_events' => 0,
        'present' => 0,
        'late' => 0,
        'absent' => 0,
        'excuse' => 0,
        'attendance_rate' => 0
    ];
    
    try {
        $attendance_status_sql = rotcBuildUnifiedAttendanceStatusSql('eas', 'excused');

        $completed_event_sql = "
            CASE
                WHEN e.end_time >= e.start_time THEN CONCAT(e.event_date, ' ', e.end_time)
                ELSE DATE_ADD(CONCAT(e.event_date, ' ', e.end_time), INTERVAL 1 DAY)
            END
        ";

        $att_stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_events,
                SUM(CASE WHEN {$attendance_status_sql} = 'present' THEN 1 ELSE 0 END) as present_count,
                SUM(CASE WHEN {$attendance_status_sql} = 'late' THEN 1 ELSE 0 END) as late_count,
                SUM(CASE WHEN {$attendance_status_sql} = 'excused' THEN 1 ELSE 0 END) as excuse_count,
                SUM(CASE WHEN {$attendance_status_sql} = 'absent' THEN 1 ELSE 0 END) as absent_count
            FROM events e
            LEFT JOIN event_attendance_summary eas
                ON eas.event_id = e.id AND eas.cadet_id = ?
            WHERE e.deleted_at IS NULL
            AND e.status != 'cancelled'
            AND {$completed_event_sql} < NOW()
        ");
        $att_stmt->execute([$cadet_id]);
        $att_data = $att_stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stats['total_events'] = (int) ($att_data['total_events'] ?? 0);
        $stats['present'] = (int) ($att_data['present_count'] ?? 0);
        $stats['late'] = (int) ($att_data['late_count'] ?? 0);
        $stats['excuse'] = (int) ($att_data['excuse_count'] ?? 0);
        $stats['absent'] = (int) ($att_data['absent_count'] ?? 0);
        
        if ($stats['total_events'] > 0) {
            // Attendance rate counts completed attendances (present + late) against all past events.
            $stats['attendance_rate'] = round(($stats['present'] + $stats['late']) / $stats['total_events'] * 100, 1);
        }
        
    } catch (Exception $e) {
        error_log("Failed to get attendance stats: " . $e->getMessage());
    }
    
    return $stats;
}
