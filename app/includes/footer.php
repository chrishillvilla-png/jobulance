<?php
if (!defined('APP_SECURE')) {
    exit('Direct access denied.');
}
?>

<footer class="site-footer">
    <div class="container footer-inner">
        <div>
            <strong>Jobulance</strong>
            <p>Remote jobs, surveys, CPA offers, partnership rewards, and opportunity tools.</p>
        </div>

        <div class="footer-links">
            <a href="<?= safe(publicUrl('index.php')) ?>">Home</a>
            <a href="<?= safe(publicUrl('faq.php')) ?>">FAQ</a>
            <a href="<?= safe(publicUrl('contact.php')) ?>">Contact</a>
            <a href="<?= safe(publicUrl('jobs.php')) ?>">Jobs</a>
            <a href="<?= safe(publicUrl('surveys.php')) ?>">Surveys</a>
            <a href="<?= safe(publicUrl('cpa.php')) ?>">CPA</a>
            <a href="<?= safe(publicUrl('register.php')) ?>">Join</a>
            <a href="<?= safe(publicUrl('login.php')) ?>">Login</a>
        </div>

        <div class="footer-links footer-legal-links">
            <a href="<?= safe(publicUrl('privacy-policy.php')) ?>">Privacy Policy</a>
            <a href="<?= safe(publicUrl('terms-of-service.php')) ?>">Terms of Service</a>
            <a href="<?= safe(publicUrl('cookies-policy.php')) ?>">Cookies Policy</a>
        </div>
    </div>
</footer>

<!-- Cookie Consent Banner -->
<div class="cookie-consent-banner" id="cookieConsentBanner" aria-live="polite">
    <div class="cookie-consent-inner">
        <div class="cookie-consent-text">
            <strong>🍪 Cookies on Jobulance</strong>
            <p>
                Jobulance uses essential cookies for login, security, and account protection.
                With your permission, we may also use cookies for referral tracking and platform improvements.
            </p>
        </div>

        <div class="cookie-consent-actions">
            <a href="<?= safe(publicUrl('cookies-policy.php')) ?>" class="cookie-policy-link">
                Cookies Policy
            </a>

            <button type="button" class="cookie-decline-btn" id="cookieDeclineBtn">
                Decline
            </button>

            <button type="button" class="cookie-accept-btn" id="cookieAcceptBtn">
                Accept
            </button>
        </div>
    </div>
</div>

<style>
    .cookie-consent-banner {
        position: fixed;
        left: 18px;
        right: 18px;
        bottom: 18px;
        z-index: 2147483000;
        display: none;
        pointer-events: none;
    }

    .cookie-consent-banner.show {
        display: block;
        pointer-events: auto;
    }

    .cookie-consent-inner {
        max-width: 980px;
        margin: 0 auto;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 16px;
        align-items: center;
        padding: 16px;
        border-radius: 24px;
        background: rgba(255, 255, 255, 0.96);
        border: 1px solid rgba(191, 219, 254, 0.95);
        box-shadow: 0 22px 65px rgba(15, 23, 42, 0.18);
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
    }

    .cookie-consent-text strong {
        display: block;
        color: #0f172a;
        font-weight: 1000;
        margin-bottom: 4px;
    }

    .cookie-consent-text p {
        margin: 0;
        color: #526784;
        line-height: 1.55;
        font-size: 0.94rem;
    }

    .cookie-consent-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        justify-content: flex-end;
    }

    .cookie-policy-link,
    .cookie-decline-btn,
    .cookie-accept-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 42px;
        padding: 11px 16px;
        border-radius: 999px;
        font-size: 0.92rem;
        font-weight: 950;
        text-decoration: none;
        cursor: pointer;
        white-space: nowrap;
    }

    .cookie-policy-link {
        background: #f8fbff;
        color: #1E66F5;
        border: 1px solid #dbeafe;
    }

    .cookie-decline-btn {
    border: 1px solid #e5e7eb;
    background: #ffffff;
    color: #64748b;
}

    .cookie-accept-btn {
        border: none;
        background: #1E66F5;
        color: #ffffff;
        box-shadow: 0 12px 24px rgba(30, 102, 245, 0.18);
    }

    .cookie-accept-btn:hover,
    .cookie-decline-btn:hover,
    .cookie-policy-link:hover {
        transform: translateY(-1px);
    }

    @media (max-width: 720px) {
        .cookie-consent-banner {
            left: 12px;
            right: 12px;
            bottom: 12px;
        }

        .cookie-consent-inner {
            grid-template-columns: 1fr;
            border-radius: 22px;
            padding: 15px;
        }

        .cookie-consent-actions {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            width: 100%;
        }

        .cookie-policy-link,
        .cookie-accept-btn {
            width: 100%;
        }
    }

    @media (max-width: 420px) {
        .cookie-consent-actions {
            grid-template-columns: 1fr;
        }
    }
