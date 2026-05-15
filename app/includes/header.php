<?php
if (!defined('APP_SECURE')) {
    exit('Direct access denied.');
}

$pageTitle = $pageTitle ?? APP_NAME;
$user = $user ?? currentUser();
$isLoggedIn = isLoggedIn();

$publicOnlineCount = function_exists('getBoostedOnlineUsersCount')
    ? getBoostedOnlineUsersCount()
    : 200;

$isAdmin = $isLoggedIn && !empty($user) && (int)($user['is_admin'] ?? 0) === 1;
$isPro = $isLoggedIn && !empty($user) && (int)($user['is_pro'] ?? 0) === 1;

$fullName = $isLoggedIn && !empty($user['full_name'])
    ? $user['full_name']
    : 'Guest';

$country = $isLoggedIn && !empty($user['country'])
    ? $user['country']
    : 'Not set';

$membershipLabel = $isPro ? 'Pro Member' : 'Free Member';

$firstNameInitial = 'U';

if ($isLoggedIn && !empty($fullName)) {
    $nameParts = preg_split('/\s+/', trim($fullName));
    $firstNameInitial = strtoupper(substr($nameParts[0] ?? 'U', 0, 1));
}

/*
|--------------------------------------------------------------------------
| Profile Photo Detection
|--------------------------------------------------------------------------
*/
$profilePhoto = '';

if ($isLoggedIn && !empty($user)) {
    $possiblePhotoFields = [
        'profile_photo',
        'photo',
        'avatar',
        'profile_image'
    ];

    foreach ($possiblePhotoFields as $field) {
        if (!empty($user[$field])) {
            $profilePhoto = trim((string)$user[$field]);
            break;
        }
    }
}

$profilePhotoUrl = '';

if ($profilePhoto !== '') {
    if (str_starts_with($profilePhoto, 'http://') || str_starts_with($profilePhoto, 'https://')) {
        $profilePhotoUrl = $profilePhoto;
    } else {
        $profilePhotoUrl = publicUrl(ltrim($profilePhoto, '/'));
    }
}

$partnershipBalance = $isLoggedIn
    ? (float)($user['partnership_balance'] ?? 0)
    : 0;

$offerBalance = $isLoggedIn
    ? (float)($user['offer_balance'] ?? 0)
    : 0;

