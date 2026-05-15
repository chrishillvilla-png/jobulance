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

$pageTitle = 'Admin Surveys';
$extraCss = ['assets/css/admin-surveys.css'];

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
        default => 'Provider Confirmation'
    };
}

function adminSurveyProviderUrl(array $survey): string
{
    $trackingUrl = trim((string)($survey['tracking_url'] ?? ''));

    if ($trackingUrl !== '' && filter_var($trackingUrl, FILTER_VALIDATE_URL)) {
        return $trackingUrl;
    }

    $surveyUrl = trim((string)($survey['survey_url'] ?? ''));

    if ($surveyUrl !== '' && filter_var($surveyUrl, FILTER_VALIDATE_URL)) {
        return $surveyUrl;
    }

    return '';
}

function adminSurveyIsExpired(array $survey): bool
{
    $expiresAt = trim((string)($survey['expires_at'] ?? ''));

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
    $surveyId = (int)($_POST['survey_id'] ?? 0);

    if ($surveyId <= 0) {
        $error = 'Invalid survey selected.';
    } elseif ($action === 'toggle') {

        $stmt = $pdo->prepare("
            UPDATE surveys
            SET is_active = IF(is_active = 1, 0, 1)
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$surveyId]);

        redirect('admin-surveys.php?updated=1');

    } elseif ($action === 'expire') {

        $stmt = $pdo->prepare("
            UPDATE surveys
            SET
                is_active = 0,
                expires_at = COALESCE(expires_at, NOW())
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$surveyId]);

        redirect('admin-surveys.php?expired=1');

    } elseif ($action === 'delete') {

        $stmt = $pdo->prepare("
            DELETE FROM surveys
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$surveyId]);

        redirect('admin-surveys.php?deleted=1');

    } else {
        $error = 'Invalid survey action.';
    }
}

if (($_GET['added'] ?? '') === '1') {
    $success = 'Survey task added successfully.';
}

if (($_GET['edited'] ?? '') === '1') {
    $success = 'Survey task updated successfully.';
}

if (($_GET['updated'] ?? '') === '1') {
    $success = 'Survey task status updated successfully.';
}

if (($_GET['expired'] ?? '') === '1') {
    $success = 'Survey task marked expired and deactivated.';
}

if (($_GET['deleted'] ?? '') === '1') {
    $success = 'Survey task deleted successfully.';
}

$statusFilter = trim($_GET['status'] ?? 'all');

$sql = "
    SELECT *
    FROM surveys
";

if ($statusFilter === 'active') {
    $sql .= " WHERE is_active = 1 AND (expires_at IS NULL OR expires_at > NOW())";
} elseif ($statusFilter === 'inactive') {
    $sql .= " WHERE is_active = 0";
} elseif ($statusFilter === 'expired') {
    $sql .= " WHERE expires_at IS NOT NULL AND expires_at <= NOW()";
} elseif ($statusFilter === 'premium') {
    $sql .= " WHERE is_premium = 1";
} elseif ($statusFilter === 'api') {
    $sql .= " WHERE source_type = 'api'";
} elseif ($statusFilter === 'manual') {
    $sql .= " WHERE source_type = 'manual'";
}

$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute();
$surveys = $stmt->fetchAll(PDO::FETCH_ASSOC);

$countStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(is_active = 1 AND (expires_at IS NULL OR expires_at > NOW())), 0) AS active_total,
        COALESCE(SUM(is_active = 0), 0) AS inactive_total,
        COALESCE(SUM(is_premium = 1), 0) AS premium_total,
        COALESCE(SUM(source_type = 'api'), 0) AS api_total,
        COALESCE(SUM(source_type = 'manual'), 0) AS manual_total,
        COALESCE(SUM(expires_at IS NOT NULL AND expires_at <= NOW()), 0) AS expired_total,
        COALESCE(SUM(provider_payout_amount), 0) AS total_provider_payout,
        COALESCE(SUM(reward_amount), 0) AS total_user_reward
    FROM surveys
");

$counts = $countStmt->fetch(PDO::FETCH_ASSOC);

