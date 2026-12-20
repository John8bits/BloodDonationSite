<?php
session_start();
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/platform_settings.php';
$siteSettings = blife_public_settings();
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Privacy Policy · BLife PH</title>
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
    <a class="legal-back-link" href="index.php">← BLife PH home</a>
    <h1>Privacy Policy</h1>
    <?php if (trim((string) ($siteSettings['privacy_policy'] ?? '')) !== ''): ?><article class="legal-content"><p class="legal-updated">Effective date: <?= htmlspecialchars(blife_setting_date($siteSettings, 'privacy_policy'), ENT_QUOTES, 'UTF-8') ?></p><div><?= nl2br(htmlspecialchars($siteSettings['privacy_policy'], ENT_QUOTES, 'UTF-8')) ?></div></article><?php else: require __DIR__ . '/includes/privacy_policy_content.php'; endif; ?>
    <nav class="legal-page-nav" aria-label="Legal documents"><a href="terms.php">Terms &amp; Conditions</a><a href="register.php">Create an account</a><a href="login.php">Sign in</a></nav>
</main></body></html>
