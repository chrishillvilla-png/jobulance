<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../../app/includes/auth.php';

/*
|--------------------------------------------------------------------------
| Jobulance Remote Job Importer
|--------------------------------------------------------------------------
| Source: Remotive public API
| Endpoint: https://remotive.com/api/remote-jobs
|
| Local test URL:
| http://localhost/jobulance/public/workers/fetch-jobs.php?key=YOUR_CRON_KEY
|
| Live cron path later:
| /usr/local/bin/php /home/YOUR_CPANEL_USER/public_html/workers/fetch-jobs.php
|
| This worker:
| - Fetches remote jobs from Remotive
| - Skips invalid or expired provider jobs when expiry data exists
| - Stores provider expiry date when available
| - Uses 45 days default expiry when provider expiry is missing
| - Avoids duplicate jobs
| - Deactivates expired jobs already in the database
| - Deactivates very old Remotive jobs as fallback cleanup
| - Logs import results into job_import_logs
*/

$pdo = getJobulanceDB();

$cronKey = defined('JOB_FETCH_SECRET') ? JOB_FETCH_SECRET : 'local-jobulance-fetch-key';


$isCli = (PHP_SAPI === 'cli');

if (!$isCli) {
    $providedKey = trim((string)($_GET['key'] ?? ''));

    if ($providedKey !== $cronKey) {
        http_response_code(403);
        exit('Access denied.');
    }
}

$apiUrl = 'https://remotive.com/api/remote-jobs?limit=50';

function fetchJobsJson(string $url): array
{
    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 35,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_USERAGENT => 'Jobulance Job Importer/1.0',
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
        ],
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($response === false || $error !== '') {
        throw new RuntimeException('API cURL error: ' . $error);
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        throw new RuntimeException('API HTTP error: ' . $httpCode . ' Response: ' . $response);
    }

    $data = json_decode($response, true);

    if (!is_array($data)) {
        throw new RuntimeException('API returned invalid JSON.');
    }

    return $data;
}

function cleanJobText($value): string
{
    $value = html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = strip_tags($value);
    $value = preg_replace('/\s+/u', ' ', $value);
    $value = trim($value);

    return $value;
}

function trimToLength(string $value, int $max): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max);
    }

    return substr($value, 0, $max);
}

function mapJobCategory(string $category, string $title = ''): string
{
    $text = strtolower($category . ' ' . $title);

    if (str_contains($text, 'support') || str_contains($text, 'customer')) {
        return 'Customer Support';
    }

    if (str_contains($text, 'virtual assistant') || str_contains($text, 'assistant') || str_contains($text, 'admin')) {
        return 'Virtual Assistant';
    }

    if (str_contains($text, 'writer') || str_contains($text, 'content') || str_contains($text, 'copywriter')) {
        return 'Writing';
    }

    if (str_contains($text, 'social media') || str_contains($text, 'community')) {
        return 'Social Media';
    }

    if (str_contains($text, 'data entry') || str_contains($text, 'data')) {
        return 'Data Entry';
    }

    if (str_contains($text, 'marketing') || str_contains($text, 'seo') || str_contains($text, 'growth')) {
        return 'Marketing';
    }

    if (str_contains($text, 'sales') || str_contains($text, 'account executive')) {
        return 'Sales';
    }

    if (str_contains($text, 'design') || str_contains($text, 'ui') || str_contains($text, 'ux')) {
        return 'Design';
    }

    if (
        str_contains($text, 'developer') ||
        str_contains($text, 'engineer') ||
        str_contains($text, 'software') ||
        str_contains($text, 'programming') ||
        str_contains($text, 'tech')
    ) {
        return 'Tech';
    }

    return 'Remote';
}

