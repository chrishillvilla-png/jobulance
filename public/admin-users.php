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

$pageTitle = 'Admin Users';
$extraCss = ['assets/css/admin-users.css'];

$search = trim((string)($_GET['search'] ?? ''));
$status = trim((string)($_GET['status'] ?? 'all'));

$allowedStatuses = [
    'all',
    'active_pro',
    'expired_pro',
    'free',
    'admin',
    'partner',
    'missing_country'
];

if (!in_array($status, $allowedStatuses, true)) {
    $status = 'all';
}

function adminUserMoney(float $amount, string $currency): string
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
        'UGX' => 'USh ',
        'TZS' => 'TSh ',
        'RWF' => 'RF ',
        'ZMW' => 'ZK ',
        'XAF' => 'FCFA ',
        'XOF' => 'CFA ',
        'AUD' => 'A$',
        'NZD' => 'NZ$',
        'INR' => '₹',
        'PHP' => '₱',
        'PKR' => '₨ ',
        'BDT' => '৳',
        'MYR' => 'RM ',
        'SGD' => 'S$',
        'BRL' => 'R$',
        'MXN' => 'Mex$',
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

function adminUserCurrency(array $member, string $balanceType): string
{
    if ($balanceType === 'offer') {
        $currency = strtoupper(trim((string)($member['offer_balance_currency'] ?? '')));
    } else {
        $currency = strtoupper(trim((string)($member['partnership_balance_currency'] ?? '')));
    }

    if ($currency === '') {
        $currency = strtoupper(trim((string)($member['payout_currency'] ?? DEFAULT_CURRENCY)));
    }

    if ($currency === '') {
        $currency = DEFAULT_CURRENCY;
    }

    return $currency;
}

function adminUserActivePro(array $member): bool
{
    $proStatus = proExpiryStatus($member);

    return userHasActivePro($member) || !empty($proStatus['is_active']);
}

function adminUserProLabel(array $member): string
{
    $proStatus = proExpiryStatus($member);

    if (adminUserActivePro($member)) {
        $daysLeft = isset($proStatus['days_left']) ? (int)$proStatus['days_left'] : null;

        if ($daysLeft !== null) {
            return 'Active Pro • ' . $daysLeft . ' day(s) left';
        }

        return 'Active Pro';
    }

    if ((int)($member['is_pro'] ?? 0) === 1 || !empty($proStatus['is_expired'])) {
        return 'Expired Pro';
    }

    return 'Free';
}

function adminUserPartnerLabel(array $member): string
{
    $partnerStatus = strtolower(trim((string)($member['partner_status'] ?? 'not_partner')));

    if ($partnerStatus === 'active' || (int)($member['partnership_activated'] ?? 0) === 1) {
        return 'Active Partner';
    }

    return 'Not Partner';
}

function adminUserCountryReady(array $member): bool
{
    $country = strtolower(trim((string)($member['country'] ?? '')));

    return $country !== '' && $country !== 'other';
}

$statusLabels = [
    'all' => 'All Users',
    'active_pro' => 'Active Pro',
    'expired_pro' => 'Expired Pro',
    'free' => 'Free',
    'admin' => 'Admin',
    'partner' => 'Partners',
    'missing_country' => 'Missing Country'
];

$sql = "
    SELECT
        users.*,
        referrer.full_name AS referrer_name,
        referrer.email AS referrer_email
    FROM users
    LEFT JOIN users AS referrer ON referrer.id = users.referred_by
    WHERE 1 = 1
";

$params = [];

