<?php

define('APP_SECURE', true);

require_once __DIR__ . '/../../app/includes/auth.php';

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

        WHERE q.alert_id = ?

        ORDER BY q.id DESC

        LIMIT 10
    ");

    $queueStmt->execute([
        (int)$alert['id']
    ]);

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

require_once __DIR__ . '/../../app/includes/header.php';
?>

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

    <div class="admin-card">

        <div class="admin-card-header">

            <h2>
                Alert Queue Results
            </h2>

            <span>
                <?= count($results) ?> total alerts
            </span>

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

                                            <span class="queue-status-badge">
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

<?php require_once __DIR__ . '/../../app/includes/footer.php'; ?>