<?php

declare(strict_types=1);

define('APP_SECURE', true);

header('Content-Type: application/json; charset=utf-8');

/*
|--------------------------------------------------------------------------
| PREVENT HTML / WARNINGS BREAKING JSON
|--------------------------------------------------------------------------
*/

ini_set('display_errors', '0');

ob_start();

try {

    require_once __DIR__ . '/../../app/includes/auth.php';

    $pdo = getJobulanceDB();

    if (!$pdo) {
        throw new Exception('Database connection failed.');
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $limit = 8;

    /*
    |--------------------------------------------------------------------------
    | SESSION MEMORY
    |--------------------------------------------------------------------------
    */

    if (!isset($_SESSION['shown_template_ids'])) {
        $_SESSION['shown_template_ids'] = [];
    }

    $shownTemplateIds = array_map(
        'intval',
        $_SESSION['shown_template_ids']
    );

    $activities = [];

    /*
    |--------------------------------------------------------------------------
    | 1. REAL LIVE ACTIVITIES
    |--------------------------------------------------------------------------
    */

    $liveStmt = $pdo->prepare("
        SELECT
            id,
            activity_type,
            message,
            icon,
            created_at
        FROM live_activity_queue
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 45 SECOND)
        ORDER BY created_at DESC
        LIMIT :limit
    ");

    $liveStmt->bindValue(':limit', $limit, PDO::PARAM_INT);

    $liveStmt->execute();

    $liveActivities = $liveStmt->fetchAll(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | DELETE SHOWN LIVE EVENTS
    |--------------------------------------------------------------------------
    */

    if (!empty($liveActivities)) {

        $ids = array_column($liveActivities, 'id');

        $placeholders = implode(
            ',',
            array_fill(0, count($ids), '?')
        );

        $deleteStmt = $pdo->prepare("
            DELETE FROM live_activity_queue
            WHERE id IN ($placeholders)
        ");

        $deleteStmt->execute($ids);

        foreach ($liveActivities as $activity) {

            $activities[] = [

                'type' => $activity['activity_type'] ?? 'activity',

                'message' => $activity['message']
                    ?? 'Someone joined Jobulance',

                'icon' => $activity['icon'] ?? '🔥',

                'time' => 'Just now'
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 2. FALLBACK ACTIVITIES
    |--------------------------------------------------------------------------
    */

    if (count($activities) < $limit) {

        $remaining = $limit - count($activities);

        $excludeSql = '';

        if (!empty($shownTemplateIds)) {

            $excludePlaceholders = implode(
                ',',
                array_fill(0, count($shownTemplateIds), '?')
            );

            $excludeSql = "WHERE id NOT IN ($excludePlaceholders)";
        }

        $query = "
            SELECT
                id,
                first_name,
                last_initial,
                country,
                country_flag,
                activity_type,
                activity_text,
                amount
            FROM activity_templates
            $excludeSql
            ORDER BY RAND()
            LIMIT $remaining
        ";

        $fallbackStmt = $pdo->prepare($query);

        if (!empty($shownTemplateIds)) {

            foreach ($shownTemplateIds as $index => $id) {

                $fallbackStmt->bindValue(
                    $index + 1,
                    $id,
                    PDO::PARAM_INT
                );
            }
        }

        $fallbackStmt->execute();

        $fallbackActivities = $fallbackStmt->fetchAll(PDO::FETCH_ASSOC);

        /*
        |--------------------------------------------------------------------------
        | RESET MEMORY IF ALL ROWS USED
        |--------------------------------------------------------------------------
        */

        if (empty($fallbackActivities)) {

            $_SESSION['shown_template_ids'] = [];

            $fallbackStmt = $pdo->prepare("
                SELECT
                    id,
                    first_name,
                    last_initial,
                    country,
                    country_flag,
                    activity_type,
                    activity_text,
                    amount
                FROM activity_templates
                ORDER BY RAND()
                LIMIT $remaining
            ");

            $fallbackStmt->execute();

            $fallbackActivities = $fallbackStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        /*
        |--------------------------------------------------------------------------
        | BUILD FALLBACK MESSAGES
        |--------------------------------------------------------------------------
        */

        foreach ($fallbackActivities as $activity) {

            $_SESSION['shown_template_ids'][] = (int)$activity['id'];

            $name = trim($activity['first_name']);

            if (!empty($activity['last_initial'])) {
                $name .= ' ' . trim($activity['last_initial']);
            }

            $country = trim($activity['country']);

            $flag = trim($activity['country_flag']);

            $activityText = trim($activity['activity_text']);

            $message = $flag . ' ' . $name .
                ' from ' . $country . ' ' .
                $activityText;

            if (!empty($activity['amount'])) {
                $message .= ' (' . $activity['amount'] . ')';
            }

            $secondsAgo = rand(2, 45);

            $activities[] = [

                'type' => $activity['activity_type'] ?? 'activity',

                'message' => $message,

                'icon' => '🌍',

                'time' => $secondsAgo . ' secs ago'
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | LIMIT SESSION MEMORY
    |--------------------------------------------------------------------------
    */

    $_SESSION['shown_template_ids'] = array_slice(
        array_unique($_SESSION['shown_template_ids']),
        -300
    );

    /*
    |--------------------------------------------------------------------------
    | RETURN CLEAN JSON RESPONSE
    |--------------------------------------------------------------------------
    */

    ob_clean();

    echo json_encode([

        'success' => true,

        'activities' => $activities
    ]);

    exit;

} catch (Throwable $e) {

    error_log(
        'Live activity API error: ' . $e->getMessage()
    );

    http_response_code(500);

    ob_clean();

    echo json_encode([

        'success' => false,

        'activities' => [],

        'error' => 'Unable to load activities'
    ]);

    exit;
}