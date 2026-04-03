<?php
// reports.php
// Professional Attendance Reports with Comprehensive Data Display

require_once '../config/database.php';
require_once '../includes/auth_check.php';
require_once '../includes/attendance_status_helper.php';
requireAdminLogin();

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Get filter parameters
$filter_platoon = isset($_GET['platoon']) ? $_GET['platoon'] : '';
$filter_company = isset($_GET['company']) ? $_GET['company'] : '';
$filter_cadet = isset($_GET['cadet_id']) ? intval($_GET['cadet_id']) : 0;
$filter_event = isset($_GET['event_id']) ? intval($_GET['event_id']) : 0;
$filter_status = rotcNormalizeAttendanceStatus(isset($_GET['status']) ? $_GET['status'] : '', 'excuse', true) ?? '';
$filter_search = isset($_GET['search']) ? trim($_GET['search']) : '';
$is_csv_export = isset($_GET['export']) && $_GET['export'] === 'csv';
$is_print_view = isset($_GET['view']) && $_GET['view'] === 'print';
$attendance_status_expr = rotcBuildUnifiedAttendanceStatusSql('eas', 'excuse');

// Pagination controls (server-side for large datasets)
$per_page_options = [25, 50, 100, 200, 500];
$per_page = isset($_GET['per_page']) ? intval($_GET['per_page']) : 50;
if (!in_array($per_page, $per_page_options, true)) {
    $per_page = 50;
}
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;

