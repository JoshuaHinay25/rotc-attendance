<?php
// cadets.php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
require_once 'archive_functions.php';
requireAdminLogin();

$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$message = isset($_SESSION['message']) ? $_SESSION['message'] : '';
$error = isset($_SESSION['error']) ? $_SESSION['error'] : '';
unset($_SESSION['message'], $_SESSION['error']);

$course_options = [
    'BS in Electrical Technology',
    'BS in Electronics Technology',
    'BS in Industrial Technology - FPSM',
    'BS in Information Technology',
    'BS in Computer Science',
    'BS in Criminology',
    'BS in Hospitality Management',
    'BS in Tourism Management'
];

$company_options = [
    'Alpha',
    'Bravo',
    'Charlie',
    'Delta',
    'Echo',
    'Foxtrot',
    'HQ',
    'SPONSORS',
    'MEDICS',
    'MP'
];

$gender_options = ['Male', 'Female'];

function normalizeOptionalCadetField($value): ?string {
    $trimmed_value = trim((string)$value);
    return $trimmed_value === '' ? null : $trimmed_value;
}

function getCadetFormFieldValue(array $cadet, string $field, string $action): string {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && array_key_exists($field, $_POST)) {
        return sanitize_input((string)$_POST[$field]);
    }

    if ($action === 'edit') {
        return trim((string)($cadet[$field] ?? ''));
    }

    return '';
}

function formatCadetCompanyDisplay(?string $company): string {
    $company_value = trim((string)$company);
    if ($company_value === '') {
        return '';
    }

    $company_with_suffix = ['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot'];
    return in_array($company_value, $company_with_suffix, true)
        ? $company_value . ' Company'
        : $company_value;
}

function getCadetStatus($pdo, $cadet_id) {
    $stmt = $pdo->prepare("SELECT status FROM cadet_accounts WHERE id = ? AND is_archived = FALSE");
    $stmt->execute([$cadet_id]);
    $status = $stmt->fetchColumn();

    return $status === false ? false : $status;
}

function normalizeSelectedCadetIds($raw_ids) {
    if (!is_array($raw_ids)) {
        $raw_ids = [$raw_ids];
    }

    $normalized_ids = [];

    foreach ($raw_ids as $raw_id) {
        $parts = is_string($raw_id) ? explode(',', $raw_id) : [$raw_id];

        foreach ($parts as $part) {
            $id = filter_var(trim((string) $part), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1]
            ]);

            if ($id !== false) {
                $normalized_ids[] = (int) $id;
            }
        }
    }

    return array_values(array_unique($normalized_ids));
}

function getCadetRosterFilters(): array {
    $search_input = isset($_GET['search']) ? trim(sanitize_input($_GET['search'])) : '';
    $platoon_input = isset($_GET['platoon']) ? trim(sanitize_input($_GET['platoon'])) : '';
    $company_input = isset($_GET['company']) ? trim(sanitize_input($_GET['company'])) : '';
    $status_input = isset($_GET['status']) ? trim(sanitize_input($_GET['status'])) : '';

    return [
        'search_input' => $search_input,
        'platoon_input' => $platoon_input,
        'company_input' => $company_input,
        'status_input' => $status_input,
        'search_like' => $search_input !== '' ? "%{$search_input}%" : '%',
        'platoon_like' => $platoon_input !== '' ? $platoon_input : '%',
        'company_like' => $company_input !== '' ? $company_input : '%',
        'status_like' => $status_input !== '' ? $status_input : '%'
    ];
}

function getCadetRosterUrlParams(array $filters): array {
    $params = [];

    if (($filters['search_input'] ?? '') !== '') {
        $params['search'] = $filters['search_input'];
    }
    if (($filters['platoon_input'] ?? '') !== '') {
        $params['platoon'] = $filters['platoon_input'];
    }
    if (($filters['company_input'] ?? '') !== '') {
        $params['company'] = $filters['company_input'];
    }
    if (($filters['status_input'] ?? '') !== '') {
        $params['status'] = $filters['status_input'];
    }

    return $params;
}

function buildCadetManagementUrl(array $params = []): string {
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

    return 'cadets.php' . (empty($query_params) ? '' : '?' . http_build_query($query_params));
}

function getCadetRosterBaseQuery(): string {
    return "FROM cadet_accounts
            WHERE is_archived = FALSE
              AND (
                    CONCAT(
                        COALESCE(first_name, '') COLLATE utf8mb4_unicode_ci,
                        ' ',
                        COALESCE(last_name, '') COLLATE utf8mb4_unicode_ci
                    ) LIKE ?
                    OR COALESCE(email, '') COLLATE utf8mb4_unicode_ci LIKE ?
                    OR COALESCE(cp_number, '') COLLATE utf8mb4_unicode_ci LIKE ?
              )";
}

function getCadetRosterQueryParams(array $filters): array {
    return [
        $filters['search_like'],
        $filters['search_like'],
        $filters['search_like'],
    ];
}

function getCadetRosterCount(PDO $pdo, array $filters): int {
    $query = 'SELECT COUNT(*) ' . getCadetRosterBaseQuery();
    $params = getCadetRosterQueryParams($filters);

    if ($filters['platoon_input'] !== '') {
        $query .= " AND COALESCE(platoon, '') COLLATE utf8mb4_unicode_ci = ?";
        $params[] = $filters['platoon_input'];
    }

    if ($filters['company_input'] !== '') {
        $query .= " AND COALESCE(company, '') COLLATE utf8mb4_unicode_ci = ?";
        $params[] = $filters['company_input'];
    }

    if ($filters['status_input'] !== '') {
        $query .= " AND COALESCE(status, '') COLLATE utf8mb4_unicode_ci = ?";
        $params[] = $filters['status_input'];
    }

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);

    return (int)$stmt->fetchColumn();
}

