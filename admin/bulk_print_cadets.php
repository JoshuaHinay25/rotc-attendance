<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
require_once '../includes/attendance_status_helper.php';
require_once '../includes/signature_settings.php';
requireAdminLogin();

function normalizeCadetReportAttendanceStatus(?string $status): string {
    return rotcNormalizeAttendanceStatus($status, 'excuse');
}

function getCadetReportAttendanceStatusMeta(?string $status): array {
    $normalized_status = normalizeCadetReportAttendanceStatus($status);

    return [
        'key' => $normalized_status,
        'class' => 'status-' . $normalized_status,
        'label' => rotcFormatAttendanceStatusLabel($normalized_status, 'Absent')
    ];
}

function formatCadetReportAttendanceTime(?string $time_value, ?string $status, string $scan_type): string {
    return rotcFormatAttendanceTimeDisplay($time_value, $status, $scan_type);
}

function formatCadetReportCompanyLabel(?string $company): string {
    $company_value = trim((string)$company);
    if ($company_value === '') {
        return 'N/A';
    }

    $company_with_suffix = ['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot'];
    return in_array($company_value, $company_with_suffix, true)
        ? $company_value . ' Company'
        : $company_value;
}

function sanitizeCadetReportDate(?string $date_value): string {
    $normalized_date = trim((string)$date_value);
    if ($normalized_date === '') {
        return '';
    }

    $date = DateTime::createFromFormat('!Y-m-d', $normalized_date);
    return $date instanceof DateTime && $date->format('Y-m-d') === $normalized_date
        ? $normalized_date
        : '';
}

function renderCadetReportCharBoxes(?string $value, int $count = 22): string {
    $text = strtoupper(trim((string)$value));
    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $html = '';

    for ($i = 0; $i < $count; $i++) {
        $char = $chars[$i] ?? '';
        $html .= '<span>' . htmlspecialchars($char) . '</span>';
    }

    return $html;
}

function formatCadetReportDisplayDate(?string $date): string {
    $date = trim((string)$date);
    if ($date === '') {
        return '';
    }

    $timestamp = strtotime($date);
    return $timestamp ? date('F j, Y', $timestamp) : $date;
}

function getCadetReportTableRows(array $attendance_records): array {
    $rows = [];
    $exam_insertions = [
        5 => 'PRE-LIM EXAM',
        10 => 'MIDTERM EXAM',
        15 => 'FINAL EXAM',
    ];

    foreach ($attendance_records as $record) {
        $rows[] = [
            'type' => 'event',
            'event_name' => $record['event_name'] ?? '',
            'event_date' => !empty($record['event_date']) ? date('M j, Y', strtotime($record['event_date'])) : '',
            'check_in' => $record['check_in_display'] ?? '',
            'check_out' => $record['check_out_display'] ?? '',
            'status' => $record['attendance_status_label'] ?? '',
            'mer' => '',
            'dem' => '',
            'remarks' => '',
        ];
    }

    $index = 0;
    $final_rows = [];
    while ($index < max(count($rows), 15)) {
        if (isset($rows[$index])) {
            $final_rows[] = $rows[$index];
        } else {
            $final_rows[] = [
                'type' => 'blank',
                'event_name' => '',
                'event_date' => '',
                'check_in' => '',
                'check_out' => '',
                'status' => '',
                'mer' => '',
                'dem' => '',
                'remarks' => '',
            ];
        }

        $current_position = $index + 1;
        if (isset($exam_insertions[$current_position])) {
            $final_rows[] = [
                'type' => 'exam',
                'label' => $exam_insertions[$current_position],
            ];
        }

        $index++;
    }

    return $final_rows;
}

