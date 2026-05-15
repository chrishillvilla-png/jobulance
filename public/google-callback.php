<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

if (isLoggedIn()) {
    redirect('complete-profile.php?google=1');
}

if (
    !defined('GOOGLE_CLIENT_ID') ||
    !defined('GOOGLE_CLIENT_SECRET') ||
    !defined('GOOGLE_REDIRECT_URI')
) {
    exit('Google OAuth is not configured.');
}

$pdo = getJobulanceDB();

$error = $_GET['error'] ?? '';
$code = $_GET['code'] ?? '';
$state = $_GET['state'] ?? '';

if ($error !== '') {
    redirect('login.php?google=cancelled');
}

if ($code === '' || $state === '') {
    redirect('login.php?google=invalid');
}

if (
    empty($_SESSION['google_oauth_state']) ||
    !hash_equals($_SESSION['google_oauth_state'], $state)
) {
    redirect('login.php?google=invalid');
}

unset($_SESSION['google_oauth_state']);

function googleOAuthPost(string $url, array $data): ?array
{
    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($data),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/x-www-form-urlencoded',
        ],
        CURLOPT_TIMEOUT => 20,
    ]);

    $response = curl_exec($ch);

    if ($response === false) {
        error_log('Google OAuth curl error: ' . curl_error($ch));
        curl_close($ch);
        return null;
    }

    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $json = json_decode($response, true);

    if ($status < 200 || $status >= 300 || !is_array($json)) {
        error_log('Google OAuth token error: ' . $response);
        return null;
    }

    return $json;
}

function googleOAuthGet(string $url, string $accessToken): ?array
{
    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $accessToken,
        ],
        CURLOPT_TIMEOUT => 20,
    ]);

    $response = curl_exec($ch);

    if ($response === false) {
        error_log('Google OAuth userinfo curl error: ' . curl_error($ch));
        curl_close($ch);
        return null;
    }

    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $json = json_decode($response, true);

    if ($status < 200 || $status >= 300 || !is_array($json)) {
        error_log('Google OAuth userinfo error: ' . $response);
        return null;
    }

    return $json;
}


function googleReferralCandidates(): array
{
    $candidates = [];

    $sources = [
        $_SESSION['jobulance_referral_code'] ?? '',
        $_SESSION['pending_referral_code'] ?? '',
        $_SESSION['referral_code'] ?? '',
        $_SESSION['ref_code'] ?? '',
        $_SESSION['ref'] ?? '',

        $_COOKIE['jobulance_referral_code'] ?? '',
        $_COOKIE['jobulance_ref'] ?? '',
        $_COOKIE['referral_code'] ?? '',
        $_COOKIE['ref_code'] ?? '',
        $_COOKIE['ref'] ?? '',

        $_GET['ref'] ?? '',
        $_GET['r'] ?? '',
    ];

    foreach ($sources as $value) {
        $value = trim((string)$value);

        if ($value !== '') {
            $candidates[] = $value;
        }
    }

    return array_values(array_unique($candidates));
}

