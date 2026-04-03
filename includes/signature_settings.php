<?php

function ensureSignatureSettingsTable(PDO $pdo): void
{
    static $ensured = false;

    if ($ensured) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS signature_settings (
            id INT PRIMARY KEY AUTO_INCREMENT,
            setting_key VARCHAR(100) UNIQUE NOT NULL,
            setting_value TEXT NOT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $ensured = true;
}

function getSignatureSettings(PDO $pdo): array
{
    ensureSignatureSettingsTable($pdo);

    $defaults = [
        'admin_nco_name' => 'Sgt Joseph Christian R Ramos (Inf) PA',
        'admin_nco_role' => 'Admin NCO',
        'commandant_name' => 'CPT JUUNNIEL V GELBOLINGO (INF) PA',
        'commandant_role' => 'Commandant',
        'nstp_director_name' => 'RONIE D CABAÑAS',
        'nstp_director_role' => 'NSTP Director',
        'registrar_name' => 'GLIA L CHATTO',
        'registrar_role' => 'Campus Registrar Designate',
    ];

    $stmt = $pdo->query("SELECT setting_key, setting_value FROM signature_settings");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        if (isset($defaults[$row['setting_key']])) {
            $defaults[$row['setting_key']] = $row['setting_value'];
        }
    }

    return $defaults;
}

function saveSignatureSetting(PDO $pdo, string $key, string $value): void
{
    ensureSignatureSettingsTable($pdo);

    $stmt = $pdo->prepare("
        INSERT INTO signature_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");
    $stmt->execute([$key, $value]);
}

function saveAllSignatureSettings(PDO $pdo, array $settings): void
{
    $allowedKeys = [
        'admin_nco_name',
        'admin_nco_role',
        'commandant_name',
        'commandant_role',
        'nstp_director_name',
        'nstp_director_role',
        'registrar_name',
        'registrar_role',
    ];

    foreach ($allowedKeys as $key) {
        if (isset($settings[$key])) {
            saveSignatureSetting($pdo, $key, trim($settings[$key]));
        }
    }
}
