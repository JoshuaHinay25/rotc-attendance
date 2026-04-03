<?php

function adminSettingsDefaults(): array
{
    return [
        'landing_page' => 'dashboard.php',
        'sidebar_collapsed' => 0,
        'dark_mode_enabled' => 0,
        'session_timeout_minutes' => 30,
        'notify_pending_admins' => 1,
        'notify_pending_cadets' => 1,
        'notify_pending_excuses' => 1,
        'notify_events' => 1,
        'notify_announcements' => 1,
        'created_at' => null,
        'updated_at' => null,
    ];
}

function adminSettingsLandingPages(): array
{
    return [
        'dashboard.php' => 'Dashboard',
        'cadets.php' => 'Cadet Accounts',
        'events.php' => 'Events',
        'reports.php' => 'Reports',
        'excuse_management.php' => 'Excuse Requests',
        'announcements.php' => 'Announcements',
        'archives.php' => 'Archives',
    ];
}

function ensureAdminSettingsTable(PDO $pdo): void
{
    static $ensured = false;

    if ($ensured) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admin_settings (
            admin_id INT PRIMARY KEY,
            landing_page VARCHAR(100) NOT NULL DEFAULT 'dashboard.php',
            sidebar_collapsed TINYINT(1) NOT NULL DEFAULT 0,
            dark_mode_enabled TINYINT(1) NOT NULL DEFAULT 0,
            session_timeout_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
            notify_pending_admins TINYINT(1) NOT NULL DEFAULT 1,
            notify_pending_cadets TINYINT(1) NOT NULL DEFAULT 1,
            notify_pending_excuses TINYINT(1) NOT NULL DEFAULT 1,
            notify_events TINYINT(1) NOT NULL DEFAULT 1,
            notify_announcements TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_admin_settings_admin
                FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $darkModeColumnExists = false;

    try {
        $columnCheck = $pdo->query("SHOW COLUMNS FROM admin_settings LIKE 'dark_mode_enabled'");
        $darkModeColumnExists = (bool) $columnCheck->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Admin settings schema inspection failed: ' . $e->getMessage());
    }

    if (!$darkModeColumnExists) {
        $pdo->exec("
            ALTER TABLE admin_settings
            ADD COLUMN dark_mode_enabled TINYINT(1) NOT NULL DEFAULT 0
            AFTER sidebar_collapsed
        ");
    }

    $ensured = true;
}

function normalizeAdminSettingsInput(array $input): array
{
    $defaults = adminSettingsDefaults();
    $allowedLandingPages = array_keys(adminSettingsLandingPages());
    $allowedTimeouts = [15, 30, 45, 60, 90, 120, 180, 240];

    $landingPage = (string) ($input['landing_page'] ?? $defaults['landing_page']);
    if (!in_array($landingPage, $allowedLandingPages, true)) {
        $landingPage = $defaults['landing_page'];
    }

    $sessionTimeoutMinutes = (int) ($input['session_timeout_minutes'] ?? $defaults['session_timeout_minutes']);
    if (!in_array($sessionTimeoutMinutes, $allowedTimeouts, true)) {
        $sessionTimeoutMinutes = $defaults['session_timeout_minutes'];
    }

    $toggleKeys = [
        'sidebar_collapsed',
        'dark_mode_enabled',
        'notify_pending_admins',
        'notify_pending_cadets',
        'notify_pending_excuses',
        'notify_events',
        'notify_announcements',
    ];

    $normalized = [
        'landing_page' => $landingPage,
        'session_timeout_minutes' => $sessionTimeoutMinutes,
    ];

    foreach ($toggleKeys as $key) {
        $normalized[$key] = !empty($input[$key]) ? 1 : 0;
    }

    return $normalized;
}

function getAdminSettings(PDO $pdo, int $adminId, bool $forceRefresh = false): array
{
    static $cache = [];

    ensureAdminSettingsTable($pdo);

    if ($adminId <= 0) {
        return adminSettingsDefaults();
    }

    if (!$forceRefresh && isset($cache[$adminId])) {
        return $cache[$adminId];
    }

    $defaults = adminSettingsDefaults();
    $stmt = $pdo->prepare("
        SELECT
            landing_page,
            sidebar_collapsed,
            dark_mode_enabled,
            session_timeout_minutes,
            notify_pending_admins,
            notify_pending_cadets,
            notify_pending_excuses,
            notify_events,
            notify_announcements,
            created_at,
            updated_at
        FROM admin_settings
        WHERE admin_id = ?
        LIMIT 1
    ");
    $stmt->execute([$adminId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $settings = array_merge($defaults, $row);
    $settings['admin_id'] = $adminId;

    foreach ([
        'sidebar_collapsed',
        'dark_mode_enabled',
        'session_timeout_minutes',
        'notify_pending_admins',
        'notify_pending_cadets',
        'notify_pending_excuses',
        'notify_events',
        'notify_announcements',
    ] as $intKey) {
        $settings[$intKey] = (int) ($settings[$intKey] ?? 0);
    }

    $cache[$adminId] = $settings;

    return $settings;
}

function saveAdminSettings(PDO $pdo, int $adminId, array $input): array
{
    ensureAdminSettingsTable($pdo);

    if ($adminId <= 0) {
        throw new InvalidArgumentException('A valid admin ID is required to save settings.');
    }

    $settings = normalizeAdminSettingsInput($input);

    $stmt = $pdo->prepare("
        INSERT INTO admin_settings (
            admin_id,
            landing_page,
            sidebar_collapsed,
            dark_mode_enabled,
            session_timeout_minutes,
            notify_pending_admins,
            notify_pending_cadets,
            notify_pending_excuses,
            notify_events,
            notify_announcements
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            landing_page = VALUES(landing_page),
            sidebar_collapsed = VALUES(sidebar_collapsed),
            dark_mode_enabled = VALUES(dark_mode_enabled),
            session_timeout_minutes = VALUES(session_timeout_minutes),
            notify_pending_admins = VALUES(notify_pending_admins),
            notify_pending_cadets = VALUES(notify_pending_cadets),
            notify_pending_excuses = VALUES(notify_pending_excuses),
            notify_events = VALUES(notify_events),
            notify_announcements = VALUES(notify_announcements),
            updated_at = CURRENT_TIMESTAMP
    ");
    $stmt->execute([
        $adminId,
        $settings['landing_page'],
        $settings['sidebar_collapsed'],
        $settings['dark_mode_enabled'],
        $settings['session_timeout_minutes'],
        $settings['notify_pending_admins'],
        $settings['notify_pending_cadets'],
        $settings['notify_pending_excuses'],
        $settings['notify_events'],
        $settings['notify_announcements'],
    ]);

    return getAdminSettings($pdo, $adminId, true);
}

function getAdminLandingPage(PDO $pdo, int $adminId): string
{
    $settings = getAdminSettings($pdo, $adminId);
    $landingPages = adminSettingsLandingPages();
    $landingPage = (string) ($settings['landing_page'] ?? 'dashboard.php');

    return isset($landingPages[$landingPage]) ? $landingPage : 'dashboard.php';
}

function getAdminLandingPath(PDO $pdo, int $adminId): string
{
    return 'admin/' . ltrim(getAdminLandingPage($pdo, $adminId), '/');
}

function getAdminSessionTimeoutSeconds(PDO $pdo, int $adminId, int $fallbackSeconds = 1800): int
{
    if ($adminId <= 0) {
        return $fallbackSeconds;
    }

    $settings = getAdminSettings($pdo, $adminId);
    $minutes = (int) ($settings['session_timeout_minutes'] ?? 0);

    if ($minutes <= 0) {
        return $fallbackSeconds;
    }

    return $minutes * 60;
}

function isAdminDarkModeEnabled(PDO $pdo, int $adminId): bool
{
    if ($adminId <= 0) {
        return false;
    }

    $settings = getAdminSettings($pdo, $adminId);

    return !empty($settings['dark_mode_enabled']);
}
