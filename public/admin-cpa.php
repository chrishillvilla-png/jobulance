<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

requireLogin();
requireAdmin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

$pdo = getJobulanceDB();

$pageTitle = 'Admin CPA Offers';
$extraCss = ['assets/css/admin-cpa.css'];

$success = '';
$error = '';

function moneyLabel($amount, $currency = 'USD'): string
{
    $amount = (float)$amount;
    $currency = strtoupper(trim((string)$currency));

    $symbols = [
        'USD' => '$',
        'NGN' => '₦',
        'GBP' => '£',
        'CAD' => 'C$',
        'GHS' => '₵',
        'KES' => 'KSh ',
        'ZAR' => 'R'
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

function approvalTypeLabel($approvalType): string
{
    $approvalType = trim((string)$approvalType);

    return match ($approvalType) {
        'provider_confirmation' => 'Provider Confirmation',
        'provider_postback' => 'Provider Postback',
        'api_status_check' => 'API Status Check',
        'manual_review' => 'Manual Review',
        default => 'Manual Review'
    };
}

function adminCpaProviderUrl(array $offer): string
{
    $trackingUrl = trim((string)($offer['tracking_url'] ?? ''));

    if ($trackingUrl !== '' && filter_var($trackingUrl, FILTER_VALIDATE_URL)) {
        return $trackingUrl;
    }

    $offerUrl = trim((string)($offer['offer_url'] ?? ''));

    if ($offerUrl !== '' && filter_var($offerUrl, FILTER_VALIDATE_URL)) {
        return $offerUrl;
    }

    return '';
}

function adminCpaIsExpired(array $offer): bool
{
    $expiresAt = trim((string)($offer['expires_at'] ?? ''));

    if ($expiresAt === '') {
        return false;
    }

    $timestamp = strtotime($expiresAt);

    if (!$timestamp) {
        return false;
    }

    return $timestamp <= time();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = trim($_POST['action'] ?? '');
    $offerId = (int)($_POST['offer_id'] ?? 0);

    if ($offerId <= 0) {
        $error = 'Invalid CPA item selected.';
    } elseif ($action === 'toggle') {

        $stmt = $pdo->prepare("
            UPDATE cpa_offers
            SET is_active = IF(is_active = 1, 0, 1)
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$offerId]);

        redirect('admin-cpa.php?updated=1');

    } elseif ($action === 'expire') {

        $stmt = $pdo->prepare("
            UPDATE cpa_offers
            SET
                is_active = 0,
                expires_at = COALESCE(expires_at, NOW())
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$offerId]);

        redirect('admin-cpa.php?expired=1');

    } elseif ($action === 'delete') {

        $stmt = $pdo->prepare("
            DELETE FROM cpa_offers
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$offerId]);

        redirect('admin-cpa.php?deleted=1');

    } else {
        $error = 'Invalid CPA action.';
    }
}

if (($_GET['added'] ?? '') === '1') {
    $success = 'CPA task added successfully.';
}

if (($_GET['edited'] ?? '') === '1') {
    $success = 'CPA task updated successfully.';
}

if (($_GET['updated'] ?? '') === '1') {
    $success = 'CPA task status updated successfully.';
}

if (($_GET['expired'] ?? '') === '1') {
    $success = 'CPA task marked expired and deactivated.';
}

if (($_GET['deleted'] ?? '') === '1') {
    $success = 'CPA task deleted successfully.';
}

$statusFilter = trim($_GET['status'] ?? 'all');

$sql = "
    SELECT *
    FROM cpa_offers
";

if ($statusFilter === 'active') {
    $sql .= " WHERE is_active = 1 AND (expires_at IS NULL OR expires_at > NOW())";
} elseif ($statusFilter === 'inactive') {
    $sql .= " WHERE is_active = 0";
} elseif ($statusFilter === 'premium') {
    $sql .= " WHERE is_premium = 1";
} elseif ($statusFilter === 'tutorial') {
    $sql .= " WHERE is_tutorial = 1";
} elseif ($statusFilter === 'expired') {
    $sql .= " WHERE expires_at IS NOT NULL AND expires_at <= NOW()";
} elseif ($statusFilter === 'api') {
    $sql .= " WHERE source_type = 'api'";
} elseif ($statusFilter === 'manual') {
    $sql .= " WHERE source_type = 'manual'";
}

