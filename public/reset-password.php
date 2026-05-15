<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

if (isLoggedIn()) {
    redirect('dashboard.php');
}

$pdo = getJobulanceDB();

$error = '';
$notice = '';

$email = strtolower(trim($_GET['email'] ?? $_POST['email'] ?? ''));
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');

$validReset = false;
$user = null;

if ($email !== '' && $token !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $tokenHash = hash('sha256', $token);

    $stmt = $pdo->prepare("
        SELECT id, full_name, email, password_reset_token, password_reset_expires_at
        FROM users
        WHERE email = ?
        LIMIT 1
    ");
    $stmt->execute([$email]);

    $user = $stmt->fetch();

    if ($user) {
        $storedToken = (string)($user['password_reset_token'] ?? '');
        $expiresAt = $user['password_reset_expires_at'] ?? null;

        if (
            $storedToken !== '' &&
            hash_equals($storedToken, $tokenHash) &&
            $expiresAt &&
            strtotime($expiresAt) >= time()
        ) {
            $validReset = true;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!$validReset || !$user) {
        $error = 'Invalid or expired password reset link.';
    } elseif ($password === '' || $confirmPassword === '') {
        $error = 'Please enter and confirm your new password.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $update = $pdo->prepare("
            UPDATE users
            SET password = ?,
                password_reset_token = NULL,
                password_reset_expires_at = NULL
            WHERE id = ?
            LIMIT 1
        ");
        $update->execute([$passwordHash, (int)$user['id']]);

        redirect('login.php?reset=success');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reset Password - Jobulance</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>

<div class="auth-page">
    <div class="auth-card">

        <div class="auth-logo">JOBULANCE</div>

        <h1>Reset password</h1>

        <?php if ($validReset): ?>
            <p class="auth-subtitle">
                Enter a new password for your Jobulance account.
            </p>
        <?php else: ?>
            <p class="auth-subtitle">
                This password reset link is invalid or has expired.
            </p>
        <?php endif; ?>

        <?php if ($notice): ?>
            <div class="alert success"><?= safe($notice) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <?php if ($validReset): ?>
            <form method="post" autocomplete="off">

                <input type="hidden" name="email" value="<?= safe($email) ?>">
                <input type="hidden" name="token" value="<?= safe($token) ?>">

                <div class="form-group">
                    <div class="form-group">
                        <label>New password</label>

                        <div class="password-field">
                            <input
                                class="form-control"
                                type="password"
                                name="password"
                                id="password"
                                required
                                minlength="8"
                                autocomplete="new-password"
                            >

                            <button
                                type="button"
                                class="password-toggle"
                                data-target="password"
                                aria-label="Show password"
                            >
                                Show
                            </button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Confirm new password</label>

                        <div class="password-field">
                            <input
                                class="form-control"
                                type="password"
                                name="confirm_password"
                                id="confirm_password"
                                required
                                minlength="8"
                                autocomplete="new-password"
                            >

                            <button
                                type="button"
                                class="password-toggle"
                                data-target="confirm_password"
                                aria-label="Show password"
                            >
                                Show
                            </button>
                        </div>
                    </div>

                <button class="auth-btn" type="submit">
                    Update Password
                </button>
            </form>
        <?php else: ?>
            <div class="auth-link">
                <a href="forgot-password.php">Request a new reset link</a>
            </div>
        <?php endif; ?>

        <div class="auth-link">
            <a href="login.php">Back to login</a>
        </div>

    </div>
</div>

<script>
document.querySelectorAll('.password-toggle').forEach(function (button) {
    button.addEventListener('click', function () {
        const targetId = button.getAttribute('data-target');
        const input = document.getElementById(targetId);

        if (!input) {
            return;
        }

        const isHidden = input.type === 'password';

        input.type = isHidden ? 'text' : 'password';
        button.textContent = isHidden ? 'Hide' : 'Show';
        button.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
    });
});
</script>

</body>
</html>