<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';
require_once dirname(__DIR__) . '/app/includes/offer-credit-safety.php';

requireLogin();
requireAdmin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

$pdo = getJobulanceDB();

$pageTitle = 'Admin Task Reviews';
$extraCss = ['assets/css/admin-offer-reviews.css'];

$success = '';
$error = '';

$allowedStatuses = ['submitted', 'approved', 'rejected'];

function moneyLabel($amount, $currency = 'USD'): string
{
    $amount = (float)$amount;
    $currency = strtoupper(trim((string)$currency));

    $symbols = [
        'USD' => '$',
        'NGN' => '₦',
        'GBP' => '£',
        'CAD' => 'C$',
        'GHS' => '₵',
        'KES' => 'KSh ',
        'ZAR' => 'R'
    ];

    $symbol = $symbols[$currency] ?? ($currency . ' ');

    return $symbol . number_format($amount, 2);
}

function approvalText($approvalType): string
{
    $approvalType = trim((string)$approvalType);

    return match ($approvalType) {
        'provider_confirmation' => 'Approve only after checking provider/dashboard confirmation.',
        'provider_postback' => 'Normally confirmed by provider postback. Manual approval should be used carefully.',
        'api_status_check' => 'Approve only after provider API/status confirms completion.',
        default => 'Approve only if the submitted proof is valid and believable.'
    };
}

function normalizeOfferStatus($status): string
{
    $status = strtolower(trim((string)$status));

    return match ($status) {
        'pending', 'pending_review' => 'submitted',
        'credited' => 'approved',
        default => $status ?: 'started',
    };
}

function adminReviewStatusLabel(string $status): string
{
    return match (normalizeOfferStatus($status)) {
        'started' => 'Started',
        'submitted' => 'Submitted',
        'approved' => 'Approved / Credited',
        'rejected' => 'Rejected',
        default => ucfirst($status ?: 'Started')
    };
}

