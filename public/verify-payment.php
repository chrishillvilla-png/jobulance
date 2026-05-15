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
$userId = (int)$user['id'];

function verifyFail(string $message): void
{
    error_log('Payment verification failed: ' . $message);
    redirect(publicUrl('pay.php?payment=failed'));
}

function verifyFlutterwaveTransactionById(string $transactionId): array
{
    $url = FLW_BASE_URL . '/transactions/' . urlencode($transactionId) . '/verify';

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . FLW_SECRET_KEY,
            'Content-Type: application/json',
        ],
        CURLOPT_TIMEOUT => 30,
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($response === false || $curlError !== '') {
        throw new RuntimeException('Flutterwave verify cURL error: ' . $curlError);
    }

    $data = json_decode($response, true);

    if (!is_array($data)) {
        throw new RuntimeException('Flutterwave verify invalid JSON: ' . $response);
    }

    if ($httpCode < 200 || $httpCode >= 300 || ($data['status'] ?? '') !== 'success') {
        throw new RuntimeException('Flutterwave verify failed: ' . $response);
    }

    return $data;
}

function verifyFlutterwaveTransactionByReference(string $txRef): array
{
    $url = FLW_BASE_URL . '/transactions/verify_by_reference?tx_ref=' . urlencode($txRef);

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . FLW_SECRET_KEY,
            'Content-Type: application/json',
        ],
        CURLOPT_TIMEOUT => 30,
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($response === false || $curlError !== '') {
        throw new RuntimeException('Flutterwave verify-by-reference cURL error: ' . $curlError);
    }

    $data = json_decode($response, true);

    if (!is_array($data)) {
        throw new RuntimeException('Flutterwave verify-by-reference invalid JSON: ' . $response);
    }

    if ($httpCode < 200 || $httpCode >= 300 || ($data['status'] ?? '') !== 'success') {
        throw new RuntimeException('Flutterwave verify-by-reference failed: ' . $response);
    }

    return $data;
}

function verifyPaymentTableHasColumn(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = ?
        AND COLUMN_NAME = ?
    ");

    $stmt->execute([$table, $column]);

    return (int)$stmt->fetchColumn() > 0;
}

function verifyPaymentRenewalCommissionPercent(): float
{
    if (defined('PARTNER_RENEWAL_COMMISSION_PERCENT')) {
        return (float)PARTNER_RENEWAL_COMMISSION_PERCENT;
    }

    return 20.0;
}

function verifyPricingTierFromBase(array $basePrice): string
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

