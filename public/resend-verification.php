<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';
require_once __DIR__ . '/../app/helpers/mail.php';

if (isLoggedIn()) {
    redirect('dashboard.php');
}

$pdo = getJobulanceDB();

$error = '';
$notice = '';

$email = strtolower(trim((string)($_GET['email'] ?? $_POST['email'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($email === '') {
        $error = 'Please enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {

        $stmt = $pdo->prepare("
            SELECT
                id,
                full_name,
                email,
                email_verified,
                email_verification_expires_at
            FROM users
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            $error = 'No account found with that email address.';
        } elseif ((int)($user['email_verified'] ?? 0) === 1) {
            redirect('login.php?verified=already&email=' . urlencode($email));
        } else {

            /*
            |--------------------------------------------------------------------------
            | Simple resend cooldown
            |--------------------------------------------------------------------------
            | If the user already has a valid verification link, avoid generating
            | too many emails immediately. This reduces email abuse.
            |--------------------------------------------------------------------------
            */
            $expiresAt = $user['email_verification_expires_at'] ?? null;

            if ($expiresAt && strtotime((string)$expiresAt) > time() + 50 * 60) {
                $notice = 'A verification link was already sent recently. Please check your inbox or spam folder.';
            } else {
                try {
                    $token = createEmailVerificationToken($pdo, (int)$user['id']);
                    $sent = sendVerificationEmail($user, $token);

                    if ($sent) {
                        $notice = 'Verification email sent. Please check your inbox or spam folder.';
                    } else {
                        $error = 'The verification email could not be sent. Please try again later.';
                    }
                } catch (Throwable $e) {
                    error_log('Resend verification error: ' . $e->getMessage());
                    $error = 'The verification email could not be sent. Please try again later.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Resend Verification - Jobulance</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>

<div class="auth-page">
    <div class="auth-card">

        <div class="auth-logo-img">
            <img src="/assets/images/logo-full.png" alt="Jobulance">
        </div>

        <h1>Resend verification</h1>
        <p class="auth-subtitle">
            Enter your email address and we’ll send you a fresh verification link.
        </p>

        <?php if ($notice): ?>
            <div class="alert success"><?= safe($notice) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <form method="post">

            <div class="form-group">
                <label>Email address</label>
                <input
                    class="form-control"
                    type="email"
                    name="email"
                    value="<?= safe($email) ?>"
                    required
                >
            </div>

            <button class="auth-btn" type="submit">
                Resend Verification Link
            </button>
        </form>

        <div class="auth-link">
            Remembered it? <a href="login.php">Back to login</a>
        </div>

    </div>
</div>

</body>
</html>