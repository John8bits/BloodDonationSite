<?php
session_start();
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/platform_settings.php';
$siteSettings = blife_public_settings();
$loggedIn = is_logged_in();
$fromMemberSettings = $loggedIn && !is_admin() && !is_clinic() && ($_GET['return'] ?? '') === 'member-settings';
$backHref = $fromMemberSettings ? 'dashboard/dashboard.php?page=settings#settings-management' : ($loggedIn ? role_home_path() : 'index.php');
$backLabel = $fromMemberSettings ? 'Back to Settings & Privacy' : ($loggedIn ? 'Back to dashboard' : 'BLife PH home');
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Terms &amp; Conditions · BLife PH</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/landing.css">
    <link rel="stylesheet" href="assets/page-splash.css?v=<?= (int) filemtime(__DIR__ . '/assets/page-splash.css') ?>">
    <script src="assets/page-splash.js?v=<?= (int) filemtime(__DIR__ . '/assets/page-splash.js') ?>"></script>
</head>
<body class="legal-page blife-page-splash-pending">
<?php $pageSplashAssetPrefix = ''; require __DIR__ . '/includes/page_splash.php'; ?>
<main class="legal-page-card container">
    <a class="legal-back-link" href="<?= htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') ?>">← <?= htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8') ?></a>
    <h1>Terms &amp; Conditions</h1>
    <?php if (trim((string) ($siteSettings['terms_conditions'] ?? '')) !== ''): ?><article class="legal-content"><p class="legal-updated">Effective date: <?= htmlspecialchars(blife_setting_date($siteSettings, 'terms_conditions'), ENT_QUOTES, 'UTF-8') ?></p><div><?= nl2br(htmlspecialchars($siteSettings['terms_conditions'], ENT_QUOTES, 'UTF-8')) ?></div></article><?php else: require __DIR__ . '/includes/terms_content.php'; endif; ?>
</main></body></html>
