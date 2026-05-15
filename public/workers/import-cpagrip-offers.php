<?php

define('APP_SECURE', true);

require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/app/includes/providers.php';

$pdo = getJobulanceDB();

$provider = getProviderBySlug('cpagrip');

if (!$provider) {
    die("CPAGrip provider missing.\n");
}

$affiliateId = trim($provider['affiliate_id']);
$key = trim($provider['api_key']);

$url = "https://www.cpagrip.com/common/offer_feed_json.php?user_id={$affiliateId}&pubkey={$key}&tracking_id=test";

$response = file_get_contents($url);

if (!$response) {
    die("Failed to fetch feed.\n");
}

$data = json_decode($response, true);

if (!$data || !isset($data['offers'])) {
    die("Invalid offer feed.\n");
}

$inserted = 0;
$updated = 0;

foreach ($data['offers'] as $offer) {

    $stmt = $pdo->prepare("
        SELECT id
        FROM provider_offers
        WHERE provider_id = ?
        AND provider_offer_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $provider['id'],
        $offer['offer_id']
    ]);

    $existing = $stmt->fetch();

    if ($existing) {

        $updateStmt = $pdo->prepare("
            UPDATE provider_offers
            SET
                title = ?,
                description = ?,
                payout = ?,
                countries = ?,
                tracking_url = ?,
                image_url = ?,
                raw_data = ?,
                updated_at = NOW()
            WHERE id = ?
        ");

        $updateStmt->execute([
            $offer['title'] ?? '',
            $offer['description'] ?? '',
            $offer['payout'] ?? 0,
            $offer['accepted_countries'] ?? '',
            $offer['offerlink'] ?? '',
            $offer['offerphoto'] ?? '',
            json_encode($offer),
            $existing['id']
        ]);

        $updated++;

    } else {

        $insertStmt = $pdo->prepare("
            INSERT INTO provider_offers (
                provider_id,
                provider_offer_id,
                title,
                description,
                payout,
                countries,
                tracking_url,
                image_url,
                raw_data
            )
            VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?
            )
        ");

        $insertStmt->execute([
            $provider['id'],
            $offer['offer_id'],
            $offer['title'] ?? '',
            $offer['description'] ?? '',
            $offer['payout'] ?? 0,
            $offer['accepted_countries'] ?? '',
            $offer['offerlink'] ?? '',
            $offer['offerphoto'] ?? '',
            json_encode($offer)
        ]);

        $inserted++;
    }
}

echo "Import Complete.\n";
echo "Inserted: {$inserted}\n";
echo "Updated: {$updated}\n";