function fetchCadetAttendanceRecords(PDO $pdo, int $cadet_id, array $report_context): array {
    $attendance_filter_date_from = $report_context['report_date_from'] !== '' ? $report_context['report_date_from'] : '1900-01-01';
    $attendance_filter_date_to = $report_context['report_date_to'] !== '' ? $report_context['report_date_to'] : date('Y-m-d');
    $attendance_filter_status = normalizeCadetReportAttendanceStatus($report_context['report_status'] ?? '');
    $attendance_status_expr = rotcBuildUnifiedAttendanceStatusSql('eas', 'excuse');
    if (!in_array(($report_context['report_status'] ?? ''), ['present', 'late', 'absent', 'excuse', 'excused'], true)) {
        $attendance_filter_status = '';
    }

    $attendance_query = "
        SELECT
            e.event_name,
            e.event_date,
            eas.check_in_time,
            eas.check_out_time,
            NULLIF(eas.check_in_status, '') as raw_check_in_status,
            NULLIF(eas.check_out_status, '') as raw_check_out_status,
            ({$attendance_status_expr}) as attendance_status,
            eas.is_late_check_in,
            eas.is_early_check_out,
            eas.total_duration_minutes,
            eas.remarks
        FROM cadet_accounts c
        CROSS JOIN events e
        LEFT JOIN event_attendance_summary eas ON e.id = eas.event_id AND c.id = eas.cadet_id
        WHERE c.id = :cadet_id
        AND c.is_archived = FALSE
        AND c.status = 'approved'
        AND e.deleted_at IS NULL
        AND (e.event_date BETWEEN :date_from AND :date_to OR :event_filter > 0)
    ";

    $attendance_params = [
        'cadet_id' => $cadet_id,
        'date_from' => $attendance_filter_date_from,
        'date_to' => $attendance_filter_date_to,
        'event_filter' => $report_context['report_event_id']
    ];

    if ($report_context['report_event_id'] > 0) {
        $attendance_query .= " AND e.id = :event_id";
        $attendance_params['event_id'] = $report_context['report_event_id'];
    }

    if ($report_context['report_platoon'] !== '') {
        $attendance_query .= " AND c.platoon = :report_platoon";
        $attendance_params['report_platoon'] = $report_context['report_platoon'];
    }

    if ($report_context['report_company'] !== '') {
        $attendance_query .= " AND c.company = :report_company";
        $attendance_params['report_company'] = $report_context['report_company'];
    }

    if ($attendance_filter_status !== '') {
        $attendance_query .= " AND ({$attendance_status_expr}) = :status";
        $attendance_params['status'] = $attendance_filter_status;
    }

    if ($report_context['report_search'] !== '') {
        $attendance_query .= " AND (
            c.first_name LIKE :search_first
            OR c.last_name LIKE :search_last
            OR c.email LIKE :search_email
            OR e.event_name LIKE :search_event
            OR CONCAT(c.first_name, ' ', c.last_name) LIKE :search_fullname
        )";
        $search_value = '%' . $report_context['report_search'] . '%';
        $attendance_params['search_first'] = $search_value;
        $attendance_params['search_last'] = $search_value;
        $attendance_params['search_email'] = $search_value;
        $attendance_params['search_event'] = $search_value;
        $attendance_params['search_fullname'] = $search_value;
    }

    $attendance_query .= " ORDER BY e.event_date ASC";
    $attendance_stmt = $pdo->prepare($attendance_query);
    foreach ($attendance_params as $key => $value) {
        $attendance_stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $attendance_stmt->execute();
    $attendance_records = $attendance_stmt->fetchAll();

    return array_map(static function(array $record): array {
        $record = rotcNormalizeAttendanceDisplayRecord($record);
        $attendance_meta = getCadetReportAttendanceStatusMeta($record['attendance_status'] ?? 'absent');

        $record['check_in_display'] = formatCadetReportAttendanceTime(
            $record['check_in_time'] ?? null,
            $record['check_in_status'] ?? 'absent',
            'check_in'
        );
        $record['check_out_display'] = formatCadetReportAttendanceTime(
            $record['check_out_time'] ?? null,
            $record['check_out_status'] ?? 'absent',
            'check_out'
        );
        $record['attendance_status_class'] = $attendance_meta['class'];
        $record['attendance_status_label'] = $attendance_meta['label'];

        return $record;
    }, $attendance_records);
}

