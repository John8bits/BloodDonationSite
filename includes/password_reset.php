<?php

use PHPMailer\PHPMailer\PHPMailer;

function blife_password_reset_audit(string $event, string $email, int $resetId = 0): void
{
    $parts = explode('@', strtolower(trim($email)), 2);
    $masked = count($parts) === 2 && filter_var($email, FILTER_VALIDATE_EMAIL)
        ? substr($parts[0], 0, 1) . '***@' . $parts[1]
        : '[invalid recipient]';
    error_log('BLife PH password reset ' . $event . ' recipient=' . $masked .
        ($resetId > 0 ? ' reset_id=' . $resetId : ''));
}

function blife_password_reset_log_failure(string $stage, Throwable $error): void
{
    $message = $error->getMessage();
    foreach (['SMTP_PASSWORD', 'BLIFE_PASSWORD_RESET_HMAC_KEY'] as $key) {
        $value = (string) ($_ENV[$key] ?? (getenv($key) ?: ''));
        if ($value !== '') {
            $message = str_replace($value, '[redacted]', $message);
            if ($key === 'SMTP_PASSWORD') {
                $message = str_replace(preg_replace('/\s+/', '', $value), '[redacted]', $message);
            }
        }
    }
    $message = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email redacted]', $message);
    $message = preg_replace('/(?<!\d)\d{6}(?!\d)/', '[code redacted]', $message);
    $message = preg_replace('/\b(password|passphrase|secret|token|otp)\s*[=:]\s*\S+/i', '$1=[redacted]', $message);
    $message = substr(preg_replace('/[\r\n]+/', ' ', $message), 0, 500);
    error_log('BLife PH password reset failed at ' . $stage . ': ' . get_class($error) .
        ' code ' . (string) $error->getCode() . ': ' . $message);
}

function blife_password_reset_secret(): string
{
    static $secret = null;
    if ($secret !== null) return $secret;
    require_once __DIR__ . '/../vendor/autoload.php';
    $directory = trim((string) (getenv('BLIFE_CONFIG_DIR') ?: 'C:/xaamppfinal/blife-config'));
    if (!is_file(rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . '.env')) {
        throw new RuntimeException('Password reset configuration is unavailable.');
    }
    // Match the configuration loading used by the working SMTP test.
    Dotenv\Dotenv::createMutable($directory)->load();
    $encoded = trim((string) ($_ENV['BLIFE_PASSWORD_RESET_HMAC_KEY'] ?? (getenv('BLIFE_PASSWORD_RESET_HMAC_KEY') ?: '')));
    if (!preg_match('/\A[0-9a-fA-F]{64,}\z/', $encoded) || strlen($encoded) % 2 !== 0) {
        throw new RuntimeException('Password reset secret is not configured.');
    }
    $secret = hex2bin($encoded);
    if ($secret === false) throw new RuntimeException('Password reset secret is invalid.');
    return $secret;
}

function blife_password_reset_hash(int $resetId, string $value, string $secret): string
{
    return hash_hmac('sha256', $resetId . ':' . $value, $secret);
}

