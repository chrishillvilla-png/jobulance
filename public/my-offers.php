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

$pageTitle = 'My Tasks';
$extraCss = ['assets/css/my-offers.css'];

$userId = (int)$user['id'];

$success = '';
$error = '';

function myOfferMoney(float $amount, string $currency = 'USD'): string
{
    $currency = strtoupper(trim($currency));

    $symbols = [
        'USD' => '$',
        'NGN' => '₦',
        'GBP' => '£',
        'CAD' => 'C$',
        'GHS' => '₵',
        'KES' => 'KSh ',
        'ZAR' => 'R',
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

function taskApprovalText($approvalType): string
{
    $approvalType = trim((string)$approvalType);

    return match ($approvalType) {
        'provider_confirmation' => 'Reward depends on provider confirmation and Jobulance review.',
        'provider_postback' => 'Reward depends on automatic provider confirmation.',
        'api_status_check' => 'Reward depends on provider API confirmation.',
        'manual_review' => 'Reward depends on Jobulance review and valid proof.',
        default => 'Reward depends on Jobulance review and valid proof.',
    };
}

function myOfferStatusLabel($status): string
{
    $status = strtolower(trim((string)$status));

    return match ($status) {
        'started' => 'Started',
        'submitted' => 'Submitted',
        'pending', 'pending_review' => 'Pending Review',
        'approved' => 'Approved',
        'credited' => 'Credited',
        'rejected' => 'Rejected',
        default => ucfirst($status ?: 'Started'),
    };
}

function myOfferTypeLabel($type): string
{
    $type = strtolower(trim((string)$type));

    return match ($type) {
        'survey' => 'Survey',
        'cpa' => 'CPA',
        default => ucfirst($type ?: 'Task'),
    };
}

if (($_GET['started'] ?? '') === '1') {
    $success = 'Task started successfully. Complete it on the provider site, then return here to submit proof if required.';
}

if (($_GET['submitted'] ?? '') === '1') {
    $success = 'Task submitted successfully. Reward will be credited only after review or provider confirmation.';
}

if (($_GET['error'] ?? '') === 'no_provider_link') {
    $error = 'This task does not currently have a valid provider link. Please try another task.';
}

if (($_GET['error'] ?? '') === 'invalid_provider_link') {
    $error = 'This task has an invalid provider link. Please try another task.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $participationId = (int)($_POST['participation_id'] ?? 0);
    $proofText = trim((string)($_POST['proof_text'] ?? ''));

    if ($participationId <= 0) {
        $error = 'Invalid task submission.';
    } elseif ($proofText === '') {
        $error = 'Please enter proof or completion details.';
    } elseif (mb_strlen($proofText) < 10) {
        $error = 'Please enter clearer proof details before submitting.';
    } else {

        $check = $pdo->prepare("
            SELECT *
            FROM offer_participations
            WHERE id = ?
            AND user_id = ?
            AND status = 'started'
            LIMIT 1
        ");

        $check->execute([
            $participationId,
            $userId
        ]);

        $participation = $check->fetch(PDO::FETCH_ASSOC);

        if (!$participation) {
            $error = 'This task cannot be submitted. It may already be under review or completed.';
        } else {

            $proofText = mb_substr($proofText, 0, 2000);

            $update = $pdo->prepare("
                UPDATE offer_participations
                SET
                    status = 'submitted',
                    proof_text = ?,
                    submitted_at = NOW()
                WHERE id = ?
                AND user_id = ?
                AND status = 'started'
                LIMIT 1
            ");

            $update->execute([
                $proofText,
                $participationId,
                $userId
            ]);

            createActivity(
                'offer_submitted',
                activityCountryIcon($user['country'] ?? '') . ' ' . activityDisplayName($user['full_name'] ?? '') . ' submitted a task for review',
                $user['country'] ?? '',
                activityCountryIcon($user['country'] ?? '')
            );

            redirect('my-offers.php?submitted=1');
        }
    }
}

$stmt = $pdo->prepare("
    SELECT
        offer_participations.*,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.title
            WHEN offer_participations.offer_type = 'survey' THEN surveys.title
            ELSE 'Task'
        END AS title,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.provider
            WHEN offer_participations.offer_type = 'survey' THEN surveys.provider
            ELSE NULL
        END AS provider,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.category
            WHEN offer_participations.offer_type = 'survey' THEN surveys.category
            ELSE 'General'
        END AS category,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.country_group
            WHEN offer_participations.offer_type = 'survey' THEN surveys.country_group
            ELSE 'Global'
        END AS country_group,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.required_action
            WHEN offer_participations.offer_type = 'survey' THEN 'Complete survey and submit proof if required'
            ELSE 'Complete required action'
        END AS required_action,

        CASE
            WHEN offer_participations.offer_type = 'cpa'
                THEN COALESCE(NULLIF(cpa_offers.tracking_url, ''), cpa_offers.offer_url)
            WHEN offer_participations.offer_type = 'survey'
                THEN COALESCE(NULLIF(surveys.tracking_url, ''), surveys.survey_url)
            ELSE NULL
        END AS task_url,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.approval_type
            WHEN offer_participations.offer_type = 'survey' THEN surveys.approval_type
            ELSE 'manual_review'
        END AS approval_type,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.description
            WHEN offer_participations.offer_type = 'survey' THEN surveys.description
            ELSE NULL
        END AS description

    FROM offer_participations

    LEFT JOIN cpa_offers
        ON cpa_offers.id = offer_participations.offer_id
        AND offer_participations.offer_type = 'cpa'

    LEFT JOIN surveys
        ON surveys.id = offer_participations.offer_id
        AND offer_participations.offer_type = 'survey'

    WHERE offer_participations.user_id = ?
    ORDER BY offer_participations.started_at DESC, offer_participations.id DESC
");

$stmt->execute([$userId]);
$offers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$startedCount = 0;
$submittedCount = 0;
$approvedCount = 0;
$rejectedCount = 0;
$lockedRewardTotal = 0.0;

foreach ($offers as $offer) {
    $status = strtolower((string)($offer['status'] ?? ''));

    if ($status === 'started') {
        $startedCount++;
    } elseif (in_array($status, ['submitted', 'pending', 'pending_review'], true)) {
        $submittedCount++;
    } elseif (in_array($status, ['approved', 'credited'], true)) {
        $approvedCount++;
    } elseif ($status === 'rejected') {
        $rejectedCount++;
    }

    if (!in_array($status, ['rejected'], true)) {
        $lockedRewardTotal += (float)($offer['reward_amount'] ?? 0);
    }
}

$offerBalanceCurrency = strtoupper(trim((string)($user['offer_balance_currency'] ?? DEFAULT_CURRENCY)));
if ($offerBalanceCurrency === '') {
    $offerBalanceCurrency = DEFAULT_CURRENCY;
}
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="my-offers-page">
    <div class="container">

        <section class="my-offers-hero">
            <div>
                <span class="my-offers-kicker">My Tasks</span>

                <h1>Track your surveys and CPA tasks</h1>

                <p>
                    Complete provider tasks, submit proof where needed, and wait for review or provider confirmation.
                    Rewards shown here are locked task amounts, but they are credited only after approval.
                </p>
            </div>

            <div class="offer-balance-card">
                <span>Offer Balance</span>
                <strong><?= safe(myOfferMoney((float)($user['offer_balance'] ?? 0), $offerBalanceCurrency)) ?></strong>
                <small>Approved CPA/survey rewards</small>
            </div>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <section class="my-offer-stats">

            <div class="my-offer-stat">
                <span>Started</span>
                <strong><?= number_format($startedCount) ?></strong>
            </div>

            <div class="my-offer-stat warning">
                <span>Under Review</span>
                <strong><?= number_format($submittedCount) ?></strong>
            </div>

            <div class="my-offer-stat green">
                <span>Approved/Credited</span>
                <strong><?= number_format($approvedCount) ?></strong>
            </div>

            <div class="my-offer-stat red">
                <span>Rejected</span>
                <strong><?= number_format($rejectedCount) ?></strong>
            </div>

        </section>

        <section class="my-offers-card">

            <div class="my-offers-head">
                <div>
                    <h2>Your Tasks</h2>
                    <p>
                        Your locked rewards are shown per task. They are not added to your balance until approval.
                    </p>
                </div>

                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <a href="cpa.php" class="my-offers-link">
                        Find CPA Tasks
                    </a>

                    <a href="surveys.php" class="my-offers-link">
                        Find Surveys
                    </a>
                </div>
            </div>

            <div class="my-offers-list">

                <?php if (!$offers): ?>
                    <div class="empty-my-offers">
                        You have not started any CPA or survey tasks yet.
                    </div>
                <?php endif; ?>

                <?php foreach ($offers as $offer): ?>
                    <?php
                        $taskStatus = strtolower((string)($offer['status'] ?? 'started'));
                        $displayStatus = myOfferStatusLabel($taskStatus);
                        $rewardCurrency = strtoupper(trim((string)($offer['reward_currency'] ?? 'USD')));

                        if ($rewardCurrency === '') {
                            $rewardCurrency = 'USD';
                        }

                        $taskUrl = trim((string)($offer['task_url'] ?? ''));
                        $isValidTaskUrl = $taskUrl !== '' && filter_var($taskUrl, FILTER_VALIDATE_URL);
                        $taskTypeLabel = myOfferTypeLabel($offer['offer_type'] ?? 'task');
                        $proofText = trim((string)($offer['proof_text'] ?? ''));
                        $adminNote = trim((string)($offer['admin_note'] ?? ''));

                        /*
                        |--------------------------------------------------------------------------
                        | CPX Survey Wall Session Display
                        |--------------------------------------------------------------------------
                        | CPX sessions are created by cpx-surveys.php.
                        | They are not normal rows from the surveys table, so we display them
                        | with a clear provider-wall label instead of showing "Task".
                        |--------------------------------------------------------------------------
                        */
                        $isCpxSession = (
                            strtolower((string)($offer['offer_type'] ?? '')) === 'survey'
                            && (int)($offer['offer_id'] ?? 0) === (int)($offer['id'] ?? 0)
                            && empty($offer['title'])
                            && empty($offer['provider'])
                        );

                        if ($isCpxSession) {
                            $offer['title'] = 'CPX Research Survey Session';
                            $offer['provider'] = 'CPX Research';
                            $offer['category'] = 'Survey Wall';
                            $offer['country_group'] = 'Global';
                            $offer['required_action'] = 'Complete available CPX surveys';
                            $offer['description'] = 'This CPX Research survey session is tracked securely through Jobulance. Rewards are added only after valid provider confirmation.';
                            $offer['approval_type'] = 'provider_postback';

                            $taskUrl = publicUrl('cpx-surveys.php');
                            $isValidTaskUrl = true;
                        }
                    ?>

                    <article class="my-offer-item">

                        <div class="my-offer-top">

                            <div>
                                <h3><?= safe($offer['title'] ?: 'Task') ?></h3>
                                <span>
                                    <?= safe($offer['provider'] ?: $taskTypeLabel . ' provider') ?>
                                    •
                                    <?= safe($taskTypeLabel) ?>
                                    •
                                    <?= safe($offer['category'] ?: 'General') ?>
                                    •
                                    <?= safe($offer['country_group'] ?: 'Global') ?>
                                </span>
                            </div>

                            <span class="offer-status status-<?= safe($taskStatus) ?>">
                                <?= safe($displayStatus) ?>
                            </span>

                        </div>

                        <div class="my-offer-meta">
                            <span>
                                <?php if ($isCpxSession): ?>
                                    Reward: Pending provider confirmation
                                <?php else: ?>
                                    Locked Reward:
                                    <?= safe(myOfferMoney((float)($offer['reward_amount'] ?? 0), $rewardCurrency)) ?>
                                <?php endif; ?>
                            </span>

                            <span>
                                Action: <?= safe($offer['required_action'] ?: 'Complete required action') ?>
                            </span>

                            <span>
                                Started: <?= safe(timeAgo($offer['started_at'] ?? null)) ?>
                            </span>

                            <?php if (!empty($offer['submitted_at'])): ?>
                                <span>
                                    Submitted: <?= safe(timeAgo($offer['submitted_at'])) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <p>
                            <?= safe(mb_strimwidth($offer['description'] ?? '', 0, 220, '...')) ?>
                        </p>

                        <div class="review-box">
                            <?= safe(taskApprovalText($offer['approval_type'] ?? 'manual_review')) ?>
                        </div>

                        <?php if ($proofText !== '' && $taskStatus !== 'started'): ?>
                            <div class="review-box">
                                <strong>Your proof/details:</strong>
                                <?= safe(mb_strimwidth($proofText, 0, 220, '...')) ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($taskStatus === 'started'): ?>

                            <div class="offer-action-row">

                                <?php if ($isValidTaskUrl): ?>
                                    <a
                                        href="<?= safe($taskUrl) ?>"
                                        class="open-offer-btn"
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        <?= $isCpxSession ? 'Open CPX Surveys' : ($offer['offer_type'] === 'survey' ? 'Open Survey Link' : 'Open Provider Task') ?>
                                    </a>
                                <?php else: ?>
                                    <div class="review-box">
                                        Provider link is currently unavailable for this task.
                                    </div>
                                <?php endif; ?>

                            </div>

                            <?php if ($isCpxSession): ?>

                                <div class="review-box">
                                    CPX rewards are confirmed automatically by provider postback. You do not need to submit manual proof here.
                                </div>

                            <?php else: ?>

                                <form method="post" class="proof-form">

                                    <input type="hidden" name="participation_id" value="<?= (int)$offer['id'] ?>">

                                    <label>Completion Proof / Details</label>

                                    <textarea
                                        name="proof_text"
                                        rows="4"
                                        maxlength="2000"
                                        placeholder="Example: I completed the task with this email..., username..., confirmation ID..., screenshot link..., or other completion details."
                                        required
                                    ></textarea>

                                    <button type="submit">
                                        Submit for Review
                                    </button>

                                </form>

                            <?php endif; ?>

                        <?php elseif (in_array($taskStatus, ['submitted', 'pending', 'pending_review'], true)): ?>

                            <div class="review-box">
                                Your task has been submitted. It is waiting for review or provider confirmation.
                            </div>

                        <?php elseif (in_array($taskStatus, ['approved', 'credited'], true)): ?>

                            <div class="approved-box">
                                <?= $taskStatus === 'credited'
                                    ? 'Credited. Reward has been added to your offer balance.'
                                    : 'Approved. Reward has been added to your offer balance.' ?>
                            </div>

                        <?php elseif ($taskStatus === 'rejected'): ?>

                            <div class="rejected-box">
                                Rejected.
                                <?php if ($adminNote !== ''): ?>
                                    <br><?= safe($adminNote) ?>
                                <?php endif; ?>
                            </div>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            </div>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
