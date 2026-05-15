<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

requireLogin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

$pageTitle = 'Upgrade to Pro';
$extraCss = ['assets/css/pay.css'];

$userId = (int)$user['id'];

$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

$countryForPayment = strtolower(trim((string)($user['country'] ?? '')));

if ($countryForPayment === '' || $countryForPayment === 'other') {
    redirect(publicUrl('complete-profile.php?reason=country_required'));
}

$basePrice = getProPriceForUser($user);

$countryLabel = trim((string)($user['country'] ?? ''));

if ($countryLabel === '') {
    $countryLabel = 'your country';
}

function payMoneyLabel(float $amount, string $currency): string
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
        'IDR' => 'Rp ',
        'MYR' => 'RM ',
        'SGD' => 'S$',
        'BRL' => 'R$',
        'MXN' => 'Mex$',
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

function payPricingTierFromBase(array $basePrice): string
{
    $currency = strtoupper(trim((string)($basePrice['currency'] ?? 'USD')));
    $amount = (float)($basePrice['amount'] ?? 10);

    if ($currency === 'NGN') {
        return 'tier3';
    }

    if ($amount <= 5.50) {
        return 'tier3';
    }

    if ($amount <= 7.50) {
        return 'tier2';
    }

    return 'tier1';
}

function payPlanOptions(array $basePrice): array
{
    $currency = strtoupper(trim((string)($basePrice['currency'] ?? 'USD')));

    if ($currency === '') {
        $currency = 'USD';
    }

    $monthlyAmount = (float)($basePrice['amount'] ?? 10);
    $tier = payPricingTierFromBase($basePrice);

    /*
    |--------------------------------------------------------------------------
    | Pro Plan Pricing
    |--------------------------------------------------------------------------
    | Tier 1: Monthly 10, Quarterly 27, Yearly 89
    | Tier 2: Monthly existing country price, Quarterly 19, Yearly 63
    | Tier 3: Monthly existing country price, Quarterly 13, Yearly 44
    |
    | Nigeria exception:
    | - Monthly remains in NGN using configured monthly price.
    | - Quarterly and yearly use Tier 3 USD pricing: $13 and $44.
    |--------------------------------------------------------------------------
    */
    if ($tier === 'tier2') {
        $quarterlyAmount = 19.00;
        $yearlyAmount = 63.00;
    } elseif ($tier === 'tier3') {
        $quarterlyAmount = 13.00;
        $yearlyAmount = 44.00;
    } else {
        $quarterlyAmount = 27.00;
        $yearlyAmount = 89.00;
    }

    $longPlanCurrency = ($currency === 'NGN') ? 'USD' : $currency;

    return [
        [
            'key' => 'monthly',
            'title' => 'Monthly',
            'subtitle' => '30 days access',
            'amount' => $monthlyAmount,
            'currency' => $currency,
            'duration_days' => 30,
            'badge' => 'Starter',
            'note' => 'Best for testing Pro access month by month.',
        ],
        [
            'key' => 'quarterly',
            'title' => 'Quarterly',
            'subtitle' => '90 days access',
            'amount' => $quarterlyAmount,
            'currency' => $longPlanCurrency,
            'duration_days' => 90,
            'badge' => 'Save more',
            'note' => 'Pay once and avoid monthly renewal disturbance.',
        ],
        [
            'key' => 'yearly',
            'title' => 'Yearly',
            'subtitle' => '365 days access',
            'amount' => $yearlyAmount,
            'currency' => $longPlanCurrency,
            'duration_days' => 365,
            'badge' => 'Best value',
            'note' => 'One payment for a full year of Pro access.',
        ],
    ];
}

$plans = payPlanOptions($basePrice);
$defaultPlan = $plans[0];

$paymentReference = PAYMENT_REFERENCE_PREFIX . '-' . $userId . '-' . time();