function adminReviewMarginLabel(float $providerPayoutAmount, string $providerPayoutCurrency, float $userRewardAmount, string $userRewardCurrency): string
{
    $providerPayoutCurrency = strtoupper(trim($providerPayoutCurrency ?: 'USD'));
    $userRewardCurrency = strtoupper(trim($userRewardCurrency ?: 'USD'));

    if ($providerPayoutCurrency !== $userRewardCurrency) {
        return 'Currency differs';
    }

    return moneyLabel($providerPayoutAmount - $userRewardAmount, $providerPayoutCurrency);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $participationId = (int)($_POST['participation_id'] ?? 0);
    $newStatus = normalizeOfferStatus($_POST['status'] ?? '');
    $adminNote = trim((string)($_POST['admin_note'] ?? ''));

    if ($participationId <= 0) {
        $error = 'Invalid task submission.';
    } elseif (!in_array($newStatus, $allowedStatuses, true)) {
        $error = 'Invalid review status.';
    } elseif ($newStatus === 'rejected' && $adminNote === '') {
        $error = 'Please add a short admin note when rejecting a task.';
    } else {

        $pdo->beginTransaction();

        try {
            /*
            |--------------------------------------------------------------------------
            | Lock Submission Row
            |--------------------------------------------------------------------------
            | FOR UPDATE prevents double-click/race-condition double crediting.
            |--------------------------------------------------------------------------
            */
            $stmt = $pdo->prepare("
                SELECT
                    offer_participations.*,
                    users.full_name,
                    users.email,
                    users.country,

                    CASE
                        WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.title
                        WHEN offer_participations.offer_type = 'survey' THEN surveys.title
                        ELSE 'Task'
                    END AS task_title,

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
                        WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.approval_type
                        WHEN offer_participations.offer_type = 'survey' THEN surveys.approval_type
                        ELSE 'manual_review'
                    END AS approval_type

                FROM offer_participations

                INNER JOIN users
                    ON users.id = offer_participations.user_id

                LEFT JOIN cpa_offers
                    ON cpa_offers.id = offer_participations.offer_id
                    AND offer_participations.offer_type = 'cpa'

                LEFT JOIN surveys
                    ON surveys.id = offer_participations.offer_id
                    AND offer_participations.offer_type = 'survey'

                WHERE offer_participations.id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([$participationId]);
            $submission = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$submission) {
                throw new RuntimeException('Task submission not found.');
            }

            $oldStatus = normalizeOfferStatus($submission['status'] ?? '');

            /*
            |--------------------------------------------------------------------------
            | Final Status Rules
            |--------------------------------------------------------------------------
            | Approved means balance was credited. Do not allow later changes here.
            |--------------------------------------------------------------------------
            */
            if ($oldStatus === 'approved') {
                throw new RuntimeException('This task has already been approved and credited. Approved tasks cannot be changed here.');
            }

            if ($oldStatus === 'rejected' && $newStatus === 'approved') {
                throw new RuntimeException('Rejected tasks cannot be approved from this screen. Ask the user to resubmit or create a fresh review path.');
            }

            if (!in_array($oldStatus, ['submitted', 'started'], true)) {
                throw new RuntimeException('Only started or submitted tasks can be reviewed.');
            }

            $rewardAmount = (float)($submission['reward_amount'] ?? 0);
            $rewardCurrency = strtoupper(trim((string)($submission['reward_currency'] ?? 'USD')));

            if ($rewardCurrency === '') {
                $rewardCurrency = 'USD';
            }

            if ($newStatus === 'approved' && $rewardAmount <= 0) {
                throw new RuntimeException('Cannot approve this task because reward amount is invalid.');
            }

            /*
            |--------------------------------------------------------------------------
            | Update Submission
            |--------------------------------------------------------------------------
            */
            $update = $pdo->prepare("
                UPDATE offer_participations
                SET
                    status = ?,
                    admin_note = ?,
                    reviewed_at = NOW()
                WHERE id = ?
                AND status <> 'approved'
                LIMIT 1
            ");

            $update->execute([
                $newStatus,
                mb_substr($adminNote, 0, 1200),
                $participationId
            ]);

            if ($update->rowCount() < 1) {
                throw new RuntimeException('Task could not be updated. It may have already been processed.');
            }

        if ($newStatus === 'approved') {

            /*
            |--------------------------------------------------------------------------
            | Older Duplicate Check
            |--------------------------------------------------------------------------
            | This checks whether another participation row for the same user/task
            | was already approved before this one.
            |--------------------------------------------------------------------------
            */
            $duplicateCreditCheck = $pdo->prepare("
                SELECT id
                FROM offer_participations
                WHERE user_id = ?
                AND offer_type = ?
                AND offer_id = ?
                AND status IN ('approved', 'credited')
                AND id <> ?
                LIMIT 1
                FOR UPDATE
            ");

            $duplicateCreditCheck->execute([
                (int)$submission['user_id'],
                (string)$submission['offer_type'],
                (int)$submission['offer_id'],
                $participationId
            ]);

            $alreadyCredited = $duplicateCreditCheck->fetch(PDO::FETCH_ASSOC);

            if ($alreadyCredited) {
                throw new RuntimeException('This user has already been credited for this same task. Duplicate approval blocked.');
            }

            /*
            |--------------------------------------------------------------------------
            | Strong Duplicate-Credit Lock
            |--------------------------------------------------------------------------
            | This is the extra go-live safety layer.
            | It prevents duplicate credit even if another approval/postback path tries
            | to credit the same user for the same CPA/survey offer.
            |--------------------------------------------------------------------------
            */
            $creditAllowed = claimOfferCreditLock(
                $pdo,
                (int)$submission['user_id'],
                (string)$submission['offer_type'],
                (int)$submission['offer_id'],
                (int)$participationId,
                null,
                'manual'
            );

            if (!$creditAllowed) {
                throw new RuntimeException('Duplicate credit blocked. This user has already received credit for this same task.');
            }

            /*
            |--------------------------------------------------------------------------
            | Lock User Balance
            |--------------------------------------------------------------------------
            | Prevents balance race conditions while crediting.
            |--------------------------------------------------------------------------
            */
            $userBalanceStmt = $pdo->prepare("
                SELECT
                    offer_balance,
                    offer_balance_currency
                FROM users
                WHERE id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $userBalanceStmt->execute([
                (int)$submission['user_id']
            ]);

            $balanceUser = $userBalanceStmt->fetch(PDO::FETCH_ASSOC);

            if (!$balanceUser) {
                throw new RuntimeException('User account could not be found for crediting.');
            }

            $currentOfferBalance = (float)($balanceUser['offer_balance'] ?? 0);
            $currentOfferCurrency = strtoupper(trim((string)($balanceUser['offer_balance_currency'] ?? '')));

            if ($currentOfferCurrency === '') {
                $currentOfferCurrency = $rewardCurrency;
            }

            if ($currentOfferBalance > 0 && $currentOfferCurrency !== $rewardCurrency) {
                throw new RuntimeException(
                    'Cannot credit this task because the user already has an offer balance in ' .
                    $currentOfferCurrency .
                    ', while this reward is in ' .
                    $rewardCurrency .
                    '. Convert the reward first or review currency settings.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Credit User Balance
            |--------------------------------------------------------------------------
            | This only runs after the duplicate-credit lock succeeds.
            |--------------------------------------------------------------------------
            */
            $credit = $pdo->prepare("
                UPDATE users
                SET
                    offer_balance = offer_balance + ?,
                    offer_balance_currency = ?
                WHERE id = ?
                LIMIT 1
            ");

            $credit->execute([
                $rewardAmount,
                $rewardCurrency,
                (int)$submission['user_id']
            ]);
        }

            $pdo->commit();

            $displayName = activityDisplayName($submission['full_name'] ?? '');
            $country = $submission['country'] ?? '';
            $icon = activityCountryIcon($country);

            if ($newStatus === 'approved') {
            createActivity(
                'task_approved',
                $icon . ' ' . $displayName . ' earned ' . moneyLabel($rewardAmount, $rewardCurrency) . ' from a verified ' . strtoupper($submission['offer_type']) . ' task',
                $country,
                $icon
            );
            } elseif ($newStatus === 'rejected') {
            createActivity(
                'task_rejected',
                $icon . ' ' . $displayName . ' had a task reviewed',
                $country,
                $icon
            );
            }

            redirect('admin-offer-reviews.php?updated=1');

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Task review error: ' . $e->getMessage());

            $error = $e->getMessage();
        }
    }
}

if (($_GET['updated'] ?? '') === '1') {
    $success = 'Task submission updated successfully.';
}

$statusFilter = normalizeOfferStatus($_GET['status'] ?? 'submitted');

if (!in_array($statusFilter, ['all', 'started', 'submitted', 'approved', 'rejected'], true)) {
    $statusFilter = 'submitted';
}

$sql = "
    SELECT
        offer_participations.*,
        users.full_name,
        users.email,
        users.country,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.title
            WHEN offer_participations.offer_type = 'survey' THEN surveys.title
            ELSE 'Task'
        END AS task_title,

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
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.approval_type
            WHEN offer_participations.offer_type = 'survey' THEN surveys.approval_type
            ELSE 'manual_review'
        END AS approval_type,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.provider_payout_amount
            WHEN offer_participations.offer_type = 'survey' THEN surveys.provider_payout_amount
            ELSE 0
        END AS provider_payout_amount,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.provider_payout_currency
            WHEN offer_participations.offer_type = 'survey' THEN surveys.provider_payout_currency
            ELSE offer_participations.reward_currency
        END AS provider_payout_currency,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.external_id
            WHEN offer_participations.offer_type = 'survey' THEN surveys.external_id
            ELSE NULL
        END AS external_id,

        CASE
            WHEN offer_participations.offer_type = 'cpa' THEN cpa_offers.provider_note
            WHEN offer_participations.offer_type = 'survey' THEN surveys.provider_note
            ELSE NULL
        END AS provider_note

    FROM offer_participations

    INNER JOIN users
        ON users.id = offer_participations.user_id

    LEFT JOIN cpa_offers
        ON cpa_offers.id = offer_participations.offer_id
        AND offer_participations.offer_type = 'cpa'

    LEFT JOIN surveys
        ON surveys.id = offer_participations.offer_id
        AND offer_participations.offer_type = 'survey'

    WHERE 1 = 1
";

$params = [];

if ($statusFilter !== 'all') {
    if ($statusFilter === 'submitted') {
        $sql .= " AND offer_participations.status IN ('submitted', 'pending', 'pending_review')";
    } elseif ($statusFilter === 'approved') {
        $sql .= " AND offer_participations.status IN ('approved', 'credited')";
    } else {
        $sql .= " AND offer_participations.status = ?";
        $params[] = $statusFilter;
    }
}

$sql .= " ORDER BY offer_participations.started_at DESC, offer_participations.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$submissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

$countStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'started'), 0) AS started_total,
        COALESCE(SUM(status IN ('submitted', 'pending', 'pending_review')), 0) AS submitted_total,
        COALESCE(SUM(status IN ('approved', 'credited')), 0) AS approved_total,
        COALESCE(SUM(status = 'rejected'), 0) AS rejected_total,
        COALESCE(SUM(offer_type = 'cpa'), 0) AS cpa_total,
        COALESCE(SUM(offer_type = 'survey'), 0) AS survey_total
    FROM offer_participations
");

$counts = $countStmt->fetch(PDO::FETCH_ASSOC);
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="admin-offer-page">
    <div class="container">

        <section class="admin-offer-hero">
            <div>
                <span class="admin-offer-kicker">Admin Task Review</span>

                <h1>Review Survey & CPA Submissions</h1>

                <p>
                    Review proof, check provider confirmation where required, approve valid completions,
                    reject invalid ones, and credit approved rewards to the user’s offer balance.
                </p>
            </div>

            <a href="admin.php" class="admin-offer-back">
                ← Admin Hub
            </a>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <section class="admin-offer-stats">

            <a href="admin-offer-reviews.php?status=all" class="admin-offer-stat">
                <span>Total</span>
                <strong><?= number_format((int)($counts['total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-offer-reviews.php?status=started" class="admin-offer-stat blue">
                <span>Started</span>
                <strong><?= number_format((int)($counts['started_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-offer-reviews.php?status=submitted" class="admin-offer-stat warning">
                <span>Under Review</span>
                <strong><?= number_format((int)($counts['submitted_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-offer-reviews.php?status=approved" class="admin-offer-stat green">
                <span>Approved/Credited</span>
                <strong><?= number_format((int)($counts['approved_total'] ?? 0)) ?></strong>
            </a>

            <a href="admin-offer-reviews.php?status=rejected" class="admin-offer-stat red">
                <span>Rejected</span>
                <strong><?= number_format((int)($counts['rejected_total'] ?? 0)) ?></strong>
            </a>

        </section>

        <section class="admin-offer-card">

            <div class="admin-offer-card-head">
                <div>
                    <h2>Task Submissions</h2>
                    <p>
                        Current filter:
                        <strong><?= safe(adminReviewStatusLabel($statusFilter)) ?></strong>
                        • CPA:
                        <strong><?= number_format((int)($counts['cpa_total'] ?? 0)) ?></strong>
                        • Surveys:
                        <strong><?= number_format((int)($counts['survey_total'] ?? 0)) ?></strong>
                    </p>
                </div>

                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <a href="admin.php" class="admin-offer-link">
                        Admin Hub
                    </a>

                    <a href="my-offers.php" class="admin-offer-link">
                        User Task Page
                    </a>
                </div>
            </div>

            <div class="admin-offer-list">

                <?php if (!$submissions): ?>
                    <div class="empty-admin-offers">
                        No task submissions found.
                    </div>
                <?php endif; ?>

                <?php foreach ($submissions as $submission): ?>
                    <?php
                        $providerPayoutAmount = (float)($submission['provider_payout_amount'] ?? 0);
                        $providerPayoutCurrency = strtoupper(trim((string)($submission['provider_payout_currency'] ?? 'USD')));

                        $userRewardAmount = (float)($submission['reward_amount'] ?? 0);
                        $userRewardCurrency = strtoupper(trim((string)($submission['reward_currency'] ?? 'USD')));

                        if ($providerPayoutCurrency === '') {
                            $providerPayoutCurrency = 'USD';
                        }

                        if ($userRewardCurrency === '') {
                            $userRewardCurrency = 'USD';
                        }

                        $platformMarginLabel = adminReviewMarginLabel(
                            $providerPayoutAmount,
                            $providerPayoutCurrency,
                            $userRewardAmount,
                            $userRewardCurrency
                        );

                        $rowStatus = normalizeOfferStatus($submission['status'] ?? '');
                        $isFinalApproved = ($rowStatus === 'approved');
                        $isRejected = ($rowStatus === 'rejected');
                    ?>

                    <article class="admin-offer-item">

                        <div class="admin-offer-main">

                            <div class="admin-offer-title-row">
                                <div>
                                    <h3><?= safe($submission['task_title']) ?></h3>
                                    <span>
                                        <?= safe($submission['provider'] ?: ucfirst($submission['offer_type']) . ' provider') ?>
                                        •
                                        <?= safe($submission['category']) ?>
                                        •
                                        <?= strtoupper(safe($submission['offer_type'])) ?>
                                    </span>
                                </div>

                                <span class="offer-review-status status-<?= safe($rowStatus) ?>">
                                    <?= safe(adminReviewStatusLabel($rowStatus)) ?>
                                </span>
                            </div>

                            <div class="admin-offer-user">
                                <strong><?= safe($submission['full_name']) ?></strong>
                                <span><?= safe($submission['email']) ?> • <?= safe($submission['country'] ?: 'No country') ?></span>
                            </div>

                            <div class="admin-offer-meta">
                                <span>Locked Reward: <?= safe(moneyLabel($userRewardAmount, $userRewardCurrency)) ?></span>
                                <span>Action: <?= safe($submission['required_action'] ?: 'Complete required action') ?></span>
                                <span>Started: <?= safe(timeAgo($submission['started_at'])) ?></span>

                                <?php if (!empty($submission['submitted_at'])): ?>
                                    <span>Submitted: <?= safe(timeAgo($submission['submitted_at'])) ?></span>
                                <?php endif; ?>

                                <?php if (!empty($submission['reviewed_at'])): ?>
                                    <span>Reviewed: <?= safe(timeAgo($submission['reviewed_at'])) ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="proof-box note">
                                <span><?= strtoupper(safe($submission['offer_type'])) ?> Provider / Margin Details</span>
                                <p>
                                    <strong>Approval rule:</strong> <?= safe(approvalText($submission['approval_type'])) ?><br>

                                    <?php if (!empty($submission['external_id'])): ?>
                                        <strong>Provider Item ID:</strong> <?= safe($submission['external_id']) ?><br>
                                    <?php endif; ?>

                                    <strong>Provider pays Jobulance:</strong>
                                    <?= safe(moneyLabel($providerPayoutAmount, $providerPayoutCurrency)) ?><br>

                                    <strong>Locked user reward:</strong>
                                    <?= safe(moneyLabel($userRewardAmount, $userRewardCurrency)) ?><br>

                                    <strong>Estimated Jobulance margin:</strong>
                                    <?= safe($platformMarginLabel) ?>
                                </p>
                            </div>

                            <?php if (!empty($submission['provider_note'])): ?>
                                <div class="proof-box note">
                                    <span>Internal Provider Note</span>
                                    <p><?= nl2br(safe($submission['provider_note'])) ?></p>
                                </div>
                            <?php endif; ?>

                            <div class="proof-box">
                                <span>User Proof / Completion Details</span>
                                <p><?= nl2br(safe($submission['proof_text'] ?: 'No proof submitted yet.')) ?></p>
                            </div>

                            <?php if (!empty($submission['admin_note'])): ?>
                                <div class="proof-box note">
                                    <span>Admin Note</span>
                                    <p><?= nl2br(safe($submission['admin_note'])) ?></p>
                                </div>
                            <?php endif; ?>

                        </div>

                        <form method="post" class="admin-offer-form">

                            <input type="hidden" name="participation_id" value="<?= (int)$submission['id'] ?>">

                            <label>Review Status</label>
                            <select name="status" class="admin-offer-control" <?= ($isFinalApproved || $isRejected) ? 'disabled' : '' ?>>
                                <option value="submitted" <?= $rowStatus === 'submitted' ? 'selected' : '' ?>>
                                    Submitted / Awaiting Confirmation
                                </option>

                                <option value="approved" <?= $rowStatus === 'approved' ? 'selected' : '' ?>>
                                    Approved - Credit Reward
                                </option>

                                <option value="rejected" <?= $rowStatus === 'rejected' ? 'selected' : '' ?>>
                                    Rejected - No Reward
                                </option>
                            </select>

                            <label>Admin Note</label>
                            <textarea
                                name="admin_note"
                                class="admin-offer-control"
                                rows="4"
                                maxlength="1200"
                                placeholder="Example: Approved after provider confirmation / Rejected because proof was invalid / Awaiting provider dashboard check"
                                <?= ($isFinalApproved || $isRejected) ? 'readonly' : '' ?>
                            ><?= safe($submission['admin_note'] ?? '') ?></textarea>

                            <?php if ($isFinalApproved): ?>
                                <button type="button" class="admin-offer-update" disabled>
                                    Already Credited
                                </button>
                            <?php elseif ($isRejected): ?>
                                <button type="button" class="admin-offer-update" disabled>
                                    Already Rejected
                                </button>
                            <?php else: ?>
                                <button type="submit" class="admin-offer-update" onclick="return confirm('Confirm this review update? Approving will credit the locked reward to the user balance.');">
                                    Update Review
                                </button>
                            <?php endif; ?>

                        </form>

                    </article>

                <?php endforeach; ?>

            </div>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
