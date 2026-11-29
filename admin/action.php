<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/philippine_psgc_locations.php';
require_admin('../login.php', '../dashboard/dashboard.php');

function admin_action_redirect(string $message, string $type = 'success', string $page = 'overview'): void
{
    $_SESSION['admin_flash'] = ['message' => $message, 'type' => $type];
    header('Location: dashboard.php?page=' . rawurlencode($page));
    exit;
}

function admin_action_column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
    );
    $stmt->execute([':table' => $table, ':column' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    admin_action_redirect('Invalid request method.', 'error');
}
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    admin_action_redirect('Your session check failed. Please retry the action.', 'error');
}
foreach ($_POST as $value) {
    if (!is_string($value)) {
        admin_action_redirect('Invalid form data.', 'error');
    }
}

$pdo = (new Database())->getConnection();
$action = $_POST['action'] ?? '';
$adminId = (int) current_user_id();

try {
    $pdo->beginTransaction();
    $log = static function (string $name, string $table, int $recordId, string $details = '', string $reason = '') use ($pdo, $adminId): void {
        $tableCheck = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_activity_log'"
        );
        $tableCheck->execute();
        if ((int) $tableCheck->fetchColumn() === 0) {
            return;
        }
        $stmt = $pdo->prepare(
            'INSERT INTO admin_activity_log (admin_id, action, affected_table, affected_record_id, action_details, reason)
             VALUES (:admin_id, :action, :table_name, :record_id, :details, :reason)'
        );
        $stmt->execute([
            ':admin_id' => $adminId,
            ':action' => $name,
            ':table_name' => $table,
            ':record_id' => $recordId,
            ':details' => $details !== '' ? $details : null,
            ':reason' => $reason !== '' ? $reason : null
        ]);
    };

    switch ($action) {
        case 'member_status':
            $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
            $status = $_POST['status'] ?? '';
            $reason = trim($_POST['reason'] ?? 'Administrative review');
            if (!$userId || $userId === $adminId || !in_array($status, ['active', 'suspended'], true)) {
                throw new InvalidArgumentException('Choose a valid member account and status.');
            }
            if (!admin_action_column_exists($pdo, 'uinfo', 'account_status')) {
                throw new RuntimeException('Apply the admin enhancement migration before changing account status.');
            }
            $stmt = $pdo->prepare("SELECT role, account_status FROM uinfo WHERE id = :id FOR UPDATE");
            $stmt->execute([':id' => $userId]);
            $member = $stmt->fetch();
            if (!$member || $member['role'] !== 'user') {
                throw new InvalidArgumentException('Only regular member accounts can be modified here.');
            }
            if ($status === 'suspended') {
                $stmt = $pdo->prepare("UPDATE uinfo SET account_status = 'suspended', suspended_at = NOW(), suspended_reason = :reason WHERE id = :id");
                $stmt->execute([':reason' => substr($reason, 0, 255), ':id' => $userId]);
            } else {
                $stmt = $pdo->prepare("UPDATE uinfo SET account_status = 'active', suspended_at = NULL, suspended_reason = NULL WHERE id = :id");
                $stmt->execute([':id' => $userId]);
            }
            $log($status === 'suspended' ? 'suspend_account' : 'reactivate_account', 'uinfo', $userId, 'Account status changed to ' . $status . '.', $reason);
            $pdo->commit();
            admin_action_redirect('Member account updated.', 'success', 'members');

        case 'member_verification':
            $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
            $verifiedValue = $_POST['verified'] ?? '';
            if (!$userId || !in_array($verifiedValue, ['0', '1'], true)) {
                throw new InvalidArgumentException('Choose a valid member and verification status.');
            }
            if (!admin_action_column_exists($pdo, 'uinfo', 'donor_verified')) {
                throw new RuntimeException('Apply database_sql/messages_inbox_migration.sql before verifying members.');
            }
            $stmt = $pdo->prepare('SELECT role, donor_verified FROM uinfo WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $userId]);
            $member = $stmt->fetch();
            if (!$member || $member['role'] !== 'user') {
                throw new InvalidArgumentException('Only regular member accounts can be verified as donors.');
            }
            $verified = (int) $verifiedValue;
            $stmt = $pdo->prepare('UPDATE uinfo SET donor_verified = :verified WHERE id = :id');
            $stmt->execute([':verified' => $verified, ':id' => $userId]);
            $log(
                $verified ? 'verify_donor' : 'remove_donor_verification',
                'uinfo',
                $userId,
                $verified ? 'Donor verification granted by an administrator.' : 'Donor verification removed by an administrator.'
            );
            $pdo->commit();
            admin_action_redirect($verified ? 'Donor verification has been granted.' : 'Donor verification has been removed.', 'success', 'members');

        case 'member_delete':
            $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$userId || $userId === $adminId) {
                throw new InvalidArgumentException('You cannot remove your own account.');
            }
            $stmt = $pdo->prepare('SELECT role FROM uinfo WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $userId]);
            $member = $stmt->fetch();
            if (!$member || $member['role'] !== 'user') {
                throw new InvalidArgumentException('Only existing member accounts can be removed.');
            }
            $log('remove_account', 'uinfo', $userId, 'Member account removed by admin.', trim($_POST['reason'] ?? 'Administrative removal'));
            $stmt = $pdo->prepare('DELETE FROM uinfo WHERE id = :id');
            $stmt->execute([':id' => $userId]);
            $pdo->commit();
            admin_action_redirect('Member account removed.', 'success', 'members');

        case 'message_report_review':
            $reportId = filter_var($_POST['report_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$reportId) {
                throw new InvalidArgumentException('Choose a valid message report to review.');
            }
            if (!admin_action_column_exists($pdo, 'member_message_reports', 'status')) {
                throw new RuntimeException('Apply database_sql/messages_inbox_migration.sql before reviewing message reports.');
            }
            $stmt = $pdo->prepare(
                "UPDATE member_message_reports
                 SET status = 'reviewed', reviewed_by = :admin_id, reviewed_at = NOW()
                 WHERE id = :id AND status = 'pending'"
            );
            $stmt->execute([':admin_id' => $adminId, ':id' => $reportId]);
            if ($stmt->rowCount() !== 1) {
                throw new InvalidArgumentException('That message report is already reviewed or no longer available.');
            }
            $log('review_message_report', 'member_message_reports', $reportId, 'Private-message report marked reviewed.');
            $pdo->commit();
            admin_action_redirect('The private-message report has been marked reviewed.', 'success', 'reports');

        case 'clinic_create':
            if (!admin_action_column_exists($pdo, 'uinfo', 'must_change_password') || !admin_action_column_exists($pdo, 'uinfo', 'account_status') || !admin_action_column_exists($pdo, 'clinic_profiles', 'created_by') || !admin_action_column_exists($pdo, 'clinic_profiles', 'barangay')) throw new RuntimeException('Apply the clinic account, admin enhancement, and facility barangay migrations first.');
            $facilityName = trim($_POST['facility_name'] ?? ''); $facilityType = $_POST['facility_type'] ?? '';
            $city = trim($_POST['city'] ?? ''); $province = trim($_POST['province'] ?? ''); $barangay = trim($_POST['barangay'] ?? ''); $contact = trim($_POST['contact_number'] ?? '');
            $officialEmail = trim($_POST['official_email'] ?? ''); $representative = trim($_POST['authorized_representative'] ?? '');
            $loginEmail = trim($_POST['login_email'] ?? ''); $temporaryPassword = $_POST['temporary_password'] ?? '';
            if ($facilityName === '' || strlen($facilityName) > 180 || !in_array($facilityType, ['clinic','blood_bank'], true) || strlen($barangay) > 120 || !blife_psgc_valid_profile_location($province, $city, $barangay) || $contact === '' || strlen($contact) > 30 || !filter_var($officialEmail, FILTER_VALIDATE_EMAIL) || strlen($officialEmail) > 255 || $representative === '' || strlen($representative) > 160 || !filter_var($loginEmail, FILTER_VALIDATE_EMAIL) || strlen($loginEmail) > 255 || strlen($temporaryPassword) < 12) throw new InvalidArgumentException('Review the facility details, selected province, city / municipality, barangay, account email, and password length.');
            $facilityAddress = implode(', ', array_filter([$barangay, $city, $province], static fn(string $part): bool => $part !== ''));
            $duplicate = $pdo->prepare('SELECT id FROM uinfo WHERE email=:email LIMIT 1'); $duplicate->execute([':email'=>$loginEmail]);
            if ($duplicate->fetchColumn()) throw new InvalidArgumentException('That login email is already in use.');
            $pdo->prepare("INSERT INTO uinfo (fname,lname,email,btype,phone,city,password,role,account_status,must_change_password) VALUES (:fname,'',:email,NULL,:phone,:city,:password,'clinic','active',1)")->execute([':fname'=>$facilityName, ':email'=>$loginEmail, ':phone'=>$contact, ':city'=>$city, ':password'=>password_hash($temporaryPassword, PASSWORD_DEFAULT)]);
            $clinicId = (int) $pdo->lastInsertId();
            $pdo->prepare("INSERT INTO clinic_profiles (user_id,facility_name,facility_type,facility_address,city,province,barangay,contact_number,official_email,authorized_representative,description,created_by,is_verified) VALUES (:user_id,:name,:type,:address,:city,:province,:barangay,:contact,:official_email,:representative,'',:admin_id,1)")->execute([':user_id'=>$clinicId, ':name'=>$facilityName, ':type'=>$facilityType, ':address'=>$facilityAddress, ':city'=>$city, ':province'=>$province, ':barangay'=>$barangay !== '' ? $barangay : null, ':contact'=>$contact, ':official_email'=>$officialEmail, ':representative'=>$representative, ':admin_id'=>$adminId]);
            $log('create_clinic_account', 'clinic_profiles', $clinicId, 'Administrator created a verified ' . $facilityType . ' account.');
            $pdo->commit(); admin_action_redirect('Clinic / Blood Bank account created successfully.', 'success', 'clinics');

        case 'clinic_update':
            $clinicId = filter_var($_POST['clinic_id'] ?? null, FILTER_VALIDATE_INT);
            $facilityName = trim($_POST['facility_name'] ?? ''); $facilityType = $_POST['facility_type'] ?? '';
            $city = trim($_POST['city'] ?? ''); $province = trim($_POST['province'] ?? ''); $barangay = trim($_POST['barangay'] ?? ''); $contact = trim($_POST['contact_number'] ?? '');
            $officialEmail = trim($_POST['official_email'] ?? ''); $representative = trim($_POST['authorized_representative'] ?? '');
            if (!$clinicId || !admin_action_column_exists($pdo, 'clinic_profiles', 'barangay') || $facilityName === '' || strlen($facilityName) > 180 || !in_array($facilityType, ['clinic','blood_bank'], true) || strlen($barangay) > 120 || !blife_psgc_valid_profile_location($province, $city, $barangay) || $contact === '' || strlen($contact) > 30 || !filter_var($officialEmail, FILTER_VALIDATE_EMAIL) || strlen($officialEmail) > 255 || $representative === '' || strlen($representative) > 160) throw new InvalidArgumentException('Enter valid institutional information and select a valid province, city / municipality, and barangay.');
            $facilityAddress = implode(', ', array_filter([$barangay, $city, $province], static fn(string $part): bool => $part !== ''));
            $update = $pdo->prepare("UPDATE clinic_profiles cp JOIN uinfo u ON u.id=cp.user_id SET cp.facility_name=:name, cp.facility_type=:type, cp.facility_address=:address, cp.city=:city, cp.province=:province, cp.barangay=:barangay, cp.contact_number=:contact, cp.official_email=:official_email, cp.authorized_representative=:representative, u.fname=:login_name, u.phone=:login_phone, u.city=:login_city WHERE cp.user_id=:id AND u.role='clinic'");
            $update->execute([':name'=>$facilityName, ':type'=>$facilityType, ':address'=>$facilityAddress, ':city'=>$city, ':province'=>$province, ':barangay'=>$barangay !== '' ? $barangay : null, ':contact'=>$contact, ':official_email'=>$officialEmail, ':representative'=>$representative, ':login_name'=>$facilityName, ':login_phone'=>$contact, ':login_city'=>$city, ':id'=>$clinicId]);
            $exists = $pdo->prepare("SELECT 1 FROM clinic_profiles cp JOIN uinfo u ON u.id=cp.user_id WHERE cp.user_id=:id AND u.role='clinic'"); $exists->execute([':id'=>$clinicId]);
            if (!$exists->fetchColumn()) throw new InvalidArgumentException('Clinic account not found.');
            $log('update_clinic_profile', 'clinic_profiles', $clinicId, 'Administrator updated institutional information.');
            $pdo->commit(); admin_action_redirect('Institution information updated.', 'success', 'clinics');

        case 'clinic_status':
            $clinicId = filter_var($_POST['clinic_id'] ?? null, FILTER_VALIDATE_INT); $status = $_POST['status'] ?? '';
            if (!$clinicId || !in_array($status, ['active','suspended'], true)) throw new InvalidArgumentException('Choose a valid clinic account and status.');
            $update = $pdo->prepare("UPDATE uinfo SET account_status=:status, suspended_at=IF(:status_time='suspended',NOW(),NULL), suspended_reason=IF(:reason_status='suspended','Changed by administrator',NULL) WHERE id=:id AND role='clinic'");
            $update->execute([':status'=>$status, ':status_time'=>$status, ':reason_status'=>$status, ':id'=>$clinicId]);
            $exists = $pdo->prepare("SELECT 1 FROM uinfo WHERE id=:id AND role='clinic'"); $exists->execute([':id'=>$clinicId]); if (!$exists->fetchColumn()) throw new InvalidArgumentException('Clinic account not found.');
            $log($status === 'active' ? 'activate_clinic_account' : 'suspend_clinic_account', 'uinfo', $clinicId, 'Clinic account status changed to ' . $status . '.');
            $pdo->commit(); admin_action_redirect('Clinic account status updated.', 'success', 'clinics');

        case 'clinic_verification':
            $clinicId = filter_var($_POST['clinic_id'] ?? null, FILTER_VALIDATE_INT);
            $verifiedValue = $_POST['verified'] ?? '';
            if (!$clinicId || !in_array($verifiedValue, ['0', '1'], true)) throw new InvalidArgumentException('Choose a valid institution and verification status.');
            $verify = $pdo->prepare("UPDATE clinic_profiles cp JOIN uinfo u ON u.id=cp.user_id SET cp.is_verified=:verified WHERE cp.user_id=:id AND u.role='clinic'");
            $verify->execute([':verified'=>(int)$verifiedValue, ':id'=>$clinicId]);
            $exists = $pdo->prepare("SELECT 1 FROM clinic_profiles cp JOIN uinfo u ON u.id=cp.user_id WHERE cp.user_id=:id AND u.role='clinic'");
            $exists->execute([':id'=>$clinicId]);
            if (!$exists->fetchColumn()) throw new InvalidArgumentException('Clinic account not found.');
            $log($verifiedValue === '1' ? 'verify_clinic_account' : 'remove_clinic_verification', 'clinic_profiles', $clinicId, $verifiedValue === '1' ? 'Institution verification granted by administrator.' : 'Institution verification removed by administrator.');
            $pdo->commit(); admin_action_redirect($verifiedValue === '1' ? 'Institution verified.' : 'Institution verification removed.', 'success', 'clinics');

        case 'clinic_password_reset':
            $clinicId = filter_var($_POST['clinic_id'] ?? null, FILTER_VALIDATE_INT); $temporaryPassword = $_POST['temporary_password'] ?? '';
            if (!$clinicId || strlen($temporaryPassword) < 12) throw new InvalidArgumentException('Enter a temporary password of at least 12 characters.');
            $reset = $pdo->prepare("UPDATE uinfo SET password=:password,must_change_password=1 WHERE id=:id AND role='clinic'"); $reset->execute([':password'=>password_hash($temporaryPassword, PASSWORD_DEFAULT), ':id'=>$clinicId]);
            $exists = $pdo->prepare("SELECT 1 FROM uinfo WHERE id=:id AND role='clinic'"); $exists->execute([':id'=>$clinicId]); if (!$exists->fetchColumn()) throw new InvalidArgumentException('Clinic account not found.');
            $log('reset_clinic_password', 'uinfo', $clinicId, 'Administrator set a hashed temporary password; change required at next login.');
            $pdo->commit(); admin_action_redirect('Temporary password set. Share it directly with the authorized representative.', 'success', 'clinics');

        case 'request_status':
            $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
            $status = $_POST['status'] ?? '';
            $reason = trim($_POST['reason'] ?? '');
            if (!$requestId || !in_array($status, ['open', 'fulfilled', 'cancelled', 'expired'], true) || $reason === '' || strlen($reason) > 255) {
                throw new InvalidArgumentException('Choose a status and provide a reason (up to 255 characters).');
            }
            if ($status === 'expired') {
                $statusType = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'blood_requests' AND COLUMN_NAME = 'status'")->fetchColumn();
                if (!is_string($statusType) || strpos($statusType, "'expired'") === false) {
                    throw new RuntimeException('Apply the admin enhancement migration before setting requests to expired.');
                }
            }
            $stmt = $pdo->prepare('SELECT status FROM blood_requests WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $requestId]);
            if (!$stmt->fetch()) {
                throw new InvalidArgumentException('That blood request no longer exists.');
            }
            $hasReviewColumns = admin_action_column_exists($pdo, 'blood_requests', 'status_reason');
            if ($hasReviewColumns) {
                $stmt = $pdo->prepare('UPDATE blood_requests SET status = :status, status_reason = :reason, reviewed_by = :admin_id, reviewed_at = NOW() WHERE id = :id');
                $stmt->execute([':status' => $status, ':reason' => $reason, ':admin_id' => $adminId, ':id' => $requestId]);
            } else {
                $stmt = $pdo->prepare('UPDATE blood_requests SET status = :status WHERE id = :id');
                $stmt->execute([':status' => $status, ':id' => $requestId]);
            }
            $log('change_request_status', 'blood_requests', $requestId, 'Request status changed to ' . $status . '.', $reason);
            $pdo->commit();
            admin_action_redirect('Blood request status updated.', 'success', 'requests');

        case 'request_remove':
            $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
            $reason = trim($_POST['reason'] ?? '');
            if (!$requestId || $reason === '' || strlen($reason) > 255) {
                throw new InvalidArgumentException('A removal reason is required (up to 255 characters).');
            }
            $stmt = $pdo->prepare('SELECT id FROM blood_requests WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $requestId]);
            if (!$stmt->fetch()) {
                throw new InvalidArgumentException('That request no longer exists.');
            }
            $log('remove_blood_request', 'blood_requests', $requestId, 'Blood request removed by admin.', $reason);
            $stmt = $pdo->prepare('DELETE FROM blood_requests WHERE id = :id');
            $stmt->execute([':id' => $requestId]);
            $pdo->commit();
            admin_action_redirect('Blood request removed.', 'success', 'requests');

        case 'post_remove':
            $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
            $reason = trim($_POST['reason'] ?? '');
            if (!$postId || $reason === '' || strlen($reason) > 255) {
                throw new InvalidArgumentException('A moderation reason is required (up to 255 characters).');
            }
            $stmt = $pdo->prepare('SELECT id FROM community_posts WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $postId]);
            if (!$stmt->fetch()) {
                throw new InvalidArgumentException('That post no longer exists.');
            }
            $log('remove_community_post', 'community_posts', $postId, 'Post removed by admin.', $reason);
            $notify = $pdo->prepare("DELETE FROM member_notifications WHERE notification_type IN ('post_like', 'post_comment', 'post_share', 'post_save') AND target_id = :id");
            $notify->execute([':id' => $postId]);
            $stmt = $pdo->prepare('DELETE FROM community_posts WHERE id = :id');
            $stmt->execute([':id' => $postId]);
            $pdo->commit();
            admin_action_redirect('Community post removed.', 'success', 'posts');

        case 'event_save':
            if (!admin_action_column_exists($pdo, 'community_posts', 'event_title')) {
                throw new RuntimeException('Apply the admin enhancement migration before managing events.');
            }
            $postId = filter_var($_POST['post_id'] ?? 0, FILTER_VALIDATE_INT);
            $eventTitle = trim($_POST['event_title'] ?? '');
            $content = trim($_POST['content'] ?? '');
            $organizer = trim($_POST['organizer'] ?? '');
            $eventDate = $_POST['event_date'] ?? '';
            $eventTime = trim($_POST['event_time'] ?? '');
            $venue = trim($_POST['venue'] ?? '');
            $city = trim($_POST['event_city'] ?? '');
            $contact = trim($_POST['public_contact'] ?? '');
            $eventStatus = $_POST['event_status'] ?? '';
            $validDate = DateTime::createFromFormat('!Y-m-d', $eventDate);
            if ($eventTitle === '' || strlen($eventTitle) > 160 || $content === '' || strlen($content) > 1000 ||
                !$validDate || $validDate->format('Y-m-d') !== $eventDate ||
                !in_array($eventStatus, ['published', 'draft', 'cancelled', 'completed'], true) ||
                strlen($organizer) > 160 || strlen($venue) > 180 || strlen($city) > 120 || strlen($contact) > 180) {
                throw new InvalidArgumentException('Review event title, description, date, status, and field lengths.');
            }
            if ($eventTime !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $eventTime)) {
                throw new InvalidArgumentException('Enter a valid event time.');
            }
            if ($postId > 0) {
                $stmt = $pdo->prepare(
                    "UPDATE community_posts SET event_title = :title, content = :content, event_date = :event_date,
                     event_time = :event_time, organizer = :organizer, venue = :venue, event_city = :city,
                     public_contact = :contact, event_status = :status WHERE id = :id AND post_type = 'event'"
                );
                $stmt->execute([
                    ':title' => $eventTitle, ':content' => $content, ':event_date' => $eventDate,
                    ':event_time' => $eventTime !== '' ? $eventTime : null, ':organizer' => $organizer,
                    ':venue' => $venue, ':city' => $city, ':contact' => $contact,
                    ':status' => $eventStatus, ':id' => $postId
                ]);
                if ($stmt->rowCount() === 0) {
                    $check = $pdo->prepare("SELECT id FROM community_posts WHERE id = :id AND post_type = 'event'");
                    $check->execute([':id' => $postId]);
                    if (!$check->fetch()) {
                        throw new InvalidArgumentException('That donation event no longer exists.');
                    }
                }
                $eventId = $postId;
                $eventAction = 'edit_donation_event';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO community_posts
                     (user_id, post_type, content, event_date, event_title, event_time, organizer, venue, event_city, public_contact, event_status)
                     VALUES (:user_id, 'event', :content, :event_date, :title, :event_time, :organizer, :venue, :city, :contact, :status)"
                );
                $stmt->execute([
                    ':user_id' => $adminId, ':content' => $content, ':event_date' => $eventDate,
                    ':title' => $eventTitle, ':event_time' => $eventTime !== '' ? $eventTime : null,
                    ':organizer' => $organizer, ':venue' => $venue, ':city' => $city,
                    ':contact' => $contact, ':status' => $eventStatus
                ]);
                $eventId = (int) $pdo->lastInsertId();
                $eventAction = 'create_donation_event';
            }
            $log($eventAction, 'community_posts', $eventId, 'Donation event ' . $eventStatus . '.', $eventStatus);
            $pdo->commit();
            admin_action_redirect($postId > 0 ? 'Donation event updated.' : 'Donation event created.', 'success', 'events');

        case 'event_status':
            $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
            $status = $_POST['status'] ?? '';
            if (!$postId || !in_array($status, ['published', 'draft', 'cancelled', 'completed'], true) ||
                !admin_action_column_exists($pdo, 'community_posts', 'event_status')) {
                throw new InvalidArgumentException('Choose a valid event status.');
            }
            $stmt = $pdo->prepare("UPDATE community_posts SET event_status = :status WHERE id = :id AND post_type = 'event'");
            $stmt->execute([':status' => $status, ':id' => $postId]);
            if ($stmt->rowCount() === 0) {
                throw new InvalidArgumentException('That event was not found or its status is unchanged.');
            }
            $log('change_event_status', 'community_posts', $postId, 'Donation event status changed to ' . $status . '.', $status);
            $pdo->commit();
            admin_action_redirect('Donation event status updated.', 'success', 'events');

        case 'save_settings':
            if (!is_admin()) throw new RuntimeException('Administrator access is required to change system settings.');
            $roleStmt = $pdo->prepare("SELECT role FROM uinfo WHERE id = :id LIMIT 1 FOR UPDATE");
            $roleStmt->execute([':id' => $adminId]);
            if ($roleStmt->fetchColumn() !== 'admin') throw new RuntimeException('This account no longer has administrator access.');
            if (!admin_action_column_exists($pdo, 'platform_settings', 'setting_value')) throw new RuntimeException('Settings storage is unavailable. Apply the admin modules database migration.');
            $section = $_POST['settings_section'] ?? '';
            $allowed = [
                'general' => ['platform_name', 'platform_info', 'support_email', 'contact_information', 'system_announcement'],
                'blood_services' => ['request_expiration_days', 'offer_expiration_days', 'request_max_units', 'request_active_limit', 'offer_active_limit'],
                'community' => ['moderation_guidelines', 'content_moderation_rules'],
                'map' => ['map_nearby_radius', 'map_default_zoom', 'map_show_requests', 'map_show_offers'],
                'maintenance' => ['maintenance_mode']
            ];
            if (!isset($allowed[$section])) throw new InvalidArgumentException('Choose a valid settings section.');
            $settings = [];
            foreach ($allowed[$section] as $key) {
                if (in_array($key, ['map_show_requests', 'map_show_offers', 'maintenance_mode'], true)) {
                    $settings[$key] = isset($_POST[$key]) && $_POST[$key] === '1' ? '1' : '0';
                } elseif (isset($_POST[$key]) && is_string($_POST[$key])) {
                    $settings[$key] = trim($_POST[$key]);
                }
            }
            if ($section === 'general') {
                if (($settings['platform_name'] ?? '') === '' || strlen($settings['platform_name']) > 100 || ($settings['platform_info'] ?? '') === '' || strlen($settings['platform_info']) > 3000 || strlen($settings['support_email'] ?? '') > 254 || (($settings['support_email'] ?? '') !== '' && !filter_var($settings['support_email'], FILTER_VALIDATE_EMAIL)) || strlen($settings['contact_information'] ?? '') > 500 || strlen($settings['system_announcement'] ?? '') > 500) throw new InvalidArgumentException('Review the platform details, support email, contact information, and announcement.');
            } elseif ($section === 'blood_services') {
                $ranges = ['request_expiration_days' => [0, 365], 'offer_expiration_days' => [0, 365], 'request_max_units' => [1, 20], 'request_active_limit' => [0, 50], 'offer_active_limit' => [0, 50]];
                foreach ($ranges as $key => [$min, $max]) {
                    $number = filter_var($settings[$key] ?? null, FILTER_VALIDATE_INT);
                    if ($number === false || $number < $min || $number > $max) throw new InvalidArgumentException('Review the blood service limits and expiration periods.');
                    $settings[$key] = (string) $number;
                }
            } elseif ($section === 'community') {
                if (($settings['moderation_guidelines'] ?? '') === '' || strlen($settings['moderation_guidelines']) > 5000 || ($settings['content_moderation_rules'] ?? '') === '' || strlen($settings['content_moderation_rules']) > 5000) throw new InvalidArgumentException('Community guidance and content rules are required and must be under 5,000 characters.');
            } elseif ($section === 'map') {
                $radius = filter_var($settings['map_nearby_radius'] ?? null, FILTER_VALIDATE_INT);
                if ($radius === false || !in_array($radius, [25, 50, 100, 200], true) || !in_array($settings['map_default_zoom'] ?? '', ['5', '5.5', '6'], true)) throw new InvalidArgumentException('Choose a supported Philippines map view and nearby radius.');
                $settings['map_nearby_radius'] = (string) $radius;
            }
            $stmt = $pdo->prepare('INSERT INTO platform_settings (setting_key, setting_value, updated_by) VALUES (:setting_key, :setting_value, :updated_by) ON DUPLICATE KEY UPDATE updated_at = IF(setting_value <> VALUES(setting_value), CURRENT_TIMESTAMP, updated_at), updated_by = VALUES(updated_by), setting_value = VALUES(setting_value)');
            foreach ($settings as $settingKey => $settingValue) $stmt->execute([':setting_key' => $settingKey, ':setting_value' => $settingValue, ':updated_by' => $adminId]);
            $log('update_system_settings', 'platform_settings', 0, 'Updated system settings section: ' . $section . '.', 'Admin system settings');
            $pdo->commit();
            admin_action_redirect('Settings saved.', 'success', 'settings');
        case 'change_admin_password':
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            if (strlen($currentPassword) > 4096 || strlen($newPassword) < 12 || strlen($newPassword) > 4096 || $newPassword !== $confirmPassword) {
                throw new InvalidArgumentException('Use a new password of at least 12 characters and confirm it correctly.');
            }
            $passwordStmt = $pdo->prepare("SELECT password FROM uinfo WHERE id = :id AND role = 'admin' FOR UPDATE");
            $passwordStmt->execute([':id' => $adminId]);
            $currentHash = $passwordStmt->fetchColumn();
            if (!is_string($currentHash) || !password_verify($currentPassword, $currentHash)) {
                throw new InvalidArgumentException('Current password is incorrect.');
            }
            if (password_verify($newPassword, $currentHash)) {
                throw new InvalidArgumentException('Choose a password different from your current password.');
            }
            $oldSessionHash = hash('sha256', session_id());
            $pdo->prepare('UPDATE uinfo SET password = :password WHERE id = :id AND role = \'admin\'')
                ->execute([':password' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => $adminId]);
            $log('change_admin_password', 'uinfo', $adminId, 'Administrator changed their own password.', 'Account security');
            $pdo->commit();
            session_regenerate_id(true);
            if (admin_action_column_exists($pdo, 'admin_sessions', 'session_hash')) {
                $pdo->prepare('UPDATE admin_sessions SET session_hash = :new_hash, last_seen_at = NOW() WHERE session_hash = :old_hash AND user_id = :user_id AND revoked_at IS NULL')
                    ->execute([':new_hash' => hash('sha256', session_id()), ':old_hash' => $oldSessionHash, ':user_id' => $adminId]);
            }
            admin_action_redirect('Your password was changed.', 'success', 'settings');

        case 'admin_session_revoke':
            $sessionId = filter_var($_POST['session_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$sessionId || !admin_action_column_exists($pdo, 'admin_sessions', 'session_hash')) {
                throw new InvalidArgumentException('Choose an active session to revoke.');
            }
            $sessionStmt = $pdo->prepare('SELECT session_hash FROM admin_sessions WHERE id = :id AND user_id = :user_id AND revoked_at IS NULL FOR UPDATE');
            $sessionStmt->execute([':id' => $sessionId, ':user_id' => $adminId]);
            $targetHash = $sessionStmt->fetchColumn();
            if (!is_string($targetHash) || hash_equals(hash('sha256', session_id()), $targetHash)) {
                throw new InvalidArgumentException('That session cannot be revoked here.');
            }
            $pdo->prepare('UPDATE admin_sessions SET revoked_at = NOW() WHERE id = :id AND user_id = :user_id AND revoked_at IS NULL')
                ->execute([':id' => $sessionId, ':user_id' => $adminId]);
            $log('revoke_admin_session', 'admin_sessions', $sessionId, 'Administrator revoked another active login session.', 'Account security');
            $pdo->commit();
            admin_action_redirect('Login session revoked.', 'success', 'settings');

        default:
            throw new InvalidArgumentException('Choose a valid admin action.');
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($action === 'clinic_update') {
        $_SESSION['clinic_edit_failure'] = [
            'clinic_id' => filter_var($_POST['clinic_id'] ?? null, FILTER_VALIDATE_INT) ?: 0,
            'values' => array_intersect_key($_POST, array_flip(['facility_name', 'facility_type', 'city', 'province', 'barangay', 'contact_number', 'official_email', 'authorized_representative']))
        ];
    }
    admin_action_redirect($e->getMessage(), 'error', [
        'member_status' => 'members', 'member_verification' => 'members', 'member_delete' => 'members',
        'message_report_review' => 'reports',
        'clinic_create' => 'clinics', 'clinic_update' => 'clinics', 'clinic_status' => 'clinics', 'clinic_verification' => 'clinics', 'clinic_password_reset' => 'clinics',
        'request_status' => 'requests', 'request_remove' => 'requests',
        'post_remove' => 'posts', 'event_save' => 'events', 'event_status' => 'events',
        'save_settings' => 'settings', 'change_admin_password' => 'settings', 'admin_session_revoke' => 'settings'
    ][$action] ?? 'overview');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    if ($action === 'clinic_update') {
        $_SESSION['clinic_edit_failure'] = [
            'clinic_id' => filter_var($_POST['clinic_id'] ?? null, FILTER_VALIDATE_INT) ?: 0,
            'values' => array_intersect_key($_POST, array_flip(['facility_name', 'facility_type', 'city', 'province', 'barangay', 'contact_number', 'official_email', 'authorized_representative']))
        ];
    }
    admin_action_redirect('The admin action failed. Please verify the database migration and try again.', 'error', in_array($action, ['clinic_create','clinic_update','clinic_status','clinic_verification','clinic_password_reset'], true) ? 'clinics' : (in_array($action, ['save_settings','change_admin_password','admin_session_revoke'], true) ? 'settings' : 'overview'));
}
