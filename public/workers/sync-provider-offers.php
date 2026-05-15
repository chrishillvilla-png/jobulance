<?php

define('APP_SECURE', true);

require_once dirname(__DIR__, 2) . '/config.php';

$pdo = getJobulanceDB();

$stmt = $pdo->query("
    SELECT *
    FROM provider_offers
    WHERE status = 'active'
");

$providerOffers = $stmt->fetchAll();

$inserted = 0;
$updated = 0;

foreach ($providerOffers as $offer) {

    $checkStmt = $pdo->prepare("
        SELECT id
        FROM cpa_offers
        WHERE provider_offer_id = ?
        LIMIT 1
    ");

    $checkStmt->execute([$offer['id']]);

    $existing = $checkStmt->fetch();

    if ($existing) {

        $updateStmt = $pdo->prepare("
            UPDATE cpa_offers
            SET
                title = ?,
                description = ?,
                reward_amount = ?,
                provider_payout_amount = ?,
                tracking_url = ?
            WHERE id = ?
        ");

        $updateStmt->execute([
            $offer['title'],
            $offer['description'],
            $offer['payout'],
            $offer['payout'],
            $offer['tracking_url'],
            $existing['id']
        ]);

        $updated++;

    } else {

        $insertStmt = $pdo->prepare("
            INSERT INTO cpa_offers (
                title,
                provider,
                provider_offer_id,
                description,
                reward_amount,
                provider_payout_amount,
                tracking_url,
                source_type,
                approval_type,
                is_active
            )
            VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
            )
        ");

        $insertStmt->execute([
            $offer['title'],
            'CPAGrip',
            $offer['id'],
            $offer['description'],
            $offer['payout'],
            $offer['payout'],
            $offer['tracking_url'],
            'cpagrip',
            'automatic',
            1
        ]);

        $inserted++;
    }
}

echo "Sync Complete.\n";
echo "Inserted: {$inserted}\n";
echo "Updated: {$updated}\n";