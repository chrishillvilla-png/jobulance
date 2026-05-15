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

if ($jobId <= 0) {
    redirect('jobs.php');
}

$pdo = getJobulanceDB();

$checkJob = $pdo->prepare("
    SELECT id
    FROM jobs
    WHERE id = ?
    AND is_active = 1
    AND (expires_at IS NULL OR expires_at > NOW())
    LIMIT 1
");

$checkJob->execute([$jobId]);

if (!$checkJob->fetch()) {
    redirect('jobs.php?error=job_unavailable');
}

$alreadySavedStmt = $pdo->prepare("
    SELECT id
    FROM saved_jobs
    WHERE user_id = ?
    AND job_id = ?
    LIMIT 1
");

$alreadySavedStmt->execute([
    (int)$user['id'],
    $jobId
]);

$alreadySaved = (bool)$alreadySavedStmt->fetch();

if (!$alreadySaved) {
    $stmt = $pdo->prepare("
        INSERT INTO saved_jobs
        (user_id, job_id)
        VALUES (?, ?)
    ");

    $stmt->execute([
        (int)$user['id'],
        $jobId
    ]);

    $displayName = activityDisplayName($user['full_name'] ?? '');
    $country = $user['country'] ?? '';
    $countryIcon = activityCountryIcon($country);

    createActivity(
        'saved_job',
        $countryIcon . ' ' . $displayName . ' saved a remote job',
        $country,
        $countryIcon
    );
}

redirect('job-details.php?id=' . $jobId . '&saved=1');