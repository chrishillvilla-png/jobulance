<?php

if (!defined('APP_SECURE')) {
    exit('Direct access denied.');
}

/*
|--------------------------------------------------------------------------
| Session Start
|--------------------------------------------------------------------------
| Start session only if it has not already started.
| This prevents "session already active" warnings.
*/
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Core Includes
|--------------------------------------------------------------------------
*/
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__) . '/helpers/functions.php';
require_once dirname(__DIR__) . '/services/online.php';
require_once dirname(__DIR__) . '/includes/referral-cookie.php';

/*
|--------------------------------------------------------------------------
| Referral Cookie + Online Tracking
|--------------------------------------------------------------------------
| These are guarded so the app does not crash if a helper file changes later.
*/
if (function_exists('captureReferralCookie')) {
    captureReferralCookie();
}

if (function_exists('trackOnlineUser')) {
    trackOnlineUser();
}

/*
|--------------------------------------------------------------------------
| Login Check
|--------------------------------------------------------------------------
*/
if (!function_exists('isLoggedIn')) {
    function isLoggedIn(): bool
    {
        return isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0;
    }
}

/*
|--------------------------------------------------------------------------
| Require Login
|--------------------------------------------------------------------------
*/
if (!function_exists('requireLogin')) {
    function requireLogin(): void
    {
        if (!isLoggedIn()) {
            header('Location: login.php');
            exit;
        }
    }
}

/*
|--------------------------------------------------------------------------
| Current User
|--------------------------------------------------------------------------
| Returns the currently logged-in user as an array, or null.
*/
if (!function_exists('currentUser')) {
    function currentUser(): ?array
    {
        if (!isLoggedIn()) {
            return null;
        }

        static $cachedUser = null;
        static $cachedUserId = null;

        $sessionUserId = (int)$_SESSION['user_id'];

        if ($cachedUser !== null && $cachedUserId === $sessionUserId) {
            return $cachedUser;
        }

        try {
            $pdo = getJobulanceDB();

            $stmt = $pdo->prepare("
                SELECT *
                FROM users
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([$sessionUserId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                return null;
            }

            $cachedUser = $user;
            $cachedUserId = $sessionUserId;

            return $cachedUser;

        } catch (Throwable $e) {
            error_log('Current User Error: ' . $e->getMessage());
            return null;
        }
    }
}

/*
|--------------------------------------------------------------------------
| Logout User
|--------------------------------------------------------------------------
*/
if (!function_exists('logoutUser')) {
    function logoutUser(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'] ?? '/',
                $params['domain'] ?? '',
                $params['secure'] ?? false,
                $params['httponly'] ?? true
            );
        }

        session_destroy();
    }
}

/*
|--------------------------------------------------------------------------
| Require Admin
|--------------------------------------------------------------------------
*/
if (!function_exists('requireAdmin')) {
    function requireAdmin(): void
    {
        $user = currentUser();

        if (!$user || (int)($user['is_admin'] ?? 0) !== 1) {
            http_response_code(403);
            exit('Access denied. Admin only.');
        }
    }
}

/*
|--------------------------------------------------------------------------
| Active Pro Check
|--------------------------------------------------------------------------
| IMPORTANT:
| Do not rely only on is_pro = 1.
| A user is truly Pro only if:
| - is_pro = 1
| - pro_expires_at exists
| - pro_expires_at is still in the future
*/
if (!function_exists('userHasActivePro')) {
    function userHasActivePro(?array $user): bool
    {
        if (!$user) {
            return false;
        }

        if ((int)($user['is_pro'] ?? 0) !== 1) {
            return false;
        }

        $expiresAt = trim((string)($user['pro_expires_at'] ?? ''));

        if ($expiresAt === '') {
            return false;
        }

        $expiryTime = strtotime($expiresAt);

        if (!$expiryTime) {
            return false;
        }

        return $expiryTime > time();
    }
}

/*
|--------------------------------------------------------------------------
| Pro Expiry Status
|--------------------------------------------------------------------------
| Gives more detailed subscription status for dashboards, banners,
| renewal notices, and expiry warnings.
*/
if (!function_exists('proExpiryStatus')) {
    function proExpiryStatus(?array $user): array
    {
        if (!$user || (int)($user['is_pro'] ?? 0) !== 1) {
            return [
                'is_active' => false,
                'is_expired' => false,
                'days_left' => null,
                'expires_at' => null,
            ];
        }

        $expiresAt = trim((string)($user['pro_expires_at'] ?? ''));

        if ($expiresAt === '') {
            return [
                'is_active' => false,
                'is_expired' => true,
                'days_left' => 0,
                'expires_at' => null,
            ];
        }

        $expiryTime = strtotime($expiresAt);

        if (!$expiryTime) {
            return [
                'is_active' => false,
                'is_expired' => true,
                'days_left' => 0,
                'expires_at' => $expiresAt,
            ];
        }

        $secondsLeft = $expiryTime - time();

        return [
            'is_active' => $secondsLeft > 0,
            'is_expired' => $secondsLeft <= 0,
            'days_left' => $secondsLeft > 0 ? (int)ceil($secondsLeft / 86400) : 0,
            'expires_at' => $expiresAt,
        ];
    }
}

/*
|--------------------------------------------------------------------------
| Require Active Pro
|--------------------------------------------------------------------------
| Use this later on pages/features that must be accessed by active Pro users.
*/
if (!function_exists('requireActivePro')) {
    function requireActivePro(?array $user = null): void
    {
        $user = $user ?: currentUser();

        if (!userHasActivePro($user)) {
            header('Location: pay.php?pro=required');
            exit;
        }
    }
}