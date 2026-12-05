<?php

/*
|--------------------------------------------------------------------------
| Auth / role helpers
|--------------------------------------------------------------------------
| Small shared helpers so every protected page checks login state and
| role the same way instead of repeating the same `if` block everywhere.
| Include this AFTER session_start().
*/

function current_user_id()
{
    return $_SESSION['user_id'] ?? null;
}

function current_role(): string
{
    return $_SESSION['role'] ?? 'user';
}

function is_logged_in(): bool
{
    if (!isset($_SESSION['user_id'])) return false;
    static $checked = [];
    $key = (int) $_SESSION['user_id'] . ':' . session_id();
    if (isset($checked[$key])) return $checked[$key];
    try {
        require_once __DIR__ . '/database.php';
        $pdo = (new Database())->getConnection();
        $stmt = $pdo->prepare('SELECT auth_version FROM uinfo WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $_SESSION['user_id']]);
        $version = $stmt->fetchColumn();
        if ($version === false || (int) $version !== (int) ($_SESSION['auth_version'] ?? 0)) {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
            return $checked[$key] = false;
        }
        return $checked[$key] = true;
    } catch (PDOException $error) {
        // Existing installations continue to work until the reset migration is applied.
        if ($error->getCode() === '42S22') return $checked[$key] = true;
        error_log('BLife PH session version check failed.');
        return $checked[$key] = false;
    }
}

function is_admin(): bool
{
    return current_role() === 'admin';
}

function platform_maintenance_enabled(): bool
{
    try {
        require_once __DIR__ . '/database.php';
        $pdo = (new Database())->getConnection();
        $tableCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'platform_settings'");
        if ((int) $tableCheck->fetchColumn() === 0) return false;
        $stmt = $pdo->prepare("SELECT setting_value FROM platform_settings WHERE setting_key = 'maintenance_mode' LIMIT 1");
        $stmt->execute();
        return $stmt->fetchColumn() === '1';
    } catch (Throwable $error) {
        error_log('BLife PH maintenance setting lookup failed: ' . $error->getMessage());
        return false;
    }
}

function enforce_platform_maintenance(): void
{
    if (PHP_SAPI === 'cli' || is_admin()) return;
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (in_array($script, ['login.php', 'login_process.php', 'logout.php'], true)) return;
    if (!platform_maintenance_enabled()) return;

    $scriptDirectory = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
    if (in_array(basename($scriptDirectory), ['admin', 'dashboard', 'clinic'], true)) {
        $scriptDirectory = dirname($scriptDirectory);
    }
    $loginUrl = rtrim($scriptDirectory, '/') . '/login.php';
    if ($loginUrl === '/login.php') $loginUrl = '/login.php';
    http_response_code(503);
    header('Retry-After: 1800');
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Maintenance | BLife PH</title><body style="font-family:Arial,sans-serif;background:#f5f7fa;color:#1c2a42;display:grid;min-height:100vh;place-items:center;margin:0"><main style="max-width:560px;padding:40px;text-align:center;background:white;border:1px solid #e2e8f0;border-radius:18px"><h1>We’ll be back soon</h1><p>BLife PH is temporarily unavailable while maintenance is in progress.</p><a href="' . htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8') . '" style="color:#c52234">Administrator sign in</a></main></body></html>';
    exit;
}

function touch_admin_login_session(): void
{
    if (!is_admin() || session_id() === '') return;
    try {
        require_once __DIR__ . '/database.php';
        $pdo = (new Database())->getConnection();
        $exists = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_sessions'");
        if ((int) $exists->fetchColumn() === 0) return;
        $pdo->prepare('UPDATE admin_sessions SET revoked_at = NOW() WHERE user_id = :user_id AND revoked_at IS NULL AND last_seen_at < DATE_SUB(NOW(), INTERVAL 30 DAY)')
            ->execute([':user_id' => (int) current_user_id()]);
        $hash = hash('sha256', session_id());
        $stmt = $pdo->prepare('SELECT id, revoked_at FROM admin_sessions WHERE session_hash = :hash AND user_id = :user_id LIMIT 1');
        $stmt->execute([':hash' => $hash, ':user_id' => (int) current_user_id()]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($record && $record['revoked_at'] !== null) {
            $_SESSION = [];
            session_destroy();
            header('Location: ../login.php?session=revoked');
            exit;
        }
        if ($record) {
            $pdo->prepare('UPDATE admin_sessions SET last_seen_at = NOW() WHERE id = :id')->execute([':id' => (int) $record['id']]);
        } else {
            $pdo->prepare('INSERT INTO admin_sessions (user_id, session_hash, user_agent) VALUES (:user_id, :hash, :user_agent)')
                ->execute([':user_id' => (int) current_user_id(), ':hash' => $hash, ':user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
        }
    } catch (Throwable $error) {
        error_log('BLife PH admin session tracking failed: ' . $error->getMessage());
    }
}

function is_clinic(): bool
{
    return current_role() === 'clinic';
}

function role_home_path(string $fromRoot = ''): string
{
    if (is_admin()) return $fromRoot . 'admin/dashboard.php';
    if (is_clinic()) return $fromRoot . 'clinic/dashboard.php';
    return $fromRoot . 'dashboard/dashboard.php';
}

function consume_login_success_flash(): bool
{
    if (!is_logged_in() || empty($_SESSION['login_success_flash'])) return false;
    unset($_SESSION['login_success_flash']);
    return true;
}

function prevent_authenticated_page_cache(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
}

function require_clinic(string $loginPath = '../login.php', string $userHomePath = '../dashboard/dashboard.php'): void
{
    prevent_authenticated_page_cache();
    if (!is_logged_in()) {
        header('Location: ' . $loginPath);
        exit;
    }
    if (!is_clinic()) {
        header('Location: ' . role_home_path('../'));
        exit;
    }
}

/**
 * Call at the top of any page that requires a logged-in user.
 * $loginPath is relative to the page calling this function.
 */
function require_login(string $loginPath = 'login.php'): void
{
    prevent_authenticated_page_cache();
    if (!is_logged_in()) {
        header("Location: " . $loginPath);
        exit;
    }
}

/**
 * Call at the top of any page that is admin-only. Logged-out users are
 * sent to login; logged-in non-admins are sent back to their dashboard
 * instead of an error page, since this is a routing decision, not a
 * security boundary they're trying to break.
 */
function require_admin(string $loginPath = '../login.php', string $userHomePath = '../dashboard/dashboard.php'): void
{
    prevent_authenticated_page_cache();
    if (!is_logged_in()) {
        header("Location: " . $loginPath);
        exit;
    }

    if (!is_admin()) {
        header("Location: " . role_home_path('../'));
        exit;
    }
    touch_admin_login_session();
}

enforce_platform_maintenance();