$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute();
$offers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$countStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(is_active = 1 AND (expires_at IS NULL OR expires_at > NOW())), 0) AS active_total,
        COALESCE(SUM(is_active = 0), 0) AS inactive_total,
        COALESCE(SUM(is_premium = 1), 0) AS premium_total,
        COALESCE(SUM(is_tutorial = 1), 0) AS tutorial_total,
        COALESCE(SUM(is_tutorial = 0), 0) AS offer_total,
        COALESCE(SUM(source_type = 'api'), 0) AS api_total,
        COALESCE(SUM(source_type = 'manual'), 0) AS manual_total,
        COALESCE(SUM(expires_at IS NOT NULL AND expires_at <= NOW()), 0) AS expired_total,
        COALESCE(SUM(provider_payout_amount), 0) AS total_provider_payout,
        COALESCE(SUM(reward_amount), 0) AS total_user_reward
    FROM cpa_offers
");

$counts = $countStmt->fetch(PDO::FETCH_ASSOC);

$totalProviderPayout = (float)($counts['total_provider_payout'] ?? 0);
$totalUserReward = (float)($counts['total_user_reward'] ?? 0);
$totalEstimatedMargin = $totalProviderPayout - $totalUserReward;
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .admin-cpa-extra-badge{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        padding:7px 10px;
        border-radius:999px;
        font-size:.78rem;
        font-weight:950;
        background:#f8fbff;
        color:#334155;
        border:1px solid #dbeafe;
        white-space:nowrap;
    }

    .admin-cpa-extra-badge.open{
        background:rgba(34,197,94,.09);
        color:#15803d;
        border-color:rgba(34,197,94,.20);
    }

    .admin-cpa-extra-badge.warning{
        background:rgba(245,158,11,.10);
        color:#92400e;
        border-color:rgba(245,158,11,.20);
    }

    .admin-cpa-extra-badge.expired{
        background:rgba(239,68,68,.08);
        color:#dc2626;
        border-color:rgba(239,68,68,.16);
    }

    .admin-cpa-link-row{
        display:flex;
        gap:10px;
        align-items:center;
        flex-wrap:wrap;
        margin-top:12px;
        color:#64748b;
        font-weight:750;
        font-size:.88rem;
    }

    .admin-cpa-link-row a{
        color:#1E66F5;
        font-weight:900;
        text-decoration:none;
    }
</style>