if ($search !== '') {
    $sql .= "
        AND (
            users.full_name LIKE ?
            OR users.email LIKE ?
            OR users.country LIKE ?
            OR users.referral_code LIKE ?
        )
    ";

    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($status === 'active_pro') {
    $sql .= "
        AND users.is_pro = 1
        AND users.pro_expires_at IS NOT NULL
        AND users.pro_expires_at > NOW()
    ";
} elseif ($status === 'expired_pro') {
    $sql .= "
        AND users.is_pro = 1
        AND (
            users.pro_expires_at IS NULL
            OR users.pro_expires_at <= NOW()
        )
    ";
} elseif ($status === 'free') {
    $sql .= "
        AND (
            users.is_pro = 0
            OR users.is_pro IS NULL
        )
    ";
} elseif ($status === 'admin') {
    $sql .= " AND users.is_admin = 1";
} elseif ($status === 'partner') {
    $sql .= "
        AND (
            users.partner_status = 'active'
            OR users.partnership_activated = 1
        )
    ";
} elseif ($status === 'missing_country') {
    $sql .= "
        AND (
            users.country IS NULL
            OR users.country = ''
            OR users.country = 'Other'
        )
    ";
}

$sql .= " ORDER BY users.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$countStmt = $pdo->query("
    SELECT
        COUNT(*) AS total_users,

        COALESCE(SUM(
            is_pro = 1
            AND pro_expires_at IS NOT NULL
            AND pro_expires_at > NOW()
        ), 0) AS active_pro_users,

        COALESCE(SUM(
            is_pro = 1
            AND (
                pro_expires_at IS NULL
                OR pro_expires_at <= NOW()
            )
        ), 0) AS expired_pro_users,

        COALESCE(SUM(
            is_pro = 0
            OR is_pro IS NULL
        ), 0) AS free_users,

        COALESCE(SUM(is_admin = 1), 0) AS admin_users,

        COALESCE(SUM(
            partner_status = 'active'
            OR partnership_activated = 1
        ), 0) AS partner_users,

        COALESCE(SUM(
            country IS NULL
            OR country = ''
            OR country = 'Other'
        ), 0) AS missing_country_users
    FROM users
");

$counts = $countStmt->fetch(PDO::FETCH_ASSOC);

$partnershipBalanceRows = [];

try {
    $partnershipBalanceStmt = $pdo->query("
        SELECT
            UPPER(COALESCE(NULLIF(partnership_balance_currency, ''), NULLIF(payout_currency, ''), '" . DEFAULT_CURRENCY . "')) AS currency,
            COALESCE(SUM(partnership_balance), 0) AS total_balance
        FROM users
        WHERE partnership_balance > 0
        GROUP BY UPPER(COALESCE(NULLIF(partnership_balance_currency, ''), NULLIF(payout_currency, ''), '" . DEFAULT_CURRENCY . "'))
        ORDER BY currency ASC
    ");

    $partnershipBalanceRows = $partnershipBalanceStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Admin users partnership balance query error: ' . $e->getMessage());
    $partnershipBalanceRows = [];
}

$offerBalanceRows = [];

try {
    $offerBalanceStmt = $pdo->query("
        SELECT
            UPPER(COALESCE(NULLIF(offer_balance_currency, ''), '" . DEFAULT_CURRENCY . "')) AS currency,
            COALESCE(SUM(offer_balance), 0) AS total_balance
        FROM users
        WHERE offer_balance > 0
        GROUP BY UPPER(COALESCE(NULLIF(offer_balance_currency, ''), '" . DEFAULT_CURRENCY . "'))
        ORDER BY currency ASC
    ");

    $offerBalanceRows = $offerBalanceStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Admin users offer balance query error: ' . $e->getMessage());
    $offerBalanceRows = [];
}
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .admin-users-balance-wrap{
        display:grid;
        gap:10px;
        min-width:260px;
    }

    .admin-users-balance{
        display:grid;
        gap:6px;
        padding:14px 16px;
        border-radius:18px;
        background:#f8fbff;
        border:1px solid #dbeafe;
        color:#0f172a;
    }

    .admin-users-balance span{
        color:#64748b;
        font-weight:900;
        font-size:.85rem;
    }

    .admin-users-balance strong{
        font-weight:1000;
        color:#0f172a;
    }

    .balance-mini-list{
        display:flex;
        flex-wrap:wrap;
        gap:7px;
    }

    .balance-mini-pill{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        padding:7px 10px;
        border-radius:999px;
        background:#ffffff;
        border:1px solid #dbeafe;
        color:#0f172a;
        font-weight:900;
        font-size:.84rem;
    }

    .user-badge.expired{
        background:#fff7ed;
        color:#b45309;
        border-color:#fed7aa;
    }

    .user-badge.partner{
        background:#eff6ff;
        color:#1E66F5;
        border-color:#bfdbfe;
    }

    .user-badge.country-missing{
        background:#fef2f2;
        color:#dc2626;
        border-color:#fecaca;
    }

    .admin-user-mini-note{
        margin-top:14px;
        padding:13px 15px;
        border-radius:16px;
        background:#fff7ed;
        border:1px solid #fed7aa;
        color:#9a3412;
        font-weight:800;
        line-height:1.5;
    }

    .admin-users-filter-pills{
        display:flex;
        flex-wrap:wrap;
        gap:10px;
        margin:0 0 18px;
    }

    .admin-users-filter-pills a{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        padding:10px 13px;
        border-radius:999px;
        background:#ffffff;
        border:1px solid #dbeafe;
        color:#334155;
        text-decoration:none;
        font-weight:900;
        font-size:.86rem;
    }

    .admin-users-filter-pills a.active{
        background:#1E66F5;
        border-color:#1E66F5;
        color:#ffffff;
    }

    @media(max-width:760px){
        .admin-users-balance-wrap{
            width:100%;
        }
    }
</style>

<main class="admin-users-page">
    <div class="container">

        <section class="admin-users-hero">
            <div>
                <span class="admin-users-kicker">Admin Users</span>

                <h1>User Management</h1>

                <p>
                    View users, memberships, countries, referral relationships, balances, partner status, and account roles.
                </p>
            </div>

            <a href="admin.php" class="admin-users-back">
                ← Admin Hub
            </a>
        </section>

        <section class="admin-users-stats">

            <a href="admin-users.php?status=all" class="admin-user-stat <?= $status === 'all' ? 'active' : '' ?>">
                <span>Total Users</span>
                <strong><?= number_format((int)($counts['total_users'] ?? 0)) ?></strong>
            </a>

            <a href="admin-users.php?status=active_pro" class="admin-user-stat blue <?= $status === 'active_pro' ? 'active' : '' ?>">
                <span>Active Pro</span>
                <strong><?= number_format((int)($counts['active_pro_users'] ?? 0)) ?></strong>
            </a>

            <a href="admin-users.php?status=expired_pro" class="admin-user-stat <?= $status === 'expired_pro' ? 'active' : '' ?>">
                <span>Expired Pro</span>
                <strong><?= number_format((int)($counts['expired_pro_users'] ?? 0)) ?></strong>
            </a>

            <a href="admin-users.php?status=free" class="admin-user-stat <?= $status === 'free' ? 'active' : '' ?>">
                <span>Free Users</span>
                <strong><?= number_format((int)($counts['free_users'] ?? 0)) ?></strong>
            </a>

            <a href="admin-users.php?status=partner" class="admin-user-stat blue <?= $status === 'partner' ? 'active' : '' ?>">
                <span>Partners</span>
                <strong><?= number_format((int)($counts['partner_users'] ?? 0)) ?></strong>
            </a>

            <a href="admin-users.php?status=admin" class="admin-user-stat green <?= $status === 'admin' ? 'active' : '' ?>">
                <span>Admins</span>
                <strong><?= number_format((int)($counts['admin_users'] ?? 0)) ?></strong>
            </a>

            <a href="admin-users.php?status=missing_country" class="admin-user-stat red <?= $status === 'missing_country' ? 'active' : '' ?>">
                <span>Missing Country</span>
                <strong><?= number_format((int)($counts['missing_country_users'] ?? 0)) ?></strong>
            </a>

        </section>

        <section class="admin-users-card">

            <div class="admin-users-card-head">
                <div>
                    <h2>Users</h2>
                    <p>
                        Current filter:
                        <strong><?= safe($statusLabels[$status] ?? 'All Users') ?></strong>
                    </p>
                </div>

                <div class="admin-users-balance-wrap">
                    <div class="admin-users-balance">
                        <span>Partnership Balances</span>

                        <?php if (!$partnershipBalanceRows): ?>
                            <strong>No balances yet</strong>
                        <?php else: ?>
                            <div class="balance-mini-list">
                                <?php foreach ($partnershipBalanceRows as $balanceRow): ?>
                                    <?php
                                        $currency = strtoupper(trim((string)($balanceRow['currency'] ?? DEFAULT_CURRENCY)));
                                        $amount = (float)($balanceRow['total_balance'] ?? 0);
                                    ?>
                                    <span class="balance-mini-pill">
                                        <?= safe(adminUserMoney($amount, $currency)) ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="admin-users-balance">
                        <span>Offer Balances</span>

                        <?php if (!$offerBalanceRows): ?>
                            <strong>No balances yet</strong>
                        <?php else: ?>
                            <div class="balance-mini-list">
                                <?php foreach ($offerBalanceRows as $balanceRow): ?>
                                    <?php
                                        $currency = strtoupper(trim((string)($balanceRow['currency'] ?? DEFAULT_CURRENCY)));
                                        $amount = (float)($balanceRow['total_balance'] ?? 0);
                                    ?>
                                    <span class="balance-mini-pill">
                                        <?= safe(adminUserMoney($amount, $currency)) ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="admin-users-filter-pills">
                <?php foreach ($statusLabels as $filterKey => $filterLabel): ?>
                    <a
                        href="admin-users.php?status=<?= safe($filterKey) ?>"
                        class="<?= $status === $filterKey ? 'active' : '' ?>"
                    >
                        <?= safe($filterLabel) ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <form method="get" class="admin-users-search">
                <input type="hidden" name="status" value="<?= safe($status) ?>">

                <input
                    type="text"
                    name="search"
                    value="<?= safe($search) ?>"
                    placeholder="Search name, email, country, referral code..."
                >

                <button type="submit">
                    Search
                </button>

                <?php if ($search !== ''): ?>
                    <a
                        href="admin-users.php?status=<?= safe($status) ?>"
                        style="display:inline-flex;align-items:center;justify-content:center;padding:12px 16px;border-radius:14px;background:#0f172a;color:#fff;text-decoration:none;font-weight:950;"
                    >
                        Reset
                    </a>
                <?php endif; ?>
            </form>

            <div class="admin-users-list">

                <?php if (!$users): ?>
                    <div class="empty-users">
                        No users found.
                    </div>
                <?php endif; ?>

                <?php foreach ($users as $member): ?>
                    <?php
                        $memberProStatus = proExpiryStatus($member);
                        $memberIsActivePro = adminUserActivePro($member);
                        $memberCountryReady = adminUserCountryReady($member);
                        $memberPartnerLabel = adminUserPartnerLabel($member);

                        $memberPartnershipCurrency = adminUserCurrency($member, 'partnership');
                        $memberOfferCurrency = adminUserCurrency($member, 'offer');
                    ?>

                    <article class="admin-user-item">

                        <div class="admin-user-top">

                            <div class="admin-user-identity">
                                <div class="admin-user-avatar">
                                    <?= safe(userInitial($member['full_name'])) ?>
                                </div>

                                <div>
                                    <h3><?= safe($member['full_name'] ?: 'Unnamed User') ?></h3>
                                    <span><?= safe($member['email']) ?></span>
                                </div>
                            </div>

                            <div class="admin-user-badges">

                                <?php if ((int)$member['is_admin'] === 1): ?>
                                    <span class="user-badge admin">Admin</span>
                                <?php endif; ?>

                                <?php if ($memberIsActivePro): ?>
                                    <span class="user-badge pro">Active Pro</span>
                                <?php elseif ((int)($member['is_pro'] ?? 0) === 1 || !empty($memberProStatus['is_expired'])): ?>
                                    <span class="user-badge expired">Expired Pro</span>
                                <?php else: ?>
                                    <span class="user-badge free">Free</span>
                                <?php endif; ?>

                                <?php if ($memberPartnerLabel === 'Active Partner'): ?>
                                    <span class="user-badge partner">Partner</span>
                                <?php endif; ?>

                                <?php if (!$memberCountryReady): ?>
                                    <span class="user-badge country-missing">Country Missing</span>
                                <?php endif; ?>

                            </div>

                        </div>

                        <div class="admin-user-grid">

                            <div>
                                <span>Country</span>
                                <strong><?= safe($member['country'] ?: 'Not set') ?></strong>
                            </div>

                            <div>
                                <span>Pro Status</span>
                                <strong><?= safe(adminUserProLabel($member)) ?></strong>
                            </div>

                            <div>
                                <span>Partner Status</span>
                                <strong><?= safe($memberPartnerLabel) ?></strong>
                            </div>

                            <div>
                                <span>Partnership Balance</span>
                                <strong><?= safe(adminUserMoney((float)($member['partnership_balance'] ?? 0), $memberPartnershipCurrency)) ?></strong>
                            </div>

                            <div>
                                <span>Offer Balance</span>
                                <strong><?= safe(adminUserMoney((float)($member['offer_balance'] ?? 0), $memberOfferCurrency)) ?></strong>
                            </div>

                            <div>
                                <span>Payout Currency</span>
                                <strong><?= safe(strtoupper(trim((string)($member['payout_currency'] ?? DEFAULT_CURRENCY)))) ?></strong>
                            </div>

                            <div>
                                <span>Points</span>
                                <strong><?= number_format((int)($member['points'] ?? 0)) ?>J</strong>
                            </div>

                            <div>
                                <span>Referral Code</span>
                                <strong><?= safe($member['referral_code'] ?: 'None') ?></strong>
                            </div>

                            <div>
                                <span>Referred By</span>
                                <strong><?= safe($member['referrer_name'] ?: 'Direct signup') ?></strong>
                            </div>

                            <div>
                                <span>Joined</span>
                                <strong><?= safe(timeAgo($member['created_at'])) ?></strong>
                            </div>

                        </div>

                        <?php if (!$memberCountryReady): ?>
                            <div class="admin-user-mini-note">
                                This user has not selected a valid country yet. Withdrawals should remain blocked until profile country is completed.
                            </div>
                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            </div>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>