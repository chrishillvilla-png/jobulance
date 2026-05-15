<?php

define('APP_SECURE', true);

require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/app/includes/providers.php';
require_once dirname(__DIR__, 2) . '/app/includes/wallet.php';

$pdo = getJobulanceDB();

$provider = getProviderBySlug('cpagrip');

if (!$provider) {
    exit('Provider missing.');
}

/*
|--------------------------------------------------------------------------
| VALIDATE TOKEN
|--------------------------------------------------------------------------
*/

$password = $_POST['password'] ?? $_GET['password'] ?? '';

if ($password !== $provider['postback_token']) {
    exit('Invalid token.');
}

/*
|--------------------------------------------------------------------------
| GET DATA
|--------------------------------------------------------------------------
*/

$trackingCode = $_POST['tracking_id']
    ?? $_GET['tracking_id']
    ?? '';

$payout = (float) (
    $_POST['payout']
    ?? $_GET['payout']
    ?? 0
);

$providerOfferId = $_POST['offer_id']
    ?? $_GET['offer_id']
    ?? '';

$transactionId = $_POST['trans_id']
    ?? $_GET['trans_id']
    ?? uniqid('cpagrip_', true);

if (empty($trackingCode)) {
    exit('Missing tracking code.');
}

/*
|--------------------------------------------------------------------------
| DUPLICATE CHECK
|--------------------------------------------------------------------------
*/

$duplicateStmt = $pdo->prepare("
    SELECT id
    FROM provider_postbacks
    WHERE transaction_id = ?
    LIMIT 1
");

$duplicateStmt->execute([$transactionId]);

if ($duplicateStmt->fetch()) {
    exit('Duplicate postback.');
}

/*
|--------------------------------------------------------------------------
| FIND CLICK
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT *
    FROM offer_clicks
    WHERE tracking_code = ?
    LIMIT 1
");

$stmt->execute([$trackingCode]);

$click = $stmt->fetch();

if (!$click) {
    exit('Click not found.');
}

/*
|--------------------------------------------------------------------------
| STORE POSTBACK
|--------------------------------------------------------------------------
*/

$postbackStmt = $pdo->prepare("
    INSERT INTO provider_postbacks (
        provider,
        transaction_id,
        user_id,
        offer_type,
        reward_amount,
        reward_currency,
        provider_payout_amount,
        provider_payout_currency,
        status,
        raw_payload,
        ip_address,
        user_agent,
        received_at
    )
    VALUES (
        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()
    )
");

$postbackStmt->execute([
    'cpagrip',
    $transactionId,
    $click['user_id'],
    'cpa',
    $payout,
    'USD',
    $payout,
    'USD',
    'received',
    json_encode($_REQUEST),
    $_SERVER['REMOTE_ADDR'] ?? null,
    $_SERVER['HTTP_USER_AGENT'] ?? null
]);

$postbackId = $pdo->lastInsertId();
/*
|--------------------------------------------------------------------------
| CREDIT USER PENDING BALANCE
|--------------------------------------------------------------------------
*/

walletAddTransaction(
    $pdo,
    $click['user_id'],
    'credit',
    'pending',
    'cpa',
    $payout,
    'USD',
    'approved',
    'cpagrip',
    $transactionId,
    'provider_postbacks',
    $postbackId,
    'CPAGrip offer completion reward'
);

echo "Reward credited successfully.";