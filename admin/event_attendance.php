<?php
// event_attendance.php
// Professional attendance view with sidebar integration - REFACTORED VERSION

require_once '../config/database.php';
require_once '../includes/auth_check.php';
requireAdminLogin();

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ============================================================================
// CONSTANTS
// ============================================================================
define('ATTENDANCE_STATUS_PRESENT', 'present');
define('ATTENDANCE_STATUS_LATE', 'late');
define('ATTENDANCE_STATUS_ABSENT', 'absent');
define('ATTENDANCE_STATUS_EXCUSED', 'excused');
define('ATTENDANCE_STATUS_INCOMPLETE', 'incomplete');

define('ATTENDANCE_STATUS_LABELS', [
    ATTENDANCE_STATUS_PRESENT => 'Present',
    ATTENDANCE_STATUS_LATE => 'Late',
    ATTENDANCE_STATUS_ABSENT => 'Absent',
    ATTENDANCE_STATUS_EXCUSED => 'Excused',
    ATTENDANCE_STATUS_INCOMPLETE => 'Incomplete'
]);

define('ATTENDANCE_STATUS_ICONS', [
    ATTENDANCE_STATUS_PRESENT => 'fa-check-circle',
    ATTENDANCE_STATUS_LATE => 'fa-clock',
    ATTENDANCE_STATUS_ABSENT => 'fa-times-circle',
    ATTENDANCE_STATUS_EXCUSED => 'fa-file-excel',
    ATTENDANCE_STATUS_INCOMPLETE => 'fa-hourglass-half'
]);

define('ATTENDANCE_STATUS_COLORS', [
    ATTENDANCE_STATUS_PRESENT => 'green',
    ATTENDANCE_STATUS_LATE => 'yellow',
    ATTENDANCE_STATUS_ABSENT => 'red',
    ATTENDANCE_STATUS_EXCUSED => 'blue',
    ATTENDANCE_STATUS_INCOMPLETE => 'orange'
]);

// ============================================================================
// INITIALIZATION
// ============================================================================
$event_id = isset($_GET['event_id']) ? intval($_GET['event_id']) : 0;

if (!$event_id) {
    $_SESSION['error'] = "No event ID provided";
    header('Location: events.php');
    exit();
}

