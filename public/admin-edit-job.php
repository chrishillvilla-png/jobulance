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

$jobId = (int)($_GET['id'] ?? 0);

if ($jobId <= 0) {
    redirect('admin-jobs.php');
}

$stmt = $pdo->prepare("
    SELECT *
    FROM jobs
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$jobId]);
$job = $stmt->fetch();

if (!$job) {
    redirect('admin-jobs.php');
}

$pageTitle = 'Edit Job';
$extraCss = ['assets/css/admin-job-form.css'];

$error = '';

$categoryOptions = [
    'Customer Support',
    'Virtual Assistant',
    'Writing',
    'Social Media',
    'Admin',
    'Design',
    'Data Entry',
    'Marketing',
    'Sales',
    'Tech'
];

$countryOptions = [
    'Global',
    'United States',
    'United Kingdom',
    'Canada',
    'Africa',
    'Europe'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $title = trim($_POST['title'] ?? '');
    $company = trim($_POST['company'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $countryGroup = trim($_POST['country_group'] ?? 'Global');
    $jobType = trim($_POST['job_type'] ?? 'Remote');
    $salary = trim($_POST['salary'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $applyUrl = trim($_POST['apply_url'] ?? '');
    $isPremium = isset($_POST['is_premium']) ? 1 : 0;
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $expiresAt = trim($_POST['expires_at'] ?? '');

    if ($title === '' || $company === '' || $description === '') {
        $error = 'Please fill in job title, company, and description.';
    } elseif ($applyUrl !== '' && !filter_var($applyUrl, FILTER_VALIDATE_URL)) {
        $error = 'Please enter a valid application URL.';
    } else {

        $expiresValue = $expiresAt !== '' ? $expiresAt . ' 23:59:59' : null;

        $update = $pdo->prepare("
            UPDATE jobs
            SET
                title = ?,
                company = ?,
                category = ?,
                country_group = ?,
                job_type = ?,
                salary = ?,
                description = ?,
                apply_url = ?,
                is_premium = ?,
                is_active = ?,
                expires_at = ?
            WHERE id = ?
            LIMIT 1
        ");

        $update->execute([
            $title,
            $company,
            $category,
            $countryGroup,
            $jobType,
            $salary,
            $description,
            $applyUrl,
            $isPremium,
            $isActive,
            $expiresValue,
            $jobId
        ]);

        createActivity(
            'job_updated',
            '💼 A remote job listing was updated on Jobulance',
            'Global',
            '💼'
        );

        redirect('admin-jobs.php?edited=1');
    }
}

$expiryDate = '';

if (!empty($job['expires_at'])) {
    $expiryDate = date('Y-m-d', strtotime($job['expires_at']));
}
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="admin-job-form-page">
    <div class="container">

        <section class="admin-form-hero">
            <div>
                <span class="admin-form-kicker">Admin Jobs</span>
                <h1>Edit Job</h1>
                <p>
                    Update this job listing and control whether it remains active or premium.
                </p>
            </div>

            <a href="admin-jobs.php" class="admin-back-btn">
                ← Back to Jobs
            </a>
        </section>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <section class="admin-form-card">

            <form method="post" class="admin-job-form">

                <div class="form-grid">

                    <div class="form-group">
                        <label>Job Title</label>
                        <input
                            type="text"
                            name="title"
                            class="form-control"
                            value="<?= safe($job['title']) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Company</label>
                        <input
                            type="text"
                            name="company"
                            class="form-control"
                            value="<?= safe($job['company']) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Category</label>
                        <select name="category" class="form-control">
                            <?php foreach ($categoryOptions as $option): ?>
                                <option value="<?= safe($option) ?>" <?= ($job['category'] === $option) ? 'selected' : '' ?>>
                                    <?= safe($option) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Country Group</label>
                        <select name="country_group" class="form-control">
                            <?php foreach ($countryOptions as $option): ?>
                                <option value="<?= safe($option) ?>" <?= ($job['country_group'] === $option) ? 'selected' : '' ?>>
                                    <?= safe($option) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Job Type</label>
                        <input
                            type="text"
                            name="job_type"
                            class="form-control"
                            value="<?= safe($job['job_type']) ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label>Salary</label>
                        <input
                            type="text"
                            name="salary"
                            class="form-control"
                            value="<?= safe($job['salary']) ?>"
                            placeholder="$500 - $1,200/month"
                        >
                    </div>

                    <div class="form-group">
                        <label>Application URL</label>
                        <input
                            type="url"
                            name="apply_url"
                            class="form-control"
                            value="<?= safe($job['apply_url']) ?>"
                            placeholder="https://example.com/apply"
                        >
                    </div>

                    <div class="form-group">
                        <label>Expiry Date</label>
                        <input
                            type="date"
                            name="expires_at"
                            class="form-control"
                            value="<?= safe($expiryDate) ?>"
                        >
                    </div>

                </div>

                <div class="form-group">
                    <label>Description</label>
                    <textarea
                        name="description"
                        class="form-control"
                        rows="8"
                        required
                    ><?= safe($job['description']) ?></textarea>
                </div>

                <div class="checkbox-row">
                    <label>
                        <input type="checkbox" name="is_premium" <?= ((int)$job['is_premium'] === 1) ? 'checked' : '' ?>>
                        Premium apply job
                    </label>

                    <label>
                        <input type="checkbox" name="is_active" <?= ((int)$job['is_active'] === 1) ? 'checked' : '' ?>>
                        Active listing
                    </label>
                </div>

                <button type="submit" class="admin-save-btn">
                    Save Changes
                </button>

            </form>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>