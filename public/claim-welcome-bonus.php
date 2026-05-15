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

/*
|--------------------------------------------------------------------------
| Welcome Bonus
|--------------------------------------------------------------------------
| Base bonus is $1 USD.
| User receives the converted equivalent in their partnership wallet currency.
|--------------------------------------------------------------------------
*/
$welcomeBonusBaseAmount = 1.00;
$welcomeBonusBaseCurrency = 'USD';

function welcomeBonusCurrencyFromUser(array $user): string
{
    /*
    |--------------------------------------------------------------------------
    | Prefer payout currency for welcome bonus
    |--------------------------------------------------------------------------
    | Some old accounts may still have partnership_balance_currency = USD
    | even after country/profile currency became MXN, GBP, NGN, etc.
    | Since welcome bonus is a first-time starter reward, use payout currency first.
    |--------------------------------------------------------------------------
    */
    $currency = strtoupper(trim((string)($user['payout_currency'] ?? '')));

    if ($currency === '') {
        $currency = strtoupper(trim((string)($user['partnership_balance_currency'] ?? '')));
    }

    if ($currency === '') {
        $currency = DEFAULT_CURRENCY;
    }

    return $currency;
}

function welcomeBonusMoney(float $amount, string $currency): string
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
        'MXN' => 'MXN ',
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

try {
    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Lock User Row
    |--------------------------------------------------------------------------
    | Prevent double claim from refresh/double click.
    |--------------------------------------------------------------------------
    */
    $freshStmt = $pdo->prepare("
        SELECT *
        FROM users
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $freshStmt->execute([$userId]);
    $freshUser = $freshStmt->fetch(PDO::FETCH_ASSOC);

    if (!$freshUser) {
        throw new RuntimeException('User not found.');
    }

    if ((int)($freshUser['welcome_bonus_claimed'] ?? 0) === 1) {
        $pdo->commit();
        redirect('dashboard.php?bonus=already');
    }

    $walletCurrency = welcomeBonusCurrencyFromUser($freshUser);

    /*
    |--------------------------------------------------------------------------
    | Convert $1 USD to user wallet currency
    |--------------------------------------------------------------------------
    | getExchangeRate() already exists in your project and is used for referral
    | commission conversion.
    |--------------------------------------------------------------------------
    */
    $exchangeRate = getExchangeRate($welcomeBonusBaseCurrency, $walletCurrency);
    $welcomeBonusPayoutAmount = round($welcomeBonusBaseAmount * $exchangeRate, 2);

    if ($welcomeBonusPayoutAmount <= 0) {
        $welcomeBonusPayoutAmount = $welcomeBonusBaseAmount;
        $walletCurrency = $welcomeBonusBaseCurrency;
    }

    $stmt = $pdo->prepare("
        UPDATE users
        SET
            partnership_balance = partnership_balance + ?,
            partnership_balance_currency = ?,
            welcome_bonus_claimed = 1
        WHERE id = ?
        AND welcome_bonus_claimed = 0
        LIMIT 1
    ");

    $stmt->execute([
        $welcomeBonusPayoutAmount,
        $walletCurrency,
        $userId
    ]);

    if ($stmt->rowCount() < 1) {
        $pdo->commit();
        redirect('dashboard.php?bonus=already');
    }

    $displayName = activityDisplayName($freshUser['full_name'] ?? '');
    $country = $freshUser['country'] ?? '';
    $countryIcon = activityCountryIcon($country);
    $amountText = welcomeBonusMoney($welcomeBonusPayoutAmount, $walletCurrency);

    createActivity(
        'welcome_bonus',
        $countryIcon . ' ' . $displayName . ' claimed a welcome bonus of ' . $amountText,
        $country,
        $countryIcon
    );

    $pdo->commit();

    redirect('dashboard.php?bonus=claimed');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Welcome bonus claim error: ' . $e->getMessage());

    redirect('dashboard.php?bonus=failed');
}