function detectEligibleLocations(array $job): array
{
        $location = strtolower(trim(
            implode(' ', [

                (string)($job['candidate_required_location'] ?? ''),

                (string)($job['title'] ?? ''),

                (string)($job['category'] ?? ''),

                strip_tags((string)($job['description'] ?? '')),

                is_array($job['tags'] ?? null)
                    ? implode(' ', $job['tags'])
                    : ''

            ])
        ));

    if ($location === '') {
        return ['Unknown'];
    }

    $matches = [];

    /*
    |--------------------------------------------------------------------------
    | TRUE GLOBAL
    |--------------------------------------------------------------------------
    */

    if (
        str_contains($location, 'worldwide') ||
        str_contains($location, 'anywhere') ||
        str_contains($location, 'global')
    ) {
        $matches[] = 'Global';
    }

    /*
    |--------------------------------------------------------------------------
    | UNITED STATES
    |--------------------------------------------------------------------------
    */

    if (
        str_contains($location, 'united states') ||
        str_contains($location, 'usa') ||
        str_contains($location, 'us only') ||
        str_contains($location, 'u.s.')
    ) {
        $matches[] = 'United States';
    }

    /*
    |--------------------------------------------------------------------------
    | UNITED KINGDOM
    |--------------------------------------------------------------------------
    */

    if (
        str_contains($location, 'united kingdom') ||
        preg_match('/\buk\b/', $location)
    ) {
        $matches[] = 'United Kingdom';
    }

    /*
    |--------------------------------------------------------------------------
    | CANADA
    |--------------------------------------------------------------------------
    */

    if (str_contains($location, 'canada')) {
        $matches[] = 'Canada';
    }

    /*
    |--------------------------------------------------------------------------
    | AFRICA
    |--------------------------------------------------------------------------
    */

    if (
        str_contains($location, 'africa') ||
        str_contains($location, 'nigeria') ||
        str_contains($location, 'ghana') ||
        str_contains($location, 'kenya') ||
        str_contains($location, 'uganda') ||
        str_contains($location, 'tanzania') ||
        str_contains($location, 'rwanda') ||
        str_contains($location, 'south africa')
    ) {
        $matches[] = 'Africa';
    }

    /*
    |--------------------------------------------------------------------------
    | EUROPE
    |--------------------------------------------------------------------------
    */

    if (
        str_contains($location, 'europe') ||
        str_contains($location, 'emea') ||
        str_contains($location, 'eu') ||
        str_contains($location, 'germany') ||
        str_contains($location, 'france') ||
        str_contains($location, 'spain') ||
        str_contains($location, 'italy') ||
        str_contains($location, 'netherlands')
    ) {
        $matches[] = 'Europe';
    }

    /*
    |--------------------------------------------------------------------------
    | ASIA
    |--------------------------------------------------------------------------
    */

    if (
        str_contains($location, 'asia') ||
        str_contains($location, 'india') ||
        str_contains($location, 'philippines') ||
        str_contains($location, 'pakistan') ||
        str_contains($location, 'bangladesh') ||
        str_contains($location, 'indonesia') ||
        str_contains($location, 'malaysia') ||
        str_contains($location, 'singapore')
    ) {
        $matches[] = 'Asia';
    }

    /*
    |--------------------------------------------------------------------------
    | LATAM
    |--------------------------------------------------------------------------
    */

    if (
        str_contains($location, 'latam') ||
        str_contains($location, 'latin america') ||
        str_contains($location, 'south america')
    ) {
        $matches[] = 'LATAM';
    }

    /*
    |--------------------------------------------------------------------------
    | FALLBACK
    |--------------------------------------------------------------------------
    */

    if (!$matches) {
        return ['Unknown'];
    }

    return array_values(array_unique($matches));
}

function detectJobType(array $job): string
{
    $text = strtolower(
        (string)($job['job_type'] ?? '') . ' ' .
        (string)($job['title'] ?? '') . ' ' .
        (string)($job['description'] ?? '')
    );

    if (str_contains($text, 'part-time') || str_contains($text, 'part time')) {
        return 'Part-time';
    }

    if (str_contains($text, 'contract') || str_contains($text, 'freelance')) {
        return 'Contract';
    }

    if (str_contains($text, 'intern')) {
        return 'Internship';
    }

    return 'Full-time';
}

function detectSalary(array $job): string
{
    $salary = cleanJobText($job['salary'] ?? '');

    if ($salary !== '') {
        return trimToLength($salary, 120);
    }

    return 'Salary not stated';
}

function detectProviderExpiry(array $job): ?string
{
    $possibleFields = [
        'expires_at',
        'expiry_date',
        'expiration_date',
        'application_deadline',
        'closing_date',
        'deadline',
        'valid_through',
        'validThrough'
    ];

    foreach ($possibleFields as $field) {
        if (empty($job[$field])) {
            continue;
        }

        $timestamp = strtotime((string)$job[$field]);

        if ($timestamp !== false) {
            return date('Y-m-d H:i:s', $timestamp);
        }
    }

    return null;
}

