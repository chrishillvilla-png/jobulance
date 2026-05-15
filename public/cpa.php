<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pageTitle = 'CPA Tasks';
$extraCss = ['assets/css/cpa.css'];

$pdo = getJobulanceDB();

$user = currentUser();
$isLoggedIn = isLoggedIn();
$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

$search = trim((string)($_GET['search'] ?? ''));
$country = trim((string)($_GET['country'] ?? 'Choose Location'));
$category = trim((string)($_GET['category'] ?? 'CPA Type'));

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
    'CPA Type',
    'Lead Generation',
    'App Install',
    'Survey CPA',
    'General',
    'Finance',
    'Education',
    'Mobile',
    'Health',
    'Gaming',
    'Shopping',
    'Business',
    'Technology',
    'Other'
];

if (!in_array($country, $countryOptions, true)) {
    $country = 'Choose Location';
}

if (!in_array($category, $categoryOptions, true)) {
    $category = 'CPA Type';
}

function formatReward($amount, $currency = 'USD'): string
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

function approvalLabel($approvalType): string
{
    $approvalType = trim((string)$approvalType);

    return match ($approvalType) {
        'provider_confirmation' => 'Provider confirmation required',
        'provider_postback' => 'Provider auto-confirmation required',
        'api_status_check' => 'Provider API confirmation required',
        default => 'Review required'
    };
}

function cpaEligibleGroupsForUser(?array $user): array
{
    if (!$user) {
        return ['Global'];
    }

    $country = trim((string)($user['country'] ?? ''));

    if ($country === '') {
        return ['Global'];
    }

    $groups = ['Global', $country];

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
        $groups[] = 'Africa';
    }

    if (in_array($countryLower, $europeCountries, true)) {
        $groups[] = 'Europe';
    }

    if (in_array($countryLower, $asiaCountries, true)) {
        $groups[] = 'Asia';
    }

    if (in_array($countryLower, $northAmericaCountries, true)) {
        $groups[] = 'North America';
    }

    return array_values(array_unique($groups));
}

function cpaRewardPercent(bool $isPro): float
{
    if ($isPro) {
        return defined('PRO_CPA_REWARD_PERCENT')
            ? (float)PRO_CPA_REWARD_PERCENT
            : 100.0;
    }

    return defined('FREE_CPA_REWARD_PERCENT')
        ? (float)FREE_CPA_REWARD_PERCENT
        : 70.0;
}

function cpaRewardTextForUser(array $offer, bool $isPro): string
{
    $payoutText = trim((string)($offer['payout_text'] ?? ''));

    $amount = (float)($offer['reward_amount'] ?? 0);
    $currency = strtoupper(trim((string)($offer['reward_currency'] ?? 'USD')));

    if ($currency === '') {
        $currency = 'USD';
    }

    $percent = cpaRewardPercent($isPro);

    if ($amount > 0) {
        $userAmount = round($amount * ($percent / 100), 2);

        if ($isPro) {
            return 'Earn ' . formatReward($userAmount, $currency) . ' (Pro rate)';
        }

        return 'Earn up to ' . formatReward($userAmount, $currency) . ' (Free rate)';
    }

    if ($payoutText !== '') {
        return $isPro
            ? $payoutText . ' • Pro rate'
            : $payoutText . ' • Free rate';
    }

    return $isPro ? 'Pro reward rate available' : 'Free reward rate available';
}

$eligibleCountryGroups = cpaEligibleGroupsForUser($user);

$sql = "
    SELECT *
    FROM cpa_offers
    WHERE is_active = 1
    AND is_tutorial = 0
    AND (expires_at IS NULL OR expires_at > NOW())
";

$params = [];

