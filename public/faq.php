<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pageTitle = 'Frequently Asked Questions';
$extraCss = [];

$pdo = getJobulanceDB();

$faqCategories = [];
$uncategorizedFaqs = [];

try {
    $stmt = $pdo->query("
        SELECT id, name, slug, description, sort_order
        FROM faq_categories
        WHERE is_active = 1
        ORDER BY sort_order ASC, name ASC
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $category) {
        $faqCategories[(int)$category['id']] = [
            'id' => (int)$category['id'],
            'name' => $category['name'],
            'slug' => $category['slug'],
            'description' => $category['description'],
            'sort_order' => (int)$category['sort_order'],
            'faqs' => []
        ];
    }
} catch (Throwable $e) {
    error_log('FAQ categories fetch error: ' . $e->getMessage());
}

try {
    $stmt = $pdo->query("
        SELECT id, category_id, question, answer, sort_order, is_featured
        FROM faqs
        WHERE is_active = 1
        ORDER BY sort_order ASC, id ASC
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $faq) {
        $categoryId = (int)($faq['category_id'] ?? 0);

        $faqItem = [
            'id' => (int)$faq['id'],
            'category_id' => $categoryId,
            'question' => $faq['question'],
            'answer' => $faq['answer'],
            'sort_order' => (int)$faq['sort_order'],
            'is_featured' => (int)$faq['is_featured']
        ];

        if ($categoryId > 0 && isset($faqCategories[$categoryId])) {
            $faqCategories[$categoryId]['faqs'][] = $faqItem;
        } else {
            $uncategorizedFaqs[] = $faqItem;
        }
    }
} catch (Throwable $e) {
    error_log('FAQs fetch error: ' . $e->getMessage());
}

$faqCategories = array_filter($faqCategories, function ($category) {
    return !empty($category['faqs']);
});

$hasFaqs = !empty($faqCategories) || !empty($uncategorizedFaqs);

