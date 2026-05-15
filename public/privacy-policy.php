<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pageTitle = 'Privacy Policy';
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

            <h1>Privacy Policy</h1>
            <p class="legal-updated">Last updated: <?= date('F j, Y') ?></p>

            <p>
                Jobulance helps users discover remote jobs, surveys, CPA offers, partnership tools, CV features,
                and online earning opportunities. This Privacy Policy explains how we collect, use, protect,
                and manage personal information when you use Jobulance.
            </p>

            <div class="legal-section">
                <h2>1. Information we collect</h2>
                <p>We may collect the following information when you use Jobulance:</p>
                <ul>
                    <li>Account information such as name, email address, password, country, phone number, and WhatsApp number.</li>
                    <li>Profile and CV information such as professional title, skills, education, work experience, photo, and public CV settings.</li>
                    <li>Payment and payout information such as payout currency, withdrawal method, bank/payment details, transaction references, and withdrawal records.</li>
                    <li>Usage information such as saved jobs, applied jobs, job alerts, survey/CPA participation, referral activity, login activity, and platform interactions.</li>
                    <li>Technical information such as IP address, browser type, device type, pages visited, cookies, and basic analytics data.</li>
                </ul>
            </div>

            <div class="legal-section">
                <h2>2. How we use your information</h2>
                <p>We use your information to:</p>
                <ul>
                    <li>Create and manage your Jobulance account.</li>
                    <li>Show relevant jobs, surveys, CPA offers, and platform opportunities.</li>
                    <li>Process Pro membership payments, renewals, referrals, rewards, and withdrawals.</li>
                    <li>Send verification emails, password reset emails, alerts, updates, and important account notices.</li>
                    <li>Protect accounts from fraud, abuse, duplicate claims, unauthorized access, and suspicious activity.</li>
                    <li>Improve Jobulance features, performance, security, user experience, and customer support.</li>
                </ul>
            </div>

            <div class="legal-section">
                <h2>3. Country, payout, and account integrity</h2>
                <p>
                    Your selected country may be used for pricing, payout currency, reward calculations, eligibility,
                    withdrawal review, and account protection. After setup, your country may be locked to protect
                    payouts and reduce abuse. If you relocate, you may need to contact support and complete verification
                    before your country can be changed.
                </p>
            </div>

            <div class="legal-section">
                <h2>4. Payments and withdrawals</h2>
                <p>
                    Jobulance may use payment providers, payout providers, banks, mobile money providers, or other
                    financial partners to process payments and withdrawals. We may store transaction references,
                    payment status, payout status, and related records to verify payments, prevent duplicate processing,
                    resolve disputes, and comply with financial recordkeeping needs.
                </p>
            </div>

            <div class="legal-section">
                <h2>5. Referrals and partnership activity</h2>
                <p>
                    If you join Jobulance through a referral link, we may store referral information to credit the
                    correct referrer. Referral cookies may be used to remember the latest referral link used before
                    registration. Partnership balances, commissions, downline counts, and promotional activity may
                    be tracked for referral and reward management.
                </p>
            </div>

            <div class="legal-section">
                <h2>6. Sharing your information</h2>
                <p>
                    We do not sell your personal information. We may share limited information when needed with:
                </p>
                <ul>
                    <li>Payment and payout processors.</li>
                    <li>Email and hosting service providers.</li>
                    <li>Fraud prevention, security, analytics, and technical service providers.</li>
                    <li>Employers or publishers only where you make your CV/profile public or request visibility.</li>
                    <li>Authorities or legal parties if required by law, fraud investigation, or platform protection.</li>
                </ul>
            </div>

            <div class="legal-section">
                <h2>7. Public CV and profile visibility</h2>
                <p>
                    If you make your CV/profile public or use CV visibility features, selected profile details may be
                    shown to publishers, employers, or visitors depending on the feature. You are responsible for the
                    information you choose to publish. You can update or hide your CV/profile from your account area
                    where the feature is available.
                </p>
            </div>

            <div class="legal-section">
                <h2>8. Cookies and tracking</h2>
                <p>
                    Jobulance uses cookies and similar technologies for login sessions, referral tracking, security,
                    preferences, analytics, and platform functionality. For more details, please read our Cookies Policy.
                </p>
            </div>

            <div class="legal-section">
                <h2>9. Data protection and security</h2>
                <p>
                    We use reasonable technical and organizational measures to protect your information. However,
                    no online platform can guarantee absolute security. You should keep your password safe, avoid
                    sharing your account, and report suspicious activity quickly.
                </p>
            </div>

            <div class="legal-section">
                <h2>10. Your choices</h2>
                <p>
                    You may update your profile information, change your password, manage your CV visibility, and
                    contact support about account or data concerns. Some records, such as payment, withdrawal,
                    fraud-prevention, and legal records, may need to be retained for legitimate platform, security,
                    or compliance reasons.
                </p>
            </div>

            <div class="legal-section">
                <h2>11. Children</h2>
                <p>
                    Jobulance is not intended for children. Users should be old enough to create an account, enter
                    agreements, receive payouts, and participate in online work or earning opportunities under the
                    laws that apply to them.
                </p>
            </div>

            <div class="legal-section">
                <h2>12. Changes to this policy</h2>
                <p>
                    We may update this Privacy Policy from time to time. If we make important changes, we may notify
                    users through the platform, email, or by updating the date on this page.
                </p>
            </div>

            <div class="legal-section">
                <h2>13. Contact</h2>
                <p>
                    For privacy questions, account concerns, or support requests, please contact Jobulance support
                    through the contact option provided on the website.
                </p>
            </div>

            <div class="legal-note">
                This page is a practical platform policy template and should be reviewed by a qualified legal professional before final public launch.
            </div>

            <div class="legal-links">
                <a href="<?= safe(publicUrl('terms-of-service.php')) ?>">Terms of Service</a>
                <a href="<?= safe(publicUrl('cookies-policy.php')) ?>" class="secondary">Cookies Policy</a>
                <a href="<?= safe(publicUrl('index.php')) ?>" class="secondary">Back Home</a>
            </div>
        </article>
    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
