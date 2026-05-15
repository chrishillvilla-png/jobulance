<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

requireLogin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

if (!isFlutterwaveMode()) {
    redirect(publicUrl('pay.php'));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(publicUrl('pay.php'));
}

if (FLW_SECRET_KEY === '' || str_contains(FLW_SECRET_KEY, 'REPLACE_THIS')) {
    exit('Flutterwave secret key is not configured.');
}

$userId = (int)$user['id'];
$isPro = userHasActivePro($user);
$proStatus = proExpiryStatus($user);

function flwProMoneyLabel(float $amount, string $currency): string
{
    $currency = strtoupper(trim($currency));

    $symbols = [
        'USD' => '$',
        'NGN' => '₦',
        'GBP' => '£',
        'CAD' => 'C$',
        'GHS' => '₵',
        'KES' => 'KSh ',
        'ZAR' => 'R',
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

function flwPricingTierFromBase(array $basePrice): string
{
    $currency = strtoupper(trim((string)($basePrice['currency'] ?? 'USD')));
    $amount = (float)($basePrice['amount'] ?? 10);

    if ($currency === 'NGN') {
        return 'tier3';
    }

    if ($amount <= 5.50) {
        return 'tier3';
    }

    if ($amount <= 7.50) {
        return 'tier2';
    }

    return 'tier1';
}

function flwProPlanOptions(array $basePrice): array
{
    $currency = strtoupper(trim((string)($basePrice['currency'] ?? DEFAULT_CURRENCY)));

    if ($currency === '') {
        $currency = DEFAULT_CURRENCY;
    }

    $monthlyAmount = (float)($basePrice['amount'] ?? 10);
    $tier = flwPricingTierFromBase($basePrice);

    /*
    |--------------------------------------------------------------------------
    | Pro Plan Pricing
    |--------------------------------------------------------------------------
    | Tier 1: Monthly 10, Quarterly 27, Yearly 89
    | Tier 2: Monthly existing country price, Quarterly 19, Yearly 63
    | Tier 3: Monthly existing country price, Quarterly 13, Yearly 44
    |
    | Nigeria exception:
    | - Monthly remains in NGN using the existing configured monthly price.
    | - Quarterly and yearly use Tier 3 USD pricing: $13 and $44.
    |--------------------------------------------------------------------------
    */
    if ($tier === 'tier2') {
        $quarterlyAmount = 19.00;
        $yearlyAmount = 63.00;
    } elseif ($tier === 'tier3') {
        $quarterlyAmount = 13.00;
        $yearlyAmount = 44.00;
    } else {
        $quarterlyAmount = 27.00;
        $yearlyAmount = 89.00;
    }

    $longPlanCurrency = ($currency === 'NGN') ? 'USD' : $currency;

    return [
        'monthly' => [
            'key' => 'monthly',
            'title' => 'Monthly',
            'amount' => $monthlyAmount,
            'currency' => $currency,
            'duration_days' => 30,
        ],
        'quarterly' => [
            'key' => 'quarterly',
            'title' => 'Quarterly',
            'amount' => $quarterlyAmount,
            'currency' => $longPlanCurrency,
            'duration_days' => 90,
        ],
        'yearly' => [
            'key' => 'yearly',
            'title' => 'Yearly',
            'amount' => $yearlyAmount,
            'currency' => $longPlanCurrency,
            'duration_days' => 365,
        ],
    ];
}

/*
|--------------------------------------------------------------------------
| Backend Plan Validation
|--------------------------------------------------------------------------
| Do not trust posted amount, currency, or duration_days.
| We only accept plan_key, then calculate price/duration again here.
|--------------------------------------------------------------------------
*/
$basePrice = getProPriceForUser($user);
$plans = flwProPlanOptions($basePrice);

$planKey = strtolower(trim((string)($_POST['plan_key'] ?? 'monthly')));

if (!isset($plans[$planKey])) {
    $planKey = 'monthly';
}

$selectedPlan = $plans[$planKey];

$amount = (float)$selectedPlan['amount'];
$currency = strtoupper(trim((string)$selectedPlan['currency']));
$durationDays = (int)$selectedPlan['duration_days'];

if ($amount <= 0) {
    exit('Invalid Pro price. Please contact support.');
}

if ($currency === '') {
    $currency = DEFAULT_CURRENCY;
}

if (!in_array($durationDays, [30, 90, 365], true)) {
    exit('Invalid Pro plan duration.');
}

/*
|--------------------------------------------------------------------------
| Payment Reference
|--------------------------------------------------------------------------
| Do not trust frontend amount/currency.
| But reference from pay.php can be accepted only if it belongs to this user.
|--------------------------------------------------------------------------
*/
$postedReference = trim((string)($_POST['payment_reference'] ?? ''));
$expectedPrefix = PAYMENT_REFERENCE_PREFIX . '-' . $userId . '-';

if ($postedReference !== '' && str_starts_with($postedReference, $expectedPrefix)) {
    $txRef = $postedReference;
} else {
    $txRef = PAYMENT_REFERENCE_PREFIX . '-' . $userId . '-' . time();
}

$customerName = trim((string)($user['full_name'] ?? 'Jobulance User'));
$customerEmail = trim((string)($user['email'] ?? ''));

if ($customerEmail === '') {
    exit('Your account email is required before payment can continue.');
}

$redirectUrl = publicUrl('verify-payment.php');

if (!str_starts_with($redirectUrl, 'http://') && !str_starts_with($redirectUrl, 'https://')) {
    $redirectUrl = appUrl('verify-payment.php');
}

$description = $isPro
    ? 'Renew Jobulance Pro access'
    : (!empty($proStatus['is_expired']) ? 'Reactivate Jobulance Pro access' : 'Activate Jobulance Pro access');

$planDescription = $selectedPlan['title'] . ' Jobulance Pro - ' . $durationDays . ' days access';

$payload = [
    'tx_ref' => $txRef,
    'amount' => $amount,
    'currency' => $currency,
    'redirect_url' => $redirectUrl,
    'customer' => [
        'email' => $customerEmail,
        'name' => $customerName,
    ],
    'customizations' => [
        'title' => APP_NAME . ' Pro Membership',
        'description' => $planDescription,
        'logo' => appUrl('assets/images/logo.png'),
    ],
    'meta' => [
        'user_id' => $userId,
        'payment_type' => PAYMENT_TYPE_PRO_UPGRADE,
        'country' => $user['country'] ?? '',
        'plan_key' => $planKey,
        'plan_title' => $selectedPlan['title'],
        'duration_days' => $durationDays,
        'expected_amount' => $amount,
        'expected_currency' => $currency,
        'pro_status' => $isPro ? 'active_renewal' : (!empty($proStatus['is_expired']) ? 'expired_renewal' : 'first_upgrade'),
        'description' => $description,
    ],
];

$ch = curl_init(FLW_BASE_URL . '/payments');

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . FLW_SECRET_KEY,
        'Content-Type: application/json',
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_TIMEOUT => 30,
]);

$response = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

if ($response === false || $curlError !== '') {
    error_log('Flutterwave payment init cURL error: ' . $curlError);
    exit('Could not start payment. Please try again.');
}

$data = json_decode($response, true);

if (!is_array($data)) {
    error_log('Flutterwave payment init invalid JSON: ' . $response);
    exit('Could not start payment. Invalid payment response.');
}

if ($httpCode < 200 || $httpCode >= 300 || ($data['status'] ?? '') !== 'success') {
    error_log('Flutterwave payment init failed: ' . $response);
    exit('Could not start payment. Please try again.');
}

$paymentLink = $data['data']['link'] ?? '';

if ($paymentLink === '') {
    error_log('Flutterwave payment link missing: ' . $response);
    exit('Could not get payment link. Please try again.');
}

header('Location: ' . $paymentLink);
exit;
