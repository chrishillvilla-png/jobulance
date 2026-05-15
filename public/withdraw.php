<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';
require_once __DIR__ . '/../app/includes/wallet-balance.php';

requireLogin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

$pdo = getJobulanceDB();

$pageTitle = 'Withdraw Earnings';
$extraCss = ['assets/css/withdraw.css'];

$userId = (int)$user['id'];

$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

$error = '';
$success = '';

$userCountry = trim((string)($user['country'] ?? ''));
$userCountryIsReady = ($userCountry !== '' && strtolower($userCountry) !== 'other');

function withdrawalCurrencySymbol(string $currency): string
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

    return $symbols[$currency] ?? ($currency . ' ');
}

function withdrawalMoney(float $amount, string $currency): string
{
    return withdrawalCurrencySymbol($currency) . number_format($amount, 2);
}

function withdrawalMinimumForCurrency(string $currency): float
{
    $currency = strtoupper(trim($currency));

    return match ($currency) {
        'NGN' => 10000.00,
        default => 10.00,
    };
}

function withdrawalPendingAmount(PDO $pdo, int $userId, string $balanceType, string $currency): float
{
    $currency = strtoupper(trim($currency));

    try {
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM withdrawal_requests
            WHERE user_id = ?
            AND balance_type = ?
            AND UPPER(COALESCE(NULLIF(currency, ''), ?)) = ?
            AND status IN ('pending', 'approved', 'processing')
        ");

        $stmt->execute([
            $userId,
            $balanceType,
            $currency,
            $currency
        ]);

        return (float)$stmt->fetchColumn();

    } catch (Throwable $e) {
        error_log('Pending withdrawal amount error: ' . $e->getMessage());
        return 0.00;
    }
}

function cleanWithdrawalText(string $value, int $maxLength): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/u', ' ', $value);

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength);
    }

    return substr($value, 0, $maxLength);
}

function cleanWithdrawalLongText(string $value, int $maxLength): string
{
    $value = trim($value);

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength);
    }

    return substr($value, 0, $maxLength);
}

function buildWithdrawalDetailsSummary(array $data): string
{
    $method = $data['payment_method'] ?? '';
    $lines = [];

    $lines[] = 'Payment Method: ' . $method;
    $lines[] = 'Payout Country: ' . ($data['payout_country'] ?? '');
    $lines[] = 'Account Name: ' . ($data['account_name'] ?? '');

    if ($method === 'Bank Transfer') {
        $lines[] = 'Bank Country: ' . ($data['payout_country'] ?? '');
        $lines[] = 'Bank Name: ' . ($data['bank_name'] ?? '');
        $lines[] = 'Account Number: ' . ($data['account_number'] ?? '');

        if (!empty($data['iban'])) {
            $lines[] = 'IBAN: ' . $data['iban'];
        }

        if (!empty($data['swift_code'])) {
            $lines[] = 'SWIFT/BIC: ' . $data['swift_code'];
        }
    }

    if ($method === 'PayPal') {
        $lines[] = 'PayPal Email: ' . ($data['paypal_email'] ?? '');
    }

    if ($method === 'Wise') {
        $lines[] = 'Wise Email: ' . ($data['wise_email'] ?? '');
        $lines[] = 'Wise Country: ' . ($data['payout_country'] ?? '');
    }

    if ($method === 'Mobile Money') {
        $lines[] = 'Mobile Money Country: ' . ($data['payout_country'] ?? '');
        $lines[] = 'Provider/Network: ' . ($data['mobile_money_provider'] ?? '');
        $lines[] = 'Mobile Money Number: ' . ($data['mobile_money_number'] ?? '');
    }

    if ($method === 'Other') {
        $lines[] = 'Details: ' . ($data['account_details_manual'] ?? '');
    }

    if (!empty($data['payout_extra_note'])) {
        $lines[] = 'Extra Note: ' . $data['payout_extra_note'];
    }

    return implode("\n", array_filter($lines, function ($line) {
        return trim($line) !== '';
    }));
}

function oldWithdrawalValue(array $old, string $key): string
{
    return (string)($old[$key] ?? '');
}

function selectedWithdrawalOption(array $old, string $key, string $value): string
{
    return oldWithdrawalValue($old, $key) === $value ? 'selected' : '';
}

