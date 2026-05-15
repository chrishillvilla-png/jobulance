<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

requireLogin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

$jobId = (int)($_GET['id'] ?? 0);
$returnTo = trim((string)($_GET['return'] ?? 'details'));

if ($jobId <= 0) {
    redirect('jobs.php');
}

$pdo = getJobulanceDB();

$stmt = $pdo->prepare("
    DELETE FROM saved_jobs
    WHERE user_id = ?
    AND job_id = ?
    LIMIT 1
");

$stmt->execute([
    (int)$user['id'],
    $jobId
]);

if ($returnTo === 'saved') {
    redirect('saved-jobs.php?unsaved=1');
}

redirect('job-details.php?id=' . $jobId . '&unsaved=1');