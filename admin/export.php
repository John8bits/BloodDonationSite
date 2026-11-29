<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_admin('../login.php', '../dashboard/dashboard.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !is_string($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(400);
    exit('Invalid export request.');
}
$pdo = (new Database())->getConnection();
$tables = [
    'uinfo', 'clinic_profiles', 'blood_requests', 'community_posts', 'request_responses',
    'post_interactions', 'post_comments', 'member_notifications', 'request_response_messages',
    'donation_offer_messages', 'member_privacy_preferences', 'member_account_deletion_requests',
    'member_message_reports', 'admin_activity_log'
];
$excludedColumns = ['password', 'password_hash', 'session_hash', 'token_hash', 'reset_token', 'api_key', 'secret'];

try {
    $existsStmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name');
    $columnsStmt = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name ORDER BY ORDINAL_POSITION');
    $auditExists = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_activity_log'");
    if ((int) $auditExists->fetchColumn() > 0) {
        $audit = $pdo->prepare("INSERT INTO admin_activity_log (admin_id, action, affected_table, affected_record_id, action_details, reason) VALUES (:admin_id, 'export_application_data', 'application_data', 0, 'Administrator downloaded an application data export; credential and session secrets were excluded.', 'Data management')");
        $audit->execute([':admin_id' => (int) current_user_id()]);
    }

    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="blife-ph-export-' . date('Y-m-d-His') . '.json"');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    echo '{"exported_at":' . json_encode(date(DATE_ATOM)) . ',"tables":{';
    $firstTable = true;
    foreach ($tables as $table) {
        $existsStmt->execute([':table_name' => $table]);
        if ((int) $existsStmt->fetchColumn() === 0) continue;
        $columnsStmt->execute([':table_name' => $table]);
        $columns = array_values(array_filter(array_column($columnsStmt->fetchAll(PDO::FETCH_ASSOC), 'COLUMN_NAME'), static fn(string $column): bool => !in_array(strtolower($column), $excludedColumns, true)));
        if (!$columns) continue;
        if (!$firstTable) echo ',';
        $firstTable = false;
        echo json_encode($table) . ':[';
        $quotedColumns = implode(', ', array_map(static fn(string $column): string => '`' . str_replace('`', '``', $column) . '`', $columns));
        $query = $pdo->query('SELECT ' . $quotedColumns . ' FROM `' . str_replace('`', '``', $table) . '`');
        $firstRow = true;
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            if (!$firstRow) echo ',';
            $firstRow = false;
            echo json_encode($row, JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
        }
        echo ']';
    }
    echo '}}';
} catch (Throwable $error) {
    error_log('BLife PH data export failed: ' . $error->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'The data export could not be completed.';
}
