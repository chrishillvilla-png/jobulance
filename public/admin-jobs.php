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

$pageTitle = 'Admin Jobs';
$extraCss = ['assets/css/admin-jobs.css'];

$success = '';
$error = '';

function adminJobSource(array $job): string
{
    $applyUrl = strtolower(trim((string)($job['apply_url'] ?? '')));
    $description = strtolower(trim((string)($job['description'] ?? '')));

    if (str_contains($applyUrl, 'remotive.com') || str_contains($description, 'source: remotive')) {
        return 'Remotive';
    }

    return 'Manual';
}

function adminJobHasValidApplyUrl(array $job): bool
{
    $applyUrl = trim((string)($job['apply_url'] ?? ''));

    return $applyUrl !== '' && filter_var($applyUrl, FILTER_VALIDATE_URL);
}

function adminJobIsExpired(array $job): bool
{
    $expiresAt = trim((string)($job['expires_at'] ?? ''));

    if ($expiresAt === '') {
        return false;
    }

    $timestamp = strtotime($expiresAt);

    if (!$timestamp) {
        return false;
    }

    return $timestamp <= time();
}

function adminJobIsExpiringSoon(array $job): bool
{
    $expiresAt = trim((string)($job['expires_at'] ?? ''));

    if ($expiresAt === '') {
        return false;
    }

    $timestamp = strtotime($expiresAt);

    if (!$timestamp) {
        return false;
    }

    return $timestamp > time() && $timestamp <= strtotime('+3 days');
}

function adminJobShortDescription(?string $description, int $limit = 230): string
{
    $description = trim((string)$description);

    if ($description === '') {
        return 'No description available.';
    }

    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($description, 0, $limit, '...');
    }

    return strlen($description) > $limit ? substr($description, 0, $limit) . '...' : $description;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = trim($_POST['action'] ?? '');

    /*
    |--------------------------------------------------------------------------
    | Bulk Cleanup Actions
    |--------------------------------------------------------------------------
    | These actions do not need a single job_id.
    */
    if ($action === 'deactivate_expired') {

        $stmt = $pdo->prepare("
            UPDATE jobs
            SET is_active = 0
            WHERE expires_at IS NOT NULL
            AND expires_at <= NOW()
        ");

        $stmt->execute();

        redirect('admin-jobs.php?expired_deactivated=' . (int)$stmt->rowCount());

    } elseif ($action === 'delete_expired') {

        $stmt = $pdo->prepare("
            DELETE FROM jobs
            WHERE expires_at IS NOT NULL
            AND expires_at <= NOW()
        ");

        $stmt->execute();

        redirect('admin-jobs.php?expired_deleted=' . (int)$stmt->rowCount());

    } elseif ($action === 'delete_inactive_expired') {

        $stmt = $pdo->prepare("
            DELETE FROM jobs
            WHERE is_active = 0
            AND expires_at IS NOT NULL
            AND expires_at <= NOW()
        ");

        $stmt->execute();

        redirect('admin-jobs.php?inactive_expired_deleted=' . (int)$stmt->rowCount());
    }

    /*
    |--------------------------------------------------------------------------
    | Single Job Actions
    |--------------------------------------------------------------------------
    */
    $jobId = (int)($_POST['job_id'] ?? 0);

    if ($jobId <= 0) {
        $error = 'Invalid job selected.';
    } elseif ($action === 'toggle') {

        $stmt = $pdo->prepare("
            UPDATE jobs
            SET is_active = IF(is_active = 1, 0, 1)
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$jobId]);

        redirect('admin-jobs.php?updated=1');

    } elseif ($action === 'delete') {

        $stmt = $pdo->prepare("
            DELETE FROM jobs
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$jobId]);

        redirect('admin-jobs.php?deleted=1');

    } elseif ($action === 'expire') {

        $stmt = $pdo->prepare("
            UPDATE jobs
            SET
                is_active = 0,
                expires_at = NOW()
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$jobId]);

        redirect('admin-jobs.php?expired=1');

    } else {
        $error = 'Invalid job action.';
    }
}

