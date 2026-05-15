<?php

if (!defined('APP_SECURE')) {
    exit('Direct access denied.');
}

/*
|--------------------------------------------------------------------------
| Wallet Transaction Creator
|--------------------------------------------------------------------------
|
| Central financial ledger system.
|
| Every balance movement should pass through here.
|
*/

function walletAddTransaction(
    PDO $pdo,
    int $userId,
    string $transactionType,
    string $balanceType,
    string $category,
    float $amount,
    string $currency = 'USD',
    string $status = 'approved',
    ?string $provider = null,
    ?string $referenceId = null,
    ?string $sourceTable = null,
    ?int $sourceId = null,
    ?string $description = null
): int {

    if ($userId <= 0) {
        throw new InvalidArgumentException('Invalid wallet user ID.');
    }

    if ($amount <= 0) {
        throw new InvalidArgumentException('Wallet amount must be greater than zero.');
    }

    $transactionType = strtolower(trim($transactionType));
    $balanceType = strtolower(trim($balanceType));
    $category = strtolower(trim($category));
    $status = strtolower(trim($status));

    $allowedTransactionTypes = [
        'credit',
        'debit',
        'hold',
        'release',
        'reversal',
        'withdrawal',
        'commission',
        'bonus'
    ];

    $allowedBalanceTypes = [
        'pending',
        'available',
        'withdrawable',
        'partnership'
    ];

    $allowedStatuses = [
        'pending',
        'approved',
        'rejected',
        'reversed'
    ];

    if (!in_array($transactionType, $allowedTransactionTypes, true)) {
        throw new InvalidArgumentException('Invalid wallet transaction type.');
    }

    if (!in_array($balanceType, $allowedBalanceTypes, true)) {
        throw new InvalidArgumentException('Invalid wallet balance type.');
    }

    if (!in_array($status, $allowedStatuses, true)) {
        throw new InvalidArgumentException('Invalid wallet status.');
    }

    /*
    |--------------------------------------------------------------------------
    | Determine Release Time
    |--------------------------------------------------------------------------
    */

    $releaseAt = null;

    if ($balanceType === 'pending') {

        switch ($category) {

            case 'survey':
                $cooldownDays = 1;
                break;

            case 'cpa':
                $cooldownDays = 7;
                break;

            default:
                $cooldownDays = 3;
                break;
        }

        $releaseAt = date(
            'Y-m-d H:i:s',
            strtotime('+' . $cooldownDays . ' days')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Insert Ledger Entry
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        INSERT INTO wallet_transactions
        (
            user_id,
            transaction_type,
            balance_type,
            category,
            amount,
            currency,
            status,
            provider,
            reference_id,
            source_table,
            source_id,
            description,
            release_at
        )
        VALUES
        (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
        )
    ");

    $stmt->execute([
        $userId,
        $transactionType,
        $balanceType,
        $category,
        $amount,
        strtoupper(trim($currency)),
        $status,
        $provider,
        $referenceId,
        $sourceTable,
        $sourceId,
        $description,
        $releaseAt
    ]);

    $transactionId = (int)$pdo->lastInsertId();

    /*
    |--------------------------------------------------------------------------
    | Lock User Row
    |--------------------------------------------------------------------------
    */

    $userStmt = $pdo->prepare("
        SELECT *
        FROM users
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $userStmt->execute([$userId]);

    $user = $userStmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        throw new RuntimeException('Wallet user not found.');
    }

    /*
    |--------------------------------------------------------------------------
    | Determine Balance Column
    |--------------------------------------------------------------------------
    */

    switch ($balanceType) {

        case 'pending':
            $balanceColumn = 'pending_balance';
            break;

        case 'available':
            $balanceColumn = 'available_balance';
            break;

        case 'withdrawable':
            $balanceColumn = 'withdrawable_balance';
            break;

        case 'partnership':
            $balanceColumn = 'partnership_balance';
            break;

        default:
            throw new RuntimeException('Invalid balance type.');
    }

    $currentBalance = (float)($user[$balanceColumn] ?? 0);

    /*
    |--------------------------------------------------------------------------
    | Determine Balance Change
    |--------------------------------------------------------------------------
    */

    $increaseTypes = [
        'credit',
        'release',
        'commission',
        'bonus'
    ];

    $decreaseTypes = [
        'debit',
        'hold',
        'withdrawal',
        'reversal'
    ];

    if (in_array($transactionType, $increaseTypes, true)) {

        $newBalance = $currentBalance + $amount;

    } elseif (in_array($transactionType, $decreaseTypes, true)) {

        $newBalance = $currentBalance - $amount;

        if ($newBalance < 0) {
            throw new RuntimeException('Wallet balance cannot go negative.');
        }

    } else {

        throw new RuntimeException('Unsupported wallet transaction type.');
    }

    /*
    |--------------------------------------------------------------------------
    | Update User Balance
    |--------------------------------------------------------------------------
    */

    $updateStmt = $pdo->prepare("
        UPDATE users
        SET {$balanceColumn} = ?
        WHERE id = ?
        LIMIT 1
    ");

    $updateStmt->execute([
        $newBalance,
        $userId
    ]);

    /*
    |--------------------------------------------------------------------------
    | Lifetime Earnings
    |--------------------------------------------------------------------------
    */

    if (
        in_array($transactionType, ['credit', 'commission', 'bonus'], true)
        && in_array($balanceType, ['available', 'withdrawable'], true)
    ) {

        $lifeStmt = $pdo->prepare("
            UPDATE users
            SET lifetime_earnings = lifetime_earnings + ?
            WHERE id = ?
            LIMIT 1
        ");

        $lifeStmt->execute([
            $amount,
            $userId
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Reversal Tracking
    |--------------------------------------------------------------------------
    */

    if ($transactionType === 'reversal') {

        $reverseStmt = $pdo->prepare("
            UPDATE users
            SET reversed_earnings = reversed_earnings + ?
            WHERE id = ?
            LIMIT 1
        ");

        $reverseStmt->execute([
            $amount,
            $userId
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Withdrawal Tracking
    |--------------------------------------------------------------------------
    */

    if ($transactionType === 'withdrawal') {

        $withdrawStmt = $pdo->prepare("
            UPDATE users
            SET total_withdrawn = total_withdrawn + ?
            WHERE id = ?
            LIMIT 1
        ");

        $withdrawStmt->execute([
            $amount,
            $userId
        ]);
    }

    return $transactionId;
}

/*
|--------------------------------------------------------------------------
| Wallet Balance Transfer
|--------------------------------------------------------------------------
|
| Safely moves money between balance buckets.
|
*/

function walletTransferBetweenBalances(
    PDO $pdo,
    int $userId,
    string $fromBalance,
    string $toBalance,
    float $amount,
    string $category = 'admin_adjustment',
    ?string $provider = null,
    ?string $referenceId = null,
    ?string $description = null
): void {

    if ($userId <= 0) {
        throw new InvalidArgumentException('Invalid wallet user ID.');
    }

    if ($amount <= 0) {
        throw new InvalidArgumentException('Transfer amount must be greater than zero.');
    }

    $fromBalance = strtolower(trim($fromBalance));
    $toBalance = strtolower(trim($toBalance));

    if ($fromBalance === $toBalance) {
        throw new InvalidArgumentException('Cannot transfer to the same balance.');
    }

    $pdo->beginTransaction();

    try {

        walletAddTransaction(
            $pdo,
            $userId,
            'debit',
            $fromBalance,
            $category,
            $amount,
            'USD',
            'approved',
            $provider,
            $referenceId,
            null,
            null,
            $description
                ? $description . ' (removed from ' . $fromBalance . ')'
                : 'Balance transfer removal'
        );

        walletAddTransaction(
            $pdo,
            $userId,
            'credit',
            $toBalance,
            $category,
            $amount,
            'USD',
            'approved',
            $provider,
            $referenceId,
            null,
            null,
            $description
                ? $description . ' (added to ' . $toBalance . ')'
                : 'Balance transfer addition'
        );

        $pdo->commit();

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}