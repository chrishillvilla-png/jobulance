<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

requireLogin();
requireAdmin();

$pdo = getJobulanceDB();

$pageTitle = 'Add CPA Offer - Jobulance';
$extraCss = ['assets/css/admin-cpa.css'];

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function cleanCpaText(string $value, int $maxLength): string
{
    $value = trim(preg_replace('/\s+/', ' ', $value));

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength);
    }

    return substr($value, 0, $maxLength);
}

function cpaMoneySymbol(string $currency): string
{
    return match (strtoupper(trim($currency))) {
        'NGN' => '₦',
        'GBP' => '£',
        'CAD' => 'C$',
        'GHS' => '₵',
        'KES' => 'KSh ',
        'ZAR' => 'R',
        default => '$'
    };
}

$errors = [];

$sourceTypes = ['manual', 'api'];
$approvalTypes = ['manual_review', 'provider_confirmation', 'provider_postback', 'api_status_check'];
$offerTypes = ['Offer', 'Signup', 'App Install', 'Email Submit', 'Survey', 'Free Trial', 'Download', 'Lead Generation', 'Other'];
$categories = ['General', 'Finance', 'Education', 'Mobile', 'Health', 'Gaming', 'Shopping', 'Business', 'Technology', 'Other'];
$locations = [
    'Global',
    'United States',
    'United Kingdom',
    'Canada',
    'Africa',
    'Europe',
    'Asia',
    'North America',
    'Nigeria',
    'Ghana',
    'Kenya',
    'South Africa',
    'Uganda',
    'Tanzania',
    'Rwanda',
    'India',
    'Philippines',
    'Pakistan',
    'Bangladesh',
    'Indonesia',
    'Malaysia',
    'Singapore'
];
$difficulties = ['Beginner', 'Easy', 'Medium', 'Hard'];
$currencies = ['USD', 'NGN', 'GBP', 'CAD', 'GHS', 'KES', 'ZAR'];

