<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';
require_once __DIR__ . '/../app/helpers/mail.php';

requireLogin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

if ((int)($user['is_admin'] ?? 0) !== 1) {
    redirect('dashboard.php');
}

$pdo = getJobulanceDB();

$pageTitle = 'Support Tickets';
$extraCss = [];

$error = '';
$success = '';

$allowedStatuses = [
    'open' => 'Open',
    'in_review' => 'In Review',
    'resolved' => 'Resolved',
    'closed' => 'Closed'
];

$allowedPriorities = [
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

function adminSupportCleanNote(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\r\n|\r|\n/", "\n", $value);

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, 5000);
    }

    return substr($value, 0, 5000);
}

function adminSupportCategoryLabel(string $category, array $labels): string
{
    return $labels[$category] ?? ucwords(str_replace('_', ' ', $category));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'update_ticket') {
            $ticketId = (int)($_POST['ticket_id'] ?? 0);
            $status = trim((string)($_POST['status'] ?? 'open'));
            $priority = trim((string)($_POST['priority'] ?? 'normal'));
            $adminNote = adminSupportCleanNote((string)($_POST['admin_note'] ?? ''));

            if ($ticketId <= 0) {
                $error = 'Invalid support ticket.';
            } elseif (!array_key_exists($status, $allowedStatuses)) {
                $error = 'Invalid ticket status.';
            } elseif (!array_key_exists($priority, $allowedPriorities)) {
                $error = 'Invalid ticket priority.';
            } else {
                $resolvedAtSql = in_array($status, ['resolved', 'closed'], true)
                    ? 'resolved_at = COALESCE(resolved_at, NOW()),'
                    : 'resolved_at = NULL,';

                $stmt = $pdo->prepare("
                    UPDATE support_tickets
                    SET
                        status = ?,
                        priority = ?,
                        admin_note = ?,
                        {$resolvedAtSql}
                        updated_at = NOW()
                    WHERE id = ?
                    LIMIT 1
                ");

            $stmt->execute([
                $status,
                $priority,
                $adminNote,
                $ticketId
            ]);

            $emailStmt = $pdo->prepare("
                SELECT *
                FROM support_tickets
                WHERE id = ?
                LIMIT 1
            ");
            $emailStmt->execute([$ticketId]);
            $updatedTicket = $emailStmt->fetch(PDO::FETCH_ASSOC);

            $emailSent = false;

            if ($updatedTicket && function_exists('sendSupportTicketStatusUpdateEmail')) {
                $emailSent = sendSupportTicketStatusUpdateEmail($updatedTicket);
            }

            $success = 'Support ticket updated successfully.';

            if (!$emailSent) {
                error_log('Support ticket update email failed or skipped for ticket #' . $ticketId);
            }
            }
        }

        if ($action === 'delete_ticket') {
            $ticketId = (int)($_POST['ticket_id'] ?? 0);

            if ($ticketId <= 0) {
                $error = 'Invalid support ticket.';
            } else {
                $stmt = $pdo->prepare("
                    DELETE FROM support_tickets
                    WHERE id = ?
                    LIMIT 1
                ");
                $stmt->execute([$ticketId]);

                $success = 'Support ticket deleted successfully.';
            }
        }
    } catch (Throwable $e) {
        error_log('Admin support ticket action error: ' . $e->getMessage());
        $error = 'Action could not be completed. Please try again.';
    }
}

$statusFilter = trim((string)($_GET['status'] ?? ''));
$categoryFilter = trim((string)($_GET['category'] ?? ''));
$priorityFilter = trim((string)($_GET['priority'] ?? ''));
$search = trim((string)($_GET['q'] ?? ''));

$where = [];
$params = [];

if ($statusFilter !== '' && array_key_exists($statusFilter, $allowedStatuses)) {
    $where[] = 'support_tickets.status = ?';
    $params[] = $statusFilter;
}

if ($categoryFilter !== '' && array_key_exists($categoryFilter, $categoryLabels)) {
    $where[] = 'support_tickets.category = ?';
    $params[] = $categoryFilter;
}

if ($priorityFilter !== '' && array_key_exists($priorityFilter, $allowedPriorities)) {
    $where[] = 'support_tickets.priority = ?';
    $params[] = $priorityFilter;
}

if ($search !== '') {
    $where[] = '(
        support_tickets.full_name LIKE ?
        OR support_tickets.email LIKE ?
        OR support_tickets.subject LIKE ?
        OR support_tickets.message LIKE ?
        OR support_tickets.admin_note LIKE ?
    )';

    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$tickets = [];
$ticketStats = [
    'open' => 0,
    'in_review' => 0,
    'resolved' => 0,
    'closed' => 0,
    'total' => 0
];

try {
    $statsStmt = $pdo->query("
        SELECT status, COUNT(*) AS total
        FROM support_tickets
        GROUP BY status
    ");

    foreach ($statsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $statusKey = (string)$row['status'];

        if (isset($ticketStats[$statusKey])) {
            $ticketStats[$statusKey] = (int)$row['total'];
        }

        $ticketStats['total'] += (int)$row['total'];
    }
} catch (Throwable $e) {
    error_log('Admin support ticket stats error: ' . $e->getMessage());
}

try {
    $sql = "
        SELECT
            support_tickets.*,
            users.full_name AS account_full_name,
            users.email AS account_email,
            users.country AS account_country,
            users.is_pro AS account_is_pro
        FROM support_tickets
        LEFT JOIN users ON users.id = support_tickets.user_id
        {$whereSql}
        ORDER BY
            CASE support_tickets.priority
                WHEN 'urgent' THEN 1
                WHEN 'high' THEN 2
                ELSE 3
            END ASC,
            CASE support_tickets.status
                WHEN 'open' THEN 1
                WHEN 'in_review' THEN 2
                WHEN 'resolved' THEN 3
                ELSE 4
            END ASC,
            support_tickets.created_at DESC
        LIMIT 200
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Admin support tickets fetch error: ' . $e->getMessage());
    $error = 'Support tickets could not be loaded.';
}
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .admin-support-page{padding:34px 0 70px;background:linear-gradient(180deg,#f8fbff 0%,#ffffff 100%);}
    .support-admin-hero{padding:30px;border-radius:30px;background:#fff;border:1px solid rgba(191,219,254,.9);box-shadow:0 20px 50px rgba(15,23,42,.07);margin-bottom:24px;}
    .support-admin-hero h1{margin:0 0 10px;color:#0f172a;font-size:clamp(2rem,4vw,3.2rem);letter-spacing:-.055em;line-height:1.05;}
    .support-admin-hero p{margin:0;color:#526784;line-height:1.7;max-width:820px;}
    .ticket-stat-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:14px;margin-top:22px;}
    .ticket-stat-card{padding:16px;border-radius:20px;background:#f8fbff;border:1px solid #dbeafe;}
    .ticket-stat-card span{display:block;color:#64748b;font-weight:900;margin-bottom:8px;}
    .ticket-stat-card strong{display:block;color:#0f172a;font-size:1.55rem;font-weight:1000;}
    .admin-support-card{background:#fff;border:1px solid rgba(191,219,254,.9);border-radius:26px;padding:24px;box-shadow:0 16px 42px rgba(15,23,42,.055);margin-bottom:22px;}
    .admin-support-card h2{margin:0 0 14px;color:#0f172a;font-size:1.35rem;letter-spacing:-.035em;}
    .ticket-filter-form{display:grid;grid-template-columns:1.3fr repeat(3,minmax(150px,.7fr)) auto;gap:12px;align-items:end;}
    .form-group label{display:block;margin-bottom:7px;color:#0f172a;font-weight:900;}
    .form-control{width:100%;box-sizing:border-box;border:1px solid #dbeafe;background:#f8fbff;border-radius:16px;padding:12px 13px;color:#0f172a;outline:none;font:inherit;}
    textarea.form-control{min-height:120px;resize:vertical;line-height:1.6;}
    .admin-btn{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:999px;background:#1E66F5;color:#fff;padding:12px 18px;font-weight:950;cursor:pointer;text-decoration:none;white-space:nowrap;}
    .admin-btn.danger{background:#E74C3C;}
    .admin-btn.light{background:#f8fbff;color:#1E66F5;border:1px solid #dbeafe;}
    .ticket-list{display:grid;gap:16px;}
    .ticket-item{border:1px solid #dbeafe;border-radius:24px;background:#fff;overflow:hidden;box-shadow:0 14px 32px rgba(15,23,42,.045);}
    .ticket-top{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:14px;padding:18px;background:#f8fbff;border-bottom:1px solid #dbeafe;}
    .ticket-title-row{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:8px;}
    .ticket-title-row strong{color:#0f172a;font-size:1.08rem;line-height:1.35;}
    .ticket-meta{color:#64748b;line-height:1.55;font-weight:750;font-size:.94rem;}
    .ticket-badges{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;}
    .ticket-badge{display:inline-flex;align-items:center;padding:7px 11px;border-radius:999px;background:rgba(30,102,245,.10);color:#1E66F5;font-weight:950;font-size:.78rem;white-space:nowrap;}
    .ticket-badge.open{background:rgba(231,76,60,.10);color:#991b1b;}
    .ticket-badge.in_review{background:rgba(245,158,11,.14);color:#92400e;}
    .ticket-badge.resolved{background:rgba(34,197,94,.12);color:#166534;}
    .ticket-badge.closed{background:#f1f5f9;color:#475569;}
    .ticket-badge.urgent{background:#fee2e2;color:#991b1b;}
    .ticket-badge.high{background:#fff7ed;color:#9a3412;}
    .ticket-body{padding:18px;display:grid;gap:16px;}
    .ticket-message{padding:16px;border-radius:18px;background:#fff;border:1px solid #e5eefc;color:#526784;line-height:1.75;white-space:pre-line;}
    .ticket-account-box{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;}
    .ticket-account-box div{padding:13px;border-radius:16px;background:#f8fbff;border:1px solid #dbeafe;}
    .ticket-account-box span{display:block;color:#64748b;font-weight:900;font-size:.82rem;text-transform:uppercase;margin-bottom:4px;}
    .ticket-account-box strong{display:block;color:#0f172a;overflow-wrap:anywhere;}
    .ticket-edit-form{display:grid;gap:14px;padding-top:14px;border-top:1px solid #e5eefc;}
    .ticket-edit-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;}
    .ticket-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center;}
    .delete-form{display:inline;}
    .empty-card{padding:24px;border-radius:24px;background:#fff;border:1px dashed #dbeafe;text-align:center;color:#64748b;line-height:1.65;font-weight:850;}
    @media(max-width:1100px){.ticket-stat-grid{grid-template-columns:repeat(3,minmax(0,1fr));}.ticket-filter-form{grid-template-columns:1fr 1fr;}}
    @media(max-width:720px){.admin-support-page{padding:24px 0 50px;}.support-admin-hero,.admin-support-card{padding:20px;border-radius:24px;}.ticket-stat-grid,.ticket-filter-form,.ticket-top,.ticket-account-box,.ticket-edit-grid{grid-template-columns:1fr;}.ticket-badges{justify-content:flex-start;}.admin-btn{width:100%;}.ticket-actions{display:grid;}}
</style>

<main class="admin-support-page">
    <div class="container">

        <section class="support-admin-hero">
            <h1>Support Tickets</h1>
            <p>
                Review support requests submitted from the Contact page. Update ticket status, priority, and internal admin notes.
            </p>

            <div class="ticket-stat-grid">
                <div class="ticket-stat-card"><span>Total</span><strong><?= number_format($ticketStats['total']) ?></strong></div>
                <div class="ticket-stat-card"><span>Open</span><strong><?= number_format($ticketStats['open']) ?></strong></div>
                <div class="ticket-stat-card"><span>In Review</span><strong><?= number_format($ticketStats['in_review']) ?></strong></div>
                <div class="ticket-stat-card"><span>Resolved</span><strong><?= number_format($ticketStats['resolved']) ?></strong></div>
                <div class="ticket-stat-card"><span>Closed</span><strong><?= number_format($ticketStats['closed']) ?></strong></div>
            </div>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <section class="admin-support-card">
            <h2>Filter Tickets</h2>

            <form method="get" class="ticket-filter-form">
                <div class="form-group">
                    <label>Search</label>
                    <input type="search" name="q" class="form-control" value="<?= safe($search) ?>" placeholder="Search name, email, subject, message...">
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select name="status" class="form-control">
                        <option value="">All statuses</option>
                        <?php foreach ($allowedStatuses as $key => $label): ?>
                            <option value="<?= safe($key) ?>" <?= $statusFilter === $key ? 'selected' : '' ?>>
                                <?= safe($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Category</label>
                    <select name="category" class="form-control">
                        <option value="">All categories</option>
                        <?php foreach ($categoryLabels as $key => $label): ?>
                            <option value="<?= safe($key) ?>" <?= $categoryFilter === $key ? 'selected' : '' ?>>
                                <?= safe($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Priority</label>
                    <select name="priority" class="form-control">
                        <option value="">All priorities</option>
                        <?php foreach ($allowedPriorities as $key => $label): ?>
                            <option value="<?= safe($key) ?>" <?= $priorityFilter === $key ? 'selected' : '' ?>>
                                <?= safe($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="admin-btn">Filter</button>
            </form>
        </section>

        <section class="admin-support-card">
            <h2>Tickets</h2>

            <?php if (!$tickets): ?>
                <div class="empty-card">No support tickets found for the selected filters.</div>
            <?php endif; ?>

            <div class="ticket-list">
                <?php foreach ($tickets as $ticket): ?>
                    <?php
                        $ticketStatus = (string)($ticket['status'] ?? 'open');
                        $ticketPriority = (string)($ticket['priority'] ?? 'normal');
                        $ticketCategory = (string)($ticket['category'] ?? 'general');
                    ?>

                    <article class="ticket-item">
                        <div class="ticket-top">
                            <div>
                                <div class="ticket-title-row">
                                    <strong>#<?= (int)$ticket['id'] ?> — <?= safe($ticket['subject']) ?></strong>
                                </div>

                                <div class="ticket-meta">
                                    Submitted by <?= safe($ticket['full_name']) ?>
                                    &lt;<?= safe($ticket['email']) ?>&gt;
                                    • <?= safe(adminSupportCategoryLabel($ticketCategory, $categoryLabels)) ?>
                                    • <?= safe(timeAgo($ticket['created_at'])) ?>
                                </div>
                            </div>

                            <div class="ticket-badges">
                                <span class="ticket-badge <?= safe($ticketStatus) ?>">
                                    <?= safe($allowedStatuses[$ticketStatus] ?? ucfirst($ticketStatus)) ?>
                                </span>

                                <span class="ticket-badge <?= safe($ticketPriority) ?>">
                                    <?= safe($allowedPriorities[$ticketPriority] ?? ucfirst($ticketPriority)) ?>
                                </span>
                            </div>
                        </div>

                        <div class="ticket-body">

                            <div class="ticket-message"><?= safe($ticket['message']) ?></div>

                            <div class="ticket-account-box">
                                <div>
                                    <span>Linked User ID</span>
                                    <strong><?= !empty($ticket['user_id']) ? (int)$ticket['user_id'] : 'Guest / not linked' ?></strong>
                                </div>

                                <div>
                                    <span>Account Name</span>
                                    <strong><?= safe($ticket['account_full_name'] ?: 'Not linked') ?></strong>
                                </div>

                                <div>
                                    <span>Account Email</span>
                                    <strong><?= safe($ticket['account_email'] ?: 'Not linked') ?></strong>
                                </div>

                                <div>
                                    <span>Country / Pro</span>
                                    <strong>
                                        <?= safe($ticket['account_country'] ?: 'Not set') ?>
                                        <?= !empty($ticket['account_is_pro']) ? '• Pro' : '' ?>
                                    </strong>
                                </div>

                                <div>
                                    <span>Created</span>
                                    <strong><?= safe(date('M j, Y g:i A', strtotime($ticket['created_at']))) ?></strong>
                                </div>

                                <div>
                                    <span>Resolved</span>
                                    <strong>
                                        <?= !empty($ticket['resolved_at']) ? safe(date('M j, Y g:i A', strtotime($ticket['resolved_at']))) : 'Not resolved' ?>
                                    </strong>
                                </div>
                            </div>

                            <form method="post" class="ticket-edit-form">
                                <input type="hidden" name="action" value="update_ticket">
                                <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">

                                <div class="ticket-edit-grid">
                                    <div class="form-group">
                                        <label>Status</label>
                                        <select name="status" class="form-control">
                                            <?php foreach ($allowedStatuses as $key => $label): ?>
                                                <option value="<?= safe($key) ?>" <?= $ticketStatus === $key ? 'selected' : '' ?>>
                                                    <?= safe($label) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label>Priority</label>
                                        <select name="priority" class="form-control">
                                            <?php foreach ($allowedPriorities as $key => $label): ?>
                                                <option value="<?= safe($key) ?>" <?= $ticketPriority === $key ? 'selected' : '' ?>>
                                                    <?= safe($label) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Admin Note</label>
                                    <textarea name="admin_note" class="form-control" placeholder="Internal note for this ticket..."><?= safe($ticket['admin_note'] ?? '') ?></textarea>
                                </div>

                                <div class="ticket-actions">
                                    <button type="submit" class="admin-btn">Save Ticket</button>

                                    <a href="<?= safe('mailto:' . $ticket['email'] . '?subject=' . rawurlencode('Re: Jobulance Support Ticket #' . (int)$ticket['id'] . ' - ' . $ticket['subject'])) ?>" class="admin-btn light">
                                        Reply by Email
                                    </a>
                                </div>
                            </form>

                            <form method="post" class="delete-form" onsubmit="return confirm('Delete this ticket permanently?');">
                                <input type="hidden" name="action" value="delete_ticket">
                                <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                                <button type="submit" class="admin-btn danger" style="margin-top:10px;">Delete Ticket</button>
                            </form>

                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
