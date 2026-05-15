<?php

define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

requireLogin();
requireAdmin();

$pdo = getJobulanceDB();

$pageTitle = 'Job Alert Queue Monitor';

$extraCss = ['/jobulance/public/assets/css/admin.css'];

/*
|--------------------------------------------------------------------------
| HELPERS
|--------------------------------------------------------------------------
*/

function previewAlertMatchingCountries(string $alertCountry): array
{
    $alertCountry = trim($alertCountry);

    if ($alertCountry === '' || $alertCountry === 'Global') {
        return ['Global'];
    }

    return array_values(array_unique([
        'Global',
        $alertCountry
    ]));
}

function previewJobSource(array $job): string
{
    $applyUrl = strtolower(
        trim((string)($job['apply_url'] ?? ''))
    );

    $description = strtolower(
        trim((string)($job['description'] ?? ''))
    );

    if (
        str_contains($applyUrl, 'remotive.com') ||
        str_contains($description, 'source: remotive')
    ) {
        return 'Remotive';
    }

    return 'Manual';
}

/*
|--------------------------------------------------------------------------
| LOAD ALERTS
|--------------------------------------------------------------------------
*/

$alertsStmt = $pdo->query("
    SELECT
        job_alerts.*,

        users.full_name,

        users.email,

        users.country AS user_country

    FROM job_alerts

    INNER JOIN users
        ON users.id = job_alerts.user_id

    ORDER BY job_alerts.created_at DESC
");

$alerts = $alertsStmt->fetchAll(PDO::FETCH_ASSOC);

$results = [];

/*
|--------------------------------------------------------------------------
| Queue Filter
|--------------------------------------------------------------------------
*/

$statusFilter = strtolower(
    trim((string)($_GET['status'] ?? 'all'))
);

$allowedFilters = [
    'all',
    'pending',
    'sent',
    'failed'
];

if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'all';
}

/*
|--------------------------------------------------------------------------
| Queue Summary Metrics
|--------------------------------------------------------------------------
*/

