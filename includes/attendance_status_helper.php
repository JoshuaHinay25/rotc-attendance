<?php

if (!function_exists('rotcNormalizeAttendanceStatus')) {
    function rotcNormalizeAttendanceStatus(
        ?string $status,
        string $excusedKey = 'excuse',
        bool $allowNull = false
    ): ?string {
        if ($status === null) {
            return $allowNull ? null : 'absent';
        }

        $normalized = strtolower(trim($status));
        if ($normalized === '') {
            return $allowNull ? null : 'absent';
        }

        if ($normalized === 'excused') {
            $normalized = 'excuse';
        }

        $allowed = ['present', 'late', 'absent', 'excuse', 'incomplete'];
        if (!in_array($normalized, $allowed, true)) {
            return $allowNull ? null : 'absent';
        }

        return $normalized === 'excuse' ? $excusedKey : $normalized;
    }
}

if (!function_exists('rotcFormatAttendanceStatusLabel')) {
    function rotcFormatAttendanceStatusLabel(?string $status, string $fallback = 'Absent'): string {
        $normalized = rotcNormalizeAttendanceStatus($status, 'excuse', true);
        $labels = [
            'present' => 'Present',
            'late' => 'Late',
            'absent' => 'Absent',
            'excuse' => 'Excused',
            'incomplete' => 'Incomplete',
        ];

        return $normalized !== null ? ($labels[$normalized] ?? ucfirst($normalized)) : $fallback;
    }
}

if (!function_exists('rotcBuildUnifiedAttendanceStatusSql')) {
    function rotcBuildUnifiedAttendanceStatusSql(string $summaryAlias = 'eas', string $excusedKey = 'excuse'): string {
        $safeAlias = preg_replace('/[^A-Za-z0-9_]/', '', $summaryAlias);
        if ($safeAlias === '') {
            $safeAlias = 'eas';
        }

        $normalizedExcusedKey = $excusedKey === 'excused' ? 'excused' : 'excuse';

        return "
            CASE
                WHEN COALESCE(NULLIF({$safeAlias}.check_in_status, ''), '') IN ('excuse', 'excused')
                    OR COALESCE(NULLIF({$safeAlias}.check_out_status, ''), '') IN ('excuse', 'excused')
                    THEN '{$normalizedExcusedKey}'
                WHEN {$safeAlias}.check_in_time IS NOT NULL AND {$safeAlias}.check_out_time IS NOT NULL
                    THEN CASE
                        WHEN COALESCE({$safeAlias}.is_late_check_in, 0) = 1
                            OR COALESCE(NULLIF({$safeAlias}.check_in_status, ''), '') = 'late'
                            OR COALESCE(NULLIF({$safeAlias}.check_out_status, ''), '') = 'late'
                            THEN 'late'
                        ELSE 'present'
                    END
                ELSE 'absent'
            END
        ";
    }
}

if (!function_exists('rotcGetAttendanceEventBounds')) {
    function rotcGetAttendanceEventBounds(array $record): ?array {
        $eventDate = trim((string) ($record['event_date'] ?? ''));
        if ($eventDate === '') {
            return null;
        }

        $startTime = trim((string) ($record['start_time'] ?? ''));
        $endTime = trim((string) ($record['end_time'] ?? ''));

        if ($startTime === '') {
            $startTime = '00:00:00';
        }

        if ($endTime === '') {
            $endTime = '23:59:59';
        }

        $startTs = strtotime($eventDate . ' ' . $startTime);
        $endTs = strtotime($eventDate . ' ' . $endTime);

        if ($startTs === false) {
            $startTs = time();
        }

        if ($endTs === false) {
            $endTs = $startTs;
        }

        if ($endTs < $startTs) {
            $overnightEndTs = strtotime('+1 day', $endTs);
            if ($overnightEndTs !== false) {
                $endTs = $overnightEndTs;
            }
        }

        return [$startTs, $endTs];
    }
}

