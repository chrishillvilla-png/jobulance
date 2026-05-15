<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Wallet Balance Helpers
|--------------------------------------------------------------------------
|
| Ledger-first balance calculation.
|
| wallet_transactions becomes source of truth.
|--------------------------------------------------------------------------
*/

if (!defined('APP_SECURE')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

/*
|--------------------------------------------------------------------------
| Get Wallet Balance
|--------------------------------------------------------------------------
*/
function walletBalance(
    PDO $pdo,
    int $userId,
    string $balanceType,
    ?string $category = null
): float {

    $allowedBalanceTypes = [
        'pending',
        'available',
        'withdrawable',
        'partnership'
    ];

    if (!in_array($balanceType, $allowedBalanceTypes, true)) {
        return 0.00;
    }

    $sql = "
        SELECT
            COALESCE(SUM(
                CASE
                    WHEN transaction_type IN ('credit', 'release')
                    THEN amount

                    WHEN transaction_type IN ('debit', 'withdrawal', 'reversal')
                    THEN -amount

                    WHEN transaction_type = 'hold'
                    THEN -amount

                    WHEN transaction_type = 'release_hold'
                    THEN amount

                    ELSE 0
                END
            ), 0)
        FROM wallet_transactions
        WHERE user_id = ?
        AND balance_type = ?
        AND status = 'approved'
    ";

    $params = [
        $userId,
        $balanceType
    ];

    /*
    |--------------------------------------------------------------------------
    | Optional Category Filter
    |--------------------------------------------------------------------------
    */
    if ($category !== null) {

        $sql .= " AND category = ? ";
        $params[] = $category;
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    return max(0, (float)$stmt->fetchColumn());
}

/*
|--------------------------------------------------------------------------
| Legacy Compatibility Layer
|--------------------------------------------------------------------------
|
| Falls back to old users table balances if wallet ledger is empty.
|--------------------------------------------------------------------------
*/
function walletBalanceWithFallback(
    PDO $pdo,
    array $user,
    string $balanceType
): float {

    $userId = (int)$user['id'];

    $walletBalance = walletBalance(
        $pdo,
        $userId,
        $balanceType
    );

    /*
    |--------------------------------------------------------------------------
    | If ledger exists, use it
    |--------------------------------------------------------------------------
    */
    if ($walletBalance > 0) {
        return $walletBalance;
    }

    /*
    |--------------------------------------------------------------------------
    | Legacy fallback
    |--------------------------------------------------------------------------
    */
    return match ($balanceType) {

        'withdrawable' =>
            (float)($user['withdrawable_balance'] ?? 0),

        'pending' =>
            (float)($user['pending_balance'] ?? 0),

        'partnership' =>
            (float)($user['partnership_balance'] ?? 0),

        default => 0.00
    };
}