<main class="admin-cpa-page">
    <div class="container">

        <section class="admin-cpa-hero">
            <div>
                <span class="admin-cpa-kicker">Admin CPA</span>
                <h1>Manage Provider CPA Tasks</h1>
                <p>
                    Add, review, activate, deactivate, and manage provider-based CPA tasks.
                    Free and Pro users can participate, but Pro members earn a higher reward rate.
                </p>
            </div>

            <a href="admin-add-cpa.php" class="admin-add-cpa-btn">
                + Add CPA Offer
            </a>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <section class="admin-cpa-stats">

            <a href="admin-cpa.php?status=all" class="admin-cpa-stat">
                <span>Total Items</span>
                <strong><?= number_format((int)($counts['total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-cpa.php?status=active" class="admin-cpa-stat green">
                <span>Active</span>
                <strong><?= number_format((int)($counts['active_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-cpa.php?status=inactive" class="admin-cpa-stat red">
                <span>Inactive</span>
                <strong><?= number_format((int)($counts['inactive_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-cpa.php?status=premium" class="admin-cpa-stat orange">
                <span>Higher Pro Rate</span>
                <strong><?= number_format((int)($counts['premium_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-cpa.php?status=tutorial" class="admin-cpa-stat blue">
                <span>Tutorials</span>
                <strong><?= number_format((int)($counts['tutorial_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-cpa.php?status=expired" class="admin-cpa-stat red">
                <span>Expired</span>
                <strong><?= number_format((int)($counts['expired_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-cpa.php?status=api" class="admin-cpa-stat">
                <span>API Source</span>
                <strong><?= number_format((int)($counts['api_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-cpa.php?status=manual" class="admin-cpa-stat">
                <span>Manual Source</span>
                <strong><?= number_format((int)($counts['manual_total'] ?? 0)) ?></strong>
            </a>

        </section>

        <section class="admin-cpa-card">

            <div class="admin-cpa-card-head">
                <div>
                    <h2>CPA Items</h2>
                    <p>
                        Current filter:
                        <strong><?= safe(ucfirst($statusFilter)) ?></strong>
                        • Provider Payout:
                        <strong><?= moneyLabel($totalProviderPayout, 'USD') ?></strong>
                        • User Rewards:
                        <strong><?= moneyLabel($totalUserReward, 'USD') ?></strong>
                        • Est. Margin:
                        <strong><?= moneyLabel($totalEstimatedMargin, 'USD') ?></strong>
                    </p>
                </div>

                <div class="admin-cpa-head-actions">
                    <a href="admin.php" class="admin-view-cpa-btn dark">
                        Admin Hub
                    </a>

                    <a href="cpa.php" class="admin-view-cpa-btn">
                        Public CPA Offers
                    </a>

                    <a href="cpa-guide.php" class="admin-view-cpa-btn dark">
                        CPA Guide
                    </a>
                </div>
            </div>

            <div class="admin-cpa-list">

                <?php if (!$offers): ?>
                    <div class="empty-admin-cpa">
                        No CPA tasks found.
                    </div>
                <?php endif; ?>

                <?php foreach ($offers as $offer): ?>
                    <?php
                        $providerPayoutAmount = (float)($offer['provider_payout_amount'] ?? 0);
                        $providerPayoutCurrency = $offer['provider_payout_currency'] ?? 'USD';

                        $userRewardAmount = (float)($offer['reward_amount'] ?? 0);
                        $userRewardCurrency = $offer['reward_currency'] ?? 'USD';

                        $estimatedMargin = $providerPayoutAmount - $userRewardAmount;

                        $providerUrl = adminCpaProviderUrl($offer);
                        $hasValidProviderUrl = ($providerUrl !== '');
                        $isExpired = adminCpaIsExpired($offer);
                        $isActive = ((int)($offer['is_active'] ?? 0) === 1);
                        $isTutorial = ((int)($offer['is_tutorial'] ?? 0) === 1);
                        $isPremium = ((int)($offer['is_premium'] ?? 0) === 1);
                    ?>

                    <article class="admin-cpa-item">

                        <div class="admin-cpa-main">

                            <div class="admin-cpa-title-row">
                                <div>
                                    <h3><?= safe($offer['title']) ?></h3>
                                    <span>
                                        <?= safe($offer['provider'] ?: 'CPA provider') ?>
                                        <?php if (!empty($offer['external_id'])): ?>
                                            • ID: <?= safe($offer['external_id']) ?>
                                        <?php endif; ?>
                                    </span>
                                </div>

                                <div class="admin-cpa-badges">
                                    <span class="status-badge <?= $isActive ? 'status-active' : 'status-inactive' ?>">
                                        <?= $isActive ? 'Active' : 'Inactive' ?>
                                    </span>

                                    <?php if ($isTutorial): ?>
                                        <span class="status-badge status-tutorial">
                                            Tutorial
                                        </span>
                                    <?php else: ?>
                                        <span class="admin-cpa-extra-badge open">
                                            Free + Pro
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($isPremium): ?>
                                        <span class="status-badge status-premium">
                                            Higher Pro Rate
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($hasValidProviderUrl): ?>
                                        <span class="status-badge status-active">
                                            Provider Link Ready
                                        </span>
                                    <?php else: ?>
                                        <span class="admin-cpa-extra-badge warning">
                                            Missing/Broken Provider URL
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($isExpired): ?>
                                        <span class="admin-cpa-extra-badge expired">
                                            Expired
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="admin-cpa-meta">
                                <span><?= safe($offer['country_group'] ?: 'Global') ?></span>
                                <span><?= safe($offer['category'] ?: 'General') ?></span>
                                <span><?= safe($offer['difficulty'] ?: 'Beginner') ?></span>
                                <span><?= safe(strtoupper($offer['source_type'] ?: 'manual')) ?></span>
                                <span><?= safe(approvalTypeLabel($offer['approval_type'] ?? 'manual_review')) ?></span>

                                <?php if (!empty($offer['expires_at'])): ?>
                                    <span>Expires: <?= safe(date('M j, Y', strtotime($offer['expires_at']))) ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="admin-cpa-meta">
                                <span>
                                    Provider Pays:
                                    <?= safe(moneyLabel($providerPayoutAmount, $providerPayoutCurrency)) ?>
                                </span>

                                <span>
                                    Base User Reward:
                                    <?= safe(moneyLabel($userRewardAmount, $userRewardCurrency)) ?>
                                </span>

                                <span>
                                    Est. Margin:
                                    <?= safe(moneyLabel($estimatedMargin, $providerPayoutCurrency)) ?>
                                </span>

                                <span>
                                    Public Text:
                                    <?= safe($offer['payout_text'] ?: 'Reward varies') ?>
                                </span>
                            </div>

                            <?php if (!empty($offer['required_action'])): ?>
                                <div class="admin-cpa-meta">
                                    <span>
                                        Required Action:
                                        <?= safe($offer['required_action']) ?>
                                    </span>
                                </div>
                            <?php endif; ?>

                            <p>
                                <?= safe(mb_strimwidth($offer['description'] ?? '', 0, 230, '...')) ?>
                            </p>

                            <?php if (!empty($offer['provider_note'])): ?>
                                <p>
                                    <strong>Internal note:</strong>
                                    <?= safe(mb_strimwidth($offer['provider_note'], 0, 180, '...')) ?>
                                </p>
                            <?php endif; ?>

                            <div class="admin-cpa-link-row">
                                <?php if ($hasValidProviderUrl): ?>
                                    <span>Provider URL:</span>
                                    <a href="<?= safe($providerUrl) ?>" target="_blank" rel="noopener">
                                        Open provider/tracking link
                                    </a>
                                <?php else: ?>
                                    <span>Provider/tracking URL is missing or invalid.</span>
                                <?php endif; ?>
                            </div>

                        </div>

                        <div class="admin-cpa-actions">

                            <a href="cpa.php?search=<?= urlencode($offer['title']) ?>" class="admin-cpa-action view">
                                View
                            </a>

                            <a href="admin-edit-cpa.php?id=<?= (int)$offer['id'] ?>" class="admin-cpa-action edit">
                                Edit
                            </a>

                            <?php if ($hasValidProviderUrl): ?>
                                <a
                                    href="<?= safe($providerUrl) ?>"
                                    class="admin-cpa-action view"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    Test Link
                                </a>
                            <?php endif; ?>

                            <form method="post">
                                <input type="hidden" name="offer_id" value="<?= (int)$offer['id'] ?>">
                                <input type="hidden" name="action" value="toggle">

                                <button type="submit" class="admin-cpa-action toggle">
                                    <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>

                            <?php if (!$isExpired): ?>
                                <form method="post">
                                    <input type="hidden" name="offer_id" value="<?= (int)$offer['id'] ?>">
                                    <input type="hidden" name="action" value="expire">

                                    <button type="submit" class="admin-cpa-action toggle">
                                        Mark Expired
                                    </button>
                                </form>
                            <?php endif; ?>

                            <form method="post" onsubmit="return confirm('Delete this CPA item permanently? Deactivating is usually safer. Continue?');">
                                <input type="hidden" name="offer_id" value="<?= (int)$offer['id'] ?>">
                                <input type="hidden" name="action" value="delete">

                                <button type="submit" class="admin-cpa-action delete">
                                    Delete
                                </button>
                            </form>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
