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

$pageTitle = 'CPX Research Surveys';
$extraCss = ['assets/css/surveys.css'];

if (!defined('CPX_APP_ID') || trim((string)CPX_APP_ID) === '') {
    die('CPX_APP_ID is not configured.');
}

if (!defined('CPX_SECURITY_HASH') || trim((string)CPX_SECURITY_HASH) === '') {
    die('CPX_SECURITY_HASH is not configured.');
}

/*
|--------------------------------------------------------------------------
| Reward Currency
|--------------------------------------------------------------------------
| CPX postback amount is expected in USD for our current setup.
|--------------------------------------------------------------------------
*/
$rewardCurrency = 'USD';

$userId = (int)$user['id'];
$userName = trim((string)($user['full_name'] ?? 'Jobulance User'));
$userEmail = trim((string)($user['email'] ?? ''));

/*
|--------------------------------------------------------------------------
| Reuse or Create CPX Participation Session
|--------------------------------------------------------------------------
| CPX is a survey wall, not one fixed survey.
|
| To avoid creating a new database row on every refresh:
| - Reuse the user's latest open CPX session if it exists.
| - Create a fresh session only if there is no open CPX session.
|
| We identify CPX sessions by:
| - offer_type = survey
| - offer_id = participation id itself
| - status = started/submitted/pending/pending_review
|--------------------------------------------------------------------------
*/
$participationId = 0;
$createdNewSession = false;

$pdo->beginTransaction();

try {
    /*
    |--------------------------------------------------------------------------
    | Look for existing open CPX session
    |--------------------------------------------------------------------------
    */
    $existingStmt = $pdo->prepare("
        SELECT id
        FROM offer_participations
        WHERE user_id = ?
        AND offer_type = 'survey'
        AND offer_id = id
        AND status IN ('started', 'submitted', 'pending', 'pending_review')
        ORDER BY id DESC
        LIMIT 1
        FOR UPDATE
    ");

    $existingStmt->execute([$userId]);
    $existingSession = $existingStmt->fetch(PDO::FETCH_ASSOC);

    if ($existingSession) {
        $participationId = (int)$existingSession['id'];
    } else {
        /*
        |--------------------------------------------------------------------------
        | Create new CPX session
        |--------------------------------------------------------------------------
        */
        $insert = $pdo->prepare("
            INSERT INTO offer_participations
            (
                user_id,
                offer_id,
                offer_type,
                reward_amount,
                reward_currency,
                status
            )
            VALUES
            (
                ?,
                0,
                'survey',
                0.00,
                ?,
                'started'
            )
        ");

        $insert->execute([
            $userId,
            $rewardCurrency
        ]);

        $participationId = (int)$pdo->lastInsertId();

        if ($participationId <= 0) {
            throw new RuntimeException('Could not create CPX participation session.');
        }

        /*
        |--------------------------------------------------------------------------
        | Make offer_id unique for this CPX session
        |--------------------------------------------------------------------------
        | This lets our postback processor match:
        | participation_id = subid_2
        | offer_id         = subid_2
        |--------------------------------------------------------------------------
        */
        $update = $pdo->prepare("
            UPDATE offer_participations
            SET offer_id = ?
            WHERE id = ?
            LIMIT 1
        ");

        $update->execute([
            $participationId,
            $participationId
        ]);

        $createdNewSession = true;
    }

    $pdo->commit();

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('CPX participation session error: ' . $e->getMessage());

    redirect('surveys.php?error=cpx_session_failed');
}

/*
|--------------------------------------------------------------------------
| Activity
|--------------------------------------------------------------------------
| Only create public activity when a new CPX session is created.
|--------------------------------------------------------------------------
*/
if ($createdNewSession && function_exists('createActivity')) {
    createActivity(
        'survey_started',
        activityCountryIcon($user['country'] ?? '') . ' ' . activityDisplayName($user['full_name'] ?? '') . ' opened CPX Research surveys',
        $user['country'] ?? '',
        activityCountryIcon($user['country'] ?? '')
    );
}

/*
|--------------------------------------------------------------------------
| CPX Iframe URL
|--------------------------------------------------------------------------
| ext_user_id = Jobulance user ID
| subid_1     = CPX session marker
| subid_2     = Jobulance participation ID
|--------------------------------------------------------------------------
*/
$secureHash = md5($userId . '-' . CPX_SECURITY_HASH);

$cpxParams = [
    'app_id' => CPX_APP_ID,
    'ext_user_id' => (string)$userId,
    'secure_hash' => $secureHash,
    'username' => $userName,
    'email' => $userEmail,
    'subid_1' => 'cpx_wall',
    'subid_2' => (string)$participationId,
];

$cpxUrl = 'https://offers.cpx-research.com/index.php?' . http_build_query($cpxParams);
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="surveys-page">
    <section class="surveys-hero">
        <div class="container">
            <span class="surveys-kicker">CPX Research</span>

            <h1>Paid Surveys</h1>

            <p>
                Complete available surveys from CPX Research. Rewards are tracked through Jobulance
                and reviewed before they are added to your offer balance.
            </p>

            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:18px;">
                <a href="surveys.php" class="survey-btn secondary">
                    ← Back to Surveys
                </a>

                <a href="my-offers.php" class="survey-btn">
                    My Tasks
                </a>
            </div>
        </div>
    </section>

    <section class="container" style="margin-top:24px;margin-bottom:40px;">
        <div style="
            background:#fff;
            border:1px solid rgba(15,23,42,.08);
            border-radius:24px;
            box-shadow:0 18px 50px rgba(15,23,42,.08);
            overflow:hidden;
        ">
            <div style="
                padding:16px 18px;
                border-bottom:1px solid rgba(15,23,42,.08);
                display:flex;
                justify-content:space-between;
                gap:12px;
                flex-wrap:wrap;
                align-items:center;
            ">
                <div>
                    <strong>CPX Survey Session</strong>
                    <p style="margin:4px 0 0;color:#64748b;font-size:14px;">
                        Tracking ID: <?= (int)$participationId ?>
                        <?php if (!$createdNewSession): ?>
                            <span style="color:#94a3b8;">• Reused active session</span>
                        <?php endif; ?>
                    </p>
                </div>

                <span style="
                    display:inline-flex;
                    padding:8px 12px;
                    border-radius:999px;
                    background:#eef4ff;
                    color:#1E66F5;
                    font-weight:700;
                    font-size:13px;
                ">
                    Secure tracking active
                </span>
            </div>

            <div style="
                margin:16px 18px 0;
                padding:14px 16px;
                border-radius:18px;
                background:#fff7ed;
                border:1px solid rgba(245,158,11,.28);
                color:#7c2d12;
                line-height:1.6;
                font-weight:700;
            ">
                <strong>Important:</strong>
                CPX rewards are confirmed automatically by provider postback. After completing a survey,
                your reward may not appear instantly. Jobulance will add valid rewards to your offer balance
                only after CPX confirms the completion.
            </div>

            <iframe
                src="<?= safe($cpxUrl) ?>"
                width="100%"
                height="2000"
                frameborder="0"
                style="border:0;width:100%;min-height:2000px;"
                allow="clipboard-write; fullscreen"
            ></iframe>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>