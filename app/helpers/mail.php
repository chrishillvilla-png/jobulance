<?php

if (!defined('APP_SECURE')) {
    exit('Direct access denied.');
}

function jobulanceMailerLoadPHPMailer(): bool
{
    if (class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
        return true;
    }

    $possiblePaths = [
        __DIR__ . '/../../phpmailer/src',
        __DIR__ . '/../../../phpmailer/src',
        dirname(__DIR__, 2) . '/phpmailer/src',
        dirname(__DIR__, 3) . '/phpmailer/src',
    ];

    foreach ($possiblePaths as $path) {
        $phpmailer = rtrim($path, '/') . '/PHPMailer.php';
        $smtp = rtrim($path, '/') . '/SMTP.php';
        $exception = rtrim($path, '/') . '/Exception.php';

        if (file_exists($phpmailer) && file_exists($smtp) && file_exists($exception)) {
            require_once $exception;
            require_once $phpmailer;
            require_once $smtp;
            return true;
        }
    }

    return false;
}

function sendJobulanceMail(string $toEmail, string $toName, string $subject, string $htmlBody, string $plainBody = ''): bool
{
    $fromEmail = defined('MAIL_FROM_EMAIL') ? MAIL_FROM_EMAIL : (defined('SMTP_FROM_EMAIL') ? SMTP_FROM_EMAIL : 'noreply@jobulance.com');
    $fromName = defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : (defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'Jobulance');

    if ($plainBody === '') {
        $plainBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $htmlBody)));
    }

    if (jobulanceMailerLoadPHPMailer()) {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

            if (defined('MAIL_HOST') && defined('MAIL_USERNAME') && defined('MAIL_PASSWORD')) {
                $mail->isSMTP();
                $mail->Host = MAIL_HOST;
                $mail->SMTPAuth = true;
                $mail->Username = MAIL_USERNAME;
                $mail->Password = MAIL_PASSWORD;
                $mail->Port = defined('MAIL_PORT') ? (int)MAIL_PORT : 587;

                if (defined('MAIL_ENCRYPTION') && MAIL_ENCRYPTION !== '') {
                    $mail->SMTPSecure = MAIL_ENCRYPTION;
                }
            } elseif (defined('SMTP_HOST') && defined('SMTP_USERNAME') && defined('SMTP_PASSWORD')) {
                $mail->isSMTP();
                $mail->Host = SMTP_HOST;
                $mail->SMTPAuth = true;
                $mail->Username = SMTP_USERNAME;
                $mail->Password = SMTP_PASSWORD;
                $mail->Port = defined('SMTP_PORT') ? (int)SMTP_PORT : 587;

                if (defined('SMTP_ENCRYPTION') && SMTP_ENCRYPTION !== '') {
                    $mail->SMTPSecure = SMTP_ENCRYPTION;
                }
            } else {
                $mail->isMail();
            }

            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($toEmail, $toName ?: $toEmail);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $plainBody;

            return $mail->send();

        } catch (Throwable $e) {
            error_log('Jobulance mail error: ' . $e->getMessage());
            return false;
        }
    }

    $headers = [];
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-type: text/html; charset=UTF-8';
    $headers[] = 'From: ' . $fromName . ' <' . $fromEmail . '>';

    return mail($toEmail, $subject, $htmlBody, implode("\r\n", $headers));
}

function createEmailVerificationToken(PDO $pdo, int $userId): string
{
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    $stmt = $pdo->prepare("
        UPDATE users
        SET email_verification_token = ?,
            email_verification_expires_at = DATE_ADD(NOW(), INTERVAL 24 HOUR)
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$tokenHash, $userId]);

    return $token;
}

