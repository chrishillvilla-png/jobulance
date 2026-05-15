<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pageTitle = 'CPA Marketing Guide';
$extraCss = ['assets/css/cpa-guide.css'];
?>
<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="cpa-guide-page">
    <div class="container">

        <section class="cpa-guide-hero">
            <div>
                <span class="cpa-guide-kicker">CPA Orientation</span>

                <h1>Learn how CPA marketing works before opening offers</h1>

                <p>
                    CPA means Cost Per Action. You earn when a valid action is completed, such as a signup, app install, survey registration, or lead form submission.
                </p>

                <div class="cpa-guide-actions">
                    <a href="cpa.php" class="cpa-guide-btn">
                        View CPA Offers
                    </a>

                    <a href="dashboard.php" class="cpa-guide-btn secondary">
                        Go to Dashboard
                    </a>
                </div>
            </div>

            <div class="cpa-guide-card">
                <span>Beginner First</span>
                <strong>Learn → Promote → Earn</strong>
                <small>Understand rules before participating</small>
            </div>
        </section>

        <section class="video-card">
            <div class="video-box">
                <iframe
                    src="https://www.youtube.com/embed/ZMZcwwhlfQU"
                    title="CPA Marketing Orientation"
                    frameborder="0"
                    allowfullscreen
                ></iframe>
            </div>

            <p>
                You can replace this video later with your own CPA orientation video from YouTube.
            </p>
        </section>

        <section class="guide-grid">

            <div class="guide-card">
                <h2>What is CPA marketing?</h2>
                <p>
                    CPA marketing is an action-based earning model. Instead of selling a product directly, you promote an offer and earn when someone completes the required action.
                </p>
            </div>

            <div class="guide-card">
                <h2>Common CPA actions</h2>
                <p>
                    Examples include email signup, app install, account registration, survey registration, quote request, trial signup, or form submission.
                </p>
            </div>

            <div class="guide-card">
                <h2>How to participate safely</h2>
                <p>
                    Read the offer rules carefully. Promote only to real interested people. Do not use fake information, bots, VPN abuse, or spammy traffic.
                </p>
            </div>

            <div class="guide-card">
                <h2>Why offers get rejected</h2>
                <p>
                    CPA leads may be rejected if the traffic is fake, users are not eligible, the wrong country is used, or the action does not meet the provider’s rules.
                </p>
            </div>

        </section>

        <section class="mistakes-card">
            <h2>Important mistakes to avoid</h2>

            <div class="mistakes-list">
                <div>❌ Do not submit fake leads yourself.</div>
                <div>❌ Do not spam links in random groups.</div>
                <div>❌ Do not promise people money unless the offer allows incentives.</div>
                <div>❌ Do not use VPN to fake country eligibility.</div>
                <div>✅ Always read the offer instructions before promoting.</div>
            </div>
        </section>

        <section class="final-cta-card">
            <h2>Ready to explore CPA offers?</h2>
            <p>
                Start slowly. Choose beginner-friendly offers, read the instructions, and focus on honest promotion.
            </p>

            <a href="cpa.php" class="cpa-guide-btn">
                Open CPA Offers
            </a>
        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>