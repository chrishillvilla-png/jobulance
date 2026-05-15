<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pageTitle = 'Remote Jobs';
$extraCss = ['assets/css/jobs.css'];

$pdo = getJobulanceDB();

$user = currentUser();
$isLoggedIn = isLoggedIn();
$isPro = userHasActivePro($user);
$proStatus = proExpiryStatus($user);

$search = trim((string)($_GET['search'] ?? ''));
$country = trim((string)($_GET['country'] ?? 'Choose Location'));
$category = trim((string)($_GET['category'] ?? 'Choose Job Category'));
$sort = trim((string)($_GET['sort'] ?? 'newest'));
$userCountry = trim((string)($user['country'] ?? ''));
$userRegion = trim((string)($user['region_group'] ?? ''));

$userCountryLower = strtolower($userCountry);
$userRegionLower = strtolower($userRegion);

$countryOptions = [
    'Choose Location',
    'Global',
    'United States',
    'United Kingdom',
    'Canada',
    'Africa',
    'Europe',
    'Asia',
    'North America',
    'Nigeria',
    'Ghana',
    'Kenya',
    'South Africa',
    'Uganda',
    'Tanzania',
    'Rwanda',
    'India',
    'Philippines',
    'Pakistan',
    'Bangladesh',
    'Indonesia',
    'Malaysia',
    'Singapore'
];

$categoryOptions = [
    'Choose Job Category',
    'Customer Support',
    'Virtual Assistant',
    'Writing',
    'Social Media',
    'Admin',
    'Design',
    'Data Entry',
    'Marketing',
    'Sales',
    'Tech',
    'Engineering',
    'Software Development',
    'Product',
    'Project Management',
    'Finance',
    'Human Resources',
    'Operations',
    'Education',
    'Healthcare',
    'Other'
];

$sortOptions = ['newest', 'salary_high', 'salary_low'];

if (!in_array($country, $countryOptions, true)) {
    $country = 'Choose Location';
}

if (!in_array($category, $categoryOptions, true)) {
    $category = 'Choose Job Category';
}

if (!in_array($sort, $sortOptions, true)) {
    $sort = 'newest';
}

/**
 * Free application policy:
 * - Free users can apply to jobs up to $800/month estimated value.
 * - Pro users can apply to all jobs.
 * - Missing or unclear salary is Pro-only.
 */
function jobFreeMonthlyLimit(): float
{
    return 800.00;
}

function jobsTableHasColumn(PDO $pdo, string $column): bool
{
    static $cache = [];

    if (isset($cache[$column])) {
        return $cache[$column];
    }

    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'jobs'
            AND COLUMN_NAME = ?
        ");

        $stmt->execute([$column]);
        $cache[$column] = ((int)$stmt->fetchColumn() > 0);

        return $cache[$column];
    } catch (Throwable $e) {
        error_log('Jobs column check error: ' . $e->getMessage());
        $cache[$column] = false;

        return false;
    }
}

function jobSourceLabel(array $job): string
{
    $applyUrl = strtolower(trim((string)($job['apply_url'] ?? '')));
    $description = strtolower(trim((string)($job['description'] ?? '')));

    if (str_contains($applyUrl, 'remotive.com') || str_contains($description, 'source: remotive')) {
        return 'Remotive';
    }

    return trim((string)($job['source'] ?? ''));
}

function jobShortDescription(?string $description, int $limit = 220): string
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

function jobExtractPayAmounts(?string $salary): array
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

function jobDetectSalaryPeriod(?string $salary, float $maxPay): ?string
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

    /*
     * Reasonable fallback:
     * - Big numbers like 30000, 60000, 120000 are usually yearly salaries.
     * - Smaller numbers like 500, 800, 1500 are usually monthly in many remote-job listings.
     */
    if ($maxPay >= 10000) {
        return 'yearly';
    }

    if ($maxPay > 0) {
        return 'monthly';
    }

    return null;
}

