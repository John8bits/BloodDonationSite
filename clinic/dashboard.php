<?php
session_start();
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/system_settings.php';
require_once __DIR__ . '/../includes/message_conversations.php';
require_once __DIR__ . '/../includes/location_picker.php';
require_once __DIR__ . '/../includes/blood_donation_map.php';
require_login('../login.php');
if (is_admin()) {
    header('Location: ../admin/dashboard.php');
    exit;
}
if (!is_clinic()) {
    header('Location: ../dashboard/dashboard.php');
    exit;
}
if (!isset($_SESSION['csrf_token']))
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

function clinic_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
function clinic_sidebar_navigation(array $groups, string $activePage): void
{
    $icons = ['overview' => 'fa-gauge-high', 'requests' => 'fa-droplet', 'donation-offers' => 'fa-hand-holding-droplet', 'blood-map' => 'fa-map-location-dot', 'events' => 'fa-calendar-days', 'responses' => 'fa-handshake', 'donation-records' => 'fa-clipboard-check', 'messages' => 'fa-comments', 'notifications' => 'fa-bell', 'profile' => 'fa-hospital', 'settings' => 'fa-gear'];
    ?>
    <nav aria-label="Clinic navigation">
        <?php foreach ($groups as $groupLabel => $links): ?>
            <div class="clinic-nav-group">
                <p class="clinic-sidebar-section-label"><?= clinic_h($groupLabel) ?></p>
                <?php foreach ($links as $key => $label): ?>
                    <a href="dashboard.php?page=<?= clinic_h($key) ?>" class="<?= $activePage === $key ? 'active' : '' ?>"
                        <?= $activePage === $key ? 'aria-current="page"' : '' ?>><i
                            class="fa-solid <?= clinic_h($icons[$key] ?? 'fa-circle') ?>"
                            aria-hidden="true"></i><span><?= clinic_h($label) ?></span></a>
                <?php endforeach; ?>
                <?php if ($groupLabel === 'Account'): ?><a href="dashboard.php?page=settings"
                        class="<?= $activePage === 'settings' ? 'active' : '' ?>" <?= $activePage === 'settings' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-gear" aria-hidden="true"></i><span>Settings</span></a><a
                        href="../logout.php"><i class="fa-solid fa-right-from-bracket"
                            aria-hidden="true"></i><span>Sign Out</span></a><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </nav>
    <?php
}
$pdo = (new Database())->getConnection();
$userId = (int) current_user_id();
$accountStmt = $pdo->prepare("SELECT u.account_status,u.must_change_password,u.email AS account_email,cp.* FROM uinfo u JOIN clinic_profiles cp ON cp.user_id=u.id WHERE u.id=:id AND u.role='clinic' LIMIT 1");
$accountStmt->execute([':id' => $userId]);
$clinic = $accountStmt->fetch();
if (!$clinic || $clinic['account_status'] !== 'active') {
    session_destroy();
    header('Location: ../login.php?suspended=1');
    exit;
}
$philippineProvinces = require __DIR__ . '/../config/philippine_provinces.php';
$columnStmt = $pdo->prepare("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('blood_requests','community_posts','donation_offer_messages','uinfo')");
$columnStmt->execute();
$featureColumns = [];
foreach ($columnStmt->fetchAll(PDO::FETCH_NUM) as [$tableName, $columnName])
    $featureColumns[$tableName][$columnName] = true;
$representationAvailable = !empty($featureColumns['blood_requests']['representation_authorized_at']) && !empty($featureColumns['community_posts']['representation_authorized_at']);
$offerFieldsAvailable = !empty($featureColumns['community_posts']['donation_blood_type']) && !empty($featureColumns['community_posts']['donation_location']) && !empty($featureColumns['community_posts']['donation_available_date']);
$postLocationAvailable = !empty($featureColumns['blood_requests']['city']) && !empty($featureColumns['blood_requests']['latitude']) && !empty($featureColumns['community_posts']['donation_latitude']) && !empty($featureColumns['community_posts']['donation_province']);
$offerStatusAvailable = !empty($featureColumns['community_posts']['donation_status']);
$donorVerificationAvailable = !empty($featureColumns['uinfo']['donor_verified']);
$offerLocationFieldsAvailable = !empty($featureColumns['community_posts']['donation_province']) && !empty($featureColumns['community_posts']['donation_city']) && !empty($featureColumns['community_posts']['donation_barangay']);
$offerTimeAvailable = !empty($featureColumns['community_posts']['donation_available_time']);
$offerCompletionAvailable = !empty($featureColumns['community_posts']['donation_completed_at']);
$eventFields = ['event_title', 'event_time', 'organizer', 'venue', 'event_city', 'public_contact', 'event_status'];
$eventFieldsAvailable = !empty($featureColumns['community_posts']['event_date']);
foreach ($eventFields as $eventColumn) $eventFieldsAvailable = $eventFieldsAvailable && !empty($featureColumns['community_posts'][$eventColumn]);
$offerMessagesAvailable = !empty($featureColumns['donation_offer_messages']['id']) && !empty($featureColumns['donation_offer_messages']['post_id']) && !empty($featureColumns['donation_offer_messages']['seeker_id']) && !empty($featureColumns['donation_offer_messages']['sender_id']) && !empty($featureColumns['donation_offer_messages']['message']) && !empty($featureColumns['donation_offer_messages']['urgency']);
$offerMessageReadStateAvailable = !empty($featureColumns['donation_offer_messages']['read_at']);
$page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : 'overview';
$allowedPages = ['overview', 'requests', 'donation-offers', 'blood-map', 'events', 'responses', 'donation-records', 'messages', 'notifications', 'profile', 'settings'];
if (!in_array($page, $allowedPages, true))
    $page = 'overview';
$requestUrgencyFilter = isset($_GET['urgency']) && is_string($_GET['urgency']) && in_array($_GET['urgency'], ['routine', 'urgent', 'emergency'], true) ? $_GET['urgency'] : '';
$offerBloodTypeFilter = isset($_GET['offer_btype']) && is_string($_GET['offer_btype']) && in_array($_GET['offer_btype'], ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true) ? $_GET['offer_btype'] : '';
$offerProvinceFilter = isset($_GET['offer_city']) && is_string($_GET['offer_city']) && in_array($_GET['offer_city'], $philippineProvinces, true) ? $_GET['offer_city'] : '';
$mustChange = (int) $clinic['must_change_password'] === 1;
if ($mustChange && $page !== 'settings')
    $page = 'settings';