function providerJobIsExpired(array $job): bool
{
    $expiresAt = detectProviderExpiry($job);

    if ($expiresAt === null) {
        return false;
    }

    return strtotime($expiresAt) <= time();
}

function determineJobExpiry(array $job): string
{
    $providerExpiry = detectProviderExpiry($job);

    if ($providerExpiry !== null) {
        return $providerExpiry;
    }

    /*
    |--------------------------------------------------------------------------
    | Default Expiry
    |--------------------------------------------------------------------------
    | If the provider does not give an expiry date, keep imported jobs active
    | for 45 days. Public pages and admin cleanup can hide/remove them later.
    */
    return date('Y-m-d H:i:s', strtotime('+45 days'));
}

function shouldMakePremium(array $job, string $countryGroup, string $salaryText): int
{
    $text = strtolower(
        (string)($job['title'] ?? '') . ' ' .
        (string)($job['category'] ?? '') . ' ' .
        $salaryText
    );

    $tierOneCountry = in_array($countryGroup, ['United States', 'United Kingdom', 'Canada', 'Europe'], true);

    $hasHighValueSignal =
        str_contains($text, '$') ||
        str_contains($text, 'usd') ||
        str_contains($text, 'senior') ||
        str_contains($text, 'engineer') ||
        str_contains($text, 'developer') ||
        str_contains($text, 'manager') ||
        str_contains($text, 'lead');

    if ($tierOneCountry && $hasHighValueSignal) {
        return 1;
    }

    if (
        str_contains($text, 'senior') ||
        str_contains($text, 'lead') ||
        str_contains($text, 'engineer') ||
        str_contains($text, 'developer')
    ) {
        return 1;
    }

    return 0;
}

