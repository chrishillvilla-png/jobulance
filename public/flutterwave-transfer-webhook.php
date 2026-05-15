<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

/*
|--------------------------------------------------------------------------
| Flutterwave Transfer Webhook
|--------------------------------------------------------------------------
| File: /public/flutterwave-transfer-webhook.php
|
| Purpose:
| - Receives Flutterwave payout/transfer webhook.
| - Verifies webhook secret/signature.
| - Updates withdrawal_requests from processing -> paid/failed.
| - Deducts user balance ONLY when Flutterwave confirms SUCCESSFUL.
|
| Important:
| - Do NOT require login on this file.
| - Add this URL in Flutterwave dashboard webhook/callback settings:
|   https://jobulance.com/flutterwave-transfer-webhook.php
*/

header('Content-Type: application/json');

$pdo = getJobulanceDB();

function flwWebhookRespond(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_PRETTY_PRINT);
    exit;
}

function flwWebhookHeaders(): array
{
    $headers = [];

    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $key => $value) {
            $headers[strtolower($key)] = $value;
        }
    }

    foreach ($_SERVER as $key => $value) {
        if (str_starts_with($key, 'HTTP_')) {
            $headerName = strtolower(str_replace('_', '-', substr($key, 5)));
            $headers[$headerName] = $value;
        }
    }

    return $headers;
}

function flwWebhookSecret(): string
{
    if (!defined('FLW_TRANSFER_WEBHOOK_SECRET')) {
        return '';
    }

    $secret = trim((string)FLW_TRANSFER_WEBHOOK_SECRET);

    if ($secret === '' || str_contains($secret, 'PASTE_')) {
        return '';
    }

    return $secret;
}

function flwWebhookVerified(string $rawBody, array $headers): bool
{
    $secret = flwWebhookSecret();

    if ($secret === '') {
        error_log('Flutterwave webhook secret is not configured.');
        return false;
    }

    /*
    |--------------------------------------------------------------------------
    | Newer Flutterwave signature style
    |--------------------------------------------------------------------------
    | Some Flutterwave docs describe an HMAC-SHA256 signature in:
    | flutterwave-signature
    */
    $flutterwaveSignature = trim((string)($headers['flutterwave-signature'] ?? ''));

    if ($flutterwaveSignature !== '') {
        $expectedBase64 = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));
        $expectedHex = hash_hmac('sha256', $rawBody, $secret);

        if (
            hash_equals($expectedBase64, $flutterwaveSignature) ||
            hash_equals($expectedHex, $flutterwaveSignature)
        ) {
            return true;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Older/common Flutterwave secret hash style
    |--------------------------------------------------------------------------
    | Some Flutterwave docs describe a direct secret hash header:
    | verif-hash
    */
    $verifHash = trim((string)($headers['verif-hash'] ?? ''));

    if ($verifHash !== '' && hash_equals($secret, $verifHash)) {
        return true;
    }

    return false;
}

function flwWebhookExtractTransferData(array $payload): array
{
    /*
    |--------------------------------------------------------------------------
    | Flutterwave v3 transfer.disburse format
    |--------------------------------------------------------------------------
    | {
    |   "type": "transfer.disburse",
    |   "data": {
    |       "id": "...",
    |       "reference": "...",
    |       "status": "SUCCESSFUL",
    |       "amount": 50000,
    |       "destination_currency": "NGN"
    |   }
    | }
    |
    | Older format may use:
    | {
    |   "event.type": "Transfer",
    |   "transfer": {...}
    | }
    */
    $data = [];

    if (isset($payload['data']) && is_array($payload['data'])) {
        $data = $payload['data'];
    } elseif (isset($payload['transfer']) && is_array($payload['transfer'])) {
        $data = $payload['transfer'];
    }

    $transferId = (string)($data['id'] ?? '');
    $reference = (string)($data['reference'] ?? '');
    $status = strtoupper(trim((string)($data['status'] ?? '')));

    $amount = isset($data['amount']) ? (float)$data['amount'] : 0.0;

    $currency = strtoupper(trim((string)(
        $data['destination_currency']
        ?? $data['currency']
        ?? $data['source_currency']
        ?? ''
    )));

    $message = trim((string)(
        $data['complete_message']
        ?? $data['message']
        ?? $data['reason']
        ?? $payload['message']
        ?? ''
    ));

    return [
        'transfer_id' => $transferId,
        'reference' => $reference,
        'status' => $status,
        'amount' => $amount,
        'currency' => $currency,
        'message' => $message,
        'raw_data' => $data,
    ];
}

