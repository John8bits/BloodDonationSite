<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/system_settings.php';
require_admin('../login.php', '../dashboard/dashboard.php');

$firstName = (string) ($_SESSION['first_name'] ?? '');
$lastName = (string) ($_SESSION['last_name'] ?? '');

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function admin_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function admin_table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
    );
    $stmt->execute([':table' => $table]);
    return (int) $stmt->fetchColumn() > 0;
}

function admin_column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
    );
    $stmt->execute([':table' => $table, ':column' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function admin_policy_fallback_text(string $file): string
{
    ob_start();
    require $file;
    $html = (string) ob_get_clean();
    $html = preg_replace('/<p\b[^>]*class=["\'][^"\']*legal-updated[^"\']*["\'][^>]*>.*?<\/p>/is', '', $html);
    $html = preg_replace_callback('/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', static fn(array $match): string => strip_tags($match[2]) . ' (' . $match[1] . ')', (string) $html);
    $html = preg_replace('/<li\b[^>]*>/i', '• ', (string) $html);
    $text = preg_replace('/<br\s*\/?\s*>/i', "\n", $html);
    $text = preg_replace('/<\/(?:p|li|h[1-6])\s*>/i', "\n\n", (string) $text);
    return trim(html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

$pdo = (new Database())->getConnection();
$requestExpirationSql = blife_request_expiration_sql($pdo, 'br');
$offerExpirationSql = blife_offer_expiration_sql($pdo, 'cp');
$csrfToken = $_SESSION['csrf_token'];
$currentPage = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : 'overview';
$sections = [
    'overview' => 'Dashboard Overview',
    'members' => 'Member Management',
    'clinics' => 'Clinics & Blood Banks',
    'requests' => 'Blood Request Management',
    'offers' => 'Donation Offer Management',
    'posts' => 'Community Posts',
    'reports' => 'Reported Content',
    'events' => 'Donation Event Management',
    'analytics' => 'Reports & Analytics',
    'activity' => 'Admin Activity Log',
    'settings' => 'Settings'
];
$sidebarGroups = [
    'Overview' => ['overview' => 'Dashboard'],
    'User Management' => ['members' => 'Members', 'clinics' => 'Clinics & Blood Banks'],
    'Blood Services' => ['requests' => 'Blood Requests', 'offers' => 'Donation Offers', 'events' => 'Donation Events'],
    'Content Management' => ['posts' => 'Community Posts', 'reports' => 'Reported Content'],
    'Reports & Monitoring' => ['analytics' => 'Analytics', 'activity' => 'Activity Logs']
];
if (!isset($sections[$currentPage])) {
    $currentPage = 'overview';
}

$schema = [
    'account_status' => admin_column_exists($pdo, 'uinfo', 'account_status'),
    'donor_available' => admin_column_exists($pdo, 'uinfo', 'donor_available'),
    'city' => admin_column_exists($pdo, 'uinfo', 'city'),
    'member_municipality' => admin_column_exists($pdo, 'uinfo', 'municipality'),
    'request_city' => admin_column_exists($pdo, 'blood_requests', 'city'),
    'donation_barangay' => admin_column_exists($pdo, 'community_posts', 'donation_barangay'),
    'requests' => admin_table_exists($pdo, 'blood_requests'),
    'responses' => admin_table_exists($pdo, 'request_responses'),
    'posts' => admin_table_exists($pdo, 'community_posts'),
    'donation_status' => admin_column_exists($pdo, 'community_posts', 'donation_status'),
    'donation_fields' => admin_column_exists($pdo, 'community_posts', 'donation_blood_type') && admin_column_exists($pdo, 'community_posts', 'donation_available_date'),
    'donation_available_time' => admin_column_exists($pdo, 'community_posts', 'donation_available_time'),
    'post_status' => admin_column_exists($pdo, 'community_posts', 'status'),
    'offer_messages' => admin_table_exists($pdo, 'donation_offer_messages'),
    'donation_province' => admin_column_exists($pdo, 'community_posts', 'donation_province'),
    'donation_city' => admin_column_exists($pdo, 'community_posts', 'donation_city'),
    'interactions' => admin_table_exists($pdo, 'post_interactions'),
    'comments' => admin_table_exists($pdo, 'post_comments'),
    'activity' => admin_table_exists($pdo, 'admin_activity_log'),
    'settings' => admin_table_exists($pdo, 'platform_settings'),
    'report_reason' => admin_column_exists($pdo, 'post_interactions', 'report_reason'),
    'message_reports' => admin_table_exists($pdo, 'member_message_reports'),
    'message_report_status' => admin_column_exists($pdo, 'member_message_reports', 'status'),
    'event_fields' => admin_column_exists($pdo, 'community_posts', 'event_title'),
    'clinics' => admin_table_exists($pdo, 'clinic_profiles')
];
$schema['clinic_province'] = $schema['clinics'] && admin_column_exists($pdo, 'clinic_profiles', 'province');
$schema['clinic_city'] = $schema['clinics'] && admin_column_exists($pdo, 'clinic_profiles', 'city');
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);
$clinicEditFailure = $_SESSION['clinic_edit_failure'] ?? null;
unset($_SESSION['clinic_edit_failure']);
$query = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$bloodType = isset($_GET['btype']) && is_string($_GET['btype']) ? $_GET['btype'] : '';
$status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
$urgency = isset($_GET['urgency']) && is_string($_GET['urgency']) ? $_GET['urgency'] : '';
$neededDate = isset($_GET['needed_by']) && is_string($_GET['needed_by']) ? $_GET['needed_by'] : '';
$cityFilter = isset($_GET['city']) && is_string($_GET['city']) ? trim($_GET['city']) : '';
$activeDonorCondition = $schema['account_status'] ? " AND account_status = 'active'" : '';

$stats = [
    'members' => (int) $pdo->query("SELECT COUNT(*) FROM uinfo WHERE role = 'user'")->fetchColumn(),
    'donors' => $schema['donor_available'] ? (int) $pdo->query("SELECT COUNT(*) FROM uinfo WHERE donor_available = 1 AND role = 'user'{$activeDonorCondition}")->fetchColumn() : 0,
    'requests' => $schema['requests'] ? (int) $pdo->query('SELECT COUNT(*) FROM blood_requests')->fetchColumn() : 0,
    'open' => $schema['requests'] ? (int) $pdo->query("SELECT COUNT(*) FROM blood_requests br WHERE br.status = 'open' AND br.needed_by >= CURDATE() AND {$requestExpirationSql}")->fetchColumn() : 0,
    'fulfilled' => $schema['requests'] ? (int) $pdo->query("SELECT COUNT(*) FROM blood_requests WHERE status = 'fulfilled'")->fetchColumn() : 0,
    'closed' => $schema['requests'] ? (int) $pdo->query("SELECT COUNT(*) FROM blood_requests br WHERE br.status IN ('cancelled', 'expired') OR (br.status = 'open' AND (br.needed_by < CURDATE() OR NOT ({$requestExpirationSql})))")->fetchColumn() : 0,
    'reports' => ($schema['interactions'] ? (int) $pdo->query("SELECT COUNT(*) FROM post_interactions WHERE interaction = 'report'")->fetchColumn() : 0)
        + ($schema['message_report_status'] ? (int) $pdo->query("SELECT COUNT(*) FROM member_message_reports WHERE status = 'pending'")->fetchColumn() : 0),
    'responses' => $schema['responses'] ? (int) $pdo->query('SELECT COUNT(*) FROM request_responses')->fetchColumn() : 0
];
$stats['facilities'] = (int) $pdo->query("SELECT COUNT(*) FROM uinfo WHERE role = 'clinic'")->fetchColumn();

$offerStats = [
    'available' => 0
];

$rows = [];
$messageReportRows = [];
$bloodBreakdown = [];
$cityBreakdown = [];
$statusBreakdown = [];
$registrationTrend = [];
$reportTrend = [];
$offerBloodBreakdown = [];
$availableOfferBloodBreakdown = [];
$activeBloodBreakdown = [];
$offerLocationBreakdown = [];
$activeRequestLocationBreakdown = [];
$availableOfferLocationBreakdown = [];
$offerStatusBreakdown = [];
$offerTrend = [];
$requestTrend = [];
$memberGrowthTrend = [];
$accountRegistrationTrend = [];
$offerAccountBreakdown = [];
$clinicRows = [];
$moderationGuidelines = '';
$contentModerationRules = 'Do not allow spam, harassment, impersonation, fraudulent requests, or private medical information without permission.';
$platformSettings = [];
$adminAccountEmail = '';

if ($currentPage === 'settings') {
    $accountStmt = $pdo->prepare("SELECT email FROM uinfo WHERE id = :id AND role = 'admin' LIMIT 1");
    $accountStmt->execute([':id' => (int) current_user_id()]);
    $adminAccountEmail = (string) $accountStmt->fetchColumn();
}

if ($currentPage === 'members') {
    $conditions = ["role = 'user'"];
    $params = [];
    if ($query !== '') {
        $conditions[] = '(fname LIKE :q_fname OR lname LIKE :q_lname OR email LIKE :q_email OR phone LIKE :q_phone)';
        $searchPattern = '%' . $query . '%';
        $params[':q_fname'] = $searchPattern;
        $params[':q_lname'] = $searchPattern;
        $params[':q_email'] = $searchPattern;
        $params[':q_phone'] = $searchPattern;
    }
    if (in_array($bloodType, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) {
        $conditions[] = 'btype = :btype';
        $params[':btype'] = $bloodType;
    }
    if ($schema['city'] && $cityFilter !== '') {
        $conditions[] = 'city LIKE :city';
        $params[':city'] = '%' . $cityFilter . '%';
    }
    if ($schema['donor_available'] && isset($_GET['donor']) && in_array($_GET['donor'], ['0', '1'], true)) {
        $conditions[] = 'donor_available = :donor';
        $params[':donor'] = (int) $_GET['donor'];
    }
    if ($schema['account_status'] && in_array($status, ['active', 'suspended'], true)) {
        $conditions[] = 'account_status = :account_status';
        $params[':account_status'] = $status;
    }
    $citySelect = $schema['city'] ? 'city' : "'' AS city";
    $donorSelect = $schema['donor_available'] ? 'donor_available' : '0 AS donor_available';
    $statusSelect = $schema['account_status'] ? 'account_status' : "'migration_required' AS account_status";
    $stmt = $pdo->prepare(
        "SELECT id, fname, lname, email, btype, phone, {$citySelect}, {$donorSelect}, {$statusSelect}, created_at
         FROM uinfo WHERE " . implode(' AND ', $conditions) . ' ORDER BY created_at DESC LIMIT 250'
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}

if ($currentPage === 'clinics' && $schema['clinics']) {
    $facilityType = isset($_GET['facility_type']) && is_string($_GET['facility_type']) ? $_GET['facility_type'] : '';
    $clinicStatus = isset($_GET['clinic_status']) && is_string($_GET['clinic_status']) ? $_GET['clinic_status'] : '';
    $conditions = ["u.role = 'clinic'"];
    $params = [];
    if ($query !== '') {
        $conditions[] = '(cp.facility_name LIKE :name OR cp.official_email LIKE :email OR cp.city LIKE :city OR cp.province LIKE :province OR u.email LIKE :login_email)';
        foreach (['name','email','city','province','login_email'] as $key) $params[':' . $key] = '%' . $query . '%';
    }
    if (in_array($facilityType, ['clinic','blood_bank'], true)) {
        $conditions[] = 'cp.facility_type = :facility_type';
        $params[':facility_type'] = $facilityType;
    }
    if ($schema['account_status'] && in_array($clinicStatus, ['active','suspended'], true)) {
        $conditions[] = 'u.account_status = :clinic_status';
        $params[':clinic_status'] = $clinicStatus;
    }
    $clinicStatusSelect = $schema['account_status'] ? 'u.account_status' : "'migration_required' AS account_status";
    $clinicStmt = $pdo->prepare("SELECT u.id, u.email AS login_email, {$clinicStatusSelect}, u.created_at AS account_created_at, cp.*,
        (SELECT COUNT(*) FROM blood_requests br WHERE br.requester_id = u.id) AS request_count,
        (SELECT COUNT(*) FROM request_responses rr JOIN blood_requests br2 ON br2.id = rr.request_id WHERE br2.requester_id = u.id) AS response_count
        FROM uinfo u JOIN clinic_profiles cp ON cp.user_id = u.id WHERE " . implode(' AND ', $conditions) . " ORDER BY u.created_at DESC LIMIT 250");
    $clinicStmt->execute($params);
    $clinicRows = $clinicStmt->fetchAll();
}

if ($currentPage === 'requests' && $schema['requests']) {
    $conditions = ['1 = 1'];
    $params = [];
    if ($query !== '') {
        $conditions[] = '(br.hospital LIKE :q_hospital OR br.location LIKE :q_location OR br.details LIKE :q_details OR u.fname LIKE :q_fname OR u.lname LIKE :q_lname)';
        $searchPattern = '%' . $query . '%';
        foreach (['hospital', 'location', 'details', 'fname', 'lname'] as $field) {
            $params[':q_' . $field] = $searchPattern;
        }
    }
    if (in_array($bloodType, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) {
        $conditions[] = 'br.blood_type = :btype';
        $params[':btype'] = $bloodType;
    }
    if (in_array($status, ['open', 'fulfilled', 'cancelled', 'expired'], true)) {
        $conditions[] = $status === 'expired'
            ? "(br.status = 'expired' OR (br.status = 'open' AND br.needed_by < CURDATE()))"
            : 'br.status = :status';
        if ($status !== 'expired') {
            $params[':status'] = $status;
        }
    }
    if (in_array($urgency, ['urgent', 'upcoming'], true)) {
        $conditions[] = $urgency === 'urgent'
            ? '(br.needed_by >= CURDATE() AND br.needed_by <= DATE_ADD(CURDATE(), INTERVAL 3 DAY))'
            : 'br.needed_by > DATE_ADD(CURDATE(), INTERVAL 3 DAY)';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $neededDate)) {
        $conditions[] = 'br.needed_by = :needed_by';
        $params[':needed_by'] = $neededDate;
    }
    $responseSelect = $schema['responses']
        ? '(SELECT COUNT(*) FROM request_responses rr WHERE rr.request_id = br.id) AS response_count'
        : '0 AS response_count';
    $stmt = $pdo->prepare(
        "SELECT br.*, u.fname, u.lname, {$responseSelect}
         FROM blood_requests br JOIN uinfo u ON u.id = br.requester_id
         WHERE " . implode(' AND ', $conditions) . " ORDER BY FIELD(br.urgency, 'emergency', 'urgent', 'routine'), br.needed_by ASC, br.created_at DESC LIMIT 250"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}

if ($currentPage === 'offers' && $schema['posts'] && $schema['donation_fields']) {
    $facilityNameSql = $schema['clinics'] ? "NULLIF(facility.facility_name, '')" : 'NULL';
    $facilityJoinSql = $schema['clinics'] ? 'LEFT JOIN clinic_profiles facility ON facility.user_id = cp.user_id' : '';
    $memberNameSql = "TRIM(CONCAT_WS(' ', u.fname, u.lname))";
    $displayNameSql = "COALESCE(CASE WHEN u.role = 'clinic' THEN {$facilityNameSql} END, NULLIF({$memberNameSql}, ''), u.email)";
    $provinceParts = [];
    if ($schema['donation_province']) $provinceParts[] = "NULLIF(cp.donation_province, '')";
    if ($schema['clinic_province']) $provinceParts[] = "NULLIF(facility.province, '')";
    $provinceParts[] = "NULLIF(cp.donation_location, '')";
    $provinceSql = 'COALESCE(' . implode(', ', $provinceParts) . ", 'Not specified')";
    $postStatusSql = $schema['post_status'] ? 'cp.status' : "'published'";
    $availabilityStatusSql = $schema['donation_status'] ? 'cp.donation_status' : "'available'";
    $displayStatusSql = "CASE WHEN {$postStatusSql} <> 'published' THEN {$postStatusSql} "
        . "WHEN {$availabilityStatusSql} <> 'available' THEN {$availabilityStatusSql} "
        . "WHEN (cp.donation_available_date IS NOT NULL AND cp.donation_available_date < CURDATE()) OR NOT ({$offerExpirationSql}) THEN 'expired' "
        . "ELSE 'available' END";
    $responseCountSql = $schema['offer_messages']
        ? '(SELECT COUNT(DISTINCT om.seeker_id) FROM donation_offer_messages om WHERE om.post_id = cp.id)'
        : '0';
    $availableTimeSql = $schema['donation_available_time'] ? 'cp.donation_available_time' : 'NULL';
    $conditions = ["cp.post_type = 'donation'", "u.role IN ('user', 'clinic')"];
    $params = [];
    if ($query !== '') {
        $conditions[] = "{$displayNameSql} LIKE :offer_search";
        $params[':offer_search'] = '%' . $query . '%';
    }
    if (in_array($bloodType, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) {
        $conditions[] = 'cp.donation_blood_type = :offer_blood_type';
        $params[':offer_blood_type'] = $bloodType;
    }
    if (in_array($status, ['available', 'unavailable', 'completed', 'expired', 'cancelled', 'draft'], true)) {
        $conditions[] = "({$displayStatusSql}) = :offer_status";
        $params[':offer_status'] = $status;
    }
    $stmt = $pdo->prepare("SELECT cp.id, cp.donation_blood_type, cp.donation_available_date, cp.created_at,
        {$availableTimeSql} AS donation_available_time, {$displayNameSql} AS display_name,
        {$provinceSql} AS province, {$displayStatusSql} AS display_status,
        {$responseCountSql} AS response_count
        FROM community_posts cp JOIN uinfo u ON u.id = cp.user_id {$facilityJoinSql}
        WHERE " . implode(' AND ', $conditions) . ' ORDER BY cp.created_at DESC LIMIT 250');
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}

if (($currentPage === 'posts' || $currentPage === 'events') && $schema['posts']) {
    $postType = $currentPage === 'events' ? "post_type = 'event'" : "post_type <> 'event'";
    $likeCountSelect = $schema['interactions']
        ? "(SELECT COUNT(*) FROM post_interactions likes WHERE likes.post_id = cp.id AND likes.interaction = 'like') AS like_count"
        : '0 AS like_count';
    $commentCountSelect = $schema['comments']
        ? '(SELECT COUNT(*) FROM post_comments comments WHERE comments.post_id = cp.id) AS comment_count'
        : '0 AS comment_count';
    $stmt = $pdo->prepare(
        "SELECT cp.*, u.fname, u.lname, {$likeCountSelect}, {$commentCountSelect}
         FROM community_posts cp JOIN uinfo u ON u.id = cp.user_id
         WHERE {$postType} AND (cp.content LIKE :q_content OR u.fname LIKE :q_fname OR u.lname LIKE :q_lname)
         ORDER BY cp.created_at DESC LIMIT 250"
    );
    $searchPattern = '%' . $query . '%';
    $stmt->execute([':q_content' => $searchPattern, ':q_fname' => $searchPattern, ':q_lname' => $searchPattern]);
    $rows = $stmt->fetchAll();
}

if ($currentPage === 'reports' && $schema['interactions'] && $schema['posts']) {
    $reportReasonSelect = $schema['report_reason'] ? 'pi.report_reason' : "'' AS report_reason";
    $stmt = $pdo->query(
        "SELECT pi.post_id, pi.user_id AS reporter_id, pi.created_at AS reported_at,
                {$reportReasonSelect},
                cp.content, cp.post_type, u.fname AS reporter_first, u.lname AS reporter_last,
                author.fname AS author_first, author.lname AS author_last,
                (SELECT COUNT(*) FROM post_interactions reports WHERE reports.post_id = cp.id AND reports.interaction = 'report') AS report_count,
                (SELECT COUNT(*) FROM post_interactions repeat_reports
                 JOIN community_posts repeat_posts ON repeat_posts.id = repeat_reports.post_id
                 WHERE repeat_posts.user_id = cp.user_id AND repeat_reports.interaction = 'report') AS author_report_count
         FROM post_interactions pi
         JOIN community_posts cp ON cp.id = pi.post_id
         JOIN uinfo u ON u.id = pi.user_id
         JOIN uinfo author ON author.id = cp.user_id
         WHERE pi.interaction = 'report'
         ORDER BY pi.created_at ASC LIMIT 250"
    );
    $rows = $stmt->fetchAll();
}

if ($currentPage === 'reports' && $schema['message_reports']) {
    $stmt = $pdo->query(
        "SELECT r.id, r.message_type, r.reason, r.status, r.created_at,
                r.message_id, reporter.fname AS reporter_first, reporter.lname AS reporter_last,
                COALESCE(offer_message.message, request_message.message) AS reported_message,
                COALESCE(offer_sender.fname, request_sender.fname) AS sender_first,
                COALESCE(offer_sender.lname, request_sender.lname) AS sender_last
         FROM member_message_reports r
         JOIN uinfo reporter ON reporter.id = r.reporter_id
         LEFT JOIN donation_offer_messages offer_message
           ON r.message_type = 'donation_offer' AND offer_message.id = r.message_id
         LEFT JOIN request_response_messages request_message
           ON r.message_type = 'request_response' AND request_message.id = r.message_id
         LEFT JOIN uinfo offer_sender ON offer_sender.id = offer_message.sender_id
         LEFT JOIN uinfo request_sender ON request_sender.id = request_message.sender_id
         ORDER BY (r.status = 'pending') DESC, r.created_at ASC LIMIT 250"
    );
    $messageReportRows = $stmt->fetchAll();
}

if ($currentPage === 'activity' && $schema['activity']) {
    $stmt = $pdo->query(
        'SELECT l.*, u.fname, u.lname FROM admin_activity_log l
         LEFT JOIN uinfo u ON u.id = l.admin_id
         ORDER BY l.created_at DESC LIMIT 300'
    );
    $rows = $stmt->fetchAll();
}

if (in_array($currentPage, ['settings', 'reports'], true) && $schema['settings']) {
    $settingsStmt = $pdo->query('SELECT setting_key, setting_value, updated_at FROM platform_settings');
    foreach ($settingsStmt->fetchAll() as $settingRow) {
        $platformSettings[$settingRow['setting_key']] = $settingRow['setting_value'];
        $platformSettings[$settingRow['setting_key'] . '_updated_at'] = $settingRow['updated_at'];
        if ($settingRow['setting_key'] === 'moderation_guidelines') {
            $moderationGuidelines = $settingRow['setting_value'];
        }
        if ($settingRow['setting_key'] === 'content_moderation_rules') $contentModerationRules = $settingRow['setting_value'];
    }
}

if ($currentPage === 'overview' || $currentPage === 'analytics') {
    $trendStart = (new DateTimeImmutable('first day of this month'))->modify('-11 months')->format('Y-m-d');
    if ($schema['requests']) {
        $bloodBreakdown = $pdo->query('SELECT blood_type AS label, COUNT(*) AS total FROM blood_requests GROUP BY blood_type ORDER BY total DESC')->fetchAll();
        $activeBloodBreakdown = $pdo->query("SELECT br.blood_type AS label, COUNT(*) AS total FROM blood_requests br WHERE br.status = 'open' AND br.needed_by >= CURDATE() AND {$requestExpirationSql} GROUP BY br.blood_type ORDER BY total DESC")->fetchAll();
        $requestProfileParts = [];
        if ($schema['member_municipality']) $requestProfileParts[] = "NULLIF(TRIM(u.municipality), '')";
        if ($schema['city']) $requestProfileParts[] = "NULLIF(TRIM(u.city), '')";
        $memberProfileLocation = $requestProfileParts ? "NULLIF(CONCAT_WS(', ', " . implode(', ', $requestProfileParts) . "), '')" : 'NULL';
        $clinicProfileParts = [];
        if ($schema['clinic_city']) $clinicProfileParts[] = "NULLIF(TRIM(facility.city), '')";
        if ($schema['clinic_province']) $clinicProfileParts[] = "NULLIF(TRIM(facility.province), '')";
        $clinicProfileLocation = $clinicProfileParts ? "NULLIF(CONCAT_WS(', ', " . implode(', ', $clinicProfileParts) . "), '')" : 'NULL';
        $requestCity = $schema['request_city'] ? "NULLIF(TRIM(br.city), '')" : 'NULL';
        $requestLocationExpr = "COALESCE(NULLIF(CONCAT_WS(', ', {$requestCity}, NULLIF(TRIM(br.location), '')), ''), CASE WHEN u.role = 'clinic' THEN COALESCE({$clinicProfileLocation}, {$memberProfileLocation}) ELSE {$memberProfileLocation} END, 'Unspecified')";
        $requestJoins = ' FROM blood_requests br LEFT JOIN uinfo u ON u.id = br.requester_id' . ($schema['clinics'] ? ' LEFT JOIN clinic_profiles facility ON facility.user_id = u.id' : '');
        $cityBreakdown = $pdo->query("SELECT {$requestLocationExpr} AS label, COUNT(*) AS total{$requestJoins} GROUP BY label ORDER BY total DESC, label ASC")->fetchAll();
        $activeRequestLocationBreakdown = $pdo->query("SELECT {$requestLocationExpr} AS label, COUNT(*) AS total{$requestJoins} WHERE br.status = 'open' AND br.needed_by >= CURDATE() AND {$requestExpirationSql} GROUP BY label ORDER BY total DESC, label ASC")->fetchAll();
        $statusBreakdown = $pdo->query("SELECT CASE WHEN status = 'open' AND needed_by < CURDATE() THEN 'expired' ELSE status END AS label, COUNT(*) AS total FROM blood_requests GROUP BY label ORDER BY total DESC")->fetchAll();
        $requestTrendStmt = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS label, COUNT(*) AS total FROM blood_requests WHERE created_at >= :trend_start GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY label");
        $requestTrendStmt->execute([':trend_start' => $trendStart]);
        $requestTrend = $requestTrendStmt->fetchAll();
    }
    if ($schema['posts']) {
        if ($schema['donation_status']) {
            $offerStats['available'] = (int) $pdo->query("SELECT COUNT(*) FROM community_posts cp WHERE cp.post_type = 'donation' AND cp.donation_status = 'available' AND (cp.donation_available_date IS NULL OR cp.donation_available_date >= CURDATE()) AND {$offerExpirationSql}")->fetchColumn();
            $offerStatusBreakdown = $pdo->query("SELECT cp.donation_status AS label, COUNT(*) AS total FROM community_posts cp WHERE cp.post_type = 'donation' AND {$offerExpirationSql} GROUP BY cp.donation_status ORDER BY total DESC")->fetchAll();
        } else {
            // The status migration defines existing offers as available; older schemas cannot yet record later status changes.
            $offerStats['available'] = (int) $pdo->query("SELECT COUNT(*) FROM community_posts WHERE post_type = 'donation'")->fetchColumn();
            if ($offerStats['available'] > 0) {
                $offerStatusBreakdown = [['label' => 'available', 'total' => $offerStats['available']]];
            }
        }
        $offerBloodBreakdown = $pdo->query("SELECT donation_blood_type AS label, COUNT(*) AS total FROM community_posts WHERE post_type = 'donation' GROUP BY donation_blood_type ORDER BY total DESC")->fetchAll();
        $availableOfferBloodBreakdown = $schema['donation_status']
            ? $pdo->query("SELECT cp.donation_blood_type AS label, COUNT(*) AS total FROM community_posts cp WHERE cp.post_type = 'donation' AND cp.donation_status = 'available' AND (cp.donation_available_date IS NULL OR cp.donation_available_date >= CURDATE()) AND {$offerExpirationSql} GROUP BY cp.donation_blood_type ORDER BY total DESC")->fetchAll()
            : $pdo->query("SELECT cp.donation_blood_type AS label, COUNT(*) AS total FROM community_posts cp WHERE cp.post_type = 'donation' AND (cp.donation_available_date IS NULL OR cp.donation_available_date >= CURDATE()) AND {$offerExpirationSql} GROUP BY cp.donation_blood_type ORDER BY total DESC")->fetchAll();
        $structuredLocationParts = [];
        foreach (['donation_barangay', 'donation_city', 'donation_province'] as $locationColumn) {
            $hasColumn = match ($locationColumn) {
                'donation_province' => $schema['donation_province'],
                'donation_city' => $schema['donation_city'],
                'donation_barangay' => $schema['donation_barangay'],
            };
            if ($hasColumn) $structuredLocationParts[] = "NULLIF(TRIM(cp.{$locationColumn}), '')";
        }
        $locationCandidates = [];
        if ($structuredLocationParts) $locationCandidates[] = "NULLIF(CONCAT_WS(', ', " . implode(', ', $structuredLocationParts) . "), '')";
        $locationCandidates[] = "NULLIF(TRIM(cp.donation_location), '')";
        $offerProfileParts = [];
        if ($schema['member_municipality']) $offerProfileParts[] = "NULLIF(TRIM(u.municipality), '')";
        if ($schema['city']) $offerProfileParts[] = "NULLIF(TRIM(u.city), '')";
        $memberOfferProfileLocation = $offerProfileParts ? "NULLIF(CONCAT_WS(', ', " . implode(', ', $offerProfileParts) . "), '')" : 'NULL';
        $clinicOfferProfileParts = [];
        if ($schema['clinic_city']) $clinicOfferProfileParts[] = "NULLIF(TRIM(facility.city), '')";
        if ($schema['clinic_province']) $clinicOfferProfileParts[] = "NULLIF(TRIM(facility.province), '')";
        $clinicOfferProfileLocation = $clinicOfferProfileParts ? "NULLIF(CONCAT_WS(', ', " . implode(', ', $clinicOfferProfileParts) . "), '')" : 'NULL';
        $locationCandidates[] = "CASE WHEN u.role = 'clinic' THEN COALESCE({$clinicOfferProfileLocation}, {$memberOfferProfileLocation}) ELSE {$memberOfferProfileLocation} END";
        $offerLocationExpr = 'COALESCE(' . implode(', ', $locationCandidates) . ", 'Unspecified')";
        $offerLocationJoins = ' FROM community_posts cp LEFT JOIN uinfo u ON u.id = cp.user_id' . ($schema['clinics'] ? ' LEFT JOIN clinic_profiles facility ON facility.user_id = u.id' : '');
        $offerLocationBreakdown = $pdo->query("SELECT {$offerLocationExpr} AS label, COUNT(*) AS total{$offerLocationJoins} WHERE cp.post_type = 'donation' GROUP BY label ORDER BY total DESC, label ASC")->fetchAll();
        $availableOfferWhere = $schema['donation_status'] ? "cp.post_type = 'donation' AND cp.donation_status = 'available' AND (cp.donation_available_date IS NULL OR cp.donation_available_date >= CURDATE()) AND {$offerExpirationSql}" : "cp.post_type = 'donation' AND (cp.donation_available_date IS NULL OR cp.donation_available_date >= CURDATE()) AND {$offerExpirationSql}";
        $availableOfferLocationBreakdown = $pdo->query("SELECT {$offerLocationExpr} AS label, COUNT(*) AS total{$offerLocationJoins} WHERE {$availableOfferWhere} GROUP BY label ORDER BY total DESC, label ASC")->fetchAll();
        $offerTrendStmt = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS label, COUNT(*) AS total FROM community_posts WHERE post_type = 'donation' AND created_at >= :trend_start GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY label");
        $offerTrendStmt->execute([':trend_start' => $trendStart]);
        $offerTrend = $offerTrendStmt->fetchAll();
        $offerAccountBreakdown = $pdo->query("SELECT CASE WHEN u.role = 'clinic' THEN 'Clinics' WHEN u.role = 'user' THEN 'Members' END AS label, COUNT(*) AS total FROM community_posts cp JOIN uinfo u ON u.id = cp.user_id WHERE cp.post_type = 'donation' AND u.role IN ('user', 'clinic') GROUP BY u.role ORDER BY total DESC")->fetchAll();
    }
    $registrationStmt = $pdo->prepare(
        "SELECT DATE_FORMAT(created_at, '%Y-%m') AS label, COUNT(*) AS total
         FROM uinfo WHERE role = 'user' AND created_at >= :trend_start
         GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY label"
    );
    $registrationStmt->execute([':trend_start' => $trendStart]);
    $registrationTrend = $registrationStmt->fetchAll();
    $accountRegistrationStmt = $pdo->prepare(
        "SELECT DATE_FORMAT(created_at, '%Y-%m') AS label,
                SUM(role = 'user') AS members, SUM(role = 'clinic') AS clinics
         FROM uinfo WHERE role IN ('user', 'clinic') AND created_at >= :trend_start
         GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY label"
    );
    $accountRegistrationStmt->execute([':trend_start' => $trendStart]);
    $accountRegistrationTrend = $accountRegistrationStmt->fetchAll();
    $memberGrowthTrend = $pdo->query(
        "SELECT DATE_FORMAT(created_at, '%Y-%m') AS label, COUNT(*) AS total
         FROM uinfo WHERE role = 'user' GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY label"
    )->fetchAll();
    if ($schema['interactions']) {
        $reportStmt = $pdo->prepare(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS label, COUNT(*) AS total
             FROM post_interactions WHERE interaction = 'report' AND created_at >= :trend_start
             GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY label"
        );
        $reportStmt->execute([':trend_start' => $trendStart]);
        $reportTrend = $reportStmt->fetchAll();
    }
}

if ($currentPage === 'analytics' && isset($_GET['export']) && $_GET['export'] === 'requests' && $schema['requests']) {
    $responseExport = $schema['responses']
        ? '(SELECT COUNT(*) FROM request_responses rr WHERE rr.request_id = blood_requests.id)'
        : '0';
    $exportRows = $pdo->query(
        "SELECT blood_type, location, hospital, status, needed_by, created_at, {$responseExport} AS response_count
         FROM blood_requests ORDER BY created_at DESC"
    )->fetchAll();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="blife-blood-request-report.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Blood type', 'Location', 'Hospital', 'Status', 'Needed by', 'Created at', 'Responses']);
    foreach ($exportRows as $exportRow) {
        $values = array_values($exportRow);
        foreach ($values as &$value) {
            $value = (string) $value;
            if (preg_match('/^[\s]*[=+\-@]/', $value)) {
                $value = "'" . $value;
            }
        }
        unset($value);
        fputcsv($output, $values);
    }
    fclose($output);
    exit;
}

$title = $sections[$currentPage];
$adminName = trim(($firstName ?? '') . ' ' . ($lastName ?? ''));
$showClinicCreateAction = $currentPage === 'clinics' && $schema['clinics'] && $schema['account_status'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= admin_h($title) ?> | BLife PH Admin</title>
    <link rel="stylesheet" href="../assets/dashb.css">
    <link rel="stylesheet" href="../assets/auth-loading.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../assets/page-splash.css?v=<?= (int) filemtime(__DIR__ . '/../assets/page-splash.css') ?>">
    <script src="../assets/page-splash.js?v=<?= (int) filemtime(__DIR__ . '/../assets/page-splash.js') ?>"></script>
</head>

<body class="admin-layout blife-page-splash-pending">
    <?php $pageSplashAssetPrefix = '../'; require __DIR__ . '/../includes/page_splash.php'; ?>
    <aside class="admin-sidebar" id="adminSidebar">
        <a class="admin-brand" href="dashboard.php"><img src="../images/BlifePH_no_bg.png" alt=""><span>BLife
                PH</span></a>
        <nav aria-label="Admin navigation">
            <?php foreach ($sidebarGroups as $groupLabel => $links): ?>
                <div class="admin-nav-group">
                    <p class="admin-sidebar-section-label"><?= admin_h($groupLabel) ?></p>
                    <?php foreach ($links as $key => $label): ?>
                        <a href="dashboard.php?page=<?= admin_h($key) ?>" class="<?= $currentPage === $key ? 'active' : '' ?>"
                            <?= $currentPage === $key ? 'aria-current="page"' : '' ?>>
                            <i class="admin-nav-icon fa-solid <?= admin_h([
                                'overview' => 'fa-gauge-high', 'members' => 'fa-users', 'clinics' => 'fa-hospital',
                                'requests' => 'fa-droplet', 'offers' => 'fa-hand-holding-droplet', 'posts' => 'fa-comments', 'reports' => 'fa-flag',
                                'events' => 'fa-calendar-days', 'analytics' => 'fa-chart-column',
                                'activity' => 'fa-clock-rotate-left', 'settings' => 'fa-gear'
                            ][$key] ?? 'fa-circle') ?>" aria-hidden="true"></i>
                            <span class="admin-nav-label"><?= admin_h($label) ?></span>
                            <?php if ($key === 'reports' && $stats['reports'] > 0): ?><b><?= (int) $stats['reports'] ?></b><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
            <div class="admin-nav-group admin-nav-system-group">
                <p class="admin-sidebar-section-label">System</p>
                <a href="dashboard.php?page=settings" class="<?= $currentPage === 'settings' ? 'active' : '' ?>" <?= $currentPage === 'settings' ? 'aria-current="page"' : '' ?>>
                    <i class="admin-nav-icon fa-solid fa-gear" aria-hidden="true"></i><span class="admin-nav-label">Settings</span>
                </a>
                <a href="../logout.php" class="admin-logout"><i class="admin-nav-icon fa-solid fa-right-from-bracket" aria-hidden="true"></i><span class="admin-nav-label">Sign Out</span></a>
            </div>
        </nav>
        <div class="admin-sidebar-user">
            <span><?= admin_h($adminName ?: 'Administrator') ?></span><small>Administrator</small>
        </div>
    </aside>
    <main class="admin-main<?= $currentPage === 'events' ? ' admin-events-main' : '' ?>">
        <header class="admin-page-header<?= $currentPage === 'members' ? ' member-management-header' : ($currentPage === 'clinics' ? ' clinic-management-header' : '') ?><?= in_array($currentPage, ['requests', 'offers'], true) ? ' request-management-header' : '' ?><?= $currentPage === 'events' ? ' admin-events-header' : '' ?><?= $currentPage === 'posts' ? ' admin-posts-header' : '' ?><?= $currentPage === 'reports' ? ' admin-reports-header' : '' ?><?= $currentPage === 'settings' ? ' admin-settings-header' : '' ?>">
            <button class="admin-menu-toggle" id="adminMenuToggle" aria-label="Toggle admin navigation"
                aria-expanded="false">☰</button>
            <h1><?= admin_h($title) ?></h1>
            <?php if ($showClinicCreateAction): ?>
                <button class="admin-button admin-header-create" type="button" data-admin-dialog-open="createClinicDialog"><i class="fa-solid fa-plus" aria-hidden="true"></i> Create Clinic / Blood Bank</button>
            <?php else: ?>
                <span class="admin-role">ADMIN</span>
            <?php endif; ?>
        </header>

        <!-- this part remove some code -->

        <?php if ($currentPage === 'overview'): ?>
            <section class="admin-stat-grid admin-overview-kpis" aria-label="Dashboard key statistics">
                <?php foreach ([
                    ['Registered members', $stats['members'], 'fa-users'],
                    ['Active blood requests', $stats['open'], 'fa-droplet'],
                    ['Available donation offers', $offerStats['available'], 'fa-hand-holding-heart'],
                    ['Clinics & blood banks', $stats['facilities'], 'fa-hospital'],
                    ['Member responses', $stats['responses'], 'fa-reply'],
                    ['Pending reports', $stats['reports'], 'fa-flag']
                ] as [$label, $value, $icon]): ?>
                    <article class="admin-stat"><div class="admin-stat-heading"><span><?= admin_h($label) ?></span><i class="fa-solid <?= admin_h($icon) ?>" aria-hidden="true"></i></div><strong><?= number_format($value) ?></strong></article>
                <?php endforeach; ?>
            </section>
            <?php require __DIR__ . '/partials/analytics.php'; ?>
        <?php elseif ($currentPage === 'members'): ?>
            <form class="admin-filter-form member-filter-form" method="get">
                <input type="hidden" name="page" value="members">
                <input name="q" value="<?= admin_h($query) ?>" placeholder="Search name">
                <select name="btype">
                    <option value="">Any blood type</option>
                    <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $type): ?>
                        <option <?= $bloodType === $type ? 'selected' : '' ?>><?= $type ?></option><?php endforeach; ?>
                </select>
                <?php if ($schema['city']): ?><input name="city" value="<?= admin_h($cityFilter) ?>"
                        placeholder="Province"><?php endif; ?>
                <button type="submit">Filter members</button>
            </form>
            <div class="admin-table-wrapper member-table-wrapper">
                <table class="admin-table member-management-table">
                    <thead>
                        <tr>
                            <th>Member</th>
                            <th>Email</th>
                            <th>Blood type</th>
                            <th>Province</th>
                            <th>Status</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $member): ?>
                            <tr>
                                <td><?= admin_h(trim($member['fname'] . ' ' . $member['lname']) ?: 'Unnamed member') ?></td>
                                <td><?= admin_h($member['email']) ?></td>
                                <td><?= admin_h($member['btype'] ?: '—') ?></td>
                                <td><?= admin_h($member['city'] ?: '—') ?></td>
                                <td><?= admin_h($member['account_status']) ?></td>
                                <td><?= admin_h(date('M j, Y', strtotime($member['created_at']))) ?></td>
                                <td class="member-actions-cell"><?php if ((int) $member['id'] === (int) current_user_id()): ?>You<?php else: ?><div class="member-actions">
                                        <?php if ($schema['account_status']): ?>
                                            <form class="admin-inline-form" method="post" action="action.php"><input type="hidden"
                                                    name="csrf_token" value="<?= admin_h($csrfToken) ?>"><input type="hidden"
                                                    name="action" value="member_status"><input type="hidden" name="user_id"
                                                    value="<?= (int) $member['id'] ?>"><input type="hidden" name="status"
                                                    value="<?= $member['account_status'] === 'suspended' ? 'active' : 'suspended' ?>"><button
                                                    class="admin-button secondary"><?= $member['account_status'] === 'suspended' ? 'Reactivate' : 'Suspend' ?></button>
                                            </form><?php endif; ?>
                                        <form class="admin-inline-form confirm-delete" method="post" action="action.php"><input
                                                type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>"><input
                                                type="hidden" name="action" value="member_delete"><input type="hidden"
                                                name="user_id" value="<?= (int) $member['id'] ?>"><button
                                                class="admin-button danger">Remove</button></form>
                                        </div><?php endif; ?>
                                </td>
                            </tr><?php endforeach; ?>
                    </tbody>
                </table><?php if (!$rows): ?>
                    <p class="empty-state">No members match these filters.</p><?php endif; ?>
            </div>
        <?php elseif ($currentPage === 'clinics'): ?>
            <?php if (!$schema['clinics']): ?><div class="admin-alert info">Apply <code>database_sql/clinic_accounts_migration.sql</code> after the member panel and admin enhancement migrations.</div><?php else: ?>
                <?php if (!$schema['account_status']): ?><div class="admin-alert info">Clinic profiles exist, but account status is missing. Run <code>database_sql/blife_admin_enhancements.sql</code> before creating clinics or changing their status.</div><?php endif; ?>
                <dialog class="admin-dialog clinic-create-dialog" id="createClinicDialog" aria-labelledby="createClinicTitle"><form method="post" action="action.php" class="admin-dialog-form"><input type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>"><input type="hidden" name="action" value="clinic_create"><header class="admin-dialog-heading"><div><p>NEW INSTITUTION</p><h2 id="createClinicTitle">Create Clinic / Blood Bank</h2></div><button type="button" class="admin-dialog-close" data-admin-dialog-close aria-label="Close dialog">×</button></header>
                    <div class="clinic-create-body"><section class="admin-form-section"><h3>Institution Information</h3><div class="admin-dialog-grid"><div class="clinic-location-fields" data-facility-location data-location-api="../api/philippine_locations.php"><label>Province<select name="province" required data-facility-province><option value="">Loading provinces...</option></select></label><label>City / Municipality<select name="city" required disabled data-facility-city><option value="">Select province first</option></select></label><label>Barangay<select name="barangay" disabled data-facility-barangay><option value="">Select city / municipality first</option></select></label><label>Authorized Representative<input name="authorized_representative" maxlength="160" required></label><p class="clinic-location-error" data-facility-location-error role="status" hidden></p></div><label>Facility Name<input name="facility_name" maxlength="180" required></label><label>Facility Type<select name="facility_type" required><option value="clinic">Clinic</option><option value="blood_bank">Blood Bank</option></select></label><label>Contact Number<input name="contact_number" maxlength="30" required></label><label>Official Email Address<input type="email" name="official_email" maxlength="255" required></label>
                    </div></section><section class="admin-form-section"><h3>Account Information</h3><div class="admin-dialog-grid clinic-account-grid"><label>Login Email<input type="email" name="login_email" maxlength="255" required></label><label>Temporary Password<input type="password" name="temporary_password" minlength="12" autocomplete="new-password" required><small>At least 12 characters. The facility will change it after its first login.</small></label>
                </div></section></div><footer class="admin-dialog-actions clinic-create-footer"><button class="admin-button secondary" type="button" data-admin-dialog-close>Cancel</button><button class="admin-button" type="submit"><i class="fa-solid fa-plus" aria-hidden="true"></i> Create Account</button></footer></form></dialog>
                <form class="admin-filter-form clinic-filter-form" method="get"><input type="hidden" name="page" value="clinics"><input name="q" value="<?= admin_h($query) ?>" placeholder="Search facility, login email, location"><select name="facility_type"><option value="">All facility types</option><option value="clinic" <?= ($_GET['facility_type'] ?? '') === 'clinic' ? 'selected' : '' ?>>Clinic</option><option value="blood_bank" <?= ($_GET['facility_type'] ?? '') === 'blood_bank' ? 'selected' : '' ?>>Blood bank</option></select><select name="clinic_status"><option value="">All statuses</option><option value="active" <?= ($_GET['clinic_status'] ?? '') === 'active' ? 'selected' : '' ?>>Active</option><option value="suspended" <?= ($_GET['clinic_status'] ?? '') === 'suspended' ? 'selected' : '' ?>>Suspended</option></select><button>Search facilities</button></form>
                <?php foreach ($clinicRows as $clinic): $clinicEditValues = is_array($clinicEditFailure) && (int) ($clinicEditFailure['clinic_id'] ?? 0) === (int) $clinic['user_id'] ? $clinicEditFailure['values'] : []; ?><article class="admin-panel clinic-record"><header><div class="clinic-record-title"><h2><?= admin_h($clinic['facility_name']) ?> <?php if ((int) $clinic['is_verified']): ?><span class="clinic-verified">✓ Admin verified</span><?php endif; ?></h2><p><?= admin_h(ucwords(str_replace('_',' ',$clinic['facility_type']))) ?> · <?= admin_h($clinic['city'] . ', ' . $clinic['province']) ?></p></div><span class="clinic-status <?= admin_h($clinic['account_status']) ?>"><?= admin_h(ucfirst($clinic['account_status'])) ?></span><button class="admin-button clinic-edit-trigger" type="button" data-admin-dialog-open="editClinicDialog<?= (int) $clinic['user_id'] ?>" title="Edit Institution" aria-label="Edit Institution: <?= admin_h($clinic['facility_name']) ?>"><i class="fa-solid fa-pen" aria-hidden="true"></i></button></header>
                <dl class="clinic-details-grid">
                    <div><dt>Address</dt><dd><?= admin_h($clinic['facility_address']) ?></dd></div><div><dt>City</dt><dd><?= admin_h($clinic['city']) ?></dd></div>
                    <div><dt>Province</dt><dd><?= admin_h($clinic['province']) ?></dd></div><div><dt>Contact Number</dt><dd><?= admin_h($clinic['contact_number']) ?></dd></div>
                    <div><dt>Official Email</dt><dd><?= admin_h($clinic['official_email']) ?></dd></div><div><dt>Login Email</dt><dd><?= admin_h($clinic['login_email']) ?></dd></div>
                    <div><dt>Representative</dt><dd><?= admin_h($clinic['authorized_representative']) ?></dd></div><div><dt>Created</dt><dd><?= admin_h(date('M j, Y', strtotime($clinic['account_created_at']))) ?></dd></div>
                    <div class="clinic-detail-description"><dt>Description</dt><dd><?= admin_h($clinic['description'] ?: '—') ?></dd></div>
                </dl>
                <dialog class="admin-dialog clinic-edit-dialog" id="editClinicDialog<?= (int) $clinic['user_id'] ?>" aria-labelledby="editClinicTitle<?= (int) $clinic['user_id'] ?>" aria-describedby="editClinicDescription<?= (int) $clinic['user_id'] ?>" data-reopen="<?= $clinicEditValues ? 'true' : 'false' ?>"><form class="admin-dialog-form clinic-edit-form" method="post" action="action.php"><input type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>"><input type="hidden" name="action" value="clinic_update"><input type="hidden" name="clinic_id" value="<?= (int) $clinic['user_id'] ?>"><header class="admin-dialog-heading"><div><p>INSTITUTION DETAILS</p><h2 id="editClinicTitle<?= (int) $clinic['user_id'] ?>">Edit Institution Information</h2><span id="editClinicDescription<?= (int) $clinic['user_id'] ?>"></span></div><button type="button" class="admin-dialog-close" data-admin-dialog-close aria-label="Close edit institution dialog">×</button></header>
                    <div class="clinic-edit-body"><div class="clinic-edit-grid">
                        <label>Facility Name<input name="facility_name" maxlength="180" value="<?= admin_h($clinicEditValues['facility_name'] ?? $clinic['facility_name']) ?>" required></label>
                        <label>Facility Type<select name="facility_type" required><option value="clinic" <?= ($clinicEditValues['facility_type'] ?? $clinic['facility_type']) === 'clinic' ? 'selected' : '' ?>>Clinic</option><option value="blood_bank" <?= ($clinicEditValues['facility_type'] ?? $clinic['facility_type']) === 'blood_bank' ? 'selected' : '' ?>>Blood Bank</option></select></label>
                        <div class="clinic-edit-location-fields" data-facility-location data-location-api="../api/philippine_locations.php" data-current-province="<?= admin_h($clinicEditValues['province'] ?? $clinic['province']) ?>" data-current-city="<?= admin_h($clinicEditValues['city'] ?? $clinic['city']) ?>" data-current-barangay="<?= admin_h($clinicEditValues['barangay'] ?? ($clinic['barangay'] ?? '')) ?>"><label>Province<select name="province" required data-facility-province><option value="">Loading provinces...</option></select></label><label>City / Municipality<select name="city" required disabled data-facility-city><option value="">Select province first</option></select></label><label>Barangay<select name="barangay" disabled data-facility-barangay><option value="">Select city / municipality first</option></select></label><label>Representative<input name="authorized_representative" maxlength="160" value="<?= admin_h($clinicEditValues['authorized_representative'] ?? $clinic['authorized_representative']) ?>" required></label><p class="clinic-location-error" data-facility-location-error role="status" hidden></p></div>
                        <label>Contact Number<input name="contact_number" maxlength="30" value="<?= admin_h($clinicEditValues['contact_number'] ?? $clinic['contact_number']) ?>" required></label>
                        <label>Official Email<input type="email" name="official_email" maxlength="255" value="<?= admin_h($clinicEditValues['official_email'] ?? $clinic['official_email']) ?>" required></label>
                    </div></div><footer class="admin-dialog-actions clinic-edit-footer"><button class="admin-button secondary" type="button" data-admin-dialog-close>Cancel</button><button class="admin-button" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save Changes</button></footer>
                </form></dialog>
                <section class="clinic-admin-actions" aria-label="Administrative institution actions"><h3>Administrative Actions</h3><div class="clinic-admin-actions-row">
                <form class="admin-inline-form" method="post" action="action.php"><input type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>"><input type="hidden" name="action" value="clinic_status"><input type="hidden" name="clinic_id" value="<?= (int) $clinic['user_id'] ?>"><input type="hidden" name="status" value="<?= $clinic['account_status'] === 'active' ? 'suspended' : 'active' ?>"><button class="admin-button secondary" <?= !$schema['account_status'] ? 'disabled title="Run the admin enhancement migration first."' : '' ?>><?= $clinic['account_status'] === 'active' ? 'Suspend Institution' : 'Activate Institution' ?></button></form><form class="admin-inline-form" method="post" action="action.php"><input type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>"><input type="hidden" name="action" value="clinic_verification"><input type="hidden" name="clinic_id" value="<?= (int) $clinic['user_id'] ?>"><input type="hidden" name="verified" value="<?= (int) $clinic['is_verified'] ? '0' : '1' ?>"><button class="admin-button secondary"><?= (int) $clinic['is_verified'] ? 'Remove Verification' : 'Verify Institution' ?></button></form></div></section></article><?php endforeach; ?><?php if (!$clinicRows): ?><div class="clinic-empty-state"><i class="fa-solid fa-hospital" aria-hidden="true"></i><p>No clinics or blood banks found</p></div><?php endif; ?>
            <?php endif; ?>
        <?php elseif ($currentPage === 'requests'): ?>
            <?php if (!$schema['requests']): ?>
                <div class="admin-alert info">Blood request tables are not installed. Apply the member panel migration first.
                </div><?php else: ?>
                <form class="admin-filter-form request-filter-form" method="get">
                    <input type="hidden" name="page" value="requests"><input name="q" value="<?= admin_h($query) ?>"
                        placeholder="Search Requester"><select name="btype">
                        <option value="">Any blood type</option>
                        <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $type): ?>
                            <option <?= $bloodType === $type ? 'selected' : '' ?>><?= $type ?></option><?php endforeach; ?>
                    </select>
                    <button>Filter requests</button>
                </form>
                <div class="admin-table-wrapper request-table-wrapper">
                    <table class="admin-table request-management-table">
                        <thead>
                            <tr>
                                <th>Request</th>
                                <th>Requester</th>
                                <th>Province</th>
                                <th>Urgency</th>
                                <th>Needed by</th>
                                <th>Responses</th>
                                <th>Status</th>
                                <th>Removal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $request):
                                $requestExpired = $request['status'] === 'open' && $request['needed_by'] < date('Y-m-d');
                                $displayStatus = $requestExpired ? 'expired' : (string) $request['status'];
                                $displayStatusLabel = $displayStatus === 'open' ? 'Active' : ($displayStatus === 'fulfilled' ? 'Completed' : ucfirst($displayStatus));
                                $requesterName = trim($request['fname'] . ' ' . $request['lname']);
                                $neededByLabel = date('M j, Y', strtotime($request['needed_by']));
                                $requestSummary = 'Request #' . (int) $request['id'] . ': ' . $request['blood_type'] . ' · ' . (int) $request['units'] . ' unit(s) · ' . ($requesterName ?: 'Unknown requester') . ' · ' . ($request['location'] ?: 'Province not specified') . ' · Needed ' . $neededByLabel; ?>
                                <tr>
                                    <td><span class="request-table-summary"><?= admin_h($request['blood_type']) ?> · <?= (int) $request['units'] ?> unit<?= (int) $request['units'] === 1 ? '' : 's' ?></span><?php if (trim((string) ($request['details'] ?? '')) !== ''): ?><details class="request-table-more"><summary>Details</summary><p><?= nl2br(admin_h($request['details'])) ?></p></details><?php endif; ?></td>
                                    <td><?= admin_h($requesterName) ?></td>
                                    <td><span class="request-table-province" title="<?= admin_h($request['location']) ?>"><?= admin_h($request['location']) ?></span></td>
                                    <td><span class="urgency-badge urgency-<?= admin_h($request['urgency'] ?? 'routine') ?>"><?= admin_h(ucfirst($request['urgency'] ?? 'routine')) ?></span></td>
                                    <td><?= admin_h($neededByLabel) ?></td>
                                    <td><?= (int) $request['response_count'] ?></td>
                                    <td><span class="request-status-badge request-status-<?= admin_h($displayStatus) ?>"><?= admin_h($displayStatusLabel) ?></span><?php if (!empty($request['status_reason'])): ?><details class="request-table-more"><summary>Reason</summary><p><?= nl2br(admin_h($request['status_reason'])) ?></p></details><?php endif; ?></td>
                                    <td>
                                        <form method="post" action="action.php" class="request-removal-form" data-request-summary="<?= admin_h($requestSummary) ?>"><input
                                                type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>"><input
                                                type="hidden" name="action" value="request_remove"><input type="hidden"
                                                name="request_id" value="<?= (int) $request['id'] ?>"><input type="hidden" name="reason" value=""><button class="admin-button danger" type="submit" aria-label="Remove blood request #<?= (int) $request['id'] ?>">Remove</button></form>
                                    </td>
                                </tr><?php endforeach; ?>
                        </tbody>
                    </table><?php if (!$rows): ?>
                        <p class="empty-state">No requests found.</p><?php endif; ?>
                </div><?php endif; ?>
        <?php elseif ($currentPage === 'offers'): ?>
            <?php if (!$schema['posts'] || !$schema['donation_fields']): ?>
                <div class="admin-alert info">Donation offer fields are not installed. Apply the existing donation offers migration first.</div>
            <?php else: ?>
                <form class="admin-filter-form request-filter-form offer-filter-form" method="get">
                    <input type="hidden" name="page" value="offers">
                    <input name="q" value="<?= admin_h($query) ?>" placeholder="Search donor or facility" aria-label="Search donor or facility">
                    <select name="btype" aria-label="Blood type">
                        <option value="">Any blood type</option>
                        <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $type): ?>
                            <option value="<?= admin_h($type) ?>" <?= $bloodType === $type ? 'selected' : '' ?>><?= admin_h($type) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="status" aria-label="Status">
                        <option value="">Any status</option>
                        <?php foreach (['available' => 'Available', 'unavailable' => 'Unavailable', 'completed' => 'Completed', 'expired' => 'Expired', 'cancelled' => 'Cancelled', 'draft' => 'Draft'] as $statusValue => $statusLabel): ?>
                            <option value="<?= admin_h($statusValue) ?>" <?= $status === $statusValue ? 'selected' : '' ?>><?= admin_h($statusLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Filter offers</button>
                </form>
                <div class="admin-table-wrapper request-table-wrapper">
                    <table class="admin-table request-management-table offer-management-table">
                        <thead><tr>
                            <th>Blood Type</th><th>Donor / Facility</th><th>Province</th><th>Availability</th>
                            <th>Posted Date</th><th>Responses</th><th>Status</th><th>Actions</th>
                        </tr></thead>
                        <tbody>
                            <?php foreach ($rows as $offer):
                                $availableDate = !empty($offer['donation_available_date']) ? date('M j, Y', strtotime($offer['donation_available_date'])) : 'Not specified';
                                $availableTime = !empty($offer['donation_available_time']) ? date('g:i A', strtotime($offer['donation_available_time'])) : '';
                                $postedDate = date('M j, Y', strtotime($offer['created_at']));
                                $postedTime = date('g:i A', strtotime($offer['created_at']));
                                $offerStatus = (string) $offer['display_status'];
                                $offerSummary = 'Offer #' . (int) $offer['id'] . ': ' . ($offer['donation_blood_type'] ?: 'Blood type not specified') . ' · ' . $offer['display_name'] . ' · ' . $offer['province']; ?>
                                <tr>
                                    <td><?= admin_h($offer['donation_blood_type'] ?: 'Not specified') ?></td>
                                    <td title="<?= admin_h($offer['display_name']) ?>"><?= admin_h($offer['display_name']) ?></td>
                                    <td><span class="request-table-province" title="<?= admin_h($offer['province']) ?>"><?= admin_h($offer['province']) ?></span></td>
                                    <td><?= admin_h($availableDate) ?><?php if ($availableTime !== ''): ?><small class="offer-table-time"><?= admin_h($availableTime) ?></small><?php endif; ?></td>
                                    <td><?= admin_h($postedDate) ?><small class="offer-table-time"><?= admin_h($postedTime) ?></small></td>
                                    <td><?= (int) $offer['response_count'] ?></td>
                                    <td><span class="request-status-badge offer-status-<?= admin_h($offerStatus) ?>"><?= admin_h(ucfirst($offerStatus)) ?></span></td>
                                    <td><form method="post" action="action.php" class="offer-removal-form" data-offer-summary="<?= admin_h($offerSummary) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>">
                                        <input type="hidden" name="action" value="offer_remove">
                                        <input type="hidden" name="offer_id" value="<?= (int) $offer['id'] ?>">
                                        <input type="hidden" name="reason" value="">
                                        <button class="admin-button danger" type="submit" aria-label="Remove donation offer #<?= (int) $offer['id'] ?>">Remove</button>
                                    </form></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if (!$rows): ?><p class="empty-state">No donation offers found.</p><?php endif; ?>
                </div>
            <?php endif; ?>
        <?php elseif ($currentPage === 'posts'): ?>
            <form class="admin-filter-form admin-posts-filter" method="get"><input type="hidden" name="page" value="posts"><input id="adminPostSearch" name="q" aria-label="Search post or author"
                    value="<?= admin_h($query) ?>" placeholder="Search post or author"><button type="submit">Search posts</button></form>
            <div class="admin-table-wrapper admin-posts-table-wrapper">
                <table class="admin-table admin-posts-table">
                    <thead>
                        <tr>
                            <th>Post</th>
                            <th>Author</th>
                            <th>Category</th>
                            <th>Engagement</th>
                            <th>Published</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody><?php foreach ($rows as $post):
                        $postPreview = trim(preg_replace('/\s+/u', ' ', (string) $post['content']) ?? (string) $post['content']);
                        $postPreview = function_exists('mb_strimwidth') ? mb_strimwidth($postPreview, 0, 140, '…') : (strlen($postPreview) > 140 ? substr($postPreview, 0, 140) . '…' : $postPreview); ?>
                            <tr>
                                <td>
                                    <div class="admin-post-cell">
                                        <div class="admin-post-content" id="admin-post-content-<?= (int) $post['id'] ?>"><?= admin_h((string) $post['content']) ?></div>
                                        <button type="button" class="admin-post-expand" aria-controls="admin-post-content-<?= (int) $post['id'] ?>" aria-expanded="false" aria-label="Expand post content" hidden><span aria-hidden="true">+</span></button>
                                    </div>
                                </td>
                                <td><strong><?= admin_h(trim($post['fname'] . ' ' . $post['lname'])) ?></strong></td>
                                <td><span class="admin-post-type-badge <?= admin_h($post['post_type']) ?>"><?= admin_h(ucwords(str_replace('_', ' ', $post['post_type']))) ?></span></td>
                                <td><span class="admin-post-engagement"><span><?= (int) $post['like_count'] ?> likes</span><span><?= (int) $post['comment_count'] ?> comments</span></span></td>
                                <td><time class="admin-post-date" datetime="<?= admin_h(date('c', strtotime($post['created_at']))) ?>"><?= admin_h(date('M j, Y', strtotime($post['created_at']))) ?><small><?= admin_h(date('g:i A', strtotime($post['created_at']))) ?></small></time></td>
                                <td>
                                    <form method="post" action="action.php" class="admin-inline-form admin-post-moderation-form" data-post-title="<?= admin_h($postPreview) ?>"><input
                                            type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>"><input
                                            type="hidden" name="action" value="post_remove"><input type="hidden" name="post_id"
                                            value="<?= (int) $post['id'] ?>"><input type="hidden" name="reason" value=""><button
                                            type="submit" class="admin-button danger" aria-label="Remove community post #<?= (int) $post['id'] ?>">Remove</button></form>
                                </td>
                            </tr><?php endforeach; ?>
                    </tbody>
                </table><?php if (!$rows): ?>
                    <p class="empty-state">No community posts found.</p><?php endif; ?>
            </div>
        <?php elseif ($currentPage === 'reports'): ?>
            <?php if ($contentModerationRules !== ''): ?><div class="admin-settings-note admin-reports-rules"><strong> Content moderation rules</strong><span><?= nl2br(admin_h($contentModerationRules)) ?></span></div><?php endif; ?>
            <section class="admin-reports-section" aria-labelledby="reportedPostsHeading">
                <h2 id="reportedPostsHeading">Reported Posts</h2>
                <?php if ($rows): ?><div class="admin-table-wrapper admin-reports-table-wrapper">
                <table class="admin-table admin-reports-table admin-reported-posts-table">
                    <thead>
                        <tr>
                            <th>Reported post</th>
                            <th>Author</th>
                            <th>Reporter / reason</th>
                            <th>Report date</th>
                            <th>Counts</th>
                            <th>Review action</th>
                        </tr>
                    </thead>
                    <tbody><?php foreach ($rows as $report):
                        $reportedTime = strtotime((string) $report['reported_at']); ?>
                            <tr>
                                <td>
                                    <details>
                                        <summary>
                                            <?= admin_h(function_exists('mb_strimwidth') ? mb_strimwidth($report['content'], 0, 100, '…') : substr($report['content'], 0, 100)) ?>
                                        </summary>
                                        <p><?= nl2br(admin_h($report['content'])) ?></p>
                                    </details>
                                </td>
                                <td><?= admin_h(trim($report['author_first'] . ' ' . $report['author_last'])) ?></td>
                                <td><?= admin_h(trim($report['reporter_first'] . ' ' . $report['reporter_last'])) ?><br><small><?= admin_h($report['report_reason'] ?: 'No reason supplied') ?></small>
                                </td>
                                <td><time class="admin-report-date" datetime="<?= admin_h($reportedTime ? date('c', $reportedTime) : (string) $report['reported_at']) ?>"><?= $reportedTime ? admin_h(date('M j, Y', $reportedTime)) : admin_h($report['reported_at']) ?><?php if ($reportedTime): ?><small><?= admin_h(date('g:i A', $reportedTime)) ?></small><?php endif; ?></time></td>
                                <td><?= (int) $report['report_count'] ?>
                                    reports<br><small><?= (int) $report['author_report_count'] ?> on this author</small></td>
                                <td>
                                    <form method="post" action="review_report.php" class="admin-action-form report-review-form">
                                        <input type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>"><input
                                            type="hidden" name="post_id" value="<?= (int) $report['post_id'] ?>"><input
                                            type="hidden" name="reporter_id" value="<?= (int) $report['reporter_id'] ?>"><input
                                            name="reason" maxlength="255" placeholder="Review reason" required><button
                                            name="action" value="dismiss" class="admin-button secondary">Dismiss</button><?php if ($report['post_type'] !== 'event'): ?><button
                                            name="action" value="delete" class="admin-button danger">Remove post</button><?php endif; ?>
                                    </form>
                                </td>
                            </tr><?php endforeach; ?>
                    </tbody>
                </table>
                </div><?php else: ?><p class="empty-state admin-report-empty">No reported posts to review.</p><?php endif; ?>
            </section>
            <section class="admin-reports-section" aria-labelledby="reportedMessagesHeading">
                <h2 id="reportedMessagesHeading">Reported Private Messages</h2>
                <?php if (!$schema['message_reports']): ?>
                    <p class="admin-alert info">Message reports are unavailable until
                        <code>database_sql/messages_inbox_migration.sql</code> is applied.
                    </p>
                <?php else: ?>
                    <?php if ($messageReportRows): ?><div class="admin-table-wrapper admin-reports-table-wrapper">
                        <table class="admin-table admin-reports-table admin-reported-messages-table">
                            <thead>
                                <tr>
                                    <th>Message / sender</th>
                                    <th>Reporter / reason</th>
                                    <th>Report date</th>
                                    <th>Status</th>
                                    <th>Review</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($messageReportRows as $report):
                                    $reportedTime = strtotime((string) $report['created_at']); ?>
                                    <tr>
                                        <td><strong><?= admin_h($report['message_type'] === 'donation_offer' ? 'Donation offer' : 'Blood request') ?></strong><br><?= nl2br(admin_h($report['reported_message'] ?: '[Message no longer available]')) ?><br><small>From
                                                <?= admin_h(trim($report['sender_first'] . ' ' . $report['sender_last']) ?: 'Former member') ?></small>
                                        </td>
                                        <td><?= admin_h(trim($report['reporter_first'] . ' ' . $report['reporter_last']) ?: 'Former member') ?><br><small><?= admin_h($report['reason']) ?></small>
                                        </td>
                                        <td><time class="admin-report-date" datetime="<?= admin_h($reportedTime ? date('c', $reportedTime) : (string) $report['created_at']) ?>"><?= $reportedTime ? admin_h(date('M j, Y', $reportedTime)) : admin_h($report['created_at']) ?><?php if ($reportedTime): ?><small><?= admin_h(date('g:i A', $reportedTime)) ?></small><?php endif; ?></time></td>
                                        <td><span class="admin-report-status admin-report-status-<?= admin_h($report['status']) ?>"><?= admin_h(ucfirst($report['status'])) ?></span></td>
                                        <td><?php if ($report['status'] === 'pending'): ?>
                                                <form method="post" action="action.php"><input type="hidden" name="csrf_token"
                                                        value="<?= admin_h($csrfToken) ?>"><input type="hidden" name="action"
                                                        value="message_report_review"><input type="hidden" name="report_id"
                                                        value="<?= (int) $report['id'] ?>"><button class="admin-button secondary">Mark
                                                        reviewed</button></form><?php else: ?>Reviewed<?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div><?php else: ?><p class="empty-state admin-report-empty">No reported messages to review.</p><?php endif; ?>
                <?php endif; ?>
            </section>
        <?php elseif ($currentPage === 'events'): ?>
            <?php if (!$schema['event_fields']): ?>
                <div class="admin-alert info">Donation event management needs the updated event columns. Apply
                    <code>database_sql/blife_admin_modules_migration.sql</code>.
                </div>
            <?php else: ?>
                <div class="admin-table-wrapper admin-events-table-wrapper">
                    <table class="admin-table admin-events-table">
                        <thead>
                            <tr>
                                <th>Event title</th>
                                <th>Description</th>
                                <th>Date</th>
                                <th>Venue</th>
                                <th>Organizer</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody><?php foreach ($rows as $event): ?>
                                <tr>
                                    <td class="admin-event-title"><?= admin_h($event['event_title'] ?: 'Untitled event') ?></td>
                                    <td><details class="admin-event-description"><summary aria-label="Toggle full event description"><span><?= admin_h($event['content']) ?></span></summary></details></td>
                                    <td class="admin-event-date"><?= !empty($event['event_date']) ? admin_h(date('M j, Y', strtotime($event['event_date']))) : '—' ?></td>
                                    <td class="admin-event-venue"><?= admin_h(trim($event['venue'] . ($event['event_city'] !== '' ? ', ' . $event['event_city'] : ''))) ?></td>
                                    <td><?= admin_h($event['organizer'] !== '' ? $event['organizer'] : (trim($event['fname'] . ' ' . $event['lname']) ?: '—')) ?></td>
                                    <td><span class="admin-event-status admin-event-status-<?= admin_h($event['event_status']) ?>"><?= admin_h(ucfirst($event['event_status'])) ?></span></td>
                                </tr><?php endforeach; ?>
                        </tbody>
                    </table><?php if (!$rows): ?>
                        <p class="empty-state">No donation events have been created.</p><?php endif; ?>
                </div><?php endif; ?>
        <?php elseif ($currentPage === 'analytics'): ?>
            <?php require __DIR__ . '/partials/analytics.php'; ?>
            <?php if ($schema['requests']): ?><a class="admin-button"
                    href="dashboard.php?page=analytics&amp;export=requests">Export requests CSV</a><?php endif; ?>
        <?php elseif ($currentPage === 'activity'): ?>
            <?php if (!$schema['activity']): ?>
                <div class="admin-alert info">The audit table is not installed. Apply the admin enhancement migration.</div>
            <?php else: ?>
                <div class="admin-table-wrapper">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>Administrator</th>
                                <th>Action</th>
                                <th>Record</th>
                                <th>Reason / details</th>
                            </tr>
                        </thead>
                        <tbody><?php foreach ($rows as $log): ?>
                                <tr>
                                    <td><?= admin_h($log['created_at']) ?></td>
                                    <td><?= admin_h(trim(($log['fname'] ?? '') . ' ' . ($log['lname'] ?? '')) ?: 'Admin #' . $log['admin_id']) ?>
                                    </td>
                                    <td><?= admin_h($log['action']) ?></td>
                                    <td><?= admin_h($log['affected_table']) ?> #<?= (int) $log['affected_record_id'] ?></td>
                                    <td><?= admin_h($log['reason'] ?: $log['action_details']) ?></td>
                                </tr><?php endforeach; ?>
                        </tbody>
                    </table><?php if (!$rows): ?>
                        <p class="empty-state">No recorded admin actions yet.</p><?php endif; ?>
                </div><?php endif; ?>
        <?php elseif ($currentPage === 'settings'): ?>
            <section class="admin-panel admin-system-settings">
                <?php if (!$schema['settings']): ?><div class="admin-alert info">Settings are unavailable right now.</div>
                <?php else: ?>
                <nav class="admin-settings-tabs" role="tablist" aria-label="System settings sections">
                    <button type="button" role="tab" id="settings-tab-account" aria-controls="settings-panel-account" aria-selected="true" data-settings-tab="account">Account &amp; Security</button>
                    <button type="button" role="tab" id="settings-tab-blood" aria-controls="settings-panel-blood" aria-selected="false" data-settings-tab="blood_services">Blood Services</button>
                    <button type="button" role="tab" id="settings-tab-community" aria-controls="settings-panel-community" aria-selected="false" data-settings-tab="community">Community</button>
                    <button type="button" role="tab" id="settings-tab-maintenance" aria-controls="settings-panel-maintenance" aria-selected="false" data-settings-tab="maintenance">Maintenance</button>
                </nav>
                <div class="admin-settings-panels">
                    <section role="tabpanel" id="settings-panel-account" aria-labelledby="settings-tab-account" data-settings-panel="account" class="admin-settings-account-panel">
                        <form class="admin-event-form admin-settings-form admin-account-form" method="post" action="action.php" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>">
                            <input type="hidden" name="action" value="change_admin_email">
                            <h2>Email Address</h2>
                            <label for="adminCurrentEmail">Current Email Address</label>
                            <input id="adminCurrentEmail" type="email" value="<?= admin_h($adminAccountEmail) ?>" readonly>
                            <label for="adminNewEmail">New Email Address</label>
                            <input id="adminNewEmail" type="email" name="new_email" maxlength="255" autocomplete="email" required>
                            <label for="adminEmailPassword">Current Password</label>
                            <div class="admin-password-field"><input id="adminEmailPassword" type="password" name="current_password" autocomplete="current-password" required><button type="button" data-admin-password-toggle aria-label="Show password" aria-controls="adminEmailPassword"><i class="fa-solid fa-eye" aria-hidden="true"></i></button></div>
                            <button class="admin-button admin-button-compact" type="submit">Update Email</button>
                        </form>
                        <form class="admin-event-form admin-settings-form admin-account-form" method="post" action="action.php" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>">
                            <input type="hidden" name="action" value="change_admin_password">
                            <h2>Change Password</h2>
                            <label for="adminPasswordCurrent">Current Password</label>
                            <div class="admin-password-field"><input id="adminPasswordCurrent" type="password" name="current_password" autocomplete="current-password" required><button type="button" data-admin-password-toggle aria-label="Show password" aria-controls="adminPasswordCurrent"><i class="fa-solid fa-eye" aria-hidden="true"></i></button></div>
                            <label for="adminPasswordNew">New Password</label>
                            <div class="admin-password-field"><input id="adminPasswordNew" type="password" name="new_password" minlength="8" pattern="(?=.*[A-Z])(?=.*[a-z])(?=.*[0-9]).{8,}" title="Use at least 8 characters with uppercase, lowercase, and a number." autocomplete="new-password" required><button type="button" data-admin-password-toggle aria-label="Show password" aria-controls="adminPasswordNew"><i class="fa-solid fa-eye" aria-hidden="true"></i></button></div>
                            <label for="adminPasswordConfirm">Confirm New Password</label>
                            <div class="admin-password-field"><input id="adminPasswordConfirm" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required><button type="button" data-admin-password-toggle aria-label="Show password" aria-controls="adminPasswordConfirm"><i class="fa-solid fa-eye" aria-hidden="true"></i></button></div>
                            <button class="admin-button admin-button-compact" type="submit">Update Password</button>
                        </form>
                    </section>
                    <form class="admin-event-form admin-settings-form admin-settings-system-form" method="post" action="action.php">
                    <input type="hidden" name="csrf_token" value="<?= admin_h($csrfToken) ?>">
                    <input type="hidden" name="action" value="save_settings">
                    <input type="hidden" name="settings_section" value="blood_services">
                    <section role="tabpanel" id="settings-panel-blood" aria-labelledby="settings-tab-blood" data-settings-panel="blood_services" hidden>
                        <label for="settingRequestMaxUnits">Maximum Units per Blood Request</label>
                        <input id="settingRequestMaxUnits" type="number" name="request_max_units" min="1" max="20" value="<?= admin_h($platformSettings['request_max_units'] ?? '20') ?>" required>
                    </section>
                    <section role="tabpanel" id="settings-panel-community" aria-labelledby="settings-tab-community" data-settings-panel="community" hidden>
                        <label for="settingCommunityGuidelines">Community Guidelines</label>
                        <textarea id="settingCommunityGuidelines" name="moderation_guidelines" rows="6" maxlength="5000" required><?= admin_h($platformSettings['moderation_guidelines'] ?? ($moderationGuidelines ?: 'Review reports in context, remove content that violates community rules, and record a clear reason for moderation.')) ?></textarea>
                    </section>
                    <section role="tabpanel" id="settings-panel-maintenance" aria-labelledby="settings-tab-maintenance" data-settings-panel="maintenance" hidden>
                        <label class="admin-settings-maintenance"><input type="checkbox" name="maintenance_mode" value="1" <?= ($platformSettings['maintenance_mode'] ?? '0') === '1' ? 'checked' : '' ?>> Maintenance mode</label>
                    </section>
                    <div class="admin-settings-actions" hidden><button class="admin-button admin-button-compact" type="submit">Save Changes</button></div>
                    </form>
                </div><?php endif; ?>
            </section>        <?php endif; ?>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php if (consume_login_success_flash()): ?><script>window.blifeLoginSuccess = true;</script><?php endif; ?>
    <script src="../validation/admin-clinic-location.js"></script>
    <script src="../assets/auth-loading.js"></script>
    <script src="../validation/auth-notices.js"></script>
    <script>
        const settingsTabs = [...document.querySelectorAll('[data-settings-tab]')];
        const settingsActions = document.querySelector('.admin-settings-actions');
        const systemSettingsForm = document.querySelector('.admin-settings-system-form');
        const activateSettingsTab = (tab) => {
            settingsTabs.forEach((candidate) => {
                const active = candidate === tab;
                candidate.setAttribute('aria-selected', String(active));
                const panel = document.querySelector(`[data-settings-panel="${candidate.dataset.settingsTab}"]`);
                if (panel) {
                    panel.hidden = !active;
                    if (panel.closest('.admin-settings-system-form')) {
                        panel.querySelectorAll('input:not([type="hidden"]), textarea').forEach((field) => field.disabled = !active);
                    }
                }
            });
            if (settingsActions) settingsActions.hidden = tab.dataset.settingsTab === 'account';
            if (systemSettingsForm && tab.dataset.settingsTab !== 'account') systemSettingsForm.querySelector('[name="settings_section"]').value = tab.dataset.settingsTab;
        };
        settingsTabs.forEach((tab) => tab.addEventListener('click', () => activateSettingsTab(tab)));
        if (settingsTabs.length) activateSettingsTab(settingsTabs[0]);
        document.querySelector('.admin-settings-system-form')?.addEventListener('invalid', (event) => {
            const panel = event.target.closest('[data-settings-panel]');
            const tab = settingsTabs.find((candidate) => candidate.dataset.settingsTab === panel?.dataset.settingsPanel);
            if (tab) activateSettingsTab(tab);
        }, true);
        document.querySelectorAll('[data-admin-password-toggle]').forEach((button) => button.addEventListener('click', () => {
            const input = document.getElementById(button.getAttribute('aria-controls'));
            if (!input) return;
            const visible = input.type === 'password';
            input.type = visible ? 'text' : 'password';
            button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
            button.querySelector('i')?.classList.toggle('fa-eye', !visible);
            button.querySelector('i')?.classList.toggle('fa-eye-slash', visible);
        }));
        const menuButton = document.getElementById('adminMenuToggle');
        const sidebar = document.getElementById('adminSidebar');
        menuButton.addEventListener('click', () => {
            const open = sidebar.classList.toggle('open');
            menuButton.setAttribute('aria-expanded', String(open));
        });
        document.querySelectorAll('.confirm-delete').forEach((form) => form.addEventListener('submit', (event) => {
            if (!window.confirm('Remove this record? This action cannot be undone.')) event.preventDefault();
        }));
        const postTable = document.querySelector('.admin-posts-table');
        if (postTable) {
            const postCells = [...postTable.querySelectorAll('.admin-post-cell')];
            const updatePostOverflow = () => {
                postCells.forEach((cell) => {
                    const content = cell.querySelector('.admin-post-content');
                    const button = cell.querySelector('.admin-post-expand');
                    const wasExpanded = content.classList.contains('is-expanded');
                    content.classList.remove('is-expanded');
                    button.hidden = true;
                    const overflows = content.scrollHeight > content.clientHeight + 1 || content.scrollWidth > content.clientWidth + 1;
                    button.hidden = !overflows;
                    content.classList.toggle('is-expanded', overflows && wasExpanded);
                    button.setAttribute('aria-expanded', String(overflows && wasExpanded));
                    button.setAttribute('aria-label', overflows && wasExpanded ? 'Collapse post content' : 'Expand post content');
                    button.querySelector('span').textContent = overflows && wasExpanded ? '−' : '+';
                });
            };
            postCells.forEach((cell) => cell.querySelector('.admin-post-expand').addEventListener('click', (event) => {
                const button = event.currentTarget;
                const content = cell.querySelector('.admin-post-content');
                const expanded = content.classList.toggle('is-expanded');
                button.setAttribute('aria-expanded', String(expanded));
                button.setAttribute('aria-label', expanded ? 'Collapse post content' : 'Expand post content');
                button.querySelector('span').textContent = expanded ? '−' : '+';
            }));
            updatePostOverflow();
            if (window.ResizeObserver) {
                let measuredWidth = postTable.getBoundingClientRect().width;
                new ResizeObserver(() => {
                    const width = postTable.getBoundingClientRect().width;
                    if (Math.abs(width - measuredWidth) < 0.5) return;
                    measuredWidth = width;
                    updatePostOverflow();
                }).observe(postTable);
            } else window.addEventListener('resize', updatePostOverflow);
            document.fonts?.ready.then(updatePostOverflow);
        }
        document.querySelectorAll('.request-removal-form').forEach((form) => form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (form.dataset.submitting === 'true') return;
            const summary = form.dataset.requestSummary || 'This blood request will be removed.';
            const submitRemoval = (value) => {
                const reason = String(value || '').trim();
                if (!reason || reason.length > 255) return;
                form.elements.reason.value = reason;
                form.dataset.submitting = 'true';
                form.querySelector('button[type="submit"]').disabled = true;
                HTMLFormElement.prototype.submit.call(form);
            };
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Remove blood request?',
                    text: summary,
                    input: 'text',
                    inputLabel: 'Removal reason',
                    inputPlaceholder: 'Enter a reason for removal',
                    inputAttributes: { maxlength: '255', autocomplete: 'off' },
                    inputValidator: (value) => {
                        const reason = String(value || '').trim();
                        if (!reason) return 'A removal reason is required.';
                        if (reason.length > 255) return 'Use 255 characters or fewer.';
                    },
                    showCancelButton: true,
                    confirmButtonText: 'Remove request',
                    confirmButtonColor: '#c52234'
                }).then((result) => {
                    if (result.isConfirmed) submitRemoval(result.value);
                });
            } else if (window.confirm('Remove this blood request?\n\n' + summary)) {
                const reason = window.prompt('Removal reason (required, up to 255 characters):');
                if (reason !== null && reason.trim() && reason.trim().length <= 255) submitRemoval(reason);
                else if (reason !== null) window.alert('A removal reason of up to 255 characters is required.');
            }
        }));
        document.querySelectorAll('.offer-removal-form').forEach((form) => form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (form.dataset.submitting === 'true') return;
            const summary = form.dataset.offerSummary || 'This donation offer will be removed.';
            const submitRemoval = (value) => {
                const reason = String(value || '').trim();
                if (!reason || reason.length > 255) return;
                form.elements.reason.value = reason;
                form.dataset.submitting = 'true';
                form.querySelector('button[type="submit"]').disabled = true;
                HTMLFormElement.prototype.submit.call(form);
            };
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Remove donation offer?',
                    text: summary,
                    input: 'text',
                    inputLabel: 'Removal reason',
                    inputPlaceholder: 'Enter a reason for removal',
                    inputAttributes: { maxlength: '255', autocomplete: 'off' },
                    inputValidator: (value) => {
                        const reason = String(value || '').trim();
                        if (!reason) return 'A removal reason is required.';
                        if (reason.length > 255) return 'Use 255 characters or fewer.';
                    },
                    showCancelButton: true,
                    confirmButtonText: 'Remove offer',
                    confirmButtonColor: '#c52234'
                }).then((result) => {
                    if (result.isConfirmed) submitRemoval(result.value);
                });
            } else if (window.confirm('Remove this donation offer?\n\n' + summary)) {
                const reason = window.prompt('Removal reason (required, up to 255 characters):');
                if (reason !== null && reason.trim() && reason.trim().length <= 255) submitRemoval(reason);
                else if (reason !== null) window.alert('A removal reason of up to 255 characters is required.');
            }
        }));
        document.querySelectorAll('.admin-post-moderation-form').forEach((form) => form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (form.dataset.submitting === 'true') return;
            const postTitle = form.dataset.postTitle || 'Selected community post';
            const submitRemoval = (value) => {
                const reason = String(value || '').trim();
                if (!reason || reason.length > 255) return;
                form.elements.reason.value = reason;
                form.dataset.submitting = 'true';
                form.querySelector('button[type="submit"]').disabled = true;
                HTMLFormElement.prototype.submit.call(form);
            };
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Remove community post?',
                    text: 'Post: ' + postTitle,
                    input: 'text',
                    inputLabel: 'Moderation reason',
                    inputPlaceholder: 'Enter a reason for removal',
                    inputAttributes: { maxlength: '255', autocomplete: 'off' },
                    inputValidator: (value) => {
                        const reason = String(value || '').trim();
                        if (!reason) return 'A moderation reason is required.';
                        if (reason.length > 255) return 'Use 255 characters or fewer.';
                    },
                    showCancelButton: true,
                    confirmButtonText: 'Remove post',
                    confirmButtonColor: '#c52234'
                }).then((result) => {
                    if (result.isConfirmed) submitRemoval(result.value);
                });
            } else if (window.confirm('Remove this community post?\n\n' + postTitle)) {
                const reason = window.prompt('Moderation reason (required, up to 255 characters):');
                if (reason !== null && reason.trim() && reason.trim().length <= 255) submitRemoval(reason);
                else if (reason !== null) window.alert('A moderation reason of up to 255 characters is required.');
            }
        }));
        document.querySelectorAll('.report-review-form').forEach((form) => form.addEventListener('submit', (event) => {
            if (event.submitter && event.submitter.value === 'delete' &&
                !window.confirm('Remove this post and its related comments? This cannot be undone.')) event.preventDefault();
        }));
        document.querySelectorAll('form[data-admin-confirm]').forEach((form) => form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === 'true') return;
            event.preventDefault();
            const message = form.dataset.adminConfirm || 'Continue with this action?';
            const proceed = () => { form.dataset.confirmed = 'true'; form.requestSubmit(); };
            if (window.Swal) {
                Swal.fire({icon: 'warning', text: message, showCancelButton: true, confirmButtonColor: '#c52234', confirmButtonText: 'Continue'}).then((result) => { if (result.isConfirmed) proceed(); });
            } else if (window.confirm(message)) proceed();
        }));
        <?php if (is_array($flash) && isset($flash['message'], $flash['type'])): ?>
        const showAdminFlash = () => {
            if (window.Swal) {
                Swal.fire({icon: <?= json_encode($flash['type'] === 'success' ? 'success' : 'error') ?>, text: <?= json_encode($flash['message'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>});
            } else {
                window.alert(<?= json_encode($flash['message'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
            }
        };
        if (document.body.classList.contains('blife-page-splash-pending')) {
            document.addEventListener('blife-page-ready', showAdminFlash, { once: true });
        } else {
            showAdminFlash();
        }
        <?php endif; ?>
        const dialogSnapshot = (dialog) => Array.from(dialog.querySelectorAll('.clinic-edit-form input:not([type="hidden"]), .clinic-edit-form select, .clinic-edit-form textarea')).map((field) => field.value).join('\u001f');
        const openAdminDialog = (dialog, opener = null) => {
            if (!dialog || dialog.open) return;
            dialog.dataset.closing = 'false';
            dialog.classList.remove('clinic-dialog-closing');
            dialog._returnFocus = opener || document.activeElement;
            dialog._baseline = dialogSnapshot(dialog);
            dialog.showModal();
            requestAnimationFrame(() => dialog.querySelector('input:not([type="hidden"]), select, textarea')?.focus());
        };
        const closeAdminDialog = (dialog) => {
            if (!dialog?.open) return;
            if (dialog.dataset.submitting === 'true' || dialog.dataset.closing === 'true') return;
            if (dialog.classList.contains('clinic-edit-dialog') && dialogSnapshot(dialog) !== dialog._baseline && !window.confirm('Discard your unsaved institution changes?')) return;
            if (dialog.classList.contains('clinic-edit-dialog')) {
                dialog.dataset.closing = 'true';
                dialog.classList.add('clinic-dialog-closing');
                window.setTimeout(() => { dialog.close(); dialog.classList.remove('clinic-dialog-closing'); dialog.dataset.closing = 'false'; }, 160);
            } else dialog.close();
        };
        document.querySelectorAll('[data-admin-dialog-open]').forEach((button) => button.addEventListener('click', () => {
            const dialog = document.getElementById(button.dataset.adminDialogOpen);
            openAdminDialog(dialog, button);
        }));
        document.querySelectorAll('[data-admin-dialog-close]').forEach((button) => button.addEventListener('click', () => closeAdminDialog(button.closest('dialog'))));
        document.querySelectorAll('.admin-dialog').forEach((dialog) => dialog.addEventListener('click', (event) => {
            if (event.target === dialog) closeAdminDialog(dialog);
        }));
        document.querySelectorAll('.admin-dialog').forEach((dialog) => {
            dialog.addEventListener('cancel', (event) => {
                event.preventDefault();
                closeAdminDialog(dialog);
            });
            dialog.addEventListener('close', () => dialog._returnFocus?.focus());
        });
        document.querySelectorAll('.clinic-create-dialog form, .clinic-edit-dialog form').forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (form.dataset.submitting === 'true') {
                    event.preventDefault();
                    return;
                }
                form.dataset.submitting = 'true';
                const dialog = form.closest('dialog');
                if (dialog) dialog.dataset.submitting = 'true';
                const submit = form.querySelector('button[type="submit"]');
                if (submit) {
                    submit.disabled = true;
                    submit.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Saving…';
                }
            });
        });
        document.querySelectorAll('.clinic-edit-dialog').forEach((dialog) => {
            dialog.addEventListener('keydown', (event) => {
                if (event.key !== 'Tab') return;
                const focusable = Array.from(dialog.querySelectorAll('button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [href], [tabindex]:not([tabindex="-1"])')).filter((item) => item.offsetParent !== null);
                if (!focusable.length) return;
                const first = focusable[0], last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            });
            if (dialog.dataset.reopen === 'true') {
                const reopen = () => openAdminDialog(dialog, document.querySelector(`[data-admin-dialog-open="${dialog.id}"]`));
                if (document.body.classList.contains('blife-page-splash-pending')) {
                    document.addEventListener('blife-page-ready', reopen, { once: true });
                } else {
                    reopen();
                }
            }
        });
    </script>
</body>

</html>
