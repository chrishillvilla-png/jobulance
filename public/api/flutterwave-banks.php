<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../../app/includes/auth.php';

requireLogin();

$user = currentUser();

if (!$user) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => 'Login required.'
    ]);
    exit;
}

header('Content-Type: application/json');

function fwBanksCountryCode(string $country): string
{
    $country = strtolower(trim($country));

    return match ($country) {
        'nigeria' => 'NG',
        'ghana' => 'GH',
        'kenya' => 'KE',
        'uganda' => 'UG',
        'tanzania' => 'TZ',
        'south africa' => 'ZA',
        'rwanda' => 'RW',
        'zambia' => 'ZM',
        'cameroon' => 'CM',
        'ivory coast', 'côte d\'ivoire', 'cote d\'ivoire' => 'CI',
        'senegal' => 'SN',
        'egypt' => 'EG',
        'ethiopia' => 'ET',
        'malawi' => 'MW',
        'sierra leone' => 'SL',
        'united states' => 'US',
        'united kingdom' => 'GB',
        'canada' => 'CA',
        default => '',
    };
}

function fwBanksSecretKey(): string
{
    if (defined('FLW_TRANSFER_SECRET_KEY')) {
        return trim((string)FLW_TRANSFER_SECRET_KEY);
    }

    if (defined('FLW_SECRET_KEY')) {
        return trim((string)FLW_SECRET_KEY);
    }

    return '';
}

function fwBanksBaseUrl(): string
{
    if (defined('FLW_TRANSFER_BASE_URL')) {
        return rtrim(trim((string)FLW_TRANSFER_BASE_URL), '/');
    }

    return 'https://api.flutterwave.com';
}

$profileCountry = trim((string)($user['country'] ?? ''));
$countryCode = fwBanksCountryCode($profileCountry);

if ($countryCode === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Your profile country is not currently supported for automatic bank selection.'
    ]);
    exit;
}

$secretKey = fwBanksSecretKey();

if ($secretKey === '' || str_contains($secretKey, 'PASTE_')) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Flutterwave secret key is not configured.'
    ]);
    exit;
}

$cacheDir = __DIR__ . '/../uploads/cache/';

if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0755, true);
}

$cacheFile = $cacheDir . 'flutterwave-banks-' . strtolower($countryCode) . '.json';
$cacheLifetime = 86400; // 24 hours

if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < $cacheLifetime) {
    $cached = file_get_contents($cacheFile);

    if ($cached !== false) {
        echo $cached;
        exit;
    }
}

$url = fwBanksBaseUrl() . '/v3/banks/' . urlencode($countryCode) . '?include_provider_type=1';

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT => 35,
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $secretKey,
        'Accept: application/json',
        'Content-Type: application/json',
    ],
]);

$response = curl_exec($ch);
$error = curl_error($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

if ($response === false || $error !== '') {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Could not connect to Flutterwave bank list.',
        'error' => $error
    ]);
    exit;
}

$data = json_decode($response, true);

if (!is_array($data)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Flutterwave returned invalid bank list response.'
    ]);
    exit;
}

if ($httpCode < 200 || $httpCode >= 300 || strtolower((string)($data['status'] ?? '')) !== 'success') {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $data['message'] ?? 'Flutterwave bank list request failed.',
        'raw' => $data
    ]);
    exit;
}

$banks = [];

foreach (($data['data'] ?? []) as $bank) {
    if (!is_array($bank)) {
        continue;
    }

    $name = trim((string)($bank['name'] ?? ''));
    $code = trim((string)($bank['code'] ?? ''));

    if ($name === '' || $code === '') {
        continue;
    }

    $providerType = strtolower(trim((string)($bank['type'] ?? $bank['provider_type'] ?? 'bank')));

    $banks[] = [
        'name' => $name,
        'code' => $code,
        'type' => $providerType ?: 'bank',
    ];
}

usort($banks, function ($a, $b) {
    return strcasecmp($a['name'], $b['name']);
});

$output = [
    'success' => true,
    'country' => $profileCountry,
    'country_code' => $countryCode,
    'banks' => $banks,
];

$jsonOutput = json_encode($output, JSON_PRETTY_PRINT);

file_put_contents($cacheFile, $jsonOutput);

echo $jsonOutput;