<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

requireLogin();
requireAdmin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

$pdo = getJobulanceDB();

$pageTitle = 'Provider Postbacks';
$extraCss = [];

$success = '';
$error = '';

function postbackMoneyLabel($amount, string $currency = 'USD'): string
{
    $amount = (float)$amount;
    $currency = strtoupper(trim($currency ?: 'USD'));

    $symbols = [
        'USD' => '$',
        'NGN' => '₦',
        'GBP' => '£',
        'CAD' => 'C$',
        'GHS' => '₵',
        'KES' => 'KSh ',
        'ZAR' => 'R'
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

function postbackStatusLabel(string $status): string
{
    return match (strtolower(trim($status))) {
        'received' => 'Received',
        'processed' => 'Processed',
        'duplicate' => 'Duplicate',
        'rejected' => 'Rejected',
        'error' => 'Error',
        default => ucfirst($status ?: 'Received')
    };
}

function prettyPostbackPayload(?string $payload): string
{
    $payload = trim((string)$payload);

    if ($payload === '') {
        return 'No raw payload stored.';
    }

    $decoded = json_decode($payload, true);

    if (json_last_error() === JSON_ERROR_NONE) {
        return json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    return $payload;
}

function postbackPayloadValue(?string $payload, string $key, string $default = 'Not provided'): string
{
    $payload = trim((string)$payload);

    if ($payload === '') {
        return $default;
    }

    $decoded = json_decode($payload, true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        return $default;
    }

    if (isset($decoded['get'][$key]) && trim((string)$decoded['get'][$key]) !== '') {
        return trim((string)$decoded['get'][$key]);
    }

    if (isset($decoded['post'][$key]) && trim((string)$decoded['post'][$key]) !== '') {
        return trim((string)$decoded['post'][$key]);
    }

    return $default;
}

$statusFilter = strtolower(trim((string)($_GET['status'] ?? '')));
$providerFilter = strtolower(trim((string)($_GET['provider'] ?? '')));
$search = trim((string)($_GET['q'] ?? ''));

$allowedStatuses = ['received', 'processed', 'duplicate', 'rejected', 'error'];

$where = [];
$params = [];

if ($statusFilter !== '' && in_array($statusFilter, $allowedStatuses, true)) {
    $where[] = 'provider_postbacks.status = ?';
    $params[] = $statusFilter;
}

if ($providerFilter !== '') {
    $where[] = 'provider_postbacks.provider = ?';
    $params[] = $providerFilter;
}

if ($search !== '') {
    $where[] = '(
        provider_postbacks.event_id LIKE ?
        OR provider_postbacks.transaction_id LIKE ?
        OR provider_postbacks.raw_payload LIKE ?
        OR provider_postbacks.error_message LIKE ?
        OR CAST(provider_postbacks.user_id AS CHAR) LIKE ?
        OR CAST(provider_postbacks.participation_id AS CHAR) LIKE ?
    )';

    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stats = [
    'total' => 0,
    'received' => 0,
    'processed' => 0,
    'duplicate' => 0,
    'rejected' => 0,
    'error' => 0
];

$providers = [];
$postbacks = [];

try {
    $statsStmt = $pdo->query("SELECT status, COUNT(*) AS total FROM provider_postbacks GROUP BY status");

    foreach ($statsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $status = strtolower((string)($row['status'] ?? ''));
        $count = (int)($row['total'] ?? 0);

        if (array_key_exists($status, $stats)) {
            $stats[$status] = $count;
        }

        $stats['total'] += $count;
    }
} catch (Throwable $e) {
    error_log('Provider postback stats error: ' . $e->getMessage());
}

try {
    $providerStmt = $pdo->query("
        SELECT provider, COUNT(*) AS total
        FROM provider_postbacks
        GROUP BY provider
        ORDER BY provider ASC
    ");

    $providers = $providerStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Provider postback providers error: ' . $e->getMessage());
}

try {
    $sql = "
        SELECT
            provider_postbacks.*,
            users.full_name AS user_full_name,
            users.email AS user_email,
            users.country AS user_country,
            offer_participations.status AS participation_status,
            offer_participations.reward_amount AS participation_reward_amount,
            offer_participations.reward_currency AS participation_reward_currency
        FROM provider_postbacks
        LEFT JOIN users ON users.id = provider_postbacks.user_id
        LEFT JOIN offer_participations ON offer_participations.id = provider_postbacks.participation_id
        {$whereSql}
        ORDER BY provider_postbacks.received_at DESC, provider_postbacks.id DESC
        LIMIT 250
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $postbacks = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Provider postbacks fetch error: ' . $e->getMessage());
    $error = 'Provider postbacks could not be loaded.';
}

if (($_GET['processed'] ?? '') === '1') {
    $success = 'Provider postback processed successfully. User reward was credited.';
}

if (($_GET['error'] ?? '') === 'invalid_postback') {
    $error = 'Invalid provider postback selected.';
}

if (($_GET['error'] ?? '') === 'process_failed') {
    $error = 'Provider postback could not be processed. Open the postback error message for details.';
}
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .postback-page{padding:34px 0 70px;background:linear-gradient(180deg,#f8fbff 0%,#ffffff 100%);}
    .postback-hero{padding:30px;border-radius:30px;background:#fff;border:1px solid rgba(191,219,254,.9);box-shadow:0 20px 50px rgba(15,23,42,.07);margin-bottom:24px;}
    .postback-hero h1{margin:0 0 10px;color:#0f172a;font-size:clamp(2rem,4vw,3.2rem);letter-spacing:-.055em;line-height:1.05;}
    .postback-hero p{margin:0;color:#526784;line-height:1.7;max-width:860px;}
    .postback-stat-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px;margin-top:22px;}
    .postback-stat{display:block;padding:15px;border-radius:20px;background:#f8fbff;border:1px solid #dbeafe;text-decoration:none;color:inherit;transition:.2s ease;}
    .postback-stat:hover{transform:translateY(-2px);box-shadow:0 14px 30px rgba(15,23,42,.08);}
    .postback-stat span{display:block;color:#64748b;font-weight:900;margin-bottom:8px;font-size:.88rem;}
    .postback-stat strong{display:block;color:#0f172a;font-size:1.45rem;font-weight:1000;}
    .postback-card{background:#fff;border:1px solid rgba(191,219,254,.9);border-radius:26px;padding:24px;box-shadow:0 16px 42px rgba(15,23,42,.055);margin-bottom:22px;}
    .postback-card h2{margin:0 0 14px;color:#0f172a;font-size:1.35rem;letter-spacing:-.035em;}
    .postback-filter-form{display:grid;grid-template-columns:1.3fr repeat(2,minmax(160px,.7fr)) auto;gap:12px;align-items:end;}
    .form-group label{display:block;margin-bottom:7px;color:#0f172a;font-weight:900;}
    .form-control{width:100%;box-sizing:border-box;border:1px solid #dbeafe;background:#f8fbff;border-radius:16px;padding:12px 13px;color:#0f172a;outline:none;font:inherit;}
    .admin-btn{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:999px;background:#1E66F5;color:#fff;padding:12px 18px;font-weight:950;cursor:pointer;text-decoration:none;white-space:nowrap;}
    .admin-btn.light{background:#f8fbff;color:#1E66F5;border:1px solid #dbeafe;}
    .postback-list{display:grid;gap:16px;}
    .postback-item{border:1px solid #dbeafe;border-radius:24px;background:#fff;overflow:hidden;box-shadow:0 14px 32px rgba(15,23,42,.045);}
    .postback-top{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:14px;padding:18px;background:#f8fbff;border-bottom:1px solid #dbeafe;}
    .postback-title strong{display:block;color:#0f172a;font-size:1.08rem;margin-bottom:7px;line-height:1.35;}
    .postback-meta{color:#64748b;line-height:1.55;font-weight:750;font-size:.94rem;overflow-wrap:anywhere;}
    .postback-badges{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;}
    .postback-badge{display:inline-flex;align-items:center;padding:7px 11px;border-radius:999px;background:rgba(30,102,245,.10);color:#1E66F5;font-weight:950;font-size:.78rem;white-space:nowrap;}
    .postback-badge.received{background:rgba(245,158,11,.14);color:#92400e;}
    .postback-badge.processed{background:rgba(34,197,94,.12);color:#166534;}
    .postback-badge.duplicate{background:#f1f5f9;color:#475569;}
    .postback-badge.rejected,.postback-badge.error{background:rgba(231,76,60,.10);color:#991b1b;}
    .postback-body{padding:18px;display:grid;gap:16px;}
    .postback-info-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;}
    .postback-info-grid div{padding:13px;border-radius:16px;background:#f8fbff;border:1px solid #dbeafe;}
    .postback-info-grid span{display:block;color:#64748b;font-weight:900;font-size:.8rem;text-transform:uppercase;margin-bottom:5px;}
    .postback-info-grid strong{display:block;color:#0f172a;overflow-wrap:anywhere;}
    .payload-box{border-radius:18px;border:1px solid #e5eefc;background:#0f172a;color:#e5e7eb;padding:16px;overflow:auto;max-height:360px;font-size:.86rem;line-height:1.55;white-space:pre-wrap;}
    .error-box{padding:14px;border-radius:18px;background:rgba(231,76,60,.08);border:1px solid rgba(231,76,60,.18);color:#991b1b;line-height:1.55;font-weight:850;}

    .postback-cpx-box{padding:16px;border-radius:20px;background:linear-gradient(135deg,#f8fbff 0%,#eef6ff 100%);border:1px solid #bfdbfe;}
    .postback-cpx-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px;}
    .postback-cpx-head strong{color:#0f172a;font-size:1rem;font-weight:1000;}
    .postback-cpx-head span{display:inline-flex;padding:6px 10px;border-radius:999px;background:#fff;color:#1E66F5;font-weight:900;font-size:.78rem;border:1px solid #dbeafe;}

    .empty-card{padding:24px;border-radius:24px;background:#fff;border:1px dashed #dbeafe;text-align:center;color:#64748b;line-height:1.65;font-weight:850;}
    @media(max-width:1100px){.postback-stat-grid{grid-template-columns:repeat(3,minmax(0,1fr));}.postback-filter-form{grid-template-columns:1fr 1fr;}}
    @media(max-width:720px){.postback-page{padding:24px 0 50px;}.postback-hero,.postback-card{padding:20px;border-radius:24px;}.postback-stat-grid,.postback-filter-form,.postback-top,.postback-info-grid{grid-template-columns:1fr;}.postback-badges{justify-content:flex-start;}.admin-btn{width:100%;}}
</style>

<main class="postback-page">
    <div class="container">
        <section class="postback-hero">
            <h1>Provider Postbacks</h1>
            <p>Review callbacks received from survey and CPA providers. This page is for auditing provider confirmations before automatic crediting rules are enabled.</p>
            <div class="postback-stat-grid">
                <a href="<?= safe(publicUrl('admin-provider-postbacks.php')) ?>" class="postback-stat"><span>Total</span><strong><?= number_format($stats['total']) ?></strong></a>
                <a href="<?= safe(publicUrl('admin-provider-postbacks.php?status=received')) ?>" class="postback-stat"><span>Received</span><strong><?= number_format($stats['received']) ?></strong></a>
                <a href="<?= safe(publicUrl('admin-provider-postbacks.php?status=processed')) ?>" class="postback-stat"><span>Processed</span><strong><?= number_format($stats['processed']) ?></strong></a>
                <a href="<?= safe(publicUrl('admin-provider-postbacks.php?status=duplicate')) ?>" class="postback-stat"><span>Duplicate</span><strong><?= number_format($stats['duplicate']) ?></strong></a>
                <a href="<?= safe(publicUrl('admin-provider-postbacks.php?status=rejected')) ?>" class="postback-stat"><span>Rejected</span><strong><?= number_format($stats['rejected']) ?></strong></a>
                <a href="<?= safe(publicUrl('admin-provider-postbacks.php?status=error')) ?>" class="postback-stat"><span>Error</span><strong><?= number_format($stats['error']) ?></strong></a>
            </div>
        </section>

        <?php if ($success): ?><div class="alert success"><?= safe($success) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert error"><?= safe($error) ?></div><?php endif; ?>

        <section class="postback-card">
            <h2>Filter Postbacks</h2>
            <form method="get" class="postback-filter-form">
                <div class="form-group">
                    <label>Search</label>
                    <input type="search" name="q" class="form-control" value="<?= safe($search) ?>" placeholder="Event ID, transaction ID, user ID, raw payload...">
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status" class="form-control">
                        <option value="">All statuses</option>
                        <?php foreach ($allowedStatuses as $status): ?>
                            <option value="<?= safe($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= safe(postbackStatusLabel($status)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Provider</label>
                    <select name="provider" class="form-control">
                        <option value="">All providers</option>
                        <?php foreach ($providers as $providerRow): ?>
                            <?php $providerName = (string)($providerRow['provider'] ?? ''); ?>
                            <option value="<?= safe($providerName) ?>" <?= $providerFilter === $providerName ? 'selected' : '' ?>><?= safe($providerName) ?> (<?= number_format((int)($providerRow['total'] ?? 0)) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="admin-btn">Filter</button>
                <?php if ($search !== '' || $statusFilter !== '' || $providerFilter !== ''): ?>
                    <a href="<?= safe(publicUrl('admin-provider-postbacks.php')) ?>" class="admin-btn light">Reset</a>
                <?php endif; ?>
            </form>
        </section>

        <section class="postback-card">
            <h2>Postback Log</h2>
            <?php if (!$postbacks): ?><div class="empty-card">No provider postbacks found for the selected filters.</div><?php endif; ?>
            <div class="postback-list">
                <?php foreach ($postbacks as $postback): ?>
                    <?php
                        $status = strtolower((string)($postback['status'] ?? 'received'));
                        $provider = strtolower((string)($postback['provider'] ?? 'unknown'));
                        $offerType = strtolower((string)($postback['offer_type'] ?? 'unknown'));

                        $isCpxPostback = ($provider === 'cpx');

                        $cpxStatus = postbackPayloadValue($postback['raw_payload'] ?? '', 'status');
                        $cpxType = postbackPayloadValue($postback['raw_payload'] ?? '', 'type');
                        $cpxClickedIp = postbackPayloadValue($postback['raw_payload'] ?? '', 'ip_click');
                        $cpxHash = postbackPayloadValue($postback['raw_payload'] ?? '', 'hash');
                        $cpxProviderOfferId = postbackPayloadValue($postback['raw_payload'] ?? '', 'provider_offer_id');

                        $cpxStatusMeaning = match ($cpxStatus) {
                            '1' => 'Completed',
                            '2' => 'Cancelled / Reversed',
                            default => 'Unknown / Not provided'
                        };
                    ?>
                    <article class="postback-item">
                        <div class="postback-top">
                            <div class="postback-title">
                                <strong>#<?= (int)$postback['id'] ?> — <?= safe(strtoupper($provider)) ?> <?= safe(strtoupper($offerType)) ?> Postback</strong>
                                <div class="postback-meta">Event: <?= safe($postback['event_id'] ?: 'None') ?> • Transaction: <?= safe($postback['transaction_id'] ?: 'None') ?> • Received: <?= safe(timeAgo($postback['received_at'])) ?></div>
                            </div>
                            <div class="postback-badges">
                                <span class="postback-badge <?= safe($status) ?>"><?= safe(postbackStatusLabel($status)) ?></span>
                                <span class="postback-badge"><?= safe(strtoupper($provider)) ?></span>
                                <span class="postback-badge"><?= safe(strtoupper($offerType)) ?></span>
                            </div>
                        </div>
                        <div class="postback-body">
                            <?php if (!empty($postback['error_message'])): ?><div class="error-box"><?= safe($postback['error_message']) ?></div><?php endif; ?>
                            <div class="postback-info-grid">
                                <div><span>User</span><strong><?php if (!empty($postback['user_id'])): ?>#<?= (int)$postback['user_id'] ?><?= !empty($postback['user_full_name']) ? ' — ' . safe($postback['user_full_name']) : '' ?><?php else: ?>Not linked<?php endif; ?></strong></div>
                                <div><span>User Email</span><strong><?= safe($postback['user_email'] ?: 'Not linked') ?></strong></div>
                                <div><span>User Country</span><strong><?= safe($postback['user_country'] ?: 'Not linked') ?></strong></div>
                                <div><span>Participation ID</span><strong><?= !empty($postback['participation_id']) ? '#' . (int)$postback['participation_id'] : 'Not linked' ?><?= !empty($postback['participation_status']) ? ' — ' . safe($postback['participation_status']) : '' ?></strong></div>
                                <div><span>Offer ID</span><strong><?= !empty($postback['offer_id']) ? '#' . (int)$postback['offer_id'] : 'Not provided' ?></strong></div>
                                <div><span>Reward</span><strong><?= safe(postbackMoneyLabel((float)$postback['reward_amount'], (string)$postback['reward_currency'])) ?></strong></div>
                                <div><span>Provider Payout</span><strong><?= safe(postbackMoneyLabel((float)$postback['provider_payout_amount'], (string)$postback['provider_payout_currency'])) ?></strong></div>
                                <div><span>IP Address</span><strong><?= safe($postback['ip_address'] ?: 'Unknown') ?></strong></div>
                                <div><span>Processed</span><strong><?= !empty($postback['processed_at']) ? safe(date('M j, Y g:i A', strtotime($postback['processed_at']))) : 'Not processed' ?></strong></div>
                            </div>

                            <?php if ($isCpxPostback): ?>
                                <div class="postback-cpx-box">
                                    <div class="postback-cpx-head">
                                        <strong>CPX Research Details</strong>
                                        <span>Extracted from raw payload</span>
                                    </div>

                                    <div class="postback-info-grid">
                                        <div>
                                            <span>CPX Status</span>
                                            <strong><?= safe($cpxStatus) ?> — <?= safe($cpxStatusMeaning) ?></strong>
                                        </div>

                                        <div>
                                            <span>CPX Type</span>
                                            <strong><?= safe($cpxType) ?></strong>
                                        </div>

                                        <div>
                                            <span>Provider Offer ID</span>
                                            <strong><?= safe($cpxProviderOfferId) ?></strong>
                                        </div>

                                        <div>
                                            <span>Clicked IP</span>
                                            <strong><?= safe($cpxClickedIp) ?></strong>
                                        </div>

                                        <div>
                                            <span>Hash Received</span>
                                            <strong><?= safe($cpxHash) ?></strong>
                                        </div>

                                        <div>
                                            <span>Verification</span>
                                            <strong>
                                                <?= $status === 'rejected' ? 'Rejected before processing' : 'Accepted by receiver' ?>
                                            </strong>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>


                            <div class="postback-actions">
                                <?php if ($status === 'received'): ?>
                                    <form
                                        method="post"
                                        action="<?= safe(publicUrl('api/process-provider-postback.php')) ?>"
                                        onsubmit="return confirm('Process this provider postback and credit the matched user reward?');"
                                    >
                                        <input type="hidden" name="postback_id" value="<?= (int)$postback['id'] ?>">
                                        <button type="submit" class="postback-process-btn">
                                            Process Postback
                                        </button>
                                    </form>
                                <?php elseif ($status === 'processed'): ?>
                                    <button type="button" class="postback-process-btn" disabled>
                                        Already Processed
                                    </button>
                                <?php elseif ($status === 'error'): ?>
                                    <button type="button" class="postback-process-btn" disabled>
                                        Processing Error
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="postback-process-btn" disabled>
                                        Not Processable
                                    </button>
                                <?php endif; ?>
                            </div>

                            <details>
                                <summary style="cursor:pointer;font-weight:950;color:#1E66F5;">View raw payload</summary>
                                <pre class="payload-box"><?= safe(prettyPostbackPayload($postback['raw_payload'] ?? '')) ?></pre>
                            </details>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
