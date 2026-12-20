<?php
session_start();
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/platform_settings.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$siteSettings = blife_public_settings();
$siteName = trim((string) ($siteSettings['platform_name'] ?? '')) ?: 'BLife PH';
$siteDescription = trim((string) ($siteSettings['platform_info'] ?? '')) ?: 'A community platform for blood requests, donation offers, and connection.';

$isLoggedIn = is_logged_in();
$isAdmin = is_admin();
$isClinic = is_clinic();
$homeLink = role_home_path();
$memberHome = 'dashboard/dashboard.php';
$clinicHome = 'clinic/dashboard.php';
$adminHome = 'admin/dashboard.php';
$requestHref = !$isLoggedIn
    ? '#signinDialog'
    : ($isAdmin ? $adminHome . '?page=requests' : ($isClinic ? $clinicHome . '?page=requests' : $memberHome . '?page=blood-requests'));
$offerHref = !$isLoggedIn
    ? '#registerDialog'
    : ($isAdmin ? $homeLink : ($isClinic ? $clinicHome . '?page=donation-offers' : $memberHome . '?page=donation-offers'));
$mapHref = !$isLoggedIn
    ? '#signinDialog'
    : ($isAdmin ? $homeLink : ($isClinic ? $clinicHome . '?page=blood-map' : $memberHome . '?page=blood-map'));
$dashboardLabel = $isAdmin ? 'Admin Panel' : ($isClinic ? 'Facility Panel' : 'Dashboard');

function landing_icon(string $name, string $class = ''): string
{
    $icons = [
        'drop' => '<path d="M12 3.2c-2.7 3.6-6.6 7.6-6.6 11.8a6.6 6.6 0 0 0 13.2 0c0-4.2-3.9-8.2-6.6-11.8Z"/><path d="M9.1 15.3a3.2 3.2 0 0 0 3.2 3.2"/>',
        'offer' => '<path d="M7.2 14.8c1.1-.9 2.1-1.4 3.2-1.4h3.1a1.7 1.7 0 0 1 0 3.4h-3"/><path d="m7.1 14.9 2.1 2.3c.8.9 1.9 1.3 3.1 1.3h4.5a2.1 2.1 0 0 0 1.4-.5l3-2.5a1.8 1.8 0 0 0-2.2-2.8l-2.2 1.5"/><path d="M2.8 13.4h4.1v7H2.8zM14 3.2a4 4 0 0 0-5.7 0L7.2 4.3 6.1 3.2a4 4 0 0 0-5.7 5.7l1.1 1.1 5.7 5.7 5.7-5.7 1.1-1.1A4 4 0 0 0 14 3.2Z" transform="translate(5 0) scale(.8)"/>',
        'map' => '<path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3V6Z"/><path d="M9 3v15m6-12v15"/><path d="M12 8.5a2.4 2.4 0 1 0 0 4.8c1.3 0 2.4-1.1 2.4-2.4S13.3 8.5 12 8.5Z"/>',
        'community' => '<path d="M4 5.5h16v11H9l-5 3v-14Z"/><path d="M8 9h8m-8 4h5"/>',
        'message' => '<path d="M4 5.5h16v11H9l-5 3v-14Z"/><path d="M8 9h8m-8 4h5"/><path d="M7 2.5h13"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-13 4h2m4 0h2m-8 3h2"/>',
        'user' => '<circle cx="12" cy="8" r="3.5"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/><path d="M19 5v6m-3-3h6"/>',
        'clipboard' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2.8h6V4m-7 6h8m-8 4h8m-8 4h5"/>',
        'shield' => '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/>',
        'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'plus' => '<path d="M12 5v14m-7-7h14"/>',
        'heart' => '<path d="M20.8 8.8c0 5.1-8.8 10-8.8 10s-8.8-4.9-8.8-10a4.6 4.6 0 0 1 8.8-1.9 4.6 4.6 0 0 1 8.8 1.9Z"/>',
        'hospital' => '<path d="M3 21h18M5 21V7h14v14M9 7V3h6v4m-7 5h2m4 0h2m-8 4h2m4 0h2m-4-5v4m-2-2h4"/>',
    ];
    $body = $icons[$name] ?? $icons['heart'];
    $classAttr = $class !== '' ? ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"' : '';
    return '<svg' . $classAttr . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
}

