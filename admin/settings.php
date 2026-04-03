<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';

requireAdminLogin();
validateSessionTimeout();
checkAccountStatus();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = 'Settings';
$adminId = (int) ($_SESSION['admin_id'] ?? 0);

if ($adminId <= 0) {
    header('Location: ../login.php');
    exit();
}

if (empty($_SESSION['settings_csrf_token'])) {
    $_SESSION['settings_csrf_token'] = bin2hex(random_bytes(32));
}
$settingsCsrfToken = $_SESSION['settings_csrf_token'];

$flashSuccess = $_SESSION['settings_flash_success'] ?? '';
$flashError = $_SESSION['settings_flash_error'] ?? '';
$savedSidebarState = $_SESSION['settings_saved_sidebar_state'] ?? null;
unset(
    $_SESSION['settings_flash_success'],
    $_SESSION['settings_flash_error'],
    $_SESSION['settings_saved_sidebar_state']
);

$adminStmt = $pdo->prepare("
    SELECT id, username, email, full_name, role, account_status, created_at, last_login
    FROM admins
    WHERE id = ?
    LIMIT 1
");
$adminStmt->execute([$adminId]);
$currentAdmin = $adminStmt->fetch(PDO::FETCH_ASSOC);

if (!$currentAdmin) {
    $_SESSION['login_error'] = 'Unable to load your admin account.';
    header('Location: ../logout.php');
    exit();
}

$landingPages = adminSettingsLandingPages();
$timeoutOptions = [
    15 => '15 minutes',
    30 => '30 minutes',
    45 => '45 minutes',
    60 => '1 hour',
    90 => '1 hour 30 minutes',
    120 => '2 hours',
    180 => '3 hours',
    240 => '4 hours',
];

$errorMessage = $flashError;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $action = $_POST['settings_action'] ?? '';

    if (!hash_equals($settingsCsrfToken, $submittedToken)) {
        $errorMessage = 'Invalid request token. Refresh the page and try again.';
    } elseif ($action !== 'save_settings') {
        $errorMessage = 'Unsupported settings request.';
    } else {
        try {
            $savedSettings = saveAdminSettings($pdo, $adminId, [
                'landing_page' => $_POST['landing_page'] ?? '',
                'sidebar_collapsed' => isset($_POST['sidebar_collapsed']) ? 1 : 0,
                'dark_mode_enabled' => isset($_POST['dark_mode_enabled']) ? 1 : 0,
                'session_timeout_minutes' => $_POST['session_timeout_minutes'] ?? '',
                'notify_pending_admins' => isset($_POST['notify_pending_admins']) ? 1 : 0,
                'notify_pending_cadets' => isset($_POST['notify_pending_cadets']) ? 1 : 0,
                'notify_pending_excuses' => isset($_POST['notify_pending_excuses']) ? 1 : 0,
                'notify_events' => isset($_POST['notify_events']) ? 1 : 0,
                'notify_announcements' => isset($_POST['notify_announcements']) ? 1 : 0,
            ]);

            logActivity(
                'settings_updated',
                'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.'
            );

            $_SESSION['settings_flash_success'] = 'Settings saved successfully.';
            $_SESSION['settings_saved_sidebar_state'] = (int) $savedSettings['sidebar_collapsed'];
            header('Location: settings.php#preferences');
            exit();
        } catch (Throwable $e) {
            error_log('Settings save failed: ' . $e->getMessage());
            $errorMessage = 'Unable to save your settings right now.';
        }
    }
}

$adminSettings = getAdminSettings($pdo, $adminId, true);
$notificationCount = (int) $adminSettings['notify_pending_admins']
    + (int) $adminSettings['notify_pending_cadets']
    + (int) $adminSettings['notify_pending_excuses']
    + (int) $adminSettings['notify_events']
    + (int) $adminSettings['notify_announcements'];
$notificationsPaused = $notificationCount === 0;

