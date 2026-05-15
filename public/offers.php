<?php

define('APP_SECURE', true);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/app/includes/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pdo = getJobulanceDB();

$stmt = $pdo->prepare("
    SELECT *
    FROM cpa_offers
    WHERE is_active = 1
    ORDER BY id DESC
");

$stmt->execute();

$offers = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once dirname(__DIR__) . '/app/includes/header.php';

?>

<link rel="stylesheet" href="/jobulance/public/assets/css/cpa.css">

<div class="cpa-page">

    <div class="cpa-page-header">

        <div>
            <h1 class="cpa-title">
                CPA Offer Wall
            </h1>

            <p class="cpa-subtitle">
                Complete simple online tasks and earn rewards.
            </p>
        </div>

    </div>

    <div class="cpa-grid">

        <?php foreach ($offers as $offer): ?>

            <div class="cpa-card">

                <div class="cpa-image-wrap">

                    <?php if (!empty($offer['image_url'])): ?>

                        <img
                            src="<?= htmlspecialchars($offer['image_url']) ?>"
                            class="cpa-image"
                            alt="<?= htmlspecialchars($offer['title']) ?>"
                        >

                    <?php else: ?>

                        <div class="cpa-image-placeholder">
                            CPA OFFER
                        </div>

                    <?php endif; ?>

                </div>

                <div class="cpa-content">

                    <div class="cpa-country">
                        <?= htmlspecialchars($offer['country_group'] ?? 'Global') ?>
                    </div>

                    <h3 class="cpa-offer-title">
                        <?= htmlspecialchars($offer['title']) ?>
                    </h3>

                    <div class="cpa-description">
                        <?= htmlspecialchars($offer['description']) ?>
                    </div>

                    <div class="cpa-bottom">

                        <div class="cpa-payout">
                            $<?= number_format((float)$offer['reward_amount'], 2) ?>
                        </div>

                        <a
                            href="/jobulance/public/offer-click.php?offer=<?= (int)$offer['id'] ?>"
                            class="cpa-button"
                        >
                            Start Offer
                        </a>

                    </div>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

</div>

require_once dirname(__DIR__) . '/app/includes/footer.php';