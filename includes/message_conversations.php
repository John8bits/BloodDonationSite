<?php

require_once __DIR__ . '/system_settings.php';

function blife_conversation_state_available(PDO $pdo): bool
{
    static $available = null;
    if ($available === null) {
        try {
            $pdo->query('SELECT 1 FROM conversation_user_state LIMIT 0');
            $available = true;
        } catch (Throwable $error) {
            $available = false;
        }
    }
    return $available;
}

function blife_deleted_conversations(PDO $pdo, int $userId): array
{
    if (!blife_conversation_state_available($pdo)) return [];
    $stmt = $pdo->prepare('SELECT thread_key FROM conversation_user_state WHERE user_id = :user_id');
    $stmt->execute([':user_id' => $userId]);
    return array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);
}

function blife_conversations_for_view(array $conversations, string $view): array
{
    $view = $view === 'archived' ? 'archived' : 'active';
    return array_values(array_filter($conversations, static fn(array $conversation): bool =>
        (($conversation['archive_label'] ?? null) === null ? 'active' : 'archived') === $view));
}

function blife_conversation_deleted_for_either(PDO $pdo, string $threadKey, int $firstUserId, int $secondUserId): bool
{
    if (!blife_conversation_state_available($pdo)) return false;
    $stmt = $pdo->prepare('SELECT 1 FROM conversation_user_state WHERE thread_key = :thread_key AND user_id IN (:first_user, :second_user) LIMIT 1');
    $stmt->execute([':thread_key' => $threadKey, ':first_user' => $firstUserId, ':second_user' => $secondUserId]);
    return (bool) $stmt->fetchColumn();
}

function blife_conversation_archive_label(PDO $pdo, string $kind, array $row): ?string
{
    if ($kind === 'request_response') {
        $status = strtolower((string) ($row['request_status'] ?? 'open'));
        if ($status !== 'open') return ucfirst($status);
        if (!empty($row['needed_by']) && $row['needed_by'] < date('Y-m-d')) return 'Expired';
        $days = blife_system_setting_int($pdo, 'request_expiration_days', 0, 0, 365);
        if ($days > 0 && !empty($row['post_created_at']) && strtotime($row['post_created_at']) < time() - $days * 86400) return 'Expired';
        return null;
    }

    $status = strtolower((string) ($row['donation_status'] ?? 'available'));
    if ($status !== 'available') return ucfirst($status);
    if (!empty($row['donation_available_date']) && $row['donation_available_date'] < date('Y-m-d')) return 'Expired';
    $days = blife_system_setting_int($pdo, 'offer_expiration_days', 0, 0, 365);
    if ($days > 0 && !empty($row['post_created_at']) && strtotime($row['post_created_at']) < time() - $days * 86400) return 'Expired';
    return null;
}
