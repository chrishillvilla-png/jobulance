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

$pageTitle = 'Promotional Materials';
$extraCss = ['assets/css/materials.css'];

$userId = (int)$user['id'];

$proStatus = proExpiryStatus($user);
$isPro = userHasActivePro($user) || !empty($proStatus['is_active']);

$isPartner = ($user['partner_status'] ?? 'not_partner') === 'active'
    || ((int)($user['partnership_activated'] ?? 0) === 1);

function materialUrl($path): string
{
    $path = trim((string)$path);

    if ($path === '') {
        return '';
    }

    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }

    return publicUrl(ltrim($path, '/'));
}

function materialAbsoluteUrl($path): string
{
    $url = materialUrl($path);

    if ($url === '') {
        return '';
    }

    if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
        return $url;
    }

    return appUrl(ltrim($url, '/'));
}

function materialFileNameFromUrl(string $url, string $fallback = 'jobulance-material'): string
{
    $path = parse_url($url, PHP_URL_PATH);
    $name = basename((string)$path);

    if ($name === '' || $name === '/' || $name === '.') {
        return $fallback;
    }

    return $name;
}

function materialMimeFromUrl(string $url, string $type = ''): string
{
    $path = strtolower((string)parse_url($url, PHP_URL_PATH));
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

    return match ($extension) {
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mov' => 'video/quicktime',
        default => strtolower($type) === 'video' ? 'video/mp4' : 'image/jpeg',
    };
}

function buildMaterialCaption(string $captionTemplate, string $referralLink): string
{
    $captionTemplate = trim($captionTemplate);

    if ($captionTemplate === '') {
        $captionTemplate = "Discover remote jobs, surveys, CPA tasks & online opportunities on Jobulance.\n\nJoin here:\n{{referral_link}}";
    }

    $caption = str_replace('{{referral_link}}', $referralLink, $captionTemplate);
    $caption = trim($caption);

    if (!str_contains($caption, $referralLink)) {
        $caption .= "\n\nJoin here:\n" . $referralLink;
    }

    return $caption;
}

$referralCode = trim((string)($user['referral_code'] ?? ''));

