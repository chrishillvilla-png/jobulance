<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';
require_once __DIR__ . '/../app/helpers/mail.php';

if (isLoggedIn()) {
    redirect('dashboard.php');
}

$error = '';

$countries = [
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

function registerDefaultCurrencyByCountry(string $country): string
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

        default => DEFAULT_CURRENCY
    };
}

function registerCleanName(string $name): string
{
    $name = trim($name);
    $name = preg_replace('/\s+/u', ' ', $name);

    if (function_exists('mb_substr')) {
        return mb_substr($name, 0, 120);
    }

    return substr($name, 0, 120);
}

function registerResolveReferrerId(PDO $pdo, string $newEmail): ?int
{
    $newEmail = strtolower(trim($newEmail));

    $cookieReferralCode = '';

    if (function_exists('getReferralCookie')) {
        $cookieReferralCode = trim((string)getReferralCookie());
    }

    $directReferralCode = trim((string)($_GET['ref'] ?? $_POST['ref'] ?? ''));

    /*
    |--------------------------------------------------------------------------
    | Last referral should win
    |--------------------------------------------------------------------------
    | If the user arrived on register.php with a fresh ?ref= code,
    | use it first. Otherwise use the stored referral cookie.
    |--------------------------------------------------------------------------
    */
    $finalReferralCode = $directReferralCode !== ''
        ? $directReferralCode
        : $cookieReferralCode;

    if ($finalReferralCode === '') {
        return null;
    }

    if (ctype_digit($finalReferralCode)) {
        $refStmt = $pdo->prepare("
            SELECT id, email
            FROM users
            WHERE id = ?
            LIMIT 1
        ");

        $refStmt->execute([(int)$finalReferralCode]);
    } else {
        $refStmt = $pdo->prepare("
            SELECT id, email
            FROM users
            WHERE referral_code = ?
            LIMIT 1
        ");

        $refStmt->execute([$finalReferralCode]);
    }

    $referrer = $refStmt->fetch(PDO::FETCH_ASSOC);

    if (!$referrer) {
        return null;
    }

    if (strtolower((string)$referrer['email']) === $newEmail) {
        return null;
    }

    return (int)$referrer['id'];
}

$form = [
    'full_name' => '',
    'email' => '',
    'country' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fullName = registerCleanName((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $country = trim((string)($_POST['country'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    $form['full_name'] = $fullName;
    $form['email'] = $email;
    $form['country'] = $country;

    if ($fullName === '' || $email === '' || $password === '' || $confirmPassword === '' || $country === '') {
        $error = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } elseif (!in_array($country, $countries, true)) {
        $error = 'Please select your country from the list.';
    } elseif ($country === 'Other') {
        $error = 'Please choose your exact country if it is listed. If your country is not listed yet, contact support before signing up.';
    } else {

        $pdo = getJobulanceDB();

        $check = $pdo->prepare("
            SELECT id
            FROM users
            WHERE email = ?
            LIMIT 1
        ");

        $check->execute([$email]);

        if ($check->fetch()) {
            $error = 'This email is already registered.';
        } else {

            try {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $referralCode = generateReferralCode($fullName);
                $referredBy = registerResolveReferrerId($pdo, $email);

                $defaultCurrency = registerDefaultCurrencyByCountry($country);

                $stmt = $pdo->prepare("
                    INSERT INTO users
                    (
                        full_name,
                        email,
                        password,
                        country,
                        referral_code,
                        referred_by,
                        payout_currency,
                        partnership_balance_currency,
                        offer_balance_currency,
                        email_verified,
                        email_verified_at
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
                        0,
                        NULL
                    )
                ");

                $stmt->execute([
                    $fullName,
                    $email,
                    $passwordHash,
                    $country,
                    $referralCode,
                    $referredBy,
                    $defaultCurrency,
                    $defaultCurrency,
                    $defaultCurrency
                ]);

                $newUserId = (int)$pdo->lastInsertId();

                createActivity(
                    'signup',
                    activityCountryIcon($country) . ' ' . activityDisplayName($fullName) . ' joined Jobulance',
                    $country,
                    activityCountryIcon($country)
                );

                $token = createEmailVerificationToken($pdo, $newUserId);

                $newUser = [
                    'id' => $newUserId,
                    'full_name' => $fullName,
                    'email' => $email
                ];

                $sent = sendVerificationEmail($newUser, $token);

                if ($referredBy !== null && function_exists('clearReferralCookie')) {
                    clearReferralCookie();
                }

                if ($sent) {
                    redirect('login.php?registered=verify&email=' . urlencode($email));
                }

                redirect('login.php?registered=verify-mail-failed&email=' . urlencode($email));

            } catch (Throwable $e) {
                error_log('Registration error: ' . $e->getMessage());

                if (str_contains(strtolower($e->getMessage()), 'duplicate')) {
                    $error = 'This email or referral code already exists. Please try again.';
                } else {
                    $error = 'Account could not be created. Please try again.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Register - Jobulance</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>

<div class="auth-page">
    <div class="auth-card">

        <div class="auth-logo-img">
            <img src="assets/images/jobulance_name.png" alt="Jobulance">
        </div>

        <h1>Create account</h1>
        <p class="auth-subtitle">
            Start finding remote jobs, surveys, CPA tasks, and online opportunities.
        </p>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">

            <div class="form-group">
                <label>Full name</label>
                <input
                    class="form-control"
                    type="text"
                    name="full_name"
                    value="<?= safe($form['full_name']) ?>"
                    maxlength="120"
                    required
                    autocomplete="name"
                >
            </div>

            <div class="form-group">
                <label>Email address</label>
                <input
                    class="form-control"
                    type="email"
                    name="email"
                    value="<?= safe($form['email']) ?>"
                    required
                    autocomplete="email"
                >
            </div>

            <div class="form-group">
                <label>Country</label>
                <select class="form-control" name="country" required>
                    <option value="">Choose your country</option>

                    <?php foreach ($countries as $countryOption): ?>
                        <option
                            value="<?= safe($countryOption) ?>"
                            <?= $form['country'] === $countryOption ? 'selected' : '' ?>
                        >
                            <?= safe($countryOption) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <small class="form-help">
                    Choose carefully. Your country is locked after setup for withdrawals, pricing, rewards, and account protection.
                </small>
            </div>

            <div class="form-group">
                <label>Password</label>

                <div class="password-field">
                    <input
                        class="form-control"
                        type="password"
                        name="password"
                        id="password"
                        minlength="8"
                        required
                        autocomplete="new-password"
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        data-target="password"
                        aria-label="Show password"
                    >
                        Show
                    </button>
                </div>

                <small class="form-help">
                    Use at least 8 characters.
                </small>
            </div>

            <div class="form-group">
                <label>Confirm password</label>

                <div class="password-field">
                    <input
                        class="form-control"
                        type="password"
                        name="confirm_password"
                        id="confirm_password"
                        minlength="8"
                        required
                        autocomplete="new-password"
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        data-target="confirm_password"
                        aria-label="Show password"
                    >
                        Show
                    </button>
                </div>
            </div>

            <button class="auth-btn" type="submit">
                Create My Account
            </button>

            <div class="auth-divider">
                <span>or</span>
            </div>

            <a href="google-login.php" class="google-auth-btn">
                <img src="assets/images/google_logo.png" alt="Google">
                Sign up with Google
            </a>

        </form>

        <div class="auth-link">
            Already have an account? <a href="login.php">Login</a>
        </div>

    </div>
</div>

<script>
document.querySelectorAll('.password-toggle').forEach(function (button) {
    button.addEventListener('click', function () {
        const targetId = button.getAttribute('data-target');
        const input = document.getElementById(targetId);

        if (!input) {
            return;
        }

        const isHidden = input.type === 'password';

        input.type = isHidden ? 'text' : 'password';
        button.textContent = isHidden ? 'Hide' : 'Show';
        button.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
    });
});
</script>

</body>
</html>