<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';

requireAdminLogin();
validateSessionTimeout();
checkAccountStatus();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = 'My Profile';
$adminId = (int) ($_SESSION['admin_id'] ?? 0);

if ($adminId <= 0) {
    header('Location: ../login.php');
    exit();
}

if (empty($_SESSION['profile_csrf_token'])) {
    $_SESSION['profile_csrf_token'] = bin2hex(random_bytes(32));
}
$profileCsrfToken = $_SESSION['profile_csrf_token'];

$flashSuccess = $_SESSION['profile_flash_success'] ?? '';
$flashError = $_SESSION['profile_flash_error'] ?? '';
unset($_SESSION['profile_flash_success'], $_SESSION['profile_flash_error']);

$fetchAdminProfile = static function (PDO $pdo, int $id): ?array {
    $stmt = $pdo->prepare("
        SELECT *
        FROM admins
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    return $admin !== false ? $admin : null;
};

$buildInitials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $letters = '';

    foreach ($parts as $part) {
        if ($part !== '') {
            $letters .= strtoupper(substr($part, 0, 1));
        }
        if (strlen($letters) >= 2) {
            break;
        }
    }

    return $letters !== '' ? $letters : 'A';
};

$formatActivityLabel = static function (string $action): string {
    $map = [
        'login' => 'Signed in',
        'logout' => 'Signed out',
        'profile_updated' => 'Profile updated',
        'password_changed' => 'Password changed',
        'admin_registered' => 'Account registered',
    ];

    if (isset($map[$action])) {
        return $map[$action];
    }

    return ucwords(str_replace('_', ' ', $action));
};

$getActivityIcon = static function (string $action): string {
    $map = [
        'login' => 'right-to-bracket',
        'logout' => 'arrow-right-from-bracket',
        'profile_updated' => 'id-card',
        'password_changed' => 'shield-halved',
        'admin_registered' => 'sparkles',
    ];

    return $map[$action] ?? 'clock-rotate-left';
};

$currentAdmin = $fetchAdminProfile($pdo, $adminId);

if (!$currentAdmin) {
    $_SESSION['login_error'] = 'Unable to load your admin profile.';
    header('Location: ../logout.php');
    exit();
}

$formValues = [
    'full_name' => $currentAdmin['full_name'],
    'username' => $currentAdmin['username'],
    'email' => $currentAdmin['email'],
];