if ($referralCode === '') {
    $referralCode = generateReferralCode($user['full_name'] ?? 'job');

    $update = $pdo->prepare("
        UPDATE users
        SET referral_code = ?
        WHERE id = ?
        LIMIT 1
    ");

    $update->execute([
        $referralCode,
        $userId
    ]);

    $user['referral_code'] = $referralCode;
}

/*
|--------------------------------------------------------------------------
| Referral Link
|--------------------------------------------------------------------------
| appUrl() should use your APP_URL config.
| On localhost it may still show localhost. On production it should become:
| https://jobulance.com/register.php?ref=CODE
|--------------------------------------------------------------------------
*/
$referralLink = appUrl('register.php?ref=' . urlencode($referralCode));

$stmt = $pdo->query("
    SELECT *
    FROM promotional_materials
    WHERE is_active = 1
    ORDER BY sort_order ASC, created_at DESC
");

$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

$defaultCaption = "Discover remote jobs, surveys, CPA tasks & online opportunities on Jobulance.\n\nJoin here:\n{{referral_link}}";
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="materials-page">
    <div class="container">

        <section class="materials-hero">
            <div>
                <span class="materials-kicker">Partner Promo Materials</span>

                <h1>Share Jobulance with your referral link</h1>

                <p>
                    Use approved Jobulance images, videos, and captions to promote your referral link.
                    Download the material, copy your caption, and post it on WhatsApp Status, Facebook,
                    Instagram, TikTok, Telegram, X, or other social platforms.
                </p>

                <div class="materials-hero-actions">
                    <a href="<?= safe(publicUrl('partners.php')) ?>" class="materials-secondary-btn">
                        Partner Dashboard
                    </a>

                    <a href="<?= safe(publicUrl('partnership-guide.php')) ?>" class="materials-secondary-btn">
                        Partnership Guide
                    </a>
                </div>
            </div>

            <div class="materials-link-card">
                <span>Your Referral Link</span>

                <div class="materials-ref-box">
                    <input type="text" id="mainReferralLink" value="<?= safe($referralLink) ?>" readonly>
                    <button type="button" data-copy-target="mainReferralLink">Copy</button>
                </div>

                <small>
                    This link is automatically inserted into captions when you copy or share materials.
                </small>
            </div>
        </section>

        <?php if (!$isPro): ?>

            <section class="materials-lock-card">
                <h2>Upgrade to Pro to use partnership materials</h2>
                <p>
                    Promotional materials are for Pro members who want to activate and grow their partnership account.
                </p>

                <a href="<?= safe(publicUrl('pay.php')) ?>" class="materials-primary-btn js-pro-modal" data-pro-modal>
                    Upgrade to Pro
                </a>
            </section>

        <?php elseif (!$isPartner): ?>

            <section class="materials-lock-card">
                <h2>Activate partnership first</h2>
                <p>
                    You are already a Pro member. Activate partnership to unlock referral materials,
                    downline tracking, and commission tools.
                </p>

                <a href="<?= safe(publicUrl('partners.php#activate-partnership')) ?>" class="materials-primary-btn">
                    Activate Partnership
                </a>
            </section>

        <?php else: ?>

            <section class="materials-info-card">
                <h2>Sharing tips</h2>

                <div class="materials-tips-grid">
                    <div>
                        <strong>Best for status posts</strong>
                        <span>Download the image/video, copy the caption, then upload manually to WhatsApp Status, Instagram, TikTok, or Facebook.</span>
                    </div>

                    <div>
                        <strong>Use honest captions</strong>
                        <span>Do not promise guaranteed jobs, guaranteed approval, or guaranteed income.</span>
                    </div>

                    <div>
                        <strong>Use the Share Material button</strong>
                        <span>On supported phones, it can open your device share menu with the material and caption.</span>
                    </div>
                </div>
            </section>

            <section class="materials-grid">

                <?php if (!$materials): ?>
                    <div class="empty-materials">
                        No promotional materials are available yet. Please check back later.
                    </div>
                <?php endif; ?>

                <?php foreach ($materials as $material): ?>
                    <?php
                        $materialId = (int)$material['id'];
                        $materialType = strtolower(trim((string)($material['material_type'] ?? 'image')));

                        $fileUrl = materialUrl($material['file_path'] ?? '');
                        $thumbnailUrl = materialUrl($material['thumbnail_path'] ?? '');

                        $shareFileUrl = $fileUrl;

                        if ($shareFileUrl !== '' && !str_starts_with($shareFileUrl, 'http://') && !str_starts_with($shareFileUrl, 'https://')) {
                            $shareFileUrl = appUrl(ltrim($shareFileUrl, '/'));
                        }

                        $captionTemplate = trim((string)($material['caption'] ?? ''));

                        if ($captionTemplate === '') {
                            $captionTemplate = $defaultCaption;
                        }

                        $caption = buildMaterialCaption($captionTemplate, $referralLink);

                        $captionId = 'caption_' . $materialId;
                        $linkId = 'link_' . $materialId;

                        $fileName = materialFileNameFromUrl($fileUrl, 'jobulance-material-' . $materialId);
                        $mimeType = materialMimeFromUrl($fileUrl, $materialType);

                        $shareText = $caption;
                    ?>

                    <article class="material-card">

                        <div class="material-preview">
                            <?php if ($materialType === 'image'): ?>

                                <img src="<?= safe($fileUrl) ?>" alt="<?= safe($material['title'] ?? 'Jobulance material') ?>">

                            <?php else: ?>

                                <?php if ($thumbnailUrl !== ''): ?>
                                    <img src="<?= safe($thumbnailUrl) ?>" alt="<?= safe($material['title'] ?? 'Jobulance video material') ?>">
                                    <span class="video-badge">▶ Video</span>
                                <?php else: ?>
                                    <video controls>
                                        <source src="<?= safe($fileUrl) ?>">
                                        Your browser does not support video preview.
                                    </video>
                                <?php endif; ?>

                            <?php endif; ?>
                        </div>

                        <div class="material-body">
                            <div class="material-title-row">
                                <div>
                                    <h2><?= safe($material['title'] ?? 'Jobulance promotional material') ?></h2>
                                    <span>
                                        <?= safe(ucfirst($materialType)) ?>
                                        •
                                        <?= safe($material['platform_hint'] ?: 'General') ?>
                                    </span>
                                </div>
                            </div>

                            <label>Caption with your referral link</label>

                            <textarea id="<?= safe($captionId) ?>" readonly><?= safe($caption) ?></textarea>

                            <input type="hidden" id="<?= safe($linkId) ?>" value="<?= safe($referralLink) ?>">

                            <div class="material-actions">
                                <button type="button" data-copy-target="<?= safe($captionId) ?>">
                                    Copy Caption
                                </button>

                                <button type="button" data-copy-target="<?= safe($linkId) ?>">
                                    Copy Link
                                </button>

                                <button
                                    type="button"
                                    class="share-material-btn"
                                    data-file-url="<?= safe($shareFileUrl) ?>"
                                    data-file-name="<?= safe($fileName) ?>"
                                    data-file-type="<?= safe($mimeType) ?>"
                                    data-caption-id="<?= safe($captionId) ?>"
                                    data-title="<?= safe($material['title'] ?? 'Jobulance material') ?>"
                                >
                                    Share Material
                                </button>

                                <a href="<?= safe($fileUrl) ?>" target="_blank" rel="noopener">
                                    Open
                                </a>

                                <a href="<?= safe($fileUrl) ?>" download>
                                    Download
                                </a>
                            </div>

                            <div class="share-buttons">
                                <a
                                    target="_blank"
                                    rel="noopener"
                                    href="https://wa.me/?text=<?= urlencode($shareText) ?>"
                                >
                                    WhatsApp Text
                                </a>

                                <a
                                    target="_blank"
                                    rel="noopener"
                                    href="https://t.me/share/url?url=<?= urlencode($referralLink) ?>&text=<?= urlencode($shareText) ?>"
                                >
                                    Telegram
                                </a>

                                <a
                                    target="_blank"
                                    rel="noopener"
                                    href="https://twitter.com/intent/tweet?text=<?= urlencode($shareText) ?>"
                                >
                                    X
                                </a>

                                <a
                                    target="_blank"
                                    rel="noopener"
                                    href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($referralLink) ?>"
                                >
                                    Facebook Link
                                </a>
                            </div>

                            <div class="manual-share-note">
                                For WhatsApp Status, Instagram, TikTok, Threads, and Facebook posts:
                                download the material, copy the caption, then upload/paste manually.
                                Direct social share buttons may share text/link only depending on the platform.
                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            </section>

        <?php endif; ?>

    </div>
</main>

<style>
    .material-actions .share-material-btn{
        border:0;
        cursor:pointer;
    }

    .material-actions .share-material-btn.not-supported{
        opacity:.75;
    }

    .manual-share-note{
        margin-top:12px;
        padding:12px 14px;
        border-radius:16px;
        background:#fff7ed;
        border:1px solid #fed7aa;
        color:#9a3412;
        font-weight:800;
        line-height:1.55;
        font-size:.9rem;
    }

    .share-status-note{
        margin-top:10px;
        padding:10px 12px;
        border-radius:14px;
        background:#eff6ff;
        border:1px solid #bfdbfe;
        color:#1e3a8a;
        font-weight:800;
        line-height:1.5;
        font-size:.88rem;
    }

    .share-status-note.error{
        background:#fef2f2;
        border-color:#fecaca;
        color:#991b1b;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    function setButtonCopied(button, text) {
        const oldText = button.textContent;
        button.textContent = text || 'Copied!';
        button.classList.add('copied');

        setTimeout(function () {
            button.textContent = oldText;
            button.classList.remove('copied');
        }, 1700);
    }

    async function copyText(value, button) {
        try {
            await navigator.clipboard.writeText(value);
            setButtonCopied(button, 'Copied!');
        } catch (error) {
            const temp = document.createElement('textarea');
            temp.value = value;
            temp.setAttribute('readonly', '');
            temp.style.position = 'fixed';
            temp.style.left = '-9999px';
            document.body.appendChild(temp);
            temp.select();

            try {
                document.execCommand('copy');
                setButtonCopied(button, 'Copied!');
            } catch (fallbackError) {
                alert('Copy failed. Please select and copy manually.');
            }

            document.body.removeChild(temp);
        }
    }

    document.querySelectorAll('[data-copy-target]').forEach(function (button) {
        button.addEventListener('click', function () {
            const targetId = button.getAttribute('data-copy-target');
            const target = document.getElementById(targetId);

            if (!target) {
                return;
            }

            const value = target.value || target.textContent || '';
            copyText(value, button);
        });
    });

    function showShareNote(button, message, isError) {
        const cardBody = button.closest('.material-body');

        if (!cardBody) {
            alert(message);
            return;
        }

        let note = cardBody.querySelector('.share-status-note');

        if (!note) {
            note = document.createElement('div');
            note.className = 'share-status-note';
            cardBody.appendChild(note);
        }

        note.textContent = message;
        note.classList.toggle('error', !!isError);

        setTimeout(function () {
            if (note && note.parentNode) {
                note.parentNode.removeChild(note);
            }
        }, 6000);
    }

    async function fileFromUrl(url, fileName, mimeType) {
        const response = await fetch(url, {
            mode: 'cors',
            credentials: 'same-origin'
        });

        if (!response.ok) {
            throw new Error('Could not load material file for sharing.');
        }

        const blob = await response.blob();

        return new File([blob], fileName || 'jobulance-material', {
            type: mimeType || blob.type || 'application/octet-stream'
        });
    }

    document.querySelectorAll('.share-material-btn').forEach(function (button) {
        button.addEventListener('click', async function () {
            const fileUrl = button.getAttribute('data-file-url') || '';
            const fileName = button.getAttribute('data-file-name') || 'jobulance-material';
            const fileType = button.getAttribute('data-file-type') || 'application/octet-stream';
            const captionId = button.getAttribute('data-caption-id') || '';
            const title = button.getAttribute('data-title') || 'Jobulance material';

            const captionEl = document.getElementById(captionId);
            const caption = captionEl ? (captionEl.value || captionEl.textContent || '') : '';

            if (!fileUrl) {
                showShareNote(button, 'Material file is not available. Please use Copy Caption or Download.', true);
                return;
            }

            if (!navigator.share) {
                await copyText(caption, button);
                showShareNote(
                    button,
                    'Your browser does not support direct material sharing. Caption copied. Please download the material and post manually.',
                    true
                );
                return;
            }

            try {
                const file = await fileFromUrl(fileUrl, fileName, fileType);

                if (navigator.canShare && navigator.canShare({ files: [file] })) {
                    await navigator.share({
                        title: title,
                        text: caption,
                        files: [file]
                    });

                    showShareNote(button, 'Share menu opened. Choose WhatsApp, Facebook, Telegram, or another app if available.', false);
                    return;
                }

                await navigator.share({
                    title: title,
                    text: caption,
                    url: fileUrl
                });

                showShareNote(button, 'Share menu opened. Some apps may share the link/caption only. For status posts, download and upload manually.', false);

            } catch (error) {
                if (error && error.name === 'AbortError') {
                    return;
                }

                await copyText(caption, button);
                showShareNote(
                    button,
                    'Could not share the material directly. Caption copied. Please download the material and post manually.',
                    true
                );
            }
        });
    });
});
</script>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>