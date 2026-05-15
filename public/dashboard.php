<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

requireLogin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

$pdo = getJobulanceDB();

$pageTitle = 'Dashboard';
$extraCss = ['assets/css/dashboard.css'];

$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);
$onlineCount = getBoostedOnlineUsersCount();

$partnerStatus = trim((string)($user['partner_status'] ?? 'not_partner'));

$partnershipActivated = (
    $partnerStatus === 'active' ||
    (int)($user['partnership_activated'] ?? 0) === 1
);

if ($partnershipActivated) {
    $partnerCtaText = 'Share Partnership Tools';
    $partnerCtaLink = publicUrl('materials.php');
    $partnerCtaClass = 'active';
} elseif ($isPro) {
    $partnerCtaText = 'Activate Partnership';
    $partnerCtaLink = publicUrl('partners.php#activate-partnership');
    $partnerCtaClass = 'activate';
} else {
    $partnerCtaText = 'Become a Partner';
    $partnerCtaLink = publicUrl('partners.php');
    $partnerCtaClass = 'join';
}

$bonusStatus = $_GET['bonus'] ?? '';
$upgradeStatus = $_GET['upgrade'] ?? '';

$partnershipCurrency = strtoupper(trim((string)($user['partnership_balance_currency'] ?? '')));
if ($partnershipCurrency === '') {
    $partnershipCurrency = strtoupper(trim((string)($user['payout_currency'] ?? DEFAULT_CURRENCY)));
}
if ($partnershipCurrency === '') {
    $partnershipCurrency = DEFAULT_CURRENCY;
}

$offerCurrency = strtoupper(trim((string)($user['offer_balance_currency'] ?? '')));
if ($offerCurrency === '') {
    $offerCurrency = DEFAULT_CURRENCY;
}

/*
|--------------------------------------------------------------------------
| Profile Completion
|--------------------------------------------------------------------------
*/
$cvProfile = null;

