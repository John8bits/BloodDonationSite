<?php

session_start();
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/config/auth.php";

$isAjaxRegistration = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
function finish_registration(bool $success, array $errors = []): void
{
    global $isAjaxRegistration;
    if ($isAjaxRegistration) {
        unset($_SESSION['register_errors'], $_SESSION['register_old']);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        http_response_code($success ? 200 : 422);
        echo json_encode(['success' => $success, 'errors' => $errors]);
    } else {
        header('Location: ' . ($success ? 'login.php?registered=1' : 'register.php'));
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: register.php");
    exit;
}

if (
    !isset($_POST['csrf_token']) ||
    !isset($_SESSION['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    $_SESSION['register_errors'] = ['general' => 'Invalid request.'];
    finish_registration(false, $_SESSION['register_errors']);
}

$email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
$confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
$bloodType = is_string($_POST['blood_type'] ?? null) ? trim($_POST['blood_type']) : '';
$acceptedTerms = ($_POST['accept_terms'] ?? '') === '1';

$_SESSION['register_old'] = [
    'email' => $email,
    'blood_type' => $bloodType
];

$errors = [];

if ($email === '') {
    $errors['email'] = 'Email address is required.';
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Please enter a valid email address.';
} elseif (strlen($email) > 255) {
    $errors['email'] = 'Email address is too long.';
}

if ($password === '') {
    $errors['password'] = 'Password is required.';
} elseif (strlen($password) < 8) {
    $errors['password'] = 'Password must be at least 8 characters.';
} elseif (!preg_match('/[A-Z]/', $password)) {
    $errors['password'] = 'Password needs at least one uppercase letter.';
} //elseif (!preg_match('/[a-z]/', $password)) {
//     $errors['password'] = 'Password needs at least one lowercase letter.';
//}
elseif (!preg_match('/[0-9]/', $password)) {
    $errors['password'] = 'Password needs at least one number.';
}

if ($confirmPassword === '') {
    $errors['confirm_password'] = 'Please confirm your password.';
} elseif ($password !== $confirmPassword) {
    $errors['confirm_password'] = 'Passwords do not match.';
}

if (!in_array($bloodType, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) {
    $errors['blood_type'] = 'Please select your blood type.';
}
if (!$acceptedTerms) {
    $errors['accept_terms'] = 'Please accept the Terms and Conditions.';
}

if (!empty($errors)) {
    $_SESSION['register_errors'] = $errors;
    finish_registration(false, $errors);
}

try {
    $pdo = (new Database())->getConnection();

    $stmt = $pdo->prepare("SELECT id FROM uinfo WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);

    if ($stmt->fetch()) {
        $_SESSION['register_errors'] = ['email' => 'This email address is already registered.'];
        finish_registration(false, $_SESSION['register_errors']);
    }

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        "INSERT INTO uinfo (fname, lname, email, btype, phone, password, role)
         VALUES (:fname, :lname, :email, :btype, :phone, :password, 'user')"
    );

    $stmt->execute([
        ':fname' => '',
        ':lname' => '',
        ':email' => $email,
        ':btype' => $bloodType,
        ':phone' => '',
        ':password' => $hashedPassword
    ]);

    unset($_SESSION['register_old']);
    unset($_SESSION['register_errors']);

    finish_registration(true);
} catch (PDOException $e) {
    error_log($e->getMessage());

    $_SESSION['register_errors'] = [
        'general' => 'Something went wrong while creating your account.'
    ];

    finish_registration(false, $_SESSION['register_errors']);
}