// Get unique platoons for filter
$platoons = $pdo->query("
    SELECT DISTINCT platoon 
    FROM cadet_accounts 
    WHERE platoon IS NOT NULL AND platoon != '' AND is_archived = FALSE 
    ORDER BY platoon
")->fetchAll(PDO::FETCH_COLUMN);

// Get unique companies for filter
$companies = $pdo->query("
    SELECT DISTINCT company 
    FROM cadet_accounts 
    WHERE company IS NOT NULL AND company != '' AND is_archived = FALSE 
    ORDER BY company
")->fetchAll(PDO::FETCH_COLUMN);

// Get all cadets for dropdown
$cadets = $pdo->query("
    SELECT id, first_name, last_name, email, platoon, company
    FROM cadet_accounts
    WHERE is_archived = FALSE AND status = 'approved'
    ORDER BY last_name, first_name
")->fetchAll();

// Get all events for dropdown
$events = $pdo->prepare("
    SELECT id, event_name, event_date, start_time, end_time 
    FROM events 
    WHERE deleted_at IS NULL 
    ORDER BY event_date DESC
");
$events->execute();
$events_list = $events->fetchAll();

$selected_cadet_label = '';
if ($filter_cadet > 0) {
    foreach ($cadets as $cadet_item) {
        if ((int)$cadet_item['id'] === $filter_cadet) {
            $selected_cadet_label = $cadet_item['last_name'] . ', ' . $cadet_item['first_name'] .
                ' (' . $cadet_item['platoon'] . ' - ' . $cadet_item['company'] . ')';
            break;
        }
    }
    if ($selected_cadet_label === '') {
        $selected_cadet_label = 'Cadet #' . $filter_cadet;
    }
}

$selected_event_label = '';
if ($filter_event > 0) {
    foreach ($events_list as $event_item) {
        if ((int)$event_item['id'] === $filter_event) {
            $selected_event_label = $event_item['event_name'] . ' (' . date('M j, Y', strtotime($event_item['event_date'])) . ')';
            break;
        }
    }
    if ($selected_event_label === '') {
        $selected_event_label = 'Event #' . $filter_event;
    }
}

// Build base query parts used by detail, summary, and export queries
$select_clause = "
    SELECT 
        c.id as cadet_id,
        c.first_name,
        c.last_name,
        c.email,
        c.platoon,
        c.company,
        c.course,
        e.id as event_id,
        e.event_name,
        e.event_date,
        e.start_time,
        e.end_time,
        e.location,
        eas.check_in_time,
        eas.check_out_time,
        NULLIF(eas.check_in_status, '') as raw_check_in_status,
        NULLIF(eas.check_out_status, '') as raw_check_out_status,
        ({$attendance_status_expr}) as attendance_status,
        eas.is_late_check_in,
        eas.is_early_check_out,
        eas.total_duration_minutes,
        eas.remarks,
        TIMEDIFF(eas.check_out_time, eas.check_in_time) as duration_formatted
";

$from_clause = "
    FROM cadet_accounts c
    CROSS JOIN events e
    LEFT JOIN event_attendance_summary eas ON e.id = eas.event_id AND c.id = eas.cadet_id
";

$where_clause = "
    WHERE c.is_archived = FALSE
    AND c.status = 'approved'
    AND e.deleted_at IS NULL
";

$params = [];

// Apply independent platoon filter (always applied if selected)
if (!empty($filter_platoon)) {
    $where_clause .= " AND c.platoon = :platoon";
    $params['platoon'] = $filter_platoon;
}

// Apply independent company filter (always applied if selected)
if (!empty($filter_company)) {
    $where_clause .= " AND c.company = :company";
    $params['company'] = $filter_company;
}

// Apply cadet filter
if ($filter_cadet > 0) {
    $where_clause .= " AND c.id = :cadet_id";
    $params['cadet_id'] = $filter_cadet;
}

// Apply event filter
if ($filter_event > 0) {
    $where_clause .= " AND e.id = :event_id";
    $params['event_id'] = $filter_event;
}

// Apply status filter
if (!empty($filter_status)) {
    $where_clause .= " AND ({$attendance_status_expr}) = :status";
    $params['status'] = $filter_status;
}

// Apply search filter
if (!empty($filter_search)) {
    $where_clause .= " AND (
        c.first_name LIKE :search_first
        OR c.last_name LIKE :search_last
        OR c.email LIKE :search_email
        OR e.event_name LIKE :search_event
        OR CONCAT(c.first_name, ' ', c.last_name) LIKE :search_fullname
    )";
    $search_value = '%' . $filter_search . '%';
    $params['search_first'] = $search_value;
    $params['search_last'] = $search_value;
    $params['search_email'] = $search_value;
    $params['search_event'] = $search_value;
    $params['search_fullname'] = $search_value;
}

// Shared bind helper for named parameters
$bindNamedParams = static function(PDOStatement $stmt, array $bindParams): void {
    foreach ($bindParams as $key => $value) {
        $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
};

function buildReportsUrl(array $params = []): string {
    $filtered_params = [];

    foreach ($params as $key => $value) {
        if ($value === '' || $value === null || $value === 0 || $value === '0') {
            continue;
        }

        $filtered_params[$key] = $value;
    }

    $query_string = http_build_query($filtered_params);
    return 'reports.php' . ($query_string !== '' ? '?' . $query_string : '');
}

function captureReportsTemplate(string $template_path): string {
    if (!file_exists($template_path)) {
        return '';
    }

    ob_start();
    include $template_path;
    return (string)ob_get_clean();
}

function getReportsPrintStylesheet(): string {
    $stylesheet_path = __DIR__ . '/../assets/css/print_styles.css';
    if (!file_exists($stylesheet_path)) {
        return '';
    }

    $stylesheet = file_get_contents($stylesheet_path);
    return $stylesheet === false ? '' : $stylesheet;
}

function formatReportStatusLabel(?string $status): string {
    return rotcFormatAttendanceStatusLabel($status, 'Absent');
}

function formatReportStatusClass(?string $status): string {
    $normalized_status = rotcNormalizeAttendanceStatus($status, 'excuse');
    return 'status-' . $normalized_status;
}

function normalizeReportAttendanceRecord(array $record): array {
    $record = rotcNormalizeAttendanceDisplayRecord($record);
    $record['check_in_display'] = rotcFormatAttendanceTimeDisplay(
        $record['check_in_time'] ?? null,
        $record['check_in_status'] ?? 'absent',
        'check_in'
    );
    $record['check_out_display'] = rotcFormatAttendanceTimeDisplay(
        $record['check_out_time'] ?? null,
        $record['check_out_status'] ?? 'absent',
        'check_out'
    );
    $record['attendance_status_class'] = formatReportStatusClass($record['attendance_status'] ?? 'absent');

    return $record;
}

function formatReportTimeValue(?string $time): string {
    $trimmed_time = trim((string)$time);
    if ($trimmed_time === '' || $trimmed_time === '00:00:00') {
        return 'N/A';
    }

    $timestamp = strtotime($trimmed_time);
    return $timestamp !== false ? date('g:i A', $timestamp) : $trimmed_time;
}

function formatReportCompanyLabel(?string $company): string {
    $trimmed_company = strtoupper(trim((string)$company));
    if ($trimmed_company === '') {
        return 'UNASSIGNED COMPANY';
    }

    $company_with_suffix = ['ALPHA', 'BRAVO', 'CHARLIE', 'DELTA', 'ECHO', 'FOXTROT'];
    return in_array($trimmed_company, $company_with_suffix, true)
        ? $trimmed_company . ' COMPANY'
        : $trimmed_company;
}

function formatReportPlatoonLabel(?string $platoon): string {
    $trimmed_platoon = trim((string)$platoon);
    if ($trimmed_platoon === '') {
        return 'UNASSIGNED PLATOON';
    }

    if (ctype_digit($trimmed_platoon)) {
        $number = (int)$trimmed_platoon;
        $suffix = 'TH';
        $last_two_digits = $number % 100;

        if ($last_two_digits < 11 || $last_two_digits > 13) {
            $last_digit = $number % 10;
            if ($last_digit === 1) {
                $suffix = 'ST';
            } elseif ($last_digit === 2) {
                $suffix = 'ND';
            } elseif ($last_digit === 3) {
                $suffix = 'RD';
            }
        }

        return $number . $suffix . ' PLATOON';
    }

    return strtoupper($trimmed_platoon) . ' PLATOON';
}

function getReportsPrintDocumentStyles(): string {
    return <<<'CSS'
/* ── Page setup ── */
@page {
    size: A4 portrait;
    margin: 10mm 12mm 2.54mm 12mm;
}

* { box-sizing: border-box; }

body {
    font-family: Arial, sans-serif;
    font-size: 9pt;
    line-height: 1.3;
    color: #000;
    background: #fff;
    padding-bottom: 100px;
}

/* ── Report page title ── */
.roster-title {
    margin: 6px 0 12px;
    text-align: center;
    font-size: 13pt;
    font-weight: bold;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.roster-meta {
    text-align: center;
    font-size: 8pt;
    color: #444;
    margin-bottom: 8px;
}

/* ── Active-filter summary bar ── */
.report-filter-summary {
    margin-bottom: 10px;
    border: 1px solid #999;
    padding: 5px 10px;
    font-size: 8pt;
    background: #f7f7f7;
}

/* ── EVENT BLOCK — one per event, page-break before each new event ── */
.event-block {
    margin-bottom: 20px;
    page-break-before: auto;
}

.event-block + .event-block {
    page-break-before: always;
}

/* Event info box — mimics the form in the image */
.event-info-box {
    width: 100%;
    border-collapse: collapse;
    border: 1.5px solid #000;
    margin-bottom: 0;
    table-layout: fixed;
}

.event-info-box td {
    padding: 5px 8px;
    font-size: 9pt;
    border: 1px solid #000;
    vertical-align: middle;
}

.event-info-box .info-label {
    font-weight: bold;
    width: 14%;
    background: #ececec;
    text-transform: uppercase;
    font-size: 8pt;
    white-space: nowrap;
}

.event-info-box .info-colon {
    width: 2%;
    text-align: center;
    background: #ececec;
    font-weight: bold;
}

.event-info-box .info-value {
    width: 34%;
}

/* ── Company banner inside an event ── */
.company-block {
    margin-top: 16px;
    page-break-inside: avoid;
}

.company-heading {
    background: #1a1a2e;
    color: #fff;
    padding: 5px 10px;
    font-size: 10.5pt;
    font-weight: bold;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    border: 1.5px solid #000;
    text-align: center;
    margin-bottom: 8px;
}

/* ── Platoon block ── */
.platoon-block {
    margin-bottom: 16px;
    page-break-inside: avoid;
}

.platoon-heading {
    background: #3a3a5c;
    color: #fff;
    padding: 4px 10px;
    font-size: 9pt;
    font-weight: bold;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    border: 1px solid #000;
    border-bottom: none;
    text-align: center;
}

/* ── Attendance table ── */
.roster-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    border: 1px solid #000;
}

.roster-table th {
    background: #d4d4d4;
    font-weight: bold;
    text-transform: uppercase;
    font-size: 7.5pt;
    letter-spacing: 0.2px;
    text-align: center;
    padding: 4px 5px;
    border: 1px solid #000;
}

.roster-table td {
    padding: 4px 5px;
    border: 1px solid #000;
    font-size: 8.5pt;
    vertical-align: middle;
    word-wrap: break-word;
}

/* Alternating row tint */
.roster-table tbody tr:nth-child(even) td {
    background: #f5f5f5;
}

/* Column widths — portrait A4, no event/date column (shown in header) */
.col-num  { width: 6%;  text-align: center; }
.col-name { width: 44%; }
.col-ci   { width: 20%; text-align: center; }
.col-co   { width: 20%; text-align: center; }
.col-stat { width: 10%; text-align: center; }

.report-cell-time,
.report-cell-status { white-space: nowrap; }

/* Status pill */
.status-pill {
    display: inline-block;
    padding: 1px 6px;
    border-radius: 8px;
    font-size: 7pt;
    font-weight: bold;
    text-transform: uppercase;
}
.status-present { color: #000; }
.status-late    { color: #000; }
.status-absent  { color: #000; }
.status-excuse  { color: #000; }

/* Subtotal row */
.roster-subtotal td {
    background: #eaeaea !important;
    font-weight: bold;
    font-size: 7.5pt;
    border-top: 1.5px solid #777;
}

/* Empty state */
.roster-empty {
    margin-top: 24px;
    border: 1px solid #000;
    padding: 20px;
    text-align: center;
    font-size: 11pt;
}

/* ── Overall summary table ── */
.summary-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 18px;
    page-break-inside: avoid;
    border: 1.5px solid #000;
}

.summary-table th {
    background: #1a1a2e;
    color: #fff;
    padding: 5px 8px;
    font-size: 8pt;
    text-align: center;
    border: 1px solid #000;
    text-transform: uppercase;
}

.summary-table td {
    padding: 4px 8px;
    font-size: 8.5pt;
    border: 1px solid #000;
    text-align: center;
}

.summary-table tbody tr:nth-child(even) td { background: #f5f5f5; }

/* ── Print colour preservation ── */
@media print {
    .no-print { display: none !important; }

    .company-heading,
    .platoon-heading,
    .roster-table th,
    .summary-table th,
    .event-info-box .info-label {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .roster-table tbody tr:nth-child(even) td,
    .summary-table tbody tr:nth-child(even) td {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .status-pill {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
}
CSS;
}

function renderReportsPrintBodyHtml(array $records, array $filters): string {
    // ── Active-filter label list ─────────────────────────────────────────────
    $active_filters = [];
    if ($filters['event_label'] !== '')  $active_filters[] = 'Event: '   . $filters['event_label'];
    if ($filters['cadet_label'] !== '')  $active_filters[] = 'Cadet: '   . $filters['cadet_label'];
    if ($filters['company']     !== '')  $active_filters[] = 'Company: ' . strtoupper($filters['company']);
    if ($filters['platoon']     !== '')  $active_filters[] = 'Platoon: ' . $filters['platoon'];
    if ($filters['status']      !== '')  $active_filters[] = 'Status: '  . formatReportStatusLabel($filters['status']);
    if ($filters['search']      !== '')  $active_filters[] = 'Search: '  . $filters['search'];

    // ── Group: event_id → company → platoon → rows ──────────────────────────
    // Preserves event meta (name, date, location, start_time, end_time) from first row per event
    $events_grouped = [];   // [event_id => ['meta' => […], 'companies' => [comp => [plat => [rows]]]]]
    foreach ($records as $rec) {
        $eid     = (int)($rec['event_id'] ?? 0);
        $comp    = strtoupper(trim((string)($rec['company'] ?? '')));
        $platoon = trim((string)($rec['platoon'] ?? ''));

        if (!isset($events_grouped[$eid])) {
            $events_grouped[$eid] = [
                'meta' => [
                    'event_name' => $rec['event_name']  ?? '',
                    'event_date' => $rec['event_date']  ?? '',
                    'location'   => $rec['location']    ?? '',
                    'start_time' => $rec['start_time']  ?? '',
                    'end_time'   => $rec['end_time']    ?? '',
                ],
                'companies' => [],
            ];
        }
        $events_grouped[$eid]['companies'][$comp][$platoon][] = $rec;
    }

    // Sort events by date, then name
    uasort($events_grouped, static function (array $a, array $b): int {
        $date_cmp = strcmp((string)$a['meta']['event_date'], (string)$b['meta']['event_date']);
        return $date_cmp !== 0 ? $date_cmp : strcmp((string)$a['meta']['event_name'], (string)$b['meta']['event_name']);
    });

    foreach ($events_grouped as &$ev) {
        ksort($ev['companies']);
        foreach ($ev['companies'] as &$plats) { ksort($plats); }
    }
    unset($ev, $plats);

    // ── Status-pill helper ───────────────────────────────────────────────────
    $statusPill = static function (?string $status, ?string $label): string {
        $normalized = rotcNormalizeAttendanceStatus((string)$status, 'excuse') ?? 'absent';
        $text = htmlspecialchars($label ?? formatReportStatusLabel($status));
        return '<span class="status-pill status-' . $normalized . '">' . $text . '</span>';
    };

    // ── Grand totals (across all events) ────────────────────────────────────
    $grand_total = $grand_present = $grand_late = $grand_absent = $grand_excuse = 0;
    foreach ($records as $rec) {
        $s = rotcNormalizeAttendanceStatus($rec['attendance_status'] ?? 'absent', 'excuse') ?? 'absent';
        $grand_total++;
        if ($s === 'present')      $grand_present++;
        elseif ($s === 'late')     $grand_late++;
        elseif ($s === 'excuse')   $grand_excuse++;
        else                       $grand_absent++;
    }

    ob_start();
    ?>
    <div class="roster-title">Attendance Report</div>

    <?php if (empty($records)): ?>
        <div class="roster-empty">No attendance records match the selected report filters.</div>
    <?php else: ?>

        <?php foreach ($events_grouped as $eid => $ev):
            $meta          = $ev['meta'];
            $event_name    = htmlspecialchars((string)$meta['event_name']);
            $event_date    = !empty($meta['event_date'])
                                ? htmlspecialchars(date('F j, Y', strtotime((string)$meta['event_date'])))
                                : 'N/A';
            $event_loc     = htmlspecialchars((string)($meta['location'] ?: 'N/A'));
            $event_start   = !empty($meta['start_time']) ? htmlspecialchars(date('g:i A', strtotime((string)$meta['start_time']))) : 'N/A';
            $event_end     = !empty($meta['end_time'])   ? htmlspecialchars(date('g:i A', strtotime((string)$meta['end_time'])))   : 'N/A';
            $event_time    = $event_start . ' – ' . $event_end;
        ?>
        <div class="event-block">

            <!-- ── Event info header (matches the image form layout) ── -->
            <table class="event-info-box">
                <tr>
                    <td class="info-label">Event Name</td>
                    <td class="info-colon">:</td>
                    <td class="info-value"><?php echo $event_name; ?></td>
                    <td class="info-label">Date</td>
                    <td class="info-colon">:</td>
                    <td class="info-value"><?php echo $event_date; ?></td>
                </tr>
                <tr>
                    <td class="info-label">Location</td>
                    <td class="info-colon">:</td>
                    <td class="info-value"><?php echo $event_loc; ?></td>
                    <td class="info-label">Time (Start/End)</td>
                    <td class="info-colon">:</td>
                    <td class="info-value"><?php echo $event_time; ?></td>
                </tr>
            </table>

            <?php foreach ($ev['companies'] as $company_raw => $platoons):
                $company_label = formatReportCompanyLabel($company_raw);

                // Company-level totals
                $comp_present = $comp_late = $comp_absent = $comp_excuse = 0;
                foreach ($platoons as $rows) {
                    foreach ($rows as $r) {
                        $s = rotcNormalizeAttendanceStatus($r['attendance_status'] ?? 'absent', 'excuse') ?? 'absent';
                        if ($s === 'present')    $comp_present++;
                        elseif ($s === 'late')   $comp_late++;
                        elseif ($s === 'excuse') $comp_excuse++;
                        else                     $comp_absent++;
                    }
                }
                $comp_total = $comp_present + $comp_late + $comp_absent + $comp_excuse;
            ?>
            <div class="company-block">
                <div class="company-heading">
                    <?php echo htmlspecialchars($company_label); ?>
                </div>

                <?php foreach ($platoons as $platoon_raw => $rows):
                    $platoon_label = formatReportPlatoonLabel($platoon_raw);
                    $plat_present = $plat_late = $plat_absent = $plat_excuse = 0;
                    foreach ($rows as $r) {
                        $s = rotcNormalizeAttendanceStatus($r['attendance_status'] ?? 'absent', 'excuse') ?? 'absent';
                        if ($s === 'present')    $plat_present++;
                        elseif ($s === 'late')   $plat_late++;
                        elseif ($s === 'excuse') $plat_excuse++;
                        else                     $plat_absent++;
                    }
                ?>
                <div class="platoon-block">
                    <div class="platoon-heading">
                        <?php echo htmlspecialchars($company_label . ' – ' . $platoon_label); ?>
                    </div>

                    <table class="roster-table">
                        <thead>
                            <tr>
                                <th class="col-num">#</th>
                                <th class="col-name">Cadet Name</th>
                                <th class="col-ci">Check-In Time</th>
                                <th class="col-co">Check-Out Time</th>
                                <th class="col-stat">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $idx => $rec): ?>
                            <tr>
                                <td class="col-num"><?php echo $idx + 1; ?></td>
                                <td class="col-name">
                                    <?php echo htmlspecialchars(
                                        trim((string)($rec['last_name'] ?? '') . ', ' . (string)($rec['first_name'] ?? '')) ?: 'N/A'
                                    ); ?>
                                </td>
                                <td class="col-ci report-cell-time">
                                    <?php echo htmlspecialchars($rec['check_in_display'] ?? formatReportTimeValue($rec['check_in_time'] ?? null)); ?>
                                </td>
                                <td class="col-co report-cell-time">
                                    <?php echo htmlspecialchars($rec['check_out_display'] ?? formatReportTimeValue($rec['check_out_time'] ?? null)); ?>
                                </td>
                                <td class="col-stat report-cell-status">
                                    <?php echo $statusPill($rec['attendance_status'] ?? null, $rec['attendance_status_label'] ?? null); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <!-- Platoon subtotal -->
                        <tr class="roster-subtotal">
                            <td colspan="2" style="text-align:right; padding-right:8px;">
                                Subtotal (<?php echo count($rows); ?> cadets):
                            </td>
                            <td colspan="3">
                                Present:&nbsp;<?php echo $plat_present; ?>
                                &nbsp; Late:&nbsp;<?php echo $plat_late; ?>
                                &nbsp; Absent:&nbsp;<?php echo $plat_absent; ?>
                                &nbsp; Excused:&nbsp;<?php echo $plat_excuse; ?>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                </div><!-- /.platoon-block -->
                <?php endforeach; ?>

            </div><!-- /.company-block -->
            <?php endforeach; ?>

        </div><!-- /.event-block -->
        <?php endforeach; ?>



    <?php endif; ?>
    <?php

    return trim((string)ob_get_clean());
}

function renderReportsPrintDocumentHtml(
    array $records,
    array $filters,
    bool $include_controls = false,
    string $return_url = ''
): string {
    $header_html = captureReportsTemplate(__DIR__ . '/../templates_print/print_header.php');
    $footer_html = captureReportsTemplate(__DIR__ . '/../templates_print/print_footer.php');

    ob_start();
    ?>
    <div class="print-container">
        <?php if ($include_controls): ?>
            <div class="button-container no-print">
                <button onclick="window.print()" class="print-button">
                    <i class="fas fa-print"></i>
                    PRINT REPORT
                </button>
                <a href="<?php echo htmlspecialchars($return_url); ?>" class="back-button">
                    <i class="fas fa-arrow-left"></i>
                    BACK TO REPORTS
                </a>
            </div>
        <?php endif; ?>

        <?php echo $header_html; ?>
        <?php echo renderReportsPrintBodyHtml($records, $filters); ?>
        <?php echo $footer_html; ?>
    </div>
    <?php

    return trim((string)ob_get_clean());
}

$report_sort_order = "
    ORDER BY e.event_date ASC,
             e.event_name ASC,
             c.company ASC,
             c.platoon ASC,
             c.last_name ASC,
             c.first_name ASC
";

// Get total records for pagination info
$count_query = "SELECT COUNT(*) as total " . $from_clause . $where_clause;
$count_stmt = $pdo->prepare($count_query);
$bindNamedParams($count_stmt, $params);
$count_stmt->execute();
$total_records = (int)$count_stmt->fetchColumn();

$total_pages = max(1, (int)ceil($total_records / $per_page));
if ($page > $total_pages) {
    $page = $total_pages;
}
$offset = ($page - 1) * $per_page;

// Execute main query (paginated for large dataset handling)
$query = $select_clause . $from_clause . $where_clause . $report_sort_order . "
    LIMIT :limit OFFSET :offset
";
$query_params = $params;
$query_params['limit'] = $per_page;
$query_params['offset'] = $offset;

$stmt = $pdo->prepare($query);
$bindNamedParams($stmt, $query_params);
$stmt->execute();
$report_data = $stmt->fetchAll();
$report_data = array_map('normalizeReportAttendanceRecord', $report_data);

// Calculate summary statistics
$summary_query = "
    SELECT
        COUNT(*) as total_records,
        COUNT(DISTINCT c.id) as total_cadets,
        COUNT(DISTINCT e.id) as total_events,
        SUM(CASE WHEN {$attendance_status_expr} = 'present' THEN 1 ELSE 0 END) as present_count,
        SUM(CASE WHEN {$attendance_status_expr} = 'late' THEN 1 ELSE 0 END) as late_count,
        SUM(CASE WHEN {$attendance_status_expr} = 'absent' THEN 1 ELSE 0 END) as absent_count,
        SUM(CASE WHEN {$attendance_status_expr} = 'excuse' THEN 1 ELSE 0 END) as excuse_count
    " . $from_clause . $where_clause;

$summary_stmt = $pdo->prepare($summary_query);
$bindNamedParams($summary_stmt, $params);
$summary_stmt->execute();
$summary_row = $summary_stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$summary_stats = [
    'total_records' => $total_records,
    'total_cadets' => (int)($summary_row['total_cadets'] ?? 0),
    'total_events' => (int)($summary_row['total_events'] ?? 0),
    'present_count' => (int)($summary_row['present_count'] ?? 0),
    'late_count' => (int)($summary_row['late_count'] ?? 0),
    'absent_count' => (int)($summary_row['absent_count'] ?? 0),
    'excuse_count' => (int)($summary_row['excuse_count'] ?? 0),
    'attendance_rate' => 0
];

$total_expected = (int)$summary_stats['total_records'];
$attended_count = $summary_stats['present_count'] + $summary_stats['late_count'];

if ($total_expected > 0) {
    $summary_stats['attendance_rate'] = round(($attended_count / $total_expected) * 100, 2);
}

$start_record = $total_records > 0 ? ($offset + 1) : 0;
$end_record = $total_records > 0 ? min($offset + $per_page, $total_records) : 0;

$base_query_params = $_GET;
unset($base_query_params['page'], $base_query_params['export'], $base_query_params['per_page']);
$pagination_start = max(1, $page - 2);
$pagination_end = min($total_pages, $page + 2);

// Stream full filtered dataset as CSV on demand (memory-safe for large exports)
if ($is_csv_export) {
    $export_query = $select_clause . $from_clause . $where_clause . $report_sort_order;
    $export_stmt = $pdo->prepare($export_query);
    $bindNamedParams($export_stmt, $params);
    $export_stmt->execute();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="attendance_report_' . date('Y-m-d_H-i-s') . '.csv"');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Date',
        'Cadet Name',
        'Email Address',
        'Platoon',
        'Company',
        'Course',
        'Event Name',
        'Event Location',
        'Start Time',
        'End Time',
        'Check-in Time',
        'Check-out Time',
        'Attendance Status',
        'Late Check-in',
        'Early Check-out',
        'Duration (minutes)',
        'Remarks'
    ]);

    while ($record = $export_stmt->fetch(PDO::FETCH_ASSOC)) {
        $record = normalizeReportAttendanceRecord($record);

        fputcsv($output, [
            $record['event_date'] ? date('Y-m-d', strtotime($record['event_date'])) : '',
            ($record['last_name'] ?? '') . ', ' . ($record['first_name'] ?? ''),
            $record['email'] ?? '',
            $record['platoon'] ?? '',
            $record['company'] ?? '',
            $record['course'] ?? '',
            $record['event_name'] ?? '',
            $record['location'] ?? '',
            $record['start_time'] ?? '',
            $record['end_time'] ?? '',
            $record['check_in_time'] ?? '',
            $record['check_out_time'] ?? '',
            $record['attendance_status_label'] ?? 'Absent',
            !empty($record['is_late_check_in']) ? 'Yes' : 'No',
            !empty($record['is_early_check_out']) ? 'Yes' : 'No',
            $record['total_duration_minutes'] ?? 0,
            $record['remarks'] ?? ''
        ]);
    }

    fputcsv($output, []);
    fputcsv($output, ['SUMMARY STATISTICS']);
    fputcsv($output, ['Total Records', $summary_stats['total_records']]);
    fputcsv($output, ['Total Cadets', $summary_stats['total_cadets']]);
    fputcsv($output, ['Total Events', $summary_stats['total_events']]);
    fputcsv($output, ['Present', $summary_stats['present_count']]);
    fputcsv($output, ['Late', $summary_stats['late_count']]);
    fputcsv($output, ['Absent', $summary_stats['absent_count']]);
    fputcsv($output, ['Excused', $summary_stats['excuse_count']]);
    fputcsv($output, ['Attendance Rate', $summary_stats['attendance_rate'] . '%']);
    fclose($output);
    exit;
}

$report_document_params = [
    'platoon' => $filter_platoon,
    'company' => $filter_company,
    'cadet_id' => $filter_cadet,
    'event_id' => $filter_event,
    'status' => $filter_status,
    'search' => $filter_search
];

$report_document_filters = [
    'platoon' => $filter_platoon,
    'company' => $filter_company,
    'status' => $filter_status,
    'search' => $filter_search,
    'event_label' => $selected_event_label,
    'cadet_label' => $selected_cadet_label
];

if ($is_print_view) {
    $print_query = $select_clause . $from_clause . $where_clause . $report_sort_order;
    $print_stmt = $pdo->prepare($print_query);
    $bindNamedParams($print_stmt, $params);
    $print_stmt->execute();
    $print_records = array_map('normalizeReportAttendanceRecord', $print_stmt->fetchAll(PDO::FETCH_ASSOC));
    $report_return_url = buildReportsUrl($report_document_params);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Attendance Report Print</title>
        <link rel="stylesheet" href="../assets/css/print_styles.css">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getReportsPrintDocumentStyles(); ?>
        </style>
    </head>
    <body>
        <?php echo renderReportsPrintDocumentHtml($print_records, $report_document_filters, true, $report_return_url); ?>
    </body>
    </html>
    <?php
    exit;
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Reports - Professional Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { 
            font-family: 'Inter', sans-serif; 
            background: #f3f4f6;
        }
        
        .report-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        .report-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        }
        
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 16px;
            padding: 20px;
            color: white;
        }
        
        .filter-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            margin-bottom: 24px;
        }
        
        .filter-select, .filter-input, .filter-date {
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            padding: 10px 14px;
            font-size: 14px;
            transition: all 0.2s;
            width: 100%;
        }
        
        .filter-select:focus, .filter-input:focus, .filter-date:focus {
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
        
        .btn-table {
            background: white;
            border: 1px solid #e5e7eb;
            color: #4b5563;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .btn-table:hover {
            border-color: #3b82f6;
            background: #f0f9ff;
            color: #1e40af;
        }
        
        .btn-table.active {
            background: #3b82f6;
            border-color: #3b82f6;
            color: white;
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
        }
        
        .status-late {
            background: #fed7aa;
            color: #92400e;
        }
        
        .status-absent {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .status-excuse {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .table-container {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .reports-data-table {
            width: 100%;
            min-width: 1120px;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 0;
        }

        .reports-data-table th,
        .reports-data-table td {
            width: 12.5%;
            padding: 1rem 1.25rem;
            vertical-align: middle;
        }

        .reports-data-table td {
            color: #111827;
            word-break: break-word;
        }

        .reports-data-table .report-nowrap {
            white-space: nowrap;
        }
        
        .table-header {
            background: linear-gradient(135deg, #1a365d 0%, #2d3748 100%);
            color: white;
            padding: 20px;
        }
        
        .table-row:hover {
            background: #f9fafb;
        }
        
        .main-content {
            margin-left: 18rem;
            transition: margin-left 0.3s ease;
        }
        
        .main-content.sidebar-collapsed {
            margin-left: 5rem;
        }
        
        @media print {
            .sidebar, .filter-card, .btn-primary, .btn-secondary, .no-print {
                display: none !important;
            }
            .main-content {
                margin-left: 0 !important;
            }
            .report-card, .table-container {
                box-shadow: none;
                border: 1px solid #e5e7eb;
            }
            .stat-card {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
        
        .progress-bar {
            height: 8px;
            border-radius: 4px;
            background: #e5e7eb;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            transition: width 0.3s ease;
        }
        
        .animate-fade-in {
            animation: fadeIn 0.5s ease-out forwards;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .sticky-header {
            position: sticky;
            top: 0;
            background: white;
            z-index: 10;
        }
        
        .dataTables_wrapper {
            padding: 20px;
        }
        
        .search-box {
            padding: 10px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            width: 300px;
        }
        
        .active-filters {
            background: #f0f9ff;
            border: 1px solid #bae6fd;
            border-radius: 8px;
            padding: 10px 15px;
            margin-top: 10px;
        }
        
        .filter-tag {
            background: white;
            border: 1px solid #cbd5e1;
            border-radius: 20px;
            padding: 4px 12px;
            font-size: 12px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .filter-tag i {
            color: #64748b;
        }
        /* Tooltip styles */
        .chart-tooltip {
            background: rgba(0, 0, 0, 0.8);
            color: white;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 12px;
            pointer-events: none;
        }

        /* Table controls */
        .table-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 20px;
        }

        .per-page-selector {
            display: flex;
            align-items: center;
            gap: 10px;
            background: white;
            padding: 8px 16px;
            border-radius: 40px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
        }

        .per-page-selector span {
            font-size: 14px;
            font-weight: 500;
            color: #4b5563;
        }

        .per-page-buttons {
            display: flex;
            gap: 5px;
        }

        .page-size-btn {
            width: 40px;
            height: 40px;
            border-radius: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.2s;
            border: 1px solid #e5e7eb;
            background: white;
            color: #4b5563;
            cursor: pointer;
        }

        .page-size-btn:hover {
            border-color: #3b82f6;
            background: #f0f9ff;
            color: #1e40af;
            transform: translateY(-2px);
        }

        .page-size-btn.active {
            background: #3b82f6;
            border-color: #3b82f6;
            color: white;
            box-shadow: 0 4px 10px rgba(59, 130, 246, 0.3);
        }

        .table-stats-badge {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            color: white;
            padding: 8px 20px;
            border-radius: 40px;
            font-size: 14px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 4px 10px rgba(99, 102, 241, 0.3);
        }

        .table-stats-badge i {
            font-size: 16px;
        }

        .quick-jump {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .quick-jump-input {
            width: 70px;
            border: 1px solid #e5e7eb;
            border-radius: 30px;
            padding: 8px 12px;
            font-size: 14px;
            text-align: center;
            transition: all 0.2s;
        }

        .quick-jump-input:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .quick-jump-btn {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 30px;
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.2s;
        }

        .quick-jump-btn:hover {
            border-color: #3b82f6;
            background: #f0f9ff;
            color: #1e40af;
        }
    </style>
</head>
<body class="bg-gray-50">
    <?php include 'dashboard_header.php'; ?>
    
    <div class="main-content min-h-screen transition-all duration-300" id="mainContent">
        <!-- Header -->
        <div class="bg-white border-b border-gray-200 px-8 py-6 no-print sticky-header">
            <div>
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Attendance Reports</h1>
                    <p class="text-gray-600 mt-1">Comprehensive attendance analytics with detailed breakdown</p>
                </div>
            </div>
            
            <!-- Active Filters Display -->
            <?php if (!empty($filter_platoon) || !empty($filter_company) || !empty($filter_status) || !empty($filter_search) || $filter_event > 0 || $filter_cadet > 0): ?>
            <div class="active-filters flex flex-wrap items-center gap-2 mt-4">
                <span class="text-sm font-medium text-gray-700 mr-2"><i class="fas fa-filter mr-1"></i>Active Filters:</span>
                
                <?php if (!empty($filter_platoon)): ?>
                <span class="filter-tag">
                    <i class="fas fa-users"></i> Platoon: <?php echo htmlspecialchars($filter_platoon); ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['platoon' => ''])); ?>" class="ml-1 text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </a>
                </span>
                <?php endif; ?>
                
                <?php if (!empty($filter_company)): ?>
                <span class="filter-tag">
                    <i class="fas fa-building"></i> Company: <?php echo htmlspecialchars($filter_company); ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['company' => ''])); ?>" class="ml-1 text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </a>
                </span>
                <?php endif; ?>

                <?php if ($filter_cadet > 0): ?>
                <span class="filter-tag">
                    <i class="fas fa-user"></i> Cadet: <?php echo htmlspecialchars($selected_cadet_label); ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['cadet_id' => ''])); ?>" class="ml-1 text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </a>
                </span>
                <?php endif; ?>

                <?php if ($filter_event > 0): ?>
                <span class="filter-tag">
                    <i class="fas fa-calendar-alt"></i> Event: <?php echo htmlspecialchars($selected_event_label); ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['event_id' => ''])); ?>" class="ml-1 text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </a>
                </span>
                <?php endif; ?>
                
                <?php if (!empty($filter_status)): ?>
                <span class="filter-tag">
                    <i class="fas fa-tag"></i> Status: <?php echo ucfirst($filter_status); ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => ''])); ?>" class="ml-1 text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </a>
                </span>
                <?php endif; ?>
                
                <?php if (!empty($filter_search)): ?>
                <span class="filter-tag">
                    <i class="fas fa-search"></i> Search: "<?php echo htmlspecialchars($filter_search); ?>"
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['search' => ''])); ?>" class="ml-1 text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </a>
                </span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Main Content -->
        <div class="px-8 py-6">
            <!-- Filter Section -->
            <div class="filter-card no-print">
                <h2 class="text-lg font-semibold text-gray-900 mb-4">Filter Reports</h2>
                <form method="GET" action="" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">By Event</label>
                            <select name="event_id" class="filter-select">
                                <option value="">All Events</option>
                                <?php foreach ($events_list as $event): ?>
                                    <option value="<?php echo $event['id']; ?>" <?php echo $filter_event == $event['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($event['event_name']); ?> 
                                        (<?php echo date('M j, Y', strtotime($event['event_date'])); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">By Cadet</label>
                            <select name="cadet_id" class="filter-select">
                                <option value="">All Cadets</option>
                                <?php foreach ($cadets as $cadet): ?>
                                    <option value="<?php echo $cadet['id']; ?>" <?php echo $filter_cadet == $cadet['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cadet['last_name'] . ', ' . $cadet['first_name']); ?>
                                        (<?php echo htmlspecialchars($cadet['platoon'] . ' - ' . $cadet['company']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Platoon</label>
                            <select name="platoon" class="filter-select">
                                <option value="">All Platoons</option>
                                <?php foreach ($platoons as $p): ?>
                                    <option value="<?php echo htmlspecialchars($p); ?>" <?php echo $filter_platoon == $p ? 'selected' : ''; ?>>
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
                                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $filter_company == $c ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(formatReportCompanyLabel($c)); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
                            <select name="status" class="filter-select">
                                <option value="">All Status</option>
                                <option value="present" <?php echo $filter_status == 'present' ? 'selected' : ''; ?>>Present</option>
                                <option value="late" <?php echo $filter_status == 'late' ? 'selected' : ''; ?>>Late</option>
                                <option value="absent" <?php echo $filter_status == 'absent' ? 'selected' : ''; ?>>Absent</option>
                                <option value="excuse" <?php echo $filter_status == 'excuse' ? 'selected' : ''; ?>>Excused</option>
                            </select>
                        </div>
                        
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Search</label>
                            <input type="text" name="search" class="filter-input" placeholder="Name, event, platoon..." 
                                   value="<?php echo htmlspecialchars($filter_search); ?>">
                        </div>
                    </div>
                    
                    <div class="flex justify-end gap-2">
                        <button type="submit" class="btn-primary flex items-center gap-2">
                            <i class="fas fa-filter"></i>
                            Generate Report
                        </button>
                        <button type="submit" name="view" value="print" formtarget="_blank" class="btn-primary flex items-center gap-2">
                            <i class="fas fa-print"></i>
                            Print Report
                        </button>
                        <a href="reports.php" class="btn-primary flex items-center gap-2">
                            <i class="fas fa-redo"></i>
                            Reset All Filters
                        </a>
                    </div>
                </form>
            </div>
            
            <!-- Status Distribution Cards -->
            <div class="mb-8">
                <h4 class="text-sm font-semibold text-gray-700 mb-2">Attendance Status</h4>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <div class="bg-green-50 rounded-xl p-4 border-l-4 border-green-500">
                        <p class="text-sm text-green-600 font-medium">Present</p>
                        <p class="text-2xl font-bold text-green-700"><?php echo number_format($summary_stats['present_count']); ?></p>
                        <p class="text-xs text-green-600 mt-1"><?php echo $total_expected > 0 ? round(($summary_stats['present_count'] / $total_expected) * 100, 1) : 0; ?>% of total</p>
                    </div>
                    
                    <div class="bg-yellow-50 rounded-xl p-4 border-l-4 border-yellow-500">
                        <p class="text-sm text-yellow-600 font-medium">Late</p>
                        <p class="text-2xl font-bold text-yellow-700"><?php echo number_format($summary_stats['late_count']); ?></p>
                        <p class="text-xs text-yellow-600 mt-1"><?php echo $total_expected > 0 ? round(($summary_stats['late_count'] / $total_expected) * 100, 1) : 0; ?>% of total</p>
                    </div>
                    
                    <div class="bg-red-50 rounded-xl p-4 border-l-4 border-red-500">
                        <p class="text-sm text-red-600 font-medium">Absent</p>
                        <p class="text-2xl font-bold text-red-700"><?php echo number_format($summary_stats['absent_count']); ?></p>
                        <p class="text-xs text-red-600 mt-1"><?php echo $total_expected > 0 ? round(($summary_stats['absent_count'] / $total_expected) * 100, 1) : 0; ?>% of total</p>
                    </div>
                    
                    <div class="bg-blue-50 rounded-xl p-4 border-l-4 border-blue-500">
                        <p class="text-sm text-blue-600 font-medium">Excused</p>
                        <p class="text-2xl font-bold text-blue-700"><?php echo number_format($summary_stats['excuse_count']); ?></p>
                        <p class="text-xs text-blue-600 mt-1"><?php echo $total_expected > 0 ? round(($summary_stats['excuse_count'] / $total_expected) * 100, 1) : 0; ?>% of total</p>
                    </div>
                </div>
            </div>
            
            <!-- Detailed Attendance Table with Integrated Per Page Selector -->
            <div class="mb-8" id="reportTableSection">
                <div class="table-controls">
                    <div class="per-page-selector">
                        <span><i class="fas fa-table mr-2 text-blue-500"></i>Rows per page:</span>
                        <div class="per-page-buttons">
                            <?php foreach ($per_page_options as $size): ?>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['per_page' => $size, 'page' => 1])); ?>" 
                                   class="page-size-btn <?php echo $per_page == $size ? 'active' : ''; ?>">
                                    <?php echo $size; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="flex items-center gap-3">
                        <div class="table-stats-badge">
                            <i class="fas fa-chart-bar"></i>
                            <span>Showing <?php echo number_format($start_record); ?>-<?php echo number_format($end_record); ?> of <?php echo number_format($total_records); ?></span>
                        </div>
                        
                        <?php if ($total_pages > 1): ?>
                        <div class="quick-jump">
                            <input type="number" id="quickJumpInput" class="quick-jump-input" min="1" max="<?php echo $total_pages; ?>" placeholder="Page">
                            <button type="button" onclick="quickJump()" class="quick-jump-btn">
                                <i class="fas fa-arrow-right"></i>
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="table-container">
                    <div class="overflow-x-auto">
                        <table class="w-full reports-data-table">
                            <colgroup>
                                <col style="width: 12.5%;">
                                <col style="width: 12.5%;">
                                <col style="width: 12.5%;">
                                <col style="width: 12.5%;">
                                <col style="width: 12.5%;">
                                <col style="width: 12.5%;">
                                <col style="width: 12.5%;">
                                <col style="width: 12.5%;">
                            </colgroup>
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cadet Name</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Event Name</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Company</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Platoon</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Check-in Time</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Check-out Time</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php if (empty($report_data)): ?>
                                    <tr>
                                        <td colspan="8" class="px-6 py-12 text-center">
                                            <div class="mx-auto w-24 h-24 mb-4 rounded-full bg-gradient-to-br from-gray-100 to-gray-200 flex items-center justify-center">
                                                <i class="fas fa-chart-bar text-gray-400 text-3xl"></i>
                                            </div>
                                            <h3 class="text-lg font-semibold text-gray-700 mb-2">No Records Found</h3>
                                            <p class="text-gray-500 max-w-md mx-auto mb-6">
                                                No attendance records match your current filters. Try adjusting your search criteria.
                                            </p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($report_data as $record): ?>
                                        <tr class="table-row">
                                            <td class="px-6 py-4">
                                                <div class="font-medium text-gray-900">
                                                    <?php echo htmlspecialchars($record['last_name'] . ', ' . $record['first_name']); ?>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="font-medium text-gray-900"><?php echo htmlspecialchars($record['event_name']); ?></div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <?php echo date('M j, Y', strtotime($record['event_date'])); ?>
                                            </td>
                                            <td class="px-6 py-4"><?php echo htmlspecialchars($record['company'] ?: 'Ã¢â‚¬â€'); ?></td>
                                            <td class="px-6 py-4"><?php echo htmlspecialchars($record['platoon'] ?: 'Ã¢â‚¬â€'); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <?php echo htmlspecialchars($record['check_in_display'] ?? ''); ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <?php echo htmlspecialchars($record['check_out_display'] ?? ''); ?>
                                            </td>
                                            <td class="px-6 py-4">
                                                <span class="status-badge <?php echo htmlspecialchars($record['attendance_status_class']); ?>">
                                                    <?php echo htmlspecialchars($record['attendance_status_label']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <?php if ($total_pages > 1): ?>
                <div class="mt-6 flex flex-col md:flex-row items-center justify-between gap-4 no-print">
                    <div class="flex items-center gap-2 text-sm text-gray-600">
                        <i class="fas fa-info-circle text-blue-500"></i>
                        <span>Page <span class="font-semibold"><?php echo $page; ?></span> of <span class="font-semibold"><?php echo $total_pages; ?></span></span>
                    </div>
                    
                    <div class="flex flex-wrap items-center gap-2">
                        <?php if ($page > 1): ?>
                            <a href="?<?php echo http_build_query(array_merge($base_query_params, ['per_page' => $per_page, 'page' => 1])); ?>" 
                               class="btn-table" title="First Page">
                                <i class="fas fa-angle-double-left"></i>
                            </a>
                            <a href="?<?php echo http_build_query(array_merge($base_query_params, ['per_page' => $per_page, 'page' => $page - 1])); ?>" 
                               class="btn-table">
                                <i class="fas fa-chevron-left"></i> Prev
                            </a>
                        <?php else: ?>
                            <span class="btn-table opacity-50 cursor-not-allowed">
                                <i class="fas fa-angle-double-left"></i>
                            </span>
                            <span class="btn-table opacity-50 cursor-not-allowed">
                                <i class="fas fa-chevron-left"></i> Prev
                            </span>
                        <?php endif; ?>

                        <?php for ($page_number = $pagination_start; $page_number <= $pagination_end; $page_number++): ?>
                            <a href="?<?php echo http_build_query(array_merge($base_query_params, ['per_page' => $per_page, 'page' => $page_number])); ?>" 
                               class="btn-table <?php echo $page_number === $page ? 'active' : ''; ?>">
                                <?php echo $page_number; ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($page < $total_pages): ?>
                            <a href="?<?php echo http_build_query(array_merge($base_query_params, ['per_page' => $per_page, 'page' => $page + 1])); ?>" 
                               class="btn-table">
                                Next <i class="fas fa-chevron-right"></i>
                            </a>
                            <a href="?<?php echo http_build_query(array_merge($base_query_params, ['per_page' => $per_page, 'page' => $total_pages])); ?>" 
                               class="btn-table" title="Last Page">
                                <i class="fas fa-angle-double-right"></i>
                            </a>
                        <?php else: ?>
                            <span class="btn-table opacity-50 cursor-not-allowed">
                                Next <i class="fas fa-chevron-right"></i>
                            </span>
                            <span class="btn-table opacity-50 cursor-not-allowed">
                                <i class="fas fa-angle-double-right"></i>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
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
        
        // Initialize page behaviors
        document.addEventListener('DOMContentLoaded', function() {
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
            
        });
        
        let reportTableRequestController = null;

        function setReportTableLoading(isLoading) {
            const section = document.getElementById('reportTableSection');
            if (!section) {
                return;
            }

            section.style.opacity = isLoading ? '0.6' : '1';
            section.style.pointerEvents = isLoading ? 'none' : '';
            section.setAttribute('aria-busy', isLoading ? 'true' : 'false');
        }

        async function loadReportTable(url, pushState = true) {
            const currentSection = document.getElementById('reportTableSection');
            const targetUrl = new URL(url, window.location.href);

            if (!currentSection) {
                window.location.href = targetUrl.toString();
                return;
            }

            if (reportTableRequestController) {
                reportTableRequestController.abort();
            }

            const controller = new AbortController();
            reportTableRequestController = controller;
            setReportTableLoading(true);

            try {
                const response = await fetch(targetUrl.toString(), {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    signal: controller.signal
                });

                if (!response.ok) {
                    throw new Error('Failed to load the requested page.');
                }

                const html = await response.text();
                const parsedDocument = new DOMParser().parseFromString(html, 'text/html');
                const nextSection = parsedDocument.getElementById('reportTableSection');

                if (!nextSection) {
                    window.location.href = targetUrl.toString();
                    return;
                }

                currentSection.replaceWith(nextSection);

                if (pushState) {
                    window.history.pushState({ reportTable: true }, '', targetUrl.toString());
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    window.location.href = targetUrl.toString();
                }
            } finally {
                if (reportTableRequestController === controller) {
                    reportTableRequestController = null;
                    setReportTableLoading(false);
                }
            }
        }

        document.addEventListener('click', function(e) {
            const link = e.target.closest('#reportTableSection a.page-size-btn[href], #reportTableSection a.btn-table[href]');

            if (!link || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                return;
            }

            const targetUrl = new URL(link.href, window.location.href);
            if (targetUrl.pathname !== window.location.pathname) {
                return;
            }

            e.preventDefault();
            loadReportTable(targetUrl.toString());
        });

        window.addEventListener('popstate', function() {
            if (document.getElementById('reportTableSection')) {
                loadReportTable(window.location.href, false);
            }
        });

        // Quick jump function
        function quickJump() {
            const input = document.getElementById('quickJumpInput');
            if (!input) {
                return;
            }

            const page = parseInt(input.value, 10);
            const maxPage = parseInt(input.max, 10) || 1;

            if (page && page >= 1 && page <= maxPage) {
                const urlParams = new URLSearchParams(window.location.search);
                const currentPerPage = urlParams.get('per_page') || '<?php echo $per_page; ?>';

                urlParams.set('page', page);
                urlParams.set('per_page', currentPerPage);

                loadReportTable('?' + urlParams.toString());
            } else {
                alert('Please enter a valid page number between 1 and ' + maxPage);
                input.focus();
            }
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && e.target.id === 'quickJumpInput') {
                e.preventDefault();
                quickJump();
            }
        });
    </script>
</body>
</html>
