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

$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

$pageTitle = 'Applied Jobs';
$extraCss = ['assets/css/jobs.css'];

/**
 * Free application policy:
 * - Free users can apply to jobs up to $800/month estimated value.
 * - Pro users can apply to all jobs.
 * - Missing or unclear salary is Pro-only.
 */
function appliedJobFreeMonthlyLimit(): float
{
    return 800.00;
}

function appliedJobExtractPayAmounts(?string $salary): array
{
    $salary = strtolower(trim((string)$salary));

    if ($salary === '') {
        return [];
    }

    if (
        str_contains($salary, 'not stated') ||
        str_contains($salary, 'not disclosed') ||
        str_contains($salary, 'undisclosed') ||
        str_contains($salary, 'competitive') ||
        str_contains($salary, 'negotiable') ||
        str_contains($salary, 'depends') ||
        str_contains($salary, 'n/a')
    ) {
        return [];
    }

    preg_match_all('/\$?\s*([0-9]+(?:,[0-9]{3})*(?:\.[0-9]+)?|[0-9]+(?:\.[0-9]+)?)\s*(k)?/i', $salary, $matches, PREG_SET_ORDER);

    if (!$matches) {
        return [];
    }

    $amounts = [];

    foreach ($matches as $match) {
        $number = (float)str_replace(',', '', $match[1]);

        if (!empty($match[2])) {
            $number *= 1000;
        }

        if ($number > 0) {
            $amounts[] = $number;
        }
    }

    return $amounts;
}

function appliedJobDetectSalaryPeriod(?string $salary, float $maxPay): ?string
{
    $salary = strtolower(trim((string)$salary));

    if ($salary === '') {
        return null;
    }

    if (
        str_contains($salary, 'hour') ||
        str_contains($salary, 'hourly') ||
        str_contains($salary, '/hr') ||
        str_contains($salary, ' hr') ||
        str_contains($salary, 'per hr') ||
        str_contains($salary, 'per hour')
    ) {
        return 'hourly';
    }

    if (
        str_contains($salary, 'day') ||
        str_contains($salary, 'daily') ||
        str_contains($salary, '/day') ||
        str_contains($salary, 'per day')
    ) {
        return 'daily';
    }

    if (
        str_contains($salary, 'week') ||
        str_contains($salary, 'weekly') ||
        str_contains($salary, '/wk') ||
        str_contains($salary, '/week') ||
        str_contains($salary, 'per week')
    ) {
        return 'weekly';
    }

    if (
        str_contains($salary, 'month') ||
        str_contains($salary, 'monthly') ||
        str_contains($salary, '/mo') ||
        str_contains($salary, '/month') ||
        str_contains($salary, 'per month')
    ) {
        return 'monthly';
    }

    if (
        str_contains($salary, 'year') ||
        str_contains($salary, 'yearly') ||
        str_contains($salary, 'annual') ||
        str_contains($salary, 'annum') ||
        str_contains($salary, '/yr') ||
        str_contains($salary, '/year') ||
        str_contains($salary, 'per year') ||
        str_contains($salary, 'p.a') ||
        str_contains($salary, 'pa ')
    ) {
        return 'yearly';
    }

    if ($maxPay >= 10000) {
        return 'yearly';
    }

    if ($maxPay > 0) {
        return 'monthly';
    }

    return null;
}

function appliedJobEstimateMonthlyValue(?string $salary): ?float
{
    $amounts = appliedJobExtractPayAmounts($salary);

    if (!$amounts) {
        return null;
    }

    $maxPay = max($amounts);
    $period = appliedJobDetectSalaryPeriod($salary, $maxPay);

    if ($period === null) {
        return null;
    }

    if ($period === 'hourly') {
        return $maxPay * 40 * 4.33;
    }

    if ($period === 'daily') {
        return $maxPay * 22;
    }

    if ($period === 'weekly') {
        return $maxPay * 4.33;
    }

    if ($period === 'yearly') {
        return $maxPay / 12;
    }

    return $maxPay;
}

function appliedJobFormatEstimatedMonthlyValue(?float $amount): string
{
    if ($amount === null || $amount <= 0) {
        return 'Not clear';
    }

    return '$' . number_format($amount, 0) . '/month estimated';
}

function appliedJobFreeUserCanApply(array $job): bool
{
    $estimatedMonthly = appliedJobEstimateMonthlyValue($job['salary'] ?? '');

    if ($estimatedMonthly === null) {
        return false;
    }

    return $estimatedMonthly <= appliedJobFreeMonthlyLimit();
}

function appliedJobApplyRuleLabel(array $job): string
{
    return appliedJobFreeUserCanApply($job) ? 'Free Apply' : 'Pro Apply';
}

function appliedJobShortDescription(?string $description, int $limit = 220): string
{
    $description = trim((string)$description);

    if ($description === '') {
        return 'No description available yet. Open the job details page to review the available information.';
    }

    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($description, 0, $limit, '...');
    }

    return strlen($description) > $limit ? substr($description, 0, $limit) . '...' : $description;
}

