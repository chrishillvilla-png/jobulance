<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../../app/includes/auth.php';

header('Content-Type: application/json');

/*
|--------------------------------------------------------------------------
| Provider Postback Receiver
|--------------------------------------------------------------------------
| Safe version:
| - Receives provider callback data
| - Supports test provider secret
| - Supports CPX Research secure hash
| - Stores raw payload
| - Prevents duplicate event/transaction records
| - Does NOT credit user balance yet
|--------------------------------------------------------------------------
*/

try {
    $pdo = getJobulanceDB();

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if (!in_array($method, ['GET', 'POST'], true)) {
        http_response_code(405);

        echo json_encode([
            'success' => false,
            'message' => 'Method not allowed'
        ]);
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Collect Payload
    |--------------------------------------------------------------------------
    */
    $provider = strtolower(trim((string)($_GET['provider'] ?? $_POST['provider'] ?? 'unknown')));
    $eventId = trim((string)($_GET['event_id'] ?? $_POST['event_id'] ?? ''));
    $transactionId = trim((string)($_GET['transaction_id'] ?? $_POST['transaction_id'] ?? ''));

    $receivedSecret = trim((string)($_GET['secret'] ?? $_POST['secret'] ?? ''));
    $receivedHash = trim((string)($_GET['hash'] ?? $_POST['hash'] ?? ''));

    $providerStatus = trim((string)($_GET['status'] ?? $_POST['status'] ?? ''));

    $userId = (int)($_GET['user_id'] ?? $_POST['user_id'] ?? 0);
    $participationId = (int)($_GET['participation_id'] ?? $_POST['participation_id'] ?? 0);

    $offerType = strtolower(trim((string)($_GET['offer_type'] ?? $_POST['offer_type'] ?? 'unknown')));
    $offerId = (int)($_GET['offer_id'] ?? $_POST['offer_id'] ?? 0);

    $rewardAmount = (float)($_GET['reward_amount'] ?? $_POST['reward_amount'] ?? 0);
    $rewardCurrency = strtoupper(trim((string)($_GET['reward_currency'] ?? $_POST['reward_currency'] ?? 'USD')));

    $providerPayoutAmount = (float)($_GET['provider_payout_amount'] ?? $_POST['provider_payout_amount'] ?? 0);
    $providerPayoutCurrency = strtoupper(trim((string)($_GET['provider_payout_currency'] ?? $_POST['provider_payout_currency'] ?? 'USD')));

    if ($provider === '') {
        $provider = 'unknown';
    }

    if (!in_array($offerType, ['survey', 'cpa', 'unknown'], true)) {
        $offerType = 'unknown';
    }

    if ($rewardCurrency === '') {
        $rewardCurrency = 'USD';
    }

    if ($providerPayoutCurrency === '') {
        $providerPayoutCurrency = 'USD';
    }

    $payload = [
        'get' => $_GET,
        'post' => $_POST,
        'method' => $method,
        'raw_input' => file_get_contents('php://input')
    ];

    $rawPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    $userAgent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

    /*
    |--------------------------------------------------------------------------
    | Helper: Save Rejected Postback
    |--------------------------------------------------------------------------
    */
    $saveRejectedPostback = function (string $reason) use (
        $pdo,
        $provider,
        $userId,
        $participationId,
        $offerType,
        $offerId,
        $rewardAmount,
        $rewardCurrency,
        $providerPayoutAmount,
        $providerPayoutCurrency,
        $rawPayload,
        $ipAddress,
        $userAgent
    ): void {
        $stmt = $pdo->prepare("
            INSERT INTO provider_postbacks
            (
                provider,
                event_id,
                transaction_id,
                user_id,
                participation_id,
                offer_type,
                offer_id,
                reward_amount,
                reward_currency,
                provider_payout_amount,
                provider_payout_currency,
                status,
                raw_payload,
                ip_address,
                user_agent,
                error_message
            )
            VALUES
            (
                ?,
                NULL,
                NULL,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                'rejected',
                ?,
                ?,
                ?,
                ?
            )
        ");

        $stmt->execute([
            $provider,
            $userId > 0 ? $userId : null,
            $participationId > 0 ? $participationId : null,
            $offerType,
            $offerId > 0 ? $offerId : null,
            $rewardAmount,
            $rewardCurrency,
            $providerPayoutAmount,
            $providerPayoutCurrency,
            $rawPayload,
            $ipAddress,
            $userAgent,
            $reason
        ]);
    };

    /*
    |--------------------------------------------------------------------------
    | Provider Security Validation
    |--------------------------------------------------------------------------
    | test = simple secret for local testing
    | cpx  = CPX secure hash validation
    |--------------------------------------------------------------------------
    */
    if ($provider === 'test') {
        $expectedSecret = 'jobulance_test_secret_2026';

        if (!hash_equals($expectedSecret, $receivedSecret)) {
            $saveRejectedPostback('Invalid or missing test provider secret');

            http_response_code(403);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid provider secret'
            ]);
            exit;
        }
    } elseif ($provider === 'cpx') {
        if (!defined('CPX_SECURITY_HASH') || trim((string)CPX_SECURITY_HASH) === '') {
            $saveRejectedPostback('CPX security hash is not configured');

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'CPX security hash is not configured'
            ]);
            exit;
        }

        /*
        |--------------------------------------------------------------------------
        | CPX Hash Check
        |--------------------------------------------------------------------------
        | CPX sends {secure_hash} as hash.
        | Common CPX postback validation format:
        | md5(transaction_id . '-' . CPX_SECURITY_HASH)
        |--------------------------------------------------------------------------
        */
        $expectedCpxHash = md5($transactionId . '-' . CPX_SECURITY_HASH);

        if ($transactionId === '' || $receivedHash === '' || !hash_equals($expectedCpxHash, $receivedHash)) {
            $saveRejectedPostback('Invalid CPX secure hash');

            http_response_code(403);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid CPX secure hash'
            ]);
            exit;
        }
    } else {
        $saveRejectedPostback('Unknown provider');

        http_response_code(403);

        echo json_encode([
            'success' => false,
            'message' => 'Unknown provider'
        ]);
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Basic safety validation
    |--------------------------------------------------------------------------
    | A real provider normally sends at least event_id or transaction_id.
    |--------------------------------------------------------------------------
    */
    if ($eventId === '' && $transactionId === '') {
        $saveRejectedPostback('Missing event_id and transaction_id');

        echo json_encode([
            'success' => false,
            'message' => 'Missing event_id or transaction_id'
        ]);
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | CPX Status Handling
    |--------------------------------------------------------------------------
    | CPX status:
    | 1 = completed
    | 2 = canceled / rejected / fraud reversal
    |
    | For now:
    | - status 1 becomes received and can be processed manually
    | - status 2 is stored as rejected and should not be credited
    |--------------------------------------------------------------------------
    */
    if ($provider === 'cpx' && $providerStatus !== '1') {
        $stmt = $pdo->prepare("
            INSERT INTO provider_postbacks
            (
                provider,
                event_id,
                transaction_id,
                user_id,
                participation_id,
                offer_type,
                offer_id,
                reward_amount,
                reward_currency,
                provider_payout_amount,
                provider_payout_currency,
                status,
                raw_payload,
                ip_address,
                user_agent,
                error_message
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
                'rejected',
                ?,
                ?,
                ?,
                ?
            )
        ");

        $stmt->execute([
            $provider,
            $eventId !== '' ? $eventId : null,
            $transactionId !== '' ? $transactionId : null,
            $userId > 0 ? $userId : null,
            $participationId > 0 ? $participationId : null,
            $offerType,
            $offerId > 0 ? $offerId : null,
            $rewardAmount,
            $rewardCurrency,
            $providerPayoutAmount,
            $providerPayoutCurrency,
            $rawPayload,
            $ipAddress,
            $userAgent,
            'CPX status is not completed. Status received: ' . $providerStatus
        ]);

        echo json_encode([
            'success' => false,
            'message' => 'CPX postback saved as rejected because status is not completed'
        ]);
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Insert Received Postback Safely
    |--------------------------------------------------------------------------
    | Duplicate provider/event_id or provider/transaction_id will be caught by
    | the unique keys in provider_postbacks.
    |--------------------------------------------------------------------------
    */
    try {
        $stmt = $pdo->prepare("
            INSERT INTO provider_postbacks
            (
                provider,
                event_id,
                transaction_id,
                user_id,
                participation_id,
                offer_type,
                offer_id,
                reward_amount,
                reward_currency,
                provider_payout_amount,
                provider_payout_currency,
                status,
                raw_payload,
                ip_address,
                user_agent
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
                'received',
                ?,
                ?,
                ?
            )
        ");

        $stmt->execute([
            $provider,
            $eventId !== '' ? $eventId : null,
            $transactionId !== '' ? $transactionId : null,
            $userId > 0 ? $userId : null,
            $participationId > 0 ? $participationId : null,
            $offerType,
            $offerId > 0 ? $offerId : null,
            $rewardAmount,
            $rewardCurrency,
            $providerPayoutAmount,
            $providerPayoutCurrency,
            $rawPayload,
            $ipAddress,
            $userAgent
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'Postback received',
            'postback_id' => (int)$pdo->lastInsertId()
        ]);
        exit;

    } catch (PDOException $e) {
        $isDuplicate = str_contains($e->getMessage(), 'Duplicate entry');

        if ($isDuplicate) {
            echo json_encode([
                'success' => true,
                'message' => 'Duplicate postback ignored',
                'duplicate' => true
            ]);
            exit;
        }

        throw $e;
    }

} catch (Throwable $e) {
    error_log('Provider postback error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Postback error'
    ]);
    exit;
}