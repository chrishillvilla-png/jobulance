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
| currentUser() may contain old session data. Profile must use the latest
| country/payout details from the database because country is now locked.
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

$pageTitle = 'My Profile';
$extraCss = ['assets/css/profile.css'];

$error = '';
$success = '';

$currentCountry = trim((string)($user['country'] ?? ''));

$countryIsLocked = (
    $currentCountry !== ''
    && strtolower($currentCountry) !== 'other'
);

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

function profileDefaultCurrency(string $country): string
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

function profilePhotoUrl($photoPath): string
{
    $photoPath = trim((string)$photoPath);

    if ($photoPath === '') {
        return '';
    }

    if (str_starts_with($photoPath, 'http://') || str_starts_with($photoPath, 'https://')) {
        return $photoPath;
    }

    return publicUrl(ltrim($photoPath, '/'));
}

function profileCleanText(string $value, int $limit): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/u', ' ', $value);

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $limit);
    }

    return substr($value, 0, $limit);
}

$displayPayoutCurrency = strtoupper(trim((string)($user['payout_currency'] ?? '')));

if ($displayPayoutCurrency === '' && $countryIsLocked) {
    $displayPayoutCurrency = profileDefaultCurrency($currentCountry);
}

if ($displayPayoutCurrency === '') {
    $displayPayoutCurrency = DEFAULT_CURRENCY;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fullName = profileCleanText((string)($_POST['full_name'] ?? ''), 120);
    $phone = profileCleanText((string)($_POST['phone'] ?? ''), 80);
    $whatsapp = profileCleanText((string)($_POST['whatsapp'] ?? ''), 80);

    /*
    |--------------------------------------------------------------------------
    | Country Lock
    |--------------------------------------------------------------------------
    | If country is already set, ignore any posted country value.
    | If country is missing, allow first-time country selection only.
    */
    if ($countryIsLocked) {
        $country = $currentCountry;
        $payoutCurrency = $displayPayoutCurrency;
    } else {
        $country = trim((string)($_POST['country'] ?? ''));

        if ($country !== '' && $country !== 'Other') {
            $payoutCurrency = profileDefaultCurrency($country);
        } else {
            $payoutCurrency = '';
        }
    }

    $paymentName = profileCleanText((string)($_POST['payment_name'] ?? ''), 120);
    $bankName = profileCleanText((string)($_POST['bank_name'] ?? ''), 160);
    $bankAccountNumber = profileCleanText((string)($_POST['bank_account_number'] ?? ''), 120);

    /*
    |--------------------------------------------------------------------------
    | Bank/Payment Country
    |--------------------------------------------------------------------------
    | Locked to profile country. User cannot change this manually.
    */
    $bankCountry = $countryIsLocked ? $currentCountry : $country;

    $profilePhotoPath = $user['profile_photo'] ?? '';

    if ($fullName === '') {
        $error = 'Please enter your full name.';
    } elseif (!$countryIsLocked && !in_array($country, $countries, true)) {
        $error = 'Please select your country from the list.';
    } elseif (!$countryIsLocked && $country === 'Other') {
        $error = 'Please choose your exact country if it is listed. If your country is not listed yet, contact support before continuing.';
    } elseif ($country === '') {
        $error = 'Please select your country.';
    } elseif ($payoutCurrency === '') {
        $error = 'Payout currency could not be determined from your country.';
    } else {

        if (!empty($_FILES['profile_photo']['name'])) {

            if ($_FILES['profile_photo']['error'] !== UPLOAD_ERR_OK) {
                $uploadErrors = [
                    UPLOAD_ERR_INI_SIZE => 'The uploaded image is larger than the server allows.',
                    UPLOAD_ERR_FORM_SIZE => 'The uploaded image is too large.',
                    UPLOAD_ERR_PARTIAL => 'The image was only partially uploaded.',
                    UPLOAD_ERR_NO_FILE => 'No image was uploaded.',
                    UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary upload folder.',
                    UPLOAD_ERR_CANT_WRITE => 'Could not write uploaded file to disk.',
                    UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the upload.'
                ];

                $error = $uploadErrors[$_FILES['profile_photo']['error']] ?? 'Unknown upload error.';
            } else {

                $uploadDir = __DIR__ . '/uploads/profile-photos/';

                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }

                if (!is_writable($uploadDir)) {
                    $error = 'Upload folder is not writable: public/uploads/profile-photos/';
                } else {

                    $fileTmp = $_FILES['profile_photo']['tmp_name'];
                    $fileSize = (int)$_FILES['profile_photo']['size'];
                    $imageInfo = getimagesize($fileTmp);

                    if ($imageInfo === false) {
                        $error = 'Please upload a valid image file.';
                    } elseif ($fileSize > 2 * 1024 * 1024) {
                        $error = 'Profile photo must not be larger than 2MB.';
                    } else {

                        $mimeType = $imageInfo['mime'];

                        $allowedTypes = [
                            'image/jpeg' => 'jpg',
                            'image/png' => 'png',
                            'image/webp' => 'webp'
                        ];

                        if (!isset($allowedTypes[$mimeType])) {
                            $error = 'Profile photo must be JPG, PNG, or WEBP.';
                        } else {
                            $extension = $allowedTypes[$mimeType];
                            $fileName = 'user-' . $userId . '-' . time() . '.' . $extension;
                            $destination = $uploadDir . $fileName;

                            if (move_uploaded_file($fileTmp, $destination)) {
                                $profilePhotoPath = 'uploads/profile-photos/' . $fileName;
                            } else {
                                $error = 'Could not move uploaded profile photo.';
                            }
                        }
                    }
                }
            }
        }

        if ($error === '') {

            if ($countryIsLocked) {
                $update = $pdo->prepare("
                    UPDATE users
                    SET
                        full_name = ?,
                        phone = ?,
                        whatsapp = ?,
                        payout_currency = CASE
                            WHEN payout_currency IS NULL OR payout_currency = ''
                                THEN ?
                            ELSE payout_currency
                        END,
                        payment_name = ?,
                        bank_name = ?,
                        bank_account_number = ?,
                        bank_country = ?,
                        profile_photo = ?
                    WHERE id = ?
                    LIMIT 1
                ");

                $update->execute([
                    $fullName,
                    $phone,
                    $whatsapp,
                    $payoutCurrency,
                    $paymentName,
                    $bankName,
                    $bankAccountNumber,
                    $bankCountry,
                    $profilePhotoPath,
                    $userId
                ]);
            } else {
                $update = $pdo->prepare("
                    UPDATE users
                    SET
                        full_name = ?,
                        phone = ?,
                        whatsapp = ?,
                        country = ?,
                        payout_currency = ?,
                        partnership_balance_currency = CASE
                            WHEN partnership_balance_currency IS NULL OR partnership_balance_currency = ''
                                THEN ?
                            ELSE partnership_balance_currency
                        END,
                        offer_balance_currency = CASE
                            WHEN offer_balance_currency IS NULL OR offer_balance_currency = ''
                                THEN ?
                            ELSE offer_balance_currency
                        END,
                        payment_name = ?,
                        bank_name = ?,
                        bank_account_number = ?,
                        bank_country = ?,
                        profile_photo = ?
                    WHERE id = ?
                    AND (
                        country IS NULL
                        OR country = ''
                        OR country = 'Other'
                    )
                    LIMIT 1
                ");

                $update->execute([
                    $fullName,
                    $phone,
                    $whatsapp,
                    $country,
                    $payoutCurrency,
                    $payoutCurrency,
                    $payoutCurrency,
                    $paymentName,
                    $bankName,
                    $bankAccountNumber,
                    $bankCountry,
                    $profilePhotoPath,
                    $userId
                ]);

                if ($update->rowCount() < 1) {
                    $error = 'Country could not be updated because your profile country is already locked.';
                } else {
                    createActivity(
                        'profile_completed',
                        activityCountryIcon($country) . ' ' . activityDisplayName($fullName) . ' completed profile setup',
                        $country,
                        activityCountryIcon($country)
                    );
                }
            }

            if ($error === '') {
                $success = 'Profile updated successfully.';

                $refresh = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
                $refresh->execute([$userId]);
                $user = $refresh->fetch(PDO::FETCH_ASSOC) ?: $user;

                $currentCountry = trim((string)($user['country'] ?? ''));
                $countryIsLocked = (
                    $currentCountry !== ''
                    && strtolower($currentCountry) !== 'other'
                );

                $displayPayoutCurrency = strtoupper(trim((string)($user['payout_currency'] ?? '')));

                if ($displayPayoutCurrency === '' && $countryIsLocked) {
                    $displayPayoutCurrency = profileDefaultCurrency($currentCountry);
                }

                if ($displayPayoutCurrency === '') {
                    $displayPayoutCurrency = DEFAULT_CURRENCY;
                }
            }
        }
    }
}

$photoUrl = profilePhotoUrl($user['profile_photo'] ?? '');

$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

$isPartner = (
    ($user['partner_status'] ?? 'not_partner') === 'active'
    || (int)($user['partnership_activated'] ?? 0) === 1
);
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="profile-page">
    <div class="container">

        <section class="profile-hero">
            <div>
                <span class="profile-kicker">My Profile</span>
                <h1>Manage your account and payout details</h1>
                <p>
                    Update your profile photo and contact details. Your country is locked after setup to protect
                    withdrawals, pricing, rewards, and account integrity.
                </p>
            </div>

            <div class="profile-status-card">
                <span>Membership</span>
                <strong><?= $isPro ? 'Pro Member' : 'Free Member' ?></strong>
                <small>Partner: <?= $isPartner ? 'Active Partner' : safe(ucfirst(str_replace('_', ' ', $user['partner_status'] ?? 'not_partner'))) ?></small>
            </div>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <?php if ($countryIsLocked): ?>
            <div class="alert info">
                Your country is locked to your profile:
                <strong><?= safe($currentCountry) ?></strong>.
                If you relocate, request a country change through support/admin verification before changing payout country.
            </div>
        <?php else: ?>
            <div class="alert error">
                Please select your country carefully. After setup, your country will be locked for withdrawals, pricing, rewards, and profile integrity.
            </div>
        <?php endif; ?>

        <section class="profile-card">

            <form method="post" enctype="multipart/form-data" class="profile-form">

                <div class="profile-photo-area">
                    <div class="profile-photo-preview">
                        <?php if ($photoUrl !== ''): ?>
                            <img src="<?= safe($photoUrl) ?>" alt="<?= safe($user['full_name']) ?>">
                        <?php else: ?>
                            <span><?= safe(strtoupper(substr(trim($user['full_name'] ?? 'U'), 0, 1))) ?></span>
                        <?php endif; ?>
                    </div>

                    <div>
                        <h2><?= safe($user['full_name']) ?></h2>
                        <p><?= safe($user['email']) ?></p>
                        <label class="upload-photo-btn">
                            Upload Profile Photo
                            <input type="file" name="profile_photo" accept="image/png,image/jpeg,image/webp">
                        </label>
                        <small>JPG, PNG, or WEBP. Max 2MB.</small>
                    </div>
                </div>

                <div class="form-grid">

                    <div class="form-group">
                        <label>Full Name</label>
                        <input
                            type="text"
                            name="full_name"
                            class="form-control"
                            value="<?= safe($user['full_name'] ?? '') ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Email</label>
                        <input
                            type="email"
                            class="form-control"
                            value="<?= safe($user['email'] ?? '') ?>"
                            disabled
                        >
                        <small>Email change can be added later with verification.</small>
                    </div>

                    <div class="form-group">
                        <label>Phone</label>
                        <input
                            type="text"
                            name="phone"
                            class="form-control"
                            value="<?= safe($user['phone'] ?? '') ?>"
                            placeholder="+234..."
                        >
                    </div>

                    <div class="form-group">
                        <label>WhatsApp</label>
                        <input
                            type="text"
                            name="whatsapp"
                            class="form-control"
                            value="<?= safe($user['whatsapp'] ?? '') ?>"
                            placeholder="+234..."
                        >
                    </div>

                    <div class="form-group">
                        <label>Country</label>

                        <?php if ($countryIsLocked): ?>
                            <input
                                type="text"
                                class="form-control locked-profile-input"
                                value="<?= safe($currentCountry) ?>"
                                readonly
                            >
                            <small>Country is locked. Contact support/admin if you relocated.</small>
                        <?php else: ?>
                            <select name="country" class="form-control" required>
                                <option value="">Choose Country</option>
                                <?php foreach ($countries as $country): ?>
                                    <option value="<?= safe($country) ?>" <?= ($currentCountry === $country) ? 'selected' : '' ?>>
                                        <?= safe($country) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label>Payout Currency</label>
                        <input
                            type="text"
                            class="form-control locked-profile-input"
                            value="<?= safe($displayPayoutCurrency) ?>"
                            readonly
                        >
                        <small>Payout currency is based on your country and wallet setup.</small>
                    </div>

                </div>

                <div class="profile-section-title">
                    <h3>Payment / Withdrawal Details</h3>
                    <p>
                        These optional details help with manual review. Withdrawal requests will still collect structured payout details separately.
                    </p>
                </div>

                <div class="form-grid">

                    <div class="form-group">
                        <label>Payment Account Name</label>
                        <input
                            type="text"
                            name="payment_name"
                            class="form-control"
                            value="<?= safe($user['payment_name'] ?? '') ?>"
                            placeholder="Name on bank or mobile money account"
                        >
                    </div>

                    <div class="form-group">
                        <label>Bank / Mobile Money Provider</label>
                        <input
                            type="text"
                            name="bank_name"
                            class="form-control"
                            value="<?= safe($user['bank_name'] ?? '') ?>"
                            placeholder="GTBank, PayPal, Wise, MTN MoMo, etc."
                        >
                    </div>

                    <div class="form-group">
                        <label>Account Number / Payment ID</label>
                        <input
                            type="text"
                            name="bank_account_number"
                            class="form-control"
                            value="<?= safe($user['bank_account_number'] ?? '') ?>"
                            placeholder="Account number, wallet number, or payment ID"
                        >
                    </div>

                    <div class="form-group">
                        <label>Bank / Payment Country</label>
                        <input
                            type="text"
                            class="form-control locked-profile-input"
                            value="<?= safe($countryIsLocked ? $currentCountry : 'Select country first') ?>"
                            readonly
                        >
                        <small>This follows your locked profile country.</small>
                    </div>

                </div>

                <div class="profile-links-row">
                    <a href="cv-builder.php">My CV</a>
                    <a href="my-offers.php">My Tasks</a>
                    <a href="partners.php">Partner / Referrals</a>
                    <a href="withdraw.php">Withdraw</a>
                    <a href="change-password.php">Change Password</a>
                </div>

                <button type="submit" class="profile-save-btn">
                    Save Profile
                </button>

            </form>

        </section>

    </div>
</main>

<style>
    .locked-profile-input{
        background:#f8fbff !important;
        border-color:#bfdbfe !important;
        color:#0f172a !important;
        font-weight:900;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.querySelector('input[name="profile_photo"]');
    const preview = document.querySelector('.profile-photo-preview');

    if (input && preview) {
        input.addEventListener('change', function () {
            const file = this.files && this.files[0];

            if (!file) {
                return;
            }

            const reader = new FileReader();

            reader.onload = function (event) {
                preview.innerHTML = '<img src="' + event.target.result + '" alt="Profile preview">';
            };

            reader.readAsDataURL(file);
        });
    }
});
</script>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>