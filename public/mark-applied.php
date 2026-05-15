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

$jobId = (int)($_GET['job_id'] ?? $_GET['id'] ?? 0);

if ($jobId <= 0) {
    redirect('jobs.php');
}

/**
 * Free application policy:
 * - Free users can apply to jobs up to $800/month estimated value.
 * - Pro users can apply to all jobs.
 * - Missing or unclear salary is Pro-only.
 */
function markAppliedFreeMonthlyLimit(): float
{
    return 800.00;
}

function markAppliedExtractPayAmounts(?string $salary): array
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

function markAppliedDetectSalaryPeriod(?string $salary, float $maxPay): ?string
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

function markAppliedEstimateMonthlyValue(?string $salary): ?float
{
    $amounts = markAppliedExtractPayAmounts($salary);

    if (!$amounts) {
        return null;
    }

    $maxPay = max($amounts);
    $period = markAppliedDetectSalaryPeriod($salary, $maxPay);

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

function markAppliedFreeUserCanApply(array $job): bool
{
    $estimatedMonthly = markAppliedEstimateMonthlyValue($job['salary'] ?? '');

    if ($estimatedMonthly === null) {
        return false;
    }

    return $estimatedMonthly <= markAppliedFreeMonthlyLimit();
}

$checkJob = $pdo->prepare("
    SELECT id, title, country_group, salary, apply_url
    FROM jobs
    WHERE id = ?
    AND is_active = 1
    AND (expires_at IS NULL OR expires_at > NOW())
    LIMIT 1
");

$checkJob->execute([$jobId]);
$job = $checkJob->fetch(PDO::FETCH_ASSOC);

if (!$job) {
    redirect('jobs.php?error=job_unavailable');
}

$freeCanApply = markAppliedFreeUserCanApply($job);

if (!$isPro && !$freeCanApply) {
    redirect('job-details.php?id=' . $jobId . '&pro_required=1');
}

$alreadyAppliedStmt = $pdo->prepare("
    SELECT id
    FROM applied_jobs
    WHERE user_id = ?
    AND job_id = ?
    LIMIT 1
");

$alreadyAppliedStmt->execute([
    (int)$user['id'],
    $jobId
]);

$alreadyApplied = (bool)$alreadyAppliedStmt->fetch();

if (!$alreadyApplied) {
    $stmt = $pdo->prepare("
        INSERT INTO applied_jobs
        (
            user_id,
            job_id,
            status,
            applied_at,
            updated_at
        )
        VALUES
        (
            ?,
            ?,
            'Applied',
            NOW(),
            NOW()
        )
    ");

    $stmt->execute([
        (int)$user['id'],
        $jobId
    ]);

    $displayName = activityDisplayName($user['full_name'] ?? '');
    $country = $user['country'] ?? '';
    $countryIcon = activityCountryIcon($country);

    createActivity(
        'applied_job',
        $countryIcon . ' ' . $displayName . ' applied for a remote job',
        $country,
        $countryIcon
    );
}

redirect('job-details.php?id=' . $jobId . '&applied=1');