$securityStmt = $pdo->prepare("
    SELECT
        MAX(CASE WHEN action = 'password_changed' THEN created_at END) AS last_password_change,
        COALESCE(SUM(CASE WHEN action = 'login' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END), 0) AS logins_last_30
    FROM admin_activity_logs
    WHERE admin_id = ?
");
$securityStmt->execute([$adminId]);
$securitySummary = $securityStmt->fetch(PDO::FETCH_ASSOC) ?: [
    'last_password_change' => null,
    'logins_last_30' => 0,
];

$statusClassMap = [
    'approved' => 'bg-emerald-100 text-emerald-700 border border-emerald-200',
    'pending' => 'bg-amber-100 text-amber-700 border border-amber-200',
    'denied' => 'bg-rose-100 text-rose-700 border border-rose-200',
];
$statusClass = $statusClassMap[$currentAdmin['account_status']] ?? 'bg-slate-100 text-slate-700 border border-slate-200';
$joinedLabel = !empty($currentAdmin['created_at']) ? date('F j, Y', strtotime($currentAdmin['created_at'])) : 'Unavailable';
$lastLoginLabel = !empty($currentAdmin['last_login']) ? date('M j, Y g:i A', strtotime($currentAdmin['last_login'])) : 'No login recorded';
$lastPasswordChangeLabel = !empty($securitySummary['last_password_change'])
    ? date('M j, Y g:i A', strtotime($securitySummary['last_password_change']))
    : 'No password change recorded';
$lastSettingsUpdateLabel = !empty($adminSettings['updated_at'])
    ? date('M j, Y g:i A', strtotime($adminSettings['updated_at']))
    : 'Using default settings';
$adminInitial = strtoupper(substr($currentAdmin['full_name'] ?: 'Admin', 0, 1));
$appearanceLabel = !empty($adminSettings['dark_mode_enabled']) ? 'Dark mode' : 'Light mode';
$appearanceDescription = !empty($adminSettings['dark_mode_enabled'])
    ? 'Deep navy with teal and cyan accents'
    : 'Bright slate surfaces with crisp blue depth';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings | ROTC Attendance System</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background:
                radial-gradient(circle at top left, rgba(14, 165, 233, 0.16), transparent 24%),
                radial-gradient(circle at top right, rgba(15, 118, 110, 0.16), transparent 24%),
                linear-gradient(180deg, #eef6ff 0%, #f8fafc 42%, #eef2ff 100%);
            color: #0f172a;
        }

        .panel {
            border: 1px solid rgba(148, 163, 184, 0.18);
            background: rgba(255, 255, 255, 0.9);
            box-shadow: 0 24px 60px -32px rgba(15, 23, 42, 0.24);
            backdrop-filter: blur(14px);
        }

        .hero {
            background: linear-gradient(135deg, rgba(7, 16, 28, 0.98) 0%, rgba(24, 58, 92, 0.96) 45%, rgba(15, 118, 110, 0.88) 100%);
            box-shadow: 0 30px 80px -40px rgba(15, 23, 42, 0.75);
        }

        .field-label {
            display: block;
            margin-bottom: 0.65rem;
            font-size: 0.82rem;
            font-weight: 700;
            color: #334155;
        }

        .field-input {
            width: 100%;
            border-radius: 16px;
            border: 1px solid rgba(148, 163, 184, 0.26);
            background: rgba(255, 255, 255, 0.96);
            padding: 0.95rem 1rem;
            font-size: 0.95rem;
            color: #0f172a;
        }

        .field-input:focus {
            outline: none;
            border-color: rgba(37, 99, 235, 0.45);
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.12);
        }

        .switch {
            position: relative;
            width: 3.5rem;
            height: 2rem;
            border-radius: 9999px;
            background: #cbd5e1;
            transition: background-color 0.2s ease;
        }

        .switch::after {
            content: '';
            position: absolute;
            top: 0.2rem;
            left: 0.2rem;
            width: 1.6rem;
            height: 1.6rem;
            border-radius: 9999px;
            background: #fff;
            box-shadow: 0 8px 20px -14px rgba(15, 23, 42, 0.75);
            transition: transform 0.2s ease;
        }

        .switch-input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .switch-input:checked + .switch {
            background: linear-gradient(135deg, #0f766e 0%, #2563eb 100%);
        }

        .switch-input:checked + .switch::after {
            transform: translateX(1.5rem);
        }

        .appearance-preview {
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(148, 163, 184, 0.18);
            border-radius: 24px;
            transition: transform 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease, opacity 0.25s ease;
        }

        .appearance-preview.is-active {
            transform: translateY(-2px);
            border-color: rgba(14, 165, 233, 0.34);
            box-shadow: 0 24px 60px -34px rgba(14, 165, 233, 0.34);
        }

        .appearance-preview.is-inactive {
            opacity: 0.72;
        }

        .appearance-preview.light-preview {
            background:
                radial-gradient(circle at top left, rgba(56, 189, 248, 0.18), transparent 34%),
                linear-gradient(180deg, #f8fbff 0%, #eef5ff 100%);
        }

        .appearance-preview.dark-preview {
            background:
                radial-gradient(circle at top left, rgba(45, 212, 191, 0.18), transparent 30%),
                linear-gradient(180deg, #08111d 0%, #0d1a2b 100%);
        }

        body.admin-theme-dark .appearance-preview.is-active {
            border-color: rgba(45, 212, 191, 0.34);
            box-shadow: 0 28px 70px -38px rgba(34, 211, 238, 0.28);
        }
    </style>
</head>
<body>
    <?php include 'dashboard_header.php'; ?>

    <div class="main-content ml-72 min-h-screen" id="mainContent">
        <?php include 'includes/dashboard_topbar.php'; ?>

        <main class="p-6 lg:p-8">
            <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <a href="dashboard.php" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-slate-800">
                        <i class="fas fa-arrow-left"></i>
                        Back to Dashboard
                    </a>
                    <p class="mt-3 text-sm font-semibold uppercase tracking-[0.24em] text-teal-700">Admin Preferences</p>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-sm text-slate-500">
                    <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-4 py-2 font-semibold text-slate-700">
                        <i class="fas fa-shield-halved text-emerald-600"></i>
                        <?php echo ucfirst($currentAdmin['role']); ?>
                    </span>
                    <span class="inline-flex items-center gap-2 rounded-full px-4 py-2 font-semibold <?php echo $statusClass; ?>">
                        <i class="fas fa-circle-check"></i>
                        <?php echo ucfirst($currentAdmin['account_status']); ?>
                    </span>
                </div>
            </div>

            <?php if ($flashSuccess): ?>
            <div class="mb-6 rounded-3xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-emerald-800 shadow-sm" id="settingsFlashMessage">
                <div class="flex items-start gap-3">
                    <i class="fas fa-circle-check mt-0.5 text-emerald-600"></i>
                    <div>
                        <p class="font-semibold">Settings updated</p>
                        <p class="text-sm text-emerald-700"><?php echo htmlspecialchars($flashSuccess); ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($errorMessage): ?>
            <div class="mb-6 rounded-3xl border border-rose-200 bg-rose-50 px-5 py-4 text-rose-800 shadow-sm">
                <div class="flex items-start gap-3">
                    <i class="fas fa-circle-exclamation mt-0.5 text-rose-600"></i>
                    <div>
                        <p class="font-semibold">Settings could not be saved</p>
                        <p class="text-sm text-rose-700"><?php echo htmlspecialchars($errorMessage); ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <section class="hero relative overflow-hidden rounded-[32px] px-6 py-8 text-white lg:px-10 lg:py-10">
                <div class="relative z-10 flex flex-col gap-8 xl:flex-row xl:items-end xl:justify-between">
                    <div class="flex flex-col gap-5 lg:flex-row lg:items-center">
                        <div class="flex h-24 w-24 items-center justify-center rounded-[28px] border border-white/15 bg-white/10 text-3xl font-extrabold shadow-2xl">
                            <?php echo htmlspecialchars($adminInitial); ?>
                        </div>
                        <div>
                            <p class="text-sm font-semibold uppercase tracking-[0.24em] text-cyan-100">Settings Control Center</p>
                            <h1 class="mt-3 text-3xl font-extrabold tracking-tight lg:text-4xl">Shape your admin workspace</h1>
                            <p class="mt-2 max-w-2xl text-slate-200">
                                Manage landing behavior, topbar notifications, and idle-session policy from one place.
                            </p>
                            <div class="mt-4 flex flex-wrap gap-3 text-sm">
                                <span class="rounded-full border border-white/15 bg-white/10 px-4 py-2 font-semibold">
                                    <?php echo htmlspecialchars($currentAdmin['full_name']); ?>
                                </span>
                                <span class="rounded-full border border-white/15 bg-white/10 px-4 py-2 font-semibold">
                                    Joined <?php echo htmlspecialchars(!empty($currentAdmin['created_at']) ? date('M j, Y', strtotime($currentAdmin['created_at'])) : 'Unavailable'); ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4 xl:min-w-[360px]">
                        <div class="rounded-[24px] border border-white/15 bg-white/10 p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-300">Landing Page</p>
                            <p class="mt-3 text-xl font-bold"><?php echo htmlspecialchars($landingPages[$adminSettings['landing_page']] ?? 'Dashboard'); ?></p>
                            <p class="mt-1 text-sm text-slate-300">After login</p>
                        </div>
                        <div class="rounded-[24px] border border-white/15 bg-white/10 p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-300">Appearance</p>
                            <p class="mt-3 text-xl font-bold" id="appearanceModeLabel"><?php echo htmlspecialchars($appearanceLabel); ?></p>
                            <p class="mt-1 text-sm text-slate-300" id="appearanceModeDescription"><?php echo htmlspecialchars($appearanceDescription); ?></p>
                        </div>
                        <div class="rounded-[24px] border border-white/15 bg-white/10 p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-300">Notifications</p>
                            <p class="mt-3 text-xl font-bold"><?php echo $notificationCount; ?>/5</p>
                            <p class="mt-1 text-sm text-slate-300"><?php echo $notificationsPaused ? 'Paused' : 'Active'; ?></p>
                        </div>
                        <div class="rounded-[24px] border border-white/15 bg-white/10 p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-300">Timeout</p>
                            <p class="mt-3 text-xl font-bold"><?php echo (int) $adminSettings['session_timeout_minutes']; ?> min</p>
                            <p class="mt-1 text-sm text-slate-300">Idle session</p>
                        </div>
                    </div>
                </div>
            </section>

            <form method="POST" class="mt-8 grid grid-cols-1 gap-8 xl:grid-cols-[0.9fr_1.2fr]" id="preferences">
                <input type="hidden" name="settings_action" value="save_settings">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($settingsCsrfToken); ?>">

                <section class="panel rounded-[28px] p-6 lg:p-8">
                    <div class="flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.24em] text-teal-700">Account Snapshot</p>
                            <h2 class="mt-2 text-2xl font-bold text-slate-900">Identity and security context</h2>
                        </div>
                        <p class="text-sm text-slate-500">These are read-only account facts tied to your current admin record.</p>
                    </div>

                    <div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div class="rounded-[22px] border border-slate-200 bg-white p-5">
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Username</p>
                            <p class="mt-3 text-lg font-bold text-slate-900">@<?php echo htmlspecialchars($currentAdmin['username']); ?></p>
                        </div>
                        <div class="rounded-[22px] border border-slate-200 bg-white p-5">
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Email</p>
                            <p class="mt-3 break-all text-lg font-bold text-slate-900"><?php echo htmlspecialchars($currentAdmin['email']); ?></p>
                        </div>
                        <div class="rounded-[22px] border border-slate-200 bg-white p-5">
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Last Login</p>
                            <p class="mt-3 text-lg font-bold text-slate-900"><?php echo htmlspecialchars($lastLoginLabel); ?></p>
                        </div>
                        <div class="rounded-[22px] border border-slate-200 bg-white p-5">
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Password Changed</p>
                            <p class="mt-3 text-lg font-bold text-slate-900"><?php echo htmlspecialchars($lastPasswordChangeLabel); ?></p>
                        </div>
                    </div>

                    <div class="mt-6 rounded-[24px] border border-slate-200 bg-slate-50 p-5">
                        <p class="font-semibold text-slate-900">Profile and password shortcuts</p>
                        <p class="mt-1 text-sm text-slate-500">Keep identity edits and password rotation in the dedicated profile workspace.</p>
                        <div class="mt-4 flex flex-wrap gap-3">
                            <a href="profile.php#details" class="inline-flex items-center gap-2 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                <i class="fas fa-user-pen"></i>
                                Edit profile
                            </a>
                            <a href="profile.php#security" class="inline-flex items-center gap-2 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                <i class="fas fa-key"></i>
                                Change password
                            </a>
                        </div>
                    </div>

                    <div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div class="rounded-[22px] bg-slate-950 px-5 py-4 text-white">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Member Since</p>
                            <p class="mt-3 text-xl font-bold"><?php echo htmlspecialchars($joinedLabel); ?></p>
                        </div>
                        <div class="rounded-[22px] border border-slate-200 bg-white px-5 py-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-500">Logins 30d</p>
                            <p class="mt-3 text-xl font-bold text-slate-900"><?php echo (int) $securitySummary['logins_last_30']; ?></p>
                        </div>
                        <div class="rounded-[22px] border border-slate-200 bg-white px-5 py-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-500">Settings Updated</p>
                            <p class="mt-3 text-lg font-bold text-slate-900"><?php echo htmlspecialchars($lastSettingsUpdateLabel); ?></p>
                        </div>
                    </div>
                </section>

                <div class="space-y-8">
                    <section class="panel rounded-[28px] p-6 lg:p-8">
                        <div class="flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.24em] text-teal-700">Workspace Experience</p>
                                <h2 class="mt-2 text-2xl font-bold text-slate-900">Set your admin defaults</h2>
                            </div>
                            <p class="text-sm text-slate-500">These settings shape the way your admin shell opens and behaves.</p>
                        </div>

                        <div class="mt-6 space-y-5">
                            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                                <div class="appearance-preview light-preview p-5" id="lightAppearancePreview">
                                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Light Preview</p>
                                    <div class="mt-4 rounded-2xl border border-white/60 bg-white/85 p-4 shadow-sm">
                                        <div class="flex items-center justify-between">
                                            <div>
                                                <p class="text-sm font-semibold text-slate-900">Clean daytime workspace</p>
                                                <p class="mt-1 text-xs text-slate-500">Bright surface with soft blue depth.</p>
                                            </div>
                                            <span class="h-9 w-9 rounded-xl bg-gradient-to-br from-sky-400 to-blue-600"></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="appearance-preview dark-preview p-5 text-slate-100" id="darkAppearancePreview">
                                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-cyan-100">Dark Preview</p>
                                    <div class="mt-4 rounded-2xl border border-white/10 bg-slate-950/70 p-4 shadow-2xl">
                                        <div class="flex items-center justify-between">
                                            <div>
                                                <p class="text-sm font-semibold text-white">Night-ready command center</p>
                                                <p class="mt-1 text-xs text-slate-300">Deep navy base with teal-cyan highlights.</p>
                                            </div>
                                            <span class="h-9 w-9 rounded-xl bg-gradient-to-br from-teal-400 via-cyan-400 to-sky-500"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <label class="flex items-start justify-between gap-4 rounded-[24px] border border-slate-200 bg-white p-5">
                                <div>
                                    <p class="text-base font-semibold text-slate-900">Enable dark mode</p>
                                    <p class="mt-2 text-sm text-slate-500">
                                        Switch the admin workspace to a richer dark palette with slate surfaces, cooler highlights, and softer contrast for longer sessions.
                                    </p>
                                    <p class="mt-3 text-xs font-semibold uppercase tracking-[0.18em] text-teal-700">
                                        Preview applies immediately on this page. Save settings to keep it across the admin panel.
                                    </p>
                                </div>
                                <span class="inline-flex items-center">
                                    <input id="darkModeToggle" type="checkbox" name="dark_mode_enabled" class="switch-input" <?php echo !empty($adminSettings['dark_mode_enabled']) ? 'checked' : ''; ?>>
                                    <span class="switch"></span>
                                </span>
                            </label>

                            <div>
                                <label for="landing_page" class="field-label">Default landing page after sign-in</label>
                                <select id="landing_page" name="landing_page" class="field-input">
                                    <?php foreach ($landingPages as $page => $label): ?>
                                    <option value="<?php echo htmlspecialchars($page); ?>" <?php echo $adminSettings['landing_page'] === $page ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($label); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <label class="flex items-start justify-between gap-4 rounded-[24px] border border-slate-200 bg-white p-5">
                                <div>
                                    <p class="text-base font-semibold text-slate-900">Start with a collapsed sidebar</p>
                                    <p class="mt-2 text-sm text-slate-500">
                                        Useful if you prefer more horizontal space by default. You can still expand or collapse the sidebar anytime.
                                    </p>
                                </div>
                                <span class="inline-flex items-center">
                                    <input type="checkbox" name="sidebar_collapsed" class="switch-input" <?php echo !empty($adminSettings['sidebar_collapsed']) ? 'checked' : ''; ?>>
                                    <span class="switch"></span>
                                </span>
                            </label>
                        </div>
                    </section>

                    <section class="panel rounded-[28px] p-6 lg:p-8" id="notifications">
                        <div class="flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.24em] text-teal-700">Notification Center</p>
                                <h2 class="mt-2 text-2xl font-bold text-slate-900">Choose which alerts appear in the topbar</h2>
                            </div>
                            <p class="text-sm text-slate-500">Each switch maps directly to a live notification category.</p>
                        </div>

                        <div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2">
                            <?php
                            $notificationOptions = [
                                'notify_pending_admins' => ['Pending admin approvals', 'Keep newly registered admins waiting for approval visible.'],
                                'notify_pending_cadets' => ['Pending cadet approvals', 'Surface cadet accounts that still require approval.'],
                                'notify_pending_excuses' => ['Excuse requests', 'Show pending excuse submissions that need a decision.'],
                                'notify_events' => ['Event alerts', 'Include today\'s events and the next ongoing or scheduled event.'],
                                'notify_announcements' => ['Announcements', 'Display recently published announcements in the dropdown.'],
                            ];
                            foreach ($notificationOptions as $field => [$title, $description]):
                            ?>
                            <label class="flex items-start justify-between gap-4 rounded-[24px] border border-slate-200 bg-white p-5 <?php echo $field === 'notify_announcements' ? 'md:col-span-2' : ''; ?>">
                                <div>
                                    <p class="text-base font-semibold text-slate-900"><?php echo htmlspecialchars($title); ?></p>
                                    <p class="mt-2 text-sm text-slate-500"><?php echo htmlspecialchars($description); ?></p>
                                </div>
                                <span class="inline-flex items-center">
                                    <input type="checkbox" name="<?php echo htmlspecialchars($field); ?>" class="switch-input" <?php echo !empty($adminSettings[$field]) ? 'checked' : ''; ?>>
                                    <span class="switch"></span>
                                </span>
                            </label>
                            <?php endforeach; ?>
                        </div>

                        <div class="mt-6 rounded-[24px] border px-5 py-5 <?php echo $notificationsPaused ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800'; ?>">
                            <p class="font-semibold">
                                <?php echo $notificationsPaused ? 'All notification categories are paused.' : 'Notification coverage is active.'; ?>
                            </p>
                            <p class="mt-1 text-sm <?php echo $notificationsPaused ? 'text-amber-700' : 'text-emerald-700'; ?>">
                                <?php echo $notificationsPaused
                                    ? 'Your topbar notification menu will stay quiet until at least one category is turned back on.'
                                    : $notificationCount . ' of 5 notification categories are currently enabled.'; ?>
                            </p>
                        </div>
                    </section>

                    <section class="panel rounded-[28px] p-6 lg:p-8">
                        <div class="flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.24em] text-teal-700">Session Policy</p>
                                <h2 class="mt-2 text-2xl font-bold text-slate-900">Set inactivity logout timing</h2>
                            </div>
                            <p class="text-sm text-slate-500">This is enforced using idle time, not total sign-in time.</p>
                        </div>

                        <div class="mt-6 space-y-5">
                            <div>
                                <label for="session_timeout_minutes" class="field-label">Inactivity timeout</label>
                                <select id="session_timeout_minutes" name="session_timeout_minutes" class="field-input">
                                    <?php foreach ($timeoutOptions as $value => $label): ?>
                                    <option value="<?php echo $value; ?>" <?php echo (int) $adminSettings['session_timeout_minutes'] === (int) $value ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($label); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="rounded-[24px] border border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-800">
                                <p class="font-semibold">Security note</p>
                                <p class="mt-1">Shorter idle timeouts are better for shared workstations or any unattended admin device.</p>
                            </div>
                        </div>
                    </section>

                    <section class="panel rounded-[28px] p-6 lg:p-8">
                        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.24em] text-teal-700">Save Changes</p>
                                <h2 class="mt-2 text-2xl font-bold text-slate-900">Apply your updated preferences</h2>
                                <p class="mt-2 text-sm text-slate-500">
                                    Notification and timeout changes apply immediately. Landing-page changes apply on the next sign-in.
                                </p>
                            </div>
                            <button type="submit" class="inline-flex items-center gap-3 rounded-2xl bg-gradient-to-r from-teal-600 to-blue-600 px-6 py-4 font-semibold text-white shadow-lg shadow-blue-500/20 hover:translate-y-[-1px]">
                                <i class="fas fa-floppy-disk"></i>
                                Save Settings
                            </button>
                        </div>
                    </section>
                </div>
            </form>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const flashMessage = document.getElementById('settingsFlashMessage');
            const darkModeToggle = document.getElementById('darkModeToggle');
            const appearanceModeLabel = document.getElementById('appearanceModeLabel');
            const appearanceModeDescription = document.getElementById('appearanceModeDescription');
            const lightPreview = document.getElementById('lightAppearancePreview');
            const darkPreview = document.getElementById('darkAppearancePreview');

            if (flashMessage) {
                setTimeout(function() {
                    flashMessage.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
                    flashMessage.style.opacity = '0';
                    flashMessage.style.transform = 'translateY(-6px)';
                }, 5000);
            }

            function syncAppearancePreview(isDark) {
                if (appearanceModeLabel) {
                    appearanceModeLabel.textContent = isDark ? 'Dark mode' : 'Light mode';
                }

                if (appearanceModeDescription) {
                    appearanceModeDescription.textContent = isDark
                        ? 'Deep navy with teal and cyan accents'
                        : 'Bright slate surfaces with crisp blue depth';
                }

                if (lightPreview) {
                    lightPreview.classList.toggle('is-active', !isDark);
                    lightPreview.classList.toggle('is-inactive', isDark);
                }

                if (darkPreview) {
                    darkPreview.classList.toggle('is-active', isDark);
                    darkPreview.classList.toggle('is-inactive', !isDark);
                }

                if (window.RotcAdminTheme && typeof window.RotcAdminTheme.setMode === 'function') {
                    window.RotcAdminTheme.setMode(isDark ? 'dark' : 'light', {
                        persist: false
                    });
                } else if (document.body) {
                    document.body.classList.toggle('admin-theme-dark', isDark);
                    document.body.dataset.adminTheme = isDark ? 'dark' : 'light';
                }
            }

            if (darkModeToggle) {
                syncAppearancePreview(darkModeToggle.checked);
                darkModeToggle.addEventListener('change', function() {
                    syncAppearancePreview(darkModeToggle.checked);
                });
            }

            <?php if ($savedSidebarState !== null): ?>
            try {
                window.localStorage.setItem('sidebarCollapsed', <?php echo $savedSidebarState === 1 ? "'true'" : "'false'"; ?>);
            } catch (error) {
                // Ignore localStorage sync errors.
            }
            <?php endif; ?>
        });
    </script>
</body>
</html>
