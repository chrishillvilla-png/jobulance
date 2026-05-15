<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pageTitle = 'Cookies Policy';
$extraCss = [];
?>

<?php require_once __DIR__ . '/../app/includes/header.php'; ?>

<style>
    .legal-page{
        padding:42px 0 70px;
        background:linear-gradient(180deg,#f8fbff 0%,#ffffff 100%);
    }

    .legal-shell{
        max-width:920px;
        margin:0 auto;
        background:#ffffff;
        border:1px solid rgba(191,219,254,.9);
        border-radius:30px;
        padding:34px;
        box-shadow:0 20px 55px rgba(15,23,42,.07);
    }

    .legal-kicker{
        display:inline-flex;
        align-items:center;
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

    .legal-shell h1{
        margin:0 0 10px;
        color:#0f172a;
        font-size:clamp(2rem,4vw,3.2rem);
        line-height:1.05;
        letter-spacing:-.05em;
    }

    .legal-updated{
        margin:0 0 28px;
        color:#64748b;
        font-weight:800;
    }

    .legal-section{
        margin-top:28px;
        padding-top:24px;
        border-top:1px solid #e5eefc;
    }

    .legal-section h2{
        margin:0 0 12px;
        color:#0f172a;
        font-size:1.35rem;
        letter-spacing:-.03em;
    }

    .legal-section p,
    .legal-section li{
        color:#526784;
        line-height:1.75;
        font-size:1rem;
    }

    .legal-section ul{
        margin:10px 0 0 20px;
        padding:0;
    }

    .legal-note{
        margin-top:26px;
        padding:16px;
        border-radius:20px;
        background:#f8fbff;
        border:1px solid #dbeafe;
        color:#526784;
        line-height:1.65;
        font-weight:750;
    }

    .legal-links{
        display:flex;
        flex-wrap:wrap;
        gap:10px;
        margin-top:28px;
    }

    .legal-links a{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        padding:11px 16px;
        border-radius:999px;
        background:#1E66F5;
        color:#ffffff;
        text-decoration:none;
        font-weight:950;
    }

    .legal-links a.secondary{
        background:#f8fbff;
        color:#1E66F5;
        border:1px solid #dbeafe;
    }

    @media(max-width:640px){
        .legal-page{
            padding:24px 0 50px;
        }

        .legal-shell{
            padding:24px;
            border-radius:24px;
        }

        .legal-links a{
            width:100%;
        }
    }
</style>

<main class="legal-page">
    <div class="container">
        <article class="legal-shell">
            <span class="legal-kicker">Legal</span>

            <h1>Cookies Policy</h1>
            <p class="legal-updated">Last updated: <?= date('F j, Y') ?></p>

            <p>
                This Cookies Policy explains how Jobulance uses cookies and similar technologies to keep the platform
                working, improve user experience, support referrals, protect accounts, and understand platform activity.
            </p>

            <div class="legal-section">
                <h2>1. What cookies are</h2>
                <p>
                    Cookies are small text files stored on your device when you visit a website. They help websites
                    remember information about your visit, such as login sessions, preferences, referral links,
                    and basic activity.
                </p>
            </div>

            <div class="legal-section">
                <h2>2. How Jobulance uses cookies</h2>
                <p>Jobulance may use cookies for:</p>
                <ul>
                    <li>Login sessions and account authentication.</li>
                    <li>Security, fraud prevention, and abuse detection.</li>
                    <li>Remembering referral links before registration.</li>
                    <li>Keeping user preferences and platform settings.</li>
                    <li>Measuring traffic, usage patterns, and platform performance.</li>
                    <li>Improving jobs, surveys, CPA offers, partnership tools, and user experience.</li>
                </ul>
            </div>

            <div class="legal-section">
                <h2>3. Essential cookies</h2>
                <p>
                    Essential cookies are required for Jobulance to work properly. These may include login session cookies,
                    security cookies, CSRF/session protection cookies, and cookies needed for account access. If you block
                    essential cookies, some parts of Jobulance may not work.
                </p>
            </div>

            <div class="legal-section">
                <h2>4. Referral cookies</h2>
                <p>
                    Jobulance may use referral cookies to remember the referral link a visitor used before registration.
                    If a visitor later uses another referral link before signing up, the latest referral may take priority
                    for attribution. This helps assign referral credit correctly.
                </p>
            </div>

            <div class="legal-section">
                <h2>5. Analytics and performance cookies</h2>
                <p>
                    Jobulance may use analytics or performance tools to understand how users interact with the platform,
                    which pages are visited, what features are used, and how the website performs. This helps improve
                    design, speed, stability, and content.
                </p>
            </div>

            <div class="legal-section">
                <h2>6. Third-party cookies</h2>
                <p>
                    Some third-party services may set cookies or similar technologies when you interact with payments,
                    embedded content, analytics, external job links, survey providers, CPA providers, or other external
                    services. These third parties may have their own privacy and cookie policies.
                </p>
            </div>

            <div class="legal-section">
                <h2>7. Managing cookies</h2>
                <p>
                    You can manage or delete cookies through your browser settings. Most browsers allow you to block,
                    delete, or limit cookies. However, blocking some cookies may affect login, referral tracking,
                    platform security, and normal website functionality.
                </p>
            </div>

            <div class="legal-section">
                <h2>8. Changes to this policy</h2>
                <p>
                    We may update this Cookies Policy as Jobulance grows or as our tools and services change. The latest
                    version will be posted on this page.
                </p>
            </div>

            <div class="legal-section">
                <h2>9. Contact</h2>
                <p>
                    For questions about cookies or privacy, please contact Jobulance support through the contact option
                    provided on the website.
                </p>
            </div>

            <div class="legal-note">
                This page is a practical cookies policy template and should be reviewed by a qualified legal professional before final public launch.
            </div>

            <div class="legal-links">
                <a href="<?= safe(publicUrl('privacy-policy.php')) ?>">Privacy Policy</a>
                <a href="<?= safe(publicUrl('terms-of-service.php')) ?>" class="secondary">Terms of Service</a>
                <a href="<?= safe(publicUrl('index.php')) ?>" class="secondary">Back Home</a>
            </div>
        </article>
    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