$totalQueued = (int)$pdo->query("
    SELECT COUNT(*)
    FROM job_alert_queue
")->fetchColumn();

$pendingQueued = (int)$pdo->query("
    SELECT COUNT(*)
    FROM job_alert_queue
    WHERE status = 'pending'
")->fetchColumn();

$sentToday = (int)$pdo->query("
    SELECT COUNT(*)
    FROM job_alert_queue
    WHERE status = 'sent'
    AND DATE(sent_at) = CURDATE()
")->fetchColumn();

$failedQueued = (int)$pdo->query("
    SELECT COUNT(*)
    FROM job_alert_queue
    WHERE status = 'failed'
")->fetchColumn();

$totalAlerts = (int)$pdo->query("
    SELECT COUNT(*)
    FROM job_alerts
")->fetchColumn();

/*
|--------------------------------------------------------------------------
| LOAD QUEUE RESULTS
|--------------------------------------------------------------------------
*/

foreach ($alerts as $alert) {

    $queueStmt = $pdo->prepare("
        SELECT
            q.id AS queue_id,

            q.status AS queue_status,

            q.created_at AS queued_at,

            j.*

        FROM job_alert_queue q

        INNER JOIN jobs j
            ON j.id = q.job_id

        WHERE q.alert_id = :alertId

        " . (
            $statusFilter !== 'all'
                ? " AND q.status = :statusFilter "
                : ""
        ) . "

        ORDER BY q.id DESC

        LIMIT 10
    ");

$params = [
    'alertId' => (int)$alert['id']
];

if ($statusFilter !== 'all') {
    $params['statusFilter'] = $statusFilter;
}

$queueStmt->execute($params);

    $matches = $queueStmt->fetchAll(PDO::FETCH_ASSOC);

    $matchingCountries = previewAlertMatchingCountries(
        (string)($alert['country'] ?? 'Global')
    );

    $results[] = [

        'alert' => $alert,

        'matches' => $matches,

        'matching_countries' => $matchingCountries
    ];
}

require_once __DIR__ . '/../app/includes/header.php';
?>

<style>
.admin-page{
    padding:40px 0 80px;
}

.admin-hub-page{
    width:100%;
}

.admin-hub-header{
    margin-bottom:30px;
}

.admin-hub-kicker{
    display:inline-flex;
    align-items:center;
    padding:8px 14px;
    border-radius:999px;
    background:#dbeafe;
    color:#1E66F5;
    font-size:.85rem;
    font-weight:800;
    margin-bottom:14px;
}

.admin-hub-header h1{
    font-size:2.2rem;
    line-height:1.1;
    color:#0f172a;
    margin-bottom:12px;
}

.admin-hub-header p{
    color:#64748b;
    max-width:760px;
    line-height:1.7;
}

.admin-stats-grid{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(180px,1fr));
    gap:18px;
    margin-bottom:24px;
}

.admin-stat-card{
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:22px;
    padding:20px;
    box-shadow:0 8px 25px rgba(15,23,42,.04);
}

.admin-stat-card span{
    display:block;
    color:#64748b;
    font-size:.85rem;
    font-weight:800;
    margin-bottom:10px;
}

.admin-stat-card strong{
    display:block;
    font-size:2rem;
    line-height:1;
    color:#0f172a;
    margin-bottom:10px;
}

.admin-stat-card small{
    color:#94a3b8;
    font-weight:700;
}

.admin-card{
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:28px;
    padding:28px;
    box-shadow:0 10px 30px rgba(15,23,42,.04);
}

.admin-card-header{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:20px;
    margin-bottom:24px;
}

.admin-card-header h2{
    margin:0;
    color:#0f172a;
}

.admin-card-header span{
    color:#64748b;
    font-weight:700;
}

.queue-filter-tabs{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
}

.queue-filter-tabs a{
    text-decoration:none;
    padding:8px 14px;
    border-radius:999px;
    background:#f1f5f9;
    color:#475569;
    font-weight:800;
    font-size:.85rem;
    transition:.2s ease;
}

.queue-filter-tabs a:hover{
    background:#dbeafe;
    color:#1E66F5;
}

.queue-filter-tabs a.active{
    background:#1E66F5;
    color:#fff;
}

.queue-results{
    display:grid;
    gap:24px;
}

.queue-alert-card{
    border:1px solid #e2e8f0;
    border-radius:24px;
    padding:24px;
    background:#f8fbff;
}

.queue-alert-header h3{
    margin:0 0 8px;
    color:#0f172a;
}

.queue-alert-header p{
    margin:0;
    color:#64748b;
}

.queue-alert-meta{
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-top:18px;
    margin-bottom:24px;
}

.queue-alert-meta span{
    background:#fff;
    border:1px solid #dbeafe;
    color:#1e3a8a;
    padding:8px 14px;
    border-radius:999px;
    font-size:.85rem;
    font-weight:700;
}

.queue-job-list{
    display:grid;
    gap:16px;
}

.queue-job-item{
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:20px;
    padding:18px;
}

.queue-job-top{
    display:flex;
    justify-content:space-between;
    align-items:flex-start;
    gap:15px;
    margin-bottom:12px;
}

.queue-job-top h4{
    margin:0;
    color:#0f172a;
    font-size:1.05rem;
}

.queue-status-badge{
    padding:7px 12px;
    border-radius:999px;
    font-size:.78rem;
    font-weight:800;
}

.queue-status-pending{
    background:#fef3c7;
    color:#92400e;
}

.queue-status-sent{
    background:#dcfce7;
    color:#166534;
}

.queue-status-failed{
    background:#fee2e2;
    color:#991b1b;
}

.queue-job-meta,
.queue-job-bottom{
    display:flex;
    flex-wrap:wrap;
    gap:8px;
    color:#64748b;
    font-size:.92rem;
}

.queue-job-bottom{
    margin-top:12px;
}

.empty-state{
    padding:24px;
    border-radius:20px;
    background:#f8fafc;
    text-align:center;
    color:#64748b;
}

@media(max-width:768px){

    .admin-card{
        padding:20px;
        border-radius:22px;
    }

    .queue-alert-card{
        padding:18px;
    }

    .queue-job-top{
        flex-direction:column;
    }

    .admin-card-header{
        flex-direction:column;
        align-items:flex-start;
    }

    .admin-hub-header h1{
        font-size:1.8rem;
    }
}
</style>

<main class="admin-page">
    <div class="container">
        <div class="admin-hub-page">

    <div class="admin-hub-header">

        <span class="admin-hub-kicker">
            Queue Monitor
        </span>

        <h1>
            Job Alert Queue
        </h1>

        <p>
            Monitor queued job alerts and recent matches
            before email delivery.
        </p>

    </div>

    <div class="admin-stats-grid">

    <div class="admin-stat-card">
        <span>Total Queue</span>
        <strong><?= number_format($totalQueued) ?></strong>
        <small>All queued alert jobs</small>
    </div>

    <div class="admin-stat-card">
        <span>Pending</span>
        <strong><?= number_format($pendingQueued) ?></strong>
        <small>Waiting for delivery</small>
    </div>

    <div class="admin-stat-card">
        <span>Sent Today</span>
        <strong><?= number_format($sentToday) ?></strong>
        <small>Email deliveries completed</small>
    </div>

    <div class="admin-stat-card">
        <span>Failed</span>
        <strong><?= number_format($failedQueued) ?></strong>
        <small>Delivery failures</small>
    </div>

    <div class="admin-stat-card">
        <span>Total Alerts</span>
        <strong><?= number_format($totalAlerts) ?></strong>
        <small>User-created alerts</small>
    </div>

</div>

    <div class="admin-card">

        <div class="admin-card-header">

            <h2>
                Alert Queue Results
            </h2>

            <span>
                <?= count($results) ?> total alerts
            </span>

            <div class="queue-filter-tabs">

                <a href="?status=all"
                class="<?= $statusFilter === 'all' ? 'active' : '' ?>">
                    All
                </a>

                <a href="?status=pending"
                class="<?= $statusFilter === 'pending' ? 'active' : '' ?>">
                    Pending
                </a>

                <a href="?status=sent"
                class="<?= $statusFilter === 'sent' ? 'active' : '' ?>">
                    Sent
                </a>

                <a href="?status=failed"
                class="<?= $statusFilter === 'failed' ? 'active' : '' ?>">
                    Failed
                </a>

            </div>

        </div>

        <?php if (empty($results)): ?>

            <div class="empty-state">

                <p>
                    No alert queues found yet.
                </p>

            </div>

        <?php else: ?>

            <div class="queue-results">

                <?php foreach ($results as $result): ?>

                    <?php
                    $alert = $result['alert'];
                    $matches = $result['matches'];
                    ?>

                    <div class="queue-alert-card">

                        <div class="queue-alert-header">

                            <div>

                                <h3>
                                    <?= htmlspecialchars(
                                        $alert['full_name']
                                    ) ?>
                                </h3>

                                <p>
                                    <?= htmlspecialchars(
                                        $alert['email']
                                    ) ?>
                                    •
                                    <?= htmlspecialchars(
                                        $alert['user_country']
                                    ) ?>
                                </p>

                            </div>

                        </div>

                        <div class="queue-alert-meta">

                            <span>
                                Keyword:
                                <?= htmlspecialchars(
                                    $alert['keyword'] ?: 'Any'
                                ) ?>
                            </span>

                            <span>
                                Alert Country:
                                <?= htmlspecialchars(
                                    $alert['country'] ?: 'Global'
                                ) ?>
                            </span>

                            <span>
                                Matching:
                                <?= htmlspecialchars(
                                    implode(
                                        ', ',
                                        $result['matching_countries']
                                    )
                                ) ?>
                            </span>

                            <span>
                                Category:
                                <?= htmlspecialchars(
                                    $alert['category'] ?: 'Any'
                                ) ?>
                            </span>

                            <span>
                                Frequency:
                                <?= htmlspecialchars(
                                    ucfirst(
                                        $alert['frequency'] ?? 'daily'
                                    )
                                ) ?>
                            </span>

                        </div>

                        <?php if (empty($matches)): ?>

                            <div class="empty-state">

                                <p>
                                    No queued jobs for this alert yet.
                                </p>

                            </div>

                        <?php else: ?>

                            <div class="queue-job-list">

                                <?php foreach ($matches as $job): ?>

                                    <div class="queue-job-item">

                                        <div class="queue-job-top">

                                            <h4>
                                                <?= htmlspecialchars(
                                                    $job['title']
                                                ) ?>
                                            </h4>

                                            <span class="queue-status-badge queue-status-<?= htmlspecialchars(strtolower($job['queue_status'])) ?>">
                                                <?= htmlspecialchars(
                                                    ucfirst(
                                                        $job['queue_status']
                                                    )
                                                ) ?>
                                            </span>

                                        </div>

                                        <div class="queue-job-meta">

                                            <span>
                                                <?= htmlspecialchars(
                                                    $job['company']
                                                ) ?>
                                            </span>

                                            <span>
                                                •
                                            </span>

                                            <span>
                                                <?= htmlspecialchars(
                                                    ($job['country'] ?? 'Global')
                                                    ?: 'Global'
                                                ) ?>
                                            </span>

                                            <span>
                                                •
                                            </span>

                                            <span>
                                                <?= htmlspecialchars(
                                                    $job['category']
                                                    ?: 'General'
                                                ) ?>
                                            </span>

                                            <span>
                                                •
                                            </span>

                                            <span>
                                                Source:
                                                <?= htmlspecialchars(
                                                    previewJobSource($job)
                                                ) ?>
                                            </span>

                                        </div>

                                        <div class="queue-job-bottom">

                                            <span>
                                                Queue ID:
                                                #<?= (int)$job['queue_id'] ?>
                                            </span>

                                            <span>
                                                Queued:
                                                <?= htmlspecialchars(
                                                    $job['queued_at']
                                                ) ?>
                                            </span>

                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>