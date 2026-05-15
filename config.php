<?php
// /config.php
// Keep this file ABOVE public_html on live hosting.

if (!defined('APP_SECURE')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

/*
|--------------------------------------------------------------------------
| Timezone
|--------------------------------------------------------------------------
*/
date_default_timezone_set('Africa/Lagos');

/*
|--------------------------------------------------------------------------
| Application Settings
|--------------------------------------------------------------------------
| APP_ENV:
| - local      = local development
| - staging    = testing server
| - production = live website
|--------------------------------------------------------------------------
*/

define('APP_NAME', 'Jobulance');
define('APP_ENV', 'local');
define('APP_DEBUG', true);

// =========================
// MAIL / SMTP CONFIGURATION
// =========================

define('MAIL_HOST', 'mail.jobulance.com');
define('MAIL_USERNAME', 'new-jobs@jobulance.com');
define('MAIL_PASSWORD', '1F9ree1020#doM22?');
define('MAIL_PORT', 465);
define('MAIL_ENCRYPTION', 'ssl');

define('MAIL_FROM_EMAIL', 'new-jobs@jobulance.com');
define('MAIL_FROM_NAME', 'Jobulance');

define('JOB_FETCH_SECRET', 'local-jobulance-fetch-key');

define('SUPPORT_EMAIL', 'support@jobulance.com');

define('CPX_SECURITY_HASH', 'aSSSvtxzpCl31ujF8Ib6JFcdkZ20Ad8S');
define('CPX_APP_ID', '32992');



define('SMTP_HOST', MAIL_HOST);
define('SMTP_USERNAME', MAIL_USERNAME);
define('SMTP_PASSWORD', MAIL_PASSWORD);
define('SMTP_PORT', MAIL_PORT);
define('SMTP_SECURE', MAIL_ENCRYPTION);

define('MAIL_FROM_ADDRESS', MAIL_FROM_EMAIL);


//--------------------------------------------------------------

define('JOB_ALERT_SECRET', 'local-jobulance-alert-key');

/*
|--------------------------------------------------------------------------
| App URL
|--------------------------------------------------------------------------
| Local:
| http://jobulance.test
|
| Live later:
| https://jobulance.com
|--------------------------------------------------------------------------
*/

define('APP_URL', 'http://localhost/jobulance/public');

/*
|--------------------------------------------------------------------------
| Database Configuration
|--------------------------------------------------------------------------
| Local Laragon values are kept here.
| On live cPanel, replace DB_NAME, DB_USER, DB_PASS.
|--------------------------------------------------------------------------
*/

define('DB_HOST', 'localhost');
define('DB_NAME', 'jobulance_local');
define('DB_USER', 'root');
define('DB_PASS', '');

// =========================
// GOOGLE OAUTH CONFIGURATION
// =========================

define('GOOGLE_CLIENT_ID', '909192398552-1fudmn3330c3pvjd9hidjvtbp9cdqhvs.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', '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');
define('GOOGLE_REDIRECT_URI', APP_URL . '/google-callback.php');


/*
|--------------------------------------------------------------------------
| Security / Session Settings
|--------------------------------------------------------------------------
*/

define('SESSION_NAME', 'JOBULANCE_SESSION');
define('PASSWORD_MIN_LENGTH', 6);

/*
|--------------------------------------------------------------------------
| Currency / Exchange Rate API
|--------------------------------------------------------------------------
| Your ExchangeRate API key is included here for rebuild testing.
| For production, consider regenerating it since it has now been pasted in chat.
|--------------------------------------------------------------------------
*/

define('EXCHANGE_RATE_API_KEY', 'b65883d64e0145d0ff89ad60');
define('EXCHANGE_RATE_API_BASE_URL', 'https://v6.exchangerate-api.com/v6');

define('DEFAULT_CURRENCY', 'USD');
define('NIGERIA_CURRENCY', 'NGN');

/*
|--------------------------------------------------------------------------
| Supported Currency Symbols
|--------------------------------------------------------------------------
*/

define('CURRENCY_SYMBOLS', [
    'USD' => '$',
    'NGN' => '₦',
    'GBP' => '£',
    'CAD' => 'C$',
    'GHS' => '₵',
    'KES' => 'KSh ',
    'ZAR' => 'R'
]);

/*
|--------------------------------------------------------------------------
| Pro Membership Pricing
|--------------------------------------------------------------------------
| Users should only see their own applicable price.
|--------------------------------------------------------------------------
*/

define('PRO_DURATION_DAYS', 30);

define('PRO_PRICE_NIGERIA_AMOUNT', 5000.00);
define('PRO_PRICE_NIGERIA_CURRENCY', 'NGN');

define('PRO_PRICE_TIER_1_AMOUNT', 10.00);
define('PRO_PRICE_TIER_2_AMOUNT', 7.00);
define('PRO_PRICE_TIER_3_AMOUNT', 5.00);

define('PRO_PRICE_DEFAULT_CURRENCY', 'USD');

define('PRO_TIER_1_COUNTRIES', [
    'united states',
    'usa',
    'us',
    'united kingdom',
    'uk',
    'canada',
    'australia',
    'new zealand',
    'ireland',
    'germany',
    'france',
    'netherlands',
    'switzerland',
    'norway',
    'sweden',
    'denmark',
    'singapore',

    // GCC / high-income countries
    'qatar',
    'united arab emirates',
    'saudi arabia',
    'kuwait',
    'bahrain',
    'oman',
]);
define('PRO_TIER_2_COUNTRIES', [
    'ghana',
    'kenya',
    'south africa',
    'india',
    'philippines'
]);

/*
|--------------------------------------------------------------------------
| Partnership / Referral Commission
|--------------------------------------------------------------------------
*/

define('PARTNER_FIRST_PRO_COMMISSION_PERCENT', 50.00);
define('PARTNER_RENEWAL_COMMISSION_PERCENT', 20.00);

define('PARTNER_STATUS_NOT_PARTNER', 'not_partner');
define('PARTNER_STATUS_ACTIVE', 'active');

/*
|--------------------------------------------------------------------------
| Welcome / Activation Bonus
|--------------------------------------------------------------------------
| Current rebuild keeps the welcome bonus as USD unless converted later.
|--------------------------------------------------------------------------
*/

define('WELCOME_BONUS_AMOUNT', 1.00);
define('WELCOME_BONUS_CURRENCY', 'USD');

/*
|--------------------------------------------------------------------------
| Offer / Task Rewards
|--------------------------------------------------------------------------
*/

define('OFFER_TYPE_SURVEY', 'survey');
define('OFFER_TYPE_CPA', 'cpa');

define('OFFER_STATUS_STARTED', 'started');
define('OFFER_STATUS_PENDING_REVIEW', 'pending_review');
define('OFFER_STATUS_APPROVED', 'approved');
define('OFFER_STATUS_REJECTED', 'rejected');

/*
|--------------------------------------------------------------------------
| Flutterwave Configuration
|--------------------------------------------------------------------------
| PAYMENT_MODE:
| - local_test = use local simulated payment
| - flutterwave_test = Flutterwave test mode
| - flutterwave_live = Flutterwave live mode
|
| Replace these keys with real Flutterwave keys when ready.
|--------------------------------------------------------------------------
*/

define('PAYMENT_MODE', 'flutterwave_test');

define('FLW_PUBLIC_KEY', 'FLWPUBK_TEST-d542613b8458fe7ae41f880589e971ff-X');
define('FLW_SECRET_KEY', 'FLWSECK_TEST-6431cfc2d4306fed137b387d9d7242c2-X');
define('FLW_SECRET_HASH', '%freeibjay09?');

define('FLW_BASE_URL', 'https://api.flutterwave.com/v3');

// =========================
// FLUTTERWAVE TRANSFERS / PAYOUTS
// =========================

define('FLW_TRANSFER_ENABLED', false); // keep false until live testing is ready

define('FLW_TRANSFER_MODE', 'sandbox'); // sandbox or live

define('FLW_TRANSFER_SECRET_KEY', 'FLWSECK_TEST-6431cfc2d4306fed137b387d9d7242c2-X');

define('FLW_TRANSFER_BASE_URL', 'https://developersandbox-api.flutterwave.com');

define('FLW_TRANSFER_WEBHOOK_SECRET', 'https://jobulance.com/flutterwave-transfer-webhook.php');

define('FLW_TRANSFER_CALLBACK_URL', APP_URL . '/flutterwave-transfer-webhook.php');


/*
|--------------------------------------------------------------------------
| Payment References
|--------------------------------------------------------------------------
*/

define('PAYMENT_TYPE_PRO_UPGRADE', 'pro_upgrade');
define('PAYMENT_REFERENCE_PREFIX', 'JOBULANCE-PRO');

/*
|--------------------------------------------------------------------------
| Upload Settings
|--------------------------------------------------------------------------
*/

define('UPLOAD_BASE_DIR', __DIR__ . '/public_html/uploads');
define('UPLOAD_BASE_URL', APP_URL . '/uploads');

define('PROMO_MATERIAL_UPLOAD_DIR', 'promo-materials');
define('PROMO_THUMBNAIL_UPLOAD_DIR', 'promo-thumbnails');
define('PROFILE_PHOTO_UPLOAD_DIR', 'profile-photos');

define('MAX_IMAGE_UPLOAD_SIZE', 5 * 1024 * 1024); // 5MB
define('MAX_VIDEO_UPLOAD_SIZE', 50 * 1024 * 1024); // 50MB

define('ALLOWED_IMAGE_MIME_TYPES', [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp'
]);

define('ALLOWED_VIDEO_MIME_TYPES', [
    'video/mp4' => 'mp4',
    'video/webm' => 'webm',
    'video/quicktime' => 'mov'
]);

/*
|--------------------------------------------------------------------------
| Mail Settings
|--------------------------------------------------------------------------
| Keep placeholders for now.
| Later you can connect cPanel SMTP or PHPMailer.
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| Cron / Worker Settings
|--------------------------------------------------------------------------
*/

define('JOB_ALERTS_ENABLED', true);
define('ONLINE_USERS_BOOST_ENABLED', true);
define('ONLINE_USERS_BOOST_STAGE', 'early_stage');

/*
|--------------------------------------------------------------------------
| Database Connection
|--------------------------------------------------------------------------
*/

function getJobulanceDB(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';

        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return $pdo;

    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());

        if (defined('APP_DEBUG') && APP_DEBUG) {
            exit('Database connection error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }

        exit('Database connection error.');
    }
}

/*
|--------------------------------------------------------------------------
| Global Money Formatter
|--------------------------------------------------------------------------
*/

function appCurrencySymbol(string $currency): string
{
    $currency = strtoupper(trim($currency));

    $symbols = CURRENCY_SYMBOLS;

    return $symbols[$currency] ?? ($currency . ' ');
}

function appMoney($amount, string $currency = DEFAULT_CURRENCY): string
{
    return appCurrencySymbol($currency) . number_format((float)$amount, 2);
}

/*
|--------------------------------------------------------------------------
| Pro Price Helper
|--------------------------------------------------------------------------
| This keeps pricing consistent across pay.php and verify-payment.php.
|--------------------------------------------------------------------------
*/

function getProPriceForUser(array $user): array
{
    $country = strtolower(trim((string)($user['country'] ?? '')));

    if ($country === 'nigeria') {
        return [
            'amount' => PRO_PRICE_NIGERIA_AMOUNT,
            'currency' => PRO_PRICE_NIGERIA_CURRENCY,
            'label' => appMoney(PRO_PRICE_NIGERIA_AMOUNT, PRO_PRICE_NIGERIA_CURRENCY),
            'duration_days' => PRO_DURATION_DAYS
        ];
    }

    if (in_array($country, PRO_TIER_1_COUNTRIES, true)) {
        return [
            'amount' => PRO_PRICE_TIER_1_AMOUNT,
            'currency' => PRO_PRICE_DEFAULT_CURRENCY,
            'label' => appMoney(PRO_PRICE_TIER_1_AMOUNT, PRO_PRICE_DEFAULT_CURRENCY),
            'duration_days' => PRO_DURATION_DAYS
        ];
    }

    if (in_array($country, PRO_TIER_2_COUNTRIES, true)) {
        return [
            'amount' => PRO_PRICE_TIER_2_AMOUNT,
            'currency' => PRO_PRICE_DEFAULT_CURRENCY,
            'label' => appMoney(PRO_PRICE_TIER_2_AMOUNT, PRO_PRICE_DEFAULT_CURRENCY),
            'duration_days' => PRO_DURATION_DAYS
        ];
    }

    return [
        'amount' => PRO_PRICE_TIER_3_AMOUNT,
        'currency' => PRO_PRICE_DEFAULT_CURRENCY,
        'label' => appMoney(PRO_PRICE_TIER_3_AMOUNT, PRO_PRICE_DEFAULT_CURRENCY),
        'duration_days' => PRO_DURATION_DAYS
    ];
}

/*
|--------------------------------------------------------------------------
| Local Exchange Rate Fallback
|--------------------------------------------------------------------------
| Used if the live exchange API fails.
|--------------------------------------------------------------------------
*/

function localExchangeRateFallback(string $fromCurrency, string $toCurrency): float
{
    $fromCurrency = strtoupper(trim($fromCurrency));
    $toCurrency = strtoupper(trim($toCurrency));

    if ($fromCurrency === $toCurrency) {
        return 1.000000;
    }

    $ratesFromUsd = [
        'USD' => 1.000000,
        'NGN' => 1360.000000,
        'GHS' => 12.500000,
        'KES' => 130.000000,
        'ZAR' => 18.500000,
        'GBP' => 0.790000,
        'CAD' => 1.370000
    ];

    if (!isset($ratesFromUsd[$fromCurrency]) || !isset($ratesFromUsd[$toCurrency])) {
        return 1.000000;
    }

    $amountInUsd = 1 / $ratesFromUsd[$fromCurrency];

    return round($amountInUsd * $ratesFromUsd[$toCurrency], 6);
}

/*
|--------------------------------------------------------------------------
| Exchange Rate Helper
|--------------------------------------------------------------------------
| Attempts live ExchangeRate API first, then falls back to local rates.
|--------------------------------------------------------------------------
*/

function getExchangeRate(string $fromCurrency, string $toCurrency): float
{
    $fromCurrency = strtoupper(trim($fromCurrency));
    $toCurrency = strtoupper(trim($toCurrency));

    if ($fromCurrency === $toCurrency) {
        return 1.000000;
    }

    if (EXCHANGE_RATE_API_KEY === '') {
        return localExchangeRateFallback($fromCurrency, $toCurrency);
    }

    $url = EXCHANGE_RATE_API_BASE_URL . '/' . EXCHANGE_RATE_API_KEY . '/pair/' . urlencode($fromCurrency) . '/' . urlencode($toCurrency);

    try {
        $context = stream_context_create([
            'http' => [
                'timeout' => 8,
                'ignore_errors' => true,
            ]
        ]);

        $response = @file_get_contents($url, false, $context);

        if (!$response) {
            return localExchangeRateFallback($fromCurrency, $toCurrency);
        }

        $data = json_decode($response, true);

        if (!is_array($data) || ($data['result'] ?? '') !== 'success') {
            return localExchangeRateFallback($fromCurrency, $toCurrency);
        }

        $rate = (float)($data['conversion_rate'] ?? 0);

        if ($rate <= 0) {
            return localExchangeRateFallback($fromCurrency, $toCurrency);
        }

        return round($rate, 6);

    } catch (Throwable $e) {
        error_log('Exchange rate API error: ' . $e->getMessage());
        return localExchangeRateFallback($fromCurrency, $toCurrency);
    }
}

/*
|--------------------------------------------------------------------------
| Payment Mode Helpers
|--------------------------------------------------------------------------
*/

function isLocalPaymentMode(): bool
{
    return PAYMENT_MODE === 'local_test';
}

function isFlutterwaveMode(): bool
{
    return in_array(PAYMENT_MODE, ['flutterwave_test', 'flutterwave_live'], true);
}

/*
|--------------------------------------------------------------------------
| Debug Helper
|--------------------------------------------------------------------------
*/

function appDebugLog(string $message): void
{
    if (defined('APP_DEBUG') && APP_DEBUG) {
        error_log('[Jobulance Debug] ' . $message);
    }
}