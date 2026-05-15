<?php

define('APP_SECURE', true);

require_once dirname(__DIR__) . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pdo = getJobulanceDB();

if (!isset($_GET['offer'])) {
    exit('Offer missing.');
}

$offerId = (int) $_GET['offer'];

$stmt = $pdo->prepare("
    SELECT *
    FROM cpa_offers
    WHERE id = ?
    AND is_active = 1
    LIMIT 1
");

$stmt->execute([$offerId]);

$offer = $stmt->fetch();

if (!$offer) {
    exit('Offer not found.');
}

if (empty($offer['tracking_url'])) {
    exit('Tracking URL missing.');
}

if (
    !isset($_SESSION['user_id'])
    || (int)$_SESSION['user_id'] <= 0
) {
    exit('Login required.');
}

$userId = (int)$_SESSION['user_id'];

/*
|--------------------------------------------------------------------------
| UNIQUE TRACKING CODE
|--------------------------------------------------------------------------
*/

$trackingCode = uniqid(
    'trk_' . $userId . '_',
    true
);

/*
|--------------------------------------------------------------------------
| STORE CLICK
|--------------------------------------------------------------------------
*/

$insertStmt = $pdo->prepare("
    INSERT INTO offer_clicks (
        user_id,
        cpa_offer_id,
        provider_offer_id,
        tracking_code,
        ip_address,
        user_agent
    )
    VALUES (
        ?, ?, ?, ?, ?, ?
    )
");

$insertStmt->execute([
    $userId,
    $offer['id'],
    $offer['provider_offer_id'],
    $trackingCode,
    $_SERVER['REMOTE_ADDR'] ?? null,
    $_SERVER['HTTP_USER_AGENT'] ?? null
]);

/*
|--------------------------------------------------------------------------
| REPLACE TRACKING ID
|--------------------------------------------------------------------------
*/

$trackingUrl = str_replace(
    'tracking_id=test',
    'tracking_id=' . urlencode($trackingCode),
    $offer['tracking_url']
);

/*
|--------------------------------------------------------------------------
| REDIRECT USER
|--------------------------------------------------------------------------
*/

header("Location: " . $trackingUrl);
exit;