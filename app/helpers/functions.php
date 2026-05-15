<?php

if (!defined('APP_SECURE')) {
    exit('Direct access denied.');
}

function safe(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

function generateReferralCode(string $name = ''): string
{
    $base = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($name));
    $base = substr($base ?: 'job', 0, 8);

    return $base . rand(1000, 9999);
}

function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    $pdo = getJobulanceDB();

    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([(int)$_SESSION['user_id']]);

    return $stmt->fetch() ?: null;
}

function appUrl(string $path = ''): string
{
    $base = rtrim(APP_URL, '/');
    $path = ltrim($path, '/');

    return $path === '' ? $base : $base . '/' . $path;
}

function publicUrl(string $path = ''): string
{
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));

    if ($scriptDir === '/' || $scriptDir === '.' || $scriptDir === '\\') {
        $scriptDir = '';
    }

    $base = rtrim($scriptDir, '/');
    $path = ltrim($path, '/');

    return $path === '' ? ($base ?: '/') : $base . '/' . $path;
}

function assetUrl(string $path = ''): string
{
    return publicUrl('assets/' . ltrim($path, '/'));
}

function userInitial(?string $name): string
{
    $name = trim((string)$name);

    if ($name === '') {
        return 'J';
    }

    return strtoupper(substr($name, 0, 1));
}

function activityCountryIcon(?string $country): string
{
    $country = strtolower(trim((string)$country));

    $flags = [
        'nigeria' => '🇳🇬',
        'united states' => '🇺🇸',
        'usa' => '🇺🇸',
        'united kingdom' => '🇬🇧',
        'uk' => '🇬🇧',
        'canada' => '🇨🇦',
        'ghana' => '🇬🇭',
        'kenya' => '🇰🇪',
        'south africa' => '🇿🇦',
        'india' => '🇮🇳',
        'philippines' => '🇵🇭',
        'pakistan' => '🇵🇰',
        'germany' => '🇩🇪',
        'france' => '🇫🇷',
        'brazil' => '🇧🇷',
        'mexico' => '🇲🇽',
        'indonesia' => '🇮🇩',
        'malaysia' => '🇲🇾',
        'egypt' => '🇪🇬',
        'uae' => '🇦🇪',
        'united arab emirates' => '🇦🇪',
        'global' => '🌍',
    ];

    return $flags[$country] ?? '🌍';
}

function activityDisplayName(?string $name): string
{
    $name = trim((string)$name);

    if ($name === '') {
        return 'Jobulance user';
    }

    $parts = preg_split('/\s+/', $name);

    if (!$parts || count($parts) === 0) {
        return 'Jobulance user';
    }

    if (count($parts) >= 2) {
        return ucfirst(strtolower($parts[0])) . ' ' . strtoupper(substr($parts[1], 0, 1)) . '.';
    }

    return ucfirst(strtolower($parts[0]));
}

function createActivity(
    string $activityType,
    string $message,
    ?string $country = null,
    ?string $icon = null
): void {
    try {
        $pdo = getJobulanceDB();

        $message = trim($message);

        if ($message === '') {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Duplicate Protection
        |--------------------------------------------------------------------------
        | Prevent the exact same activity from being inserted repeatedly within
        | 10 minutes. This protects against double form submissions, redirects,
        | repeated includes, or activity code firing twice.
        |--------------------------------------------------------------------------
        */
        $checkStmt = $pdo->prepare("
            SELECT id
            FROM live_activities
            WHERE activity_type = ?
            AND message = ?
            AND created_at >= (NOW() - INTERVAL 10 MINUTE)
            LIMIT 1
        ");
        $checkStmt->execute([$activityType, $message]);

        if ($checkStmt->fetch()) {
            return;
        }

        $stmt = $pdo->prepare("
            INSERT INTO live_activities
            (activity_type, message, country, icon)
            VALUES (?, ?, ?, ?)
        ");

        $stmt->execute([
            $activityType,
            $message,
            $country,
            $icon ?: activityCountryIcon($country)
        ]);

    } catch (Throwable $e) {
        error_log('Create activity error: ' . $e->getMessage());
    }
}

function timeAgo(?string $datetime): string
{
    if (!$datetime) {
        return 'Recently';
    }

    $timestamp = strtotime($datetime);

    if (!$timestamp) {
        return 'Recently';
    }

    $diff = time() - $timestamp;

    if ($diff <= 5) {
        return 'Just now';
    }

    if ($diff < 60) {
        return $diff . ' sec' . ($diff > 1 ? 's' : '') . ' ago';
    }

    if ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' min' . ($mins > 1 ? 's' : '') . ' ago';
    }

    if ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    }

    $days = floor($diff / 86400);
    return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
}

function shortActivityTime(int $secondsAgo): string
{
    if ($secondsAgo <= 5) {
        return 'Just now';
    }

    if ($secondsAgo > 45) {
        $secondsAgo = 45;
    }

    return $secondsAgo . ' secs ago';
}

function compactActivityMessage(?string $message, int $maxLength = 44): string
{
    $message = trim((string)$message);

    if ($message === '') {
        return 'explored opportunities';
    }

    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($message) <= $maxLength) {
            return $message;
        }

        return rtrim(mb_substr($message, 0, $maxLength - 3)) . '...';
    }

    if (strlen($message) <= $maxLength) {
        return $message;
    }

    return rtrim(substr($message, 0, $maxLength - 3)) . '...';
}