$features = [
    ['drop', 'Blood Requests', 'Publish a request or browse active requests by blood type, urgency, and location.'],
    ['offer', 'Donation Offers', 'Share your willingness and availability to help someone in the community.'],
    ['map', 'Blood Donation Map', 'Explore active requests and available offers through the location-based map.'],
    ['community', 'Community Feed', 'Share updates, awareness posts, and donation event announcements.'],
    ['message', 'Private Messaging', 'Continue conversations connected to accepted requests and offers.'],
    ['calendar', 'Donation Events', 'Discover event announcements shared by members and participating facilities.'],
];
$steps = [
    ['user', 'Create an account', 'Register as a member, then complete the profile details needed to participate.'],
    ['drop', 'Request or offer blood', 'Publish a blood request when help is needed, or share a donation offer.'],
    ['community', 'Connect with the community', 'Explore relevant posts and continue eligible conversations through Messages.'],
    ['shield', 'Coordinate responsibly', 'Confirm availability and next steps with the requester, donor, and qualified healthcare professionals.'],
];
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= htmlspecialchars($siteDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="theme-color" content="#dc2626">
    <script>
        try {
            if (sessionStorage.getItem('blifeLandingSplashSeen') === '1') {
                document.documentElement.classList.add('landing-splash-seen');
            }
        } catch (error) {
            // The splash still works when browser storage is unavailable.
        }
    </script>
    <title><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> | Landing Page</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" href="images/blood-drop.png" type="image/png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/landing.css?v=<?= (int) filemtime(__DIR__ . '/assets/landing.css') ?>">
    <link rel="stylesheet" href="assets/auth-loading.css">
    <noscript><style>body.landing-splash-pending{overflow:auto}body.landing-splash-pending>:not(#landingSplash){visibility:visible}#landingSplash{display:none}</style></noscript>
</head>

<body class="landing-splash-pending">
    <div class="landing-splash" id="landingSplash" role="status" aria-live="polite">
        <div class="landing-splash-content">
            <span class="landing-splash-logo-wrap"><img class="landing-splash-logo" src="images/BlifePH_no_bg.png" alt="" width="150" height="120"></span>
            <strong class="landing-splash-name">BLife PH</strong>
            <p class="landing-splash-message">Loading, please wait...</p>
            <span class="landing-splash-spinner" aria-hidden="true"></span>
        </div>
    </div>
    <a class="skip-link" href="#main-content">Skip to content</a>
    <header class="site-header" id="siteHeader">
        <div class="container nav-shell">
            <a class="brand" href="index.php"
                aria-label="<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> home"><img class="brand-logo"
                    src="images/BlifePH_no_bg.png" alt="<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>"
                    width="70" height="70"></a>
            <button class="menu-toggle" id="menuToggle" type="button" aria-label="Open navigation" aria-expanded="false"
                aria-controls="mainNavigation">
                <span></span><span></span><span></span>
            </button>
            <nav class="main-nav" id="mainNavigation" aria-label="Main navigation">
                <div class="nav-links">
                    <a class="nav-link active" href="#home">Home</a>
                    <a class="nav-link" href="#features">Features</a>
                    <a class="nav-link" href="#how-it-works">How It Works</a>
                    <a class="nav-link" href="#about">About Us</a>
                    <a class="nav-link" href="#contact">Contact</a>
                </div>
                <div class="nav-actions">
                    <?php if ($isLoggedIn): ?>
                        <a class="btn btn-quiet"
                            href="<?= htmlspecialchars($homeLink, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($dashboardLabel, ENT_QUOTES, 'UTF-8') ?></a>
                    <?php else: ?>
                        <a class="btn btn-quiet nav-signin-link" href="login.php" data-auth-open="signin">Sign In</a>
                        <a class="btn btn-primary btn-small" href="register.php" data-auth-open="register">Get Started
                            <?= landing_icon('arrow') ?></a>
                    <?php endif; ?>
                </div>
            </nav>
        </div>
    </header>

    <?php if (trim((string) ($siteSettings['system_announcement'] ?? '')) !== ''): ?>
        <div class="system-announcement" role="status">
            <div class="container"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i>
                <?= nl2br(htmlspecialchars($siteSettings['system_announcement'], ENT_QUOTES, 'UTF-8')) ?></div>
        </div><?php endif; ?>

    <main id="main-content">
        <section class="hero" id="home" aria-labelledby="hero-title">
            <div class="hero-glow hero-glow-one" aria-hidden="true"></div>
            <div class="hero-glow hero-glow-two" aria-hidden="true"></div>
            <div class="container hero-grid">
                <div class="hero-copy reveal">
                    <h1 id="hero-title">Find Blood Requests.<br><span> Discover Donation Offers.</span></h1>
                    <p class="hero-lead"><?= htmlspecialchars($siteDescription, ENT_QUOTES, 'UTF-8') ?></p>
                    <div class="hero-actions">
                        <?php if ($isAdmin): ?>
                            <a class="btn btn-primary btn-large"
                                href="<?= htmlspecialchars($requestHref, ENT_QUOTES, 'UTF-8') ?>">Manage Blood Requests
                                <?= landing_icon('arrow') ?></a>
                            <a class="btn btn-secondary btn-large"
                                href="<?= htmlspecialchars($homeLink, ENT_QUOTES, 'UTF-8') ?>">Open Admin Panel</a>
                        <?php else: ?>
                            <a class="btn btn-primary btn-large"
                                href="<?= htmlspecialchars($requestHref, ENT_QUOTES, 'UTF-8') ?>"<?= !$isLoggedIn ? ' data-auth-open="signin"' : '' ?>>Request Blood</a>
                            <a class="btn btn-secondary btn-large hero-offer-button"
                                href="<?= htmlspecialchars($offerHref, ENT_QUOTES, 'UTF-8') ?>"<?= !$isLoggedIn ? ' data-auth-open="register"' : '' ?>>Offer to Donate</a>
                        <?php endif; ?>
                    </div>
                    <!-- <p class="hero-note"> BLife PH helps people connect; care decisions
                        remain with qualified healthcare professionals.</p> -->
                </div>

            </div>
        </section>

        <section class="section features-section" id="features" aria-labelledby="features-title">
            <div class="container">
                <div class="section-heading reveal"><span class="section-kicker">One platform, shared purpose</span>
                    <h2 id="features-title">Connect and Help</h2>
                </div>
                <div class="feature-grid">
                    <?php foreach ($features as [$icon, $title, $description]): ?>
                        <article class="feature-card reveal"><span class="feature-icon"><?= landing_icon($icon) ?></span>
                            <h3><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h3>
                            <p><?= htmlspecialchars($description, ENT_QUOTES, 'UTF-8') ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
                <!-- <p class="feature-footnote">Some features require sign-in. Events appear when announced by members or
                    participating facilities.</p> -->
            </div>
        </section>

        <section class="section process-section" id="how-it-works" aria-labelledby="process-title">
            <div class="container">
                <div class="section-heading reveal"><span class="section-kicker">Getting started</span>
                    <h2 id="process-title">How BLife PH Works</h2>
                </div>
                <ol class="steps-grid">
                    <?php foreach ($steps as $index => [$icon, $title, $description]): ?>
                        <li class="step-card reveal"><span class="step-count">0<?= $index + 1 ?></span><span
                                class="step-icon"><?= landing_icon($icon) ?></span>
                            <h3><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h3>
                            <p><?= htmlspecialchars($description, ENT_QUOTES, 'UTF-8') ?></p>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <p class="process-note">New members are asked to complete their required
                    profile details after signing in. Donor availability is optional.</p>
            </div>
        </section>

        <section class="section map-section" id="blood-map-preview" aria-labelledby="map-title">
            <div class="container map-grid">
                <div class="map-copy reveal"><span class="section-kicker">Location-based discovery</span>
                    <h2 id="map-title">Explore Blood Posts <span>on the Map</span></h2>
                    <p>Browse active blood requests and donation offers by location.
                    </p><a class="btn btn-primary"
                        href="<?= htmlspecialchars($mapHref, ENT_QUOTES, 'UTF-8') ?>"<?= !$isLoggedIn ? ' data-auth-open="signin"' : '' ?>><?= $isLoggedIn && !$isAdmin ? 'Explore Blood Map' : ($isAdmin ? 'Open Admin Panel' : 'Sign in to Explore') ?>
                        <?= landing_icon('arrow') ?></a>
                </div>
                <div class="map-preview-card reveal">
                    <div class="map-preview-toolbar">Blood Donation Map</div>
                    <div class="map-art" role="img" aria-label="Illustrative map preview with no live post locations">
                        <svg viewBox="0 0 620 360" aria-hidden="true"
                            preserveAspectRatio="xMidYMid slice">
                            <path class="map-waterway"
                                d="M-20 275c85-78 120-45 191-118s118-16 174-72 116 1 168-52 85-36 128-67" />
                            <path class="map-road road-one"
                                d="M-20 70c85 44 128 18 205 82s118 76 184 38 135 25 271 92" />
                            <path class="map-road road-two" d="M92-20c-7 76 24 111 6 167s27 111 87 155 65 48 79 78" />
                            <path class="map-road road-three"
                                d="M414-20c-28 73-14 119 42 162s-6 106 54 153 82 42 117 69" />
                            <path class="map-district"
                                d="M82 36c36-28 68-24 92 6l-4 45c-25 32-62 40-95 21l-19-34 26-38Z" />
                            <path class="map-district" d="M240 146c38-24 73-18 91 14l-7 47c-31 27-68 22-95-7l11-54Z" />
                            <path class="map-district" d="M421 214c35-25 65-18 84 12l-4 42c-29 22-60 19-82-9l2-45Z" />
                        </svg>
                    </div>
                    <div class="map-legend-preview"><span><i class="legend-dot request-dot"></i> Blood
                            request</span><span><i class="legend-dot offer-dot"></i> Donation offer</span></div>
                </div>
            </div>
        </section>

        <section class="section about-section" id="about" aria-labelledby="about-title">
            <div class="container about-grid">
                <div class="about-visual reveal">
                    <img class="about-logo" src="images/BlifePH_no_bg.png" alt="BLife PH" width="250" height="200" loading="lazy">
                </div>
                <div class="about-copy reveal"><span class="section-kicker">About Us</span>
                    <h2 id="about-title">About BLife PH</h2>
                    <p>BLife PH (Blood Life Philippines) is a community-based platform that connects people who need blood with individuals willing to donate. Members can post blood requests, offer donations, and explore nearby blood-related posts and donation events.</p>
                    <p>The platform also allows clinics and blood banks to share blood requests and organize donation activities, helping communities communicate and coordinate more easily.</p>
                </div>
            </div>
        </section>

        <section class="section why-section" id="why-donate" aria-labelledby="why-title">
            <div class="container why-grid">
                <div class="why-copy reveal"><span class="section-kicker">Responsible participation</span>
                    <h2 id="why-title">Why Blood Donation Matters</h2>
                    <p>Voluntary donation supports the blood supply healthcare teams may need. Blood type labels use the
                        ABO system and Rh factor, but medical professionals must assess eligibility and compatibility.
                    </p>
                </div>
                <div class="blood-type-panel reveal">
                    <div class="blood-type-panel-head"><span class="type-icon"><?= landing_icon('drop') ?></span>
                        <div><strong>Blood types</strong><small>ABO and Rh</small></div>
                    </div>
                    <div class="blood-types-list" aria-label="Common blood type labels">
                        <span>A+</span><span>A−</span><span>B+</span><span>B−</span><span>AB+</span><span>AB−</span><span>O+</span><span>O−</span>
                    </div>
                    <p>Eligibility and compatibility are assessed by healthcare professionals.</p>
                </div>
            </div>
        </section>

        <section class="section faq-section" id="faq" aria-labelledby="faq-title">
            <div class="container faq-layout">
                <div class="faq-intro reveal"><span class="section-kicker">Need to know</span>
                    <h2 id="faq-title">Frequently Asked Questions</h2>
                </div>
                <div class="faq-list reveal">
                    <details>
                        <summary>What is BLife PH?</summary>
                        <p>A community platform for blood requests, donation offers, mapped posts, and supported member
                            conversations. Authorized facilities also have a dedicated panel.</p>
                    </details>
                    <details>
                        <summary>How do I request or offer blood?</summary>
                        <p>Register, sign in, and complete the required profile details. Then publish a request or
                            donation offer from your dashboard. Healthcare professionals assess donation eligibility.
                        </p>
                    </details>
                    <details>
                        <summary>Can I find posts near me?</summary>
                        <p>Yes. The Blood Donation Map lets signed-in users search locations and filter active mapped
                            requests and available offers.</p>
                    </details>
                    <details>
                        <summary>Does a matching blood type mean I can donate?</summary>
                        <p>No. A match shows a potential connection. Healthcare professionals must confirm blood
                            compatibility and donor eligibility before a donation.</p>
                    </details>
                    <details>
                        <summary>How do I contact another member?</summary>
                        <p>Use Messages or the conversation link for a supported request or offer.</p>
                    </details>
                    <details>
                        <summary>Does BLife PH collect or distribute blood?</summary>
                        <p>No. BLife PH helps people connect; it does not collect or distribute blood and does not
                            replace medical evaluation or emergency care.</p>
                    </details>
                    <details>
                        <summary>Do I need an account to use BLife PH?</summary>
                        <p>Yes. You need to register and sign in to post blood requests, offer donations, interact with
                            members, and access the Blood Donation Map.</p>
                    </details>
                    <details>
                        <summary>Is BLife PH free to use?</summary>
                        <p>Yes. BLife PH is a community-driven platform that allows members to discover blood requests
                            and donation offers without a platform usage fee.</p>
                    </details>
                    <details>
                        <summary>Can I request a specific blood type?</summary>
                        <p>Yes. When creating a blood request, you can specify the required blood type, number of units,
                            urgency, location, and date needed.</p>
                    </details>
                    <details>
                        <summary>Can I offer to donate blood even if nobody has requested it?</summary>
                        <p>Yes. You can publish a donation offer so people looking for potential donors can discover
                            your availability.</p>
                    </details>
                    <details>
                        <summary>How does BLife PH match blood donors and requesters?</summary>
                        <p>BLife PH helps members discover potential matches based on blood type and location. Matches
                            are informational and do not guarantee donor availability or medical compatibility.</p>
                    </details>
                    <details>
                        <summary>Are blood donors automatically verified by BLife PH?</summary>
                        <p>No. BLife PH does not determine whether someone is medically eligible to donate blood.
                            Authorized healthcare professionals must perform the necessary screening.</p>
                    </details>
                    <details>
                        <summary>Can I edit or cancel my blood request?</summary>
                        <p>Yes. You can manage your existing blood requests, update their information, or cancel them
                            when they are no longer needed.</p>
                    </details>
                    <details>
                        <summary>Can I update my donation availability?</summary>
                        <p>Yes. Members can manage their donation offers and update their availability when their
                            circumstances change.</p>
                    </details>
                    <details>
                        <summary>Does BLife PH show my exact home address?</summary>
                        <p>No. BLife PH is designed to display general location information for discovery rather than
                            exposing members' exact home addresses.</p>
                    </details>
                    <details>
                        <summary>What should I do if I find suspicious or misleading posts?</summary>
                        <p>Use the Report feature to notify the platform administrator. Reported content can be reviewed
                            for possible violations of community guidelines.</p>
                    </details>
                    <details>
                        <summary>Can I save blood requests or donation offers for later?</summary>
                        <p>Yes. The Save feature allows members to keep posts they want to revisit.</p>
                    </details>
                    <details>
                        <summary>Can clinics and blood banks participate in BLife PH?</summary>
                        <p>Yes. Authorized clinics and blood banks have dedicated accounts for sharing blood requests,
                            donation offers, and donation events.</p>
                    </details>
                    <details>
                        <summary>Can I find upcoming blood donation events?</summary>
                        <p>Yes. BLife PH provides information about donation events published by participating clinics
                            and blood banks.</p>
                    </details>
                    <details>
                        <summary>What should I do if I forget my password?</summary>
                        <p>Click Forgot Password on the Sign In form. You can request a verification code through your
                            registered email to reset your password.</p>
                    </details>
                    <details>
                        <summary>Can BLife PH guarantee that I will find blood or a donor?</summary>
                        <p>No. BLife PH helps you discover people who are willing to donate blood and those who are
                            requesting blood, especially in nearby locations. Through the platform, donors and
                            requesters can interact, communicate, and coordinate with each other based on their
                            availability and willingness to help. However, finding an available donor or fulfilling a
                            blood request is not guaranteed.</p>
                    </details>
                </div>
            </div>
        </section>

        <section class="contact-strip" id="contact" aria-labelledby="contact-title">
            <div class="container contact-inner">
                <span class="section-kicker">Contact &amp; Support</span>
                <h2 id="contact-title">Questions about BLife PH?</h2>
                <p class="contact-description">Whether you're requesting blood, offering to donate, or managing your
                    account, helpful information is available.</p>
                <nav class="contact-links" aria-label="Contact and support links">
                    <a href="#faq">Browse FAQs</a>
                    <a href="help.php"></i>Help &amp; Support</a>
                </nav>
                <!-- <p class="contact-reminder"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
                        focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg><span>BLife PH helps donors and requesters discover and communicate with each other. For urgent blood needs or medical concerns, please contact a hospital or authorized blood bank directly.</span></p> -->
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container footer-grid">
            <div class="footer-brand"><a class="brand" href="index.php"
                    aria-label="<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> home"><img class="brand-logo"
                        src="images/BlifePH_no_bg.png" alt="<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>"
                        width="70" height="70"></a>
                <p>BLife PH connects people with blood requests and potential donors. It does not verify availability or
                    eligibility or replace medical care.</p><?php if (!empty($siteSettings['support_email'])): ?>
                    <p><a
                            href="mailto:<?= htmlspecialchars($siteSettings['support_email'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($siteSettings['support_email'], ENT_QUOTES, 'UTF-8') ?></a>
                    </p><?php endif; ?><?php if (!empty($siteSettings['contact_information'])): ?>
                    <p><?= nl2br(htmlspecialchars($siteSettings['contact_information'], ENT_QUOTES, 'UTF-8')) ?></p>
                <?php endif; ?>
            </div>
            <div class="footer-column">
                <h2>Explore</h2><a href="#features">Features</a><a href="#how-it-works">How It Works</a><a
                    href="#about">About Us</a><a href="#healthcare-partners">For Facilities</a><a
                    href="#contact">Contact</a>
            </div>
            <div class="footer-column">
                <h2>Platform</h2><a href="<?= htmlspecialchars($requestHref, ENT_QUOTES, 'UTF-8') ?>">Blood
                    Requests</a><a href="<?= htmlspecialchars($offerHref, ENT_QUOTES, 'UTF-8') ?>">Donation Offers</a><a
                    href="<?= htmlspecialchars($mapHref, ENT_QUOTES, 'UTF-8') ?>">Blood Donation Map</a><a
                    href="#faq">FAQs</a>
            </div>
            <div class="footer-column footer-legal">
                <h2>Policies</h2><a href="privacy.php" data-policy-dialog-open="privacyPolicyDialog">Privacy
                    Policy</a><a href="terms.php" data-policy-dialog-open="termsDialog">Terms &amp; Conditions</a>
            </div>
        </div>
        <div class="container footer-bottom"><span>© <?= date('Y') ?>
                <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>. All rights reserved.</span></div>
    </footer>
    <dialog class="legal-dialog" id="privacyPolicyDialog" aria-labelledby="privacyPolicyDialogTitle">
        <header class="legal-dialog-header">
            <div><span class="section-kicker"><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></span>
                <h2 id="privacyPolicyDialogTitle">Privacy Policy</h2>
            </div><button type="button" class="legal-dialog-close" data-policy-dialog-close
                aria-label="Close Privacy Policy">×</button>
        </header>
        <div class="legal-dialog-body"><?php if (trim((string) ($siteSettings['privacy_policy'] ?? '')) !== ''): ?>
                <article class="legal-content">
                    <p class="legal-updated">Effective date:
                        <?= htmlspecialchars(blife_setting_date($siteSettings, 'privacy_policy'), ENT_QUOTES, 'UTF-8') ?>
                    </p>
                    <div><?= nl2br(htmlspecialchars($siteSettings['privacy_policy'], ENT_QUOTES, 'UTF-8')) ?></div>
                </article><?php else:
            require __DIR__ . '/includes/privacy_policy_content.php'; endif; ?>
        </div>
        <footer class="legal-dialog-footer"><span>Updated
                <?= htmlspecialchars(blife_setting_date($siteSettings, 'privacy_policy'), ENT_QUOTES, 'UTF-8') ?></span><button
                type="button" class="btn btn-primary btn-small" data-policy-dialog-close>Close</button></footer>
    </dialog>
    <dialog class="legal-dialog" id="termsDialog" aria-labelledby="termsDialogTitle">
        <header class="legal-dialog-header">
            <div><span class="section-kicker"><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></span>
                <h2 id="termsDialogTitle">Terms &amp; Conditions</h2>
            </div><button type="button" class="legal-dialog-close" data-policy-dialog-close
                aria-label="Close Terms and Conditions">×</button>
        </header>
        <div class="legal-dialog-body"><?php if (trim((string) ($siteSettings['terms_conditions'] ?? '')) !== ''): ?>
                <article class="legal-content">
                    <p class="legal-updated">Effective date:
                        <?= htmlspecialchars(blife_setting_date($siteSettings, 'terms_conditions'), ENT_QUOTES, 'UTF-8') ?>
                    </p>
                    <div><?= nl2br(htmlspecialchars($siteSettings['terms_conditions'], ENT_QUOTES, 'UTF-8')) ?></div>
                </article><?php else:
            require __DIR__ . '/includes/terms_content.php'; endif; ?>
        </div>
        <footer class="legal-dialog-footer"><span>Updated
                <?= htmlspecialchars(blife_setting_date($siteSettings, 'terms_conditions'), ENT_QUOTES, 'UTF-8') ?></span><button
                type="button" class="btn btn-primary btn-small" data-policy-dialog-close>Close</button></footer>
    </dialog>
    <?php if (!$isLoggedIn): ?>
        <dialog class="auth-dialog" id="signinDialog" aria-labelledby="signinDialogTitle">
            <div class="auth-dialog-shell">
                <header class="auth-dialog-header">
                    <div class="auth-signin-brand"><img src="images/BlifePH_no_bg.png" alt="BLife PH" width="170"
                            height="136"></div>
                    <button type="button" class="auth-dialog-close" data-auth-close
                        aria-label="Close Sign In">&times;</button>
                </header>
                <div class="auth-dialog-body">
                    <h2 id="signinDialogTitle">Sign In</h2>
                    <p class="auth-dialog-intro">Enter your account credentials to continue.</p>
                    <div class="auth-form-message" id="loginMessage" role="alert" aria-live="polite"></div>
                    <form action="login_process.php" method="post" id="loginForm" novalidate>
                        <input type="hidden" name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <div class="auth-field"><label for="login">Email Address</label>
                            <div class="auth-input-with-icon"><svg class="auth-field-icon" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                                    aria-hidden="true">
                                    <rect x="3" y="5" width="18" height="14" rx="2" />
                                    <path d="m4 7 8 6 8-6" />
                                </svg><input id="login" name="login" type="email" autocomplete="username" required
                                    placeholder="Enter your email address"></div>
                        </div>
                        <div class="auth-field-heading"><label for="password">Password</label><a
                                href="#forgotDialog" data-auth-switch="forgot">Forgot Password?</a>
                        </div>
                        <div class="auth-password auth-input-with-icon"><svg class="auth-field-icon" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                                stroke-linejoin="round" aria-hidden="true">
                                <rect x="5" y="10" width="14" height="11" rx="2" />
                                <path d="M8 10V7a4 4 0 0 1 8 0v3" />
                            </svg><input id="password" name="password" type="password" autocomplete="current-password"
                                required placeholder="Enter your password"><button type="button" data-password-toggle
                                data-icon-toggle aria-label="Show password" aria-pressed="false"><svg class="auth-eye-show"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg><svg class="auth-eye-hide" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path
                                        d="M4 4 20 20M10.6 6.1c.5-.1.9-.1 1.4-.1 6 0 9.5 6 9.5 6a15 15 0 0 1-3.4 3.8M6.4 8.2A15 15 0 0 0 2.5 12s3.5 6 9.5 6c1.1 0 2.1-.2 3-.5M10 10a3 3 0 0 0 4 4" />
                                </svg></button></div>
                        <button class="btn btn-primary auth-submit" type="submit" id="loginButton">Sign In <svg
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M4 12h15m-6-6 6 6-6 6" />
                            </svg></button>
                    </form>
                    <p class="auth-dialog-switch">Don't have an account? <a href="register.php"
                            data-auth-switch="register">Register</a></p>
                </div>
            </div>
        </dialog>
        <dialog class="auth-dialog" id="registerDialog" aria-labelledby="registerDialogTitle">
            <div class="auth-dialog-shell">
                <header class="auth-dialog-header">
                    <div class="auth-signin-brand"><img src="images/BlifePH_no_bg.png"
                            alt="<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>" width="170" height="136"></div>
                    <button type="button" class="auth-dialog-close" data-auth-close
                        aria-label="Close Register">&times;</button>
                </header>
                <div class="auth-dialog-body">
                    <h2 id="registerDialogTitle">Create Account</h2>
                    <p class="auth-dialog-intro">Join the BLife PH community.</p>
                    <div class="auth-form-message" id="registerMessage" role="alert" aria-live="polite" hidden></div>
                    <form action="register_process.php" method="post" id="registerForm" novalidate>
                        <input type="hidden" name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <label class="auth-field" for="email"><span>Email Address</span><input id="email" name="email"
                                type="email" maxlength="255" autocomplete="email" required
                                placeholder="Enter your email address"></label>
                        <label class="auth-field" for="blood_type"><span>Blood Type</span><select id="blood_type"
                                name="blood_type" required>
                                <option value="">Select blood type</option>
                                <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bloodType): ?>
                                    <option value="<?= htmlspecialchars($bloodType, ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($bloodType, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                            </select></label>
                        <div class="auth-field"><label for="register_password">Password</label>
                            <div class="auth-password"><input id="register_password" name="password" type="password"
                                    autocomplete="new-password" required placeholder="Create a password"><button
                                    type="button" data-password-toggle data-icon-toggle aria-label="Show password"
                                    aria-pressed="false"><svg class="auth-eye-show" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                                        stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg><svg class="auth-eye-hide" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                                        aria-hidden="true">
                                        <path
                                            d="M4 4 20 20M10.6 6.1c.5-.1.9-.1 1.4-.1 6 0 9.5 6 9.5 6a15 15 0 0 1-3.4 3.8M6.4 8.2A15 15 0 0 0 2.5 12s3.5 6 9.5 6c1.1 0 2.1-.2 3-.5M10 10a3 3 0 0 0 4 4" />
                                    </svg></button></div>
                        </div>
                        <div class="auth-field"><label for="register_confirm_password">Confirm Password</label>
                            <div class="auth-password"><input id="register_confirm_password" name="confirm_password"
                                    type="password" autocomplete="new-password" required
                                    placeholder="Confirm your password"><button type="button" data-password-toggle
                                    data-icon-toggle aria-label="Show password" aria-pressed="false"><svg
                                        class="auth-eye-show" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                                        aria-hidden="true">
                                        <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg><svg class="auth-eye-hide" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                                        aria-hidden="true">
                                        <path
                                            d="M4 4 20 20M10.6 6.1c.5-.1.9-.1 1.4-.1 6 0 9.5 6 9.5 6a15 15 0 0 1-3.4 3.8M6.4 8.2A15 15 0 0 0 2.5 12s3.5 6 9.5 6c1.1 0 2.1-.2 3-.5M10 10a3 3 0 0 0 4 4" />
                                    </svg></button></div>
                        </div>
                        <div class="auth-terms"><input id="modal_accept_terms" type="checkbox" name="accept_terms" value="1"
                                required><span><label for="modal_accept_terms">I agree to the</label> <a href="terms.php"
                                    data-policy-dialog-open="termsDialog">Terms and Conditions</a>.</span></div>
                        <button class="btn btn-primary auth-submit" type="submit" id="registerButton">Register</button>
                    </form>
                    <p class="auth-dialog-switch">Already have an account? <a href="login.php"
                            data-auth-switch="signin">Sign In</a></p>
                </div>
            </div>
        </dialog>
        <dialog class="auth-dialog reset-dialog" id="forgotDialog" aria-labelledby="forgotDialogTitle">
            <div class="auth-dialog-shell">
                <header class="auth-dialog-header"><div class="auth-signin-brand"><img src="images/BlifePH_no_bg.png" alt="BLife PH" width="170" height="136"></div><button type="button" class="auth-dialog-close" data-auth-close aria-label="Close Forgot Password">&times;</button></header>
                <div class="auth-dialog-body">
                    <h2 id="forgotDialogTitle">Forgot Password?</h2>
                    <p class="auth-dialog-intro">Enter your registered email address to receive a verification code.</p>
                    <div class="auth-form-message" id="forgotMessage" role="alert" hidden></div>
                    <form id="forgotForm" action="password_reset_process.php" method="post" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="send">
                        <div class="auth-field"><label for="forgotEmail">Email Address</label><div class="auth-input-with-icon"><svg class="auth-field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg><input id="forgotEmail" name="email" type="email" autocomplete="email" maxlength="255" placeholder="Enter your email address" required></div></div>
                        <button class="btn btn-primary auth-submit" type="submit" id="forgotButton">Send Verification Code</button>
                    </form>
                    <p class="auth-dialog-switch"><a href="#signinDialog" data-auth-switch="signin">&larr; Back to Sign In</a></p>
                    <p class="reset-secondary-help"><?php if (!empty($siteSettings['support_email'])): ?><a href="mailto:<?= htmlspecialchars($siteSettings['support_email'], ENT_QUOTES, 'UTF-8') ?>?subject=BLife%20PH%20account%20recovery">No access to your email? Contact Administrator</a><?php else: ?><?php endif; ?></p>
                </div>
            </div>
        </dialog>
        <dialog class="auth-dialog reset-dialog" id="verifyDialog" aria-labelledby="verifyDialogTitle">
            <div class="auth-dialog-shell">
                <header class="auth-dialog-header"><div class="auth-signin-brand"><img src="images/BlifePH_no_bg.png" alt="BLife PH" width="170" height="136"></div><button type="button" class="auth-dialog-close" data-auth-close aria-label="Close Verify Your Email">&times;</button></header>
                <div class="auth-dialog-body">
                    <h2 id="verifyDialogTitle">Verify Your Email</h2>
                    <p class="auth-dialog-intro">Enter the 6-digit verification code sent to your registered email address.</p>
                    <div class="auth-form-message" id="verifyMessage" role="alert" hidden></div>
                    <form id="verifyForm" action="password_reset_process.php" method="post" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="verify">
                        <div class="reset-otp-row" role="group" aria-label="Six-digit verification code">
                            <?php for ($otpIndex = 1; $otpIndex <= 6; $otpIndex++): ?><input class="reset-otp-digit" type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" autocomplete="<?= $otpIndex === 1 ? 'one-time-code' : 'off' ?>" placeholder="-" aria-label="Verification code digit <?= $otpIndex ?>" required><?php endfor; ?>
                        </div>
                        <p class="reset-countdown" id="otpCountdown" role="timer">Code expires in 05:00</p>
                        <button class="btn btn-primary auth-submit" type="submit" id="verifyButton" disabled>Verify Code</button>
                    </form>
                    <p class="reset-resend">Didn't receive the code? <button type="button" id="resendCodeButton" disabled>Resend</button><span id="resendCooldown" aria-live="polite"></span></p>
                    <p class="auth-dialog-switch"><a href="#signinDialog" data-auth-switch="signin">&larr; Back to Sign In</a></p>
                </div>
            </div>
        </dialog>
        <dialog class="auth-dialog reset-dialog" id="resetDialog" aria-labelledby="resetDialogTitle">
            <div class="auth-dialog-shell">
                <header class="auth-dialog-header"><div class="auth-signin-brand"><img src="images/BlifePH_no_bg.png" alt="BLife PH" width="170" height="136"></div><button type="button" class="auth-dialog-close" data-auth-close aria-label="Close Reset Password">&times;</button></header>
                <div class="auth-dialog-body">
                    <h2 id="resetDialogTitle">Reset Password</h2>
                    <p class="auth-dialog-intro">Create a new password for your BLife PH account.</p>
                    <div class="auth-form-message" id="resetMessage" role="alert" hidden></div>
                    <form id="resetForm" action="password_reset_process.php" method="post" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="reset">
                        <div class="auth-field"><label for="resetPassword">New Password</label><div class="auth-password auth-input-with-icon"><svg class="auth-field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg><input id="resetPassword" name="password" type="password" autocomplete="new-password" placeholder="Enter new password" required><button type="button" data-password-toggle data-icon-toggle aria-label="Show password" aria-pressed="false"><svg class="auth-eye-show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="3"/></svg><svg class="auth-eye-hide" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 4 20 20M10.6 6.1c.5-.1.9-.1 1.4-.1 6 0 9.5 6 9.5 6a15 15 0 0 1-3.4 3.8M6.4 8.2A15 15 0 0 0 2.5 12s3.5 6 9.5 6c1.1 0 2.1-.2 3-.5M10 10a3 3 0 0 0 4 4"/></svg></button></div><small class="reset-field-error" id="resetPasswordError" hidden></small></div>
                        <div class="auth-field"><label for="resetConfirmPassword">Confirm Password</label><div class="auth-password auth-input-with-icon"><svg class="auth-field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg><input id="resetConfirmPassword" name="confirm_password" type="password" autocomplete="new-password" placeholder="Enter confirm password" required><button type="button" data-password-toggle data-icon-toggle aria-label="Show password" aria-pressed="false"><svg class="auth-eye-show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="3"/></svg><svg class="auth-eye-hide" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 4 20 20M10.6 6.1c.5-.1.9-.1 1.4-.1 6 0 9.5 6 9.5 6a15 15 0 0 1-3.4 3.8M6.4 8.2A15 15 0 0 0 2.5 12s3.5 6 9.5 6c1.1 0 2.1-.2 3-.5M10 10a3 3 0 0 0 4 4"/></svg></button></div><small class="reset-field-error" id="resetConfirmError" hidden></small></div>
                        <p class="reset-requirements">At least 8 characters, including uppercase, lowercase, and a number.</p>
                        <button class="btn btn-primary auth-submit" type="submit" id="resetButton">Reset Password</button>
                    </form>
                    <p class="auth-dialog-switch"><a href="#signinDialog" data-auth-switch="signin">&larr; Back to Sign In</a></p>
                </div>
            </div>
        </dialog>
        <script src="assets/auth-loading.js" defer></script>
        <script src="validation/login.js" defer></script>
        <script src="assets/landing-auth.js" defer></script>
        <script src="assets/password-reset.js?v=<?= (int) filemtime(__DIR__ . '/assets/password-reset.js') ?>" defer></script>
    <?php endif; ?>
    <script src="assets/landing.js" defer></script>
    <script>
        (function () {
            'use strict';
            const splash = document.getElementById('landingSplash');
            if (!splash) return;
            if (document.documentElement.classList.contains('landing-splash-seen')) {
                document.body.classList.remove('landing-splash-pending');
                splash.remove();
                return;
            }

            let dismissed = false;
            const shownAt = window.performance.now();
            const minimumVisibleMs = 2000;
            const safetyTimer = window.setTimeout(dismiss, 10000);

            function dismiss() {
                if (dismissed) return;
                dismissed = true;
                window.clearTimeout(safetyTimer);
                try {
                    sessionStorage.setItem('blifeLandingSplashSeen', '1');
                } catch (error) {
                    // Continue revealing the page if browser storage is unavailable.
                }
                document.body.classList.remove('landing-splash-pending');
                splash.classList.add('is-leaving');

                let removed = false;
                function removeSplash() {
                    if (removed) return;
                    removed = true;
                    splash.remove();
                }

                if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    removeSplash();
                } else {
                    splash.addEventListener('transitionend', function (event) {
                        if (event.target === splash && event.propertyName === 'opacity') removeSplash();
                    }, { once: true });
                    window.setTimeout(removeSplash, 450);
                }
            }

            function dismissAfterMinimum() {
                const remaining = Math.max(0, minimumVisibleMs - (window.performance.now() - shownAt));
                window.setTimeout(dismiss, remaining);
            }

            function revealWhenReady() {
                if (typeof splash.getAnimations !== 'function') {
                    dismissAfterMinimum();
                    return;
                }

                const entrance = splash.getAnimations().find(function (animation) {
                    return animation.animationName === 'landing-splash-enter';
                });
                if (entrance && entrance.playState !== 'finished') {
                    entrance.finished.then(dismissAfterMinimum, dismissAfterMinimum);
                } else {
                    dismissAfterMinimum();
                }
            }

            if (document.readyState === 'complete') revealWhenReady();
            else window.addEventListener('load', revealWhenReady, { once: true });
        })();
    </script>
</body>

</html>