function headerMoney($amount, $currency = 'USD') {
    $amount = (float)$amount;
    $currency = strtoupper(trim((string)$currency));

    $symbols = [
        'USD' => '$',
        'NGN' => '₦',
        'GBP' => '£',
        'CAD' => 'C$',
        'GHS' => '₵',
        'KES' => 'KSh ',
        'ZAR' => 'R',
        'SEK' => 'SEK ',
        'EUR' => '€',
        'AUD' => 'A$',
        'NZD' => 'NZ$',
        'MXN' => 'MXN ',
        'BRL' => 'R$',
        'INR' => '₹',
        'PHP' => '₱',
        'AED' => 'AED ',
        'SAR' => 'SAR ',
        'QAR' => 'QAR '
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

$headerPartnershipCurrency = 'USD';
$headerOfferCurrency = 'USD';

if ($isLoggedIn && !empty($user)) {
    $headerPartnershipCurrency = strtoupper(trim((string)($user['partnership_balance_currency'] ?? 'USD')));
    $headerOfferCurrency = strtoupper(trim((string)($user['offer_balance_currency'] ?? 'USD')));
}

if ($headerPartnershipCurrency === '') {
    $headerPartnershipCurrency = 'USD';
}

if ($headerOfferCurrency === '') {
    $headerOfferCurrency = 'USD';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>

        <link rel="icon" type="image/x-icon" href="/jobulance/public/assets/favicon/favicon.ico">

        <link rel="icon" type="image/png" sizes="32x32"
        href="/jobulance/public/assets/favicon/favicon-32x32.png">

        <link rel="icon" type="image/png" sizes="16x16"
        href="/jobulance/public/assets/favicon/favicon-16x16.png">

        <link rel="apple-touch-icon"
        href="/jobulance/public/assets/favicon/apple-touch-icon.png">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= safe($pageTitle) ?> - <?= APP_NAME ?></title>

    <link rel="stylesheet" href="<?= safe(assetUrl('css/main.css')) ?>">

    <?php if (!empty($extraCss)): ?>
        <?php foreach ($extraCss as $css): ?>
            <?php
                $cssPath = ltrim((string)$css, '/');

                if (str_starts_with($cssPath, 'assets/')) {
                    $cssUrl = publicUrl($cssPath);
                } else {
                    $cssUrl = assetUrl($cssPath);
                }
            ?>
            <link rel="stylesheet" href="<?= safe($cssUrl) ?>">
        <?php endforeach; ?>
    <?php endif; ?>

<style>
    body.jobulance-mobile-menu-open {
        overflow: hidden !important;
        height: 100vh !important;
    }

    .app-header {
        position: sticky;
        top: 0;
        z-index: 10000;
        overflow: visible !important;
    }

    .jobulance-mobile-panel {
        display: none !important;
    }

    @media (max-width: 900px) {
        .jobulance-mobile-panel {
            position: fixed !important;
            left: 14px !important;
            right: 14px !important;
            top: var(--mobile-menu-top, 100px) !important;
            bottom: 14px !important;
            width: auto !important;
            height: auto !important;
            max-height: none !important;
            min-height: 0 !important;
            overflow-y: auto !important;
            overflow-x: hidden !important;
            -webkit-overflow-scrolling: touch !important;
            overscroll-behavior: contain !important;
            z-index: 999999 !important;
            padding: 18px !important;
            border-radius: 24px !important;
            background: #ffffff !important;
            border: 1px solid rgba(219, 234, 254, 0.95) !important;
            box-shadow: 0 24px 70px rgba(15, 23, 42, 0.24) !important;
            opacity: 0 !important;
            visibility: hidden !important;
            transform: translateY(-8px) !important;
            pointer-events: none !important;
        }

        .jobulance-mobile-panel.show {
            display: block !important;
            opacity: 1 !important;
            visibility: visible !important;
            transform: translateY(0) !important;
            pointer-events: auto !important;
        }

        .jobulance-mobile-panel a {
            display: block !important;
            width: 100% !important;
            box-sizing: border-box !important;
        }

        .mobile-toggle {
            position: relative;
            z-index: 1000000 !important;
        }

        .header-profile-area {
            position: relative;
            z-index: 1000000 !important;
        }
    }
</style>
</head>
<body>

<header class="topbar app-header" id="jobulanceHeader">
    <div class="container nav app-nav">

        <a href="<?= safe(publicUrl('index.php')) ?>" class="brand brand-image-link" aria-label="Jobulance Home">
            <img
                src="<?= safe(assetUrl('images/logo.png')) ?>"
                alt="Jobulance Logo"
                class="brand-logo-img"
            >

            <img
                src="<?= safe(assetUrl('images/jobulance_name.png')) ?>"
                alt="Jobulance"
                class="brand-name-img"
            >
        </a>

        <?php
        $welcomeBonusClaimed = (int)($user['welcome_bonus_claimed'] ?? 1);
        ?>

        <?php if ($isLoggedIn && $user): ?>
            <div class="header-money-wrap">
                <a href="<?= safe(publicUrl('withdraw.php')) ?>" class="balance-pill header-balance-pill">
                    <span>💰</span>
                    <span>P: <?= safe(headerMoney($partnershipBalance, $headerPartnershipCurrency)) ?></span>
                    <span class="balance-divider">|</span>
                    <span>R: <?= safe(headerMoney($offerBalance, $headerOfferCurrency)) ?></span>
                </a>

                <?php if ($welcomeBonusClaimed === 0): ?>
                    <a href="<?= safe(publicUrl('claim-welcome-bonus.php')) ?>" class="header-bonus-pill">
                        🎁 Claim
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <nav class="desktop-nav grouped-nav" aria-label="Main navigation">

            <div class="nav-dropdown">
                <button type="button" class="nav-drop-btn">
                    Jobs <span>⌄</span>
                </button>

                <div class="nav-drop-menu">
                    <a href="<?= safe(publicUrl('jobs.php')) ?>">Browse Jobs</a>

                    <?php if ($isLoggedIn): ?>
                        <a href="<?= safe(publicUrl('saved-jobs.php')) ?>">Saved Jobs</a>
                        <a href="<?= safe(publicUrl('applied-jobs.php')) ?>">Applied Jobs</a>
                        <a href="<?= safe(publicUrl('job-alerts.php')) ?>">Job Alerts</a>
                    <?php else: ?>
                        <a href="<?= safe(publicUrl('login.php')) ?>">Login to Save Jobs</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="nav-dropdown">
                <button type="button" class="nav-drop-btn">
                    Surveys <span>⌄</span>
                </button>

                <div class="nav-drop-menu">
                    <a href="<?= safe(publicUrl('surveys.php')) ?>">Paid Surveys</a>

                    <?php if ($isLoggedIn): ?>
                        <a href="<?= safe(publicUrl('my-offers.php')) ?>">My Tasks</a>
                    <?php else: ?>
                        <a href="<?= safe(publicUrl('login.php')) ?>">Login to Track Tasks</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="nav-dropdown">
                <button type="button" class="nav-drop-btn">
                    CPA <span>⌄</span>
                </button>

                <div class="nav-drop-menu">
                    <a href="<?= safe(publicUrl('cpa.php')) ?>">CPA Tasks</a>
                    <a href="<?= safe(publicUrl('cpa-guide.php')) ?>">CPA Guide</a>

                    <?php if ($isLoggedIn): ?>
                        <a href="<?= safe(publicUrl('my-offers.php')) ?>">My Tasks</a>
                    <?php else: ?>
                        <a href="<?= safe(publicUrl('login.php')) ?>">Login to Track Tasks</a>
                    <?php endif; ?>
                </div>
            </div>

        </nav>

        <span class="online-pill header-online-pill">
            <i></i>
            <span data-online-count><?= number_format($publicOnlineCount) ?> online</span>
        </span>

        <div class="nav-actions header-profile-area">

            <?php if ($isLoggedIn && $user): ?>

                <div class="profile-dropdown">
                    <button type="button" class="profile-drop-btn" id="profileDropBtn">
                        <span class="avatar-small">
                            <?php if ($profilePhotoUrl !== ''): ?>
                                <img src="<?= safe($profilePhotoUrl) ?>" alt="<?= safe($fullName) ?>">
                            <?php else: ?>
                                <?= safe($firstNameInitial) ?>
                            <?php endif; ?>
                        </span>

                        <span class="profile-name-text"><?= safe($fullName) ?></span>
                        <span class="profile-arrow">⌄</span>
                    </button>

                    <div class="profile-drop-menu" id="profileDropMenu">

                        <div class="profile-drop-head">
                            <span class="avatar-large">
                                <?php if ($profilePhotoUrl !== ''): ?>
                                    <img src="<?= safe($profilePhotoUrl) ?>" alt="<?= safe($fullName) ?>">
                                <?php else: ?>
                                    <?= safe($firstNameInitial) ?>
                                <?php endif; ?>
                            </span>

                            <div>
                                <strong><?= safe($fullName) ?></strong>
                                <small><?= safe($membershipLabel) ?></small>
                            </div>
                        </div>

                        <div class="profile-info-grid">
                            <div>
                                <span>Membership</span>
                                <strong><?= safe($membershipLabel) ?></strong>
                            </div>

                            <div>
                                <span>Country</span>
                                <strong><?= safe($country) ?></strong>
                            </div>
                        </div>

                        <a href="<?= safe(publicUrl('dashboard.php')) ?>">Dashboard</a>
                        <a href="<?= safe(publicUrl('profile.php')) ?>">My Profile</a>

                        <div class="profile-menu-divider"></div>
                        <a href="<?= safe(publicUrl('faq.php')) ?>">FAQ</a>
                        <a href="<?= safe(publicUrl('contact.php')) ?>">Contact Support</a>

                        <?php if ($isLoggedIn): ?>
                            <a href="<?= safe(publicUrl('my-support-tickets.php')) ?>">My Support Tickets</a>
                        <?php endif; ?>
                        <a href="<?= safe(publicUrl('privacy-policy.php')) ?>">Privacy Policy</a>
                        <a href="<?= safe(publicUrl('terms.php')) ?>">Terms of Service</a>
                        <a href="<?= safe(publicUrl('cookies-policy.php')) ?>">Cookies Policy</a>

                        <div class="profile-menu-divider"></div>
                        <a href="<?= safe(publicUrl('my-offers.php')) ?>">My Tasks</a>
                        <a href="<?= safe(publicUrl('cv-builder.php')) ?>">My CV</a>
                        <a href="<?= safe(publicUrl('partners.php')) ?>">Partner / Referrals</a>
                        <a href="<?= safe(publicUrl('withdraw.php')) ?>">Withdraw / Balance</a>

                        <?php if (!$isPro): ?>
                            <a href="<?= safe(publicUrl('pay.php')) ?>">Upgrade to Pro</a>
                        <?php endif; ?>

                        <?php if ($isAdmin): ?>
                            <div class="profile-menu-divider"></div>
                            <a href="<?= safe(publicUrl('admin.php')) ?>">Admin Hub</a>
                            <a href="<?= safe(publicUrl('admin-faqs.php')) ?>">Admin FAQs</a>
                            <a href="<?= safe(publicUrl('admin-support-tickets.php')) ?>">Support Tickets</a>
                            <a href="<?= safe(publicUrl('admin-offer-reviews.php')) ?>">Task Reviews</a>
                            <a href="<?= safe(publicUrl('admin-provider-postbacks.php')) ?>">Provider Postbacks</a>
                            <a href="<?= safe(publicUrl('admin-materials.php')) ?>">Promo Materials</a>
                        <?php endif; ?>

                        <div class="profile-menu-divider"></div>

                        <a href="<?= safe(publicUrl('change-password.php')) ?>">Change Password</a>
                        <a href="<?= safe(publicUrl('logout.php')) ?>" class="logout-link">Logout</a>
                    </div>
                </div>

            <?php else: ?>

                <a href="<?= safe(publicUrl('login.php')) ?>" class="login-link">Login</a>
                <a href="<?= safe(publicUrl('register.php')) ?>" class="primary-pill">Get Started</a>

            <?php endif; ?>

            <button
                class="mobile-toggle"
                id="mobileToggle"
                type="button"
                aria-label="Open menu"
            >
                ☰
            </button>
        </div>

    </div>

    <div class="mobile-menu modern-mobile-menu jobulance-mobile-panel" id="mobileMenu">

        <a href="<?= safe(publicUrl('index.php')) ?>">Home</a>

        <div class="mobile-menu-title">Help</div>
        <a href="<?= safe(publicUrl('faq.php')) ?>">FAQ</a>
        <a href="<?= safe(publicUrl('contact.php')) ?>">Contact Support</a>

        <?php if ($isLoggedIn): ?>
            <a href="<?= safe(publicUrl('my-support-tickets.php')) ?>">My Support Tickets</a>
        <?php endif; ?>

        <div class="mobile-menu-title">Jobs</div>
        <a href="<?= safe(publicUrl('jobs.php')) ?>">Browse Jobs</a>

        <?php if ($isLoggedIn): ?>
            <a href="<?= safe(publicUrl('saved-jobs.php')) ?>">Saved Jobs</a>
            <a href="<?= safe(publicUrl('applied-jobs.php')) ?>">Applied Jobs</a>
            <a href="<?= safe(publicUrl('job-alerts.php')) ?>">Job Alerts</a>
        <?php endif; ?>

        <div class="mobile-menu-title">Surveys</div>
        <a href="<?= safe(publicUrl('surveys.php')) ?>">Paid Surveys</a>

        <div class="mobile-menu-title">CPA</div>
        <a href="<?= safe(publicUrl('cpa.php')) ?>">CPA Tasks</a>
        <a href="<?= safe(publicUrl('cpa-guide.php')) ?>">CPA Guide</a>

        <?php if ($isLoggedIn): ?>
            <div class="mobile-balance-box">
                <strong>Balances</strong>
                <span>
                    P: <?= safe(headerMoney($partnershipBalance, $headerPartnershipCurrency)) ?>
                    |
                    O: <?= safe(headerMoney($offerBalance, $headerOfferCurrency)) ?>
                </span>
            </div>

            <div class="mobile-menu-title">Profile</div>
            <a href="<?= safe(publicUrl('dashboard.php')) ?>">Dashboard</a>
            <a href="<?= safe(publicUrl('partners.php')) ?>">Partner / Referrals</a>
            <a href="<?= safe(publicUrl('profile.php')) ?>">My Profile</a>
            <a href="<?= safe(publicUrl('my-offers.php')) ?>">My Tasks</a>
            <a href="<?= safe(publicUrl('cv-builder.php')) ?>">My CV</a>
            <a href="<?= safe(publicUrl('withdraw.php')) ?>">Withdraw / Balance</a>

            <?php if (!$isPro): ?>
                <a href="<?= safe(publicUrl('pay.php')) ?>">Upgrade to Pro</a>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
                <div class="mobile-menu-title">Admin</div>
                <a href="<?= safe(publicUrl('admin.php')) ?>">Admin Hub</a>
                <a href="<?= safe(publicUrl('admin-faqs.php')) ?>">Admin FAQs</a>
                <a href="<?= safe(publicUrl('admin-support-tickets.php')) ?>">Support Tickets</a>
                <a href="<?= safe(publicUrl('admin-provider-postbacks.php')) ?>">Provider Postbacks</a>
                <a href="<?= safe(publicUrl('admin-jobs.php')) ?>">Manage Jobs</a>
                <a href="<?= safe(publicUrl('admin-surveys.php')) ?>">Manage Surveys</a>
                <a href="<?= safe(publicUrl('admin-cpa.php')) ?>">Manage CPA</a>
                <a href="<?= safe(publicUrl('admin-offer-reviews.php')) ?>">Task Reviews</a>
                <a href="<?= safe(publicUrl('admin-materials.php')) ?>">Promo Materials</a>
                <a href="<?= safe(publicUrl('admin-withdrawals.php')) ?>">Withdrawals</a>
                <a href="<?= safe(publicUrl('admin-users.php')) ?>">Users</a>
                <a href="<?= safe(publicUrl('admin-analytics.php')) ?>">Analytics</a>
            <?php endif; ?>

            <div class="mobile-menu-title">Legal</div>
            <a href="<?= safe(publicUrl('privacy-policy.php')) ?>">Privacy Policy</a>
            <a href="<?= safe(publicUrl('terms.php')) ?>">Terms of Service</a>
            <a href="<?= safe(publicUrl('cookies-policy.php')) ?>">Cookies Policy</a>

            <a href="<?= safe(publicUrl('change-password.php')) ?>">Change Password</a>
            <a href="<?= safe(publicUrl('logout.php')) ?>" class="mobile-logout-link">Logout</a>

        <?php else: ?>

            <div class="mobile-menu-title">Account</div>
            <a href="<?= safe(publicUrl('login.php')) ?>">Login</a>
            <a href="<?= safe(publicUrl('register.php')) ?>">Create Account</a>

        <?php endif; ?>
    </div>
</header>

<script>
(function () {
    const body = document.body;
    const header = document.getElementById('jobulanceHeader');
    const mobileToggle = document.getElementById('mobileToggle');
    const mobileMenu = document.getElementById('mobileMenu');
    const profileDropBtn = document.getElementById('profileDropBtn');
    const profileDropMenu = document.getElementById('profileDropMenu');

    let mobileMenuOpen = false;

    /*
    |--------------------------------------------------------------------------
    | Prevent old inline onclick conflicts
    |--------------------------------------------------------------------------
    */
    if (mobileToggle) {
        mobileToggle.removeAttribute('onclick');
        mobileToggle.onclick = null;
    }

    /*
    |--------------------------------------------------------------------------
    | Move mobile menu outside the header
    |--------------------------------------------------------------------------
    | This prevents the header from clipping/hiding the menu.
    |--------------------------------------------------------------------------
    */
    if (mobileMenu && mobileMenu.parentElement !== document.body) {
        document.body.appendChild(mobileMenu);
    }

    function getMenuTop() {
        if (!header) {
            return 110;
        }

        const rect = header.getBoundingClientRect();
        return Math.max(rect.bottom + 10, 92);
    }

    function forceMenuStylesOpen() {
        if (!mobileMenu) {
            return;
        }

        const topSpace = getMenuTop();

        mobileMenu.style.setProperty('display', 'block', 'important');
        mobileMenu.style.setProperty('visibility', 'visible', 'important');
        mobileMenu.style.setProperty('opacity', '1', 'important');
        mobileMenu.style.setProperty('pointer-events', 'auto', 'important');

        mobileMenu.style.setProperty('position', 'fixed', 'important');
        mobileMenu.style.setProperty('top', topSpace + 'px', 'important');
        mobileMenu.style.setProperty('left', '14px', 'important');
        mobileMenu.style.setProperty('right', '14px', 'important');
        mobileMenu.style.setProperty('bottom', '14px', 'important');

        mobileMenu.style.setProperty('width', 'auto', 'important');
        mobileMenu.style.setProperty('height', 'auto', 'important');
        mobileMenu.style.setProperty('max-height', 'none', 'important');
        mobileMenu.style.setProperty('min-height', '0', 'important');

        mobileMenu.style.setProperty('overflow-y', 'auto', 'important');
        mobileMenu.style.setProperty('overflow-x', 'hidden', 'important');
        mobileMenu.style.setProperty('-webkit-overflow-scrolling', 'touch', 'important');
        mobileMenu.style.setProperty('overscroll-behavior', 'contain', 'important');

        mobileMenu.style.setProperty('z-index', '2147483647', 'important');
        mobileMenu.style.setProperty('background', '#ffffff', 'important');
        mobileMenu.style.setProperty('border', '1px solid rgba(219,234,254,0.95)', 'important');
        mobileMenu.style.setProperty('border-radius', '24px', 'important');
        mobileMenu.style.setProperty('padding', '18px', 'important');
        mobileMenu.style.setProperty('box-shadow', '0 24px 70px rgba(15,23,42,0.28)', 'important');
        mobileMenu.style.setProperty('transform', 'none', 'important');
        mobileMenu.style.setProperty('clip-path', 'none', 'important');
    }

    function forceMenuStylesClosed() {
        if (!mobileMenu) {
            return;
        }

        mobileMenu.style.setProperty('display', 'none', 'important');
        mobileMenu.style.setProperty('visibility', 'hidden', 'important');
        mobileMenu.style.setProperty('opacity', '0', 'important');
        mobileMenu.style.setProperty('pointer-events', 'none', 'important');
    }

    function lockPageScroll() {
        body.classList.add('jobulance-mobile-menu-open');
        body.style.setProperty('overflow', 'hidden', 'important');
        body.style.setProperty('height', '100vh', 'important');
    }

    function unlockPageScroll() {
        body.classList.remove('jobulance-mobile-menu-open');
        body.style.removeProperty('overflow');
        body.style.removeProperty('height');
    }

    function openMobileMenu() {
        if (!mobileToggle || !mobileMenu) {
            return;
        }

        mobileMenuOpen = true;

        mobileMenu.classList.add('show');
        forceMenuStylesOpen();
        lockPageScroll();

        mobileToggle.innerHTML = '✕';
        mobileToggle.setAttribute('aria-label', 'Close menu');

        if (profileDropMenu) {
            profileDropMenu.classList.remove('show');
        }
    }

    function closeMobileMenu() {
        if (!mobileToggle || !mobileMenu) {
            return;
        }

        mobileMenuOpen = false;

        mobileMenu.classList.remove('show');
        forceMenuStylesClosed();
        unlockPageScroll();

        mobileToggle.innerHTML = '☰';
        mobileToggle.setAttribute('aria-label', 'Open menu');
    }

    function toggleMobileMenu(event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();

            if (typeof event.stopImmediatePropagation === 'function') {
                event.stopImmediatePropagation();
            }
        }

        if (mobileMenuOpen) {
            closeMobileMenu();
        } else {
            openMobileMenu();
        }

        return false;
    }

    if (mobileToggle) {
        mobileToggle.addEventListener('click', toggleMobileMenu, true);
    }

    if (mobileMenu) {
        mobileMenu.addEventListener('click', function (event) {
            event.stopPropagation();
        });

        mobileMenu.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                closeMobileMenu();
            });
        });
    }

    if (profileDropBtn && profileDropMenu) {
        profileDropBtn.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();

            if (mobileMenuOpen) {
                closeMobileMenu();
            }

            profileDropMenu.classList.toggle('show');
        });

        profileDropMenu.addEventListener('click', function (event) {
            event.stopPropagation();
        });
    }

    document.addEventListener('click', function (event) {
        if (
            mobileMenuOpen &&
            mobileMenu &&
            mobileToggle &&
            !mobileMenu.contains(event.target) &&
            !mobileToggle.contains(event.target)
        ) {
            closeMobileMenu();
        }

        if (
            profileDropMenu &&
            profileDropBtn &&
            !profileDropMenu.contains(event.target) &&
            !profileDropBtn.contains(event.target)
        ) {
            profileDropMenu.classList.remove('show');
        }
    });

    window.addEventListener('resize', function () {
        if (mobileMenuOpen) {
            forceMenuStylesOpen();
        }

        if (window.innerWidth > 1100) {
            closeMobileMenu();
        }
    });

    window.addEventListener('orientationchange', function () {
        setTimeout(function () {
            if (mobileMenuOpen) {
                forceMenuStylesOpen();
            }
        }, 250);
    });

    closeMobileMenu();

    window.closeJobulanceMobileMenu = closeMobileMenu;
})();
</script>