if (($_GET['added'] ?? '') === '1') {
    $success = 'Job added successfully.';
}

if (($_GET['edited'] ?? '') === '1') {
    $success = 'Job updated successfully.';
}

if (($_GET['updated'] ?? '') === '1') {
    $success = 'Job status updated successfully.';
}

if (($_GET['deleted'] ?? '') === '1') {
    $success = 'Job deleted successfully.';
}

if (($_GET['expired'] ?? '') === '1') {
    $success = 'Job marked expired and deactivated.';
}

if (isset($_GET['expired_deactivated'])) {
    $success = number_format((int)$_GET['expired_deactivated']) . ' expired job(s) deactivated.';
}

if (isset($_GET['expired_deleted'])) {
    $success = number_format((int)$_GET['expired_deleted']) . ' expired job(s) deleted permanently.';
}

if (isset($_GET['inactive_expired_deleted'])) {
    $success = number_format((int)$_GET['inactive_expired_deleted']) . ' inactive expired job(s) deleted permanently.';
}

$statusFilter = trim((string)($_GET['status'] ?? 'all'));

$allowedFilters = [
    'all',
    'active',
    'expiring',
    'expired',
    'inactive',
    'premium',
    'manual',
    'remotive',
    'missing_url'
];

if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'all';
}

$filterLabels = [
    'all' => 'All Jobs',
    'active' => 'Active Public Jobs',
    'expiring' => 'Expiring in 3 Days',
    'expired' => 'Expired Jobs',
    'inactive' => 'Inactive Jobs',
    'premium' => 'Premium Jobs',
    'manual' => 'Manual Jobs',
    'remotive' => 'Remotive Jobs',
    'missing_url' => 'Missing Apply URL'
];

$sql = "
    SELECT *
    FROM jobs
";

if ($statusFilter === 'active') {
    $sql .= "
        WHERE is_active = 1
        AND (expires_at IS NULL OR expires_at > NOW())
    ";
} elseif ($statusFilter === 'expiring') {
    $sql .= "
        WHERE is_active = 1
        AND expires_at IS NOT NULL
        AND expires_at > NOW()
        AND expires_at <= DATE_ADD(NOW(), INTERVAL 3 DAY)
    ";
} elseif ($statusFilter === 'expired') {
    $sql .= "
        WHERE expires_at IS NOT NULL
        AND expires_at <= NOW()
    ";
} elseif ($statusFilter === 'inactive') {
    $sql .= "
        WHERE is_active = 0
    ";
} elseif ($statusFilter === 'premium') {
    $sql .= "
        WHERE is_premium = 1
    ";
} elseif ($statusFilter === 'manual') {
    $sql .= "
        WHERE apply_url NOT LIKE '%remotive.com%'
    ";
} elseif ($statusFilter === 'remotive') {
    $sql .= "
        WHERE apply_url LIKE '%remotive.com%'
    ";
} elseif ($statusFilter === 'missing_url') {
    $sql .= "
        WHERE apply_url IS NULL
        OR apply_url = ''
    ";
}