$old = [
    'balance_type' => '',
    'amount' => '',
    'payment_method' => '',
    'account_name' => '',
    'bank_name' => '',
    'account_number' => '',
    'iban' => '',
    'swift_code' => '',
    'paypal_email' => '',
    'wise_email' => '',
    'mobile_money_provider' => '',
    'mobile_money_number' => '',
    'account_details_manual' => '',
    'payout_extra_note' => '',
];

$partnershipBalance = walletBalanceWithFallback(
    $pdo,
    $user,
    'partnership'
);

$offerBalance = walletBalanceWithFallback(
    $pdo,
    $user,
    'withdrawable'
);

$partnershipCurrency = strtoupper(trim((string)($user['partnership_balance_currency'] ?? '')));

if ($partnershipCurrency === '') {
    $partnershipCurrency = strtoupper(trim((string)($user['payout_currency'] ?? DEFAULT_CURRENCY)));
}

if ($partnershipCurrency === '') {
    $partnershipCurrency = DEFAULT_CURRENCY;
}

$offerCurrency = strtoupper(trim((string)($user['offer_balance_currency'] ?? DEFAULT_CURRENCY)));

if ($offerCurrency === '') {
    $offerCurrency = DEFAULT_CURRENCY;
}

$pendingPartnership = withdrawalPendingAmount($pdo, $userId, 'partnership', $partnershipCurrency);
$pendingOffer = withdrawalPendingAmount($pdo, $userId, 'offer', $offerCurrency);

$availablePartnership = max(0, $partnershipBalance - $pendingPartnership);
$availableOffer = max(0, $offerBalance - $pendingOffer);

$partnershipMinimum = withdrawalMinimumForCurrency($partnershipCurrency);
$offerMinimum = withdrawalMinimumForCurrency($offerCurrency);

