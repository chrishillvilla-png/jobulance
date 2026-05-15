<?php

declare(strict_types=1);

define('APP_SECURE', true);

/*
|--------------------------------------------------------------------------
| Release Pending Wallet Balances
|--------------------------------------------------------------------------
|
| Moves matured pending rewards into withdrawable balance.
|
| This worker should later run via cron.
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../app/includes/auth.php';
require_once __DIR__ . '/../../app/includes/wallet.php';

$pdo = getJobulanceDB();

echo "=====================================\n";
echo "JOBULANCE BALANCE RELEASE WORKER\n";
echo "=====================================\n\n";

try {

    /*
    |--------------------------------------------------------------------------
    | Find Matured Pending Transactions
    |--------------------------------------------------------------------------
    */
    $stmt = $pdo->prepare("
        SELECT *
        FROM wallet_transactions
        WHERE
            balance_type = 'pending'
            AND transaction_type = 'credit'
            AND status = 'approved'
            AND release_at IS NOT NULL
            AND release_at <= NOW()
        ORDER BY id ASC
        LIMIT 100
    ");

    $stmt->execute();

    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$transactions) {

        echo "No matured pending balances found.\n";
        exit;
    }

    echo "Found " . count($transactions) . " matured transactions.\n\n";

    /*
    |--------------------------------------------------------------------------
    | Process Releases
    |--------------------------------------------------------------------------
    */
    foreach ($transactions as $transaction) {

        $walletTransactionId = (int)$transaction['id'];
        $userId = (int)$transaction['user_id'];
        $amount = (float)$transaction['amount'];

        /*
        |--------------------------------------------------------------------------
        | Prevent Double Release
        |--------------------------------------------------------------------------
        */
        $checkStmt = $pdo->prepare("
            SELECT id
            FROM wallet_transactions
            WHERE
                transaction_type = 'release'
                AND reference_id = ?
            LIMIT 1
        ");

        $checkStmt->execute([
            'release_' . $walletTransactionId
        ]);

        if ($checkStmt->fetch()) {

            echo "Skipping transaction #{$walletTransactionId} (already released).\n";
            continue;
        }

        /*
        |--------------------------------------------------------------------------
        | Transfer Pending → Withdrawable
        |--------------------------------------------------------------------------
        */
        walletTransferBetweenBalances(
            $pdo,
            $userId,
            'pending',
            'withdrawable',
            $amount,
            $transaction['category'],
            $transaction['provider'] ?: null,
            'release_' . $walletTransactionId,
            'Automatic balance release from pending to withdrawable.'
        );

        /*
        |--------------------------------------------------------------------------
        | Mark Original Transaction As Released
        |--------------------------------------------------------------------------
        */
        $updateStmt = $pdo->prepare("
            UPDATE wallet_transactions
            SET
                transaction_type = 'release',
                updated_at = NOW()
            WHERE id = ?
            LIMIT 1
        ");

        $updateStmt->execute([
            $walletTransactionId
        ]);

        echo "Released {$amount} to user #{$userId}\n";
    }

    echo "\nDone.\n";

} catch (Throwable $e) {

    echo "ERROR: " . $e->getMessage() . "\n";
}