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

/**
 * Free application policy:
 * - Free users can apply to jobs up to $800/month estimated value.
 * - Pro users can apply to all jobs.
 * - Missing or unclear salary is Pro-only.
 */
function savedJobFreeMonthlyLimit(): float
{
    return 800.00;
}

function savedJobExtractPayAmounts(?string $salary): array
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

function savedJobDetectSalaryPeriod(?string $salary, float $maxPay): ?string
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

function savedJobEstimateMonthlyValue(?string $salary): ?float
{
    $amounts = savedJobExtractPayAmounts($salary);

    if (!$amounts) {
        return null;
    }

    $maxPay = max($amounts);
    $period = savedJobDetectSalaryPeriod($salary, $maxPay);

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

function savedJobFormatEstimatedMonthlyValue(?float $amount): string
{
    if ($amount === null || $amount <= 0) {
        return 'Not clear';
    }

    return '$' . number_format($amount, 0) . '/month estimated';
}

function savedJobFreeUserCanApply(array $job): bool
{
    $estimatedMonthly = savedJobEstimateMonthlyValue($job['salary'] ?? '');

    if ($estimatedMonthly === null) {
        return false;
    }

    return $estimatedMonthly <= savedJobFreeMonthlyLimit();
}

function savedJobApplyRuleLabel(array $job): string
{
    return savedJobFreeUserCanApply($job) ? 'Free Apply' : 'Pro Apply';
}

function savedJobShortDescription(?string $description, int $limit = 220): string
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

function savedJobSavedTimeLabel(?string $savedAt): string
{
    if (!$savedAt) {
        return 'Saved recently';
    }

    $timestamp = strtotime($savedAt);

    if (!$timestamp) {
        return 'Saved recently';
    }

    return 'Saved ' . date('M j, Y', $timestamp);
}

$stmt = $pdo->prepare("
    SELECT jobs.*, saved_jobs.created_at AS saved_at
    FROM saved_jobs
    INNER JOIN jobs ON jobs.id = saved_jobs.job_id
    WHERE saved_jobs.user_id = ?
    AND jobs.is_active = 1
    AND (jobs.expires_at IS NULL OR jobs.expires_at > NOW())
    ORDER BY saved_jobs.created_at DESC
");

$stmt->execute([
    (int)$user['id']
]);

$jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Saved Jobs';
$extraCss = ['assets/css/jobs.css'];
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="jobs-page">
    <div class="container">

        <section class="jobs-hero">
            <h1>Saved Jobs</h1>
            <p>
                Keep track of remote jobs you want to review, apply for, or compare later.
            </p>
        </section>

        <?php if (!empty($proStatus['is_expired'])): ?>
            <div class="alert error">
                Your Pro access has expired. You can still apply to free-eligible saved jobs, but higher-pay and unclear-salary jobs require renewal.
            </div>
        <?php elseif ($isPro): ?>
            <div class="alert info">
                Your Pro access is active. You can apply to all available saved jobs.
            </div>
        <?php else: ?>
            <div class="alert info">
                Free members can apply to selected jobs up to $<?= number_format(savedJobFreeMonthlyLimit(), 0) ?>/month estimated value. Pro members can apply to all jobs.
            </div>
        <?php endif; ?>

        <section class="jobs-list">

            <?php if (!$jobs): ?>
                <div class="empty-card">
                    <h3>No saved jobs yet</h3>
                    <p>
                        You have not saved any active jobs yet. Browse the jobs page and save opportunities you want to review later.
                    </p>

                    <a href="<?= safe(publicUrl('jobs.php')) ?>" class="view-btn" style="margin-top:14px;display:inline-flex;text-decoration:none;">
                        Browse Jobs
                    </a>
                </div>
            <?php endif; ?>

            <?php foreach ($jobs as $job): ?>
                <?php
                    $jobId = (int)($job['id'] ?? 0);
                    $freeCanApply = savedJobFreeUserCanApply($job);
                    $userCanApply = $isPro || $freeCanApply;
                    $applyLabel = savedJobApplyRuleLabel($job);
                    $estimatedMonthly = savedJobEstimateMonthlyValue($job['salary'] ?? '');
                    $detailsUrl = publicUrl('job-details.php?id=' . $jobId);
                    $unsaveUrl = publicUrl('unsave-job.php?id=' . $jobId . '&return=saved');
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

                        <span class="job-badge <?= $freeCanApply ? '' : 'premium' ?>">
                            <?= safe($applyLabel) ?>
                        </span>
                    </div>

                    <div class="job-pills">
                        <span class="job-pill"><?= safe($job['country_group'] ?: 'Global') ?></span>
                        <span class="job-pill"><?= safe($job['category'] ?: 'Remote') ?></span>
                        <span class="job-pill"><?= safe($job['job_type'] ?: 'Remote') ?></span>
                        <span class="job-pill"><?= safe(savedJobFormatEstimatedMonthlyValue($estimatedMonthly)) ?></span>
                        <span class="job-pill"><?= safe(savedJobSavedTimeLabel($job['saved_at'] ?? '')) ?></span>

                        <?php if (!empty($job['expires_at'])): ?>
                            <span class="job-pill">
                                Expires: <?= safe(date('M j, Y', strtotime($job['expires_at']))) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <p class="job-desc">
                        <?= safe(savedJobShortDescription($job['description'] ?? '', 220)) ?>
                    </p>

                    <div class="job-footer">
                        <div class="salary">
                            <?= safe($job['salary'] ?: 'Salary not stated') ?>
                        </div>

                        <div class="job-actions-row">
                            <a href="<?= safe($detailsUrl) ?>" class="view-btn">
                                View Details
                            </a>

                            <a href="<?= safe($unsaveUrl) ?>" class="view-btn" style="background:#64748b;">
                                Unsave
                            </a>

                            <?php if ($userCanApply): ?>
                                <a href="<?= safe($detailsUrl) ?>" class="view-btn" style="background:#16a34a;">
                                    <?= $isPro ? 'Apply as Pro' : 'Apply Free' ?>
                                </a>
                            <?php else: ?>
                                <a
                                    href="<?= safe(publicUrl('pay.php')) ?>"
                                    class="view-btn js-pro-modal"
                                    data-pro-modal
                                    style="background:#E74C3C;"
                                >
                                    Become Pro to Apply
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                </article>

            <?php endforeach; ?>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>