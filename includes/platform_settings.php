<?php

function blife_public_settings(): array
{
    static $settings = null;
    if (is_array($settings)) return $settings;
    $settings = [];
    try {
        require_once __DIR__ . '/../config/database.php';
        $pdo = (new Database())->getConnection();
        $exists = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'platform_settings'");
        if ((int) $exists->fetchColumn() > 0) {
            foreach ($pdo->query('SELECT setting_key, setting_value, updated_at FROM platform_settings')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $settings[$row['setting_key']] = $row['setting_value'];
                $settings[$row['setting_key'] . '_updated_at'] = $row['updated_at'];
            }
        }
    } catch (Throwable $error) {
        error_log('BLife PH public settings lookup failed: ' . $error->getMessage());
    }
    return $settings;
}

function blife_setting_date(array $settings, string $key, string $fallback = 'November 25, 2026'): string
{
    $timestamp = $settings[$key . '_updated_at'] ?? '';
    return is_string($timestamp) && $timestamp !== '' ? date('F j, Y', strtotime($timestamp)) : $fallback;
}