$stmt = $pdo->prepare("
    SELECT
        jobs.*,
        'Applied' AS application_status,
        applied_jobs.created_at AS recorded_at
    FROM applied_jobs
    INNER JOIN jobs ON jobs.id = applied_jobs.job_id
    WHERE applied_jobs.user_id = ?
    AND jobs.is_active = 1
    AND (jobs.expires_at IS NULL OR jobs.expires_at > NOW())
    ORDER BY applied_jobs.created_at DESC, applied_jobs.id DESC
");

$stmt->execute([
    (int)$user['id']
]);

$jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="jobs-page">
    <div class="container">

        <section class="jobs-hero">
            <h1>Applied Jobs</h1>
            <p>
                Track active jobs you have marked as applied. Expired or inactive jobs are hidden from this list.
            </p>
        </section>

        <?php if (!empty($proStatus['is_expired'])): ?>
            <div class="alert error">
                Your Pro access has expired. Already-applied jobs remain here for tracking, but new higher-pay applications require renewal.
            </div>
        <?php elseif ($isPro): ?>
            <div class="alert info">
                Your Pro access is active. You can continue applying to all available jobs.
            </div>
        <?php else: ?>
            <div class="alert info">
                Free members can apply to selected jobs up to $<?= number_format(appliedJobFreeMonthlyLimit(), 0) ?>/month estimated value. Pro members can apply to all jobs.
            </div>
        <?php endif; ?>

        <section class="jobs-list">

            <?php if (!$jobs): ?>
                <div class="empty-card">
                    <h3>No applied jobs yet</h3>
                    <p>You have not marked any active jobs as applied yet.</p>

                    <a href="<?= safe(publicUrl('jobs.php')) ?>" class="view-btn" style="margin-top:14px;display:inline-flex;">
                        Browse Jobs
                    </a>
                </div>
            <?php endif; ?>

            <?php foreach ($jobs as $job): ?>
                <?php
                    $jobId = (int)($job['id'] ?? 0);
                    $detailsUrl = publicUrl('job-details.php?id=' . $jobId);
                    $status = trim((string)($job['application_status'] ?? 'Applied'));

                    if ($status === '') {
                        $status = 'Applied';
                    }

                    $appliedAt = $job['applied_at'] ?? $job['recorded_at'] ?? null;
                    $freeCanApply = appliedJobFreeUserCanApply($job);
                    $applyLabel = appliedJobApplyRuleLabel($job);
                    $estimatedMonthly = appliedJobEstimateMonthlyValue($job['salary'] ?? '');
                ?>

                <article class="job-card">

                    <div class="job-top">
                        <div>
                            <h2 class="job-title">
                                <a href="<?= safe($detailsUrl) ?>">
                                    <?= safe($job['title'] ?: 'Remote job opportunity') ?>
                                </a>
                            </h2>

                            <div class="job-company">
                                <?= safe($job['company'] ?: 'Remote company') ?>
                            </div>
                        </div>

                        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;justify-content:flex-end;">
                            <span class="job-badge <?= $freeCanApply ? '' : 'premium' ?>">
                                <?= safe($applyLabel) ?>
                            </span>

                            <span class="job-badge" style="background:rgba(34,197,94,.12);color:#15803d;">
                                <?= safe($status) ?>
                            </span>
                        </div>
                    </div>

                    <div class="job-pills">
                        <span class="job-pill"><?= safe($job['country_group'] ?: 'Global') ?></span>
                        <span class="job-pill"><?= safe($job['category'] ?: 'Remote') ?></span>
                        <span class="job-pill"><?= safe($job['job_type'] ?: 'Remote') ?></span>
                        <span class="job-pill"><?= safe(appliedJobFormatEstimatedMonthlyValue($estimatedMonthly)) ?></span>

                        <?php if (!empty($appliedAt)): ?>
                            <span class="job-pill">
                                Applied <?= safe(timeAgo($appliedAt)) ?>
                            </span>
                        <?php endif; ?>

                        <?php if (!empty($job['expires_at'])): ?>
                            <span class="job-pill">
                                Expires: <?= safe(date('M j, Y', strtotime($job['expires_at']))) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <p class="job-desc">
                        <?= safe(appliedJobShortDescription($job['description'] ?? '', 220)) ?>
                    </p>

                    <div class="job-footer">
                        <div class="salary">
                            <?= safe($job['salary'] ?: 'Salary not stated') ?>
                        </div>

                        <div class="job-actions-row">
                            <a href="<?= safe($detailsUrl) ?>" class="view-btn">
                                View Details
                            </a>

                            <a href="<?= safe(publicUrl('jobs.php')) ?>" class="view-btn" style="background:#0f172a;">
                                More Jobs
                            </a>
                        </div>
                    </div>

                </article>

            <?php endforeach; ?>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>