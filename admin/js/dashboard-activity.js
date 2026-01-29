(function (global) {
    'use strict';

    let activityInterval = null;
    let isPageVisible = true;
    let lastActivityTime = Date.now();

    function sendActivityHeartbeat() {
        if (!isPageVisible) {
            return;
        }

        const pageUrl = window.location.pathname + window.location.search;
        
        fetch('/api/accountant/update_activity.php', {
            method: 'POST',
            credentials: 'include',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `page_url=${encodeURIComponent(pageUrl)}`,
        }).catch(() => {
            // Игнорируем ошибки heartbeat
        });
    }

    function startActivityTracking() {
        // Отправляем heartbeat сразу
        sendActivityHeartbeat();
        
        // Затем каждые 30 секунд (с проверкой активности пользователя)
        if (activityInterval) {
            clearInterval(activityInterval);
        }
        
        activityInterval = setInterval(() => {
            if (isPageVisible && (Date.now() - lastActivityTime) < 60000) {
                sendActivityHeartbeat();
            }
        }, 30000);
    }

    function stopActivityTracking() {
        if (activityInterval) {
            clearInterval(activityInterval);
            activityInterval = null;
        }
    }

    // Отслеживание видимости страницы
    if (typeof document.hidden !== 'undefined') {
        document.addEventListener('visibilitychange', () => {
            isPageVisible = !document.hidden;
            if (isPageVisible) {
                sendActivityHeartbeat();
            }
        });
    }

    // Отслеживание активности пользователя
    const activityEvents = ['mousedown', 'mousemove', 'keypress', 'scroll', 'touchstart'];
    
    activityEvents.forEach(event => {
        document.addEventListener(event, () => {
            lastActivityTime = Date.now();
        }, { passive: true });
    });

    // Запускаем отслеживание при загрузке
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startActivityTracking);
    } else {
        startActivityTracking();
    }

    // Останавливаем при выгрузке страницы
    window.addEventListener('beforeunload', stopActivityTracking);

    global.DashboardActivityTracker = {
        start: startActivityTracking,
        stop: stopActivityTracking,
        send: sendActivityHeartbeat,
    };
})(window);