function googleResolveReferrerId(PDO $pdo, string $newUserEmail): int
{
    $newUserEmail = strtolower(trim($newUserEmail));

    $idSources = [
        $_SESSION['jobulance_referrer_id'] ?? '',
        $_SESSION['pending_referrer_id'] ?? '',
        $_SESSION['referrer_id'] ?? '',

        $_COOKIE['jobulance_referrer_id'] ?? '',
        $_COOKIE['referrer_id'] ?? '',
    ];

    foreach ($idSources as $value) {
        $possibleId = (int)$value;

        if ($possibleId > 0) {
            $stmt = $pdo->prepare("
                SELECT id, email
                FROM users
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([$possibleId]);
            $referrer = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($referrer && strtolower((string)$referrer['email']) !== $newUserEmail) {
                return (int)$referrer['id'];
            }
        }
    }

    foreach (googleReferralCandidates() as $candidate) {
        $candidate = trim((string)$candidate);

        if ($candidate === '') {
            continue;
        }

        if (ctype_digit($candidate)) {
            $stmt = $pdo->prepare("
                SELECT id, email
                FROM users
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([(int)$candidate]);
        } else {
            $stmt = $pdo->prepare("
                SELECT id, email
                FROM users
                WHERE referral_code = ?
                LIMIT 1
            ");

            $stmt->execute([$candidate]);
        }

        $referrer = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($referrer && strtolower((string)$referrer['email']) !== $newUserEmail) {
            return (int)$referrer['id'];
        }
    }

    return 0;
}

function googleClearReferralMemory(): void
{
    unset(
        $_SESSION['jobulance_referral_code'],
        $_SESSION['pending_referral_code'],
        $_SESSION['referral_code'],
        $_SESSION['ref_code'],
        $_SESSION['ref'],
        $_SESSION['jobulance_referrer_id'],
        $_SESSION['pending_referrer_id'],
        $_SESSION['referrer_id']
    );
}

$tokenData = googleOAuthPost('https://oauth2.googleapis.com/token', [
    'code' => $code,
    'client_id' => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri' => GOOGLE_REDIRECT_URI,
    'grant_type' => 'authorization_code',
]);

if (!$tokenData || empty($tokenData['access_token'])) {
    redirect('login.php?google=failed');
}

$googleUser = googleOAuthGet('https://www.googleapis.com/oauth2/v3/userinfo', $tokenData['access_token']);

if (!$googleUser) {
    redirect('login.php?google=failed');
}

$googleId = trim((string)($googleUser['sub'] ?? ''));
$email = strtolower(trim((string)($googleUser['email'] ?? '')));
$fullName = trim((string)($googleUser['name'] ?? ''));

$emailVerified = (bool)($googleUser['email_verified'] ?? false);

if ($googleId === '' || $email === '' || !$emailVerified) {
    redirect('login.php?google=failed');
}

if ($fullName === '') {
    $fullName = explode('@', $email)[0] ?? 'Google User';
}

/*
|--------------------------------------------------------------------------
| Existing User Check
|--------------------------------------------------------------------------
| If the email already exists, connect Google to that existing account.
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("
    SELECT *
    FROM users
    WHERE email = ?
    LIMIT 1
");
$stmt->execute([$email]);

$user = $stmt->fetch();

if ($user) {
    $update = $pdo->prepare("
        UPDATE users
        SET google_id = ?,
            auth_provider = CASE
                WHEN auth_provider = 'email' THEN 'google'
                ELSE auth_provider
            END,
            email_verified = 1,
            email_verified_at = COALESCE(email_verified_at, NOW()),
            last_login_at = NOW()
        WHERE id = ?
        LIMIT 1
    ");
    $update->execute([$googleId, (int)$user['id']]);

    googleClearReferralMemory();

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];

    redirect('dashboard.php');
}

/*
|--------------------------------------------------------------------------
| New Google User
|--------------------------------------------------------------------------
| Google emails are already verified, so email_verified = 1.
|--------------------------------------------------------------------------
*/
$referralCode = generateReferralCode($fullName);
$defaultCountry = 'Other';
$defaultCurrency = 'USD';

$referredBy = googleResolveReferrerId($pdo, $email);

$randomPassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

$stmt = $pdo->prepare("
    INSERT INTO users
    (
        full_name,
        email,
        password,
        country,
        referral_code,
        referred_by,
        payout_currency,
        partnership_balance_currency,
        offer_balance_currency,
        email_verified,
        email_verified_at,
        google_id,
        auth_provider
    )
    VALUES
    (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), ?, 'google')
");

$stmt->execute([
    $fullName,
    $email,
    $randomPassword,
    $defaultCountry,
    $referralCode,
    $referredBy > 0 ? $referredBy : null,
    $defaultCurrency,
    'USD',
    'USD',
    $googleId
]);

$newUserId = (int)$pdo->lastInsertId();

googleClearReferralMemory();

$displayName = activityDisplayName($fullName);
$countryIcon = activityCountryIcon($defaultCountry);

createActivity(
    'signup',
    $countryIcon . ' ' . $displayName . ' joined with Google',
    $defaultCountry,
    $countryIcon
);

session_regenerate_id(true);
$_SESSION['user_id'] = $newUserId;

redirect('complete-profile.php?google=1');