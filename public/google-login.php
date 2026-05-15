<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

if (isLoggedIn()) {
    redirect('dashboard.php');
}

if (
    !defined('GOOGLE_CLIENT_ID') ||
    !defined('GOOGLE_CLIENT_SECRET') ||
    !defined('GOOGLE_REDIRECT_URI')
) {
    exit('Google OAuth is not configured.');
}

/*
|--------------------------------------------------------------------------
| Preserve Referral Before Leaving For Google
|--------------------------------------------------------------------------
| OAuth sends the visitor away from Jobulance and back again. So if a referral
| code/id is present, keep it in session + cookie before redirecting to Google.
|--------------------------------------------------------------------------
*/
$incomingRef = trim((string)($_GET['ref'] ?? $_GET['r'] ?? $_GET['referral'] ?? ''));

if ($incomingRef !== '') {
    $_SESSION['jobulance_referral_code'] = $incomingRef;
    $_SESSION['pending_referral_code'] = $incomingRef;

    setcookie('jobulance_referral_code', $incomingRef, [
        'expires' => time() + (60 * 60 * 24 * 30),
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

$_SESSION['google_oauth_state'] = bin2hex(random_bytes(32));

$params = [
    'client_id' => GOOGLE_CLIENT_ID,
    'redirect_uri' => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope' => 'openid email profile',
    'state' => $_SESSION['google_oauth_state'],
    'access_type' => 'online',
    'prompt' => 'select_account',
];

$googleUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);

header('Location: ' . $googleUrl);
exit;
