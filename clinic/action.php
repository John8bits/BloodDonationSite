<?php
session_start();
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/post_location_validation.php';
require_once __DIR__ . '/../includes/system_settings.php';
require_clinic('../login.php');

function clinic_redirect(string $message, string $type, string $page = 'overview'): void
{
    $_SESSION['clinic_flash'] = ['message' => $message, 'type' => $type];
    header('Location: dashboard.php?page=' . rawurlencode($page));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['csrf_token'], $_SESSION['csrf_token']) || !is_string($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    clinic_redirect('Your session check failed. Please try again.', 'error');
}
foreach ($_POST as $value) if (!is_string($value)) clinic_redirect('Invalid form data.', 'error');
$userId = (int) current_user_id();
$action = $_POST['action'] ?? '';
$pdo = (new Database())->getConnection();
$activeStmt = $pdo->prepare("SELECT account_status,must_change_password FROM uinfo WHERE id=:id AND role='clinic' LIMIT 1");
$activeStmt->execute([':id'=>$userId]);
$clinicAccount = $activeStmt->fetch();
if (!$clinicAccount || $clinicAccount['account_status'] !== 'active') { session_destroy(); header('Location: ../login.php?suspended=1'); exit; }
if ((int)$clinicAccount['must_change_password'] === 1 && !in_array($action, ['clinic_password_change', 'clinic_account_security'], true)) clinic_redirect('Change your temporary password before using clinic functions.', 'error', 'settings');

