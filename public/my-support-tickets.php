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

$pageTitle = 'My Support Tickets';
$extraCss = [];

$userId = (int)$user['id'];
$userEmail = strtolower(trim((string)($user['email'] ?? '')));

$statusLabels = [
    'open' => 'Open',
    'in_review' => 'In Review',
    'resolved' => 'Resolved',
    'closed' => 'Closed'
];

$priorityLabels = [
    'normal' => 'Normal',
    'high' => 'High',
    'urgent' => 'Urgent'
];

$categoryLabels = [
    'account' => 'Account access',
    'payment' => 'Payment / Pro membership',
    'withdrawal' => 'Withdrawals',
    'partnership' => 'Partnership / referrals',
    'opportunities' => 'Jobs, surveys, and CPA offers',
    'country_kyc' => 'Country change / KYC',
    'technical' => 'Technical issue',
    'general' => 'General support'
];

$tickets = [];

try {
    $stmt = $pdo->prepare("
        SELECT *
        FROM support_tickets
        WHERE user_id = ?
        OR LOWER(email) = ?
        ORDER BY created_at DESC, id DESC
        LIMIT 100
    ");
    $stmt->execute([$userId, $userEmail]);
    $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('My support tickets fetch error: ' . $e->getMessage());
}

function myTicketStatusLabel(string $status, array $labels): string
{
    return $labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function myTicketPriorityLabel(string $priority, array $labels): string
{
    return $labels[$priority] ?? ucfirst(str_replace('_', ' ', $priority));
}

function myTicketCategoryLabel(string $category, array $labels): string
{
    return $labels[$category] ?? ucwords(str_replace('_', ' ', $category));
}
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .my-support-page{padding:42px 0 70px;background:linear-gradient(180deg,#f8fbff 0%,#ffffff 100%);}
    .my-support-hero{padding:34px;border-radius:30px;background:radial-gradient(circle at 10% 0%, rgba(30,102,245,.14), transparent 30%),radial-gradient(circle at 90% 10%, rgba(231,76,60,.10), transparent 32%),#fff;border:1px solid rgba(191,219,254,.9);box-shadow:0 20px 55px rgba(15,23,42,.07);margin-bottom:24px;}
    .my-support-hero h1{margin:0 0 12px;color:#0f172a;font-size:clamp(2rem,4vw,3.35rem);line-height:1.05;letter-spacing:-.055em;font-weight:1000;}
    .my-support-hero p{margin:0;max-width:760px;color:#526784;line-height:1.75;font-size:1.05rem;}
    .my-support-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:20px;}
    .my-support-btn{display:inline-flex;align-items:center;justify-content:center;padding:12px 18px;border-radius:999px;text-decoration:none;font-weight:950;background:#1E66F5;color:#fff;}
    .my-support-btn.secondary{background:#fff;color:#1E66F5;border:1px solid #dbeafe;}
    .ticket-list{display:grid;gap:16px;}
    .ticket-card{background:#fff;border:1px solid rgba(191,219,254,.9);border-radius:26px;overflow:hidden;box-shadow:0 16px 42px rgba(15,23,42,.055);}
    .ticket-card-top{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:14px;align-items:start;padding:20px;background:#f8fbff;border-bottom:1px solid #dbeafe;}
    .ticket-card h2{margin:0 0 8px;color:#0f172a;font-size:1.18rem;letter-spacing:-.03em;line-height:1.35;}
    .ticket-meta{color:#64748b;line-height:1.55;font-weight:800;font-size:.94rem;}
    .ticket-badges{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;}
    .ticket-badge{display:inline-flex;align-items:center;padding:7px 11px;border-radius:999px;font-size:.78rem;font-weight:950;background:rgba(30,102,245,.10);color:#1E66F5;white-space:nowrap;}
    .ticket-badge.open{background:rgba(231,76,60,.10);color:#991b1b;}
    .ticket-badge.in_review{background:rgba(245,158,11,.14);color:#92400e;}
    .ticket-badge.resolved{background:rgba(34,197,94,.12);color:#166534;}
    .ticket-badge.closed{background:#f1f5f9;color:#475569;}
    .ticket-badge.high,.ticket-badge.urgent{background:#fff7ed;color:#9a3412;}
    .ticket-card-body{padding:20px;display:grid;gap:16px;}
    .ticket-message{padding:16px;border-radius:18px;background:#fff;border:1px solid #e5eefc;color:#526784;line-height:1.75;white-space:pre-line;}
    .admin-note-box{padding:16px;border-radius:18px;background:linear-gradient(135deg,rgba(30,102,245,.08),rgba(231,76,60,.04));border:1px solid rgba(30,102,245,.14);}
    .admin-note-box strong{display:block;color:#0f172a;margin-bottom:8px;}
    .admin-note-box span{display:block;color:#526784;line-height:1.7;white-space:pre-line;}
    .ticket-info-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;}
    .ticket-info-grid div{padding:13px;border-radius:16px;background:#f8fbff;border:1px solid #dbeafe;}
    .ticket-info-grid span{display:block;color:#64748b;font-weight:900;font-size:.8rem;text-transform:uppercase;margin-bottom:5px;}
    .ticket-info-grid strong{display:block;color:#0f172a;overflow-wrap:anywhere;}
    .empty-card{background:#fff;border:1px dashed #dbeafe;border-radius:26px;padding:28px;text-align:center;box-shadow:0 16px 42px rgba(15,23,42,.045);}
    .empty-card h2{margin:0 0 10px;color:#0f172a;letter-spacing:-.035em;}
    .empty-card p{margin:0 auto 18px;max-width:640px;color:#526784;line-height:1.7;}
    @media(max-width:720px){.my-support-page{padding:24px 0 50px;}.my-support-hero,.ticket-card-top,.ticket-card-body,.empty-card{padding:22px;border-radius:24px;}.ticket-card-top,.ticket-info-grid{grid-template-columns:1fr;}.ticket-badges{justify-content:flex-start;}.my-support-actions{display:grid;}.my-support-btn{width:100%;}}
</style>

<main class="my-support-page">
    <div class="container">

        <section class="my-support-hero">
            <h1>My Support Tickets</h1>
            <p>
                Track the support requests you have submitted to Jobulance. You can see ticket status,
                priority, admin notes, and whether a request has been resolved or closed.
            </p>

            <div class="my-support-actions">
                <a href="<?= safe(publicUrl('contact.php')) ?>" class="my-support-btn">Submit New Ticket</a>
                <a href="<?= safe(publicUrl('faq.php')) ?>" class="my-support-btn secondary">Read FAQ</a>
                <a href="<?= safe(publicUrl('dashboard.php')) ?>" class="my-support-btn secondary">Back to Dashboard</a>
            </div>
        </section>

        <?php if (!$tickets): ?>
            <div class="empty-card">
                <h2>No support tickets yet</h2>
                <p>
                    You have not submitted any support request yet. If you need help with your account,
                    Pro payment, withdrawals, partnership, jobs, surveys, CPA offers, or country change,
                    you can submit a new ticket.
                </p>

                <a href="<?= safe(publicUrl('contact.php')) ?>" class="my-support-btn">Contact Support</a>
            </div>
        <?php endif; ?>

        <?php if ($tickets): ?>
            <section class="ticket-list">
                <?php foreach ($tickets as $ticket): ?>
                    <?php
                        $ticketStatus = (string)($ticket['status'] ?? 'open');
                        $ticketPriority = (string)($ticket['priority'] ?? 'normal');
                        $ticketCategory = (string)($ticket['category'] ?? 'general');
                    ?>

                    <article class="ticket-card">
                        <div class="ticket-card-top">
                            <div>
                                <h2>#<?= (int)$ticket['id'] ?> — <?= safe($ticket['subject']) ?></h2>
                                <div class="ticket-meta">
                                    <?= safe(myTicketCategoryLabel($ticketCategory, $categoryLabels)) ?>
                                    • Submitted <?= safe(timeAgo($ticket['created_at'])) ?>
                                </div>
                            </div>

                            <div class="ticket-badges">
                                <span class="ticket-badge <?= safe($ticketStatus) ?>">
                                    <?= safe(myTicketStatusLabel($ticketStatus, $statusLabels)) ?>
                                </span>

                                <span class="ticket-badge <?= safe($ticketPriority) ?>">
                                    <?= safe(myTicketPriorityLabel($ticketPriority, $priorityLabels)) ?>
                                </span>
                            </div>
                        </div>

                        <div class="ticket-card-body">
                            <div class="ticket-message"><?= safe($ticket['message']) ?></div>

                            <?php if (!empty($ticket['admin_note'])): ?>
                                <div class="admin-note-box">
                                    <strong>Support note</strong>
                                    <span><?= safe($ticket['admin_note']) ?></span>
                                </div>
                            <?php endif; ?>

                            <div class="ticket-info-grid">
                                <div>
                                    <span>Status</span>
                                    <strong><?= safe(myTicketStatusLabel($ticketStatus, $statusLabels)) ?></strong>
                                </div>

                                <div>
                                    <span>Created</span>
                                    <strong><?= safe(date('M j, Y g:i A', strtotime($ticket['created_at']))) ?></strong>
                                </div>

                                <div>
                                    <span>Resolved</span>
                                    <strong>
                                        <?= !empty($ticket['resolved_at']) ? safe(date('M j, Y g:i A', strtotime($ticket['resolved_at']))) : 'Not resolved yet' ?>
                                    </strong>
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