if (!function_exists('rotcBuildAttendanceStatusMeta')) {
    function rotcBuildAttendanceStatusMeta(array $record, string $excusedKey = 'excuse'): array {
        $rawCheckInStatus = rotcNormalizeAttendanceStatus(
            $record['raw_check_in_status'] ?? ($record['check_in_status'] ?? null),
            $excusedKey,
            true
        );
        $rawCheckOutStatus = rotcNormalizeAttendanceStatus(
            $record['raw_check_out_status'] ?? ($record['check_out_status'] ?? null),
            $excusedKey,
            true
        );

        $hasCheckIn = !empty($record['check_in_time']);
        $hasCheckOut = !empty($record['check_out_time']);
        $isExcused = in_array($rawCheckInStatus, [$excusedKey], true) || in_array($rawCheckOutStatus, [$excusedKey], true);
        $isLate = !empty($record['is_late_check_in'])
            || in_array($rawCheckInStatus, ['late'], true)
            || in_array($rawCheckOutStatus, ['late'], true);
        $isEarly = !empty($record['is_early_check_out']);
        $eventBounds = rotcGetAttendanceEventBounds($record);
        $isEventOngoing = $eventBounds !== null ? time() < $eventBounds[1] : false;

        if ($isExcused) {
            $status = $excusedKey;
            $note = 'Excused from attendance';
        } elseif ($hasCheckIn && $hasCheckOut) {
            if ($isLate && $isEarly) {
                $status = 'late';
                $note = 'Checked in late and checked out early';
            } elseif ($isLate) {
                $status = 'late';
                $note = 'Checked in late';
            } elseif ($isEarly) {
                $status = 'present';
                $note = 'Checked out early';
            } else {
                $status = 'present';
                $note = 'Completed full attendance';
            }
        } elseif ($hasCheckIn && !$hasCheckOut) {
            if ($isEventOngoing) {
                $status = 'incomplete';
                $note = 'Checked in but not yet checked out (event ongoing)';
            } else {
                $status = 'absent';
                $note = $eventBounds !== null
                    ? 'Checked in but missing check-out (event ended)'
                    : 'Checked in but missing check-out';
            }
        } elseif (!$hasCheckIn && $hasCheckOut) {
            $status = 'absent';
            $note = 'Check-out recorded without check-in';
        } else {
            $status = 'absent';
            $note = 'No attendance recorded';
        }

        return [
            'attendance_status' => $status,
            'attendance_status_label' => rotcFormatAttendanceStatusLabel($status, 'Absent'),
            'attendance_status_note' => $note,
        ];
    }
}

if (!function_exists('rotcNormalizeAttendanceDisplayRecord')) {
    function rotcNormalizeAttendanceDisplayRecord(array $record, string $excusedKey = 'excuse'): array {
        $rawCheckInStatus = rotcNormalizeAttendanceStatus($record['raw_check_in_status'] ?? null, $excusedKey, true);
        $rawCheckOutStatus = rotcNormalizeAttendanceStatus($record['raw_check_out_status'] ?? null, $excusedKey, true);

        $record['raw_check_in_status'] = $rawCheckInStatus;
        $record['raw_check_out_status'] = $rawCheckOutStatus;

        if ($rawCheckInStatus !== null) {
            $record['check_in_status'] = $rawCheckInStatus;
        } elseif (!empty($record['check_in_time'])) {
            $record['check_in_status'] = !empty($record['is_late_check_in']) ? 'late' : 'present';
        } else {
            $record['check_in_status'] = 'absent';
        }

        if ($rawCheckOutStatus !== null) {
            $record['check_out_status'] = $rawCheckOutStatus;
        } elseif (!empty($record['check_out_time'])) {
            $record['check_out_status'] = 'present';
        } else {
            $record['check_out_status'] = 'absent';
        }

        $record['check_in_status_label'] = rotcFormatAttendanceStatusLabel($record['check_in_status'], 'Absent');
        $record['check_out_status_label'] = rotcFormatAttendanceStatusLabel($record['check_out_status'], 'Absent');

        return array_merge($record, rotcBuildAttendanceStatusMeta($record, $excusedKey));
    }
}

if (!function_exists('rotcFormatAttendanceTimeDisplay')) {
    function rotcFormatAttendanceTimeDisplay(?string $timeValue, ?string $status, string $scanType): string {
        if (!empty($timeValue)) {
            return date('g:i A', strtotime($timeValue));
        }

        $normalizedStatus = rotcNormalizeAttendanceStatus($status, 'excuse');
        if ($scanType === 'check_in') {
            if ($normalizedStatus === 'absent') {
                return 'Not checked-in';
            }
            if ($normalizedStatus === 'excuse') {
                return 'Excused from check-in';
            }
        } else {
            if ($normalizedStatus === 'absent') {
                return 'Not checked-out';
            }
            if ($normalizedStatus === 'excuse') {
                return 'Excused from check-out';
            }
        }

        return '-';
    }
}

if (!function_exists('rotcIsAttendedStatus')) {
    function rotcIsAttendedStatus(?string $status): bool {
        return in_array(rotcNormalizeAttendanceStatus($status, 'excuse', true), ['present', 'late'], true);
    }
}