// Get event details
$stmt = $pdo->prepare("
    SELECT e.*, a.full_name as creator_name 
    FROM events e 
    LEFT JOIN admins a ON e.created_by = a.id 
    WHERE e.id = ? AND e.deleted_at IS NULL
");
$stmt->execute([$event_id]);
$event = $stmt->fetch();

if (!$event) {
    $_SESSION['error'] = "Event not found";
    header('Location: events.php');
    exit();
}

// ============================================================================
// HELPER FUNCTIONS
// ============================================================================

/**
 * Standardized status normalization
 */
function normalizeAttendanceStatus(?string $status): ?string {
    if ($status === null) return null;
    
    $status = strtolower(trim($status));
    if ($status === '') return null;
    
    // Map variations to standard values
    $mapping = [
        'present' => ATTENDANCE_STATUS_PRESENT,
        'late' => ATTENDANCE_STATUS_LATE,
        'absent' => ATTENDANCE_STATUS_ABSENT,
        'excuse' => ATTENDANCE_STATUS_EXCUSED,
        'excused' => ATTENDANCE_STATUS_EXCUSED,
        'incomplete' => ATTENDANCE_STATUS_INCOMPLETE,
    ];
    
    return $mapping[$status] ?? null;
}

/**
 * Format attendance status label
 */
function formatAttendanceStatusLabel(?string $status, string $fallback = 'Not Checked'): string {
    if ($status === null) return $fallback;
    return ATTENDANCE_STATUS_LABELS[$status] ?? $fallback;
}

/**
 * Get event time bounds with overnight support
 */
function getEventTimeBounds(array $event): array {
    $eventDate = $event['event_date'] ?? date('Y-m-d');
    $startTime = $event['start_time'] ?? '00:00:00';
    $endTime = $event['end_time'] ?? '23:59:59';

    $startTs = strtotime($eventDate . ' ' . $startTime);
    $endTs = strtotime($eventDate . ' ' . $endTime);

    if ($startTs === false) $startTs = time();
    if ($endTs === false) $endTs = $startTs;

    // Support overnight events
    if ($endTs < $startTs) {
        $endTs = strtotime('+1 day', $endTs);
        if ($endTs === false) $endTs = $startTs;
    }

    return [$startTs, $endTs];
}

/**
 * Check if check-in is late
 */
function isCheckInLate(string $checkInTime, array $event): bool {
    $checkInTs = strtotime($checkInTime);
    [$eventStart] = getEventTimeBounds($event);
    
    return $checkInTs > $eventStart;
}

/**
 * Validate and process check-in
 */
function validateAndProcessCheckIn(string $checkInTime, array $event): array {
    $isLate = isCheckInLate($checkInTime, $event);
    
    return [
        'status' => $isLate ? ATTENDANCE_STATUS_LATE : ATTENDANCE_STATUS_PRESENT,
        'is_late' => $isLate,
        'timestamp' => $checkInTime
    ];
}

/**
 * Validate and process check-out
 */
function validateAndProcessCheckOut(string $checkOutTime, string $checkInTime, array $event): array {
    $checkInTs = strtotime($checkInTime);
    $checkOutTs = strtotime($checkOutTime);
    [, $eventEnd] = getEventTimeBounds($event);
    
    $isEarly = $checkOutTs < $eventEnd;
    $duration = round(($checkOutTs - $checkInTs) / 60);
    
    return [
        'status' => ATTENDANCE_STATUS_PRESENT,
        'is_early' => $isEarly,
        'duration_minutes' => $duration,
        'timestamp' => $checkOutTime
    ];
}

/**
 * Calculate unified attendance status from raw data
 */
function calculateUnifiedAttendanceStatus(array $record, array $event): array {
    $hasCheckIn = !empty($record['check_in_time']);
    $hasCheckOut = !empty($record['check_out_time']);
    
    $isExcused = ($record['check_in_status'] ?? null) === ATTENDANCE_STATUS_EXCUSED ||
                 ($record['check_out_status'] ?? null) === ATTENDANCE_STATUS_EXCUSED;
    
    $isLate = !empty($record['is_late_check_in']);
    $isEarly = !empty($record['is_early_check_out']);
    
    // Check if event is still ongoing
    [, $eventEnd] = getEventTimeBounds($event);
    $isEventOngoing = time() < $eventEnd;
    
    // Priority: Excused > Completed > Incomplete (ongoing) > Absent
    if ($isExcused) {
        $status = ATTENDANCE_STATUS_EXCUSED;
        $note = 'Excused from attendance';
    } elseif ($hasCheckIn && $hasCheckOut) {
        // Completed both check-in and check-out
        if ($isLate && $isEarly) {
            $status = ATTENDANCE_STATUS_LATE;
            $note = 'Checked in late and checked out early';
        } elseif ($isLate) {
            $status = ATTENDANCE_STATUS_LATE;
            $note = 'Checked in late';
        } elseif ($isEarly) {
            $status = ATTENDANCE_STATUS_PRESENT;
            $note = 'Checked out early';
        } else {
            $status = ATTENDANCE_STATUS_PRESENT;
            $note = 'Completed full attendance';
        }
    } elseif ($hasCheckIn && !$hasCheckOut) {
        // Checked in but not checked out
        if ($isEventOngoing) {
            $status = ATTENDANCE_STATUS_INCOMPLETE;
            $note = 'Checked in but not yet checked out (event ongoing)';
        } else {
            $status = ATTENDANCE_STATUS_ABSENT;
            $note = 'Checked in but missing check-out (event ended)';
        }
    } elseif ($hasCheckOut) {
        // Checked out without check-in
        $status = ATTENDANCE_STATUS_ABSENT;
        $note = 'Check-out recorded without check-in';
    } else {
        $status = ATTENDANCE_STATUS_ABSENT;
        $note = 'No attendance recorded';
    }
    
    return [
        'attendance_status' => $status,
        'attendance_status_label' => formatAttendanceStatusLabel($status, 'Absent'),
        'attendance_status_note' => $note
    ];
}

/**
 * Normalize display attendance record with unified status
 */
function normalizeDisplayAttendanceRecord(array $record, array $event): array {
    // Normalize status values
    $record['check_in_status'] = normalizeAttendanceStatus($record['check_in_status'] ?? null);
    $record['check_out_status'] = normalizeAttendanceStatus($record['check_out_status'] ?? null);
    
    // Set default values for missing data
    if ($record['check_in_status'] === null && !empty($record['check_in_time'])) {
        $record['check_in_status'] = !empty($record['is_late_check_in']) ? ATTENDANCE_STATUS_LATE : ATTENDANCE_STATUS_PRESENT;
    } elseif ($record['check_in_status'] === null) {
        $record['check_in_status'] = ATTENDANCE_STATUS_ABSENT;
    }
    
    if ($record['check_out_status'] === null && !empty($record['check_out_time'])) {
        $record['check_out_status'] = ATTENDANCE_STATUS_PRESENT;
    } elseif ($record['check_out_status'] === null) {
        $record['check_out_status'] = ATTENDANCE_STATUS_ABSENT;
    }
    
    // Add formatted labels
    $record['check_in_status_label'] = formatAttendanceStatusLabel($record['check_in_status'], 'Absent');
    $record['check_out_status_label'] = formatAttendanceStatusLabel($record['check_out_status'], 'Absent');
    
    // Calculate unified status
    $unified = calculateUnifiedAttendanceStatus($record, $event);
    
    return array_merge($record, $unified);
}

/**
 * Get or create locked attendance summary record
 */
function getOrCreateLockedAttendanceSummary(PDO $pdo, int $eventId, int $cadetId): array {
    $check_stmt = $pdo->prepare("
        SELECT *
        FROM event_attendance_summary
        WHERE event_id = ? AND cadet_id = ?
        FOR UPDATE
    ");
    $check_stmt->execute([$eventId, $cadetId]);
    $summary = $check_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($summary) {
        return $summary;
    }
    
    $insert_stmt = $pdo->prepare("
        INSERT INTO event_attendance_summary (event_id, cadet_id, remarks, updated_at)
        VALUES (?, ?, NULL, NOW())
    ");
    $insert_stmt->execute([$eventId, $cadetId]);
    
    $check_stmt->execute([$eventId, $cadetId]);
    $summary = $check_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$summary) {
        throw new RuntimeException("Failed to initialize attendance summary record");
    }
    
    return $summary;
}

/**
 * Apply attendance status override (for manual updates)
 */
function applyAttendanceStatusOverride(
    PDO $pdo,
    array $event,
    int $eventId,
    int $cadetId,
    string $attendanceStatus,
    string $sourceLabel
): string {
    $summary = getOrCreateLockedAttendanceSummary($pdo, $eventId, $cadetId);
    $now = date('Y-m-d H:i:s');
    
    if ($attendanceStatus === ATTENDANCE_STATUS_ABSENT) {
        // Clear all attendance data
        $checkInTime = null;
        $checkOutTime = null;
        $checkInStatus = ATTENDANCE_STATUS_ABSENT;
        $checkOutStatus = ATTENDANCE_STATUS_ABSENT;
        $isLate = 0;
        $isEarly = 0;
        $duration = 0;
    } elseif ($attendanceStatus === ATTENDANCE_STATUS_EXCUSED) {
        // Keep existing times but mark as excused
        $checkInTime = $summary['check_in_time'] ?? null;
        $checkOutTime = $summary['check_out_time'] ?? null;
        $checkInStatus = ATTENDANCE_STATUS_EXCUSED;
        $checkOutStatus = ATTENDANCE_STATUS_EXCUSED;
        $isLate = 0;
        $isEarly = 0;
        $duration = $summary['total_duration_minutes'] ?? 0;
    } else {
        // Present or Late - ensure both check-in and check-out exist
        $checkInTime = $summary['check_in_time'] ?? $now;
        $checkOutTime = $summary['check_out_time'] ?? $now;
        $checkInStatus = $attendanceStatus === ATTENDANCE_STATUS_LATE ? ATTENDANCE_STATUS_LATE : ATTENDANCE_STATUS_PRESENT;
        $checkOutStatus = ATTENDANCE_STATUS_PRESENT;
        $isLate = $attendanceStatus === ATTENDANCE_STATUS_LATE ? 1 : 0;
        
        // Calculate duration if both times exist
        if ($checkInTime && $checkOutTime) {
            $checkInTs = strtotime($checkInTime);
            $checkOutTs = strtotime($checkOutTime);
            if ($checkInTs !== false && $checkOutTs !== false && $checkOutTs >= $checkInTs) {
                $duration = round(($checkOutTs - $checkInTs) / 60);
                [, $eventEnd] = getEventTimeBounds($event);
                $isEarly = $checkOutTs < $eventEnd ? 1 : 0;
            } else {
                $duration = 0;
            }
        } else {
            $duration = 0;
        }
    }
    
    $update_stmt = $pdo->prepare("
        UPDATE event_attendance_summary
        SET check_in_time = :check_in_time,
            check_out_time = :check_out_time,
            check_in_status = :check_in_status,
            check_out_status = :check_out_status,
            is_late_check_in = :is_late,
            is_early_check_out = :is_early,
            total_duration_minutes = :duration,
            updated_at = NOW()
        WHERE event_id = :event_id AND cadet_id = :cadet_id
    ");
    
    $update_stmt->bindValue(':check_in_time', $checkInTime, $checkInTime === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $update_stmt->bindValue(':check_out_time', $checkOutTime, $checkOutTime === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $update_stmt->bindValue(':check_in_status', $checkInStatus, PDO::PARAM_STR);
    $update_stmt->bindValue(':check_out_status', $checkOutStatus, PDO::PARAM_STR);
    $update_stmt->bindValue(':is_late', $isLate, PDO::PARAM_INT);
    $update_stmt->bindValue(':is_early', $isEarly, PDO::PARAM_INT);
    $update_stmt->bindValue(':duration', $duration, PDO::PARAM_INT);
    $update_stmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
    $update_stmt->bindValue(':cadet_id', $cadetId, PDO::PARAM_INT);
    $update_stmt->execute();
    
    $statusLabel = formatAttendanceStatusLabel($attendanceStatus, ucfirst($attendanceStatus));
    $remarks = "{$sourceLabel} updated attendance to {$statusLabel} on {$now}";
    
    // Write audit trail
    writeAttendanceAudit($pdo, $eventId, $cadetId, $checkInStatus, $remarks, 'check_in');
    writeAttendanceAudit($pdo, $eventId, $cadetId, $checkOutStatus, $remarks, 'check_out');
    
    return $remarks;
}

/**
 * Derive and update status from check-in/check-out times
 */
function deriveAndUpdateStatusFromTimes(
    PDO $pdo,
    array $event,
    int $eventId,
    int $cadetId,
    array $summary,
    string $sourceLabel
): string {
    $now = date('Y-m-d H:i:s');
    $remarks = [];
    $changes = [];
    
    // Process check-in if needed
    if (empty($summary['check_in_time']) && !empty($summary['check_in_time'])) {
        // This case shouldn't happen, but handle it
        $checkInValidation = validateAndProcessCheckIn($summary['check_in_time'], $event);
        $changes[] = "check-in set to {$checkInValidation['status']}";
    }
    
    // Process check-out if needed
    if (empty($summary['check_out_time']) && !empty($summary['check_out_time'])) {
        $checkOutValidation = validateAndProcessCheckOut(
            $summary['check_out_time'],
            $summary['check_in_time'],
            $event
        );
        $changes[] = "check-out set to {$checkOutValidation['status']}";
    }
    
    // Calculate unified status
    $unified = calculateUnifiedAttendanceStatus($summary, $event);
    $remarks[] = "{$sourceLabel} auto-updated status to {$unified['attendance_status_label']} on {$now}";
    
    if (!empty($changes)) {
        $remarks[] = "Changes: " . implode(', ', $changes);
    }
    
    $remarksText = implode('; ', $remarks);
    
    // Update remarks
    $remarks_stmt = $pdo->prepare("
        UPDATE event_attendance_summary
        SET remarks = CASE
                WHEN remarks IS NULL OR remarks = '' THEN :remarks_entry_new
                ELSE CONCAT(remarks, '; ', :remarks_entry_append)
            END,
            updated_at = NOW()
        WHERE event_id = :event_id AND cadet_id = :cadet_id
    ");
    $remarks_stmt->execute([
        ':remarks_entry_new' => $remarksText,
        ':remarks_entry_append' => $remarksText,
        ':event_id' => $eventId,
        ':cadet_id' => $cadetId
    ]);
    
    return $remarksText;
}

/**
 * Write attendance audit trail with schema compatibility
 */
function writeAttendanceAudit(
    PDO $pdo,
    int $eventId,
    int $cadetId,
    ?string $status,
    string $remarks,
    string $action = 'check_in'
): void {
    $status = normalizeAttendanceStatus($status);
    
    try {
        // Check for legacy schema
        $stmt = $pdo->query("SHOW COLUMNS FROM event_attendance");
        $columns = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
            $columns[$col['Field']] = true;
        }
        
        if (empty($columns)) {
            return;
        }
        
        // Legacy schema compatibility
        if (isset($columns['scan_type'])) {
            $scanType = ($action === 'check_out') ? 'out' : 'in';
            $dummyHash = md5($eventId . $cadetId . time() . $scanType);
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            
            $stmt = $pdo->prepare("
                INSERT INTO event_attendance
                (event_id, cadet_id, scan_type, scan_time, status, remarks, scanned_by_ip, qr_code_hash)
                VALUES (?, ?, ?, NOW(), ?, ?, ?, ?)
            ");
            $stmt->execute([$eventId, $cadetId, $scanType, $status, $remarks, $ip, $dummyHash]);
            return;
        }
        
        // Current schema compatibility
        if (isset($columns['mp_id'])) {
            // Get fallback MP ID
            $mpStmt = $pdo->query("SELECT id FROM mp_accounts ORDER BY id ASC LIMIT 1");
            $mpId = $mpStmt->fetchColumn();
            if (!$mpId) {
                error_log("Attendance audit skipped: no MP account available");
                return;
            }
            
            $verificationMethod = isset($columns['verification_method']) ? 'manual' : null;
            $qrVerified = isset($columns['qr_code_verified']) ? 1 : null;
            
            $sql = "
                INSERT INTO event_attendance
                (event_id, cadet_id, mp_id, check_in_time, check_out_time, attendance_status, remarks" .
                (isset($columns['qr_code_verified']) ? ", qr_code_verified" : "") .
                (isset($columns['verification_method']) ? ", verification_method" : "") . ")
                VALUES (?, ?, ?, " . ($action === 'check_in' ? "NOW()" : "NULL") . ", " . 
                ($action === 'check_out' ? "NOW()" : "NULL") . ", ?, ?" .
                (isset($columns['qr_code_verified']) ? ", ?" : "") .
                (isset($columns['verification_method']) ? ", ?" : "") . ")
                ON DUPLICATE KEY UPDATE
                    attendance_status = VALUES(attendance_status),
                    remarks = CONCAT(IFNULL(event_attendance.remarks, ''), '; ', VALUES(remarks))
            ";
            
            $params = [$eventId, $cadetId, $mpId, $status, $remarks];
            if (isset($columns['qr_code_verified'])) {
                $params[] = $qrVerified;
            }
            if (isset($columns['verification_method'])) {
                $params[] = $verificationMethod;
            }
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
        }
    } catch (Exception $e) {
        error_log("Attendance audit write failed: " . $e->getMessage());
    }
}

/**
 * Validate attendance data consistency
 */
function validateAttendanceConsistency(PDO $pdo, int $eventId): array {
    $stmt = $pdo->prepare("
        SELECT id, cadet_id, check_in_time, check_out_time, check_in_status, check_out_status
        FROM event_attendance_summary
        WHERE event_id = ?
    ");
    $stmt->execute([$eventId]);
    $records = $stmt->fetchAll();
    
    $inconsistencies = [];
    foreach ($records as $record) {
        // Check if check_in_status matches check_in_time
        if (!empty($record['check_in_time']) && $record['check_in_status'] === ATTENDANCE_STATUS_ABSENT) {
            $inconsistencies[] = "Cadet {$record['cadet_id']}: Has check-in time but status is absent";
        }
        
        // Check if check_out_status matches check_out_time
        if (!empty($record['check_out_time']) && $record['check_out_status'] === ATTENDANCE_STATUS_ABSENT) {
            $inconsistencies[] = "Cadet {$record['cadet_id']}: Has check-out time but status is absent";
        }
        
        // Check if late flag matches check_in_status
        if (!empty($record['check_in_time']) && $record['check_in_status'] === ATTENDANCE_STATUS_LATE && empty($record['is_late_check_in'])) {
            $inconsistencies[] = "Cadet {$record['cadet_id']}: Status is late but late flag not set";
        }
    }
    
    if (!empty($inconsistencies)) {
        error_log("Attendance inconsistencies found in event {$eventId}: " . implode(', ', $inconsistencies));
    }
    
    return $inconsistencies;
}

/**
 * Mark attendance as excused (called from excuse_management.php)
 */
function markAttendanceExcusedFromExcuse(PDO $pdo, $event_id, $cadet_id, $excuse_id, $admin_id) {
    $startedTransaction = false;
    
    try {
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }
        
        // Check if event exists
        $event_stmt = $pdo->prepare("SELECT id FROM events WHERE id = ? AND deleted_at IS NULL");
        $event_stmt->execute([$event_id]);
        if (!$event_stmt->fetch()) {
            throw new Exception("Event not found");
        }
        
        $current_time = date('Y-m-d H:i:s');
        $remarks = "Excused via approved excuse request #{$excuse_id} on {$current_time}";
        
        // Check if attendance summary exists
        $check_stmt = $pdo->prepare("
            SELECT id FROM event_attendance_summary
            WHERE event_id = ? AND cadet_id = ?
            FOR UPDATE
        ");
        $check_stmt->execute([$event_id, $cadet_id]);
        $exists = $check_stmt->fetch();
        
        if ($exists) {
            $update_stmt = $pdo->prepare("
                UPDATE event_attendance_summary
                SET check_in_status = :status,
                    check_out_status = :status,
                    is_late_check_in = 0,
                    is_early_check_out = 0,
                    remarks = CONCAT(IFNULL(remarks, ''), '; ', :remarks),
                    updated_at = NOW()
                WHERE event_id = :event_id AND cadet_id = :cadet_id
            ");
            $update_stmt->execute([
                ':status' => ATTENDANCE_STATUS_EXCUSED,
                ':remarks' => $remarks,
                ':event_id' => $event_id,
                ':cadet_id' => $cadet_id
            ]);
        } else {
            $insert_stmt = $pdo->prepare("
                INSERT INTO event_attendance_summary
                (event_id, cadet_id, check_in_status, check_out_status, is_late_check_in, is_early_check_out, remarks, updated_at)
                VALUES (:event_id, :cadet_id, :status, :status, 0, 0, :remarks, NOW())
            ");
            $insert_stmt->execute([
                ':event_id' => $event_id,
                ':cadet_id' => $cadet_id,
                ':status' => ATTENDANCE_STATUS_EXCUSED,
                ':remarks' => $remarks
            ]);
        }
        
        // Write audit trail
        writeAttendanceAudit($pdo, $event_id, $cadet_id, ATTENDANCE_STATUS_EXCUSED, $remarks, 'check_in');
        writeAttendanceAudit($pdo, $event_id, $cadet_id, ATTENDANCE_STATUS_EXCUSED, $remarks, 'check_out');
        
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->commit();
        }
        return true;
        
    } catch (Exception $e) {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Failed to mark attendance as excused from excuse #{$excuse_id}: " . $e->getMessage());
        return false;
    }
}

/**
 * Build redirect URL
 */
function buildEventAttendanceRedirectUrl(int $eventId): string {
    $params = $_GET;
    $params['event_id'] = $eventId;
    return 'event_attendance.php?' . http_build_query($params);
}

// ============================================================================
// HANDLE POST REQUESTS
// ============================================================================

// Handle individual attendance update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_attendance'])) {
    $cadet_id = intval($_POST['cadet_id'] ?? 0);
    $raw_attendance_status = isset($_POST['attendance_status']) ? trim((string) $_POST['attendance_status']) : '';
    $remarks = isset($_POST['remarks']) ? trim((string)$_POST['remarks']) : '';
    $attendance_status = normalizeAttendanceStatus($raw_attendance_status);
    
    if ($cadet_id <= 0) {
        $_SESSION['error'] = "Invalid cadet selected";
        header("Location: " . buildEventAttendanceRedirectUrl($event_id));
        exit();
    }
    
    if ($raw_attendance_status !== '' && $attendance_status === null) {
        $_SESSION['error'] = "Invalid status selected";
        header("Location: " . buildEventAttendanceRedirectUrl($event_id));
        exit();
    }
    
    if ($attendance_status === null && $remarks === '') {
        $_SESSION['error'] = "No changes were provided";
        header("Location: " . buildEventAttendanceRedirectUrl($event_id));
        exit();
    }
    
    try {
        $pdo->beginTransaction();
        
        // Verify cadet exists and is active
        $cadet_check = $pdo->prepare("SELECT id FROM cadet_accounts WHERE id = ? AND is_archived = FALSE AND status = 'approved'");
        $cadet_check->execute([$cadet_id]);
        if (!$cadet_check->fetch()) {
            throw new RuntimeException("Selected cadet is invalid or not approved");
        }
        
        $remarks_log = [];
        
        if ($attendance_status !== null) {
            $remarks_log[] = applyAttendanceStatusOverride(
                $pdo,
                $event,
                $event_id,
                $cadet_id,
                $attendance_status,
                'Admin'
            );
        }
        
        if ($remarks !== '') {
            $now = date('Y-m-d H:i:s');
            $remarks_log[] = "Admin note: " . $remarks . " on " . $now;
        }
        
        if (!empty($remarks_log)) {
            $remarks_entry = implode('; ', $remarks_log);
            $remarks_stmt = $pdo->prepare("
                UPDATE event_attendance_summary
                SET remarks = CASE
                        WHEN remarks IS NULL OR remarks = '' THEN :remarks_entry_new
                        ELSE CONCAT(remarks, '; ', :remarks_entry_append)
                    END,
                    updated_at = NOW()
                WHERE event_id = :event_id AND cadet_id = :cadet_id
            ");
            $remarks_stmt->execute([
                ':remarks_entry_new' => $remarks_entry,
                ':remarks_entry_append' => $remarks_entry,
                ':event_id' => $event_id,
                ':cadet_id' => $cadet_id
            ]);
        }
        
        $pdo->commit();
        $_SESSION['message'] = "Attendance updated successfully";
        
        // Validate consistency after update
        validateAttendanceConsistency($pdo, $event_id);
        
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['error'] = "Failed to update attendance: " . $e->getMessage();
        error_log("Attendance Update Error: " . $e->getMessage());
    }
    
    header("Location: " . buildEventAttendanceRedirectUrl($event_id));
    exit();
}

// Handle bulk update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_update'])) {
    $raw_status = isset($_POST['bulk_status']) ? trim((string)$_POST['bulk_status']) : '';
    $status = normalizeAttendanceStatus($raw_status);
    $selected_cadets = isset($_POST['selected_cadets']) && is_array($_POST['selected_cadets']) ? $_POST['selected_cadets'] : [];
    
    if ($status === null) {
        $_SESSION['error'] = "Invalid status selected";
        header("Location: " . buildEventAttendanceRedirectUrl($event_id));
        exit();
    }
    
    if (empty($selected_cadets)) {
        $_SESSION['error'] = "Please select at least one cadet";
        header("Location: " . buildEventAttendanceRedirectUrl($event_id));
        exit();
    }
    
    try {
        $pdo->beginTransaction();
        
        $success_count = 0;
        $failed_cadets = [];
        $status_label = formatAttendanceStatusLabel($status, ucfirst($status));
        
        foreach ($selected_cadets as $cadet_id_value) {
            $cadet_id = intval($cadet_id_value);
            if ($cadet_id <= 0) {
                $failed_cadets[] = $cadet_id_value;
                continue;
            }
            
            $cadet_check = $pdo->prepare("SELECT id FROM cadet_accounts WHERE id = ? AND is_archived = FALSE AND status = 'approved'");
            $cadet_check->execute([$cadet_id]);
            if (!$cadet_check->fetch()) {
                $failed_cadets[] = $cadet_id;
                continue;
            }
            
            $remark_entry = applyAttendanceStatusOverride(
                $pdo,
                $event,
                $event_id,
                $cadet_id,
                $status,
                'Bulk admin'
            );
            
            $remark_stmt = $pdo->prepare("
                UPDATE event_attendance_summary
                SET remarks = CASE
                        WHEN remarks IS NULL OR remarks = '' THEN ?
                        ELSE CONCAT(remarks, '; ', ?)
                    END,
                    updated_at = NOW()
                WHERE event_id = ? AND cadet_id = ?
            ");
            $remark_stmt->execute([$remark_entry, $remark_entry, $event_id, $cadet_id]);
            
            $success_count++;
        }
        
        $pdo->commit();
        
        // Validate consistency after bulk update
        validateAttendanceConsistency($pdo, $event_id);
        
        if ($success_count > 0) {
            $_SESSION['message'] = "Bulk attendance update completed: {$success_count} cadet(s) set to {$status_label}";
            if (!empty($failed_cadets)) {
                $_SESSION['message'] .= " (" . count($failed_cadets) . " failed)";
            }
        } else {
            $_SESSION['error'] = "Bulk update failed. No records were updated.";
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['error'] = "Failed to bulk update: " . $e->getMessage();
        error_log("Bulk Update Error: " . $e->getMessage());
    }
    
    header("Location: " . buildEventAttendanceRedirectUrl($event_id));
    exit();
}

// Handle manual check-in
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['manual_checkin'])) {
    $cadet_id = intval($_POST['cadet_id']);
    $now = date('Y-m-d H:i:s');
    
    try {
        $pdo->beginTransaction();
        
        // Get or create summary record with lock
        $summary = getOrCreateLockedAttendanceSummary($pdo, $event_id, $cadet_id);
        
        // Check if already checked in
        if (!empty($summary['check_in_time'])) {
            $_SESSION['error'] = "Cadet already checked in";
            $pdo->rollBack();
        } else {
            // Validate check-in
            $checkInValidation = validateAndProcessCheckIn($now, $event);
            
            // Update summary
            $update_stmt = $pdo->prepare("
                UPDATE event_attendance_summary 
                SET check_in_time = :check_in_time,
                    check_in_status = :status,
                    is_late_check_in = :is_late,
                    remarks = CONCAT(IFNULL(remarks, ''), '; Manually checked in by admin'),
                    updated_at = NOW()
                WHERE event_id = :event_id AND cadet_id = :cadet_id
            ");
            $update_stmt->execute([
                ':check_in_time' => $now,
                ':status' => $checkInValidation['status'],
                ':is_late' => $checkInValidation['is_late'] ? 1 : 0,
                ':event_id' => $event_id,
                ':cadet_id' => $cadet_id
            ]);
            
            // Write audit trail
            writeAttendanceAudit($pdo, $event_id, $cadet_id, $checkInValidation['status'], 'Manually checked in by admin', 'check_in');
            
            $pdo->commit();
            $_SESSION['message'] = "Cadet manually checked in successfully";
            
            // Validate consistency
            validateAttendanceConsistency($pdo, $event_id);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['error'] = "Failed to check in: " . $e->getMessage();
        error_log("Manual Check-in Error: " . $e->getMessage());
    }
    
    header("Location: " . buildEventAttendanceRedirectUrl($event_id));
    exit();
}

// Handle manual check-out
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['manual_checkout'])) {
    $cadet_id = intval($_POST['cadet_id']);
    $now = date('Y-m-d H:i:s');
    
    try {
        $pdo->beginTransaction();
        
        // Get summary record with lock
        $summary = getOrCreateLockedAttendanceSummary($pdo, $event_id, $cadet_id);
        
        // Validate conditions
        if (empty($summary['check_in_time'])) {
            $_SESSION['error'] = "Cadet must check in first";
            $pdo->rollBack();
        } elseif (!empty($summary['check_out_time'])) {
            $_SESSION['error'] = "Cadet already checked out";
            $pdo->rollBack();
        } else {
            // Validate check-out
            $checkOutValidation = validateAndProcessCheckOut($now, $summary['check_in_time'], $event);
            
            $remarks = "Manually checked out by admin.";
            
            // Update summary
            $update_stmt = $pdo->prepare("
                UPDATE event_attendance_summary 
                SET check_out_time = :check_out_time,
                    check_out_status = :status,
                    total_duration_minutes = :duration,
                    is_early_check_out = :is_early,
                    remarks = CONCAT(IFNULL(remarks, ''), '; ', :remarks),
                    updated_at = NOW()
                WHERE event_id = :event_id AND cadet_id = :cadet_id
            ");
            $update_stmt->execute([
                ':check_out_time' => $now,
                ':status' => $checkOutValidation['status'],
                ':duration' => $checkOutValidation['duration_minutes'],
                ':is_early' => $checkOutValidation['is_early'] ? 1 : 0,
                ':remarks' => $remarks,
                ':event_id' => $event_id,
                ':cadet_id' => $cadet_id
            ]);
            
            // Write audit trail
            writeAttendanceAudit($pdo, $event_id, $cadet_id, $checkOutValidation['status'], $remarks, 'check_out');
            
            $pdo->commit();
            $_SESSION['message'] = "Cadet manually checked out successfully";
            
            // Validate consistency
            validateAttendanceConsistency($pdo, $event_id);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['error'] = "Failed to check out: " . $e->getMessage();
        error_log("Manual Check-out Error: " . $e->getMessage());
    }
    
    header("Location: " . buildEventAttendanceRedirectUrl($event_id));
    exit();
}

// ============================================================================
// GET FILTERS AND QUERY
// ============================================================================

// Get filter parameters
$filter_platoon = isset($_GET['platoon']) ? trim((string)$_GET['platoon']) : '';
$filter_company = isset($_GET['company']) ? trim((string)$_GET['company']) : '';
$filter_attendance_status = isset($_GET['attendance_status']) ? trim((string) $_GET['attendance_status']) : '';
$filter_search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';

// Normalize filter status
$filter_attendance_status = normalizeAttendanceStatus($filter_attendance_status);
if ($filter_attendance_status === null) {
    $filter_attendance_status = '';
}

// Pagination
$current_page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$records_per_page = 25;

// Build base query - simplified without complex CASE in SQL
$base_from_where_sql = "
    FROM cadet_accounts c
    LEFT JOIN event_attendance_summary eas
        ON c.id = eas.cadet_id AND eas.event_id = ?
    WHERE c.is_archived = FALSE AND c.status = 'approved'
";

$params = [$event_id];

if ($filter_platoon !== '') {
    $base_from_where_sql .= " AND c.platoon = ?";
    $params[] = $filter_platoon;
}

if ($filter_company !== '') {
    $base_from_where_sql .= " AND c.company = ?";
    $params[] = $filter_company;
}

if ($filter_search !== '') {
    $base_from_where_sql .= " AND (c.first_name LIKE ? OR c.last_name LIKE ? OR c.email LIKE ? OR CONCAT(c.first_name, ' ', c.last_name) LIKE ?)";
    $search_term = "%$filter_search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

// Order by clause
$order_sql = " ORDER BY
    COALESCE(eas.updated_at, '1970-01-01') DESC,
    c.platoon,
    c.company,
    c.last_name,
    c.first_name";

// Total filtered rows
$count_sql = "SELECT COUNT(*) " . $base_from_where_sql;
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_records = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int) ceil($total_records / $records_per_page));
if ($current_page > $total_pages) {
    $current_page = $total_pages;
}
$offset = ($current_page - 1) * $records_per_page;

// Fetch attendance data
$attendance_sql = "
    SELECT
        c.id as cadet_id,
        c.first_name,
        c.last_name,
        c.middle_name,
        c.platoon,
        c.company,
        c.course,
        c.email,
        eas.check_in_time,
        eas.check_out_time,
        eas.check_in_status,
        eas.check_out_status,
        eas.remarks,
        eas.total_duration_minutes,
        eas.is_late_check_in,
        eas.is_early_check_out,
        eas.updated_at as last_updated
    " . $base_from_where_sql .
    $order_sql .
    " LIMIT ? OFFSET ?";

$attendance_stmt = $pdo->prepare($attendance_sql);
$bind_index = 1;
foreach ($params as $param) {
    $attendance_stmt->bindValue($bind_index++, $param);
}
$attendance_stmt->bindValue($bind_index++, $records_per_page, PDO::PARAM_INT);
$attendance_stmt->bindValue($bind_index++, $offset, PDO::PARAM_INT);
$attendance_stmt->execute();
$attendance = $attendance_stmt->fetchAll(PDO::FETCH_ASSOC);

// Process attendance records to add unified status
foreach ($attendance as &$record) {
    $record = normalizeDisplayAttendanceRecord($record, $event);
}
unset($record);

// Apply status filter in PHP (since we removed CASE from SQL)
if ($filter_attendance_status !== '') {
    $attendance = array_filter($attendance, function($record) use ($filter_attendance_status) {
        return ($record['attendance_status'] ?? ATTENDANCE_STATUS_ABSENT) === $filter_attendance_status;
    });
    // Re-index array
    $attendance = array_values($attendance);
    $total_records = count($attendance);
}

// Compute statistics based on filtered results
$stats = [
    'total' => count($attendance),
    ATTENDANCE_STATUS_PRESENT => 0,
    ATTENDANCE_STATUS_LATE => 0,
    ATTENDANCE_STATUS_ABSENT => 0,
    ATTENDANCE_STATUS_EXCUSED => 0,
    ATTENDANCE_STATUS_INCOMPLETE => 0
];

foreach ($attendance as $row) {
    $status = $row['attendance_status'] ?? ATTENDANCE_STATUS_ABSENT;
    $stats[$status] = ($stats[$status] ?? 0) + 1;
}

// Build pagination URLs
$active_filter_params = [];
if ($filter_search !== '') $active_filter_params['search'] = $filter_search;
if ($filter_platoon !== '') $active_filter_params['platoon'] = $filter_platoon;
if ($filter_company !== '') $active_filter_params['company'] = $filter_company;
if ($filter_attendance_status !== '') $active_filter_params['attendance_status'] = $filter_attendance_status;

$build_page_url = function (int $target_page) use ($event_id, $active_filter_params): string {
    return 'event_attendance.php?' . http_build_query(array_merge(
        ['event_id' => $event_id],
        $active_filter_params,
        ['page' => $target_page]
    ));
};

$page_start_record = $total_records > 0 ? ($offset + 1) : 0;
$page_end_record = $total_records > 0 ? min($offset + $records_per_page, $total_records) : 0;

// Pagination calculation
$max_visible_pages = 5;
$half_visible_pages = intdiv($max_visible_pages, 2);
$pagination_start = max(1, $current_page - $half_visible_pages);
$pagination_end = min($total_pages, $pagination_start + $max_visible_pages - 1);
$pagination_start = max(1, $pagination_end - $max_visible_pages + 1);

// Get unique platoons and companies for filters
$platoons = $pdo->query("SELECT DISTINCT platoon FROM cadet_accounts WHERE platoon IS NOT NULL AND platoon != '' AND is_archived = FALSE ORDER BY platoon")->fetchAll(PDO::FETCH_COLUMN);
$companies = $pdo->query("SELECT DISTINCT company FROM cadet_accounts WHERE company IS NOT NULL AND company != '' AND is_archived = FALSE ORDER BY company")->fetchAll(PDO::FETCH_COLUMN);
?>

<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Attendance - <?php echo htmlspecialchars($event['event_name']); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { 
            font-family: 'Inter', sans-serif; 
            background: #f3f4f6;
        }
        
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .status-present {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        
        .status-late {
            background: #fed7aa;
            color: #92400e;
            border: 1px solid #fdba74;
        }
        
        .status-absent {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        
        .status-excused {
            background: #dbeafe;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }
        
        .status-incomplete {
            background: #ffedd5;
            color: #9a3412;
            border: 1px solid #fed7aa;
        }
        
        .filter-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            margin-bottom: 24px;
        }
        
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            transition: transform 0.2s;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        }
        
        .table-container {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        
        .table-header {
            background: linear-gradient(135deg, #1a365d 0%, #2d3748 100%);
            color: white;
            padding: 20px;
        }
        
        .table-row:hover {
            background: #f9fafb;
        }
        
        .filter-select, .filter-input {
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            padding: 10px 14px;
            font-size: 14px;
            transition: all 0.2s;
            width: 100%;
        }
        
        .filter-select:focus, .filter-input:focus {
            border-color: #3b82f6;
            outline: none;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.2s;
        }
        
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
        }
        
        .btn-primary:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
        }
        
        .btn-secondary {
            background: white;
            border: 2px solid #e5e7eb;
            color: #4b5563;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.2s;
        }
        
        .btn-secondary:hover {
            border-color: #9ca3af;
            background: #f9fafb;
        }

        .back-nav-btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            border-radius: 12px;
            border: none;
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: #ffffff;
            font-weight: 600;
            letter-spacing: 0.01em;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
            transition: all 0.2s ease;
        }

        .back-nav-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(37, 99, 235, 0.25);
        }
        
        .avatar-initial {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 14px;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .animate-fade-in {
            animation: fadeIn 0.3s ease-out forwards;
        }
        
        .main-content {
            margin-left: 18rem;
            transition: margin-left 0.3s ease;
        }
        
        .main-content.sidebar-collapsed {
            margin-left: 5rem;
        }
        
        @media print {
            .sidebar, .filter-card, .btn-primary, .btn-secondary, .actions, .no-print {
                display: none !important;
            }
            .main-content {
                margin-left: 0 !important;
            }
            .table-container {
                box-shadow: none;
            }
            .table-header {
                background: #f3f4f6 !important;
                color: black !important;
            }
        }
        
        .modal-overlay {
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
        }
        
        .modal-content {
            animation: modalSlideIn 0.3s ease-out;
        }

        .dialog-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            flex-shrink: 0;
        }

        .dialog-icon.info {
            background: #dbeafe;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        .dialog-icon.warning {
            background: #fef3c7;
            color: #b45309;
            border: 1px solid #fcd34d;
        }

        .dialog-icon.danger {
            background: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .dialog-icon.success {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }

        .dialog-confirm-btn {
            color: white;
            padding: 10px 18px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.2s;
            border: none;
            min-width: 116px;
        }

        .dialog-confirm-btn:hover {
            transform: translateY(-1px);
        }

        .dialog-confirm-btn.info {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        }

        .dialog-confirm-btn.warning {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
        }

        .dialog-confirm-btn.danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
        }

        .dialog-confirm-btn.success {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
        }
        
        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .tooltip {
            position: relative;
            display: inline-block;
        }
        
        .tooltip .tooltiptext {
            visibility: hidden;
            width: 200px;
            background-color: #1f2937;
            color: #fff;
            text-align: center;
            border-radius: 6px;
            padding: 5px;
            position: absolute;
            z-index: 1;
            bottom: 125%;
            left: 50%;
            margin-left: -100px;
            opacity: 0;
            transition: opacity 0.3s;
            font-size: 11px;
            white-space: normal;
            word-wrap: break-word;
        }
        
        .tooltip:hover .tooltiptext {
            visibility: visible;
            opacity: 1;
        }
    </style>
</head>
<body class="bg-gray-50">
    <?php include 'dashboard_header.php'; ?>
    
    <div class="main-content min-h-screen transition-all duration-300" id="mainContent">
        <!-- Header with Back Button -->
        <div class="bg-white border-b border-gray-200 px-8 py-6 no-print">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <a href="events.php" class="back-nav-btn" aria-label="Back to Events">
                        <span class="back-nav-icon">
                            <i class="fas fa-arrow-left text-xs"></i>
                        </span>
                        <span>Back to Events</span>
                    </a>
                    <div class="h-6 w-px bg-gray-300"></div>
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900">Event Attendance</h1>
                        <p class="text-gray-600 mt-1">
                            <span class="font-semibold text-blue-600"><?php echo htmlspecialchars($event['event_name']); ?></span> • 
                            <?php echo date('F j, Y', strtotime($event['event_date'])); ?> • 
                            <?php echo date('g:i A', strtotime($event['start_time'])); ?> - 
                            <?php echo date('g:i A', strtotime($event['end_time'])); ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="px-8 py-6">
            <!-- Messages -->
            <?php if (isset($_SESSION['message'])): ?>
                <div class="bg-green-50 border border-green-200 rounded-xl p-4 mb-6 flex items-center gap-3 animate-fade-in no-print">
                    <i class="fas fa-check-circle text-green-600"></i>
                    <span class="text-green-800"><?php echo htmlspecialchars($_SESSION['message']); ?></span>
                    <button onclick="this.parentElement.remove()" class="ml-auto text-green-600 hover:text-green-800">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <?php unset($_SESSION['message']); ?>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6 flex items-center gap-3 animate-fade-in no-print">
                    <i class="fas fa-exclamation-circle text-red-600"></i>
                    <span class="text-red-800"><?php echo htmlspecialchars($_SESSION['error']); ?></span>
                    <button onclick="this.parentElement.remove()" class="ml-auto text-red-600 hover:text-red-800">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>
            
            <!-- Statistics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-8">
                <div class="stat-card">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-sm text-gray-600">Total</p>
                        <i class="fas fa-users text-blue-500"></i>
                    </div>
                    <p class="text-2xl font-bold text-gray-900"><?php echo $stats['total']; ?></p>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-sm text-gray-600">Present</p>
                        <i class="fas fa-check-circle text-green-500"></i>
                    </div>
                    <p class="text-2xl font-bold text-green-600"><?php echo $stats[ATTENDANCE_STATUS_PRESENT]; ?></p>
                    <p class="text-xs text-gray-500 mt-1">
                        <?php echo $stats['total'] > 0 ? round(($stats[ATTENDANCE_STATUS_PRESENT] / $stats['total']) * 100) : 0; ?>%
                    </p>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-sm text-gray-600">Late</p>
                        <i class="fas fa-clock text-yellow-500"></i>
                    </div>
                    <p class="text-2xl font-bold text-yellow-600"><?php echo $stats[ATTENDANCE_STATUS_LATE]; ?></p>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-sm text-gray-600">Excused</p>
                        <i class="fas fa-file-circle-check text-blue-500"></i>
                    </div>
                    <p class="text-2xl font-bold text-blue-600"><?php echo $stats[ATTENDANCE_STATUS_EXCUSED]; ?></p>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-sm text-gray-600">Incomplete</p>
                        <i class="fas fa-hourglass-half text-orange-500"></i>
                    </div>
                    <p class="text-2xl font-bold text-orange-600"><?php echo $stats[ATTENDANCE_STATUS_INCOMPLETE]; ?></p>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-sm text-gray-600">Absent</p>
                        <i class="fas fa-times-circle text-red-500"></i>
                    </div>
                    <p class="text-2xl font-bold text-red-600"><?php echo $stats[ATTENDANCE_STATUS_ABSENT]; ?></p>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="filter-card no-print">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg font-semibold text-gray-900">Filter Attendance</h2>
                    <span class="text-sm text-gray-600 bg-gray-100 px-3 py-1 rounded-full">
                        <?php echo number_format($total_records); ?> records found
                    </span>
                </div>
                
                <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-4">
                    <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
                    
                    <div class="lg:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Search</label>
                        <input type="text" name="search" class="filter-input" 
                               placeholder="Enter name..."
                               value="<?php echo htmlspecialchars($filter_search); ?>">
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Platoon</label>
                        <select name="platoon" class="filter-select">
                            <option value="">All Platoons</option>
                            <?php foreach ($platoons as $p): ?>
                                <option value="<?php echo htmlspecialchars($p); ?>" 
                                    <?php echo $filter_platoon == $p ? 'selected' : ''; ?>>
                                    Platoon <?php echo htmlspecialchars($p); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Company</label>
                        <select name="company" class="filter-select">
                            <option value="">All Companies</option>
                            <?php foreach ($companies as $c): ?>
                                <option value="<?php echo htmlspecialchars($c); ?>" 
                                    <?php echo $filter_company == $c ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c); ?> Company
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Attendance Status</label>
                        <select name="attendance_status" class="filter-select">
                            <option value="">All</option>
                            <option value="present" <?php echo $filter_attendance_status == ATTENDANCE_STATUS_PRESENT ? 'selected' : ''; ?>>Present</option>
                            <option value="late" <?php echo $filter_attendance_status == ATTENDANCE_STATUS_LATE ? 'selected' : ''; ?>>Late</option>
                            <option value="incomplete" <?php echo $filter_attendance_status == ATTENDANCE_STATUS_INCOMPLETE ? 'selected' : ''; ?>>Incomplete</option>
                            <option value="absent" <?php echo $filter_attendance_status == ATTENDANCE_STATUS_ABSENT ? 'selected' : ''; ?>>Absent</option>
                            <option value="excused" <?php echo $filter_attendance_status == ATTENDANCE_STATUS_EXCUSED ? 'selected' : ''; ?>>Excused</option>
                        </select>
                    </div>
                    
                    <div class="flex gap-2 items-end">
                        <button type="submit" class="btn-primary flex-1 flex items-center justify-center gap-2">
                            <i class="fas fa-filter"></i>
                            Apply
                        </button>
                        <a href="?event_id=<?php echo $event_id; ?>" class="btn-secondary flex items-center justify-center px-4" title="Reset Filters">
                            <i class="fas fa-redo"></i>
                        </a>
                    </div>
                </form>
            </div>
            
            <!-- Bulk Update Form -->
            <form method="POST" action="" id="bulkUpdateForm" class="mb-4 no-print" onsubmit="return validateBulkUpdate(event)">
                <input type="hidden" name="bulk_update" value="1">
                <div class="flex flex-wrap items-center gap-4 p-4 bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="flex items-center gap-2 bg-blue-50 px-3 py-2 rounded-lg">
                        <input type="checkbox" id="selectAll" onclick="toggleSelectAll(this)" 
                               class="w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                        <label for="selectAll" class="text-sm font-medium text-gray-700">Select All</label>
                    </div>
                    
                    <div class="flex-1 flex flex-wrap items-center gap-4">
                        <select name="bulk_status" id="bulkStatus" required class="filter-select w-48 border-2 focus:ring-2 focus:ring-blue-200">
                            <option value="">Select Status</option>
                            <option value="present">Present</option>
                            <option value="late">Late</option>
                            <option value="absent">Absent</option>
                            <option value="excused">Excused</option>
                        </select>
                        
                        <button type="submit" id="bulkUpdateBtn" class="btn-primary flex items-center gap-2 px-6">
                            <i class="fas fa-check-double"></i>
                            Apply Bulk Update
                        </button>
                        
                        <span class="text-sm font-medium" id="selectedCount">
                            <span class="bg-blue-100 text-blue-800 px-3 py-1 rounded-full">
                                0 selected
                            </span>
                        </span>
                    </div>
                </div>
            </form>
            
            <!-- Attendance Table -->
            <div class="table-container">
                <div class="table-header flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <h3 class="text-lg font-semibold">Cadet Attendance Records</h3>
                    <div class="space-y-1">
                        <div class="flex flex-wrap gap-4 text-sm">
                            <span><i class="fas fa-circle text-green-500 mr-1"></i> Present</span>
                            <span><i class="fas fa-circle text-yellow-500 mr-1"></i> Late</span>
                            <span><i class="fas fa-circle text-orange-500 mr-1"></i> Incomplete</span>
                            <span><i class="fas fa-circle text-red-500 mr-1"></i> Absent</span>
                            <span><i class="fas fa-circle text-blue-500 mr-1"></i> Excused</span>
                        </div>
                        <p class="text-xs text-gray-200">Incomplete: Checked in but not checked out (event ongoing) • Absent: Event ended without check-out</p>
                    </div>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left no-print">
                                    <span class="text-xs font-semibold text-gray-600 uppercase">Select</span>
                                </th>
                                <th class="px-6 py-3 text-left">
                                    <span class="text-xs font-semibold text-gray-600 uppercase">Full Name</span>
                                </th>
                                <th class="px-6 py-3 text-left">
                                    <span class="text-xs font-semibold text-gray-600 uppercase">Platoon</span>
                                </th>
                                <th class="px-6 py-3 text-left">
                                    <span class="text-xs font-semibold text-gray-600 uppercase">Company</span>
                                </th>
                                <th class="px-6 py-3 text-left">
                                    <span class="text-xs font-semibold text-gray-600 uppercase">Check-in</span>
                                </th>
                                <th class="px-6 py-3 text-left">
                                    <span class="text-xs font-semibold text-gray-600 uppercase">Check-out</span>
                                </th>
                                <th class="px-6 py-3 text-left">
                                    <span class="text-xs font-semibold text-gray-600 uppercase">Attendance Status</span>
                                </th>
                                <th class="px-6 py-3 text-left actions no-print">
                                    <span class="text-xs font-semibold text-gray-600 uppercase">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php if (empty($attendance)): ?>
                                <tr>
                                    <td colspan="8" class="px-6 py-12 text-center text-gray-500">
                                        <i class="fas fa-users text-5xl mb-4 text-gray-300"></i>
                                        <p class="text-lg font-medium">No attendance records found</p>
                                        <p class="text-sm mt-2">Try adjusting your filters</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($attendance as $index => $record): ?>
                                <tr class="table-row animate-fade-in hover:bg-blue-50 transition-colors" style="animation-delay: <?php echo $index * 0.05; ?>s" id="row-<?php echo $record['cadet_id']; ?>">
                                        <td class="px-6 py-4 no-print">
                                            <input type="checkbox" name="selected_cadets[]" value="<?php echo $record['cadet_id']; ?>" 
                                                   form="bulkUpdateForm" class="row-checkbox w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500"
                                                   onchange="updateSelectedCount()"
                                                   data-name="<?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?>">
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="font-medium text-gray-900">
                                                <?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?>
                                                <?php if ($record['middle_name']): ?>
                                                    <?php echo ' ' . htmlspecialchars(substr($record['middle_name'], 0, 1) . '.'); ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="px-3 py-1 bg-gray-100 text-gray-800 rounded-full text-xs font-medium">
                                                <?php echo htmlspecialchars($record['platoon'] ?: 'N/A'); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="px-3 py-1 bg-gray-100 text-gray-800 rounded-full text-xs font-medium">
                                                <?php echo htmlspecialchars($record['company'] ?: 'N/A'); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if ($record['check_in_time']): ?>
                                                <div class="font-mono text-sm font-medium text-gray-900">
                                                    <?php echo date('g:i A', strtotime($record['check_in_time'])); ?>
                                                </div>
                                                <div class="text-xs <?php echo $record['check_in_status'] === ATTENDANCE_STATUS_LATE ? 'text-yellow-600' : 'text-gray-500'; ?>">
                                                    <?php echo $record['check_in_status_label']; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-gray-500 text-sm">Not checked in</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if ($record['check_out_time']): ?>
                                                <div class="font-mono text-sm font-medium text-gray-900">
                                                    <?php echo date('g:i A', strtotime($record['check_out_time'])); ?>
                                                </div>
                                                <div class="text-xs text-gray-500">
                                                    <?php echo $record['check_out_status_label']; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-gray-500 text-sm">Not checked out</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php
                                            $status = $record['attendance_status'];
                                            $status_class = [
                                                ATTENDANCE_STATUS_PRESENT => 'status-present',
                                                ATTENDANCE_STATUS_LATE => 'status-late',
                                                ATTENDANCE_STATUS_ABSENT => 'status-absent',
                                                ATTENDANCE_STATUS_EXCUSED => 'status-excused',
                                                ATTENDANCE_STATUS_INCOMPLETE => 'status-incomplete'
                                            ][$status] ?? 'status-absent';
                                            
                                            $status_icon = ATTENDANCE_STATUS_ICONS[$status] ?? 'fa-question-circle';
                                            ?>
                                            <span class="status-badge <?php echo $status_class; ?>">
                                                <i class="fas <?php echo $status_icon; ?>"></i>
                                                <?php echo $record['attendance_status_label']; ?>
                                            </span>
                                            <?php if (!empty($record['attendance_status_note'])): ?>
                                                <div class="text-xs text-gray-500 mt-1"><?php echo htmlspecialchars($record['attendance_status_note']); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 actions no-print">
                                            <div class="flex items-center gap-2">
                                                <button
                                                        type="button"
                                                        data-record='<?php echo htmlspecialchars(json_encode($record), ENT_QUOTES, 'UTF-8'); ?>'
                                                        onclick="openEditModal(this)"
                                                        class="w-8 h-8 rounded-lg bg-blue-100 hover:bg-blue-200 text-blue-600 flex items-center justify-center transition-colors tooltip"
                                                        title="Edit Attendance">
                                                    <i class="fas fa-edit"></i>
                                                    <span class="tooltiptext">Edit</span>
                                                </button>
                                                
                                                <?php if (!$record['check_in_time'] && $record['attendance_status'] !== ATTENDANCE_STATUS_EXCUSED): ?>
                                                    <form method="POST" action="" class="inline" 
                                                          onsubmit="return handleManualAttendanceSubmit(event, 'checkin', <?php echo htmlspecialchars(json_encode($record['first_name'] . ' ' . $record['last_name']), ENT_QUOTES, 'UTF-8'); ?>)">
                                                        <input type="hidden" name="manual_checkin" value="1">
                                                        <input type="hidden" name="cadet_id" value="<?php echo $record['cadet_id']; ?>">
                                                        <button type="submit" class="w-8 h-8 rounded-lg bg-green-100 hover:bg-green-200 text-green-600 flex items-center justify-center transition-colors tooltip"
                                                                title="Manual Check-in">
                                                            <i class="fas fa-sign-in-alt"></i>
                                                            <span class="tooltiptext">Check In</span>
                                                        </button>
                                                    </form>
                                                <?php elseif (!$record['check_out_time'] && $record['check_in_time'] && $record['attendance_status'] !== ATTENDANCE_STATUS_EXCUSED): ?>
                                                    <form method="POST" action="" class="inline"
                                                          onsubmit="return handleManualAttendanceSubmit(event, 'checkout', <?php echo htmlspecialchars(json_encode($record['first_name'] . ' ' . $record['last_name']), ENT_QUOTES, 'UTF-8'); ?>)">
                                                        <input type="hidden" name="manual_checkout" value="1">
                                                        <input type="hidden" name="cadet_id" value="<?php echo $record['cadet_id']; ?>">
                                                        <button type="submit" class="w-8 h-8 rounded-lg bg-purple-100 hover:bg-purple-200 text-purple-600 flex items-center justify-center transition-colors tooltip"
                                                                title="Manual Check-out">
                                                            <i class="fas fa-sign-out-alt"></i>
                                                            <span class="tooltiptext">Check Out</span>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Table Footer with Summary -->
                <div class="px-6 py-4 bg-gray-50 border-t border-gray-200 space-y-4">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between text-sm text-gray-600 gap-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">Summary:</span>
                            <span class="text-green-600">Present: <?php echo $stats[ATTENDANCE_STATUS_PRESENT]; ?></span>
                            <span class="text-yellow-600">Late: <?php echo $stats[ATTENDANCE_STATUS_LATE]; ?></span>
                            <span class="text-orange-600">Incomplete: <?php echo $stats[ATTENDANCE_STATUS_INCOMPLETE]; ?></span>
                            <span class="text-blue-600">Excused: <?php echo $stats[ATTENDANCE_STATUS_EXCUSED]; ?></span>
                            <span class="text-red-600">Absent: <?php echo $stats[ATTENDANCE_STATUS_ABSENT]; ?></span>
                        </div>
                        <div>
                            <span class="font-medium">Last Updated:</span>
                            <span class="ml-2"><?php echo date('F j, Y g:i A'); ?></span>
                        </div>
                    </div>

                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 no-print">
                        <div class="text-sm text-gray-600">
                            <?php if ($total_records > 0): ?>
                                Showing <span class="font-semibold"><?php echo $page_start_record; ?>-<?php echo $page_end_record; ?></span>
                                of <span class="font-semibold"><?php echo $total_records; ?></span> records
                            <?php else: ?>
                                Showing <span class="font-semibold">0</span> records
                            <?php endif; ?>
                        </div>

                        <?php if ($total_pages > 1): ?>
                            <nav class="flex flex-wrap items-center gap-1" aria-label="Cadet Attendance Pagination">
                                <?php if ($current_page > 1): ?>
                                    <a href="<?php echo htmlspecialchars($build_page_url(1)); ?>" class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white hover:bg-gray-100 transition-colors">First</a>
                                    <a href="<?php echo htmlspecialchars($build_page_url($current_page - 1)); ?>" class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white hover:bg-gray-100 transition-colors">Previous</a>
                                <?php else: ?>
                                    <span class="px-3 py-1.5 text-sm border border-gray-200 rounded-lg bg-gray-100 text-gray-400 cursor-not-allowed">First</span>
                                    <span class="px-3 py-1.5 text-sm border border-gray-200 rounded-lg bg-gray-100 text-gray-400 cursor-not-allowed">Previous</span>
                                <?php endif; ?>

                                <?php if ($pagination_start > 1): ?>
                                    <a href="<?php echo htmlspecialchars($build_page_url(1)); ?>" class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white hover:bg-gray-100 transition-colors">1</a>
                                    <?php if ($pagination_start > 2): ?>
                                        <span class="px-2 text-gray-400">...</span>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <?php for ($page = $pagination_start; $page <= $pagination_end; $page++): ?>
                                    <?php if ($page === $current_page): ?>
                                        <span class="px-3 py-1.5 text-sm border border-blue-600 rounded-lg bg-blue-600 text-white font-semibold" aria-current="page"><?php echo $page; ?></span>
                                    <?php else: ?>
                                        <a href="<?php echo htmlspecialchars($build_page_url($page)); ?>" class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white hover:bg-gray-100 transition-colors"><?php echo $page; ?></a>
                                    <?php endif; ?>
                                <?php endfor; ?>

                                <?php if ($pagination_end < $total_pages): ?>
                                    <?php if ($pagination_end < $total_pages - 1): ?>
                                        <span class="px-2 text-gray-400">...</span>
                                    <?php endif; ?>
                                    <a href="<?php echo htmlspecialchars($build_page_url($total_pages)); ?>" class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white hover:bg-gray-100 transition-colors"><?php echo $total_pages; ?></a>
                                <?php endif; ?>

                                <?php if ($current_page < $total_pages): ?>
                                    <a href="<?php echo htmlspecialchars($build_page_url($current_page + 1)); ?>" class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white hover:bg-gray-100 transition-colors">Next</a>
                                    <a href="<?php echo htmlspecialchars($build_page_url($total_pages)); ?>" class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white hover:bg-gray-100 transition-colors">Last</a>
                                <?php else: ?>
                                    <span class="px-3 py-1.5 text-sm border border-gray-200 rounded-lg bg-gray-100 text-gray-400 cursor-not-allowed">Next</span>
                                    <span class="px-3 py-1.5 text-sm border border-gray-200 rounded-lg bg-gray-100 text-gray-400 cursor-not-allowed">Last</span>
                                <?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Edit Attendance Modal -->
    <div id="editModal" class="fixed inset-0 modal-overlay hidden items-center justify-center z-50 no-print">
        <div class="bg-white rounded-xl max-w-md w-full p-6 modal-content shadow-2xl">
            <div class="flex items-center justify-between mb-4 border-b pb-3">
                <h3 class="text-lg font-semibold text-gray-900">
                    <i class="fas fa-edit text-blue-600 mr-2"></i>
                    Update Attendance
                </h3>
                <button onclick="closeEditModal()" class="text-gray-400 hover:text-gray-600 transition-colors">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <form method="POST" action="" id="editForm" onsubmit="return validateEditAttendance(event)">
                <input type="hidden" name="update_attendance" value="1">
                <input type="hidden" name="cadet_id" id="editCadetId">
                
                <div class="space-y-4">
                    <div class="bg-blue-50 p-3 rounded-lg border border-blue-100">
                        <label class="block text-sm font-medium text-gray-700">
                            Cadet: <span id="editCadetName" class="font-semibold text-blue-800"></span>
                        </label>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                        <div class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                            <p class="text-gray-500 uppercase tracking-wide">Current Check-in</p>
                            <p id="editCurrentCheckIn" class="mt-1 font-semibold text-gray-800">Not Checked</p>
                        </div>
                        <div class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                            <p class="text-gray-500 uppercase tracking-wide">Current Check-out</p>
                            <p id="editCurrentCheckOut" class="mt-1 font-semibold text-gray-800">Not Checked</p>
                        </div>
                        <div class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2 md:col-span-2">
                            <p class="text-gray-500 uppercase tracking-wide">Current Attendance Status</p>
                            <p id="editCurrentAttendanceStatus" class="mt-1 font-semibold text-gray-800">Absent</p>
                            <p id="editCurrentAttendanceNote" class="mt-1 text-xs text-gray-500"></p>
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-clipboard-check text-blue-600 mr-1"></i>
                            Attendance Status
                        </label>
                        <select name="attendance_status" id="editAttendanceStatus" class="filter-select">
                            <option value="">No change</option>
                            <option value="present">Present</option>
                            <option value="late">Late</option>
                            <option value="absent">Absent</option>
                            <option value="excused">Excused</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-comment text-gray-600 mr-1"></i>
                            Remarks
                        </label>
                        <textarea name="remarks" id="editRemarks" rows="3" 
                                  class="filter-input" placeholder="Add remarks..."></textarea>
                    </div>
                    
                    <div class="bg-blue-50 p-3 rounded-lg text-xs text-blue-700 border border-blue-100">
                        <i class="fas fa-info-circle mr-1"></i>
                        <strong>Note:</strong> 
                        <ul class="mt-1 list-disc list-inside">
                            <li>Selecting "Present" or "Late" will set both check-in and check-out times if missing</li>
                            <li>Selecting "Absent" will clear all attendance data</li>
                            <li>Selecting "Excused" marks as excused while preserving times</li>
                            <li>Leave status empty to only add remarks</li>
                        </ul>
                    </div>
                </div>
                
                <div class="flex gap-3 mt-6">
                    <button type="button" onclick="closeEditModal()" 
                            class="flex-1 btn-secondary py-3">
                        Cancel
                    </button>
                    <button type="submit" 
                            class="flex-1 btn-primary py-3">
                        <i class="fas fa-save mr-2"></i>
                        Update Attendance
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Action Dialog Modal -->
    <div id="dialogModal" class="fixed inset-0 modal-overlay hidden items-center justify-center z-50 no-print" role="dialog" aria-modal="true" aria-labelledby="dialogTitle">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 modal-content shadow-2xl border border-gray-100 mx-4">
            <div class="flex items-start gap-4">
                <div id="dialogIconWrap" class="dialog-icon info">
                    <i id="dialogIconSymbol" class="fas fa-circle-info"></i>
                </div>
                <div class="flex-1">
                    <h3 id="dialogTitle" class="text-lg font-semibold text-gray-900">Notice</h3>
                    <p id="dialogMessage" class="mt-2 text-sm text-gray-600 leading-relaxed whitespace-pre-line"></p>
                </div>
                <button type="button" onclick="closeDialog(false)" class="text-gray-400 hover:text-gray-600 transition-colors">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>
            <div class="mt-6 flex items-center justify-end gap-3">
                <button type="button" id="dialogCancelBtn" onclick="closeDialog(false)" class="btn-secondary">Cancel</button>
                <button type="button" id="dialogConfirmBtn" onclick="closeDialog(true)" class="dialog-confirm-btn info">Confirm</button>
            </div>
        </div>
    </div>
    
    <script>
        let dialogResolver = null;

        function isModalVisible(modalElement) {
            return modalElement && !modalElement.classList.contains('hidden');
        }

        function syncBodyScrollLock() {
            const editModal = document.getElementById('editModal');
            const dialogModal = document.getElementById('dialogModal');
            const shouldLock = isModalVisible(editModal) || isModalVisible(dialogModal);
            document.body.style.overflow = shouldLock ? 'hidden' : 'auto';
        }

        function showDialog(options) {
            const modal = document.getElementById('dialogModal');
            const iconWrap = document.getElementById('dialogIconWrap');
            const iconSymbol = document.getElementById('dialogIconSymbol');
            const titleElement = document.getElementById('dialogTitle');
            const messageElement = document.getElementById('dialogMessage');
            const cancelBtn = document.getElementById('dialogCancelBtn');
            const confirmBtn = document.getElementById('dialogConfirmBtn');

            const mode = options.mode || 'alert';
            const tone = options.tone || 'info';
            const toneIcons = {
                info: 'fa-circle-info',
                warning: 'fa-triangle-exclamation',
                danger: 'fa-circle-xmark',
                success: 'fa-circle-check'
            };

            if (dialogResolver) {
                const previousResolver = dialogResolver;
                dialogResolver = null;
                previousResolver(false);
            }

            titleElement.textContent = options.title || (mode === 'confirm' ? 'Please Confirm' : 'Notice');
            messageElement.textContent = options.message || '';
            confirmBtn.textContent = options.confirmText || (mode === 'confirm' ? 'Confirm' : 'OK');
            cancelBtn.textContent = options.cancelText || 'Cancel';

            iconWrap.className = 'dialog-icon ' + tone;
            iconSymbol.className = 'fas ' + (toneIcons[tone] || toneIcons.info);
            confirmBtn.className = 'dialog-confirm-btn ' + tone;
            cancelBtn.classList.toggle('hidden', mode !== 'confirm');

            modal.classList.remove('hidden');
            modal.classList.add('flex');
            syncBodyScrollLock();

            setTimeout(() => confirmBtn.focus(), 0);

            return new Promise((resolve) => {
                dialogResolver = resolve;
            });
        }

        function closeDialog(result) {
            const modal = document.getElementById('dialogModal');
            if (!modal) {
                return;
            }

            modal.classList.add('hidden');
            modal.classList.remove('flex');
            syncBodyScrollLock();

            if (dialogResolver) {
                const currentResolver = dialogResolver;
                dialogResolver = null;
                currentResolver(Boolean(result));
            }
        }

        function showAlertModal(title, message, tone = 'info') {
            return showDialog({
                mode: 'alert',
                title,
                message,
                tone,
                confirmText: 'OK'
            });
        }

        function showConfirmModal(title, message, tone, confirmText, cancelText = 'Cancel') {
            return showDialog({
                mode: 'confirm',
                title,
                message,
                tone,
                confirmText,
                cancelText
            });
        }

        // Sidebar state management
        function updateMainContentMargin() {
            const sidebar = document.querySelector('.sidebar');
            const mainContent = document.getElementById('mainContent');
            
            if (sidebar && mainContent) {
                if (sidebar.classList.contains('collapsed')) {
                    mainContent.classList.add('sidebar-collapsed');
                } else {
                    mainContent.classList.remove('sidebar-collapsed');
                }
            }
        }
        
        // Toggle select all checkboxes
        function toggleSelectAll(source) {
            const checkboxes = document.getElementsByClassName('row-checkbox');
            for (let i = 0; i < checkboxes.length; i++) {
                checkboxes[i].checked = source.checked;
            }
            updateSelectedCount();
        }
        
        // Update selected count
        function updateSelectedCount() {
            const checkboxes = document.getElementsByClassName('row-checkbox');
            const selectedCount = document.getElementById('selectedCount');
            const bulkStatus = document.getElementById('bulkStatus');
            const bulkUpdateBtn = document.getElementById('bulkUpdateBtn');
            let count = 0;
            
            for (let i = 0; i < checkboxes.length; i++) {
                if (checkboxes[i].checked) count++;
            }
            
            // Update visible count with badge
            selectedCount.innerHTML = `<span class="bg-blue-100 text-blue-800 px-3 py-1 rounded-full">${count} selected</span>`;
            
            // Update select all checkbox
            const selectAll = document.getElementById('selectAll');
            if (selectAll) {
                selectAll.checked = count === checkboxes.length && checkboxes.length > 0;
                selectAll.indeterminate = count > 0 && count < checkboxes.length;
            }
            
            // Enable/disable bulk update button based on selection and status
            if (bulkUpdateBtn && bulkStatus) {
                if (count > 0 && bulkStatus.value) {
                    bulkUpdateBtn.disabled = false;
                    bulkUpdateBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                } else {
                    bulkUpdateBtn.disabled = true;
                    bulkUpdateBtn.classList.add('opacity-50', 'cursor-not-allowed');
                }
            }
        }
        
        // Validate bulk update before submission
        function validateBulkUpdate(event) {
            if (event) {
                event.preventDefault();
            }

            const checkboxes = document.getElementsByClassName('row-checkbox');
            const bulkStatus = document.getElementById('bulkStatus');
            let count = 0;
            
            for (let i = 0; i < checkboxes.length; i++) {
                if (checkboxes[i].checked) count++;
            }
            
            if (count === 0) {
                showAlertModal(
                    'No Cadets Selected',
                    'Please select at least one cadet to update.',
                    'warning'
                );
                return false;
            }

            if (!bulkStatus.value) {
                showAlertModal(
                    'Status Required',
                    'Please select a status to apply.',
                    'warning'
                );
                bulkStatus.focus();
                return false;
            }
            
            const statusText = bulkStatus.options[bulkStatus.selectedIndex].text;
            showConfirmModal(
                'Confirm Bulk Update',
                `Are you sure you want to set attendance status to "${statusText}" for ${count} selected cadet(s)?\n\nThis will update attendance records and create audit logs.`,
                'warning',
                'Update Attendance'
            ).then((confirmed) => {
                if (confirmed) {
                    document.getElementById('bulkUpdateForm').submit();
                }
            });

            return false;
        }

        function handleManualAttendanceSubmit(event, actionType, cadetName) {
            if (event) {
                event.preventDefault();
            }

            const form = event.currentTarget || event.target;
            const isCheckIn = actionType === 'checkin';
            const actionText = isCheckIn ? 'check in' : 'check out';

            showConfirmModal(
                isCheckIn ? 'Confirm Manual Check-in' : 'Confirm Manual Check-out',
                `Are you sure you want to manually ${actionText} ${cadetName}?\n\nThis will record the current time.`,
                isCheckIn ? 'success' : 'warning',
                isCheckIn ? 'Check In' : 'Check Out'
            ).then((confirmed) => {
                if (confirmed && form) {
                    form.submit();
                }
            });

            return false;
        }
        
        function formatAttendanceStatusText(status, fallback = 'Not Checked') {
            const labels = {
                'present': 'Present',
                'late': 'Late',
                'absent': 'Absent',
                'excused': 'Excused'
            };
            return labels[status] || fallback;
        }

        // Edit modal functions
        function openEditModal(trigger) {
            let record = null;

            if (trigger && trigger.dataset && trigger.dataset.record) {
                try {
                    record = JSON.parse(trigger.dataset.record);
                } catch (error) {
                    console.error('Invalid edit payload:', error);
                }
            }

            if (!record || !record.cadet_id) {
                showAlertModal(
                    'Unable to Open Edit Form',
                    'The attendance record payload is invalid. Please refresh and try again.',
                    'danger'
                );
                return;
            }

            const checkInText = record.check_in_time
                ? `${record.check_in_status_label} (${new Date(record.check_in_time).toLocaleTimeString()})`
                : record.check_in_status_label;
            const checkOutText = record.check_out_time
                ? `${record.check_out_status_label} (${new Date(record.check_out_time).toLocaleTimeString()})`
                : record.check_out_status_label;
            document.getElementById('editCadetId').value = record.cadet_id;
            document.getElementById('editCadetName').textContent = record.first_name + ' ' + record.last_name;
            document.getElementById('editCurrentCheckIn').textContent = checkInText;
            document.getElementById('editCurrentCheckOut').textContent = checkOutText;
            document.getElementById('editCurrentAttendanceStatus').textContent = record.attendance_status_label;
            document.getElementById('editCurrentAttendanceNote').textContent = record.attendance_status_note || '';

            // Reset select to default "No change" option
            document.getElementById('editAttendanceStatus').value = '';

            // Set current remarks for quick editing
            document.getElementById('editRemarks').value = record.remarks || '';

            // Show modal
            const editModal = document.getElementById('editModal');
            editModal.classList.remove('hidden');
            editModal.classList.add('flex');
            syncBodyScrollLock();
        }

        function validateEditAttendance(event) {
            if (event) {
                event.preventDefault();
            }

            const form = document.getElementById('editForm');
            const attendanceStatus = document.getElementById('editAttendanceStatus').value;
            const remarks = document.getElementById('editRemarks').value.trim();

            if (!attendanceStatus && !remarks) {
                showAlertModal(
                    'No Changes Detected',
                    'Select an attendance status or enter remarks before updating.',
                    'warning'
                );
                return false;
            }

            const changes = [];
            if (attendanceStatus) {
                changes.push(`Attendance → ${attendanceStatus}`);
            }
            if (remarks) {
                changes.push('Remarks update');
            }

            showConfirmModal(
                'Confirm Attendance Update',
                `Apply the following update?\n\n${changes.join('\n')}`,
                'warning',
                'Update Attendance'
            ).then((confirmed) => {
                if (confirmed && form) {
                    form.submit();
                }
            });

            return false;
        }
        
        function closeEditModal() {
            const editModal = document.getElementById('editModal');
            editModal.classList.add('hidden');
            editModal.classList.remove('flex');
            syncBodyScrollLock();
        }
        
        // Close modal when clicking outside
        window.addEventListener('click', function(event) {
            const editModal = document.getElementById('editModal');
            const dialogModal = document.getElementById('dialogModal');

            if (event.target === dialogModal) {
                closeDialog(false);
                return;
            }

            if (event.target === editModal) {
                closeEditModal();
            }
        });
        
        // Handle escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                const dialogModal = document.getElementById('dialogModal');
                const editModal = document.getElementById('editModal');

                if (isModalVisible(dialogModal)) {
                    closeDialog(false);
                } else if (isModalVisible(editModal)) {
                    closeEditModal();
                }
            }
        });
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            updateSelectedCount();
            updateMainContentMargin();
            
            // Observe sidebar class changes
            const sidebar = document.querySelector('.sidebar');
            if (sidebar) {
                const observer = new MutationObserver(function(mutations) {
                    mutations.forEach(function(mutation) {
                        if (mutation.attributeName === 'class') {
                            updateMainContentMargin();
                        }
                    });
                });
                observer.observe(sidebar, { attributes: true });
            }
            
            // Add animation to table rows
            const rows = document.querySelectorAll('tbody tr');
            rows.forEach((row, index) => {
                row.style.opacity = '0';
                setTimeout(() => {
                    row.style.opacity = '1';
                }, index * 50);
            });
            
            const bulkUpdateBtn = document.getElementById('bulkUpdateBtn');
            const bulkStatus = document.getElementById('bulkStatus');
            if (bulkUpdateBtn && bulkStatus) {
                bulkUpdateBtn.disabled = true;
                bulkUpdateBtn.classList.add('opacity-50', 'cursor-not-allowed');

                bulkStatus.addEventListener('change', function() {
                    updateSelectedCount();
                });
            }
            
            // Add event listeners to row checkboxes
            const checkboxes = document.getElementsByClassName('row-checkbox');
            for (let i = 0; i < checkboxes.length; i++) {
                checkboxes[i].addEventListener('change', updateSelectedCount);
            }
        });
    </script>
</body>
</html>