if ($search !== '') {
    $sql .= "
        AND (
            title LIKE ?
            OR provider LIKE ?
            OR offer_type LIKE ?
            OR category LIKE ?
            OR description LIKE ?
            OR required_action LIKE ?
            OR payout_text LIKE ?
        )
    ";

    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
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
| If user chooses a location, respect it.
| If no location is selected:
| - logged-in users see Global + their country/region
| - visitors see Global only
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

if ($category !== 'CPA Type') {
    $sql .= " AND category = ?";
    $params[] = $category;
}

$sql .= " ORDER BY is_premium DESC, created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$offers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalOffers = count($offers);
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="cpa-page">
    <div class="container">

        <section class="cpa-hero">
            <div>
                <span class="cpa-kicker">CPA Tasks</span>

                <h1>Complete provider tasks and earn rewards</h1>

                <p>
                    Start CPA tasks through Jobulance, complete the required action on the provider site,
                    then submit proof where required. Jobulance filters tasks by country or region where possible.
                </p>
            </div>

            <div class="cpa-count-card">
                <span>Available CPA Tasks</span>
                <strong><?= number_format($totalOffers) ?></strong>
                <small>Filtered provider-based tasks</small>
            </div>
        </section>

        <?php if (!empty($proStatus['is_expired'])): ?>
            <div class="alert info">
                Your Pro access has expired. You can still participate in CPA tasks, but Pro members earn at a higher reward rate.
            </div>
        <?php endif; ?>

        <?php if (!$isPro): ?>
            <div class="alert info">
                Free members can participate in available CPA tasks. Pro members earn a higher percentage from eligible CPA rewards.
            </div>
        <?php endif; ?>

        <?php if (($_GET['error'] ?? '') === 'not_eligible'): ?>
            <div class="alert error">
                This CPA task is not available for your current country or region.
            </div>
        <?php endif; ?>

        <section class="cpa-filter-card">
            <form method="get" class="cpa-filter-form">

                <input
                    type="text"
                    name="search"
                    class="cpa-control"
                    placeholder="Search CPA task, provider, action..."
                    value="<?= safe($search) ?>"
                >

                <select name="country" class="cpa-control">
                    <?php foreach ($countryOptions as $option): ?>
                        <option value="<?= safe($option) ?>" <?= $country === $option ? 'selected' : '' ?>>
                            <?= safe($option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="category" class="cpa-control">
                    <?php foreach ($categoryOptions as $option): ?>
                        <option value="<?= safe($option) ?>" <?= $category === $option ? 'selected' : '' ?>>
                            <?= safe($option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="cpa-filter-btn">
                    Filter
                </button>

                <?php if ($search !== '' || $country !== 'Choose Location' || $category !== 'CPA Type'): ?>
                    <a
                        href="<?= safe(publicUrl('cpa.php')) ?>"
                        class="cpa-filter-btn"
                        style="text-decoration:none;background:#0f172a;"
                    >
                        Reset
                    </a>
                <?php endif; ?>

            </form>
        </section>

        <div class="cpa-layout">

            <section class="cpa-list">

                <?php if (!$offers): ?>
                    <div class="empty-cpa">
                        No available CPA tasks found. Try changing your search, category, or location filter.
                    </div>
                <?php endif; ?>

                <?php foreach ($offers as $offer): ?>
                    <?php
                        $isPremiumOffer = ((int)($offer['is_premium'] ?? 0) === 1);
                        $rewardText = cpaRewardTextForUser($offer, $isPro);
                        $approvalText = approvalLabel($offer['approval_type'] ?? 'manual_review');
                    ?>

                    <article class="cpa-card">

                        <div class="cpa-top">

                            <div>
                                <h2><?= safe($offer['title']) ?></h2>

                                <span>
                                    Provider: <?= safe($offer['provider'] ?: 'CPA provider') ?>
                                </span>
                            </div>

                            <div class="cpa-badge <?= $isPremiumOffer ? 'premium' : '' ?>">
                                <?= $isPremiumOffer ? 'Higher Pro Rate' : 'Free + Pro' ?>
                            </div>

                        </div>

                        <div class="cpa-pills">
                            <span><?= safe($offer['country_group'] ?: 'Global') ?></span>
                            <span><?= safe($offer['category'] ?: 'General') ?></span>
                            <span><?= safe($offer['difficulty'] ?: 'Beginner') ?></span>

                            <?php if (!empty($offer['offer_type'])): ?>
                                <span><?= safe($offer['offer_type']) ?></span>
                            <?php endif; ?>

                            <?php if ($isPro): ?>
                                <span>Pro rate</span>
                            <?php else: ?>
                                <span>Free rate</span>
                            <?php endif; ?>
                        </div>

                        <p>
                            <?= safe(mb_strimwidth($offer['description'] ?? '', 0, 260, '...')) ?>
                        </p>

                        <?php if (!empty($offer['required_action'])): ?>
                            <div class="cpa-instructions">
                                <strong>Required action:</strong>
                                <?= safe($offer['required_action']) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($offer['instructions'])): ?>
                            <div class="cpa-instructions">
                                <strong>How to complete:</strong>
                                <?= safe(mb_strimwidth($offer['instructions'], 0, 220, '...')) ?>
                            </div>
                        <?php endif; ?>

                        <div class="cpa-instructions">
                            <strong>Approval:</strong>
                            <?= safe($approvalText) ?>. Reward is not automatic; it is credited only after the task is valid.
                        </div>

                        <div class="cpa-footer">

                            <strong>
                                <?= safe($rewardText) ?>
                            </strong>

                            <?php if (!$isLoggedIn): ?>

                                <a href="<?= safe(publicUrl('login.php')) ?>" class="cpa-btn">
                                    Login to Start
                                </a>

                            <?php else: ?>

                                <a href="<?= safe(publicUrl('start-offer.php?id=' . (int)$offer['id'])) ?>" class="cpa-btn">
                                    Start Task
                                </a>

                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            </section>

            <aside>

                <div class="cpa-side-card">
                    <h3>New to CPA?</h3>
                    <p>
                        Visit the CPA guide first to learn what CPA means, how provider offers work,
                        and how to avoid mistakes.
                    </p>

                    <a href="<?= safe(publicUrl('cpa-guide.php')) ?>" class="cpa-btn" style="display:flex;justify-content:center;margin-top:14px;">
                        Open CPA Guide
                    </a>
                </div>

                <div class="cpa-side-card">
                    <h3>Free & Pro Rewards</h3>
                    <p>
                        Free members can participate in available CPA tasks. Pro members receive a higher earning rate
                        on eligible CPA rewards where available.
                    </p>
                </div>

                <div class="cpa-side-card">
                    <h3>How CPA Tasks Work</h3>
                    <p>
                        Start a task from Jobulance, complete the action on the provider website,
                        return to submit proof if requested, and wait for review or provider confirmation.
                    </p>
                </div>

                <div class="cpa-side-card">
                    <h3>Important</h3>
                    <p>
                        Starting or clicking a CPA task does not guarantee reward. Fake, duplicate,
                        incomplete, restricted, or rejected provider submissions will not be credited.
                    </p>
                </div>

                <div class="cpa-side-card">
                    <h3>Provider-Based Rewards</h3>
                    <p>
                        CPA tasks are supplied by external providers or networks. Jobulance helps you
                        find and track tasks, but final validity may depend on provider rules.
                    </p>
                </div>

            </aside>

        </div>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
