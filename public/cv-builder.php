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

$pageTitle = 'CV Builder';
$extraCss = ['assets/css/cv.css'];

$error = '';
$success = '';

$stmt = $pdo->prepare("
    SELECT *
    FROM cv_profiles
    WHERE user_id = ?
    LIMIT 1
");
$stmt->execute([(int)$user['id']]);
$cv = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $headline = trim($_POST['headline'] ?? '');
    $professionalSummary = trim($_POST['professional_summary'] ?? '');
    $skills = trim($_POST['skills'] ?? '');
    $experience = trim($_POST['experience'] ?? '');
    $education = trim($_POST['education'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $whatsapp = trim($_POST['whatsapp'] ?? '');
    $portfolioUrl = trim($_POST['portfolio_url'] ?? '');
    $linkedinUrl = trim($_POST['linkedin_url'] ?? '');
    $isPublic = isset($_POST['is_public']) ? 1 : 0;

    if ($headline === '') {
        $error = 'Please enter your professional headline.';
    } elseif ($portfolioUrl !== '' && !filter_var($portfolioUrl, FILTER_VALIDATE_URL)) {
        $error = 'Please enter a valid portfolio URL.';
    } elseif ($linkedinUrl !== '' && !filter_var($linkedinUrl, FILTER_VALIDATE_URL)) {
        $error = 'Please enter a valid LinkedIn URL.';
    } else {

        if ($cv) {
            $update = $pdo->prepare("
                UPDATE cv_profiles
                SET
                    headline = ?,
                    professional_summary = ?,
                    skills = ?,
                    experience = ?,
                    education = ?,
                    phone = ?,
                    whatsapp = ?,
                    portfolio_url = ?,
                    linkedin_url = ?,
                    is_public = ?,
                    updated_at = NOW()
                WHERE user_id = ?
                LIMIT 1
            ");

            $update->execute([
                $headline,
                $professionalSummary,
                $skills,
                $experience,
                $education,
                $phone,
                $whatsapp,
                $portfolioUrl,
                $linkedinUrl,
                $isPublic,
                (int)$user['id']
            ]);

            $success = 'Your CV profile has been updated successfully.';

        } else {
            $insert = $pdo->prepare("
                INSERT INTO cv_profiles
                (user_id, headline, professional_summary, skills, experience, education, phone, whatsapp, portfolio_url, linkedin_url, is_public)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $insert->execute([
                (int)$user['id'],
                $headline,
                $professionalSummary,
                $skills,
                $experience,
                $education,
                $phone,
                $whatsapp,
                $portfolioUrl,
                $linkedinUrl,
                $isPublic
            ]);

            createActivity(
                'cv_created',
                activityCountryIcon($user['country'] ?? '') . ' ' . activityDisplayName($user['full_name'] ?? '') . ' created a CV profile',
                $user['country'] ?? '',
                activityCountryIcon($user['country'] ?? '')
            );

            $success = 'Your CV profile has been created successfully.';
        }

        $stmt = $pdo->prepare("
            SELECT *
            FROM cv_profiles
            WHERE user_id = ?
            LIMIT 1
        ");
        $stmt->execute([(int)$user['id']]);
        $cv = $stmt->fetch();
    }
}
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="cv-page">
    <div class="container">

        <section class="cv-hero">
            <div>
                <span class="cv-kicker">Basic CV Tool</span>
                <h1>Build your Jobulance CV</h1>
                <p>
                    Create a simple remote-work profile. This feature is basic for now and will become more powerful when the platform audience grows.
                </p>
            </div>

            <?php if ($cv): ?>
                <a href="cv-profile.php?id=<?= (int)$cv['id'] ?>" class="cv-view-btn">
                    View Public CV
                </a>
            <?php endif; ?>
        </section>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <section class="cv-card">

            <form method="post" class="cv-form">

                <div class="form-group">
                    <label>Professional Headline</label>
                    <input
                        type="text"
                        name="headline"
                        class="form-control"
                        value="<?= safe($cv['headline'] ?? '') ?>"
                        placeholder="Virtual Assistant | Customer Support | Content Writer"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Professional Summary</label>
                    <textarea
                        name="professional_summary"
                        class="form-control"
                        rows="5"
                        placeholder="Write a short summary about your skills, experience, and what kind of remote work you can do."
                    ><?= safe($cv['professional_summary'] ?? '') ?></textarea>
                </div>

                <div class="form-grid">

                    <div class="form-group">
                        <label>Skills</label>
                        <textarea
                            name="skills"
                            class="form-control"
                            rows="5"
                            placeholder="Customer support, email handling, Canva, writing, data entry..."
                        ><?= safe($cv['skills'] ?? '') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>Experience</label>
                        <textarea
                            name="experience"
                            class="form-control"
                            rows="5"
                            placeholder="Briefly list your work experience, projects, or relevant tasks."
                        ><?= safe($cv['experience'] ?? '') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>Education</label>
                        <textarea
                            name="education"
                            class="form-control"
                            rows="4"
                            placeholder="School, certifications, courses, or training."
                        ><?= safe($cv['education'] ?? '') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>Phone</label>
                        <input
                            type="text"
                            name="phone"
                            class="form-control"
                            value="<?= safe($cv['phone'] ?? '') ?>"
                            placeholder="+234..."
                        >
                    </div>

                    <div class="form-group">
                        <label>WhatsApp</label>
                        <input
                            type="text"
                            name="whatsapp"
                            class="form-control"
                            value="<?= safe($cv['whatsapp'] ?? '') ?>"
                            placeholder="+234..."
                        >
                    </div>

                    <div class="form-group">
                        <label>Portfolio URL</label>
                        <input
                            type="url"
                            name="portfolio_url"
                            class="form-control"
                            value="<?= safe($cv['portfolio_url'] ?? '') ?>"
                            placeholder="https://yourportfolio.com"
                        >
                    </div>

                    <div class="form-group">
                        <label>LinkedIn URL</label>
                        <input
                            type="url"
                            name="linkedin_url"
                            class="form-control"
                            value="<?= safe($cv['linkedin_url'] ?? '') ?>"
                            placeholder="https://linkedin.com/in/yourname"
                        >
                    </div>

                </div>

                <div class="checkbox-row">
                    <label>
                        <input type="checkbox" name="is_public" <?= ((int)($cv['is_public'] ?? 1) === 1) ? 'checked' : '' ?>>
                        Make my CV public
                    </label>
                </div>

                <button type="submit" class="cv-save-btn">
                    Save CV Profile
                </button>

            </form>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>