try {
    switch ($action) {
        case 'clinic_request_create':
        case 'clinic_request_edit':
            $requestId = $action === 'clinic_request_edit' ? filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT) : null;
            if ($action === 'clinic_request_edit' && !$requestId) clinic_redirect('Choose a valid request to edit.', 'error', 'requests');
            $bloodType = $_POST['blood_type'] ?? '';
            $units = filter_var($_POST['units'] ?? null, FILTER_VALIDATE_INT);
            $hospital = trim($_POST['hospital'] ?? '');
            $location = trim($_POST['location'] ?? '');
            $provinces = require __DIR__ . '/../config/philippine_provinces.php';
            $postLocation = blife_validate_post_location($location, $_POST['request_city'] ?? '', $_POST['request_barangay'] ?? '', $_POST['request_latitude'] ?? '', $_POST['request_longitude'] ?? '', $provinces);
            $neededBy = $_POST['needed_by'] ?? '';
            $urgency = $_POST['urgency'] ?? '';
            $details = trim($_POST['details'] ?? '');
            $date = DateTime::createFromFormat('!Y-m-d', $neededBy);
            $maxUnits = blife_system_setting_int($pdo, 'request_max_units', 20, 1, 20);
            if (!in_array($bloodType,['A+','A-','B+','B-','AB+','AB-','O+','O-'],true) || !$units || $units < 1 || $units > $maxUnits || $hospital === '' || strlen($hospital)>160 || !$postLocation || !$date || $date->format('Y-m-d') !== $neededBy || $neededBy < date('Y-m-d') || !in_array($urgency,['routine','urgent','emergency'],true) || strlen($details)>1000) clinic_redirect('Review the request and choose a valid map point in the Philippines.', 'error', 'requests');
            $requestLocationColumns = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='blood_requests' AND COLUMN_NAME IN ('city','barangay','latitude','longitude')");
            if ((int) $requestLocationColumns->fetchColumn() !== 4) clinic_redirect('Apply database_sql/post_location_coordinates_migration.sql before publishing map locations.', 'error', 'requests');
            if (!$requestId && ($_POST['represented_person_permission'] ?? '') !== '1') clinic_redirect('Confirm that the patient or their authorized representative gave permission.', 'error', 'requests');
            if (!$requestId) {
                $requestLimit = blife_system_setting_int($pdo, 'request_active_limit', 0, 0, 50);
                if ($requestLimit > 0) {
                    $active = $pdo->prepare("SELECT COUNT(*) FROM blood_requests br WHERE br.requester_id=:user_id AND br.status='open' AND br.needed_by>=CURDATE() AND " . blife_request_expiration_sql($pdo, 'br'));
                    $active->execute([':user_id'=>$userId]);
                    if ((int)$active->fetchColumn() >= $requestLimit) clinic_redirect('Your facility has reached the active blood request limit.', 'error', 'requests');
                }
                $permissionColumn = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='blood_requests' AND COLUMN_NAME='representation_authorized_at'");
                $permissionColumn->execute();
                if (!(int)$permissionColumn->fetchColumn()) clinic_redirect('Run database_sql/clinic_represented_posts_migration.sql before publishing represented requests.', 'error', 'requests');
            }
            if ($requestId) {
                $accepted = $pdo->prepare("SELECT COUNT(*) FROM request_responses WHERE request_id=:id AND status='accepted'");
                $accepted->execute([':id'=>$requestId]);
                if ((int)$accepted->fetchColumn() > 0) clinic_redirect('Requests with an accepted response cannot be edited. Update the request status instead.', 'error', 'requests');
                $update = $pdo->prepare("UPDATE blood_requests SET blood_type=:blood_type,units=:units,hospital=:hospital,location=:location,city=:city,barangay=:barangay,latitude=:latitude,longitude=:longitude,needed_by=:needed_by,urgency=:urgency,details=:details WHERE id=:id AND requester_id=:user_id AND status='open'");
                $update->execute([':blood_type'=>$bloodType,':units'=>$units,':hospital'=>$hospital,':location'=>$location,':city'=>$postLocation['city'],':barangay'=>$postLocation['barangay'],':latitude'=>$postLocation['latitude'],':longitude'=>$postLocation['longitude'],':needed_by'=>$neededBy,':urgency'=>$urgency,':details'=>$details,':id'=>$requestId,':user_id'=>$userId]);
                $exists = $pdo->prepare("SELECT 1 FROM blood_requests WHERE id=:id AND requester_id=:user_id"); $exists->execute([':id'=>$requestId,':user_id'=>$userId]); if (!$exists->fetchColumn()) clinic_redirect('Only your open requests can be edited.', 'error', 'requests');
            } else {
                $insert = $pdo->prepare("INSERT INTO blood_requests (requester_id,blood_type,units,hospital,location,city,barangay,latitude,longitude,needed_by,urgency,details,representation_authorized_at) VALUES (:requester_id,:blood_type,:units,:hospital,:location,:city,:barangay,:latitude,:longitude,:needed_by,:urgency,:details,NOW())");
                $insert->execute([':requester_id'=>$userId,':blood_type'=>$bloodType,':units'=>$units,':hospital'=>$hospital,':location'=>$location,':city'=>$postLocation['city'],':barangay'=>$postLocation['barangay'],':latitude'=>$postLocation['latitude'],':longitude'=>$postLocation['longitude'],':needed_by'=>$neededBy,':urgency'=>$urgency,':details'=>$details]);
            }
            clinic_redirect($requestId ? 'Blood request updated.' : 'Blood request published.', 'success', 'requests');

        case 'clinic_offer_create':
        case 'clinic_offer_edit':
            $postId = $action === 'clinic_offer_edit' ? filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT) : null;
            if ($action === 'clinic_offer_edit' && !$postId) clinic_redirect('Choose a valid donation offer to edit.', 'error', 'donation-offers');
            $content = trim($_POST['content'] ?? '');
            $bloodType = $_POST['donation_blood_type'] ?? '';
            $postLocation = blife_validate_post_location($_POST['donation_province'] ?? '', $_POST['donation_city'] ?? '', $_POST['donation_barangay'] ?? '', $_POST['donation_latitude'] ?? '', $_POST['donation_longitude'] ?? '', require __DIR__ . '/../config/philippine_provinces.php');
            $location = $postLocation ? $postLocation['city'] . ', ' . $postLocation['province'] : '';
            $availableDateValue = $_POST['donation_available_date'] ?? '';
            $availableTimeValue = $_POST['donation_available_time'] ?? '';
            if ($content === '' || strlen($content)>1000 || !in_array($bloodType,['A+','A-','B+','B-','AB+','AB-','O+','O-'],true) || !$postLocation) clinic_redirect('Review the offer and choose a valid map point in the Philippines.', 'error', 'donation-offers');
            if (!$postId && ($_POST['represented_person_permission'] ?? '') !== '1') clinic_redirect('Confirm that the potential donor gave permission for this offer.', 'error', 'donation-offers');
            $availableDate = null;
            if ($availableDateValue !== '') { $availableDate = DateTime::createFromFormat('!Y-m-d', $availableDateValue); if (!$availableDate || $availableDate->format('Y-m-d') !== $availableDateValue || $availableDateValue < date('Y-m-d')) clinic_redirect('Choose a valid availability date today or later.', 'error', 'donation-offers'); }
            $availableTime = null;
            if ($availableTimeValue !== '') { $availableTime = DateTime::createFromFormat('!H:i', $availableTimeValue); if (!$availableTime || $availableTime->format('H:i') !== $availableTimeValue) clinic_redirect('Choose a valid availability time.', 'error', 'donation-offers'); }
            $donationColumnStmt = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='community_posts'");
            $donationColumnStmt->execute();
            $donationColumns = array_fill_keys($donationColumnStmt->fetchAll(PDO::FETCH_COLUMN), true);
            foreach (['donation_blood_type','donation_location','donation_available_date','representation_authorized_at'] as $column) if (empty($donationColumns[$column])) clinic_redirect('Run the donation offer and clinic representation migrations before publishing.', 'error', 'donation-offers');
            foreach (['donation_province','donation_city','donation_barangay','donation_latitude','donation_longitude'] as $column) if (empty($donationColumns[$column])) clinic_redirect('Apply database_sql/post_location_coordinates_migration.sql before publishing map locations.', 'error', 'donation-offers');
            if ($postId) {
                $owned = $pdo->prepare("SELECT 1 FROM community_posts WHERE id=:id AND user_id=:user_id AND post_type='donation' AND COALESCE(donation_status,'available')<>'completed'");
                if (empty($donationColumns['donation_status'])) $owned = $pdo->prepare("SELECT 1 FROM community_posts WHERE id=:id AND user_id=:user_id AND post_type='donation'");
                $owned->execute([':id'=>$postId,':user_id'=>$userId]);
                if (!$owned->fetchColumn()) clinic_redirect('Only your non-completed donation offers can be edited.', 'error', 'donation-offers');
                $timeSql = !empty($donationColumns['donation_available_time']) ? ',donation_available_time=:available_time' : '';
                $update = $pdo->prepare("UPDATE community_posts SET content=:content,donation_blood_type=:blood_type,donation_location=:location,donation_available_date=:available_date,donation_province=:province,donation_city=:city,donation_barangay=:barangay,donation_latitude=:latitude,donation_longitude=:longitude{$timeSql} WHERE id=:id AND user_id=:user_id AND post_type='donation'");
                $values = [':content'=>$content,':blood_type'=>$bloodType,':location'=>$location,':available_date'=>$availableDate ? $availableDate->format('Y-m-d') : null,':province'=>$postLocation['province'],':city'=>$postLocation['city'],':barangay'=>$postLocation['barangay'],':latitude'=>$postLocation['latitude'],':longitude'=>$postLocation['longitude'],':id'=>$postId,':user_id'=>$userId];
                if (!empty($donationColumns['donation_available_time'])) $values[':available_time'] = $availableTime ? $availableTime->format('H:i:s') : null;
                $update->execute($values);
                clinic_redirect('Donation offer updated.', 'success', 'donation-offers');
            }
            $offerLimit = blife_system_setting_int($pdo, 'offer_active_limit', 0, 0, 50);
            if ($offerLimit > 0) {
                $statusCondition = !empty($donationColumns['donation_status']) ? "COALESCE(donation_status,'available')='available' AND " : '';
                $activeOffers = $pdo->prepare("SELECT COUNT(*) FROM community_posts cp WHERE cp.user_id=:user_id AND cp.post_type='donation' AND {$statusCondition}(cp.donation_available_date IS NULL OR cp.donation_available_date>=CURDATE()) AND " . blife_offer_expiration_sql($pdo, 'cp'));
                $activeOffers->execute([':user_id'=>$userId]);
                if ((int)$activeOffers->fetchColumn() >= $offerLimit) clinic_redirect('Your facility has reached the active donation offer limit.', 'error', 'donation-offers');
            }
            $timeColumn = !empty($donationColumns['donation_available_time']) ? ',donation_available_time' : '';
            $timeValue = !empty($donationColumns['donation_available_time']) ? ',:available_time' : '';
            $insert = $pdo->prepare("INSERT INTO community_posts (user_id,post_type,content,event_date,donation_blood_type,donation_location,donation_available_date,donation_province,donation_city,donation_barangay,donation_latitude,donation_longitude,representation_authorized_at{$timeColumn}) VALUES (:user_id,'donation',:content,NULL,:blood_type,:location,:available_date,:province,:city,:barangay,:latitude,:longitude,NOW(){$timeValue})");
            $insertValues = [':user_id'=>$userId,':content'=>$content,':blood_type'=>$bloodType,':location'=>$location,':available_date'=>$availableDate ? $availableDate->format('Y-m-d') : null,':province'=>$postLocation['province'],':city'=>$postLocation['city'],':barangay'=>$postLocation['barangay'],':latitude'=>$postLocation['latitude'],':longitude'=>$postLocation['longitude']];
            if (!empty($donationColumns['donation_available_time'])) $insertValues[':available_time'] = $availableTime ? $availableTime->format('H:i:s') : null;
            $insert->execute($insertValues);
            clinic_redirect('Donation offer published.', 'success', 'donation-offers');

        case 'clinic_offer_status':
            $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
            $status = $_POST['status'] ?? '';
            if (!$postId || !in_array($status,['available','unavailable','completed'],true)) clinic_redirect('Choose a valid donation offer status.', 'error', 'donation-offers');
            $statusColumn = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='community_posts' AND COLUMN_NAME='donation_status'");
            $statusColumn->execute();
            if (!(int)$statusColumn->fetchColumn()) clinic_redirect('Run database_sql/donation_offer_status_migration.sql to manage offer status.', 'error', 'donation-offers');
            $completedColumn = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='community_posts' AND COLUMN_NAME='donation_completed_at'");
            $completedColumn->execute();
            $completionAvailable = (int)$completedColumn->fetchColumn() > 0;
            $ownedOffer = $pdo->prepare("SELECT 1 FROM community_posts WHERE id=:id AND user_id=:user_id AND post_type='donation'");
            $ownedOffer->execute([':id'=>$postId,':user_id'=>$userId]);
            if (!$ownedOffer->fetchColumn()) clinic_redirect('That donation offer is not yours.', 'error', 'donation-offers');
            $completionSql = $completionAvailable ? ',donation_completed_at=IF(:status_check=\'completed\',COALESCE(donation_completed_at,NOW()),NULL)' : '';
            $update = $pdo->prepare("UPDATE community_posts SET donation_status=:status{$completionSql} WHERE id=:id AND user_id=:user_id AND post_type='donation'");
            $values = [':status'=>$status,':id'=>$postId,':user_id'=>$userId];
            if ($completionAvailable) $values[':status_check'] = $status;
            $update->execute($values);
            clinic_redirect('Donation offer status updated.', 'success', 'donation-offers');

        case 'clinic_request_status':
            $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT); $status = $_POST['status'] ?? '';
            if (!$requestId || !in_array($status,['fulfilled','cancelled'],true)) clinic_redirect('Choose a valid status.', 'error', 'requests');
            $statusUpdate = $pdo->prepare("UPDATE blood_requests SET status=:status WHERE id=:id AND requester_id=:requester_id AND status='open'");
            $statusUpdate->execute([':status'=>$status,':id'=>$requestId,':requester_id'=>$userId]);
            if (!$statusUpdate->rowCount()) clinic_redirect('Only your open requests can change status.', 'error', 'requests');
            clinic_redirect('Request status updated.', 'success', 'requests');

        case 'clinic_request_delete':
            $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$requestId) clinic_redirect('Choose a valid request to delete.', 'error', 'requests');
            $ownedRequest = $pdo->prepare('SELECT id FROM blood_requests WHERE id=:id AND requester_id=:owner');
            $ownedRequest->execute([':id'=>$requestId, ':owner'=>$userId]);
            if (!$ownedRequest->fetchColumn()) clinic_redirect('That request is not managed by your facility.', 'error', 'requests');
            $responseCount = $pdo->prepare('SELECT COUNT(*) FROM request_responses WHERE request_id=:id');
            $responseCount->execute([':id'=>$requestId]);
            if ((int)$responseCount->fetchColumn() > 0) clinic_redirect('This request has responses, so it cannot be deleted. Update its status to close it.', 'error', 'requests');
            $pdo->prepare('DELETE FROM blood_requests WHERE id=:id AND requester_id=:owner')->execute([':id'=>$requestId, ':owner'=>$userId]);
            clinic_redirect('Blood request deleted.', 'success', 'requests');

        case 'clinic_event_create':
        case 'clinic_event_edit':
            $eventColumns = ['event_date','event_title','event_time','organizer','venue','event_city','public_contact','event_status'];
            $eventColumnStmt = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='community_posts' AND COLUMN_NAME IN ('event_date','event_title','event_time','organizer','venue','event_city','public_contact','event_status')");
            $eventColumnStmt->execute();
            if (count($eventColumnStmt->fetchAll(PDO::FETCH_COLUMN)) !== count($eventColumns)) clinic_redirect('Apply database_sql/blife_admin_modules_migration.sql before managing donation events.', 'error', 'events');
            $postId = $action === 'clinic_event_edit' ? filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT) : 0;
            if ($action === 'clinic_event_edit' && !$postId) clinic_redirect('Choose a valid event to edit.', 'error', 'events');
            $title = trim($_POST['event_title'] ?? '');
            $content = trim($_POST['content'] ?? '');
            $organizer = trim($_POST['organizer'] ?? '');
            $eventDate = $_POST['event_date'] ?? '';
            $eventTime = trim($_POST['event_time'] ?? '');
            $venue = trim($_POST['venue'] ?? '');
            $city = trim($_POST['event_city'] ?? '');
            $contact = trim($_POST['public_contact'] ?? '');
            $status = $_POST['event_status'] ?? '';
            $validDate = DateTime::createFromFormat('!Y-m-d', $eventDate);
            if ($title === '' || strlen($title) > 160 || $content === '' || strlen($content) > 1000 || !$validDate || $validDate->format('Y-m-d') !== $eventDate || !in_array($status, ['published','draft','cancelled','completed'], true) || strlen($organizer) > 160 || strlen($venue) > 180 || strlen($city) > 120 || strlen($contact) > 180) clinic_redirect('Review the event title, description, date, status, and field lengths.', 'error', 'events');
            if ($eventTime !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $eventTime)) clinic_redirect('Enter a valid event time.', 'error', 'events');
            if ($postId) {
                $ownedEvent = $pdo->prepare("SELECT id FROM community_posts WHERE id=:id AND user_id=:owner AND post_type='event'");
                $ownedEvent->execute([':id'=>$postId, ':owner'=>$userId]);
                if (!$ownedEvent->fetchColumn()) clinic_redirect('That event is not managed by your facility.', 'error', 'events');
                $updateEvent = $pdo->prepare("UPDATE community_posts SET event_title=:title,content=:content,event_date=:event_date,event_time=:event_time,organizer=:organizer,venue=:venue,event_city=:city,public_contact=:contact,event_status=:status WHERE id=:id AND user_id=:owner AND post_type='event'");
                $updateEvent->execute([':title'=>$title,':content'=>$content,':event_date'=>$eventDate,':event_time'=>$eventTime !== '' ? $eventTime : null,':organizer'=>$organizer,':venue'=>$venue,':city'=>$city,':contact'=>$contact,':status'=>$status,':id'=>$postId,':owner'=>$userId]);
                clinic_redirect('Donation event updated.', 'success', 'events');
            }
            $insertEvent = $pdo->prepare("INSERT INTO community_posts (user_id,post_type,content,event_date,event_title,event_time,organizer,venue,event_city,public_contact,event_status) VALUES (:owner,'event',:content,:event_date,:title,:event_time,:organizer,:venue,:city,:contact,:status)");
            $insertEvent->execute([':owner'=>$userId,':content'=>$content,':event_date'=>$eventDate,':title'=>$title,':event_time'=>$eventTime !== '' ? $eventTime : null,':organizer'=>$organizer,':venue'=>$venue,':city'=>$city,':contact'=>$contact,':status'=>$status]);
            clinic_redirect('Donation event published.', 'success', 'events');

        case 'clinic_event_status':
            $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
            $status = $_POST['status'] ?? '';
            if (!$postId || !in_array($status, ['published','draft','cancelled','completed'], true)) clinic_redirect('Choose a valid event status.', 'error', 'events');
            $statusColumn = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='community_posts' AND COLUMN_NAME='event_status'");
            $statusColumn->execute();
            if (!(int)$statusColumn->fetchColumn()) clinic_redirect('Apply database_sql/blife_admin_modules_migration.sql before updating events.', 'error', 'events');
            $ownedEvent = $pdo->prepare("SELECT id FROM community_posts WHERE id=:id AND user_id=:owner AND post_type='event'");
            $ownedEvent->execute([':id'=>$postId, ':owner'=>$userId]);
            if (!$ownedEvent->fetchColumn()) clinic_redirect('That event is not managed by your facility.', 'error', 'events');
            $pdo->prepare("UPDATE community_posts SET event_status=:status WHERE id=:id AND user_id=:owner AND post_type='event'")->execute([':status'=>$status,':id'=>$postId,':owner'=>$userId]);
            clinic_redirect('Donation event status updated.', 'success', 'events');

        case 'clinic_offer_delete':
            $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$postId) clinic_redirect('Choose a valid donation offer to delete.', 'error', 'donation-offers');
            $offerStatusColumn = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='community_posts' AND COLUMN_NAME='donation_status'");
            $offerStatusColumn->execute();
            $statusSelect = (int)$offerStatusColumn->fetchColumn() > 0 ? "COALESCE(donation_status,'available')" : "'available'";
            $ownedOffer = $pdo->prepare("SELECT id,{$statusSelect} FROM community_posts WHERE id=:id AND user_id=:owner AND post_type='donation'");
            $ownedOffer->execute([':id'=>$postId, ':owner'=>$userId]);
            $offerStatus = $ownedOffer->fetch(PDO::FETCH_NUM);
            if (!$offerStatus) clinic_redirect('That donation offer is not managed by your facility.', 'error', 'donation-offers');
            if ($offerStatus[1] === 'completed') clinic_redirect('Completed offers are retained as donation records.', 'error', 'donation-offers');
            $messageTable = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='donation_offer_messages'");
            $messageTable->execute();
            if ((int)$messageTable->fetchColumn() > 0) {
                $messageCount = $pdo->prepare('SELECT COUNT(*) FROM donation_offer_messages WHERE post_id=:id');
                $messageCount->execute([':id'=>$postId]);
                if ((int)$messageCount->fetchColumn() > 0) clinic_redirect('This offer has conversation history, so it cannot be deleted. Mark it unavailable instead.', 'error', 'donation-offers');
            }
            $pdo->prepare("DELETE FROM community_posts WHERE id=:id AND user_id=:owner AND post_type='donation'")->execute([':id'=>$postId, ':owner'=>$userId]);
            clinic_redirect('Donation offer deleted.', 'success', 'donation-offers');

        case 'clinic_profile_update':
            $contact = trim($_POST['contact_number'] ?? ''); $officialEmail = trim($_POST['official_email'] ?? ''); $representative = trim($_POST['authorized_representative'] ?? ''); $description = trim($_POST['description'] ?? '');
            if ($contact === '' || strlen($contact)>30 || !filter_var($officialEmail,FILTER_VALIDATE_EMAIL) || strlen($officialEmail)>255 || $representative === '' || strlen($representative)>160 || strlen($description)>1000) clinic_redirect('Enter valid contact and representative details.', 'error', 'profile');
            $profileUpdate = $pdo->prepare('UPDATE clinic_profiles SET contact_number=:contact,official_email=:email,authorized_representative=:representative,description=:description WHERE user_id=:user_id');
            $profileUpdate->execute([':contact'=>$contact,':email'=>$officialEmail,':representative'=>$representative,':description'=>$description,':user_id'=>$userId]);
            $pdo->prepare('UPDATE uinfo SET phone=:phone WHERE id=:id AND role=\'clinic\'')->execute([':phone'=>$contact,':id'=>$userId]);
            clinic_redirect('Clinic contact profile updated.', 'success', 'profile');

        case 'clinic_account_security':
            $email = strtolower(trim($_POST['email'] ?? ''));
            $current = $_POST['current_password'] ?? '';
            $new = $_POST['new_password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) clinic_redirect('Enter a valid email address.', 'error', 'settings');
            $pdo->beginTransaction();
            $account = $pdo->prepare("SELECT email,password,must_change_password FROM uinfo WHERE id=:id AND role='clinic' LIMIT 1 FOR UPDATE");
            $account->execute([':id' => $userId]);
            $saved = $account->fetch();
            if (!$saved || !password_verify($current, $saved['password'])) {
                $pdo->rollBack();
                clinic_redirect('Current password did not match.', 'error', 'settings');
            }
            $emailChanged = strcasecmp($email, (string)$saved['email']) !== 0;
            $passwordChanged = $new !== '' || $confirm !== '';
            if (!$emailChanged && !$passwordChanged) {
                $pdo->rollBack();
                clinic_redirect('Change your email or enter a new password before saving.', 'error', 'settings');
            }
            if ((int)$saved['must_change_password'] === 1 && !$passwordChanged) {
                $pdo->rollBack();
                clinic_redirect('Change your temporary password to continue.', 'error', 'settings');
            }
            if ($passwordChanged && (strlen($new) < 12 || strlen($new) > 200 || $new !== $confirm)) {
                $pdo->rollBack();
                clinic_redirect('New passwords must match and contain at least 12 characters.', 'error', 'settings');
            }
            if ($emailChanged) {
                $duplicate = $pdo->prepare('SELECT id FROM uinfo WHERE email=:email AND id<>:id LIMIT 1');
                $duplicate->execute([':email' => $email, ':id' => $userId]);
                if ($duplicate->fetchColumn()) {
                    $pdo->rollBack();
                    clinic_redirect('That email address is already in use.', 'error', 'settings');
                }
            }
            if ($emailChanged && $passwordChanged) {
                $pdo->prepare("UPDATE uinfo SET email=:email,password=:password,must_change_password=0 WHERE id=:id AND role='clinic'")->execute([':email' => $email, ':password' => password_hash($new, PASSWORD_DEFAULT), ':id' => $userId]);
            } elseif ($emailChanged) {
                $pdo->prepare("UPDATE uinfo SET email=:email WHERE id=:id AND role='clinic'")->execute([':email' => $email, ':id' => $userId]);
            } else {
                $pdo->prepare("UPDATE uinfo SET password=:password,must_change_password=0 WHERE id=:id AND role='clinic'")->execute([':password' => password_hash($new, PASSWORD_DEFAULT), ':id' => $userId]);
            }
            $pdo->commit();
            if ($emailChanged) $_SESSION['email'] = $email;
            if ($passwordChanged) $_SESSION['must_change_password'] = 0;
            clinic_redirect('Account & Security updated successfully.', 'success', (int)$saved['must_change_password'] === 1 ? 'overview' : 'settings');

        case 'clinic_password_change':
            $current = $_POST['current_password'] ?? ''; $new = $_POST['new_password'] ?? ''; $confirm = $_POST['confirm_password'] ?? '';
            if (strlen($new)<12 || $new !== $confirm) clinic_redirect('New passwords must match and contain at least 12 characters.', 'error', 'settings');
            $account = $pdo->prepare("SELECT password FROM uinfo WHERE id=:id AND role='clinic'"); $account->execute([':id'=>$userId]); $hash=$account->fetchColumn();
            if (!$hash || !password_verify($current,$hash)) clinic_redirect('Current password did not match.', 'error', 'settings');
            $pdo->prepare("UPDATE uinfo SET password=:password,must_change_password=0 WHERE id=:id AND role='clinic'")->execute([':password'=>password_hash($new,PASSWORD_DEFAULT),':id'=>$userId]);
            $_SESSION['must_change_password']=0;
            clinic_redirect('Password updated successfully.', 'success', 'overview');

        default:
            clinic_redirect('Choose a valid clinic action.', 'error');
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    clinic_redirect('Unable to complete that action. Check the database migrations and try again.', 'error', $action === 'clinic_account_security' ? 'settings' : 'overview');
}
