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
| Refresh User From Database
|--------------------------------------------------------------------------
| currentUser() may still contain older session data after Google signup
| or profile completion. This makes sure the country lock uses the latest
| saved users.country value.
*/
$freshUserStmt = $pdo->prepare("
    SELECT *
    FROM users
    WHERE id = ?
    LIMIT 1
");

$freshUserStmt->execute([$userId]);
$freshUser = $freshUserStmt->fetch(PDO::FETCH_ASSOC);

if ($freshUser) {
    $user = $freshUser;
}

$pageTitle = 'Complete Your Profile';
$extraCss = ['assets/css/auth.css'];

$error = '';

$currentCountry = trim((string)($user['country'] ?? ''));

$countryIsLocked = (
    $currentCountry !== ''
    && strtolower($currentCountry) !== 'other'
);

/*
|--------------------------------------------------------------------------
| Country List
|--------------------------------------------------------------------------
| For MVP, keep this centralized here.
| Later, we can move countries into a database table with:
| country_name, iso_code, currency, pricing_tier, payout_supported, is_active.
*/
$countryOptions = [
    'Nigeria',
    'Ghana',
    'Kenya',
    'South Africa',
    'Uganda',
    'Tanzania',
    'Rwanda',
    'Zambia',
    'Cameroon',
    'Senegal',
    'Ivory Coast',
    'Egypt',
    'Morocco',
    'Ethiopia',
    'Sierra Leone',
    'Malawi',

    'United States',
    'United Kingdom',
    'Canada',
    'Australia',
    'New Zealand',
    'Ireland',

    'Germany',
    'France',
    'Italy',
    'Spain',
    'Netherlands',
    'Belgium',
    'Portugal',
    'Sweden',
    'Norway',
    'Denmark',
    'Finland',
    'Switzerland',
    'Austria',
    'Poland',
    'Czech Republic',
    'Romania',
    'Greece',
    'Hungary',

    'India',
    'Philippines',
    'Pakistan',
    'Bangladesh',
    'Indonesia',
    'Malaysia',
    'Singapore',
    'Thailand',
    'Vietnam',
    'Sri Lanka',
    'Nepal',
    'United Arab Emirates',
    'Saudi Arabia',
    'Qatar',
    'Kuwait',
    'Oman',
    'Bahrain',
    'Turkey',

    'Brazil',
    'Mexico',
    'Argentina',
    'Chile',
    'Colombia',
    'Peru',

    'Other'
];

function completeProfileDefaultCurrency(string $country): string
{
    $country = strtolower(trim($country));

    return match ($country) {
        'nigeria' => 'NGN',
        'united kingdom' => 'GBP',
        'canada' => 'CAD',
        'ghana' => 'GHS',
        'kenya' => 'KES',
        'south africa' => 'ZAR',
        'uganda' => 'UGX',
        'tanzania' => 'TZS',
        'rwanda' => 'RWF',
        'zambia' => 'ZMW',
        'cameroon' => 'XAF',
        'senegal', 'ivory coast' => 'XOF',
        'egypt' => 'EGP',
        'morocco' => 'MAD',
        'ethiopia' => 'ETB',

        'united states' => 'USD',
        'australia' => 'AUD',
        'new zealand' => 'NZD',

        'germany',
        'france',
        'italy',
        'spain',
        'netherlands',
        'belgium',
        'portugal',
        'ireland',
        'finland',
        'austria',
        'greece' => 'EUR',

        'sweden' => 'SEK',
        'norway' => 'NOK',
        'denmark' => 'DKK',
        'switzerland' => 'CHF',
        'poland' => 'PLN',
        'czech republic' => 'CZK',
        'romania' => 'RON',
        'hungary' => 'HUF',

        'india' => 'INR',
        'philippines' => 'PHP',
        'pakistan' => 'PKR',
        'bangladesh' => 'BDT',
        'indonesia' => 'IDR',
        'malaysia' => 'MYR',
        'singapore' => 'SGD',
        'thailand' => 'THB',
        'vietnam' => 'VND',
        'sri lanka' => 'LKR',
        'nepal' => 'NPR',
        'united arab emirates' => 'AED',
        'saudi arabia' => 'SAR',
        'qatar' => 'QAR',
        'kuwait' => 'KWD',
        'oman' => 'OMR',
        'bahrain' => 'BHD',
        'turkey' => 'TRY',

        'brazil' => 'BRL',
        'mexico' => 'MXN',
        'argentina' => 'ARS',
        'chile' => 'CLP',
        'colombia' => 'COP',
        'peru' => 'PEN',

        default => 'USD'
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($countryIsLocked) {
        $error = 'Your country is already locked to your profile. If you relocated, please contact support for verification.';
    } else {
        $country = trim((string)($_POST['country'] ?? ''));

        if (!in_array($country, $countryOptions, true)) {
            $error = 'Please select your country from the list.';
        } elseif ($country === 'Other') {
            $error = 'Please choose your exact country if it is listed. If your country is not listed yet, contact support before continuing.';
        } else {
            $currency = completeProfileDefaultCurrency($country);

            $stmt = $pdo->prepare("
                UPDATE users
                SET
                    country = ?,
                    payout_currency = CASE
                        WHEN payout_currency IS NULL OR payout_currency = '' OR payout_currency = 'USD'
                            THEN ?
                        ELSE payout_currency
                    END,
                    partnership_balance_currency = CASE
                        WHEN partnership_balance_currency IS NULL OR partnership_balance_currency = ''
                            THEN ?
                        ELSE partnership_balance_currency
                    END,
                    offer_balance_currency = CASE
                        WHEN offer_balance_currency IS NULL OR offer_balance_currency = ''
                            THEN ?
                        ELSE offer_balance_currency
                    END
                WHERE id = ?
                AND (
                    country IS NULL
                    OR country = ''
                    OR country = 'Other'
                )
                LIMIT 1
            ");

            $stmt->execute([
                $country,
                $currency,
                $currency,
                $currency,
                $userId
            ]);

            if ($stmt->rowCount() < 1) {
                $error = 'Country could not be updated because your profile country is already locked.';
            } else {
                createActivity(
                    'profile_completed',
                    activityCountryIcon($country) . ' ' . activityDisplayName($user['full_name'] ?? '') . ' completed profile setup',
                    $country,
                    activityCountryIcon($country)
                );

                redirect('dashboard.php?profile=completed');
            }
        }
    }
}
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="auth-page">
    <div class="auth-card" style="max-width:680px;">
        <div class="auth-brand">
            <h1>Complete your profile</h1>
            <p>
                Select your country so Jobulance can show the right opportunities, pricing, rewards, and payout currency.
            </p>
        </div>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <?php if ($countryIsLocked): ?>

            <div class="alert info">
                Your country is already locked to your profile:
                <strong><?= safe($currentCountry) ?></strong>.
                <br>
                This protects your withdrawals and account integrity. If you relocate in the future,
                you will need to request a country change through support/admin verification.
            </div>

            <a href="<?= safe(publicUrl('dashboard.php')) ?>" class="auth-btn" style="display:block;text-align:center;text-decoration:none;">
                Go to Dashboard
            </a>

        <?php else: ?>

            <div class="alert info">
                Google signup does not always provide your country. Please choose it once before continuing.
                Your selected country will be locked for withdrawals, pricing, and profile integrity.
            </div>

            <form method="post" class="auth-form">

                <div class="form-group">
                    <label>Your Country</label>
                    <select name="country" class="form-control" required>
                        <option value="">Select your country</option>

                        <?php foreach ($countryOptions as $country): ?>
                            <option value="<?= safe($country) ?>" <?= $currentCountry === $country ? 'selected' : '' ?>>
                                <?= safe($country) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <small class="form-help">
                        Choose carefully. Country changes later will require support/admin verification.
                    </small>
                </div>

                <button type="submit" class="auth-btn">
                    Continue to Dashboard
                </button>

            </form>

        <?php endif; ?>
    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>