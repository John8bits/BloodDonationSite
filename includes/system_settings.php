<?php

function blife_system_setting(PDO $pdo, string $key, string $default = ''): string
{
    static $cache = [];
    if (isset($cache[$key])) return $cache[$key];
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM platform_settings WHERE setting_key = :setting_key LIMIT 1');
        $stmt->execute([':setting_key' => $key]);
        $value = $stmt->fetchColumn();
        return $cache[$key] = is_string($value) ? $value : $default;
    } catch (Throwable $error) {
        return $cache[$key] = $default;
    }
}

function blife_system_setting_int(PDO $pdo, string $key, int $default, int $minimum, int $maximum): int
{
    $value = filter_var(blife_system_setting($pdo, $key, (string) $default), FILTER_VALIDATE_INT);
    return $value !== false && $value >= $minimum && $value <= $maximum ? $value : $default;
}

function blife_request_expiration_sql(PDO $pdo, string $alias = 'br'): string
{
    if (!preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]*\z/', $alias)) throw new InvalidArgumentException('Invalid SQL alias.');
    $days = blife_system_setting_int($pdo, 'request_expiration_days', 0, 0, 365);
    return $days > 0 ? "{$alias}.created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)" : '1=1';
}

function blife_offer_expiration_sql(PDO $pdo, string $alias = 'cp'): string
{
    if (!preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]*\z/', $alias)) throw new InvalidArgumentException('Invalid SQL alias.');
    $days = blife_system_setting_int($pdo, 'offer_expiration_days', 0, 0, 365);
    return $days > 0 ? "{$alias}.created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)" : '1=1';
}
