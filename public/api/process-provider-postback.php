<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../../app/includes/auth.php';
require_once __DIR__ . '/../../app/includes/offer-credit-safety.php';
require_once __DIR__ . '/../../app/includes/wallet.php';

requireLogin();
requireAdmin();

$pdo = getJobulanceDB();

$postbackId = (int)($_POST['postback_id'] ?? $_GET['postback_id'] ?? 0);

if ($postbackId <= 0) {
    redirect('../admin-provider-postbacks.php?error=invalid_postback');
}

try {
    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Lock provider postback row
    |--------------------------------------------------------------------------
    */
    $postbackStmt = $pdo->prepare("
        SELECT *
        FROM provider_postbacks
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $postbackStmt->execute([$postbackId]);
    $postback = $postbackStmt->fetch(PDO::FETCH_ASSOC);

    if (!$postback) {
        throw new RuntimeException('Provider postback not found.');
    }

    $postbackStatus = strtolower(trim((string)($postback['status'] ?? 'received')));

    if ($postbackStatus !== 'received') {
        throw new RuntimeException('Only received postbacks can be processed. Current status: ' . $postbackStatus);
    }

    $userId = (int)($postback['user_id'] ?? 0);
    $participationId = (int)($postback['participation_id'] ?? 0);
    $offerType = strtolower(trim((string)($postback['offer_type'] ?? 'unknown')));
    $offerId = (int)($postback['offer_id'] ?? 0);

    $rewardAmount = (float)($postback['reward_amount'] ?? 0);
    $rewardCurrency = strtoupper(trim((string)($postback['reward_currency'] ?? 'USD')));

    if ($rewardCurrency === '') {
        $rewardCurrency = 'USD';
    }

    if ($userId <= 0) {
        throw new RuntimeException('Postback is missing a valid user_id.');
    }

    if ($rewardAmount <= 0) {
        throw new RuntimeException('Postback reward amount must be greater than zero.');
    }

    if (!in_array($offerType, ['survey', 'cpa'], true)) {
        throw new RuntimeException('Postback offer_type must be survey or cpa.');
    }

    /*
    |--------------------------------------------------------------------------
    | Lock user row
    |--------------------------------------------------------------------------
    */
    $userStmt = $pdo->prepare("
        SELECT
            id,
            full_name,
            email,
            country,
            offer_balance,
            offer_balance_currency
        FROM users
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $userStmt->execute([$userId]);
    $targetUser = $userStmt->fetch(PDO::FETCH_ASSOC);

    if (!$targetUser) {
        throw new RuntimeException('User account not found for this postback.');
    }

    /*
    |--------------------------------------------------------------------------
    | Find / lock participation
    |--------------------------------------------------------------------------
    | Best case: provider sent participation_id.
    | Fallback: match user + offer_type + offer_id if available.
    |--------------------------------------------------------------------------
    */
    $participation = null;

    if ($participationId > 0) {
        $participationStmt = $pdo->prepare("
            SELECT *
            FROM offer_participations
            WHERE id = ?
            AND user_id = ?
            LIMIT 1
            FOR UPDATE
        ");
        $participationStmt->execute([$participationId, $userId]);
        $participation = $participationStmt->fetch(PDO::FETCH_ASSOC);
    } elseif ($offerId > 0) {
        $participationStmt = $pdo->prepare("
            SELECT *
            FROM offer_participations
            WHERE user_id = ?
            AND offer_type = ?
            AND offer_id = ?
            ORDER BY id DESC
            LIMIT 1
            FOR UPDATE
        ");
        $participationStmt->execute([$userId, $offerType, $offerId]);
        $participation = $participationStmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$participation) {
        throw new RuntimeException('Could not match this postback to a user task/participation.');
    }

    $participationStatus = strtolower(trim((string)($participation['status'] ?? 'started')));

    if (in_array($participationStatus, ['approved', 'credited'], true)) {
        throw new RuntimeException('This participation has already been approved/credited.');
    }

    if ($participationStatus === 'rejected') {
        throw new RuntimeException('This participation was already rejected and cannot be credited from this postback.');
    }

    /*
    |--------------------------------------------------------------------------
    | Older Duplicate Check
    |--------------------------------------------------------------------------
    | Checks if another participation row for the same user/task was already
    | approved before this postback is processed.
    |--------------------------------------------------------------------------
    */
    $duplicateCreditCheck = $pdo->prepare("
        SELECT id
        FROM offer_participations
        WHERE user_id = ?
        AND offer_type = ?
        AND offer_id = ?
        AND status IN ('approved', 'credited')
        AND id <> ?
        LIMIT 1
        FOR UPDATE
    ");

    $duplicateCreditCheck->execute([
        $userId,
        $offerType,
        (int)$participation['offer_id'],
        (int)$participation['id']
    ]);

    $alreadyCredited = $duplicateCreditCheck->fetch(PDO::FETCH_ASSOC);

    if ($alreadyCredited) {
        throw new RuntimeException('This user has already been credited for this same task. Duplicate provider credit blocked.');
    }

    if ((int)$participation['user_id'] !== $userId) {
        throw new RuntimeException('Postback user does not match participation user.');
    }

    if (strtolower((string)$participation['offer_type']) !== $offerType) {
        throw new RuntimeException('Postback offer type does not match participation offer type.');
    }

    if ($offerId > 0 && (int)$participation['offer_id'] !== $offerId) {
        throw new RuntimeException('Postback offer ID does not match participation offer ID.');
    }

    /*
    |--------------------------------------------------------------------------
    | Strong Duplicate-Credit Lock
    |--------------------------------------------------------------------------
    | This is the extra go-live safety layer.
    | It prevents duplicate credit even if manual approval and provider postback
    | both try to credit the same user for the same CPA/survey offer.
    |--------------------------------------------------------------------------
    */
    $creditAllowed = claimOfferCreditLock(
        $pdo,
        $userId,
        $offerType,
        (int)$participation['offer_id'],
        (int)$participation['id'],
        $postbackId,
        'postback'
    );

    if (!$creditAllowed) {
        throw new RuntimeException('Duplicate credit blocked. This user has already received credit for this same task.');
    }

    /*
    |--------------------------------------------------------------------------
    | Currency safety
    |--------------------------------------------------------------------------
    | Do not mix offer balance currencies silently.
    |--------------------------------------------------------------------------
    */
    $currentOfferBalance = (float)($targetUser['offer_balance'] ?? 0);
    $currentOfferCurrency = strtoupper(trim((string)($targetUser['offer_balance_currency'] ?? '')));

    if ($currentOfferCurrency === '') {
        $currentOfferCurrency = $rewardCurrency;
    }

    if ($currentOfferBalance > 0 && $currentOfferCurrency !== $rewardCurrency) {
        throw new RuntimeException(
            'Cannot credit postback because user already has offer balance in ' .
            $currentOfferCurrency .
            ', while this postback reward is in ' .
            $rewardCurrency .
            '.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Credit user
    |--------------------------------------------------------------------------
    | This only runs after the duplicate-credit lock succeeds.
    |--------------------------------------------------------------------------
    */
    /*
    |--------------------------------------------------------------------------
    | Credit Pending Wallet Balance
    |--------------------------------------------------------------------------
    | Provider-confirmed rewards first enter pending balance.
    | They are NOT withdrawable immediately.
    |--------------------------------------------------------------------------
    */
    walletAddTransaction(
        $pdo,
        $userId,
        'credit',
        'pending',
        $offerType,
        $rewardAmount,
        $rewardCurrency,
        'approved',
        $provider ?? null,
        $transactionId ?: $eventId,
        'provider_postbacks',
        $postbackId,
        'Provider reward moved into pending balance after successful postback processing.'
    );

    /*
    |--------------------------------------------------------------------------
    | Legacy Compatibility
    |--------------------------------------------------------------------------
    | Keep old offer_balance temporarily during migration.
    |--------------------------------------------------------------------------
    */
    $creditStmt = $pdo->prepare("
        UPDATE users
        SET
            offer_balance = offer_balance + ?,
            offer_balance_currency = ?
        WHERE id = ?
        LIMIT 1
    ");

    $creditStmt->execute([
        $rewardAmount,
        $rewardCurrency,
        $userId
    ]);

    /*
    |--------------------------------------------------------------------------
    | Mark participation approved
    |--------------------------------------------------------------------------
    */
    $participationUpdate = $pdo->prepare("
        UPDATE offer_participations
        SET
            status = 'approved',
            reward_amount = ?,
            reward_currency = ?,
            admin_note = ?,
            reviewed_at = NOW()
        WHERE id = ?
        LIMIT 1
    ");
    $participationUpdate->execute([
        $rewardAmount,
        $rewardCurrency,
        'Approved from provider postback #' . $postbackId,
        (int)$participation['id']
    ]);

    /*
    |--------------------------------------------------------------------------
    | Mark postback processed
    |--------------------------------------------------------------------------
    */
    $postbackUpdate = $pdo->prepare("
        UPDATE provider_postbacks
        SET
            status = 'processed',
            participation_id = ?,
            offer_id = ?,
            processed_at = NOW(),
            error_message = NULL
        WHERE id = ?
        LIMIT 1
    ");
    $postbackUpdate->execute([
        (int)$participation['id'],
        (int)$participation['offer_id'],
        $postbackId
    ]);

    $pdo->commit();

    $displayName = function_exists('activityDisplayName')
        ? activityDisplayName($targetUser['full_name'] ?? '')
        : trim((string)($targetUser['full_name'] ?? 'A user'));

    $country = (string)($targetUser['country'] ?? '');
    $icon = function_exists('activityCountryIcon') ? activityCountryIcon($country) : '🌍';

    if (function_exists('createActivity')) {
        createActivity(
            'provider_reward_processed',
            $icon . ' ' . $displayName . ' earned a verified provider reward',
            $country,
            $icon
        );
    }

    redirect('../admin-provider-postbacks.php?processed=1');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Process provider postback error: ' . $e->getMessage());

    try {
        $errorStmt = $pdo->prepare("
            UPDATE provider_postbacks
            SET
                status = 'error',
                error_message = ?,
                processed_at = NOW()
            WHERE id = ?
            AND status = 'received'
            LIMIT 1
        ");
        $errorStmt->execute([
            $e->getMessage(),
            $postbackId
        ]);
    } catch (Throwable $inner) {
        error_log('Could not update postback error status: ' . $inner->getMessage());
    }

    redirect('../admin-provider-postbacks.php?error=process_failed');
}