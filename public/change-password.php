<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

requireLogin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

$pdo = getJobulanceDB();

$userId = (int)$user['id'];

$stmt = $pdo->prepare("
    SELECT id, full_name, email, password
    FROM users
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$freshUser = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$freshUser) {
    logoutUser();
    redirect('login.php');
}

$pageTitle = 'Change Password';
$extraCss = ['assets/css/auth.css'];

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPassword = (string)($_POST['current_password'] ?? '');
    $newPassword = (string)($_POST['new_password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    $storedPassword = (string)($freshUser['password'] ?? '');

    if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
        $error = 'Please fill in all password fields.';
    } elseif ($storedPassword === '') {
        $error = 'Your account does not currently have a password. Please use forgot password to create one.';
    } elseif (!password_verify($currentPassword, $storedPassword)) {
        $error = 'Your current password is incorrect.';
    } elseif (strlen($newPassword) < 8) {
        $error = 'New password must be at least 8 characters.';
    } elseif ($newPassword !== $confirmPassword) {
        $error = 'New passwords do not match.';
    } elseif (password_verify($newPassword, $storedPassword)) {
        $error = 'New password cannot be the same as your current password.';
    } else {
        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

        $update = $pdo->prepare("
            UPDATE users
            SET password = ?,
                password_reset_token = NULL,
                password_reset_expires_at = NULL
            WHERE id = ?
            LIMIT 1
        ");
        $update->execute([$passwordHash, $userId]);

        $success = 'Password changed successfully.';
    }
}
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="auth-page">
    <div class="auth-card">

        <div class="auth-logo-img">
            <img src="/assets/images/logo-full.png" alt="Jobulance">
        </div>

        <h1>Change password</h1>

        <p class="auth-subtitle">
            Update your account password. Use a strong password you can remember.
        </p>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">

            <div class="form-group">
                <label>Current password</label>

                <div class="password-field">
                    <input
                        class="form-control"
                        type="password"
                        name="current_password"
                        id="current_password"
                        required
                        autocomplete="current-password"
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        data-target="current_password"
                        aria-label="Show password"
                    >
                        Show
                    </button>
                </div>
            </div>

            <div class="form-group">
                <label>New password</label>

                <div class="password-field">
                    <input
                        class="form-control"
                        type="password"
                        name="new_password"
                        id="new_password"
                        minlength="8"
                        required
                        autocomplete="new-password"
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        data-target="new_password"
                        aria-label="Show password"
                    >
                        Show
                    </button>
                </div>

                <small class="form-help">
                    Use at least 8 characters.
                </small>
            </div>

            <div class="form-group">
                <label>Confirm new password</label>

                <div class="password-field">
                    <input
                        class="form-control"
                        type="password"
                        name="confirm_password"
                        id="confirm_password"
                        minlength="8"
                        required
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

        <div class="auth-link">
            <a href="profile.php">Back to profile</a>
        </div>

        <div class="auth-link">
            <a href="dashboard.php">Back to dashboard</a>
        </div>

    </div>
</main>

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

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>