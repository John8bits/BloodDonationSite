<?php
session_start();
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/platform_settings.php';

$siteSettings = blife_public_settings();
$siteName = trim((string) ($siteSettings['platform_name'] ?? '')) ?: 'BLife PH';
$isLoggedIn = is_logged_in();
$dashboardLabel = is_admin() ? 'Admin Panel' : (is_clinic() ? 'Facility Panel' : 'Dashboard');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Public help and support for BLife PH accounts, blood posts, the map, and community safety.">
    <meta name="theme-color" content="#dc2626">
    <title>Help &amp; Support | <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" href="images/blood-drop.png" type="image/png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/landing.css">
</head>
<body class="public-help-page">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <header class="site-header" id="siteHeader">
        <div class="container nav-shell">
            <a class="brand" href="index.php" aria-label="<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> home">
                <img class="brand-logo" src="images/BlifePH_no_bg.png" alt="<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>" width="70" height="70">
            </a>
            <button class="menu-toggle" id="menuToggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="mainNavigation">
                <span></span><span></span><span></span>
            </button>
            <nav class="main-nav" id="mainNavigation" aria-label="Main navigation">
                <div class="nav-links">
                    <a class="nav-link" href="index.php#home">Home</a>
                    <a class="nav-link" href="index.php#features">Features</a>
                    <a class="nav-link" href="index.php#how-it-works">How It Works</a>
                    <a class="nav-link" href="index.php#about">About Us</a>
                    <a class="nav-link" href="index.php#contact">Contact</a>
                </div>
                <div class="nav-actions">
                    <?php if ($isLoggedIn): ?>
                        <a class="btn btn-quiet" href="<?= htmlspecialchars(role_home_path(), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($dashboardLabel, ENT_QUOTES, 'UTF-8') ?></a>
                    <?php else: ?>
                        <a class="btn btn-quiet nav-signin-link" href="index.php?auth=signin">Sign In</a>
                        <a class="btn btn-primary btn-small" href="index.php?auth=register">Get Started <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </div>
            </nav>
        </div>
    </header>

    <main id="main-content">
        <section class="public-help-section" aria-labelledby="public-help-title">
            <div class="container public-help-inner">
                <span class="section-kicker">Contact &amp; Support</span>
                <h1 id="public-help-title">Help &amp; Support</h1>
                <p class="public-help-lead">Find answers about using BLife PH and connecting with the community safely.</p>

                <div class="public-help-topics">
                    <section class="public-help-topic">
                        <h2>Account registration and sign-in</h2>
                        <p>Choose Get Started on the landing page to create a member account. Once registered, choose Sign In to access your dashboard. Posting and messaging require an account.</p>
                    </section>
                    <section class="public-help-topic">
                        <h2>Password recovery</h2>
                        <p>Choose Forgot Password in the Sign In form. Enter your registered email address, then use the verification code sent to that address to create a new password. Check your spam folder if you do not see the email.</p>
                    </section>
                    <section class="public-help-topic">
                        <h2>Blood requests and donation offers</h2>
                        <p>Signed-in members can publish blood requests or donation offers from their dashboard and manage their own posts. A posted offer does not confirm that a donor is medically eligible or available.</p>
                    </section>
                    <section class="public-help-topic">
                        <h2>Finding nearby donors and requesters</h2>
                        <p>Save your location in your profile to discover active posts near you. Blood type matching highlights potential connections; a healthcare professional must confirm compatibility and donation eligibility.</p>
                    </section>
                    <section class="public-help-topic">
                        <h2>Using the Blood Donation Map</h2>
                        <p>Open the map from your dashboard to browse published blood requests and available donation offers. Use its filters and map markers to view relevant posts. Public map locations are approximate.</p>
                    </section>
                    <section class="public-help-topic">
                        <h2>Community safety and reporting</h2>
                        <p>Use the Report action on a suspicious or misleading community post. Avoid sharing private contact details in public posts. For urgent blood needs or medical concerns, contact a hospital or authorized blood bank directly.</p>
                    </section>
                </div>

                <nav class="contact-links public-help-actions" aria-label="More help">
                    <!-- <a href="index.php#faq">Browse FAQs</a> -->
                    <a href="index.php#contact"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to Contact</a>
                </nav>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container footer-grid">
            <div class="footer-brand">
                <a class="brand" href="index.php" aria-label="<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> home">
                    <img class="brand-logo" src="images/BlifePH_no_bg.png" alt="<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>" width="70" height="70">
                </a>
                <p>BLife PH connects people with blood requests and potential donors. It does not verify availability or eligibility or replace medical care.</p>
            </div>
            <div class="footer-column">
                <h2>Explore</h2>
                <a href="index.php#features">Features</a>
                <a href="index.php#how-it-works">How It Works</a>
                <a href="index.php#about">About Us</a>
                <a href="index.php#contact">Contact</a>
            </div>
            <div class="footer-column">
                <h2>Support</h2>
                <a href="help.php">Help &amp; Support</a>
                <a href="index.php#faq">FAQs</a>
            </div>
            <div class="footer-column footer-legal">
                <h2>Policies</h2>
                <a href="privacy.php">Privacy Policy</a>
                <a href="terms.php">Terms &amp; Conditions</a>
            </div>
        </div>
        <div class="container footer-bottom"><span>&copy; <?= date('Y') ?> <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>. All rights reserved.</span></div>
    </footer>
    <script src="assets/landing.js" defer></script>
</body>
</html>