function faqAnswerToHtml(string $answer): string
{
    $answer = trim($answer);

    if ($answer === '') {
        return '<p>No answer available yet.</p>';
    }

    $paragraphs = preg_split("/\n\s*\n/", $answer);
    $html = '';

    foreach ($paragraphs as $paragraph) {
        $paragraph = trim($paragraph);

        if ($paragraph === '') {
            continue;
        }

        $lines = preg_split("/\n/", $paragraph);
        $cleanLines = array_map('trim', $lines);

        $looksLikeList = count($cleanLines) > 1;

        foreach ($cleanLines as $line) {
            if ($line === '') {
                continue;
            }

            if (!preg_match('/^[-*•]\s+/', $line)) {
                $looksLikeList = false;
                break;
            }
        }

        if ($looksLikeList) {
            $html .= '<ul>';

            foreach ($cleanLines as $line) {
                $line = preg_replace('/^[-*•]\s+/', '', $line);
                $html .= '<li>' . safe($line) . '</li>';
            }

            $html .= '</ul>';
        } else {
            $html .= '<p>' . nl2br(safe($paragraph)) . '</p>';
        }
    }

    return $html !== '' ? $html : '<p>' . safe($answer) . '</p>';
}
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .faq-page{
        padding:42px 0 70px;
        background:linear-gradient(180deg,#f8fbff 0%,#ffffff 100%);
    }

    .faq-hero{
        max-width:980px;
        margin:0 auto 24px;
        padding:34px;
        border-radius:30px;
        background:
            radial-gradient(circle at 10% 0%, rgba(30,102,245,.14), transparent 30%),
            radial-gradient(circle at 90% 10%, rgba(231,76,60,.10), transparent 32%),
            #ffffff;
        border:1px solid rgba(191,219,254,.9);
        box-shadow:0 20px 55px rgba(15,23,42,.07);
        text-align:center;
    }

    .faq-kicker{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        padding:8px 14px;
        border-radius:999px;
        background:rgba(30,102,245,.10);
        color:#1E66F5;
        font-size:.8rem;
        font-weight:950;
        text-transform:uppercase;
        letter-spacing:.04em;
        margin-bottom:14px;
    }

    .faq-hero h1{
        margin:0 0 12px;
        color:#0f172a;
        font-size:clamp(2rem,4vw,3.35rem);
        line-height:1.05;
        letter-spacing:-.055em;
        font-weight:1000;
    }

    .faq-hero p{
        max-width:720px;
        margin:0 auto;
        color:#526784;
        line-height:1.75;
        font-size:1.05rem;
    }

    .faq-search-wrap{
        max-width:980px;
        margin:0 auto 18px;
        background:#ffffff;
        border:1px solid rgba(191,219,254,.9);
        border-radius:24px;
        padding:16px;
        box-shadow:0 14px 36px rgba(15,23,42,.05);
    }

    .faq-search-input{
        width:100%;
        box-sizing:border-box;
        border:1px solid #dbeafe;
        background:#f8fbff;
        color:#0f172a;
        border-radius:18px;
        padding:15px 16px;
        font:inherit;
        outline:none;
    }

    .faq-search-input:focus{
        border-color:rgba(30,102,245,.45);
        box-shadow:0 0 0 4px rgba(30,102,245,.08);
    }

    .faq-shell{
        max-width:980px;
        margin:0 auto;
        display:grid;
        gap:18px;
    }

    .faq-section{
        background:#ffffff;
        border:1px solid rgba(191,219,254,.88);
        border-radius:26px;
        padding:24px;
        box-shadow:0 14px 36px rgba(15,23,42,.05);
    }

    .faq-section h2{
        margin:0 0 8px;
        color:#0f172a;
        font-size:1.35rem;
        letter-spacing:-.035em;
    }

    .faq-section-description{
        margin:0 0 16px;
        color:#64748b;
        line-height:1.65;
    }

    .faq-list{
        display:grid;
        gap:10px;
    }

    .faq-item{
        border:1px solid #dbeafe;
        border-radius:18px;
        background:#f8fbff;
        overflow:hidden;
    }

    .faq-item summary{
        cursor:pointer;
        list-style:none;
        padding:16px 18px;
        color:#0f172a;
        font-weight:950;
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:14px;
    }

    .faq-item summary::-webkit-details-marker{
        display:none;
    }

    .faq-item summary::after{
        content:"+";
        width:28px;
        height:28px;
        min-width:28px;
        display:grid;
        place-items:center;
        border-radius:999px;
        background:rgba(30,102,245,.10);
        color:#1E66F5;
        font-weight:1000;
    }

    .faq-item[open] summary::after{
        content:"−";
        background:#1E66F5;
        color:#ffffff;
    }

    .faq-question-row{
        display:flex;
        align-items:center;
        gap:8px;
    }

    .featured-dot{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        width:24px;
        height:24px;
        min-width:24px;
        border-radius:999px;
        background:rgba(245,158,11,.15);
        color:#92400e;
        font-size:.8rem;
    }

    .faq-answer{
        padding:0 18px 18px;
        color:#526784;
        line-height:1.75;
    }

    .faq-answer p{
        margin:0 0 10px;
    }

    .faq-answer p:last-child{
        margin-bottom:0;
    }

    .faq-answer ul{
        margin:8px 0 10px 18px;
        padding:0;
    }

    .faq-answer li{
        margin:4px 0;
    }

    .faq-empty{
        max-width:980px;
        margin:0 auto;
        padding:24px;
        border-radius:26px;
        background:#ffffff;
        border:1px dashed #dbeafe;
        color:#64748b;
        line-height:1.7;
        font-weight:800;
        text-align:center;
    }

    .faq-no-results{
        display:none;
        max-width:980px;
        margin:0 auto 18px;
        padding:20px;
        border-radius:22px;
        background:#fff7ed;
        border:1px solid rgba(231,76,60,.18);
        color:#7c2d12;
        line-height:1.65;
        font-weight:850;
        text-align:center;
    }

    .faq-cta{
        margin-top:8px;
        padding:24px;
        border-radius:26px;
        background:linear-gradient(135deg,rgba(30,102,245,.08),rgba(231,76,60,.05));
        border:1px solid rgba(30,102,245,.14);
        text-align:center;
    }

    .faq-cta h2{
        margin:0 0 8px;
        color:#0f172a;
        letter-spacing:-.035em;
    }

    .faq-cta p{
        margin:0 auto 18px;
        max-width:680px;
        color:#526784;
        line-height:1.7;
    }

    .faq-cta-actions{
        display:flex;
        justify-content:center;
        flex-wrap:wrap;
        gap:10px;
    }

    .faq-btn{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        padding:12px 18px;
        border-radius:999px;
        text-decoration:none;
        font-weight:950;
        background:#1E66F5;
        color:#ffffff;
    }

    .faq-btn.secondary{
        background:#ffffff;
        color:#1E66F5;
        border:1px solid #dbeafe;
    }

    @media(max-width:640px){
        .faq-page{
            padding:24px 0 50px;
        }

        .faq-hero,
        .faq-section,
        .faq-search-wrap,
        .faq-cta{
            padding:22px;
            border-radius:24px;
        }

        .faq-item summary{
            align-items:flex-start;
        }

        .faq-cta-actions{
            display:grid;
        }

        .faq-btn{
            width:100%;
        }
    }
</style>

<main class="faq-page">
    <div class="container">

        <section class="faq-hero">
            <span class="faq-kicker">Help Center</span>
            <h1>Frequently Asked Questions</h1>
            <p>
                Find clear answers about Jobulance jobs, surveys, CPA offers, Pro membership, partnership rewards,
                withdrawals, CV tools, account security, and platform rules.
            </p>
        </section>

        <?php if ($hasFaqs): ?>
            <div class="faq-search-wrap">
                <input
                    type="search"
                    class="faq-search-input"
                    id="faqSearchInput"
                    placeholder="Search FAQ questions and answers..."
                    autocomplete="off"
                >
            </div>
        <?php endif; ?>

        <div class="faq-no-results" id="faqNoResults">
            No FAQ matched your search. Try another keyword or contact support.
        </div>

        <?php if (!$hasFaqs): ?>
            <div class="faq-empty">
                No FAQs are available yet. Please check back soon or contact support.
            </div>
        <?php else: ?>

            <div class="faq-shell" id="faqShell">

                <?php foreach ($faqCategories as $category): ?>
                    <section class="faq-section" data-faq-section>
                        <h2><?= safe($category['name']) ?></h2>

                        <?php if (!empty($category['description'])): ?>
                            <p class="faq-section-description">
                                <?= safe($category['description']) ?>
                            </p>
                        <?php endif; ?>

                        <div class="faq-list">
                            <?php foreach ($category['faqs'] as $index => $faq): ?>
                                <details
                                    class="faq-item"
                                    data-faq-item
                                    data-search="<?= safe(strtolower($faq['question'] . ' ' . $faq['answer'] . ' ' . $category['name'])) ?>"
                                    <?= $index === 0 ? 'open' : '' ?>
                                >
                                    <summary>
                                        <span class="faq-question-row">
                                            <?php if ((int)$faq['is_featured'] === 1): ?>
                                                <span class="featured-dot" title="Featured">★</span>
                                            <?php endif; ?>

                                            <span><?= safe($faq['question']) ?></span>
                                        </span>
                                    </summary>

                                    <div class="faq-answer">
                                        <?= faqAnswerToHtml((string)$faq['answer']) ?>
                                    </div>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>

                <?php if ($uncategorizedFaqs): ?>
                    <section class="faq-section" data-faq-section>
                        <h2>Other Questions</h2>

                        <div class="faq-list">
                            <?php foreach ($uncategorizedFaqs as $index => $faq): ?>
                                <details
                                    class="faq-item"
                                    data-faq-item
                                    data-search="<?= safe(strtolower($faq['question'] . ' ' . $faq['answer'] . ' Other Questions')) ?>"
                                    <?= $index === 0 ? 'open' : '' ?>
                                >
                                    <summary>
                                        <span class="faq-question-row">
                                            <?php if ((int)$faq['is_featured'] === 1): ?>
                                                <span class="featured-dot" title="Featured">★</span>
                                            <?php endif; ?>

                                            <span><?= safe($faq['question']) ?></span>
                                        </span>
                                    </summary>

                                    <div class="faq-answer">
                                        <?= faqAnswerToHtml((string)$faq['answer']) ?>
                                    </div>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <section class="faq-cta">
                    <h2>Still need help?</h2>
                    <p>
                        Jobulance is growing. More help articles and an AI support assistant may be added later to answer
                        questions faster using this official FAQ as a guide.
                    </p>

                    <div class="faq-cta-actions">
                        <a href="<?= safe(publicUrl('contact.php')) ?>" class="faq-btn">Contact Support</a>

                        <?php if (isLoggedIn()): ?>
                            <a href="<?= safe(publicUrl('dashboard.php')) ?>" class="faq-btn secondary">Go to Dashboard</a>
                        <?php else: ?>
                            <a href="<?= safe(publicUrl('login.php')) ?>" class="faq-btn secondary">Login</a>
                        <?php endif; ?>

                        <a href="<?= safe(publicUrl('terms.php')) ?>" class="faq-btn secondary">Terms</a>
                    </div>
                </section>

            </div>

        <?php endif; ?>

    </div>
</main>

<?php if ($hasFaqs): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('faqSearchInput');
    const noResults = document.getElementById('faqNoResults');
    const sections = Array.from(document.querySelectorAll('[data-faq-section]'));
    const items = Array.from(document.querySelectorAll('[data-faq-item]'));

    if (!searchInput || !items.length) {
        return;
    }

    searchInput.addEventListener('input', function () {
        const query = searchInput.value.trim().toLowerCase();
        let visibleItems = 0;

        items.forEach(function (item) {
            const haystack = item.getAttribute('data-search') || '';
            const matched = query === '' || haystack.includes(query);

            item.style.display = matched ? '' : 'none';

            if (matched) {
                visibleItems++;

                if (query !== '') {
                    item.setAttribute('open', 'open');
                }
            }
        });

        sections.forEach(function (section) {
            const visibleInSection = Array.from(section.querySelectorAll('[data-faq-item]')).some(function (item) {
                return item.style.display !== 'none';
            });

            section.style.display = visibleInSection ? '' : 'none';
        });

        if (noResults) {
            noResults.style.display = visibleItems === 0 ? 'block' : 'none';
        }
    });
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