function sendVerificationEmail(array $user, string $token): bool
{
    $email = strtolower(trim((string)($user['email'] ?? '')));
    $name = trim((string)($user['full_name'] ?? 'Jobulance user'));

    if ($email === '') {
        return false;
    }

    $verifyUrl = appUrl('verify-email.php?email=' . urlencode($email) . '&token=' . urlencode($token));

    $subject = 'Confirm your Jobulance account';

    $html = '
        <div style="font-family:Arial,sans-serif;max-width:620px;margin:0 auto;padding:24px;background:#f8fafc;color:#0f172a;">
            <div style="background:#ffffff;border-radius:18px;padding:26px;border:1px solid #e2e8f0;">
                <h2 style="margin-top:0;color:#1E66F5;">Confirm your Jobulance account</h2>
                <p>Hello ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p>
                <p>Thanks for creating your Jobulance account. Please confirm your email address so you do not lose access to your account.</p>
                <p style="margin:28px 0;">
                    <a href="' . htmlspecialchars($verifyUrl, ENT_QUOTES, 'UTF-8') . '" style="background:#1E66F5;color:#ffffff;text-decoration:none;padding:13px 20px;border-radius:999px;font-weight:bold;display:inline-block;">
                        Confirm Email
                    </a>
                </p>
                <p>If the button does not work, copy and paste this link into your browser:</p>
                <p style="word-break:break-all;color:#475569;">' . htmlspecialchars($verifyUrl, ENT_QUOTES, 'UTF-8') . '</p>
                <p style="color:#64748b;font-size:13px;">This link expires in 24 hours.</p>
            </div>
        </div>
    ';

    $plain = "Hello {$name},\n\nConfirm your Jobulance account using this link:\n{$verifyUrl}\n\nThis link expires in 24 hours.";

    return sendJobulanceMail($email, $name, $subject, $html, $plain);
}

function sendSupportTicketConfirmationEmail(array $ticket): bool
{
    $ticketId = (int)($ticket['id'] ?? 0);
    $email = strtolower(trim((string)($ticket['email'] ?? '')));
    $name = trim((string)($ticket['full_name'] ?? 'Jobulance user'));
    $subjectText = trim((string)($ticket['subject'] ?? 'Support request'));
    $category = trim((string)($ticket['category_label'] ?? $ticket['category'] ?? 'General support'));
    $status = trim((string)($ticket['status'] ?? 'open'));

    if ($email === '' || $ticketId <= 0) {
        return false;
    }

    $myTicketsUrl = appUrl('my-support-tickets.php');

    $subject = 'We received your Jobulance support ticket #' . $ticketId;

    $html = '
        <div style="font-family:Arial,sans-serif;max-width:620px;margin:0 auto;padding:24px;background:#f8fafc;color:#0f172a;">
            <div style="background:#ffffff;border-radius:18px;padding:26px;border:1px solid #e2e8f0;">
                <h2 style="margin-top:0;color:#1E66F5;">Support ticket received</h2>

                <p>Hello ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p>

                <p>Your support ticket has been received successfully. Our support team will review it.</p>

                <div style="background:#f8fbff;border:1px solid #dbeafe;border-radius:14px;padding:16px;margin:18px 0;">
                    <p style="margin:0 0 8px;"><strong>Ticket number:</strong> #' . $ticketId . '</p>
                    <p style="margin:0 0 8px;"><strong>Subject:</strong> ' . htmlspecialchars($subjectText, ENT_QUOTES, 'UTF-8') . '</p>
                    <p style="margin:0 0 8px;"><strong>Category:</strong> ' . htmlspecialchars($category, ENT_QUOTES, 'UTF-8') . '</p>
                    <p style="margin:0;"><strong>Status:</strong> ' . htmlspecialchars(ucwords(str_replace('_', ' ', $status)), ENT_QUOTES, 'UTF-8') . '</p>
                </div>

                <p style="margin:28px 0;">
                    <a href="' . htmlspecialchars($myTicketsUrl, ENT_QUOTES, 'UTF-8') . '" style="background:#1E66F5;color:#ffffff;text-decoration:none;padding:13px 20px;border-radius:999px;font-weight:bold;display:inline-block;">
                        View My Tickets
                    </a>
                </p>

                <p style="color:#64748b;font-size:13px;">
                    You can track your ticket status inside your Jobulance account.
                </p>
            </div>
        </div>
    ';

    $plain = "Hello {$name},\n\nYour Jobulance support ticket has been received.\n\nTicket number: #{$ticketId}\nSubject: {$subjectText}\nCategory: {$category}\nStatus: {$status}\n\nTrack your ticket here:\n{$myTicketsUrl}";

    return sendJobulanceMail($email, $name, $subject, $html, $plain);
}