</style>

<!-- Global Become Pro Modal -->
<div class="pro-modal-overlay" id="proModalOverlay" aria-hidden="true">
    <div class="pro-modal-box compact" role="dialog" aria-modal="true" aria-labelledby="proModalTitle">

        <button type="button" class="pro-modal-close" id="proModalClose" aria-label="Close">
            ×
        </button>

        <div class="pro-modal-icon">🚀</div>

        <h2 id="proModalTitle">Become Pro to unlock this</h2>

        <p class="pro-modal-short-text">
            Pro access opens better opportunities and earning tools on Jobulance.
        </p>

        <div class="pro-unlock-list">
            <div>✓ Premium jobs</div>
            <div>✓ High value access</div>
            <div>✓ Activate partnership rewards</div>
            <div>✓ Earn more with rewards</div>
        </div>

        <div class="pro-modal-actions">
            <a href="<?= safe(publicUrl('pay.php')) ?>" class="pro-modal-upgrade">
                Continue
            </a>

            <button type="button" class="pro-modal-later" id="proModalLater">
                Not Now
            </button>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const banner = document.getElementById('cookieConsentBanner');
    const acceptBtn = document.getElementById('cookieAcceptBtn');
    const declineBtn = document.getElementById('cookieDeclineBtn');
    const storageKey = 'jobulance_cookie_consent_v1';

    if (!banner || !acceptBtn || !declineBtn) {
        return;
    }

    function hideBanner() {
        banner.classList.remove('show');
    }

    try {
        const choice = localStorage.getItem(storageKey);

        if (choice !== 'accepted' && choice !== 'declined') {
            setTimeout(function () {
                banner.classList.add('show');
            }, 800);
        }

        acceptBtn.addEventListener('click', function () {
            localStorage.setItem(storageKey, 'accepted');
            hideBanner();
        });

        declineBtn.addEventListener('click', function () {
            localStorage.setItem(storageKey, 'declined');
            hideBanner();
        });
    } catch (error) {
        banner.classList.add('show');

        acceptBtn.addEventListener('click', hideBanner);
        declineBtn.addEventListener('click', hideBanner);
    }
});
</script>

<script src="<?= safe(assetUrl('js/main.js')) ?>"></script>
<script src="<?= safe(assetUrl('js/live-activity.js')) ?>"></script>
<script src="<?= safe(assetUrl('js/online-users.js')) ?>"></script>
<script src="<?= safe(assetUrl('js/pro-modal.js')) ?>"></script>

<?php if (!empty($extraJs)): ?>
    <?php foreach ($extraJs as $js): ?>
        <?php
            $jsPath = ltrim((string)$js, '/');

            if (str_starts_with($jsPath, 'assets/')) {
                $jsUrl = publicUrl($jsPath);
            } else {
                $jsUrl = assetUrl($jsPath);
            }
        ?>
        <script src="<?= safe($jsUrl) ?>"></script>
    <?php endforeach; ?>
<?php endif; ?>

</body>
</html>