if ($isPro) {
    $pageActionTitle = 'Renew your Pro access';
    $pageActionIntro = 'Your Pro membership is active. Renewing now will extend your access from your current expiry date, so you do not lose remaining days.';
    $buttonLabel = 'Renew Pro with Flutterwave';
    $buttonSmall = 'Extend active access';
} elseif (!empty($proStatus['is_expired'])) {
    $pageActionTitle = 'Renew your Pro access';
    $pageActionIntro = 'Your previous Pro access has expired. Renew now to continue applying to Pro jobs, job alerts, and higher-value opportunities.';
    $buttonLabel = 'Renew Pro with Flutterwave';
    $buttonSmall = 'Reactivate access';
} else {
    $pageActionTitle = 'Unlock full Jobulance access';
    $pageActionIntro = 'Upgrade to Pro to access restricted opportunities, apply to higher-value jobs, unlock premium tasks, and become eligible to activate partnership rewards.';
    $buttonLabel = 'Pay with Flutterwave';
    $buttonSmall = isLocalPaymentMode() ? 'Local test mode now' : 'Secure checkout';
}
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .pro-plan-options{
        display:grid;
        grid-template-columns:repeat(3,minmax(0,1fr));
        gap:14px;
        margin:22px 0;
    }

    .pro-plan-card{
        position:relative;
        display:block;
        min-width:0;
        padding:22px 18px;
        border-radius:24px;
        border:1px solid #dbe7ff;
        background:#ffffff;
        text-decoration:none;
        transition:.22s ease;
        text-align:center;
        cursor:pointer;
        box-shadow:0 14px 35px rgba(15,23,42,.06);
    }

    .pro-plan-card:hover{
        transform:translateY(-2px);
        border-color:#1E66F5;
        box-shadow:0 18px 40px rgba(37,99,235,.10);
    }

    .pro-plan-card input{
        position:absolute;
        opacity:0;
        pointer-events:none;
    }

    .pro-plan-card:has(input:checked){
        border-color:#1E66F5;
        box-shadow:0 20px 40px rgba(37,99,235,.12);
        background:linear-gradient(180deg,#ffffff 0%,#f8fbff 100%);
    }

    .pro-plan-badge{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        max-width:100%;
        white-space:normal;
        padding:7px 14px;
        border-radius:999px;
        background:#fff1ee;
        color:#E74C3C;
        font-size:.82rem;
        font-weight:900;
        margin:0 auto 14px;
    }

    .pro-plan-title{
        display:flex;
        flex-direction:column;
        align-items:center;
        justify-content:center;
        gap:4px;
        margin-bottom:10px;
        min-width:0;
        text-align:center;
    }

    .pro-plan-title strong{
        color:#0f172a;
        font-size:1.05rem;
        font-weight:950;
        min-width:0;
        line-height:1.25;
        overflow-wrap:anywhere;
        text-align:center;
    }

    .pro-plan-title span{
        color:#64748b;
        font-size:.82rem;
        font-weight:800;
        white-space:normal;
        line-height:1.3;
        max-width:100%;
        overflow-wrap:anywhere;
        text-align:center;
    }

    .pro-plan-price{
        font-size:1.55rem;
        line-height:1.1;
        font-weight:1000;
        color:#1E66F5;
        margin:10px 0 8px;
        overflow-wrap:anywhere;
        text-align:center;
    }

    .pro-plan-card p,
    .pro-plan-note{
        color:#64748b;
        font-size:.92rem;
        line-height:1.55;
        font-weight:750;
        margin:0;
        text-align:center;
    }

    .payment-form-primary{
        margin:18px 0 26px;
    }

    .payment-form-primary .pay-btn{
        margin-bottom:0;
    }

    .pay-link{
        display:block;
        margin-top:18px;
    }

    @media(max-width:820px){
        .pro-plan-options{
            grid-template-columns:1fr;
        }
    }
</style>

<main class="pay-page">
    <div class="container">

        <?php if (!empty($proStatus['is_active']) && $proStatus['days_left'] !== null): ?>
            <div class="alert info">
                Your Pro access is active and expires in <?= (int)$proStatus['days_left'] ?> day(s).
                Renewal will extend from your current expiry date.
            </div>
        <?php elseif (!empty($proStatus['is_expired'])): ?>
            <div class="alert error">
                Your Pro access has expired. Renew to continue applying to Pro opportunities.
            </div>
        <?php endif; ?>

        <section class="pay-layout">

            <div class="pay-main-card">

                <div class="pay-kicker">Pro Membership</div>

                <h1><?= safe($pageActionTitle) ?></h1>

                <p class="pay-intro">
                    <?= safe($pageActionIntro) ?>
                </p>

                <div class="price-box">
                    <div>
                        <span>Choose Your Pro Plan</span>
                        <strong id="selectedPlanPrice"><?= safe(payMoneyLabel((float)$defaultPlan['amount'], $defaultPlan['currency'])) ?></strong>
                        <small id="selectedPlanText">
                            <?= safe($defaultPlan['title']) ?> plan shown privately based on <?= safe($countryLabel) ?>
                        </small>
                    </div>

                    <div class="price-badge" id="selectedPlanDuration">
                        <?= (int)$defaultPlan['duration_days'] ?> days access
                    </div>
                </div>

                <?php if (isLocalPaymentMode()): ?>

                    <form method="post" action="<?= safe(publicUrl('verify-payment.php')) ?>" class="payment-form payment-form-primary" id="proPaymentForm">

                        <input type="hidden" name="local_test_payment" value="yes">
                        <input type="hidden" name="payment_type" value="<?= safe(PAYMENT_TYPE_PRO_UPGRADE) ?>">
                        <input type="hidden" name="plan_key" id="selectedPlanKey" value="<?= safe($defaultPlan['key']) ?>">
                        <input type="hidden" name="duration_days" id="selectedDuration" value="<?= (int)$defaultPlan['duration_days'] ?>">
                        <input type="hidden" name="amount" id="selectedAmount" value="<?= safe((string)$defaultPlan['amount']) ?>">
                        <input type="hidden" name="currency" id="selectedCurrency" value="<?= safe($defaultPlan['currency']) ?>">
                        <input type="hidden" name="payment_reference" value="<?= safe($paymentReference) ?>">

                        <button type="submit" class="pay-btn">
                            <span><?= safe($buttonLabel) ?></span>
                            <small id="paymentButtonSmall"><?= safe($buttonSmall) ?></small>
                        </button>

                    </form>

                    <div class="local-test-note">
                        Local rebuild mode: this button simulates a successful payment and sends the selected plan to
                        <strong>verify-payment.php</strong>. When Flutterwave is connected, this button will start the real checkout.
                    </div>

                <?php else: ?>

                    <form method="post" action="<?= safe(publicUrl('start-flutterwave-payment.php')) ?>" class="payment-form payment-form-primary" id="proPaymentForm">

                        <input type="hidden" name="payment_type" value="<?= safe(PAYMENT_TYPE_PRO_UPGRADE) ?>">
                        <input type="hidden" name="plan_key" id="selectedPlanKey" value="<?= safe($defaultPlan['key']) ?>">
                        <input type="hidden" name="duration_days" id="selectedDuration" value="<?= (int)$defaultPlan['duration_days'] ?>">
                        <input type="hidden" name="amount" id="selectedAmount" value="<?= safe((string)$defaultPlan['amount']) ?>">
                        <input type="hidden" name="currency" id="selectedCurrency" value="<?= safe($defaultPlan['currency']) ?>">
                        <input type="hidden" name="payment_reference" value="<?= safe($paymentReference) ?>">

                        <button type="submit" class="pay-btn">
                            <span><?= safe($buttonLabel) ?></span>
                            <small id="paymentButtonSmall"><?= safe($buttonSmall) ?></small>
                        </button>

                    </form>

                <?php endif; ?>

                <div class="pro-plan-options">
                    <?php foreach ($plans as $index => $plan): ?>
                        <label class="pro-plan-card">
                            <input
                                type="radio"
                                name="plan_picker"
                                value="<?= safe($plan['key']) ?>"
                                data-amount="<?= safe((string)$plan['amount']) ?>"
                                data-currency="<?= safe($plan['currency']) ?>"
                                data-label="<?= safe(payMoneyLabel((float)$plan['amount'], $plan['currency'])) ?>"
                                data-title="<?= safe($plan['title']) ?>"
                                data-days="<?= (int)$plan['duration_days'] ?>"
                                <?= $index === 0 ? 'checked' : '' ?>
                            >

                            <span class="pro-plan-badge"><?= safe($plan['badge']) ?></span>

                            <div class="pro-plan-title">
                                <strong><?= safe($plan['title']) ?></strong>
                                <span><?= safe($plan['subtitle']) ?></span>
                            </div>

                            <div class="pro-plan-price">
                                <?= safe(payMoneyLabel((float)$plan['amount'], $plan['currency'])) ?>
                            </div>

                            <p><?= safe($plan['note']) ?></p>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="pay-benefits-grid">

                    <div>
                        <span>💼</span>
                        <strong>Apply to remote jobs</strong>
                        <small>Unlock job application actions and premium job paths.</small>
                    </div>

                    <div>
                        <span>🌍</span>
                        <strong>High value access</strong>
                        <small>Access selected higher-value and country-aware opportunities.</small>
                    </div>

                    <div>
                        <span>🎯</span>
                        <strong>Surveys & CPA tasks</strong>
                        <small>Participate in opportunities with better Pro earning rates where available.</small>
                    </div>

                    <div>
                        <span>🤝</span>
                        <strong>Partnership rewards</strong>
                        <small>Activate partnership, share tools, and unlock eligible referral withdrawals.</small>
                    </div>

                </div>

                <a href="<?= safe(publicUrl('dashboard.php')) ?>" class="pay-link">
                    Return to Dashboard
                </a>

            </div>

            <aside class="pay-side-card">

                <div class="secure-card">
                    <div class="secure-icon">🔒</div>

                    <h2>Payment verification flow</h2>

                    <p>
                        Pro access is activated only after payment verification. Renewal extends from your current expiry date when you still have active days left.
                        No money is deducted automatically from your balance.
                    </p>
                </div>

                <div class="pay-summary-card">
                    <h3>Order Summary</h3>

                    <div class="summary-row">
                        <span>Plan</span>
                        <strong id="summaryPlan">Jobulance Pro Monthly</strong>
                    </div>

                    <div class="summary-row">
                        <span>Duration</span>
                        <strong id="summaryDuration"><?= (int)$defaultPlan['duration_days'] ?> days</strong>
                    </div>

                    <div class="summary-row">
                        <span>Country</span>
                        <strong><?= safe($countryLabel) ?></strong>
                    </div>

                    <?php if (!empty($proStatus['expires_at'])): ?>
                        <div class="summary-row">
                            <span>Current Expiry</span>
                            <strong><?= safe(date('M j, Y', strtotime($proStatus['expires_at']))) ?></strong>
                        </div>
                    <?php endif; ?>

                    <div class="summary-row total">
                        <span>Total</span>
                        <strong id="summaryTotal"><?= safe(payMoneyLabel((float)$defaultPlan['amount'], $defaultPlan['currency'])) ?></strong>
                    </div>
                </div>

            </aside>

        </section>

    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const planInputs = document.querySelectorAll('input[name="plan_picker"]');

    const priceText = document.getElementById('selectedPlanPrice');
    const planText = document.getElementById('selectedPlanText');
    const durationText = document.getElementById('selectedPlanDuration');
    const summaryPlan = document.getElementById('summaryPlan');
    const summaryDuration = document.getElementById('summaryDuration');
    const summaryTotal = document.getElementById('summaryTotal');

    const keyInput = document.getElementById('selectedPlanKey');
    const durationInput = document.getElementById('selectedDuration');
    const amountInput = document.getElementById('selectedAmount');
    const currencyInput = document.getElementById('selectedCurrency');

    function updateSelectedPlan(input) {
        const planKey = input.value;
        const amount = input.dataset.amount || '';
        const currency = input.dataset.currency || '';
        const label = input.dataset.label || '';
        const title = input.dataset.title || 'Monthly';
        const days = input.dataset.days || '30';

        if (priceText) priceText.textContent = label;
        if (planText) planText.textContent = title + ' plan shown privately based on ' + <?= json_encode($countryLabel) ?>;
        if (durationText) durationText.textContent = days + ' days access';
        if (summaryPlan) summaryPlan.textContent = 'Jobulance Pro ' + title;
        if (summaryDuration) summaryDuration.textContent = days + ' days';
        if (summaryTotal) summaryTotal.textContent = label;

        if (keyInput) keyInput.value = planKey;
        if (durationInput) durationInput.value = days;
        if (amountInput) amountInput.value = amount;
        if (currencyInput) currencyInput.value = currency;
    }

    planInputs.forEach(function (input) {
        input.addEventListener('change', function () {
            updateSelectedPlan(input);
        });

        if (input.checked) {
            updateSelectedPlan(input);
        }
    });
});
</script>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>