function verifyProPlanOptions(array $basePrice): array
{
    $currency = strtoupper(trim((string)($basePrice['currency'] ?? DEFAULT_CURRENCY)));

    if ($currency === '') {
        $currency = DEFAULT_CURRENCY;
    }

    $monthlyAmount = (float)($basePrice['amount'] ?? 10);
    $tier = verifyPricingTierFromBase($basePrice);

    /*
    |--------------------------------------------------------------------------
    | Pro Plan Pricing
    |--------------------------------------------------------------------------
    | Tier 1: Monthly 10, Quarterly 27, Yearly 89
    | Tier 2: Monthly existing country price, Quarterly 19, Yearly 63
    | Tier 3: Monthly existing country price, Quarterly 13, Yearly 44
    |
    | Nigeria exception:
    | - Monthly remains in NGN using existing configured monthly price.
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
        'monthly' => [
            'key' => 'monthly',
            'title' => 'Monthly',
            'amount' => $monthlyAmount,
            'currency' => $currency,
            'duration_days' => 30,
        ],
        'quarterly' => [
            'key' => 'quarterly',
            'title' => 'Quarterly',
            'amount' => $quarterlyAmount,
            'currency' => $longPlanCurrency,
            'duration_days' => 90,
        ],
        'yearly' => [
            'key' => 'yearly',
            'title' => 'Yearly',
            'amount' => $yearlyAmount,
            'currency' => $longPlanCurrency,
            'duration_days' => 365,
        ],
    ];
}

function verifyPlanFromPostedData(array $user, string $postedPlanKey = 'monthly'): array
{
    $basePrice = getProPriceForUser($user);
    $plans = verifyProPlanOptions($basePrice);

    $planKey = strtolower(trim($postedPlanKey));

    if (!isset($plans[$planKey])) {
        $planKey = 'monthly';
    }

    return $plans[$planKey];
}

function verifyPaymentReferenceAlreadyProcessed(PDO $pdo, string $paymentReference): bool
{
    $stmt = $pdo->prepare("
        SELECT id
        FROM payment_transactions
        WHERE payment_reference = ?
        LIMIT 1
    ");

    $stmt->execute([$paymentReference]);

    return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
}

function verifyRecordPaymentTransaction(
    PDO $pdo,
    int $userId,
    string $paymentReference,
    ?string $transactionId,
    string $paymentType,
    string $planKey,
    float $amount,
    string $currency,
    int $durationDays,
    string $provider,
    string $status,
    ?string $rawResponse = null
): void {
    $stmt = $pdo->prepare("
        INSERT INTO payment_transactions
        (
            user_id,
            payment_reference,
            transaction_id,
            payment_type,
            plan_key,
            amount,
            currency,
            duration_days,
            provider,
            status,
            raw_response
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
            ?
        )
    ");

    $stmt->execute([
        $userId,
        $paymentReference,
        $transactionId,
        $paymentType,
        $planKey,
        $amount,
        $currency,
        $durationDays,
        $provider,
        $status,
        $rawResponse
    ]);
}

function activateProAndCreditReferral(
    PDO $pdo,
    array $user,
    float $proPaymentAmount,
    string $paymentCurrency,
    string $paymentReference,
    string $notes,
    int $durationDays = PRO_DURATION_DAYS,
    string $planKey = 'monthly',
    ?string $transactionId = null,
    string $provider = 'flutterwave',
    ?string $rawResponse = null
): void {
    $userId = (int)$user['id'];
    $durationDays = (int)$durationDays;

    if (!in_array($durationDays, [30, 90, 365], true)) {
        $durationDays = (int)PRO_DURATION_DAYS;
    }

    $planKey = strtolower(trim($planKey));

    if (!in_array($planKey, ['monthly', 'quarterly', 'yearly'], true)) {
        $planKey = 'monthly';
    }

    $paymentCurrency = strtoupper(trim($paymentCurrency));
    if ($paymentCurrency === '') {
        $paymentCurrency = DEFAULT_CURRENCY;
    }

    $paymentReference = trim($paymentReference);

    if ($paymentReference === '') {
        throw new RuntimeException('Payment reference is missing.');
    }

    $pdo->beginTransaction();

    try {
        /*
        |--------------------------------------------------------------------------
        | Idempotency Protection
        |--------------------------------------------------------------------------
        | If this payment_reference already exists, do not extend Pro again.
        |--------------------------------------------------------------------------
        */
        $existingPaymentStmt = $pdo->prepare("
            SELECT id
            FROM payment_transactions
            WHERE payment_reference = ?
            LIMIT 1
            FOR UPDATE
        ");

        $existingPaymentStmt->execute([$paymentReference]);

        if ($existingPaymentStmt->fetch(PDO::FETCH_ASSOC)) {
            $pdo->commit();
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Refresh User Row Inside Transaction
        |--------------------------------------------------------------------------
        */
        $freshUserStmt = $pdo->prepare("
            SELECT *
            FROM users
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ");
        $freshUserStmt->execute([$userId]);
        $freshUser = $freshUserStmt->fetch(PDO::FETCH_ASSOC);

        if (!$freshUser) {
            throw new RuntimeException('User not found during Pro activation.');
        }

        /*
        |--------------------------------------------------------------------------
        | Record Payment First
        |--------------------------------------------------------------------------
        | The UNIQUE payment_reference prevents duplicate processing.
        |--------------------------------------------------------------------------
        */
        verifyRecordPaymentTransaction(
            $pdo,
            $userId,
            $paymentReference,
            $transactionId,
            PAYMENT_TYPE_PRO_UPGRADE,
            $planKey,
            $proPaymentAmount,
            $paymentCurrency,
            $durationDays,
            $provider,
            'successful',
            $rawResponse
        );

        /*
        |--------------------------------------------------------------------------
        | Activate / Extend Pro
        |--------------------------------------------------------------------------
        | If user still has active Pro time left, extend from existing expiry.
        | If expired/free, start from NOW().
        |--------------------------------------------------------------------------
        */
        $updateProSql = "
            UPDATE users
            SET
                is_pro = 1,
                pro_started_at = COALESCE(pro_started_at, NOW()),
                pro_expires_at = DATE_ADD(
                    CASE
                        WHEN pro_expires_at IS NOT NULL AND pro_expires_at > NOW()
                            THEN pro_expires_at
                        ELSE NOW()
                    END,
                    INTERVAL {$durationDays} DAY
                )
            WHERE id = ?
            LIMIT 1
        ";

        $activate = $pdo->prepare($updateProSql);
        $activate->execute([$userId]);

        /*
        |--------------------------------------------------------------------------
        | Partnership Commission
        |--------------------------------------------------------------------------
        | First Pro payment: 50%
        | Subsequent Pro renewals: 20%
        |
        | Payment reference is already unique in payment_transactions.
        | We still check referral_commissions as an extra safety layer.
        |--------------------------------------------------------------------------
        */
        $referredBy = (int)($freshUser['referred_by'] ?? 0);

        if ($referredBy > 0) {
            $duplicateCommissionCheck = $pdo->prepare("
                SELECT id
                FROM referral_commissions
                WHERE payment_reference = ?
                LIMIT 1
            ");
            $duplicateCommissionCheck->execute([$paymentReference]);
            $alreadyCreditedForThisPayment = (bool)$duplicateCommissionCheck->fetch();

            if (!$alreadyCreditedForThisPayment) {
                $signupCheck = $pdo->prepare("
                    SELECT id
                    FROM referral_commissions
                    WHERE referred_user_id = ?
                    AND commission_type = 'signup'
                    LIMIT 1
                ");

                $signupCheck->execute([$userId]);
                $hasSignupCommission = (bool)$signupCheck->fetch();

                if ($hasSignupCommission) {
                    $commissionType = 'renewal';
                    $commissionPercent = verifyPaymentRenewalCommissionPercent();
                    $commissionNote = $notes . ' - ' . $planKey . ' renewal commission';
                } else {
                    $commissionType = 'signup';
                    $commissionPercent = (float)PARTNER_FIRST_PRO_COMMISSION_PERCENT;
                    $commissionNote = $notes . ' - ' . $planKey . ' signup commission';
                }

                $commissionBaseAmount = round($proPaymentAmount * ($commissionPercent / 100), 2);

                $referrerStmt = $pdo->prepare("
                    SELECT
                        id,
                        full_name,
                        country,
                        is_pro,
                        pro_expires_at,
                        payout_currency,
                        partnership_balance_currency
                    FROM users
                    WHERE id = ?
                    LIMIT 1
                    FOR UPDATE
                ");

                $referrerStmt->execute([$referredBy]);
                $referrer = $referrerStmt->fetch(PDO::FETCH_ASSOC);

                if ($referrer) {
                    $walletCurrency = strtoupper(trim((string)($referrer['partnership_balance_currency'] ?? '')));

                    if ($walletCurrency === '') {
                        $walletCurrency = strtoupper(trim((string)($referrer['payout_currency'] ?? DEFAULT_CURRENCY)));
                    }

                    if ($walletCurrency === '') {
                        $walletCurrency = DEFAULT_CURRENCY;
                    }

                    $exchangeRate = getExchangeRate($paymentCurrency, $walletCurrency);
                    $commissionPayoutAmount = round($commissionBaseAmount * $exchangeRate, 2);

                    $hasCommissionStatus = verifyPaymentTableHasColumn($pdo, 'referral_commissions', 'commission_status');
                    $referrerProStatus = proExpiryStatus($referrer);
                    $referrerHasActivePro = userHasActivePro($referrer) || !empty($referrerProStatus['is_active']);
                    $commissionStatus = $referrerHasActivePro ? 'available' : 'locked';

                    if ($hasCommissionStatus) {
                        $commissionStmt = $pdo->prepare("
                            INSERT INTO referral_commissions
                            (
                                referrer_user_id,
                                referred_user_id,
                                transaction_amount,
                                commission_amount,
                                commission_type,
                                payment_currency,
                                payout_currency,
                                exchange_rate,
                                commission_base_amount,
                                commission_payout_amount,
                                commission_percent,
                                payment_reference,
                                commission_status,
                                notes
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
                                ?
                            )
                        ");

                        $commissionStmt->execute([
                            $referredBy,
                            $userId,
                            $proPaymentAmount,
                            $commissionBaseAmount,
                            $commissionType,
                            $paymentCurrency,
                            $walletCurrency,
                            $exchangeRate,
                            $commissionBaseAmount,
                            $commissionPayoutAmount,
                            $commissionPercent,
                            $paymentReference,
                            $commissionStatus,
                            $commissionNote
                        ]);
                    } else {
                        $commissionStmt = $pdo->prepare("
                            INSERT INTO referral_commissions
                            (
                                referrer_user_id,
                                referred_user_id,
                                transaction_amount,
                                commission_amount,
                                commission_type,
                                payment_currency,
                                payout_currency,
                                exchange_rate,
                                commission_base_amount,
                                commission_payout_amount,
                                commission_percent,
                                payment_reference,
                                notes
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
                                ?
                            )
                        ");

                        $commissionStmt->execute([
                            $referredBy,
                            $userId,
                            $proPaymentAmount,
                            $commissionBaseAmount,
                            $commissionType,
                            $paymentCurrency,
                            $walletCurrency,
                            $exchangeRate,
                            $commissionBaseAmount,
                            $commissionPayoutAmount,
                            $commissionPercent,
                            $paymentReference,
                            $commissionNote
                        ]);
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Credit Wallet
                    |--------------------------------------------------------------------------
                    | Without commission_status column, credit balance immediately.
                    | If commission_status exists and referrer is expired, record as locked
                    | and do not add to partnership_balance until renewal/unlock logic.
                    |--------------------------------------------------------------------------
                    */
                    if (!$hasCommissionStatus || $commissionStatus === 'available') {
                        $creditWallet = $pdo->prepare("
                            UPDATE users
                            SET
                                partnership_balance = partnership_balance + ?,
                                partnership_balance_currency = ?
                            WHERE id = ?
                            LIMIT 1
                        ");

                        $creditWallet->execute([
                            $commissionPayoutAmount,
                            $walletCurrency,
                            $referredBy
                        ]);
                    }

                    $referrerName = activityDisplayName($referrer['full_name'] ?? '');
                    $referrerCountry = $referrer['country'] ?? '';
                    $referrerIcon = activityCountryIcon($referrerCountry);

                    if ($commissionStatus === 'locked') {
                        $activityMessage = $referrerIcon . ' ' . $referrerName . ' has a locked partnership commission waiting';
                    } else {
                        $activityMessage = $referrerIcon . ' ' . $referrerName . ' earned a partnership commission of ' . appMoney($commissionPayoutAmount, $walletCurrency);
                    }

                    createActivity(
                        'referral_commission',
                        $activityMessage,
                        $referrerCountry,
                        $referrerIcon
                    );
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Activity: Pro Upgrade / Renewal
        |--------------------------------------------------------------------------
        */
        $displayName = activityDisplayName($freshUser['full_name'] ?? '');
        $country = $freshUser['country'] ?? '';
        $countryIcon = activityCountryIcon($country);

        $planLabel = match ($planKey) {
            'yearly' => 'yearly',
            'quarterly' => 'quarterly',
            default => 'monthly'
        };

        createActivity(
            'pro_upgrade',
            $countryIcon . ' ' . $displayName . ' upgraded to ' . $planLabel . ' Pro',
            $country,
            $countryIcon
        );

        $pdo->commit();

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}

/*
|--------------------------------------------------------------------------
| Local Test Mode
|--------------------------------------------------------------------------
*/

if (isLocalPaymentMode()) {
    $isLocalTest = ($_POST['local_test_payment'] ?? '') === 'yes';

    if (!$isLocalTest) {
        redirect(publicUrl('pay.php'));
    }

    $planKey = strtolower(trim((string)($_POST['plan_key'] ?? 'monthly')));
    $selectedPlan = verifyPlanFromPostedData($user, $planKey);

    $paymentReference = trim((string)($_POST['payment_reference'] ?? ''));

    if ($paymentReference === '') {
        $paymentReference = PAYMENT_REFERENCE_PREFIX . '-' . $userId . '-' . time();
    }

    if (verifyPaymentReferenceAlreadyProcessed($pdo, $paymentReference)) {
        redirect(publicUrl('dashboard.php?upgrade=already_processed'));
    }

    try {
        activateProAndCreditReferral(
            $pdo,
            $user,
            (float)$selectedPlan['amount'],
            strtoupper($selectedPlan['currency']),
            $paymentReference,
            'Local test verified ' . $selectedPlan['title'] . ' Pro upgrade commission',
            (int)$selectedPlan['duration_days'],
            $selectedPlan['key'],
            null,
            'local_test',
            json_encode([
                'mode' => 'local_test',
                'plan' => $selectedPlan,
                'payment_reference' => $paymentReference
            ])
        );

        redirect(publicUrl('dashboard.php?upgrade=success'));

    } catch (Throwable $e) {
        error_log('Local payment verification error: ' . $e->getMessage());
        exit('Payment verification failed: ' . safe($e->getMessage()));
    }
}

/*
|--------------------------------------------------------------------------
| Flutterwave Verification Mode
|--------------------------------------------------------------------------
*/

if (!isFlutterwaveMode()) {
    redirect(publicUrl('pay.php'));
}

if (FLW_SECRET_KEY === '' || str_contains(FLW_SECRET_KEY, 'REPLACE_THIS')) {
    exit('Flutterwave secret key is not configured.');
}

$status = trim((string)($_GET['status'] ?? ''));
$txRef = trim((string)($_GET['tx_ref'] ?? ''));
$transactionId = trim((string)($_GET['transaction_id'] ?? ''));

if ($status !== '' && strtolower($status) !== 'successful' && strtolower($status) !== 'completed') {
    verifyFail('Flutterwave returned non-success status: ' . $status);
}

if ($transactionId === '' && $txRef === '') {
    verifyFail('Missing transaction_id and tx_ref.');
}

try {
    if ($transactionId !== '') {
        $verifyResponse = verifyFlutterwaveTransactionById($transactionId);
    } else {
        $verifyResponse = verifyFlutterwaveTransactionByReference($txRef);
    }

    $transaction = $verifyResponse['data'] ?? [];

    if (!is_array($transaction)) {
        verifyFail('Missing transaction data.');
    }

    $verifiedStatus = strtolower(trim((string)($transaction['status'] ?? '')));
    $verifiedTxRef = trim((string)($transaction['tx_ref'] ?? ''));
    $verifiedAmount = (float)($transaction['amount'] ?? 0);
    $verifiedCurrency = strtoupper(trim((string)($transaction['currency'] ?? '')));
    $verifiedTransactionId = trim((string)($transaction['id'] ?? $transactionId));

    $meta = $transaction['meta'] ?? [];

    if (!is_array($meta)) {
        $meta = [];
    }

    $metaUserId = (int)($meta['user_id'] ?? 0);
    $metaPaymentType = trim((string)($meta['payment_type'] ?? ''));
    $metaPlanKey = strtolower(trim((string)($meta['plan_key'] ?? 'monthly')));

    $expectedPlan = verifyPlanFromPostedData($user, $metaPlanKey);

    $expectedAmount = (float)$expectedPlan['amount'];
    $expectedCurrency = strtoupper($expectedPlan['currency']);
    $expectedDurationDays = (int)$expectedPlan['duration_days'];

    if ($verifiedStatus !== 'successful') {
        verifyFail('Verified transaction status is not successful.');
    }

    if ($verifiedTxRef === '') {
        verifyFail('Verified tx_ref is missing.');
    }

    $expectedReferenceStart = PAYMENT_REFERENCE_PREFIX . '-' . $userId . '-';

    if (!str_starts_with($verifiedTxRef, $expectedReferenceStart)) {
        verifyFail('Transaction reference does not belong to this user.');
    }

    if ($metaUserId !== 0 && $metaUserId !== $userId) {
        verifyFail('Transaction metadata user mismatch.');
    }

    if ($metaPaymentType !== '' && $metaPaymentType !== PAYMENT_TYPE_PRO_UPGRADE) {
        verifyFail('Transaction metadata payment type mismatch.');
    }

    if ($verifiedCurrency !== $expectedCurrency) {
        verifyFail('Currency mismatch. Expected ' . $expectedCurrency . ', got ' . $verifiedCurrency);
    }

    if (abs($verifiedAmount - $expectedAmount) > 0.01) {
        verifyFail('Amount mismatch. Expected ' . $expectedAmount . ', got ' . $verifiedAmount);
    }

    if (verifyPaymentReferenceAlreadyProcessed($pdo, $verifiedTxRef)) {
        redirect(publicUrl('dashboard.php?upgrade=already_processed'));
    }

    activateProAndCreditReferral(
        $pdo,
        $user,
        $verifiedAmount,
        $verifiedCurrency,
        $verifiedTxRef,
        'Flutterwave verified ' . $expectedPlan['title'] . ' Pro upgrade commission',
        $expectedDurationDays,
        $expectedPlan['key'],
        $verifiedTransactionId,
        'flutterwave',
        json_encode($verifyResponse)
    );

    redirect(publicUrl('dashboard.php?upgrade=success'));

} catch (Throwable $e) {
    error_log('Flutterwave verification exception: ' . $e->getMessage());
    exit('Payment verification failed. Please contact support if you were debited.');
}