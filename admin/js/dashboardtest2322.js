(function (global) {
    'use strict';

    const LOG_ENDPOINT = '/api/accountant/log_dashboardtest2322.php';

    const METRIC_CONFIG = {
        shipments: {
            method: 'fetchSummary',
            endpoint: '/api/accountant/get_summary.php',
            buildParams: (filters) => filters,
        },
        'active-orders': {
            method: 'fetchSummary',
            endpoint: '/api/accountant/get_summary.php',
            buildParams: (filters) => filters,
        },
        revenue: {
            method: 'fetchSummary',
            endpoint: '/api/accountant/get_summary.php',
            buildParams: (filters) => filters,
        },
        profit: {
            method: 'fetchSummary',
            endpoint: '/api/accountant/get_summary.php',
            buildParams: (filters) => filters,
        },
        'clients-total': {
            method: 'fetchSummary',
            endpoint: '/api/accountant/get_summary.php',
            buildParams: (filters) => filters,
        },
        'clients-new': {
            method: 'fetchSummary',
            endpoint: '/api/accountant/get_summary.php',
            buildParams: (filters) => filters,
        },
        'avg-order': {
            method: 'fetchSummary',
            endpoint: '/api/accountant/get_summary.php',
            buildParams: (filters) => filters,
        },
        returns: {
            method: 'fetchSummary',
            endpoint: '/api/accountant/get_summary.php',
            buildParams: (filters) => filters,
        },
        conversion: {
            method: 'fetchConversionStats',
            endpoint: '/api/accountant/get_requests_overview.php',
        },
        'active-users-7d': {
            method: 'fetchActiveUsers',
            endpoint: '/api/accountant/get_active_users.php',
        },
        requests: {
            method: 'fetchRequestsOverview',
            endpoint: '/api/accountant/get_requests_overview.php',
        },
    };

    function safeClone(data) {
        if (data === undefined || data === null) {
            return data;
        }

        try {
            return JSON.parse(JSON.stringify(data));
        } catch (error) {
            return String(data);
        }
    }

    function sendLog(payload) {
        const body = {
            page: 'dashboardtest2322',
            timestamp: new Date().toISOString(),
            ...payload,
        };

        return fetch(LOG_ENDPOINT, {
            method: 'POST',
            credentials: 'include',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify(body),
        }).catch(() => null);
    }

    function wrapMethod(service, methodName) {
        const original = service?.[methodName];
        if (typeof original !== 'function') {
            return;
        }

        service[methodName] = async function wrappedMethod(...args) {
            await sendLog({ event: 'call', method: methodName, args: safeClone(args[0] ?? {}) });
            const startedAt = performance.now();

            try {
                const result = await original.apply(service, args);
                await sendLog({
                    event: 'success',
                    method: methodName,
                    duration_ms: Math.round(performance.now() - startedAt),
                    result: safeClone(result),
                });
                return result;
            } catch (error) {
                await sendLog({
                    event: 'error',
                    method: methodName,
                    duration_ms: Math.round(performance.now() - startedAt),
                    error: error?.message || String(error),
                    stack: error?.stack,
                });
                throw error;
            }
        };
    }

    function collectFilters() {
        const params = new URLSearchParams(window.location.search);
        const filters = {};

        params.forEach((value, key) => {
            filters[key] = value;
        });

        return filters;
    }

    function stringifyForLog(data) {
        if (data === undefined) {
            return '—';
        }

        try {
            return JSON.stringify(data, null, 2);
        } catch (error) {
            return String(data);
        }
    }


    function getSqlField(card) {
        return card.querySelector('[data-field="metric-sql-query"]');
    }

    function buildDefaultSqlQuery(metricId) {
        const sqlQueries = {
            'shipments': 'SELECT COUNT(*) AS shipments_count, SUM(COALESCE(s.payment, 0)) AS total_payments, COUNT(DISTINCT o.user_id) AS clients_count FROM shipments s LEFT JOIN orders o ON s.order_id = o.order_id WHERE s.date_of_delivery >= DATE_SUB(NOW(), INTERVAL 1 MONTH)',
            'active-orders': 'SELECT COUNT(DISTINCT o.order_id) AS active_orders FROM orders o WHERE o.status NOT IN (\'Выгрузите товар\', \'Доставлен\', \'Завершен\', \'Отменен\', \'Возврат\')',
            'revenue': 'SELECT COALESCE(SUM(payment), 0) AS total_revenue FROM shipments WHERE date_of_delivery >= DATE_SUB(NOW(), INTERVAL 1 MONTH)',
            'profit': 'SELECT COALESCE(SUM(s.payment), 0) AS revenue, COALESCE(SUM(d.payment), 0) AS costs, COALESCE(SUM(s.payment), 0) - COALESCE(SUM(d.payment), 0) AS profit FROM shipments s LEFT JOIN order_reception_details d ON s.order_id = d.order_id WHERE s.date_of_delivery >= DATE_SUB(NOW(), INTERVAL 1 MONTH)',
            'clients-total': 'SELECT COUNT(*) AS total_clients FROM usersff',
            'clients-new': 'SELECT COUNT(DISTINCT o.user_id) AS new_clients FROM orders o WHERE o.order_date >= DATE_SUB(NOW(), INTERVAL 1 MONTH)',
            'avg-order': 'SELECT COUNT(*) AS orders_count, COALESCE(AVG(payment), 0) AS average_check, COALESCE(SUM(payment), 0) AS total FROM shipments WHERE payment > 0 AND date_of_delivery >= DATE_SUB(NOW(), INTERVAL 1 MONTH)',
            'returns': 'SELECT COUNT(*) AS returns FROM shipments WHERE status = \'Возврат\' AND date_of_delivery >= DATE_SUB(NOW(), INTERVAL 1 MONTH)',
            'conversion': 'SELECT (SELECT COUNT(*) FROM pickups WHERE requested_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)) AS total_requests, (SELECT COUNT(*) FROM orders WHERE order_date >= DATE_SUB(NOW(), INTERVAL 1 MONTH)) AS total_orders, ROUND((SELECT COUNT(*) FROM orders WHERE order_date >= DATE_SUB(NOW(), INTERVAL 1 MONTH)) / (SELECT COUNT(*) FROM pickups WHERE requested_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)) * 100, 2) AS conversion_rate',
            'active-users-7d': 'SELECT COUNT(DISTINCT user_id) AS active_users FROM orders WHERE order_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)',
            'requests': 'SELECT DATE(requested_at) AS date, COUNT(*) AS requests_count FROM pickups WHERE requested_at >= CURDATE() GROUP BY DATE(requested_at)',
        };

        return sqlQueries[metricId] || 'SELECT 1';
    }

    function initializeSqlQuery(card, metricId) {
        const field = getSqlField(card);
        if (!field) {
            console.warn(`[initializeSqlQuery] Поле не найдено для метрики: ${metricId}`);
            return;
        }

        if (field.value.trim() !== '') {
            console.log(`[initializeSqlQuery] Поле уже заполнено для метрики: ${metricId}`);
            return;
        }

        const defaultSql = buildDefaultSqlQuery(metricId);
        field.value = defaultSql;
        console.log(`[initializeSqlQuery] Установлен дефолтный SQL для ${metricId}:`, defaultSql);
    }


    function updateStatus(statusElement, text, type) {
        if (!statusElement) {
            return;
        }

        statusElement.textContent = text;
        statusElement.classList.remove('admin-dashboard__metric-status--success', 'admin-dashboard__metric-status--error');

        if (type === 'success') {
            statusElement.classList.add('admin-dashboard__metric-status--success');
        }

        if (type === 'error') {
            statusElement.classList.add('admin-dashboard__metric-status--error');
        }
    }

    function renderLog(logElement, payload) {
        if (!logElement) {
            return;
        }

        const lines = [
            `URL: ${payload.endpoint || '—'}`,
        ];

        if (payload.sql) {
            lines.push(`SQL-запрос:\n${payload.sql}`);
        }

        if (payload.durationMs !== undefined) {
            lines.push(`Время: ${payload.durationMs} мс`);
        }

        if (payload.response !== undefined) {
            lines.push(`Ответ: ${stringifyForLog(payload.response)}`);
        }

        if (payload.error) {
            lines.push(`Ошибка: ${payload.error}`);
        }

        logElement.textContent = lines.join('\n');
    }

    function formatNumber(value) {
        if (value === null || value === undefined || value === '') {
            return '—';
        }

        const num = parseFloat(value);
        if (isNaN(num)) {
            return String(value);
        }

        return num.toLocaleString('ru-RU', { maximumFractionDigits: 2 });
    }

    function updateMetricDisplay(card, metricId, responseData) {
        console.log(`[updateMetricDisplay] Вызвана для метрики: ${metricId}`);
        console.log(`[updateMetricDisplay] Данные ответа:`, responseData);

        if (!responseData.data || !Array.isArray(responseData.data) || responseData.data.length === 0) {
            console.warn(`[updateMetricDisplay] Нет данных для метрики: ${metricId}`);
            return;
        }

        const row = responseData.data[0];
        console.log(`[updateMetricDisplay] Первая строка данных:`, row);

        const selector = `[data-field="metric-${metricId}"]`;
        console.log(`[updateMetricDisplay] Ищем элемент с селектором: ${selector}`);

        const valueElement = card.querySelector(selector);

        if (!valueElement) {
            console.warn(`[updateMetricDisplay] Элемент значения не найден для метрики: ${metricId}`);
            console.log(`[updateMetricDisplay] Доступные элементы в карточке:`, card.querySelectorAll('[data-field]'));
            return;
        }

        console.log(`[updateMetricDisplay] Найден элемент:`, valueElement);

        switch (metricId) {
            case 'shipments':
                if (row.shipments_count !== undefined) {
                    valueElement.textContent = formatNumber(row.shipments_count);
                }
                break;

            case 'active-orders':
                if (row.active_orders !== undefined) {
                    valueElement.textContent = formatNumber(row.active_orders);
                }
                break;

            case 'revenue':
                if (row.total_revenue !== undefined) {
                    valueElement.textContent = formatNumber(row.total_revenue) + ' ₽';
                }
                break;

            case 'profit':
                if (row.profit !== undefined) {
                    valueElement.textContent = formatNumber(row.profit) + ' ₽';
                }
                break;

            case 'clients-total':
                if (row.total_clients !== undefined) {
                    valueElement.textContent = formatNumber(row.total_clients);
                }
                break;

            case 'clients-new':
                if (row.new_clients !== undefined) {
                    valueElement.textContent = formatNumber(row.new_clients);
                }
                break;

            case 'avg-order':
                if (row.average_check !== undefined) {
                    valueElement.textContent = formatNumber(row.average_check) + ' ₽';
                }
                break;

            case 'returns':
                if (row.returns !== undefined) {
                    valueElement.textContent = formatNumber(row.returns);
                }
                break;

            case 'conversion':
                if (row.conversion_rate !== undefined) {
                    valueElement.textContent = formatNumber(row.conversion_rate) + '%';
                }
                break;

            case 'active-users-7d':
                if (row.active_users !== undefined) {
                    valueElement.textContent = formatNumber(row.active_users);
                }
                break;

            case 'requests':
                if (row.requests_count !== undefined) {
                    valueElement.textContent = formatNumber(row.requests_count);
                }
                break;

            default:
                console.warn(`[updateMetricDisplay] Неизвестный тип метрики: ${metricId}`);
                if (Object.keys(row).length > 0) {
                    const firstValue = Object.values(row)[0];
                    valueElement.textContent = formatNumber(firstValue);
                }
        }

        console.log(`[updateMetricDisplay] Обновлено значение для ${metricId}:`, valueElement.textContent);
    }

    async function handleMetricRequest(card, metricId, config) {
        const button = card.querySelector('[data-action="request"]');
        const statusElement = card.querySelector('[data-field="metric-status"]');
        const logElement = card.querySelector('[data-field="metric-log"]');
        const sqlField = getSqlField(card);

        // Если поле пустое, загружаем дефолтный SQL
        if (!sqlField?.value?.trim()) {
            initializeSqlQuery(card, metricId);
        }

        const customSql = sqlField?.value?.trim() || '';

        if (!customSql) {
            updateStatus(statusElement, 'SQL-запрос не указан', 'error');
            renderLog(logElement, {
                endpoint: '/api/accountant/execute_custom_sql.php',
                error: 'SQL-запрос не указан',
            });
            return;
        }

        const endpoint = '/api/accountant/execute_custom_sql.php';

        const requestLog = {
            event: 'ui-request',
            step: 'start',
            metric: metricId,
            endpoint: endpoint,
            sql: customSql,
        };

        console.group(`[dashboardtest2322] ${metricId}`);
        console.log('URL:', endpoint);
        console.log('SQL:', customSql);
        updateStatus(statusElement, 'Запрос выполняется…', '');
        renderLog(logElement, { ...requestLog });
        sendLog(requestLog);

        const startedAt = performance.now();

        if (button) {
            button.disabled = true;
        }

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ sql: customSql }),
            });

            const data = await response.json();
            const durationMs = Math.round(performance.now() - startedAt);

            if (!data.success) {
                throw new Error(data.message || data.error || 'Неизвестная ошибка');
            }

            console.log('Ответ:', data);
            updateStatus(statusElement, `Успех (${durationMs} мс)`, 'success');
            renderLog(logElement, {
                ...requestLog,
                step: 'success',
                durationMs,
                response: safeClone(data),
            });

            // Обновляем значения метрик на основе полученных данных
            updateMetricDisplay(card, metricId, data);

            await sendLog({
                ...requestLog,
                step: 'success',
                duration_ms: durationMs,
                response: safeClone(data),
            });
        } catch (error) {
            const durationMs = Math.round(performance.now() - startedAt);
            const message = error?.message || String(error);

            console.error('Ошибка запроса:', error);
            updateStatus(statusElement, `Ошибка: ${message} (${durationMs} мс)`, 'error');
            renderLog(logElement, {
                ...requestLog,
                step: 'error',
                durationMs,
                error: message,
            });

            await sendLog({
                ...requestLog,
                step: 'error',
                duration_ms: durationMs,
                error: message,
                stack: error?.stack,
            });
        } finally {
            if (button) {
                button.disabled = false;
            }

            console.groupEnd();
        }
    }

    function bindMetricButtons() {
        const cards = document.querySelectorAll('.admin-dashboard__metric[data-metric]');

        cards.forEach((card) => {
            const metricId = card.dataset.metric;
            const config = METRIC_CONFIG[metricId];
            const button = card.querySelector('[data-action="request"]');

            if (!button) {
                return;
            }

            initializeSqlQuery(card, metricId);
            button.addEventListener('click', () => handleMetricRequest(card, metricId, config));
        });
    }

    function initializeLogging() {
        const service = global.AccountantDataService;
        if (!service) {
            sendLog({ event: 'error', method: 'init', error: 'AccountantDataService недоступен' });
            return;
        }

        ['fetchSummary', 'fetchActiveUsers', 'fetchRequestsOverview', 'fetchRevenueTimeseries', 'fetchTopClients', 'fetchOrders']
            .forEach((methodName) => wrapMethod(service, methodName));

        sendLog({ event: 'init', status: 'logging-enabled' });
    }

    function initializeDashboardTestPage() {
        initializeLogging();
        bindMetricButtons();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeDashboardTestPage, { once: true });
    } else {
        initializeDashboardTestPage();
    }
})(window);
