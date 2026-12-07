<?php

    session_start();
    if (in_array(($_SESSION['role'] ?? ''), ['user', 'admin'], true) && session_id() !== '') {
        try {
            require_once __DIR__ . '/config/database.php';
            $pdo = (new Database())->getConnection();
            $tableName = ($_SESSION['role'] ?? '') === 'admin' ? 'admin_sessions' : 'member_sessions';
            $exists = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name');
            $exists->execute([':table_name' => $tableName]);
            if ((int)$exists->fetchColumn() > 0) {
                $pdo->prepare("UPDATE {$tableName} SET revoked_at = NOW() WHERE session_hash = :hash AND user_id = :user_id AND revoked_at IS NULL")
                    ->execute([':hash' => hash('sha256', session_id()), ':user_id' => (int)($_SESSION['user_id'] ?? 0)]);
            }
        } catch (Throwable $error) {
            // Logout must continue even if session-record cleanup is unavailable.
        }
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        $expiredCookie = [
            'expires' => time() - 3600,
            'path' => $cookie['path'] ?: '/',
            'secure' => (bool) $cookie['secure'],
            'httponly' => (bool) $cookie['httponly']
        ];
        if (!empty($cookie['domain'])) $expiredCookie['domain'] = $cookie['domain'];
        if (!empty($cookie['samesite'])) $expiredCookie['samesite'] = $cookie['samesite'];
        setcookie(session_name(), '', $expiredCookie);
    }
    $sessionEnded = session_destroy();

    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
    if (strcasecmp((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0) {
        header('Content-Type: application/json; charset=utf-8');
        if (!$sessionEnded) http_response_code(500);
        echo json_encode(['success' => $sessionEnded, 'redirect' => 'index.php']);
        exit;
    }
    header('Location: index.php');
    exit;

?>
