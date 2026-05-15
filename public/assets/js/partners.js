const copyBtn = document.getElementById('copyReferralBtn');
const referralInput = document.getElementById('referralLink');
const copyStatus = document.getElementById('copyStatus');

if (copyBtn && referralInput && copyStatus) {
    copyBtn.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(referralInput.value);
            copyStatus.textContent = 'Referral link copied successfully.';
            copyBtn.textContent = 'Copied';

            setTimeout(() => {
                copyStatus.textContent = '';
                copyBtn.textContent = 'Copy';
            }, 2500);
        } catch (error) {
            referralInput.select();
            document.execCommand('copy');
            copyStatus.textContent = 'Referral link copied.';
        }
    });
}