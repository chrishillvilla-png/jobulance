<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../app/includes/auth.php';

$pageTitle = 'Terms of Service';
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
        background:#fff7ed;
        border:1px solid rgba(231,76,60,.18);
        color:#7c2d12;
        line-height:1.65;
        font-weight:800;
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

            <h1>Terms of Service</h1>
            <p class="legal-updated">Last updated: <?= date('F j, Y') ?></p>

            <p>
                These Terms of Service explain the rules for using Jobulance. By creating an account, browsing,
                subscribing, applying to opportunities, participating in surveys or CPA offers, using CV features,
                or using partnership tools, you agree to these terms.
            </p>

            <div class="legal-section">
                <h2>1. About Jobulance</h2>
                <p>
                    Jobulance is an online platform that helps users discover remote jobs, surveys, CPA offers,
                    CV/profile visibility tools, partnership/referral tools, and related online earning opportunities.
                    Jobulance may include both free and paid features.
                </p>
            </div>

            <div class="legal-section">
                <h2>2. Account registration</h2>
                <p>You agree to:</p>
                <ul>
                    <li>Provide accurate account information.</li>
                    <li>Use your real email address and verify it when required.</li>
                    <li>Keep your password and account access secure.</li>
                    <li>Not create fake, duplicate, abusive, automated, or misleading accounts.</li>
                    <li>Not use another person’s account or allow unauthorized access to your account.</li>
                </ul>
            </div>

            <div class="legal-section">
                <h2>3. Country, pricing, rewards, and payout setup</h2>
                <p>
                    Your country may affect pricing, opportunities, payout currency, rewards, withdrawal eligibility,
                    referral calculations, and account protection. You must choose your country carefully. After setup,
                    your country may be locked. If you relocate, Jobulance may require support/admin review and identity
                    verification before changing your country.
                </p>
            </div>

            <div class="legal-section">
                <h2>4. Free and Pro access</h2>
                <p>
                    Jobulance may offer free access and Pro membership. Pro features may include broader job access,
                    job alerts, premium opportunities, partnership tools, or other paid features. Features, pricing,
                    plan durations, and access rules may change as the platform develops.
                </p>
            </div>

            <div class="legal-section">
                <h2>5. Jobs and third-party opportunities</h2>
                <p>
                    Jobulance may show jobs from external providers, public sources, employers, APIs, or manual admin
                    entries. Jobulance does not guarantee that any job is available, that an employer will respond, or
                    that a user will be hired. Users must review each opportunity carefully before applying or sharing
                    personal information with third parties.
                </p>
            </div>

            <div class="legal-section">
                <h2>6. Surveys and CPA offers</h2>
                <p>
                    Surveys and CPA offers may be provided by Jobulance, advertisers, networks, or third-party providers.
                    Rewards may depend on eligibility, provider confirmation, quality checks, completion rules, fraud
                    checks, and admin review. Jobulance may reject, reverse, delay, or adjust rewards connected to invalid,
                    duplicate, incomplete, suspicious, or non-compliant participation.
                </p>
            </div>

            <div class="legal-section">
                <h2>7. Partnership and referrals</h2>
                <p>
                    Partnership/referral rewards may be available to eligible users. Commission rules, payout thresholds,
                    activation requirements, Pro requirements, recurring rewards, promotional materials, and eligibility
                    may change over time. Users must not spam, mislead, impersonate Jobulance, make false income claims,
                    or use prohibited advertising methods.
                </p>
            </div>

            <div class="legal-section">
                <h2>8. Payments, renewals, and refunds</h2>
                <p>
                    Payments may be processed through third-party payment providers. A successful payment usually grants
                    access to the selected plan or feature. Unless clearly stated otherwise, digital memberships,
                    activation fees, boosts, and platform access payments may be non-refundable after activation or use.
                    Jobulance may review refund requests case by case where payment errors, duplicate charges, or technical
                    problems occur.
                </p>
            </div>

            <div class="legal-section">
                <h2>9. Withdrawals</h2>
                <p>
                    Withdrawals may require minimum thresholds, account review, payout method details, active eligibility,
                    and fraud checks. Partnership withdrawals may require active Pro status where applicable. Offer balance
                    withdrawals may follow separate eligibility rules. Jobulance may delay, reject, or investigate withdrawals
                    connected to suspicious activity, policy violations, provider reversals, duplicate activity, or inaccurate
                    payout information.
                </p>
            </div>

            <div class="legal-section">
                <h2>10. CV/profile features</h2>
                <p>
                    If you create or publish a CV/profile, you are responsible for the accuracy of the information you
                    provide. Public CV/profile features may display selected information to publishers, employers, or
                    website visitors depending on your settings and platform features.
                </p>
            </div>

            <div class="legal-section">
                <h2>11. Prohibited conduct</h2>
                <p>You must not:</p>
                <ul>
                    <li>Use bots, scripts, automation, fake traffic, fake accounts, or misleading identities.</li>
                    <li>Abuse referral links, reward systems, surveys, CPA offers, payments, or withdrawals.</li>
                    <li>Upload malware, harmful files, illegal content, or misleading information.</li>
                    <li>Attempt to hack, scrape, overload, reverse engineer, or disrupt Jobulance.</li>
                    <li>Use Jobulance for fraud, spam, impersonation, or unlawful activity.</li>
                </ul>
            </div>

            <div class="legal-section">
                <h2>12. Account restriction or termination</h2>
                <p>
                    Jobulance may suspend, restrict, or terminate accounts that violate these terms, abuse the platform,
                    fail verification, create risk, or engage in suspicious activity. We may also withhold, reverse, or
                    cancel rewards connected to violations or provider reversals.
                </p>
            </div>

            <div class="legal-section">
                <h2>13. No income guarantee</h2>
                <p>
                    Jobulance does not guarantee employment, income, survey acceptance, CPA approval, referral earnings,
                    withdrawal success, or specific results. Online earning depends on user effort, eligibility, third-party
                    rules, provider approvals, location, market demand, and other factors.
                </p>
            </div>

            <div class="legal-section">
                <h2>14. Limitation of liability</h2>
                <p>
                    Jobulance is provided on an “as available” basis. To the extent allowed by law, Jobulance is not liable
                    for indirect losses, lost income, missed opportunities, third-party provider actions, employer decisions,
                    account misuse, network issues, downtime, or external payment/provider problems.
                </p>
            </div>

            <div class="legal-section">
                <h2>15. Changes to these terms</h2>
                <p>
                    We may update these Terms of Service as Jobulance grows. Continued use of the platform after updates
                    means you accept the updated terms.
                </p>
            </div>

            <div class="legal-section">
                <h2>16. Contact</h2>
                <p>
                    For support, account questions, or policy concerns, please contact Jobulance through the contact option
                    provided on the website.
                </p>
            </div>

            <div class="legal-note">
                This page is a practical platform terms template and should be reviewed by a qualified legal professional before final public launch.
            </div>

            <div class="legal-links">
                <a href="<?= safe(publicUrl('privacy-policy.php')) ?>">Privacy Policy</a>
                <a href="<?= safe(publicUrl('cookies-policy.php')) ?>" class="secondary">Cookies Policy</a>
                <a href="<?= safe(publicUrl('index.php')) ?>" class="secondary">Back Home</a>
            </div>
        </article>
    </div>
</main>

<?php require_once __DIR__ . '/../app/includes/footer.php'; ?>
