<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pdo = getJobulanceDB();

$cvId = (int)($_GET['id'] ?? 0);

if ($cvId <= 0) {
    redirect('dashboard.php');
}

$stmt = $pdo->prepare("
    SELECT
        cv_profiles.*,
        users.full_name,
        users.email,
        users.country
    FROM cv_profiles
    INNER JOIN users ON users.id = cv_profiles.user_id
    WHERE cv_profiles.id = ?
    LIMIT 1
");

$stmt->execute([$cvId]);
$cv = $stmt->fetch();

if (!$cv) {
    redirect('dashboard.php');
}

$currentUser = currentUser();
$isOwner = $currentUser && ((int)$currentUser['id'] === (int)$cv['user_id']);

if ((int)$cv['is_public'] !== 1 && !$isOwner) {
    http_response_code(403);
    exit('This CV is not public.');
}

$pageTitle = $cv['full_name'] . ' CV';
$extraCss = ['assets/css/cv.css'];
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="cv-page">
    <div class="container">

        <section class="cv-hero">
            <div>
                <span class="cv-kicker">Jobulance CV</span>

                <h1><?= safe($cv['full_name']) ?></h1>

                <p>
                    <?= safe($cv['headline'] ?: 'Remote work profile') ?>
                </p>
            </div>

            <?php if ($isOwner): ?>
                <a href="cv-builder.php" class="cv-view-btn">
                    Edit My CV
                </a>
            <?php endif; ?>
        </section>

        <section class="cv-card">

            <div class="cv-profile-grid">

                <div class="cv-profile-main">

                    <div class="cv-section">
                        <h2>Professional Summary</h2>
                        <p>
                            <?= nl2br(safe($cv['professional_summary'] ?: 'No professional summary added yet.')) ?>
                        </p>
                    </div>

                    <div class="cv-section">
                        <h2>Skills</h2>
                        <p>
                            <?= nl2br(safe($cv['skills'] ?: 'No skills added yet.')) ?>
                        </p>
                    </div>

                    <div class="cv-section">
                        <h2>Experience</h2>
                        <p>
                            <?= nl2br(safe($cv['experience'] ?: 'No experience added yet.')) ?>
                        </p>
                    </div>

                    <div class="cv-section">
                        <h2>Education</h2>
                        <p>
                            <?= nl2br(safe($cv['education'] ?: 'No education added yet.')) ?>
                        </p>
                    </div>

                </div>

                <aside class="cv-profile-side">

                    <div class="cv-contact-card">
                        <div class="cv-avatar-large">
                            <?= safe(userInitial($cv['full_name'])) ?>
                        </div>

                        <h3><?= safe($cv['full_name']) ?></h3>

                        <span><?= safe($cv['country'] ?: 'Global') ?></span>

                        <div class="cv-contact-list">

                            <?php if (!empty($cv['phone'])): ?>
                                <div>
                                    <strong>Phone</strong>
                                    <span><?= safe($cv['phone']) ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($cv['whatsapp'])): ?>
                                <div>
                                    <strong>WhatsApp</strong>
                                    <span><?= safe($cv['whatsapp']) ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($cv['portfolio_url'])): ?>
                                <a href="<?= safe($cv['portfolio_url']) ?>" target="_blank" rel="noopener">
                                    Portfolio →
                                </a>
                            <?php endif; ?>

                            <?php if (!empty($cv['linkedin_url'])): ?>
                                <a href="<?= safe($cv['linkedin_url']) ?>" target="_blank" rel="noopener">
                                    LinkedIn →
                                </a>
                            <?php endif; ?>

                        </div>
                    </div>

                </aside>

            </div>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>