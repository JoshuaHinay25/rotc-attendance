<?php

require_once __DIR__ . '/attendance_status_helper.php';

if (!function_exists('normalizeAttendanceStatusForApi')) {
    function normalizeAttendanceStatusForApi(?string $status): ?string {
        return rotcNormalizeAttendanceStatus($status, 'excused', true);
    }
}

if (!function_exists('formatAttendanceStatusLabelForApi')) {
    function formatAttendanceStatusLabelForApi(string $status): string {
        return rotcFormatAttendanceStatusLabel($status, ucfirst($status));
    }
}

if (!function_exists('buildUnifiedAttendanceStatusMetaForApi')) {
    function buildUnifiedAttendanceStatusMetaForApi(
        ?string $checkInTime,
        ?string $checkOutTime,
        ?string $checkInStatus,
        ?string $checkOutStatus,
        bool $isLateCheckIn,
        bool $isEarlyCheckOut = false,
        ?string $eventDate = null,
        ?string $startTime = null,
        ?string $endTime = null
    ): array {
        $meta = rotcBuildAttendanceStatusMeta([
            'check_in_time' => $checkInTime,
            'check_out_time' => $checkOutTime,
            'check_in_status' => $checkInStatus,
            'check_out_status' => $checkOutStatus,
            'is_late_check_in' => $isLateCheckIn,
            'is_early_check_out' => $isEarlyCheckOut,
            'event_date' => $eventDate,
            'start_time' => $startTime,
            'end_time' => $endTime,
        ], 'excused');

        $meta['attendance_status_label'] = formatAttendanceStatusLabelForApi($meta['attendance_status']);
        return $meta;
    }
}

if (!function_exists('buildCadetAttendancePayloadForApi')) {
    function buildCadetAttendancePayloadForApi(array $event): ?array {
        $hasRecord = !empty($event['attendance_summary_id']);

        $checkInTime = $event['check_in_time'] ?? null;
        $checkOutTime = $event['check_out_time'] ?? null;
        $remarks = array_key_exists('remarks', $event) ? $event['remarks'] : null;
        $duration = array_key_exists('total_duration_minutes', $event) ? $event['total_duration_minutes'] : null;
        $isLateCheckIn = !empty($event['is_late_check_in']);
        $isEarlyCheckOut = !empty($event['is_early_check_out']);

        if ($checkInTime === '') {
            $checkInTime = null;
        }
        if ($checkOutTime === '') {
            $checkOutTime = null;
        }
        if (is_string($remarks) && trim($remarks) === '') {
            $remarks = null;
        }
        if ($duration !== null) {
            $duration = (int) $duration;
        }

        $rawCheckInStatus = normalizeAttendanceStatusForApi($event['check_in_status'] ?? null);
        $rawCheckOutStatus = normalizeAttendanceStatusForApi($event['check_out_status'] ?? null);

        $hasAttendanceData = $hasRecord
            || $checkInTime !== null
            || $checkOutTime !== null
            || $rawCheckInStatus !== null
            || $rawCheckOutStatus !== null
            || $remarks !== null
            || $duration !== null;

        if (!$hasAttendanceData) {
            return null;
        }

        $checkInStatus = $rawCheckInStatus;
        if ($checkInStatus === null && $checkInTime !== null) {
            $checkInStatus = $isLateCheckIn ? 'late' : 'present';
        }
        if ($checkInStatus === null && in_array($rawCheckOutStatus, ['absent', 'excused'], true)) {
            $checkInStatus = $rawCheckOutStatus;
        }
        if ($checkInStatus === null) {
            $checkInStatus = 'absent';
        }

        $checkOutStatus = $rawCheckOutStatus;
        if ($checkOutStatus === null && $checkOutTime !== null) {
            $checkOutStatus = 'present';
        }
        if ($checkOutStatus === null && $rawCheckInStatus === 'excused') {
            $checkOutStatus = 'excused';
        }
        if ($checkOutStatus === null && $rawCheckInStatus === 'absent') {
            $checkOutStatus = 'absent';
        }
        if ($checkOutStatus === null) {
            $checkOutStatus = 'absent';
        }

        $attendanceMeta = buildUnifiedAttendanceStatusMetaForApi(
            $checkInTime,
            $checkOutTime,
            $checkInStatus,
            $checkOutStatus,
            $isLateCheckIn,
            $isEarlyCheckOut,
            $event['event_date'] ?? null,
            $event['start_time'] ?? null,
            $event['end_time'] ?? null
        );

        return [
            'has_record' => $hasRecord,
            'checked_in' => $checkInTime !== null,
            'check_in_time' => $checkInTime,
            'check_in_status' => $checkInStatus,
            'checked_out' => $checkOutTime !== null,
            'check_out_time' => $checkOutTime,
            'check_out_status' => $checkOutStatus,
            'attendance_status' => $attendanceMeta['attendance_status'],
            'attendance_status_label' => $attendanceMeta['attendance_status_label'],
            'attendance_status_note' => $attendanceMeta['attendance_status_note'],
            'is_incomplete' => $attendanceMeta['attendance_status'] === 'incomplete',
            'is_late_check_in' => $isLateCheckIn,
            'is_early_check_out' => $isEarlyCheckOut,
            'duration' => $duration,
            'remarks' => $remarks,
        ];
    }
}
