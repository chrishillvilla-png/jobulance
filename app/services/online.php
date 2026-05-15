<?php

if (!defined('APP_SECURE')) {
    exit('Direct access denied.');
}

function trackOnlineUser(): void
{
    try {
        $pdo = getJobulanceDB();

        $sessionId = session_id();
        $userId = $_SESSION['user_id'] ?? null;
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;

        if ($sessionId === '') {
            return;
        }

        $stmt = $pdo->prepare("
            SELECT id 
            FROM online_users 
            WHERE session_id = ? 
            LIMIT 1
        ");
        $stmt->execute([$sessionId]);

        $existing = $stmt->fetch();

        if ($existing) {
            $update = $pdo->prepare("
                UPDATE online_users
                SET user_id = ?, last_activity = NOW(), ip_address = ?
                WHERE session_id = ?
            ");

            $update->execute([
                $userId ? (int)$userId : null,
                $ipAddress,
                $sessionId
            ]);
        } else {
            $insert = $pdo->prepare("
                INSERT INTO online_users
                (user_id, session_id, last_activity, ip_address)
                VALUES (?, ?, NOW(), ?)
            ");

            $insert->execute([
                $userId ? (int)$userId : null,
                $sessionId,
                $ipAddress
            ]);
        }
    } catch (Throwable $e) {
        error_log('Track online user error: ' . $e->getMessage());
    }
}

function getRealOnlineUsersCount(): int
{
    try {
        $pdo = getJobulanceDB();

        $cleanup = $pdo->prepare("
            DELETE FROM online_users
            WHERE last_activity < DATE_SUB(NOW(), INTERVAL 10 MINUTE)
        ");
        $cleanup->execute();

        $stmt = $pdo->query("
            SELECT COUNT(*)
            FROM online_users
            WHERE last_activity >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
        ");

        return (int)$stmt->fetchColumn();

    } catch (Throwable $e) {
        error_log('Get real online users error: ' . $e->getMessage());
        return 0;
    }
}

function getOnlineBoostStage(): string
{
    /*
    |--------------------------------------------------------------------------
    | Future Growth Control
    |--------------------------------------------------------------------------
    | Keep this as early_stage now.
    |
    | Later, when Jobulance gets real traffic, change this to:
    | growth_stage  = smaller boost
    | mature_stage  = real users only
    |--------------------------------------------------------------------------
    */

    if (defined('ONLINE_USERS_BOOST_STAGE')) {
        return ONLINE_USERS_BOOST_STAGE;
    }

    return 'early_stage';
}

function getTimeBasedOnlineRange(): array
{
    /*
    |--------------------------------------------------------------------------
    | Nigeria/Lagos Time Peak Logic
    |--------------------------------------------------------------------------
    | Off-peak: lower numbers
    | Normal: medium numbers
    | Peak: stronger numbers
    |--------------------------------------------------------------------------
    */

    $hour = (int)date('G');
    $dayOfWeek = (int)date('N'); // 1 Monday, 7 Sunday

    $isWeekend = $dayOfWeek >= 6;

    $isMorningPeak = ($hour >= 7 && $hour <= 10);
    $isLunchPeak = ($hour >= 12 && $hour <= 14);
    $isEveningPeak = ($hour >= 18 && $hour <= 23);

    $isLateNight = ($hour >= 0 && $hour <= 5);

    if ($isEveningPeak) {
        return $isWeekend ? [330, 412] : [320, 405];
    }

    if ($isMorningPeak || $isLunchPeak) {
        return $isWeekend ? [260, 360] : [245, 345];
    }

    if ($isLateNight) {
        return [180, 238];
    }

    return $isWeekend ? [240, 330] : [225, 318];
}

function getBoostedOnlineUsersCount(): int
{
    $realCount = getRealOnlineUsersCount();
    $stage = getOnlineBoostStage();

    /*
    |--------------------------------------------------------------------------
    | Mature stage: real audience only
    |--------------------------------------------------------------------------
    */
    if ($stage === 'mature_stage') {
        return max(0, $realCount);
    }

    /*
    |--------------------------------------------------------------------------
    | Growth stage: reduced boost
    |--------------------------------------------------------------------------
    */
    if ($stage === 'growth_stage') {
        [$min, $max] = getTimeBasedOnlineRange();

        $min = max(40, (int)round($min * 0.35));
        $max = max($min + 20, (int)round($max * 0.45));
        $publicMax = 220;
    } else {
        /*
        |--------------------------------------------------------------------------
        | Early stage: current preferred display range
        |--------------------------------------------------------------------------
        */
        [$min, $max] = getTimeBasedOnlineRange();
        $publicMax = 412;
    }

    /*
    |--------------------------------------------------------------------------
    | Smooth 5-minute block movement
    |--------------------------------------------------------------------------
    | Prevents the number from jumping wildly on every refresh.
    |--------------------------------------------------------------------------
    */
    $block = (int)floor(time() / 300);
    $dailySeed = (int)date('Ymd');

    mt_srand($dailySeed + $block);

    $base = mt_rand($min, $max);
    $softMovement = mt_rand(-8, 10);

    mt_srand();

    $displayCount = $base + $softMovement + $realCount;

    /*
    |--------------------------------------------------------------------------
    | Safety Caps
    |--------------------------------------------------------------------------
    | Early-stage number should never exceed 412.
    |--------------------------------------------------------------------------
    */
    $displayCount = max($min, $displayCount);
    $displayCount = min($publicMax, $displayCount);

    return (int)$displayCount;
}