$errorMessage = $flashError;
$successMessage = $flashSuccess;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['profile_action'] ?? '';
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($profileCsrfToken, $submittedToken)) {
        $errorMessage = 'Invalid request token. Refresh the page and try again.';
    } elseif ($action === 'update_profile') {
        $fullName = trim(sanitize_input($_POST['full_name'] ?? ''));
        $username = trim(sanitize_input($_POST['username'] ?? ''));
        $email = trim(sanitize_input($_POST['email'] ?? ''));

        $formValues = [
            'full_name' => $fullName,
            'username' => $username,
            'email' => $email,
        ];

        if ($fullName === '' || mb_strlen($fullName) < 3) {
            $errorMessage = 'Full name must be at least 3 characters.';
        } elseif ($username === '' || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            $errorMessage = 'Username must be 3 to 50 characters and may use letters, numbers, dots, dashes, or underscores.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorMessage = 'Enter a valid email address.';
        } else {
            try {
                $usernameCheck = $pdo->prepare("SELECT id FROM admins WHERE username = ? AND id != ?");
                $usernameCheck->execute([$username, $adminId]);

                $emailCheck = $pdo->prepare("SELECT id FROM admins WHERE email = ? AND id != ?");
                $emailCheck->execute([$email, $adminId]);

                if ($usernameCheck->fetch()) {
                    $errorMessage = 'That username is already being used by another admin.';
                } elseif ($emailCheck->fetch()) {
                    $errorMessage = 'That email address is already being used by another admin.';
                } else {
                    // Handle profile picture upload
                    $profilePictureUpdate = '';
                    $profilePictureParam = [];
                    
                    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
                        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
                        $maxSize = 10 * 1024 * 1024; // 10MB
                        
                        if (!in_array($_FILES['profile_picture']['type'], $allowedTypes)) {
                            $errorMessage = 'Invalid file type. Only JPG, PNG, and GIF are allowed.';
                        } elseif ($_FILES['profile_picture']['size'] > $maxSize) {
                            $errorMessage = 'File size too large. Maximum 10MB allowed.';
                        } else {
                            // Get old profile picture to delete
                            $stmt = $pdo->prepare("SELECT profile_picture FROM admins WHERE id = ?");
                            $stmt->execute([$adminId]);
                            $oldPicture = $stmt->fetchColumn();
                            
                            $uploadDir = '../uploads/profile_images/';
                            if (!file_exists($uploadDir)) {
                                mkdir($uploadDir, 0755, true);
                            }
                            
                            $fileExtension = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
                            $newFilename = 'admin_' . uniqid() . '_' . time() . '.' . $fileExtension;
                            $uploadPath = $uploadDir . $newFilename;
                            
                            if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $uploadPath)) {
                                $profilePictureUpdate = ', profile_picture = ?';
                                $profilePictureParam = ['uploads/profile_images/' . $newFilename];
                                
                                // Delete old profile picture
                                if ($oldPicture && file_exists('../' . $oldPicture)) {
                                    unlink('../' . $oldPicture);
                                }
                            } else {
                                $errorMessage = 'Failed to upload profile picture.';
                            }
                        }
                    }
                    
                    if (!isset($errorMessage)) {
                        $sql = "UPDATE admins
                            SET full_name = ?, username = ?, email = ?" . $profilePictureUpdate . ", updated_at = NOW()
                            WHERE id = ?";
                        
                        $params = array_merge([$fullName, $username, $email], $profilePictureParam, [$adminId]);
                        $updateStmt = $pdo->prepare($sql);
                        $updateStmt->execute($params);

                        $_SESSION['admin_name'] = $fullName;
                        $_SESSION['admin_username'] = $username;
                        $_SESSION['admin_email'] = $email;
                        $_SESSION['admin_role'] = $currentAdmin['role'];

                        logActivity('profile_updated', 'Updated account profile details.');

                        $_SESSION['profile_flash_success'] = 'Profile details updated successfully.';
                        header('Location: profile.php#details');
                        exit();
                    }
                }
            } catch (PDOException $e) {
                error_log('Profile update failed: ' . $e->getMessage());
                $errorMessage = 'Unable to update your profile right now.';
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $errorMessage = 'Complete all password fields before saving.';
        } elseif (!password_verify($currentPassword, $currentAdmin['password'])) {
            $errorMessage = 'Your current password is incorrect.';
        } elseif (strlen($newPassword) < 8) {
            $errorMessage = 'New password must be at least 8 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $errorMessage = 'New password and confirmation do not match.';
        } elseif ($currentPassword === $newPassword) {
            $errorMessage = 'Choose a new password that is different from your current password.';
        } else {
            try {
                $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $passwordStmt = $pdo->prepare("UPDATE admins SET password = ?, updated_at = NOW() WHERE id = ?");
                $passwordStmt->execute([$passwordHash, $adminId]);

                logActivity('password_changed', 'Changed account password.');

                $_SESSION['profile_flash_success'] = 'Password changed successfully.';
                header('Location: profile.php#security');
                exit();
            } catch (PDOException $e) {
                error_log('Password change failed: ' . $e->getMessage());
                $errorMessage = 'Unable to change your password right now.';
            }
        }
    }
}

$currentAdmin = $fetchAdminProfile($pdo, $adminId);

if (!$currentAdmin) {
    $_SESSION['login_error'] = 'Unable to load your updated admin profile.';
    header('Location: ../logout.php');
    exit();
}

$activitySummaryStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_actions,
        COALESCE(SUM(CASE WHEN action = 'login' THEN 1 ELSE 0 END), 0) AS login_actions,
        COALESCE(SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END), 0) AS actions_last_30,
        MAX(created_at) AS last_activity_at
    FROM admin_activity_logs
    WHERE admin_id = ?
");
$activitySummaryStmt->execute([$adminId]);
$activitySummary = $activitySummaryStmt->fetch(PDO::FETCH_ASSOC) ?: [
    'total_actions' => 0,
    'login_actions' => 0,
    'actions_last_30' => 0,
    'last_activity_at' => null,
];

