<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pageTitle = 'Partnership Guide';
$extraCss = ['assets/css/partnership-guide.css'];

$user = currentUser();
$isLoggedIn = isLoggedIn();

$proStatus = $user ? proExpiryStatus($user) : [
    'is_active' => false,
    'is_expired' => false,
    'days_left' => null,
    'expires_at' => null
];

$isPro = $user && (userHasActivePro($user) || !empty($proStatus['is_active']));

$isPartner = $user && (
    ($user['partner_status'] ?? 'not_partner') === 'active'
    || (int)($user['partnership_activated'] ?? 0) === 1
);
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<main class="partnership-guide-page">
    <div class="container">

        <section class="partnership-guide-hero">
            <div>
                <span class="guide-kicker">Jobulance Partnership Guide</span>

                <h1>Earn by helping others discover Jobulance.</h1>

                <p>
                    Jobulance Partnership allows active Pro members to invite job seekers, online earners,
                    and remote workers to the platform. When your referrals upgrade to Pro,
                    you earn partnership commission.
                </p>

                <div class="guide-actions">
                    <?php if (!$isLoggedIn): ?>

                        <a href="<?= safe(publicUrl('register.php')) ?>" class="guide-primary-btn">
                            Create Account
                        </a>

                        <a href="<?= safe(publicUrl('login.php')) ?>" class="guide-secondary-btn">
                            Login
                        </a>

                    <?php elseif ($isPartner): ?>

                        <a href="<?= safe(publicUrl('partners.php')) ?>" class="guide-primary-btn">
                            Open Partner Dashboard
                        </a>

                        <a href="<?= safe(publicUrl('materials.php')) ?>" class="guide-secondary-btn">
                            Promo Materials
                        </a>

                    <?php elseif ($isPro): ?>

                        <a href="<?= safe(publicUrl('partners.php#activate-partnership')) ?>" class="guide-primary-btn">
                            Activate Partnership
                        </a>

                        <a href="<?= safe(publicUrl('partners.php')) ?>" class="guide-secondary-btn">
                            View Partnership Page
                        </a>

                    <?php elseif (!empty($proStatus['is_expired'])): ?>

                        <a href="<?= safe(publicUrl('pay.php')) ?>" class="guide-primary-btn js-pro-modal" data-pro-modal>
                            Renew Pro
                        </a>

                        <a href="<?= safe(publicUrl('partners.php')) ?>" class="guide-secondary-btn">
                            View Partnership Page
                        </a>

                    <?php else: ?>

                        <a href="<?= safe(publicUrl('pay.php')) ?>" class="guide-primary-btn js-pro-modal" data-pro-modal>
                            Upgrade to Pro
                        </a>

                        <a href="<?= safe(publicUrl('partners.php')) ?>" class="guide-secondary-btn">
                            View Partnership Page
                        </a>

                    <?php endif; ?>
                </div>
            </div>

            <div class="guide-summary-card">
                <span>Commission Model</span>

                <div>
                    <strong>50%</strong>
                    <small>First Pro payment</small>
                </div>

                <div>
                    <strong>20%</strong>
                    <small>Future renewals</small>
                </div>

                <p>Commission is credited to your Partnership Balance after valid payment confirmation.</p>
            </div>
        </section>

        <?php if ($isLoggedIn && !empty($proStatus['is_expired']) && !$isPro): ?>
            <div class="alert error">
                Your Pro access has expired. Renew Pro to activate partnership or continue using Pro-only partnership tools.
            </div>
        <?php endif; ?>

        <section class="guide-video-card">
            <div class="video-placeholder">
                <div>
                    <span>▶</span>
                    <strong>Partnership Orientation Video</strong>
                    <small>
                        Add your video embed here later. For now, this section explains how partnership works.
                    </small>
                </div>
            </div>

            <div class="video-text">
                <h2>What is Jobulance Partnership?</h2>

                <p>
                    Partnership is Jobulance’s referral earning system. You share your unique referral link
                    or promotional materials throuhg social media platforms (whatsapp, Facebook, etc). When people register through your link and later upgrade to Pro,
                    Jobulance rewards you from that Pro payment 50% of the first payment & 20% subsequently.
                </p>

                <p>
                    This is different from CPA or survey rewards. CPA and survey rewards are task-based.
                    Partnership rewards come from helping Jobulance grow through genuine referrals.
                </p>
            </div>
        </section>

        <section class="guide-grid">

            <article class="guide-card">
                <span>01</span>
                <h3>Become an active Pro member</h3>
                <p>
                    Partnership activation is available to active Pro members. Free users can learn how it works,
                    but they must upgrade before activating partnership.
                </p>
            </article>

            <article class="guide-card">
                <span>02</span>
                <h3>Activate partnership</h3>
                <p>
                    After becoming Pro, open your Partner Dashboard and activate partnership. This unlocks
                    your referral link, downline tracking, and promotional tools.
                </p>
            </article>

            <article class="guide-card">
                <span>03</span>
                <h3>Share your referral link</h3>
                <p>
                    Share your link with people interested in remote jobs, online tasks, paid surveys, CPA tasks,
                    and online earning opportunities.
                </p>
            </article>

            <article class="guide-card">
                <span>04</span>
                <h3>Earn when referrals upgrade</h3>
                <p>
                    You earn 50% when a referred user makes their first Pro payment, and 20% on future renewals
                    for as long as the renewal commission rule remains active.
                </p>
            </article>

        </section>

        <section class="commission-model-card">
            <div>
                <span class="guide-kicker">Commission & Currency</span>
                <h2>How partnership earnings are calculated</h2>

                <p>
                    Pro membership fees and partnership rewards may vary depending on the referred user’s country,
                    payment currency, and the confirmed Pro payment amount. Each user will only see the Pro fee
                    that applies to their own location during payment.
                </p>

                <p>
                    When your referral makes a valid Pro payment, your commission is calculated from that confirmed
                    payment, converted into your preferred payout currency where applicable, and locked into your
                    Partnership Balance.
                </p>
            </div>

            <div class="pricing-list">
                <div>
                    <span>First valid Pro payment</span>
                    <strong>50%</strong>
                </div>

                <div>
                    <span>Future valid renewals</span>
                    <strong>20%</strong>
                </div>

                <div>
                    <span>Currency handling</span>
                    <strong>Converted at payment time</strong>
                </div>

                <div>
                    <span>Wallet protection</span>
                    <strong>Credited amount stays fixed</strong>
                </div>
            </div>
        </section>

        <section class="example-card">
            <h2>Example</h2>

            <div class="example-flow">
                <div>
                    <span>Your referral pays</span>
                    <strong>Pro Fee</strong>
                    <small>Based on the referral’s country/payment region</small>
                </div>

                <div>
                    <span>Your first commission</span>
                    <strong>50%</strong>
                    <small>Of the confirmed first Pro payment</small>
                </div>

                <div>
                    <span>Future renewal commission</span>
                    <strong>20%</strong>
                    <small>Of confirmed future renewals</small>
                </div>
            </div>

            <p>
                If your payout currency is different from the referral’s payment currency, Jobulance converts the
                commission at the time of payment. Once credited, the amount stays fixed in your wallet even if
                exchange rates change later.
            </p>
        </section>

        <section class="guide-two-column">

            <div class="guide-info-card">
                <h2>What you can share</h2>

                <ul>
                    <li>Your unique referral link.</li>
                    <li>Jobulance promo images (and attached your link).</li>
                    <li>Jobulance promo videos (and attached your link).</li>
                    <li>Captions with your referral link attached.</li>
                    <li>WhatsApp, Facebook, Telegram, X, Threads, and other social posts.</li>
                </ul>

                <p>
                    You don't have to do the talk. Once they signup Jobulance have enough materials to educate them.<br>
                    Instagram, TikTok, WhatsApp Status, and Threads may not always support direct web sharing,
                    so partners can download the material, copy the caption, and post manually.
                </p>
            </div>

            <div class="guide-info-card">
                <h2>Important rules</h2>

                <ul>
                    <li>Do not spam people or groups.</li>
                    <li>Do not promise guaranteed jobs or guaranteed income.</li>
                    <li>Explain Jobulance honestly or ask them to visit jobulance.com to learn more.</li>
                    <li>Referral rewards are credited after valid payment confirmation.</li>
                    <li>Fake signups, abuse, or suspicious activity may lead to suspension.</li>
                </ul>
            </div>

        </section>

        <section class="guide-final-card">
            <h2>Ready to start?</h2>

            <p>
                Once you become Pro and activate partnership, you can access your referral link, monitor downlines,
                view commission history, and share approved promotional materials.
            </p>

            <div class="guide-actions center">
                <?php if (!$isLoggedIn): ?>

                    <a href="<?= safe(publicUrl('register.php')) ?>" class="guide-primary-btn">
                        Create Account
                    </a>

                <?php elseif ($isPartner): ?>

                    <a href="<?= safe(publicUrl('partners.php')) ?>" class="guide-primary-btn">
                        Go to Partner Dashboard
                    </a>

                    <a href="<?= safe(publicUrl('materials.php')) ?>" class="guide-secondary-btn">
                        Promo Materials
                    </a>

                <?php elseif ($isPro): ?>

                    <a href="<?= safe(publicUrl('partners.php#activate-partnership')) ?>" class="guide-primary-btn">
                        Activate Partnership
                    </a>

                <?php elseif (!empty($proStatus['is_expired'])): ?>

                    <a href="<?= safe(publicUrl('pay.php')) ?>" class="guide-primary-btn js-pro-modal" data-pro-modal>
                        Renew Pro
                    </a>

                <?php else: ?>

                    <a href="<?= safe(publicUrl('pay.php')) ?>" class="guide-primary-btn js-pro-modal" data-pro-modal>
                        Upgrade to Pro
                    </a>

                <?php endif; ?>
            </div>
        </section>

    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>