$flash = $_SESSION['clinic_flash'] ?? null;
unset($_SESSION['clinic_flash']);
$csrfToken = $_SESSION['csrf_token'];
$requestStmt = $pdo->prepare("SELECT br.*,(SELECT COUNT(*) FROM request_responses rr WHERE rr.request_id=br.id) AS response_count,(SELECT COUNT(*) FROM request_responses rr WHERE rr.request_id=br.id AND rr.status='pending') AS pending_count FROM blood_requests br WHERE br.requester_id=:id ORDER BY FIELD(br.urgency,'emergency','urgent','routine'),br.needed_by ASC,br.created_at DESC");
$requestStmt->execute([':id' => $userId]);
$requests = $requestStmt->fetchAll();
$publicRequests = [];
$requestExpirationSql = blife_request_expiration_sql($pdo, 'br');
$publicRequestConditions = ['br.requester_id<>:clinic_id', "br.status='open'", 'br.needed_by>=CURDATE()', $requestExpirationSql, "COALESCE(br.details,'') NOT LIKE '%map-api-test-%'"];
$publicRequestParams = [':clinic_id' => $userId];
$mapRequestId = $page === 'requests' ? (filter_var($_GET['map_request'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0) : 0;
if ($mapRequestId) {
    $publicRequestConditions[] = "br.id=:map_request_id AND u.account_status='active' AND u.role IN ('user','clinic')";
    $publicRequestParams[':map_request_id'] = $mapRequestId;
}
if ($requestUrgencyFilter !== '') {
    $publicRequestConditions[] = 'br.urgency=:urgency_filter';
    $publicRequestParams[':urgency_filter'] = $requestUrgencyFilter;
}
$publicRequestStmt = $pdo->prepare("SELECT br.*,u.fname AS requester_name,u.lname AS requester_last_name,requester_facility.facility_name AS requester_facility_name,requester_facility.is_verified AS requester_facility_verified,(SELECT COUNT(*) FROM request_responses rr WHERE rr.request_id=br.id) AS response_count FROM blood_requests br JOIN uinfo u ON u.id=br.requester_id LEFT JOIN clinic_profiles requester_facility ON requester_facility.user_id=br.requester_id WHERE " . implode(' AND ', $publicRequestConditions) . " ORDER BY FIELD(br.urgency,'emergency','urgent','routine'),br.needed_by ASC,br.created_at DESC");
$publicRequestStmt->execute($publicRequestParams);
$publicRequests = $publicRequestStmt->fetchAll();
$offers = [];
$publicOffers = [];
$completedOffers = [];
if ($offerFieldsAvailable) {
    $offerSelect = 'id,content,donation_blood_type,donation_location,donation_available_date,created_at';
    if ($offerTimeAvailable)
        $offerSelect .= ',donation_available_time';
    if ($postLocationAvailable)
        $offerSelect .= ',donation_province,donation_city,donation_barangay,donation_latitude,donation_longitude';
    if ($offerStatusAvailable)
        $offerSelect .= ',donation_status';
    if ($offerCompletionAvailable)
        $offerSelect .= ',donation_completed_at';
    $offerSelect .= $offerMessagesAvailable ? ',(SELECT COUNT(*) FROM donation_offer_messages om WHERE om.post_id=community_posts.id) AS message_count' : ',0 AS message_count';
    $offerStmt = $pdo->prepare("SELECT {$offerSelect} FROM community_posts WHERE user_id=:id AND post_type='donation' ORDER BY created_at DESC");
    $offerStmt->execute([':id' => $userId]);
    $offers = $offerStmt->fetchAll();
    // The browse list follows the member panel's public offer filters. Facility-owned
    // offers remain in the separate management list above.
    $publicOfferSelect = 'cp.id,cp.user_id,cp.content,cp.donation_blood_type,cp.donation_location,cp.donation_available_date,cp.created_at,u.fname,u.lname,u.role,author_facility.facility_name AS author_facility_name,author_facility.is_verified AS author_facility_verified';
    if ($donorVerificationAvailable)
        $publicOfferSelect .= ',u.donor_verified';
    if ($offerTimeAvailable)
        $publicOfferSelect .= ',cp.donation_available_time';
    if ($offerLocationFieldsAvailable)
        $publicOfferSelect .= ',cp.donation_province,cp.donation_city,cp.donation_barangay';
    if ($offerStatusAvailable)
        $publicOfferSelect .= ',cp.donation_status';
    $publicOfferConditions = ["cp.post_type='donation'", 'cp.user_id<>:clinic_id', 'cp.content NOT LIKE \'%map-api-test-%\'', '(cp.donation_available_date IS NULL OR cp.donation_available_date>=CURDATE())', blife_offer_expiration_sql($pdo, 'cp')];
    $publicOfferParams = [':clinic_id' => $userId];
    $mapPostId = $page === 'donation-offers' ? (filter_var($_GET['map_post'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0) : 0;
    if ($mapPostId) {
        $publicOfferConditions[] = "cp.id=:map_post_id AND cp.status='published' AND u.account_status='active' AND u.role IN ('user','clinic')";
        $publicOfferParams[':map_post_id'] = $mapPostId;
    }
    if ($offerBloodTypeFilter !== '') {
        $publicOfferConditions[] = 'cp.donation_blood_type=:offer_blood_type';
        $publicOfferParams[':offer_blood_type'] = $offerBloodTypeFilter;
    }
    if ($offerProvinceFilter !== '') {
        $publicOfferConditions[] = 'cp.donation_location LIKE :offer_province_like';
        $publicOfferParams[':offer_province_like'] = '%' . $offerProvinceFilter . '%';
    }
    if ($offerStatusAvailable)
        $publicOfferConditions[] = "cp.donation_status='available'";
    $publicOfferStmt = $pdo->prepare("SELECT {$publicOfferSelect} FROM community_posts cp JOIN uinfo u ON u.id=cp.user_id LEFT JOIN clinic_profiles author_facility ON author_facility.user_id=cp.user_id WHERE " . implode(' AND ', $publicOfferConditions) . ' ORDER BY cp.created_at DESC LIMIT 40');
    $publicOfferStmt->execute($publicOfferParams);
    $publicOffers = $publicOfferStmt->fetchAll();
    if ($offerStatusAvailable)
        $completedOffers = array_values(array_filter($offers, static fn(array $offer): bool => ($offer['donation_status'] ?? '') === 'completed'));
}
$events = [];
if ($eventFieldsAvailable) {
    $eventStmt = $pdo->prepare("SELECT id,event_title,content,event_date,event_time,organizer,venue,event_city,public_contact,event_status,created_at FROM community_posts WHERE user_id=:owner AND post_type='event' ORDER BY event_date ASC,created_at DESC");
    $eventStmt->execute([':owner' => $userId]);
    $events = $eventStmt->fetchAll();
}
$statsStmt = $pdo->prepare("SELECT COUNT(*) total,SUM(status='open' AND needed_by>=CURDATE()) active,SUM(status='fulfilled') fulfilled,(SELECT COUNT(*) FROM request_responses rr JOIN blood_requests br2 ON br2.id=rr.request_id WHERE br2.requester_id=:pending_owner AND rr.status='pending') pending FROM blood_requests br WHERE requester_id=:owner");
$statsStmt->execute([':pending_owner' => $userId, ':owner' => $userId]);
$stats = $statsStmt->fetch() ?: [];
$responseStmt = $pdo->prepare("SELECT rr.id response_id,rr.request_id,rr.message,rr.status approval_status,rr.created_at,br.blood_type,br.units,br.hospital,br.location,br.urgency,br.status request_status,br.needed_by,u.fname,u.lname FROM request_responses rr JOIN blood_requests br ON br.id=rr.request_id JOIN uinfo u ON u.id=rr.user_id WHERE br.requester_id=:id ORDER BY FIELD(br.urgency,'emergency','urgent','routine'),rr.created_at DESC");
$responseStmt->execute([':id' => $userId]);
$responses = $responseStmt->fetchAll();
$messageStmt = $pdo->prepare("SELECT rr.id response_id,br.id request_id,br.blood_type,br.hospital,br.urgency,br.status AS request_status,br.needed_by,br.created_at AS post_created_at,peer.fname,peer.lname,lm.message latest_message,lm.created_at latest_at,(SELECT COUNT(*) FROM request_response_messages unread WHERE unread.response_id=rr.id AND unread.sender_id<>:viewer AND unread.read_at IS NULL) unread_count FROM request_responses rr JOIN blood_requests br ON br.id=rr.request_id JOIN uinfo peer ON peer.id=rr.user_id LEFT JOIN request_response_messages lm ON lm.id=(SELECT MAX(m.id) FROM request_response_messages m WHERE m.response_id=rr.id) WHERE br.requester_id=:owner AND rr.status='accepted' ORDER BY lm.created_at DESC");
$messageStmt->execute([':viewer' => $userId, ':owner' => $userId]);
$conversations = $messageStmt->fetchAll();
$deletedConversations = blife_deleted_conversations($pdo, $userId);
$conversationStateAvailable = blife_conversation_state_available($pdo);
$activeMessageView = ($_GET['view'] ?? '') === 'archived' ? 'archived' : 'active';
foreach ($conversations as &$conversation) {
    $conversation['thread_key'] = 'request-' . (int) $conversation['response_id'];
    $conversation['archive_label'] = blife_conversation_archive_label($pdo, 'request_response', $conversation);
}
unset($conversation);
$conversations = array_values(array_filter($conversations, static fn(array $row): bool => !isset($deletedConversations[$row['thread_key']])));
$offerConversations = [];
if ($offerMessagesAvailable) {
    $offerUnreadSql = $offerMessageReadStateAvailable ? '(SELECT COUNT(*) FROM donation_offer_messages unread WHERE unread.post_id=threads.post_id AND unread.seeker_id=threads.seeker_id AND unread.sender_id<>:viewer_unread AND unread.read_at IS NULL) unread_count' : '0 AS unread_count';
    $offerStatusSelect = $offerStatusAvailable ? 'cp.donation_status' : "'available' AS donation_status";
    $offerInboxSql = "SELECT threads.post_id,threads.seeker_id,cp.donation_available_date,cp.created_at AS post_created_at,{$offerStatusSelect},peer.fname,peer.lname,latest.message latest_message,latest.created_at latest_at,{$offerUnreadSql} FROM (SELECT post_id,seeker_id,MAX(id) latest_id FROM donation_offer_messages GROUP BY post_id,seeker_id) threads JOIN donation_offer_messages latest ON latest.id=threads.latest_id JOIN community_posts cp ON cp.id=threads.post_id JOIN uinfo peer ON peer.id=CASE WHEN threads.seeker_id=:viewer_peer THEN cp.user_id ELSE threads.seeker_id END WHERE (cp.user_id=:owner OR threads.seeker_id=:seeker_owner) AND cp.post_type='donation' ORDER BY latest.created_at DESC";
    $offerInboxStmt = $pdo->prepare($offerInboxSql);
    $offerInboxValues = [':owner' => $userId, ':seeker_owner' => $userId, ':viewer_peer' => $userId];
    if ($offerMessageReadStateAvailable)
        $offerInboxValues[':viewer_unread'] = $userId;
    $offerInboxStmt->execute($offerInboxValues);
    $offerConversations = $offerInboxStmt->fetchAll();
    foreach ($offerConversations as &$conversation) {
        $conversation['thread_key'] = 'offer-' . (int) $conversation['post_id'] . '-' . (int) $conversation['seeker_id'];
        $conversation['archive_label'] = blife_conversation_archive_label($pdo, 'donation_offer', $conversation);
    }
    unset($conversation);
    $offerConversations = array_values(array_filter($offerConversations, static fn(array $row): bool => !isset($deletedConversations[$row['thread_key']])));
}
$visibleRequestConversations = blife_conversations_for_view($conversations, $activeMessageView);
$visibleOfferConversations = blife_conversations_for_view($offerConversations, $activeMessageView);
$visibleConversationCount = count($visibleRequestConversations) + count($visibleOfferConversations);
$archivedConversationCount = count(blife_conversations_for_view($conversations, 'archived')) + count(blife_conversations_for_view($offerConversations, 'archived'));
$selectedThread = filter_var($_GET['thread'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$selectedOfferPost = 0;
$selectedOfferSeeker = 0;
if (isset($_GET['thread']) && is_string($_GET['thread']) && preg_match('/^offer-(\d+)-(\d+)$/', $_GET['thread'], $threadParts)) {
    $selectedOfferPost = (int) $threadParts[1];
    $selectedOfferSeeker = (int) $threadParts[2];
}
$selectedConversation = null;
$selectedOfferConversation = null;
$offerMessages = [];
$messages = [];
foreach ($visibleRequestConversations as $conversation)
    if ((int) $conversation['response_id'] === $selectedThread) {
        $selectedConversation = $conversation;
        break;
    }
if ($selectedConversation) {
    $history = $pdo->prepare('SELECT m.*,u.fname,u.lname FROM request_response_messages m JOIN uinfo u ON u.id=m.sender_id WHERE m.response_id=:id ORDER BY m.created_at,m.id');
    $history->execute([':id' => $selectedThread]);
    $messages = $history->fetchAll();
    $pdo->prepare('UPDATE request_response_messages SET read_at=NOW() WHERE response_id=:id AND sender_id<>:viewer AND read_at IS NULL')->execute([':id' => $selectedThread, ':viewer' => $userId]);
}
if ($selectedOfferPost && $selectedOfferSeeker && $offerMessagesAvailable) {
    $offerStatusSelect = $offerStatusAvailable ? 'cp.donation_status' : "'available' AS donation_status";
    $selectedOfferStmt = $pdo->prepare("SELECT cp.id post_id,cp.user_id offer_owner_id,cp.content,cp.donation_blood_type,cp.donation_location,cp.donation_available_date,cp.created_at AS post_created_at,{$offerStatusSelect} FROM community_posts cp WHERE cp.id=:post_id AND cp.post_type='donation' AND EXISTS (SELECT 1 FROM donation_offer_messages existing WHERE existing.post_id=cp.id AND existing.seeker_id=:thread_peer_id)");
    $selectedOfferStmt->execute([':thread_peer_id' => $selectedOfferSeeker, ':post_id' => $selectedOfferPost]);
    $selectedOfferConversation = $selectedOfferStmt->fetch() ?: null;
    if ($selectedOfferConversation && (int) $selectedOfferConversation['offer_owner_id'] !== $userId && $selectedOfferSeeker !== $userId) $selectedOfferConversation = null;
    if ($selectedOfferConversation && (isset($deletedConversations['offer-' . $selectedOfferPost . '-' . $selectedOfferSeeker]) || (blife_conversation_archive_label($pdo, 'donation_offer', $selectedOfferConversation) === null ? 'active' : 'archived') !== $activeMessageView)) $selectedOfferConversation = null;
    if ($selectedOfferConversation) $selectedOfferConversation['archive_label'] = blife_conversation_archive_label($pdo, 'donation_offer', $selectedOfferConversation);
    if ($selectedOfferConversation) {
        $peerId = (int) $selectedOfferConversation['offer_owner_id'] === $userId ? $selectedOfferSeeker : (int) $selectedOfferConversation['offer_owner_id'];
        $peerStmt = $pdo->prepare('SELECT fname,lname FROM uinfo WHERE id=:peer_id LIMIT 1');
        $peerStmt->execute([':peer_id' => $peerId]);
        $peer = $peerStmt->fetch() ?: [];
        $selectedOfferConversation['fname'] = $peer['fname'] ?? '';
        $selectedOfferConversation['lname'] = $peer['lname'] ?? '';
    }
    if ($selectedOfferConversation) {
        $offerHistoryStmt = $pdo->prepare('SELECT m.*,sender.fname,sender.lname FROM donation_offer_messages m JOIN uinfo sender ON sender.id=m.sender_id WHERE m.post_id=:post_id AND m.seeker_id=:seeker_id ORDER BY m.created_at,m.id');
        $offerHistoryStmt->execute([':post_id' => $selectedOfferPost, ':seeker_id' => $selectedOfferSeeker]);
        $offerMessages = $offerHistoryStmt->fetchAll();
        if ($offerMessageReadStateAvailable)
            $pdo->prepare('UPDATE donation_offer_messages SET read_at=NOW() WHERE post_id=:post_id AND seeker_id=:seeker_id AND sender_id<>:viewer AND read_at IS NULL')->execute([':post_id' => $selectedOfferPost, ':seeker_id' => $selectedOfferSeeker, ':viewer' => $userId]);
    }
}
$noticeStmt = $pdo->prepare('SELECT n.*,a.fname actor_first,a.lname actor_last FROM member_notifications n LEFT JOIN uinfo a ON a.id=n.actor_id WHERE n.user_id=:id ORDER BY n.created_at DESC LIMIT 100');
$noticeStmt->execute([':id' => $userId]);
$notifications = $noticeStmt->fetchAll();
$nav = ['overview' => 'Dashboard', 'requests' => 'Blood Requests', 'donation-offers' => 'Donation Offers', 'blood-map' => 'Blood Donation Map', 'events' => 'Donation Events', 'responses' => 'Request Responses', 'donation-records' => 'Donation Records', 'messages' => 'Messages', 'notifications' => 'Notifications', 'profile' => 'Facility Profile', 'settings' => 'Settings'];
$sidebarGroups = ['Overview' => ['overview' => 'Dashboard'], 'Blood Services' => ['requests' => 'Blood Requests', 'donation-offers' => 'Donation Offers', 'blood-map' => 'Blood Donation Map', 'events' => 'Donation Events', 'responses' => 'Request Responses', 'donation-records' => 'Donation Records'], 'Communication' => ['messages' => 'Messages', 'notifications' => 'Notifications'], 'Facility Management' => ['profile' => 'Facility Profile'], 'Account' => []];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= clinic_h($nav[$page]) ?> | BLife PH</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../assets/user-dashboard.css">
    <link rel="stylesheet" href="../assets/clinic-dashboard.css">
    <link rel="stylesheet" href="../assets/auth-loading.css">
    <link rel="stylesheet" href="../assets/location-picker.css">
    <link rel="stylesheet" href="../assets/blood-donation-map.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css">
    <link rel="stylesheet" href="../assets/page-splash.css?v=<?= (int) filemtime(__DIR__ . '/../assets/page-splash.css') ?>">
    <script src="../assets/page-splash.js?v=<?= (int) filemtime(__DIR__ . '/../assets/page-splash.js') ?>"></script>
</head>

<body class="blife-page-splash-pending">
    <?php $pageSplashAssetPrefix = '../'; require __DIR__ . '/../includes/page_splash.php'; ?>
    <div class="clinic-shell">
        <aside class="clinic-sidebar"><a class="clinic-brand" href="dashboard.php"><img
                    src="../images/BlifePH_no_bg.png" alt="BLife PH"><span>BLife PH</span></a>
            <div class="clinic-name">
                <?= clinic_h($clinic['facility_name']) ?><small><?= clinic_h(ucwords(str_replace('_', ' ', $clinic['facility_type']))) ?>
                    · <?php if ((int) $clinic['is_verified'] === 1): ?><b>Verified Institution</b><?php else: ?>Not
                        verified<?php endif; ?></small></div><?php clinic_sidebar_navigation($sidebarGroups, $page); ?>
        </aside>
        <main class="clinic-main<?= $page === 'settings' ? ' clinic-settings-page' : '' ?>">
            <header class="clinic-header <?= in_array($page, ['requests', 'donation-offers'], true) ? 'clinic-service-header' : '' ?>">
                <div>
                    <?php if (!in_array($page, ['requests', 'donation-offers'], true)): ?><p class="eyebrow">CLINIC / BLOOD BANK PORTAL</p><?php endif; ?>
                    <h1><?= clinic_h($nav[$page]) ?></h1>
                </div><?php if ($page === 'requests' && $representationAvailable): ?><button
                        class="button button-primary" type="button" data-modal-open="clinicRequestDialog"><i
                            class="fa-solid fa-plus" aria-hidden="true"></i> Create Blood
                        Request</button><?php elseif ($page === 'donation-offers' && $representationAvailable && $offerFieldsAvailable): ?><button
                        class="button button-primary" type="button" data-modal-open="clinicOfferDialog"><i
                            class="fa-solid fa-plus" aria-hidden="true"></i> Offer Donation</button><?php elseif ($page === 'events' && $eventFieldsAvailable): ?><button
                        class="button button-primary" type="button" data-modal-open="clinicEventDialog"><i
                            class="fa-solid fa-plus" aria-hidden="true"></i> Create Donation Event</button><?php endif; ?>
            </header>
            <?php if ($flash): ?>
                <div class="clinic-flash <?= clinic_h($flash['type']) ?>" role="status"><?= clinic_h($flash['message']) ?>
                </div><?php endif; ?>
            <?php if ($mustChange): ?>
                <p class="clinic-flash" role="status">Change your temporary password before using clinic functions.</p>
            <?php endif; ?>
            <?php if ($page === 'overview' && !$mustChange): ?>
                <section class="clinic-stats">
                    <article><span>Total requests</span><strong><?= (int) ($stats['total'] ?? 0) ?></strong></article>
                    <article><span>Active requests</span><strong><?= (int) ($stats['active'] ?? 0) ?></strong></article>
                    <article><span>Fulfilled</span><strong><?= (int) ($stats['fulfilled'] ?? 0) ?></strong></article>
                    <article><span>Pending responses</span><strong><?= (int) ($stats['pending'] ?? 0) ?></strong></article>
                </section>
                <section class="clinic-panel">
                    <div class="clinic-section-title">
                        <h2>Recent requests</h2><a href="dashboard.php?page=requests">Manage requests</a>
                    </div><?php foreach (array_slice($requests, 0, 5) as $request): ?>
                        <article class="clinic-request"><strong><?= clinic_h($request['blood_type']) ?> ·
                                <?= (int) $request['units'] ?> units at <?= clinic_h($request['hospital']) ?></strong><span
                                class="urgency-badge urgency-<?= clinic_h($request['urgency']) ?>"><?= clinic_h(ucfirst($request['urgency'])) ?></span><small><?= clinic_h(trim(($request['city'] ?? '') . ', ' . $request['location'], ', ')) ?>
                                · needed <?= clinic_h($request['needed_by']) ?> · <?= (int) $request['response_count'] ?>
                                response(s)</small></article><?php endforeach; ?><?php if (!$requests): ?>
                        <p>No blood requests yet.</p><?php endif; ?>
                </section>
            <?php elseif ($page === 'blood-map' && !$mustChange): ?>
                <?php blife_render_blood_donation_map('../api/map_data.php', 'dashboard.php?page=requests#request-', 'dashboard.php?page=donation-offers#post-', true); ?>
            <?php elseif ($page === 'requests' && !$mustChange): ?>
                <?php if (!$representationAvailable): ?>
                    <div class="notice notice-error" role="alert">Clinic representation records require the database migration
                        <code>database_sql/clinic_represented_posts_migration.sql</code>.</div><?php endif; ?>
                <section class="clinic-member-offers" aria-labelledby="publicRequestsHeading">
                    <div class="section-heading"><div><h2 id="publicRequestsHeading">Need Blood? Request Now</h2><p><a href="dashboard.php?page=donation-offers">Browse or publish donation offers</a>.</p></div></div>
                    <form class="filter-form request-urgency-filter" method="get" action="dashboard.php"><input type="hidden" name="page" value="requests"><label>Urgency<select name="urgency"><option value="">All urgency levels</option><option value="emergency" <?= $requestUrgencyFilter === 'emergency' ? 'selected' : '' ?>>Emergency</option><option value="urgent" <?= $requestUrgencyFilter === 'urgent' ? 'selected' : '' ?>>Urgent</option><option value="routine" <?= $requestUrgencyFilter === 'routine' ? 'selected' : '' ?>>Routine</option></select></label><button class="button button-secondary button-small" type="submit">Filter requests</button><?php if ($requestUrgencyFilter !== ''): ?><a class="clear-link" href="dashboard.php?page=requests">Clear</a><?php endif; ?></form>
                    <p class="urgency-disclaimer">Urgency is reported by the requester and does not replace professional medical assessment. For emergencies, contact emergency services or an authorized hospital.</p>
                    <?php if (!$publicRequests): ?>
                        <div class="empty-state panel clinic-empty"><strong>No open requests right now.</strong></div>
                    <?php else: ?>
                        <div class="clinic-feed" aria-label="Active blood requests visible in the member panel">
                            <?php foreach ($publicRequests as $publicRequest): ?>
                                <?php
                                $requesterName = trim(($publicRequest['requester_name'] ?? '') . ' ' . ($publicRequest['requester_last_name'] ?? '')) ?: 'Member';
                                $requesterLabel = $publicRequest['requester_facility_name'] ?: $requesterName;
                                ?>
                                <article class="request-card panel donation-offer-card clinic-member-card" id="request-<?= (int) $publicRequest['id'] ?>">
                                    <div class="request-heading"><span class="blood-mark"><?= clinic_h($publicRequest['blood_type']) ?></span><div class="post-author"><div class="post-author-heading"><strong><?= clinic_h($requesterLabel) ?></strong><?php if (!empty($publicRequest['requester_facility_name']) && (int) $publicRequest['requester_facility_verified'] === 1): ?><span class="verified-donor">Verified facility</span><?php endif; ?></div><span>Blood request</span></div><div class="request-heading-badges"><span class="urgency-badge urgency-<?= clinic_h($publicRequest['urgency']) ?>"><?= clinic_h(ucfirst($publicRequest['urgency'])) ?></span></div></div>
                                    <div class="donation-offer-details request-offer-details"><p><strong>Units:</strong> <?= (int) $publicRequest['units'] ?></p><p><strong>Facility:</strong> <?= clinic_h($publicRequest['hospital']) ?></p><p><strong>Location:</strong> <?= clinic_h(trim(($publicRequest['city'] ?? '') . ', ' . ($publicRequest['location'] ?? ''), ', ')) ?></p><p><strong>Needed by:</strong> <?= clinic_h(date('M j, Y', strtotime($publicRequest['needed_by']))) ?></p></div>
                                    <?php if (!empty($publicRequest['details'])): ?><p class="request-details"><?= nl2br(clinic_h($publicRequest['details'])) ?></p><?php endif; ?>
                                    <p class="request-date"><?= (int) $publicRequest['response_count'] ?> response<?= (int) $publicRequest['response_count'] === 1 ? '' : 's' ?> received · Published <?= clinic_h(date('M j, Y', strtotime($publicRequest['created_at']))) ?></p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
                <div class="clinic-owned-feed-heading"><h2>Your facility requests</h2></div>
                <?php if (!$requests): ?>
                    <div class="empty-state panel clinic-empty"><strong>No blood requests yet.</strong></div><?php else: ?>
                    <section class="clinic-feed" aria-label="Facility blood requests">
                        <?php foreach ($requests as $request): ?>
                            <article class="request-card panel donation-offer-card request-card-own clinic-member-card" id="request-<?= (int) $request['id'] ?>">
                                <details class="content-management-menu request-management-menu clinic-request-menu">
                                    <summary aria-label="Manage this blood request">&hellip;</summary>
                                    <div class="content-management-panel">
                                        <?php if ($request['status'] === 'open'): ?><button class="content-menu-action"
                                                type="button" data-modal-open="clinicEditRequest<?= (int) $request['id'] ?>">Edit
                                                request</button>
                                            <form class="inline-actions" method="post" action="action.php"><input type="hidden"
                                                    name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden"
                                                    name="action" value="clinic_request_status"><input type="hidden" name="request_id"
                                                    value="<?= (int) $request['id'] ?>"><label>Request status<select name="status">
                                                        <option value="" disabled selected>Open</option>
                                                        <option value="fulfilled">Fulfilled</option>
                                                        <option value="cancelled">Cancelled</option>
                                                    </select></label><button class="text-button" type="submit">Update status</button>
                                            </form><?php endif; ?>
                                        <form class="confirm-delete-form" method="post" action="action.php"><input type="hidden"
                                                name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden"
                                                name="action" value="clinic_request_delete"><input type="hidden" name="request_id"
                                                value="<?= (int) $request['id'] ?>"><button class="delete-post-button"
                                                type="submit">Delete</button></form>
                                    </div>
                                </details>
                                <div class="request-heading"><span class="blood-mark"><?= clinic_h($request['blood_type']) ?></span>
                                    <div class="post-author">
                                        <div class="post-author-heading">
                                            <strong><?= clinic_h($clinic['facility_name']) ?></strong><?php if ((int) $clinic['is_verified'] === 1): ?><span
                                                    class="verified-donor">Verified facility</span><?php endif; ?><span
                                                class="post-author-you">You</span></div><span>Blood Request</span>
                                    </div>
                                    <div class="request-heading-badges"><span
                                            class="urgency-badge urgency-<?= clinic_h($request['urgency']) ?>"><?= clinic_h(ucfirst($request['urgency'])) ?></span><span
                                            class="status-badge status-<?= clinic_h($request['status']) ?>"><?= clinic_h(ucfirst($request['status'])) ?></span>
                                    </div>
                                </div>
                                <div class="donation-offer-details request-offer-details">
                                    <p><strong>Units:</strong> <?= (int) $request['units'] ?></p>
                                    <p><strong>Facility:</strong> <?= clinic_h($request['hospital']) ?></p>
                                    <p><strong>Location:</strong> <?= clinic_h(trim(($request['city'] ?? '') . ', ' . $request['location'], ', ')) ?></p>
                                    <p><strong>Needed by:</strong> <?= clinic_h(date('M j, Y', strtotime($request['needed_by']))) ?>
                                    </p>
                                </div>
                                <?php if ($request['details'] !== ''): ?>
                                    <p class="request-details"><?= nl2br(clinic_h($request['details'])) ?></p><?php endif; ?>
                                <p class="request-date"><?= (int) $request['response_count'] ?>
                                    response<?= (int) $request['response_count'] === 1 ? '' : 's' ?> received · Published
                                    <?= clinic_h(date('M j, Y', strtotime($request['created_at']))) ?></p>
                            </article>
                            <?php if ($request['status'] === 'open'): ?>
                                <dialog class="dashboard-modal clinic-service-form-modal" id="clinicEditRequest<?= (int) $request['id'] ?>"
                                    aria-labelledby="clinicEditRequestTitle<?= (int) $request['id'] ?>">
                                    <div class="modal-heading">
                                        <div>
                                            <p class="eyebrow">NEED BLOOD?</p>
                                            <h2 id="clinicEditRequestTitle<?= (int) $request['id'] ?>">Edit your request</h2>
                                        </div><button class="modal-close" type="button" data-modal-close
                                            aria-label="Close edit request form">&times;</button>
                                    </div>
                                    <form class="stacked-form modal-form" method="post" action="action.php"><input type="hidden"
                                            name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action"
                                            value="clinic_request_edit"><input type="hidden" name="request_id"
                                            value="<?= (int) $request['id'] ?>"><?php clinic_request_fields($request, false, $philippineProvinces); ?><button
                                            class="button button-primary" type="submit">Save Changes</button></form>
                                </dialog><?php endif; ?>
                        <?php endforeach; ?>
                    </section><?php endif; ?>
                <dialog class="dashboard-modal clinic-service-form-modal" id="clinicRequestDialog" aria-labelledby="clinicRequestTitle">
                    <div class="modal-heading">
                        <div>
                            <p class="eyebrow">NEED BLOOD?</p>
                            <h2 id="clinicRequestTitle">Post a blood request</h2>
                        </div><button class="modal-close" type="button" data-modal-close
                            aria-label="Close request form">&times;</button>
                    </div>
                    <form class="stacked-form modal-form" method="post" action="action.php"><input type="hidden"
                            name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action"
                            value="clinic_request_create">
                        <p class="form-help">Requests are for coordination only. Care and transfusions remain with authorized facilities.</p>
                        <?php clinic_request_fields([], true, $philippineProvinces); ?><button class="button button-primary"
                            type="submit">Publish request</button>
                    </form>
                </dialog>
            <?php elseif ($page === 'donation-offers' && !$mustChange): ?>
                <?php if (!$representationAvailable || !$offerFieldsAvailable): ?>
                    <div class="notice notice-error" role="alert">Clinic donation offers require
                        <code>database_sql/donation_offers_migration.sql</code> and
                        <code>database_sql/clinic_represented_posts_migration.sql</code>.</div><?php endif; ?>
                <?php if ($offerFieldsAvailable): ?>
                <section class="clinic-member-offers" aria-labelledby="publicOffersHeading">
                    <form class="filter-form donation-offer-filter" method="get" action="dashboard.php"><input type="hidden" name="page" value="donation-offers"><label>Blood type<select name="offer_btype"><option value="">All blood types</option><?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $type): ?><option value="<?= clinic_h($type) ?>" <?= $offerBloodTypeFilter === $type ? 'selected' : '' ?>><?= clinic_h($type) ?></option><?php endforeach; ?></select></label><label>Province<select name="offer_city"><option value="">All provinces</option><?php foreach ($philippineProvinces as $province): ?><option value="<?= clinic_h($province) ?>" <?= $offerProvinceFilter === $province ? 'selected' : '' ?>><?= clinic_h($province) ?></option><?php endforeach; ?></select></label><button class="button button-primary" type="submit">Search offers</button><?php if ($offerBloodTypeFilter !== '' || $offerProvinceFilter !== ''): ?><a class="clear-link" href="dashboard.php?page=donation-offers">Clear filters</a><?php endif; ?></form>
                    <?php if (!$publicOffers): ?>
                        <div class="empty-state panel clinic-empty"><strong>No donation offers have been published yet.</strong></div>
                    <?php else: ?>
                        <div class="clinic-feed" aria-label="Available donation offers visible in the member panel">
                            <?php foreach ($publicOffers as $publicOffer): ?>
                                <?php
                                $publicOfferName = !empty($publicOffer['author_facility_name']) ? $publicOffer['author_facility_name'] : (trim(($publicOffer['fname'] ?? '') . ' ' . ($publicOffer['lname'] ?? '')) ?: 'Member');
                                $publicOfferInitials = strtoupper(substr($publicOfferName, 0, 2));
                                $publicOfferLocation = trim((string) ($publicOffer['donation_location'] ?? ''));
                                if ($publicOfferLocation === '') $publicOfferLocation = trim(implode(', ', array_filter([$publicOffer['donation_barangay'] ?? '', $publicOffer['donation_city'] ?? '', $publicOffer['donation_province'] ?? ''])));
                                ?>
                                <article class="post-card panel donation-offer-card clinic-member-card" id="post-<?= (int) $publicOffer['id'] ?>">
                                    <div class="post-meta"><span class="avatar avatar-small clinic-avatar"><?= clinic_h($publicOfferInitials) ?></span><div class="post-author"><div class="post-author-heading"><strong><?= clinic_h($publicOfferName) ?></strong><?php if (!empty($publicOffer['author_facility_name']) && (int) $publicOffer['author_facility_verified'] === 1): ?><span class="verified-donor">Verified facility</span><?php elseif (!empty($publicOffer['donor_verified'])): ?><span class="verified-donor">Verified donor</span><?php endif; ?></div><span>Donation offer</span></div><time><?= clinic_h(date('M j, Y', strtotime($publicOffer['created_at']))) ?></time></div>
                                    <div class="donation-offer-details"><p><strong>Blood type:</strong> <?= clinic_h($publicOffer['donation_blood_type']) ?></p><?php if ($publicOfferLocation !== ''): ?><p><strong>Location:</strong> <?= clinic_h($publicOfferLocation) ?></p><?php endif; ?><p><strong>Availability:</strong><?php if (!empty($publicOffer['donation_available_date'])): ?> <?= clinic_h(date('M j, Y', strtotime($publicOffer['donation_available_date']))) ?><?php if (!empty($publicOffer['donation_available_time'])): ?> · <?= clinic_h(date('g:i a', strtotime($publicOffer['donation_available_time']))) ?><?php endif; ?><?php else: ?> Not specified<?php endif; ?></p></div>
                                    <p class="post-content clinic-offer-copy"><?= nl2br(clinic_h($publicOffer['content'])) ?></p>
                                    <?php if ($offerMessagesAvailable): ?>
                                        <details class="clinic-contact-offer">
                                            <summary class="button button-primary message-donor-button"><i class="fa-solid fa-envelope" aria-hidden="true"></i> Message donor</summary>
                                            <form method="post" action="../dashboard/action.php" class="clinic-offer-contact-form">
                                                <input type="hidden" name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action" value="donation_offer_message"><input type="hidden" name="post_id" value="<?= (int) $publicOffer['id'] ?>"><input type="hidden" name="seeker_id" value="<?= $userId ?>">
                                                <label>Urgency<select name="urgency" required><option value="">Select urgency</option><option value="routine">Routine</option><option value="urgent">Urgent</option><option value="emergency">Emergency</option></select></label>
                                                <label>Message<textarea name="message" maxlength="1000" rows="3" required placeholder="Ask the donor about this offer..."></textarea></label>
                                                <button class="button button-primary" type="submit">Send message</button>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
                <div class="clinic-owned-feed-heading"><h2>Your facility offers</h2></div>
                <?php if (!$offers): ?>
                    <div class="empty-state panel clinic-empty"><strong>No donation offers yet.</strong></div><?php else: ?>
                    <section class="clinic-feed" aria-label="Facility donation offers">
                        <?php foreach ($offers as $offer): ?>
                            <article class="post-card panel donation-offer-card clinic-member-card" id="post-<?= (int) $offer['id'] ?>">
                                <details class="content-management-menu">
                                    <summary aria-label="Manage this donation offer">&hellip;</summary>
                                    <div class="content-management-panel">
                                        <?php if (($offer['donation_status'] ?? 'available') !== 'completed'): ?><button
                                                class="content-menu-action" type="button"
                                                data-modal-open="clinicEditOffer<?= (int) $offer['id'] ?>">Edit
                                                offer</button><?php endif; ?>
                                        <?php if ($offerStatusAvailable): ?>
                                            <form class="content-status-form" method="post" action="action.php"><input type="hidden"
                                                    name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden"
                                                    name="action" value="clinic_offer_status"><input type="hidden" name="post_id"
                                                    value="<?= (int) $offer['id'] ?>"><label>Offer status<select
                                                        name="status"><?php foreach (['available' => 'Available', 'unavailable' => 'Unavailable', 'completed' => 'Completed'] as $value => $label): ?>
                                                            <option value="<?= clinic_h($value) ?>" <?= ($offer['donation_status'] ?? 'available') === $value ? 'selected' : '' ?>><?= clinic_h($label) ?></option>
                                                        <?php endforeach; ?>
                                                    </select></label><button class="text-button" type="submit">Update status</button>
                                            </form><?php endif; ?>
                                        <?php if ((int) $offer['message_count'] === 0 && ($offer['donation_status'] ?? 'available') !== 'completed'): ?>
                                            <form class="confirm-delete-form" method="post" action="action.php"><input type="hidden"
                                                    name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden"
                                                    name="action" value="clinic_offer_delete"><input type="hidden" name="post_id"
                                                    value="<?= (int) $offer['id'] ?>"><button class="delete-post-button"
                                                    type="submit">Delete offer</button></form><?php else: ?>
                                            <p class="clinic-menu-note">Offers with conversations or completed records cannot be
                                                deleted.</p><?php endif; ?>
                                    </div>
                                </details>
                                <div class="post-meta"><span
                                        class="avatar avatar-small clinic-avatar"><?= clinic_h(strtoupper(substr($clinic['facility_name'], 0, 2))) ?></span>
                                    <div class="post-author">
                                        <div class="post-author-heading">
                                            <strong><?= clinic_h($clinic['facility_name']) ?></strong><?php if ((int) $clinic['is_verified'] === 1): ?><span
                                                    class="verified-donor">Verified facility</span><?php endif; ?><span
                                                class="post-author-you">You</span></div><span>Donation offer</span>
                                    </div><time><?= clinic_h(date('M j, Y', strtotime($offer['created_at']))) ?></time>
                                </div>
                                <div class="clinic-offer-status-row"><span
                                        class="status-badge status-<?= clinic_h($offer['donation_status'] ?? 'available') ?>"><?= clinic_h(ucfirst($offer['donation_status'] ?? 'available')) ?></span>
                                </div>
                                <div class="donation-offer-details">
                                    <p><strong>Blood type:</strong> <?= clinic_h($offer['donation_blood_type']) ?></p>
                                    <p><strong>Location:</strong> <?= clinic_h($offer['donation_location']) ?></p>
                                    <?php if (!empty($offer['donation_available_date'])): ?>
                                        <p><strong>Available:</strong>
                                            <?= clinic_h(date('M j, Y', strtotime($offer['donation_available_date']))) ?>                <?php if (!empty($offer['donation_available_time'])): ?>
                                                ·
                                                <?= clinic_h(date('g:i a', strtotime($offer['donation_available_time']))) ?>                <?php endif; ?>
                                        </p><?php endif; ?>
                                </div>
                                <p class="post-content clinic-offer-copy"><?= nl2br(clinic_h($offer['content'])) ?></p>
                                <p class="request-date"><?= (int) $offer['message_count'] ?>
                                    conversation<?= (int) $offer['message_count'] === 1 ? '' : 's' ?></p>
                            </article>
                            <?php if (($offer['donation_status'] ?? 'available') !== 'completed'): ?>
                                <dialog class="dashboard-modal clinic-service-form-modal" id="clinicEditOffer<?= (int) $offer['id'] ?>"
                                    aria-labelledby="clinicEditOfferTitle<?= (int) $offer['id'] ?>">
                                    <div class="modal-heading">
                                        <div>
                                            <p class="eyebrow">POTENTIAL DONOR</p>
                                            <h2 id="clinicEditOfferTitle<?= (int) $offer['id'] ?>">Edit Donation Offer</h2>
                                        </div><button class="modal-close" type="button" data-modal-close
                                            aria-label="Close edit offer form">&times;</button>
                                    </div>
                                    <form class="stacked-form modal-form" method="post" action="action.php"><input type="hidden"
                                            name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action"
                                            value="clinic_offer_edit"><input type="hidden" name="post_id"
                                            value="<?= (int) $offer['id'] ?>"><label>Offer details<textarea name="content"
                                                maxlength="1000" rows="3" required
                                                placeholder="Share when you may be available to donate..."><?= clinic_h($offer['content']) ?></textarea></label>
                                        <label>Blood type<select name="donation_blood_type" required>
                                            <option value="">Select blood type</option>
                                            <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $type): ?>
                                                <option value="<?= clinic_h($type) ?>" <?= $offer['donation_blood_type'] === $type ? 'selected' : '' ?>><?= clinic_h($type) ?></option>
                                            <?php endforeach; ?>
                                        </select></label>
                                        <?php blife_location_picker($philippineProvinces, 'donation', 'clinicDonationEditMap' . (int) $offer['id'], ['province' => $offer['donation_province'] ?? (in_array($offer['donation_location'], $philippineProvinces, true) ? $offer['donation_location'] : ''), 'city' => $offer['donation_city'] ?? (in_array($offer['donation_location'], $philippineProvinces, true) ? '' : $offer['donation_location']), 'barangay' => $offer['donation_barangay'] ?? '', 'latitude' => $offer['donation_latitude'] ?? '', 'longitude' => $offer['donation_longitude'] ?? ''], null, false); ?>
                                        <div class="form-row"><label>Available date <span class="optional">(optional)</span><input type="date" name="donation_available_date"
                                                    min="<?= clinic_h(date('Y-m-d')) ?>"
                                                    value="<?= clinic_h($offer['donation_available_date'] ?? '') ?>"></label><?php if ($offerTimeAvailable): ?><label>Available
                                                    time <span class="optional">(optional)</span><input type="time" name="donation_available_time"
                                                        value="<?= clinic_h(isset($offer['donation_available_time']) ? substr($offer['donation_available_time'], 0, 5) : '') ?>"></label><?php endif; ?>
                                        </div><button class="button button-primary" type="submit">Save Changes</button>
                                    </form>
                                </dialog><?php endif; ?>
                        <?php endforeach; ?>
                    </section><?php endif; ?>
                <?php if ($representationAvailable && $offerFieldsAvailable): ?>
                    <dialog class="dashboard-modal clinic-service-form-modal" id="clinicOfferDialog" aria-labelledby="clinicOfferTitle">
                        <div class="modal-heading">
                            <div>
                                <p class="eyebrow">POTENTIAL DONOR</p>
                                <h2 id="clinicOfferTitle">Offer to donate blood</h2>
                            </div><button class="modal-close" type="button" data-modal-close
                                aria-label="Close donation offer form">&times;</button>
                        </div>
                        <form class="stacked-form modal-form" method="post" action="action.php"><input type="hidden"
                                name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action"
                                value="clinic_offer_create"><label>Offer details<textarea name="content" maxlength="1000"
                                    rows="3" required
                                    placeholder="Share when you may be available to donate..."></textarea></label>
                            <label>Blood type<select name="donation_blood_type" required>
                                <option value="">Select blood type</option>
                                <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $type): ?>
                                    <option value="<?= clinic_h($type) ?>"><?= clinic_h($type) ?></option>
                                <?php endforeach; ?>
                            </select></label>
                            <?php blife_location_picker($philippineProvinces, 'donation', 'clinicDonationCreateMap', [], null, false); ?>
                            <div class="form-row"><label>Available date <span class="optional">(optional)</span><input type="date"
                                        name="donation_available_date"
                                        min="<?= clinic_h(date('Y-m-d')) ?>"></label><?php if ($offerTimeAvailable): ?><label>Available
                                        time <span class="optional">(optional)</span><input type="time" name="donation_available_time"></label><?php endif; ?>
                            </div>
                            <label class="clinic-permission-check"><input type="checkbox" name="represented_person_permission"
                                    value="1" required><span>I confirm the potential donor gave permission to publish this donation offer on their behalf. I have not included their private contact information or other unnecessary identifying details.</span></label><button class="button button-primary" type="submit">Publish
                                donation offer</button>
                        </form>
                    </dialog><?php endif; ?>
            <?php elseif ($page === 'events' && !$mustChange): ?>
                <?php if (!$eventFieldsAvailable): ?>
                    <div class="notice notice-error" role="alert">Donation event publishing needs the shared event fields. Apply <code>database_sql/blife_admin_modules_migration.sql</code> after the existing admin and member panel migrations.</div>
                <?php else: ?>
                    <section class="clinic-panel clinic-event-list">
                        <div class="clinic-section-title"><h2>Events published by your facility</h2><span><?= count($events) ?> event<?= count($events) === 1 ? '' : 's' ?></span></div>
                        <?php if (!$events): ?><div class="empty-state"><strong>No donation events yet.</strong><span>Events published by your facility will appear in the member Events section.</span></div><?php endif; ?>
                        <?php foreach ($events as $event): ?>
                            <article class="clinic-event-card">
                                <details class="content-management-menu clinic-event-menu"><summary aria-label="Manage donation event">&hellip;</summary><div class="content-management-panel">
                                    <button class="content-menu-action" type="button" data-clinic-event-edit data-event-id="<?= (int) $event['id'] ?>" data-event-title="<?= clinic_h($event['event_title']) ?>" data-event-content="<?= clinic_h($event['content']) ?>" data-event-organizer="<?= clinic_h($event['organizer']) ?>" data-event-date="<?= clinic_h($event['event_date']) ?>" data-event-time="<?= clinic_h(substr((string) ($event['event_time'] ?? ''), 0, 5)) ?>" data-event-venue="<?= clinic_h($event['venue']) ?>" data-event-city="<?= clinic_h($event['event_city']) ?>" data-event-contact="<?= clinic_h($event['public_contact']) ?>" data-event-status="<?= clinic_h($event['event_status']) ?>">Edit event</button>
                                    <form class="content-status-form" method="post" action="action.php"><input type="hidden" name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action" value="clinic_event_status"><input type="hidden" name="post_id" value="<?= (int)$event['id'] ?>"><label>Event status<select name="status"><?php foreach (['published','draft','cancelled','completed'] as $status): ?><option value="<?= clinic_h($status) ?>" <?= $event['event_status'] === $status ? 'selected' : '' ?>><?= clinic_h(ucfirst($status)) ?></option><?php endforeach; ?></select></label><button class="text-button" type="submit">Update status</button></form>
                                </div></details>
                                <div class="clinic-event-heading"><div><p class="eyebrow">DONATION EVENT</p><h3><?= clinic_h($event['event_title']) ?></h3></div><span class="status-badge status-<?= clinic_h($event['event_status']) ?>"><?= clinic_h(ucfirst($event['event_status'])) ?></span></div>
                                <p class="clinic-event-meta"><i class="fa-regular fa-calendar" aria-hidden="true"></i> <?= clinic_h(date('M j, Y', strtotime($event['event_date']))) ?><?php if (!empty($event['event_time'])): ?> · <?= clinic_h(date('g:i a', strtotime($event['event_time']))) ?><?php endif; ?></p>
                                <?php if (!empty($event['venue']) || !empty($event['event_city'])): ?><p class="clinic-event-meta"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> <?= clinic_h(trim($event['venue'] . ($event['event_city'] !== '' ? ', ' . $event['event_city'] : ''))) ?></p><?php endif; ?>
                                <?php if ($event['organizer'] !== ''): ?><p class="clinic-event-meta"><i class="fa-solid fa-people-group" aria-hidden="true"></i> <?= clinic_h($event['organizer']) ?></p><?php endif; ?>
                                <p class="clinic-event-description"><?= nl2br(clinic_h($event['content'])) ?></p>
                            </article>
                        <?php endforeach; ?>
                    </section>
                    <dialog class="dashboard-modal admin-event-dialog clinic-event-management-dialog" id="clinicEventDialog" aria-labelledby="clinicEventTitle">
                        <form class="admin-event-form admin-event-dialog-form clinic-event-form" id="clinicEventForm" method="post" action="action.php">
                            <input type="hidden" name="csrf_token" value="<?= clinic_h($csrfToken) ?>">
                            <input type="hidden" name="action" value="clinic_event_create">
                            <input type="hidden" name="post_id" value="0">
                            <header class="admin-dialog-heading"><div><p>COMMUNITY EVENT</p><h2 id="clinicEventTitle">Create Donation Event</h2></div><button type="button" class="admin-dialog-close" data-modal-close aria-label="Close donation event form">×</button></header>
                            <div class="admin-event-body">
                                <label>Event title<input name="event_title" maxlength="160" required></label>
                                <label>Description<textarea name="content" maxlength="1000" rows="3" required></textarea></label>
                                <div class="admin-event-grid">
                                    <label>Organizer<input name="organizer" maxlength="160"></label>
                                    <label>Date<input name="event_date" type="date" required></label>
                                    <label>Time<input name="event_time" type="time"></label>
                                    <label>Venue<input name="venue" maxlength="180"></label>
                                    <label>City<input name="event_city" maxlength="120"></label>
                                    <label>Public contact<input name="public_contact" maxlength="180"></label>
                                    <label data-event-status-field hidden>Status<select name="event_status"><?php foreach (['published', 'draft', 'cancelled', 'completed'] as $value): ?><option value="<?= clinic_h($value) ?>"><?= clinic_h(ucfirst($value)) ?></option><?php endforeach; ?></select></label>
                                </div>
                                <p class="form-help">Announcements are not verified. Registration and attendance are not managed through this platform.</p>
                            </div>
                            <footer class="admin-event-actions"><button class="admin-button secondary" type="button" data-modal-close>Cancel</button><button class="admin-button" type="submit"><i class="fa-solid fa-plus" aria-hidden="true"></i> <span>Create Event</span></button></footer>
                        </form>
                    </dialog>
                <?php endif; ?>
            <?php elseif ($page === 'donation-records' && !$mustChange): ?>
                <section class="clinic-panel">
                    <h2>Completed donation offers</h2>
                    <p class="form-help">These are offers your facility marked as completed. BLife PH does not independently
                        verify a donation or transfusion.</p><?php if (!$offerStatusAvailable): ?>
                        <div class="notice notice-info">Run <code>database_sql/donation_offer_status_migration.sql</code> to
                            track completed offers.</div><?php elseif (!$completedOffers): ?>
                        <div class="empty-state"><strong>No completed offers recorded yet.</strong><span>Mark an offer Completed
                                after your facility confirms its outcome.</span></div>
                    <?php else: ?>        <?php foreach ($completedOffers as $record): ?>
                            <article class="clinic-request">
                                <header><strong><?= clinic_h($record['donation_blood_type']) ?> ·
                                        <?= clinic_h($record['donation_location']) ?></strong><span
                                        class="status-badge status-completed">Completed</span></header>
                                <p><?= nl2br(clinic_h($record['content'])) ?></p><small>Offer published
                                    <?= clinic_h(date('M j, Y', strtotime($record['created_at']))) ?>            <?php if (!empty($record['donation_completed_at'])): ?>
                                        · Marked completed
                                        <?= clinic_h(date('M j, Y', strtotime($record['donation_completed_at']))) ?>            <?php endif; ?></small>
                            </article><?php endforeach; ?><?php endif; ?>
                </section>
            <?php elseif ($page === 'responses' && !$mustChange): ?>
                <section class="clinic-panel">
                    <h2>Member responses to your requests</h2><?php foreach ($responses as $response): ?>
                        <article class="clinic-request">
                            <header>
                                <strong><?= clinic_h(trim($response['fname'] . ' ' . $response['lname']) ?: 'BLife PH member') ?></strong><span
                                    class="urgency-badge urgency-<?= clinic_h($response['urgency']) ?>"><?= clinic_h(ucfirst($response['urgency'])) ?>
                                    request</span></header>
                            <p><?= clinic_h($response['blood_type']) ?> · <?= (int) $response['units'] ?> units ·
                                <?= clinic_h($response['hospital']) ?> ·
                                <?= nl2br(clinic_h($response['message'] ?: 'Offered to help without a message.')) ?></p>
                            <?php if ($response['approval_status'] === 'pending' && $response['request_status'] === 'open'): ?>
                                <form method="post" action="../dashboard/action.php"><input type="hidden" name="csrf_token"
                                        value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action"
                                        value="accept_request_response"><input type="hidden" name="response_id"
                                        value="<?= (int) $response['response_id'] ?>"><button class="clinic-primary">Accept
                                        offer</button></form><?php elseif ($response['approval_status'] === 'accepted'): ?><a
                                    href="dashboard.php?page=messages&amp;thread=<?= (int) $response['response_id'] ?>">Open
                                    conversation</a><?php else: ?><small>Request is closed.</small><?php endif; ?>
                        </article><?php endforeach; ?><?php if (!$responses): ?>
                        <p>No responses received yet.</p><?php endif; ?>
                </section>
            <?php elseif ($page === 'messages' && !$mustChange): ?>
                <div class="clinic-messages">
                    <section class="clinic-panel">
                        <div class="clinic-section-title clinic-message-heading"><h2>Messages</h2><span><?= $visibleConversationCount ?> conversation<?= $visibleConversationCount === 1 ? '' : 's' ?></span></div>
                        <nav class="clinic-message-tabs" aria-label="Conversation status"><a href="dashboard.php?page=messages" class="<?= $activeMessageView === 'active' ? 'active' : '' ?>" <?= $activeMessageView === 'active' ? 'aria-current="page"' : '' ?>>Active Chats</a><a href="dashboard.php?page=messages&amp;view=archived" class="<?= $activeMessageView === 'archived' ? 'active' : '' ?><?= $archivedConversationCount > 0 ? ' has-archive-count' : '' ?>" <?= $activeMessageView === 'archived' ? 'aria-current="page"' : '' ?>>Archived<?php if ($archivedConversationCount > 0): ?><span class="archive-count-badge"><?= $archivedConversationCount ?></span><?php endif; ?></a></nav>
                        <?php foreach ($visibleRequestConversations as $conversation): ?><div class="clinic-conversation-row"><a class="clinic-conversation"
                                href="dashboard.php?page=messages&amp;view=<?= clinic_h($activeMessageView) ?>&amp;thread=<?= (int) $conversation['response_id'] ?>"><strong><?= clinic_h(trim($conversation['fname'] . ' ' . $conversation['lname']) ?: 'Member') ?></strong><small><?= clinic_h($conversation['hospital']) ?>
                                    ·
                                    <?= clinic_h($conversation['latest_message'] ?: 'Conversation started') ?></small><?php if ($conversation['archive_label'] !== null): ?><span class="clinic-conversation-status"><?= clinic_h($conversation['archive_label']) ?></span><?php elseif ((int) $conversation['unread_count']): ?><b><?= (int) $conversation['unread_count'] ?></b><?php endif; ?></a><?php if ($conversation['archive_label'] !== null && $conversationStateAvailable): ?><form method="post" action="../dashboard/action.php" class="confirm-delete-form clinic-conversation-delete"><input type="hidden" name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action" value="delete_conversation"><input type="hidden" name="thread_key" value="<?= clinic_h($conversation['thread_key']) ?>"><button type="submit" aria-label="Delete archived conversation" title="Delete archived conversation"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form><?php endif; ?></div><?php endforeach; ?>
                        <?php foreach ($visibleOfferConversations as $conversation): ?><div class="clinic-conversation-row"><a class="clinic-conversation"
                                href="dashboard.php?page=messages&amp;view=<?= clinic_h($activeMessageView) ?>&amp;thread=offer-<?= (int) $conversation['post_id'] ?>-<?= (int) $conversation['seeker_id'] ?>"><strong><?= clinic_h(trim($conversation['fname'] . ' ' . $conversation['lname']) ?: 'Member') ?></strong><small>Donation
                                    offer ·
                                    <?= clinic_h($conversation['latest_message'] ?: 'Conversation started') ?></small><?php if ($conversation['archive_label'] !== null): ?><span class="clinic-conversation-status"><?= clinic_h($conversation['archive_label']) ?></span><?php elseif ((int) $conversation['unread_count']): ?><b><?= (int) $conversation['unread_count'] ?></b><?php endif; ?></a><?php if ($conversation['archive_label'] !== null && $conversationStateAvailable): ?><form method="post" action="../dashboard/action.php" class="confirm-delete-form clinic-conversation-delete"><input type="hidden" name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action" value="delete_conversation"><input type="hidden" name="thread_key" value="<?= clinic_h($conversation['thread_key']) ?>"><button type="submit" aria-label="Delete archived conversation" title="Delete archived conversation"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></form><?php endif; ?></div><?php endforeach; ?>
                        <?php if ($visibleConversationCount === 0): ?>
                            <p>No <?= $activeMessageView === 'archived' ? 'archived' : 'active' ?> conversations yet.</p><?php endif; ?>
                    </section>
                    <section class="clinic-panel">
                        <?php if ($selectedConversation): ?>
                            <h2><?= clinic_h(trim($selectedConversation['fname'] . ' ' . $selectedConversation['lname']) ?: 'Member') ?>
                            </h2>
                            <p><?= clinic_h($selectedConversation['hospital']) ?> ·
                                <?= clinic_h(ucfirst($selectedConversation['urgency'])) ?> urgency<?php if ($selectedConversation['archive_label'] !== null): ?> · <span class="clinic-conversation-status"><?= clinic_h($selectedConversation['archive_label']) ?></span><?php endif; ?></p>
                            <ol class="clinic-history"><?php foreach ($messages as $message): ?>
                                    <li class="<?= (int) $message['sender_id'] === $userId ? 'own' : '' ?>">
                                        <strong><?= (int) $message['sender_id'] === $userId ? 'Facility' : clinic_h(trim($message['fname'] . ' ' . $message['lname'])) ?></strong><time><?= clinic_h(date('M j, Y g:i a', strtotime($message['created_at']))) ?></time>
                                        <p><?= nl2br(clinic_h($message['message'])) ?></p>
                                    </li><?php endforeach; ?>
                            </ol>
                            <?php if ($selectedConversation['archive_label'] === null): ?><form class="clinic-form" method="post" action="../dashboard/action.php"><input type="hidden"
                                    name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action"
                                    value="request_message"><input type="hidden" name="response_id"
                                    value="<?= (int) $selectedThread ?>"><input type="hidden" name="return_page"
                                    value="messages"><label>Reply<textarea name="message" maxlength="1000"
                                        required></textarea></label><button class="button button-primary">Send message</button>
                            </form><?php else: ?><p class="conversation-closed">This conversation is archived and read-only.</p><?php endif; ?>
                        <?php elseif ($selectedOfferConversation): ?>
                            <h2><?= clinic_h(trim($selectedOfferConversation['fname'] . ' ' . $selectedOfferConversation['lname']) ?: 'Member') ?>
                            </h2>
                            <p>Donation offer ·
                                <?= clinic_h($selectedOfferConversation['donation_blood_type'] ?: 'Blood type not specified') ?>
                                · <?= clinic_h($selectedOfferConversation['donation_location'] ?: 'Location not specified') ?><?php if ($selectedOfferConversation['archive_label'] !== null): ?> · <span class="clinic-conversation-status"><?= clinic_h($selectedOfferConversation['archive_label']) ?></span><?php endif; ?>
                            </p>
                            <p><?= nl2br(clinic_h($selectedOfferConversation['content'])) ?></p>
                            <ol class="clinic-history"><?php foreach ($offerMessages as $message): ?>
                                    <li class="<?= (int) $message['sender_id'] === $userId ? 'own' : '' ?>">
                                        <strong><?= (int) $message['sender_id'] === $userId ? 'Facility' : clinic_h(trim($message['fname'] . ' ' . $message['lname'])) ?></strong><time><?= clinic_h(date('M j, Y g:i a', strtotime($message['created_at']))) ?></time>
                                        <p><?= nl2br(clinic_h($message['message'])) ?></p>
                                    </li><?php endforeach; ?>
                            </ol>
                            <?php if ($selectedOfferConversation['archive_label'] === null): ?><form class="clinic-form" method="post" action="../dashboard/action.php"><input type="hidden"
                                    name="csrf_token" value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action"
                                    value="donation_offer_message"><input type="hidden" name="post_id"
                                    value="<?= (int) $selectedOfferPost ?>"><input type="hidden" name="seeker_id"
                                    value="<?= (int) $selectedOfferSeeker ?>"><input type="hidden" name="return_page"
                                    value="messages"><label>Reply<textarea name="message" maxlength="1000"
                                        required></textarea></label><button class="button button-primary">Send message</button>
                            </form><?php else: ?><p class="conversation-closed">This conversation is archived and read-only.</p><?php endif; ?>
                        <?php else: ?>
                            <p>Select a conversation.</p><?php endif; ?>
                    </section>
                </div>
            <?php elseif ($page === 'notifications' && !$mustChange): ?>
                <section class="clinic-panel">
                    <h2>Notifications</h2><?php foreach ($notifications as $notice): ?>
                        <article class="clinic-notification">
                            <strong><?= clinic_h(trim(($notice['actor_first'] ?? '') . ' ' . ($notice['actor_last'] ?? '')) ?: 'BLife PH') ?></strong>
                            <?= clinic_h($notice['message']) ?><small><?= clinic_h(date('M j, Y g:i a', strtotime($notice['created_at']))) ?></small>
                        </article><?php endforeach; ?><?php if (!$notifications): ?>
                        <p>No notifications yet.</p><?php endif; ?>
                </section>
            <?php elseif ($page === 'profile' && !$mustChange): ?>
                <section class="clinic-panel">
                    <h2>Administrator-managed identity</h2>
                    <dl class="clinic-profile">
                        <dt>Facility</dt>
                        <dd><?= clinic_h($clinic['facility_name']) ?></dd>
                        <dt>Type</dt>
                        <dd><?= clinic_h(ucwords(str_replace('_', ' ', $clinic['facility_type']))) ?></dd>
                        <dt>Address</dt>
                        <dd><?= clinic_h($clinic['facility_address']) ?></dd>
                        <dt>City / province</dt>
                        <dd><?= clinic_h($clinic['city'] . ', ' . $clinic['province']) ?></dd>
                        <dt>Account status</dt>
                        <dd><?= clinic_h(ucfirst($clinic['account_status'])) ?></dd>
                    </dl>
                    <h3>Update contact information</h3>
                    <form class="clinic-form" method="post" action="action.php"><input type="hidden" name="csrf_token"
                            value="<?= clinic_h($csrfToken) ?>"><input type="hidden" name="action"
                            value="clinic_profile_update"><label>Contact number<input name="contact_number" maxlength="30"
                                required value="<?= clinic_h($clinic['contact_number']) ?>"></label><label>Official
                            email<input type="email" name="official_email" maxlength="255" required
                                value="<?= clinic_h($clinic['official_email']) ?>"></label><label>Authorized
                            representative<input name="authorized_representative" maxlength="160" required
                                value="<?= clinic_h($clinic['authorized_representative']) ?>"></label><label>Description<textarea
                                name="description" maxlength="1000"
                                rows="4"><?= clinic_h($clinic['description']) ?></textarea></label><button
                            class="clinic-primary">Save contact information</button></form>
                </section>
            <?php elseif ($page === 'settings'): ?>
                <section class="clinic-panel">
                    <h2>Account &amp; Security</h2>
                    <form class="clinic-form clinic-account-security-form" method="post" action="action.php">
                        <input type="hidden" name="csrf_token" value="<?= clinic_h($csrfToken) ?>">
                        <input type="hidden" name="action" value="clinic_account_security">
                        <label class="clinic-account-security-full">Email Address<input type="email" name="email" maxlength="255" autocomplete="email" value="<?= clinic_h($clinic['account_email']) ?>" required></label>
                        <label>New Password<input type="password" name="new_password" minlength="12" maxlength="200" autocomplete="new-password" <?= $mustChange ? 'required' : '' ?>></label>
                        <label>Confirm New Password<input type="password" name="confirm_password" minlength="12" maxlength="200" autocomplete="new-password" <?= $mustChange ? 'required' : '' ?>></label>
                        <label class="clinic-account-security-full">Current Password<input type="password" name="current_password" autocomplete="current-password" required></label>
                        <div class="clinic-account-security-actions"><button class="clinic-primary" type="submit">Save Changes</button></div>
                    </form>
                </section><?php endif; ?>
        </main>
    </div>
    <script>
        const clinicEventDialog = document.getElementById('clinicEventDialog');
        const clinicEventForm = document.getElementById('clinicEventForm');
        const clinicEventTitle = document.getElementById('clinicEventTitle');
        const clinicEventStatus = clinicEventForm?.querySelector('[data-event-status-field]');
        const clinicEventSubmit = clinicEventForm?.querySelector('button[type="submit"] span');
        const clinicEventCreateButton = document.querySelector('[data-modal-open="clinicEventDialog"]');
        clinicEventCreateButton?.addEventListener('click', () => {
            if (!clinicEventForm) return;
            clinicEventForm.reset();
            clinicEventForm.elements.namedItem('action').value = 'clinic_event_create';
            clinicEventForm.elements.post_id.value = '0';
            clinicEventForm.elements.event_status.value = 'published';
            clinicEventTitle.textContent = 'Create Donation Event';
            clinicEventStatus.hidden = true;
            clinicEventSubmit.textContent = 'Create Event';
        });
        document.querySelectorAll('[data-clinic-event-edit]').forEach((button) => button.addEventListener('click', () => {
            if (!clinicEventDialog || !clinicEventForm) return;
            clinicEventForm.elements.namedItem('action').value = 'clinic_event_edit';
            clinicEventForm.elements.post_id.value = button.dataset.eventId || '0';
            clinicEventForm.elements.event_title.value = button.dataset.eventTitle || '';
            clinicEventForm.elements.content.value = button.dataset.eventContent || '';
            clinicEventForm.elements.organizer.value = button.dataset.eventOrganizer || '';
            clinicEventForm.elements.event_date.value = button.dataset.eventDate || '';
            clinicEventForm.elements.event_time.value = button.dataset.eventTime || '';
            clinicEventForm.elements.venue.value = button.dataset.eventVenue || '';
            clinicEventForm.elements.event_city.value = button.dataset.eventCity || '';
            clinicEventForm.elements.public_contact.value = button.dataset.eventContact || '';
            clinicEventForm.elements.event_status.value = button.dataset.eventStatus || 'published';
            clinicEventTitle.textContent = 'Edit Donation Event';
            clinicEventStatus.hidden = false;
            clinicEventSubmit.textContent = 'Save Changes';
            button.closest('.clinic-event-menu')?.removeAttribute('open');
            clinicEventDialog.showModal();
        }));
    </script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php if (consume_login_success_flash()): ?><script>window.blifeLoginSuccess = true;</script><?php endif; ?>
    <script src="../assets/auth-loading.js"></script>
    <script src="../validation/auth-notices.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
    <script src="../validation/location-picker.js"></script>
    <script src="../validation/blood-type-matching.js"></script>
    <script src="../validation/blood-donation-map.js"></script>
    <script src="../validation/modal-layout.js"></script>
    <script src="../validation/clinic-dashboard.js"></script><?php if ($flash): ?>
        <script>
            const showClinicFlash = () => {
                if (window.Swal) Swal.fire({ icon: <?= json_encode($flash['type'] === 'error' ? 'error' : 'success') ?>, text: <?= json_encode($flash['message']) ?>, timer: 2600, showConfirmButton: false });
            };
            if (document.body.classList.contains('blife-page-splash-pending')) {
                document.addEventListener('blife-page-ready', showClinicFlash, { once: true });
            } else {
                showClinicFlash();
            }
        </script>
    <?php endif; ?>
</body>

</html>
<?php
function clinic_request_fields(array $request = [], bool $requiresPermission = false, array $provinces = []): void
{ ?>
    <div class="clinic-request-fields">
        <label>Blood type<select name="blood_type" required><?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $type): ?>
            <option value="<?= clinic_h($type) ?>" <?= ($request['blood_type'] ?? '') === $type ? 'selected' : '' ?>><?= clinic_h($type) ?></option>
        <?php endforeach; ?></select></label>
        <label>Units<input type="number" name="units" min="1" max="20" required value="<?= (int) ($request['units'] ?? 1) ?>"></label>
        <?php blife_location_picker($provinces, 'request', 'clinicRequestMap' . (int) ($request['id'] ?? 0), ['province' => $request['location'] ?? '', 'city' => $request['city'] ?? '', 'barangay' => $request['barangay'] ?? '', 'latitude' => $request['latitude'] ?? '', 'longitude' => $request['longitude'] ?? ''], 'location', false); ?>
        <label>Facility / hospital<input name="hospital" maxlength="160" required value="<?= clinic_h($request['hospital'] ?? '') ?>"></label>
        <label>Urgency<select name="urgency" required><?php foreach (['routine' => 'Routine', 'urgent' => 'Urgent', 'emergency' => 'Emergency'] as $value => $label): ?>
        <option value="<?= clinic_h($value) ?>" <?= ($request['urgency'] ?? 'routine') === $value ? 'selected' : '' ?>><?= clinic_h($label) ?></option>
        <?php endforeach; ?></select></label>
        <label>Needed by<input type="date" name="needed_by" min="<?= clinic_h(date('Y-m-d')) ?>" required value="<?= clinic_h($request['needed_by'] ?? '') ?>"></label>
        <label class="clinic-request-details"><span class="label-heading-row"><span>Additional Details</span><span class="optional">Optional</span></span><textarea name="details" maxlength="1000" rows="3" placeholder="Add helpful context for potential donors."><?= clinic_h($request['details'] ?? '') ?></textarea></label>
        <?php if ($requiresPermission): ?>
            <label class="clinic-permission-check"><input type="checkbox" name="represented_person_permission" value="1" required><span>I confirm the patient or their authorized representative gave permission for this request. I have not included their name, phone number, or other unnecessary identifying details.</span></label>
        <?php endif; ?>
    </div>
<?php }

?>