$report_context = [
    'report_platoon' => isset($_GET['report_platoon']) ? trim((string)$_GET['report_platoon']) : '',
    'report_company' => isset($_GET['report_company']) ? trim((string)$_GET['report_company']) : '',
    'report_date_from' => sanitizeCadetReportDate($_GET['report_date_from'] ?? ''),
    'report_date_to' => sanitizeCadetReportDate($_GET['report_date_to'] ?? ''),
    'report_status' => isset($_GET['report_status']) ? trim((string)$_GET['report_status']) : '',
    'report_search' => isset($_GET['report_search']) ? trim((string)$_GET['report_search']) : '',
    'report_event_id' => isset($_GET['report_event_id']) ? max(0, (int)$_GET['report_event_id']) : 0
];

$raw_ids = isset($_GET['ids']) ? trim((string)$_GET['ids']) : '';
$id_parts = array_filter(array_map('trim', explode(',', $raw_ids)), static function($value) {
    return $value !== '';
});
$ids = [];
foreach ($id_parts as $part) {
    $id = (int)$part;
    if ($id > 0 && !in_array($id, $ids, true)) {
        $ids[] = $id;
    }
}

if (empty($ids)) {
    http_response_code(400);
    echo 'No cadets selected for bulk printing.';
    exit;
}

$order_case = [];
foreach ($ids as $index => $id) {
    $order_case[] = 'WHEN ' . $id . ' THEN ' . $index;
}
$order_sql = implode(' ', $order_case);
$placeholders = implode(',', array_fill(0, count($ids), '?'));

$stmt = $pdo->prepare("\n    SELECT id, first_name, last_name, middle_name, gender, email, platoon, company,\n           course, dob, place_of_birth, cp_number, present_address, permanent_address,\n           mothers_name, fathers_name, emergency_name, emergency_address, emergency_cp,\n           profile_image, status, created_at\n    FROM cadet_accounts\n    WHERE id IN ($placeholders) AND is_archived = FALSE AND status = 'approved'\n    ORDER BY CASE id $order_sql END\n");
$stmt->execute($ids);
$cadets = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($cadets)) {
    http_response_code(404);
    echo 'No valid cadet records found.';
    exit;
}