$canWithdrawPartnership = $isPro && $availablePartnership >= $partnershipMinimum;
$canWithdrawOffer = $availableOffer >= $offerMinimum;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $old['balance_type'] = trim((string)($_POST['balance_type'] ?? ''));
    $old['amount'] = trim((string)($_POST['amount'] ?? ''));
    $old['payment_method'] = trim((string)($_POST['payment_method'] ?? ''));
    $old['account_name'] = cleanWithdrawalText((string)($_POST['account_name'] ?? ''), 120);
    $old['bank_name'] = cleanWithdrawalText((string)($_POST['bank_name'] ?? ''), 160);
    $old['account_number'] = cleanWithdrawalText((string)($_POST['account_number'] ?? ''), 120);
    $old['iban'] = cleanWithdrawalText((string)($_POST['iban'] ?? ''), 120);
    $old['swift_code'] = strtoupper(cleanWithdrawalText((string)($_POST['swift_code'] ?? ''), 80));
    $old['paypal_email'] = cleanWithdrawalText((string)($_POST['paypal_email'] ?? ''), 180);
    $old['wise_email'] = cleanWithdrawalText((string)($_POST['wise_email'] ?? ''), 180);
    $old['mobile_money_provider'] = cleanWithdrawalText((string)($_POST['mobile_money_provider'] ?? ''), 120);
    $old['mobile_money_number'] = cleanWithdrawalText((string)($_POST['mobile_money_number'] ?? ''), 120);
    $old['account_details_manual'] = cleanWithdrawalLongText((string)($_POST['account_details_manual'] ?? ''), 1200);
    $old['payout_extra_note'] = cleanWithdrawalLongText((string)($_POST['payout_extra_note'] ?? ''), 1200);

    $amount = (float)$old['amount'];
    $balanceType = $old['balance_type'];
    $paymentMethod = $old['payment_method'];

    if (!in_array($balanceType, ['partnership', 'offer'], true)) {
        $balanceType = '';
    }

    if (!in_array($paymentMethod, ['Bank Transfer', 'PayPal', 'Wise', 'Mobile Money', 'Other'], true)) {
        $paymentMethod = '';
    }

    $selectedBalance = $balanceType === 'offer'
        ? $availableOffer
        : $availablePartnership;

    $currency = $balanceType === 'offer'
        ? $offerCurrency
        : $partnershipCurrency;

    $minimumWithdrawal = withdrawalMinimumForCurrency($currency);

    $bankCountry = $userCountryIsReady ? $userCountry : '';
    $mobileMoneyCountry = $userCountryIsReady ? $userCountry : '';

    $summaryData = [
        'payment_method' => $paymentMethod,
        'payout_country' => $userCountry,
        'account_name' => $old['account_name'],
        'bank_name' => $old['bank_name'],
        'account_number' => $old['account_number'],
        'iban' => $old['iban'],
        'swift_code' => $old['swift_code'],
        'paypal_email' => $old['paypal_email'],
        'wise_email' => $old['wise_email'],
        'mobile_money_provider' => $old['mobile_money_provider'],
        'mobile_money_number' => $old['mobile_money_number'],
        'account_details_manual' => $old['account_details_manual'],
        'payout_extra_note' => $old['payout_extra_note'],
    ];

    $accountDetails = buildWithdrawalDetailsSummary($summaryData);

    if (!$userCountryIsReady) {
        $error = 'Please complete your country in your profile before requesting withdrawal. Withdrawal country is locked to your verified profile country.';
    } elseif ($balanceType === '') {
        $error = 'Please select the balance you want to withdraw from.';
    } elseif ($balanceType === 'partnership' && !$isPro) {
        $error = 'Partnership withdrawals require active Pro membership. You can renew Pro to withdraw partnership earnings.';
    } elseif ($amount <= 0) {
        $error = 'Please enter a valid withdrawal amount.';
    } elseif ($amount < $minimumWithdrawal) {
        $error = 'Minimum withdrawal amount is ' . withdrawalMoney($minimumWithdrawal, $currency) . '.';
    } elseif ($amount > $selectedBalance) {
        $error = 'You cannot withdraw more than your selected available balance. Pending withdrawals are already reserved.';
    } elseif ($paymentMethod === '') {
        $error = 'Please select a payment method.';
    } elseif ($old['account_name'] === '') {
        $error = 'Please enter the account name.';
    } elseif ($paymentMethod === 'Bank Transfer' && ($old['bank_name'] === '' || $old['account_number'] === '')) {
        $error = 'For bank transfer, please provide bank name and account number.';
    } elseif ($paymentMethod === 'PayPal' && ($old['paypal_email'] === '' || !filter_var($old['paypal_email'], FILTER_VALIDATE_EMAIL))) {
        $error = 'Please provide a valid PayPal email address.';
    } elseif ($paymentMethod === 'Wise' && ($old['wise_email'] === '' || !filter_var($old['wise_email'], FILTER_VALIDATE_EMAIL))) {
        $error = 'For Wise, please provide a valid Wise email.';
    } elseif ($paymentMethod === 'Mobile Money' && ($old['mobile_money_provider'] === '' || $old['mobile_money_number'] === '')) {
        $error = 'For mobile money, please provide provider/network and mobile money number.';
    } elseif ($paymentMethod === 'Other' && $old['account_details_manual'] === '') {
        $error = 'Please provide payout details for the selected payment method.';
    } else {

        try {
            $stmt = $pdo->prepare("
                INSERT INTO withdrawal_requests
                (
                    user_id,
                    balance_type,
                    amount,
                    currency,
                    payment_method,
                    bank_country,
                    bank_name,
                    account_name,
                    account_number,
                    iban,
                    swift_code,
                    paypal_email,
                    wise_email,
                    mobile_money_provider,
                    mobile_money_number,
                    mobile_money_country,
                    account_details,
                    payout_extra_note,
                    status,
                    requested_at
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
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    'pending',
                    NOW()
                )
            ");

            $stmt->execute([
                $userId,
                $balanceType,
                $amount,
                $currency,
                $paymentMethod,
                $bankCountry,
                $old['bank_name'],
                $old['account_name'],
                $old['account_number'],
                $old['iban'],
                $old['swift_code'],
                $old['paypal_email'],
                $old['wise_email'],
                $old['mobile_money_provider'],
                $old['mobile_money_number'],
                $mobileMoneyCountry,
                $accountDetails,
                $old['payout_extra_note']
            ]);

            $withdrawalRequestId = (int)$pdo->lastInsertId();

            /*
            |--------------------------------------------------------------------------
            | Reserve Funds Immediately
            |--------------------------------------------------------------------------
            */
            walletAddTransaction(
                $pdo,
                $userId,
                'hold',
                $balanceType === 'offer'
                    ? 'withdrawable'
                    : 'partnership',
                $balanceType === 'offer'
                    ? 'cpa'
                    : 'referral',
                $amount,
                $currency,
                'approved',
                null,
                'withdrawal_hold_' . $withdrawalRequestId,
                'withdrawal_requests',
                $withdrawalRequestId,
                'Funds reserved for withdrawal request.'
            );

            createActivity(
                'withdrawal_request',
                activityCountryIcon($user['country'] ?? '') . ' ' . activityDisplayName($user['full_name'] ?? '') . ' requested a withdrawal',
                $user['country'] ?? '',
                activityCountryIcon($user['country'] ?? '')
            );

            redirect('withdraw.php?request=success');

        } catch (Throwable $e) {
            error_log('Withdrawal request error: ' . $e->getMessage());
            $error = 'Withdrawal request could not be submitted. Please try again.';
        }
    }
}