$form = [
    'title' => '',
    'provider' => '',
    'external_id' => '',
    'source_type' => 'manual',
    'approval_type' => 'manual_review',
    'offer_type' => 'Offer',
    'category' => 'General',
    'country_group' => 'Global',
    'difficulty' => 'Beginner',
    'provider_payout_amount' => '',
    'provider_payout_currency' => 'USD',
    'reward_amount' => '',
    'reward_currency' => 'USD',
    'payout_text' => '',
    'required_action' => '',
    'offer_url' => '',
    'tracking_url' => '',
    'description' => '',
    'instructions' => '',
    'provider_note' => '',
    'is_premium' => '0',
    'is_active' => '1',
    'expires_at' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['title'] = cleanCpaText((string)($_POST['title'] ?? ''), 180);
    $form['provider'] = cleanCpaText((string)($_POST['provider'] ?? ''), 120);
    $form['external_id'] = cleanCpaText((string)($_POST['external_id'] ?? ''), 120);
    $form['source_type'] = trim((string)($_POST['source_type'] ?? 'manual'));
    $form['approval_type'] = trim((string)($_POST['approval_type'] ?? 'manual_review'));
    $form['offer_type'] = trim((string)($_POST['offer_type'] ?? 'Offer'));
    $form['category'] = trim((string)($_POST['category'] ?? 'General'));
    $form['country_group'] = trim((string)($_POST['country_group'] ?? 'Global'));
    $form['difficulty'] = trim((string)($_POST['difficulty'] ?? 'Beginner'));
    $form['provider_payout_amount'] = trim((string)($_POST['provider_payout_amount'] ?? ''));
    $form['provider_payout_currency'] = strtoupper(trim((string)($_POST['provider_payout_currency'] ?? 'USD')));
    $form['reward_amount'] = trim((string)($_POST['reward_amount'] ?? ''));
    $form['reward_currency'] = strtoupper(trim((string)($_POST['reward_currency'] ?? 'USD')));
    $form['payout_text'] = cleanCpaText((string)($_POST['payout_text'] ?? ''), 180);
    $form['required_action'] = cleanCpaText((string)($_POST['required_action'] ?? ''), 220);
    $form['offer_url'] = trim((string)($_POST['offer_url'] ?? ''));
    $form['tracking_url'] = trim((string)($_POST['tracking_url'] ?? ''));
    $form['description'] = trim((string)($_POST['description'] ?? ''));
    $form['instructions'] = trim((string)($_POST['instructions'] ?? ''));
    $form['provider_note'] = trim((string)($_POST['provider_note'] ?? ''));
    $form['is_premium'] = isset($_POST['is_premium']) ? '1' : '0';
    $form['is_active'] = isset($_POST['is_active']) ? '1' : '0';
    $form['expires_at'] = trim((string)($_POST['expires_at'] ?? ''));

    if (!in_array($form['source_type'], $sourceTypes, true)) {
        $form['source_type'] = 'manual';
    }

    if (!in_array($form['approval_type'], $approvalTypes, true)) {
        $form['approval_type'] = 'manual_review';
    }

    if (!in_array($form['offer_type'], $offerTypes, true)) {
        $form['offer_type'] = 'Offer';
    }

    if (!in_array($form['category'], $categories, true)) {
        $form['category'] = 'General';
    }

    if (!in_array($form['country_group'], $locations, true)) {
        $form['country_group'] = 'Global';
    }

    if (!in_array($form['difficulty'], $difficulties, true)) {
        $form['difficulty'] = 'Beginner';
    }

    if (!in_array($form['provider_payout_currency'], $currencies, true)) {
        $form['provider_payout_currency'] = 'USD';
    }

    if (!in_array($form['reward_currency'], $currencies, true)) {
        $form['reward_currency'] = 'USD';
    }

    $providerPayoutAmount = is_numeric($form['provider_payout_amount'])
        ? (float)$form['provider_payout_amount']
        : -1;

    $rewardAmount = is_numeric($form['reward_amount'])
        ? (float)$form['reward_amount']
        : -1;

    $hasTrackingUrl = ($form['tracking_url'] !== '');
    $hasOfferUrl = ($form['offer_url'] !== '');

    if ($form['title'] === '') {
        $errors[] = 'CPA offer title is required.';
    }

    if ($form['provider'] === '') {
        $errors[] = 'Provider / network name is required.';
    }

    if ($providerPayoutAmount < 0) {
        $errors[] = 'Enter a valid provider payout amount.';
    }

    if ($rewardAmount < 0) {
        $errors[] = 'Enter a valid base user reward amount.';
    }

    if (
        $form['provider_payout_currency'] === $form['reward_currency'] &&
        $providerPayoutAmount >= 0 &&
        $rewardAmount > $providerPayoutAmount
    ) {
        $errors[] = 'Base user reward should not be higher than provider payout when both use the same currency.';
    }

    if (!$hasTrackingUrl && !$hasOfferUrl) {
        $errors[] = 'Enter either a tracking URL or a fallback offer URL.';
    }

    if ($hasTrackingUrl && !filter_var($form['tracking_url'], FILTER_VALIDATE_URL)) {
        $errors[] = 'Enter a valid tracking URL starting with http:// or https://.';
    }

    if ($hasOfferUrl && !filter_var($form['offer_url'], FILTER_VALIDATE_URL)) {
        $errors[] = 'Enter a valid fallback offer URL starting with http:// or https://.';
    }

    if ($form['description'] === '') {
        $errors[] = 'CPA offer description is required.';
    }

    if ($form['instructions'] === '') {
        $errors[] = 'User instructions are required.';
    }

    if ($form['payout_text'] === '' && $rewardAmount >= 0) {
        $symbol = cpaMoneySymbol($form['reward_currency']);

        if ($form['is_premium'] === '1') {
            $form['payout_text'] = 'Earn up to ' . $symbol . number_format($rewardAmount, 2) . ' at Pro rate after valid provider approval';
        } else {
            $form['payout_text'] = 'Earn up to ' . $symbol . number_format($rewardAmount, 2) . ' after valid provider approval';
        }
    }

    if (empty($errors)) {
        try {
            $expiresValue = $form['expires_at'] !== '' ? $form['expires_at'] . ' 23:59:59' : null;

            $stmt = $pdo->prepare("
                INSERT INTO cpa_offers (
                    title,
                    provider,
                    external_id,
                    source_type,
                    approval_type,
                    offer_type,
                    category,
                    country_group,
                    difficulty,
                    provider_payout_amount,
                    provider_payout_currency,
                    reward_amount,
                    reward_currency,
                    payout_text,
                    required_action,
                    offer_url,
                    tracking_url,
                    description,
                    instructions,
                    provider_note,
                    is_tutorial,
                    is_premium,
                    is_active,
                    expires_at,
                    created_at
                ) VALUES (
                    :title,
                    :provider,
                    :external_id,
                    :source_type,
                    :approval_type,
                    :offer_type,
                    :category,
                    :country_group,
                    :difficulty,
                    :provider_payout_amount,
                    :provider_payout_currency,
                    :reward_amount,
                    :reward_currency,
                    :payout_text,
                    :required_action,
                    :offer_url,
                    :tracking_url,
                    :description,
                    :instructions,
                    :provider_note,
                    0,
                    :is_premium,
                    :is_active,
                    :expires_at,
                    NOW()
                )
            ");

            $stmt->execute([
                ':title' => $form['title'],
                ':provider' => $form['provider'],
                ':external_id' => $form['external_id'],
                ':source_type' => $form['source_type'],
                ':approval_type' => $form['approval_type'],
                ':offer_type' => $form['offer_type'],
                ':category' => $form['category'],
                ':country_group' => $form['country_group'],
                ':difficulty' => $form['difficulty'],
                ':provider_payout_amount' => $providerPayoutAmount,
                ':provider_payout_currency' => $form['provider_payout_currency'],
                ':reward_amount' => $rewardAmount,
                ':reward_currency' => $form['reward_currency'],
                ':payout_text' => $form['payout_text'],
                ':required_action' => $form['required_action'],
                ':offer_url' => $form['offer_url'],
                ':tracking_url' => $form['tracking_url'],
                ':description' => $form['description'],
                ':instructions' => $form['instructions'],
                ':provider_note' => $form['provider_note'],
                ':is_premium' => (int)$form['is_premium'],
                ':is_active' => (int)$form['is_active'],
                ':expires_at' => $expiresValue
            ]);

            createActivity(
                'cpa_added',
                '🎯 A new CPA task was added to Jobulance',
                'Global',
                '🎯'
            );

            header('Location: admin-cpa.php?added=1');
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Could not add CPA offer: ' . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../app/includes/header.php';
?>

<main class="page-wrap admin-cpa-page">
    <section class="admin-cpa-hero">
        <div>
            <span class="eyebrow">CPA Management</span>
            <h1>Add CPA Offer</h1>
            <p>
                Add a CPA task from a provider/network. Free and Pro users can participate, while Pro users receive a higher reward rate where enabled.
            </p>
        </div>

        <div class="admin-cpa-actions">
            <a href="admin-cpa.php" class="btn btn-light">← Back to CPA Offers</a>
            <a href="admin.php" class="btn btn-outline">Admin Hub</a>
        </div>
    </section>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <strong>Please fix the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= h($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <section class="admin-form-card">
        <form method="POST" action="admin-add-cpa.php" class="admin-cpa-form">
            <div class="form-grid">

                <div class="form-group">
                    <label for="title">CPA Offer Title <span>*</span></label>
                    <input type="text" id="title" name="title" value="<?= h($form['title']) ?>" maxlength="180" placeholder="Example: Complete free signup" required>
                </div>

                <div class="form-group">
                    <label for="provider">Provider / Network <span>*</span></label>
                    <input type="text" id="provider" name="provider" value="<?= h($form['provider']) ?>" maxlength="120" placeholder="Example: CPAlead, MaxBounty, Adsterra" required>
                </div>

                <div class="form-group">
                    <label for="external_id">Provider Offer ID</label>
                    <input type="text" id="external_id" name="external_id" value="<?= h($form['external_id']) ?>" maxlength="120" placeholder="Example: OFFER-12345">
                </div>

                <div class="form-group">
                    <label for="source_type">Source Type</label>
                    <select id="source_type" name="source_type">
                        <?php foreach ($sourceTypes as $sourceType): ?>
                            <option value="<?= h($sourceType) ?>" <?= $form['source_type'] === $sourceType ? 'selected' : '' ?>>
                                <?= h(ucfirst($sourceType)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="approval_type">Approval Type</label>
                    <select id="approval_type" name="approval_type">
                        <option value="manual_review" <?= $form['approval_type'] === 'manual_review' ? 'selected' : '' ?>>Manual Review</option>
                        <option value="provider_confirmation" <?= $form['approval_type'] === 'provider_confirmation' ? 'selected' : '' ?>>Provider Confirmation</option>
                        <option value="provider_postback" <?= $form['approval_type'] === 'provider_postback' ? 'selected' : '' ?>>Provider Postback</option>
                        <option value="api_status_check" <?= $form['approval_type'] === 'api_status_check' ? 'selected' : '' ?>>API Status Check</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="offer_type">Offer Type</label>
                    <select id="offer_type" name="offer_type">
                        <?php foreach ($offerTypes as $type): ?>
                            <option value="<?= h($type) ?>" <?= $form['offer_type'] === $type ? 'selected' : '' ?>>
                                <?= h($type) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="category">Category <span>*</span></label>
                    <select id="category" name="category" required>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= h($category) ?>" <?= $form['category'] === $category ? 'selected' : '' ?>>
                                <?= h($category) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="country_group">Eligible Location</label>
                    <select id="country_group" name="country_group">
                        <?php foreach ($locations as $location): ?>
                            <option value="<?= h($location) ?>" <?= $form['country_group'] === $location ? 'selected' : '' ?>>
                                <?= h($location) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="difficulty">Difficulty</label>
                    <select id="difficulty" name="difficulty">
                        <?php foreach ($difficulties as $difficulty): ?>
                            <option value="<?= h($difficulty) ?>" <?= $form['difficulty'] === $difficulty ? 'selected' : '' ?>>
                                <?= h($difficulty) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="provider_payout_amount">Provider Pays Jobulance <span>*</span></label>
                    <input type="number" id="provider_payout_amount" name="provider_payout_amount" value="<?= h($form['provider_payout_amount']) ?>" min="0" step="0.01" placeholder="Example: 1.00" required>
                </div>

                <div class="form-group">
                    <label for="provider_payout_currency">Provider Payout Currency</label>
                    <select id="provider_payout_currency" name="provider_payout_currency">
                        <?php foreach ($currencies as $currency): ?>
                            <option value="<?= h($currency) ?>" <?= $form['provider_payout_currency'] === $currency ? 'selected' : '' ?>>
                                <?= h($currency) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="reward_amount">Base User Reward <span>*</span></label>
                    <input type="number" id="reward_amount" name="reward_amount" value="<?= h($form['reward_amount']) ?>" min="0" step="0.01" placeholder="Example: 0.60" required>
                    <small>This is the base reward. The user’s final reward is adjusted by Free/Pro rate when they start the task.</small>
                </div>

                <div class="form-group">
                    <label for="reward_currency">User Reward Currency</label>
                    <select id="reward_currency" name="reward_currency">
                        <?php foreach ($currencies as $currency): ?>
                            <option value="<?= h($currency) ?>" <?= $form['reward_currency'] === $currency ? 'selected' : '' ?>>
                                <?= h($currency) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group full">
                    <label for="payout_text">Public Payout Text</label>
                    <input type="text" id="payout_text" name="payout_text" value="<?= h($form['payout_text']) ?>" maxlength="180" placeholder="Earn up to $0.60 after valid provider approval">
                </div>

                <div class="form-group">
                    <label for="expires_at">Expiry Date</label>
                    <input
                        type="date"
                        id="expires_at"
                        name="expires_at"
                        value="<?= h($form['expires_at'] ?? '') ?>"
                    >
                </div>

                <div class="form-group full">
                    <label for="required_action">Required Action</label>
                    <input type="text" id="required_action" name="required_action" value="<?= h($form['required_action']) ?>" maxlength="220" placeholder="Example: Sign up, verify email, and complete profile">
                </div>

                <div class="form-group full">
                    <label for="tracking_url">Tracking URL</label>
                    <input type="url" id="tracking_url" name="tracking_url" value="<?= h($form['tracking_url']) ?>" placeholder="https://provider.com/track?affiliate_id=jobulance...">
                    <small>Preferred. Use Jobulance’s affiliate/provider tracking link when available.</small>
                </div>

                <div class="form-group full">
                    <label for="offer_url">Fallback Offer URL</label>
                    <input type="url" id="offer_url" name="offer_url" value="<?= h($form['offer_url']) ?>" placeholder="https://provider.com/offer-page">
                    <small>Required only if tracking URL is not available.</small>
                </div>

                <div class="form-group full">
                    <label for="description">Public Description <span>*</span></label>
                    <textarea id="description" name="description" rows="5" placeholder="Explain the CPA offer in simple user-friendly language." required><?= h($form['description']) ?></textarea>
                </div>

                <div class="form-group full">
                    <label for="instructions">User Instructions <span>*</span></label>
                    <textarea id="instructions" name="instructions" rows="5" placeholder="Tell users what to do on the provider site and what proof may be required." required><?= h($form['instructions']) ?></textarea>
                </div>

                <div class="form-group full">
                    <label for="provider_note">Internal Provider Note</label>
                    <textarea id="provider_note" name="provider_note" rows="4" placeholder="Private admin note: provider restrictions, approval condition, payout rule, duplicate policy, etc."><?= h($form['provider_note']) ?></textarea>
                </div>

                <div class="form-group full checkbox-row">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_premium" value="1" <?= $form['is_premium'] === '1' ? 'checked' : '' ?>>
                        <span>Higher Pro reward rate</span>
                    </label>
                </div>

                <div class="form-group full checkbox-row">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_active" value="1" <?= $form['is_active'] === '1' ? 'checked' : '' ?>>
                        <span>Publish this CPA offer immediately</span>
                    </label>
                </div>

            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save CPA Offer</button>
                <a href="admin-cpa.php" class="btn btn-light">Cancel</a>
            </div>
        </form>
    </section>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
