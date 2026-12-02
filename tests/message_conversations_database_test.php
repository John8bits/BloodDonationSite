<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/message_conversations.php';

$pdo = (new Database())->getConnection();
if (!blife_conversation_state_available($pdo)) {
    throw new RuntimeException('Apply conversation_user_state_migration.sql first.');
}

$userId = (int) $pdo->query('SELECT id FROM uinfo ORDER BY id LIMIT 1')->fetchColumn();
if ($userId === 0) {
    echo "Conversation table available; no account exists for the rollback check.\n";
    exit;
}

$threadKey = 'smoke-' . bin2hex(random_bytes(8));
$pdo->beginTransaction();
try {
    $insert = $pdo->prepare('INSERT INTO conversation_user_state (user_id, thread_key) VALUES (:user_id, :thread_key)');
    $insert->execute([':user_id' => $userId, ':thread_key' => $threadKey]);
    if (!isset(blife_deleted_conversations($pdo, $userId)[$threadKey])
        || !blife_conversation_deleted_for_either($pdo, $threadKey, $userId, $userId + 1)
        || isset(blife_deleted_conversations($pdo, $userId + 1)[$threadKey])) {
        throw new RuntimeException('Conversation removal is not isolated to the current account.');
    }
} finally {
    $pdo->rollBack();
}

if (isset(blife_deleted_conversations($pdo, $userId)[$threadKey])) {
    throw new RuntimeException('Rollback did not remove the test state.');
}

echo "Conversation-state migration and per-user rollback check passed.\n";
