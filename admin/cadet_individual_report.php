<?php
// cadet_individual_report.php
// Individual Cadet Report with Print Functionality

require_once '../config/database.php';
require_once '../includes/auth_check.php';
require_once '../includes/attendance_status_helper.php';
require_once '../includes/signature_settings.php';
requireAdminLogin();

// Get cadet ID from URL
$cadet_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$requested_action = isset($_GET['action']) ? trim((string)$_GET['action']) : '';
$search_error = isset($_GET['error']) ? trim((string)$_GET['error']) : '';
$cadet_search_term = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
$cadet_search_platoon = isset($_GET['platoon']) ? trim((string)$_GET['platoon']) : '';
$cadet_search_company = isset($_GET['company']) ? trim((string)$_GET['company']) : '';
$action = $cadet_id > 0
    ? (in_array($requested_action, ['view', 'print'], true) ? $requested_action : 'view')
    : 'search';

function normalizeCadetReportAttendanceStatus(?string $status): string {
    $normalized_status = rotcNormalizeAttendanceStatus($status, 'excuse');

    return $normalized_status === 'incomplete' ? 'absent' : $normalized_status;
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

function formatCadetReportFieldValue($value, bool $uppercase = false): string {
    $text = trim((string)$value);
    if ($text === '') {
        return 'N/A';
    }

    return $uppercase ? strtoupper($text) : $text;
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

function hasCadetProfileImage(?string $filename): bool {
    if (empty($filename)) {
        return false;
    }

    $basename = basename($filename);
    $path = __DIR__ . '/../uploads/profile_images/' . $basename;
    return file_exists($path);
}

function getCadetProfileImageUrl(?string $filename): string {
    if (hasCadetProfileImage($filename)) {
        return '../uploads/profile_images/' . rawurlencode(basename($filename));
    }

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 80 80"><rect width="80" height="80" fill="#e2e8f0"/><circle cx="40" cy="28" r="18" fill="#94a3b8"/><path d="M20 66c0-11 9-20 20-20s20 9 20 20" fill="#94a3b8"/></svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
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

function buildCadetReportUrl(string $path, array $params = []): string {
    $query_params = [];
    foreach ($params as $key => $value) {
        if ($value === null) {
            continue;
        }

        if (is_int($value)) {
            if ($value <= 0) {
                continue;
            }
            $query_params[$key] = $value;
            continue;
        }

        $string_value = trim((string)$value);
        if ($string_value === '') {
            continue;
        }

        $query_params[$key] = $string_value;
    }

    return empty($query_params) ? $path : $path . '?' . http_build_query($query_params);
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

$report_context = [
    'report_platoon' => isset($_GET['report_platoon']) ? trim((string)$_GET['report_platoon']) : '',
    'report_company' => isset($_GET['report_company']) ? trim((string)$_GET['report_company']) : '',
    'report_date_from' => sanitizeCadetReportDate($_GET['report_date_from'] ?? ''),
    'report_date_to' => sanitizeCadetReportDate($_GET['report_date_to'] ?? ''),
    'report_status' => isset($_GET['report_status']) ? trim((string)$_GET['report_status']) : '',
    'report_search' => isset($_GET['report_search']) ? trim((string)$_GET['report_search']) : '',
    'report_event_id' => isset($_GET['report_event_id']) ? max(0, (int)$_GET['report_event_id']) : 0
];

$report_context_url_params = array_filter(
    $report_context,
    static function($value): bool {
        if (is_int($value)) {
            return $value > 0;
        }

        return $value !== '';
    }
);

$cadet_search_context_params = [
    'search' => $cadet_search_term,
    'platoon' => $cadet_search_platoon,
    'company' => $cadet_search_company
];

$back_to_search_url = buildCadetReportUrl(
    'cadet_individual_report.php',
    array_merge(['action' => 'search'], $report_context_url_params, $cadet_search_context_params)
);

// If no cadet ID, show search interface
if ($action === 'search') {
    $search_term = $cadet_search_term;
    $filter_platoon = $cadet_search_platoon;
    $filter_company = $cadet_search_company;

    $platoons = $pdo->query("
        SELECT DISTINCT platoon
        FROM cadet_accounts
        WHERE platoon IS NOT NULL AND platoon != '' AND is_archived = FALSE AND status = 'approved'
        ORDER BY platoon
    ")->fetchAll(PDO::FETCH_COLUMN);

    $companies = $pdo->query("
        SELECT DISTINCT company
        FROM cadet_accounts
        WHERE company IS NOT NULL AND company != '' AND is_archived = FALSE AND status = 'approved'
        ORDER BY company
    ")->fetchAll(PDO::FETCH_COLUMN);

    $search_query = "SELECT id, first_name, last_name, middle_name, gender, platoon, company, course,
                            profile_image, dob, email, cp_number
                     FROM cadet_accounts
                     WHERE is_archived = FALSE AND status = 'approved'";

    $search_params = [];

    if (!empty($search_term)) {
        $search_query .= " AND (first_name LIKE :search_first OR last_name LIKE :search_last OR email LIKE :search_email
                              OR CONCAT(first_name, ' ', last_name) LIKE :search_full)";
        $search_value = '%' . $search_term . '%';
        $search_params['search_first'] = $search_value;
        $search_params['search_last'] = $search_value;
        $search_params['search_email'] = $search_value;
        $search_params['search_full'] = $search_value;
    }

    if (!empty($filter_platoon)) {
        $search_query .= " AND platoon = :platoon";
        $search_params['platoon'] = $filter_platoon;
    }

    if (!empty($filter_company)) {
        $search_query .= " AND company = :company";
        $search_params['company'] = $filter_company;
    }

    $search_query .= " ORDER BY last_name, first_name LIMIT 50";

    $stmt = $pdo->prepare($search_query);
    foreach ($search_params as $key => $value) {
        $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    $cadets = $stmt->fetchAll();

    include 'dashboard_header.php';
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Select Cadet for Individual Report</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
        <style>
            body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
            .main-content { margin-left: 18rem; transition: margin-left 0.3s ease; }
            .main-content.sidebar-collapsed { margin-left: 5rem; }
            .search-card {
                background: white;
                border-radius: 16px;
                padding: 24px;
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            }
            .cadet-card {
                background: white;
                border-radius: 12px;
                padding: 16px;
                transition: all 0.2s;
                border: 1px solid #e5e7eb;
            }
            .cadet-card:hover {
                transform: translateY(-2px);
                box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
                border-color: #3b82f6;
            }
            .filter-select {
                border: 2px solid #e5e7eb;
                border-radius: 10px;
                padding: 10px 14px;
                font-size: 14px;
                transition: all 0.2s;
                width: 100%;
            }
            .filter-select:focus {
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
            .modal-overlay {
                background: rgba(0, 0, 0, 0.5);
                backdrop-filter: blur(4px);
            }
            #bulkPrintModal {
                position: fixed;
                inset: 0;
                align-items: center;
                justify-content: center;
                z-index: 50;
            }
            .cadet-checkbox-item {
                transition: background-color 0.2s;
            }
            .cadet-checkbox-item:hover {
                background-color: #ffffff;
                border-color: #e5e7eb;
            }
        </style>
    </head>
    <body>
        <div class="main-content min-h-screen transition-all duration-300" id="mainContent">
            <div class="bg-white border-b border-gray-200 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900">Individual Cadet Report</h1>
                        <p class="text-gray-600 mt-1">Search and select a cadet to generate their individual report</p>
                    </div>
                    <div class="flex gap-3">
                        <div id="bulkPrintButtonContainer"></div>
                        <a href="signature_settings.php" class="btn-primary flex items-center gap-2">
                            <i class="fas fa-cog"></i>
                            Signature Settings
                        </a>
                    </div>
                </div>
            </div>

            <div class="px-8 py-6">
                <div class="search-card mb-8">
                    <h2 class="text-lg font-semibold text-gray-900 mb-4">Search Cadets</h2>
                    <?php if ($search_error === 'not_found'): ?>
                        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                            The selected cadet could not be found or is no longer available.
                        </div>
                    <?php endif; ?>
                    <form method="GET" action="" class="space-y-4">
                        <input type="hidden" name="action" value="search">
                        <?php foreach ($report_context_url_params as $param_name => $param_value): ?>
                            <input type="hidden" name="<?php echo htmlspecialchars($param_name); ?>" value="<?php echo htmlspecialchars((string)$param_value); ?>">
                        <?php endforeach; ?>
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-gray-600 mb-1">Search by Name or Email</label>
                                <input type="text" name="search" class="filter-select"
                                       placeholder="Enter cadet name or email..."
                                       value="<?php echo htmlspecialchars($search_term); ?>">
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
                                            <?php echo htmlspecialchars(formatCadetReportCompanyLabel($c)); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="submit" class="btn-primary flex items-center gap-2">
                                <i class="fas fa-search"></i>
                                Search Cadets
                            </button>
                            <a href="cadet_individual_report.php" class="btn-primary flex items-center gap-2">
                                <i class="fas fa-redo"></i>
                                Reset
                            </a>
                        </div>
                    </form>
                </div>

                <?php if (!empty($cadets)): ?>
                <div class="mb-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Search Results</h3>
                        <p class="text-sm text-gray-600">Found <?php echo count($cadets); ?> cadet(s)</p>
                    </div>
                </div>
                <script>
                    document.getElementById('bulkPrintButtonContainer').innerHTML = '<button type="button" onclick="openBulkPrintModal()" class="btn-primary flex items-center gap-2"><i class="fas fa-print"></i>Bulk Print (' + <?php echo count($cadets); ?> + ')</button>';
                </script>

                <div id="bulkPrintModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
                    <div class="relative mx-auto p-5 w-full max-w-2xl modal-content">
                        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
                            <div class="bg-gradient-to-r from-blue-600 to-blue-700 px-8 py-6">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-4">
                                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                                            <i class="fas fa-print text-white text-2xl"></i>
                                        </div>
                                        <div>
                                            <h3 class="text-xl font-bold text-white">Bulk Print Cadet Reports</h3>
                                            <p class="text-blue-100 text-sm mt-1">Select cadets to print individual reports</p>
                                        </div>
                                    </div>
                                    <button onclick="closeBulkPrintModal()" class="text-white/80 hover:text-white transition-colors">
                                        <i class="fas fa-times text-xl"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="p-8">
                                <div class="text-center mb-6">
                                    <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-blue-50 mb-4 border-4 border-blue-100">
                                        <i class="fas fa-file-pdf text-blue-600 text-3xl"></i>
                                    </div>
                                    <h4 class="text-lg font-semibold text-gray-900 mb-3">
                                        Select Cadets for Bulk Printing
                                    </h4>
                                    <p class="text-gray-600 text-sm max-w-md mx-auto">
                                        Choose which cadets to include in the bulk print. Each cadet's individual report will be generated and printed.
                                    </p>
                                </div>

                                <div class="space-y-4">
                                    <div class="bg-gray-50 rounded-xl p-4 border border-gray-200">
                                        <label class="flex items-center gap-3 cursor-pointer">
                                            <input type="checkbox" id="selectAllCadets" class="w-5 h-5 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                            <div class="flex-1">
                                                <span class="font-semibold text-gray-800">Select All Cadets</span>
                                                <p class="text-xs text-gray-500 mt-0.5">Select all <?php echo count($cadets); ?> cadets in the search results</p>
                                            </div>
                                            <div class="bg-blue-100 text-blue-700 px-3 py-1 rounded-full text-sm font-semibold">
                                                <?php echo count($cadets); ?>
                                            </div>
                                        </label>
                                    </div>

                                    <div class="bg-blue-50 rounded-xl p-4 border border-blue-200">
                                        <div class="flex items-center gap-3">
                                            <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center">
                                                <i class="fas fa-users text-blue-600"></i>
                                            </div>
                                            <div>
                                                <p class="text-sm font-semibold text-gray-700">Selected Cadets</p>
                                                <p id="selectedCadetsCount" class="text-2xl font-bold text-blue-600">0</p>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="bg-gray-50 rounded-xl p-4 border border-gray-200">
                                        <p class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
                                            <i class="fas fa-list"></i>
                                            Cadet List
                                        </p>
                                        <div class="max-h-64 overflow-y-auto space-y-2">
                                            <?php foreach ($cadets as $cadet): ?>
                                            <label class="flex items-center gap-3 p-3 rounded-lg hover:bg-white transition-all cursor-pointer cadet-checkbox-item border border-transparent hover:border-gray-200">
                                                <input type="checkbox" class="cadet-checkbox w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                                       value="<?php echo $cadet['id']; ?>">
                                                <div class="flex-1">
                                                    <div class="flex items-center gap-2">
                                                        <div class="w-8 h-8 rounded-full bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center flex-shrink-0">
                                                            <?php if (hasCadetProfileImage($cadet['profile_image'] ?? '')): ?>
                                                                <img src="<?php echo htmlspecialchars(getCadetProfileImageUrl($cadet['profile_image'] ?? '')); ?>" alt="Photo" class="w-full h-full rounded-full object-cover" />
                                                            <?php else: ?>
                                                                <i class="fas fa-user text-blue-600 text-sm"></i>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div>
                                                            <p class="font-medium text-gray-900">
                                                                <?php echo htmlspecialchars($cadet['last_name'] . ', ' . $cadet['first_name']); ?>
                                                                <?php if ($cadet['middle_name']): ?>
                                                                    <?php echo htmlspecialchars(' ' . substr($cadet['middle_name'], 0, 1) . '.'); ?>
                                                                <?php endif; ?>
                                                            </p>
                                                            <p class="text-xs text-gray-500"><?php echo htmlspecialchars($cadet['email']); ?></p>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="flex gap-1">
                                                    <span class="text-xs bg-blue-100 text-blue-700 px-2 py-1 rounded-full">
                                                        Plt <?php echo htmlspecialchars($cadet['platoon'] ?: 'N/A'); ?>
                                                    </span>
                                                    <span class="text-xs bg-purple-100 text-purple-700 px-2 py-1 rounded-full">
                                                        <?php echo htmlspecialchars($cadet['company'] ?: 'N/A'); ?>
                                                    </span>
                                                </div>
                                            </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="flex gap-4 pt-6 border-t border-gray-200 mt-6">
                                    <button type="button"
                                            onclick="closeBulkPrintModal()"
                                            class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                                        <i class="fas fa-times"></i>
                                        Cancel
                                    </button>
                                    <button type="button"
                                            id="printSelectedBtn"
                                            onclick="printSelectedCadets()"
                                            class="flex-1 px-6 py-4 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl hover:from-blue-700 hover:to-blue-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl opacity-50 cursor-not-allowed"
                                            disabled>
                                        <i class="fas fa-print"></i>
                                        Print Selected
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <?php foreach ($cadets as $cadet): ?>
                        <div class="cadet-card">
                            <div class="flex items-start gap-4">
                                <div class="w-16 h-16 rounded-full overflow-hidden bg-gray-100 flex items-center justify-center flex-shrink-0">
                                    <?php if (hasCadetProfileImage($cadet['profile_image'] ?? '')): ?>
                                        <img src="<?php echo htmlspecialchars(getCadetProfileImageUrl($cadet['profile_image'] ?? '')); ?>" alt="Cadet Photo" class="w-full h-full object-cover" />
                                    <?php else: ?>
                                        <?php $initial = strtoupper(substr($cadet['first_name'], 0, 1) . substr($cadet['last_name'], 0, 1)); ?>
                                        <span class="text-white text-xl font-bold bg-gradient-to-br from-blue-500 to-purple-600 w-full h-full flex items-center justify-center"><?php echo $initial; ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1">
                                    <h4 class="font-semibold text-gray-900">
                                        <?php echo htmlspecialchars($cadet['last_name'] . ', ' . $cadet['first_name'] . ' ' . ($cadet['middle_name'] ? substr($cadet['middle_name'], 0, 1) . '.' : '')); ?>
                                    </h4>
                                    <p class="text-sm text-gray-600"><?php echo htmlspecialchars($cadet['email']); ?></p>
                                    <div class="flex gap-2 mt-2">
                                        <span class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded-full">
                                            Platoon <?php echo htmlspecialchars($cadet['platoon'] ?: 'N/A'); ?>
                                        </span>
                                        <span class="text-xs bg-purple-100 text-purple-800 px-2 py-1 rounded-full">
                                            <?php echo htmlspecialchars(formatCadetReportCompanyLabel($cadet['company'] ?? '')); ?>
                                        </span>
                                    </div>
                                    <div class="mt-3 flex gap-2">
                                        <a href="<?php echo htmlspecialchars(buildCadetReportUrl('cadet_individual_report.php', array_merge(['id' => (int)$cadet['id'], 'action' => 'view'], $report_context_url_params, $cadet_search_context_params))); ?>" class="btn-primary text-sm py-1 px-3">
                                            <i class="fas fa-eye mr-1"></i> View
                                        </a>
                                        <a href="<?php echo htmlspecialchars(buildCadetReportUrl('cadet_individual_report.php', array_merge(['id' => (int)$cadet['id'], 'action' => 'print'], $report_context_url_params, $cadet_search_context_params))); ?>" class="btn-secondary text-sm py-1 px-3" target="_blank">
                                            <i class="fas fa-print mr-1"></i> Print
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php elseif (empty($cadets) && (!empty($search_term) || !empty($filter_platoon) || !empty($filter_company))): ?>
                    <div class="bg-white rounded-xl p-12 text-center">
                        <div class="mx-auto w-24 h-24 mb-4 rounded-full bg-gradient-to-br from-gray-100 to-gray-200 flex items-center justify-center">
                            <i class="fas fa-user-slash text-gray-400 text-3xl"></i>
                        </div>
                        <h3 class="text-lg font-semibold text-gray-700 mb-2">No Cadets Found</h3>
                        <p class="text-gray-500 max-w-md mx-auto mb-6">
                            No cadets match your search criteria. Try adjusting your filters or search term.
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <script>
            function openBulkPrintModal() {
                const modal = document.getElementById('bulkPrintModal');
                if (modal) {
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    document.body.classList.add('overflow-hidden');

                    const selectAllCheckbox = document.getElementById('selectAllCadets');
                    if (selectAllCheckbox) {
                        selectAllCheckbox.checked = false;
                    }

                    const cadetCheckboxes = document.querySelectorAll('.cadet-checkbox');
                    cadetCheckboxes.forEach(cb => cb.checked = false);

                    updateSelectedCount();

                    const printBtn = document.getElementById('printSelectedBtn');
                    if (printBtn) {
                        printBtn.disabled = true;
                        printBtn.classList.add('opacity-50', 'cursor-not-allowed');
                    }
                }
            }

            function closeBulkPrintModal() {
                const modal = document.getElementById('bulkPrintModal');
                if (modal) {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                    document.body.classList.remove('overflow-hidden');
                }
            }

            function updateSelectedCount() {
                const selected = document.querySelectorAll('.cadet-checkbox:checked');
                const count = selected.length;
                const countDisplay = document.getElementById('selectedCadetsCount');
                const printBtn = document.getElementById('printSelectedBtn');

                if (countDisplay) {
                    countDisplay.textContent = count;
                }

                if (printBtn) {
                    if (count > 0) {
                        printBtn.disabled = false;
                        printBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                        printBtn.classList.add('hover:from-blue-700', 'hover:to-blue-800');
                    } else {
                        printBtn.disabled = true;
                        printBtn.classList.add('opacity-50', 'cursor-not-allowed');
                        printBtn.classList.remove('hover:from-blue-700', 'hover:to-blue-800');
                    }
                }
            }

            function printSelectedCadets() {
                const selected = [];
                document.querySelectorAll('.cadet-checkbox:checked').forEach(cb => {
                    selected.push(cb.value);
                });

                if (selected.length === 0) {
                    alert('Please select at least one cadet to print.');
                    return;
                }

                const ids = selected.join(',');
                const printWindow = window.open('bulk_print_cadets.php?ids=' + encodeURIComponent(ids), '_blank');

                if (!printWindow) {
                    alert('Please allow pop-ups for this site to print multiple reports.');
                }

                closeBulkPrintModal();
            }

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

            document.addEventListener('DOMContentLoaded', function() {
                updateMainContentMargin();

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

                const selectAllCheckbox = document.getElementById('selectAllCadets');
                if (selectAllCheckbox) {
                    selectAllCheckbox.addEventListener('change', function() {
                        const checkboxes = document.querySelectorAll('.cadet-checkbox');
                        checkboxes.forEach(cb => cb.checked = this.checked);
                        updateSelectedCount();
                    });
                }

                document.querySelectorAll('.cadet-checkbox').forEach(checkbox => {
                    checkbox.addEventListener('change', function() {
                        updateSelectedCount();

                        const allCheckboxes = document.querySelectorAll('.cadet-checkbox');
                        const allChecked = Array.from(allCheckboxes).every(cb => cb.checked);
                        const selectAll = document.getElementById('selectAllCadets');
                        if (selectAll) {
                            selectAll.checked = allChecked;
                        }
                    });
                });

                const modal = document.getElementById('bulkPrintModal');
                if (modal) {
                    modal.addEventListener('click', function(e) {
                        if (e.target === modal) {
                            closeBulkPrintModal();
                        }
                    });
                }

                document.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape') {
                        const modal = document.getElementById('bulkPrintModal');
                        if (modal && !modal.classList.contains('hidden')) {
                            closeBulkPrintModal();
                        }
                    }
                });
            });
        </script>
    </body>
    </html>
    <?php
    exit;
}

// If cadet ID is provided, show the individual report
if ($cadet_id > 0) {
    $stmt = $pdo->prepare("
        SELECT id, first_name, last_name, middle_name, gender, email, platoon, company,
               course, dob, place_of_birth, cp_number, present_address, permanent_address,
               mothers_name, fathers_name, emergency_name, emergency_address, emergency_cp,
               profile_image, status, created_at
        FROM cadet_accounts
        WHERE id = ? AND is_archived = FALSE AND status = 'approved'
    ");
    $stmt->execute([$cadet_id]);
    $cadet = $stmt->fetch();

    if (!$cadet) {
        header('Location: ' . buildCadetReportUrl(
            'cadet_individual_report.php',
            array_merge(['action' => 'search', 'error' => 'not_found'], $report_context_url_params, $cadet_search_context_params)
        ));
        return;
    }

    $age = '';
    if (!empty($cadet['dob'])) {
        $dob = new DateTime($cadet['dob']);
        $today = new DateTime('today');
        $age = $dob->diff($today)->y;
    }

    $unit_assignment_parts = [];
    if (!empty($cadet['platoon'])) {
        $unit_assignment_parts[] = 'Platoon ' . trim((string)$cadet['platoon']);
    }
    if (!empty($cadet['company'])) {
        $unit_assignment_parts[] = formatCadetReportCompanyLabel($cadet['company']);
    }
    $unit_assignment = !empty($unit_assignment_parts) ? implode(' - ', $unit_assignment_parts) : 'N/A';

    $view_report_url = buildCadetReportUrl(
        'cadet_individual_report.php',
        array_merge(['id' => $cadet_id, 'action' => 'view'], $report_context_url_params, $cadet_search_context_params)
    );
    $print_report_url = buildCadetReportUrl(
        'cadet_individual_report.php',
        array_merge(['id' => $cadet_id, 'action' => 'print'], $report_context_url_params, $cadet_search_context_params)
    );

    $attendance_filter_date_from = $report_context['report_date_from'] !== '' ? $report_context['report_date_from'] : '1900-01-01';
    $attendance_filter_date_to = $report_context['report_date_to'] !== '' ? $report_context['report_date_to'] : date('Y-m-d');
    $attendance_filter_status = normalizeCadetReportAttendanceStatus($report_context['report_status'] ?? '');
    $attendance_status_expr = rotcBuildUnifiedAttendanceStatusSql('eas', 'excuse');
    if (!in_array(($report_context['report_status'] ?? ''), ['present', 'late', 'absent', 'excuse', 'excused', 'incomplete'], true)) {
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
        if ($attendance_filter_status === 'absent') {
            $attendance_query .= " AND (({$attendance_status_expr}) = :status OR ({$attendance_status_expr}) = 'incomplete')";
        } else {
            $attendance_query .= " AND ({$attendance_status_expr}) = :status";
        }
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
    $attendance_records = array_map(static function(array $record): array {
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

    if ($action === 'print') {
        $header_army_text = "ARMY 2040: WORLD-CLASS. MULTI-MISSION READY. CROSS-DOMAIN CAPABLE.";
        $header_line1 = "HEADQUARTERS";
        $header_line2 = "DEPARTMENT OF MILITARY SCIENCE AND TACTICS";
        $header_line3 = "BOHOL ISLAND STATE UNIVERSITY BALILIHAN CAMPUS ROTC UNIT";
        $header_line4 = "702ND (BOHOL) COMMUNITY DEFENSE CENTER, 7RCDG, RESCOM, PA";
        $header_address = "Magsija, Balilihan, Bohol";
        $footer_text = "HONOR. PATRIOTISM. DUTY.";

        $signatures = getSignatureSettings($pdo);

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
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Cadet Record - <?php echo htmlspecialchars($cadet['last_name'] . ', ' . $cadet['first_name']); ?></title>
            <link rel="stylesheet" href="../assets/css/print_styles.css">
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
            <style>
                body {
                    padding: 0.25in;
                    font-family: Arial, sans-serif;
                    background: white;
                    color: #555;
                }

                .print-container {
                    max-width: 100%;
                    margin: 0 auto;
                    min-height: 100vh;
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

                .autofit {
                    max-width: 100%;
                }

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

                .status-badge {
                    display: inline;
                    padding: 0;
                    border-radius: 0;
                    font-size: 11px;
                    font-weight: normal;
                    background: transparent !important;
                    color: #000 !important;
                }

                .page-break {
                    page-break-before: always;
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
                    column-gap: 20px;
                    row-gap: 58px;
                    margin-top: 0;
                    padding: 0 5px;
                }

                .sig-block {
                    font-size: 16px;
                    line-height: 1.25;
                    word-break: break-word;
                }

                .sig-label {
                    margin-bottom: 35px;
                    font-size: 16px;
                }

                .sig-name {
                    font-size: 16px;
                    font-weight: 700;
                    text-transform: uppercase;
                    text-decoration: underline;
                    margin-bottom: 1px;
                    word-wrap: break-word;
                    overflow-wrap: break-word;
                    white-space: normal;
                    line-height: 1.4;
                }

                .sig-name.normal-case {
                    text-transform: none;
                    font-weight: normal;
                }

                .sig-role {
                    font-size: 16px;
                }

                .back-button-container {
                    text-align: center;
                    margin: 20px 0;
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
            <div class="print-container">
                <div class="back-button-container no-print">
                    <button onclick="window.print()" class="print-button">
                        <i class="fas fa-print"></i> PRINT CADET RECORD
                    </button>
                    <a href="<?php echo htmlspecialchars($view_report_url); ?>" class="print-button" style="background: #4a5568; margin-left: 10px;">
                        <i class="fas fa-arrow-left"></i> BACK TO VIEW
                    </a>
                </div>

                <?php include '../templates_print/print_header.php'; ?>

                <div class="cadet-record-title">
                    ROTC CADET RECORD
                </div>

                <div class="record-section">
                    <div class="section-title"></div>

                    <div class="cadet-form-layout">
                        <div class="name-row">
                            <div class="name-label">Last Name</div>
                            <div class="char-boxes">
                                <?php echo renderCadetReportCharBoxes($print_last_name, 22); ?>
                            </div>
                        </div>

                        <div class="name-row">
                            <div class="name-label">First Name</div>
                            <div class="char-boxes">
                                <?php echo renderCadetReportCharBoxes($print_first_name, 22); ?>
                            </div>
                        </div>

                        <div class="name-row">
                            <div class="name-label">Middle Name</div>
                            <div class="char-boxes">
                                <?php echo renderCadetReportCharBoxes($print_middle_name, 22); ?>
                            </div>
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
                    <div class="top-title">
                        ARMY 2040: WORLD-CLASS, MULTI-MISSION READY, CROSS-DOMAIN CAPABLE
                    </div>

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

            <script>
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
                    <?php if (isset($_GET['auto_print']) && $_GET['auto_print'] == 1): ?>
                    setTimeout(function() {
                        autoFitText();
                        window.print();
                    }, 500);
                    <?php endif; ?>
                });
            </script>
        </body>
        </html>
        <?php
        exit;
    }

    if ($action === 'view') {
        include 'dashboard_header.php';
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Cadet Record - <?php echo htmlspecialchars($cadet['last_name'] . ', ' . $cadet['first_name']); ?></title>
            <script src="https://cdn.tailwindcss.com"></script>
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
            <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
            <style>
                body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
                .main-content { margin-left: 18rem; transition: margin-left 0.3s ease; }
                .main-content.sidebar-collapsed { margin-left: 5rem; }
                .record-card {
                    background: white;
                    border-radius: 16px;
                    padding: 30px;
                    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
                }
                .section-title {
                    font-size: 14px;
                    font-weight: 600;
                    color: #1f2937;
                    padding-bottom: 10px;
                    border-bottom: 2px solid #e5e7eb;
                    margin-bottom: 20px;
                    text-transform: uppercase;
                }
                .cadet-info-title {
                    font-family: Arial, sans-serif;
                    font-size: 10pt;
                }
                .cadet-info-panel {
                    background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
                    border: 1px solid #e5e7eb;
                    border-radius: 18px;
                    padding: 10px 24px;
                    margin-bottom: 32px;
                    font-family: Arial, sans-serif;
                }
                .cadet-info-grid {
                    display: grid;
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    gap: 0 28px;
                    font-family: Arial, sans-serif;
                }
                .info-label {
                    flex: 0 0 170px;
                    font-weight: 600;
                    color: #6b7280;
                    font-family: Arial, sans-serif;
                    font-size: 10pt;
                    text-transform: uppercase;
                    letter-spacing: 0.08em;
                }
                .info-label::after {
                    content: ':';
                }
                .info-value {
                    flex: 1;
                    min-width: 0;
                    font-weight: 600;
                    color: #111827;
                    font-family: Arial, sans-serif;
                    font-size: 10pt;
                    line-height: 1.6;
                }
                .info-row {
                    display: flex;
                    align-items: flex-start;
                    gap: 14px;
                    margin: 0;
                    padding: 14px 0;
                    border-bottom: 1px solid #e5e7eb;
                }
                .info-row-wide {
                    grid-column: 1 / -1;
                }
                .status-badge {
                    display: inline-block;
                    padding: 4px 12px;
                    border-radius: 20px;
                    font-size: 12px;
                    font-weight: 500;
                }
                .status-present { background: #d1fae5; color: #065f46; }
                .status-late { background: #fed7aa; color: #92400e; }
                .status-absent { background: #fee2e2; color: #991b1b; }
                .status-excuse { background: #dbeafe; color: #1e40af; }
                .btn-primary {
                    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
                    color: white;
                    padding: 12px 24px;
                    border-radius: 10px;
                    font-weight: 500;
                    transition: all 0.2s;
                }
                .btn-secondary {
                    background: white;
                    border: 2px solid #e5e7eb;
                    color: #4b5563;
                    padding: 12px 24px;
                    border-radius: 10px;
                    font-weight: 500;
                    transition: all 0.2s;
                }
            </style>
        </head>
        <body>
            <div class="main-content min-h-screen transition-all duration-300" id="mainContent">
                <div class="bg-white border-b border-gray-200 px-8 py-6">
                    <div class="flex items-center justify-between gap-6">
                        <div class="flex items-center gap-4">
                            <div class="w-16 h-16 rounded-full overflow-hidden bg-gray-100 flex items-center justify-center">
                                <?php if (hasCadetProfileImage($cadet['profile_image'] ?? '')): ?>
                                    <img src="<?php echo htmlspecialchars(getCadetProfileImageUrl($cadet['profile_image'] ?? '')); ?>" alt="Cadet Photo" class="w-full h-full object-cover" />
                                <?php else: ?>
                                    <i class="fas fa-user text-gray-400 text-2xl"></i>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h1 class="text-2xl font-bold text-gray-900">Cadet Individual Record</h1>
                                <p class="text-gray-600 mt-1">Viewing record for: <?php echo htmlspecialchars($cadet['last_name'] . ', ' . $cadet['first_name'] . ' ' . ($cadet['middle_name'] ? substr($cadet['middle_name'], 0, 1) . '.' : '')); ?></p>
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <a href="signature_settings.php" class="btn-secondary flex items-center gap-2">
                                <i class="fas fa-cog"></i>
                                Signature Settings
                            </a>
                            <a href="<?php echo htmlspecialchars($print_report_url); ?>" class="btn-primary flex items-center gap-2" target="_blank">
                                <i class="fas fa-print"></i>
                                Print Record
                            </a>
                            <a href="<?php echo htmlspecialchars($back_to_search_url); ?>" class="btn-secondary flex items-center gap-2">
                                <i class="fas fa-arrow-left"></i>
                                Back to Search
                            </a>
                        </div>
                    </div>
                </div>

                <div class="px-8 py-6">
                    <div class="record-card mb-6">
                        <div class="section-title cadet-info-title">I. Cadet Information</div>
                        <div class="cadet-info-panel">
                            <div class="cadet-info-grid">
                                <div class="info-row"><span class="info-label">Last Name</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['last_name'] ?? '', true)); ?></span></div>
                                <div class="info-row"><span class="info-label">First Name</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['first_name'] ?? '', true)); ?></span></div>
                                <div class="info-row"><span class="info-label">Middle Name</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['middle_name'] ?? '', true)); ?></span></div>
                                <div class="info-row"><span class="info-label">Email Address</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['email'] ?? '')); ?></span></div>
                                <div class="info-row"><span class="info-label">Gender</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['gender'] ?? '')); ?></span></div>
                                <div class="info-row"><span class="info-label">Course</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['course'] ?? '')); ?></span></div>
                                <div class="info-row"><span class="info-label">Date of Birth</span><span class="info-value"><?php echo !empty($cadet['dob']) ? htmlspecialchars(date('F j, Y', strtotime($cadet['dob']))) : 'N/A'; ?></span></div>
                                <div class="info-row"><span class="info-label">Age</span><span class="info-value"><?php echo $age !== '' ? htmlspecialchars((string)$age) : 'N/A'; ?></span></div>
                                <div class="info-row"><span class="info-label">Place of Birth</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['place_of_birth'] ?? '')); ?></span></div>
                                <div class="info-row"><span class="info-label">Contact Number</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['cp_number'] ?? '')); ?></span></div>
                                <div class="info-row"><span class="info-label">Unit / Group Assignment</span><span class="info-value"><?php echo htmlspecialchars($unit_assignment); ?></span></div>
                                <div class="info-row"><span class="info-label">Mother's Name</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['mothers_name'] ?? '')); ?></span></div>
                                <div class="info-row"><span class="info-label">Father's Name</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['fathers_name'] ?? '')); ?></span></div>
                                <div class="info-row"><span class="info-label">Emergency Contact</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['emergency_name'] ?? '')); ?></span></div>
                                <div class="info-row info-row-wide"><span class="info-label">Present Address</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['present_address'] ?? '')); ?></span></div>
                                <div class="info-row info-row-wide"><span class="info-label">Permanent Address</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['permanent_address'] ?? '')); ?></span></div>
                                <div class="info-row info-row-wide"><span class="info-label">Emergency Address</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['emergency_address'] ?? '')); ?></span></div>
                                <div class="info-row"><span class="info-label">Emergency Number</span><span class="info-value"><?php echo htmlspecialchars(formatCadetReportFieldValue($cadet['emergency_cp'] ?? '')); ?></span></div>
                            </div>
                        </div>
                    </div>

                    <div class="record-card">
                        <div class="section-title">II. Attendance Records</div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Event Name</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Check-in Time</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Check-out Time</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Attendance Status</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php if (empty($attendance_records)): ?>
                                        <tr><td colspan="5" class="px-6 py-12 text-center text-gray-500">No attendance records found for this cadet.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($attendance_records as $record): ?>
                                            <tr>
                                                <td class="px-6 py-4"><?php echo htmlspecialchars($record['event_name']); ?></td>
                                                <td class="px-6 py-4"><?php echo date('M j, Y', strtotime($record['event_date'])); ?></td>
                                                <td class="px-6 py-4"><?php echo htmlspecialchars($record['check_in_display']); ?></td>
                                                <td class="px-6 py-4"><?php echo htmlspecialchars($record['check_out_display']); ?></td>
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
                </div>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}
?>
