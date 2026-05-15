<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';
require_once __DIR__ . '/../app/helpers/mail.php';

$pageTitle = 'Contact Support';
$extraCss = [];

$pdo = getJobulanceDB();

$isLoggedIn = isLoggedIn();
$user = $isLoggedIn ? currentUser() : null;

$notice = '';
$error = '';
$createdTicketId = 0;

$categories = [
    'account' => 'Account access',
    'payment' => 'Payment / Pro membership',
    'withdrawal' => 'Withdrawals',
    'partnership' => 'Partnership / referrals',
    'opportunities' => 'Jobs, surveys, and CPA offers',
    'country_kyc' => 'Country change / KYC',
    'technical' => 'Technical issue',
    'general' => 'General support'
];

$form = [
    'full_name' => $user['full_name'] ?? '',
    'email' => $user['email'] ?? '',
    'category' => $_GET['category'] ?? 'general',
    'subject' => '',
    'message' => ''
];

function contactCleanText(string $value, int $limit): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/u', ' ', $value);

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $limit);
    }

    return substr($value, 0, $limit);
}

function contactCleanMessage(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\r\n|\r|\n/", "\n", $value);

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, 5000);
    }

    return substr($value, 0, 5000);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['full_name'] = contactCleanText((string)($_POST['full_name'] ?? ''), 150);
    $form['email'] = strtolower(trim((string)($_POST['email'] ?? '')));
    $form['category'] = trim((string)($_POST['category'] ?? 'general'));
    $form['subject'] = contactCleanText((string)($_POST['subject'] ?? ''), 190);
    $form['message'] = contactCleanMessage((string)($_POST['message'] ?? ''));

    if (!array_key_exists($form['category'], $categories)) {
        $form['category'] = 'general';
    }

    if ($form['full_name'] === '') {
        $error = 'Please enter your full name.';
    } elseif ($form['email'] === '' || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($form['subject'] === '') {
        $error = 'Please enter a subject.';
    } elseif ($form['message'] === '') {
        $error = 'Please describe how we can help you.';
    } elseif (strlen($form['message']) < 15) {
        $error = 'Please give a little more detail so support can understand the issue.';
    } else {
        try {
            $ticketUserId = $isLoggedIn && !empty($user['id']) ? (int)$user['id'] : null;
            $priority = in_array($form['category'], ['withdrawal', 'payment', 'country_kyc'], true) ? 'high' : 'normal';

            $stmt = $pdo->prepare("
                INSERT INTO support_tickets
                (
                    user_id,
                    full_name,
                    email,
                    category,
                    subject,
                    message,
                    status,
                    priority
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    'open',
                    ?
                )
            ");

            $stmt->execute([
                $ticketUserId,
                $form['full_name'],
                $form['email'],
                $form['category'],
                $form['subject'],
                $form['message'],
                $priority
            ]);

        $createdTicketId = (int)$pdo->lastInsertId();

        $ticketEmailPayload = [
            'id' => $createdTicketId,
            'user_id' => $ticketUserId,
            'full_name' => $form['full_name'],
            'email' => $form['email'],
            'category' => $form['category'],
            'category_label' => $categories[$form['category']] ?? 'General support',
            'subject' => $form['subject'],
            'message' => $form['message'],
            'status' => 'open',
            'priority' => $priority
        ];

        $userEmailSent = false;
        $adminEmailSent = false;

        if (function_exists('sendSupportTicketConfirmationEmail')) {
            $userEmailSent = sendSupportTicketConfirmationEmail($ticketEmailPayload);
        }

        if (function_exists('sendSupportTicketAdminNotificationEmail')) {
            $adminEmailSent = sendSupportTicketAdminNotificationEmail($ticketEmailPayload);
        }

        $notice = 'Support ticket submitted successfully. Your ticket number is #' . $createdTicketId . '.';

        if (!$userEmailSent || !$adminEmailSent) {
            error_log(
                'Support ticket email warning for ticket #' . $createdTicketId .
                '. User email sent: ' . ($userEmailSent ? 'yes' : 'no') .
                '. Admin email sent: ' . ($adminEmailSent ? 'yes' : 'no')
            );
        }

            $form['subject'] = '';
            $form['message'] = '';
            $form['category'] = 'general';
        } catch (Throwable $e) {
            error_log('Support ticket submit error: ' . $e->getMessage());
            $error = 'Your support ticket could not be submitted. Please try again.';
        }
    }
}
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .support-page{padding:42px 0 70px;background:linear-gradient(180deg,#f8fbff 0%,#ffffff 100%);}
    .support-hero{max-width:1080px;margin:0 auto 24px;padding:34px;border-radius:30px;background:radial-gradient(circle at 10% 0%, rgba(30,102,245,.14), transparent 30%),radial-gradient(circle at 90% 10%, rgba(231,76,60,.10), transparent 32%),#fff;border:1px solid rgba(191,219,254,.9);box-shadow:0 20px 55px rgba(15,23,42,.07);text-align:center;}
    .support-kicker{display:inline-flex;align-items:center;justify-content:center;padding:8px 14px;border-radius:999px;background:rgba(30,102,245,.10);color:#1E66F5;font-size:.8rem;font-weight:950;text-transform:uppercase;letter-spacing:.04em;margin-bottom:14px;}
    .support-hero h1{margin:0 0 12px;color:#0f172a;font-size:clamp(2rem,4vw,3.35rem);line-height:1.05;letter-spacing:-.055em;font-weight:1000;}
    .support-hero p{max-width:760px;margin:0 auto;color:#526784;line-height:1.75;font-size:1.05rem;}

    .support-alert-wrap{
        max-width:1080px;
        margin:0 auto 20px;
    }

    .support-alert-wrap .alert{
        margin:0;
        border-radius:18px;
        padding:16px 18px;
        font-weight:900;
        line-height:1.55;
    }

    /* Success message */
    .support-alert-wrap .alert.success{
        background:rgba(34,197,94,.10) !important;
        border:1px solid rgba(34,197,94,.25) !important;
        color:#166534 !important;
    }

    /* Error / failed validation message */
    .support-alert-wrap .alert.error{
        background:rgba(231,76,60,.10) !important;
        border:1px solid rgba(231,76,60,.28) !important;
        color:#991b1b !important;
    }

    .support-grid{max-width:1080px;margin:0 auto;display:grid;grid-template-columns:minmax(0,1.1fr) minmax(320px,.9fr);gap:20px;align-items:start;}

    
    .support-card{background:#fff;border:1px solid rgba(191,219,254,.88);border-radius:26px;padding:24px;box-shadow:0 14px 36px rgba(15,23,42,.05);}
    .support-card h2{margin:0 0 12px;color:#0f172a;font-size:1.35rem;letter-spacing:-.035em;}
    .support-card p{color:#526784;line-height:1.75;margin:0 0 14px;}
    .support-form{display:grid;gap:14px;margin-top:18px;}
    .support-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;}
    .form-group label{display:block;margin-bottom:7px;color:#0f172a;font-weight:900;}
    .form-control{width:100%;box-sizing:border-box;border:1px solid #dbeafe;background:#f8fbff;border-radius:16px;padding:13px 14px;color:#0f172a;outline:none;font:inherit;}
    .form-control:focus{border-color:rgba(30,102,245,.45);box-shadow:0 0 0 4px rgba(30,102,245,.08);}
    textarea.form-control{min-height:170px;resize:vertical;line-height:1.6;}
    .support-submit-btn{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:999px;background:#1E66F5;color:#fff;padding:14px 20px;font-weight:950;cursor:pointer;box-shadow:0 14px 28px rgba(30,102,245,.18);}
    .support-submit-btn:hover{transform:translateY(-1px);}
    .support-category-list{display:grid;gap:12px;margin-top:18px;}
    .support-category{display:flex;gap:12px;padding:14px;border-radius:18px;background:#f8fbff;border:1px solid #dbeafe;}
    .support-category-icon{width:42px;height:42px;min-width:42px;border-radius:16px;display:grid;place-items:center;background:rgba(30,102,245,.10);font-size:1.2rem;}
    .support-category strong{display:block;color:#0f172a;margin-bottom:4px;font-weight:950;}
    .support-category span{color:#64748b;line-height:1.55;font-weight:750;font-size:.94rem;}
    .support-actions{display:grid;gap:12px;margin-top:18px;}
    .support-btn{display:flex;align-items:center;justify-content:center;padding:14px 16px;border-radius:18px;background:#1E66F5;color:#fff;text-decoration:none;font-weight:950;text-align:center;}
    .support-btn.secondary{background:#f8fbff;color:#1E66F5;border:1px solid #dbeafe;}
    .support-note{margin-top:18px;padding:16px;border-radius:20px;background:#fff7ed;border:1px solid rgba(231,76,60,.18);color:#7c2d12;line-height:1.65;font-weight:800;}
    .future-box{margin-top:18px;padding:16px;border-radius:20px;background:linear-gradient(135deg,rgba(30,102,245,.08),rgba(231,76,60,.05));border:1px solid rgba(30,102,245,.14);}
    .future-box strong{display:block;color:#0f172a;margin-bottom:6px;}
    .future-box span{display:block;color:#526784;line-height:1.65;}
    @media(max-width:920px){.support-grid{grid-template-columns:1fr;}}
    @media(max-width:640px){.support-page{padding:24px 0 50px;}.support-hero,.support-card{padding:22px;border-radius:24px;}.support-form-grid{grid-template-columns:1fr;}.support-category{align-items:flex-start;}.support-submit-btn{width:100%;}}

    
</style>

<main class="support-page">
    <div class="container">

        <section class="support-hero">
            <span class="support-kicker">Support</span>
            <h1>Contact Jobulance Support</h1>
            <p>
                Submit a support ticket for account access, payments, withdrawals, partnership, jobs, surveys,
                CPA offers, country change, or technical issues.
            </p>
        </section>

        <div class="support-alert-wrap">
        <div class="support-alert-wrap">
            <?php if ($notice): ?>
                <div class="alert success"><?= safe($notice) ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert error"><?= safe($error) ?></div>
            <?php endif; ?>
        </div>
        </div>

        <div class="support-grid">

            <section class="support-card">
                <h2>Submit a support ticket</h2>
                <p>
                    Please give clear details. If your issue is about payment, withdrawal, or country change,
                    include the relevant date, amount, country, or transaction reference where available.
                </p>

                <form method="post" class="support-form">

                    <div class="support-form-grid">
                        <div class="form-group">
                            <label>Full name</label>
                            <input type="text" name="full_name" class="form-control" value="<?= safe($form['full_name']) ?>" maxlength="150" required>
                        </div>

                        <div class="form-group">
                            <label>Email address</label>
                            <input type="email" name="email" class="form-control" value="<?= safe($form['email']) ?>" maxlength="190" required>
                        </div>
                    </div>

                    <div class="support-form-grid">
                        <div class="form-group">
                            <label>Category</label>
                            <select name="category" class="form-control" required>
                                <?php foreach ($categories as $categoryKey => $categoryLabel): ?>
                                    <option value="<?= safe($categoryKey) ?>" <?= $form['category'] === $categoryKey ? 'selected' : '' ?>>
                                        <?= safe($categoryLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Subject</label>
                            <input type="text" name="subject" class="form-control" value="<?= safe($form['subject']) ?>" maxlength="190" placeholder="Example: Withdrawal pending" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Message</label>
                        <textarea name="message" class="form-control" placeholder="Describe the issue clearly..." required><?= safe($form['message']) ?></textarea>
                    </div>

                    <button type="submit" class="support-submit-btn">Submit Ticket</button>
                </form>
            </section>

            <aside class="support-card">
                <h2>Before contacting us</h2>
                <p>
                    Many common questions are already answered in the FAQ. Please check it first before sending a ticket.
                </p>

                <div class="support-actions">
                    <a href="<?= safe(publicUrl('faq.php')) ?>" class="support-btn">Read FAQ</a>

                    <?php if (isLoggedIn()): ?>
                        <a href="<?= safe(publicUrl('dashboard.php')) ?>" class="support-btn secondary">Go to Dashboard</a>
                    <?php else: ?>
                        <a href="<?= safe(publicUrl('login.php')) ?>" class="support-btn secondary">Login to Account</a>
                    <?php endif; ?>

                    <a href="<?= safe(publicUrl('privacy-policy.php')) ?>" class="support-btn secondary">Privacy Policy</a>
                </div>

                <div class="support-note">
                    For account-sensitive issues like withdrawals, country change, payment disputes, or identity verification,
                    use the same email connected to your Jobulance account.
                </div>

                <div class="future-box">
                    <strong>Support categories</strong>
                    <span>
                        Account access, Pro payment, withdrawal, partnership, referrals, jobs, surveys, CPA offers,
                        country change/KYC, and technical issues.
                    </span>
                </div>

                <?php if ($createdTicketId > 0): ?>
                    <div class="future-box">
                        <strong>Your ticket was received</strong>
                        <span>Ticket #<?= (int)$createdTicketId ?> has been submitted. Support will review it from the admin area.</span>
                    </div>
                <?php endif; ?>
            </aside>

        </div>

        <section class="support-card" style="max-width:1080px;margin:20px auto 0;">
            <h2>Common support areas</h2>

            <div class="support-category-list">

                <div class="support-category">
                    <div class="support-category-icon">🔐</div>
                    <div>
                        <strong>Account access</strong>
                        <span>Login issues, email verification, password reset, Google login, and account security.</span>
                    </div>
                </div>

                <div class="support-category">
                    <div class="support-category-icon">🚀</div>
                    <div>
                        <strong>Payment / Pro membership</strong>
                        <span>Payment confirmation, Pro activation, renewal, failed payment, duplicate payment, or plan questions.</span>
                    </div>
                </div>

                <div class="support-category">
                    <div class="support-category-icon">💳</div>
                    <div>
                        <strong>Withdrawals</strong>
                        <span>Withdrawal requests, payout method, pending payment, rejected withdrawal, or balance questions.</span>
                    </div>
                </div>

                <div class="support-category">
                    <div class="support-category-icon">🤝</div>
                    <div>
                        <strong>Partnership / referrals</strong>
                        <span>Referral links, commissions, partnership activation, promotional materials, and downline questions.</span>
                    </div>
                </div>

                <div class="support-category">
                    <div class="support-category-icon">🎯</div>
                    <div>
                        <strong>Jobs, surveys, and CPA offers</strong>
                        <span>Questions about job access, survey participation, CPA tasks, offer approval, or task tracking.</span>
                    </div>
                </div>

                <div class="support-category">
                    <div class="support-category-icon">🌍</div>
                    <div>
                        <strong>Country change / KYC</strong>
                        <span>If your country is locked and you relocated, support may require verification before changing it.</span>
                    </div>
                </div>

            </div>
        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
