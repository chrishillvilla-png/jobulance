<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pdo = getJobulanceDB();

$jobId = (int)($_GET['id'] ?? 0);

if ($jobId <= 0) {
    redirect('jobs.php');
}

$stmt = $pdo->prepare("
    SELECT *
    FROM jobs
    WHERE id = ?
    AND is_active = 1
    AND (expires_at IS NULL OR expires_at > NOW())
    LIMIT 1
");

$stmt->execute([$jobId]);

$job = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$job) {
    redirect('jobs.php');
}

$user = currentUser();
$isLoggedIn = isLoggedIn();
$proStatus = proExpiryStatus($user);

$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

/**
 * Free application policy:
 * - Free users can apply to jobs up to $800/month estimated value.
 * - Pro users can apply to all jobs.
 * - Missing or unclear salary is Pro-only.
 */
function detailJobFreeMonthlyLimit(): float
{
    return 800.00;
}

function detailJobExtractPayAmounts(?string $salary): array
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
        $hasK = !empty($match[2]);

        if ($hasK) {
            $number *= 1000;
        }

        if ($number > 0) {
            $amounts[] = $number;
        }
    }

    return $amounts;
}

function detailJobDetectSalaryPeriod(?string $salary, float $maxPay): ?string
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

function detailJobEstimateMonthlyValue(?string $salary): ?float
{
    $amounts = detailJobExtractPayAmounts($salary);

    if (!$amounts) {
        return null;
    }

    $maxPay = max($amounts);
    $period = detailJobDetectSalaryPeriod($salary, $maxPay);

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

function detailJobFormatEstimatedMonthlyValue(?float $amount): string
{
    if ($amount === null || $amount <= 0) {
        return 'Not clear';
    }

    return '$' . number_format($amount, 0) . '/month estimated';
}

function detailJobFreeUserCanApply(array $job): bool
{
    $estimatedMonthly = detailJobEstimateMonthlyValue($job['salary'] ?? '');

    if ($estimatedMonthly === null) {
        return false;
    }

    return $estimatedMonthly <= detailJobFreeMonthlyLimit();
}

function detailJobApplyRuleLabel(array $job): string
{
    return detailJobFreeUserCanApply($job) ? 'Free Apply' : 'Pro Apply';
}

function detailJobApplyRuleNote(array $job): string
{
    $estimatedMonthly = detailJobEstimateMonthlyValue($job['salary'] ?? '');
    $freeLimit = detailJobFreeMonthlyLimit();

    if ($estimatedMonthly === null) {
        return 'Salary is not clear, so Pro access is required to apply.';
    }

    if ($estimatedMonthly <= $freeLimit) {
        return 'Free users can apply. Estimated value: ' . detailJobFormatEstimatedMonthlyValue($estimatedMonthly) . '.';
    }

    return 'Pro required. Estimated value: ' . detailJobFormatEstimatedMonthlyValue($estimatedMonthly) . ', above the free limit of $' . number_format($freeLimit, 0) . '/month.';
}

$freeCanApply = detailJobFreeUserCanApply($job);
$userCanApply = $isLoggedIn && ($isPro || $freeCanApply);
$applyRuleLabel = detailJobApplyRuleLabel($job);
$applyRuleNote = detailJobApplyRuleNote($job);
$estimatedMonthly = detailJobEstimateMonthlyValue($job['salary'] ?? '');

$jobApplyUrlRaw = trim((string)($job['apply_url'] ?? ''));
$jobApplyUrlLower = strtolower($jobApplyUrlRaw);
$jobDescriptionLower = strtolower(trim((string)($job['description'] ?? '')));

$isValidApplyUrl = $jobApplyUrlRaw !== '' && filter_var($jobApplyUrlRaw, FILTER_VALIDATE_URL);

$jobSource = '';

if (str_contains($jobApplyUrlLower, 'remotive.com') || str_contains($jobDescriptionLower, 'source: remotive')) {
    $jobSource = 'Remotive';
} elseif (!empty($job['source'])) {
    $jobSource = trim((string)$job['source']);
}

$isSaved = false;
$isApplied = false;

if ($user) {
    $savedStmt = $pdo->prepare("
        SELECT id
        FROM saved_jobs
        WHERE user_id = ?
        AND job_id = ?
        LIMIT 1
    ");
    $savedStmt->execute([
        (int)$user['id'],
        $jobId
    ]);
    $isSaved = (bool)$savedStmt->fetch();

    $appliedStmt = $pdo->prepare("
        SELECT id
        FROM applied_jobs
        WHERE user_id = ?
        AND job_id = ?
        LIMIT 1
    ");
    $appliedStmt->execute([
        (int)$user['id'],
        $jobId
    ]);
    $isApplied = (bool)$appliedStmt->fetch();
}

$status = $_GET['saved'] ?? '';
$unsavedStatus = $_GET['unsaved'] ?? '';
$appliedStatus = $_GET['applied'] ?? '';
$proRequiredStatus = $_GET['pro_required'] ?? '';

$pageTitle = $job['title'] ?: 'Job Details';
$extraCss = ['assets/css/jobs.css'];
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="jobs-page">
    <div class="container">

        <?php if ($status === '1'): ?>
            <div class="alert success">
                Job saved successfully.
            </div>
        <?php endif; ?>

        <?php if ($unsavedStatus === '1'): ?>
            <div class="alert info">
                Job removed from saved jobs.
            </div>
        <?php endif; ?>

        <?php if ($appliedStatus === '1'): ?>
            <div class="alert success">
                Job marked as applied.
            </div>
        <?php endif; ?>

        <?php if ($proRequiredStatus === '1'): ?>
            <div class="alert error">
                This job requires Pro access because it is above the free application limit or the salary is unclear.
            </div>
        <?php endif; ?>

        <?php if (!$isLoggedIn): ?>
            <div class="alert info">
                You can view this job freely. Create an account to save or apply through Jobulance.
            </div>
        <?php elseif (!empty($proStatus['is_expired']) && !$freeCanApply): ?>
            <div class="alert error">
                Your Pro access has expired. This job requires Pro access to apply, but you can still browse and save it.
            </div>
        <?php elseif (!empty($proStatus['is_expired']) && $freeCanApply): ?>
            <div class="alert info">
                Your Pro access has expired, but this job is within the free application limit, so you can still apply.
            </div>
        <?php elseif (!empty($proStatus['is_active']) && $proStatus['days_left'] !== null && $proStatus['days_left'] <= 7): ?>
            <div class="alert info">
                Your Pro access expires in <?= (int)$proStatus['days_left'] ?> day(s). Renew early to keep applying to all Pro opportunities.
            </div>
        <?php endif; ?>

        <section class="jobs-hero">
            <h1><?= safe($job['title'] ?: 'Remote job opportunity') ?></h1>
            <p>
                <?= safe($job['company'] ?: 'Remote company') ?> •
                <?= safe($job['country_group'] ?: 'Global') ?> •
                <?= safe($job['job_type'] ?: 'Remote') ?>
            </p>
        </section>

        <div class="jobs-layout">

            <section>

                <article class="job-card">

                    <div class="job-top">
                        <div>
                            <h2 class="job-title">
                                <?= safe($job['title'] ?: 'Remote job opportunity') ?>
                            </h2>

                            <div class="job-company">
                                <?= safe($job['company'] ?: 'Remote company') ?>
                            </div>
                        </div>

                        <span class="job-badge <?= $freeCanApply ? '' : 'premium' ?>">
                            <?= safe($applyRuleLabel) ?>
                        </span>
                    </div>

                    <div class="job-pills">
                        <span class="job-pill"><?= safe($job['country_group'] ?: 'Global') ?></span>
                        <span class="job-pill"><?= safe($job['category'] ?: 'Remote') ?></span>
                        <span class="job-pill"><?= safe($job['job_type'] ?: 'Remote') ?></span>

                        <?php if ($jobSource !== ''): ?>
                            <span class="job-pill source-pill">
                                Source: <?= safe($jobSource) ?>
                            </span>
                        <?php endif; ?>

                        <span class="job-pill">
                            <?= safe(detailJobFormatEstimatedMonthlyValue($estimatedMonthly)) ?>
                        </span>

                        <?php if (!empty($job['expires_at'])): ?>
                            <span class="job-pill">
                                Expires: <?= safe(date('M j, Y', strtotime($job['expires_at']))) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="salary" style="margin:18px 0;font-size:1.2rem;">
                        <?= safe($job['salary'] ?: 'Salary not stated') ?>
                    </div>

                    <div class="job-apply-note" style="margin:0 0 18px;color:#64748b;font-weight:800;line-height:1.6;">
                        <?= safe($applyRuleNote) ?>
                    </div>

                    <div class="job-desc" style="font-size:1rem;">
                        <?= nl2br(safe($job['description'] ?: 'No description available yet.')) ?>
                    </div>

                    <div class="job-footer" style="margin-top:24px;">

                        <a href="<?= safe(publicUrl('jobs.php')) ?>" class="view-btn" style="background:#0f172a;">
                            ← Back to Jobs
                        </a>

                        <?php if ($isLoggedIn): ?>

                            <?php if ($isSaved): ?>
                                <a href="<?= safe(publicUrl('unsave-job.php?id=' . (int)$job['id'])) ?>" class="view-btn" style="background:#64748b;">
                                    Unsave Job
                                </a>
                            <?php else: ?>
                                <a href="<?= safe(publicUrl('save-job.php?id=' . (int)$job['id'])) ?>" class="view-btn" style="background:#0f172a;">
                                    Save Job
                                </a>
                            <?php endif; ?>

                        <?php endif; ?>

                        <?php if (!$isLoggedIn): ?>

                            <a href="<?= safe(publicUrl('login.php')) ?>" class="view-btn">
                                Login to Continue
                            </a>

                            <a href="<?= safe(publicUrl('register.php')) ?>" class="view-btn" style="background:#E74C3C;">
                                Join to Apply
                            </a>

                        <?php elseif ($userCanApply): ?>

                            <?php if ($isApplied): ?>

                                <span class="view-btn" style="background:#16a34a;">
                                    Already Marked Applied
                                </span>

                            <?php else: ?>

                                <?php if ($isValidApplyUrl): ?>
                                    <a
                                        href="<?= safe($jobApplyUrlRaw) ?>"
                                        class="view-btn"
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        <?= $isPro ? 'Apply Now' : 'Apply Free' ?>
                                    </a>
                                <?php else: ?>
                                    <span class="view-btn" style="background:#64748b;">
                                        Apply Link Unavailable
                                    </span>
                                <?php endif; ?>

                                <a href="<?= safe(publicUrl('mark-applied.php?job_id=' . (int)$job['id'])) ?>" class="view-btn" style="background:#16a34a;">
                                    Mark Applied
                                </a>

                            <?php endif; ?>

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

                </article>

            </section>

            <aside>

                <div class="side-card">
                    <h3>Application Access</h3>

                    <?php if (!$isLoggedIn): ?>
                        <p>
                            Login or create an account to save this job and apply where your account is eligible.
                        </p>
                    <?php elseif ($isPro): ?>
                        <p>
                            Your Pro access is active. You can apply to all available jobs and track this opportunity.
                        </p>
                    <?php elseif ($freeCanApply): ?>
                        <p>
                            This job is within the free application limit, so you can apply without Pro.
                        </p>
                    <?php elseif (!empty($proStatus['is_expired'])): ?>
                        <p>
                            Your Pro access has expired. Renew Pro to apply to this higher-pay or unclear-salary opportunity.
                        </p>
                    <?php else: ?>
                        <p>
                            This job requires Pro access because it is above the free application limit or the salary is unclear.
                        </p>
                    <?php endif; ?>
                </div>

                <div class="side-card">
                    <h3>Free Application Rule</h3>
                    <p>
                        Free members can apply to selected beginner-friendly jobs up to $<?= number_format(detailJobFreeMonthlyLimit(), 0) ?>/month estimated value. Hourly, weekly, daily, and yearly salaries are converted into a monthly estimate first.
                    </p>
                </div>

                <div class="side-card">
                    <h3>Pro Advantage</h3>
                    <p>
                        Pro members can apply to all jobs, including higher-pay and unclear-salary roles. Job alerts are also reserved for Pro members.
                    </p>
                </div>

                <div class="side-card">
                    <h3>Safety Reminder</h3>
                    <p>
                        Never pay an employer to get hired. Avoid jobs asking for private banking details or suspicious upfront fees.
                    </p>
                </div>

                <div class="side-card">
                    <h3>More Opportunities</h3>
                    <p>
                        Return to the jobs page to explore more remote roles by category and country.
                    </p>
                </div>

            </aside>

        </div>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>