function getFallbackActivityTemplatesFromDB(int $limit = 8): array
{
    try {
        $pdo = getJobulanceDB();

        $stmt = $pdo->prepare("
            SELECT 
                name,
                country,
                icon,
                activity_text
            FROM fallback_activity_templates
            WHERE is_active = 1
            ORDER BY RAND()
            LIMIT ?
        ");

        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll() ?: [];

    } catch (Throwable $e) {
        error_log('Fallback activity template error: ' . $e->getMessage());
        return [];
    }
}

function getEmergencyFallbackActivityTemplates(): array
{
    return [
        [
            'name' => 'Samuel Johnson',
            'country' => 'Nigeria',
            'icon' => '🇳🇬',
            'activity_text' => 'just became Pro',
        ],
        [
            'name' => 'Aisha Bello',
            'country' => 'Nigeria',
            'icon' => '🇳🇬',
            'activity_text' => 'completed the 2nd survey today',
        ],
        [
            'name' => 'Audu Musa',
            'country' => 'Nigeria',
            'icon' => '🇳🇬',
            'activity_text' => 'started a CPA offer',
        ],
        [
            'name' => 'Grace Mensah',
            'country' => 'Ghana',
            'icon' => '🇬🇭',
            'activity_text' => 'claimed a survey reward',
        ],
        [
            'name' => 'Daniel Smith',
            'country' => 'United States',
            'icon' => '🇺🇸',
            'activity_text' => 'saved a remote job',
        ],
        [
            'name' => 'Priya Sharma',
            'country' => 'India',
            'icon' => '🇮🇳',
            'activity_text' => 'started a new online task',
        ],
        [
            'name' => 'Emily Carter',
            'country' => 'United Kingdom',
            'icon' => '🇬🇧',
            'activity_text' => 'viewed premium remote jobs',
        ],
        [
            'name' => 'Thabo Mokoena',
            'country' => 'South Africa',
            'icon' => '🇿🇦',
            'activity_text' => 'checked CPA instructions',
        ],
    ];
}

function buildFallbackActivities(int $limit = 8): array
{
    $templates = getFallbackActivityTemplatesFromDB($limit);

    if (empty($templates)) {
        $templates = getEmergencyFallbackActivityTemplates();
        shuffle($templates);
    }

    $fallback = [];

    /*
    |--------------------------------------------------------------------------
    | Stable Fresh-Looking Rotation
    |--------------------------------------------------------------------------
    | Uses short seconds only: Just now to 45 secs ago.
    |--------------------------------------------------------------------------
    */
    $block = (int)floor(time() / 20);
    $seed = (int)date('Ymd') + $block;

    mt_srand($seed);

    for ($i = 0; $i < $limit; $i++) {
        $template = $templates[$i % count($templates)];

        $name = activityDisplayName($template['name'] ?? '');
        $country = trim((string)($template['country'] ?? 'Global'));
        $icon = trim((string)($template['icon'] ?? ''));

        if ($icon === '') {
            $icon = activityCountryIcon($country);
        }

        $action = compactActivityMessage($template['activity_text'] ?? 'explored opportunities', 34);
        $secondsAgo = mt_rand(0, 45);

        $fallback[] = [
            'activity_type' => 'platform_highlight',
            'message' => compactActivityMessage($name . ' ' . $action, 52),
            'country' => $country,
            'icon' => $icon,
            'created_at' => null,
            'time_label' => shortActivityTime($secondsAgo),
            'is_fallback' => true,
        ];
    }

    mt_srand();

    return $fallback;
}

function getLatestActivities(int $limit = 8): array
{
    try {
        $pdo = getJobulanceDB();

        /*
        |--------------------------------------------------------------------------
        | Real Activities First
        |--------------------------------------------------------------------------
        | Fetch more than needed so duplicate-looking rows can be skipped.
        | If real activities exist, show only real activities.
        | Fallback activities are used only when no real activities exist.
        |--------------------------------------------------------------------------
        */
        $stmt = $pdo->prepare("
            SELECT 
                activity_type,
                message,
                country,
                icon,
                created_at
            FROM live_activities
            ORDER BY created_at DESC
            LIMIT ?
        ");

        $stmt->bindValue(1, max($limit * 4, 20), PDO::PARAM_INT);
        $stmt->execute();

        $realActivities = $stmt->fetchAll() ?: [];

        if (!empty($realActivities)) {
            $activities = [];
            $seenMessages = [];

            foreach ($realActivities as $activity) {
                $message = compactActivityMessage($activity['message'] ?? 'New activity on Jobulance', 52);

                $messageKey = strtolower(trim(preg_replace('/\s+/', ' ', $message)));

                if ($messageKey === '' || isset($seenMessages[$messageKey])) {
                    continue;
                }

                $seenMessages[$messageKey] = true;

                $country = trim((string)($activity['country'] ?? 'Global'));
                $icon = trim((string)($activity['icon'] ?? ''));

                if ($icon === '') {
                    $icon = activityCountryIcon($country);
                }

                $activities[] = [
                    'activity_type' => $activity['activity_type'] ?? 'activity',
                    'message' => $message,
                    'country' => $country,
                    'icon' => $icon,
                    'created_at' => $activity['created_at'] ?? null,
                    'time_label' => timeAgo($activity['created_at'] ?? null),
                    'is_fallback' => false,
                ];

                if (count($activities) >= $limit) {
                    break;
                }
            }

            if (!empty($activities)) {
                return $activities;
            }
        }

        return buildFallbackActivities($limit);

    } catch (Throwable $e) {
        error_log('Get activities error: ' . $e->getMessage());

        return buildFallbackActivities($limit);
    }
}