$totalProviderPayout = (float)($counts['total_provider_payout'] ?? 0);
$totalUserReward = (float)($counts['total_user_reward'] ?? 0);
$totalEstimatedMargin = $totalProviderPayout - $totalUserReward;
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .admin-survey-extra-badge{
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

    .admin-survey-extra-badge.open{
        background:rgba(34,197,94,.09);
        color:#15803d;
        border-color:rgba(34,197,94,.20);
    }

    .admin-survey-extra-badge.warning{
        background:rgba(245,158,11,.10);
        color:#92400e;
        border-color:rgba(245,158,11,.20);
    }

    .admin-survey-extra-badge.expired{
        background:rgba(239,68,68,.08);
        color:#dc2626;
        border-color:rgba(239,68,68,.16);
    }

    .admin-survey-link-row{
        display:flex;
        gap:10px;
        align-items:center;
        flex-wrap:wrap;
        margin-top:12px;
        color:#64748b;
        font-weight:750;
        font-size:.88rem;
    }

    .admin-survey-link-row a{
        color:#1E66F5;
        font-weight:900;
        text-decoration:none;
    }
</style>

<main class="admin-surveys-page">
    <div class="container">

        <section class="admin-surveys-hero">
            <div>
                <span class="admin-surveys-kicker">Admin Surveys</span>
                <h1>Manage Provider Survey Tasks</h1>
                <p>
                    Add, review, activate, deactivate, and manage provider-based survey tasks.
                    Free and Pro users can participate, but Pro members earn a higher reward rate.
                </p>
            </div>

            <a href="admin-add-survey.php" class="admin-add-survey-btn">
                + Add Survey
            </a>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <section class="admin-survey-stats">

            <a href="admin-surveys.php?status=all" class="admin-survey-stat">
                <span>Total Surveys</span>
                <strong><?= number_format((int)($counts['total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-surveys.php?status=active" class="admin-survey-stat green">
                <span>Active</span>
                <strong><?= number_format((int)($counts['active_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-surveys.php?status=inactive" class="admin-survey-stat red">
                <span>Inactive</span>
                <strong><?= number_format((int)($counts['inactive_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-surveys.php?status=premium" class="admin-survey-stat orange">
                <span>Higher Pro Rate</span>
                <strong><?= number_format((int)($counts['premium_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-surveys.php?status=expired" class="admin-survey-stat red">
                <span>Expired</span>
                <strong><?= number_format((int)($counts['expired_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-surveys.php?status=api" class="admin-survey-stat blue">
                <span>API Source</span>
                <strong><?= number_format((int)($counts['api_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-surveys.php?status=manual" class="admin-survey-stat">
                <span>Manual Source</span>
                <strong><?= number_format((int)($counts['manual_total'] ?? 0)) ?></strong>
            </a>

        </section>

        <section class="admin-surveys-card">

            <div class="admin-surveys-card-head">
                <div>
                    <h2>Surveys</h2>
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

                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <a href="admin.php" class="admin-view-surveys-btn">
                        Admin Hub
                    </a>

                    <a href="surveys.php" class="admin-view-surveys-btn">
                        View Public Surveys
                    </a>
                </div>
            </div>

            <div class="admin-surveys-list">

                <?php if (!$surveys): ?>
                    <div class="empty-admin-surveys">
                        No survey tasks found.
                    </div>
                <?php endif; ?>

                <?php foreach ($surveys as $survey): ?>
                    <?php
                        $providerPayoutAmount = (float)($survey['provider_payout_amount'] ?? 0);
                        $providerPayoutCurrency = $survey['provider_payout_currency'] ?? 'USD';

                        $userRewardAmount = (float)($survey['reward_amount'] ?? 0);
                        $userRewardCurrency = $survey['reward_currency'] ?? 'USD';

                        $estimatedMargin = $providerPayoutAmount - $userRewardAmount;

                        $providerUrl = adminSurveyProviderUrl($survey);
                        $hasValidProviderUrl = ($providerUrl !== '');
                        $isExpired = adminSurveyIsExpired($survey);
                        $isActive = ((int)($survey['is_active'] ?? 0) === 1);
                        $isPremium = ((int)($survey['is_premium'] ?? 0) === 1);
                    ?>

                    <article class="admin-survey-item">

                        <div class="admin-survey-main">

                            <div class="admin-survey-title-row">
                                <div>
                                    <h3><?= safe($survey['title']) ?></h3>
                                    <span>
                                        <?= safe($survey['provider'] ?: 'Survey provider') ?>
                                        <?php if (!empty($survey['external_id'])): ?>
                                            • ID: <?= safe($survey['external_id']) ?>
                                        <?php endif; ?>
                                    </span>
                                </div>

                                <div class="admin-survey-badges">
                                    <span class="status-badge <?= $isActive ? 'status-active' : 'status-inactive' ?>">
                                        <?= $isActive ? 'Active' : 'Inactive' ?>
                                    </span>

                                    <?php if ($isPremium): ?>
                                        <span class="status-badge status-premium">
                                            Higher Pro Rate
                                        </span>
                                    <?php else: ?>
                                        <span class="admin-survey-extra-badge open">
                                            Free + Pro
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($hasValidProviderUrl): ?>
                                        <span class="status-badge status-active">
                                            Provider Link Ready
                                        </span>
                                    <?php else: ?>
                                        <span class="admin-survey-extra-badge warning">
                                            Missing/Broken Provider URL
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($isExpired): ?>
                                        <span class="admin-survey-extra-badge expired">
                                            Expired
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="admin-survey-meta">
                                <span><?= safe($survey['country_group'] ?: 'Global') ?></span>
                                <span><?= safe($survey['category'] ?: 'General') ?></span>
                                <span><?= safe($survey['estimated_time'] ?: 'Time varies') ?></span>
                                <span><?= safe(strtoupper($survey['source_type'] ?: 'manual')) ?></span>
                                <span><?= safe(approvalTypeLabel($survey['approval_type'] ?? 'provider_confirmation')) ?></span>

                                <?php if (!empty($survey['expires_at'])): ?>
                                    <span>Expires: <?= safe(date('M j, Y', strtotime($survey['expires_at']))) ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="admin-survey-meta">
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
                                    <?= safe($survey['reward_text'] ?: 'Reward varies') ?>
                                </span>
                            </div>

                            <p>
                                <?= safe(mb_strimwidth($survey['description'] ?? '', 0, 230, '...')) ?>
                            </p>

                            <?php if (!empty($survey['provider_note'])): ?>
                                <p>
                                    <strong>Internal note:</strong>
                                    <?= safe(mb_strimwidth($survey['provider_note'], 0, 180, '...')) ?>
                                </p>
                            <?php endif; ?>

                            <div class="admin-survey-link-row">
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

                        <div class="admin-survey-actions">

                            <a href="surveys.php?search=<?= urlencode($survey['title']) ?>" class="admin-survey-action view">
                                View
                            </a>

                            <a href="admin-edit-survey.php?id=<?= (int)$survey['id'] ?>" class="admin-survey-action edit">
                                Edit
                            </a>

                            <?php if ($hasValidProviderUrl): ?>
                                <a
                                    href="<?= safe($providerUrl) ?>"
                                    class="admin-survey-action view"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    Test Link
                                </a>
                            <?php endif; ?>

                            <form method="post">
                                <input type="hidden" name="survey_id" value="<?= (int)$survey['id'] ?>">
                                <input type="hidden" name="action" value="toggle">

                                <button type="submit" class="admin-survey-action toggle">
                                    <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>

                            <?php if (!$isExpired): ?>
                                <form method="post">
                                    <input type="hidden" name="survey_id" value="<?= (int)$survey['id'] ?>">
                                    <input type="hidden" name="action" value="expire">

                                    <button type="submit" class="admin-survey-action toggle">
                                        Mark Expired
                                    </button>
                                </form>
                            <?php endif; ?>

                            <form method="post" onsubmit="return confirm('Delete this survey permanently? Deactivating is usually safer. Continue?');">
                                <input type="hidden" name="survey_id" value="<?= (int)$survey['id'] ?>">
                                <input type="hidden" name="action" value="delete">

                                <button type="submit" class="admin-survey-action delete">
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
