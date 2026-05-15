<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

requireLogin();
requireAdmin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

$pdo = getJobulanceDB();

$surveyId = (int)($_GET['id'] ?? 0);

if ($surveyId <= 0) {
    redirect('admin-surveys.php');
}

$stmt = $pdo->prepare("
    SELECT *
    FROM surveys
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$surveyId]);
$survey = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$survey) {
    redirect('admin-surveys.php');
}

$pageTitle = 'Edit Survey';
$extraCss = ['assets/css/admin-survey-form.css'];

$error = '';

$countryOptions = [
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

$categoryOptions = [
    'General',
    'Consumer Opinion',
    'Technology',
    'Work & Career',
    'Education',
    'Shopping',
    'Health',
    'Finance',
    'Lifestyle',
    'Business',
    'Mobile',
    'Gaming',
    'Other'
];

$currencyOptions = [
    'USD',
    'NGN',
    'GBP',
    'CAD',
    'GHS',
    'KES',
    'ZAR'
];

$approvalOptions = [
    'provider_confirmation' => 'Provider Confirmation',
    'provider_postback' => 'Provider Postback',
    'api_status_check' => 'API Status Check',
    'manual_review' => 'Manual Review'
];

function adminEditSurveyMoneySymbol(string $currency): string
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

function adminEditSurveyCleanText(string $value, int $maxLength): string
{
    $value = trim(preg_replace('/\s+/', ' ', $value));

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength);
    }

    return substr($value, 0, $maxLength);
}

$expiryDate = '';

if (!empty($survey['expires_at'])) {
    $expiryDate = date('Y-m-d', strtotime($survey['expires_at']));
}

