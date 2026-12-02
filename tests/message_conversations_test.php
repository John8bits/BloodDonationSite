<?php

require_once __DIR__ . '/../includes/message_conversations.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE platform_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL)');
$pdo->exec("INSERT INTO platform_settings VALUES ('request_expiration_days', '30'), ('offer_expiration_days', '30')");

$cases = [
    ['request_response', ['request_status' => 'open', 'needed_by' => '2099-01-01', 'post_created_at' => date('Y-m-d H:i:s')], null],
    ['request_response', ['request_status' => 'cancelled'], 'Cancelled'],
    ['request_response', ['request_status' => 'fulfilled'], 'Fulfilled'],
    ['request_response', ['request_status' => 'open', 'needed_by' => '2000-01-01'], 'Expired'],
    ['request_response', ['request_status' => 'open', 'post_created_at' => '2000-01-01 00:00:00'], 'Expired'],
    ['donation_offer', ['donation_status' => 'available', 'post_created_at' => date('Y-m-d H:i:s')], null],
    ['donation_offer', ['donation_status' => 'completed'], 'Completed'],
    ['donation_offer', ['donation_status' => 'unavailable'], 'Unavailable'],
    ['donation_offer', ['donation_status' => 'available', 'donation_available_date' => '2000-01-01'], 'Expired'],
    ['donation_offer', ['donation_status' => 'available', 'post_created_at' => '2000-01-01 00:00:00'], 'Expired'],
];

foreach ($cases as $index => [$kind, $row, $expected]) {
    $actual = blife_conversation_archive_label($pdo, $kind, $row);
    if ($actual !== $expected) {
        throw new RuntimeException('Archive status case ' . ($index + 1) . ' failed: ' . var_export($actual, true));
    }
}

$conversationRows = [
    ['archive_label' => null, 'category' => 'donors'],
    ['archive_label' => null, 'category' => 'requesters'],
    ['archive_label' => 'Expired', 'category' => 'donors'],
];
if (count(blife_conversations_for_view($conversationRows, 'active')) !== 2
    || count(blife_conversations_for_view($conversationRows, 'archived')) !== 1
    || count(blife_conversations_for_view($conversationRows, 'invalid')) !== 2) {
    throw new RuntimeException('Conversation tab counts failed.');
}
$archivedDonors = array_filter(blife_conversations_for_view($conversationRows, 'archived'), static fn(array $row): bool => $row['category'] === 'donors');
if (count($archivedDonors) !== 1) {
    throw new RuntimeException('Archived donor count failed.');
}

$pdo->exec('CREATE TABLE conversation_user_state (user_id INTEGER NOT NULL, thread_key TEXT NOT NULL, deleted_at TEXT DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (user_id, thread_key))');
$pdo->exec("INSERT INTO conversation_user_state (user_id, thread_key) VALUES (1, 'request-12'), (1, 'offer-7-2')");
if (!isset(blife_deleted_conversations($pdo, 1)['request-12']) || blife_deleted_conversations($pdo, 2) !== []) {
    throw new RuntimeException('Per-user deletion visibility failed.');
}
if (!blife_conversation_deleted_for_either($pdo, 'request-12', 1, 2)
    || !blife_conversation_deleted_for_either($pdo, 'offer-7-2', 1, 2)
    || blife_conversation_deleted_for_either($pdo, 'request-13', 1, 2)
    || blife_conversation_deleted_for_either($pdo, 'offer-8-2', 1, 2)) {
    throw new RuntimeException('Deleted and new conversation checks failed.');
}

echo count($cases) . " archive status cases and per-user deletion checks passed\n";