try {
    $cvStmt = $pdo->prepare("
        SELECT phone, whatsapp, profile_photo, professional_title, is_public
        FROM cv_profiles
        WHERE user_id = ?
        LIMIT 1
    ");
    $cvStmt->execute([(int)$user['id']]);
    $cvProfile = $cvStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
    error_log('Dashboard CV profile completion check error: ' . $e->getMessage());
}

$profileSteps = [];

$profileSteps[] = [
    'label' => 'Country selected',
    'done' => trim((string)($user['country'] ?? '')) !== '' && strtolower(trim((string)($user['country'] ?? ''))) !== 'other',
    'url' => publicUrl('complete-profile.php'),
    'action' => 'Select country'
];

$profileSteps[] = [
    'label' => 'Phone or WhatsApp added',
    'done' => trim((string)($user['phone'] ?? '')) !== '' ||
              trim((string)($user['whatsapp'] ?? '')) !== '' ||
              trim((string)($cvProfile['phone'] ?? '')) !== '' ||
              trim((string)($cvProfile['whatsapp'] ?? '')) !== '',
    'url' => publicUrl('profile.php'),
    'action' => 'Add contact'
];

$profileSteps[] = [
    'label' => 'CV/profile photo added',
    'done' => trim((string)($user['profile_photo'] ?? '')) !== '' ||
              trim((string)($cvProfile['profile_photo'] ?? '')) !== '',
    'url' => publicUrl('cv-builder.php'),
    'action' => 'Add photo'
];

$profileSteps[] = [
    'label' => 'Professional profile started',
    'done' => trim((string)($cvProfile['professional_title'] ?? '')) !== '',
    'url' => publicUrl('cv-builder.php'),
    'action' => 'Build CV'
];

$profileSteps[] = [
    'label' => 'Payout currency ready',
    'done' => $partnershipCurrency !== '' && $offerCurrency !== '',
    'url' => publicUrl('withdraw.php'),
    'action' => 'Check payout'
];

$profileSteps[] = [
    'label' => 'Pro access',
    'done' => $isPro,
    'url' => publicUrl('pay.php'),
    'action' => 'Upgrade'
];

$completedProfileSteps = 0;

foreach ($profileSteps as $step) {
    if (!empty($step['done'])) {
        $completedProfileSteps++;
    }
}

$totalProfileSteps = count($profileSteps);
$profileCompletionPercent = $totalProfileSteps > 0
    ? (int)round(($completedProfileSteps / $totalProfileSteps) * 100)
    : 0;

$nextProfileStep = null;

foreach ($profileSteps as $step) {
    if (empty($step['done'])) {
        $nextProfileStep = $step;
        break;
    }
}

/*
|--------------------------------------------------------------------------
| Dashboard Counts
|--------------------------------------------------------------------------
*/
$savedJobsCount = 0;
$appliedJobsCount = 0;
$totalJobsCount = 0;
$totalSurveysCount = 0;
$totalCpaCount = 0;
$downlineCount = 0;

try {
    $savedCountStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM saved_jobs
        INNER JOIN jobs ON jobs.id = saved_jobs.job_id
        WHERE saved_jobs.user_id = ?
        AND jobs.is_active = 1
        AND (jobs.expires_at IS NULL OR jobs.expires_at > NOW())
    ");
    $savedCountStmt->execute([(int)$user['id']]);
    $savedJobsCount = (int)$savedCountStmt->fetchColumn();
} catch (Throwable $e) {
    error_log('Dashboard saved jobs count error: ' . $e->getMessage());
}

try {
    $appliedCountStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM applied_jobs
        INNER JOIN jobs ON jobs.id = applied_jobs.job_id
        WHERE applied_jobs.user_id = ?
        AND jobs.is_active = 1
        AND (jobs.expires_at IS NULL OR jobs.expires_at > NOW())
    ");
    $appliedCountStmt->execute([(int)$user['id']]);
    $appliedJobsCount = (int)$appliedCountStmt->fetchColumn();
} catch (Throwable $e) {
    error_log('Dashboard applied jobs count error: ' . $e->getMessage());
}

try {
    $totalJobsStmt = $pdo->query("
        SELECT COUNT(*)
        FROM jobs
        WHERE is_active = 1
        AND (expires_at IS NULL OR expires_at > NOW())
    ");
    $totalJobsCount = (int)$totalJobsStmt->fetchColumn();
} catch (Throwable $e) {
    error_log('Dashboard jobs count error: ' . $e->getMessage());
}

try {
    $totalSurveysStmt = $pdo->query("
        SELECT COUNT(*)
        FROM surveys
        WHERE is_active = 1
        AND (expires_at IS NULL OR expires_at > NOW())
    ");
    $totalSurveysCount = (int)$totalSurveysStmt->fetchColumn();
} catch (Throwable $e) {
    error_log('Dashboard surveys count error: ' . $e->getMessage());
}

try {
    $totalCpaStmt = $pdo->query("
        SELECT COUNT(*)
        FROM cpa_offers
        WHERE is_active = 1
        AND (expires_at IS NULL OR expires_at > NOW())
    ");
    $totalCpaCount = (int)$totalCpaStmt->fetchColumn();
} catch (Throwable $e) {
    error_log('Dashboard CPA count error: ' . $e->getMessage());
}

try {
    $downlineStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM users
        WHERE referred_by = ?
    ");
    $downlineStmt->execute([(int)$user['id']]);
    $downlineCount = (int)$downlineStmt->fetchColumn();
} catch (Throwable $e) {
    error_log('Dashboard downline count error: ' . $e->getMessage());
}

$partnerSummaryLabel = $partnershipActivated ? 'Active Partner' : 'Not Active';
$partnerSummarySmall = $partnershipActivated
    ? number_format($downlineCount) . ' downline'
    : 'Become partner';

/*
|--------------------------------------------------------------------------
| Latest Jobs / Mixed Opportunities
|--------------------------------------------------------------------------
*/
$latestJobs = [];

try {
    $latestJobsStmt = $pdo->query("
        SELECT id, title, company, category, country_group, salary, created_at
        FROM jobs
        WHERE is_active = 1
        AND (expires_at IS NULL OR expires_at > NOW())
        ORDER BY created_at DESC
        LIMIT 4
    ");
    $latestJobs = $latestJobsStmt->fetchAll();
} catch (Throwable $e) {
    error_log('Dashboard latest jobs error: ' . $e->getMessage());
}

$mixedOpportunities = [];

$mixedOpportunities[] = [
    'type' => 'Survey Rewards',
    'class' => 'survey',
    'badge' => '✨ Beginner Friendly',
    'title' => 'Survey rewards',
    'description' => 'Explore available survey opportunities and earn from simple online participation.',
    'meta' => 'Surveys • Extra rewards',
    'reward' => number_format($totalSurveysCount) . ' available',
    'url' => publicUrl('surveys.php'),
    'cta' => 'Open Surveys'
];

$mixedOpportunities[] = [
    'type' => 'CPX Surveys',
    'class' => 'survey',
    'badge' => '🔐 Secure Tracking',
    'title' => 'CPX Research surveys',
    'description' => 'Open the CPX Research survey wall and complete available provider surveys with secure Jobulance tracking.',
    'meta' => 'CPX Research • Survey wall',
    'reward' => 'Rewards vary',
    'url' => publicUrl('cpx-surveys.php'),
    'cta' => 'Open CPX'
];

$mixedOpportunities[] = [
    'type' => 'CPA Offer',
    'class' => 'cpa',
    'badge' => '🌍 Remote Friendly',
    'title' => 'CPA offers and guides',
    'description' => 'Discover action-based offers, simple tasks, and guides that help you earn online.',
    'meta' => 'Offers • Tutorials',
    'reward' => number_format($totalCpaCount) . ' available',
    'url' => publicUrl('cpa.php'),
    'cta' => 'Open CPA'
];

foreach ($latestJobs as $job) {
    $mixedOpportunities[] = [
        'type' => 'Remote Job',
        'class' => 'job',
        'badge' => '🟢 Fresh Opportunity',
        'title' => $job['title'] ?? 'Remote job opportunity',
        'description' => ($job['company'] ?? 'Company') . ' is looking for remote-ready talent.',
        'meta' => ($job['category'] ?? 'Remote') . ' • ' . ($job['country_group'] ?? 'Global'),
        'reward' => $job['salary'] ?: 'Salary not stated',
        'url' => publicUrl('job-details.php?id=' . (int)$job['id']),
        'cta' => 'View Job'
    ];
}

$mixedOpportunities = array_slice($mixedOpportunities, 0, 8);

/*
|--------------------------------------------------------------------------
| Small Dashboard Helpers
|--------------------------------------------------------------------------
*/
if (!function_exists('dashboardShortName')) {
    function dashboardShortName($name): string
    {
        $name = trim((string)$name);

        if ($name === '') {
            return 'Jobulance Partner';
        }

        $parts = preg_split('/\s+/', $name);
        $first = ucfirst(strtolower($parts[0] ?? 'Partner'));
        $secondInitial = '';

        if (!empty($parts[1])) {
            $secondInitial = ' ' . strtoupper(substr($parts[1], 0, 1)) . '.';
        }

        return $first . $secondInitial;
    }
}

if (!function_exists('dashboardProExpiryLabel')) {
    function dashboardProExpiryLabel(array $proStatus): string
    {
        if (!empty($proStatus['expires_at'])) {
            return date('M j, Y', strtotime($proStatus['expires_at']));
        }

        return 'Not active';
    }
}

if (!function_exists('dashboardProPlanHint')) {
    function dashboardProPlanHint(array $proStatus): string
    {
        if (empty($proStatus['is_active'])) {
            return 'Free access';
        }

        $daysLeft = $proStatus['days_left'] ?? null;

        if ($daysLeft === null) {
            return 'Pro access active';
        }

        $daysLeft = (int)$daysLeft;

        if ($daysLeft >= 300) {
            return 'Yearly-style access';
        }

        if ($daysLeft >= 60) {
            return 'Quarterly-style access';
        }

        return 'Monthly-style access';
    }
}

$activities = getLatestActivities(8);

$popupActivities = array_map(function ($activity) {
    $secondsAgo = rand(0, 45);

    if ($secondsAgo <= 3) {
        $freshTime = 'Just now';
    } else {
        $freshTime = $secondsAgo . ' secs ago';
    }

    return [
        'icon' => $activity['icon'] ?? '🌍',
        'message' => $activity['message'] ?? 'Someone explored opportunities',
        'time' => $freshTime,
    ];
}, $activities ?? []);
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    /* ======================================================
       Dashboard layout restore / conversion cleanup
    ====================================================== */

    .dashboard-grid-main{
        display:grid !important;
        grid-template-columns:minmax(0, 2fr) minmax(300px, 360px) !important;
        gap:24px !important;
        align-items:start !important;
    }

    .dashboard-grid-main > section,
    .dashboard-grid-main > aside{
        min-width:0 !important;
    }

    .dash-card{
        background:#ffffff;
        border:1px solid rgba(191,219,254,.85);
        border-radius:26px;
        padding:24px;
        box-shadow:0 18px 45px rgba(15,23,42,.06);
        margin-bottom:24px;
        overflow:hidden;
    }

    .dash-card h2{
        margin:0 0 10px;
        color:#0f172a;
        font-size:1.45rem;
        line-height:1.25;
        letter-spacing:-.03em;
    }

    .dash-card p{
        margin:0;
        color:#526784;
        line-height:1.65;
    }

    .dash-card-head{
        display:flex;
        align-items:flex-start;
        justify-content:space-between;
        gap:16px;
        flex-wrap:wrap;
    }

    .small-link-btn{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        padding:10px 16px;
        border-radius:999px;
        background:#1E66F5;
        color:#ffffff !important;
        text-decoration:none;
        font-weight:950;
        white-space:nowrap;
    }

    /* ======================================================
       Dashboard hero
    ====================================================== */

    .dashboard-hero{
        background:linear-gradient(135deg,#ffffff 0%,#f8fbff 100%);
        border:1px solid rgba(191,219,254,.9);
        border-radius:30px;
        padding:34px;
        margin:0 0 24px;
        box-shadow:0 20px 50px rgba(15,23,42,.07);
        overflow:hidden;
    }

    .dashboard-hero-top{
        display:flex;
        align-items:flex-start;
        justify-content:space-between;
        gap:24px;
        margin-bottom:26px;
    }

    .dashboard-hero h1{
        margin:0 0 14px;
        color:#0f172a;
        font-size:clamp(2rem,4vw,4rem);
        line-height:1.05;
        letter-spacing:-.06em;
        font-weight:1000;
    }

    .dashboard-hero p{
        margin:0;
        max-width:780px;
        color:#526784;
        font-size:1.05rem;
        line-height:1.7;
    }

    .hero-status-actions{
        display:flex;
        flex-direction:column;
        align-items:flex-end;
        gap:12px;
        flex:0 0 auto;
    }

    .status-pill{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        padding:12px 18px;
        border-radius:999px;
        background:rgba(30,102,245,.10);
        color:#1E66F5;
        font-weight:950;
        white-space:nowrap;
        border:1px solid rgba(30,102,245,.12);
    }

    .dashboard-stats{
        display:grid;
        grid-template-columns:repeat(4,minmax(0,1fr));
        gap:16px;
    }

    .stat-card{
        padding:18px 20px;
        border-radius:22px;
        background:#ffffff;
        border:1px solid #dbeafe;
        box-shadow:0 12px 26px rgba(15,23,42,.04);
        min-width:0;
    }

    .stat-card-link{
        text-decoration:none;
        color:inherit;
        transition:.2s ease;
    }

    .stat-card-link:hover{
        transform:translateY(-2px);
        box-shadow:0 16px 34px rgba(15,23,42,.08);
        border-color:rgba(30,102,245,.28);
    }

    .stat-card span{
        display:block;
        color:#64748b;
        font-weight:900;
        margin-bottom:10px;
    }

    .stat-card strong{
        display:block;
        color:#020617;
        font-size:1.55rem;
        line-height:1.08;
        font-weight:1000;
        overflow-wrap:anywhere;
    }

    .stat-card small{
        display:block;
        margin-top:8px;
        color:#64748b;
        font-weight:850;
        line-height:1.35;
    }

    .partner-stat-card strong{
        font-size:1.15rem;
        line-height:1.2;
    }

    /* ======================================================
       Activation bonus
    ====================================================== */

    .bonus-card-premium{
        position:relative;
        overflow:hidden;
        padding:0 !important;
        border-radius:28px !important;
        border:1px solid rgba(231,76,60,.18) !important;
        background:
            radial-gradient(circle at 12% 10%, rgba(255,193,7,.24), transparent 32%),
            radial-gradient(circle at 88% 0%, rgba(231,76,60,.18), transparent 34%),
            linear-gradient(135deg,#ffffff 0%,#fff7ed 52%,#f8fbff 100%) !important;
        box-shadow:0 22px 55px rgba(231,76,60,.10) !important;
    }

    .bonus-card-premium::before{
        content:"";
        position:absolute;
        inset:0 0 auto;
        height:5px;
        background:linear-gradient(90deg,#f59e0b,#E74C3C,#1E66F5);
    }

    .bonus-glow{
        position:absolute;
        right:-70px;
        top:-90px;
        width:220px;
        height:220px;
        border-radius:999px;
        background:rgba(231,76,60,.13);
        filter:blur(4px);
        pointer-events:none;
    }

    .bonus-card-inner{
        position:relative;
        z-index:1;
        display:grid;
        grid-template-columns:auto minmax(0,1fr) auto;
        gap:18px;
        align-items:center;
        padding:24px;
    }

    .bonus-icon-wrap{
        width:64px;
        height:64px;
        border-radius:22px;
        display:grid;
        place-items:center;
        background:#ffffff;
        border:1px solid rgba(245,158,11,.28);
        box-shadow:0 14px 34px rgba(245,158,11,.16);
        font-size:2rem;
    }

    .bonus-kicker{
        display:inline-flex;
        width:fit-content;
        align-items:center;
        padding:7px 12px;
        border-radius:999px;
        background:rgba(231,76,60,.09);
        color:#E74C3C;
        font-size:.78rem;
        font-weight:950;
        margin-bottom:10px;
        text-transform:uppercase;
        letter-spacing:.03em;
    }

    .bonus-copy h2{
        margin:0 0 8px;
        font-size:1.55rem;
        line-height:1.15;
        letter-spacing:-.04em;
        color:#0f172a;
    }

    .bonus-copy p{
        margin:0;
        max-width:620px;
        color:#526784;
        line-height:1.65;
        font-weight:750;
    }

    .bonus-btn-premium{
        display:flex;
        flex-direction:column;
        align-items:center;
        justify-content:center;
        min-width:170px;
        padding:15px 22px;
        border-radius:999px;
        text-decoration:none;
        color:#ffffff !important;
        background:linear-gradient(135deg,#E74C3C,#f97316);
        box-shadow:0 16px 34px rgba(231,76,60,.22);
        font-weight:1000;
        text-align:center;
        transition:.2s ease;
    }

    .bonus-btn-premium:hover{
        transform:translateY(-2px);
        box-shadow:0 22px 44px rgba(231,76,60,.28);
    }

    .bonus-btn-premium span{
        display:block;
        font-size:1rem;
    }

    .bonus-btn-premium small{
        display:block;
        margin-top:3px;
        color:rgba(255,255,255,.86);
        font-size:.76rem;
        font-weight:850;
    }

    /* ======================================================
       Compact profile card
    ====================================================== */

    .profile-completion-card{
        position:relative;
        overflow:hidden;
        border:1px solid rgba(30,102,245,.14);
        background:linear-gradient(135deg,#ffffff 0%,#f8fbff 100%);
    }

    .compact-profile-card{
        display:grid;
        grid-template-columns:minmax(0, 1fr) 118px;
        gap:16px;
        align-items:center;
    }

    .compact-profile-copy h2{
        margin:0 0 8px;
    }

    .compact-profile-copy p{
        margin:0;
    }

    .compact-profile-score{
        text-decoration:none;
        width:100%;
        min-width:0;
        height:72px;
        border-radius:22px;
        display:grid;
        place-items:center;
        background:rgba(30,102,245,.10);
        color:#1E66F5;
        font-size:1.35rem;
        font-weight:1000;
        border:1px solid rgba(30,102,245,.16);
        transition:.2s ease;
    }

    .compact-profile-score:hover{
        transform:translateY(-2px);
        background:rgba(30,102,245,.14);
    }

    .profile-progress-track{
        grid-column:1 / -1;
        height:12px;
        border-radius:999px;
        background:#eaf1ff;
        overflow:hidden;
        margin:0;
    }

    .profile-progress-fill{
        height:100%;
        border-radius:999px;
        background:linear-gradient(90deg,#1E66F5,#E74C3C);
    }

    /* ======================================================
       Quick actions
    ====================================================== */

    .quick-grid{
        display:grid !important;
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:14px;
        margin-top:18px;
    }

    .quick-card{
        display:block;
        min-width:0;
        padding:18px;
        border-radius:20px;
        background:#f8fbff;
        border:1px solid #dbeafe;
        text-decoration:none;
        color:#0f172a;
        transition:.2s ease;
    }

    .quick-card:hover{
        transform:translateY(-2px);
        box-shadow:0 16px 32px rgba(15,23,42,.08);
        border-color:rgba(30,102,245,.35);
    }

    .quick-card strong{
        display:block;
        color:#0f172a;
        font-weight:950;
        margin-bottom:8px;
        line-height:1.35;
    }

    .quick-card span{
        display:block;
        color:#526784;
        line-height:1.55;
        font-size:.94rem;
    }

    .more-tools-panel{
        margin-top:16px;
    }

    .more-tools-panel summary{
        cursor:pointer;
        list-style:none;
        display:flex;
        align-items:center;
        justify-content:center;
        padding:13px 16px;
        border-radius:18px;
        background:#f8fbff;
        border:1px solid #dbeafe;
        color:#1E66F5;
        font-weight:950;
    }

    .more-tools-panel summary::-webkit-details-marker{
        display:none;
    }

    .more-tools-panel summary::after{
        content:"⌄";
        margin-left:8px;
        font-weight:1000;
    }

    .more-tools-panel[open] summary::after{
        content:"⌃";
    }

    .more-quick-grid{
        margin-top:14px;
    }

    /* ======================================================
       Opportunities / latest jobs
    ====================================================== */

    .mixed-opportunity-grid{
        display:grid !important;
        grid-template-columns:repeat(2,minmax(240px,1fr)) !important;
        gap:16px !important;
        margin-top:18px !important;
    }

    .opportunity-card{
        position:relative;
        display:flex;
        flex-direction:column;
        gap:12px;
        min-height:230px;
        padding:22px;
        border-radius:26px;
        text-decoration:none;
        color:#0f172a;
        background:#ffffff;
        border:1px solid rgba(219,234,254,.95);
        box-shadow:0 16px 40px rgba(15,23,42,.07);
        overflow:hidden;
        transition:.25s ease;
    }

    .opportunity-card::before{
        content:"";
        position:absolute;
        inset:0 0 auto;
        height:5px;
        background:linear-gradient(90deg,#1E66F5,#E74C3C);
        opacity:.9;
    }

    .opportunity-card:hover{
        transform:translateY(-4px);
        box-shadow:0 24px 55px rgba(15,23,42,.12);
    }

    .opportunity-card.survey::before{
        background:linear-gradient(90deg,#f59e0b,#f97316);
    }

    .opportunity-card.cpa::before{
        background:linear-gradient(90deg,#E74C3C,#fb7185);
    }

    .opportunity-card.job::before{
        background:linear-gradient(90deg,#1E66F5,#06b6d4);
    }

    .opportunity-card-top{
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:10px;
        min-width:0 !important;
    }

    .opportunity-type{
        width:fit-content;
        display:inline-flex;
        align-items:center;
        padding:7px 12px;
        border-radius:999px;
        font-size:.75rem;
        font-weight:950;
        text-transform:uppercase;
        letter-spacing:.02em;
        white-space:normal !important;
        text-align:center;
    }

    .opportunity-card.survey .opportunity-type{
        background:rgba(245,158,11,.13);
        color:#92400e;
    }

    .opportunity-card.cpa .opportunity-type{
        background:rgba(231,76,60,.10);
        color:#E74C3C;
    }

    .opportunity-card.job .opportunity-type{
        background:rgba(30,102,245,.10);
        color:#1E66F5;
    }

    .opportunity-soft-badge{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        padding:7px 11px;
        border-radius:999px;
        background:rgba(30,102,245,.08);
        color:#1E66F5;
        font-size:.75rem;
        font-weight:900;
        white-space:normal !important;
        text-align:center;
    }

    .opportunity-card h3{
        margin:0;
        font-size:1.28rem;
        line-height:1.25;
        letter-spacing:-.03em;
    }

    .opportunity-desc{
        margin:0;
        color:#64748b;
        line-height:1.65;
    }

    .opportunity-meta{
        color:#64748b;
        font-weight:750;
        margin-top:auto;
    }

    .opportunity-bottom{
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:12px;
        padding-top:8px;
    }

    .opportunity-reward{
        color:#0f172a;
        font-weight:950;
    }

    .opportunity-cta{
        color:#1E66F5;
        font-weight:950;
        white-space:nowrap;
    }

    .mini-job-list{
        display:grid;
        gap:12px;
        margin-top:16px;
    }

    .mini-job{
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:14px;
        padding:14px;
        border-radius:18px;
        background:#f8fbff;
        border:1px solid #dbeafe;
        text-decoration:none;
        color:#0f172a;
    }

    .mini-job strong{
        display:block;
        color:#0f172a;
        font-weight:950;
        margin-bottom:4px;
    }

    .mini-job span,
    .mini-job small{
        color:#526784;
        font-weight:800;
    }

    .empty-mini{
        padding:16px;
        border-radius:18px;
        background:#f8fbff;
        border:1px dashed #dbeafe;
        color:#64748b;
        font-weight:850;
    }

    /* ======================================================
       Sidebar
    ====================================================== */

    .summary-list{
        display:grid !important;
        gap:12px !important;
    }

    .summary-list > div:not(.account-pro-clean){
        display:flex !important;
        align-items:center !important;
        justify-content:space-between !important;
        gap:12px !important;
        min-width:0 !important;
        padding:14px 16px !important;
        border-radius:18px !important;
        background:#f8fbff !important;
        border:1px solid #dbeafe !important;
    }

    .summary-list > div:not(.account-pro-clean) span{
        color:#64748b;
        font-weight:900;
    }

    .summary-list > div:not(.account-pro-clean) strong{
        color:#020617;
        font-weight:1000;
        text-align:right;
        overflow-wrap:anywhere;
    }

    .summary-action-btn{
        display:flex !important;
        align-items:center !important;
        justify-content:center !important;
        width:100% !important;
        padding:14px 16px !important;
        border-radius:18px !important;
        background:#1E66F5 !important;
        color:#ffffff !important;
        text-decoration:none !important;
        font-weight:950 !important;
        box-sizing:border-box !important;
    }

    .account-pro-clean{
        display:block !important;
        width:100% !important;
        max-width:100% !important;
        box-sizing:border-box !important;
        padding:16px !important;
        border-radius:20px !important;
        background:linear-gradient(135deg,rgba(30,102,245,.08),rgba(231,76,60,.04)) !important;
        border:1px solid rgba(30,102,245,.14) !important;
        overflow:hidden !important;
    }

    .account-pro-title{
        display:block !important;
        margin:0 0 12px !important;
        color:#0f172a !important;
        font-size:1rem !important;
        font-weight:950 !important;
        line-height:1.3 !important;
    }

    .account-pro-list{
        display:grid !important;
        grid-template-columns:1fr !important;
        gap:10px !important;
        width:100% !important;
        margin:0 0 12px !important;
    }

    .account-pro-item{
        display:block !important;
        width:100% !important;
        box-sizing:border-box !important;
        padding:11px 12px !important;
        border-radius:15px !important;
        background:#ffffff !important;
        border:1px solid rgba(30,102,245,.13) !important;
        color:#64748b !important;
        font-size:.9rem !important;
        font-weight:850 !important;
        line-height:1.45 !important;
        text-align:left !important;
        white-space:normal !important;
        overflow-wrap:break-word !important;
    }

    .account-pro-btn{
        display:flex !important;
        align-items:center !important;
        justify-content:center !important;
        width:100% !important;
        box-sizing:border-box !important;
        padding:13px 16px !important;
        border-radius:16px !important;
        background:#1E66F5 !important;
        color:#ffffff !important;
        text-decoration:none !important;
        font-weight:950 !important;
        font-size:.92rem !important;
        text-align:center !important;
        line-height:1.25 !important;
    }

    .activity-list{
        display:grid;
        gap:12px;
        margin-top:16px;
    }

    .activity-item{
        display:flex;
        align-items:flex-start;
        gap:12px;
        padding:13px;
        border-radius:18px;
        background:#f8fbff;
        border:1px solid #dbeafe;
    }

    .activity-icon{
        width:40px;
        height:40px;
        border-radius:14px;
        display:grid;
        place-items:center;
        background:rgba(30,102,245,.08);
        flex:0 0 auto;
    }

    .activity-item strong{
        display:block;
        color:#0f172a;
        line-height:1.35;
        margin-bottom:3px;
    }

    .activity-item span{
        color:#64748b;
        font-size:.9rem;
        font-weight:800;
    }

    /* ======================================================
       Responsive
    ====================================================== */

    @media(max-width:1100px){
        .dashboard-grid-main{
            grid-template-columns:1fr !important;
        }

        .mixed-opportunity-grid{
            grid-template-columns:repeat(2,minmax(0,1fr)) !important;
        }
    }

    @media(max-width:900px){
        .dashboard-hero{
            padding:24px;
            border-radius:24px;
        }

        .dashboard-hero-top{
            flex-direction:column;
            margin-bottom:20px;
        }

        .hero-status-actions{
            align-items:flex-start;
            width:100%;
        }

        .dashboard-stats{
            grid-template-columns:repeat(2,minmax(0,1fr));
        }
    }

    @media(max-width:680px){
        .dash-card{
            padding:20px;
            border-radius:22px;
            margin-bottom:18px;
        }

        .quick-grid,
        .mixed-opportunity-grid{
            grid-template-columns:1fr !important;
        }

        .opportunity-card{
            min-height:auto;
            padding:20px;
        }

        .opportunity-card-top,
        .opportunity-bottom{
            align-items:flex-start;
            flex-direction:column;
        }

        .mini-job{
            align-items:flex-start;
            flex-direction:column;
        }

        .bonus-card-inner{
            grid-template-columns:1fr;
            text-align:left;
        }

        .bonus-btn-premium{
            width:100%;
        }
    }

    @media(max-width:560px){
        .dashboard-stats{
            grid-template-columns:repeat(2,minmax(0,1fr)) !important;
            gap:12px;
        }

        .stat-card{
            padding:16px !important;
            border-radius:20px !important;
        }

        .stat-card span{
            font-size:.88rem;
            margin-bottom:8px;
        }

        .stat-card strong{
            font-size:1.35rem;
        }

        .partner-stat-card strong{
            font-size:1rem;
        }

        .stat-card small{
            font-size:.78rem;
        }

        .compact-profile-card{
            grid-template-columns:1fr;
        }

        .compact-profile-score{
            height:58px;
        }

        .status-pill{
            width:100%;
        }
    }

    /* Center latest opportunities text on mobile */
@media(max-width: 680px) {
    .dash-card-head {
        text-align: center;
        align-items: center;
        justify-content: center;
    }

    .dash-card-head > div {
        width: 100%;
    }

    .dash-card-head h2,
    .dash-card-head p {
        text-align: center;
        margin-left: auto;
        margin-right: auto;
    }

    .dash-card-head .small-link-btn {
        margin-left: auto;
        margin-right: auto;
    }

    .opportunity-card {
        text-align: center;
        align-items: center;
    }

    .opportunity-card-top {
        width: 100%;
        align-items: center !important;
        justify-content: center !important;
    }

    .opportunity-type,
    .opportunity-soft-badge {
        margin-left: auto;
        margin-right: auto;
    }

    .opportunity-card h3,
    .opportunity-desc,
    .opportunity-meta,
    .opportunity-reward,
    .opportunity-cta {
        text-align: center;
    }

    .opportunity-bottom {
        width: 100%;
        align-items: center !important;
        justify-content: center !important;
    }
}

/* ======================================================
   Mobile dashboard text alignment polish
====================================================== */

@media(max-width: 680px) {

    /* Quick Actions cards */
    .quick-card {
        text-align: center !important;
        align-items: center !important;
        justify-content: center !important;
    }

    .quick-card strong,
    .quick-card span {
        text-align: center !important;
        margin-left: auto !important;
        margin-right: auto !important;
    }

    /* More account tools cards */
    .more-quick-grid .quick-card {
        text-align: center !important;
    }

    /* Latest Remote Jobs section header */
    .mini-job-list {
        text-align: center !important;
    }

    .mini-job {
        text-align: center !important;
        align-items: center !important;
        justify-content: center !important;
    }

    .mini-job div {
        width: 100% !important;
        text-align: center !important;
    }

    .mini-job strong,
    .mini-job span,
    .mini-job small {
        text-align: center !important;
        margin-left: auto !important;
        margin-right: auto !important;
    }

    /* Sidebar cards from Account Summary downward */
    aside .dash-card {
        text-align: center !important;
    }

    aside .dash-card h2,
    aside .dash-card p {
        text-align: center !important;
        margin-left: auto !important;
        margin-right: auto !important;
    }

    .summary-list > div:not(.account-pro-clean) {
        flex-direction: column !important;
        justify-content: center !important;
        text-align: center !important;
    }

    .summary-list > div:not(.account-pro-clean) span,
    .summary-list > div:not(.account-pro-clean) strong {
        text-align: center !important;
    }

    .account-pro-clean,
    .account-pro-title,
    .account-pro-item {
        text-align: center !important;
    }

    /* Live Activity */
    .activity-item {
        text-align: center !important;
        align-items: center !important;
        flex-direction: column !important;
    }

    .activity-item strong,
    .activity-item span {
        text-align: center !important;
    }
}

</style>

<main class="dashboard-page">
    <div class="container">

        <?php if ($bonusStatus === 'claimed'): ?>
            <div class="alert success">
                Welcome bonus claimed successfully. Your partnership balance has been updated.
            </div>
        <?php elseif ($bonusStatus === 'already'): ?>
            <div class="alert info">
                Your welcome bonus has already been claimed.
            </div>
        <?php endif; ?>

        <?php if ($upgradeStatus === 'success'): ?>
            <div class="alert success">
                Pro access activated successfully. Your selected plan has been added to your Pro expiry date.
            </div>
        <?php endif; ?>

        <?php
        $dashboardCountry = trim((string)($user['country'] ?? ''));
        $dashboardCountryMissing = (
            $dashboardCountry === ''
            || strtolower($dashboardCountry) === 'other'
        );
        ?>

        <?php if ($dashboardCountryMissing): ?>
            <div class="alert error">
                Please complete your profile country before using withdrawals and some earning features.
                Your country helps Jobulance set your payout currency, opportunity targeting, pricing, and account protection.
                <a
                    href="<?= safe(publicUrl('complete-profile.php')) ?>"
                    style="font-weight:950;color:#E74C3C;text-decoration:none;"
                >
                    Complete Profile
                </a>
            </div>
        <?php endif; ?>

        <?php if (!empty($proStatus['is_active']) && $proStatus['days_left'] !== null && $proStatus['days_left'] <= 7): ?>
            <div class="alert info">
                Your Pro access expires in <?= (int)$proStatus['days_left'] ?> day(s). Renew early to keep applying to Pro opportunities.
            </div>
        <?php elseif (!empty($proStatus['is_expired'])): ?>
            <div class="alert error">
                Your Pro access has expired. You can still browse opportunities, apply to free-eligible jobs, and withdraw eligible earnings, but higher-pay jobs and job alerts require renewal.
            </div>
        <?php endif; ?>

        <section class="dashboard-hero">

            <div class="dashboard-hero-top">
                <div>
                    <h1>Welcome, <?= safe($user['full_name']) ?> 👋</h1>
                    <p>
                        Explore remote jobs, surveys, CPA offers, partnership tools, and your online earning progress from one clean dashboard.
                    </p>
                </div>

                <div class="hero-status-actions">
                    <div class="status-pill">
                        <?php if ($isPro): ?>
                            Pro Member • <?= (int)($proStatus['days_left'] ?? 0) ?> day(s) left
                        <?php else: ?>
                            Free Member
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="dashboard-stats">

                <a href="<?= safe(publicUrl('jobs.php')) ?>" class="stat-card stat-card-link">
                    <span>Available Jobs</span>
                    <strong><?= number_format($totalJobsCount) ?></strong>
                    <small>Browse remote jobs</small>
                </a>

                <a href="<?= safe(publicUrl('surveys.php')) ?>" class="stat-card stat-card-link">
                    <span>Paid Surveys</span>
                    <strong><?= number_format($totalSurveysCount) ?></strong>
                    <small>Manual + CPX surveys</small>
                </a>

                <a href="<?= safe(publicUrl('cpa.php')) ?>" class="stat-card stat-card-link">
                    <span>CPA Offers</span>
                    <strong><?= number_format($totalCpaCount) ?></strong>
                    <small>Open earning tasks</small>
                </a>

                <a href="<?= safe($partnerCtaLink) ?>" class="stat-card stat-card-link partner-stat-card">
                    <span>Partnership</span>
                    <strong><?= safe($partnerSummaryLabel) ?></strong>
                    <small><?= safe($partnerSummarySmall) ?></small>
                </a>

            </div>

        </section>

        <div class="dashboard-grid-main">

            <section>

                <?php if ((int)$user['welcome_bonus_claimed'] === 0): ?>
                    <div class="dash-card bonus-card bonus-card-premium" id="activationBonusCard">
                        <div class="bonus-glow"></div>

                        <div class="bonus-card-inner">
                            <div class="bonus-icon-wrap">
                                🎁
                            </div>

                            <div class="bonus-copy">
                                <span class="bonus-kicker">New member reward</span>

                                <h2>Claim your activation bonus</h2>

                                <p>
                                    Activate your starter reward and begin your Jobulance partnership earning journey.
                                    This bonus is credited to your partnership balance.
                                </p>
                            </div>

                            <a href="<?= safe(publicUrl('claim-welcome-bonus.php')) ?>" class="bonus-btn-premium">
                                <span>Claim $1 Bonus</span>
                                <small>Activate reward</small>
                            </a>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($profileCompletionPercent < 100): ?>
                    <div class="dash-card profile-completion-card compact-profile-card">
                        <div class="compact-profile-copy">
                            <h2>Complete your profile</h2>
                            <p>
                                A complete profile helps Jobulance show the right prices, opportunities, payouts, and employer-ready CV details.
                            </p>
                        </div>

                        <a href="<?= safe(publicUrl('profile.php')) ?>" class="compact-profile-score">
                            <?= (int)$profileCompletionPercent ?>%
                        </a>

                        <div class="profile-progress-track">
                            <div class="profile-progress-fill" style="width:<?= (int)$profileCompletionPercent ?>%;"></div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="dash-card dashboard-quick-card">
                    <h2>Quick Actions</h2>
                    <p>
                        Start with the main earning sections. More account tools are tucked below.
                    </p>

                    <div class="quick-grid primary-quick-grid">

                        <a href="<?= safe(publicUrl('jobs.php')) ?>" class="quick-card">
                            <strong>💼 Browse Jobs</strong>
                            <span>Search remote jobs and apply to eligible opportunities.</span>
                        </a>

                        <a href="<?= safe(publicUrl('surveys.php')) ?>" class="quick-card">
                            <strong>🧾 Paid Surveys</strong>
                            <span>Explore survey opportunities and earn from simple online participation.</span>
                        </a>

                        <a href="<?= safe(publicUrl('cpx-surveys.php')) ?>" class="quick-card">
                            <strong>🔐 CPX Surveys</strong>
                            <span>Open CPX Research survey wall with secure Jobulance tracking.</span>
                        </a>

                        <a href="<?= safe(publicUrl('cpa.php')) ?>" class="quick-card">
                            <strong>🎯 CPA Offers</strong>
                            <span>Discover action-based offers, guides, and online earning tasks.</span>
                        </a>

                        <a href="<?= safe($partnerCtaLink) ?>" class="quick-card">
                            <strong>🤝 Partnership</strong>
                            <span><?= $partnershipActivated ? 'Access referral tools and promotional materials.' : 'Activate or learn about partnership earning.' ?></span>
                        </a>

                    </div>

                    <details class="more-tools-panel">
                        <summary>More account tools</summary>

                        <div class="quick-grid more-quick-grid">

                            <a href="<?= safe(publicUrl('my-offers.php')) ?>" class="quick-card">
                                <strong>📌 My Offers</strong>
                                <span>Track CPA and survey submissions, approvals, and offer balance.</span>
                            </a>

                            <a href="<?= safe(publicUrl('saved-jobs.php')) ?>" class="quick-card">
                                <strong>🔖 Saved Jobs</strong>
                                <span>Review jobs you saved for later.</span>
                            </a>

                            <a href="<?= safe(publicUrl('applied-jobs.php')) ?>" class="quick-card">
                                <strong>✅ Applied Jobs</strong>
                                <span>Track roles you have marked as applied.</span>
                            </a>

                            <a href="<?= safe(publicUrl('job-alerts.php')) ?>" class="quick-card">
                                <strong>🔔 Job Alerts</strong>
                                <span><?= $isPro ? 'Create alerts and get fresh matches faster.' : 'Pro members receive job alerts.' ?></span>
                            </a>

                            <a href="<?= safe(publicUrl('cv-builder.php')) ?>" class="quick-card">
                                <strong>📄 My CV</strong>
                                <span>Create or update your Jobulance CV profile.</span>
                            </a>

                            <a href="<?= safe(publicUrl('withdraw.php')) ?>" class="quick-card">
                                <strong>💳 Withdraw Earnings</strong>
                                <span>Request withdrawal from eligible balances.</span>
                            </a>

                            <a
                                href="<?= safe(publicUrl('pay.php')) ?>"
                                class="quick-card js-pro-modal"
                                data-pro-modal
                            >
                                <strong><?= $isPro ? '🚀 Renew Pro' : '🚀 Upgrade to Pro' ?></strong>
                                <span><?= $isPro ? 'Extend your Pro access.' : 'Unlock all jobs, alerts, and partnership tools.' ?></span>
                            </a>

                        </div>
                    </details>
                </div>

                <div class="dash-card">
                    <div class="dash-card-head">
                        <div>
                            <h2>Latest Opportunities</h2>
                            <p>
                                Jobs, surveys, and CPA offers in one friendly opportunity feed.
                            </p>
                        </div>

                        <a href="<?= safe(publicUrl('jobs.php')) ?>" class="small-link-btn">Explore More</a>
                    </div>

                    <div class="mixed-opportunity-grid">

                        <?php foreach ($mixedOpportunities as $opportunity): ?>
                            <a
                                href="<?= safe($opportunity['url']) ?>"
                                class="opportunity-card <?= safe($opportunity['class']) ?>"
                            >
                                <div class="opportunity-card-top">
                                    <span class="opportunity-type">
                                        <?= safe($opportunity['type']) ?>
                                    </span>

                                    <span class="opportunity-soft-badge">
                                        <?= safe($opportunity['badge']) ?>
                                    </span>
                                </div>

                                <h3><?= safe($opportunity['title']) ?></h3>

                                <p class="opportunity-desc">
                                    <?= safe($opportunity['description']) ?>
                                </p>

                                <div class="opportunity-meta">
                                    <?= safe($opportunity['meta']) ?>
                                </div>

                                <div class="opportunity-bottom">
                                    <span class="opportunity-reward">
                                        <?= safe($opportunity['reward']) ?>
                                    </span>

                                    <span class="opportunity-cta">
                                        <?= safe($opportunity['cta']) ?> →
                                    </span>
                                </div>
                            </a>
                        <?php endforeach; ?>

                    </div>
                </div>

                <div class="dash-card">
                    <div class="dash-card-head">
                        <div>
                            <h2>Latest Remote Jobs</h2>
                            <p>
                                Fresh opportunities recently added to Jobulance.
                            </p>
                        </div>

                        <a href="<?= safe(publicUrl('jobs.php')) ?>" class="small-link-btn">View All</a>
                    </div>

                    <div class="mini-job-list">

                        <?php if (!$latestJobs): ?>
                            <div class="empty-mini">
                                No jobs available yet.
                            </div>
                        <?php endif; ?>

                        <?php foreach ($latestJobs as $job): ?>
                            <a href="<?= safe(publicUrl('job-details.php?id=' . (int)$job['id'])) ?>" class="mini-job">
                                <div>
                                    <strong><?= safe($job['title']) ?></strong>
                                    <span>
                                        <?= safe($job['company']) ?> • <?= safe($job['country_group']) ?>
                                    </span>
                                </div>

                                <small><?= safe($job['salary'] ?: 'Salary not stated') ?></small>
                            </a>
                        <?php endforeach; ?>

                    </div>
                </div>

            </section>

            <aside>

                <div class="dash-card">
                    <h2>Account Summary</h2>

                    <div class="summary-list">
                        <div>
                            <span>Membership</span>
                            <strong><?= $isPro ? 'Pro' : 'Free' ?></strong>
                        </div>

                        <div class="account-pro-clean">
                            <?php if ($isPro): ?>
                                <strong class="account-pro-title">Pro Access Active</strong>

                                <div class="account-pro-list">
                                    <div class="account-pro-item">
                                        <?= safe(dashboardProPlanHint($proStatus)) ?>
                                    </div>

                                    <div class="account-pro-item">
                                        Expires: <?= safe(dashboardProExpiryLabel($proStatus)) ?>
                                    </div>

                                    <div class="account-pro-item">
                                        <?= (int)($proStatus['days_left'] ?? 0) ?> day(s) left
                                    </div>
                                </div>

                                <a href="<?= safe(publicUrl('pay.php')) ?>" class="account-pro-btn">
                                    Renew / Extend
                                </a>
                            <?php else: ?>
                                <strong class="account-pro-title">Free Access</strong>

                                <div class="account-pro-list">
                                    <div class="account-pro-item">
                                        Browse and save jobs freely.
                                    </div>

                                    <div class="account-pro-item">
                                        Apply to selected jobs up to $800/month estimated value.
                                    </div>

                                    <div class="account-pro-item">
                                        Upgrade for all jobs, alerts, and partnership tools.
                                    </div>
                                </div>

                                <a href="<?= safe(publicUrl('pay.php')) ?>" class="account-pro-btn">
                                    Upgrade to Pro
                                </a>
                            <?php endif; ?>
                        </div>

                        <div>
                            <span>Saved Jobs</span>
                            <strong><?= number_format($savedJobsCount) ?></strong>
                        </div>

                        <div>
                            <span>Applied Jobs</span>
                            <strong><?= number_format($appliedJobsCount) ?></strong>
                        </div>

                        <div>
                            <span>Partnership Balance</span>
                            <strong><?= appMoney((float)($user['partnership_balance'] ?? 0), $partnershipCurrency) ?></strong>
                        </div>

                        <div>
                            <span>Offer Balance</span>
                            <strong><?= appMoney((float)($user['offer_balance'] ?? 0), $offerCurrency) ?></strong>
                        </div>

                        <a href="<?= safe(publicUrl('withdraw.php')) ?>" class="summary-action-btn">
                            Withdraw Earnings
                        </a>

                        <div>
                            <span>Points</span>
                            <strong><?= (int)$user['points'] ?>J</strong>
                        </div>
                    </div>
                </div>

                <div class="dash-card">
                    <h2>Live Activity</h2>
                    <p>
                        Real activities appear first. When the platform is quiet, opportunity highlights keep the feed active.
                    </p>

                    <div class="activity-list">

                        <?php if (!$activities): ?>

                            <div class="activity-item">
                                <div class="activity-icon">🌍</div>
                                <div>
                                    <strong>Jobulance activity will appear here</strong>
                                    <span>As users join, save jobs, upgrade, and apply</span>
                                </div>
                            </div>

                        <?php endif; ?>

                        <?php foreach ($activities as $activity): ?>

                            <div class="activity-item">
                                <div class="activity-icon">
                                    <?= safe($activity['icon'] ?: '🌍') ?>
                                </div>

                                <div>
                                    <strong><?= safe($activity['message']) ?></strong>
                                    <span><?= safe($activity['time_label'] ?? timeAgo($activity['created_at'] ?? null)) ?></span>
                                </div>
                            </div>

                        <?php endforeach; ?>

                    </div>
                </div>

            </aside>

        </div>

    </div>
</main>

<?php if (!empty($popupActivities)): ?>
    <div class="activity-popup" id="activityPopup" aria-live="polite">
        <div class="activity-popup-icon" id="activityPopupIcon">🌍</div>
        <div class="activity-popup-text">
            <strong id="activityPopupMessage">Exploring opportunities</strong>
            <span id="activityPopupTime">Just now</span>
        </div>
    </div>

    <style>
        .activity-popup {
            position: fixed;
            left: 18px;
            bottom: 22px;
            z-index: 9999;
            display: flex;
            align-items: center;
            gap: 10px;
            width: min(330px, calc(100vw - 36px));
            padding: 12px 14px;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.92);
            border: 1px solid rgba(30, 102, 245, 0.14);
            box-shadow: 0 18px 45px rgba(15, 23, 42, 0.14);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            opacity: 0;
            transform: translateY(18px) scale(0.96);
            pointer-events: none;
            transition: opacity 0.35s ease, transform 0.35s ease;
        }

        .activity-popup.show {
            opacity: 1;
            transform: translateY(0) scale(1);
        }

        .activity-popup-icon {
            width: 38px;
            height: 38px;
            min-width: 38px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: rgba(30, 102, 245, 0.09);
            font-size: 20px;
        }

        .activity-popup-text {
            min-width: 0;
        }

        .activity-popup-text strong {
            display: block;
            color: #0f172a;
            font-size: 13.5px;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 240px;
        }

        .activity-popup-text span {
            display: block;
            margin-top: 2px;
            color: #64748b;
            font-size: 12px;
        }

        @media (max-width: 640px) {
            .activity-popup {
                left: 12px;
                right: 12px;
                bottom: 14px;
                width: auto;
            }

            .activity-popup-text strong {
                max-width: calc(100vw - 120px);
            }
        }
    </style>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const activities = <?= json_encode($popupActivities, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

            if (!activities || !activities.length) {
                return;
            }

            const popup = document.getElementById('activityPopup');
            const icon = document.getElementById('activityPopupIcon');
            const message = document.getElementById('activityPopupMessage');
            const time = document.getElementById('activityPopupTime');

            if (!popup || !icon || !message || !time) {
                return;
            }

            let index = 0;

            function showActivity() {
                const item = activities[index % activities.length];

                icon.textContent = item.icon || '🌍';
                message.textContent = item.message || 'Someone explored opportunities';
                time.textContent = item.time || 'Just now';

                popup.classList.add('show');

                setTimeout(function () {
                    popup.classList.remove('show');
                }, 5200);

                index++;
            }

            setTimeout(showActivity, 1200);
            setInterval(showActivity, 9000);
        });
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
