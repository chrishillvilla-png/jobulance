<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

if (isLoggedIn()) {
    redirect('dashboard.php');
}

$error = '';
$notice = '';

$registeredStatus = $_GET['registered'] ?? '';
$verifiedStatus = $_GET['verified'] ?? '';
$resetStatus = $_GET['reset'] ?? '';
$googleStatus = $_GET['google'] ?? '';
$emailFromQuery = strtolower(trim((string)($_GET['email'] ?? '')));

if ($registeredStatus === 'verify') {
    $notice = 'Account created. Please check your email and click the verification link before logging in.';
} elseif ($registeredStatus === 'verify-mail-failed') {
    $notice = 'Account created, but the verification email could not be sent. Please use the resend verification link below.';
}

if ($verifiedStatus === 'success') {
    $notice = 'Email verified successfully. You can now log in.';
} elseif ($verifiedStatus === 'already') {
    $notice = 'Your email is already verified. You can log in.';
} elseif ($verifiedStatus === 'invalid') {
    $error = 'Invalid or expired verification link. Please request a new verification email.';
}

if ($resetStatus === 'success') {
    $notice = 'Password updated successfully. You can now log in with your new password.';
}

if ($googleStatus === 'cancelled') {
    $notice = 'Google sign-in was cancelled. You can try again or log in with email.';
} elseif ($googleStatus === 'invalid') {
    $error = 'Google sign-in could not be verified. Please try again.';
} elseif ($googleStatus === 'failed') {
    $error = 'Google sign-in failed. Please try again or use email login.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    $emailFromQuery = $email;

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {

        $pdo = getJobulanceDB();

        $stmt = $pdo->prepare("
            SELECT *
            FROM users
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->execute([$email]);
        $loginUser = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$loginUser || !password_verify($password, (string)($loginUser['password'] ?? ''))) {
            $error = 'Invalid email or password.';
        } elseif ((int)($loginUser['email_verified'] ?? 0) !== 1) {
            $error = 'Please verify your email before logging in.';
        } else {

            session_regenerate_id(true);

            $_SESSION['user_id'] = (int)$loginUser['id'];

            $update = $pdo->prepare("
                UPDATE users
                SET last_login_at = NOW()
                WHERE id = ?
                LIMIT 1
            ");

            $update->execute([(int)$loginUser['id']]);

            $country = strtolower(trim((string)($loginUser['country'] ?? '')));

            if ($country === '' || $country === 'other') {
                redirect('complete-profile.php?reason=country_required');
            }

            redirect('dashboard.php');
        }
    }
}

$resendEmail = $emailFromQuery;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - Jobulance</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>

<div class="auth-page">
    <div class="auth-card">

        <div class="auth-logo-img">
            <img src="assets/images/jobulance_name.png" alt="Jobulance">
        </div>

        <h1>Welcome back</h1>
        <p class="auth-subtitle">
            Login to continue exploring remote opportunities.
        </p>

        <?php if ($notice): ?>
            <div class="alert success"><?= safe($notice) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <?php if ($resendEmail !== '' && $error === 'Please verify your email before logging in.'): ?>
            <div class="auth-link" style="margin-bottom: 16px;">
                Didn’t receive the email?
                <a href="resend-verification.php?email=<?= urlencode($resendEmail) ?>">
                    Resend verification link
                </a>
            </div>
        <?php elseif ($registeredStatus === 'verify-mail-failed' && $resendEmail !== ''): ?>
            <div class="auth-link" style="margin-bottom: 16px;">
                Need a new email?
                <a href="resend-verification.php?email=<?= urlencode($resendEmail) ?>">
                    Resend verification link
                </a>
            </div>
        <?php endif; ?>

        <form method="post" autocomplete="off">

            <div class="form-group">
                <label>Email address</label>
                <input
                    class="form-control"
                    type="email"
                    name="email"
                    value="<?= safe($emailFromQuery) ?>"
                    required
                    autocomplete="email"
                >
            </div>

            <div class="form-group">
                <label>Password</label>

                <div class="password-field">
                    <input
                        class="form-control"
                        type="password"
                        name="password"
                        id="password"
                        required
                        autocomplete="current-password"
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

            <button class="auth-btn" type="submit">
                Login
            </button>

            <div class="auth-divider">
                <span>or</span>
            </div>

            <a href="google-login.php" class="google-auth-btn">
                <img src="assets/images/google_logo.png" alt="Google">
                Continue with Google
            </a>
        </form>

        <div class="auth-link">
            <a href="forgot-password.php">Forgot password?</a>
        </div>

        <div class="auth-link">
            New here? <a href="register.php">Create account</a>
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