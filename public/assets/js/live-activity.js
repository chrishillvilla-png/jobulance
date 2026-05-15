(function () {

    const endpoint = '/jobulance/public/api/live-activity.php';

    let activities = [];

    let currentIndex = 0;

    let toast = null;

    /*
    |--------------------------------------------------------------------------
    | CREATE TOAST
    |--------------------------------------------------------------------------
    */

    function createToast() {

        toast = document.createElement('div');

        toast.className = 'live-toast';

        toast.innerHTML = `
            <div class="live-toast-icon">🌍</div>

            <div class="live-toast-body">
                <strong>Jobulance activity will appear here</strong>
                <span>Recently</span>
            </div>
        `;

        document.body.appendChild(toast);
    }

    /*
    |--------------------------------------------------------------------------
    | SHOW TOAST
    |--------------------------------------------------------------------------
    */

    function showToast(activity) {

        if (!toast || !activity) {
            return;
        }

        const icon = toast.querySelector('.live-toast-icon');

        const message = toast.querySelector(
            '.live-toast-body strong'
        );

        const time = toast.querySelector(
            '.live-toast-body span'
        );

        icon.textContent = activity.icon || '🌍';

        message.textContent =
            activity.message || 'New Jobulance activity';

        time.textContent =
            activity.time || 'Recently';

        toast.classList.add('show');

        setTimeout(() => {

            toast.classList.remove('show');

        }, 5200);
    }

    /*
    |--------------------------------------------------------------------------
    | ROTATE ACTIVITIES
    |--------------------------------------------------------------------------
    */

    function cycleActivities() {

        if (!activities.length) {
            return;
        }

        showToast(activities[currentIndex]);

        currentIndex++;

        if (currentIndex >= activities.length) {
            currentIndex = 0;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | FETCH ACTIVITIES
    |--------------------------------------------------------------------------
    */

    async function fetchActivities() {

        try {

            const response = await fetch(endpoint, {

                method: 'GET',

                headers: {
                    'Accept': 'application/json'
                }

            });

            const raw = await response.text();

            let data;

            try {

                data = JSON.parse(raw);

            } catch (jsonError) {

                console.error(
                    'Invalid JSON response:',
                    raw
                );

                return;
            }

            if (
                data.success &&
                Array.isArray(data.activities)
            ) {

                activities = data.activities;
            }

        } catch (error) {

            console.warn(
                'Live activity fetch failed:',
                error
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | INITIALIZE
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        'DOMContentLoaded',
        async () => {

            createToast();

            await fetchActivities();

            setTimeout(() => {

                cycleActivities();

            }, 2500);

            setInterval(() => {

                cycleActivities();

            }, 14000);

            setInterval(() => {

                fetchActivities();

            }, 45000);
        }
    );

})();