<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pdo = getJobulanceDB();

$email = strtolower(trim((string)($_GET['email'] ?? '')));
$token = trim((string)($_GET['token'] ?? ''));

if ($email === '' || $token === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    redirect('login.php?verified=invalid');
}

$tokenHash = hash('sha256', $token);

$stmt = $pdo->prepare("
    SELECT
        id,
        full_name,
        email,
        country,
        email_verified,
        email_verification_token,
        email_verification_expires_at
    FROM users
    WHERE email = ?
    LIMIT 1
");

$stmt->execute([$email]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    redirect('login.php?verified=invalid');
}

if ((int)($user['email_verified'] ?? 0) === 1) {
    redirect('login.php?verified=already&email=' . urlencode($email));
}

$storedToken = (string)($user['email_verification_token'] ?? '');
$expiresAt = $user['email_verification_expires_at'] ?? null;

if (
    $storedToken === '' ||
    !hash_equals($storedToken, $tokenHash) ||
    !$expiresAt ||
    strtotime((string)$expiresAt) < time()
) {
    redirect('login.php?verified=invalid&email=' . urlencode($email));
}

try {
    $pdo->beginTransaction();

    $update = $pdo->prepare("
        UPDATE users
        SET
            email_verified = 1,
            email_verified_at = NOW(),
            email_verification_token = NULL,
            email_verification_expires_at = NULL
        WHERE id = ?
        AND email_verified = 0
        LIMIT 1
    ");

    $update->execute([(int)$user['id']]);

    if ($update->rowCount() < 1) {
        $pdo->commit();
        redirect('login.php?verified=already&email=' . urlencode($email));
    }

    $displayName = activityDisplayName($user['full_name'] ?? '');
    $country = trim((string)($user['country'] ?? ''));
    $countryIcon = activityCountryIcon($country);

    createActivity(
        'email_verified',
        $countryIcon . ' ' . $displayName . ' verified their Jobulance account',
        $country,
        $countryIcon
    );

    $pdo->commit();

    redirect('login.php?verified=success&email=' . urlencode($email));

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Email verification error: ' . $e->getMessage());

    redirect('login.php?verified=invalid&email=' . urlencode($email));
}