function getCadetRosterRows(PDO $pdo, array $filters, ?int $limit = null, int $offset = 0, string $mode = 'list'): array {
    $order_clause = $mode === 'print'
        ? " ORDER BY
            CASE
                WHEN company IS NULL OR TRIM(company) = '' THEN 1
                ELSE 0
            END,
            company ASC,
            CASE
                WHEN platoon REGEXP '^[0-9]+$' THEN CAST(platoon AS UNSIGNED)
                ELSE 999
            END ASC,
            platoon ASC,
            last_name ASC,
            first_name ASC,
            middle_name ASC"
        : " ORDER BY
            CASE status
                WHEN 'pending' THEN 1
                WHEN 'approved' THEN 2
                WHEN 'denied' THEN 3
                ELSE 4
            END,
            created_at DESC";

    $query = 'SELECT * ' . getCadetRosterBaseQuery();
    $params = getCadetRosterQueryParams($filters);

    if ($filters['platoon_input'] !== '') {
        $query .= " AND COALESCE(platoon, '') COLLATE utf8mb4_unicode_ci = ?";
        $params[] = $filters['platoon_input'];
    }

    if ($filters['company_input'] !== '') {
        $query .= " AND COALESCE(company, '') COLLATE utf8mb4_unicode_ci = ?";
        $params[] = $filters['company_input'];
    }

    if ($filters['status_input'] !== '') {
        $query .= " AND COALESCE(status, '') COLLATE utf8mb4_unicode_ci = ?";
        $params[] = $filters['status_input'];
    }

    $query .= $order_clause;

    if ($limit !== null) {
        $query .= ' LIMIT ? OFFSET ?';
    }

    $stmt = $pdo->prepare($query);

    $position = 1;
    foreach ($params as $param) {
        $stmt->bindValue($position++, $param, PDO::PARAM_STR);
    }

    if ($limit !== null) {
        $stmt->bindValue($position++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($position++, $offset, PDO::PARAM_INT);
    }

    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function formatCadetRosterCompanyLabel(?string $company): string {
    $company_display = formatCadetCompanyDisplay($company);
    if ($company_display === '') {
        return 'UNASSIGNED COMPANY';
    }

    return strtoupper($company_display);
}

function formatCadetRosterPlatoonLabel(?string $platoon): string {
    $platoon_value = trim((string)$platoon);
    if ($platoon_value === '') {
        return 'UNASSIGNED PLATOON';
    }

    if (ctype_digit($platoon_value)) {
        $number = (int)$platoon_value;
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

    return strtoupper($platoon_value) . ' PLATOON';
}

function formatCadetRosterSectionTitle(?string $company, ?string $platoon): string {
    return formatCadetRosterCompanyLabel($company) . ' - ' . formatCadetRosterPlatoonLabel($platoon);
}

function formatCadetRosterFullName(array $cadet): string {
    $name_parts = [];
    $last_name = trim((string)($cadet['last_name'] ?? ''));
    $first_name = trim((string)($cadet['first_name'] ?? ''));
    $middle_name = trim((string)($cadet['middle_name'] ?? ''));

    if ($last_name !== '') {
        $name_parts[] = $last_name . ',';
    }
    if ($first_name !== '') {
        $name_parts[] = $first_name;
    }
    if ($middle_name !== '') {
        $name_parts[] = $middle_name;
    }

    $full_name = trim(implode(' ', $name_parts));
    return $full_name !== '' ? $full_name : 'N/A';
}

function formatCadetRosterFieldValue(?string $value): string {
    $trimmed_value = trim((string)$value);
    return $trimmed_value !== '' ? $trimmed_value : 'N/A';
}

function captureCadetRosterTemplate(string $template_path): string {
    if (!file_exists($template_path)) {
        return '';
    }

    ob_start();
    include $template_path;
    return (string)ob_get_clean();
}

function getCadetRosterPrintStylesheet(): string {
    $stylesheet_path = __DIR__ . '/../assets/css/print_styles.css';
    if (!file_exists($stylesheet_path)) {
        return '';
    }

    $stylesheet = file_get_contents($stylesheet_path);
    return $stylesheet === false ? '' : $stylesheet;
}

if (!function_exists('hasCadetProfileImage')) {
    function hasCadetProfileImage(?string $filename): bool {
        if (empty($filename)) {
            return false;
        }

        $basename = basename($filename);
        $path = __DIR__ . '/../uploads/profile_images/' . $basename;
        return file_exists($path);
    }
}

if (!function_exists('getCadetProfileImageUrl')) {
    function getCadetProfileImageUrl(?string $filename): string {
        // Use the profile image if it exists on disk; otherwise, use a simple SVG placeholder.
        if (hasCadetProfileImage($filename)) {
            return '../uploads/profile_images/' . rawurlencode(basename($filename));
        }

        // Simple SVG placeholder (circular silhouette)
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 80 80"><rect width="80" height="80" fill="#e2e8f0"/><circle cx="40" cy="28" r="18" fill="#94a3b8"/><path d="M20 66c0-11 9-20 20-20s20 9 20 20" fill="#94a3b8"/></svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}

function getCadetRosterDocumentStyles(): string {
    return <<<'CSS'
body {
    font-family: Arial, sans-serif;
    font-size: 8pt;
    line-height: 1.3;
    color: #000;
}

.roster-title {
    margin: 8px 0 14px;
    text-align: center;
    font-size: 13pt;
    font-weight: bold;
    letter-spacing: 0.8px;
    text-transform: uppercase;
    padding-bottom: 6px;
}

.roster-meta {
    margin-bottom: 12px;
    text-align: center;
    font-size: 8pt;
}

.roster-section {
    margin-bottom: 18px;
    page-break-inside: avoid;
}

.roster-section-title {
    margin-bottom: 6px;
    padding: 6px 10px;
    border: 1px solid #000;
    background: #f0f0f0;
    font-size: 9pt;
    font-weight: bold;
    text-transform: uppercase;
    letter-spacing: 0.3px;
}

.roster-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
}

.roster-table th,
.roster-table td {
    border: 1px solid #000;
    padding: 6px 8px;
    text-align: left;
    vertical-align: top;
    font-size: 8pt;
    line-height: 1.25;
    word-wrap: break-word;
}

.roster-table th {
    background: #d9d9d9;
    font-weight: bold;
    text-transform: uppercase;
}

.roster-empty {
    margin-top: 20px;
    border: 1px solid #000;
    padding: 16px;
    text-align: center;
    font-size: 9pt;
}

@media print {
    .roster-section-title,
    .roster-table th {
        background: #f0f0f0 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
}
CSS;
}

function renderCadetRosterBodyHtml(array $roster_cadets): string {
    ob_start();
    ?>
    <div class="roster-title">List of All Cadets</div>

    <?php if (empty($roster_cadets)): ?>
        <div class="roster-empty">No cadet records match the current roster filters.</div>
    <?php else: ?>
        <?php
        $current_group_key = null;
        foreach ($roster_cadets as $roster_cadet):
            $group_key = strtoupper(trim((string)($roster_cadet['company'] ?? ''))) . '|' . trim((string)($roster_cadet['platoon'] ?? ''));
            if ($group_key !== $current_group_key):
                if ($current_group_key !== null):
        ?>
                    </tbody>
                </table>
            </div>
        <?php
                endif;
                $current_group_key = $group_key;
        ?>
            <div class="roster-section">
                <div class="roster-section-title">
                    <?php echo htmlspecialchars(formatCadetRosterSectionTitle($roster_cadet['company'] ?? '', $roster_cadet['platoon'] ?? '')); ?>
                </div>
                <table class="roster-table">
                    <thead>
                        <tr>
                            <th style="width: 40%;">Full Name</th>
                            <th style="width: 30%;">Gmail</th>
                            <th style="width: 30%;">Course</th>
                        </tr>
                    </thead>
                    <tbody>
            <?php endif; ?>
                        <tr>
                            <td><?php echo htmlspecialchars(formatCadetRosterFullName($roster_cadet)); ?></td>
                            <td><?php echo htmlspecialchars(formatCadetRosterFieldValue($roster_cadet['email'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(formatCadetRosterFieldValue($roster_cadet['course'] ?? '')); ?></td>
                        </tr>
        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
    <?php endif; ?>
    <?php

    return trim((string)ob_get_clean());
}

function renderCadetRosterDocumentHtml(
    array $roster_cadets,
    bool $include_controls = false,
    string $export_pdf_url = '',
    string $return_url = ''
): string {
    $header_html = captureCadetRosterTemplate(__DIR__ . '/../templates_print/print_header.php');
    $footer_html = captureCadetRosterTemplate(__DIR__ . '/../templates_print/print_footer.php');

    ob_start();
    ?>
    <div class="print-container">
        <?php if ($include_controls): ?>
            <div class="button-container no-print">
                <button onclick="window.print()" class="print-button">
                    <i class="fas fa-print"></i>
                    PRINT CADET ROSTER
                </button>
                <a href="<?php echo htmlspecialchars($return_url); ?>" class="back-button">
                    <i class="fas fa-arrow-left"></i>
                    BACK TO ROSTER
                </a>
            </div>
        <?php endif; ?>

        <?php echo $header_html; ?>
        <?php echo renderCadetRosterBodyHtml($roster_cadets); ?>
        <?php echo $footer_html; ?>
    </div>
    <?php

    return trim((string)ob_get_clean());
}

// Function to log status changes
function logCadetStatusChange($pdo, $cadet_id, $new_status, $reason, $changed_by, $previous_status = null) {
    if ($previous_status === null) {
        $previous_status = getCadetStatus($pdo, $cadet_id);
    }

    $stmt = $pdo->prepare("INSERT INTO cadet_status_logs 
        (cadet_id, previous_status, new_status, reason, changed_by_admin_id) 
        VALUES (?, ?, ?, ?, ?)");
    
    return $stmt->execute([$cadet_id, $previous_status, $new_status, $reason, $changed_by]);
}

function updateCadetStatus($pdo, $cadet_id, $new_status, $reason, $changed_by) {
    $current_status = getCadetStatus($pdo, $cadet_id);

    if ($current_status === false) {
        return 'missing';
    }

    if ($current_status === $new_status) {
        return 'unchanged';
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("UPDATE cadet_accounts SET 
            status = ?, updated_at = NOW() 
            WHERE id = ? AND is_archived = FALSE");
        $stmt->execute([$new_status, $cadet_id]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException("Status update affected {$stmt->rowCount()} rows for cadet {$cadet_id}.");
        }

        if (!logCadetStatusChange($pdo, $cadet_id, $new_status, $reason, $changed_by, $current_status)) {
            throw new RuntimeException("Failed to write status log for cadet {$cadet_id}.");
        }

        $pdo->commit();
        return 'updated';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Cadet status update failed: ' . $e->getMessage());
        return 'failed';
    }
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_cadet'])) {
        // Add new cadet
        $email = sanitize_input($_POST['email'] ?? '');
        $password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];
        $first_name = sanitize_input($_POST['first_name'] ?? '');
        $last_name = sanitize_input($_POST['last_name'] ?? '');
        $middle_name = sanitize_input($_POST['middle_name'] ?? '');
        $gender = sanitize_input($_POST['gender'] ?? '');
        $course = sanitize_input($_POST['course'] ?? '');
        $platoon = sanitize_input($_POST['platoon'] ?? '');
        $company = sanitize_input($_POST['company'] ?? '');
        $dob = sanitize_input($_POST['dob'] ?? '');
        $place_of_birth = sanitize_input($_POST['place_of_birth'] ?? '');
        $cp_number = sanitize_input($_POST['cp_number'] ?? '');
        $present_address = sanitize_input($_POST['present_address'] ?? '');
        $permanent_address = sanitize_input($_POST['permanent_address'] ?? '');
        $mothers_name = sanitize_input($_POST['mothers_name'] ?? '');
        $fathers_name = sanitize_input($_POST['fathers_name'] ?? '');
        $emergency_name = sanitize_input($_POST['emergency_name'] ?? '');
        $emergency_address = sanitize_input($_POST['emergency_address'] ?? '');
        $emergency_cp = sanitize_input($_POST['emergency_cp'] ?? '');
        
        // Validate email domain
        if (!str_ends_with(strtolower($email), '@bisu.edu.ph')) {
            $error = "Email must use @bisu.edu.ph domain.";
        } elseif (!preg_match('/^[a-zA-Z\s]+$/', $first_name)) {
            $error = "First name must contain only letters.";
        } elseif (!preg_match('/^[a-zA-Z\s]+$/', $last_name)) {
            $error = "Last name must contain only letters.";
        } elseif ($middle_name !== '' && !preg_match('/^[a-zA-Z\s]+$/', $middle_name)) {
            $error = "Middle name must contain only letters.";
        } elseif ($cp_number !== '' && !preg_match('/^[0-9]+$/', $cp_number)) {
            $error = "Contact number must contain only numbers.";
        } elseif (!preg_match('/^[a-zA-Z\s]+$/', $mothers_name)) {
            $error = "Mother's name must contain only letters.";
        } elseif (!preg_match('/^[a-zA-Z\s]+$/', $fathers_name)) {
            $error = "Father's name must contain only letters.";
        } elseif ($emergency_name !== '' && !preg_match('/^[a-zA-Z\s]+$/', $emergency_name)) {
            $error = "Emergency contact name must contain only letters.";
        } elseif ($emergency_cp !== '' && !preg_match('/^[0-9]+$/', $emergency_cp)) {
            $error = "Emergency contact number must contain only numbers.";
        } elseif (!in_array($course, $course_options, true)) {
            $error = "Please select a valid course.";
        } elseif ($gender !== '' && !in_array($gender, $gender_options, true)) {
            $error = "Please select a valid gender.";
        } elseif (!in_array($platoon, ['1', '2', '3'], true)) {
            $error = "Please select a valid platoon.";
        } elseif (!in_array($company, $company_options, true)) {
            $error = "Please select a valid company or unit.";
        } elseif ($present_address === '' || $permanent_address === '') {
            $error = "Present and permanent addresses are required.";
        } elseif ($password !== $confirm_password) {
            $error = "Passwords do not match.";
        } else {
            // Check if email exists
            $stmt = $pdo->prepare("SELECT id FROM cadet_accounts WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error = "Email already exists.";
            } else {
                // Hash password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // Insert cadet with default 'pending' status
                $stmt = $pdo->prepare("INSERT INTO cadet_accounts 
                    (email, password, first_name, last_name, gender, middle_name, 
                     course, platoon, company, dob, place_of_birth, cp_number, 
                     present_address, permanent_address, mothers_name, fathers_name, 
                     emergency_name, emergency_address, emergency_cp, status, created_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)");
                
                if ($stmt->execute([
                    $email,
                    $hashed_password,
                    $first_name,
                    $last_name,
                    normalizeOptionalCadetField($gender),
                    normalizeOptionalCadetField($middle_name),
                    $course,
                    $platoon,
                    $company,
                    $dob,
                    normalizeOptionalCadetField($place_of_birth),
                    normalizeOptionalCadetField($cp_number),
                    normalizeOptionalCadetField($present_address),
                    normalizeOptionalCadetField($permanent_address),
                    normalizeOptionalCadetField($mothers_name),
                    normalizeOptionalCadetField($fathers_name),
                    normalizeOptionalCadetField($emergency_name),
                    normalizeOptionalCadetField($emergency_address),
                    normalizeOptionalCadetField($emergency_cp),
                    $_SESSION['admin_id']
                ])) {
                    $_SESSION['message'] = "Cadet added successfully! Status: Pending";
                    header('Location: cadets.php');
                    exit();
                } else {
                    $error = "Failed to add cadet. Please try again.";
                }
            }
        }
    } elseif (isset($_POST['edit_cadet'])) {
        // Edit cadet
        $id = $_POST['id'];
        $email = sanitize_input($_POST['email'] ?? '');
        $first_name = sanitize_input($_POST['first_name'] ?? '');
        $last_name = sanitize_input($_POST['last_name'] ?? '');
        $middle_name = sanitize_input($_POST['middle_name'] ?? '');
        $gender = sanitize_input($_POST['gender'] ?? '');
        $course = sanitize_input($_POST['course'] ?? '');
        $platoon = sanitize_input($_POST['platoon'] ?? '');
        $company = sanitize_input($_POST['company'] ?? '');
        $dob = sanitize_input($_POST['dob'] ?? '');
        $place_of_birth = sanitize_input($_POST['place_of_birth'] ?? '');
        $cp_number = sanitize_input($_POST['cp_number'] ?? '');
        $present_address = sanitize_input($_POST['present_address'] ?? '');
        $permanent_address = sanitize_input($_POST['permanent_address'] ?? '');
        $mothers_name = sanitize_input($_POST['mothers_name'] ?? '');
        $fathers_name = sanitize_input($_POST['fathers_name'] ?? '');
        $emergency_name = sanitize_input($_POST['emergency_name'] ?? '');
        $emergency_address = sanitize_input($_POST['emergency_address'] ?? '');
        $emergency_cp = sanitize_input($_POST['emergency_cp'] ?? '');
        $status = sanitize_input($_POST['status'] ?? '');

        // Validate email domain
        if (!str_ends_with(strtolower($email), '@bisu.edu.ph')) {
            $error = "Email must use @bisu.edu.ph domain.";
        } elseif (!preg_match('/^[a-zA-Z\s]+$/', $first_name)) {
            $error = "First name must contain only letters.";
        } elseif (!preg_match('/^[a-zA-Z\s]+$/', $last_name)) {
            $error = "Last name must contain only letters.";
        } elseif ($middle_name !== '' && !preg_match('/^[a-zA-Z\s]+$/', $middle_name)) {
            $error = "Middle name must contain only letters.";
        } elseif ($cp_number !== '' && !preg_match('/^[0-9]+$/', $cp_number)) {
            $error = "Contact number must contain only numbers.";
        } elseif (!preg_match('/^[a-zA-Z\s]+$/', $mothers_name)) {
            $error = "Mother's name must contain only letters.";
        } elseif (!preg_match('/^[a-zA-Z\s]+$/', $fathers_name)) {
            $error = "Father's name must contain only letters.";
        } elseif ($emergency_name !== '' && !preg_match('/^[a-zA-Z\s]+$/', $emergency_name)) {
            $error = "Emergency contact name must contain only letters.";
        } elseif ($emergency_cp !== '' && !preg_match('/^[0-9]+$/', $emergency_cp)) {
            $error = "Emergency contact number must contain only numbers.";
        } elseif (!in_array($course, $course_options, true)) {
            $error = "Please select a valid course.";
        } elseif ($gender !== '' && !in_array($gender, $gender_options, true)) {
            $error = "Please select a valid gender.";
        } elseif (!in_array($platoon, ['1', '2', '3'], true)) {
            $error = "Please select a valid platoon.";
        } elseif (!in_array($company, $company_options, true)) {
            $error = "Please select a valid company or unit.";
        } elseif ($present_address === '' || $permanent_address === '') {
            $error = "Present and permanent addresses are required.";
        } else {
            // Check if email exists for other cadets
            $stmt = $pdo->prepare("SELECT id FROM cadet_accounts WHERE email = ? AND id != ?");
            $stmt->execute([$email, $id]);
            if ($stmt->fetch()) {
                $error = "Email already exists for another cadet.";
            } else {
                $stmt = $pdo->prepare("UPDATE cadet_accounts SET 
                    email = ?, first_name = ?, last_name = ?, gender = ?, middle_name = ?, course = ?, 
                    platoon = ?, company = ?, dob = ?, place_of_birth = ?, cp_number = ?, 
                    present_address = ?, permanent_address = ?, mothers_name = ?, fathers_name = ?, 
                    emergency_name = ?, emergency_address = ?, emergency_cp = ?, status = ?, updated_at = NOW() 
                    WHERE id = ?");
                
                if ($stmt->execute([
                    $email,
                    $first_name,
                    $last_name,
                    normalizeOptionalCadetField($gender),
                    normalizeOptionalCadetField($middle_name),
                    $course,
                    $platoon,
                    $company,
                    $dob,
                    normalizeOptionalCadetField($place_of_birth),
                    normalizeOptionalCadetField($cp_number),
                    normalizeOptionalCadetField($present_address),
                    normalizeOptionalCadetField($permanent_address),
                    normalizeOptionalCadetField($mothers_name),
                    normalizeOptionalCadetField($fathers_name),
                    normalizeOptionalCadetField($emergency_name),
                    normalizeOptionalCadetField($emergency_address),
                    normalizeOptionalCadetField($emergency_cp),
                    $status,
                    $id
                ])) {
                    $_SESSION['message'] = "Cadet updated successfully!";
                    header('Location: cadets.php');
                    exit();
                } else {
                    $error = "Failed to update cadet. Please try again.";
                }
            }
        }
    } elseif (isset($_POST['update_cadet_status'])) {
        // Update cadet status
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1]
        ]);
        $status = sanitize_input($_POST['status'] ?? '');
        $status_reason = isset($_POST['status_reason']) ? sanitize_input($_POST['status_reason']) : '';

        if ($id === false) {
            $_SESSION['error'] = "Invalid cadet selected.";
        } elseif (!in_array($status, ['pending', 'approved', 'denied'], true)) {
            $_SESSION['error'] = "Invalid status selected.";
        } else {
            $result = updateCadetStatus($pdo, $id, $status, $status_reason, $_SESSION['admin_id']);

            if ($result === 'updated') {
                $_SESSION['message'] = "Cadet status updated to " . strtoupper($status) . "!";
            } elseif ($result === 'unchanged') {
                $_SESSION['message'] = "Cadet is already marked as " . strtoupper($status) . ".";
            } elseif ($result === 'missing') {
                $_SESSION['error'] = "Cadet not found or already archived.";
            } else {
                $_SESSION['error'] = "Failed to update cadet status.";
            }
        }

        header('Location: cadets.php');
        exit();
    } elseif (isset($_POST['bulk_update_status'])) {
        // Bulk update cadet statuses
        $selected_ids = normalizeSelectedCadetIds($_POST['selected_ids'] ?? []);
        $bulk_status = sanitize_input($_POST['bulk_status'] ?? '');
        $bulk_status_reason = isset($_POST['bulk_status_reason']) ? sanitize_input($_POST['bulk_status_reason']) : '';

        if (empty($selected_ids)) {
            $_SESSION['error'] = "No valid cadets selected for bulk status update.";
        } elseif (!in_array($bulk_status, ['pending', 'approved', 'denied'], true)) {
            $_SESSION['error'] = "Invalid status selected.";
        } else {
            $success_count = 0;
            $unchanged_count = 0;
            $missing_count = 0;
            $error_count = 0;

            foreach ($selected_ids as $selected_id) {
                $result = updateCadetStatus($pdo, $selected_id, $bulk_status, $bulk_status_reason, $_SESSION['admin_id']);

                if ($result === 'updated') {
                    $success_count++;
                } elseif ($result === 'unchanged') {
                    $unchanged_count++;
                } elseif ($result === 'missing') {
                    $missing_count++;
                } else {
                    $error_count++;
                }
            }

            $message_parts = [];
            $error_parts = [];

            if ($success_count > 0) {
                $message_parts[] = "Successfully updated status for {$success_count} cadet(s) to " . strtoupper($bulk_status) . "!";
            }

            if ($unchanged_count > 0) {
                $message_parts[] = "{$unchanged_count} cadet(s) already had status " . strtoupper($bulk_status) . ".";
            }

            if ($missing_count > 0) {
                $error_parts[] = "{$missing_count} cadet(s) were not found or are archived.";
            }

            if ($error_count > 0) {
                $error_parts[] = "Failed to update status for {$error_count} cadet(s).";
            }

            if (!empty($message_parts)) {
                $_SESSION['message'] = implode(' ', $message_parts);
            }

            if (!empty($error_parts)) {
                $_SESSION['error'] = implode(' ', $error_parts);
            }
        }

        header('Location: cadets.php');
        exit();
    } elseif (isset($_POST['delete_cadet'])) {
        // Move to archive instead of deleting
        $id = $_POST['id'];
        $reason = isset($_POST['delete_reason']) ? sanitize_input($_POST['delete_reason']) : '';

        if (moveToArchive('cadet', $id, $reason)) {
            $_SESSION['message'] = "Cadet moved to archives successfully!";
        } else {
            $_SESSION['error'] = "Failed to archive cadet. Please try again.";
        }
        header('Location: cadets.php');
        exit();
    } elseif (isset($_POST['reset_password'])) {
        // Reset password
        $id = $_POST['id'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];

        if ($new_password !== $confirm_password) {
            $_SESSION['error'] = "Passwords do not match.";
        } else {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE cadet_accounts SET password = ? WHERE id = ?");
            if ($stmt->execute([$hashed_password, $id])) {
                $_SESSION['message'] = "Password reset successfully!";
            } else {
                $_SESSION['error'] = "Failed to reset password.";
            }
        }
        header('Location: cadets.php');
        exit();
    }
}

// Get cadet data for edit
$cadet = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM cadet_accounts WHERE id = ?");
    $stmt->execute([$_GET['id']]);
    $cadet = $stmt->fetch();
    if (!$cadet) {
        $action = 'list';
        $error = "Cadet not found.";
    }
}

$cadet_roster_filters = getCadetRosterFilters();
$cadet_roster_url_params = getCadetRosterUrlParams($cadet_roster_filters);
$print_roster_url = buildCadetManagementUrl(array_merge(['action' => 'print_roster'], $cadet_roster_url_params));
$export_roster_pdf_url = buildCadetManagementUrl(array_merge(['action' => 'export_roster_pdf'], $cadet_roster_url_params));
$roster_return_url = buildCadetManagementUrl($cadet_roster_url_params);

$search_input = $cadet_roster_filters['search_input'];
$platoon_input = $cadet_roster_filters['platoon_input'];
$company_input = $cadet_roster_filters['company_input'];
$status_input = $cadet_roster_filters['status_input'];

$limit = 50;
$total = 0;
$page = 1;
$totalPages = 1;
$offset = 0;
$cadets = [];

if ($action === 'list') {
    $total = getCadetRosterCount($pdo, $cadet_roster_filters);
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $totalPages = max(1, (int)ceil($total / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $limit;
    $cadets = getCadetRosterRows($pdo, $cadet_roster_filters, $limit, $offset, 'list');
}

if ($action === 'export_roster_pdf') {
    $roster_cadets = getCadetRosterRows($pdo, $cadet_roster_filters, null, 0, 'print');
    $autoload_path = __DIR__ . '/../vendor/autoload.php';

    if (!file_exists($autoload_path)) {
        $_SESSION['error'] = 'PDF export is unavailable because the PDF library is missing.';
        header('Location: ' . $roster_return_url);
        exit();
    }

    require_once $autoload_path;

    if (!class_exists('Dompdf\\Dompdf') || !class_exists('Dompdf\\Options')) {
        $_SESSION['error'] = 'PDF export is unavailable because the PDF library could not be loaded.';
        header('Location: ' . $roster_return_url);
        exit();
    }

    $pdf_html = '<!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Cadet Roster</title>
        <style>' . getCadetRosterPrintStylesheet() . "\n" . getCadetRosterDocumentStyles() . '</style>
    </head>
    <body>' . renderCadetRosterDocumentHtml($roster_cadets) . '</body>
    </html>';

    $options = new \Dompdf\Options();
    $options->set('isHtml5ParserEnabled', true);

    $dompdf = new \Dompdf\Dompdf($options);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->loadHtml($pdf_html, 'UTF-8');
    $dompdf->render();
    $dompdf->stream('cadet_roster_' . date('Ymd_His') . '.pdf', ['Attachment' => true]);
    exit();
}

if ($action === 'print_roster') {
    $roster_cadets = getCadetRosterRows($pdo, $cadet_roster_filters, null, 0, 'print');
    $page_title = 'Cadet Roster Print';

    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo $page_title; ?></title>
        <link rel="stylesheet" href="../assets/css/print_styles.css">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getCadetRosterDocumentStyles(); ?>
        </style>
    </head>
    <body>
        <?php echo renderCadetRosterDocumentHtml($roster_cadets, true, $export_roster_pdf_url, $roster_return_url); ?>
    </body>
    </html>
    <?php
    exit();
}
?>

<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadet Management | ROTC Command Center</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-military: #1a365d;
            --secondary-military: #2d3748;
            --accent-gold: #d4af37;
            --accent-green: #38a169;
            --accent-red: #e53e3e;
            --accent-blue: #3182ce;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f7fafc 0%, #edf2f7 100%);
        }
        
        .header-font {
            font-family: 'Space Grotesk', sans-serif;
            letter-spacing: -0.025em;
        }
        
        .glass-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
        }
        
        .table-container {
            max-height: 600px;
            overflow-x: auto;
            overflow-y: auto;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            background: #ffffff;
        }

        .cadet-table {
            width: 100%;
            min-width: 1240px;
            border-collapse: separate;
            border-spacing: 0;
            table-layout: fixed;
        }

        .cadet-table thead th,
        .cadet-table tbody td {
            padding: 1rem 1.5rem;
        }

        .cadet-table thead th {
            vertical-align: middle;
        }

        .cadet-table tbody td {
            vertical-align: top;
            line-height: 1.5;
        }

        .cadet-table .checkbox-cell {
            text-align: center;
            vertical-align: middle;
        }

        .cadet-table .actions-cell {
            white-space: nowrap;
            vertical-align: middle;
        }

        .cadet-table .actions-cell > div {
            flex-wrap: nowrap;
        }
        
        .table-container::-webkit-scrollbar {
            width: 6px;
        }
        
        .table-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        
        .table-container::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 10px;
        }
        
        .status-badge {
            padding: 4px 12px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.025em;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            text-transform: uppercase;
        }
        
        .status-pending {
            background: linear-gradient(135deg, #fbbf24 0%, #d97706 100%);
            color: #78350f;
            border: 1px solid #d97706;
        }
        
        .status-approved {
            background: linear-gradient(135deg, #86efac 0%, #4ade80 100%);
            color: #14532d;
            border: 1px solid #4ade80;
        }
        
        .status-denied {
            background: linear-gradient(135deg, #fca5a5 0%, #f87171 100%);
            color: #7f1d1d;
            border: 1px solid #f87171;
        }
        
        .military-btn {
            background: linear-gradient(135deg, var(--primary-military) 0%, #2d3748 100%);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        
        .military-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }
        
        .btn-cadet-primary {
            background: #1d5acc;
            color: #ffffff;
            padding: 10px 16px;
            border-radius: 10px;
            border: 1px solid #1d5acc;
            font-weight: 600;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(29, 90, 204, 0.25);
        }
        
        .btn-cadet-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(29, 90, 204, 0.3);
            color: #ffffff;
        }
        
        .military-btn-outline {
            background: transparent;
            color: var(--primary-military);
            border: 2px solid var(--primary-military);
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .military-btn-outline:hover {
            background: var(--primary-military);
            color: white;
        }
        
        .table-row-hover:hover {
            background: linear-gradient(90deg, rgba(237, 242, 247, 0.6) 0%, rgba(247, 250, 252, 0.3) 100%);
            border-left: 4px solid var(--accent-blue);
        }
        
        .clickable-cadet-row {
            cursor: pointer;
        }
        
        /* Modern toast */
        .toast {
            position: fixed;
            top: 24px;
            right: 24px;
            z-index: 9999;
            min-width: 320px;
            max-width: 400px;
            padding: 16px;
            border-radius: 12px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            display: flex;
            align-items: center;
            transform: translateX(120%);
            opacity: 0;
            transition: all 0.5s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            backdrop-filter: blur(10px);
        }
        
        .toast.show {
            transform: translateX(0);
            opacity: 1;
        }
        
        .toast-success {
            background: linear-gradient(135deg, rgba(72, 187, 120, 0.95) 0%, rgba(56, 161, 105, 0.95) 100%);
            color: white;
            border-left: 4px solid #38a169;
        }
        
        .toast-error {
            background: linear-gradient(135deg, rgba(245, 101, 101, 0.95) 0%, rgba(229, 62, 62, 0.95) 100%);
            color: white;
            border-left: 4px solid #e53e3e;
        }
        
        .toast-info {
            background: linear-gradient(135deg, rgba(66, 153, 225, 0.95) 0%, rgba(49, 130, 206, 0.95) 100%);
            color: white;
            border-left: 4px solid #3182ce;
        }
        
        .input-field {
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            transition: all 0.2s;
            background: white;
        }
        
        .input-field:focus {
            outline: none;
            border-color: var(--accent-blue);
            box-shadow: 0 0 0 3px rgba(49, 130, 206, 0.1);
        }

        /* Ensure input text always starts after left icons */
        .field-with-icon {
            position: relative;
        }

        .field-with-icon .field-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
            pointer-events: none;
            z-index: 1;
        }

        .field-with-icon .input-field,
        .field-with-icon .select-field {
            padding-left: 42px;
        }

        .field-with-icon.textarea-icon .field-icon {
            top: 12px;
            transform: none;
        }

        .field-with-icon.textarea-icon .input-field {
            padding-left: 42px;
        }
        
        .section-header {
            background: linear-gradient(90deg, var(--primary-military) 0%, var(--secondary-military) 100%);
            color: white;
            padding: 20px;
            border-radius: 12px 12px 0 0;
        }
        
        .badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .stats-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            border: 1px solid #e2e8f0;
            transition: transform 0.3s ease;
        }
        
        .stats-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        }
        
        .search-input {
            background: white;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 40px 10px 14px;
            font-size: 14px;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%234a5568'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z'%3E%3C/path%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 20px;
        }
        
        .search-input:focus {
            outline: none;
            border-color: var(--accent-blue);
            box-shadow: 0 0 0 3px rgba(49, 130, 206, 0.1);
        }
        
        .avatar-initial {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 16px;
            background: linear-gradient(135deg, var(--primary-military) 0%, var(--accent-blue) 100%);
            color: white;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .avatar-photo {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        
        .pagination-btn {
            padding: 8px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            color: #4a5568;
            transition: all 0.2s;
        }
        
        .pagination-btn:hover {
            border-color: var(--accent-blue);
            background: rgba(49, 130, 206, 0.05);
        }
        
        .pagination-btn.active {
            background: var(--accent-blue);
            color: white;
            border-color: var(--accent-blue);
        }
        
        .action-btn {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            background: white;
            border: 1px solid #e2e8f0;
            color: #4a5568;
        }
        
        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .action-btn.edit:hover {
            background: var(--accent-blue);
            color: white;
            border-color: var(--accent-blue);
        }
        
        .action-btn.reset:hover {
            background: #9f7aea;
            color: white;
            border-color: #9f7aea;
        }
        
        .action-btn.delete:hover {
            background: var(--accent-red);
            color: white;
            border-color: var(--accent-red);
        }
        
        .action-btn.view:hover {
            background: var(--accent-green);
            color: white;
            border-color: var(--accent-green);
        }
        
        .action-btn.status:hover {
            background: #10b981;
            color: white;
            border-color: #10b981;
        }
        
        .modal-overlay {
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
        }
        
        .modal-content {
            animation: modalSlideIn 0.3s ease-out;
        }

        .status-modal-overlay {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }

        .status-modal-overlay > .modal-content {
            top: auto;
            margin: auto;
        }

        @media (max-height: 720px) {
            .status-modal-overlay {
                align-items: flex-start;
            }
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
        
        .form-section {
            background: white;
            border-radius: 12px;
            padding: 24px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }
        
        .form-section h4 {
            color: var(--primary-military);
            font-weight: 600;
            font-size: 15px;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 2px solid #e2e8f0;
        }
        
        .select-field {
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            transition: all 0.2s;
            background: white;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%234a5568'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
            padding-right: 36px;
        }
        
        .select-field:focus {
            outline: none;
            border-color: var(--accent-blue);
            box-shadow: 0 0 0 3px rgba(49, 130, 206, 0.1);
        }
        
        @keyframes fade-in {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .animate-fade-in {
            animation: fade-in 0.3s ease-out forwards;
        }
        
        /* Bulk actions bar */
        .bulk-actions-bar {
            background: white;
            border: 2px solid var(--accent-blue);
            border-radius: 12px;
            padding: 12px 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 12px rgba(49, 130, 206, 0.15);
            animation: slideDown 0.3s ease-out;
        }
        
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .bulk-checkbox {
            width: 20px;
            height: 20px;
            border: 2px solid #cbd5e0;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .bulk-checkbox:checked {
            background-color: var(--accent-blue);
            border-color: var(--accent-blue);
        }
        
        .selection-count {
            background: var(--accent-blue);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }
        
        .bulk-status-badge {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            border: 2px solid transparent;
        }
        
        .bulk-status-badge:hover {
            transform: translateY(-2px);
        }
        
        .bulk-status-badge.pending {
            background: #fbbf24;
            color: #78350f;
        }
        
        .bulk-status-badge.approved {
            background: #86efac;
            color: #14532d;
        }
        
        .bulk-status-badge.denied {
            background: #fca5a5;
            color: #7f1d1d;
        }

        /* Bulk modal theming to match chosen status */
        .bulk-modal-header {
            transition: background 0.2s ease;
        }
        .bulk-apply-btn {
            transition: background 0.2s ease, box-shadow 0.2s ease;
        }
        .bulk-modal-header.pending {
            background: linear-gradient(135deg, #f59e0b, #d97706);
        }
        .bulk-modal-header.approved {
            background: linear-gradient(135deg, #16a34a, #15803d);
        }
        .bulk-modal-header.denied {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
        }
        .bulk-apply-btn.pending {
            background: linear-gradient(135deg, #f59e0b, #d97706);
        }
        .bulk-apply-btn.approved {
            background: linear-gradient(135deg, #16a34a, #15803d);
        }
        .bulk-apply-btn.denied {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
        }
        .bulk-apply-btn.pending:hover {
            background: linear-gradient(135deg, #d97706, #b45309);
        }
        .bulk-apply-btn.approved:hover {
            background: linear-gradient(135deg, #15803d, #166534);
        }
        .bulk-apply-btn.denied:hover {
            background: linear-gradient(135deg, #b91c1c, #991b1b);
        }
    </style>
</head>
<body class="bg-gray-50">
    <?php include 'dashboard_header.php'; ?>
    
    <!-- Toast Notification Container -->
    <div id="toastContainer"></div>
    
    <div class="main-content ml-72 min-h-screen">
        <!-- Header -->
        <header class="glass-card border-b border-gray-200 px-8 py-6 mb-6">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-2xl header-font font-bold text-gray-900 flex items-center gap-3">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-blue-600 to-indigo-800 flex items-center justify-center">
                            <i class="fas fa-user-shield text-white"></i>
                        </div>
                        <span>Cadet Command Center</span>
                    </h2>
                    <p class="text-gray-600 mt-1">Manage cadet accounts, status, and information</p>
                </div>
                <div>
                    <?php if ($action === 'list'): ?>
                        <div class="flex items-center gap-3">
                            <a href="<?php echo htmlspecialchars($print_roster_url); ?>" target="_blank" class="btn-cadet-primary flex items-center gap-2">
                                <i class="fas fa-print"></i>
                                <span>Print Cadet Roster</span>
                            </a>
                            <a href="?action=add" class="btn-cadet-primary flex items-center gap-2">
                                <i class="fas fa-user-plus"></i>
                                <span>Add New Cadet</span>
                            </a>
                        </div>
                    <?php else: ?>
                        <a href="cadets.php" class="btn-cadet-primary flex items-center gap-2">
                            <i class="fas fa-arrow-left"></i>
                            <span>Return to Roster</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </header>
        
        <main class="px-8 pb-8">
            <!-- Stats Overview -->
            <?php if ($action === 'list'): ?>
                <?php
                $status_counts = $pdo->query("
                    SELECT status, COUNT(*) as count 
                    FROM cadet_accounts 
                    WHERE is_archived = FALSE 
                    GROUP BY status
                ")->fetchAll(PDO::FETCH_ASSOC);
                
                $pending_count = 0;
                $approved_count = 0;
                $denied_count = 0;
                $total_count = 0;
                
                foreach ($status_counts as $row) {
                    if ($row['status'] == 'pending') $pending_count = $row['count'];
                    if ($row['status'] == 'approved') $approved_count = $row['count'];
                    if ($row['status'] == 'denied') $denied_count = $row['count'];
                    $total_count += $row['count'];
                }
                ?>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                    <div class="stats-card">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-600">Total Accounts</p>
                                <p class="text-3xl font-bold text-blue-600 mt-2"><?php echo $total_count; ?></p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center">
                                <i class="fas fa-users-cog text-blue-600 text-xl"></i>
                            </div>
                        </div>
                        <div class="mt-4">
                            <div class="flex items-center text-sm text-gray-500">
                                <i class="fas fa-database mr-2"></i>
                                <span>All cadet accounts</span>
                            </div>
                        </div>
                    </div>

                    <div class="stats-card">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-600">Pending Review</p>
                                <p class="text-3xl font-bold text-yellow-600 mt-2"><?php echo $pending_count; ?></p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-yellow-100 flex items-center justify-center">
                                <i class="fas fa-clock text-yellow-600 text-xl"></i>
                            </div>
                        </div>
                        <div class="mt-4">
                            <div class="flex items-center text-sm text-gray-500">
                                <i class="fas fa-hourglass-half mr-2"></i>
                                <span>Awaiting approval</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-600">Approved</p>
                                <p class="text-3xl font-bold text-green-600 mt-2"><?php echo $approved_count; ?></p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center">
                                <i class="fas fa-check-circle text-green-600 text-xl"></i>
                            </div>
                        </div>
                        <div class="mt-4">
                            <div class="flex items-center text-sm text-gray-500">
                                <i class="fas fa-user-check mr-2"></i>
                                <span>Active cadets</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-600">Denied</p>
                                <p class="text-3xl font-bold text-red-600 mt-2"><?php echo $denied_count; ?></p>
                            </div>
                            <div class="w-12 h-12 rounded-full bg-red-100 flex items-center justify-center">
                                <i class="fas fa-times-circle text-red-600 text-xl"></i>
                            </div>
                        </div>
                        <div class="mt-4">
                            <div class="flex items-center text-sm text-gray-500">
                                <i class="fas fa-ban mr-2"></i>
                                <span>Rejected accounts</span>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="mb-6 animate-fade-in">
                    <div class="bg-gradient-to-r from-green-50 to-emerald-50 border border-green-200 rounded-xl p-4 flex items-center gap-3">
                        <div class="w-8 h-8 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0">
                            <i class="fas fa-check-circle text-green-600"></i>
                        </div>
                        <div class="flex-1">
                            <p class="text-green-800 font-medium"><?php echo htmlspecialchars($message); ?></p>
                        </div>
                        <button onclick="this.parentElement.remove()" class="text-green-500 hover:text-green-700">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="mb-6 animate-fade-in">
                    <div class="bg-gradient-to-r from-red-50 to-rose-50 border border-red-200 rounded-xl p-4 flex items-center gap-3">
                        <div class="w-8 h-8 rounded-full bg-red-100 flex items-center justify-center flex-shrink-0">
                            <i class="fas fa-exclamation-circle text-red-600"></i>
                        </div>
                        <div class="flex-1">
                            <p class="text-red-800 font-medium"><?php echo htmlspecialchars($error); ?></p>
                        </div>
                        <button onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-700">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Add/Edit Form -->
            <?php if ($action === 'add' || $action === 'edit'): ?>
                <div class="glass-card rounded-xl overflow-hidden">
                    <div class="section-header">
                        <h3 class="text-lg font-semibold">
                            <?php echo $action === 'add' ? 'Enlist New Cadet' : 'Update Cadet Record'; ?>
                        </h3>
                        <p class="text-blue-100 text-sm mt-1">
                            <?php echo $action === 'add' ? 'Fill all required fields to Add a new cadet' : 'Update cadet information and status'; ?>
                        </p>
                    </div>
                    <div class="p-6">
                        <form method="POST" action="" class="space-y-8">
                            <?php if ($action === 'edit'): ?>
                                <input type="hidden" name="id" value="<?php echo $cadet['id']; ?>">
                                <input type="hidden" name="edit_cadet" value="1">
                            <?php else: ?>
                                <input type="hidden" name="add_cadet" value="1">
                            <?php endif; ?>
                            
                            <!-- Account Information -->
                            <div class="form-section">
                                <h4>
                                    <i class="fas fa-user-circle mr-2"></i>
                                    Account Access
                                </h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div class="md:col-span-2">
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Email <span class="text-red-500">*</span>
                                        </label>
                                        <div class="field-with-icon">
                                            <input type="email" name="email" id="cadetEmail" required pattern=".+@bisu\.edu\.ph$"
                                                   value="<?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'email', $action)); ?>"
                                                   class="input-field w-full pl-10">
                                            <div class="field-icon">
                                                <i class="fas fa-envelope"></i>
                                            </div>
                                        </div>
                                        <p class="text-xs text-red-500 mt-1 hidden" id="email-error">
                                            <i class="fas fa-exclamation-circle mr-1"></i>
                                            Email must use @bisu.edu.ph domain
                                        </p>
                                        <p class="text-xs text-gray-500 mt-1">Must use @bisu.edu.ph domain</p>
                                    </div>
                                    
                                    <?php if ($action === 'add'): ?>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                                Password <span class="text-red-500">*</span>
                                            </label>
                                            <div class="field-with-icon">
                                                <input type="password" name="password" id="cadetPassword" required minlength="8"
                                                       class="input-field w-full pl-10 pr-10">
                                                <div class="field-icon">
                                                    <i class="fas fa-lock"></i>
                                                </div>
                                                <button type="button"
                                                        class="absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600 focus:outline-none"
                                                        onclick="togglePasswordVisibility('cadetPassword', 'cadetPasswordToggle')">
                                                    <i id="cadetPasswordToggle" class="fas fa-eye"></i>
                                                </button>
                                            </div>
                                            <p class="text-xs text-gray-500 mt-2">Minimum 8 characters</p>
                                        </div>
                                        
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                                Confirm Password <span class="text-red-500">*</span>
                                            </label>
                                            <div class="field-with-icon">
                                                <input type="password" name="confirm_password" id="cadetConfirmPassword" required minlength="8"
                                                       class="input-field w-full pl-10 pr-10">
                                                <div class="field-icon">
                                                    <i class="fas fa-lock"></i>
                                                </div>
                                                <button type="button"
                                                        class="absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600 focus:outline-none"
                                                        onclick="togglePasswordVisibility('cadetConfirmPassword', 'cadetConfirmPasswordToggle')">
                                                    <i id="cadetConfirmPasswordToggle" class="fas fa-eye"></i>
                                                </button>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Personal Information -->
                            <div class="form-section">
                                <h4>
                                    <i class="fas fa-id-card mr-2"></i>
                                    Personal Information
                                </h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            First Name <span class="text-red-500">*</span>
                                        </label>
                                        <div class="field-with-icon">
                                            <input type="text" name="first_name" id="cadetFirstName" required pattern="[a-zA-Z\s]+"
                                                   value="<?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'first_name', $action)); ?>"
                                                   class="input-field w-full pl-10">
                                            <div class="field-icon">
                                                <i class="fas fa-user"></i>
                                            </div>
                                        </div>
                                        <p class="text-xs text-red-500 mt-1 hidden" id="first-name-error">
                                            <i class="fas fa-exclamation-circle mr-1"></i>
                                            First name must contain only letters
                                        </p>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Last Name <span class="text-red-500">*</span>
                                        </label>
                                        <div class="field-with-icon">
                                            <input type="text" name="last_name" id="cadetLastName" required pattern="[a-zA-Z\s]+"
                                                   value="<?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'last_name', $action)); ?>"
                                                   class="input-field w-full pl-10">
                                            <div class="field-icon">
                                                <i class="fas fa-user-tag"></i>
                                            </div>
                                        </div>
                                        <p class="text-xs text-red-500 mt-1 hidden" id="last-name-error">
                                            <i class="fas fa-exclamation-circle mr-1"></i>
                                            Last name must contain only letters
                                        </p>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Middle Name
                                        </label>
                                        <div class="field-with-icon">
                                            <input type="text" name="middle_name" id="cadetMiddleName" pattern="[a-zA-Z\s]*"
                                                   value="<?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'middle_name', $action)); ?>"
                                                   class="input-field w-full pl-10">
                                            <div class="field-icon">
                                                <i class="fas fa-font"></i>
                                            </div>
                                        </div>
                                        <p class="text-xs text-red-500 mt-1 hidden" id="middle-name-error">
                                            <i class="fas fa-exclamation-circle mr-1"></i>
                                            Middle name must contain only letters
                                        </p>
                                    </div>

                                    <?php $selected_gender = getCadetFormFieldValue($cadet ?? [], 'gender', $action); ?>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Gender
                                        </label>
                                        <div class="field-with-icon">
                                            <select name="gender" class="select-field w-full pl-10">
                                                <option value="">Select Gender</option>
                                                <?php foreach ($gender_options as $gender_option): ?>
                                                    <option value="<?php echo htmlspecialchars($gender_option); ?>"
                                                        <?php echo $selected_gender === $gender_option ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($gender_option); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="field-icon">
                                                <i class="fas fa-venus-mars"></i>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <?php $selected_course = getCadetFormFieldValue($cadet ?? [], 'course', $action); ?>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Course <span class="text-red-500">*</span>
                                        </label>
                                        <div class="field-with-icon">
                                            <select name="course" required class="select-field w-full pl-10">
                                                <option value="">Select Course</option>
                                                <?php foreach ($course_options as $course_option): ?>
                                                    <option value="<?php echo htmlspecialchars($course_option); ?>"
                                                        <?php echo $selected_course === $course_option ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($course_option); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="field-icon">
                                                <i class="fas fa-graduation-cap"></i>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Date of Birth <span class="text-red-500">*</span>
                                        </label>
                                        <div class="field-with-icon">
                                            <input type="date" name="dob" required
                                                   value="<?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'dob', $action)); ?>"
                                                   class="input-field w-full pl-10">
                                            <div class="field-icon">
                                                <i class="fas fa-calendar-alt"></i>
                                            </div>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Place of Birth
                                        </label>
                                        <div class="field-with-icon">
                                            <input type="text" name="place_of_birth"
                                                   value="<?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'place_of_birth', $action)); ?>"
                                                   class="input-field w-full pl-10">
                                            <div class="field-icon">
                                                <i class="fas fa-map-pin"></i>
                                            </div>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Contact Number
                                        </label>
                                        <div class="field-with-icon">
                                            <input type="text" name="cp_number" id="cadetCpNumber" pattern="[0-9]*"
                                                   value="<?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'cp_number', $action)); ?>"
                                                   class="input-field w-full pl-10">
                                            <div class="field-icon">
                                                <i class="fas fa-phone"></i>
                                            </div>
                                        </div>
                                        <p class="text-xs text-red-500 mt-1 hidden" id="cp-number-error">
                                            <i class="fas fa-exclamation-circle mr-1"></i>
                                            Contact number must contain only numbers
                                        </p>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Family Information -->
                            <div class="form-section">
                                <h4>
                                    <i class="fas fa-home mr-2"></i>
                                    Family Information
                                </h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Mother's Name <span class="text-red-500">*</span>
                                        </label>
                                        <div class="field-with-icon">
                                            <input type="text" name="mothers_name" id="cadetMothersName" required pattern="[a-zA-Z\s]+"
                                                   value="<?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'mothers_name', $action)); ?>"
                                                   class="input-field w-full pl-10">
                                            <div class="field-icon">
                                                <i class="fas fa-female"></i>
                                            </div>
                                        </div>
                                        <p class="text-xs text-red-500 mt-1 hidden" id="mothers-name-error">
                                            <i class="fas fa-exclamation-circle mr-1"></i>
                                            Mother's name must contain only letters
                                        </p>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Father's Name <span class="text-red-500">*</span>
                                        </label>
                                        <div class="field-with-icon">
                                            <input type="text" name="fathers_name" id="cadetFathersName" required pattern="[a-zA-Z\s]+"
                                                   value="<?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'fathers_name', $action)); ?>"
                                                   class="input-field w-full pl-10">
                                            <div class="field-icon">
                                                <i class="fas fa-male"></i>
                                            </div>
                                        </div>
                                        <p class="text-xs text-red-500 mt-1 hidden" id="fathers-name-error">
                                            <i class="fas fa-exclamation-circle mr-1"></i>
                                            Father's name must contain only letters
                                        </p>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Address Information -->
                            <div class="form-section">
                                <h4>
                                    <i class="fas fa-map-marker-alt mr-2"></i>
                                    Address Information
                                </h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Present Address <span class="text-red-500">*</span>
                                        </label>
                                        <div class="field-with-icon textarea-icon">
                                            <textarea name="present_address" required rows="4"
                                                      class="input-field w-full pl-10"><?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'present_address', $action)); ?></textarea>
                                            <div class="field-icon">
                                                <i class="fas fa-map-marker-alt"></i>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Permanent Address <span class="text-red-500">*</span>
                                        </label>
                                        <div class="field-with-icon textarea-icon">
                                            <textarea name="permanent_address" required rows="4"
                                                      class="input-field w-full pl-10"><?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'permanent_address', $action)); ?></textarea>
                                            <div class="field-icon">
                                                <i class="fas fa-home"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Emergency Contact -->
                            <div class="form-section">
                                <h4>
                                    <i class="fas fa-phone-volume mr-2"></i>
                                    Emergency Contact
                                </h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Emergency Contact Name
                                        </label>
                                        <div class="field-with-icon">
                                            <input type="text" name="emergency_name" id="cadetEmergencyName" pattern="[a-zA-Z\s]*"
                                                   value="<?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'emergency_name', $action)); ?>"
                                                   class="input-field w-full pl-10">
                                            <div class="field-icon">
                                                <i class="fas fa-user-shield"></i>
                                            </div>
                                        </div>
                                        <p class="text-xs text-red-500 mt-1 hidden" id="emergency-name-error">
                                            <i class="fas fa-exclamation-circle mr-1"></i>
                                            Emergency contact name must contain only letters
                                        </p>
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Emergency Contact Number
                                        </label>
                                        <div class="field-with-icon">
                                            <input type="text" name="emergency_cp" id="cadetEmergencyCp" pattern="[0-9]*"
                                                   value="<?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'emergency_cp', $action)); ?>"
                                                   class="input-field w-full pl-10">
                                            <div class="field-icon">
                                                <i class="fas fa-phone-alt"></i>
                                            </div>
                                        </div>
                                        <p class="text-xs text-red-500 mt-1 hidden" id="emergency-cp-error">
                                            <i class="fas fa-exclamation-circle mr-1"></i>
                                            Emergency contact number must contain only numbers
                                        </p>
                                    </div>

                                    <div class="md:col-span-2">
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Emergency Address
                                        </label>
                                        <div class="field-with-icon textarea-icon">
                                            <textarea name="emergency_address" rows="3"
                                                      class="input-field w-full pl-10"><?php echo htmlspecialchars(getCadetFormFieldValue($cadet ?? [], 'emergency_address', $action)); ?></textarea>
                                            <div class="field-icon">
                                                <i class="fas fa-map-signs"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ROTC Information -->
                            <div class="form-section">
                                <h4>
                                    <i class="fas fa-flag mr-2"></i>
                                    ROTC Assignment
                                </h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Platoon <span class="text-red-500">*</span>
                                        </label>
                                        <?php $selected_platoon = getCadetFormFieldValue($cadet ?? [], 'platoon', $action); ?>
                                        <div class="field-with-icon">
                                            <select name="platoon" required class="select-field w-full pl-10">
                                                <option value="">Select Platoon</option>
                                                <option value="1" <?php echo $selected_platoon === '1' ? 'selected' : ''; ?>>Platoon 1</option>
                                                <option value="2" <?php echo $selected_platoon === '2' ? 'selected' : ''; ?>>Platoon 2</option>
                                                <option value="3" <?php echo $selected_platoon === '3' ? 'selected' : ''; ?>>Platoon 3</option>
                                            </select>
                                            <div class="field-icon">
                                                <i class="fas fa-flag"></i>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <?php $selected_company = getCadetFormFieldValue($cadet ?? [], 'company', $action); ?>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            Company <span class="text-red-500">*</span>
                                        </label>
                                        <div class="field-with-icon">
                                            <select name="company" required class="select-field w-full pl-10">
                                                <option value="">Select Company</option>
                                                <?php foreach ($company_options as $company_option): ?>
                                                    <option value="<?php echo htmlspecialchars($company_option); ?>" <?php echo $selected_company === $company_option ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars(formatCadetCompanyDisplay($company_option)); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="field-icon">
                                                <i class="fas fa-users"></i>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <?php if ($action === 'edit'): ?>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                                Account Status <span class="text-red-500">*</span>
                                            </label>
                                            <div class="field-with-icon">
                                                <select name="status" required class="select-field w-full pl-10">
                                                    <option value="pending" <?php echo $cadet['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                    <option value="approved" <?php echo $cadet['status'] == 'approved' ? 'selected' : ''; ?>>Approved</option>
                                                    <option value="denied" <?php echo $cadet['status'] == 'denied' ? 'selected' : ''; ?>>Denied</option>
                                                </select>
                                                <div class="field-icon">
                                                    <i class="fas fa-toggle-on"></i>
                                                </div>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                                Initial Status
                                            </label>
                                            <div class="field-with-icon">
                                                <div class="input-field bg-gray-50 text-gray-500 pl-10">
                                                    Pending (Default for new cadets)
                                                </div>
                                                <div class="field-icon">
                                                    <i class="fas fa-hourglass-half"></i>
                                                </div>
                                            </div>
                                            <p class="text-xs text-gray-500 mt-2">New cadets will be created with 'Pending' status</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Form Actions -->
                            <div class="flex justify-end space-x-4 pt-6 border-t border-gray-200">
                                <a href="cadets.php" class="px-6 py-3 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors font-medium">
                                    Cancel
                                </a>
                                <button type="submit" class="btn-cadet-primary px-6 py-3 flex items-center gap-2">
                                    <i class="fas fa-<?php echo $action === 'add' ? 'save' : 'sync-alt'; ?>"></i>
                                    <?php echo $action === 'add' ? 'Enlist Cadet' : 'Update Record'; ?>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            
            <!-- Cadets List -->
            <?php else: ?>
                <!-- Search and Filter -->
                <div class="glass-card rounded-xl p-6 mb-6">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-semibold text-gray-900">Cadet Roster</h3>
                        <div class="flex items-center gap-3">
                            <div class="text-sm text-gray-600">
                                <i class="fas fa-filter mr-1"></i>
                                <span>Filter & Search</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <input type="text" id="searchInput" placeholder="Search cadets..." 
                                value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>"
                                class="search-input w-full">
                        </div>
                        
                        <div>
                            <select id="platoonFilter" class="select-field w-full">
                                <option value="">All Platoons</option>
                                <option value="1" <?php echo (isset($_GET['platoon']) && $_GET['platoon'] == '1') ? 'selected' : ''; ?>>Platoon 1</option>
                                <option value="2" <?php echo (isset($_GET['platoon']) && $_GET['platoon'] == '2') ? 'selected' : ''; ?>>Platoon 2</option>
                                <option value="3" <?php echo (isset($_GET['platoon']) && $_GET['platoon'] == '3') ? 'selected' : ''; ?>>Platoon 3</option>
                            </select>
                        </div>
                        
                        <div>
                            <select id="companyFilter" class="select-field w-full">
                                <option value="">All Companies</option>
                                <?php foreach ($company_options as $company_option): ?>
                                    <option value="<?php echo htmlspecialchars($company_option); ?>" <?php echo (isset($_GET['company']) && $_GET['company'] == $company_option) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(formatCadetCompanyDisplay($company_option)); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div>
                            <select id="statusFilter" class="select-field w-full">
                                <option value="">All Status</option>
                                <option value="pending" <?php echo (isset($_GET['status']) && $_GET['status'] == 'pending') ? 'selected' : ''; ?>>Pending</option>
                                <option value="approved" <?php echo (isset($_GET['status']) && $_GET['status'] == 'approved') ? 'selected' : ''; ?>>Approved</option>
                                <option value="denied" <?php echo (isset($_GET['status']) && $_GET['status'] == 'denied') ? 'selected' : ''; ?>>Denied</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mt-4 flex justify-end">
                        <a href="cadets.php" class="px-4 py-3 border-2 border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors font-medium flex items-center gap-2">
                            <i class="fas fa-redo"></i>
                            <span>Clear All Filters</span>
                        </a>
                    </div>
                </div>

                <!-- Bulk Actions Bar (Initially Hidden) -->
                <div id="bulkActionsBar" class="bulk-actions-bar hidden mt-4">
                    <div class="flex items-center gap-4">
                        <div>
                            <span id="selectedCount" class="selection-count">0</span>
                            <span class="text-sm font-medium text-gray-700 ml-2">cadets selected</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="selectAll()" class="text-sm text-blue-600 hover:text-blue-800 font-medium">
                                <i class="fas fa-check-double mr-1"></i>Select All
                            </button>
                            <button type="button" onclick="clearSelection()" class="text-sm text-gray-600 hover:text-gray-800 font-medium">
                                <i class="fas fa-times mr-1"></i>Clear
                            </button>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 mt-2 flex-wrap">
                        <span class="text-sm font-medium text-gray-700">Bulk Status Update:</span>
                        <button type="button" onclick="showBulkStatusModal('pending')" class="bulk-status-badge pending">
                            <i class="fas fa-clock mr-1"></i>Pending
                        </button>
                        <button type="button" onclick="showBulkStatusModal('approved')" class="bulk-status-badge approved">
                            <i class="fas fa-check-circle mr-1"></i>Approved
                        </button>
                        <button type="button" onclick="showBulkStatusModal('denied')" class="bulk-status-badge denied">
                            <i class="fas fa-times-circle mr-1"></i>Denied
                        </button>
                    </div>
                </div>
                
                <!-- Cadets Table -->
                <div class="glass-card rounded-xl overflow-hidden">
                    <div class="section-header">
                        <h3 class="text-lg font-semibold">Cadet Accounts</h3>
                        <p class="text-blue-100 text-sm mt-1">
                            <?php
                            echo "Showing " . min($total, $limit) . " of $total cadets";
                            ?>
                        </p>
                    </div>
                    
                    <div class="table-container">
                        <table class="w-full">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-4 text-left">
                                        <input type="checkbox" id="selectAllCheckbox" class="bulk-checkbox" onclick="toggleAllCheckboxes()">
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Cadet Information</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Contact & Course</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">ROTC Assignment</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Account Status</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Activity</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php if (empty($cadets)): ?>
                                    <tr>
                                        <td colspan="7" class="px-6 py-12 text-center">
                                            <div class="mx-auto w-24 h-24 mb-4 rounded-full bg-gradient-to-br from-gray-100 to-gray-200 flex items-center justify-center">
                                                <i class="fas fa-user-graduate text-gray-400 text-3xl"></i>
                                            </div>
                                            <h3 class="text-lg font-semibold text-gray-700 mb-2">No Cadets Found</h3>
                                            <p class="text-gray-500 max-w-md mx-auto mb-6">
                                                No cadet records match your current search criteria. Try adjusting your filters or add a new cadet.
                                            </p>
                                            <a href="?action=add" class="inline-flex items-center gap-2 btn-cadet-primary">
                                                <i class="fas fa-user-plus"></i>
                                                Add New Cadet
                                            </a>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($cadets as $cadet): ?>
                                        <tr class="table-row-hover clickable-cadet-row"
                                            data-profile-url="cadet_profile.php?id=<?php echo $cadet['id']; ?>"
                                            id="cadet-row-<?php echo $cadet['id']; ?>">
                                            <td class="px-6 py-4">
                                                <input type="checkbox" class="bulk-checkbox cadet-checkbox" value="<?php echo $cadet['id']; ?>" onchange="updateBulkSelection()">
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="flex items-center">
                                                    <?php if (hasCadetProfileImage($cadet['profile_image'] ?? '')): ?>
                                                        <img src="<?php echo htmlspecialchars(getCadetProfileImageUrl($cadet['profile_image'] ?? '')); ?>" alt="Photo" class="avatar-photo" />
                                                    <?php else: ?>
                                                        <div class="avatar-initial">
                                                            <i class="fas fa-user"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                    <div class="ml-4">
                                                        <div class="text-sm font-semibold text-gray-900">
                                                            <?php echo htmlspecialchars($cadet['first_name'] . ' ' . $cadet['last_name']); ?>
                                                            <?php if ($cadet['middle_name']): ?>
                                                                <?php echo htmlspecialchars(' ' . $cadet['middle_name'][0] . '.'); ?>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="text-sm text-gray-500 flex items-center gap-2 mt-1">
                                                            <i class="fas fa-id-card"></i>
                                                            <span>
                                                                <?php
                                                                $cadet_secondary_meta = [];
                                                                if (!empty($cadet['gender'])) {
                                                                    $cadet_secondary_meta[] = $cadet['gender'];
                                                                }
                                                                if (!empty($cadet['cp_number'])) {
                                                                    $cadet_secondary_meta[] = $cadet['cp_number'];
                                                                }
                                                                echo htmlspecialchars(!empty($cadet_secondary_meta) ? implode(' • ', $cadet_secondary_meta) : 'No secondary details');
                                                                ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="flex items-center gap-2 mb-2">
                                                    <i class="fas fa-envelope text-gray-400"></i>
                                                    <div class="text-sm font-medium text-gray-900 truncate max-w-xs">
                                                        <?php echo htmlspecialchars($cadet['email']); ?>
                                                    </div>
                                                </div>
                                                <div class="flex items-center gap-2">
                                                    <i class="fas fa-graduation-cap text-gray-400"></i>
                                                    <div class="text-sm text-gray-600">
                                                        <?php echo htmlspecialchars($cadet['course']); ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="space-y-2">
                                                    <div class="flex items-center gap-2">
                                                        <div class="w-6 h-6 rounded-full bg-blue-100 flex items-center justify-center">
                                                            <i class="fas fa-flag text-blue-600 text-xs"></i>
                                                        </div>
                                                        <span class="text-sm font-medium text-gray-900">
                                                            Platoon <?php echo htmlspecialchars($cadet['platoon']); ?>
                                                        </span>
                                                    </div>
                                                    <div class="flex items-center gap-2">
                                                        <div class="w-6 h-6 rounded-full bg-indigo-100 flex items-center justify-center">
                                                            <i class="fas fa-users text-indigo-600 text-xs"></i>
                                                        </div>
                                                        <span class="text-sm text-gray-600">
                                                            <?php echo htmlspecialchars(formatCadetCompanyDisplay($cadet['company'] ?? '')); ?>
                                                        </span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="space-y-2">
                                                    <?php
                                                    $cadet_status = isset($cadet['status']) ? $cadet['status'] : 'pending';
                                                    $cadet_status_class = 'status-' . $cadet_status;
                                                    $cadet_status_text = ucfirst($cadet_status);
                                                    $cadet_status_icon = $cadet_status == 'approved' ? 'check-circle' : ($cadet_status == 'pending' ? 'clock' : 'times-circle');
                                                    ?>
                                                    <span class="status-badge <?php echo $cadet_status_class; ?>">
                                                        <i class="fas fa-<?php echo $cadet_status_icon; ?>"></i>
                                                        <?php echo $cadet_status_text; ?>
                                                    </span>
                                                    
                                                    <div class="mt-2">
                                                        <button onclick="showUpdateStatusModal(<?php echo $cadet['id']; ?>, '<?php echo htmlspecialchars($cadet['first_name'] . ' ' . $cadet['last_name']); ?>', '<?php echo $cadet_status; ?>')"
                                                                class="text-xs px-3 py-1 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg transition-colors font-medium">
                                                            <i class="fas fa-edit mr-1"></i>
                                                            Update Status
                                                        </button>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="space-y-2">
                                                    <div class="flex items-center gap-2">
                                                        <div class="w-6 h-6 rounded-full bg-blue-100 flex items-center justify-center">
                                                            <i class="fas fa-sign-in-alt text-blue-600 text-xs"></i>
                                                        </div>
                                                        <div class="text-sm">
                                                            <?php if ($cadet['last_login']): ?>
                                                                <div class="font-medium text-gray-900"><?php echo date('M j, Y', strtotime($cadet['last_login'])); ?></div>
                                                                <div class="text-gray-600 text-xs"><?php echo date('g:i A', strtotime($cadet['last_login'])); ?></div>
                                                            <?php else: ?>
                                                                <span class="text-gray-400 font-medium">Never logged in</span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                    <?php if ($cadet['updated_at']): ?>
                                                        <div class="text-xs text-gray-500">
                                                            <i class="fas fa-history mr-1"></i>
                                                            Updated: <?php echo date('M j, Y', strtotime($cadet['updated_at'])); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="flex items-center gap-2">
                                                    <button onclick="showResetPasswordModal(<?php echo $cadet['id']; ?>, '<?php echo htmlspecialchars($cadet['email']); ?>')"
                                                            class="action-btn reset" title="Reset Password">
                                                        <i class="fas fa-key"></i>
                                                    </button>
                                                    <button onclick="confirmDelete(<?php echo $cadet['id']; ?>, '<?php echo htmlspecialchars($cadet['first_name'] . ' ' . $cadet['last_name']); ?>')"
                                                            class="action-btn delete" title="Archive Cadet">
                                                        <i class="fas fa-archive"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total > $limit): ?>
                        <div class="px-6 py-4 border-t border-gray-200">
                            <?php
                            $pagination_params = [];
                            if ($search_input !== '') {
                                $pagination_params['search'] = $search_input;
                            }
                            if ($platoon_input !== '') {
                                $pagination_params['platoon'] = $platoon_input;
                            }
                            if ($company_input !== '') {
                                $pagination_params['company'] = $company_input;
                            }
                            if ($status_input !== '') {
                                $pagination_params['status'] = $status_input;
                            }

                            $build_page_url = function ($target_page) use ($pagination_params) {
                                return '?' . http_build_query(array_merge($pagination_params, ['page' => $target_page]));
                            };
                            ?>
                            <div class="flex items-center justify-between">
                                <div class="text-sm text-gray-700">
                                    Showing <?php echo min($offset + 1, $total); ?> to <?php echo min($offset + $limit, $total); ?> of <?php echo $total; ?> cadets
                                </div>
                                <div class="flex items-center gap-2">
                                    <?php if ($page > 1): ?>
                                        <a href="<?php echo htmlspecialchars($build_page_url($page - 1)); ?>"
                                           class="pagination-btn">
                                            <i class="fas fa-chevron-left mr-2"></i>
                                            Previous
                                        </a>
                                    <?php endif; ?>
                                    
                                    <div class="flex items-center gap-1">
                                        <?php 
                                        $startPage = max(1, $page - 2);
                                        $endPage = min($totalPages, $startPage + 4);
                                        $startPage = max(1, $endPage - 4);
                                        
                                        for ($i = $startPage; $i <= $endPage; $i++): ?>
                                            <?php if ($i == $page): ?>
                                                <span class="pagination-btn active"><?php echo $i; ?></span>
                                            <?php else: ?>
                                                <a href="<?php echo htmlspecialchars($build_page_url($i)); ?>"
                                                   class="pagination-btn">
                                                    <?php echo $i; ?>
                                                </a>
                                            <?php endif; ?>
                                        <?php endfor; ?>
                                    </div>
                                    
                                    <?php if ($page < $totalPages): ?>
                                        <a href="<?php echo htmlspecialchars($build_page_url($page + 1)); ?>"
                                           class="pagination-btn">
                                            Next
                                            <i class="fas fa-chevron-right ml-2"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>
    
    <!-- Delete Confirmation Modal -->
<div id="deleteModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
            <div class="bg-gradient-to-r from-red-600 to-red-700 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                            <i class="fas fa-archive text-white text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-white">Archive Cadet Record</h3>
                            <p class="text-red-100 text-sm mt-1">Move cadet to archive storage</p>
                        </div>
                    </div>
                    <button onclick="closeDeleteModal()" class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-8">
                <div class="text-center mb-6">
                    <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-red-50 mb-4 border-4 border-red-100">
                        <i class="fas fa-exclamation-triangle text-red-600 text-3xl"></i>
                    </div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-3" id="deleteMessage">
                        Are you sure you want to archive this cadet?
                    </h4>
                    <p class="text-gray-600 text-sm max-w-md mx-auto">
                        This action will move the cadet record to the archives. The cadet will no longer appear in the active roster but can be restored later if needed.
                    </p>
                </div>
                
                <form id="deleteForm" method="POST" class="space-y-6">
                    <input type="hidden" name="id" id="deleteId">
                    <input type="hidden" name="delete_cadet" value="1">
                    
                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fas fa-pen text-red-600 mr-2"></i>
                            Reason for Archiving <span class="text-gray-400 font-normal">(Optional)</span>
                        </label>
                        <textarea id="deleteReason" 
                                  name="delete_reason"
                                  class="w-full px-5 py-4 text-base border-2 border-gray-200 rounded-xl focus:border-red-500 focus:ring-2 focus:ring-red-200 transition-all duration-200"
                                  rows="4"
                                  placeholder="Provide a reason for archiving this cadet..."></textarea>
                        <p class="text-xs text-gray-500 mt-2 flex items-center gap-1">
                            <i class="fas fa-info-circle"></i>
                            This information will be stored with the archived record for future reference
                        </p>
                    </div>
                    
                    <!-- Information Notice -->
                    <div class="mt-6 p-5 bg-amber-50 rounded-xl border border-amber-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-clock text-amber-600 text-lg mt-0.5"></i>
                            <div class="text-sm text-amber-800">
                                <p class="font-semibold mb-2 flex items-center gap-2">
                                    <i class="fas fa-archive"></i>
                                    What happens when you archive a cadet?
                                </p>
                                <ul class="space-y-2 list-disc list-inside text-amber-700">
                                    <li>The cadet will be moved to the archive section</li>
                                    <li>They will no longer appear in the active cadet roster</li>
                                    <li>All associated records and logs are preserved</li>
                                    <li>You can restore or permanently delete archived cadets later</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="flex gap-4 pt-6 border-t border-gray-200">
                        <button type="button" 
                                onclick="closeDeleteModal()" 
                                class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                            <i class="fas fa-times"></i>
                            Cancel
                        </button>
                        <button type="submit" 
                                class="flex-1 px-6 py-4 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-xl hover:from-red-700 hover:to-red-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl">
                            <i class="fas fa-archive"></i>
                            Archive Cadet
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
   <!-- Reset Password Modal -->
<div id="resetPasswordModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
            <div class="bg-gradient-to-r from-blue-900 to-blue-800 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                            <i class="fas fa-key text-white text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-white">Reset Cadet Password</h3>
                            <p class="text-blue-100 text-sm mt-1">Update password for <span id="resetUsername" class="font-semibold text-white"></span></p>
                        </div>
                    </div>
                    <button onclick="closeResetPasswordModal()" class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-8">
                <form id="resetPasswordForm" method="POST" class="space-y-6" onsubmit="return false;">
                    <input type="hidden" name="id" id="resetId">
                    <input type="hidden" name="reset_password" value="1">
                    
                    <!-- New Password Field -->
                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fas fa-lock text-blue-600 mr-2"></i>
                            New Password
                        </label>
                        <div class="relative">
                            <input type="password" 
                                   name="new_password" 
                                   id="newPassword" 
                                   required 
                                   class="w-full px-5 py-4 text-base border-2 border-gray-200 rounded-xl focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200 pr-14"
                                   placeholder="Enter new password"
                                   oninput="validatePassword()">
                            <button type="button" 
                                    class="absolute right-4 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600 focus:outline-none"
                                    onclick="togglePasswordVisibility('newPassword', 'newPasswordToggle')">
                                <i id="newPasswordToggle" class="fas fa-eye text-lg"></i>
                            </button>
                        </div>
                        
                        <!-- Password Requirements -->
                        <div class="mt-4 p-5 bg-gray-50 rounded-xl border border-gray-200" id="passwordRequirements">
                            <p class="text-sm font-semibold text-gray-700 mb-3 flex items-center">
                                <i class="fas fa-shield-alt text-blue-600 mr-2"></i>
                                Password Requirements
                            </p>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div class="flex items-center text-sm" id="reqLength">
                                    <i class="fas fa-times text-red-500 mr-3 text-base"></i>
                                    <span class="text-gray-600">Minimum 8 characters</span>
                                </div>
                                <div class="flex items-center text-sm" id="reqUppercase">
                                    <i class="fas fa-times text-red-500 mr-3 text-base"></i>
                                    <span class="text-gray-600">At least 1 uppercase letter</span>
                                </div>
                                <div class="flex items-center text-sm" id="reqLowercase">
                                    <i class="fas fa-times text-red-500 mr-3 text-base"></i>
                                    <span class="text-gray-600">At least 1 lowercase letter</span>
                                </div>
                                <div class="flex items-center text-sm" id="reqNumber">
                                    <i class="fas fa-times text-red-500 mr-3 text-base"></i>
                                    <span class="text-gray-600">At least 1 number</span>
                                </div>
                                <div class="flex items-center text-sm md:col-span-2" id="reqSpecial">
                                    <i class="fas fa-times text-red-500 mr-3 text-base"></i>
                                    <span class="text-gray-600">At least 1 special character (!@#$%^&*)</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Confirm Password Field -->
                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fas fa-check-circle text-blue-600 mr-2"></i>
                            Confirm Password
                        </label>
                        <div class="relative">
                            <input type="password" 
                                   name="confirm_password" 
                                   id="confirmPassword" 
                                   required
                                   class="w-full px-5 py-4 text-base border-2 border-gray-200 rounded-xl focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200 pr-14"
                                   placeholder="Confirm new password"
                                   oninput="validatePasswordMatch()">
                            <button type="button" 
                                    class="absolute right-4 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600 focus:outline-none"
                                    onclick="togglePasswordVisibility('confirmPassword', 'confirmPasswordToggle')">
                                <i id="confirmPasswordToggle" class="fas fa-eye text-lg"></i>
                            </button>
                        </div>
                        
                        <!-- Password Match Indicator -->
                        <div class="mt-3" id="passwordMatch">
                            <div class="flex items-center text-sm bg-red-50 p-3 rounded-lg border border-red-200">
                                <i class="fas fa-times text-red-500 mr-3 text-base"></i>
                                <span class="text-red-700">Passwords must match</span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Security Notice -->
                    <div class="mt-6 p-4 bg-blue-50 rounded-xl border border-blue-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-shield-alt text-blue-600 text-lg mt-0.5"></i>
                            <div class="text-sm text-blue-800">
                                <p class="font-semibold mb-1">Security Notice</p>
                                <p>The cadet will be notified of this password change and will need to use the new password on their next login attempt.</p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="flex gap-4 pt-6 border-t border-gray-200">
                        <button type="button" 
                                onclick="closeResetPasswordModal()" 
                                class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                            <i class="fas fa-times"></i>
                            Cancel
                        </button>
                        <button type="submit" 
                                id="submitPasswordBtn"
                                class="flex-1 px-6 py-4 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl hover:from-blue-700 hover:to-blue-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 opacity-50 cursor-not-allowed shadow-lg hover:shadow-xl" 
                                disabled>
                            <i class="fas fa-key"></i>
                            Reset Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
    
 <!-- Update Status Modal -->
<div id="updateStatusModal" class="fixed inset-0 modal-overlay status-modal-overlay overflow-y-auto h-full w-full hidden z-50">
    <div class="relative mx-auto p-5 w-full max-w-2xl modal-content">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
            <div class="bg-gradient-to-r from-blue-600 to-blue-700 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                            <i class="fas fa-user-check text-white text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-white">Update Cadet Status</h3>
                            <p class="text-blue-100 text-sm mt-1">Change status for <span id="statusUsername" class="font-semibold text-white"></span></p>
                        </div>
                    </div>
                    <button onclick="closeUpdateStatusModal()" class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-8">
                <div class="text-center mb-6">
                    <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-blue-50 mb-4 border-4 border-blue-100">
                        <i class="fas fa-user-graduate text-blue-600 text-3xl"></i>
                    </div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-3">
                        Change Cadet Account Status
                    </h4>
                    <p class="text-gray-600 text-sm max-w-md mx-auto">
                        Update the cadet's account status to control their access and participation. Status changes will take effect immediately.
                    </p>
                </div>
                
                <form id="updateStatusForm" method="POST" class="space-y-6">
                    <input type="hidden" name="id" id="statusId">
                    <input type="hidden" name="update_cadet_status" value="1">
                    
                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fas fa-toggle-on text-blue-600 mr-2"></i>
                            New Status <span class="text-red-500">*</span>
                        </label>
                        <select name="status" required class="w-full px-5 py-4 text-base border-2 border-gray-200 rounded-xl focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200 appearance-none bg-white" id="statusSelect" style="background-image: url('data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 fill=%22none%22 viewBox=%220 0 24 24%22 stroke=%22%234a5568%22><path stroke-linecap=%22round%22 stroke-linejoin=%22round%22 stroke-width=%222%22 d=%22M19 9l-7 7-7-7%22></path></svg>'); background-repeat: no-repeat; background-position: right 1rem center; background-size: 1.5rem;">
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="denied">Denied</option>
                        </select>
                        <p class="text-xs text-gray-500 mt-2 flex items-center gap-1">
                            <i class="fas fa-info-circle"></i>
                            Select the new status for this cadet account
                        </p>
                    </div>
                    
                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fas fa-pen text-blue-600 mr-2"></i>
                            Reason for Status Change <span class="text-gray-400 font-normal">(Optional)</span>
                        </label>
                        <textarea name="status_reason" 
                                  class="w-full px-5 py-4 text-base border-2 border-gray-200 rounded-xl focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200"
                                  rows="4"
                                  placeholder="Provide a reason for changing the cadet's status..."></textarea>
                        <p class="text-xs text-gray-500 mt-2 flex items-center gap-1">
                            <i class="fas fa-info-circle"></i>
                            This reason will be logged for audit purposes
                        </p>
                    </div>
                    <!-- Action Buttons -->
                    <div class="flex gap-4 pt-6 border-t border-gray-200">
                        <button type="button" 
                                onclick="closeUpdateStatusModal()" 
                                class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                            <i class="fas fa-times"></i>
                            Cancel
                        </button>
                        <button type="submit" 
                                class="flex-1 px-6 py-4 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl hover:from-blue-700 hover:to-blue-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl">
                            <i class="fas fa-save"></i>
                            Update Status
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
    
    <!-- Bulk Status Update Modal -->
    <div id="bulkStatusModal" class="fixed inset-0 modal-overlay status-modal-overlay overflow-y-auto h-full w-full hidden z-50">
        <div class="relative mx-auto p-5 w-full max-w-2xl modal-content">
            <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
                <div id="bulkStatusHeader" class="bulk-modal-header bg-gradient-to-r from-blue-600 to-blue-700 px-8 py-6">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-4">
                            <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                                <i class="fas fa-tasks text-white text-2xl"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-white">Bulk Status Update</h3>
                                <p class="text-blue-100 text-sm mt-1">
                                    Apply status to <span id="bulkHeaderCount" class="font-semibold text-white"></span> selected cadets
                                </p>
                            </div>
                        </div>
                        <button onclick="closeBulkStatusModal()" class="text-white/80 hover:text-white transition-colors">
                            <i class="fas fa-times text-xl"></i>
                        </button>
                    </div>
                </div>
                
                <div class="p-8">
                    <div class="text-center mb-6">
                        <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-blue-50 mb-4 border-4 border-blue-100">
                            <i class="fas fa-clipboard-check text-blue-600 text-3xl"></i>
                        </div>
                        <h4 class="text-lg font-semibold text-gray-900 mb-2">Confirm Bulk Status Change</h4>
                        <p class="text-sm text-gray-600 max-w-md mx-auto">
                            Review the details below before updating the selected cadets.
                        </p>
                    </div>
                    
                    <form id="bulkStatusForm" method="POST" class="space-y-6">
                        <div id="bulkSelectedIdsContainer"></div>
                        <input type="hidden" name="bulk_status" id="bulkStatus" value="">
                        <input type="hidden" name="bulk_update_status" value="1">
                        
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                New Status
                            </label>
                            <div class="flex items-center gap-3 p-4 bg-gray-50 rounded-xl border border-gray-200">
                                <span id="bulkStatusDisplay" class="status-badge"></span>
                                <span class="text-sm font-semibold text-gray-800" id="bulkStatusText"></span>
                            </div>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                <i class="fas fa-pen text-blue-600 mr-2"></i>
                                Reason for Bulk Status Change <span class="text-gray-400 font-normal">(Optional)</span>
                            </label>
                            <textarea name="bulk_status_reason" 
                                      class="w-full px-5 py-4 text-base border-2 border-gray-200 rounded-xl focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200"
                                      rows="3"
                                      placeholder="Provide a reason for this bulk status update..."></textarea>
                        </div>
                        
                        <div class="mt-2 p-5 bg-amber-50 rounded-xl border border-amber-200">
                            <div class="flex items-start gap-3">
                                <i class="fas fa-exclamation-triangle text-amber-600 text-lg mt-0.5"></i>
                                <div class="text-sm text-amber-800">
                                    <p class="font-semibold mb-2 flex items-center gap-2">
                                        <i class="fas fa-info-circle"></i>
                                        Please confirm
                                    </p>
                                    <p>This will update the status of <span id="bulkConfirmCount" class="font-bold"></span> cadet(s) to <span id="bulkConfirmStatus" class="font-bold"></span>.</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="flex gap-4 pt-6 border-t border-gray-200">
                            <button type="button" onclick="closeBulkStatusModal()" 
                                    class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                                <i class="fas fa-times"></i>
                                Cancel
                            </button>
                            <button type="submit" 
                                    id="bulkApplyBtn"
                                    class="bulk-apply-btn flex-1 px-6 py-4 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl transition-colors font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl hover:from-blue-700 hover:to-blue-800">
                                <i class="fas fa-check-circle"></i>
                                Apply Status
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- JavaScript -->
    <script>
        // Bulk selection variables
        let selectedCadets = new Set();
        let bulkActionStatus = '';

        // Auto-filter functionality
        let searchTimeout;
        let filterTimeout;
        const resetPasswordVisibilityState = {
            newPassword: false,
            confirmPassword: false
        };

        function setPasswordVisibility(inputId, iconId, isVisible) {
            const passwordInput = document.getElementById(inputId);
            const eyeIcon = document.getElementById(iconId);
            if (!passwordInput || !eyeIcon || !eyeIcon.parentElement) {
                return;
            }

            passwordInput.type = isVisible ? 'text' : 'password';
            eyeIcon.className = isVisible ? 'fas fa-eye-slash' : 'fas fa-eye';
            eyeIcon.parentElement.classList.toggle('text-blue-600', isVisible);
        }

        // Toggle password visibility function
        function togglePasswordVisibility(inputId, iconId) {
            const passwordInput = document.getElementById(inputId);
            const eyeIcon = document.getElementById(iconId);
            if (!passwordInput || !eyeIcon) {
                return;
            }
            
            const nextVisible = passwordInput.type === 'password';
            setPasswordVisibility(inputId, iconId, nextVisible);

            if (Object.prototype.hasOwnProperty.call(resetPasswordVisibilityState, inputId)) {
                resetPasswordVisibilityState[inputId] = nextVisible;
            }
        }
        
        // Password validation functions
        function validatePassword() {
            const password = document.getElementById('newPassword').value;
            const requirements = document.getElementById('passwordRequirements');
            
            // Check each requirement
            const hasLength = password.length >= 8;
            const hasUppercase = /[A-Z]/.test(password);
            const hasLowercase = /[a-z]/.test(password);
            const hasNumber = /[0-9]/.test(password);
            const hasSpecial = /[!@#$%^&*]/.test(password);
            
            // Update requirement indicators
            updateRequirement('reqLength', hasLength);
            updateRequirement('reqUppercase', hasUppercase);
            updateRequirement('reqLowercase', hasLowercase);
            updateRequirement('reqNumber', hasNumber);
            updateRequirement('reqSpecial', hasSpecial);
            
            // Validate password match if confirm password is filled
            if (document.getElementById('confirmPassword').value) {
                validatePasswordMatch();
            }
            
            // Enable/disable submit button based on all requirements
            updateSubmitButton();
        }
        
        function validatePasswordMatch() {
            const password = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            const matchElement = document.getElementById('passwordMatch');
            
            const passwordsMatch = password === confirmPassword && password.length > 0;
            
            if (confirmPassword.length === 0) {
                matchElement.innerHTML = `
                    <div class="flex items-center text-xs">
                        <i class="fas fa-times text-red-500 mr-2"></i>
                        <span class="text-gray-600">Passwords must match</span>
                    </div>`;
            } else if (passwordsMatch) {
                matchElement.innerHTML = `
                    <div class="flex items-center text-xs">
                        <i class="fas fa-check text-green-500 mr-2"></i>
                        <span class="text-green-600">Passwords match</span>
                    </div>`;
            } else {
                matchElement.innerHTML = `
                    <div class="flex items-center text-xs">
                        <i class="fas fa-times text-red-500 mr-2"></i>
                        <span class="text-red-600">Passwords do not match</span>
                    </div>`;
            }
            
            updateSubmitButton();
        }
        
        function updateRequirement(elementId, isValid) {
            const element = document.getElementById(elementId);
            const icon = element.querySelector('i');
            const text = element.querySelector('span');
            
            if (isValid) {
                icon.className = 'fas fa-check text-green-500 mr-2';
                text.className = 'text-green-600';
            } else {
                icon.className = 'fas fa-times text-red-500 mr-2';
                text.className = 'text-gray-600';
            }
        }

        // Add this to your existing JavaScript section
        function setPasswordVisibility(inputId, iconId, isVisible) {
            const passwordInput = document.getElementById(inputId);
            const eyeIcon = document.getElementById(iconId);
            if (!passwordInput || !eyeIcon || !eyeIcon.parentElement) {
                return;
            }

            passwordInput.type = isVisible ? 'text' : 'password';
            eyeIcon.className = isVisible ? 'fas fa-eye-slash text-lg' : 'fas fa-eye text-lg';
            eyeIcon.parentElement.classList.toggle('text-blue-600', isVisible);
        }

        // Toggle password visibility function (updated for larger icons)
        function togglePasswordVisibility(inputId, iconId) {
            const passwordInput = document.getElementById(inputId);
            const eyeIcon = document.getElementById(iconId);
            if (!passwordInput || !eyeIcon) {
                return;
            }
            
            const nextVisible = passwordInput.type === 'password';
            setPasswordVisibility(inputId, iconId, nextVisible);

            if (Object.prototype.hasOwnProperty.call(resetPasswordVisibilityState, inputId)) {
                resetPasswordVisibilityState[inputId] = nextVisible;
            }
        }
        
        function updateSubmitButton() {
            const password = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            const submitBtn = document.getElementById('submitPasswordBtn');
            
            // Check all requirements
            const hasLength = password.length >= 8;
            const hasUppercase = /[A-Z]/.test(password);
            const hasLowercase = /[a-z]/.test(password);
            const hasNumber = /[0-9]/.test(password);
            const hasSpecial = /[!@#$%^&*]/.test(password);
            const passwordsMatch = password === confirmPassword;
            
            const allValid = hasLength && hasUppercase && hasLowercase && 
                           hasNumber && hasSpecial && passwordsMatch;
            
            if (allValid) {
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                submitBtn.classList.add('hover:opacity-90');
            } else {
                submitBtn.disabled = true;
                submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
                submitBtn.classList.remove('hover:opacity-90');
            }
        }
        
        // Updated validatePasswordForm function
        function validatePasswordForm(event) {
            // Always prevent default form submission first
            if (event) {
                event.preventDefault();
                event.stopPropagation(); // Add this to prevent event bubbling
            }
            
            const password = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            
            // Final validation before submission
            const hasLength = password.length >= 8;
            const hasUppercase = /[A-Z]/.test(password);
            const hasLowercase = /[a-z]/.test(password);
            const hasNumber = /[0-9]/.test(password);
            const hasSpecial = /[!@#$%^&*]/.test(password);
            const passwordsMatch = password === confirmPassword;
            
            let errorMessage = '';
            
            if (!hasLength) {
                errorMessage = 'Password must be at least 8 characters long.';
            } else if (!hasUppercase) {
                errorMessage = 'Password must contain at least one uppercase letter.';
            } else if (!hasLowercase) {
                errorMessage = 'Password must contain at least one lowercase letter.';
            } else if (!hasNumber) {
                errorMessage = 'Password must contain at least one number.';
            } else if (!hasSpecial) {
                errorMessage = 'Password must contain at least one special character (!@#$%^&*).';
            } else if (!passwordsMatch) {
                errorMessage = 'Passwords do not match.';
            }
            
            if (errorMessage) {
                // Show error toast instead of alert
                showToast(errorMessage, 'error');
                return false;
            }
            
            // If all validations pass, submit the form programmatically
            document.getElementById('resetPasswordForm').submit();
            return true;
        }
        
        // Reset password modal functions
        function showResetPasswordModal(id, email) {
            document.getElementById('resetId').value = id;
            document.getElementById('resetUsername').textContent = email;
            document.getElementById('resetPasswordModal').classList.remove('hidden');
            setPasswordVisibility('newPassword', 'newPasswordToggle', !!resetPasswordVisibilityState.newPassword);
            setPasswordVisibility('confirmPassword', 'confirmPasswordToggle', !!resetPasswordVisibilityState.confirmPassword);
        }
        
        function closeResetPasswordModal() {
            document.getElementById('resetPasswordModal').classList.add('hidden');
            document.getElementById('resetPasswordForm').reset();
            setPasswordVisibility('newPassword', 'newPasswordToggle', !!resetPasswordVisibilityState.newPassword);
            setPasswordVisibility('confirmPassword', 'confirmPasswordToggle', !!resetPasswordVisibilityState.confirmPassword);
            
            // Reset validation indicators
            const requirements = ['reqLength', 'reqUppercase', 'reqLowercase', 'reqNumber', 'reqSpecial'];
            requirements.forEach(id => {
                const element = document.getElementById(id);
                const icon = element.querySelector('i');
                const text = element.querySelector('span');
                icon.className = 'fas fa-times text-red-500 mr-2';
                text.className = 'text-gray-600';
            });
            
            // Reset password match indicator
            document.getElementById('passwordMatch').innerHTML = `
                <div class="flex items-center text-xs">
                    <i class="fas fa-times text-red-500 mr-2"></i>
                    <span class="text-gray-600">Passwords must match</span>
                </div>`;
            
            // Reset submit button
            const submitBtn = document.getElementById('submitPasswordBtn');
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
            submitBtn.classList.remove('hover:opacity-90');
        }

        // Bulk selection functions
        function updateBulkSelection() {
            const checkboxes = document.querySelectorAll('.cadet-checkbox:checked');
            const allCheckboxes = document.querySelectorAll('.cadet-checkbox');
            const selectAllCheckbox = document.getElementById('selectAllCheckbox');
            selectedCadets.clear();
            
            checkboxes.forEach(checkbox => {
                selectedCadets.add(checkbox.value);
            });

            if (selectAllCheckbox) {
                selectAllCheckbox.checked = allCheckboxes.length > 0 && checkboxes.length === allCheckboxes.length;
                selectAllCheckbox.indeterminate = checkboxes.length > 0 && checkboxes.length < allCheckboxes.length;
            }
            
            updateBulkActionsBar();
        }

        function toggleAllCheckboxes() {
            const selectAll = document.getElementById('selectAllCheckbox');
            const checkboxes = document.querySelectorAll('.cadet-checkbox');
            
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll.checked;
            });
            
            updateBulkSelection();
        }

        function selectAll() {
            const checkboxes = document.querySelectorAll('.cadet-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = true;
            });
            document.getElementById('selectAllCheckbox').checked = true;
            document.getElementById('selectAllCheckbox').indeterminate = false;
            updateBulkSelection();
        }

        function clearSelection() {
            const checkboxes = document.querySelectorAll('.cadet-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = false;
            });
            document.getElementById('selectAllCheckbox').checked = false;
            document.getElementById('selectAllCheckbox').indeterminate = false;
            selectedCadets.clear();
            updateBulkActionsBar();
        }

        function updateBulkActionsBar() {
            const bulkBar = document.getElementById('bulkActionsBar');
            const selectedCount = document.getElementById('selectedCount');
            const count = selectedCadets.size;
            
            if (count > 0) {
                bulkBar.classList.remove('hidden');
                selectedCount.textContent = count;
            } else {
                bulkBar.classList.add('hidden');
            }
        }

        function populateBulkSelectedIds() {
            const selectedIdsContainer = document.getElementById('bulkSelectedIdsContainer');
            selectedIdsContainer.innerHTML = '';

            selectedCadets.forEach(id => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'selected_ids[]';
                input.value = id;
                selectedIdsContainer.appendChild(input);
            });
        }

        function showBulkStatusModal(status) {
            if (selectedCadets.size === 0) {
                showToast('Please select at least one cadet.', 'error');
                return;
            }
            
            bulkActionStatus = status;
            populateBulkSelectedIds();
            document.getElementById('bulkStatus').value = status;
            
            // Update modal content
            const headerCount = document.getElementById('bulkHeaderCount');
            if (headerCount) headerCount.textContent = selectedCadets.size;
            const selectedCount = document.getElementById('bulkSelectedCount');
            if (selectedCount) selectedCount.textContent = selectedCadets.size;
            document.getElementById('bulkConfirmCount').textContent = selectedCadets.size;
            
            const statusDisplay = document.getElementById('bulkStatusDisplay');
            const statusText = document.getElementById('bulkStatusText');
            const confirmStatus = document.getElementById('bulkConfirmStatus');
            const bulkHeader = document.getElementById('bulkStatusHeader');
            const bulkApplyBtn = document.getElementById('bulkApplyBtn');
            
            const removeTheme = (el) => {
                if (!el) return;
                el.classList.remove('pending', 'approved', 'denied');
            };
            
            const applyTheme = (el, theme) => {
                if (!el) return;
                removeTheme(el);
                el.classList.add(theme);
            };
            
            statusDisplay.className = 'status-badge status-' + status;
            
            switch(status) {
                case 'pending':
                    statusDisplay.innerHTML = '<i class="fas fa-clock"></i> Pending';
                    statusText.textContent = 'Pending';
                    confirmStatus.textContent = 'PENDING';
                    applyTheme(bulkHeader, 'pending');
                    applyTheme(bulkApplyBtn, 'pending');
                    break;
                case 'approved':
                    statusDisplay.innerHTML = '<i class="fas fa-check-circle"></i> Approved';
                    statusText.textContent = 'Approved';
                    confirmStatus.textContent = 'APPROVED';
                    applyTheme(bulkHeader, 'approved');
                    applyTheme(bulkApplyBtn, 'approved');
                    break;
                case 'denied':
                    statusDisplay.innerHTML = '<i class="fas fa-times-circle"></i> Denied';
                    statusText.textContent = 'Denied';
                    confirmStatus.textContent = 'DENIED';
                    applyTheme(bulkHeader, 'denied');
                    applyTheme(bulkApplyBtn, 'denied');
                    break;
            }
            
            document.getElementById('bulkStatusModal').classList.remove('hidden');
        }

        function closeBulkStatusModal() {
            document.getElementById('bulkStatusModal').classList.add('hidden');
            document.getElementById('bulkStatusForm').reset();
            document.getElementById('bulkSelectedIdsContainer').innerHTML = '';
        }

        // Toast notification functions
        function showToast(message, type = 'success') {
            const toastContainer = document.getElementById('toastContainer');
            const toastId = 'toast-' + Date.now();
            
            const icons = {
                success: 'fa-check-circle',
                error: 'fa-exclamation-circle',
                info: 'fa-info-circle'
            };
            
            const toastHTML = `
                <div id="${toastId}" class="toast toast-${type}">
                    <div class="toast-icon text-xl">
                        <i class="fas ${icons[type]}"></i>
                    </div>
                    <div class="toast-content text-sm font-medium">
                        ${message}
                    </div>
                    <button class="toast-close" onclick="closeToast('${toastId}')">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;
            
            toastContainer.insertAdjacentHTML('beforeend', toastHTML);
            
            const toast = document.getElementById(toastId);
            setTimeout(() => {
                toast.classList.add('show');
            }, 10);
            
            setTimeout(() => {
                closeToast(toastId);
            }, 5000);
        }
        
        function closeToast(toastId) {
            const toast = document.getElementById(toastId);
            if (toast) {
                toast.classList.remove('show');
                setTimeout(() => {
                    toast.remove();
                }, 300);
            }
        }

        // Apply filters function
        function applyFilters() {
            const searchInput = document.getElementById('searchInput');
            const platoonFilter = document.getElementById('platoonFilter');
            const companyFilter = document.getElementById('companyFilter');
            const statusFilter = document.getElementById('statusFilter');
            
            let params = new URLSearchParams(window.location.search);
            
            // Update search parameter
            if (searchInput && searchInput.value.trim()) {
                params.set('search', searchInput.value.trim());
            } else {
                params.delete('search');
            }
            
            // Update platoon parameter
            if (platoonFilter && platoonFilter.value) {
                params.set('platoon', platoonFilter.value);
            } else {
                params.delete('platoon');
            }
            
            // Update company parameter
            if (companyFilter && companyFilter.value) {
                params.set('company', companyFilter.value);
            } else {
                params.delete('company');
            }
            
            // Update status parameter
            if (statusFilter && statusFilter.value) {
                params.set('status', statusFilter.value);
            } else {
                params.delete('status');
            }
            
            // Reset to page 1 when filtering
            params.set('page', '1');
            
            // Update URL without full page reload
            const newUrl = 'cadets.php?' + params.toString();
            window.history.replaceState({}, '', newUrl);
            
            // Reload the page to apply filters
            window.location.href = newUrl;
        }

        function debounceSearch() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(applyFilters, 500);
        }

        function debounceFilter() {
            clearTimeout(filterTimeout);
            filterTimeout = setTimeout(applyFilters, 300);
        }
        
        // Delete modal function
        function confirmDelete(id, name) {
            document.getElementById('deleteId').value = id;
            document.getElementById('deleteMessage').innerHTML = 
                `Are you sure you want to archive <strong>${name}</strong>?`;
            document.getElementById('deleteModal').classList.remove('hidden');
        }
        
        function closeDeleteModal() {
            document.getElementById('deleteModal').classList.add('hidden');
            document.getElementById('deleteForm').reset();
        }
        
        // Update status modal functions
        function showUpdateStatusModal(id, name, currentStatus) {
            document.getElementById('statusId').value = id;
            document.getElementById('statusUsername').textContent = name;
            document.getElementById('statusSelect').value = currentStatus;
            document.getElementById('updateStatusModal').classList.remove('hidden');
        }
        
        function closeUpdateStatusModal() {
            document.getElementById('updateStatusModal').classList.add('hidden');
            document.getElementById('updateStatusForm').reset();
        }
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            const deleteModal = document.getElementById('deleteModal');
            const resetModal = document.getElementById('resetPasswordModal');
            const statusModal = document.getElementById('updateStatusModal');
            const bulkModal = document.getElementById('bulkStatusModal');
            
            if (event.target == deleteModal) {
                closeDeleteModal();
            }
            if (event.target == resetModal) {
                closeResetPasswordModal();
            }
            if (event.target == statusModal) {
                closeUpdateStatusModal();
            }
            if (event.target == bulkModal) {
                closeBulkStatusModal();
            }
        }
        
        // Add event listener to handle form submission
        document.addEventListener('DOMContentLoaded', function() {
            // Validation for cadet form fields
            const cadetEmail = document.getElementById('cadetEmail');
            const cadetFirstName = document.getElementById('cadetFirstName');
            const cadetLastName = document.getElementById('cadetLastName');
            const cadetMiddleName = document.getElementById('cadetMiddleName');
            const cadetCpNumber = document.getElementById('cadetCpNumber');

            // Email validation
            if (cadetEmail) {
                cadetEmail.addEventListener('blur', function() {
                    const errorMsg = document.getElementById('email-error');
                    if (!this.value.endsWith('@bisu.edu.ph')) {
                        errorMsg.classList.remove('hidden');
                        this.classList.add('border-red-500');
                    } else {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
                cadetEmail.addEventListener('input', function() {
                    const errorMsg = document.getElementById('email-error');
                    if (this.value.endsWith('@bisu.edu.ph')) {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
            }

            // First name validation
            if (cadetFirstName) {
                cadetFirstName.addEventListener('blur', function() {
                    const errorMsg = document.getElementById('first-name-error');
                    if (!/^[a-zA-Z\s]+$/.test(this.value) && this.value !== '') {
                        errorMsg.classList.remove('hidden');
                        this.classList.add('border-red-500');
                    } else {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
                cadetFirstName.addEventListener('input', function() {
                    const errorMsg = document.getElementById('first-name-error');
                    if (/^[a-zA-Z\s]+$/.test(this.value) || this.value === '') {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
            }

            // Last name validation
            if (cadetLastName) {
                cadetLastName.addEventListener('blur', function() {
                    const errorMsg = document.getElementById('last-name-error');
                    if (!/^[a-zA-Z\s]+$/.test(this.value) && this.value !== '') {
                        errorMsg.classList.remove('hidden');
                        this.classList.add('border-red-500');
                    } else {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
                cadetLastName.addEventListener('input', function() {
                    const errorMsg = document.getElementById('last-name-error');
                    if (/^[a-zA-Z\s]+$/.test(this.value) || this.value === '') {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
            }

            // Middle name validation
            if (cadetMiddleName) {
                cadetMiddleName.addEventListener('blur', function() {
                    const errorMsg = document.getElementById('middle-name-error');
                    if (!/^[a-zA-Z\s]*$/.test(this.value)) {
                        errorMsg.classList.remove('hidden');
                        this.classList.add('border-red-500');
                    } else {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
                cadetMiddleName.addEventListener('input', function() {
                    const errorMsg = document.getElementById('middle-name-error');
                    if (/^[a-zA-Z\s]*$/.test(this.value)) {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
            }

            // Contact number validation
            if (cadetCpNumber) {
                cadetCpNumber.addEventListener('blur', function() {
                    const errorMsg = document.getElementById('cp-number-error');
                    if (!/^[0-9]*$/.test(this.value)) {
                        errorMsg.classList.remove('hidden');
                        this.classList.add('border-red-500');
                    } else {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
                cadetCpNumber.addEventListener('input', function() {
                    const errorMsg = document.getElementById('cp-number-error');
                    if (/^[0-9]*$/.test(this.value)) {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
            }

            // Mother's name validation
            const cadetMothersName = document.getElementById('cadetMothersName');
            if (cadetMothersName) {
                cadetMothersName.addEventListener('blur', function() {
                    const errorMsg = document.getElementById('mothers-name-error');
                    if (!/^[a-zA-Z\s]+$/.test(this.value) && this.value !== '') {
                        errorMsg.classList.remove('hidden');
                        this.classList.add('border-red-500');
                    } else {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
                cadetMothersName.addEventListener('input', function() {
                    const errorMsg = document.getElementById('mothers-name-error');
                    if (/^[a-zA-Z\s]+$/.test(this.value) || this.value === '') {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
            }

            // Father's name validation
            const cadetFathersName = document.getElementById('cadetFathersName');
            if (cadetFathersName) {
                cadetFathersName.addEventListener('blur', function() {
                    const errorMsg = document.getElementById('fathers-name-error');
                    if (!/^[a-zA-Z\s]+$/.test(this.value) && this.value !== '') {
                        errorMsg.classList.remove('hidden');
                        this.classList.add('border-red-500');
                    } else {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
                cadetFathersName.addEventListener('input', function() {
                    const errorMsg = document.getElementById('fathers-name-error');
                    if (/^[a-zA-Z\s]+$/.test(this.value) || this.value === '') {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
            }

            // Emergency contact name validation
            const cadetEmergencyName = document.getElementById('cadetEmergencyName');
            if (cadetEmergencyName) {
                cadetEmergencyName.addEventListener('blur', function() {
                    const errorMsg = document.getElementById('emergency-name-error');
                    if (!/^[a-zA-Z\s]*$/.test(this.value)) {
                        errorMsg.classList.remove('hidden');
                        this.classList.add('border-red-500');
                    } else {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
                cadetEmergencyName.addEventListener('input', function() {
                    const errorMsg = document.getElementById('emergency-name-error');
                    if (/^[a-zA-Z\s]*$/.test(this.value)) {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
            }

            // Emergency contact number validation
            const cadetEmergencyCp = document.getElementById('cadetEmergencyCp');
            if (cadetEmergencyCp) {
                cadetEmergencyCp.addEventListener('blur', function() {
                    const errorMsg = document.getElementById('emergency-cp-error');
                    if (!/^[0-9]*$/.test(this.value)) {
                        errorMsg.classList.remove('hidden');
                        this.classList.add('border-red-500');
                    } else {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
                cadetEmergencyCp.addEventListener('input', function() {
                    const errorMsg = document.getElementById('emergency-cp-error');
                    if (/^[0-9]*$/.test(this.value)) {
                        errorMsg.classList.add('hidden');
                        this.classList.remove('border-red-500');
                    }
                });
            }

            const resetPasswordForm = document.getElementById('resetPasswordForm');
            if (resetPasswordForm) {
                // Remove any existing event listeners to prevent duplicates
                resetPasswordForm.removeEventListener('submit', validatePasswordForm);
                // Add the event listener properly
                resetPasswordForm.addEventListener('submit', validatePasswordForm);
            }
            
            // Close modals when clicking outside
            window.onclick = function(event) {
                const deleteModal = document.getElementById('deleteModal');
                const resetModal = document.getElementById('resetPasswordModal');
                const statusModal = document.getElementById('updateStatusModal');
                const bulkModal = document.getElementById('bulkStatusModal');
                
                if (event.target == deleteModal) {
                    closeDeleteModal();
                }
                if (event.target == resetModal) {
                    closeResetPasswordModal();
                }
                if (event.target == statusModal) {
                    closeUpdateStatusModal();
                }
                if (event.target == bulkModal) {
                    closeBulkStatusModal();
                }
            }
            
            // Rest of your existing DOMContentLoaded code...
            const searchInput = document.getElementById('searchInput');
            const platoonFilter = document.getElementById('platoonFilter');
            const companyFilter = document.getElementById('companyFilter');
            const statusFilter = document.getElementById('statusFilter');
            
            // Add event listeners for automatic filtering
            if (searchInput) {
                searchInput.addEventListener('input', debounceSearch);
                searchInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        applyFilters();
                    }
                });
            }
            
            if (platoonFilter) {
                platoonFilter.addEventListener('change', debounceFilter);
            }
            
            if (companyFilter) {
                companyFilter.addEventListener('change', debounceFilter);
            }
            
            if (statusFilter) {
                statusFilter.addEventListener('change', debounceFilter);
            }
            
            // Add fade-in animation to table rows
            const tableRows = document.querySelectorAll('tbody tr');
            tableRows.forEach((row, index) => {
                row.style.animationDelay = `${index * 0.05}s`;
                row.classList.add('animate-fade-in');
            });

            // Make cadet rows clickable to open profile, while preserving buttons/inputs
            const clickableRows = document.querySelectorAll('.clickable-cadet-row');
            const interactiveSelectors = 'a, button, input, select, textarea, label';
            
            clickableRows.forEach((row) => {
                const targetUrl = row.dataset.profileUrl;
                if (!targetUrl) return;

                row.addEventListener('click', (event) => {
                    if (event.defaultPrevented) return;
                    if (event.target.closest(interactiveSelectors)) return;
                    
                    if (event.ctrlKey || event.metaKey) {
                        window.open(targetUrl, '_blank');
                    } else {
                        window.location.href = targetUrl;
                    }
                });
            });
            
            // Show success/error messages as toasts
            const successMessage = document.querySelector('.bg-green-50');
            const errorMessage = document.querySelector('.bg-red-50');
            
            if (successMessage) {
                const messageText = successMessage.querySelector('p').textContent;
                showToast(messageText, 'success');
                setTimeout(() => {
                    successMessage.remove();
                }, 3000);
            }
            
            if (errorMessage) {
                const messageText = errorMessage.querySelector('p').textContent;
                showToast(messageText, 'error');
                setTimeout(() => {
                    errorMessage.remove();
                }, 3000);
            }
            
            // Initialize bulk actions if there are selected items
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('bulk')) {
                // Clear selection when page loads with new filters
                clearSelection();
            }
        });
    </script>
</body>
</html>