function sendSupportTicketAdminNotificationEmail(array $ticket): bool
{
    $adminEmail = '';

    if (defined('SUPPORT_EMAIL') && SUPPORT_EMAIL !== '') {
        $adminEmail = SUPPORT_EMAIL;
    } elseif (defined('ADMIN_EMAIL') && ADMIN_EMAIL !== '') {
        $adminEmail = ADMIN_EMAIL;
    } elseif (defined('MAIL_FROM_EMAIL') && MAIL_FROM_EMAIL !== '') {
        $adminEmail = MAIL_FROM_EMAIL;
    } elseif (defined('SMTP_FROM_EMAIL') && SMTP_FROM_EMAIL !== '') {
        $adminEmail = SMTP_FROM_EMAIL;
    } else {
        $adminEmail = 'noreply@jobulance.com';
    }

    $ticketId = (int)($ticket['id'] ?? 0);
    $name = trim((string)($ticket['full_name'] ?? 'Unknown user'));
    $email = strtolower(trim((string)($ticket['email'] ?? '')));
    $subjectText = trim((string)($ticket['subject'] ?? 'Support request'));
    $category = trim((string)($ticket['category_label'] ?? $ticket['category'] ?? 'General support'));
    $priority = trim((string)($ticket['priority'] ?? 'normal'));
    $message = trim((string)($ticket['message'] ?? ''));

    if ($ticketId <= 0 || $adminEmail === '') {
        return false;
    }

    $adminUrl = appUrl('admin-support-tickets.php?q=' . urlencode((string)$ticketId));

    $subject = 'New Jobulance support ticket #' . $ticketId . ' - ' . $subjectText;

    $html = '
        <div style="font-family:Arial,sans-serif;max-width:680px;margin:0 auto;padding:24px;background:#f8fafc;color:#0f172a;">
            <div style="background:#ffffff;border-radius:18px;padding:26px;border:1px solid #e2e8f0;">
                <h2 style="margin-top:0;color:#E74C3C;">New support ticket submitted</h2>

                <div style="background:#f8fbff;border:1px solid #dbeafe;border-radius:14px;padding:16px;margin:18px 0;">
                    <p style="margin:0 0 8px;"><strong>Ticket:</strong> #' . $ticketId . '</p>
                    <p style="margin:0 0 8px;"><strong>Name:</strong> ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</p>
                    <p style="margin:0 0 8px;"><strong>Email:</strong> ' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '</p>
                    <p style="margin:0 0 8px;"><strong>Category:</strong> ' . htmlspecialchars($category, ENT_QUOTES, 'UTF-8') . '</p>
                    <p style="margin:0 0 8px;"><strong>Priority:</strong> ' . htmlspecialchars(ucfirst($priority), ENT_QUOTES, 'UTF-8') . '</p>
                    <p style="margin:0;"><strong>Subject:</strong> ' . htmlspecialchars($subjectText, ENT_QUOTES, 'UTF-8') . '</p>
                </div>

                <h3 style="color:#0f172a;">Message</h3>

                <p style="white-space:pre-line;line-height:1.7;color:#475569;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;padding:16px;">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>

                <p style="margin:28px 0;">
                    <a href="' . htmlspecialchars($adminUrl, ENT_QUOTES, 'UTF-8') . '" style="background:#1E66F5;color:#ffffff;text-decoration:none;padding:13px 20px;border-radius:999px;font-weight:bold;display:inline-block;">
                        Open Admin Tickets
                    </a>
                </p>
            </div>
        </div>
    ';

    $plain = "New Jobulance support ticket submitted.\n\nTicket: #{$ticketId}\nName: {$name}\nEmail: {$email}\nCategory: {$category}\nPriority: {$priority}\nSubject: {$subjectText}\n\nMessage:\n{$message}\n\nOpen admin tickets:\n{$adminUrl}";

    return sendJobulanceMail($adminEmail, 'Jobulance Admin', $subject, $html, $plain);
}