if ($statusFilter === 'expiring') {
    $sql .= " ORDER BY expires_at ASC, created_at DESC";
} elseif ($statusFilter === 'expired') {
    $sql .= " ORDER BY expires_at DESC, created_at DESC";
} else {
    $sql .= " ORDER BY created_at DESC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute();
$jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$countStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,

        COALESCE(SUM(
            is_active = 1
            AND (expires_at IS NULL OR expires_at > NOW())
        ), 0) AS active_total,

        COALESCE(SUM(
            is_active = 1
            AND expires_at IS NOT NULL
            AND expires_at > NOW()
            AND expires_at <= DATE_ADD(NOW(), INTERVAL 3 DAY)
        ), 0) AS expiring_total,

        COALESCE(SUM(
            expires_at IS NOT NULL
            AND expires_at <= NOW()
        ), 0) AS expired_total,

        COALESCE(SUM(is_active = 0), 0) AS inactive_total,

        COALESCE(SUM(is_premium = 1), 0) AS premium_total,

        COALESCE(SUM(apply_url LIKE '%remotive.com%'), 0) AS remotive_total,

        COALESCE(SUM(apply_url NOT LIKE '%remotive.com%'), 0) AS manual_total,

        COALESCE(SUM(apply_url IS NULL OR apply_url = ''), 0) AS missing_url_total
    FROM jobs
");

$counts = $countStmt->fetch(PDO::FETCH_ASSOC);

$currentFilterLabel = $filterLabels[$statusFilter] ?? 'All Jobs';
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .admin-job-extra-badge{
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

    .admin-job-extra-badge.source{
        background:rgba(30,102,245,.08);
        color:#1E66F5;
        border-color:rgba(30,102,245,.16);
    }

    .admin-job-extra-badge.expired{
        background:rgba(239,68,68,.08);
        color:#dc2626;
        border-color:rgba(239,68,68,.16);
    }

    .admin-job-extra-badge.warning{
        background:rgba(245,158,11,.10);
        color:#92400e;
        border-color:rgba(245,158,11,.20);
    }

    .admin-job-extra-badge.soon{
        background:rgba(245,158,11,.12);
        color:#b45309;
        border-color:rgba(245,158,11,.24);
    }

    .admin-job-url-row{
        display:flex;
        gap:10px;
        align-items:center;
        flex-wrap:wrap;
        margin-top:12px;
        color:#64748b;
        font-weight:750;
        font-size:.88rem;
    }

    .admin-job-url-row a{
        color:#1E66F5;
        font-weight:900;
        text-decoration:none;
    }

    .admin-cleanup-bar{
        display:flex;
        gap:12px;
        flex-wrap:wrap;
        align-items:center;
        justify-content:space-between;
        padding:16px;
        margin:0 0 18px;
        border:1px solid #dbeafe;
        background:#f8fbff;
        border-radius:20px;
    }

    .admin-cleanup-bar p{
        margin:0;
        color:#475569;
        font-weight:750;
        line-height:1.5;
    }

    .admin-cleanup-actions{
        display:flex;
        gap:10px;
        flex-wrap:wrap;
    }

    .admin-cleanup-actions form{
        margin:0;
    }

    .admin-mini-filter-row{
        display:flex;
        gap:10px;
        flex-wrap:wrap;
        margin:0 0 18px;
    }

    .admin-mini-filter-row a{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        padding:10px 13px;
        border-radius:999px;
        text-decoration:none;
        font-weight:900;
        font-size:.86rem;
        border:1px solid #dbeafe;
        background:#ffffff;
        color:#334155;
    }

    .admin-mini-filter-row a.active{
        background:#1E66F5;
        color:#ffffff;
        border-color:#1E66F5;
    }
</style>

<main class="admin-jobs-page">
    <div class="container">

        <section class="admin-jobs-hero">
            <div>
                <span class="admin-jobs-kicker">Admin Jobs</span>
                <h1>Manage Job Listings</h1>
                <p>
                    Add, review, activate, deactivate, expire, and remove remote job opportunities on Jobulance.
                </p>
            </div>

            <a href="admin-add-job.php" class="admin-add-btn">
                + Add New Job
            </a>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <section class="admin-job-stats">

            <a href="admin-jobs.php?status=all" class="admin-job-stat <?= $statusFilter === 'all' ? 'active' : '' ?>">
                <span>Total Jobs</span>
                <strong><?= number_format((int)($counts['total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-jobs.php?status=active" class="admin-job-stat green <?= $statusFilter === 'active' ? 'active' : '' ?>">
                <span>Active</span>
                <strong><?= number_format((int)($counts['active_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-jobs.php?status=expiring" class="admin-job-stat <?= $statusFilter === 'expiring' ? 'active' : '' ?>">
                <span>Expiring in 3 Days</span>
                <strong><?= number_format((int)($counts['expiring_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-jobs.php?status=expired" class="admin-job-stat red <?= $statusFilter === 'expired' ? 'active' : '' ?>">
                <span>Expired</span>
                <strong><?= number_format((int)($counts['expired_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-jobs.php?status=inactive" class="admin-job-stat red <?= $statusFilter === 'inactive' ? 'active' : '' ?>">
                <span>Inactive</span>
                <strong><?= number_format((int)($counts['inactive_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-jobs.php?status=premium" class="admin-job-stat blue <?= $statusFilter === 'premium' ? 'active' : '' ?>">
                <span>Premium Jobs</span>
                <strong><?= number_format((int)($counts['premium_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-jobs.php?status=remotive" class="admin-job-stat blue <?= $statusFilter === 'remotive' ? 'active' : '' ?>">
                <span>Remotive</span>
                <strong><?= number_format((int)($counts['remotive_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-jobs.php?status=manual" class="admin-job-stat <?= $statusFilter === 'manual' ? 'active' : '' ?>">
                <span>Manual</span>
                <strong><?= number_format((int)($counts['manual_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-jobs.php?status=missing_url" class="admin-job-stat red <?= $statusFilter === 'missing_url' ? 'active' : '' ?>">
                <span>Missing URL</span>
                <strong><?= number_format((int)($counts['missing_url_total'] ?? 0)) ?></strong>
            </a>

        </section>

        <section class="admin-cleanup-bar">
            <p>
                Expired jobs are hidden from the public jobs page. You can deactivate or permanently delete expired jobs here.
            </p>

            <div class="admin-cleanup-actions">
                <form method="post" onsubmit="return confirm('Deactivate all expired jobs? They will remain in the database but will not show publicly.');">
                    <input type="hidden" name="action" value="deactivate_expired">
                    <button type="submit" class="admin-action-btn toggle">
                        Deactivate Expired
                    </button>
                </form>

                <form method="post" onsubmit="return confirm('Delete all expired jobs permanently? This cannot be undone.');">
                    <input type="hidden" name="action" value="delete_expired">
                    <button type="submit" class="admin-action-btn delete">
                        Delete Expired
                    </button>
                </form>

                <form method="post" onsubmit="return confirm('Delete inactive expired jobs permanently? This cannot be undone.');">
                    <input type="hidden" name="action" value="delete_inactive_expired">
                    <button type="submit" class="admin-action-btn delete">
                        Delete Inactive Expired
                    </button>
                </form>
            </div>
        </section>

        <section class="admin-jobs-card">

            <div class="admin-jobs-card-head">
                <div>
                    <h2>Jobs</h2>
                    <p>
                        Current filter:
                        <strong><?= safe($currentFilterLabel) ?></strong>
                    </p>
                </div>

                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <a href="admin.php" class="admin-view-public-btn">
                        Admin Hub
                    </a>

                    <a href="jobs.php" class="admin-view-public-btn">
                        View Public Jobs
                    </a>
                </div>
            </div>

            <div class="admin-mini-filter-row">
                <?php foreach ($filterLabels as $filterKey => $filterName): ?>
                    <a
                        href="admin-jobs.php?status=<?= safe($filterKey) ?>"
                        class="<?= $statusFilter === $filterKey ? 'active' : '' ?>"
                    >
                        <?= safe($filterName) ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="admin-jobs-list">

                <?php if (!$jobs): ?>
                    <div class="empty-admin-jobs">
                        No jobs found for this filter.
                    </div>
                <?php endif; ?>

                <?php foreach ($jobs as $job): ?>
                    <?php
                        $jobId = (int)($job['id'] ?? 0);
                        $jobSource = adminJobSource($job);
                        $hasValidApplyUrl = adminJobHasValidApplyUrl($job);
                        $isExpired = adminJobIsExpired($job);
                        $isExpiringSoon = adminJobIsExpiringSoon($job);
                        $isActive = ((int)($job['is_active'] ?? 0) === 1);
                        $isPremium = ((int)($job['is_premium'] ?? 0) === 1);
                    ?>

                    <article class="admin-job-item">

                        <div class="admin-job-main">

                            <div class="admin-job-title-row">
                                <div>
                                    <h3><?= safe($job['title'] ?: 'Untitled job') ?></h3>
                                    <span><?= safe($job['company'] ?: 'Unknown company') ?></span>
                                </div>

                                <div class="admin-job-badges">
                                    <span class="status-badge <?= $isActive ? 'status-active' : 'status-inactive' ?>">
                                        <?= $isActive ? 'Active' : 'Inactive' ?>
                                    </span>

                                    <?php if ($isPremium): ?>
                                        <span class="status-badge status-premium">
                                            Premium
                                        </span>
                                    <?php endif; ?>

                                    <span class="admin-job-extra-badge source">
                                        Source: <?= safe($jobSource) ?>
                                    </span>

                                    <?php if ($isExpiringSoon && !$isExpired): ?>
                                        <span class="admin-job-extra-badge soon">
                                            Expiring Soon
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($isExpired): ?>
                                        <span class="admin-job-extra-badge expired">
                                            Expired
                                        </span>
                                    <?php endif; ?>

                                    <?php if (!$hasValidApplyUrl): ?>
                                        <span class="admin-job-extra-badge warning">
                                            Missing/Broken Apply URL
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="admin-job-meta">
                                <span><?= safe($job['country_group'] ?: 'Global') ?></span>
                                <span><?= safe($job['category'] ?: 'Remote') ?></span>
                                <span><?= safe($job['job_type'] ?: 'Remote') ?></span>
                                <span><?= safe($job['salary'] ?: 'Salary not stated') ?></span>

                                <?php if (!empty($job['expires_at'])): ?>
                                    <span>
                                        Expires:
                                        <?= safe(date('M j, Y', strtotime($job['expires_at']))) ?>
                                    </span>
                                <?php else: ?>
                                    <span>No expiry date</span>
                                <?php endif; ?>

                                <?php if (!empty($job['created_at'])): ?>
                                    <span>
                                        Added:
                                        <?= safe(date('M j, Y', strtotime($job['created_at']))) ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <p>
                                <?= safe(adminJobShortDescription($job['description'] ?? '', 230)) ?>
                            </p>

                            <div class="admin-job-url-row">
                                <?php if ($hasValidApplyUrl): ?>
                                    <span>Apply URL:</span>
                                    <a href="<?= safe($job['apply_url']) ?>" target="_blank" rel="noopener">
                                        Open external apply link
                                    </a>
                                <?php else: ?>
                                    <span>Apply URL is missing or invalid.</span>
                                <?php endif; ?>
                            </div>

                        </div>

                        <div class="admin-job-actions">

                            <a href="job-details.php?id=<?= $jobId ?>" class="admin-action-btn view">
                                View
                            </a>

                            <a href="admin-edit-job.php?id=<?= $jobId ?>" class="admin-action-btn edit">
                                Edit
                            </a>

                            <form method="post">
                                <input type="hidden" name="job_id" value="<?= $jobId ?>">
                                <input type="hidden" name="action" value="toggle">

                                <button type="submit" class="admin-action-btn toggle">
                                    <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>

                            <?php if (!$isExpired): ?>
                                <form method="post" onsubmit="return confirm('Mark this job as expired and hide it from public listings?');">
                                    <input type="hidden" name="job_id" value="<?= $jobId ?>">
                                    <input type="hidden" name="action" value="expire">

                                    <button type="submit" class="admin-action-btn toggle">
                                        Mark Expired
                                    </button>
                                </form>
                            <?php endif; ?>

                            <form method="post" onsubmit="return confirm('Delete this job permanently? Imported jobs can usually be deactivated instead. Continue?');">
                                <input type="hidden" name="job_id" value="<?= $jobId ?>">
                                <input type="hidden" name="action" value="delete">

                                <button type="submit" class="admin-action-btn delete">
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