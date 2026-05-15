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

$pageTitle = 'Admin Hub';
$extraCss = ['assets/css/admin.css'];

$jobsCount = (int)$pdo->query("
    SELECT COUNT(*)
    FROM jobs
")->fetchColumn();

$activeJobsCount = (int)$pdo->query("
    SELECT COUNT(*)
    FROM jobs
    WHERE is_active = 1
    AND (expires_at IS NULL OR expires_at > NOW())
")->fetchColumn();

$usersCount = (int)$pdo->query("
    SELECT COUNT(*)
    FROM users
")->fetchColumn();

$pendingWithdrawalsCount = (int)$pdo->query("
    SELECT COUNT(*)
    FROM withdrawal_requests
    WHERE status = 'pending'
")->fetchColumn();

$openSupportTicketsCount = 0;

try {
    $openSupportTicketsCount = (int)$pdo->query("
        SELECT COUNT(*)
        FROM support_tickets
        WHERE status IN ('open', 'in_review')
    ")->fetchColumn();
} catch (Throwable $e) {
    error_log('Admin open support tickets count error: ' . $e->getMessage());
}

/*
|--------------------------------------------------------------------------
| Platform Partnership Balances by Currency
|--------------------------------------------------------------------------
| Do NOT add NGN, USD, GBP, CAD, etc. together as one dollar total.
| Each user's partnership_balance is stored in their payout currency.
*/
$partnershipBalanceRows = [];

try {
    $partnershipBalanceStmt = $pdo->query("
        SELECT
            UPPER(COALESCE(NULLIF(payout_currency, ''), 'USD')) AS currency,
            COALESCE(SUM(partnership_balance), 0) AS total_balance
        FROM users
        WHERE partnership_balance > 0
        GROUP BY UPPER(COALESCE(NULLIF(payout_currency, ''), 'USD'))
        ORDER BY currency ASC
    ");

    $partnershipBalanceRows = $partnershipBalanceStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Admin platform balance error: ' . $e->getMessage());
    $partnershipBalanceRows = [];
}

function adminCurrencySymbol(string $currency): string
{
    $currency = strtoupper(trim($currency));

    return match ($currency) {
        'NGN' => '₦',
        'USD' => '$',
        'GBP' => '£',
        'CAD' => 'C$',
        'EUR' => '€',
        'GHS' => '₵',
        'KES' => 'KSh',
        'ZAR' => 'R',
        default => $currency . ' ',
    };
}

$lastJobImport = null;

try {
    $lastJobImportStmt = $pdo->query("
        SELECT *
        FROM job_import_logs
        ORDER BY created_at DESC, id DESC
        LIMIT 1
    ");

    $lastJobImport = $lastJobImportStmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Admin last job import log error: ' . $e->getMessage());
}

$jobFetchKey = defined('JOB_FETCH_SECRET') ? JOB_FETCH_SECRET : 'local-jobulance-fetch-key';
$jobFetchUrl = publicUrl('workers/fetch-jobs.php?key=' . urlencode($jobFetchKey));

$latestActivities = getLatestActivities(6);
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .admin-sync-grid{
        display:grid;
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:10px;
        margin-top:14px;
    }

    .admin-sync-grid div{
        background:#f8fbff;
        border:1px solid #dbeafe;
        border-radius:16px;
        padding:12px;
    }

    .admin-sync-grid span{
        display:block;
        color:#64748b;
        font-size:.78rem;
        font-weight:850;
        margin-bottom:5px;
    }

    .admin-sync-grid strong{
        display:block;
        color:#0f172a;
        font-size:1.05rem;
        font-weight:950;
    }

    .sync-status.sync-success{
        color:#16a34a;
    }

    .sync-status.sync-failed{
        color:#dc2626;
    }

    .admin-sync-note{
        margin-top:12px;
        padding:12px;
        border-radius:16px;
        background:#f8fafc;
        border:1px dashed #dbeafe;
        color:#475569;
        font-weight:750;
        line-height:1.5;
    }

    .admin-sync-note small{
        color:#64748b;
        font-weight:800;
    }

    @media(max-width:640px){
        .admin-sync-grid{
            grid-template-columns:1fr;
        }
    }

    .run-sync-btn{
        margin-top:14px;
        display:flex;
        align-items:center;
        justify-content:center;
        width:100%;
        padding:12px 16px;
        border-radius:14px;
        background:#1E66F5;
        color:#ffffff;
        text-decoration:none;
        font-weight:950;
        box-shadow:0 14px 28px rgba(30,102,245,.18);
        transition:.2s ease;
    }

    .run-sync-btn:hover{
        transform:translateY(-1px);
        box-shadow:0 18px 36px rgba(30,102,245,.24);
    }

    .admin-balance-list{
        display:grid;
        gap:10px;
        margin-top:14px;
    }

    .admin-balance-row{
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:12px;
        padding:14px 16px;
        border-radius:18px;
        background:linear-gradient(135deg,#17408f,#1E66F5);
        color:#ffffff;
        box-shadow:0 16px 34px rgba(30,102,245,.16);
    }

    .admin-balance-row span{
        font-weight:900;
        opacity:.9;
    }

    .admin-balance-row strong{
        font-size:1.45rem;
        font-weight:1000;
        letter-spacing:-.03em;
        white-space:nowrap;
    }

    .admin-balance-empty{
        padding:14px 16px;
        border-radius:18px;
        background:#f8fbff;
        border:1px dashed #dbeafe;
        color:#64748b;
        font-weight:850;
        line-height:1.5;
    }

    @media(max-width:640px){
        .admin-balance-row{
            align-items:flex-start;
            flex-direction:column;
        }

        .admin-balance-row strong{
            font-size:1.25rem;
        }
    }

    .support-stat-link{
        text-decoration:none;
        color:inherit;
        transition:.2s ease;
    }

    .support-stat-link:hover{
        transform:translateY(-2px);
        box-shadow:0 18px 38px rgba(15,23,42,.10);
    }
</style>

<main class="admin-page">
    <div class="container">

        <section class="admin-hub-hero">
            <div>
                <span class="admin-hub-kicker">Admin Hub</span>

                <h1>Control Center</h1>

                <p>
                    Manage Jobulance jobs, withdrawals, users, activities, and platform operations from one clean admin space.
                </p>
            </div>

            <div class="admin-hub-profile">
                <span>Logged in as admin</span>
                <strong><?= safe($user['full_name']) ?></strong>
                <small><?= safe($user['email']) ?></small>
            </div>
        </section>

        <section class="admin-hub-stats">

            <div class="admin-hub-stat">
                <span>Total Jobs</span>
                <strong><?= number_format($jobsCount) ?></strong>
            </div>

            <div class="admin-hub-stat green">
                <span>Active Jobs</span>
                <strong><?= number_format($activeJobsCount) ?></strong>
            </div>

            <div class="admin-hub-stat blue">
                <span>Total Users</span>
                <strong><?= number_format($usersCount) ?></strong>
            </div>

            <div class="admin-hub-stat warning">
                <span>Pending Withdrawals</span>
                <strong><?= number_format($pendingWithdrawalsCount) ?></strong>
            </div>

            <a href="<?= safe(publicUrl('admin-support-tickets.php')) ?>" class="admin-hub-stat support-stat-link">
                <span>Open Support Tickets</span>
                <strong><?= number_format($openSupportTicketsCount) ?></strong>
            </a>

        </section>

        <div class="admin-hub-grid">

            <section class="admin-hub-card">
                <h2>Admin Actions</h2>
                <p>
                    Choose what you want to manage.
                </p>

                <div class="admin-action-grid">

                    <a href="admin-jobs.php" class="admin-action-card">
                        <div class="admin-action-icon">💼</div>
                        <strong>Manage Jobs</strong>
                        <span>View, edit, activate, deactivate, and delete jobs.</span>
                    </a>

                    <a href="admin-surveys.php" class="admin-action-card">
                        <div class="admin-action-icon">📝</div>
                        <strong>Manage Surveys</strong>
                        <span>Add, edit, activate, deactivate, and manage survey opportunities.</span>
                    </a>

                    <a href="<?= safe(publicUrl('admin-fallback-activities.php')) ?>" class="admin-action-card">
                        <strong>⚡ Fallback Activities</strong>
                        <span>Manage system activity templates shown when no real activity exists.</span>
                    </a>

                    <a href="<?= safe(publicUrl('admin-faqs.php')) ?>" class="admin-action-card">
                        <div class="admin-action-icon">❓</div>
                        <strong>Admin FAQs</strong>
                        <span>Add, edit, hide, feature, and organize FAQ content for users and future AI support.</span>
                    </a>

                    <a href="<?= safe(publicUrl('admin-support-tickets.php')) ?>" class="admin-action-card">
                        <div class="admin-action-icon">🎧</div>
                        <strong>Support Tickets</strong>
                        <span>Review user support requests, update status, set priority, and add admin notes.</span>
                    </a>

                    <a href="<?= safe(publicUrl('admin-provider-postbacks.php')) ?>" class="admin-action-card">
                        <div class="admin-action-icon">🔁</div>
                        <strong>Provider Postbacks</strong>
                        <span>Review survey and CPA provider callbacks, duplicate events, raw payloads, and confirmation logs.</span>
                    </a>

                    <a href="admin-add-job.php" class="admin-action-card">
                        <div class="admin-action-icon">➕</div>
                        <strong>Add Job</strong>
                        <span>Create a fresh remote job listing.</span>
                    </a>

                    <a href="admin-withdrawals.php" class="admin-action-card">
                        <div class="admin-action-icon">💳</div>
                        <strong>Withdrawals</strong>
                        <span>Review payout requests and mark them paid.</span>
                    </a>

                    <a href="admin-offer-reviews.php" class="admin-action-card">
                        <div class="admin-action-icon">✅</div>
                        <strong>Task Reviews</strong>
                        <span>Review submitted CPA and survey tasks, then approve or reject user rewards.</span>
                    </a>

                    <a href="admin-users.php" class="admin-action-card">
                        <div class="admin-action-icon">👥</div>
                        <strong>Users</strong>
                        <span>View users, Pro members, admins, referrals, and balances.</span>
                    </a>

                    <a href="admin-cpa.php" class="admin-action-card">
                        <div class="admin-action-icon">🎯</div>
                        <strong>Manage CPA</strong>
                        <span>Add, edit, activate, deactivate, and manage CPA offers.</span>
                    </a>

                    <a href="admin-analytics.php" class="admin-action-card">
                        <div class="admin-action-icon">📊</div>
                        <strong>Analytics</strong>
                        <span>View platform totals, users, jobs, commissions, withdrawals, and activity.</span>
                    </a>

                    <a href="dashboard.php" class="admin-action-card">
                        <div class="admin-action-icon">🏠</div>
                        <strong>User Dashboard</strong>
                        <span>Return to the normal user dashboard view.</span>
                    </a>

                    <a href="jobs.php" class="admin-action-card">
                        <div class="admin-action-icon">🌍</div>
                        <strong>Public Jobs</strong>
                        <span>Preview jobs as users see them.</span>
                    </a>

                    <a href="surveys.php" class="admin-action-card">
                        <div class="admin-action-icon">🧾</div>
                        <strong>Public Surveys</strong>
                        <span>Preview survey opportunities as users see them.</span>
                    </a>

                    <a href="cpa.php" class="admin-action-card">
                        <div class="admin-action-icon">🎯</div>
                        <strong>Public CPA Offers</strong>
                        <span>Preview CPA offers and direct participation flow.</span>
                    </a>

                    <a href="partners.php" class="admin-action-card">
                        <div class="admin-action-icon">🤝</div>
                        <strong>Partnership Page</strong>
                        <span>View referral and partnership experience.</span>
                    </a>

                    <a href="preview-job-alerts.php" class="admin-action-card">
                        <div class="admin-action-icon">🔔</div>
                        <strong>Alert Preview</strong>
                        <span>Preview job alert matches before email/cron setup.</span>
                    </a>

                </div>
            </section>

            <aside>

                <div class="admin-hub-card">
                    <h2>Platform Balance</h2>
                    <p>
                        Total partnership balances currently held across all users, grouped by payout currency.
                    </p>

                    <div class="admin-balance-list">
                        <?php if (!$partnershipBalanceRows): ?>
                            <div class="admin-balance-empty">
                                No partnership balances currently held.
                            </div>
                        <?php endif; ?>

                        <?php foreach ($partnershipBalanceRows as $balanceRow): ?>
                            <?php
                                $currency = strtoupper(trim((string)($balanceRow['currency'] ?? 'USD')));
                                $amount = (float)($balanceRow['total_balance'] ?? 0);
                                $symbol = adminCurrencySymbol($currency);
                            ?>

                            <div class="admin-balance-row">
                                <span><?= safe($currency) ?></span>
                                <strong><?= safe($symbol) ?><?= number_format($amount, 2) ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="admin-hub-card">
                    <h2>Last Job Sync</h2>

                    <?php if ($lastJobImport): ?>
                        <p>
                            Latest remote job import result from
                            <strong><?= safe($lastJobImport['source'] ?? 'Unknown') ?></strong>.
                        </p>

                        <div class="admin-sync-grid">
                            <div>
                                <span>Status</span>
                                <strong class="sync-status sync-<?= safe(strtolower((string)($lastJobImport['status'] ?? 'success'))) ?>">
                                    <?= safe(ucfirst((string)($lastJobImport['status'] ?? 'success'))) ?>
                                </strong>
                            </div>

                            <div>
                                <span>Inserted</span>
                                <strong><?= number_format((int)($lastJobImport['inserted_count'] ?? 0)) ?></strong>
                            </div>

                            <div>
                                <span>Skipped</span>
                                <strong><?= number_format((int)($lastJobImport['skipped_count'] ?? 0)) ?></strong>
                            </div>

                            <div>
                                <span>Old Deactivated</span>
                                <strong><?= number_format((int)($lastJobImport['old_jobs_deactivated'] ?? 0)) ?></strong>
                            </div>
                        </div>

                        <div class="admin-sync-note">
                            <?= safe($lastJobImport['message'] ?? 'No message') ?>
                            <br>
                            <small><?= safe(timeAgo($lastJobImport['created_at'] ?? null)) ?></small>
                        </div>
                    <?php else: ?>
                        <div class="admin-empty">
                            No job import log yet. Run the job fetch worker first.
                        </div>
                    <?php endif; ?>

                    <a
                        href="<?= safe($jobFetchUrl) ?>"
                        class="run-sync-btn"
                        target="_blank"
                        rel="noopener"
                    >
                        🔄 Run Job Sync
                    </a>
                </div>

                <div class="admin-hub-card">
                    <h2>Recent Activity</h2>

                    <div class="admin-activity-list">

                        <?php if (!$latestActivities): ?>
                            <div class="admin-empty">
                                No activity yet.
                            </div>
                        <?php endif; ?>

                        <?php foreach ($latestActivities as $activity): ?>
                            <div class="admin-activity-item">
                                <div class="admin-activity-icon">
                                    <?= safe($activity['icon'] ?: '🌍') ?>
                                </div>

                                <div>
                                    <strong><?= safe($activity['message']) ?></strong>
                                    <span><?= safe(timeAgo($activity['created_at'])) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>

                    </div>
                </div>

            </aside>

        </div>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>