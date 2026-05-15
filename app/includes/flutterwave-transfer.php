<?php
if (!defined('APP_SECURE')) {
    exit('Direct access denied.');
}

/*
|--------------------------------------------------------------------------
| Flutterwave Transfer Helper
|--------------------------------------------------------------------------
| This file only starts payouts. It does NOT mark withdrawals as paid.
|
| Safe payout flow:
| - Admin approves withdrawal
| - Admin clicks Process with Flutterwave
| - This helper sends transfer request to Flutterwave
| - Withdrawal becomes processing
| - Webhook/callback later confirms SUCCESSFUL or FAILED
| - Only SUCCESSFUL should mark withdrawal paid and deduct user balance
*/

function flwTransferEnabled(): bool
{
    return defined('FLW_TRANSFER_ENABLED') && FLW_TRANSFER_ENABLED === true;
}

function flwTransferSecretKey(): string
{
    return defined('FLW_TRANSFER_SECRET_KEY')
        ? trim((string)FLW_TRANSFER_SECRET_KEY)
        : '';
}

function flwTransferBaseUrl(): string
{
    $baseUrl = defined('FLW_TRANSFER_BASE_URL')
        ? trim((string)FLW_TRANSFER_BASE_URL)
        : 'https://api.flutterwave.com';

    return rtrim($baseUrl, '/');
}

function flwTransferCallbackUrl(): string
{
    if (defined('FLW_TRANSFER_CALLBACK_URL')) {
        return trim((string)FLW_TRANSFER_CALLBACK_URL);
    }

    return appUrl('flutterwave-transfer-webhook.php');
}

function flwTransferEndpoint(): string
{
    return flwTransferBaseUrl() . '/v3/transfers';
}

function flwTransferCountryCode(string $country): string
{
    $country = strtolower(trim($country));

    return match ($country) {
        'nigeria' => 'NG',
        'ghana' => 'GH',
        'kenya' => 'KE',
        'uganda' => 'UG',
        'tanzania' => 'TZ',
        'south africa' => 'ZA',
        'united states' => 'US',
        'united kingdom' => 'GB',
        'canada' => 'CA',
        default => strtoupper(substr($country, 0, 2)),
    };
}

function flwTransferCleanReference(string $value): string
{
    $value = preg_replace('/[^A-Za-z0-9_\-]/', '', $value);
    $value = trim((string)$value);

    if ($value === '') {
        $value = 'JOBULANCE_' . time() . '_' . bin2hex(random_bytes(4));
    }

    return substr($value, 0, 120);
}

function flwTransferBuildReference(int $withdrawalId, int $userId): string
{
    return flwTransferCleanReference(
        'JOBULANCE_WD_' . $withdrawalId . '_U_' . $userId . '_' . time()
    );
}

function flwTransferCanUseFlutterwave(array $withdrawal): array
{
    $method = trim((string)($withdrawal['payment_method'] ?? ''));
    $currency = strtoupper(trim((string)($withdrawal['currency'] ?? '')));
    $bankCode = trim((string)($withdrawal['bank_code'] ?? ''));
    $accountNumber = trim((string)($withdrawal['account_number'] ?? ''));

    if (!flwTransferEnabled()) {
        return [
            'ok' => false,
            'message' => 'Flutterwave transfers are currently disabled in config.php.'
        ];
    }

    if (flwTransferSecretKey() === '' || str_contains(flwTransferSecretKey(), 'PASTE_')) {
        return [
            'ok' => false,
            'message' => 'Flutterwave transfer secret key is not configured.'
        ];
    }

    if ($method !== 'Bank Transfer') {
        return [
            'ok' => false,
            'message' => 'Automatic Flutterwave payout is currently enabled for Bank Transfer requests only.'
        ];
    }

    if ($currency === '') {
        return [
            'ok' => false,
            'message' => 'Withdrawal currency is missing.'
        ];
    }

    if ($bankCode === '') {
        return [
            'ok' => false,
            'message' => 'Bank code is missing. Add the bank code before processing this payout with Flutterwave.'
        ];
    }

    if ($accountNumber === '') {
        return [
            'ok' => false,
            'message' => 'Account number is missing.'
        ];
    }

    return [
        'ok' => true,
        'message' => 'Ready for Flutterwave processing.'
    ];
}

