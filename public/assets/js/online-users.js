(function () {
    const endpoint = 'api/online-users.php';

    function updateElements(data) {
        document.querySelectorAll('[data-online-count]').forEach((element) => {
            element.textContent = data.label;
        });

        document.querySelectorAll('[data-online-count-number]').forEach((element) => {
            element.textContent = new Intl.NumberFormat().format(data.public_count);
        });
    }

    async function updateOnlineCount() {
        try {
            const response = await fetch(endpoint, {
                headers: {
                    'Accept': 'application/json'
                }
            });

            const data = await response.json();

            if (!data.success || !data.label) {
                return;
            }

            updateElements(data);

        } catch (error) {
            console.warn('Online users update failed:', error);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        updateOnlineCount();
        setInterval(updateOnlineCount, 30000);
    });
})();