$signatures = getSignatureSettings($pdo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Print Cadet Records</title>
    <link rel="stylesheet" href="../assets/css/print_styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            padding: 0.25in;
            font-family: Arial, sans-serif;
            background: white;
            color: #555;
        }

        .bulk-print-container {
            max-width: 100%;
            margin: 0 auto;
        }

        .cadet-record-batch {
            page-break-after: always;
            break-after: page;
        }

        .cadet-record-batch:last-child {
            page-break-after: auto;
            break-after: auto;
        }

        .print-container {
            max-width: 100%;
            margin: 0 auto;
            min-height: 100vh;
        }

        .bulk-toolbar {
            text-align: center;
            margin: 20px 0 28px;
        }

        .print-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 24px;
            background: #000;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-weight: bold;
            border: none;
            cursor: pointer;
        }

        .print-button:hover {
            background: #333;
        }

        .print-meta {
            display: inline-block;
            margin-left: 12px;
            font-size: 13px;
            color: #4b5563;
            vertical-align: middle;
        }

        .cadet-record-title {
            text-align: center;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 10px 0 18px 0;
            letter-spacing: 1px;
            padding: 12px 20px;
            color: #000;
            display: inline-block;
            border: 2px solid #000;
            margin-left: 50%;
            transform: translateX(-50%);
        }

        .record-section {
            margin-bottom: 18px;
        }

        .section-title {
            font-size: 12pt;
            font-weight: bold;
            background: transparent;
            padding: 0;
            margin-bottom: 0;
            border-left: none;
            text-transform: uppercase;
            color: #1f2937;
            letter-spacing: 0.5px;
            border-radius: 0;
        }

        .cadet-form-layout {
            max-width: 100%;
            margin: 0 auto;
            background: #fff;
            padding: 8px 0 0;
            color: #555;
            font-family: Arial, sans-serif;
        }

        .name-row {
            display: flex;
            align-items: center;
            margin-bottom: 8px;
            page-break-inside: avoid;
        }

        .name-label {
            width: 120px;
            height: 24px;
            border: 1.5px solid #6b7280;
            display: flex;
            align-items: center;
            padding-left: 12px;
            font-size: 11px;
            font-weight: 600;
            color: #374151;
            flex-shrink: 0;
            background: #f9fafb;
        }

        .char-boxes {
            display: flex;
            flex: 1;
            min-width: 0;
        }

        .char-boxes span {
            width: calc((100% / 22));
            height: 24px;
            border-top: 1.5px solid #6b7280;
            border-right: 1.5px solid #6b7280;
            border-bottom: 1.5px solid #6b7280;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 500;
            color: #1f2937;
            line-height: 1;
            text-transform: uppercase;
            overflow: hidden;
        }

        .section-space {
            margin-top: 22px;
            border-top: 1.5px solid #e5e7eb;
            padding-top: 14px;
        }

        .form-row {
            display: flex;
            flex-wrap: nowrap;
            gap: 16px;
            margin-bottom: 10px;
            align-items: center;
            page-break-inside: avoid;
        }

        .form-group {
            display: flex;
            align-items: center;
            min-width: 0;
            flex: 1;
        }

        .form-group label {
            white-space: nowrap;
            margin-right: 6px;
            font-size: 11px;
            font-weight: 600;
            color: #4b5563;
            flex-shrink: 0;
        }

        .form-value {
            border: none;
            border-bottom: 1.5px solid #6b7280;
            font-size: 12px;
            font-weight: 500;
            padding: 0 4px 2px;
            background: transparent;
            color: #1f2937;
            height: 22px;
            line-height: 22px;
            display: inline-block;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            min-width: 0;
            box-sizing: border-box;
        }

        .autofit { max-width: 100%; }
        .w-email { flex: 1.45; }
        .w-email .form-value { width: 100%; }
        .w-age { flex: 0 0 70px; }
        .w-age .form-value { width: 100%; }
        .w-birthplace { flex: 1.75; }
        .w-birthplace .form-value { width: 100%; }
        .w-course { flex: 1.25; }
        .w-course .form-value { width: 100%; }
        .w-dob { flex: 1.15; }
        .w-dob .form-value { width: 100%; }
        .w-gender { flex: 0 0 105px; }
        .w-gender .form-value { width: 100%; }
        .w-present { flex: 1.75; }
        .w-present .form-value { width: 100%; }
        .w-cp { flex: 0 0 145px; }
        .w-cp .form-value { width: 100%; }
        .w-permanent { width: 100%; }
        .w-permanent .form-value { width: 100%; }
        .w-emergency-name { width: 100%; }
        .w-emergency-name .form-value { width: 100%; }
        .w-emergency-address { flex: 1.6; }
        .w-emergency-address .form-value { width: 100%; }
        .w-emergency-cp { flex: 0 0 165px; }
        .w-emergency-cp .form-value { width: 100%; }
        .w-company { flex: 1.3; }
        .w-company .form-value { width: 100%; }
        .w-platoon { flex: 0 0 135px; }
        .w-platoon .form-value { width: 100%; }

        .signature-wrap {
            margin-top: 30px;
            text-align: center;
            page-break-inside: avoid;
        }

        .signature-line-form {
            width: 300px;
            border-bottom: 1px solid #8d8d8d;
            margin: 0 auto 6px;
            height: 1px;
        }

        .signature-text {
            font-size: 12px;
            color: #777;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: 11px;
            margin-top: 8px;
        }

        th, td {
            border: 1.5px solid #4b5563;
            padding: 0;
            text-align: center;
            vertical-align: middle;
            font-weight: normal;
            color: #1f2937;
        }

        thead th {
            height: 22px;
            line-height: 1.3;
            background: #f3f4f6;
            color: #6b7280;
            font-size: 11px;
            font-weight: 600;
            text-transform: none;
        }

        tbody td {
            height: 22px;
            padding: 0 4px;
            font-size: 10px;
        }

        .left {
            text-align: left;
            padding-left: 8px;
        }

        .week-col { width: 150px; }
        .period-col { width: 115px; }
        .att-col { width: 120px; }
        .remarks-col { width: 90px; }
        .apt-col { width: 75px; }
        .remarks2-col { width: 110px; }

        .exam-text {
            font-size: 12px;
            font-weight: normal;
            letter-spacing: 0.2px;
        }

        .page-break {
            page-break-before: always;
            break-before: page;
        }

        .second-page {
            padding-top: 20px;
        }

        .top-title {
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            color: #7d7d7d;
            letter-spacing: 0.3px;
            margin-bottom: 12px;
            text-transform: uppercase;
        }

        .top-tables {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            margin: 0 12px 42px;
        }

        .mini-table {
            width: 302px;
            font-size: 12px;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .mini-table th,
        .mini-table td {
            border: 1px solid #333;
            height: 16px;
            padding: 0 6px;
            font-weight: normal;
            line-height: 1.1;
        }

        .mini-table th {
            text-align: center;
        }

        .mini-table td:first-child {
            text-align: left;
        }

        .mini-table td:last-child {
            text-align: center;
        }

        .mini-table-right {
            width: 332px;
        }

        .section-title-page2 {
            text-align: center;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.4px;
            margin-bottom: 8px;
            text-transform: uppercase;
        }

        .offense-table-wrap {
            margin: 0 0 78px;
        }

        .offense-table {
            width: 100%;
            font-size: 12px;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .offense-table th,
        .offense-table td {
            border: 1px solid #333;
            height: 16px;
            padding: 0 6px;
            font-weight: normal;
            line-height: 1.1;
            vertical-align: middle;
        }

        .offense-table th {
            text-align: center;
        }

        .offense-table td {
            text-align: center;
        }

        .offense-table td.nature {
            text-align: left;
            padding-left: 8px;
        }

        .code-col { width: 58px; }
        .nature-col { width: 396px; }
        .penalty-col { width: 56px; }

        .signatures {
            display: grid;
            grid-template-columns: 1fr 1fr;
            column-gap: 90px;
            row-gap: 58px;
            margin-top: 0;
            padding: 0 5px;
        }

        .sig-block {
            font-size: 16px;
            line-height: 1.25;
        }

        .sig-label {
            margin-bottom: 28px;
            font-size: 16px;
        }

        .sig-name {
            font-size: 16px;
            font-weight: 700;
            text-transform: uppercase;
            text-decoration: underline;
            margin-bottom: 1px;
        }

        .sig-name.normal-case {
            text-transform: none;
            font-weight: normal;
        }

        .sig-role {
            font-size: 16px;
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 12mm;
            }

            body {
                background: #fff;
                padding: 0;
            }

            .no-print {
                display: none !important;
            }

            .section-title {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            thead th {
                background: #d1d5db !important;
                color: #000000 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .exam-text {
                background: #d1d5db !important;
                color: #000000 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .offense-table th {
                background: transparent !important;
                color: #000000 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <div class="bulk-print-container">
        <div class="bulk-toolbar no-print">
             <span class="print-meta"><?php echo count($cadets); ?> cadet(s) selected</span>
            <button onclick="window.print()" class="print-button">
                <i class="fas fa-print"></i> PRINT ALL CADET RECORDS
            </button>
            <button onclick="goBackToSearch()" class="print-button" style="background: #4a5568; margin-left: 10px;">
                <i class="fas fa-arrow-left"></i> BACK TO SEARCH
            </button>
        </div>

        <?php foreach ($cadets as $index => $cadet): ?>
            <?php
            $attendance_records = fetchCadetAttendanceRecords($pdo, (int)$cadet['id'], $report_context);
            $age = '';
            if (!empty($cadet['dob'])) {
                $dob = new DateTime($cadet['dob']);
                $today = new DateTime('today');
                $age = $dob->diff($today)->y;
            }

            $print_last_name = strtoupper(trim((string)($cadet['last_name'] ?? '')));
            $print_first_name = strtoupper(trim((string)($cadet['first_name'] ?? '')));
            $print_middle_name = strtoupper(trim((string)($cadet['middle_name'] ?? '')));
            $print_email = trim((string)($cadet['email'] ?? ''));
            $print_age = $age !== '' ? (string)$age : '';
            $print_place_of_birth = trim((string)($cadet['place_of_birth'] ?? ''));
            $print_course = trim((string)($cadet['course'] ?? ''));
            $print_dob = !empty($cadet['dob']) ? formatCadetReportDisplayDate($cadet['dob']) : '';
            $print_gender = trim((string)($cadet['gender'] ?? ''));
            $print_present_address = trim((string)($cadet['present_address'] ?? ''));
            $print_cp_number = trim((string)($cadet['cp_number'] ?? ''));
            $print_permanent_address = trim((string)($cadet['permanent_address'] ?? ''));
            $print_emergency_name = trim((string)($cadet['emergency_name'] ?? ''));
            $print_emergency_address = trim((string)($cadet['emergency_address'] ?? ''));
            $print_emergency_cp = trim((string)($cadet['emergency_cp'] ?? ''));
            $print_company = trim((string)($cadet['company'] ?? ''));
            $print_platoon = trim((string)($cadet['platoon'] ?? ''));
            $print_table_rows = getCadetReportTableRows($attendance_records);
            ?>
            <div class="cadet-record-batch">
                <div class="print-container">
                    <?php include '../templates_print/print_header.php'; ?>

                    <div class="cadet-record-title">
                        ROTC CADET RECORD
                    </div>

                    <div class="record-section">
                        <div class="section-title"></div>

                        <div class="cadet-form-layout">
                            <div class="name-row">
                                <div class="name-label">Last Name</div>
                                <div class="char-boxes"><?php echo renderCadetReportCharBoxes($print_last_name, 22); ?></div>
                            </div>

                            <div class="name-row">
                                <div class="name-label">First Name</div>
                                <div class="char-boxes"><?php echo renderCadetReportCharBoxes($print_first_name, 22); ?></div>
                            </div>

                            <div class="name-row">
                                <div class="name-label">Middle Name</div>
                                <div class="char-boxes"><?php echo renderCadetReportCharBoxes($print_middle_name, 22); ?></div>
                            </div>

                            <div class="section-space"></div>

                            <div class="form-row">
                                <div class="form-group w-email">
                                    <label>Email Add:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_email); ?></span>
                                </div>
                                <div class="form-group w-age">
                                    <label>Age:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_age); ?></span>
                                </div>
                                <div class="form-group w-birthplace">
                                    <label>Place of Birth:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_place_of_birth); ?></span>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group w-course">
                                    <label>Course:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_course); ?></span>
                                </div>
                                <div class="form-group w-dob">
                                    <label>Date of Birth:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_dob); ?></span>
                                </div>
                                <div class="form-group w-gender">
                                    <label>Gender:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_gender); ?></span>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group w-present">
                                    <label>Present Home Address:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_present_address); ?></span>
                                </div>
                                <div class="form-group w-cp">
                                    <label>Cp Nr:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_cp_number); ?></span>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group w-permanent">
                                    <label>Permanent Home Address:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_permanent_address); ?></span>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group w-emergency-name">
                                    <label>Person to be notified in case of emergency:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_emergency_name); ?></span>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group w-emergency-address">
                                    <label>Address:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_emergency_address); ?></span>
                                </div>
                                <div class="form-group w-emergency-cp">
                                    <label>Cp Nr:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_emergency_cp); ?></span>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group w-company">
                                    <label>Company:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_company); ?></span>
                                </div>
                                <div class="form-group w-platoon">
                                    <label>Platoon:</label>
                                    <span class="form-value autofit"><?php echo htmlspecialchars($print_platoon); ?></span>
                                </div>
                            </div>

                            <div class="signature-wrap">
                                <div class="signature-line-form"></div>
                                <div class="signature-text">Name/Signature of Student/Date Reported</div>
                            </div>
                        </div>
                    </div>

                    <div class="record-section">
                        <div class="section-title"></div>
                        <table>
                            <thead>
                                <tr>
                                    <th rowspan="2" class="week-col">EVENT<br>NAME</th>
                                    <th rowspan="2" class="period-col">DATE</th>
                                    <th colspan="2">Attendance</th>
                                    <th rowspan="2" class="remarks-col">STATUS</th>
                                    <th colspan="2">APTITUDE</th>
                                    <th rowspan="2" class="remarks2-col">REMARKS</th>
                                </tr>
                                <tr>
                                    <th class="att-col">IN</th>
                                    <th class="att-col">OUT</th>
                                    <th class="apt-col">MER</th>
                                    <th class="apt-col">DEM</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($print_table_rows as $row): ?>
                                    <?php if (($row['type'] ?? '') === 'exam'): ?>
                                        <tr>
                                            <td></td>
                                            <td></td><td></td><td></td><td></td>
                                            <td colspan="2" class="exam-text"><?php echo htmlspecialchars($row['label']); ?></td>
                                            <td></td>
                                        </tr>
                                    <?php else: ?>
                                        <tr>
                                            <td class="left"><?php echo htmlspecialchars($row['event_name'] ?? ''); ?></td>
                                            <td><?php echo htmlspecialchars($row['event_date'] ?? ''); ?></td>
                                            <td><?php echo htmlspecialchars($row['check_in'] ?? ''); ?></td>
                                            <td><?php echo htmlspecialchars($row['check_out'] ?? ''); ?></td>
                                            <td><?php echo htmlspecialchars($row['status'] ?? ''); ?></td>
                                            <td><?php echo htmlspecialchars($row['mer'] ?? ''); ?></td>
                                            <td><?php echo htmlspecialchars($row['dem'] ?? ''); ?></td>
                                            <td><?php echo htmlspecialchars($row['remarks'] ?? ''); ?></td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="page-break second-page">
                        <div class="top-title">ARMY 2040: WORLD-CLASS, MULTI-MISSION READY, CROSS-DOMAIN CAPABLE</div>

                        <div class="top-tables">
                            <table class="mini-table">
                                <colgroup>
                                    <col style="width: 72%;">
                                    <col style="width: 28%;">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>GRADED TEST</th>
                                        <th>SCORE</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr><td>Pre-Lim</td><td></td></tr>
                                    <tr><td>Mid-Term</td><td></td></tr>
                                    <tr><td>Final</td><td></td></tr>
                                    <tr><td>TOTAL</td><td></td></tr>
                                    <tr><td>Relative Weight</td><td></td></tr>
                                    <tr><td>Civic Projects Involvement</td><td></td></tr>
                                </tbody>
                            </table>

                            <table class="mini-table mini-table-right">
                                <colgroup>
                                    <col style="width: 71%;">
                                    <col style="width: 29%;">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>COMPUTATION OF GRADES</th>
                                        <th>POINTS EARNED</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr><td>Attendance <span style="float:right; padding-right:10px;">(30%)</span></td><td></td></tr>
                                    <tr><td>Conduct /Aptitude <span style="float:right; padding-right:10px;">(30%)</span></td><td></td></tr>
                                    <tr><td>Written Examination <span style="float:right; padding-right:10px;">(40%)</span></td><td></td></tr>
                                    <tr><td>TOTAL <span style="float:right; padding-right:10px;">100%</span></td><td></td></tr>
                                    <tr><td style="font-weight:700;">FINAL GRADE</td><td></td></tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="section-title-page2">TABLE OFFENSES AND DEMERITS</div>

                        <div class="offense-table-wrap">
                            <table class="offense-table">
                                <colgroup>
                                    <col class="code-col">
                                    <col class="nature-col">
                                    <col class="penalty-col">
                                    <col class="penalty-col">
                                    <col class="penalty-col">
                                    <col class="penalty-col">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Nature of Offense</th>
                                        <th colspan="4">Penalty</th>
                                    </tr>
                                    <tr>
                                        <th></th>
                                        <th></th>
                                        <th>1<sup>st</sup></th>
                                        <th>2<sup>nd</sup></th>
                                        <th>3<sup>rd</sup></th>
                                        <th>4<sup>th</sup></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr><td>01</td><td class="nature">Reporting late during formation</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>02</td><td class="nature">Non-wearing of school ID</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>03</td><td class="nature">Unprescribed Uniform</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>04</td><td class="nature">Unprescribed Haircut</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>05</td><td class="nature">Improper footwear</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>06</td><td class="nature">Wearing cap</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>07</td><td class="nature">Wearing Earing (s)</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>08</td><td class="nature">Abusive Behavior Against the designated Leader</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>09</td><td class="nature">Cheating during examination</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>10</td><td class="nature">Lending School ID</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>11</td><td class="nature">Entering the Formation under the influence of liquor</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>12</td><td class="nature">Signing of attendance ahead of time</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>13</td><td class="nature">Making cat calls during formation</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>14</td><td class="nature">Using Cellphone during lectures</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>15</td><td class="nature">Signing attendance of another students</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>16</td><td class="nature">Misbehavior during formation</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>17</td><td class="nature">Escape during formation</td><td></td><td></td><td></td><td></td></tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="signatures">
                            <div class="sig-block">
                                <div class="sig-label">Prepared by:</div>
                                <div class="sig-name normal-case"><?php echo htmlspecialchars($signatures['admin_nco_name']); ?></div>
                                <div class="sig-role"><?php echo htmlspecialchars($signatures['admin_nco_role']); ?></div>
                            </div>
                            <div class="sig-block">
                                <div class="sig-label">Certified Correct by:</div>
                                <div class="sig-name"><?php echo htmlspecialchars($signatures['commandant_name']); ?></div>
                                <div class="sig-role"><?php echo htmlspecialchars($signatures['commandant_role']); ?></div>
                            </div>
                            <div class="sig-block">
                                <div class="sig-label">Noted by:</div>
                                <div class="sig-name"><?php echo htmlspecialchars($signatures['nstp_director_name']); ?></div>
                                <div class="sig-role"><?php echo htmlspecialchars($signatures['nstp_director_role']); ?></div>
                            </div>
                            <div class="sig-block">
                                <div class="sig-label">Authenticated by:</div>
                                <div class="sig-name"><?php echo htmlspecialchars($signatures['registrar_name']); ?></div>
                                <div class="sig-role"><?php echo htmlspecialchars($signatures['registrar_role']); ?></div>
                            </div>
                        </div>
                    </div>

                    <?php include '../templates_print/print_footer.php'; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <script>
        function goBackToSearch() {
            // Try to go back to the cadet individual report page
            const referrer = document.referrer;
            if (referrer && referrer.includes('cadet_individual_report.php')) {
                window.location.href = referrer;
            } else {
                // Fallback to the main search page
                window.location.href = 'cadet_individual_report.php';
            }
        }

        function autoFitText() {
            const elements = document.querySelectorAll('.autofit');

            elements.forEach(el => {
                let maxFont = 15;
                const minFont = 8;

                el.style.fontSize = maxFont + 'px';

                while (el.scrollWidth > el.clientWidth && maxFont > minFont) {
                    maxFont--;
                    el.style.fontSize = maxFont + 'px';
                }
            });
        }

        window.addEventListener('resize', autoFitText);
        window.addEventListener('beforeprint', autoFitText);
        window.addEventListener('load', function() {
            autoFitText();
            <?php if (isset($_GET['auto_print']) && (int)$_GET['auto_print'] === 1): ?>
            setTimeout(function() {
                autoFitText();
                window.print();
            }, 500);
            <?php endif; ?>
        });
    </script>
</body>
</html>
