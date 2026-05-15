<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';
require_once __DIR__ . '/../app/includes/flutterwave-transfer.php';

requireLogin();
requireAdmin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

$pdo = getJobulanceDB();

$pageTitle = 'Admin Withdrawals';
$extraCss = ['assets/css/admin-withdrawals.css'];

$success = '';
$error = '';

$allowedStatuses = ['pending', 'approved', 'processing', 'rejected', 'paid', 'failed'];

function adminWithdrawalMoney(float $amount, string $currency): string
{
    $currency = strtoupper(trim($currency));

    $symbols = [
        'USD' => '$',
        'NGN' => '₦',
        'GBP' => '£',
        'CAD' => 'C$',
        'EUR' => '€',
        'GHS' => '₵',
        'KES' => 'KSh ',
        'ZAR' => 'R',
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

function adminWithdrawalStatusLabel(string $status): string
{
    $status = strtolower(trim($status));

    return match ($status) {
        'pending' => 'Pending',
        'approved' => 'Approved',
        'processing' => 'Processing',
        'paid' => 'Paid',
        'rejected' => 'Rejected',
        'failed' => 'Failed',
        default => ucfirst($status ?: 'Pending')
    };
}

function adminWithdrawalBalanceTypeLabel(string $balanceType): string
{
    $balanceType = strtolower(trim($balanceType));

    return match ($balanceType) {
        'offer' => 'Offer',
        default => 'Partnership'
    };
}

function adminWithdrawalCleanNote(string $note): string
{
    $note = trim($note);

    if (function_exists('mb_substr')) {
        return mb_substr($note, 0, 1200);
    }

    return substr($note, 0, 1200);
}

function adminWithdrawalCleanText(string $value, int $limit = 120): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/u', ' ', $value);

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $limit);
    }

    return substr($value, 0, $limit);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = trim((string)($_POST['action'] ?? 'update_status'));
    $withdrawalId = (int)($_POST['withdrawal_id'] ?? 0);
    $adminNote = adminWithdrawalCleanNote((string)($_POST['admin_note'] ?? ''));
    $postedBankCode = adminWithdrawalCleanText((string)($_POST['bank_code'] ?? ''), 80);

    if ($withdrawalId <= 0) {
        $error = 'Invalid withdrawal request.';
    } else {

        /*
        |--------------------------------------------------------------------------
        | Process with Flutterwave
        |--------------------------------------------------------------------------
        | This starts payout with Flutterwave and marks request as processing.
        | It does NOT mark paid and does NOT deduct balance yet.
        |--------------------------------------------------------------------------
        */
        if ($action === 'process_flutterwave') {

            $pdo->beginTransaction();

            try {
                $requestStmt = $pdo->prepare("
                    SELECT
                        withdrawal_requests.*,
                        users.full_name,
                        users.email,
                        users.country,
                        users.partnership_balance,
                        users.offer_balance
                    FROM withdrawal_requests
                    INNER JOIN users ON users.id = withdrawal_requests.user_id
                    WHERE withdrawal_requests.id = ?
                    LIMIT 1
                    FOR UPDATE
                ");

                $requestStmt->execute([$withdrawalId]);
                $withdrawal = $requestStmt->fetch(PDO::FETCH_ASSOC);

                if (!$withdrawal) {
                    throw new RuntimeException('Withdrawal request not found.');
                }

                $oldStatus = strtolower(trim((string)($withdrawal['status'] ?? 'pending')));

                if ($oldStatus !== 'approved') {
                    throw new RuntimeException('Only approved withdrawals can be processed with Flutterwave.');
                }

                if (!empty($withdrawal['flutterwave_transfer_id']) || !empty($withdrawal['flutterwave_reference'])) {
                    throw new RuntimeException('This withdrawal already has a Flutterwave transfer reference.');
                }

                if ($postedBankCode !== '') {
                    $withdrawal['bank_code'] = $postedBankCode;

                    $saveBankCode = $pdo->prepare("
                        UPDATE withdrawal_requests
                        SET bank_code = ?, updated_at = NOW()
                        WHERE id = ?
                        LIMIT 1
                    ");

                    $saveBankCode->execute([
                        $postedBankCode,
                        $withdrawalId
                    ]);
                }

                $result = flwTransferStartForWithdrawal($withdrawal);

                $updateStmt = $pdo->prepare("
                    UPDATE withdrawal_requests
                    SET
                        status = 'processing',
                        bank_code = ?,
                        flutterwave_transfer_id = ?,
                        flutterwave_reference = ?,
                        flutterwave_status = ?,
                        flutterwave_response = ?,
                        admin_note = ?,
                        processed_at = NOW(),
                        updated_at = NOW()
                    WHERE id = ?
                    LIMIT 1
                ");

                $updateStmt->execute([
                    $postedBankCode !== '' ? $postedBankCode : ($withdrawal['bank_code'] ?? null),
                    $result['transfer_id'],
                    $result['reference'],
                    $result['flutterwave_status'],
                    $result['response_raw'],
                    $adminNote,
                    $withdrawalId
                ]);

                if ($updateStmt->rowCount() < 1) {
                    throw new RuntimeException('Withdrawal could not be updated after Flutterwave processing.');
                }

                $pdo->commit();

                $displayName = activityDisplayName($withdrawal['full_name'] ?? '');
                $country = $withdrawal['country'] ?? '';
                $icon = activityCountryIcon($country);

                createActivity(
                    'withdrawal_processing',
                    $icon . ' ' . $displayName . ' payout is being processed',
                    $country,
                    $icon
                );

                redirect('admin-withdrawals.php?processed=1');

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log('Flutterwave payout processing error: ' . $e->getMessage());
                $error = $e->getMessage();
            }

        } else {

            /*
            |--------------------------------------------------------------------------
            | Manual Status Update
            |--------------------------------------------------------------------------
            | Paid still deducts balance. Approval/processing do not deduct.
            |--------------------------------------------------------------------------
            */
            $newStatus = strtolower(trim((string)($_POST['status'] ?? '')));

            if (!in_array($newStatus, $allowedStatuses, true)) {
                $error = 'Invalid withdrawal status.';
            } elseif ($newStatus === 'rejected' && $adminNote === '') {
                $error = 'Please add an admin note before rejecting a withdrawal.';
            } else {

                $pdo->beginTransaction();

                try {
                    $requestStmt = $pdo->prepare("
                        SELECT
                            withdrawal_requests.*,
                            users.full_name,
                            users.email,
                            users.country,
                            users.partnership_balance,
                            users.offer_balance
                        FROM withdrawal_requests
                        INNER JOIN users ON users.id = withdrawal_requests.user_id
                        WHERE withdrawal_requests.id = ?
                        LIMIT 1
                        FOR UPDATE
                    ");

                    $requestStmt->execute([$withdrawalId]);
                    $withdrawal = $requestStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$withdrawal) {
                        throw new RuntimeException('Withdrawal request not found.');
                    }

                    $oldStatus = strtolower(trim((string)($withdrawal['status'] ?? 'pending')));
                    $balanceType = strtolower(trim((string)($withdrawal['balance_type'] ?? 'partnership')));

                    if (!in_array($balanceType, ['partnership', 'offer'], true)) {
                        $balanceType = 'partnership';
                    }

                    $withdrawAmount = (float)($withdrawal['amount'] ?? 0);
                    $withdrawCurrency = strtoupper(trim((string)($withdrawal['currency'] ?? 'USD')));

                    if ($withdrawCurrency === '') {
                        $withdrawCurrency = 'USD';
                    }

                    if ($withdrawAmount <= 0) {
                        throw new RuntimeException('Invalid withdrawal amount.');
                    }

                    if ($oldStatus === 'paid' && $newStatus !== 'paid') {
                        throw new RuntimeException('Paid withdrawals cannot be changed back to another status.');
                    }

                    if ($oldStatus === 'paid' && $newStatus === 'paid') {
                        throw new RuntimeException('This withdrawal has already been marked as paid.');
                    }

                    if ($oldStatus === 'rejected' && $newStatus !== 'rejected') {
                        throw new RuntimeException('Rejected withdrawals cannot be re-opened here. Ask the user to submit a fresh request.');
                    }

                    if ($oldStatus === 'processing' && $newStatus === 'approved') {
                        throw new RuntimeException('Processing withdrawals cannot be moved back to approved.');
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Withdrawal Hold Reference
                    |--------------------------------------------------------------------------
                    */
                    $walletBalanceType = $balanceType === 'offer'
                        ? 'withdrawable'
                        : 'partnership';

                    $walletCategory = $balanceType === 'offer'
                        ? 'cpa'
                        : 'referral';

                    /*
                    |--------------------------------------------------------------------------
                    | Reject Withdrawal
                    |--------------------------------------------------------------------------
                    | Return reserved balance back to user
                    |--------------------------------------------------------------------------
                    */
                    if ($newStatus === 'rejected') {

                        walletAddTransaction(
                            $pdo,
                            (int)$withdrawal['user_id'],
                            'release_hold',
                            $walletBalanceType,
                            $walletCategory,
                            $withdrawAmount,
                            $withdrawCurrency,
                            'approved',
                            null,
                            'withdrawal_release_' . $withdrawalId,
                            'withdrawal_requests',
                            $withdrawalId,
                            'Withdrawal rejected. Reserved funds returned.'
                        );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Mark Withdrawal Paid
                    |--------------------------------------------------------------------------
                    | Final payout ledger entry
                    |--------------------------------------------------------------------------
                    */
                    if ($oldStatus !== 'paid' && $newStatus === 'paid') {

                        walletAddTransaction(
                            $pdo,
                            (int)$withdrawal['user_id'],
                            'withdrawal',
                            $walletBalanceType,
                            $walletCategory,
                            $withdrawAmount,
                            $withdrawCurrency,
                            'approved',
                            null,
                            'withdrawal_paid_' . $withdrawalId,
                            'withdrawal_requests',
                            $withdrawalId,
                            'Withdrawal payout completed.'
                        );
                    }

                    $processedAtSql = in_array($newStatus, ['approved', 'processing', 'rejected', 'paid', 'failed'], true)
                        ? 'processed_at = NOW(),'
                        : '';

                    $updateStmt = $pdo->prepare("
                        UPDATE withdrawal_requests
                        SET
                            status = ?,
                            bank_code = COALESCE(NULLIF(?, ''), bank_code),
                            admin_note = ?,
                            {$processedAtSql}
                            updated_at = NOW()
                        WHERE id = ?
                        LIMIT 1
                    ");

                    $updateStmt->execute([
                        $newStatus,
                        $postedBankCode,
                        $adminNote,
                        $withdrawalId
                    ]);

                    if ($updateStmt->rowCount() < 1) {
                        throw new RuntimeException('Withdrawal request could not be updated.');
                    }

                    $pdo->commit();

                    $displayName = activityDisplayName($withdrawal['full_name'] ?? '');
                    $country = $withdrawal['country'] ?? '';
                    $icon = activityCountryIcon($country);
                    $amountText = adminWithdrawalMoney($withdrawAmount, $withdrawCurrency);

                    if ($newStatus === 'paid') {
                        createActivity(
                            'withdrawal_paid',
                            $icon . ' ' . $displayName . ' received a payout of ' . $amountText,
                            $country,
                            $icon
                        );
                    } elseif ($newStatus === 'approved') {
                        createActivity(
                            'withdrawal_approved',
                            $icon . ' ' . $displayName . ' withdrawal request was approved',
                            $country,
                            $icon
                        );
                    } elseif ($newStatus === 'processing') {
                        createActivity(
                            'withdrawal_processing',
                            $icon . ' ' . $displayName . ' payout is being processed',
                            $country,
                            $icon
                        );
                    } elseif ($newStatus === 'rejected') {
                        createActivity(
                            'withdrawal_rejected',
                            $icon . ' ' . $displayName . ' withdrawal request was reviewed',
                            $country,
                            $icon
                        );
                    } elseif ($newStatus === 'failed') {
                        createActivity(
                            'withdrawal_failed',
                            $icon . ' ' . $displayName . ' payout could not be completed',
                            $country,
                            $icon
                        );
                    }

                    redirect('admin-withdrawals.php?updated=1');

                } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log('Withdrawal update error: ' . $e->getMessage());
                    $error = $e->getMessage();
                }
            }
        }
    }
}

if (($_GET['updated'] ?? '') === '1') {
    $success = 'Withdrawal request updated successfully.';
}

if (($_GET['processed'] ?? '') === '1') {
    $success = 'Flutterwave payout started successfully. The request is now processing until Flutterwave confirms final status.';
}

$statusFilter = strtolower(trim((string)($_GET['status'] ?? 'all')));

if ($statusFilter !== 'all' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'all';
}

$sql = "
    SELECT
        withdrawal_requests.*,
        users.full_name,
        users.email,
        users.country,
        users.partnership_balance,
        users.offer_balance,
        users.partnership_balance_currency,
        users.offer_balance_currency,
        users.payout_currency
    FROM withdrawal_requests
    INNER JOIN users ON users.id = withdrawal_requests.user_id
";

$params = [];

if ($statusFilter !== 'all') {
    $sql .= " WHERE withdrawal_requests.status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY withdrawal_requests.requested_at DESC, withdrawal_requests.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$withdrawals = $stmt->fetchAll(PDO::FETCH_ASSOC);

$countStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'pending'), 0) AS pending_total,
        COALESCE(SUM(status = 'approved'), 0) AS approved_total,
        COALESCE(SUM(status = 'processing'), 0) AS processing_total,
        COALESCE(SUM(status = 'paid'), 0) AS paid_total,
        COALESCE(SUM(status = 'rejected'), 0) AS rejected_total,
        COALESCE(SUM(status = 'failed'), 0) AS failed_total,
        COALESCE(SUM(balance_type = 'partnership'), 0) AS partnership_total,
        COALESCE(SUM(balance_type = 'offer'), 0) AS offer_total
    FROM withdrawal_requests
");

$counts = $countStmt->fetch(PDO::FETCH_ASSOC);
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="admin-withdrawals-page">
    <div class="container">

        <section class="admin-hero">
            <div>
                <span class="admin-kicker">Admin Review</span>
                <h1>Withdrawal Requests</h1>
                <p>
                    Review withdrawal requests and process eligible bank payouts through Flutterwave.
                    Balances are deducted only after a request becomes Paid.
                </p>
            </div>

            <a href="admin.php" class="admin-link-btn">
                Admin Hub
            </a>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <?php if (!flwTransferEnabled()): ?>
            <div class="alert info">
                Flutterwave automatic transfers are currently disabled in config.php.
                You can approve requests safely, but “Process with Flutterwave” will not run until FLW_TRANSFER_ENABLED is set to true.
            </div>
        <?php endif; ?>

        <section class="admin-stats">

            <a href="admin-withdrawals.php?status=all" class="admin-stat-card">
                <span>Total Requests</span>
                <strong><?= number_format((int)($counts['total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-withdrawals.php?status=pending" class="admin-stat-card warning">
                <span>Pending</span>
                <strong><?= number_format((int)($counts['pending_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-withdrawals.php?status=approved" class="admin-stat-card blue">
                <span>Approved</span>
                <strong><?= number_format((int)($counts['approved_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-withdrawals.php?status=processing" class="admin-stat-card blue">
                <span>Processing</span>
                <strong><?= number_format((int)($counts['processing_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-withdrawals.php?status=paid" class="admin-stat-card green">
                <span>Paid</span>
                <strong><?= number_format((int)($counts['paid_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-withdrawals.php?status=rejected" class="admin-stat-card red">
                <span>Rejected</span>
                <strong><?= number_format((int)($counts['rejected_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-withdrawals.php?status=failed" class="admin-stat-card red">
                <span>Failed</span>
                <strong><?= number_format((int)($counts['failed_total'] ?? 0)) ?></strong>
            </a>

        </section>

        <section class="admin-card">

            <div class="admin-card-head">
                <div>
                    <h2>Requests</h2>
                    <p>
                        Current filter:
                        <strong><?= safe($statusFilter === 'all' ? 'All' : adminWithdrawalStatusLabel($statusFilter)) ?></strong>
                        • Partnership:
                        <strong><?= number_format((int)($counts['partnership_total'] ?? 0)) ?></strong>
                        • Offer:
                        <strong><?= number_format((int)($counts['offer_total'] ?? 0)) ?></strong>
                    </p>
                </div>

                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <a href="admin.php" class="admin-link-btn">
                        Admin Hub
                    </a>

                    <a href="withdraw.php" class="admin-link-btn">
                        User Withdrawal Page
                    </a>
                </div>
            </div>

            <div class="withdrawal-admin-list">

                <?php if (!$withdrawals): ?>
                    <div class="empty-admin">
                        No withdrawal requests found.
                    </div>
                <?php endif; ?>

                <?php foreach ($withdrawals as $withdrawal): ?>
                    <?php
                        $rowCurrency = strtoupper(trim((string)($withdrawal['currency'] ?? 'USD')));
                        if ($rowCurrency === '') {
                            $rowCurrency = 'USD';
                        }

                        $rowAmount = (float)($withdrawal['amount'] ?? 0);
                        $rowStatus = strtolower(trim((string)($withdrawal['status'] ?? 'pending')));
                        $rowBalanceType = strtolower(trim((string)($withdrawal['balance_type'] ?? 'partnership')));

                        if (!in_array($rowBalanceType, ['partnership', 'offer'], true)) {
                            $rowBalanceType = 'partnership';
                        }

                        $userCurrentBalance = $rowBalanceType === 'offer'
                            ? (float)($withdrawal['offer_balance'] ?? 0)
                            : (float)($withdrawal['partnership_balance'] ?? 0);

                        $isFinalPaid = ($rowStatus === 'paid');
                        $isFinalRejected = ($rowStatus === 'rejected');
                        $isFinalFailed = ($rowStatus === 'failed');

                        $paymentMethod = trim((string)($withdrawal['payment_method'] ?? ''));
                        $canProcessFlutterwave = (
                            $rowStatus === 'approved'
                            && $paymentMethod === 'Bank Transfer'
                            && empty($withdrawal['flutterwave_reference'])
                            && empty($withdrawal['flutterwave_transfer_id'])
                        );
                    ?>

                    <div class="withdrawal-admin-item">

                        <div class="withdrawal-main-info">

                            <div class="withdrawal-title-row">
                                <div>
                                    <h3><?= safe($withdrawal['full_name']) ?></h3>
                                    <span><?= safe($withdrawal['email']) ?> • <?= safe($withdrawal['country'] ?: 'No country') ?></span>
                                </div>

                                <span class="status-badge status-<?= safe($rowStatus) ?>">
                                    <?= safe(adminWithdrawalStatusLabel($rowStatus)) ?>
                                </span>
                            </div>

                            <div class="withdrawal-meta-grid">

                                <div>
                                    <span>Requested Amount</span>
                                    <strong><?= safe(adminWithdrawalMoney($rowAmount, $rowCurrency)) ?></strong>
                                </div>

                                <div>
                                    <span>Balance Type</span>
                                    <strong><?= safe(adminWithdrawalBalanceTypeLabel($rowBalanceType)) ?></strong>
                                </div>

                                <div>
                                    <span>User Current Balance</span>
                                    <strong><?= safe(adminWithdrawalMoney($userCurrentBalance, $rowCurrency)) ?></strong>
                                </div>

                                <div>
                                    <span>Method</span>
                                    <strong><?= safe($paymentMethod ?: 'Not stated') ?></strong>
                                </div>

                                <div>
                                    <span>Account Name</span>
                                    <strong><?= safe($withdrawal['account_name'] ?: 'Not stated') ?></strong>
                                </div>

                                <div>
                                    <span>Bank Code</span>
                                    <strong><?= safe($withdrawal['bank_code'] ?: 'Not set') ?></strong>
                                </div>

                                <div>
                                    <span>Requested</span>
                                    <strong><?= safe(timeAgo($withdrawal['requested_at'])) ?></strong>
                                </div>

                                <?php if (!empty($withdrawal['processed_at'])): ?>
                                    <div>
                                        <span>Processed</span>
                                        <strong><?= safe(timeAgo($withdrawal['processed_at'])) ?></strong>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($withdrawal['flutterwave_reference'])): ?>
                                    <div>
                                        <span>Flutterwave Ref</span>
                                        <strong><?= safe($withdrawal['flutterwave_reference']) ?></strong>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($withdrawal['flutterwave_status'])): ?>
                                    <div>
                                        <span>Flutterwave Status</span>
                                        <strong><?= safe($withdrawal['flutterwave_status']) ?></strong>
                                    </div>
                                <?php endif; ?>

                            </div>

                            <div class="account-details-box">
                                <span>Payment Details</span>
                                <p><?= nl2br(safe($withdrawal['account_details'])) ?></p>
                            </div>

                            <?php if (!empty($withdrawal['admin_note'])): ?>
                                <div class="account-details-box note">
                                    <span>Admin Note</span>
                                    <p><?= nl2br(safe($withdrawal['admin_note'])) ?></p>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($withdrawal['payout_failed_reason'])): ?>
                                <div class="account-details-box note">
                                    <span>Payout Failed Reason</span>
                                    <p><?= nl2br(safe($withdrawal['payout_failed_reason'])) ?></p>
                                </div>
                            <?php endif; ?>

                            <div class="account-details-box note">
                                <span>Payout Safety Note</span>
                                <p>
                                    Pending, approved, and processing requests reserve this amount from the user’s available withdrawal amount.
                                    Automatic Flutterwave payouts should move to Paid only after webhook confirmation.
                                </p>
                            </div>

                        </div>

                        <form method="post" class="withdrawal-action-form">

                            <input type="hidden" name="withdrawal_id" value="<?= (int)$withdrawal['id'] ?>">
                            <input type="hidden" name="action" value="update_status">

                            <label>Status</label>
                            <select name="status" class="admin-control" <?= ($isFinalPaid || $isFinalRejected || $isFinalFailed) ? 'disabled' : '' ?>>
                                <?php foreach ($allowedStatuses as $status): ?>
                                    <option value="<?= safe($status) ?>" <?= $rowStatus === $status ? 'selected' : '' ?>>
                                        <?= safe(adminWithdrawalStatusLabel($status)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <label>Bank Code</label>
                            <input
                                type="text"
                                name="bank_code"
                                class="admin-control"
                                maxlength="80"
                                placeholder="Example: 058 for GTBank Nigeria"
                                value="<?= safe($withdrawal['bank_code'] ?? '') ?>"
                                <?= ($isFinalPaid || $isFinalRejected || $isFinalFailed) ? 'readonly' : '' ?>
                            >

                            <label>Admin Note</label>
                            <textarea
                                name="admin_note"
                                class="admin-control"
                                rows="4"
                                maxlength="1200"
                                placeholder="Add payout reference, rejection reason, bank confirmation note, or processing details."
                                <?= ($isFinalPaid || $isFinalRejected || $isFinalFailed) ? 'readonly' : '' ?>
                            ><?= safe($withdrawal['admin_note'] ?? '') ?></textarea>

                            <?php if ($isFinalPaid): ?>
                                <button type="button" class="admin-update-btn" disabled>
                                    Already Paid
                                </button>
                            <?php elseif ($isFinalRejected): ?>
                                <button type="button" class="admin-update-btn" disabled>
                                    Already Rejected
                                </button>
                            <?php elseif ($isFinalFailed): ?>
                                <button type="button" class="admin-update-btn" disabled>
                                    Failed
                                </button>
                            <?php else: ?>
                                <button
                                    type="submit"
                                    class="admin-update-btn"
                                    onclick="return confirm('Confirm this withdrawal status update? Marking as paid will deduct this amount from the user balance.');"
                                >
                                    Update Request
                                </button>
                            <?php endif; ?>

                            <?php if ($canProcessFlutterwave && !flwTransferEnabled()): ?>
                                <div class="account-details-box note" style="margin-top:14px;">
                                    <span>Flutterwave Automation Disabled</span>
                                    <p>
                                        This request is eligible for Flutterwave processing later, but automatic transfers are currently disabled.
                                        Process this payout manually for now, then mark it as Paid after payment is completed.
                                    </p>
                                </div>
                            <?php endif; ?>

                        </form>

                        <?php if ($canProcessFlutterwave && flwTransferEnabled()): ?>
                            <form method="post" class="withdrawal-action-form" style="margin-top:14px;">
                                <input type="hidden" name="withdrawal_id" value="<?= (int)$withdrawal['id'] ?>">
                                <input type="hidden" name="action" value="process_flutterwave">

                                <label>Bank Code Required for Flutterwave</label>
                                <input
                                    type="text"
                                    name="bank_code"
                                    class="admin-control"
                                    maxlength="80"
                                    placeholder="Example: 058 for GTBank Nigeria"
                                    value="<?= safe($withdrawal['bank_code'] ?? '') ?>"
                                    required
                                >

                                <label>Processing Note</label>
                                <textarea
                                    name="admin_note"
                                    class="admin-control"
                                    rows="3"
                                    maxlength="1200"
                                    placeholder="Optional note before sending to Flutterwave."
                                ><?= safe($withdrawal['admin_note'] ?? '') ?></textarea>

                                <button
                                    type="submit"
                                    class="admin-update-btn"
                                    onclick="return confirm('Process this payout with Flutterwave? This will send the saved bank details to Flutterwave and mark the withdrawal as processing.');"
                                >
                                    Process with Flutterwave
                                </button>
                            </form>
                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>