function flwTransferBuildPayload(array $withdrawal, string $reference): array
{
    $amount = (float)($withdrawal['amount'] ?? 0);
    $currency = strtoupper(trim((string)($withdrawal['currency'] ?? 'NGN')));
    $country = flwTransferCountryCode((string)($withdrawal['bank_country'] ?? $withdrawal['country'] ?? 'Nigeria'));

    $payload = [
        'account_bank' => trim((string)($withdrawal['bank_code'] ?? '')),
        'account_number' => trim((string)($withdrawal['account_number'] ?? '')),
        'amount' => $amount,
        'currency' => $currency,
        'beneficiary_name' => trim((string)($withdrawal['account_name'] ?? $withdrawal['full_name'] ?? 'Jobulance User')),
        'reference' => $reference,
        'narration' => 'Jobulance withdrawal payout',
        'callback_url' => flwTransferCallbackUrl(),
        'debit_currency' => $currency,
        'meta' => [
            'withdrawal_id' => (int)($withdrawal['id'] ?? 0),
            'user_id' => (int)($withdrawal['user_id'] ?? 0),
            'balance_type' => (string)($withdrawal['balance_type'] ?? ''),
            'country' => $country,
            'source' => 'jobulance'
        ],
    ];

    /*
    |--------------------------------------------------------------------------
    | Optional international fields
    |--------------------------------------------------------------------------
    | Keep them only when user/admin supplied them.
    */
    $swiftCode = trim((string)($withdrawal['swift_code'] ?? ''));
    $iban = trim((string)($withdrawal['iban'] ?? ''));

    if ($swiftCode !== '') {
        $payload['destination_branch_code'] = $swiftCode;
    }

    if ($iban !== '') {
        $payload['meta']['iban'] = $iban;
    }

    return $payload;
}

function flwTransferPost(array $payload): array
{
    $secretKey = flwTransferSecretKey();

    if ($secretKey === '') {
        throw new RuntimeException('Flutterwave transfer secret key is missing.');
    }

    $ch = curl_init(flwTransferEndpoint());

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $secretKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT => 45,
        CURLOPT_CONNECTTIMEOUT => 20,
    ]);

    $rawResponse = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($rawResponse === false || $curlError !== '') {
        throw new RuntimeException('Flutterwave cURL error: ' . $curlError);
    }

    $decoded = json_decode((string)$rawResponse, true);

    if (!is_array($decoded)) {
        throw new RuntimeException('Flutterwave returned invalid JSON: ' . $rawResponse);
    }

    return [
        'http_code' => $httpCode,
        'raw' => $rawResponse,
        'json' => $decoded,
    ];
}

function flwTransferStartForWithdrawal(array $withdrawal): array
{
    $readiness = flwTransferCanUseFlutterwave($withdrawal);

    if (!$readiness['ok']) {
        throw new RuntimeException($readiness['message']);
    }

    $withdrawalId = (int)($withdrawal['id'] ?? 0);
    $userId = (int)($withdrawal['user_id'] ?? 0);

    if ($withdrawalId <= 0 || $userId <= 0) {
        throw new RuntimeException('Invalid withdrawal record for Flutterwave processing.');
    }

    $reference = trim((string)($withdrawal['flutterwave_reference'] ?? ''));

    if ($reference === '') {
        $reference = flwTransferBuildReference($withdrawalId, $userId);
    }

    $payload = flwTransferBuildPayload($withdrawal, $reference);
    $response = flwTransferPost($payload);

    $json = $response['json'];
    $status = strtolower(trim((string)($json['status'] ?? '')));
    $message = trim((string)($json['message'] ?? ''));
    $data = is_array($json['data'] ?? null) ? $json['data'] : [];

    if ($response['http_code'] < 200 || $response['http_code'] >= 300) {
        throw new RuntimeException('Flutterwave HTTP error ' . $response['http_code'] . ': ' . ($message ?: $response['raw']));
    }

    if ($status !== 'success') {
        throw new RuntimeException('Flutterwave transfer failed to start: ' . ($message ?: $response['raw']));
    }

    $transferId = (string)($data['id'] ?? '');
    $transferStatus = strtoupper(trim((string)($data['status'] ?? 'NEW')));

    return [
        'reference' => $reference,
        'transfer_id' => $transferId,
        'flutterwave_status' => $transferStatus,
        'response_raw' => $response['raw'],
        'response_json' => $json,
        'payload' => $payload,
    ];
}