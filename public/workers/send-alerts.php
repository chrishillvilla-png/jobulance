<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../../app/includes/auth.php';

/*
|--------------------------------------------------------------------------
| Jobulance Job Alert Email Sender
|--------------------------------------------------------------------------
| Local browser test:
| http://localhost/jobulance/public/workers/send-alerts.php?key=local-jobulance-alert-key
|
| Live cron later:
| /usr/local/bin/php /home/YOUR_CPANEL_USER/public_html/workers/send-alerts.php
|
| This worker:
| - Finds active job alerts
| - Matches active, non-expired jobs
| - Avoids duplicate sends
| - Respects daily/weekly/monthly frequency
| - Logs success/failure in job_alert_logs
*/

$pdo = getJobulanceDB();

$isCli = (PHP_SAPI === 'cli');

$cronKey = defined('JOB_ALERT_SECRET')
    ? JOB_ALERT_SECRET
    : 'local-jobulance-alert-key';

if (!$isCli) {
    $providedKey = trim((string)($_GET['key'] ?? ''));

    if ($providedKey !== $cronKey) {
        http_response_code(403);
        exit('Access denied.');
    }
}

function alertConst(array $names, $default = null)
{
    foreach ($names as $name) {
        if (defined($name)) {
            return constant($name);
        }
    }

    return $default;
}

function alertLoadPhpMailer(): bool
{
    $possibleDirs = [
        dirname(__DIR__, 2) . '/phpmailer/src',
        dirname(__DIR__, 3) . '/phpmailer/src',
        dirname(__DIR__, 2) . '/app/phpmailer/src',
        dirname(__DIR__, 3) . '/phpmailer',
    ];

    foreach ($possibleDirs as $dir) {
        $phpmailer = $dir . '/PHPMailer.php';
        $smtp = $dir . '/SMTP.php';
        $exception = $dir . '/Exception.php';

        if (file_exists($phpmailer) && file_exists($smtp) && file_exists($exception)) {
            require_once $exception;
            require_once $phpmailer;
            require_once $smtp;
            return true;
        }
    }

    return false;
}

function alertMailerAvailable(): bool
{
    return class_exists('\\PHPMailer\\PHPMailer\\PHPMailer');
}

function alertPublicJobUrl(int $jobId): string
{
    $url = publicUrl('job-details.php?id=' . $jobId);

    if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://')) {
        $url = appUrl('job-details.php?id=' . $jobId);
    }

    return $url;
}

function alertMatchingCountries(string $alertCountry): array
{
    $alertCountry = trim($alertCountry);

    if ($alertCountry === '' || $alertCountry === 'Global') {
        return ['Global'];
    }

    return array_values(array_unique(['Global', $alertCountry]));
}

function alertFrequencyInterval(string $frequency): string
{
    $frequency = strtolower(trim($frequency));

    return match ($frequency) {
        'monthly' => '30 DAY',
        'weekly' => '7 DAY',
        default => '1 DAY',
    };
}

function alertIsDue(PDO $pdo, array $alert): bool
{
    $frequency = strtolower(trim((string)($alert['frequency'] ?? 'daily')));
    $interval = alertFrequencyInterval($frequency);

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM job_alert_logs
        WHERE job_alert_id = ?
        AND delivery_channel = 'email'
        AND delivery_status = 'sent'
        AND created_at >= DATE_SUB(NOW(), INTERVAL {$interval})
    ");

    $stmt->execute([(int)$alert['id']]);

    return ((int)$stmt->fetchColumn() === 0);
}


