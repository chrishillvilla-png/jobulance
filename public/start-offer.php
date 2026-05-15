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

$offerId = (int)($_GET['id'] ?? 0);

if ($offerId <= 0) {
    redirect('cpa.php');
}

$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

function startOfferEligibleGroups(?array $user): array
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

function startOfferRewardPercent(bool $isPro): float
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

$stmt = $pdo->prepare("
    SELECT *
    FROM cpa_offers
    WHERE id = ?
    AND is_active = 1
    AND is_tutorial = 0
    AND (expires_at IS NULL OR expires_at > NOW())
    LIMIT 1
");

$stmt->execute([$offerId]);
$offer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$offer) {
    redirect('cpa.php');
}

/*
|--------------------------------------------------------------------------
| Eligibility Check
|--------------------------------------------------------------------------
| CPA users may participate as Free or Pro, but only if the task is available
| to their country, region, or Global.
*/
$userEligibleGroups = startOfferEligibleGroups($user);
$offerCountryGroup = trim((string)($offer['country_group'] ?? 'Global'));

if ($offerCountryGroup === '') {
    $offerCountryGroup = 'Global';
}

if (!in_array($offerCountryGroup, $userEligibleGroups, true)) {
    redirect('cpa.php?error=not_eligible');
}

/*
|--------------------------------------------------------------------------
| Provider Link Priority
|--------------------------------------------------------------------------
| tracking_url = Jobulance affiliate/provider tracking link.
| offer_url    = fallback provider page.
*/
$providerLink = trim((string)($offer['tracking_url'] ?? ''));

if ($providerLink === '') {
    $providerLink = trim((string)($offer['offer_url'] ?? ''));
}

if ($providerLink === '') {
    redirect('my-offers.php?error=no_provider_link');
}

if (!filter_var($providerLink, FILTER_VALIDATE_URL)) {
    redirect('my-offers.php?error=invalid_provider_link');
}

/*
|--------------------------------------------------------------------------
| Reward Rate
|--------------------------------------------------------------------------
| Free and Pro users can participate.
| Pro users receive the higher reward percentage.
*/
$rewardCurrency = strtoupper(trim((string)($offer['reward_currency'] ?? 'USD')));

if ($rewardCurrency === '') {
    $rewardCurrency = 'USD';
}

$baseRewardAmount = (float)($offer['reward_amount'] ?? 0);
$rewardPercent = startOfferRewardPercent($isPro);
$userRewardAmount = round($baseRewardAmount * ($rewardPercent / 100), 2);

/*
|--------------------------------------------------------------------------
| Prevent Duplicate Active Participation
|--------------------------------------------------------------------------
| If the user has already started this CPA task, we do not create another row.
| We still redirect them to the provider link so they can continue/complete it.
*/
$check = $pdo->prepare("
    SELECT id
    FROM offer_participations
    WHERE user_id = ?
    AND offer_id = ?
    AND offer_type = 'cpa'
    LIMIT 1
");

$check->execute([
    (int)$user['id'],
    $offerId
]);

$existing = $check->fetch(PDO::FETCH_ASSOC);

if (!$existing) {
    $insert = $pdo->prepare("
        INSERT INTO offer_participations
        (
            user_id,
            offer_id,
            offer_type,
            reward_amount,
            reward_currency,
            status
        )
        VALUES
        (
            ?,
            ?,
            'cpa',
            ?,
            ?,
            'started'
        )
    ");

    $insert->execute([
        (int)$user['id'],
        $offerId,
        $userRewardAmount,
        $rewardCurrency
    ]);

    createActivity(
        'cpa_started',
        activityCountryIcon($user['country'] ?? '') . ' ' . activityDisplayName($user['full_name'] ?? '') . ' started a CPA task',
        $user['country'] ?? '',
        activityCountryIcon($user['country'] ?? '')
    );
}

header('Location: ' . $providerLink);
exit;