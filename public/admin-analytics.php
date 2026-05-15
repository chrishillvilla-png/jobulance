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

$pageTitle = 'Admin Analytics';
$extraCss = ['assets/css/admin-analytics.css'];

function analyticsCount(PDO $pdo, string $sql): int
{
    try {
        return (int)$pdo->query($sql)->fetchColumn();
    } catch (Throwable $e) {
        error_log('Analytics count error: ' . $e->getMessage());
        return 0;
    }
}

function analyticsSum(PDO $pdo, string $sql): float
{
    try {
        return (float)$pdo->query($sql)->fetchColumn();
    } catch (Throwable $e) {
        error_log('Analytics sum error: ' . $e->getMessage());
        return 0.00;
    }
}

$totalUsers = analyticsCount($pdo, "SELECT COUNT(*) FROM users");
$proUsers = analyticsCount($pdo, "SELECT COUNT(*) FROM users WHERE is_pro = 1");
$freeUsers = analyticsCount($pdo, "SELECT COUNT(*) FROM users WHERE is_pro = 0");
$adminUsers = analyticsCount($pdo, "SELECT COUNT(*) FROM users WHERE is_admin = 1");

$totalJobs = analyticsCount($pdo, "SELECT COUNT(*) FROM jobs");
$activeJobs = analyticsCount($pdo, "SELECT COUNT(*) FROM jobs WHERE is_active = 1");
$inactiveJobs = analyticsCount($pdo, "SELECT COUNT(*) FROM jobs WHERE is_active = 0");
$premiumJobs = analyticsCount($pdo, "SELECT COUNT(*) FROM jobs WHERE is_premium = 1");

$savedJobs = analyticsCount($pdo, "SELECT COUNT(*) FROM saved_jobs");
$appliedJobs = analyticsCount($pdo, "SELECT COUNT(*) FROM applied_jobs");
$jobAlerts = analyticsCount($pdo, "SELECT COUNT(*) FROM job_alerts");
$alertLogs = analyticsCount($pdo, "SELECT COUNT(*) FROM job_alert_logs");

$totalCommissions = analyticsCount($pdo, "SELECT COUNT(*) FROM referral_commissions");
$totalCommissionAmount = analyticsSum($pdo, "SELECT COALESCE(SUM(commission_amount), 0) FROM referral_commissions");

$totalWithdrawals = analyticsCount($pdo, "SELECT COUNT(*) FROM withdrawal_requests");
$pendingWithdrawals = analyticsCount($pdo, "SELECT COUNT(*) FROM withdrawal_requests WHERE status = 'pending'");
$paidWithdrawals = analyticsCount($pdo, "SELECT COUNT(*) FROM withdrawal_requests WHERE status = 'paid'");
$totalWithdrawalAmount = analyticsSum($pdo, "SELECT COALESCE(SUM(amount), 0) FROM withdrawal_requests");
$paidWithdrawalAmount = analyticsSum($pdo, "SELECT COALESCE(SUM(amount), 0) FROM withdrawal_requests WHERE status = 'paid'");

$totalPartnershipBalance = analyticsSum($pdo, "SELECT COALESCE(SUM(partnership_balance), 0) FROM users");
$totalOfferBalance = analyticsSum($pdo, "SELECT COALESCE(SUM(offer_balance), 0) FROM users");
$totalUserBalances = $totalPartnershipBalance + $totalOfferBalance;
$totalActivities = analyticsCount($pdo, "SELECT COUNT(*) FROM live_activities");
$realOnlineUsers = getRealOnlineUsersCount();
$publicOnlineUsers = getBoostedOnlineUsersCount();

