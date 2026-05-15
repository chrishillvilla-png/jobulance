<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pageTitle = 'Paid Surveys';
$extraCss = ['assets/css/surveys.css'];

$pdo = getJobulanceDB();

$user = currentUser();
$isLoggedIn = isLoggedIn();
$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

$search = trim((string)($_GET['search'] ?? ''));
$country = trim((string)($_GET['country'] ?? 'Choose Location'));
$category = trim((string)($_GET['category'] ?? 'Survey Type'));

$countryOptions = [
    'Choose Location',
    'Global',
    'United States',
    'United Kingdom',
    'Canada',
    'Africa',
    'Europe',
    'Asia',
    'North America',
    'Nigeria',
    'Ghana',
    'Kenya',
    'South Africa',
    'Uganda',
    'Tanzania',
    'Rwanda',
    'India',
    'Philippines',
    'Pakistan',
    'Bangladesh',
    'Indonesia',
    'Malaysia',
    'Singapore'
];

$categoryOptions = [
    'Survey Type',
    'Consumer Opinion',
    'Technology',
    'Work & Career',
    'Education',
    'Shopping',
    'Health',
    'Finance',
    'Lifestyle',
    'Business',
    'Mobile',
    'Gaming',
    'General',
    'Other'
];

if (!in_array($country, $countryOptions, true)) {
    $country = 'Choose Location';
}

if (!in_array($category, $categoryOptions, true)) {
    $category = 'Survey Type';
}