function jobEstimateMonthlyValue(?string $salary): ?float
{
    $amounts = jobExtractPayAmounts($salary);

    if (!$amounts) {
        return null;
    }

    $maxPay = max($amounts);
    $period = jobDetectSalaryPeriod($salary, $maxPay);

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

function jobFormatEstimatedMonthlyValue(?float $amount): string
{
    if ($amount === null || $amount <= 0) {
        return 'Not clear';
    }

    return '$' . number_format($amount, 0) . '/month estimated';
}

function jobFreeUserCanApply(array $job): bool
{
    $estimatedMonthly = jobEstimateMonthlyValue($job['salary'] ?? '');

    if ($estimatedMonthly === null) {
        return false;
    }

    return $estimatedMonthly <= jobFreeMonthlyLimit();
}

function jobApplyRuleLabel(array $job): string
{
    return jobFreeUserCanApply($job) ? 'Free Apply' : 'Pro Apply';
}

function jobApplyRuleNote(array $job): string
{
    $estimatedMonthly = jobEstimateMonthlyValue($job['salary'] ?? '');
    $freeLimit = jobFreeMonthlyLimit();

    if ($estimatedMonthly === null) {
        return 'Salary is not clear, so Pro access is required to apply.';
    }

    if ($estimatedMonthly <= $freeLimit) {
        return 'Free users can apply. Estimated value: ' . jobFormatEstimatedMonthlyValue($estimatedMonthly) . '.';
    }

    return 'Pro required. Estimated value: ' . jobFormatEstimatedMonthlyValue($estimatedMonthly) . ', above the free limit of $' . number_format($freeLimit, 0) . '/month.';
}

$hasMinSalary = jobsTableHasColumn($pdo, 'min_salary');
$hasMaxSalary = jobsTableHasColumn($pdo, 'max_salary');

$sql = "
    SELECT *
    FROM jobs
    WHERE is_active = 1
    AND (expires_at IS NULL OR expires_at > NOW())

    AND (
        country_group = 'Global'

        OR LOWER(country_group) = ?

        OR LOWER(provider_location) = ?

        OR LOWER(eligible_locations) LIKE ?

        OR LOWER(eligible_locations) LIKE ?
    )
";

$params = [];

$params[] = $userCountryLower;
$params[] = $userRegionLower;
$params[] = '%' . $userCountryLower . '%';
$params[] = '%' . $userRegionLower . '%';

if ($search !== '') {
    $sql .= "
        AND (
            title LIKE ?
            OR company LIKE ?
            OR category LIKE ?
            OR country_group LIKE ?
            OR salary LIKE ?
            OR description LIKE ?
        )
    ";

    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($country !== 'Choose Location') {

    $sql .= "
        AND (
            country_group = ?
            OR eligible_locations LIKE ?
            OR eligible_locations LIKE '%Global%'
        )
    ";

    $params[] = $country;

    $params[] = '%' . $country . '%';
}

if ($category !== 'Choose Job Category') {
    $sql .= " AND category = ?";
    $params[] = $category;
}

if ($sort === 'salary_high' && $hasMaxSalary) {
    $sql .= " ORDER BY max_salary DESC, created_at DESC";
} elseif ($sort === 'salary_low' && $hasMinSalary) {
    $sql .= " ORDER BY min_salary ASC, created_at DESC";
} else {
    $sql .= " ORDER BY created_at DESC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalJobs = count($jobs);

$savedJobIds = [];

if ($isLoggedIn && $user) {
    try {
        $savedStmt = $pdo->prepare("
            SELECT job_id
            FROM saved_jobs
            WHERE user_id = ?
        ");

        $savedStmt->execute([(int)$user['id']]);
        $savedJobIds = array_map('intval', $savedStmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        error_log('Saved job lookup error on jobs page: ' . $e->getMessage());
        $savedJobIds = [];
    }
}
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="jobs-page">
    <div class="container">

        <section class="jobs-hero">
            <h1>Remote Jobs</h1>
            <p>
                Browse real remote opportunities by role, country, category, and work style.
                Free members can apply to selected beginner-friendly jobs, while Pro members can apply to all available jobs.
            </p>
        </section>

        <?php if (!$isLoggedIn): ?>
            <div class="alert info">
                You can browse jobs freely. Create an account when you are ready to save jobs or apply through Jobulance.
            </div>
        <?php elseif (!empty($proStatus['is_expired'])): ?>
            <div class="alert error">
                Your Pro access has expired. You can still browse, save, and apply to free-eligible jobs. Higher-pay and unclear-salary jobs require renewal.
            </div>
        <?php elseif (!empty($proStatus['is_active']) && $proStatus['days_left'] !== null && $proStatus['days_left'] <= 7): ?>
            <div class="alert info">
                Your Pro access expires in <?= (int)$proStatus['days_left'] ?> day(s). Renew early to keep applying to all Pro opportunities.
            </div>
        <?php elseif (!$isPro && $isLoggedIn): ?>
            <div class="alert info">
                Free members can apply to selected jobs up to $<?= number_format(jobFreeMonthlyLimit(), 0) ?>/month estimated value. Pro members can apply to all jobs and receive job alerts.
            </div>
        <?php endif; ?>

        <section class="filter-panel">
            <form method="get" class="filter-form">

                <input
                    type="text"
                    name="search"
                    class="filter-input"
                    placeholder="Search job title, company, category, salary..."
                    value="<?= safe($search) ?>"
                >

                <select name="country" class="filter-select">
                    <?php foreach ($countryOptions as $option): ?>
                        <option value="<?= safe($option) ?>" <?= $country === $option ? 'selected' : '' ?>>
                            <?= safe($option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="category" class="filter-select">
                    <?php foreach ($categoryOptions as $option): ?>
                        <option value="<?= safe($option) ?>" <?= $category === $option ? 'selected' : '' ?>>
                            <?= safe($option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="sort" class="filter-select">
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest Jobs</option>
                    <option value="salary_high" <?= $sort === 'salary_high' ? 'selected' : '' ?>>
                        Highest Pay<?= $hasMaxSalary ? '' : ' (when available)' ?>
                    </option>
                    <option value="salary_low" <?= $sort === 'salary_low' ? 'selected' : '' ?>>
                        Lowest Pay<?= $hasMinSalary ? '' : ' (when available)' ?>
                    </option>
                </select>

                <button class="filter-btn" type="submit">
                    Filter
                </button>

                <?php if ($search !== '' || $country !== 'Choose Location' || $category !== 'Choose Job Category' || $sort !== 'newest'): ?>
                    <a href="<?= safe(publicUrl('jobs.php')) ?>" class="filter-btn" style="text-decoration:none;background:#0f172a;">
                        Reset
                    </a>
                <?php endif; ?>

            </form>
        </section>

        <div class="jobs-layout">

            <section class="jobs-list">

                <?php if (!$jobs): ?>
                    <div class="empty-card">
                        <h3>No jobs found</h3>
                        <p>Try changing your search, location, category, or salary filter.</p>
                    </div>
                <?php endif; ?>

                <?php foreach ($jobs as $job): ?>
                    <?php
                        $jobId = (int)($job['id'] ?? 0);
                        $freeCanApply = jobFreeUserCanApply($job);
                        $jobSource = jobSourceLabel($job);
                        $isSaved = in_array($jobId, $savedJobIds, true);
                        $detailsUrl = publicUrl('job-details.php?id=' . $jobId);
                        $applyLabel = jobApplyRuleLabel($job);
                        $applyNote = jobApplyRuleNote($job);
                        $estimatedMonthly = jobEstimateMonthlyValue($job['salary'] ?? '');
                    ?>

                    <article class="job-card" data-job-id="<?= $jobId ?>">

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

                            <?php if ($jobSource !== ''): ?>
                                <span class="job-pill source-pill">
                                    Source: <?= safe($jobSource) ?>
                                </span>
                            <?php endif; ?>

                            <span class="job-pill">
                                <?= safe(jobFormatEstimatedMonthlyValue($estimatedMonthly)) ?>
                            </span>
                        </div>

                        <p class="job-desc">
                            <?= safe(jobShortDescription($job['description'] ?? '', 230)) ?>
                        </p>

                        <div class="job-apply-note" style="margin-top:10px;color:#64748b;font-weight:800;font-size:.9rem;">
                            <?= safe($applyNote) ?>
                        </div>

                        <div class="job-footer">
                            <div class="salary">
                                <?= safe($job['salary'] ?: 'Salary not stated') ?>
                            </div>

                            <div class="job-actions-row">
                                <a href="<?= safe($detailsUrl) ?>" class="view-btn">
                                    View Details
                                </a>

                                <?php if ($isLoggedIn): ?>
                                    <button
                                        type="button"
                                        class="view-btn save-job-btn <?= $isSaved ? 'saved' : '' ?>"
                                        data-job-id="<?= $jobId ?>"
                                        data-saved="<?= $isSaved ? '1' : '0' ?>"
                                        style="background:<?= $isSaved ? '#16a34a' : '#0f172a' ?>;"
                                    >
                                        <?= $isSaved ? 'Saved' : 'Save Job' ?>
                                    </button>
                                <?php endif; ?>

                                <?php if (!$isLoggedIn): ?>

                                    <a href="<?= safe(publicUrl('register.php')) ?>" class="view-btn" style="background:#0f172a;">
                                        Join to Apply
                                    </a>

                                <?php elseif ($isPro || $freeCanApply): ?>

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

            <aside>
                <div class="side-card">
                    <h3><?= number_format($totalJobs) ?> jobs found</h3>
                    <p>
                        Use filters to narrow down opportunities by role, location, category, and salary availability.
                    </p>
                </div>

                <div class="side-card">
                    <h3>Free Application Rule</h3>
                    <p>
                        Free members can apply to selected beginner-friendly jobs up to $<?= number_format(jobFreeMonthlyLimit(), 0) ?>/month estimated value. Hourly, weekly, daily, and yearly salaries are converted into a monthly estimate first.
                    </p>
                </div>

                <div class="side-card">
                    <h3>Pro Advantage</h3>
                    <p>
                        Active Pro members can apply to all available jobs, including higher-pay and unclear-salary opportunities. Job alerts are also reserved for Pro members.
                    </p>
                </div>

                <div class="side-card">
                    <h3>Jobulance Tip</h3>
                    <p>
                        Complete your profile and CV before applying. It helps you move faster when you find a suitable remote role.
                    </p>
                </div>
            </aside>

        </div>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>