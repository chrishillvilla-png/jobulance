<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../../app/includes/auth.php';

/*
|--------------------------------------------------------------------------
| Jobulance Alert Queue Cleanup Worker
|--------------------------------------------------------------------------
|
| This worker:
| - Removes old sent queue rows
| - Removes stale failed queue rows
| - Cleans very old alert logs
|
| Local test:
| http://localhost/jobulance/public/workers/cleanup-alert-queue.php?key=local-jobulance-cleanup-key
|
*/

$pdo = getJobulanceDB();

$isCli = (PHP_SAPI === 'cli');

$cronKey = defined('JOB_CLEANUP_SECRET')
    ? JOB_CLEANUP_SECRET
    : 'local-jobulance-cleanup-key';

if (!$isCli) {

    $providedKey = trim((string)($_GET['key'] ?? ''));

    if ($providedKey !== $cronKey) {
        http_response_code(403);
        exit('Access denied.');
    }
}

$summary = [
    'success' => true,
    'queue_sent_deleted' => 0,
    'queue_failed_deleted' => 0,
    'old_logs_deleted' => 0,
    'time' => date('Y-m-d H:i:s')
];

try {

    /*
    |--------------------------------------------------------------------------
    | Delete Old Sent Queue Rows
    |--------------------------------------------------------------------------
    | Keep sent rows only for 14 days.
    */

    $deleteSent = $pdo->prepare("
        DELETE FROM job_alert_queue
        WHERE status = 'sent'
        AND sent_at IS NOT NULL
        AND sent_at < DATE_SUB(NOW(), INTERVAL 14 DAY)
    ");

    $deleteSent->execute();

    $summary['queue_sent_deleted'] = (int)$deleteSent->rowCount();

    /*
    |--------------------------------------------------------------------------
    | Delete Old Failed Queue Rows
    |--------------------------------------------------------------------------
    | Keep failed rows only for 30 days.
    */

    $deleteFailed = $pdo->prepare("
        DELETE FROM job_alert_queue
        WHERE status = 'failed'
        AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");

    $deleteFailed->execute();

    $summary['queue_failed_deleted'] = (int)$deleteFailed->rowCount();

    /*
    |--------------------------------------------------------------------------
    | Cleanup Old Alert Logs
    |--------------------------------------------------------------------------
    | Keep logs for analytics/history.
    */

    $deleteLogs = $pdo->prepare("
        DELETE FROM job_alert_logs
        WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)
    ");

    $deleteLogs->execute();

    $summary['old_logs_deleted'] = (int)$deleteLogs->rowCount();

} catch (Throwable $e) {

    error_log('Cleanup worker error: ' . $e->getMessage());

    $summary['success'] = false;
    $summary['error'] = $e->getMessage();
}

if ($isCli) {

    echo json_encode($summary, JSON_PRETTY_PRINT) . PHP_EOL;

} else {

    header('Content-Type: application/json');
    echo json_encode($summary, JSON_PRETTY_PRINT);
}