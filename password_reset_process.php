<?php
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/password_reset.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

function reset_reply(array $data, int $status = 200, ?float $started = null): void
{
    if ($started !== null) {
        // Keep known and unknown addresses on the same response timeline.
        $remaining = 7.0 - (microtime(true) - $started);
        if ($remaining > 0) usleep((int) ($remaining * 1000000));
    }
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reset_reply(['success' => false, 'message' => 'Invalid request.'], 405);
if (!isset($_SESSION['csrf_token'], $_POST['csrf_token']) || !is_string($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    reset_reply(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.'], 403);
}
foreach ($_POST as $value) {
    if (!is_string($value)) reset_reply(['success' => false, 'message' => 'Invalid form data.'], 400);
}
$action = $_POST['action'] ?? '';
$started = microtime(true);
$stage = 'configuration';
try {
    $secret = blife_password_reset_secret();
    $serverName = strtolower((string) ($_SERVER['SERVER_NAME'] ?? ''));
    $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $localRequest = in_array($serverName, ['localhost', '127.0.0.1', '::1'], true)
        && in_array($remoteAddress, ['127.0.0.1', '::1'], true);
    if (((($_ENV['BLIFE_APP_ENV'] ?? (getenv('BLIFE_APP_ENV') ?: '')) === 'production') || !$localRequest) &&
        (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') && (int) ($_SERVER['SERVER_PORT'] ?? 0) !== 443) {
        reset_reply(['success' => false, 'message' => 'A secure connection is required.'], 403);
    }
    $stage = 'database';
    $pdo = (new Database())->getConnection();
    $stage = 'schema';
    $schema = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND ((TABLE_NAME IN ('password_resets', 'password_reset_rate_limits')) OR (TABLE_NAME = 'uinfo' AND COLUMN_NAME = 'auth_version'))")->fetchAll(PDO::FETCH_ASSOC);
    $columns = [];
    foreach ($schema as $column) $columns[$column['TABLE_NAME']][$column['COLUMN_NAME']] = true;
    if (empty($columns['password_resets']['otp_hash']) || empty($columns['password_reset_rate_limits']['scope_hash']) || empty($columns['uinfo']['auth_version'])) {
        throw new RuntimeException('Password reset migration is missing.');
    }

    if ($action === 'send' || $action === 'resend') {
        $generic = 'If that email address is registered, a verification code has been sent.';
        $flow = $_SESSION['password_reset_flow'] ?? null;
        if ($action === 'send') {
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            if (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                reset_reply(['success' => false, 'message' => 'Enter a valid email address.'], 422);
            }
            if (is_array($flow) && ($flow['email'] ?? '') === $email && (int) ($flow['reset_id'] ?? 0) > 0 &&
                (int) ($flow['resend_at'] ?? 0) > time()) {
                blife_password_reset_audit('existing_code_reused_during_cooldown', $email, (int) $flow['reset_id']);
                reset_reply(['success' => true, 'message' => $generic,
                    'expires_in' => max(0, (int) $flow['expires_at'] - time()),
                    'resend_in' => max(0, (int) $flow['resend_at'] - time())], 200, $started);
            }
        } else {
            if (!is_array($flow) || empty($flow['email']) || (int) ($flow['started_at'] ?? 0) < time() - 1800) {
                reset_reply(['success' => false, 'message' => 'Start a new password reset request.'], 400);
            }
            $email = (string) $flow['email'];
            $wait = (int) ($flow['resend_at'] ?? 0) - time();
            if ($wait > 0) reset_reply(['success' => false, 'message' => 'Please wait before requesting another code.', 'retry_after' => $wait], 429);
        }

        $stage = 'request_rate_limit';
        $pdo->beginTransaction();
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $ipAllowed = blife_password_reset_rate_allow($pdo, 'ip', $ip, 20, $secret);
        $emailAllowed = blife_password_reset_rate_allow($pdo, 'email', $email, 5, $secret);
        if (!$ipAllowed || !$emailAllowed) {
            blife_password_reset_audit(!$ipAllowed ? 'send_skipped_ip_rate_limit' : 'send_skipped_email_rate_limit', $email);
            $pdo->commit();
            reset_reply(['success' => false, 'message' => 'Too many code requests. Please try again later.'], 429, $started);
        }
        $userId = 0;
        $recipient = null;
        if ($ipAllowed && $emailAllowed) {
            $stage = 'account_lookup';
            $user = $pdo->prepare('SELECT id, email FROM uinfo WHERE email = :email LIMIT 1');
            $user->execute([':email' => $email]);
            $account = $user->fetch(PDO::FETCH_ASSOC);
            $userId = (int) ($account['id'] ?? 0);
            if ($userId > 0) $recipient = (string) $account['email'];
            blife_password_reset_audit($userId > 0 ? 'account_lookup_found' : 'account_lookup_not_found', $email);
            if ($userId > 0) {
                $recent = $pdo->prepare('SELECT resend_available_at FROM password_resets WHERE user_id = :user_id ORDER BY id DESC LIMIT 1 FOR UPDATE');
                $recent->execute([':user_id' => $userId]);
                $nextSend = $recent->fetchColumn();
                if ($nextSend !== false && strtotime($nextSend . ' UTC') > time()) {
                    blife_password_reset_audit('send_skipped_account_cooldown', $recipient);
                    $userId = 0;
                }
            }
        }
        $resetId = 0;
        $otp = null;
        $stage = 'code_creation';
        if ($userId > 0) {
            [$resetId, $otp] = blife_password_reset_issue($pdo, $userId, $secret);
        }
        $pdo->commit();
        if ($resetId > 0) blife_password_reset_audit('recovery_record_created', $recipient, $resetId);

        $_SESSION['password_reset_flow'] = [
            'email' => $email, 'user_id' => $userId, 'reset_id' => $resetId,
            'expires_at' => time() + 300, 'resend_at' => time() + 60,
            'started_at' => $action === 'resend' ? (int) $flow['started_at'] : time(),
            'attempts' => 0
        ];
        if ($otp !== null) {
            blife_password_reset_audit('mailer_invoked', $recipient, $resetId);
            try {
                blife_password_reset_send_email($recipient, $otp);
                blife_password_reset_audit('smtp_send_succeeded', $recipient, $resetId);
            } catch (Throwable $mailError) {
                $reason = strtolower($mailError->getMessage());
                $category = str_contains($reason, 'authenticate') ? 'smtp_authentication'
                    : (str_contains($reason, 'connect') ? 'smtp_connection'
                    : (str_contains($reason, 'timed out') ? 'smtp_timeout'
                    : (str_contains($reason, 'recipient') ? 'smtp_recipient' : 'smtp_delivery')));
                blife_password_reset_log_failure('verification_email_' . $category, $mailError);
                blife_password_reset_audit('smtp_send_failed', $recipient, $resetId);
                $pdo->prepare('UPDATE password_resets SET invalidated_at = UTC_TIMESTAMP() WHERE id = :id AND used_at IS NULL')->execute([':id' => $resetId]);
                $_SESSION['password_reset_flow']['reset_id'] = 0;
                $_SESSION['password_reset_flow']['user_id'] = 0;
            }
        } else {
            hash_hmac('sha256', $email . ':000000', $secret);
        }
        reset_reply(['success' => true, 'message' => $generic,
            'expires_in' => max(0, (int) $_SESSION['password_reset_flow']['expires_at'] - time()),
            'resend_in' => max(0, (int) $_SESSION['password_reset_flow']['resend_at'] - time())], 200, $started);
    }

    if ($action === 'verify') {
        $stage = 'code_verification';
        $otp = (string) ($_POST['otp'] ?? '');
        if (!preg_match('/\A[0-9]{6}\z/', $otp)) reset_reply(['success' => false, 'message' => 'Enter the six-digit code.'], 422);
        $pdo->beginTransaction();
        $verifyAllowed = blife_password_reset_rate_allow($pdo, 'ip', 'verify:' . (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 60, $secret);
        $pdo->commit();
        if (!$verifyAllowed) reset_reply(['success' => false, 'message' => 'Too many attempts. Try again later.'], 429);
        $flow = $_SESSION['password_reset_flow'] ?? null;
        if (!is_array($flow) || empty($flow['email']) || (int) ($flow['started_at'] ?? 0) < time() - 1800) {
            reset_reply(['success' => false, 'message' => 'Start a new password reset request.'], 400);
        }
        $attempts = (int) ($flow['attempts'] ?? 0);
        if ($attempts >= 5) reset_reply(['success' => false, 'message' => 'Too many attempts. Request a new code.'], 429);
        if ((int) $flow['expires_at'] < time()) reset_reply(['success' => false, 'message' => 'This code expired. Request a new one.'], 422);
        $_SESSION['password_reset_flow']['attempts'] = $attempts + 1;
        $resetId = (int) ($flow['reset_id'] ?? 0);
        $userId = (int) ($flow['user_id'] ?? 0);
        if (!$resetId || !$userId) {
            if ($attempts + 1 >= 5) reset_reply(['success' => false, 'message' => 'Too many attempts. Request a new code.'], 429);
            reset_reply(['success' => false, 'message' => 'Incorrect code. Try again.'], 422);
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT pr.id, pr.otp_hash, pr.attempts, pr.expires_at, pr.verified_at, pr.used_at, pr.invalidated_at, u.email FROM password_resets pr JOIN uinfo u ON u.id = pr.user_id WHERE pr.id = :id AND pr.user_id = :user_id FOR UPDATE');
        $stmt->execute([':id' => $resetId, ':user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['used_at'] !== null || $row['invalidated_at'] !== null || $row['verified_at'] !== null ||
            strtolower((string) $row['email']) !== (string) $flow['email']) {
            $pdo->rollBack();
            reset_reply(['success' => false, 'message' => 'This code is no longer valid. Request a new one.'], 422);
        }
        if (strtotime($row['expires_at'] . ' UTC') < time()) {
            $pdo->prepare('UPDATE password_resets SET invalidated_at = UTC_TIMESTAMP() WHERE id = :id')->execute([':id' => $resetId]);
            $pdo->commit();
            reset_reply(['success' => false, 'message' => 'This code expired. Request a new one.'], 422);
        }
        if ((int) $row['attempts'] >= 5) {
            $pdo->rollBack();
            reset_reply(['success' => false, 'message' => 'Too many attempts. Request a new code.'], 429);
        }
        $valid = hash_equals($row['otp_hash'], blife_password_reset_hash($resetId, $otp, $secret));
        if (!$valid) {
            $newAttempts = (int) $row['attempts'] + 1;
            $pdo->prepare('UPDATE password_resets SET attempts = :attempts, invalidated_at = CASE WHEN :locked = 1 THEN UTC_TIMESTAMP() ELSE invalidated_at END WHERE id = :id')
                ->execute([':attempts' => $newAttempts, ':locked' => $newAttempts >= 5 ? 1 : 0, ':id' => $resetId]);
            $pdo->commit();
            reset_reply(['success' => false, 'message' => $newAttempts >= 5 ? 'Too many attempts. Request a new code.' : 'Incorrect code. Try again.'], $newAttempts >= 5 ? 429 : 422);
        }
        $grant = bin2hex(random_bytes(32));
        $pdo->prepare('UPDATE password_resets SET verified_at = UTC_TIMESTAMP(), grant_hash = :grant_hash WHERE id = :id')
            ->execute([':grant_hash' => blife_password_reset_hash($resetId, $grant, $secret), ':id' => $resetId]);
        $pdo->commit();
        if (!session_regenerate_id(true)) throw new RuntimeException('Unable to establish reset session.');
        $_SESSION['password_reset_grant'] = ['user_id' => $userId, 'reset_id' => $resetId, 'token' => $grant,
            'email' => (string) $flow['email'], 'expires_at' => time() + 600];
        unset($_SESSION['password_reset_flow']);
        reset_reply(['success' => true, 'message' => 'Code verified. Create a new password.']);
    }

    if ($action === 'reset') {
        $stage = 'password_update';
        $grant = $_SESSION['password_reset_grant'] ?? null;
        if (!is_array($grant) || (int) ($grant['expires_at'] ?? 0) < time()) {
            unset($_SESSION['password_reset_grant']);
            reset_reply(['success' => false, 'message' => 'Verification expired. Request a new code.'], 403);
        }
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $errors = [];
        if (strlen($password) > 72) {
            $errors['password'] = 'Use 72 bytes or fewer for your password.';
        } elseif (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors['password'] = 'Use at least 8 characters, including uppercase, lowercase, and a number.';
        }
        if ($password !== $confirm) $errors['confirm_password'] = 'Passwords do not match.';
        if ($errors) reset_reply(['success' => false, 'errors' => $errors, 'message' => 'Check the password fields.'], 422);
        $resetId = (int) ($grant['reset_id'] ?? 0);
        $userId = (int) ($grant['user_id'] ?? 0);
        if (!$resetId || !$userId || empty($grant['token'])) reset_reply(['success' => false, 'message' => 'Verification is required.'], 403);
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT pr.grant_hash, pr.verified_at, pr.used_at, pr.invalidated_at, u.email FROM password_resets pr JOIN uinfo u ON u.id = pr.user_id WHERE pr.id = :id AND pr.user_id = :user_id FOR UPDATE');
        $stmt->execute([':id' => $resetId, ':user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $expectedGrant = blife_password_reset_hash($resetId, (string) $grant['token'], $secret);
        if (!$row || $row['used_at'] !== null || $row['invalidated_at'] !== null || $row['verified_at'] === null ||
            strtolower((string) $row['email']) !== (string) ($grant['email'] ?? '') ||
            strtotime($row['verified_at'] . ' UTC') < time() - 600 || !is_string($row['grant_hash']) || !hash_equals($row['grant_hash'], $expectedGrant)) {
            $pdo->rollBack();
            unset($_SESSION['password_reset_grant']);
            reset_reply(['success' => false, 'message' => 'Verification expired. Request a new code.'], 403);
        }
        $pdo->prepare('UPDATE uinfo SET password = :password, auth_version = auth_version + 1 WHERE id = :user_id')
            ->execute([':password' => password_hash($password, PASSWORD_DEFAULT), ':user_id' => $userId]);
        $pdo->prepare('UPDATE password_resets SET used_at = UTC_TIMESTAMP(), grant_hash = NULL WHERE id = :id')->execute([':id' => $resetId]);
        $pdo->prepare('UPDATE password_resets SET invalidated_at = UTC_TIMESTAMP(), grant_hash = NULL WHERE user_id = :user_id AND id <> :id AND used_at IS NULL AND invalidated_at IS NULL')
            ->execute([':user_id' => $userId, ':id' => $resetId]);
        foreach (['member_sessions', 'admin_sessions'] as $table) {
            $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table');
            $check->execute([':table' => $table]);
            if ((int) $check->fetchColumn() > 0) {
                $pdo->prepare("UPDATE {$table} SET revoked_at = UTC_TIMESTAMP() WHERE user_id = :user_id AND revoked_at IS NULL")
                    ->execute([':user_id' => $userId]);
            }
        }
        $pdo->commit();
        unset($_SESSION['password_reset_grant']);
        if (!session_regenerate_id(true)) throw new RuntimeException('Unable to complete reset session.');
        $notificationSent = true;
        try {
            blife_password_reset_send_email($row['email']);
        } catch (Throwable $mailError) {
            blife_password_reset_log_failure('password_change_notification', $mailError);
            $notificationSent = false;
        }
        reset_reply(['success' => true, 'message' => $notificationSent ? 'Password reset successfully. Sign in with your new password.' : 'Password reset successfully. The confirmation email could not be delivered.']);
    }
    reset_reply(['success' => false, 'message' => 'Invalid request.'], 400);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    blife_password_reset_log_failure($stage, $error);
    reset_reply(['success' => false, 'message' => 'Password reset is unavailable right now. Please try again later.'], 503, in_array($action, ['send', 'resend'], true) ? $started : null);
}