function alertFindQueuedJobs(PDO $pdo, array $alert, int $limit = 8): array
{
    $stmt = $pdo->prepare("
        SELECT
            q.id AS queue_id,
            q.user_id,
            q.alert_id,
            q.job_id,
            q.email,
            q.status,

            j.*

        FROM job_alert_queue q

        INNER JOIN jobs j
            ON j.id = q.job_id

        WHERE q.alert_id = ?
        AND q.status = 'pending'

        AND j.is_active = 1
        AND (
            j.expires_at IS NULL
            OR j.expires_at > NOW()
        )

        ORDER BY q.id ASC
        LIMIT " . (int)$limit
    );

    $stmt->execute([
        (int)$alert['id']
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


function alertBuildEmailHtml(array $alert, array $jobs): string
{
    $name = trim((string)($alert['full_name'] ?? 'Jobulance user'));
    $keyword = trim((string)($alert['keyword'] ?? 'Any keyword'));
    $country = trim((string)($alert['country'] ?? 'Global'));
    $category = trim((string)($alert['category'] ?? 'Any category'));

    if ($keyword === '') {
        $keyword = 'Any keyword';
    }

    if ($category === '') {
        $category = 'Any category';
    }

    $html = '
    <div style="font-family:Arial,sans-serif;background:#f8fafc;padding:24px;">
        <div style="max-width:680px;margin:0 auto;background:#ffffff;border:1px solid #dbeafe;border-radius:20px;padding:24px;">
            <h2 style="margin:0 0 8px;color:#0f172a;">New Jobulance job matches</h2>
            <p style="margin:0 0 16px;color:#475569;line-height:1.6;">
                Hi ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ', we found remote jobs matching your alert.
            </p>

            <div style="background:#f8fbff;border:1px solid #dbeafe;border-radius:14px;padding:12px;margin-bottom:18px;color:#334155;">
                <strong>Alert:</strong>
                ' . htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') . '
                • ' . htmlspecialchars($country, ENT_QUOTES, 'UTF-8') . '
                • ' . htmlspecialchars($category, ENT_QUOTES, 'UTF-8') . '
            </div>
    ';

    foreach ($jobs as $job) {
        $jobUrl = alertPublicJobUrl((int)$job['id']);
        $badge = ((int)($job['is_premium'] ?? 0) === 1) ? 'Pro Apply' : 'Open Role';

        $html .= '
            <div style="border:1px solid #dbeafe;border-radius:16px;padding:16px;margin-bottom:12px;">
                <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;">
                    <div>
                        <h3 style="margin:0 0 6px;color:#0f172a;font-size:18px;">
                            ' . htmlspecialchars((string)$job['title'], ENT_QUOTES, 'UTF-8') . '
                        </h3>
                        <p style="margin:0;color:#64748b;font-weight:bold;">
                            ' . htmlspecialchars((string)$job['company'], ENT_QUOTES, 'UTF-8') . '
                            • ' . htmlspecialchars((string)$job['country_group'], ENT_QUOTES, 'UTF-8') . '
                            • ' . htmlspecialchars((string)$job['category'], ENT_QUOTES, 'UTF-8') . '
                        </p>
                    </div>
                    <span style="white-space:nowrap;background:#eff6ff;color:#1E66F5;border-radius:999px;padding:7px 10px;font-weight:bold;font-size:12px;">
                        ' . htmlspecialchars($badge, ENT_QUOTES, 'UTF-8') . '
                    </span>
                </div>

                <p style="color:#475569;line-height:1.5;margin:12px 0;">
                    ' . htmlspecialchars(mb_strimwidth((string)($job['description'] ?? ''), 0, 180, '...'), ENT_QUOTES, 'UTF-8') . '
                </p>

                <a href="' . htmlspecialchars($jobUrl, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#1E66F5;color:#ffffff;text-decoration:none;border-radius:12px;padding:10px 14px;font-weight:bold;">
                    View Job
                </a>
            </div>
        ';
    }

    $html .= '
            <p style="margin:18px 0 0;color:#64748b;font-size:13px;line-height:1.5;">
                Jobulance.com<br>
                You are receiving this email because you created a Jobulance job alert.<br>
                To stop these emails, delete your job alerts from your Jobulance account.
            </p>
        </div>
    </div>';

    return $html;
}

function alertBuildPlainText(array $alert, array $jobs): string
{
    $text = "New Jobulance job matches\n\n";

    foreach ($jobs as $job) {
        $text .= (string)$job['title'] . "\n";
        $text .= (string)$job['company'] . " • " . (string)$job['country_group'] . " • " . (string)$job['category'] . "\n";
        $text .= alertPublicJobUrl((int)$job['id']) . "\n\n";
    }

    $text .= "Jobulance.com\n";
    $text .= "You are receiving this email because you created a Jobulance job alert.\n";
    $text .= "To stop these emails, delete your job alerts from your Jobulance account.\n";

    return $text;
}

function alertSendEmail(string $to, string $name, string $subject, string $html, string $plainText, ?string &$errorMessage = null): bool
{
    $errorMessage = null;

    if (!alertMailerAvailable()) {
        $errorMessage = 'PHPMailer is not available.';
        error_log($errorMessage);
        return false;
    }

    $mailClass = '\\PHPMailer\\PHPMailer\\PHPMailer';
    $mail = new $mailClass(true);

    try {
        $smtpHost = trim((string)alertConst(['SMTP_HOST', 'MAIL_HOST'], ''));
        $smtpUser = trim((string)alertConst(['SMTP_USERNAME', 'SMTP_USER', 'MAIL_USERNAME', 'MAIL_USER'], ''));
        $smtpPass = (string)alertConst(['SMTP_PASSWORD', 'SMTP_PASS', 'MAIL_PASSWORD', 'MAIL_PASS'], '');
        $smtpPort = (int)alertConst(['SMTP_PORT', 'MAIL_PORT'], 587);
        $smtpSecure = trim((string)alertConst(['SMTP_SECURE', 'MAIL_ENCRYPTION'], 'tls'));

        if ($smtpHost !== '') {
            $mail->isSMTP();
            $mail->Host = $smtpHost;
            $mail->SMTPAuth = ($smtpUser !== '');
            $mail->Username = $smtpUser;
            $mail->Password = $smtpPass;
            $mail->Port = $smtpPort;

            if ($smtpSecure !== '') {
                $mail->SMTPSecure = $smtpSecure;
            }
        } else {
            $mail->isMail();
        }

        $fromEmail = trim((string)alertConst(
            ['MAIL_FROM_ADDRESS', 'MAIL_FROM_EMAIL', 'EMAIL_FROM_ADDRESS', 'SMTP_FROM_EMAIL', 'APP_EMAIL'],
            ''
        ));

        if ($fromEmail === '') {
            $fromEmail = $smtpUser !== '' ? $smtpUser : 'no-reply@jobulance.com';
        }

        $fromName = trim((string)alertConst(
            ['MAIL_FROM_NAME', 'EMAIL_FROM_NAME', 'SMTP_FROM_NAME'],
            APP_NAME
        ));

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($to, $name);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = $plainText;

        return $mail->send();

    } catch (Throwable $e) {
        $errorMessage = $e->getMessage();
        error_log('Job alert email send error: ' . $errorMessage);
        return false;
    }
}

function alertLog(PDO $pdo, int $userId, int $alertId, int $jobId, string $status, string $message = ''): void
{
    try {
        $stmt = $pdo->prepare("
            INSERT IGNORE INTO job_alert_logs
            (
                user_id,
                job_alert_id,
                job_id,
                delivery_channel,
                delivery_status,
                message
            )
            VALUES
            (
                ?,
                ?,
                ?,
                'email',
                ?,
                ?
            )
        ");

        $stmt->execute([
            $userId,
            $alertId,
            $jobId,
            $status,
            $message
        ]);
    } catch (Throwable $e) {
        /*
        | Some older job_alert_logs tables may not have message column.
        | Fallback silently to the old structure.
        */
        try {
            $fallback = $pdo->prepare("
                INSERT IGNORE INTO job_alert_logs
                (
                    user_id,
                    job_alert_id,
                    job_id,
                    delivery_channel,
                    delivery_status
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    'email',
                    ?
                )
            ");

            $fallback->execute([
                $userId,
                $alertId,
                $jobId,
                $status
            ]);
        } catch (Throwable $inner) {
            error_log('Job alert log error: ' . $inner->getMessage());
        }
    }
}

$phpMailerLoaded = alertLoadPhpMailer();

$summary = [
    'success' => true,
    'phpmailer_loaded' => $phpMailerLoaded,
    'smtp_user' => alertConst(['SMTP_USERNAME', 'SMTP_USER', 'MAIL_USERNAME', 'MAIL_USER'], 'not_set'),
    'from_email' => alertConst(['MAIL_FROM_ADDRESS', 'MAIL_FROM_EMAIL', 'EMAIL_FROM_ADDRESS', 'SMTP_FROM_EMAIL', 'APP_EMAIL'], 'not_set'),
    'alerts_checked' => 0,
    'alerts_due' => 0,
    'active_pro_alerts_only' => true,
    'emails_sent' => 0,
    'emails_failed' => 0,
    'jobs_logged_sent' => 0,
    'jobs_logged_failed' => 0,
    'time' => date('Y-m-d H:i:s'),
];

try {
    $alertsStmt = $pdo->query("
        SELECT
            job_alerts.*,
            users.full_name,
            users.email,
            users.country AS user_country,
            users.is_pro,
            users.pro_expires_at
        FROM job_alerts
        INNER JOIN users ON users.id = job_alerts.user_id
        WHERE users.email IS NOT NULL
        AND users.email <> ''
        AND users.is_pro = 1
        AND users.pro_expires_at IS NOT NULL
        AND users.pro_expires_at > NOW()
        ORDER BY job_alerts.created_at ASC
    ");

    $alerts = $alertsStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($alerts as $alert) {
        $summary['alerts_checked']++;

        if (!alertIsDue($pdo, $alert)) {
            continue;
        }

        $jobs = alertFindQueuedJobs($pdo, $alert, 8);

        if (!$jobs) {
            continue;
        }

        $summary['alerts_due']++;

        $to = trim((string)$alert['email']);
        $name = trim((string)($alert['full_name'] ?? 'Jobulance User'));
        $subject = 'New remote job matches from Jobulance';

        $html = alertBuildEmailHtml($alert, $jobs);
        $plain = alertBuildPlainText($alert, $jobs);

        $mailError = null;
        $sent = alertSendEmail($to, $name, $subject, $html, $plain, $mailError);

        if ($sent) {
            $summary['emails_sent']++;

            foreach ($jobs as $job) {
                alertLog(
                    $pdo,
                    (int)$alert['user_id'],
                    (int)$alert['id'],
                    (int)$job['id'],
                    'sent',
                    'Alert email sent.'
                );

            $updateQueue = $pdo->prepare("
                UPDATE job_alert_queue
                SET status = 'sent',
                    sent_at = NOW()
                WHERE id = ?
                LIMIT 1
            ");

            $updateQueue->execute([
                (int)$job['queue_id']
            ]);

                $summary['jobs_logged_sent']++;
            }
        } else {
            $summary['emails_failed']++;

            if (!isset($summary['mail_errors'])) {
                $summary['mail_errors'] = [];
            }

            $summary['mail_errors'][] = [
                'email' => $to,
                'error' => $mailError ?: 'Unknown mail error'
            ];

            foreach ($jobs as $job) {
                alertLog(
                    $pdo,
                    (int)$alert['user_id'],
                    (int)$alert['id'],
                    (int)$job['id'],
                    'failed',
                    $mailError ?: 'Alert email failed.'
                );

                $summary['jobs_logged_failed']++;
            }
        }
    }

} catch (Throwable $e) {
    error_log('Send alerts worker error: ' . $e->getMessage());

    $summary['success'] = false;
    $summary['error'] = $e->getMessage();
}

if ($isCli) {
    echo json_encode($summary, JSON_PRETTY_PRINT) . PHP_EOL;
} else {
    header('Content-Type: application/json');
    echo json_encode($summary, JSON_PRETTY_PRINT);
}