$latestUsersStmt = $pdo->query("
    SELECT full_name, email, country, is_pro, created_at
    FROM users
    ORDER BY created_at DESC
    LIMIT 5
");
$latestUsers = $latestUsersStmt->fetchAll();

$latestCommissionsStmt = $pdo->query("
    SELECT 
        referral_commissions.*,
        referrer.full_name AS referrer_name,
        referred.full_name AS referred_name
    FROM referral_commissions
    LEFT JOIN users AS referrer ON referrer.id = referral_commissions.referrer_user_id
    LEFT JOIN users AS referred ON referred.id = referral_commissions.referred_user_id
    ORDER BY referral_commissions.created_at DESC
    LIMIT 5
");
$latestCommissions = $latestCommissionsStmt->fetchAll();

$latestActivities = getLatestActivities(6);
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="analytics-page">
    <div class="container">

        <section class="analytics-hero">
            <div>
                <span class="analytics-kicker">Admin Analytics</span>

                <h1>Platform Overview</h1>

                <p>
                    Monitor Jobulance users, jobs, referrals, withdrawals, alerts, and live platform activity from one clean analytics view.
                </p>
            </div>

            <a href="admin.php" class="analytics-back-btn">
                ← Admin Hub
            </a>
        </section>

        <section class="analytics-grid">

            <div class="analytics-card">
                <span>Total Users</span>
                <strong><?= number_format($totalUsers) ?></strong>
                <small><?= number_format($proUsers) ?> Pro • <?= number_format($freeUsers) ?> Free</small>
            </div>

            <div class="analytics-card blue">
                <span>Pro Users</span>
                <strong><?= number_format($proUsers) ?></strong>
                <small><?= number_format($adminUsers) ?> admin account(s)</small>
            </div>

            <div class="analytics-card">
                <span>Total Jobs</span>
                <strong><?= number_format($totalJobs) ?></strong>
                <small><?= number_format($activeJobs) ?> active • <?= number_format($inactiveJobs) ?> inactive</small>
            </div>

            <div class="analytics-card red">
                <span>Premium Jobs</span>
                <strong><?= number_format($premiumJobs) ?></strong>
                <small>Jobs requiring Pro apply access</small>
            </div>

            <div class="analytics-card green">
                <span>Saved Jobs</span>
                <strong><?= number_format($savedJobs) ?></strong>
                <small>User-saved opportunities</small>
            </div>

            <div class="analytics-card green">
                <span>Applied Jobs</span>
                <strong><?= number_format($appliedJobs) ?></strong>
                <small>Marked applications</small>
            </div>

            <div class="analytics-card blue">
                <span>Job Alerts</span>
                <strong><?= number_format($jobAlerts) ?></strong>
                <small><?= number_format($alertLogs) ?> preview log(s)</small>
            </div>

            <div class="analytics-card">
                <span>Live Activities</span>
                <strong><?= number_format($totalActivities) ?></strong>
                <small><?= number_format($publicOnlineUsers) ?> public online • <?= number_format($realOnlineUsers) ?> real</small>
            </div>

        </section>

        <section class="analytics-money-grid">

            <div class="analytics-money-card">
                <span>Partnership Balance</span>
                <strong>$<?= number_format($totalPartnershipBalance, 2) ?></strong>
                <small>Referral and partnership earnings</small>
            </div>

            <div class="analytics-money-card">
                <span>Offer Balance</span>
                <strong>$<?= number_format($totalOfferBalance, 2) ?></strong>
                <small>CPA and survey task earnings</small>
            </div>

            <div class="analytics-money-card">
                <span>Total User Balances</span>
                <strong>$<?= number_format($totalUserBalances, 2) ?></strong>
                <small>Partnership + Offer balances</small>
            </div>

            <div class="analytics-money-card">
                <span>Referral Commission Amount</span>
                <strong>$<?= number_format($totalCommissionAmount, 2) ?></strong>
                <small><?= number_format($totalCommissions) ?> commission record(s)</small>
            </div>

            <div class="analytics-money-card">
                <span>Withdrawal Requests</span>
                <strong><?= number_format($totalWithdrawals) ?></strong>
                <small><?= number_format($pendingWithdrawals) ?> pending • <?= number_format($paidWithdrawals) ?> paid</small>
            </div>

            <div class="analytics-money-card">
                <span>Withdrawal Amounts</span>
                <strong>$<?= number_format($totalWithdrawalAmount, 2) ?></strong>
                <small>$<?= number_format($paidWithdrawalAmount, 2) ?> marked paid</small>
            </div>

        </section>

        <div class="analytics-main-grid">

            <section class="analytics-panel">
                <div class="analytics-panel-head">
                    <div>
                        <h2>Latest Users</h2>
                        <p>Newest registered accounts.</p>
                    </div>

                    <a href="admin-users.php">View Users</a>
                </div>

                <div class="analytics-list">

                    <?php if (!$latestUsers): ?>
                        <div class="analytics-empty">No users yet.</div>
                    <?php endif; ?>

                    <?php foreach ($latestUsers as $member): ?>
                        <div class="analytics-list-item">
                            <div>
                                <strong><?= safe($member['full_name']) ?></strong>
                                <span><?= safe($member['email']) ?> • <?= safe($member['country'] ?: 'No country') ?></span>
                            </div>

                            <small class="<?= ((int)$member['is_pro'] === 1) ? 'good' : 'neutral' ?>">
                                <?= ((int)$member['is_pro'] === 1) ? 'Pro' : 'Free' ?>
                            </small>
                        </div>
                    <?php endforeach; ?>

                </div>
            </section>

            <section class="analytics-panel">
                <div class="analytics-panel-head">
                    <div>
                        <h2>Latest Commissions</h2>
                        <p>Recent referral commission records.</p>
                    </div>

                    <a href="partners.php">Partner Page</a>
                </div>

                <div class="analytics-list">

                    <?php if (!$latestCommissions): ?>
                        <div class="analytics-empty">No commissions yet.</div>
                    <?php endif; ?>

                    <?php foreach ($latestCommissions as $commission): ?>
                        <div class="analytics-list-item">
                            <div>
                                <strong><?= safe(activityDisplayName($commission['referrer_name'] ?? '')) ?></strong>
                                <span>
                                    Referred <?= safe(activityDisplayName($commission['referred_name'] ?? '')) ?>
                                    • <?= safe(timeAgo($commission['created_at'])) ?>
                                </span>
                            </div>

                            <small class="good">
                                +$<?= number_format((float)$commission['commission_amount'], 2) ?>
                            </small>
                        </div>
                    <?php endforeach; ?>

                </div>
            </section>

            <section class="analytics-panel">
                <div class="analytics-panel-head">
                    <div>
                        <h2>Recent Activity</h2>
                        <p>Latest live activity records.</p>
                    </div>

                    <a href="dashboard.php">Dashboard</a>
                </div>

                <div class="analytics-list">

                    <?php if (!$latestActivities): ?>
                        <div class="analytics-empty">No activity yet.</div>
                    <?php endif; ?>

                    <?php foreach ($latestActivities as $activity): ?>
                        <div class="analytics-list-item">
                            <div>
                                <strong><?= safe($activity['icon'] ?: '🌍') ?> <?= safe($activity['activity_type']) ?></strong>
                                <span><?= safe($activity['message']) ?></span>
                            </div>

                            <small>
                                <?= safe(timeAgo($activity['created_at'])) ?>
                            </small>
                        </div>
                    <?php endforeach; ?>

                </div>
            </section>

        </div>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>