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
$email = strtolower(trim($_POST['email'] ?? ''));

function createPasswordResetToken(PDO $pdo, int $userId): string
{
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    $stmt = $pdo->prepare("
        UPDATE users
        SET password_reset_token = ?,
            password_reset_expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR)
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$tokenHash, $userId]);

    return $token;
}

function sendPasswordResetEmail(array $user, string $token): bool
{
    $email = strtolower(trim((string)($user['email'] ?? '')));
    $name = trim((string)($user['full_name'] ?? 'Jobulance user'));

    if ($email === '') {
        return false;
    }

    $resetUrl = appUrl('reset-password.php?email=' . urlencode($email) . '&token=' . urlencode($token));

    $subject = 'Reset your Jobulance password';

    $html = '
        <div style="font-family:Arial,sans-serif;max-width:620px;margin:0 auto;padding:24px;background:#f8fafc;color:#0f172a;">
            <div style="background:#ffffff;border-radius:18px;padding:26px;border:1px solid #e2e8f0;">
                <h2 style="margin-top:0;color:#1E66F5;">Reset your Jobulance password</h2>
                <p>Hello ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p>
                <p>We received a request to reset your Jobulance password.</p>

                <p style="margin:28px 0;">
                    <a href="' . htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') . '" style="background:#1E66F5;color:#ffffff;text-decoration:none;padding:13px 20px;border-radius:999px;font-weight:bold;display:inline-block;">
                        Reset Password
                    </a>
                </p>

                <p>If the button does not work, copy and paste this link into your browser:</p>
                <p style="word-break:break-all;color:#475569;">' . htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') . '</p>

                <p style="color:#64748b;font-size:13px;">
                    This link expires in 1 hour. If you did not request this, you can ignore this email.
                </p>
            </div>
        </div>
    ';

    $plain = "Hello {$name},\n\n";
    $plain .= "We received a request to reset your Jobulance password.\n\n";
    $plain .= "Reset your password using this link:\n";
    $plain .= "{$resetUrl}\n\n";
    $plain .= "This link expires in 1 hour. If you did not request this, you can ignore this email.";

    return sendJobulanceMail($email, $name, $subject, $html, $plain);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($email === '') {
        $error = 'Please enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = $pdo->prepare("
            SELECT id, full_name, email
            FROM users
            WHERE email = ?
            LIMIT 1
        ");
        $stmt->execute([$email]);

        $user = $stmt->fetch();

        /*
        |--------------------------------------------------------------------------
        | Privacy-Safe Message
        |--------------------------------------------------------------------------
        | Show the same message whether the email exists or not.
        | This prevents people from checking registered Jobulance emails.
        |--------------------------------------------------------------------------
        */
        $notice = 'If that email exists on Jobulance, a password reset link has been sent.';

        if ($user) {
            $token = createPasswordResetToken($pdo, (int)$user['id']);
            $sent = sendPasswordResetEmail($user, $token);

            if (!$sent) {
                error_log('Jobulance password reset email failed for user ID: ' . (int)$user['id']);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Forgot Password - Jobulance</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>

<div class="auth-page">
    <div class="auth-card">

        <div class="auth-logo">JOBULANCE</div>

        <h1>Forgot password?</h1>
        <p class="auth-subtitle">
            Enter your email address and we’ll send you a secure password reset link.
        </p>

        <?php if ($notice): ?>
            <div class="alert success"><?= safe($notice) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">

            <div class="form-group">
                <label>Email address</label>
                <input
                    class="form-control"
                    type="email"
                    name="email"
                    value="<?= safe($email) ?>"
                    required
                    autocomplete="email"
                >
            </div>

            <button class="auth-btn" type="submit">
                Send Reset Link
            </button>
        </form>

        <div class="auth-link">
            Remember your password? <a href="login.php">Back to login</a>
        </div>

    </div>
</div>

</body>
</html>