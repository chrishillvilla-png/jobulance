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
$offer = $stmt->fetch();

if (!$offer) {
    redirect('cpa.php');
}

$isPro = ((int)$user['is_pro'] === 1);

if ((int)$offer['is_premium'] === 1 && !$isPro) {
    redirect('pay.php');
}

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

$existing = $check->fetch();

if (!$existing) {
    $insert = $pdo->prepare("
        INSERT INTO offer_participations
        (user_id, offer_id, offer_type, reward_amount, reward_currency, status)
        VALUES (?, ?, 'cpa', ?, ?, 'started')
    ");

    $insert->execute([
        (int)$user['id'],
        $offerId,
        (float)$offer['reward_amount'],
        $offer['reward_currency'] ?: 'USD'
    ]);

    createActivity(
        'cpa_started',
        activityCountryIcon($user['country'] ?? '') . ' ' . activityDisplayName($user['full_name'] ?? '') . ' started a CPA offer',
        $user['country'] ?? '',
        activityCountryIcon($user['country'] ?? '')
    );
}

redirect('my-offers.php?started=1');