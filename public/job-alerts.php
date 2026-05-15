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

$pageTitle = 'Job Alerts';
$extraCss = ['assets/css/job-alerts.css'];

$userId = (int)$user['id'];

$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

$error = '';
$success = '';

$countryOptions = [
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
    'India',
    'Philippines'
];

$categoryOptions = [
    'Any',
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
    'Remote'
];

$frequencyOptions = ['daily', 'weekly', 'monthly'];

function normalizeJobAlertKeyword(string $keyword): ?string
{
    $keyword = trim(preg_replace('/\s+/', ' ', $keyword));

    if ($keyword === '') {
        return null;
    }

    if (function_exists('mb_substr')) {
        return mb_substr($keyword, 0, 80);
    }

    return substr($keyword, 0, 80);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = trim($_POST['action'] ?? '');

    if ($action === 'create') {

        if (!$isPro) {
            redirect('job-alerts.php?pro_required=1');
        }

        $keyword = normalizeJobAlertKeyword((string)($_POST['keyword'] ?? ''));
        $country = trim((string)($_POST['country'] ?? 'Global'));
        $category = trim((string)($_POST['category'] ?? 'Any'));
        $frequency = trim((string)($_POST['frequency'] ?? 'daily'));

        if (!in_array($country, $countryOptions, true)) {
            $country = 'Global';
        }

        if (!in_array($category, $categoryOptions, true)) {
            $category = 'Any';
        }

        if (!in_array($frequency, $frequencyOptions, true)) {
            $frequency = 'daily';
        }

        $dbCategory = ($category === 'Any') ? null : $category;

        /*
        |--------------------------------------------------------------------------
        | Prevent Duplicate Alerts
        |--------------------------------------------------------------------------
        | Same user + keyword + country + category + frequency should not be saved twice.
        */
        $duplicate = $pdo->prepare("
            SELECT id
            FROM job_alerts
            WHERE user_id = ?
            AND COALESCE(keyword, '') = COALESCE(?, '')
            AND country = ?
            AND COALESCE(category, '') = COALESCE(?, '')
            AND frequency = ?
            LIMIT 1
        ");

        $duplicate->execute([
            $userId,
            $keyword,
            $country,
            $dbCategory,
            $frequency
        ]);

        if ($duplicate->fetch()) {
            $error = 'You already have this exact job alert saved.';
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO job_alerts
                (
                    user_id,
                    keyword,
                    country,
                    category,
                    frequency
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?
                )
            ");

            $stmt->execute([
                $userId,
                $keyword,
                $country,
                $dbCategory,
                $frequency
            ]);

            createActivity(
                'job_alert',
                activityCountryIcon($user['country'] ?? '') . ' ' . activityDisplayName($user['full_name'] ?? '') . ' created a job alert',
                $user['country'] ?? '',
                activityCountryIcon($user['country'] ?? '')
            );

            redirect('job-alerts.php?created=1');
        }
    }

    if ($action === 'delete') {

        $alertId = (int)($_POST['alert_id'] ?? 0);

        if ($alertId > 0) {
            $delete = $pdo->prepare("
                DELETE FROM job_alerts
                WHERE id = ?
                AND user_id = ?
                LIMIT 1
            ");

            $delete->execute([
                $alertId,
                $userId
            ]);
        }

        redirect('job-alerts.php?deleted=1');
    }
}

if (($_GET['created'] ?? '') === '1') {
    $success = 'Job alert created successfully.';
}

if (($_GET['deleted'] ?? '') === '1') {
    $success = 'Job alert deleted successfully.';
}

if (($_GET['pro_required'] ?? '') === '1') {
    $error = 'Job alerts are a Pro feature. Upgrade to Pro to create new job alerts.';
}

$alertsStmt = $pdo->prepare("
    SELECT *
    FROM job_alerts
    WHERE user_id = ?
    ORDER BY created_at DESC
");

$alertsStmt->execute([$userId]);
$alerts = $alertsStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="alerts-page">
    <div class="container">

        <section class="alerts-hero">
            <div>
                <span class="alerts-kicker">Pro Job Alerts</span>
                <h1>Get matched with remote opportunities faster</h1>
                <p>
                    Job alerts help Pro members receive matching remote opportunities by keyword, country, category, or a combination of them.
                    Free members can still search jobs manually on the jobs page.
                </p>
            </div>

            <div class="alerts-count-card">
                <span>Your Alerts</span>
                <strong><?= number_format(count($alerts)) ?></strong>
                <small><?= $isPro ? 'Active alert preferences' : 'Pro feature' ?></small>
            </div>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <?php if ($isPro): ?>
            <div class="alert info">
                Your Pro access is active. You can create job alerts and get notified when matching jobs are available.
            </div>
        <?php elseif (!empty($proStatus['is_expired'])): ?>
            <div class="alert error">
                Your Pro access has expired. You can delete existing alerts, but you need to renew Pro to create new job alerts.
                <a href="<?= safe(publicUrl('pay.php')) ?>" style="font-weight:900;color:#E74C3C;text-decoration:none;">Renew Pro</a>
            </div>
        <?php else: ?>
            <div class="alert info">
                Job alerts are reserved for Pro members. You can still search and apply to free-eligible jobs manually.
                <a href="<?= safe(publicUrl('pay.php')) ?>" style="font-weight:900;color:#E74C3C;text-decoration:none;">Become Pro</a>
            </div>
        <?php endif; ?>

        <div class="alerts-grid">

            <section class="alerts-card">
                <h2>Create Job Alert</h2>

                <?php if ($isPro): ?>

                    <p>
                        Keep keyword empty if you want alerts by country/category only.
                        Example: country “Africa” + category “Customer Support”.
                    </p>

                    <form method="post" class="alerts-form">

                        <input type="hidden" name="action" value="create">

                        <div class="form-group">
                            <label>Keyword</label>
                            <input
                                type="text"
                                name="keyword"
                                class="form-control"
                                maxlength="80"
                                placeholder="Virtual assistant, writing, support..."
                            >
                        </div>

                        <div class="form-group">
                            <label>Country / Region Group</label>
                            <select name="country" class="form-control">
                                <?php foreach ($countryOptions as $option): ?>
                                    <option value="<?= safe($option) ?>"><?= safe($option) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Category</label>
                            <select name="category" class="form-control">
                                <?php foreach ($categoryOptions as $option): ?>
                                    <option value="<?= safe($option) ?>"><?= safe($option) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Frequency</label>
                            <select name="frequency" class="form-control">
                                <option value="daily">Daily</option>
                                <option value="weekly">Weekly</option>
                                <option value="monthly">Monthly</option>
                            </select>
                        </div>

                        <button type="submit" class="alerts-btn">
                            Create Alert
                        </button>

                    </form>

                <?php else: ?>

                    <p>
                        Job alerts give Pro members faster access to fresh remote opportunities.
                        Free members can continue browsing and applying from the jobs page manually.
                    </p>

                    <div class="empty-alert" style="margin-top:16px;">
                        <strong>Pro Feature</strong><br>
                        Upgrade to Pro to create alerts for keywords, countries, and categories.
                    </div>

                    <a
                        href="<?= safe(publicUrl('pay.php')) ?>"
                        class="alerts-btn"
                        style="display:inline-flex;text-decoration:none;margin-top:16px;"
                    >
                        <?= !empty($proStatus['is_expired']) ? 'Renew Pro' : 'Become Pro' ?>
                    </a>

                <?php endif; ?>

            </section>

            <aside class="alerts-card">
                <h2>Your Alerts</h2>

                <div class="alerts-list">

                    <?php if (!$alerts): ?>
                        <div class="empty-alert">
                            You have not created any job alerts yet.
                        </div>
                    <?php endif; ?>

                    <?php foreach ($alerts as $alert): ?>
                        <div class="alert-item">
                            <div>
                                <strong>
                                    <?= safe($alert['keyword'] ?: 'Any keyword') ?>
                                </strong>

                                <span>
                                    <?= safe($alert['country'] ?: 'Global') ?>
                                    •
                                    <?= safe($alert['category'] ?: 'Any category') ?>
                                    •
                                    <?= safe(ucfirst($alert['frequency'] ?: 'daily')) ?>
                                </span>
                            </div>

                            <form method="post" onsubmit="return confirm('Delete this job alert?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="alert_id" value="<?= (int)$alert['id'] ?>">

                                <button type="submit" class="delete-alert-btn">
                                    Delete
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>

                </div>
            </aside>

        </div>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>