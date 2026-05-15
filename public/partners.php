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

$pageTitle = 'Partnership';
$extraCss = ['assets/css/partners.css'];

$userId = (int)$user['id'];

$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

$partnerStatus = trim((string)($user['partner_status'] ?? 'not_partner'));

$isActivePartner = (
    $partnerStatus === 'active' ||
    (int)($user['partnership_activated'] ?? 0) === 1
);

$success = '';
$error = '';

function partnerMoney($amount, $currency = 'USD'): string
{
    $amount = (float)$amount;
    $currency = strtoupper(trim((string)$currency));

    $symbols = [
        'USD' => '$',
        'NGN' => '₦',
        'GBP' => '£',
        'CAD' => 'C$',
        'EUR' => '€',
        'GHS' => '₵',
        'KES' => 'KSh ',
        'ZAR' => 'R'
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

function partnerTableHasColumn(PDO $pdo, string $table, string $column): bool
{
    static $cache = [];

    $key = $table . '.' . $column;

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = ?
            AND COLUMN_NAME = ?
        ");

        $stmt->execute([$table, $column]);

        $cache[$key] = ((int)$stmt->fetchColumn() > 0);

        return $cache[$key];
    } catch (Throwable $e) {
        error_log('Partner table column check error: ' . $e->getMessage());
        $cache[$key] = false;

        return false;
    }
}

$hasCommissionPayoutAmount = partnerTableHasColumn($pdo, 'referral_commissions', 'commission_payout_amount');
$hasCommissionAmount = partnerTableHasColumn($pdo, 'referral_commissions', 'commission_amount');
$hasPayoutCurrency = partnerTableHasColumn($pdo, 'referral_commissions', 'payout_currency');
$hasPaymentCurrency = partnerTableHasColumn($pdo, 'referral_commissions', 'payment_currency');
$hasCommissionType = partnerTableHasColumn($pdo, 'referral_commissions', 'commission_type');

$commissionAmountColumn = $hasCommissionPayoutAmount
    ? 'commission_payout_amount'
    : ($hasCommissionAmount ? 'commission_amount' : null);

$commissionCurrencyColumn = $hasPayoutCurrency
    ? 'payout_currency'
    : ($hasPaymentCurrency ? 'payment_currency' : null);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['action'] ?? '');

    if ($action === 'activate_partner') {

        /*
        |--------------------------------------------------------------------------
        | Strong Active Pro Check
        |--------------------------------------------------------------------------
        | Do not trust only the loaded $user variable or frontend button.
        | A user must have active Pro access, not just old is_pro = 1.
        */
        $freshUserStmt = $pdo->prepare("
            SELECT
                id,
                full_name,
                country,
                is_pro,
                pro_expires_at,
                partner_status,
                partnership_activated
            FROM users
            WHERE id = ?
            LIMIT 1
        ");

        $freshUserStmt->execute([$userId]);
        $freshUser = $freshUserStmt->fetch(PDO::FETCH_ASSOC);

        if (!$freshUser) {
            $error = 'User account could not be found.';
        } else {
            $freshProStatus = proExpiryStatus($freshUser);
            $freshIsPro = userHasActivePro($freshUser) || !empty($freshProStatus['is_active']);

            $alreadyPartner = (
                ($freshUser['partner_status'] ?? 'not_partner') === 'active' ||
                (int)($freshUser['partnership_activated'] ?? 0) === 1
            );

            if ($alreadyPartner) {
                redirect(publicUrl('partners.php?activated=already'));
            } elseif (!$freshIsPro) {
                $error = 'Only active Pro members can join the partnership program and earn referral rewards.';
            } else {
                $activate = $pdo->prepare("
                    UPDATE users
                    SET
                        partner_status = 'active',
                        partnership_activated = 1,
                        partner_activated_at = NOW()
                    WHERE id = ?
                    AND is_pro = 1
                    AND pro_expires_at IS NOT NULL
                    AND pro_expires_at > NOW()
                    LIMIT 1
                ");

                $activate->execute([$userId]);

                if ($activate->rowCount() < 1) {
                    $error = 'Partnership activation failed. Please make sure your Pro membership is active.';
                } else {
                    createActivity(
                        'partner_activated',
                        activityCountryIcon($freshUser['country'] ?? '') . ' ' . activityDisplayName($freshUser['full_name'] ?? '') . ' activated Jobulance partnership',
                        $freshUser['country'] ?? '',
                        activityCountryIcon($freshUser['country'] ?? '')
                    );

                    redirect(publicUrl('partners.php?activated=1'));
                }
            }
        }
    }
}

if (($_GET['activated'] ?? '') === '1') {
    $success = 'Partnership activated successfully. You can now share your referral link.';
}

if (($_GET['activated'] ?? '') === 'already') {
    $success = 'Your partnership is already active.';
}

$referralCode = trim((string)($user['referral_code'] ?? ''));

if ($referralCode === '') {
    $referralCode = generateReferralCode($user['full_name'] ?? 'job');

    $update = $pdo->prepare("
        UPDATE users
        SET referral_code = ?
        WHERE id = ?
        LIMIT 1
    ");

    $update->execute([
        $referralCode,
        $userId
    ]);

    $user['referral_code'] = $referralCode;
}

$referralLink = appUrl('register.php?ref=' . urlencode($referralCode));

$referralCountStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM users
    WHERE referred_by = ?
");
$referralCountStmt->execute([$userId]);
$totalReferrals = (int)$referralCountStmt->fetchColumn();

$proReferralStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM users
    WHERE referred_by = ?
    AND is_pro = 1
    AND pro_expires_at IS NOT NULL
    AND pro_expires_at > NOW()
");
$proReferralStmt->execute([$userId]);
$totalProReferrals = (int)$proReferralStmt->fetchColumn();

$commissionCountStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM referral_commissions
    WHERE referrer_user_id = ?
");
$commissionCountStmt->execute([$userId]);
$totalCommissions = (int)$commissionCountStmt->fetchColumn();

$payoutCurrency = strtoupper(trim((string)($user['payout_currency'] ?? '')));

if ($payoutCurrency === '') {
    $payoutCurrency = 'USD';
}

$partnershipBalanceCurrency = strtoupper(trim((string)($user['partnership_balance_currency'] ?? '')));

if ($partnershipBalanceCurrency === '') {
    $partnershipBalanceCurrency = $payoutCurrency;
}

/*
|--------------------------------------------------------------------------
| Commission Totals by Currency
|--------------------------------------------------------------------------
| Do not mix NGN, USD, GBP, etc. into one displayed total.
*/
$totalCommissionRows = [];

if ($commissionAmountColumn !== null) {
    try {
        if ($commissionCurrencyColumn !== null) {
            $totalCommissionStmt = $pdo->prepare("
                SELECT
                    UPPER(COALESCE(NULLIF($commissionCurrencyColumn, ''), ?)) AS currency,
                    COALESCE(SUM($commissionAmountColumn), 0) AS total_amount
                FROM referral_commissions
                WHERE referrer_user_id = ?
                GROUP BY UPPER(COALESCE(NULLIF($commissionCurrencyColumn, ''), ?))
                ORDER BY currency ASC
            ");

            $totalCommissionStmt->execute([
                $payoutCurrency,
                $userId,
                $payoutCurrency
            ]);
        } else {
            $totalCommissionStmt = $pdo->prepare("
                SELECT
                    ? AS currency,
                    COALESCE(SUM($commissionAmountColumn), 0) AS total_amount
                FROM referral_commissions
                WHERE referrer_user_id = ?
            ");

            $totalCommissionStmt->execute([
                $payoutCurrency,
                $userId
            ]);
        }

        $totalCommissionRows = $totalCommissionStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Partner commission total error: ' . $e->getMessage());
        $totalCommissionRows = [];
    }
}

$commissionHistorySql = "
    SELECT
        referral_commissions.*,
        users.full_name AS referred_name,
        users.email AS referred_email,
        users.country AS referred_country
    FROM referral_commissions
    LEFT JOIN users ON users.id = referral_commissions.referred_user_id
    WHERE referral_commissions.referrer_user_id = ?
    ORDER BY referral_commissions.created_at DESC
    LIMIT 10
";

$commissionHistoryStmt = $pdo->prepare($commissionHistorySql);
$commissionHistoryStmt->execute([$userId]);
$commissionHistory = $commissionHistoryStmt->fetchAll(PDO::FETCH_ASSOC);

$downlineStmt = $pdo->prepare("
    SELECT id, full_name, email, country, is_pro, pro_expires_at, created_at
    FROM users
    WHERE referred_by = ?
    ORDER BY created_at DESC
    LIMIT 10
");
$downlineStmt->execute([$userId]);
$downlines = $downlineStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .partner-commission-total-list{
        display:grid;
        gap:6px;
        margin-top:6px;
    }

    .partner-commission-total-line{
        display:flex;
        justify-content:space-between;
        gap:10px;
        font-weight:950;
        color:#0f172a;
    }

    .partner-commission-total-line span{
        color:#64748b;
    }

    .partner-expired-note{
        margin-top:12px;
        padding:13px 15px;
        border-radius:16px;
        background:#fff7ed;
        border:1px solid #fed7aa;
        color:#9a3412;
        font-weight:800;
        line-height:1.5;
    }
</style>

<main class="partners-page">
    <div class="container">

        <section class="partners-hero">
            <div>
                <span class="partners-kicker">Jobulance Partnership</span>

                <h1>Invite people. Earn when they become Pro.</h1>

                <p>
                    Share Jobulance with people who need remote jobs, surveys, CPA tasks, CV tools, and online earning tools.
                    When they upgrade to Pro through your link, you earn partnership commission.
                </p>

                <div class="partner-hero-actions">
                    <a href="<?= safe(publicUrl('partnership-guide.php')) ?>" class="partner-secondary-btn">
                        Learn How Partnership Works
                    </a>

                    <?php if ($isActivePartner): ?>
                        <a href="<?= safe(publicUrl('materials.php')) ?>" class="partner-secondary-btn">
                            Promo Materials
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="balance-card">
                <span>Partnership Balance</span>
                <strong><?= partnerMoney((float)($user['partnership_balance'] ?? 0), $partnershipBalanceCurrency) ?></strong>
                <small>Available referral/partner earnings</small>

                <a href="<?= safe(publicUrl('withdraw.php')) ?>" class="balance-withdraw-btn">
                    Withdraw Earnings
                </a>
            </div>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <?php if (!empty($proStatus['is_expired']) && !$isPro): ?>
            <div class="alert error">
                Your Pro access has expired. Existing eligible partnership earnings remain available for withdrawal, but new partnership activation and new Pro-only benefits require renewal.
            </div>
        <?php endif; ?>

        <?php if (!$isActivePartner): ?>
            <section class="partner-card partner-activation-card" id="activate-partnership">
                <div>
                    <h2><?= $isPro ? 'Activate Partnership' : 'Become a Partner' ?></h2>

                    <?php if ($isPro): ?>
                        <p>
                            Your Pro access is active. Activate partnership to unlock your referral link,
                            downline tracking, promo materials, and commission dashboard.
                        </p>
                    <?php elseif (!empty($proStatus['is_expired'])): ?>
                        <p>
                            Your Pro access has expired. Renew Pro first, then activate your partnership account.
                        </p>
                    <?php else: ?>
                        <p>
                            Only active Pro members can join the partnership program and earn referral rewards.
                            Upgrade to Pro first, then activate your partner account.
                        </p>
                    <?php endif; ?>
                </div>

                <?php if ($isPro): ?>
                    <form method="post">
                        <input type="hidden" name="action" value="activate_partner">
                        <button type="submit" class="activate-partner-btn activate-partner-btn-danger">
                            Activate Partnership
                        </button>
                    </form>
                <?php else: ?>
                    <a href="<?= safe(publicUrl('pay.php')) ?>" class="activate-partner-btn activate-partner-btn-warning js-pro-modal" data-pro-modal>
                        <?= !empty($proStatus['is_expired']) ? 'Renew Pro' : 'Upgrade to Pro' ?>
                    </a>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="partner-stats">

            <div class="partner-stat-card">
                <span>Partner Status</span>

                <?php if ($isActivePartner): ?>
                    <div class="status-cta status-cta-green">Active Partner</div>
                <?php elseif ($isPro): ?>
                    <a href="#activate-partnership" class="status-cta status-cta-yellow">
                        Activate Partner
                    </a>
                <?php else: ?>
                    <button type="button" class="status-cta status-cta-multi js-pro-modal" data-pro-modal>
                        <?= !empty($proStatus['is_expired']) ? 'Renew Pro' : 'Become Partner' ?>
                    </button>
                <?php endif; ?>
            </div>

            <div class="partner-stat-card">
                <span>Total Referrals</span>
                <strong><?= number_format($totalReferrals) ?></strong>
            </div>

            <div class="partner-stat-card">
                <span>Active Pro Referrals</span>
                <strong><?= number_format($totalProReferrals) ?></strong>
            </div>

            <div class="partner-stat-card">
                <span>Total Commission</span>

                <?php if (!$totalCommissionRows): ?>
                    <strong><?= partnerMoney(0, $payoutCurrency) ?></strong>
                <?php elseif (count($totalCommissionRows) === 1): ?>
                    <?php
                        $oneCommission = $totalCommissionRows[0];
                        $oneCurrency = strtoupper(trim((string)($oneCommission['currency'] ?? $payoutCurrency)));
                        $oneAmount = (float)($oneCommission['total_amount'] ?? 0);
                    ?>
                    <strong><?= partnerMoney($oneAmount, $oneCurrency) ?></strong>
                <?php else: ?>
                    <div class="partner-commission-total-list">
                        <?php foreach ($totalCommissionRows as $commissionRow): ?>
                            <?php
                                $rowCurrency = strtoupper(trim((string)($commissionRow['currency'] ?? $payoutCurrency)));
                                $rowAmount = (float)($commissionRow['total_amount'] ?? 0);
                            ?>
                            <div class="partner-commission-total-line">
                                <span><?= safe($rowCurrency) ?></span>
                                <strong><?= partnerMoney($rowAmount, $rowCurrency) ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        </section>

        <div class="partners-grid">

            <section class="partner-card <?= !$isActivePartner ? 'locked-card' : '' ?>">

                <h2>Your Referral Link</h2>

                <?php if ($isActivePartner): ?>

                    <p>
                        Share this link. When someone signs up through it and upgrades to Pro,
                        they become attached to your partnership account.
                    </p>

                    <?php if (!$isPro): ?>
                        <div class="partner-expired-note">
                            Your partnership is active, but your Pro access is not currently active.
                            You can still view your link and history, but new partnership earning features may require renewal.
                        </div>
                    <?php endif; ?>

                    <div class="ref-copy-wrap">
                        <input
                            type="text"
                            id="refLinkInput"
                            class="ref-link-input"
                            value="<?= safe($referralLink) ?>"
                            readonly
                        >

                        <button type="button" class="copy-ref-btn" onclick="copyReferralLink()">
                            Copy
                        </button>
                    </div>

                    <div id="copyStatus" class="copy-status"></div>

                    <div class="share-row">
                        <a target="_blank" rel="noopener" href="https://wa.me/?text=<?= urlencode('Join Jobulance and discover remote jobs, surveys, CPA tasks, and online opportunities: ' . $referralLink) ?>">
                            WhatsApp
                        </a>

                        <a target="_blank" rel="noopener" href="https://t.me/share/url?url=<?= urlencode($referralLink) ?>&text=<?= urlencode('Join Jobulance for remote jobs and online opportunities') ?>">
                            Telegram
                        </a>

                        <a target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?text=<?= urlencode('Join Jobulance for remote jobs, surveys, CPA tasks, and online opportunities: ' . $referralLink) ?>">
                            X
                        </a>

                        <a target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($referralLink) ?>">
                            Facebook
                        </a>
                    </div>

                    <div class="ref-code">
                        <span>Your referral code</span>
                        <strong><?= safe($referralCode) ?></strong>
                    </div>

                <?php else: ?>

                    <p>
                        Your referral link will be available after you activate partnership.
                    </p>

                <?php endif; ?>

            </section>

            <aside class="partner-card">

                <h2>How earnings work</h2>

                <div class="earning-list">
                    <div>
                        <span>First Pro Upgrade</span>
                        <strong>50%</strong>
                    </div>

                    <div>
                        <span>Recurring Renewal</span>
                        <strong>20%</strong>
                    </div>

                    <div>
                        <span>Commission Currency</span>
                        <strong><?= safe($payoutCurrency) ?></strong>
                    </div>
                </div>

                <p class="partner-note">
                    Commission is converted into your payout currency at the time the referred user pays.
                    Later currency changes do not affect already credited earnings.
                </p>

                <?php if ((int)($user['welcome_bonus_claimed'] ?? 0) === 0): ?>
                    <a href="<?= safe(publicUrl('claim-welcome-bonus.php')) ?>" class="claim-bonus-btn">
                        Claim Activation Bonus
                    </a>
                <?php endif; ?>

            </aside>

        </div>

        <section class="partner-card commission-history-card">
            <h2>Commission History</h2>

            <p>
                Recent referral earnings from users who upgraded through your partnership link.
            </p>

            <div class="commission-list">

                <?php if (!$commissionHistory): ?>
                    <div class="empty-commission">
                        No commission records yet. Share your referral link to start earning.
                    </div>
                <?php endif; ?>

                <?php foreach ($commissionHistory as $commission): ?>
                    <?php
                        $historyAmount = $commissionAmountColumn !== null
                            ? (float)($commission[$commissionAmountColumn] ?? 0)
                            : 0;

                        $historyCurrency = $commissionCurrencyColumn !== null
                            ? ($commission[$commissionCurrencyColumn] ?? $payoutCurrency)
                            : $payoutCurrency;

                        $historyType = $hasCommissionType
                            ? ($commission['commission_type'] ?? 'referral')
                            : 'referral';
                    ?>

                    <div class="commission-item">
                        <div>
                            <strong><?= safe(activityDisplayName($commission['referred_name'] ?? '')) ?></strong>
                            <span>
                                <?= safe($historyType) ?> commission •
                                <?= safe(timeAgo($commission['created_at'])) ?>
                            </span>
                        </div>

                        <div class="commission-amount">
                            +<?= safe(partnerMoney($historyAmount, $historyCurrency)) ?>
                        </div>
                    </div>
                <?php endforeach; ?>

            </div>
        </section>

        <section class="partner-card commission-history-card">
            <h2>Recent Downlines</h2>

            <p>
                These are users who registered through your referral link.
            </p>

            <div class="commission-list">

                <?php if (!$downlines): ?>
                    <div class="empty-commission">
                        No downlines yet.
                    </div>
                <?php endif; ?>

                <?php foreach ($downlines as $downline): ?>
                    <?php
                        $downlineProStatus = proExpiryStatus($downline);
                        $downlineIsActivePro = ((int)($downline['is_pro'] ?? 0) === 1)
                            && !empty($downlineProStatus['is_active']);
                    ?>

                    <div class="commission-item">

                        <div>
                            <strong><?= safe(activityDisplayName($downline['full_name'] ?? '')) ?></strong>

                            <span>
                                <?= safe($downline['country'] ?: 'No country') ?>
                                •
                                Joined <?= safe(timeAgo($downline['created_at'])) ?>
                            </span>
                        </div>

                        <div class="commission-amount">
                            <?= $downlineIsActivePro ? 'Active Pro' : 'Free/Expired' ?>
                        </div>

                    </div>
                <?php endforeach; ?>

            </div>
        </section>

        <section class="partner-card">
            <h2>Promotion Tips</h2>

            <div class="tips-grid">
                <div class="tip-card">
                    <strong>Share with job seekers</strong>
                    <span>People looking for online jobs are your best audience.</span>
                </div>

                <div class="tip-card">
                    <strong>Use social platforms</strong>
                    <span>Post your link on WhatsApp status, Facebook, Telegram, X, and online groups.</span>
                </div>

                <div class="tip-card">
                    <strong>Use promo materials</strong>
                    <span>Download approved images/videos, copy your caption, and post with your referral link.</span>
                </div>
            </div>
        </section>

    </div>
</main>

<style>
.ref-copy-wrap{
    display:flex;
    align-items:center;
    gap:10px;
    background:#f8fbff;
    border:1px solid #dbeafe;
    border-radius:18px;
    padding:10px;
    margin-top:14px;
}

.ref-link-input{
    flex:1;
    border:none;
    outline:none;
    background:transparent;
    color:#0f172a;
    font-weight:900;
    font-size:1rem;
    min-width:0;
}

.copy-ref-btn{
    border:none;
    background:#1E66F5;
    color:#fff;
    padding:12px 18px;
    border-radius:14px;
    font-weight:900;
    cursor:pointer;
    transition:.2s ease;
}

.copy-ref-btn:hover{
    background:#174fc2;
    transform:translateY(-1px);
}

.copy-status{
    margin-top:10px;
    color:#15803d;
    font-weight:850;
    font-size:.9rem;
    min-height:20px;
}

@media(max-width:640px){
    .ref-copy-wrap{
        flex-direction:column;
        align-items:stretch;
    }

    .copy-ref-btn{
        width:100%;
    }

    .ref-link-input{
        width:100%;
        text-align:center;
        font-size:.9rem;
    }
}
</style>

<script>
function copyReferralLink() {
    const input = document.getElementById('refLinkInput');
    const status = document.getElementById('copyStatus');

    if (!input) {
        return;
    }

    input.focus();
    input.select();
    input.setSelectionRange(0, 99999);

    const textToCopy = input.value;

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(textToCopy).then(function () {
            showCopySuccess(status);
        }).catch(function () {
            fallbackCopy(input, status);
        });
    } else {
        fallbackCopy(input, status);
    }
}

function fallbackCopy(input, status) {
    try {
        const successful = document.execCommand('copy');

        if (successful) {
            showCopySuccess(status);
        } else {
            showCopyManual(status);
        }
    } catch (err) {
        showCopyManual(status);
    }
}

function showCopySuccess(status) {
    if (!status) {
        return;
    }

    status.textContent = 'Referral link copied successfully.';

    setTimeout(function () {
        status.textContent = '';
    }, 3000);
}

function showCopyManual(status) {
    if (!status) {
        return;
    }

    status.textContent = 'Please long-press or Ctrl+C to copy the selected link.';
}
</script>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>