$form = [
    'title' => $survey['title'] ?? '',
    'provider' => $survey['provider'] ?? '',
    'country_group' => $survey['country_group'] ?? 'Global',
    'category' => $survey['category'] ?? 'General',
    'reward_text' => $survey['reward_text'] ?? '',
    'estimated_time' => $survey['estimated_time'] ?? '',
    'description' => $survey['description'] ?? '',
    'survey_url' => $survey['survey_url'] ?? '',
    'tracking_url' => $survey['tracking_url'] ?? '',
    'source_type' => $survey['source_type'] ?? 'manual',
    'external_id' => $survey['external_id'] ?? '',
    'approval_type' => $survey['approval_type'] ?? 'provider_confirmation',
    'provider_payout_amount' => $survey['provider_payout_amount'] ?? '0.00',
    'provider_payout_currency' => strtoupper((string)($survey['provider_payout_currency'] ?? 'USD')),
    'reward_amount' => $survey['reward_amount'] ?? '0.00',
    'reward_currency' => strtoupper((string)($survey['reward_currency'] ?? 'USD')),
    'provider_note' => $survey['provider_note'] ?? '',
    'is_premium' => (int)($survey['is_premium'] ?? 0),
    'is_active' => (int)($survey['is_active'] ?? 1),
    'expires_at' => $expiryDate
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $form['title'] = adminEditSurveyCleanText((string)($_POST['title'] ?? ''), 180);
    $form['provider'] = adminEditSurveyCleanText((string)($_POST['provider'] ?? ''), 120);
    $form['country_group'] = trim((string)($_POST['country_group'] ?? 'Global'));
    $form['category'] = trim((string)($_POST['category'] ?? 'General'));
    $form['reward_text'] = adminEditSurveyCleanText((string)($_POST['reward_text'] ?? ''), 180);
    $form['estimated_time'] = adminEditSurveyCleanText((string)($_POST['estimated_time'] ?? ''), 60);
    $form['description'] = trim((string)($_POST['description'] ?? ''));
    $form['survey_url'] = trim((string)($_POST['survey_url'] ?? ''));
    $form['tracking_url'] = trim((string)($_POST['tracking_url'] ?? ''));
    $form['source_type'] = trim((string)($_POST['source_type'] ?? 'manual'));
    $form['external_id'] = adminEditSurveyCleanText((string)($_POST['external_id'] ?? ''), 120);
    $form['approval_type'] = trim((string)($_POST['approval_type'] ?? 'provider_confirmation'));
    $form['provider_payout_amount'] = trim((string)($_POST['provider_payout_amount'] ?? ''));
    $form['provider_payout_currency'] = strtoupper(trim((string)($_POST['provider_payout_currency'] ?? 'USD')));
    $form['reward_amount'] = trim((string)($_POST['reward_amount'] ?? ''));
    $form['reward_currency'] = strtoupper(trim((string)($_POST['reward_currency'] ?? 'USD')));
    $form['provider_note'] = trim((string)($_POST['provider_note'] ?? ''));
    $form['is_premium'] = isset($_POST['is_premium']) ? 1 : 0;
    $form['is_active'] = isset($_POST['is_active']) ? 1 : 0;
    $form['expires_at'] = trim((string)($_POST['expires_at'] ?? ''));

    if (!in_array($form['country_group'], $countryOptions, true)) {
        $form['country_group'] = 'Global';
    }

    if (!in_array($form['category'], $categoryOptions, true)) {
        $form['category'] = 'General';
    }

    if (!in_array($form['provider_payout_currency'], $currencyOptions, true)) {
        $form['provider_payout_currency'] = 'USD';
    }

    if (!in_array($form['reward_currency'], $currencyOptions, true)) {
        $form['reward_currency'] = 'USD';
    }

    if (!in_array($form['source_type'], ['manual', 'api'], true)) {
        $form['source_type'] = 'manual';
    }

    if (!array_key_exists($form['approval_type'], $approvalOptions)) {
        $form['approval_type'] = 'provider_confirmation';
    }

    $providerPayoutAmount = is_numeric($form['provider_payout_amount'])
        ? (float)$form['provider_payout_amount']
        : -1;

    $rewardAmount = is_numeric($form['reward_amount'])
        ? (float)$form['reward_amount']
        : -1;

    $hasTrackingUrl = ($form['tracking_url'] !== '');
    $hasSurveyUrl = ($form['survey_url'] !== '');

    if ($form['title'] === '') {
        $error = 'Please enter the survey title.';
    } elseif ($form['provider'] === '') {
        $error = 'Please enter the survey provider name.';
    } elseif ($form['description'] === '') {
        $error = 'Please enter the survey description.';
    } elseif (!$hasTrackingUrl && !$hasSurveyUrl) {
        $error = 'Please enter either a tracking URL or a fallback survey URL.';
    } elseif ($hasTrackingUrl && !filter_var($form['tracking_url'], FILTER_VALIDATE_URL)) {
        $error = 'Please enter a valid tracking URL starting with http:// or https://.';
    } elseif ($hasSurveyUrl && !filter_var($form['survey_url'], FILTER_VALIDATE_URL)) {
        $error = 'Please enter a valid fallback survey URL starting with http:// or https://.';
    } elseif ($providerPayoutAmount < 0) {
        $error = 'Please enter a valid provider payout amount.';
    } elseif ($rewardAmount < 0) {
        $error = 'Please enter a valid base user reward amount.';
    } elseif ($form['provider_payout_currency'] === $form['reward_currency'] && $rewardAmount > $providerPayoutAmount) {
        $error = 'Base user reward should not be higher than provider payout when both use the same currency.';
    } else {

        $expiresValue = $form['expires_at'] !== '' ? $form['expires_at'] . ' 23:59:59' : null;

        if ($form['reward_text'] === '') {
            $symbol = adminEditSurveyMoneySymbol($form['reward_currency']);

            if ((int)$form['is_premium'] === 1) {
                $form['reward_text'] = 'Earn up to ' . $symbol . number_format($rewardAmount, 2) . ' at Pro rate after valid provider approval';
            } else {
                $form['reward_text'] = 'Earn up to ' . $symbol . number_format($rewardAmount, 2) . ' after valid provider approval';
            }
        }

        $update = $pdo->prepare("
            UPDATE surveys
            SET
                title = ?,
                provider = ?,
                country_group = ?,
                category = ?,
                reward_text = ?,
                estimated_time = ?,
                description = ?,
                survey_url = ?,
                tracking_url = ?,
                is_premium = ?,
                is_active = ?,
                source_type = ?,
                external_id = ?,
                approval_type = ?,
                provider_payout_amount = ?,
                provider_payout_currency = ?,
                reward_amount = ?,
                reward_currency = ?,
                provider_note = ?,
                expires_at = ?
            WHERE id = ?
            LIMIT 1
        ");

        $update->execute([
            $form['title'],
            $form['provider'],
            $form['country_group'],
            $form['category'],
            $form['reward_text'],
            $form['estimated_time'],
            $form['description'],
            $form['survey_url'],
            $form['tracking_url'],
            $form['is_premium'],
            $form['is_active'],
            $form['source_type'],
            $form['external_id'],
            $form['approval_type'],
            $providerPayoutAmount,
            $form['provider_payout_currency'],
            $rewardAmount,
            $form['reward_currency'],
            $form['provider_note'],
            $expiresValue,
            $surveyId
        ]);

        createActivity(
            'survey_updated',
            '📝 A provider survey task was updated on Jobulance',
            'Global',
            '📝'
        );

        redirect('admin-surveys.php?edited=1');
    }
}
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="admin-survey-form-page">
    <div class="container">

        <section class="admin-survey-form-hero">
            <div>
                <span class="admin-survey-form-kicker">Admin Surveys</span>
                <h1>Edit Survey</h1>
                <p>
                    Update this provider-based survey task. Free and Pro users can participate, while Pro members receive a higher reward rate where enabled.
                </p>
            </div>

            <a href="admin-surveys.php" class="admin-survey-back-btn">
                ← Back to Surveys
            </a>
        </section>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <section class="admin-survey-form-card">

            <form method="post" class="admin-survey-form">

                <div class="form-grid">

                    <div class="form-group">
                        <label>Survey Title</label>
                        <input
                            type="text"
                            name="title"
                            class="form-control"
                            value="<?= safe($form['title']) ?>"
                            maxlength="180"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Provider / Network</label>
                        <input
                            type="text"
                            name="provider"
                            class="form-control"
                            value="<?= safe($form['provider']) ?>"
                            maxlength="120"
                            placeholder="Survey provider name"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>External / Provider ID</label>
                        <input
                            type="text"
                            name="external_id"
                            class="form-control"
                            value="<?= safe($form['external_id']) ?>"
                            maxlength="120"
                            placeholder="Optional provider/API survey ID"
                        >
                    </div>

                    <div class="form-group">
                        <label>Source Type</label>
                        <select name="source_type" class="form-control">
                            <option value="manual" <?= $form['source_type'] === 'manual' ? 'selected' : '' ?>>Manual</option>
                            <option value="api" <?= $form['source_type'] === 'api' ? 'selected' : '' ?>>API</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Approval Type</label>
                        <select name="approval_type" class="form-control">
                            <?php foreach ($approvalOptions as $value => $label): ?>
                                <option value="<?= safe($value) ?>" <?= $form['approval_type'] === $value ? 'selected' : '' ?>>
                                    <?= safe($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Country / Region Group</label>
                        <select name="country_group" class="form-control">
                            <?php foreach ($countryOptions as $option): ?>
                                <option value="<?= safe($option) ?>" <?= $form['country_group'] === $option ? 'selected' : '' ?>>
                                    <?= safe($option) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Category</label>
                        <select name="category" class="form-control">
                            <?php foreach ($categoryOptions as $option): ?>
                                <option value="<?= safe($option) ?>" <?= $form['category'] === $option ? 'selected' : '' ?>>
                                    <?= safe($option) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Estimated Time</label>
                        <input
                            type="text"
                            name="estimated_time"
                            class="form-control"
                            value="<?= safe($form['estimated_time']) ?>"
                            maxlength="60"
                            placeholder="5 - 10 mins"
                        >
                    </div>

                    <div class="form-group">
                        <label>Provider Pays Jobulance</label>
                        <input
                            type="number"
                            name="provider_payout_amount"
                            class="form-control"
                            value="<?= safe($form['provider_payout_amount']) ?>"
                            min="0"
                            step="0.01"
                            placeholder="Example: 1.00"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Provider Payout Currency</label>
                        <select name="provider_payout_currency" class="form-control">
                            <?php foreach ($currencyOptions as $currency): ?>
                                <option value="<?= safe($currency) ?>" <?= strtoupper((string)$form['provider_payout_currency']) === $currency ? 'selected' : '' ?>>
                                    <?= safe($currency) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Base User Reward</label>
                        <input
                            type="number"
                            name="reward_amount"
                            class="form-control"
                            value="<?= safe($form['reward_amount']) ?>"
                            min="0"
                            step="0.01"
                            placeholder="Example: 0.60"
                            required
                        >
                        <small>This is the base reward. The user’s final reward is adjusted by Free/Pro rate when they start the task.</small>
                    </div>

                    <div class="form-group">
                        <label>User Reward Currency</label>
                        <select name="reward_currency" class="form-control">
                            <?php foreach ($currencyOptions as $currency): ?>
                                <option value="<?= safe($currency) ?>" <?= strtoupper((string)$form['reward_currency']) === $currency ? 'selected' : '' ?>>
                                    <?= safe($currency) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Public Reward Text</label>
                        <input
                            type="text"
                            name="reward_text"
                            class="form-control"
                            value="<?= safe($form['reward_text']) ?>"
                            maxlength="180"
                            placeholder="Earn up to $0.60 after valid provider approval"
                        >
                    </div>

                    <div class="form-group">
                        <label>Expiry Date</label>
                        <input
                            type="date"
                            name="expires_at"
                            class="form-control"
                            value="<?= safe($form['expires_at']) ?>"
                        >
                    </div>

                    <div class="form-group full">
                        <label>Tracking URL</label>
                        <input
                            type="url"
                            name="tracking_url"
                            class="form-control"
                            value="<?= safe($form['tracking_url']) ?>"
                            placeholder="https://provider.com/track?affiliate_id=jobulance..."
                        >
                        <small>Preferred. Use Jobulance’s provider/affiliate tracking link when available.</small>
                    </div>

                    <div class="form-group full">
                        <label>Fallback Survey URL</label>
                        <input
                            type="url"
                            name="survey_url"
                            class="form-control"
                            value="<?= safe($form['survey_url']) ?>"
                            placeholder="https://example.com/survey"
                        >
                        <small>Required only if tracking URL is not available.</small>
                    </div>

                </div>

                <div class="form-group">
                    <label>Description / User Instructions</label>
                    <textarea
                        name="description"
                        class="form-control"
                        rows="8"
                        placeholder="Describe the survey task, eligibility, provider rules, and what the user should do..."
                        required
                    ><?= safe($form['description']) ?></textarea>
                </div>

                <div class="form-group">
                    <label>Internal Provider Note</label>
                    <textarea
                        name="provider_note"
                        class="form-control"
                        rows="5"
                        placeholder="Private admin note: provider restrictions, payout rule, confirmation condition, duplicate policy, etc."
                    ><?= safe($form['provider_note']) ?></textarea>
                </div>

                <div class="checkbox-row">
                    <label>
                        <input type="checkbox" name="is_premium" <?= (int)$form['is_premium'] === 1 ? 'checked' : '' ?>>
                        Higher Pro reward rate
                    </label>

                    <label>
                        <input type="checkbox" name="is_active" <?= (int)$form['is_active'] === 1 ? 'checked' : '' ?>>
                        Active survey
                    </label>
                </div>

                <button type="submit" class="admin-survey-save-btn">
                    Save Changes
                </button>

            </form>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