function flwWebhookStatusIsSuccessful(string $status): bool
{
    return in_array(strtoupper(trim($status)), ['SUCCESSFUL', 'SUCCESS', 'COMPLETED'], true);
}

function flwWebhookStatusIsFailed(string $status): bool
{
    return in_array(strtoupper(trim($status)), ['FAILED', 'FAILURE', 'CANCELLED', 'CANCELED'], true);
}

function flwWebhookStatusIsStillProcessing(string $status): bool
{
    return in_array(strtoupper(trim($status)), ['NEW', 'PENDING', 'PROCESSING', 'QUEUED'], true);
}

function flwWebhookMoney(float $amount, string $currency): string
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    flwWebhookRespond(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

$rawBody = file_get_contents('php://input');

if (!$rawBody) {
    flwWebhookRespond(400, [
        'success' => false,
        'message' => 'Empty webhook body.'
    ]);
}

$headers = flwWebhookHeaders();

if (!flwWebhookVerified($rawBody, $headers)) {
    error_log('Invalid Flutterwave transfer webhook signature/header. Body: ' . $rawBody);

    flwWebhookRespond(401, [
        'success' => false,
        'message' => 'Invalid webhook signature.'
    ]);
}

$payload = json_decode($rawBody, true);

if (!is_array($payload)) {
    flwWebhookRespond(400, [
        'success' => false,
        'message' => 'Invalid JSON payload.'
    ]);
}

$transfer = flwWebhookExtractTransferData($payload);

$transferId = trim((string)$transfer['transfer_id']);
$reference = trim((string)$transfer['reference']);
$flutterwaveStatus = strtoupper(trim((string)$transfer['status']));
$webhookAmount = (float)$transfer['amount'];
$webhookCurrency = strtoupper(trim((string)$transfer['currency']));
$failureMessage = trim((string)$transfer['message']);

if ($reference === '' && $transferId === '') {
    error_log('Flutterwave transfer webhook missing reference and transfer ID. Payload: ' . $rawBody);

    /*
    |--------------------------------------------------------------------------
    | Return 200 to prevent endless retries for an unusable payload.
    |--------------------------------------------------------------------------
    */
    flwWebhookRespond(200, [
        'success' => true,
        'message' => 'Webhook received but no reference/transfer ID found.'
    ]);
}

try {
    $pdo->beginTransaction();

    $findSql = "
        SELECT
            withdrawal_requests.*,
            users.full_name,
            users.email,
            users.country,
            users.partnership_balance,
            users.offer_balance
        FROM withdrawal_requests
        INNER JOIN users ON users.id = withdrawal_requests.user_id
        WHERE 1 = 1
        AND (
            withdrawal_requests.flutterwave_reference = ?
            OR withdrawal_requests.flutterwave_transfer_id = ?
        )
        LIMIT 1
        FOR UPDATE
    ";

    $findStmt = $pdo->prepare($findSql);
    $findStmt->execute([
        $reference,
        $transferId
    ]);

    $withdrawal = $findStmt->fetch(PDO::FETCH_ASSOC);

    if (!$withdrawal) {
        $pdo->commit();

        error_log('Flutterwave webhook received for unknown withdrawal. Ref: ' . $reference . ' Transfer ID: ' . $transferId);

        flwWebhookRespond(200, [
            'success' => true,
            'message' => 'Webhook received, but matching withdrawal was not found.'
        ]);
    }

    $withdrawalId = (int)$withdrawal['id'];
    $userId = (int)$withdrawal['user_id'];
    $oldStatus = strtolower(trim((string)($withdrawal['status'] ?? 'pending')));

    $balanceType = strtolower(trim((string)($withdrawal['balance_type'] ?? 'partnership')));

    if (!in_array($balanceType, ['partnership', 'offer'], true)) {
        $balanceType = 'partnership';
    }

    $withdrawAmount = (float)($withdrawal['amount'] ?? 0);
    $withdrawCurrency = strtoupper(trim((string)($withdrawal['currency'] ?? '')));

    if ($withdrawCurrency === '') {
        $withdrawCurrency = 'USD';
    }

    /*
    |--------------------------------------------------------------------------
    | Always store latest webhook payload/status
    |--------------------------------------------------------------------------
    */
    $saveWebhookStmt = $pdo->prepare("
        UPDATE withdrawal_requests
        SET
            flutterwave_status = ?,
            flutterwave_webhook_payload = ?,
            flutterwave_transfer_id = COALESCE(NULLIF(flutterwave_transfer_id, ''), ?),
            flutterwave_reference = COALESCE(NULLIF(flutterwave_reference, ''), ?),
            updated_at = NOW()
        WHERE id = ?
        LIMIT 1
    ");

    $saveWebhookStmt->execute([
        $flutterwaveStatus,
        $rawBody,
        $transferId,
        $reference,
        $withdrawalId
    ]);

    /*
    |--------------------------------------------------------------------------
    | Idempotency: if already paid, never deduct twice.
    |--------------------------------------------------------------------------
    */
    if ($oldStatus === 'paid') {
        $pdo->commit();

        flwWebhookRespond(200, [
            'success' => true,
            'message' => 'Withdrawal already marked paid. Duplicate webhook ignored.'
        ]);
    }

    if ($oldStatus === 'rejected') {
        $updateRejectedStmt = $pdo->prepare("
            UPDATE withdrawal_requests
            SET
                payout_failed_reason = ?,
                updated_at = NOW()
            WHERE id = ?
            LIMIT 1
        ");

        $updateRejectedStmt->execute([
            'Webhook received after withdrawal was rejected. Manual review may be needed.',
            $withdrawalId
        ]);

        $pdo->commit();

        flwWebhookRespond(200, [
            'success' => true,
            'message' => 'Webhook received for rejected withdrawal. No deduction made.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Mismatch protection
    |--------------------------------------------------------------------------
    | If amount/currency do not match the withdrawal record, do not mark paid.
    |--------------------------------------------------------------------------
    */
    $amountMismatch = ($webhookAmount > 0 && abs($webhookAmount - $withdrawAmount) > 0.01);
    $currencyMismatch = ($webhookCurrency !== '' && $webhookCurrency !== $withdrawCurrency);

    if ($amountMismatch || $currencyMismatch) {
        $mismatchReason = 'Flutterwave webhook amount/currency mismatch. Expected '
            . flwWebhookMoney($withdrawAmount, $withdrawCurrency)
            . ', received '
            . flwWebhookMoney($webhookAmount, $webhookCurrency ?: $withdrawCurrency)
            . '. Manual review required.';

        $mismatchStmt = $pdo->prepare("
            UPDATE withdrawal_requests
            SET
                status = 'processing',
                payout_failed_reason = ?,
                updated_at = NOW()
            WHERE id = ?
            LIMIT 1
        ");

        $mismatchStmt->execute([
            $mismatchReason,
            $withdrawalId
        ]);

        $pdo->commit();

        error_log($mismatchReason . ' Withdrawal ID: ' . $withdrawalId);

        flwWebhookRespond(200, [
            'success' => true,
            'message' => 'Webhook received, but amount/currency mismatch requires manual review.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | SUCCESSFUL transfer
    |--------------------------------------------------------------------------
    | Deduct user balance once, then mark withdrawal as paid.
    |--------------------------------------------------------------------------
    */
    if (flwWebhookStatusIsSuccessful($flutterwaveStatus)) {

        if ($balanceType === 'offer') {
            $deductStmt = $pdo->prepare("
                UPDATE users
                SET offer_balance = offer_balance - ?
                WHERE id = ?
                AND offer_balance >= ?
                LIMIT 1
            ");
        } else {
            $deductStmt = $pdo->prepare("
                UPDATE users
                SET partnership_balance = partnership_balance - ?
                WHERE id = ?
                AND partnership_balance >= ?
                LIMIT 1
            ");
        }

        $deductStmt->execute([
            $withdrawAmount,
            $userId,
            $withdrawAmount
        ]);

        if ($deductStmt->rowCount() < 1) {
            throw new RuntimeException('Flutterwave confirmed payout, but user balance could not be deducted. Manual review required.');
        }

        $paidStmt = $pdo->prepare("
            UPDATE withdrawal_requests
            SET
                status = 'paid',
                payout_failed_reason = NULL,
                processed_at = COALESCE(processed_at, NOW()),
                updated_at = NOW()
            WHERE id = ?
            LIMIT 1
        ");

        $paidStmt->execute([$withdrawalId]);

        if ($paidStmt->rowCount() < 1) {
            throw new RuntimeException('Withdrawal could not be marked paid after Flutterwave confirmation.');
        }

        $displayName = activityDisplayName($withdrawal['full_name'] ?? '');
        $country = $withdrawal['country'] ?? '';
        $icon = activityCountryIcon($country);
        $amountText = flwWebhookMoney($withdrawAmount, $withdrawCurrency);

        createActivity(
            'withdrawal_paid',
            $icon . ' ' . $displayName . ' received a payout of ' . $amountText,
            $country,
            $icon
        );

        $pdo->commit();

        flwWebhookRespond(200, [
            'success' => true,
            'message' => 'Withdrawal marked paid successfully.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | FAILED transfer
    |--------------------------------------------------------------------------
    | Mark failed. Do not deduct user balance.
    |--------------------------------------------------------------------------
    */
    if (flwWebhookStatusIsFailed($flutterwaveStatus)) {
        $reason = $failureMessage !== ''
            ? $failureMessage
            : 'Flutterwave marked this transfer as failed.';

        $failedStmt = $pdo->prepare("
            UPDATE withdrawal_requests
            SET
                status = 'failed',
                payout_failed_reason = ?,
                processed_at = COALESCE(processed_at, NOW()),
                updated_at = NOW()
            WHERE id = ?
            LIMIT 1
        ");

        $failedStmt->execute([
            $reason,
            $withdrawalId
        ]);

        $displayName = activityDisplayName($withdrawal['full_name'] ?? '');
        $country = $withdrawal['country'] ?? '';
        $icon = activityCountryIcon($country);

        createActivity(
            'withdrawal_failed',
            $icon . ' ' . $displayName . ' payout could not be completed',
            $country,
            $icon
        );

        $pdo->commit();

        flwWebhookRespond(200, [
            'success' => true,
            'message' => 'Withdrawal marked failed. No balance was deducted.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Still processing
    |--------------------------------------------------------------------------
    */
    if (flwWebhookStatusIsStillProcessing($flutterwaveStatus)) {
        $processingStmt = $pdo->prepare("
            UPDATE withdrawal_requests
            SET
                status = 'processing',
                updated_at = NOW()
            WHERE id = ?
            AND status NOT IN ('paid', 'rejected')
            LIMIT 1
        ");

        $processingStmt->execute([$withdrawalId]);

        $pdo->commit();

        flwWebhookRespond(200, [
            'success' => true,
            'message' => 'Withdrawal still processing.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Unknown status
    |--------------------------------------------------------------------------
    */
    $unknownReason = 'Unknown Flutterwave transfer status received: ' . $flutterwaveStatus;

    $unknownStmt = $pdo->prepare("
        UPDATE withdrawal_requests
        SET
            payout_failed_reason = ?,
            updated_at = NOW()
        WHERE id = ?
        LIMIT 1
    ");

    $unknownStmt->execute([
        $unknownReason,
        $withdrawalId
    ]);

    $pdo->commit();

    flwWebhookRespond(200, [
        'success' => true,
        'message' => 'Unknown transfer status stored for manual review.'
    ]);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Flutterwave transfer webhook error: ' . $e->getMessage() . ' Body: ' . $rawBody);

    /*
    |--------------------------------------------------------------------------
    | Return 500 so Flutterwave can retry if retries are enabled.
    |--------------------------------------------------------------------------
    */
    flwWebhookRespond(500, [
        'success' => false,
        'message' => 'Webhook processing failed.'
    ]);
}