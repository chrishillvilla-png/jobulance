<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

requireLogin();

$user = currentUser();

if (!$user) {
    logoutUser();
    redirect('login.php');
}

if ((int)($user['is_admin'] ?? 0) !== 1) {
    redirect('dashboard.php');
}

$pdo = getJobulanceDB();

$pageTitle = 'Manage FAQs';
$extraCss = [];

$error = '';
$success = '';

function adminFaqSlugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/i', '-', $value);
    $value = trim($value, '-');

    return $value !== '' ? $value : 'faq-category-' . time();
}

function adminFaqCleanText(string $value, int $limit): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/u', ' ', $value);

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $limit);
    }

    return substr($value, 0, $limit);
}

function adminFaqCleanAnswer(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\r\n|\r|\n/", "\n", $value);

    return $value;
}

$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if ($action === 'add_category') {
            $name = adminFaqCleanText((string)($_POST['category_name'] ?? ''), 120);
            $description = adminFaqCleanAnswer((string)($_POST['category_description'] ?? ''));
            $sortOrder = max(0, (int)($_POST['category_sort_order'] ?? 0));
            $isActive = isset($_POST['category_is_active']) ? 1 : 0;

            if ($name === '') {
                $error = 'Please enter a category name.';
            } else {
                $slug = adminFaqSlugify($name);

                $check = $pdo->prepare("
                    SELECT id
                    FROM faq_categories
                    WHERE slug = ?
                    LIMIT 1
                ");
                $check->execute([$slug]);

                if ($check->fetch()) {
                    $slug .= '-' . time();
                }

                $stmt = $pdo->prepare("
                    INSERT INTO faq_categories
                    (
                        name,
                        slug,
                        description,
                        sort_order,
                        is_active
                    )
                    VALUES
                    (
                        ?,
                        ?,
                        ?,
                        ?,
                        ?
                    )
                ");

                $stmt->execute([
                    $name,
                    $slug,
                    $description,
                    $sortOrder,
                    $isActive
                ]);

                $success = 'FAQ category added successfully.';
            }
        }

        if ($action === 'update_category') {
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $name = adminFaqCleanText((string)($_POST['category_name'] ?? ''), 120);
            $description = adminFaqCleanAnswer((string)($_POST['category_description'] ?? ''));
            $sortOrder = max(0, (int)($_POST['category_sort_order'] ?? 0));
            $isActive = isset($_POST['category_is_active']) ? 1 : 0;

            if ($categoryId <= 0) {
                $error = 'Invalid category.';
            } elseif ($name === '') {
                $error = 'Please enter a category name.';
            } else {
                $stmt = $pdo->prepare("
                    UPDATE faq_categories
                    SET
                        name = ?,
                        description = ?,
                        sort_order = ?,
                        is_active = ?
                    WHERE id = ?
                    LIMIT 1
                ");

                $stmt->execute([
                    $name,
                    $description,
                    $sortOrder,
                    $isActive,
                    $categoryId
                ]);

                $success = 'FAQ category updated successfully.';
            }
        }

        if ($action === 'delete_category') {
            $categoryId = (int)($_POST['category_id'] ?? 0);

            if ($categoryId <= 0) {
                $error = 'Invalid category.';
            } else {
                $stmt = $pdo->prepare("
                    DELETE FROM faq_categories
                    WHERE id = ?
                    LIMIT 1
                ");
                $stmt->execute([$categoryId]);

                $success = 'FAQ category deleted. Existing FAQs under it were kept without a category.';
            }
        }

        if ($action === 'add_faq') {
            $categoryId = (int)($_POST['faq_category_id'] ?? 0);
            $question = adminFaqCleanText((string)($_POST['faq_question'] ?? ''), 255);
            $answer = adminFaqCleanAnswer((string)($_POST['faq_answer'] ?? ''));
            $sortOrder = max(0, (int)($_POST['faq_sort_order'] ?? 0));
            $isFeatured = isset($_POST['faq_is_featured']) ? 1 : 0;
            $isActive = isset($_POST['faq_is_active']) ? 1 : 0;

            if ($categoryId <= 0) {
                $categoryId = null;
            }

            if ($question === '') {
                $error = 'Please enter a FAQ question.';
            } elseif ($answer === '') {
                $error = 'Please enter a FAQ answer.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO faqs
                    (
                        category_id,
                        question,
                        answer,
                        sort_order,
                        is_featured,
                        is_active
                    )
                    VALUES
                    (
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        ?
                    )
                ");

                $stmt->execute([
                    $categoryId,
                    $question,
                    $answer,
                    $sortOrder,
                    $isFeatured,
                    $isActive
                ]);

                $success = 'FAQ added successfully.';
            }
        }

        if ($action === 'update_faq') {
            $faqId = (int)($_POST['faq_id'] ?? 0);
            $categoryId = (int)($_POST['faq_category_id'] ?? 0);
            $question = adminFaqCleanText((string)($_POST['faq_question'] ?? ''), 255);
            $answer = adminFaqCleanAnswer((string)($_POST['faq_answer'] ?? ''));
            $sortOrder = max(0, (int)($_POST['faq_sort_order'] ?? 0));
            $isFeatured = isset($_POST['faq_is_featured']) ? 1 : 0;
            $isActive = isset($_POST['faq_is_active']) ? 1 : 0;

            if ($categoryId <= 0) {
                $categoryId = null;
            }

            if ($faqId <= 0) {
                $error = 'Invalid FAQ.';
            } elseif ($question === '') {
                $error = 'Please enter a FAQ question.';
            } elseif ($answer === '') {
                $error = 'Please enter a FAQ answer.';
            } else {
                $stmt = $pdo->prepare("
                    UPDATE faqs
                    SET
                        category_id = ?,
                        question = ?,
                        answer = ?,
                        sort_order = ?,
                        is_featured = ?,
                        is_active = ?
                    WHERE id = ?
                    LIMIT 1
                ");

                $stmt->execute([
                    $categoryId,
                    $question,
                    $answer,
                    $sortOrder,
                    $isFeatured,
                    $isActive,
                    $faqId
                ]);

                $success = 'FAQ updated successfully.';
            }
        }

        if ($action === 'delete_faq') {
            $faqId = (int)($_POST['faq_id'] ?? 0);

            if ($faqId <= 0) {
                $error = 'Invalid FAQ.';
            } else {
                $stmt = $pdo->prepare("
                    DELETE FROM faqs
                    WHERE id = ?
                    LIMIT 1
                ");
                $stmt->execute([$faqId]);

                $success = 'FAQ deleted successfully.';
            }
        }
    } catch (Throwable $e) {
        error_log('Admin FAQ error: ' . $e->getMessage());
        $error = 'Action could not be completed. Please try again.';
    }
}

$categories = [];
$faqs = [];

try {
    $categoryStmt = $pdo->query("
        SELECT *
        FROM faq_categories
        ORDER BY sort_order ASC, name ASC
    ");
    $categories = $categoryStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Admin FAQ category fetch error: ' . $e->getMessage());
}

try {
    $faqStmt = $pdo->query("
        SELECT
            faqs.*,
            faq_categories.name AS category_name,
            faq_categories.slug AS category_slug
        FROM faqs
        LEFT JOIN faq_categories ON faq_categories.id = faqs.category_id
        ORDER BY
            COALESCE(faq_categories.sort_order, 999999) ASC,
            faqs.sort_order ASC,
            faqs.id DESC
    ");
    $faqs = $faqStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Admin FAQ fetch error: ' . $e->getMessage());
}

$categoryOptions = $categories;
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .admin-faq-page{
        padding:34px 0 70px;
        background:linear-gradient(180deg,#f8fbff 0%,#ffffff 100%);
    }

    .admin-faq-hero{
        padding:30px;
        border-radius:30px;
        background:#ffffff;
        border:1px solid rgba(191,219,254,.9);
        box-shadow:0 20px 50px rgba(15,23,42,.07);
        margin-bottom:24px;
    }

    .admin-faq-hero h1{
        margin:0 0 10px;
        color:#0f172a;
        font-size:clamp(2rem,4vw,3.2rem);
        letter-spacing:-.055em;
        line-height:1.05;
    }

    .admin-faq-hero p{
        margin:0;
        color:#526784;
        line-height:1.7;
        max-width:780px;
    }

    .admin-faq-grid{
        display:grid;
        grid-template-columns:minmax(0,1fr) minmax(340px,.75fr);
        gap:22px;
        align-items:start;
    }

    .admin-card{
        background:#ffffff;
        border:1px solid rgba(191,219,254,.9);
        border-radius:26px;
        padding:24px;
        box-shadow:0 16px 42px rgba(15,23,42,.055);
        margin-bottom:22px;
    }

    .admin-card h2{
        margin:0 0 14px;
        color:#0f172a;
        font-size:1.35rem;
        letter-spacing:-.035em;
    }

    .admin-card p{
        color:#526784;
        line-height:1.65;
        margin:0 0 16px;
    }

    .admin-form-grid{
        display:grid;
        gap:14px;
    }

    .admin-form-row{
        display:grid;
        grid-template-columns:1fr 150px;
        gap:12px;
    }

    .form-group label{
        display:block;
        margin-bottom:7px;
        color:#0f172a;
        font-weight:900;
    }

    .form-control{
        width:100%;
        box-sizing:border-box;
        border:1px solid #dbeafe;
        background:#f8fbff;
        border-radius:16px;
        padding:13px 14px;
        color:#0f172a;
        outline:none;
        font:inherit;
    }

    textarea.form-control{
        min-height:130px;
        resize:vertical;
        line-height:1.6;
    }

    .check-row{
        display:flex;
        flex-wrap:wrap;
        gap:14px;
        align-items:center;
    }

    .check-row label{
        display:inline-flex;
        align-items:center;
        gap:8px;
        color:#526784;
        font-weight:850;
    }

    .admin-btn{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        border:0;
        border-radius:999px;
        background:#1E66F5;
        color:#ffffff;
        padding:12px 18px;
        font-weight:950;
        cursor:pointer;
        text-decoration:none;
    }

    .admin-btn.danger{
        background:#E74C3C;
    }

    .admin-btn.dark{
        background:#0f172a;
    }

    .admin-btn.light{
        background:#f8fbff;
        color:#1E66F5;
        border:1px solid #dbeafe;
    }

    .admin-actions-row{
        display:flex;
        flex-wrap:wrap;
        gap:10px;
        align-items:center;
        margin-top:12px;
    }

    .faq-admin-list{
        display:grid;
        gap:14px;
    }

    .faq-admin-item{
        border:1px solid #dbeafe;
        border-radius:22px;
        background:#f8fbff;
        padding:16px;
    }

    .faq-admin-head{
        display:flex;
        align-items:flex-start;
        justify-content:space-between;
        gap:12px;
        margin-bottom:12px;
    }

    .faq-admin-head strong{
        display:block;
        color:#0f172a;
        font-size:1rem;
        line-height:1.4;
    }

    .faq-badges{
        display:flex;
        flex-wrap:wrap;
        gap:7px;
        justify-content:flex-end;
    }

    .faq-badge{
        display:inline-flex;
        align-items:center;
        padding:6px 10px;
        border-radius:999px;
        font-size:.75rem;
        font-weight:950;
        background:rgba(30,102,245,.10);
        color:#1E66F5;
        white-space:nowrap;
    }

    .faq-badge.off{
        background:rgba(231,76,60,.10);
        color:#E74C3C;
    }

    .faq-badge.featured{
        background:rgba(245,158,11,.14);
        color:#92400e;
    }

    .faq-admin-answer{
        color:#526784;
        line-height:1.65;
        margin-bottom:14px;
        white-space:pre-line;
    }

    .category-admin-list{
        display:grid;
        gap:12px;
    }

    .category-admin-item{
        padding:14px;
        border-radius:18px;
        background:#f8fbff;
        border:1px solid #dbeafe;
    }

    .category-admin-item strong{
        display:block;
        color:#0f172a;
        margin-bottom:4px;
    }

    .category-admin-item span{
        color:#64748b;
        font-size:.9rem;
        font-weight:800;
    }

    .inline-form{
        margin-top:12px;
        padding-top:12px;
        border-top:1px solid #dbeafe;
        display:grid;
        gap:12px;
    }

    .delete-form{
        display:inline;
    }

    .admin-empty{
        padding:18px;
        border-radius:20px;
        background:#f8fbff;
        border:1px dashed #dbeafe;
        color:#64748b;
        line-height:1.6;
        font-weight:800;
    }

    @media(max-width:980px){
        .admin-faq-grid{
            grid-template-columns:1fr;
        }
    }

    @media(max-width:640px){
        .admin-faq-page{
            padding:24px 0 50px;
        }

        .admin-faq-hero,
        .admin-card{
            padding:20px;
            border-radius:24px;
        }

        .admin-form-row{
            grid-template-columns:1fr;
        }

        .faq-admin-head{
            flex-direction:column;
        }

        .faq-badges{
            justify-content:flex-start;
        }

        .admin-btn{
            width:100%;
        }

        .admin-actions-row{
            display:grid;
        }
    }
</style>

<main class="admin-faq-page">
    <div class="container">

        <section class="admin-faq-hero">
            <h1>Manage FAQs</h1>
            <p>
                Add, edit, organize, and publish Jobulance FAQ content. This will later become the trusted knowledge base for the AI support robot.
            </p>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <div class="admin-faq-grid">

            <section>

                <div class="admin-card">
                    <h2>Add New FAQ</h2>
                    <p>Create a new question and answer for the public FAQ page.</p>

                    <form method="post" class="admin-form-grid">
                        <input type="hidden" name="action" value="add_faq">

                        <div class="form-group">
                            <label>Category</label>
                            <select name="faq_category_id" class="form-control">
                                <option value="">No category</option>
                                <?php foreach ($categoryOptions as $category): ?>
                                    <option value="<?= (int)$category['id'] ?>">
                                        <?= safe($category['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Question</label>
                            <input
                                type="text"
                                name="faq_question"
                                class="form-control"
                                maxlength="255"
                                placeholder="Example: How do withdrawals work?"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label>Answer</label>
                            <textarea
                                name="faq_answer"
                                class="form-control"
                                placeholder="Write a clear answer users can understand..."
                                required
                            ></textarea>
                        </div>

                        <div class="admin-form-row">
                            <div class="form-group">
                                <label>Sort Order</label>
                                <input type="number" name="faq_sort_order" class="form-control" value="0" min="0">
                            </div>

                            <div class="form-group">
                                <label>Status</label>
                                <div class="check-row" style="padding-top:12px;">
                                    <label>
                                        <input type="checkbox" name="faq_is_active" checked>
                                        Active
                                    </label>

                                    <label>
                                        <input type="checkbox" name="faq_is_featured">
                                        Featured
                                    </label>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="admin-btn">Add FAQ</button>
                    </form>
                </div>

                <div class="admin-card">
                    <h2>All FAQs</h2>

                    <?php if (!$faqs): ?>
                        <div class="admin-empty">
                            No FAQs found yet.
                        </div>
                    <?php endif; ?>

                    <div class="faq-admin-list">
                        <?php foreach ($faqs as $faq): ?>
                            <article class="faq-admin-item">
                                <div class="faq-admin-head">
                                    <strong><?= safe($faq['question']) ?></strong>

                                    <div class="faq-badges">
                                        <span class="faq-badge">
                                            <?= safe($faq['category_name'] ?: 'No category') ?>
                                        </span>

                                        <?php if ((int)$faq['is_featured'] === 1): ?>
                                            <span class="faq-badge featured">Featured</span>
                                        <?php endif; ?>

                                        <?php if ((int)$faq['is_active'] === 1): ?>
                                            <span class="faq-badge">Active</span>
                                        <?php else: ?>
                                            <span class="faq-badge off">Hidden</span>
                                        <?php endif; ?>

                                        <span class="faq-badge">Order: <?= (int)$faq['sort_order'] ?></span>
                                    </div>
                                </div>

                                <div class="faq-admin-answer">
                                    <?= safe($faq['answer']) ?>
                                </div>

                                <details>
                                    <summary class="admin-btn light" style="width:fit-content;">Edit FAQ</summary>

                                    <form method="post" class="inline-form">
                                        <input type="hidden" name="action" value="update_faq">
                                        <input type="hidden" name="faq_id" value="<?= (int)$faq['id'] ?>">

                                        <div class="form-group">
                                            <label>Category</label>
                                            <select name="faq_category_id" class="form-control">
                                                <option value="">No category</option>
                                                <?php foreach ($categoryOptions as $category): ?>
                                                    <option
                                                        value="<?= (int)$category['id'] ?>"
                                                        <?= (int)($faq['category_id'] ?? 0) === (int)$category['id'] ? 'selected' : '' ?>
                                                    >
                                                        <?= safe($category['name']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <div class="form-group">
                                            <label>Question</label>
                                            <input
                                                type="text"
                                                name="faq_question"
                                                class="form-control"
                                                value="<?= safe($faq['question']) ?>"
                                                maxlength="255"
                                                required
                                            >
                                        </div>

                                        <div class="form-group">
                                            <label>Answer</label>
                                            <textarea name="faq_answer" class="form-control" required><?= safe($faq['answer']) ?></textarea>
                                        </div>

                                        <div class="admin-form-row">
                                            <div class="form-group">
                                                <label>Sort Order</label>
                                                <input
                                                    type="number"
                                                    name="faq_sort_order"
                                                    class="form-control"
                                                    value="<?= (int)$faq['sort_order'] ?>"
                                                    min="0"
                                                >
                                            </div>

                                            <div class="form-group">
                                                <label>Status</label>
                                                <div class="check-row" style="padding-top:12px;">
                                                    <label>
                                                        <input type="checkbox" name="faq_is_active" <?= (int)$faq['is_active'] === 1 ? 'checked' : '' ?>>
                                                        Active
                                                    </label>

                                                    <label>
                                                        <input type="checkbox" name="faq_is_featured" <?= (int)$faq['is_featured'] === 1 ? 'checked' : '' ?>>
                                                        Featured
                                                    </label>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="admin-actions-row">
                                            <button type="submit" class="admin-btn">Save FAQ</button>
                                        </div>
                                    </form>

                                    <form method="post" class="delete-form" onsubmit="return confirm('Delete this FAQ permanently?');">
                                        <input type="hidden" name="action" value="delete_faq">
                                        <input type="hidden" name="faq_id" value="<?= (int)$faq['id'] ?>">
                                        <button type="submit" class="admin-btn danger" style="margin-top:10px;">Delete FAQ</button>
                                    </form>
                                </details>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>

            </section>

            <aside>

                <div class="admin-card">
                    <h2>Add Category</h2>
                    <p>Use categories to organize the FAQ page.</p>

                    <form method="post" class="admin-form-grid">
                        <input type="hidden" name="action" value="add_category">

                        <div class="form-group">
                            <label>Category Name</label>
                            <input
                                type="text"
                                name="category_name"
                                class="form-control"
                                maxlength="120"
                                placeholder="Example: Payments"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label>Description</label>
                            <textarea name="category_description" class="form-control" placeholder="Short category description..."></textarea>
                        </div>

                        <div class="admin-form-row">
                            <div class="form-group">
                                <label>Sort Order</label>
                                <input type="number" name="category_sort_order" class="form-control" value="0" min="0">
                            </div>

                            <div class="form-group">
                                <label>Status</label>
                                <div class="check-row" style="padding-top:12px;">
                                    <label>
                                        <input type="checkbox" name="category_is_active" checked>
                                        Active
                                    </label>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="admin-btn">Add Category</button>
                    </form>
                </div>

                <div class="admin-card">
                    <h2>Categories</h2>

                    <?php if (!$categories): ?>
                        <div class="admin-empty">
                            No categories found yet.
                        </div>
                    <?php endif; ?>

                    <div class="category-admin-list">
                        <?php foreach ($categories as $category): ?>
                            <div class="category-admin-item">
                                <strong><?= safe($category['name']) ?></strong>
                                <span>
                                    Order: <?= (int)$category['sort_order'] ?>
                                    • <?= (int)$category['is_active'] === 1 ? 'Active' : 'Hidden' ?>
                                </span>

                                <?php if (!empty($category['description'])): ?>
                                    <p style="margin-top:8px;">
                                        <?= safe($category['description']) ?>
                                    </p>
                                <?php endif; ?>

                                <details style="margin-top:10px;">
                                    <summary class="admin-btn light" style="width:fit-content;">Edit Category</summary>

                                    <form method="post" class="inline-form">
                                        <input type="hidden" name="action" value="update_category">
                                        <input type="hidden" name="category_id" value="<?= (int)$category['id'] ?>">

                                        <div class="form-group">
                                            <label>Category Name</label>
                                            <input
                                                type="text"
                                                name="category_name"
                                                class="form-control"
                                                value="<?= safe($category['name']) ?>"
                                                maxlength="120"
                                                required
                                            >
                                        </div>

                                        <div class="form-group">
                                            <label>Description</label>
                                            <textarea name="category_description" class="form-control"><?= safe($category['description'] ?? '') ?></textarea>
                                        </div>

                                        <div class="admin-form-row">
                                            <div class="form-group">
                                                <label>Sort Order</label>
                                                <input
                                                    type="number"
                                                    name="category_sort_order"
                                                    class="form-control"
                                                    value="<?= (int)$category['sort_order'] ?>"
                                                    min="0"
                                                >
                                            </div>

                                            <div class="form-group">
                                                <label>Status</label>
                                                <div class="check-row" style="padding-top:12px;">
                                                    <label>
                                                        <input type="checkbox" name="category_is_active" <?= (int)$category['is_active'] === 1 ? 'checked' : '' ?>>
                                                        Active
                                                    </label>
                                                </div>
                                            </div>
                                        </div>

                                        <button type="submit" class="admin-btn">Save Category</button>
                                    </form>

                                    <form method="post" class="delete-form" onsubmit="return confirm('Delete this category? FAQs inside it will remain but lose their category.');">
                                        <input type="hidden" name="action" value="delete_category">
                                        <input type="hidden" name="category_id" value="<?= (int)$category['id'] ?>">
                                        <button type="submit" class="admin-btn danger" style="margin-top:10px;">Delete Category</button>
                                    </form>
                                </details>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="admin-card">
                    <h2>Public FAQ</h2>
                    <p>
                        After editing, check how users will see the FAQ page.
                    </p>

                    <a href="<?= safe(publicUrl('faq.php')) ?>" class="admin-btn dark">
                        View Public FAQ
                    </a>
                </div>

            </aside>

        </div>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>