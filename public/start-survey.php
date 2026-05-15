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

$surveyId = (int)($_GET['id'] ?? 0);

if ($surveyId <= 0) {
    redirect('surveys.php');
}

$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

function startSurveyEligibleGroups(?array $user): array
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

function startSurveyRewardPercent(bool $isPro): float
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

$stmt = $pdo->prepare("
    SELECT *
    FROM surveys
    WHERE id = ?
    AND is_active = 1
    AND (expires_at IS NULL OR expires_at > NOW())
    LIMIT 1
");

$stmt->execute([$surveyId]);
$survey = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$survey) {
    redirect('surveys.php');
}

/*
|--------------------------------------------------------------------------
| Eligibility Check
|--------------------------------------------------------------------------
| Users may participate in surveys, but they should only access surveys
| available to their country, region, or Global.
*/
$userEligibleGroups = startSurveyEligibleGroups($user);
$surveyCountryGroup = trim((string)($survey['country_group'] ?? 'Global'));

if ($surveyCountryGroup === '') {
    $surveyCountryGroup = 'Global';
}

if (!in_array($surveyCountryGroup, $userEligibleGroups, true)) {
    redirect('surveys.php?error=not_eligible');
}

/*
|--------------------------------------------------------------------------
| Provider Link Priority
|--------------------------------------------------------------------------
| tracking_url = Jobulance affiliate/provider tracking link.
| survey_url   = fallback normal provider survey page.
*/
$providerLink = trim((string)($survey['tracking_url'] ?? ''));

if ($providerLink === '') {
    $providerLink = trim((string)($survey['survey_url'] ?? ''));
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
$rewardCurrency = strtoupper(trim((string)($survey['reward_currency'] ?? 'USD')));

if ($rewardCurrency === '') {
    $rewardCurrency = 'USD';
}

$baseRewardAmount = (float)($survey['reward_amount'] ?? 0);
$rewardPercent = startSurveyRewardPercent($isPro);
$userRewardAmount = round($baseRewardAmount * ($rewardPercent / 100), 2);

/*
|--------------------------------------------------------------------------
| Prevent Duplicate Participation
|--------------------------------------------------------------------------
| If the user already started this survey, do not create another row.
| Still redirect them to the provider link so they can continue.
*/
$check = $pdo->prepare("
    SELECT id
    FROM offer_participations
    WHERE user_id = ?
    AND offer_id = ?
    AND offer_type = 'survey'
    LIMIT 1
");

$check->execute([
    (int)$user['id'],
    $surveyId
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
            'survey',
            ?,
            ?,
            'started'
        )
    ");

    $insert->execute([
        (int)$user['id'],
        $surveyId,
        $userRewardAmount,
        $rewardCurrency
    ]);

    createActivity(
        'survey_started',
        activityCountryIcon($user['country'] ?? '') . ' ' . activityDisplayName($user['full_name'] ?? '') . ' started a survey task',
        $user['country'] ?? '',
        activityCountryIcon($user['country'] ?? '')
    );
}

header('Location: ' . $providerLink);
exit;