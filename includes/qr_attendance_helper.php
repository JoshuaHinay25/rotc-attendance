<?php
// includes/qr_attendance_helper.php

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
        'attendance_rate' => 0
    ];
    
    try {
        // Get total events that have occurred
        $total_stmt = $pdo->prepare("
            SELECT COUNT(*) as total
            FROM events
            WHERE deleted_at IS NULL
            AND status != 'cancelled'
            AND CONCAT(event_date, ' ', end_time) < NOW()
        ");
        $total_stmt->execute();
        $stats['total_events'] = $total_stmt->fetchColumn();
        
        if ($stats['total_events'] > 0) {
            // Get cadet attendance stats
            $att_stmt = $pdo->prepare("
                SELECT 
                    COUNT(*) as attended,
                    SUM(CASE WHEN check_in_status = 'late' THEN 1 ELSE 0 END) as late_count,
                    SUM(CASE WHEN check_in_status = 'absent' OR check_in_time IS NULL THEN 1 ELSE 0 END) as absent_count
                FROM event_attendance_summary eas
                JOIN events e ON eas.event_id = e.id
                WHERE eas.cadet_id = ?
                AND e.deleted_at IS NULL
                AND CONCAT(e.event_date, ' ', e.end_time) < NOW()
            ");
            $att_stmt->execute([$cadet_id]);
            $att_data = $att_stmt->fetch(PDO::FETCH_ASSOC);
            
            $stats['present'] = intval($att_data['attended'] ?? 0);
            $stats['late'] = intval($att_data['late_count'] ?? 0);
            $stats['absent'] = intval($att_data['absent_count'] ?? 0);
            
            // Calculate attendance rate (present + late) / total
            $stats['attendance_rate'] = round(($stats['present'] + $stats['late']) / $stats['total_events'] * 100, 1);
        }
        
    } catch (Exception $e) {
        error_log("Failed to get attendance stats: " . $e->getMessage());
    }
    
    return $stats;
}