function formatSurveyReward($amount, $currency = 'USD'): string
{
    $amount = (float)$amount;
    $currency = strtoupper(trim((string)$currency));

    $symbols = [
        'USD' => '$',
        'NGN' => '₦',
        'GBP' => '£',
        'CAD' => 'C$',
        'GHS' => '₵',
        'KES' => 'KSh ',
        'ZAR' => 'R'
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

function surveyApprovalLabel($approvalType): string
{
    $approvalType = trim((string)$approvalType);

    return match ($approvalType) {
        'provider_postback' => 'Provider auto-confirmation required',
        'api_status_check' => 'Provider API confirmation required',
        'manual_review' => 'Review required',
        default => 'Provider confirmation required'
    };
}

function surveyCountryGroupForUser(?array $user): array
{
    if (!$user) {
        return ['Global'];
    }

    $country = trim((string)($user['country'] ?? ''));

    if ($country === '') {
        return ['Global'];
    }

    $eligibleGroups = ['Global', $country];
    $countryLower = strtolower($country);

    $africaCountries = [
        'nigeria',
        'ghana',
        'kenya',
        'south africa',
        'uganda',
        'tanzania',
        'rwanda',
        'zambia',
        'cameroon',
        'ethiopia',
        'egypt',
        'morocco'
    ];

    $europeCountries = [
        'united kingdom',
        'germany',
        'france',
        'italy',
        'spain',
        'netherlands',
        'ireland',
        'portugal'
    ];

    $asiaCountries = [
        'india',
        'philippines',
        'pakistan',
        'bangladesh',
        'indonesia',
        'malaysia',
        'singapore'
    ];

    $northAmericaCountries = [
        'united states',
        'canada'
    ];

    if (in_array($countryLower, $africaCountries, true)) {
        $eligibleGroups[] = 'Africa';
    }

    if (in_array($countryLower, $europeCountries, true)) {
        $eligibleGroups[] = 'Europe';
    }

    if (in_array($countryLower, $asiaCountries, true)) {
        $eligibleGroups[] = 'Asia';
    }

    if (in_array($countryLower, $northAmericaCountries, true)) {
        $eligibleGroups[] = 'North America';
    }

    return array_values(array_unique($eligibleGroups));
}

function surveyRewardPercent(bool $isPro): float
{
    if ($isPro) {
        return defined('PRO_SURVEY_REWARD_PERCENT')
            ? (float)PRO_SURVEY_REWARD_PERCENT
            : 100.0;
    }

    return defined('FREE_SURVEY_REWARD_PERCENT')
        ? (float)FREE_SURVEY_REWARD_PERCENT
        : 70.0;
}

function surveyRewardTextForUser(array $survey, bool $isPro): string
{
    $rewardText = trim((string)($survey['reward_text'] ?? ''));

    $amount = (float)($survey['reward_amount'] ?? 0);
    $currency = strtoupper(trim((string)($survey['reward_currency'] ?? 'USD')));

    if ($currency === '') {
        $currency = 'USD';
    }

    $percent = surveyRewardPercent($isPro);

    if ($amount > 0) {
        $userAmount = round($amount * ($percent / 100), 2);

        if ($isPro) {
            return 'Earn ' . formatSurveyReward($userAmount, $currency) . ' (Pro rate)';
        }

        return 'Earn up to ' . formatSurveyReward($userAmount, $currency) . ' (Free rate)';
    }

    if ($rewardText !== '') {
        return $isPro
            ? $rewardText . ' • Pro rate'
            : $rewardText . ' • Free rate';
    }

    return $isPro ? 'Pro reward rate available' : 'Free reward rate available';
}

$eligibleCountryGroups = surveyCountryGroupForUser($user);

$sql = "
    SELECT *
    FROM surveys
    WHERE is_active = 1
    AND (expires_at IS NULL OR expires_at > NOW())
";

$params = [];

if ($search !== '') {
    $sql .= "
        AND (
            title LIKE ?
            OR provider LIKE ?
            OR category LIKE ?
            OR description LIKE ?
            OR reward_text LIKE ?
        )
    ";

    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

/*
|--------------------------------------------------------------------------
| Eligibility Filtering
|--------------------------------------------------------------------------
| If user chooses a location, respect the selected location.
| If no location is selected:
| - logged-in users see Global + their country/region group
| - visitors see Global surveys only
*/
if ($country !== 'Choose Location') {
    $sql .= " AND country_group = ?";
    $params[] = $country;
} else {
    $placeholders = implode(',', array_fill(0, count($eligibleCountryGroups), '?'));
    $sql .= " AND country_group IN ($placeholders)";

    foreach ($eligibleCountryGroups as $group) {
        $params[] = $group;
    }
}

if ($category !== 'Survey Type') {
    $sql .= " AND category = ?";
    $params[] = $category;
}

$sql .= " ORDER BY is_premium DESC, created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$surveys = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalSurveys = count($surveys);
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="surveys-page">
    <div class="container">

        <section class="surveys-hero">
            <div>
                <span class="surveys-kicker">Paid Surveys</span>

                <h1>Complete provider surveys and earn rewards</h1>

                <p>
                    Explore provider-based survey tasks. Jobulance filters opportunities by location where possible,
                    then credits rewards only after valid provider confirmation or manual review.
                </p>
            </div>

            <div class="surveys-count-card">
                <span>Available Survey Tasks</span>
                <strong><?= number_format($totalSurveys) ?></strong>
                <small>Filtered provider survey opportunities</small>
            </div>
        </section>

        <?php if (!empty($proStatus['is_expired'])): ?>
            <div class="alert info">
                Your Pro access has expired. You can still participate in surveys, but Pro members earn at a higher reward rate.
            </div>
        <?php endif; ?>

        <?php if (!$isPro): ?>
            <div class="alert info">
                Free members can participate in available surveys. Pro members earn a higher percentage from eligible survey rewards.
            </div>
        <?php endif; ?>

        <section class="survey-filter-card">
            <form method="get" class="survey-filter-form">

                <input
                    type="text"
                    name="search"
                    class="survey-control"
                    placeholder="Search survey title, provider, category..."
                    value="<?= safe($search) ?>"
                >

                <select name="country" class="survey-control">
                    <?php foreach ($countryOptions as $option): ?>
                        <option value="<?= safe($option) ?>" <?= $country === $option ? 'selected' : '' ?>>
                            <?= safe($option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="category" class="survey-control">
                    <?php foreach ($categoryOptions as $option): ?>
                        <option value="<?= safe($option) ?>" <?= $category === $option ? 'selected' : '' ?>>
                            <?= safe($option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="survey-filter-btn">
                    Filter
                </button>

                <?php if ($search !== '' || $country !== 'Choose Location' || $category !== 'Survey Type'): ?>
                    <a
                        href="<?= safe(publicUrl('surveys.php')) ?>"
                        class="survey-filter-reset"
                    >
                        Reset
                    </a>
                <?php endif; ?>

            </form>
        </section>

        <section class="survey-card" style="margin-bottom:24px;border:1px solid rgba(30,102,245,.16);background:linear-gradient(135deg,#ffffff 0%,#f4f8ff 100%);">
            <div class="survey-top">

                <div>
                    <h2>CPX Research Surveys</h2>

                    <span>
                        Provider: CPX Research • Secure survey wall
                    </span>
                </div>

                <div class="survey-badge premium">
                    Provider Wall
                </div>

            </div>

            <div class="survey-pills">
                <span>Global availability</span>
                <span>Daily surveys</span>
                <span>Provider confirmation</span>

                <?php if ($isPro): ?>
                    <span>Pro rate eligible</span>
                <?php else: ?>
                    <span>Free + Pro</span>
                <?php endif; ?>
            </div>

            <p>
                Access paid survey opportunities from CPX Research. Jobulance tracks your survey session securely
                and credits rewards only after valid provider confirmation and review.
            </p>

            <div class="survey-note">
                <strong>Tracking:</strong>
                CPX surveys use secure tracking through your Jobulance account. Keep one account only, answer honestly,
                and avoid VPN or duplicate activity.
            </div>

            <div class="survey-footer">

                <strong>
                    Rewards vary by country, profile, and survey availability
                </strong>

                <?php if (!$isLoggedIn): ?>

                    <a href="<?= safe(publicUrl('login.php')) ?>" class="survey-btn">
                        Login to Open CPX
                    </a>

                <?php else: ?>

                    <a href="<?= safe(publicUrl('cpx-surveys.php')) ?>" class="survey-btn">
                        Open CPX Surveys
                    </a>

                <?php endif; ?>

            </div>
        </section>

        <div class="surveys-layout">

            <section class="survey-list">

                <?php if (!$surveys): ?>
                    <div class="empty-survey">
                        No available survey tasks found. Try changing your search, category, or location filter.
                    </div>
                <?php endif; ?>

                <?php foreach ($surveys as $survey): ?>
                    <?php
                        $isPremiumSurvey = ((int)($survey['is_premium'] ?? 0) === 1);
                        $rewardText = surveyRewardTextForUser($survey, $isPro);
                        $approvalText = surveyApprovalLabel($survey['approval_type'] ?? 'provider_confirmation');
                    ?>

                    <article class="survey-card">

                        <div class="survey-top">

                            <div>
                                <h2><?= safe($survey['title']) ?></h2>

                                <span>
                                    Provider: <?= safe($survey['provider'] ?: 'Survey provider') ?>
                                </span>
                            </div>

                            <div class="survey-badge <?= $isPremiumSurvey ? 'premium' : '' ?>">
                                <?= $isPremiumSurvey ? 'Higher Pro Rate' : 'Free + Pro' ?>
                            </div>

                        </div>

                        <div class="survey-pills">
                            <span><?= safe($survey['country_group'] ?: 'Global') ?></span>
                            <span><?= safe($survey['category'] ?: 'General') ?></span>

                            <?php if (!empty($survey['estimated_time'])): ?>
                                <span><?= safe($survey['estimated_time']) ?></span>
                            <?php endif; ?>

                            <?php if ($isPro): ?>
                                <span>Pro rate</span>
                            <?php else: ?>
                                <span>Free rate</span>
                            <?php endif; ?>
                        </div>

                        <p>
                            <?= safe(mb_strimwidth($survey['description'] ?? '', 0, 240, '...')) ?>
                        </p>

                        <div class="survey-note">
                            <strong>Approval:</strong>
                            <?= safe($approvalText) ?>. Reward is credited only after the survey completion is valid.
                        </div>

                        <div class="survey-footer">

                            <strong>
                                <?= safe($rewardText) ?>
                            </strong>

                            <?php if (!$isLoggedIn): ?>

                                <a href="<?= safe(publicUrl('login.php')) ?>" class="survey-btn">
                                    Login to Start
                                </a>

                            <?php else: ?>

                                <a href="<?= safe(publicUrl('start-survey.php?id=' . (int)$survey['id'])) ?>" class="survey-btn">
                                    Start Survey
                                </a>

                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            </section>

            <aside>

                <div class="survey-side-card">
                    <h3>How Survey Tasks Work</h3>
                    <p>
                        Start a survey from Jobulance, complete it on the provider website,
                        return to My Tasks if proof is required, and wait for review or provider confirmation.
                        Once approved by the provider or admin, funds are credited to your Jobulance offer balance.
                    </p>
                </div>

                <div class="survey-side-card">
                    <h3>Free & Pro Rewards</h3>
                    <p>
                        Free members can participate in available surveys. Pro members receive a higher earning rate
                        on eligible survey rewards where available.
                    </p>
                </div>

                <div class="survey-side-card">
                    <h3>Important</h3>
                    <p>
                        Starting or opening a survey does not guarantee reward. Incomplete, duplicate,
                        restricted, fake, or rejected provider submissions will not be credited.
                    </p>
                </div>

                <div class="survey-side-card">
                    <h3>Survey Tips</h3>
                    <p>
                        Use honest answers, avoid VPN abuse, and never pay to access a survey.
                        Real availability may depend on your country, profile, and provider rules.
                    </p>
                </div>

            </aside>

        </div>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
