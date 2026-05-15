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

$pageTitle = 'Admin Promotional Materials';
$extraCss = ['assets/css/admin-materials.css'];

$success = '';
$error = '';

function materialFileUrl($path) {
    $path = trim((string)$path);

    if ($path === '') {
        return '';
    }

    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }

    return publicUrl(ltrim($path, '/'));
}

function uploadPromoFile(string $inputName, string $folder, array $allowedTypes, int $maxSizeBytes, ?string &$error): string {
    if (empty($_FILES[$inputName]['name'])) {
        return '';
    }

    if ($_FILES[$inputName]['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload failed. Please try again.';
        return '';
    }

    $uploadDir = __DIR__ . '/uploads/' . trim($folder, '/') . '/';

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    if (!is_writable($uploadDir)) {
        $error = 'Upload folder is not writable: public/uploads/' . trim($folder, '/') . '/';
        return '';
    }

    $tmpFile = $_FILES[$inputName]['tmp_name'];
    $fileSize = (int)$_FILES[$inputName]['size'];

    if ($fileSize > $maxSizeBytes) {
        $error = 'Uploaded file is too large.';
        return '';
    }

    $mimeType = mime_content_type($tmpFile);

    if (!isset($allowedTypes[$mimeType])) {
        $error = 'Invalid file type.';
        return '';
    }

    $extension = $allowedTypes[$mimeType];
    $fileName = $inputName . '-' . time() . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
    $destination = $uploadDir . $fileName;

    if (!move_uploaded_file($tmpFile, $destination)) {
        $error = 'Could not move uploaded file.';
        return '';
    }

    return 'uploads/' . trim($folder, '/') . '/' . $fileName;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['action'] ?? '');

    if ($action === 'add_material') {
        $title = trim($_POST['title'] ?? '');
        $materialType = trim($_POST['material_type'] ?? 'image');
        $caption = trim($_POST['caption'] ?? '');
        $platformHint = trim($_POST['platform_hint'] ?? 'General');
        $sortOrder = (int)($_POST['sort_order'] ?? 0);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($title === '') {
            $error = 'Please enter the material title.';
        } elseif (!in_array($materialType, ['image', 'video'], true)) {
            $error = 'Invalid material type.';
        } else {
            $allowedMaterialTypes = $materialType === 'image'
                ? [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ]
                : [
                    'video/mp4' => 'mp4',
                    'video/webm' => 'webm',
                    'video/quicktime' => 'mov'
                ];

            $maxMaterialSize = $materialType === 'image'
                ? 5 * 1024 * 1024
                : 50 * 1024 * 1024;

            $filePath = uploadPromoFile(
                'material_file',
                'promo-materials',
                $allowedMaterialTypes,
                $maxMaterialSize,
                $error
            );

            $thumbnailPath = '';

            if ($error === '' && $materialType === 'video' && !empty($_FILES['thumbnail_file']['name'])) {
                $thumbnailPath = uploadPromoFile(
                    'thumbnail_file',
                    'promo-thumbnails',
                    [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp'
                    ],
                    5 * 1024 * 1024,
                    $error
                );
            }

            if ($error === '' && $filePath === '') {
                $error = 'Please upload the promotional image or video.';
            }

            if ($error === '') {
                $stmt = $pdo->prepare("
                    INSERT INTO promotional_materials
                    (
                        title,
                        material_type,
                        file_path,
                        thumbnail_path,
                        caption,
                        platform_hint,
                        is_active,
                        sort_order,
                        created_at
                    )
                    VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");

                $stmt->execute([
                    $title,
                    $materialType,
                    $filePath,
                    $thumbnailPath,
                    $caption,
                    $platformHint,
                    $isActive,
                    $sortOrder
                ]);

                createActivity(
                    'promo_material_added',
                    '📣 New Jobulance promotional material was added',
                    'Global',
                    '📣'
                );

                redirect(publicUrl('admin-materials.php?added=1'));
            }
        }
    }

    if ($action === 'toggle_material') {
        $materialId = (int)($_POST['material_id'] ?? 0);

        if ($materialId > 0) {
            $stmt = $pdo->prepare("
                UPDATE promotional_materials
                SET
                    is_active = IF(is_active = 1, 0, 1),
                    updated_at = NOW()
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([$materialId]);

            redirect(publicUrl('admin-materials.php?updated=1'));
        }
    }

    if ($action === 'delete_material') {
        $materialId = (int)($_POST['material_id'] ?? 0);

        if ($materialId > 0) {
            $stmt = $pdo->prepare("
                SELECT file_path, thumbnail_path
                FROM promotional_materials
                WHERE id = ?
                LIMIT 1
            ");
            $stmt->execute([$materialId]);
            $material = $stmt->fetch();

            if ($material) {
                $delete = $pdo->prepare("
                    DELETE FROM promotional_materials
                    WHERE id = ?
                    LIMIT 1
                ");

                $delete->execute([$materialId]);

                foreach (['file_path', 'thumbnail_path'] as $pathKey) {
                    if (!empty($material[$pathKey])) {
                        $file = __DIR__ . '/' . ltrim($material[$pathKey], '/');

                        if (is_file($file)) {
                            @unlink($file);
                        }
                    }
                }

                redirect(publicUrl('admin-materials.php?deleted=1'));
            }
        }
    }
}

if (($_GET['added'] ?? '') === '1') {
    $success = 'Promotional material added successfully.';
}

if (($_GET['updated'] ?? '') === '1') {
    $success = 'Promotional material status updated successfully.';
}

if (($_GET['deleted'] ?? '') === '1') {
    $success = 'Promotional material deleted successfully.';
}

$stmt = $pdo->query("
    SELECT *
    FROM promotional_materials
    ORDER BY sort_order ASC, created_at DESC
");

$materials = $stmt->fetchAll();

$countStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(is_active = 1), 0) AS active_total,
        COALESCE(SUM(is_active = 0), 0) AS inactive_total,
        COALESCE(SUM(material_type = 'image'), 0) AS image_total,
        COALESCE(SUM(material_type = 'video'), 0) AS video_total
    FROM promotional_materials
");

$counts = $countStmt->fetch();
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="admin-materials-page">
    <div class="container">

        <section class="admin-materials-hero">
            <div>
                <span class="admin-materials-kicker">Admin Materials</span>

                <h1>Manage Partner Promotional Materials</h1>

                <p>
                    Upload Jobulance promotional images and videos that active partners can share
                    with their referral links attached.
                </p>
            </div>

            <a href="<?= safe(publicUrl('admin.php')) ?>" class="admin-materials-back">
                ← Admin Hub
            </a>
        </section>

        <?php if ($success): ?>
            <div class="alert success"><?= safe($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <section class="admin-materials-stats">
            <div class="admin-material-stat">
                <span>Total</span>
                <strong><?= number_format((int)($counts['total'] ?? 0)) ?></strong>
            </div>

            <div class="admin-material-stat green">
                <span>Active</span>
                <strong><?= number_format((int)($counts['active_total'] ?? 0)) ?></strong>
            </div>

            <div class="admin-material-stat red">
                <span>Inactive</span>
                <strong><?= number_format((int)($counts['inactive_total'] ?? 0)) ?></strong>
            </div>

            <div class="admin-material-stat blue">
                <span>Images</span>
                <strong><?= number_format((int)($counts['image_total'] ?? 0)) ?></strong>
            </div>

            <div class="admin-material-stat orange">
                <span>Videos</span>
                <strong><?= number_format((int)($counts['video_total'] ?? 0)) ?></strong>
            </div>
        </section>

        <section class="admin-materials-grid">

            <article class="admin-material-card upload-card">
                <h2>Add Promotional Material</h2>

                <form method="post" enctype="multipart/form-data" class="material-form">
                    <input type="hidden" name="action" value="add_material">

                    <div class="form-group">
                        <label>Title</label>
                        <input
                            type="text"
                            name="title"
                            class="form-control"
                            placeholder="Example: Remote Jobs Promo Banner"
                            required
                        >
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Material Type</label>
                            <select name="material_type" class="form-control" id="materialType">
                                <option value="image">Image</option>
                                <option value="video">Video</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Platform Hint</label>
                            <input
                                type="text"
                                name="platform_hint"
                                class="form-control"
                                value="General"
                                placeholder="WhatsApp, Facebook, Instagram..."
                            >
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Main File</label>
                            <input
                                type="file"
                                name="material_file"
                                class="form-control"
                                accept="image/png,image/jpeg,image/webp,video/mp4,video/webm,video/quicktime"
                                required
                            >
                            <small>Images max 5MB. Videos max 50MB.</small>
                        </div>

                        <div class="form-group">
                            <label>Video Thumbnail</label>
                            <input
                                type="file"
                                name="thumbnail_file"
                                class="form-control"
                                accept="image/png,image/jpeg,image/webp"
                            >
                            <small>Optional. Useful for video preview.</small>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Suggested Caption</label>
                        <textarea
                            name="caption"
                            class="form-control"
                            rows="5"
                            placeholder="Example: Discover remote jobs, surveys, CPA tasks, and online opportunities on Jobulance. Join here: {{referral_link}}"
                        ></textarea>
                        <small>Use {{referral_link}} where the partner’s referral link should appear.</small>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Sort Order</label>
                            <input
                                type="number"
                                name="sort_order"
                                class="form-control"
                                value="0"
                            >
                        </div>

                        <div class="form-group checkbox-group">
                            <label>
                                <input type="checkbox" name="is_active" checked>
                                Active
                            </label>
                        </div>
                    </div>

                    <button type="submit" class="material-save-btn">
                        Save Material
                    </button>
                </form>
            </article>

            <section class="admin-material-card materials-list-card">
                <div class="materials-list-head">
                    <div>
                        <h2>Uploaded Materials</h2>
                        <p>Manage promotional materials visible to active partners.</p>
                    </div>

                    <a href="<?= safe(publicUrl('materials.php')) ?>" class="view-materials-btn">
                        View Partner Page
                    </a>
                </div>

                <div class="materials-list">
                    <?php if (!$materials): ?>
                        <div class="empty-materials">
                            No promotional materials uploaded yet.
                        </div>
                    <?php endif; ?>

                    <?php foreach ($materials as $material): ?>
                        <?php
                            $fileUrl = materialFileUrl($material['file_path']);
                            $thumbnailUrl = materialFileUrl($material['thumbnail_path']);
                        ?>

                        <article class="material-item">
                            <div class="material-preview">
                                <?php if ($material['material_type'] === 'image'): ?>
                                    <img src="<?= safe($fileUrl) ?>" alt="<?= safe($material['title']) ?>">
                                <?php else: ?>
                                    <?php if ($thumbnailUrl !== ''): ?>
                                        <img src="<?= safe($thumbnailUrl) ?>" alt="<?= safe($material['title']) ?>">
                                    <?php else: ?>
                                        <div class="video-preview-box">▶ Video</div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>

                            <div class="material-info">
                                <h3><?= safe($material['title']) ?></h3>

                                <div class="material-meta">
                                    <span><?= safe(ucfirst($material['material_type'])) ?></span>
                                    <span><?= safe($material['platform_hint'] ?: 'General') ?></span>
                                    <span>Order: <?= (int)$material['sort_order'] ?></span>
                                    <span><?= ((int)$material['is_active'] === 1) ? 'Active' : 'Inactive' ?></span>
                                </div>

                                <?php if (!empty($material['caption'])): ?>
                                    <p><?= safe(mb_strimwidth($material['caption'], 0, 170, '...')) ?></p>
                                <?php endif; ?>

                                <div class="material-actions">
                                    <a href="<?= safe($fileUrl) ?>" target="_blank" rel="noopener">Open</a>

                                    <a href="<?= safe(publicUrl('admin-edit-material.php?id=' . (int)$material['id'])) ?>" class="edit-btn">
                                        Edit
                                    </a>

                                    <form method="post">
                                        <input type="hidden" name="action" value="toggle_material">
                                        <input type="hidden" name="material_id" value="<?= (int)$material['id'] ?>">
                                        <button type="submit">
                                            <?= ((int)$material['is_active'] === 1) ? 'Deactivate' : 'Activate' ?>
                                        </button>
                                    </form>

                                    <form method="post" onsubmit="return confirm('Delete this promotional material permanently?');">
                                        <input type="hidden" name="action" value="delete_material">
                                        <input type="hidden" name="material_id" value="<?= (int)$material['id'] ?>">
                                        <button type="submit" class="delete-btn">Delete</button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>