function blife_password_reset_send_email(string $recipient, ?string $otp = null): void
{
    $username = trim((string) ($_ENV['SMTP_USERNAME'] ?? (getenv('SMTP_USERNAME') ?: '')));
    $password = preg_replace('/\s+/', '', (string) ($_ENV['SMTP_PASSWORD'] ?? (getenv('SMTP_PASSWORD') ?: '')));
    if (!filter_var($username, FILTER_VALIDATE_EMAIL) || $password === '') {
        throw new RuntimeException('Password reset mail is not configured.');
    }
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = 'smtp.gmail.com';
    $mail->SMTPAuth = true;
    $mail->Username = $username;
    $mail->Password = $password;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = 587;
    $mail->CharSet = 'UTF-8';
    $mail->Timeout = 12;
    $mail->setFrom($username, 'BLife PH');
    $mail->addAddress($recipient);
    $mail->isHTML(true);
    $mail->Subject = $otp === null ? 'BLife PH password changed' : 'BLife PH password reset verification';
    $brand = '<div style="font-size:22px;font-weight:800;color:#c3212b">BLife PH</div>';
    $frameStart = '<div style="background:#f4f6f9;padding:24px;font-family:Arial,sans-serif;color:#1e293b"><div style="max-width:520px;margin:auto;background:#fff;border:1px solid #e4e8ee;border-radius:10px;padding:28px">' . $brand;
    $frameEnd = '<hr style="border:0;border-top:1px solid #e4e8ee;margin:28px 0 16px"><p style="font-size:12px;color:#64748b">BLife PH – Blood Life Philippines<br>This is an automated email. Please do not reply.</p></div></div>';
    if ($otp !== null) {
        $mail->Body = $frameStart . '<h1 style="font-size:20px;margin:22px 0 12px">Password Reset Verification</h1><p>We received a request to reset your BLife PH password. Enter this code to continue:</p><p style="font-size:34px;letter-spacing:8px;font-weight:800;text-align:center;color:#c3212b;margin:24px 0">' . htmlspecialchars($otp, ENT_QUOTES, 'UTF-8') . '</p><p>This code expires in five minutes. Do not share it with anyone.</p><p>If you did not request a password reset, you can ignore this email.</p>' . $frameEnd;
        $mail->AltBody = "BLife PH password reset verification code: {$otp}. It expires in five minutes. Do not share this code. If you did not request this, ignore this email.";
    } else {
        $mail->Body = $frameStart . '<h1 style="font-size:20px;margin:22px 0 12px">Your password was changed</h1><p>The password for your BLife PH account was successfully changed.</p><p>If you did not make this change, contact a BLife PH administrator immediately.</p>' . $frameEnd;
        $mail->AltBody = 'Your BLife PH password was successfully changed. If you did not make this change, contact a BLife PH administrator immediately.';
    }
    if (!$mail->send()) throw new RuntimeException('Password reset email delivery failed.');
}

function blife_password_reset_rate_allow(PDO $pdo, string $type, string $value, int $limit, string $secret): bool
{
    $hash = hash_hmac('sha256', $type . ':' . $value, $secret);
    $pdo->prepare('INSERT IGNORE INTO password_reset_rate_limits (scope_type, scope_hash, window_started_at, request_count) VALUES (:type, :hash, UTC_TIMESTAMP(), 0)')
        ->execute([':type' => $type, ':hash' => $hash]);
    $stmt = $pdo->prepare('SELECT window_started_at, request_count FROM password_reset_rate_limits WHERE scope_type = :type AND scope_hash = :hash FOR UPDATE');
    $stmt->execute([':type' => $type, ':hash' => $hash]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $started = strtotime($row['window_started_at'] . ' UTC');
    $count = $started <= time() - 3600 ? 0 : (int) $row['request_count'];
    $pdo->prepare('UPDATE password_reset_rate_limits SET window_started_at = CASE WHEN window_started_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR) THEN UTC_TIMESTAMP() ELSE window_started_at END, request_count = :count WHERE scope_type = :type AND scope_hash = :hash')
        ->execute([':count' => $count + 1, ':type' => $type, ':hash' => $hash]);
    return $count < $limit;
}

function blife_password_reset_issue(PDO $pdo, int $userId, string $secret): array
{
    $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $pdo->prepare('UPDATE password_resets SET invalidated_at = UTC_TIMESTAMP(), grant_hash = NULL WHERE user_id = :user_id AND used_at IS NULL AND invalidated_at IS NULL')
        ->execute([':user_id' => $userId]);
    $pdo->prepare("INSERT INTO password_resets (user_id, otp_hash, expires_at, sent_at, resend_available_at) VALUES (:user_id, :placeholder, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 5 MINUTE), UTC_TIMESTAMP(), DATE_ADD(UTC_TIMESTAMP(), INTERVAL 60 SECOND))")
        ->execute([':user_id' => $userId, ':placeholder' => str_repeat('0', 64)]);
    $resetId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE password_resets SET otp_hash = :hash WHERE id = :id')
        ->execute([':hash' => blife_password_reset_hash($resetId, $otp, $secret), ':id' => $resetId]);
    return [$resetId, $otp];
}
