<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pageTitle = 'Remote Jobs, Surveys, CPA & Partnership Rewards';
$extraCss = ['assets/css/home.css'];

$pdo = getJobulanceDB();
$user = currentUser();
$isLoggedIn = isLoggedIn();

$registerUrl = publicUrl('register.php');

function homeTarget(string $path, bool $isLoggedIn): string
{
    return $isLoggedIn ? publicUrl($path) : publicUrl('register.php');
}

function shortHomeText(?string $text, int $limit = 92): string
{
    $text = trim((string)$text);

    if ($text === '') {
        return '';
    }

    return mb_strimwidth($text, 0, $limit, '...');
}

$liveOpportunities = [];

/*
|--------------------------------------------------------------------------
| Live Opportunity Strip
|--------------------------------------------------------------------------
| We try to pull real latest items from jobs, surveys and CPA offers.
| If any table/column differs during rebuild, the fallback cards still show.
*/
try {
    $stmt = $pdo->query("
        SELECT *
        FROM jobs
        ORDER BY created_at DESC
        LIMIT 5
    ");

    foreach ($stmt->fetchAll() as $job) {
        $liveOpportunities[] = [
            'type' => 'job',
            'label' => 'Remote Job',
            'title' => $job['title'] ?? 'Remote Opportunity',
            'meta' => trim(($job['company'] ?? $job['company_name'] ?? 'Remote employer') . ' • ' . ($job['country'] ?? 'Global')),
            'reward' => $job['salary'] ?? $job['salary_range'] ?? 'Remote work',
            'href' => homeTarget('jobs.php', $isLoggedIn)
        ];
    }
} catch (Throwable $e) {
    error_log('Home jobs strip error: ' . $e->getMessage());
}

try {
    $stmt = $pdo->query("
        SELECT *
        FROM surveys
        WHERE is_active = 1
        AND (expires_at IS NULL OR expires_at > NOW())
        ORDER BY created_at DESC
        LIMIT 5
    ");

    foreach ($stmt->fetchAll() as $survey) {
        $liveOpportunities[] = [
            'type' => 'survey',
            'label' => 'Paid Survey',
            'title' => $survey['title'] ?? 'Survey Task',
            'meta' => trim(($survey['provider'] ?? 'Survey provider') . ' • ' . ($survey['country_group'] ?? 'Global')),
            'reward' => $survey['reward_text'] ?? 'Provider reward',
            'href' => homeTarget('surveys.php', $isLoggedIn)
        ];
    }
} catch (Throwable $e) {
    error_log('Home surveys strip error: ' . $e->getMessage());
}

try {
    $stmt = $pdo->query("
        SELECT *
        FROM cpa_offers
        WHERE is_active = 1
        AND is_tutorial = 0
        AND (expires_at IS NULL OR expires_at > NOW())
        ORDER BY created_at DESC
        LIMIT 5
    ");

    foreach ($stmt->fetchAll() as $offer) {
        $liveOpportunities[] = [
            'type' => 'cpa',
            'label' => 'CPA Task',
            'title' => $offer['title'] ?? 'CPA Opportunity',
            'meta' => trim(($offer['provider'] ?? 'CPA provider') . ' • ' . ($offer['country_group'] ?? 'Global')),
            'reward' => $offer['payout_text'] ?? 'Offer reward',
            'href' => homeTarget('cpa.php', $isLoggedIn)
        ];
    }
} catch (Throwable $e) {
    error_log('Home CPA strip error: ' . $e->getMessage());
}

if (!$liveOpportunities) {
    $liveOpportunities = [
        [
            'type' => 'job',
            'label' => 'Remote Job',
            'title' => 'Virtual Assistant',
            'meta' => 'Global • Flexible work',
            'reward' => 'Remote income path',
            'href' => homeTarget('jobs.php', $isLoggedIn)
        ],
        [
            'type' => 'survey',
            'label' => 'Paid Survey',
            'title' => 'Consumer Opinion Survey',
            'meta' => 'Provider-based task',
            'reward' => 'Reward after approval',
            'href' => homeTarget('surveys.php', $isLoggedIn)
        ],
        [
            'type' => 'cpa',
            'label' => 'CPA Task',
            'title' => 'Simple Action Offer',
            'meta' => 'Guided offer task',
            'reward' => 'Offer balance reward',
            'href' => homeTarget('cpa.php', $isLoggedIn)
        ],
        [
            'type' => 'partner',
            'label' => 'Partnership',
            'title' => 'Invite and Earn',
            'meta' => 'Pro members can activate partnership',
            'reward' => 'Referral rewards',
            'href' => homeTarget('partners.php', $isLoggedIn)
        ]
    ];
}

if (count($liveOpportunities) > 1) {
    shuffle($liveOpportunities);
}

$stripItems = array_merge($liveOpportunities, $liveOpportunities);
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main>

    <section class="home-hero">
        <div class="container home-hero-grid">

            <div class="home-hero-content reveal-on-scroll">
                <div class="home-kicker">
                    🌍 Worldwide opportunity ecosystem
                </div>

                <h1>
                    Discover <span class="blue-text">remote jobs</span>,
                    <span class="coral-text">online rewards</span> and
                    <span class="green-text">partnership growth</span> from one account.
                </h1>

                <p>
                    Jobulance connects remote jobs, provider surveys, CPA tasks and partnership rewards into one friendly platform for people who want to explore online opportunities with more clarity.
                </p>

                <div class="home-hero-actions">
                    <a href="<?= safe(publicUrl('register.php')) ?>" class="home-btn primary">
                        Create Free Account
                    </a>

                    <a href="#live-opportunities" class="home-btn secondary">
                        Explore Opportunities
                    </a>
                </div>

                <div class="home-trust-row">
                    <span>✓ Remote focused</span>
                    <span>✓ Country-aware access</span>
                    <span>✓ User’s priority check</span>
                </div>
            </div>

            <div class="hero-image-showcase reveal-on-scroll">

                <div class="hero-image-card">
                    <img
                        src="<?= safe(assetUrl('images/home-hero-person.jpg')) ?>"
                        alt="Happy Jobulance user exploring online opportunities"
                    >
                    <div class="hero-image-overlay"></div>
                </div>


            </div>

        </div>
    </section>

    <section class="home-section" id="benefits">
        <div class="container">

            <div class="home-section-head reveal-on-scroll">
                <span>Why Jobulance</span>
                <h2>A connected way to discover work, tasks and rewards online.</h2>
                <p>
                    Instead of jumping between scattered platforms, Jobulance gives users one account to explore remote jobs, surveys, CPA tasks and partnership growth.
                </p>
            </div>

            <div class="benefit-grid">

                <article class="benefit-card reveal-on-scroll">
                    <div class="benefit-icon">💼</div>
                    <h3>Remote job access</h3>
                    <p>Browse online jobs and flexible roles from different categories and locations.</p>
                </article>

                <article class="benefit-card reveal-on-scroll">
                    <div class="benefit-icon">📝</div>
                    <h3>Provider surveys</h3>
                    <p>Find survey tasks supplied by external providers and track valid completions.</p>
                </article>

                <article class="benefit-card reveal-on-scroll">
                    <div class="benefit-icon">🎯</div>
                    <h3>CPA tasks</h3>
                    <p>Explore action-based offers with clearer instructions, tracking and review flow.</p>
                </article>

                <article class="benefit-card reveal-on-scroll">
                    <div class="benefit-icon">🤝</div>
                    <h3>Partnership rewards</h3>
                    <p>Pro members can activate partnership, share referral links and earn from valid upgrades.</p>
                </article>

                <article class="benefit-card reveal-on-scroll">
                    <div class="benefit-icon">💰</div>
                    <h3>Wallet balances</h3>
                    <p>Track partnership balance and offer rewards separately for better clarity.</p>
                </article>

                <article class="benefit-card reveal-on-scroll">
                    <div class="benefit-icon">🛡️</div>
                    <h3>Trust-first journey</h3>
                    <p>Jobulance encourages safer online opportunity discovery and clearer user expectations.</p>
                </article>

            </div>

        </div>
    </section>

    <section class="home-section core-section" id="opportunities">
        <div class="container">

            <div class="home-section-head reveal-on-scroll">
                <span>Each part supports a wider journey</span>
                <h2>Four core paths. One Jobulance account.</h2>
                <p>
                    Users can start with one area and grow into others as they understand the platform better.
                </p>
            </div>

            <div class="core-grid">

                <a href="<?= safe(homeTarget('jobs.php', $isLoggedIn)) ?>" class="core-card reveal-on-scroll">
                    <img src="<?= safe(assetUrl('images/jobs-section.jpg')) ?>" alt="Remote jobs">
                    <div>
                        <span class="core-tag blue">Work opportunity</span>
                        <h3>Remote Jobs</h3>
                        <p>Find remote roles, flexible work and online job paths that match your direction.</p>
                    </div>
                </a>

                <a href="<?= safe(homeTarget('surveys.php', $isLoggedIn)) ?>" class="core-card reveal-on-scroll">
                    <img src="<?= safe(assetUrl('images/surveys-section.jpg')) ?>" alt="Paid surveys">
                    <div>
                        <span class="core-tag orange">Provider tasks</span>
                        <h3>Paid Surveys</h3>
                        <p>Access provider-based survey tasks and earn only after valid approval.</p>
                    </div>
                </a>

                <a href="<?= safe(homeTarget('cpa.php', $isLoggedIn)) ?>" class="core-card reveal-on-scroll">
                    <img src="<?= safe(assetUrl('images/cpa-section.jpg')) ?>" alt="CPA tasks">
                    <div>
                        <span class="core-tag red">Action rewards</span>
                        <h3>CPA Tasks</h3>
                        <p>Learn and participate in action-based offers with tracking and review.</p>
                    </div>
                </a>

                <a href="<?= safe(homeTarget('partners.php', $isLoggedIn)) ?>" class="core-card reveal-on-scroll">
                    <img src="<?= safe(assetUrl('images/partnership-section.jpg')) ?>" alt="Partnership rewards">
                    <div>
                        <span class="core-tag green">Referral growth</span>
                        <h3>Partnership</h3>
                        <p>Invite people, grow your downline and earn from valid Pro upgrades.</p>
                    </div>
                </a>

            </div>

        </div>
    </section>

    <section class="home-section" id="live-opportunities">
        <div class="container">

            <div class="live-showcase reveal-on-scroll">
                <div class="home-section-head">
                    <span>Live opportunity stream</span>
                    <h2>Realtime opportunities moving across Jobulance.</h2>
                    <p>
                        Jobs, surveys and CPA tasks appear as the platform grows. Guests are invited to register before accessing full details.
                    </p>
                </div>

                <div class="live-strip">
                    <div class="live-track">
                        <?php foreach ($stripItems as $item): ?>
                            <a href="<?= safe($item['href']) ?>" class="live-card <?= safe($item['type']) ?>">
                                <span><?= safe($item['label']) ?></span>
                                <h3><?= safe(shortHomeText($item['title'], 46)) ?></h3>
                                <p><?= safe(shortHomeText($item['meta'], 58)) ?></p>
                                <strong><?= safe(shortHomeText($item['reward'], 48)) ?></strong>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>

            </div>

        </div>
    </section>

    <section class="home-section">
        <div class="container how-grid">

            <div class="home-section-head left reveal-on-scroll">
                <span>How it works</span>
                <h2>Start free. Explore clearly. Upgrade when ready.</h2>
                <p>
                    Jobulance is designed to help users move step by step instead of feeling overwhelmed.
                </p>
            </div>

            <div class="steps">

                <div class="step-card reveal-on-scroll">
                    <div class="step-num">1</div>
                    <div>
                        <h3>Create your free account</h3>
                        <p>Join Jobulance and set up your basic profile and country details.</p>
                    </div>
                </div>

                <div class="step-card reveal-on-scroll">
                    <div class="step-num">2</div>
                    <div>
                        <h3>Explore opportunity paths</h3>
                        <p>Browse remote jobs, surveys, CPA tasks, and partnership education.</p>
                    </div>
                </div>

                <div class="step-card reveal-on-scroll">
                    <div class="step-num">3</div>
                    <div>
                        <h3>Unlock more access</h3>
                        <p>Upgrade when ready to apply, activate partnership and grow deeper.</p>
                    </div>
                </div>

            </div>

        </div>
    </section>

    <section class="home-section trust-section" id="trust">
        <div class="container">

            <div class="home-section-head reveal-on-scroll">
                <span>Built around trust</span>
                <h2>Opportunity should be clear, safe and realistic.</h2>
                <p>
                    Jobulance does not promise guaranteed jobs or guaranteed income. It helps users discover, track and understand online opportunities better.
                </p>
            </div>

            <div class="trust-grid">

                <article class="trust-card reveal-on-scroll">
                    <h3>No unsafe physical contact</h3>
                    <p>Users should avoid unsafe physical meetings with any job publisher or unknown person.</p>
                </article>

                <article class="trust-card reveal-on-scroll">
                    <h3>Never pay to secure a job</h3>
                    <p>Users should not pay anyone claiming to guarantee employment outside Jobulance.</p>
                </article>

                <article class="trust-card reveal-on-scroll">
                    <h3>Provider confirmation matters</h3>
                    <p>Survey and CPA rewards depend on valid task completion and provider or admin confirmation.</p>
                </article>

            </div>

            <div class="trust-actions reveal-on-scroll">
                <a href="<?= safe(publicUrl('faq.php')) ?>">Read FAQ</a>
                <a href="<?= safe(publicUrl('contact.php')) ?>">Contact Support</a>
                <a href="<?= safe(publicUrl('terms-of-service.php')) ?>">View Terms</a>
            </div>

        </div>
    </section>

    <section class="home-section">
        <div class="container">
            <div class="home-cta reveal-on-scroll">
                <div>
                    <h2>Join the Jobulance ecosystem and grow from one account.</h2>
                    <p>
                        Create your free account, explore online opportunities, and unlock more from your personal dashboard as your journey expands.
                    </p>
                </div>

                <div class="home-cta-actions">
                    <a href="<?= safe(publicUrl('register.php')) ?>" class="home-btn light">
                        Create Free Account
                    </a>

                    <a href="<?= safe(publicUrl('login.php')) ?>" class="home-btn ghost">
                        Login
                    </a>
                </div>
            </div>
        </div>
    </section>

    <section class="home-rich-footer">
        <div class="container home-footer-grid">

            <div>
                <h2>Jobulance</h2>
                <p>
                    A connected worldwide platform for online jobs, survey access, CPA opportunities, CV tools and partnership rewards.
                </p>
            </div>

            <div>
                <h3>Explore</h3>
                <a href="#benefits">Benefits</a>
                <a href="#opportunities">Opportunities</a>
                <a href="#live-opportunities">Live Opportunities</a>
                <a href="<?= safe(publicUrl('partnership-guide.php')) ?>">Partnership Guide</a>
                <a href="<?= safe(publicUrl('login.php')) ?>">Login</a>
            </div>

            <div>
                <h3>Legal</h3>
                <a href="<?= safe(publicUrl('privacy-policy.php')) ?>">Privacy Policy</a>
                <a href="<?= safe(publicUrl('terms-of-service.php')) ?>">Terms of Service</a>
                <a href="<?= safe(publicUrl('cookies-policy.php')) ?>">Cookies Policy</a>
            </div>

        </div>

        <div class="container home-legal-warning">
            Users should avoid unsafe physical contact with any job publisher and should never pay anyone to secure a job. Any such action is at their own risk.
        </div>
    </section>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const revealItems = document.querySelectorAll('.reveal-on-scroll');

    if (!('IntersectionObserver' in window)) {
        revealItems.forEach(function (item) {
            item.classList.add('revealed');
        });
        return;
    }

    const observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add('revealed');
                observer.unobserve(entry.target);
            }
        });
    }, {
        threshold: 0.14
    });

    revealItems.forEach(function (item) {
        observer.observe(item);
    });
});
</script>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>