$recentActivityStmt = $pdo->prepare("
    SELECT action, details, created_at
    FROM admin_activity_logs
    WHERE admin_id = ?
    ORDER BY created_at DESC
    LIMIT 6
");
$recentActivityStmt->execute([$adminId]);
$recentActivities = $recentActivityStmt->fetchAll(PDO::FETCH_ASSOC);

$statusClassMap = [
    'approved' => 'bg-emerald-100 text-emerald-700 border border-emerald-200',
    'pending' => 'bg-amber-100 text-amber-700 border border-amber-200',
    'denied' => 'bg-rose-100 text-rose-700 border border-rose-200',
];
$statusClass = $statusClassMap[$currentAdmin['account_status']] ?? 'bg-slate-100 text-slate-700 border border-slate-200';

$adminInitials = $buildInitials($currentAdmin['full_name']);
$joinedAt = !empty($currentAdmin['created_at']) ? date('F j, Y', strtotime($currentAdmin['created_at'])) : 'Unavailable';
$joinedShort = !empty($currentAdmin['created_at']) ? date('M j, Y', strtotime($currentAdmin['created_at'])) : '--';
$lastLoginLabel = !empty($currentAdmin['last_login']) ? date('M j, Y g:i A', strtotime($currentAdmin['last_login'])) : 'No login recorded';
$lastActivityLabel = !empty($activitySummary['last_activity_at']) ? date('M j, Y g:i A', strtotime($activitySummary['last_activity_at'])) : 'No activity recorded';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | ROTC Attendance System</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --navy-900: #09111f;
            --navy-700: #173c68;
            --teal-500: #0f9d8a;
            --gold-400: #d9b35d;
            --surface: rgba(255, 255, 255, 0.88);
            --surface-border: rgba(148, 163, 184, 0.18);
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background:
                radial-gradient(circle at top left, rgba(56, 189, 248, 0.16), transparent 28%),
                radial-gradient(circle at top right, rgba(20, 184, 166, 0.18), transparent 30%),
                linear-gradient(180deg, #ecf4ff 0%, #f8fafc 42%, #eef2ff 100%);
            color: #0f172a;
        }

        .profile-shell {
            position: relative;
        }

        .profile-shell::before {
            content: '';
            position: absolute;
            inset: 0 auto auto 0;
            width: 220px;
            height: 220px;
            background: radial-gradient(circle, rgba(217, 179, 93, 0.18), transparent 70%);
            filter: blur(6px);
            pointer-events: none;
        }

        .hero-panel {
            position: relative;
            overflow: hidden;
            background:
                linear-gradient(135deg, rgba(9, 17, 31, 0.98) 0%, rgba(20, 50, 88, 0.94) 45%, rgba(15, 157, 138, 0.88) 100%);
            box-shadow: 0 32px 80px -36px rgba(9, 17, 31, 0.78);
        }

        .hero-panel::after {
            content: '';
            position: absolute;
            width: 360px;
            height: 360px;
            right: -120px;
            bottom: -180px;
            border-radius: 9999px;
            background: radial-gradient(circle, rgba(217, 179, 93, 0.34), transparent 70%);
            pointer-events: none;
        }

        .hero-stat {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.14);
            backdrop-filter: blur(10px);
        }

        .panel-card {
            background: var(--surface);
            backdrop-filter: blur(16px);
            border: 1px solid var(--surface-border);
            box-shadow: 0 24px 60px -32px rgba(15, 23, 42, 0.28);
            border-radius: 28px;
        }

        .label-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.45rem 0.85rem;
            border-radius: 9999px;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            text-transform: uppercase;
        }

        .section-kicker {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #0f766e;
        }

        .metric-card {
            border-radius: 22px;
            border: 1px solid rgba(148, 163, 184, 0.18);
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.96), rgba(248, 250, 252, 0.88));
        }

        .field-shell label {
            font-size: 0.82rem;
            font-weight: 700;
            color: #334155;
        }

        .field-shell input {
            width: 100%;
            border-radius: 16px;
            border: 1px solid rgba(148, 163, 184, 0.26);
            background: rgba(255, 255, 255, 0.95);
            padding: 0.95rem 1rem;
            font-size: 0.95rem;
            color: #0f172a;
            transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
        }

        .field-shell input:focus {
            outline: none;
            border-color: rgba(37, 99, 235, 0.48);
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.12);
            transform: translateY(-1px);
        }

        .action-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.65rem;
            border-radius: 18px;
            padding: 0.95rem 1.2rem;
            font-weight: 700;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .action-button:hover {
            transform: translateY(-1px);
        }

        .primary-button {
            background: linear-gradient(135deg, #0f766e 0%, #1d4ed8 100%);
            color: #fff;
            box-shadow: 0 16px 36px -20px rgba(37, 99, 235, 0.7);
        }

        .secondary-button {
            background: rgba(15, 23, 42, 0.04);
            color: #0f172a;
            border: 1px solid rgba(148, 163, 184, 0.22);
        }

        .timeline-item + .timeline-item {
            border-top: 1px solid rgba(226, 232, 240, 0.82);
        }

        .password-toggle {
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #64748b;
        }

        .flash-enter {
            animation: fadeSlideIn 0.25s ease-out;
        }

        @keyframes fadeSlideIn {
            from {
                opacity: 0;
                transform: translateY(-8px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
    <?php include 'dashboard_header.php'; ?>

    <div class="main-content ml-72 min-h-screen" id="mainContent">
        <?php include 'includes/dashboard_topbar.php'; ?>
        <main class="p-6 lg:p-8 profile-shell">
            <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <a href="dashboard.php" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-slate-800">
                        <i class="fas fa-arrow-left"></i>
                        Back to Dashboard
                    </a>
                    <p class="mt-3 text-sm font-semibold uppercase tracking-[0.24em] text-teal-700">Admin Workspace</p>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-sm text-slate-500">
                    <span class="label-chip bg-white/90 text-slate-700 border border-slate-200">
                        <i class="fas fa-shield-halved text-emerald-600"></i>
                        <?php echo ucfirst($currentAdmin['role']); ?>
                    </span>
                    <span class="label-chip <?php echo $statusClass; ?>">
                        <i class="fas fa-circle-check"></i>
                        <?php echo ucfirst($currentAdmin['account_status']); ?>
                    </span>
                </div>
            </div>

            <?php if ($successMessage): ?>
            <div class="flash-enter mb-6 rounded-3xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-emerald-800 shadow-sm" id="profileFlashMessage">
                <div class="flex items-start gap-3">
                    <i class="fas fa-circle-check mt-0.5 text-emerald-600"></i>
                    <div>
                        <p class="font-semibold">Update completed</p>
                        <p class="text-sm text-emerald-700"><?php echo htmlspecialchars($successMessage); ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($errorMessage): ?>
            <div class="flash-enter mb-6 rounded-3xl border border-rose-200 bg-rose-50 px-5 py-4 text-rose-800 shadow-sm">
                <div class="flex items-start gap-3">
                    <i class="fas fa-circle-exclamation mt-0.5 text-rose-600"></i>
                    <div>
                        <p class="font-semibold">Update could not be completed</p>
                        <p class="text-sm text-rose-700"><?php echo htmlspecialchars($errorMessage); ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <section class="hero-panel rounded-[32px] px-6 py-8 lg:px-10 lg:py-10 text-white mb-8">
                <div class="relative z-10 flex flex-col gap-8 xl:flex-row xl:items-end xl:justify-between">
                    <div class="flex flex-col gap-6 lg:flex-row lg:items-center">
                        <?php if (!empty($currentAdmin['profile_picture']) && file_exists('../' . $currentAdmin['profile_picture'])): ?>
                            <img src="../<?php echo htmlspecialchars($currentAdmin['profile_picture']); ?>" 
                                 alt="Profile" 
                                 class="h-24 w-24 rounded-[28px] border border-white/15 bg-white/10 object-cover shadow-2xl">
                        <?php else: ?>
                            <div class="flex h-24 w-24 items-center justify-center rounded-[28px] border border-white/15 bg-white/10 text-3xl font-extrabold tracking-[0.2em] shadow-2xl">
                                <?php echo htmlspecialchars($adminInitials); ?>
                            </div>
                        <?php endif; ?>
                        <div>
                            <span class="section-kicker text-cyan-100">
                                <i class="fas fa-user-gear"></i>
                                Personal Control Center
                            </span>
                            <h1 class="mt-3 text-3xl font-extrabold tracking-tight lg:text-4xl"><?php echo htmlspecialchars($currentAdmin['full_name']); ?></h1>
                            <p class="mt-2 text-base text-slate-200">
                                @<?php echo htmlspecialchars($currentAdmin['username']); ?> &middot; <?php echo htmlspecialchars($currentAdmin['email']); ?>
                            </p>
                            <div class="mt-4 flex flex-wrap gap-3">
                                <span class="label-chip bg-white/10 text-white border border-white/10">
                                    <i class="fas fa-id-badge text-cyan-200"></i>
                                    Admin ID #<?php echo (int) $currentAdmin['id']; ?>
                                </span>
                                <span class="label-chip bg-white/10 text-white border border-white/10">
                                    <i class="fas fa-calendar-check text-cyan-200"></i>
                                    Joined <?php echo htmlspecialchars($joinedShort); ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4 xl:min-w-[360px]">
                        <div class="hero-stat rounded-[24px] p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-300">Status</p>
                            <p class="mt-3 text-xl font-bold"><?php echo ucfirst($currentAdmin['account_status']); ?></p>
                            <p class="mt-1 text-sm text-slate-300">Account health</p>
                        </div>
                        <div class="hero-stat rounded-[24px] p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-300">Role</p>
                            <p class="mt-3 text-xl font-bold"><?php echo ucfirst($currentAdmin['role']); ?></p>
                            <p class="mt-1 text-sm text-slate-300">Current access level</p>
                        </div>
                        <div class="hero-stat rounded-[24px] p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-300">Last Login</p>
                            <p class="mt-3 text-lg font-bold"><?php echo !empty($currentAdmin['last_login']) ? date('M j', strtotime($currentAdmin['last_login'])) : '--'; ?></p>
                            <p class="mt-1 text-sm text-slate-300"><?php echo !empty($currentAdmin['last_login']) ? date('g:i A', strtotime($currentAdmin['last_login'])) : 'No record'; ?></p>
                        </div>
                        <div class="hero-stat rounded-[24px] p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-300">Actions 30d</p>
                            <p class="mt-3 text-xl font-bold"><?php echo (int) $activitySummary['actions_last_30']; ?></p>
                            <p class="mt-1 text-sm text-slate-300">Recent account events</p>
                        </div>
                    </div>
                </div>
            </section>

            <div class="grid grid-cols-1 xl:grid-cols-[1.2fr_0.9fr] gap-8">
                <div class="space-y-8">
                    <section class="panel-card p-6 lg:p-8">
                        <div class="flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
                            <div>
                                <span class="section-kicker">
                                    <i class="fas fa-address-card"></i>
                                    Account Overview
                                </span>
                                <h2 class="mt-2 text-2xl font-bold text-slate-900">Your admin identity at a glance</h2>
                            </div>
                            <p class="text-sm text-slate-500">A clean summary of the values currently stored for your admin account.</p>
                        </div>

                        <div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div class="metric-card p-5">
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Full Name</p>
                                <p class="mt-3 text-lg font-bold text-slate-900"><?php echo htmlspecialchars($currentAdmin['full_name']); ?></p>
                                <p class="mt-2 text-sm text-slate-500">Displayed in the admin dashboard and profile menu.</p>
                            </div>
                            <div class="metric-card p-5">
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Username</p>
                                <p class="mt-3 text-lg font-bold text-slate-900">@<?php echo htmlspecialchars($currentAdmin['username']); ?></p>
                                <p class="mt-2 text-sm text-slate-500">You can sign in with either this username or your email.</p>
                            </div>
                            <div class="metric-card p-5">
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Email Address</p>
                                <p class="mt-3 text-lg font-bold text-slate-900 break-all"><?php echo htmlspecialchars($currentAdmin['email']); ?></p>
                                <p class="mt-2 text-sm text-slate-500">Used for account access and future recovery flows.</p>
                            </div>
                            <div class="metric-card p-5">
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Access & Security</p>
                                <p class="mt-3 text-lg font-bold text-slate-900"><?php echo ucfirst($currentAdmin['role']); ?> &middot; <?php echo ucfirst($currentAdmin['account_status']); ?></p>
                                <p class="mt-2 text-sm text-slate-500">Last login: <?php echo htmlspecialchars($lastLoginLabel); ?></p>
                            </div>
                        </div>

                        <div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-3">
                            <div class="rounded-[24px] bg-slate-950 px-5 py-4 text-white">
                                <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Member Since</p>
                                <p class="mt-3 text-xl font-bold"><?php echo htmlspecialchars($joinedAt); ?></p>
                            </div>
                            <div class="rounded-[24px] bg-white px-5 py-4 border border-slate-200">
                                <p class="text-xs uppercase tracking-[0.2em] text-slate-500">Total Activity</p>
                                <p class="mt-3 text-xl font-bold text-slate-900"><?php echo (int) $activitySummary['total_actions']; ?></p>
                            </div>
                            <div class="rounded-[24px] bg-white px-5 py-4 border border-slate-200">
                                <p class="text-xs uppercase tracking-[0.2em] text-slate-500">Last Activity</p>
                                <p class="mt-3 text-lg font-bold text-slate-900"><?php echo htmlspecialchars($lastActivityLabel); ?></p>
                            </div>
                        </div>
                    </section>

                    <section class="panel-card p-6 lg:p-8">
                        <div class="flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
                            <div>
                                <span class="section-kicker">
                                    <i class="fas fa-clock-rotate-left"></i>
                                    Recent Account Activity
                                </span>
                                <h2 class="mt-2 text-2xl font-bold text-slate-900">A compact view of your latest admin actions</h2>
                            </div>
                            <p class="text-sm text-slate-500">This helps verify recent sign-ins and account changes.</p>
                        </div>

                        <div class="mt-6 rounded-[24px] border border-slate-200 bg-white/75 overflow-hidden">
                            <?php if (!empty($recentActivities)): ?>
                                <?php foreach ($recentActivities as $activity): ?>
                                <div class="timeline-item flex flex-col gap-4 px-5 py-5 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="flex items-start gap-4">
                                        <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-100 text-slate-700">
                                            <i class="fas fa-<?php echo htmlspecialchars($getActivityIcon($activity['action'])); ?>"></i>
                                        </div>
                                        <div>
                                            <p class="font-semibold text-slate-900"><?php echo htmlspecialchars($formatActivityLabel($activity['action'])); ?></p>
                                            <p class="mt-1 text-sm text-slate-500">
                                                <?php echo htmlspecialchars($activity['details'] ?: 'No extra details recorded for this activity.'); ?>
                                            </p>
                                        </div>
                                    </div>
                                    <div class="text-sm text-slate-500 sm:text-right">
                                        <p class="font-medium text-slate-700"><?php echo date('M j, Y', strtotime($activity['created_at'])); ?></p>
                                        <p><?php echo date('g:i A', strtotime($activity['created_at'])); ?></p>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                            <div class="px-6 py-10 text-center">
                                <div class="mx-auto h-14 w-14 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center">
                                    <i class="fas fa-clock-rotate-left text-xl"></i>
                                </div>
                                <p class="mt-4 font-semibold text-slate-800">No activity recorded yet</p>
                                <p class="mt-2 text-sm text-slate-500">Your recent account actions will appear here once activity is logged.</p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>

                <div class="space-y-8">
                    <section class="panel-card p-6 lg:p-8" id="details">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <span class="section-kicker">
                                    <i class="fas fa-pen-ruler"></i>
                                    Edit Profile
                                </span>
                                <h2 class="mt-2 text-2xl font-bold text-slate-900">Keep your admin details current</h2>
                            </div>
                            <div class="label-chip bg-slate-950 text-white">
                                <i class="fas fa-wand-magic-sparkles text-amber-300"></i>
                                Clean Identity
                            </div>
                        </div>

                        <form method="POST" enctype="multipart/form-data" class="mt-6 space-y-5">
                            <input type="hidden" name="profile_action" value="update_profile">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($profileCsrfToken); ?>">

                            <div class="field-shell">
                                <label for="profile_picture">Profile Picture</label>
                                <div class="mt-2">
                                    <?php if (!empty($currentAdmin['profile_picture']) && file_exists('../' . $currentAdmin['profile_picture'])): ?>
                                        <div class="mb-3">
                                            <p class="text-xs text-slate-600 mb-2">Current Picture:</p>
                                            <img src="../<?php echo htmlspecialchars($currentAdmin['profile_picture']); ?>" 
                                                 alt="Current profile" 
                                                 class="w-20 h-20 rounded-full object-cover border-2 border-slate-200"
                                                 id="currentProfilePicture">
                                        </div>
                                    <?php endif; ?>
                                    <input id="profile_picture" name="profile_picture" type="file" accept="image/*" 
                                           class="w-full" onchange="previewProfilePicture(event)">
                                    <p class="mt-2 text-xs text-slate-500">JPG, PNG, or GIF (Max 10MB)</p>
                                    
                                    <div id="profilePicturePreview" class="mt-3 hidden">
                                        <p class="text-xs text-slate-600 mb-2">New Picture Preview:</p>
                                        <img src="" alt="Preview" 
                                             class="w-20 h-20 rounded-full object-cover border-2 border-blue-500"
                                             id="previewImage">
                                    </div>
                                </div>
                            </div>

                            <div class="field-shell">
                                <label for="full_name">Full Name</label>
                                <input id="full_name" name="full_name" type="text" value="<?php echo htmlspecialchars($formValues['full_name']); ?>" placeholder="Enter your full name" required>
                            </div>

                            <div class="field-shell">
                                <label for="username">Username</label>
                                <input id="username" name="username" type="text" value="<?php echo htmlspecialchars($formValues['username']); ?>" placeholder="Enter your username" required>
                            </div>

                            <div class="field-shell">
                                <label for="email">Email Address</label>
                                <input id="email" name="email" type="email" value="<?php echo htmlspecialchars($formValues['email']); ?>" placeholder="Enter your email address" required>
                            </div>

                            <div class="rounded-[22px] border border-slate-200 bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                <p class="font-semibold text-slate-800">Update note</p>
                                <p class="mt-1">Saving here refreshes the name and email shown in the admin header and profile menu for your current session.</p>
                            </div>

                            <button type="submit" class="action-button primary-button w-full">
                                <i class="fas fa-floppy-disk"></i>
                                Save Profile Changes
                            </button>
                        </form>
                    </section>

                    <section class="panel-card p-6 lg:p-8" id="security">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <span class="section-kicker">
                                    <i class="fas fa-lock"></i>
                                    Security
                                </span>
                                <h2 class="mt-2 text-2xl font-bold text-slate-900">Change your password</h2>
                            </div>
                            <div class="label-chip bg-emerald-50 text-emerald-700 border border-emerald-200">
                                <i class="fas fa-shield"></i>
                                Protected
                            </div>
                        </div>

                        <form method="POST" class="mt-6 space-y-5">
                            <input type="hidden" name="profile_action" value="change_password">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($profileCsrfToken); ?>">

                            <div class="field-shell relative">
                                <label for="current_password">Current Password</label>
                                <div class="relative mt-2">
                                    <input id="current_password" name="current_password" type="password" placeholder="Enter your current password" required>
                                    <button type="button" class="password-toggle" onclick="togglePasswordVisibility('current_password', this)">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="field-shell relative">
                                <label for="new_password">New Password</label>
                                <div class="relative mt-2">
                                    <input id="new_password" name="new_password" type="password" placeholder="Enter a new password" required>
                                    <button type="button" class="password-toggle" onclick="togglePasswordVisibility('new_password', this)">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="field-shell relative">
                                <label for="confirm_password">Confirm New Password</label>
                                <div class="relative mt-2">
                                    <input id="confirm_password" name="confirm_password" type="password" placeholder="Repeat the new password" required>
                                    <button type="button" class="password-toggle" onclick="togglePasswordVisibility('confirm_password', this)">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="rounded-[22px] border border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-800">
                                <p class="font-semibold">Security reminder</p>
                                <p class="mt-1">Use at least 8 characters and avoid reusing your current password.</p>
                            </div>

                            <button type="submit" class="action-button secondary-button w-full">
                                <i class="fas fa-key"></i>
                                Update Password
                            </button>
                        </form>
                    </section>
                </div>
            </div>
        </main>
    </div>

    <script>
        function previewProfilePicture(event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('previewImage').src = e.target.result;
                    document.getElementById('profilePicturePreview').classList.remove('hidden');
                }
                reader.readAsDataURL(file);
            }
        }

        function togglePasswordVisibility(fieldId, trigger) {
            const input = document.getElementById(fieldId);
            if (!input || !trigger) {
                return;
            }

            const icon = trigger.querySelector('i');
            const shouldShow = input.type === 'password';
            input.type = shouldShow ? 'text' : 'password';

            if (icon) {
                icon.classList.toggle('fa-eye', !shouldShow);
                icon.classList.toggle('fa-eye-slash', shouldShow);
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            const flashMessage = document.getElementById('profileFlashMessage');
            if (flashMessage) {
                setTimeout(function() {
                    flashMessage.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
                    flashMessage.style.opacity = '0';
                    flashMessage.style.transform = 'translateY(-6px)';
                }, 5000);
            }
        });
    </script>
</body>
</html>
