<?php

if (!isset($pdo)) {
    require_once '../config/database.php';
}

if (!function_exists('isAdminLoggedIn') || !function_exists('logActivity')) {
    require_once '../includes/auth_check.php';
}

if (!function_exists('archiveTableHasColumn')) {
    function archiveTableHasColumn(PDO $pdo, string $table, string $column): bool
    {
        static $cache = [];

        $cache_key = $table . '.' . $column;
        if (array_key_exists($cache_key, $cache)) {
            return $cache[$cache_key];
        }

        try {
            $quoted_column = $pdo->quote($column);
            $stmt = $pdo->query("SHOW COLUMNS FROM `$table` LIKE $quoted_column");
            $cache[$cache_key] = $stmt ? (bool)$stmt->fetch(PDO::FETCH_ASSOC) : false;
        } catch (Throwable $e) {
            $cache[$cache_key] = false;
        }

        return $cache[$cache_key];
    }
}

function moveToArchive($type, $id, $reason = '')
{
    global $pdo;

    if (!isAdminLoggedIn()) {
        return false;
    }

    $deleted_by = (int)($_SESSION['admin_id'] ?? 0);
    $id = (int)$id;
    $type = trim((string)$type);
    $reason = trim((string)$reason);

    if ($deleted_by <= 0 || $id <= 0) {
        return false;
    }

    try {
        $pdo->beginTransaction();

        switch ($type) {
            case 'admin':
                $stmt = $pdo->prepare("
                    SELECT id, username, email, password, full_name, role,
                           account_status, status_reason, profile_image, last_login
                    FROM admins
                    WHERE id = ?
                ");
                $stmt->execute([$id]);
                $admin = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$admin) {
                    $pdo->rollBack();
                    return false;
                }

                if ((int)$admin['id'] === $deleted_by) {
                    $pdo->rollBack();
                    return false;
                }

                $replacement_admin_id = $deleted_by;

                $checkAdminStmt = $pdo->prepare("SELECT id FROM admins WHERE id = ?");
                $checkAdminStmt->execute([$replacement_admin_id]);
                if (!$checkAdminStmt->fetchColumn()) {
                    $pdo->rollBack();
                    return false;
                }

                $stmt = $pdo->prepare("
                    INSERT INTO admin_archives
                    (
                        original_id, username, email, password, full_name, role,
                        account_status, profile_image, last_login, deleted_by, reason, deleted_at
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    $admin['id'],
                    $admin['username'] ?? '',
                    $admin['email'] ?? '',
                    $admin['password'] ?? '',
                    $admin['full_name'] ?? '',
                    $admin['role'] ?? 'admin',
                    $admin['account_status'] ?? 'pending',
                    $admin['profile_image'] ?? null,
                    $admin['last_login'] ?? null,
                    $deleted_by,
                    $reason
                ]);

                $reassignQueries = [
                    ['table' => 'cadet_accounts', 'column' => 'created_by', 'sql' => "UPDATE cadet_accounts SET created_by = ? WHERE created_by = ?"],
                    ['table' => 'announcements', 'column' => 'created_by', 'sql' => "UPDATE announcements SET created_by = ? WHERE created_by = ?"],
                    ['table' => 'events', 'column' => 'created_by', 'sql' => "UPDATE events SET created_by = ? WHERE created_by = ?"],
                    ['table' => 'event_qr_logs', 'column' => 'generated_by', 'sql' => "UPDATE event_qr_logs SET generated_by = ? WHERE generated_by = ?"],
                    ['table' => 'admin_settings', 'column' => 'admin_id', 'sql' => "UPDATE admin_settings SET admin_id = ? WHERE admin_id = ?"],
                    ['table' => 'admin_status_logs', 'column' => 'admin_id', 'sql' => "UPDATE admin_status_logs SET admin_id = ? WHERE admin_id = ?"],
                    ['table' => 'admin_status_logs', 'column' => 'changed_by_admin_id', 'sql' => "UPDATE admin_status_logs SET changed_by_admin_id = ? WHERE changed_by_admin_id = ?"]
                ];

                foreach ($reassignQueries as $query) {
                    if (!archiveTableHasColumn($pdo, $query['table'], $query['column'])) {
                        continue;
                    }

                    $reassignStmt = $pdo->prepare($query['sql']);
                    $reassignStmt->execute([$replacement_admin_id, $admin['id']]);
                }

                $nullifyQueries = [
                    ['table' => 'cadet_accounts', 'column' => 'archived_by', 'sql' => "UPDATE cadet_accounts SET archived_by = NULL WHERE archived_by = ?"],
                    ['table' => 'excuse_action_logs', 'column' => 'performed_by_admin_id', 'sql' => "UPDATE excuse_action_logs SET performed_by_admin_id = NULL WHERE performed_by_admin_id = ?"],
                    ['table' => 'events', 'column' => 'deleted_by', 'sql' => "UPDATE events SET deleted_by = NULL WHERE deleted_by = ?"]
                ];

                foreach ($nullifyQueries as $query) {
                    if (!archiveTableHasColumn($pdo, $query['table'], $query['column'])) {
                        continue;
                    }

                    $nullifyStmt = $pdo->prepare($query['sql']);
                    $nullifyStmt->execute([$admin['id']]);
                }

                logActivity(
                    'admin_deleted',
                    "Archived admin: {$admin['username']} (ID: {$admin['id']}) and reassigned dependent records to admin ID {$replacement_admin_id}"
                );

                $stmt = $pdo->prepare("DELETE FROM admins WHERE id = ?");
                $stmt->execute([$id]);

                $pdo->commit();
                return true;

            case 'cadet':
                $stmt = $pdo->prepare("
                    SELECT id, email, password, first_name, last_name, gender, middle_name,
                           course, platoon, company, dob, place_of_birth, cp_number,
                           present_address, permanent_address, mothers_name, fathers_name,
                           emergency_name, emergency_address, emergency_cp, profile_image,
                           status, last_login, created_by
                    FROM cadet_accounts
                    WHERE id = ?
                ");
                $stmt->execute([$id]);
                $cadet = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$cadet) {
                    $pdo->rollBack();
                    return false;
                }

                $stmt = $pdo->prepare("
                    INSERT INTO cadet_archives
                    (
                        original_id, email, password, first_name, last_name, gender, middle_name,
                        dob, place_of_birth, cp_number, present_address, permanent_address,
                        course, company, platoon, mothers_name, fathers_name, emergency_name,
                        emergency_address, emergency_cp, profile_image, status, last_login,
                        created_by, deleted_by, reason, deleted_at
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    $cadet['id'],
                    $cadet['email'] ?? '',
                    $cadet['password'] ?? '',
                    $cadet['first_name'] ?? '',
                    $cadet['last_name'] ?? '',
                    $cadet['gender'] ?? null,
                    $cadet['middle_name'] ?? '',
                    $cadet['dob'] ?? null,
                    $cadet['place_of_birth'] ?? null,
                    $cadet['cp_number'] ?? null,
                    $cadet['present_address'] ?? null,
                    $cadet['permanent_address'] ?? null,
                    $cadet['course'] ?? '',
                    $cadet['company'] ?? '',
                    $cadet['platoon'] ?? '',
                    $cadet['mothers_name'] ?? '',
                    $cadet['fathers_name'] ?? '',
                    $cadet['emergency_name'] ?? null,
                    $cadet['emergency_address'] ?? null,
                    $cadet['emergency_cp'] ?? null,
                    $cadet['profile_image'] ?? null,
                    $cadet['status'] ?? 'pending',
                    $cadet['last_login'] ?? null,
                    $cadet['created_by'] ?? null,
                    $deleted_by,
                    $reason
                ]);

                logActivity('cadet_deleted', "Archived cadet: {$cadet['email']} (ID: {$cadet['id']})");

                $stmt = $pdo->prepare("DELETE FROM cadet_accounts WHERE id = ?");
                $stmt->execute([$id]);

                $pdo->commit();
                return true;

            default:
                $pdo->rollBack();
                return false;
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log("Move to archive error: " . $e->getMessage() . " - Type: $type, ID: $id");
        return false;
    }
}

function restoreFromArchive($type, $archive_id, $set_pending = true)
{
    global $pdo;

    if (!isAdminLoggedIn()) {
        return false;
    }

    $archive_id = (int)$archive_id;
    $type = trim((string)$type);

    if ($archive_id <= 0) {
        return false;
    }

    try {
        $pdo->beginTransaction();

        switch ($type) {
            case 'admin':
                $stmt = $pdo->prepare("SELECT * FROM admin_archives WHERE id = ?");
                $stmt->execute([$archive_id]);
                $admin = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$admin) {
                    $pdo->rollBack();
                    return false;
                }

                $check_stmt = $pdo->prepare("SELECT id FROM admins WHERE username = ? OR email = ?");
                $check_stmt->execute([$admin['username'], $admin['email']]);

                if ($check_stmt->rowCount() > 0) {
                    $pdo->rollBack();
                    return false;
                }

                $status = $set_pending ? 'pending' : ($admin['account_status'] ?? 'pending');
                $status_reason = $set_pending
                    ? 'Restored from archive - requires re-approval'
                    : ($admin['reason'] ?? 'Restored from archive');

                $stmt = $pdo->prepare("
                    INSERT INTO admins
                    (
                        username, email, password, full_name, role, account_status, status_reason,
                        profile_image, last_login, created_at, updated_at
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                $stmt->execute([
                    $admin['username'],
                    $admin['email'],
                    $admin['password'],
                    $admin['full_name'],
                    $admin['role'] ?? 'admin',
                    $status,
                    $status_reason,
                    $admin['profile_image'] ?? null,
                    $admin['last_login'] ?? null
                ]);

                logActivity(
                    'admin_restored',
                    "Restored admin: {$admin['username']} (ID: {$admin['original_id']}) - Status: {$status}"
                );

                $stmt = $pdo->prepare("DELETE FROM admin_archives WHERE id = ?");
                $stmt->execute([$archive_id]);

                $pdo->commit();
                return true;

            case 'cadet':
                $stmt = $pdo->prepare("SELECT * FROM cadet_archives WHERE id = ?");
                $stmt->execute([$archive_id]);
                $cadet = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$cadet) {
                    $pdo->rollBack();
                    return false;
                }

                $check_stmt = $pdo->prepare("SELECT id FROM cadet_accounts WHERE email = ?");
                $check_stmt->execute([$cadet['email']]);

                if ($check_stmt->rowCount() > 0) {
                    $pdo->rollBack();
                    return false;
                }

                $status = $set_pending ? 'pending' : ($cadet['status'] ?? 'pending');

                $stmt = $pdo->prepare("
                    INSERT INTO cadet_accounts
                    (
                        email, password, first_name, last_name, gender, middle_name,
                        course, platoon, company, dob, place_of_birth, cp_number,
                        present_address, permanent_address, mothers_name, fathers_name,
                        emergency_name, emergency_address, emergency_cp, profile_image,
                        status, last_login, created_by, created_at, updated_at
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                $stmt->execute([
                    $cadet['email'],
                    $cadet['password'],
                    $cadet['first_name'],
                    $cadet['last_name'],
                    $cadet['gender'] ?? null,
                    $cadet['middle_name'],
                    $cadet['course'],
                    $cadet['platoon'],
                    $cadet['company'],
                    $cadet['dob'] ?: null,
                    $cadet['place_of_birth'] ?? null,
                    $cadet['cp_number'] ?? null,
                    $cadet['present_address'] ?? null,
                    $cadet['permanent_address'] ?? null,
                    $cadet['mothers_name'],
                    $cadet['fathers_name'],
                    $cadet['emergency_name'] ?? null,
                    $cadet['emergency_address'] ?? null,
                    $cadet['emergency_cp'] ?? null,
                    $cadet['profile_image'] ?? null,
                    $status,
                    $cadet['last_login'] ?? null,
                    $cadet['created_by'] ?: null
                ]);

                logActivity(
                    'cadet_restored',
                    "Restored cadet: {$cadet['email']} - Status: {$status}"
                );

                $stmt = $pdo->prepare("DELETE FROM cadet_archives WHERE id = ?");
                $stmt->execute([$archive_id]);

                $pdo->commit();
                return true;

            default:
                $pdo->rollBack();
                return false;
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log("Restore error: " . $e->getMessage() . " - Type: $type, Archive ID: $archive_id");
        return false;
    }
}

function permanentDeleteFromArchive($type, $archive_id)
{
    global $pdo;

    if (!isAdminLoggedIn()) {
        return false;
    }

    $archive_id = (int)$archive_id;
    $type = trim((string)$type);

    if ($archive_id <= 0) {
        return false;
    }

    switch ($type) {
        case 'admin':
            $stmt = $pdo->prepare("SELECT username FROM admin_archives WHERE id = ?");
            $stmt->execute([$archive_id]);
            $admin = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($admin) {
                logActivity('admin_permanently_deleted', "Permanently deleted admin: {$admin['username']}");
            }

            $stmt = $pdo->prepare("DELETE FROM admin_archives WHERE id = ?");
            return $stmt->execute([$archive_id]);

        case 'cadet':
            $stmt = $pdo->prepare("SELECT email FROM cadet_archives WHERE id = ?");
            $stmt->execute([$archive_id]);
            $cadet = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($cadet) {
                logActivity('cadet_permanently_deleted', "Permanently deleted cadet: {$cadet['email']}");
            }

            $stmt = $pdo->prepare("DELETE FROM cadet_archives WHERE id = ?");
            return $stmt->execute([$archive_id]);

        default:
            return false;
    }
}

function getArchiveStats()
{
    global $pdo;

    $stats = [
        'total_archived'  => 0,
        'admin_archives'  => 0,
        'cadet_archives'  => 0,
        'recent_archives' => 0
    ];

    try {
        $stmt = $pdo->query("SELECT COUNT(*) AS count FROM admin_archives");
        $stats['admin_archives'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];

        $stmt = $pdo->query("SELECT COUNT(*) AS count FROM cadet_archives");
        $stats['cadet_archives'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];

        $stats['total_archived'] = $stats['admin_archives'] + $stats['cadet_archives'];

        $stmt = $pdo->prepare("
            SELECT COUNT(*) AS count
            FROM (
                SELECT deleted_at FROM admin_archives WHERE deleted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                UNION ALL
                SELECT deleted_at FROM cadet_archives WHERE deleted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            ) AS recent_archives
        ");
        $stmt->execute();
        $stats['recent_archives'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        error_log("Archive stats error: " . $e->getMessage());
    }

    return $stats;
}
