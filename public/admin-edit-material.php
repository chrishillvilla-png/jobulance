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

$pageTitle = 'Edit Promotional Material';
$extraCss = ['assets/css/admin-materials.css'];

$materialId = (int)($_GET['id'] ?? 0);

if ($materialId <= 0) {
    redirect(publicUrl('admin-materials.php'));
}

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

$stmt = $pdo->prepare("
    SELECT *
    FROM promotional_materials
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$materialId]);
$material = $stmt->fetch();

if (!$material) {
    redirect(publicUrl('admin-materials.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $caption = trim($_POST['caption'] ?? '');
    $platformHint = trim($_POST['platform_hint'] ?? 'General');
    $sortOrder = (int)($_POST['sort_order'] ?? 0);
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    $filePath = $material['file_path'];
    $thumbnailPath = $material['thumbnail_path'];

    if ($title === '') {
        $error = 'Please enter the material title.';
    } else {
        $allowedMaterialTypes = $material['material_type'] === 'image'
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

        $maxMaterialSize = $material['material_type'] === 'image'
            ? 5 * 1024 * 1024
            : 50 * 1024 * 1024;

        $newFilePath = uploadPromoFile(
            'material_file',
            'promo-materials',
            $allowedMaterialTypes,
            $maxMaterialSize,
            $error
        );

        if ($error === '' && $newFilePath !== '') {
            if (!empty($filePath)) {
                $oldFile = __DIR__ . '/' . ltrim($filePath, '/');
                if (is_file($oldFile)) {
                    @unlink($oldFile);
                }
            }

            $filePath = $newFilePath;
        }

        if ($error === '' && $material['material_type'] === 'video') {
            $newThumbnailPath = uploadPromoFile(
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

            if ($error === '' && $newThumbnailPath !== '') {
                if (!empty($thumbnailPath)) {
                    $oldThumb = __DIR__ . '/' . ltrim($thumbnailPath, '/');
                    if (is_file($oldThumb)) {
                        @unlink($oldThumb);
                    }
                }

                $thumbnailPath = $newThumbnailPath;
            }
        }

        if ($error === '') {
            $update = $pdo->prepare("
                UPDATE promotional_materials
                SET
                    title = ?,
                    file_path = ?,
                    thumbnail_path = ?,
                    caption = ?,
                    platform_hint = ?,
                    is_active = ?,
                    sort_order = ?,
                    updated_at = NOW()
                WHERE id = ?
                LIMIT 1
            ");

            $update->execute([
                $title,
                $filePath,
                $thumbnailPath,
                $caption,
                $platformHint,
                $isActive,
                $sortOrder,
                $materialId
            ]);

            redirect(publicUrl('admin-materials.php?updated=1'));
        }
    }
}

$fileUrl = materialFileUrl($material['file_path']);
$thumbnailUrl = materialFileUrl($material['thumbnail_path']);
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="admin-materials-page">
    <div class="container">

        <section class="admin-materials-hero">
            <div>
                <span class="admin-materials-kicker">Admin Materials</span>

                <h1>Edit Promotional Material</h1>

                <p>
                    Update the title, caption, platform hint, sort order, status, or replace the uploaded file.
                </p>
            </div>

            <a href="<?= safe(publicUrl('admin-materials.php')) ?>" class="admin-materials-back">
                ← Back to Materials
            </a>
        </section>

        <?php if ($error): ?>
            <div class="alert error"><?= safe($error) ?></div>
        <?php endif; ?>

        <section class="admin-material-card upload-card" style="margin-top:24px;">

            <h2><?= safe($material['title']) ?></h2>

            <div class="material-item" style="margin-bottom:20px;">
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
                    <h3>Current File</h3>
                    <div class="material-meta">
                        <span><?= safe(ucfirst($material['material_type'])) ?></span>
                        <span><?= ((int)$material['is_active'] === 1) ? 'Active' : 'Inactive' ?></span>
                    </div>

                    <a href="<?= safe($fileUrl) ?>" target="_blank" rel="noopener" class="view-materials-btn">
                        Open Current File
                    </a>
                </div>
            </div>

            <form method="post" enctype="multipart/form-data" class="material-form">

                <div class="form-group">
                    <label>Title</label>
                    <input
                        type="text"
                        name="title"
                        class="form-control"
                        value="<?= safe($material['title']) ?>"
                        required
                    >
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Material Type</label>
                        <input
                            type="text"
                            class="form-control"
                            value="<?= safe(ucfirst($material['material_type'])) ?>"
                            disabled
                        >
                        <small>Material type cannot be changed. Create a new material if needed.</small>
                    </div>

                    <div class="form-group">
                        <label>Platform Hint</label>
                        <input
                            type="text"
                            name="platform_hint"
                            class="form-control"
                            value="<?= safe($material['platform_hint'] ?? 'General') ?>"
                        >
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Replace Main File</label>
                        <input
                            type="file"
                            name="material_file"
                            class="form-control"
                            accept="<?= $material['material_type'] === 'image' ? 'image/png,image/jpeg,image/webp' : 'video/mp4,video/webm,video/quicktime' ?>"
                        >
                        <small>Leave empty to keep current file.</small>
                    </div>

                    <?php if ($material['material_type'] === 'video'): ?>
                        <div class="form-group">
                            <label>Replace Video Thumbnail</label>
                            <input
                                type="file"
                                name="thumbnail_file"
                                class="form-control"
                                accept="image/png,image/jpeg,image/webp"
                            >
                            <small>Optional thumbnail for video preview.</small>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label>Suggested Caption</label>
                    <textarea
                        name="caption"
                        class="form-control"
                        rows="5"
                        placeholder="Example: Discover remote jobs, surveys, CPA tasks & online opportunities on Jobulance.

                Join here:
                {{referral_link}}"
                    ><?= safe($material['caption'] ?? '') ?></textarea>

                    <small>
                        Use {{referral_link}} where the partner’s referral link should appear. 
                        If you leave the caption empty, the partner page will use the default Jobulance caption.
                    </small>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Sort Order</label>
                        <input
                            type="number"
                            name="sort_order"
                            class="form-control"
                            value="<?= (int)$material['sort_order'] ?>"
                        >
                    </div>

                    <div class="form-group checkbox-group">
                        <label>
                            <input type="checkbox" name="is_active" <?= ((int)$material['is_active'] === 1) ? 'checked' : '' ?>>
                            Active
                        </label>
                    </div>
                </div>

                <button type="submit" class="material-save-btn">
                    Save Changes
                </button>

            </form>

        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>