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

function canManageFallbackActivities(array $user): bool
{
    if (isset($user['is_admin']) && (int)$user['is_admin'] === 1) {
        return true;
    }

    if (isset($user['role']) && strtolower((string)$user['role']) === 'admin') {
        return true;
    }

    if (defined('ADMIN_EMAIL') && isset($user['email']) && strtolower($user['email']) === strtolower(ADMIN_EMAIL)) {
        return true;
    }

    return false;
}

if (!canManageFallbackActivities($user)) {
    http_response_code(403);
    exit('Access denied.');
}

$pageTitle = 'Fallback Activities Manager';
$extraCss = ['assets/css/dashboard.css'];

$notice = '';
$error = '';

if (empty($_SESSION['fallback_activity_token'])) {
    $_SESSION['fallback_activity_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['fallback_activity_token'];

function cleanFallbackText(?string $value, int $max = 255): string
{
    $value = trim((string)$value);
    $value = preg_replace('/\s+/', ' ', $value);

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max);
    }

    return substr($value, 0, $max);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $postedToken = $_POST['csrf_token'] ?? '';

        if (!hash_equals($csrfToken, $postedToken)) {
            throw new RuntimeException('Invalid security token. Please refresh and try again.');
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'add') {
            $name = cleanFallbackText($_POST['name'] ?? '', 120);
            $country = cleanFallbackText($_POST['country'] ?? '', 120);
            $icon = cleanFallbackText($_POST['icon'] ?? '', 20);
            $activityText = cleanFallbackText($_POST['activity_text'] ?? '', 255);
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($name === '' || $activityText === '') {
                throw new RuntimeException('Name and activity text are required.');
            }

            if ($icon === '') {
                $icon = activityCountryIcon($country ?: 'Global');
            }

            $stmt = $pdo->prepare("
                INSERT INTO fallback_activity_templates
                (name, country, icon, activity_text, is_active)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$name, $country, $icon, $activityText, $isActive]);

            $notice = 'Fallback activity template added successfully.';
        }

        if ($action === 'update') {
            $id = (int)($_POST['id'] ?? 0);
            $name = cleanFallbackText($_POST['name'] ?? '', 120);
            $country = cleanFallbackText($_POST['country'] ?? '', 120);
            $icon = cleanFallbackText($_POST['icon'] ?? '', 20);
            $activityText = cleanFallbackText($_POST['activity_text'] ?? '', 255);
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($id <= 0) {
                throw new RuntimeException('Invalid template selected.');
            }

            if ($name === '' || $activityText === '') {
                throw new RuntimeException('Name and activity text are required.');
            }

            if ($icon === '') {
                $icon = activityCountryIcon($country ?: 'Global');
            }

            $stmt = $pdo->prepare("
                UPDATE fallback_activity_templates
                SET name = ?,
                    country = ?,
                    icon = ?,
                    activity_text = ?,
                    is_active = ?
                WHERE id = ?
                LIMIT 1
            ");
            $stmt->execute([$name, $country, $icon, $activityText, $isActive, $id]);

            $notice = 'Fallback activity template updated successfully.';
        }

        if ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new RuntimeException('Invalid template selected.');
            }

            $stmt = $pdo->prepare("
                UPDATE fallback_activity_templates
                SET is_active = IF(is_active = 1, 0, 1)
                WHERE id = ?
                LIMIT 1
            ");
            $stmt->execute([$id]);

            $notice = 'Fallback activity status updated.';
        }

        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new RuntimeException('Invalid template selected.');
            }

            $stmt = $pdo->prepare("
                DELETE FROM fallback_activity_templates
                WHERE id = ?
                LIMIT 1
            ");
            $stmt->execute([$id]);

            $notice = 'Fallback activity template deleted.';
        }

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$templatesStmt = $pdo->query("
    SELECT id, name, country, icon, activity_text, is_active, created_at
    FROM fallback_activity_templates
    ORDER BY is_active DESC, created_at DESC, id DESC
");
$templates = $templatesStmt->fetchAll();

$totalTemplates = count($templates);
$activeTemplates = 0;

foreach ($templates as $template) {
    if ((int)$template['is_active'] === 1) {
        $activeTemplates++;
    }
}

$inactiveTemplates = $totalTemplates - $activeTemplates;
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="dashboard-page">
    <div class="container">

        <?php if ($notice !== ''): ?>
            <div class="alert success">
                <?= safe($notice) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert error">
                <?= safe($error) ?>
            </div>
        <?php endif; ?>

        <section class="dashboard-hero">
            <div class="dashboard-hero-top">
                <div>
                    <h1>Fallback Activities Manager</h1>
                    <p>
                        Manage the system-generated activity templates that appear only when there are no real live activities.
                    </p>
                </div>

                <div class="status-pill">
                    Admin
                </div>
            </div>

            <div class="dashboard-stats">
                <div class="stat-card">
                    <span>Total Templates</span>
                    <strong><?= number_format($totalTemplates) ?></strong>
                </div>

                <div class="stat-card">
                    <span>Active</span>
                    <strong><?= number_format($activeTemplates) ?></strong>
                </div>

                <div class="stat-card">
                    <span>Inactive</span>
                    <strong><?= number_format($inactiveTemplates) ?></strong>
                </div>
            </div>
        </section>

        <div class="dashboard-grid-main">

            <section>

                <div class="dash-card">
                    <h2>Add New Activity Template</h2>
                    <p>
                        Example: <strong>Samuel Johnson</strong> + <strong>just became Pro</strong> becomes
                        <strong>Samuel J. just became Pro</strong>.
                    </p>

                    <form method="POST" class="admin-form-grid">
                        <input type="hidden" name="csrf_token" value="<?= safe($csrfToken) ?>">
                        <input type="hidden" name="action" value="add">

                        <div class="form-group">
                            <label>Name</label>
                            <input type="text" name="name" placeholder="Samuel Johnson" required>
                        </div>

                        <div class="form-group">
                            <label>Country</label>
                            <input type="text" name="country" placeholder="Nigeria">
                        </div>

                        <div class="form-group">
                            <label>Icon / Flag</label>
                            <input type="text" name="icon" placeholder="🇳🇬">
                        </div>

                        <div class="form-group full">
                            <label>Activity Text</label>
                            <input type="text" name="activity_text" placeholder="just became Pro" required>
                        </div>

                        <label class="check-row">
                            <input type="checkbox" name="is_active" checked>
                            <span>Active</span>
                        </label>

                        <button type="submit" class="summary-action-btn">
                            Add Template
                        </button>
                    </form>
                </div>

                <div class="dash-card">
                    <div class="dash-card-head">
                        <div>
                            <h2>Current Templates</h2>
                            <p>
                                Edit, disable, or delete fallback activity examples.
                            </p>
                        </div>

                        <a href="<?= safe(publicUrl('dashboard.php')) ?>" class="small-link-btn">
                            Back to Dashboard
                        </a>
                    </div>

                    <?php if (!$templates): ?>
                        <div class="empty-mini">
                            No fallback activity templates found.
                        </div>
                    <?php endif; ?>

                    <div class="fallback-template-list">
                        <?php foreach ($templates as $template): ?>
                            <div class="fallback-template-card <?= (int)$template['is_active'] === 1 ? 'active' : 'inactive' ?>">

                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= safe($csrfToken) ?>">
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="id" value="<?= (int)$template['id'] ?>">

                                    <div class="template-card-top">
                                        <div class="template-preview">
                                            <span class="template-icon">
                                                <?= safe($template['icon'] ?: activityCountryIcon($template['country'] ?? 'Global')) ?>
                                            </span>

                                            <div>
                                                <strong>
                                                    <?= safe(activityDisplayName($template['name'])) ?>
                                                    <?= safe($template['activity_text']) ?>
                                                </strong>
                                                <small>
                                                    <?= safe($template['country'] ?: 'Global') ?> •
                                                    <?= (int)$template['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                                                </small>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="admin-form-grid compact">
                                        <div class="form-group">
                                            <label>Name</label>
                                            <input type="text" name="name" value="<?= safe($template['name']) ?>" required>
                                        </div>

                                        <div class="form-group">
                                            <label>Country</label>
                                            <input type="text" name="country" value="<?= safe($template['country']) ?>">
                                        </div>

                                        <div class="form-group">
                                            <label>Icon</label>
                                            <input type="text" name="icon" value="<?= safe($template['icon']) ?>">
                                        </div>

                                        <div class="form-group full">
                                            <label>Activity Text</label>
                                            <input type="text" name="activity_text" value="<?= safe($template['activity_text']) ?>" required>
                                        </div>
                                    </div>

                                    <div class="template-actions">
                                        <label class="check-row">
                                            <input type="checkbox" name="is_active" <?= (int)$template['is_active'] === 1 ? 'checked' : '' ?>>
                                            <span>Active</span>
                                        </label>

                                        <button type="submit" class="small-link-btn">
                                            Save
                                        </button>
                                    </div>
                                </form>

                                <div class="template-actions bottom">
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= safe($csrfToken) ?>">
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int)$template['id'] ?>">

                                        <button type="submit" class="small-link-btn">
                                            <?= (int)$template['is_active'] === 1 ? 'Disable' : 'Enable' ?>
                                        </button>
                                    </form>

                                    <form method="POST" onsubmit="return confirm('Delete this fallback activity template?');">
                                        <input type="hidden" name="csrf_token" value="<?= safe($csrfToken) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$template['id'] ?>">

                                        <button type="submit" class="delete-template-btn">
                                            Delete
                                        </button>
                                    </form>
                                </div>

                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

            </section>

            <aside>

                <div class="dash-card">
                    <h2>How It Works</h2>

                    <div class="summary-list">
                        <div>
                            <span>Real Activities</span>
                            <strong>Shown First</strong>
                        </div>

                        <div>
                            <span>Fallback Templates</span>
                            <strong>Only when no real activity exists</strong>
                        </div>

                        <div>
                            <span>Popup Time</span>
                            <strong>Just now - 45 secs ago</strong>
                        </div>

                        <div>
                            <span>Duplicates</span>
                            <strong>Filtered</strong>
                        </div>
                    </div>
                </div>

                <div class="dash-card">
                    <h2>Good Activity Examples</h2>

                    <div class="activity-list">
                        <div class="activity-item">
                            <div class="activity-icon">🇳🇬</div>
                            <div>
                                <strong>Samuel J. just became Pro</strong>
                                <span>Good for social proof</span>
                            </div>
                        </div>

                        <div class="activity-item">
                            <div class="activity-icon">🇳🇬</div>
                            <div>
                                <strong>Aisha B. completed a survey</strong>
                                <span>Good for survey activity</span>
                            </div>
                        </div>

                        <div class="activity-item">
                            <div class="activity-icon">🇬🇭</div>
                            <div>
                                <strong>Kwame M. started a CPA offer</strong>
                                <span>Good for CPA activity</span>
                            </div>
                        </div>

                        <div class="activity-item">
                            <div class="activity-icon">🇺🇸</div>
                            <div>
                                <strong>Daniel S. saved a remote job</strong>
                                <span>Good for job activity</span>
                            </div>
                        </div>
                    </div>
                </div>

            </aside>

        </div>

    </div>
</main>

<style>
    .admin-form-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 14px;
        margin-top: 18px;
    }

    .admin-form-grid.compact {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        margin-top: 14px;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 7px;
    }

    .form-group.full {
        grid-column: 1 / -1;
    }

    .form-group label {
        font-size: 13px;
        color: #475569;
        font-weight: 700;
    }

    .form-group input {
        width: 100%;
        border: 1px solid rgba(148, 163, 184, 0.45);
        border-radius: 14px;
        padding: 12px 13px;
        font-size: 14px;
        outline: none;
        background: #ffffff;
    }

    .form-group input:focus {
        border-color: rgba(30, 102, 245, 0.75);
        box-shadow: 0 0 0 4px rgba(30, 102, 245, 0.09);
    }

    .check-row {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        color: #334155;
        font-weight: 700;
    }

    .check-row input {
        width: 16px;
        height: 16px;
    }

    .fallback-template-list {
        display: grid;
        gap: 14px;
        margin-top: 18px;
    }

    .fallback-template-card {
        border: 1px solid rgba(148, 163, 184, 0.28);
        border-radius: 20px;
        padding: 15px;
        background: rgba(255, 255, 255, 0.82);
    }

    .fallback-template-card.inactive {
        opacity: 0.68;
    }

    .template-card-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 8px;
    }

    .template-preview {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .template-icon {
        width: 42px;
        height: 42px;
        min-width: 42px;
        border-radius: 50%;
        display: grid;
        place-items: center;
        background: rgba(30, 102, 245, 0.09);
        font-size: 21px;
    }

    .template-preview strong {
        display: block;
        color: #0f172a;
        font-size: 14px;
        line-height: 1.3;
    }

    .template-preview small {
        display: block;
        color: #64748b;
        margin-top: 2px;
        font-size: 12px;
    }

    .template-actions {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-top: 12px;
    }

    .template-actions.bottom {
        justify-content: flex-end;
        border-top: 1px solid rgba(148, 163, 184, 0.22);
        padding-top: 12px;
    }

    .delete-template-btn {
        border: none;
        background: rgba(231, 76, 60, 0.09);
        color: #e74c3c;
        font-weight: 800;
        padding: 9px 13px;
        border-radius: 999px;
        cursor: pointer;
    }

    .delete-template-btn:hover {
        background: rgba(231, 76, 60, 0.16);
    }

    @media (max-width: 800px) {
        .admin-form-grid,
        .admin-form-grid.compact {
            grid-template-columns: 1fr;
        }

        .template-actions,
        .template-actions.bottom {
            align-items: stretch;
            flex-direction: column;
        }

        .template-actions form,
        .template-actions button,
        .template-actions a {
            width: 100%;
        }
    }
</style>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>