if (($_GET['request'] ?? '') === 'success') {
    $success = 'Withdrawal request submitted successfully. Admin will review it manually.';
}

$historyStmt = $pdo->prepare("
    SELECT *
    FROM withdrawal_requests
    WHERE user_id = ?
    ORDER BY requested_at DESC, id DESC
    LIMIT 10
");

$historyStmt->execute([$userId]);
$withdrawals = $historyStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="withdraw-page">
    <div class="container">

        <section class="withdraw-hero">
            <div>
                <span class="withdraw-kicker">Withdraw Earnings</span>
                <h1>Request payout from your available balances</h1>
                <p>
                    Submit your payout details carefully. Withdrawals are reviewed and processed manually by admin.
                    Pending withdrawals are reserved until they are paid or rejected.
                </p>
            </div>

            <div class="withdraw-balance-card">
                <span>Available to Withdraw</span>
                <strong>
                    <?= safe(withdrawalMoney($availablePartnership, $partnershipCurrency)) ?>
                    +
                    <?= safe(withdrawalMoney($availableOffer, $offerCurrency)) ?>
                </strong>
                <small>
                    Partnership: <?= safe(withdrawalMoney($availablePartnership, $partnershipCurrency)) ?>
                    • Offers: <?= safe(withdrawalMoney($availableOffer, $offerCurrency)) ?>
                </small>
            </div>
        </section>

        <?php if (!$userCountryIsReady): ?>
            <div class="alert error">
                Please complete your profile country before requesting withdrawal.
                Withdrawal country is locked to your profile country for account safety.
                <a href="<?= safe(publicUrl('complete-profile.php')) ?>" style="font-weight:900;color:#E74C3C;text-decoration:none;">
                    Complete Profile
                </a>
            </div>
        <?php endif; ?>

        <?php if ($userCountryIsReady): ?>
            <div class="alert info">
                Your withdrawal country is locked to your profile country:
                <strong><?= safe($userCountry) ?></strong>.
                If you relocate in the future, you will need to request a country change through support/admin verification.
            </div>
        <?php endif; ?>

        <?php if (!empty($proStatus['is_expired']) && !$isPro): ?>
            <div class="alert info">
                Your Pro access has expired. You may still withdraw eligible offer earnings.
                Partnership withdrawals require Pro renewal.
            </div>
        <?php endif; ?>

        <?php if ($pendingPartnership > 0 || $pendingOffer > 0): ?>
            <div class="alert info">
                You currently have reserved pending withdrawals:
                Partnership <?= safe(withdrawalMoney($pendingPartnership, $partnershipCurrency)) ?>,
                Offers <?= safe(withdrawalMoney($pendingOffer, $offerCurrency)) ?>.
                These amounts were already removed from your available withdrawal balance until admin pays or rejects them.
            </div>
        <?php endif; ?>

        <?php if (!$canWithdrawPartnership && $availablePartnership > 0 && !$isPro): ?>
            <div class="alert info">
                You have partnership earnings available, but partnership withdrawals require active Pro membership.
                Renew Pro when you are ready to request payout from partnership balance.
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <div class="withdraw-grid">

            <section class="withdraw-card">
                <h2>Withdrawal Request</h2>
                <p>
                    Select the balance you want to withdraw from, enter an amount within your available balance,
                    then choose the payout method that matches your account.
                    Required fields are marked with <span class="required-star">*</span>.
                </p>

                <form method="post" class="withdraw-form" id="withdrawForm">

                    <div class="form-group">
                        <label>Withdraw From <span class="required-star">*</span></label>
                        <select name="balance_type" class="form-control" required <?= !$userCountryIsReady ? 'disabled' : '' ?>>
                            <option value="">Select balance</option>

                            <option value="partnership"
                                <?= selectedWithdrawalOption($old, 'balance_type', 'partnership') ?>
                                <?= (!$isPro || $availablePartnership < $partnershipMinimum) ? 'disabled' : '' ?>
                            >
                                Partnership Balance - <?= safe(withdrawalMoney($availablePartnership, $partnershipCurrency)) ?>
                                <?= $isPro ? '' : '(Pro required)' ?>
                                <?= ($isPro && $availablePartnership < $partnershipMinimum) ? '(Below minimum)' : '' ?>
                            </option>

                            <option value="offer"
                                <?= selectedWithdrawalOption($old, 'balance_type', 'offer') ?>
                                <?= ($availableOffer < $offerMinimum) ? 'disabled' : '' ?>
                            >
                                Offer Balance - <?= safe(withdrawalMoney($availableOffer, $offerCurrency)) ?>
                                <?= ($availableOffer < $offerMinimum) ? '(Below minimum)' : '' ?>
                            </option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Amount <span class="required-star">*</span></label>
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            name="amount"
                            class="form-control"
                            placeholder="10.00"
                            value="<?= safe(oldWithdrawalValue($old, 'amount')) ?>"
                            required
                            <?= !$userCountryIsReady ? 'disabled' : '' ?>
                        >
                        <small class="form-help">
                            Minimum withdrawal:
                            <?= safe(withdrawalMoney($partnershipMinimum, $partnershipCurrency)) ?>
                            for partnership balance,
                            <?= safe(withdrawalMoney($offerMinimum, $offerCurrency)) ?>
                            for offer balance.
                            Pending withdrawals are already reserved.
                        </small>
                    </div>

                    <div class="form-group">
                        <label>Locked Payout Country</label>
                        <input
                            type="text"
                            class="form-control locked-country-input"
                            value="<?= safe($userCountryIsReady ? $userCountry : 'Country not set') ?>"
                            readonly
                        >
                        <small class="form-help">
                            This country comes from your profile and cannot be changed during withdrawal.
                        </small>
                    </div>

                    <div class="form-group">
                        <label>Payment Method <span class="required-star">*</span></label>
                        <select name="payment_method" class="form-control" id="paymentMethod" required <?= !$userCountryIsReady ? 'disabled' : '' ?>>
                            <option value="">Select method</option>
                            <option value="Bank Transfer" <?= selectedWithdrawalOption($old, 'payment_method', 'Bank Transfer') ?>>Bank Transfer</option>
                            <option value="PayPal" <?= selectedWithdrawalOption($old, 'payment_method', 'PayPal') ?>>PayPal</option>
                            <option value="Wise" <?= selectedWithdrawalOption($old, 'payment_method', 'Wise') ?>>Wise</option>
                            <option value="Mobile Money" <?= selectedWithdrawalOption($old, 'payment_method', 'Mobile Money') ?>>Mobile Money</option>
                            <option value="Other" <?= selectedWithdrawalOption($old, 'payment_method', 'Other') ?>>Other</option>
                        </select>
                    </div>

                    <div class="form-group payout-field common-field">
                        <label>Account Name <span class="required-star">*</span></label>
                        <input
                            type="text"
                            name="account_name"
                            class="form-control"
                            maxlength="120"
                            placeholder="Name on the receiving account"
                            value="<?= safe(oldWithdrawalValue($old, 'account_name')) ?>"
                            required
                            <?= !$userCountryIsReady ? 'disabled' : '' ?>
                        >
                    </div>

                    <div class="payout-method-box payout-bank" data-method-box="Bank Transfer">
                        <h3>Bank Transfer Details</h3>

                        <div class="locked-country-box">
                            Bank country will be processed as:
                            <strong><?= safe($userCountryIsReady ? $userCountry : 'Country not set') ?></strong>
                        </div>

                        <div class="form-group">
                            <label>Bank Name <span class="required-star">*</span></label>
                            <input
                                type="text"
                                name="bank_name"
                                class="form-control method-required"
                                maxlength="160"
                                placeholder="Example: GTBank, Chase, Barclays"
                                value="<?= safe(oldWithdrawalValue($old, 'bank_name')) ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label>Account Number <span class="required-star">*</span></label>
                            <input
                                type="text"
                                name="account_number"
                                class="form-control method-required"
                                maxlength="120"
                                placeholder="Account number"
                                value="<?= safe(oldWithdrawalValue($old, 'account_number')) ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label>IBAN <small>(optional)</small></label>
                            <input
                                type="text"
                                name="iban"
                                class="form-control"
                                maxlength="120"
                                placeholder="Required for some international transfers"
                                value="<?= safe(oldWithdrawalValue($old, 'iban')) ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label>SWIFT / BIC <small>(optional)</small></label>
                            <input
                                type="text"
                                name="swift_code"
                                class="form-control"
                                maxlength="80"
                                placeholder="Required for some international transfers"
                                value="<?= safe(oldWithdrawalValue($old, 'swift_code')) ?>"
                            >
                        </div>
                    </div>

                    <div class="payout-method-box payout-paypal" data-method-box="PayPal">
                        <h3>PayPal Details</h3>

                        <div class="form-group">
                            <label>PayPal Email <span class="required-star">*</span></label>
                            <input
                                type="email"
                                name="paypal_email"
                                class="form-control method-required"
                                maxlength="180"
                                placeholder="yourpaypal@email.com"
                                value="<?= safe(oldWithdrawalValue($old, 'paypal_email')) ?>"
                            >
                        </div>
                    </div>

                    <div class="payout-method-box payout-wise" data-method-box="Wise">
                        <h3>Wise Details</h3>

                        <div class="locked-country-box">
                            Wise payout country will be processed as:
                            <strong><?= safe($userCountryIsReady ? $userCountry : 'Country not set') ?></strong>
                        </div>

                        <div class="form-group">
                            <label>Wise Email <span class="required-star">*</span></label>
                            <input
                                type="email"
                                name="wise_email"
                                class="form-control method-required"
                                maxlength="180"
                                placeholder="yourwise@email.com"
                                value="<?= safe(oldWithdrawalValue($old, 'wise_email')) ?>"
                            >
                        </div>
                    </div>

                    <div class="payout-method-box payout-mobile" data-method-box="Mobile Money">
                        <h3>Mobile Money Details</h3>

                        <div class="locked-country-box">
                            Mobile money country will be processed as:
                            <strong><?= safe($userCountryIsReady ? $userCountry : 'Country not set') ?></strong>
                        </div>

                        <div class="form-group">
                            <label>Provider / Network <span class="required-star">*</span></label>
                            <input
                                type="text"
                                name="mobile_money_provider"
                                class="form-control method-required"
                                maxlength="120"
                                placeholder="Example: MTN, M-Pesa, Airtel Money"
                                value="<?= safe(oldWithdrawalValue($old, 'mobile_money_provider')) ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label>Mobile Money Number <span class="required-star">*</span></label>
                            <input
                                type="text"
                                name="mobile_money_number"
                                class="form-control method-required"
                                maxlength="120"
                                placeholder="Mobile money phone number"
                                value="<?= safe(oldWithdrawalValue($old, 'mobile_money_number')) ?>"
                            >
                        </div>
                    </div>

                    <div class="payout-method-box payout-other" data-method-box="Other">
                        <h3>Other Payment Details</h3>

                        <div class="form-group">
                            <label>Payment Details <span class="required-star">*</span></label>
                            <textarea
                                name="account_details_manual"
                                class="form-control method-required"
                                rows="5"
                                maxlength="1200"
                                placeholder="Enter all details needed to process this payment method."
                            ><?= safe(oldWithdrawalValue($old, 'account_details_manual')) ?></textarea>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Extra Note <small>(optional)</small></label>
                        <textarea
                            name="payout_extra_note"
                            class="form-control"
                            rows="3"
                            maxlength="1200"
                            placeholder="Any extra payout instruction admin should know."
                            <?= !$userCountryIsReady ? 'disabled' : '' ?>
                        ><?= safe(oldWithdrawalValue($old, 'payout_extra_note')) ?></textarea>
                    </div>

                    <button type="submit" class="withdraw-btn" <?= !$userCountryIsReady ? 'disabled' : '' ?>>
                        Submit Withdrawal Request
                    </button>

                </form>
            </section>

            <aside class="withdraw-card">
                <h2>Withdrawal Rules</h2>

                <div class="withdraw-history">
                    <div class="withdrawal-item">
                        <div>
                            <strong>Offer Balance</strong>
                            <span>Can be withdrawn after rewards are approved and the available amount reaches the minimum, even without active Pro.</span>
                        </div>
                    </div>

                    <div class="withdrawal-item">
                        <div>
                            <strong>Partnership Balance</strong>
                            <span>Requires active Pro membership and must reach the minimum available withdrawal amount.</span>
                        </div>
                    </div>

                    <div class="withdrawal-item">
                        <div>
                            <strong>Locked Country</strong>
                            <span>Your payout country is taken from your profile and cannot be changed from the withdrawal form.</span>
                        </div>
                    </div>

                    <div class="withdrawal-item">
                        <div>
                            <strong>Country Change</strong>
                            <span>If you relocate, request a country change through support/admin verification before withdrawal.</span>
                        </div>
                    </div>

                    <div class="withdrawal-item">
                        <div>
                            <strong>Minimum Withdrawal</strong>
                            <span>₦10,000 for NGN balances. $10 or equivalent platform minimum for other supported currencies.</span>
                        </div>
                    </div>
                </div>
            </aside>

        </div>

        <section class="withdraw-card" style="margin-top:24px;">
            <h2>Withdrawal History</h2>

            <div class="withdraw-history">

                <?php if (!$withdrawals): ?>
                    <div class="empty-withdrawal">
                        No withdrawal requests yet.
                    </div>
                <?php endif; ?>

                <?php foreach ($withdrawals as $withdrawal): ?>
                    <?php
                        $historyCurrency = strtoupper(trim((string)($withdrawal['currency'] ?? DEFAULT_CURRENCY)));

                        if ($historyCurrency === '') {
                            $historyCurrency = DEFAULT_CURRENCY;
                        }

                        $historyTypeRaw = strtolower(trim((string)($withdrawal['balance_type'] ?? 'partnership')));
                        $historyType = $historyTypeRaw === 'offer' ? 'Offer' : 'Partnership';
                        $historyStatus = strtolower((string)($withdrawal['status'] ?? 'pending'));
                    ?>

                    <div class="withdrawal-item">
                        <div>
                            <strong>
                                <?= safe(withdrawalMoney((float)$withdrawal['amount'], $historyCurrency)) ?>
                            </strong>
                            <span>
                                <?= safe($historyType) ?> •
                                <?= safe(ucfirst($historyStatus)) ?>
                                • <?= safe(timeAgo($withdrawal['requested_at'] ?? null)) ?>
                            </span>
                        </div>

                        <small class="status-badge status-<?= safe($historyStatus) ?>">
                            <?= safe(ucfirst($historyStatus)) ?>
                        </small>
                    </div>
                <?php endforeach; ?>

            </div>
        </section>

    </div>
</main>

<style>
    .required-star{
        color:#E74C3C;
        font-weight:1000;
    }

    .locked-country-input{
        background:#f8fbff !important;
        border-color:#bfdbfe !important;
        color:#0f172a !important;
        font-weight:900;
    }

    .locked-country-box{
        margin-bottom:14px;
        padding:12px 14px;
        border-radius:16px;
        background:#eff6ff;
        border:1px solid #bfdbfe;
        color:#1e3a8a;
        font-weight:850;
        line-height:1.5;
    }

    .locked-country-box strong{
        font-weight:1000;
    }

    .payout-method-box{
        display:none;
        margin:18px 0;
        padding:18px;
        border-radius:20px;
        background:#f8fbff;
        border:1px solid #dbeafe;
    }

    .payout-method-box.active{
        display:block;
    }

    .payout-method-box h3{
        margin:0 0 14px;
        color:#0f172a;
        font-size:1.05rem;
        font-weight:950;
    }

    .payout-method-box small,
    .form-group small{
        color:#64748b;
        font-weight:750;
    }

    .withdraw-btn:disabled,
    .form-control:disabled{
        opacity:.65;
        cursor:not-allowed;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const methodSelect = document.getElementById('paymentMethod');
    const methodBoxes = document.querySelectorAll('[data-method-box]');

    function setRequiredFields(box, isActive) {
        box.querySelectorAll('.method-required').forEach(function (field) {
            if (isActive) {
                field.setAttribute('required', 'required');
            } else {
                field.removeAttribute('required');
            }
        });
    }

    function updateMethodFields() {
        const selected = methodSelect ? methodSelect.value : '';

        methodBoxes.forEach(function (box) {
            const method = box.getAttribute('data-method-box');
            const isActive = method === selected;

            box.classList.toggle('active', isActive);
            setRequiredFields(box, isActive);
        });
    }

    if (methodSelect) {
        methodSelect.addEventListener('change', updateMethodFields);
        updateMethodFields();
    }
});
</script>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>