function jobAlreadyExists(PDO $pdo, string $title, string $company, string $applyUrl): bool
{
    $stmt = $pdo->prepare("
        SELECT id
        FROM jobs
        WHERE apply_url = ?
        OR (title = ? AND company = ?)
        LIMIT 1
    ");

    $stmt->execute([
        $applyUrl,
        $title,
        $company
    ]);

    return (bool)$stmt->fetch();
    //return false;
}

function logJobImport(
    PDO $pdo,
    string $source,
    int $inserted,
    int $skipped,
    int $oldJobsDeactivated,
    string $status,
    string $message = ''
): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO job_import_logs
            (
                source,
                inserted_count,
                skipped_count,
                old_jobs_deactivated,
                status,
                message
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?,
                ?,
                ?
            )
        ");

        $stmt->execute([
            $source,
            $inserted,
            $skipped,
            $oldJobsDeactivated,
            $status,
            $message
        ]);
    } catch (Throwable $e) {
        error_log('Job import log error: ' . $e->getMessage());
    }
}

    function matchJobAlerts(PDO $pdo, int $jobId): void
        {
            /*
            |--------------------------------------------------------------------------
            | Load Job
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT *
                FROM jobs
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([$jobId]);

            $job = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$job) {
                return;
            }

            /*
            |--------------------------------------------------------------------------
            | Load Job Alerts + Users
            |--------------------------------------------------------------------------
            */

            $alertsStmt = $pdo->query("
                SELECT
                    ja.*,
                    u.email,
                    u.region_group
                FROM job_alerts ja
                INNER JOIN users u
                    ON u.id = ja.user_id
            ");

            $alerts = $alertsStmt->fetchAll(PDO::FETCH_ASSOC);

            if (!$alerts) {
                return;
            }

            /*
            |--------------------------------------------------------------------------
            | Searchable Job Text
            |--------------------------------------------------------------------------
            */

            $jobText = strtolower(
                ($job['title'] ?? '') . ' ' .
                ($job['description'] ?? '')
            );

            foreach ($alerts as $alert) {

                /*
                |--------------------------------------------------------------------------
                | Country / Region Matching
                |--------------------------------------------------------------------------
                */

                $alertCountry = trim((string)($alert['country'] ?? 'Global'));

                if ($alertCountry !== 'Global') {

                    $eligibleLocations = strtolower(
                        (string)($job['eligible_locations'] ?? '')
                    );

                    if (
                        stripos($eligibleLocations, strtolower($alertCountry)) === false
                        &&
                        stripos($eligibleLocations, 'global') === false
                    ) {
                        continue;
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | Category Matching
                |--------------------------------------------------------------------------
                */

                $alertCategory = trim((string)($alert['category'] ?? ''));

                if (
                    $alertCategory !== ''
                    &&
                    strtolower($alertCategory) !== 'any'
                ) {

                    if (
                        strtolower((string)$job['category'])
                        !== strtolower($alertCategory)
                    ) {
                        continue;
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | Keyword Matching
                |--------------------------------------------------------------------------
                */

                $keyword = trim((string)($alert['keyword'] ?? ''));

                if ($keyword !== '') {

                    if (
                        stripos($jobText, strtolower($keyword))
                        === false
                    ) {
                        continue;
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | Queue Notification
                |--------------------------------------------------------------------------
                */

                $queue = $pdo->prepare("
                    INSERT IGNORE INTO job_alert_queue
                    (
                        user_id,
                        alert_id,
                        job_id,
                        email
                    )
                    VALUES
                    (
                        ?,
                        ?,
                        ?,
                        ?
                    )
                ");

                $queue->execute([
                    (int)$alert['user_id'],
                    (int)$alert['id'],
                    $jobId,
                    (string)$alert['email']
                ]);
            }
        }


try {
    $data = fetchJobsJson($apiUrl);

    $apiJobs = $data['jobs'] ?? [];

    if (!is_array($apiJobs)) {
        throw new RuntimeException('API response does not contain jobs array.');
    }

    $inserted = 0;
    $skipped = 0;
    $expiredSkipped = 0;

    $insert = $pdo->prepare("
        INSERT INTO jobs
        (
            title,
            company,
            category,
            country_group,
            provider_location,
            eligible_locations,
            job_type,
            salary,
            description,
            apply_url,
            is_premium,
            is_active,
            expires_at
        )
        VALUES
        (
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            1,
            ?
        )
    ");

    foreach ($apiJobs as $job) {
        if (!is_array($job)) {
            $skipped++;
            continue;
        }

        if (providerJobIsExpired($job)) {
            $expiredSkipped++;
            $skipped++;
            continue;
        }

        $title = cleanJobText($job['title'] ?? '');
        $company = cleanJobText($job['company_name'] ?? '');
        $applyUrl = trim((string)($job['url'] ?? ''));

        if ($title === '' || $company === '' || $applyUrl === '') {
            $skipped++;
            continue;
        }

        if (!filter_var($applyUrl, FILTER_VALIDATE_URL)) {
            $skipped++;
            continue;
        }

        $cleanTitle = trimToLength($title, 255);
        $cleanCompany = trimToLength($company, 180);

        if (jobAlreadyExists($pdo, $cleanTitle, $cleanCompany, $applyUrl)) {
            $skipped++;
            continue;
        }

        $providerLocation = trim(
            (string)($job['candidate_required_location'] ?? '')
        );

        $eligibleLocations = detectEligibleLocations($job);

/*
|--------------------------------------------------------------------------
| PRIMARY DISPLAY REGION
|--------------------------------------------------------------------------
| Used for cards/UI while eligible_locations stores the full visibility map.
| Multi-region jobs become Global automatically.
*/

$countryGroup = 'Global';

$eligibleString = implode('|', $eligibleLocations);

$hasGlobal = str_contains($eligibleString, 'Global');

$hasUS = str_contains($eligibleString, 'United States');

$hasEurope = str_contains($eligibleString, 'Europe');

$hasLATAM = str_contains($eligibleString, 'LATAM');

$hasAfrica = str_contains($eligibleString, 'Africa');

$hasAsia = str_contains($eligibleString, 'Asia');

$regionCount = 0;

foreach (
    [
        $hasUS,
        $hasEurope,
        $hasLATAM,
        $hasAfrica,
        $hasAsia
    ] as $flag
) {
    if ($flag) {
        $regionCount++;
    }
}

        /*
        |--------------------------------------------------------------------------
        | MULTI-REGION = GLOBAL
        |--------------------------------------------------------------------------
        */

        if ($hasGlobal || $regionCount >= 2) {

            $countryGroup = 'Global';

        } elseif ($hasUS) {

            $countryGroup = 'United States';

        } elseif ($hasEurope) {

            $countryGroup = 'Europe';

        } elseif ($hasLATAM) {

            $countryGroup = 'LATAM';

        } elseif ($hasAfrica) {

            $countryGroup = 'Africa';

        } elseif ($hasAsia) {

            $countryGroup = 'Asia';

        }
        $category = mapJobCategory((string)($job['category'] ?? ''), $title);
        $jobType = detectJobType($job);
        $salary = detectSalary($job);
        $isPremium = shouldMakePremium($job, $countryGroup, $salary);

        $description = cleanJobText($job['description'] ?? '');

        if ($description === '') {
            $description = 'Remote opportunity from Remotive. Please read the full job details before applying.';
        }

        $description .= "\n\nSource: Remotive. Apply through the original Remotive listing.";

        $expiresAt = determineJobExpiry($job);

        $insert->execute([
            $cleanTitle,
            $cleanCompany,
            trimToLength($category, 120),
            trimToLength($countryGroup, 120),
            trimToLength($providerLocation, 255),
            implode('|', $eligibleLocations),
            trimToLength($jobType, 80),
            trimToLength($salary, 120),
            $description,
            $applyUrl,
            $isPremium,
            $expiresAt
        ]);

        $newJobId = (int)$pdo->lastInsertId();

        /*
        |--------------------------------------------------------------------------
        | Match Job Alerts
        |--------------------------------------------------------------------------
        */

        matchJobAlerts($pdo, $newJobId);

        $inserted++;

      
    }

    /*
    |--------------------------------------------------------------------------
    | Cleanup Expired / Old Jobs
    |--------------------------------------------------------------------------
    | 1. Deactivate jobs whose expiry date has passed.
    | 2. Deactivate very old Remotive jobs as a fallback cleanup.
    */

    $expiredCleanup = $pdo->prepare("
        UPDATE jobs
        SET is_active = 0
        WHERE is_active = 1
        AND expires_at IS NOT NULL
        AND expires_at <= NOW()
    ");
    $expiredCleanup->execute();

    $expiredJobsDeactivated = (int)$expiredCleanup->rowCount();

    $oldCleanup = $pdo->prepare("
        UPDATE jobs
        SET is_active = 0
        WHERE is_active = 1
        AND created_at < DATE_SUB(NOW(), INTERVAL 60 DAY)
        AND apply_url LIKE '%remotive.com%'
    ");
    $oldCleanup->execute();

    $oldRemotiveJobsDeactivated = (int)$oldCleanup->rowCount();
    $totalJobsDeactivated = $expiredJobsDeactivated + $oldRemotiveJobsDeactivated;

    logJobImport(
        $pdo,
        'Remotive',
        $inserted,
        $skipped,
        $totalJobsDeactivated,
        'success',
        'Job import completed successfully. Expired provider jobs skipped: ' . $expiredSkipped . '. Expired DB jobs deactivated: ' . $expiredJobsDeactivated . '. Old Remotive jobs deactivated: ' . $oldRemotiveJobsDeactivated . '.'
    );

    $message = [
        'success' => true,
        'source' => 'Remotive',
        'inserted' => $inserted,
        'skipped' => $skipped,
        'expired_provider_jobs_skipped' => $expiredSkipped,
        'expired_db_jobs_deactivated' => $expiredJobsDeactivated,
        'old_remotive_jobs_deactivated' => $oldRemotiveJobsDeactivated,
        'expired_or_old_jobs_deactivated' => $totalJobsDeactivated,
        'time' => date('Y-m-d H:i:s')
    ];

    if ($isCli) {
        echo json_encode($message, JSON_PRETTY_PRINT) . PHP_EOL;
    } else {
        header('Content-Type: application/json');
        echo json_encode($message, JSON_PRETTY_PRINT);
    }

    


} catch (Throwable $e) {
    error_log('Fetch jobs error: ' . $e->getMessage());

    logJobImport(
        $pdo,
        'Remotive',
        0,
        0,
        0,
        'failed',
        $e->getMessage()
    );

    $message = [
        'success' => false,
        'error' => $e->getMessage(),
        'time' => date('Y-m-d H:i:s')
    ];

    if ($isCli) {
        echo json_encode($message, JSON_PRETTY_PRINT) . PHP_EOL;
        exit(1);
    }

    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode($message, JSON_PRETTY_PRINT);
}