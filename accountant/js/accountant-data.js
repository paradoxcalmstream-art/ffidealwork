(function (global) {
    'use strict';

    const API_BASE = '/api/accountant/';

    function buildQuery(params = {}) {
        const searchParams = new URLSearchParams();
        Object.entries(params).forEach(([key, value]) => {
            if (value === undefined || value === null) {
                return;
            }

            if (Array.isArray(value)) {
                if (value.length > 0) {
                    searchParams.set(key, value.join(','));
                }
                return;
            }

            if (value instanceof Date) {
                searchParams.set(key, value.toISOString().slice(0, 10));
                return;
            }

            const prepared = typeof value === 'object' ? String(value) : value;
            if (prepared !== '') {
                searchParams.set(key, prepared);
            }
        });

        return searchParams;
    }

    async function request(endpoint, { params, method = 'GET', body, headers = {} } = {}) {
        const normalizedEndpoint = endpoint.startsWith('/') ? endpoint.slice(1) : endpoint;
        const query = params ? buildQuery(params) : null;
        const queryString = query && query.toString() ? `?${query.toString()}` : '';
        const url = `${API_BASE}${normalizedEndpoint}${queryString}`;

        const response = await fetch(url, {
            method,
            credentials: 'include',
            headers: {
                Accept: 'application/json',
                ...headers,
            },
            body,
        });

        const text = await response.text();
        let payload = null;

        if (text) {
            try {
                payload = JSON.parse(text);
            } catch (error) {
                throw new Error('Получен некорректный ответ сервера');
            }
        }

        if (!response.ok) {
            const message = payload?.message || `Ошибка ${response.status}`;
            throw new Error(message);
        }

        return payload;
    }

    async function fetchSummary(filters = {}) {
        const response = await request('get_summary.php', { params: filters });
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить сводку');
        }

        return response.data || {};
    }

    async function fetchActiveUsers() {
        const response = await request('get_active_users.php');
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить активных пользователей');
        }

        return response.data || {};
    }

    async function fetchRequestsOverview() {
        const response = await request('get_requests_overview.php');
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить статистику по заявкам');
        }

        return response.data || {};
    }

    async function fetchConversionStats() {
        const overview = await fetchRequestsOverview();
        return overview?.conversion ? overview.conversion : {};
    }

    async function fetchRevenueTimeseries(days = 30) {
        const response = await request('get_revenue_timeseries.php', { params: { days } });
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить динамику выручки');
        }

        const points = Array.isArray(response.data) ? response.data : [];
        const labels = [];
        const values = [];

        points.forEach((point) => {
            if (!point) {
                return;
            }

            const dateLabel = point.date
                ? new Date(point.date).toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit' })
                : '';
            labels.push(dateLabel);
            values.push(Number(point.amount) || 0);
        });

        return { labels, data: values, points };
    }

    async function fetchTopClients() {
        const response = await request('get_top_clients.php');
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить список клиентов');
        }

        return Array.isArray(response.clients) ? response.clients : [];
    }

    async function fetchOrders(params = {}) {
        const mappedParams = {
            page: params.page,
            per_page: params.perPage ?? params.per_page,
            sort_field: params.sortField ?? params.sort_field,
            sort_dir: params.sortDir ?? params.sort_dir,
            city: params.city,
            client_id: params.clientId ?? params.client_id,
            date_from: params.dateFrom ?? params.date_from,
            date_to: params.dateTo ?? params.date_to,
            date_field: params.dateField ?? params.date_field,
            warehouses: Array.isArray(params.warehouses) ? params.warehouses : params.warehouses,
        };

        const response = await request('get_orders.php', { params: mappedParams });
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить заказы');
        }

        return response.data || { orders: [], total: 0 };
    }

    async function fetchWarehouseStats(params = {}) {
        const mappedParams = {
            period: params.period,
            limit: params.limit,
        };

        const response = await request('get_warehouse_stats.php', { params: mappedParams });
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить статистику по складам');
        }

        return response;
    }

    async function fetchCitiesStats() {
        const response = await request('get_city_stats.php');
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить статистику по городам');
        }

        return response;
    }

    async function fetchPaymentTypes() {
        const response = await request('get_payment_types.php');
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить статистику по типам оплаты');
        }

        return response;
    }

    async function fetchTrends(period = 'month') {
        const response = await request('get_trends.php', { params: { period } });
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить тренды');
        }

        return Array.isArray(response.data) ? response.data : [];
    }

    async function fetchWarehousesStats(params = {}) {
        const mappedParams = {
            date_from: params.dateFrom ?? params.date_from,
            date_to: params.dateTo ?? params.date_to,
            city: params.city,
            payment_type: params.paymentType ?? params.payment_type,
        };

        const response = await request('get_warehouses_stats.php', { params: mappedParams });
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить статистику по складам');
        }

        return response;
    }

    async function fetchPaymentStats(params = {}) {
        const mappedParams = {
            date_from: params.dateFrom ?? params.date_from,
            date_to: params.dateTo ?? params.date_to,
            city: params.city,
            warehouse: params.warehouse,
        };

        const response = await request('get_payment_stats.php', { params: mappedParams });
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить детальную статистику по оплатам');
        }

        return response;
    }

    async function fetchClientSegments(params = {}) {
        const mappedParams = {
            date_from: params.dateFrom ?? params.date_from,
            date_to: params.dateTo ?? params.date_to,
        };

        const response = await request('get_client_segments.php', { params: mappedParams });
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить сегментацию клиентов');
        }

        return response;
    }

    async function fetchProblemOrders() {
        const response = await request('get_problem_orders.php');
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить проблемные заказы');
        }

        return response;
    }

    async function fetchStatusFunnel(params = {}) {
        const mappedParams = {
            date_from: params.dateFrom ?? params.date_from,
            date_to: params.dateTo ?? params.date_to,
        };

        const response = await request('get_status_funnel.php', { params: mappedParams });
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить воронку статусов');
        }

        return response;
    }

    async function fetchPickupRequests(params = {}) {
        const search = new URLSearchParams();

        if (params.status) {
            search.set('status', params.status);
        }

        if (params.filter) {
            search.set('filter', params.filter);
        }

        const dateFrom = params.dateFrom ?? params.date_from;
        const dateTo = params.dateTo ?? params.date_to;

        if (dateFrom) {
            search.set('date_from', dateFrom instanceof Date ? dateFrom.toISOString().slice(0, 10) : dateFrom);
        }

        if (dateTo) {
            search.set('date_to', dateTo instanceof Date ? dateTo.toISOString().slice(0, 10) : dateTo);
        }

        const url = `/get_pickup_requests.php${search.toString() ? `?${search.toString()}` : ''}`;
        const response = await fetch(url);
        const payload = await response.json();

        if (!payload?.success) {
            throw new Error(payload?.message || 'Не удалось получить заявки');
        }

        return payload.requests || [];
    }

    async function fetchClientsList() {
        const response = await fetch('/get_clients.php');
        const payload = await response.json();

        if (!payload?.success) {
            throw new Error(payload?.message || 'Не удалось получить клиентов');
        }

        return payload.clients || [];
    }

    async function fetchReportsDigest() {
        return [
            {
                id: 'daily-1',
                type: 'daily',
                recipient: 'paradoxcalm@mail.ru',
                status: 'sent',
                period: 'Сегодня',
                updated_at: new Date().toISOString(),
            },
            {
                id: 'weekly-1',
                type: 'weekly',
                recipient: 'paradoxcalm@mail.ru',
                status: 'scheduled',
                period: 'Текущая неделя',
                updated_at: new Date(Date.now() - 3600 * 1000).toISOString(),
            },
            {
                id: 'monthly-1',
                type: 'monthly',
                recipient: 'paradoxcalm@mail.ru',
                status: 'failed',
                period: 'Март',
                updated_at: new Date(Date.now() - 12 * 3600 * 1000).toISOString(),
            },
        ];
    }

    async function fetchOnlineStats() {
        const response = await request('get_online_stats.php');
        if (!response?.success) {
            throw new Error(response?.message || 'Не удалось получить статистику онлайна');
        }

        return response.data || {};
    }

    const service = {
        fetchSummary,
        fetchActiveUsers,
        fetchRequestsOverview,
        fetchConversionStats,
        fetchRevenueTimeseries,
        fetchTopClients,
        fetchOrders,
        fetchWarehouseStats,
        fetchCitiesStats,
        fetchPaymentTypes,
        fetchTrends,
        fetchWarehousesStats,
        fetchPaymentStats,
        fetchClientSegments,
        fetchProblemOrders,
        fetchStatusFunnel,
        fetchPickupRequests,
        fetchClientsList,
        fetchReportsDigest,
        fetchOnlineStats,
    };

    global.AccountantDataService = service;
})(window);