function sendSupportTicketStatusUpdateEmail(array $ticket): bool
{
    $ticketId = (int)($ticket['id'] ?? 0);
    $email = strtolower(trim((string)($ticket['email'] ?? '')));
    $name = trim((string)($ticket['full_name'] ?? 'Jobulance user'));
    $subjectText = trim((string)($ticket['subject'] ?? 'Support request'));
    $status = trim((string)($ticket['status'] ?? 'open'));
    $priority = trim((string)($ticket['priority'] ?? 'normal'));
    $adminNote = trim((string)($ticket['admin_note'] ?? ''));

    if ($ticketId <= 0 || $email === '') {
        return false;
    }

    $statusLabel = ucwords(str_replace('_', ' ', $status));
    $priorityLabel = ucfirst($priority);
    $myTicketsUrl = appUrl('my-support-tickets.php');

    $subject = 'Update on your Jobulance support ticket #' . $ticketId;

    $noteHtml = '';

    if ($adminNote !== '') {
        $noteHtml = '
            <h3 style="color:#0f172a;margin-top:24px;">Support note</h3>
            <p style="white-space:pre-line;line-height:1.7;color:#475569;background:#f8fbff;border:1px solid #dbeafe;border-radius:14px;padding:16px;">' . htmlspecialchars($adminNote, ENT_QUOTES, 'UTF-8') . '</p>
        ';
    }

    $html = '
        <div style="font-family:Arial,sans-serif;max-width:620px;margin:0 auto;padding:24px;background:#f8fafc;color:#0f172a;">
            <div style="background:#ffffff;border-radius:18px;padding:26px;border:1px solid #e2e8f0;">
                <h2 style="margin-top:0;color:#1E66F5;">Your support ticket has been updated</h2>

                <p>Hello ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p>

                <p>Your Jobulance support ticket has been updated by support.</p>

                <div style="background:#f8fbff;border:1px solid #dbeafe;border-radius:14px;padding:16px;margin:18px 0;">
                    <p style="margin:0 0 8px;"><strong>Ticket number:</strong> #' . $ticketId . '</p>
                    <p style="margin:0 0 8px;"><strong>Subject:</strong> ' . htmlspecialchars($subjectText, ENT_QUOTES, 'UTF-8') . '</p>
                    <p style="margin:0 0 8px;"><strong>Status:</strong> ' . htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') . '</p>
                    <p style="margin:0;"><strong>Priority:</strong> ' . htmlspecialchars($priorityLabel, ENT_QUOTES, 'UTF-8') . '</p>
                </div>

                ' . $noteHtml . '

                <p style="margin:28px 0;">
                    <a href="' . htmlspecialchars($myTicketsUrl, ENT_QUOTES, 'UTF-8') . '" style="background:#1E66F5;color:#ffffff;text-decoration:none;padding:13px 20px;border-radius:999px;font-weight:bold;display:inline-block;">
                        View My Tickets
                    </a>
                </p>

                <p style="color:#64748b;font-size:13px;">
                    You can track your ticket status inside your Jobulance account.
                </p>
            </div>
        </div>
    ';

    $plain = "Hello {$name},\n\nYour Jobulance support ticket has been updated.\n\nTicket number: #{$ticketId}\nSubject: {$subjectText}\nStatus: {$statusLabel}\nPriority: {$priorityLabel}\n\n";

    if ($adminNote !== '') {
        $plain .= "Support note:\n{$adminNote}\n\n";
    }

    $plain .= "Track your ticket here:\n{$myTicketsUrl}";

    return sendJobulanceMail($email, $name, $subject, $html, $plain);
}