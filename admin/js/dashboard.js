(function (global) {
    'use strict';

    const STATE_KEY = '__adminDashboardState';

    function getService() {
        const service = global.AccountantDataService;
        if (!service) {
            console.error('AccountantDataService недоступен для админского дашборда');
            return null;
        }
        return service;
    }

    function formatNumber(value) {
        const numeric = Number(value);
        if (!Number.isFinite(numeric)) {
            return '0';
        }
        return new Intl.NumberFormat('ru-RU').format(numeric);
    }

    function formatCurrency(value) {
        const numeric = Number(value);
        if (!Number.isFinite(numeric)) {
            return '0 ₽';
        }
        return new Intl.NumberFormat('ru-RU', {
            style: 'currency',
            currency: 'RUB',
            minimumFractionDigits: 0,
        }).format(numeric);
    }

    function formatPercent(value) {
        const numeric = Number(value);
        if (!Number.isFinite(numeric)) {
            return '0%';
        }
        const digits = Math.abs(numeric) >= 10 ? 1 : 2;
        return `${numeric.toFixed(digits)}%`;
    }

    function formatDate(value) {
        if (!value) {
            return '—';
        }
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) {
            return '—';
        }
        return date.toLocaleDateString('ru-RU');
    }

    function formatDateTime(value) {
        if (!value) {
            return '—';
        }
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) {
            return '—';
        }
        return date.toLocaleString('ru-RU');
    }

    function formatDateRange(start, end) {
        if (!start || !end) {
            return '—';
        }
        return `${formatDate(start)} — ${formatDate(end)}`;
    }

    function setText(element, value) {
        if (element) {
            element.textContent = value;
        }
    }

    function setHTML(element, value) {
        if (element) {
            element.innerHTML = value;
        }
    }

    function updateMetricChange(element, current, previous) {
        if (!element) {
            return;
        }

        element.classList.remove('admin-dashboard__metric-change--positive', 'admin-dashboard__metric-change--negative');

        const currentValue = Number(current);
        const previousValue = Number(previous);

        if (!Number.isFinite(currentValue) || !Number.isFinite(previousValue)) {
            element.textContent = '—';
            return;
        }

        if (previousValue === 0) {
            element.textContent = '—';
            return;
        }

        const delta = ((currentValue - previousValue) / Math.abs(previousValue)) * 100;
        const formatted = `${delta > 0 ? '+' : ''}${formatPercent(delta)}`;
        element.textContent = formatted;

        if (delta > 0) {
            element.classList.add('admin-dashboard__metric-change--positive');
        } else if (delta < 0) {
            element.classList.add('admin-dashboard__metric-change--negative');
        }
    }

    function renderTopClients(container, clients) {
        if (!container) {
            return;
        }

        if (!Array.isArray(clients) || clients.length === 0) {
            container.innerHTML = '<li class="admin-dashboard__empty">Нет данных по клиентам</li>';
            return;
        }

        const limited = clients.slice(0, 6);
        container.innerHTML = limited.map((client) => `
            <li class="admin-dashboard__list-item">
                <div>
                    <div class="admin-dashboard__list-title">${client.client_name || '—'}</div>
                    <div class="admin-dashboard__list-subtitle">${formatNumber(client.orders_count)} заказов</div>
                </div>
                <div class="admin-dashboard__list-title">${formatCurrency(client.total_revenue)}</div>
            </li>
        `).join('');
    }

    function renderRecentOrders(container, orders) {
        if (!container) {
            return;
        }

        if (!Array.isArray(orders) || orders.length === 0) {
            container.innerHTML = '<div class="admin-dashboard__empty">Нет недавних заказов</div>';
            return;
        }

        const rows = orders.map((order) => `
            <tr>
                <td>#${order.order_id}</td>
                <td>${order.client || '—'}</td>
                <td>${formatCurrency(order.payment)}</td>
                <td>${[order.city, order.warehouses].filter(Boolean).join(' / ') || '—'}</td>
                <td><span class="admin-dashboard__status">${order.status || '—'}</span></td>
                <td>${formatDateTime(order.order_date)}</td>
            </tr>
        `).join('');

        container.innerHTML = `
            <table class="admin-dashboard__table admin-dashboard__table--compact">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Клиент</th>
                        <th>Сумма</th>
                        <th>Город/Склад</th>
                        <th>Статус</th>
                        <th>Дата</th>
                    </tr>
                </thead>
                <tbody>${rows}</tbody>
            </table>
        `;
    }

    function renderRevenueOverview(container, chartData) {
        if (!container) {
            return;
        }

        const values = Array.isArray(chartData?.data) ? chartData.data : [];
        const points = Array.isArray(chartData?.points) ? chartData.points : [];

        if (!values.length) {
            container.innerHTML = '<div class="admin-dashboard__empty">Недостаточно данных для расчёта</div>';
            return;
        }

        const total = values.reduce((acc, value) => acc + (Number(value) || 0), 0);
        const lastPoint = points[points.length - 1] || null;
        const lastAmount = Number(lastPoint?.amount ?? lastPoint?.value ?? values[values.length - 1] ?? 0);
        const lastLabel = lastPoint?.date ? formatDate(lastPoint.date) : (lastPoint?.label || '—');

        container.innerHTML = `
            <div class="admin-dashboard__list-item">
                <div>
                    <div class="admin-dashboard__list-title">Выручка за период</div>
                    <div class="admin-dashboard__list-subtitle">${values.length} дней</div>
                </div>
                <div class="admin-dashboard__list-title">${formatCurrency(total)}</div>
            </div>
            <div class="admin-dashboard__list-item">
                <div>
                    <div class="admin-dashboard__list-title">Последний день</div>
                    <div class="admin-dashboard__list-subtitle">${lastLabel}</div>
                </div>
                <div class="admin-dashboard__list-title">${formatCurrency(lastAmount)}</div>
            </div>
        `;
    }

    function renderOrdersTable(container, orders) {
        if (!container) {
            return;
        }

        if (!Array.isArray(orders) || orders.length === 0) {
            container.innerHTML = `
                <tr>
                    <td colspan="6" class="admin-dashboard__empty">Заказы не найдены</td>
                </tr>
            `;
            return;
        }

        container.innerHTML = orders.map((order) => `
            <tr>
                <td>#${order.order_id}</td>
                <td>${order.client || '—'}</td>
                <td>${formatCurrency(order.payment)}</td>
                <td>${[order.city, order.warehouses].filter(Boolean).join(' / ') || '—'}</td>
                <td><span class="admin-dashboard__status">${order.status || '—'}</span></td>
                <td>${formatDateTime(order.order_date)}</td>
            </tr>
        `).join('');
    }

    function renderCitiesTable(body, payload) {
        if (!body) {
            return;
        }

        const cities = Array.isArray(payload?.topCities) ? payload.topCities : [];
        if (!cities.length) {
            body.innerHTML = '<tr><td colspan="5" class="admin-dashboard__empty">Нет данных по городам</td></tr>';
            return;
        }

        body.innerHTML = cities.map((city, index) => {
            const orders = Number(city.orders) || 0;
            const payments = Number(city.payments) || 0;
            const shareField = payload.metric === 'payments' ? 'payments_share' : 'orders_share';
            const shareValue = Number(city[shareField] ?? 0);
            return `
                <tr>
                    <td>${index + 1}</td>
                    <td>${city.name || '—'}</td>
                    <td>${formatNumber(orders)}</td>
                    <td>${formatCurrency(payments)}</td>
                    <td>${formatPercent(shareValue)}</td>
                </tr>
            `;
        }).join('');
    }

    function renderPaymentTypes(list, payload) {
        if (!list) {
            return;
        }

        const labels = Array.isArray(payload?.labels) ? payload.labels : [];
        const values = Array.isArray(payload?.data) ? payload.data : [];
        if (!labels.length || !values.length) {
            list.innerHTML = '<li class="admin-dashboard__empty">Нет данных по оплатам</li>';
            return;
        }

        const total = values.reduce((acc, value) => acc + (Number(value) || 0), 0);
        list.innerHTML = labels.map((label, index) => {
            const count = Number(values[index]) || 0;
            const share = total > 0 ? (count / total) * 100 : 0;
            return `
                <li class="admin-dashboard__list-item">
                    <div>
                        <div class="admin-dashboard__list-title">${label || 'Не указан'}</div>
                        <div class="admin-dashboard__list-subtitle">${formatNumber(count)} операций</div>
                    </div>
                    <div class="admin-dashboard__list-title">${formatPercent(share)}</div>
                </li>
            `;
        }).join('');
    }

    function destroyTrendsChart(state) {
        if (state.charts && state.charts.trends) {
            state.charts.trends.destroy();
            state.charts.trends = null;
        }
    }

    function showTrendsPlaceholder(state, message) {
        destroyTrendsChart(state);

        const { trendsChart, trendsPlaceholder } = state.elements;
        if (trendsChart) {
            trendsChart.style.display = 'none';
        }
        if (trendsPlaceholder) {
            trendsPlaceholder.textContent = message;
            trendsPlaceholder.style.display = 'flex';
        }
    }

    function hideTrendsPlaceholder(state) {
        const { trendsChart, trendsPlaceholder } = state.elements;
        if (trendsChart) {
            trendsChart.style.display = 'block';
        }
        if (trendsPlaceholder) {
            trendsPlaceholder.style.display = 'none';
        }
    }

    function renderTrendsChart(state) {
        const chartLib = global.Chart;
        const { elements, trendsData = [], trendMetrics } = state;
        const points = Array.isArray(trendsData) ? trendsData : [];

        if (!elements.trendsChart || !elements.trendsPlaceholder) {
            return;
        }

        if (!chartLib) {
            showTrendsPlaceholder(state, 'Chart.js недоступен');
            return;
        }

        if (points.length === 0) {
            showTrendsPlaceholder(state, 'Нет данных для выбранного периода');
            return;
        }

        hideTrendsPlaceholder(state);

        const labels = points.map((point) => formatDate(point.date));
        const activeMetrics = trendMetrics instanceof Set ? trendMetrics : new Set(['orders', 'revenue']);

        const datasets = [];

        if (activeMetrics.has('orders')) {
            datasets.push({
                label: 'Заказы',
                data: points.map((point) => Number(point.orders) || 0),
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59, 130, 246, 0.12)',
                borderWidth: 2,
                tension: 0.25,
                fill: true,
                yAxisID: 'orders',
            });
        }

        if (activeMetrics.has('revenue')) {
            datasets.push({
                label: 'Выручка',
                data: points.map((point) => Number(point.revenue) || 0),
                borderColor: '#10b981',
                backgroundColor: 'rgba(16, 185, 129, 0.12)',
                borderWidth: 2,
                tension: 0.25,
                fill: true,
                yAxisID: 'revenue',
            });
        }

        if (datasets.length === 0) {
            showTrendsPlaceholder(state, 'Выберите хотя бы одну метрику');
            return;
        }

        const context = elements.trendsChart.getContext('2d');
        destroyTrendsChart(state);

        state.charts.trends = new chartLib(context, {
            type: 'line',
            data: {
                labels,
                datasets,
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    legend: {
                        display: false,
                    },
                    tooltip: {
                        callbacks: {
                            title: (items) => {
                                if (!items?.length) {
                                    return '';
                                }
                                const index = items[0].dataIndex;
                                const point = points[index];
                                return point ? formatDate(point.date) : '';
                            },
                            label: (contextItem) => {
                                const value = Number(contextItem.parsed.y) || 0;
                                if (contextItem.dataset.yAxisID === 'revenue') {
                                    return `${contextItem.dataset.label}: ${formatCurrency(value)}`;
                                }
                                return `${contextItem.dataset.label}: ${formatNumber(value)}`;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        ticks: {
                            autoSkip: true,
                            maxTicksLimit: 12,
                        },
                    },
                    revenue: {
                        type: 'linear',
                        display: activeMetrics.has('revenue'),
                        position: 'left',
                        ticks: {
                            callback: (value) => formatCurrency(value),
                        },
                        grid: {
                            drawOnChartArea: activeMetrics.has('orders'),
                        },
                    },
                    orders: {
                        type: 'linear',
                        display: activeMetrics.has('orders'),
                        position: 'right',
                        grid: {
                            drawOnChartArea: activeMetrics.has('revenue'),
                        },
                        ticks: {
                            callback: (value) => formatNumber(value),
                        },
                    },
                },
            },
        });
    }

    function updateTrendMetricButtons(buttons, activeMetrics) {
        if (!buttons || !activeMetrics) {
            return;
        }

        buttons.forEach((button) => {
            const metric = button.getAttribute('data-trend-metric');
            if (metric && activeMetrics.has(metric)) {
                button.classList.add('admin-dashboard__toggle--active');
            } else {
                button.classList.remove('admin-dashboard__toggle--active');
            }
        });
    }

    function toggleTrendMetric(state, metric) {
        if (!metric) {
            return;
        }

        const activeMetrics = state.trendMetrics instanceof Set ? state.trendMetrics : new Set(['orders', 'revenue']);

        if (activeMetrics.has(metric) && activeMetrics.size === 1) {
            return;
        }

        if (activeMetrics.has(metric)) {
            activeMetrics.delete(metric);
        } else {
            activeMetrics.add(metric);
        }

        state.trendMetrics = activeMetrics;
        updateTrendMetricButtons(state.elements.trendsMetricButtons, activeMetrics);
        if (!Array.isArray(state.trendsData) || state.trendsData.length === 0) {
            return;
        }
        renderTrendsChart(state);
    }

    function updateSummaryMeta(elements, summary) {
        if (!summary) {
            return;
        }

        setText(elements.summaryPeriod, `Период: ${formatDateRange(summary.period_start, summary.period_end)}`);
        setText(elements.summaryPrevious, `Предыдущий период: ${formatDateRange(summary.previous_period_start, summary.previous_period_end)}`);
        setText(elements.summaryUpdated, `Последнее обновление: ${formatDateTime(new Date())}`);
    }

    function updateMetrics(elements, summary, activeUsers, requestsOverview) {
        if (!summary || !elements.metrics) {
            return;
        }

        const shipments = Number(summary.shipments_count || 0);
        const previousShipments = Number(summary.previous_shipments || 0);
        const revenue = Number(summary.total_payments || 0);
        const previousRevenue = Number(summary.previous_revenue || 0);

        const avgOrder = Number(summary.average_check || 0);
        const previousAvg = Number(summary.previous_average_check || 0);

        setText(elements.metrics.shipments, formatNumber(shipments));
        setText(elements.metrics.shipmentsNote, `Предыдущий период: ${formatNumber(previousShipments)}`);
        updateMetricChange(elements.metrics.shipmentsChange, shipments, previousShipments);

        setText(elements.metrics.activeOrders, formatNumber(summary.active_orders));
        setText(elements.metrics.activeOrdersNote, `Предыдущий период: ${formatNumber(summary.previous_active_orders)}`);
        updateMetricChange(elements.metrics.activeOrdersChange, summary.active_orders, summary.previous_active_orders);

        setText(elements.metrics.revenue, formatCurrency(revenue));
        setText(elements.metrics.revenueNote, `Предыдущий период: ${formatCurrency(previousRevenue)}`);
        updateMetricChange(elements.metrics.revenueChange, revenue, previousRevenue);

        setText(elements.metrics.profit, formatCurrency(summary.profit));
        if (summary.profit_source === 'revenue_minus_cost') {
            setText(elements.metrics.profitNote, `Предыдущий период: ${formatCurrency(summary.previous_profit)}`);
        } else {
            setText(elements.metrics.profitNote, 'Себестоимость не найдена — показываем выручку');
        }
        updateMetricChange(elements.metrics.profitChange, summary.profit, summary.previous_profit);

        setText(elements.metrics.clientsTotal, formatNumber(summary.total_clients));
        setText(elements.metrics.clientsTotalNote, `Предыдущий период: ${formatNumber(summary.total_clients_previous)}`);
        updateMetricChange(elements.metrics.clientsTotalChange, summary.total_clients, summary.total_clients_previous);

        setText(elements.metrics.clientsNew, formatNumber(summary.new_clients));
        setText(elements.metrics.clientsNewNote, `Предыдущий период: ${formatNumber(summary.previous_new_clients)}`);
        updateMetricChange(elements.metrics.clientsNewChange, summary.new_clients, summary.previous_new_clients);

        setText(elements.metrics.returns, formatNumber(summary.returns_and_cancels ?? summary.returns_count));
        setText(
            elements.metrics.returnsNote,
            `Предыдущий период: ${formatNumber(summary.previous_returns_cancels ?? summary.previous_returns)}`,
        );
        updateMetricChange(
            elements.metrics.returnsChange,
            summary.returns_and_cancels ?? summary.returns_count,
            summary.previous_returns_cancels ?? summary.previous_returns,
        );

        setText(elements.metrics.avgOrder, formatCurrency(avgOrder));
        setText(elements.metrics.avgOrderNote, `Предыдущий период: ${formatCurrency(previousAvg)}`);
        updateMetricChange(elements.metrics.avgOrderChange, avgOrder, previousAvg);

        const requests = requestsOverview?.requests;
        if (requests) {
            setText(elements.metrics.requestsToday, formatNumber(requests.today?.current));
            setText(elements.metrics.requestsWeek, formatNumber(requests.week?.current));
            setText(elements.metrics.requestsMonth, formatNumber(requests.month?.current));

            updateMetricChange(elements.metrics.requestsTodayChange, requests.today?.current, requests.today?.previous);
            updateMetricChange(elements.metrics.requestsWeekChange, requests.week?.current, requests.week?.previous);
            updateMetricChange(elements.metrics.requestsMonthChange, requests.month?.current, requests.month?.previous);

            setText(elements.metrics.requestsNote, `Предыдущие периоды — день: ${formatNumber(requests.today?.previous)}, неделя: ${formatNumber(requests.week?.previous)}, месяц: ${formatNumber(requests.month?.previous)}`);
        } else {
            setText(elements.metrics.requestsToday, '—');
            setText(elements.metrics.requestsWeek, '—');
            setText(elements.metrics.requestsMonth, '—');
            setText(elements.metrics.requestsNote, 'Предыдущие периоды: —');
        }

        setText(elements.metrics.conversion, formatPercent(summary.conversion_rate));
        setText(elements.metrics.conversionNote, `Предыдущий период: ${formatPercent(summary.previous_conversion_rate)}`);
        updateMetricChange(elements.metrics.conversionChange, summary.conversion_rate, summary.previous_conversion_rate);

        setText(elements.metrics.activeUsers7d, formatNumber(summary.active_users_7d));
        setText(elements.metrics.activeUsers7dNote, `Предыдущий период: ${formatNumber(summary.previous_active_users_7d)}`);
        updateMetricChange(elements.metrics.activeUsers7dChange, summary.active_users_7d, summary.previous_active_users_7d);
    }

    function updateKeyMetrics(elements, summary) {
        if (!summary || !elements.keyMetrics) {
            return;
        }

        const revenue = Number(summary.total_payments || 0);
        const previousRevenue = Number(summary.previous_revenue || 0);
        const profit = Number(summary.profit || 0);
        const previousProfit = Number(summary.previous_profit || 0);
        const orders = Number(summary.shipments_count || 0);
        const previousOrders = Number(summary.previous_shipments || 0);
        const clients = Number(summary.total_clients || 0);
        const previousClients = Number(summary.total_clients_previous || 0);

        // Выручка
        setText(elements.keyMetrics.revenue, formatCurrency(revenue));
        updateMetricChange(elements.keyMetrics.revenueChange, revenue, previousRevenue);

        // Прибыль
        setText(elements.keyMetrics.profit, formatCurrency(profit));
        updateMetricChange(elements.keyMetrics.profitChange, profit, previousProfit);

        // Заказы
        setText(elements.keyMetrics.orders, formatNumber(orders));
        updateMetricChange(elements.keyMetrics.ordersChange, orders, previousOrders);

        // Клиенты
        setText(elements.keyMetrics.clients, formatNumber(clients));
        updateMetricChange(elements.keyMetrics.clientsChange, clients, previousClients);
    }

    function updateSecondaryMetrics(elements, summary) {
        if (!summary || !elements.secondaryMetrics) {
            return;
        }

        const avgOrder = Number(summary.average_check || 0);
        const previousAvg = Number(summary.previous_average_check || 0);
        const conversion = Number(summary.conversion_rate || 0);
        const previousConversion = Number(summary.previous_conversion_rate || 0);
        const returns = Number(summary.returns_and_cancels ?? summary.returns_count ?? 0);
        const previousReturns = Number(summary.previous_returns_cancels ?? summary.previous_returns ?? 0);
        const activeUsers = Number(summary.active_users_7d || 0);
        const previousActiveUsers = Number(summary.previous_active_users_7d || 0);

        setText(elements.secondaryMetrics.avgOrder, formatCurrency(avgOrder));
        updateMetricChange(elements.secondaryMetrics.avgOrderChange, avgOrder, previousAvg);

        setText(elements.secondaryMetrics.conversion, formatPercent(conversion));
        updateMetricChange(elements.secondaryMetrics.conversionChange, conversion, previousConversion);

        setText(elements.secondaryMetrics.returns, formatNumber(returns));
        updateMetricChange(elements.secondaryMetrics.returnsChange, returns, previousReturns);

        setText(elements.secondaryMetrics.activeUsers, formatNumber(activeUsers));
        updateMetricChange(elements.secondaryMetrics.activeUsersChange, activeUsers, previousActiveUsers);
    }

    function renderRevenueSparkline(container, revenueData) {
        if (!container) {
            return;
        }

        const chartLib = global.Chart;
        if (!chartLib) {
            return;
        }

        const points = Array.isArray(revenueData?.points) ? revenueData.points : [];
        if (points.length === 0) {
            return;
        }

        const labels = points.slice(-7).map(p => {
            const date = new Date(p.date);
            return date.toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit' });
        });
        const values = points.slice(-7).map(p => Number(p.amount || 0));

        // Уничтожаем существующий график, если есть
        if (container._chart) {
            container._chart.destroy();
            container._chart = null;
        }

        // Если контейнер не canvas, создаем canvas внутри
        let canvas = container;
        if (container.tagName !== 'CANVAS') {
            container.innerHTML = '';
            canvas = document.createElement('canvas');
            container.appendChild(canvas);
        }

        const ctx = canvas.getContext('2d');
        const chart = new chartLib(ctx, {
            type: 'line',
            data: {
                labels,
                datasets: [{
                    data: values,
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37, 99, 235, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4,
                    pointRadius: 0,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { enabled: false },
                },
                scales: {
                    x: { display: false },
                    y: { display: false },
                },
            },
        });
        
        // Сохраняем ссылку на график для последующего уничтожения
        container._chart = chart;
    }

    function renderProfitSparkline(container, summary) {
        if (!container) {
            return;
        }

        // Простой индикатор статуса прибыли
        const profit = Number(summary?.profit || 0);
        const isPositive = profit > 0;
        
        container.innerHTML = `
            <div style="display: flex; align-items: center; gap: 8px; height: 100%;">
                <div style="width: 8px; height: 8px; border-radius: 50%; background: ${isPositive ? '#10b981' : '#ef4444'};"></div>
                <div style="font-size: 12px; color: #64748b;">
                    ${isPositive ? 'Прибыль положительная' : 'Прибыль отрицательная'}
                </div>
            </div>
        `;
    }

    function renderOrdersStatus(container, summary) {
        if (!container) {
            return;
        }

        const active = Number(summary?.active_orders || 0);
        const total = Number(summary?.shipments_count || 0);
        const percentage = total > 0 ? (active / total) * 100 : 0;

        container.innerHTML = `
            <div style="display: flex; flex-direction: column; gap: 8px; height: 100%;">
                <div style="font-size: 12px; color: #64748b;">Активных: ${formatNumber(active)}</div>
                <div class="admin-dashboard__progress-bar" style="height: 6px;">
                    <div class="admin-dashboard__progress-fill" style="width: ${Math.min(percentage, 100)}%;"></div>
                </div>
            </div>
        `;
    }

    function renderClientsGrowth(container, summary) {
        if (!container) {
            return;
        }

        const newClients = Number(summary?.new_clients || 0);
        const previousNew = Number(summary?.previous_new_clients || 0);
        const growth = previousNew > 0 ? ((newClients - previousNew) / previousNew) * 100 : 0;

        container.innerHTML = `
            <div style="display: flex; flex-direction: column; gap: 8px; height: 100%;">
                <div style="font-size: 12px; color: #64748b;">Новых: ${formatNumber(newClients)}</div>
                <div style="font-size: 14px; font-weight: 600; color: ${growth >= 0 ? '#10b981' : '#ef4444'};">
                    ${growth >= 0 ? '+' : ''}${formatPercent(growth)}
                </div>
            </div>
        `;
    }

    function renderOnlineStats(container, data) {
        if (!container) {
            return;
        }

        const currentOnline = Number(data.current_online || 0);
        const currentVisible = Number(data.current_visible || 0);
        const peakHour = data.peak_hour ? new Date(data.peak_hour) : null;
        const peakCount = Number(data.peak_count || 0);
        const hasVisibility = data.has_visibility || false;
        
        const peakHourStr = peakHour ? peakHour.toLocaleString('ru-RU', { 
            day: '2-digit', 
            month: '2-digit', 
            hour: '2-digit', 
            minute: '2-digit' 
        }) : '—';

        container.innerHTML = `
            <div style="display: flex; flex-direction: column; gap: 16px;">
                <div style="text-align: center;">
                    <div style="font-size: 48px; font-weight: 600; color: #1d4ed8; margin-bottom: 8px;">
                        ${formatNumber(currentOnline)}
                    </div>
                    <div style="font-size: 14px; color: #64748b;">
                        пользователей онлайн
                    </div>
                    ${hasVisibility && currentVisible > 0 ? `
                        <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e2e8f0;">
                            <div style="font-size: 32px; font-weight: 600; color: #10b981; margin-bottom: 4px;">
                                ${formatNumber(currentVisible)}
                            </div>
                            <div style="font-size: 13px; color: #64748b;">
                                видимых пользователей
                            </div>
                        </div>
                    ` : ''}
                </div>
                ${peakHour ? `
                    <div style="padding-top: 16px; border-top: 1px solid #e2e8f0;">
                        <div style="font-size: 13px; color: #64748b; margin-bottom: 4px;">Пик посещаемости</div>
                        <div style="font-size: 16px; font-weight: 600; color: #0f172a;">
                            ${formatNumber(peakCount)} пользователей
                        </div>
                        <div style="font-size: 13px; color: #64748b; margin-top: 4px;">
                            ${peakHourStr}
                        </div>
                    </div>
                ` : ''}
            </div>
        `;
    }

    function renderVisitsChart(container, data) {
        if (!container) {
            return;
        }

        const hourlyVisits = Array.isArray(data.hourly_visits) ? data.hourly_visits : [];
        const hasVisibility = data.has_visibility || false;
        
        if (hourlyVisits.length === 0) {
            container.innerHTML = '<div class="admin-dashboard__empty">Нет данных о посещаемости</div>';
            return;
        }

        const chartLib = global.Chart;
        if (!chartLib) {
            container.innerHTML = '<div class="admin-dashboard__empty">Chart.js недоступен</div>';
            return;
        }

        const labels = hourlyVisits.map(v => {
            const date = new Date(v.hour);
            return date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' });
        });
        const visitValues = hourlyVisits.map(v => Number(v.count || 0));
        const visibleValues = hasVisibility ? hourlyVisits.map(v => Number(v.visible || 0)) : null;
        // Безопасный расчет максимума с защитой от пустых массивов
        const allValues = [...visitValues, ...(visibleValues || [])];
        const maxValue = allValues.length > 0 ? Math.max(...allValues, 1) : 1;

        // Уничтожаем существующий график, если есть
        if (container._chart) {
            container._chart.destroy();
            container._chart = null;
        }

        container.innerHTML = '<canvas data-role="visits-chart-canvas"></canvas>';
        const canvas = container.querySelector('[data-role="visits-chart-canvas"]');
        if (!canvas) {
            return;
        }

        const ctx = canvas.getContext('2d');
        const datasets = [{
            label: 'Посещений',
            data: visitValues,
            backgroundColor: 'rgba(37, 99, 235, 0.6)',
            borderColor: '#2563eb',
            borderWidth: 1,
        }];

        if (hasVisibility && visibleValues) {
            datasets.push({
                label: 'Видимых',
                data: visibleValues,
                backgroundColor: 'rgba(16, 185, 129, 0.6)',
                borderColor: '#10b981',
                borderWidth: 1,
            });
        }

        const chart = new chartLib(ctx, {
            type: 'bar',
            data: {
                labels,
                datasets,
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: hasVisibility,
                        position: 'top',
                    },
                    tooltip: {
                        callbacks: {
                            label: (context) => {
                                return `${context.dataset.label}: ${formatNumber(context.parsed.y)} пользователей`;
                            },
                        },
                    },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: (value) => formatNumber(value),
                        },
                    },
                    x: {
                        ticks: {
                            maxTicksLimit: 12,
                        },
                    },
                },
            },
        });
        
        // Сохраняем ссылку на график для последующего уничтожения
        container._chart = chart;
    }

    function renderProblemOrders(container, problems) {
        if (!container) {
            return;
        }

        const severityIcons = {
            critical: '<i class="fas fa-exclamation-circle" style="color:#dc2626;"></i>',
            warning: '<i class="fas fa-exclamation-triangle" style="color:#f59e0b;"></i>',
            ok: '<i class="fas fa-check-circle" style="color:#10b981;"></i>',
        };

        const problemsData = [
            { key: 'unpaid_sbp', ...problems.unpaid_sbp },
            { key: 'long_processing', ...problems.long_processing },
            { key: 'overdue_delivery', ...problems.overdue_delivery },
            { key: 'recent_returns', ...problems.recent_returns },
            { key: 'missing_coordinates', ...problems.missing_coordinates },
            { key: 'pending_acceptance', ...problems.pending_acceptance },
        ].filter(p => p.count > 0);

        if (problemsData.length === 0) {
            container.innerHTML = '<div class="admin-dashboard__alert-widget admin-dashboard__alert-widget--ok">' +
                severityIcons.ok +
                '<div class="admin-dashboard__alert-content">' +
                '<div class="admin-dashboard__alert-title">Все в порядке</div>' +
                '<div class="admin-dashboard__alert-message">Проблемных заказов не обнаружено</div>' +
                '</div></div>';
            return;
        }

        container.innerHTML = problemsData.map(problem => {
            const severity = problem.severity || 'ok';
            const amountText = problem.amount ? ` на ${formatCurrency(problem.amount)}` : '';
            return `
                <div class="admin-dashboard__alert-widget admin-dashboard__alert-widget--${severity}">
                    ${severityIcons[severity] || ''}
                    <div class="admin-dashboard__alert-content">
                        <div class="admin-dashboard__alert-title">${problem.label}</div>
                        <div class="admin-dashboard__alert-message">${problem.count} заказов${amountText}</div>
                    </div>
                </div>
            `;
        }).join('');
    }

    function renderTopWarehouses(body, warehouses) {
        if (!body) {
            return;
        }

        if (!Array.isArray(warehouses) || warehouses.length === 0) {
            body.innerHTML = '<tr><td colspan="5" class="admin-dashboard__empty">Нет данных по складам</td></tr>';
            return;
        }

        body.innerHTML = warehouses.slice(0, 10).map(warehouse => `
            <tr>
                <td>${warehouse.warehouse_name || '—'}</td>
                <td>${warehouse.city || '—'}</td>
                <td>${formatNumber(warehouse.orders_count)}</td>
                <td>${formatCurrency(warehouse.total_revenue)}</td>
                <td>${formatPercent(warehouse.revenue_share)}</td>
            </tr>
        `).join('');
    }

    function renderPaymentStats(container, data) {
        if (!container) {
            return;
        }

        const paymentTypes = Array.isArray(data.data) ? data.data : [];
        if (paymentTypes.length === 0) {
            container.innerHTML = '<div class="admin-dashboard__empty">Нет данных по оплатам</div>';
            return;
        }

        container.innerHTML = paymentTypes.map(type => {
            const share = type.revenue_share || 0;
            return `
                <div class="admin-dashboard__list-item">
                    <div>
                        <div class="admin-dashboard__list-title">${type.label}</div>
                        <div class="admin-dashboard__list-subtitle">${formatNumber(type.orders_count)} заказов | Средний чек: ${formatCurrency(type.avg_order_value)}</div>
                    </div>
                    <div>
                        <div class="admin-dashboard__list-title">${formatCurrency(type.total_revenue)}</div>
                        <div class="admin-dashboard__list-subtitle">${formatPercent(share)}</div>
                    </div>
                </div>
                <div class="admin-dashboard__progress-bar">
                    <div class="admin-dashboard__progress-fill" style="width: ${Math.min(share, 100)}%;"></div>
                </div>
            `;
        }).join('');
    }

    function renderRequestsTable(body, requests) {
        if (!body) {
            return;
        }

        if (!Array.isArray(requests) || requests.length === 0) {
            body.innerHTML = '<tr><td colspan="6" class="admin-dashboard__empty">Заявки не найдены</td></tr>';
            return;
        }

        body.innerHTML = requests.map((request) => {
            const status = mapRequestStatus(request.status);
            const type = request.type === 'delivery' ? 'Доставка' : request.type === 'return' ? 'Возврат' : 'Забор';
            return `
                <tr>
                    <td>#${request.id}</td>
                    <td>${request.client_name || '—'}</td>
                    <td><span class="admin-dashboard__status">${status}</span></td>
                    <td>${type}</td>
                    <td>${request.address || '—'}</td>
                    <td>${formatDateTime(request.requested_at)}</td>
                </tr>
            `;
        }).join('');
    }

    function renderClientsTable(body, clients) {
        if (!body) {
            return;
        }

        if (!Array.isArray(clients) || clients.length === 0) {
            body.innerHTML = '<tr><td colspan="6" class="admin-dashboard__empty">Клиенты не найдены</td></tr>';
            return;
        }

        body.innerHTML = clients.map((client) => {
            const type = client.type === 'b2b' ? 'B2B' : 'B2C';
            const statusLabel = client.status === 'active' ? 'Активный' : client.status === 'returning' ? 'Возвращающийся' : 'Новый';
            return `
                <tr>
                    <td>#${client.id}</td>
                    <td>${client.name || '—'}</td>
                    <td>${client.email || '—'}<br>${client.phone || ''}</td>
                    <td>${type}</td>
                    <td>${statusLabel}</td>
                    <td>${formatDate(client.registered_at)}</td>
                </tr>
            `;
        }).join('');
    }

    function renderReportsTable(body, reports) {
        if (!body) {
            return;
        }

        if (!Array.isArray(reports) || reports.length === 0) {
            body.innerHTML = '<tr><td colspan="6" class="admin-dashboard__empty">Отчёты не найдены</td></tr>';
            return;
        }

        body.innerHTML = reports.map((report) => `
            <tr>
                <td>${report.id}</td>
                <td>${report.type === 'weekly' ? 'Недельный' : report.type === 'monthly' ? 'Месячный' : 'Дневной'}</td>
                <td>${report.recipient}</td>
                <td>${mapReportStatus(report.status)}</td>
                <td>${report.period || '—'}</td>
                <td>${formatDateTime(report.updated_at)}</td>
            </tr>
        `).join('');
    }

    function renderClientSegments(container, segments) {
        if (!container) {
            return;
        }

        const segmentsList = ['vip', 'active', 'regular', 'sleeping', 'new'];
        const icons = {
            vip: '🌟',
            active: '⚡',
            regular: '👤',
            sleeping: '💤',
            new: '🆕',
        };

        container.innerHTML = segmentsList.map(key => {
            const segment = segments[key];
            if (!segment || segment.count === 0) {
                return '';
            }

            return `
                <div class="admin-dashboard__list-item">
                    <div>
                        <div class="admin-dashboard__list-title">${icons[key]} ${segment.label}</div>
                        <div class="admin-dashboard__list-subtitle">${formatNumber(segment.count)} клиентов</div>
                    </div>
                    <div>
                        <div class="admin-dashboard__list-title">${formatCurrency(segment.revenue)}</div>
                        <div class="admin-dashboard__list-subtitle">${formatPercent(segment.revenue_share)}</div>
                    </div>
                </div>
            `;
        }).filter(Boolean).join('');
    }

    function renderStatusFunnel(body, funnel) {
        if (!body) {
            return;
        }

        if (!Array.isArray(funnel) || funnel.length === 0) {
            body.innerHTML = '<tr><td colspan="3" class="admin-dashboard__empty">Нет данных</td></tr>';
            return;
        }

        body.innerHTML = funnel.map(status => `
            <tr>
                <td>${status.status}</td>
                <td>${formatNumber(status.orders_count)}</td>
                <td>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span>${formatPercent(status.percentage)}</span>
                        <div class="admin-dashboard__progress-bar" style="flex:1;max-width:100px;">
                            <div class="admin-dashboard__progress-fill" style="width: ${Math.min(status.percentage, 100)}%;"></div>
                        </div>
                    </div>
                </td>
            </tr>
        `).join('');
    }

    function mapRequestStatus(status) {
        const labels = {
            new: 'Новая',
            accepted: 'Принята',
            in_transit: 'В пути',
            picked_up: 'Забрана',
            delivered: 'Доставлена',
        };

        return labels[status] || status || '—';
    }

    function mapReportStatus(status) {
        const labels = {
            scheduled: 'Запланирован',
            sent: 'Отправлен',
            failed: 'Ошибка',
        };

        return labels[status] || status || '—';
    }

    function applyRequestFilters(state) {
        const data = Array.isArray(state.requestsData) ? state.requestsData : [];
        const filters = state.requestFilters || {};

        const filtered = data.filter((item) => {
            if (filters.status && item.status !== filters.status) {
                return false;
            }

            if (filters.type && item.type !== filters.type) {
                return false;
            }

            if (filters.search) {
                const needle = filters.search.toLowerCase();
                const haystack = `${item.id} ${item.client_name || ''}`.toLowerCase();
                if (!haystack.includes(needle)) {
                    return false;
                }
            }

            const requestDate = item.requested_at ? new Date(item.requested_at) : null;
            if (filters.date_from) {
                const from = new Date(filters.date_from);
                if (requestDate && requestDate < from) {
                    return false;
                }
            }

            if (filters.date_to) {
                const to = new Date(filters.date_to);
                if (requestDate && requestDate > to) {
                    return false;
                }
            }

            return true;
        });

        const sorted = [...filtered].sort((a, b) => {
            const sort = filters.sort || 'requested_at';
            if (sort === 'status') {
                return (a.status || '').localeCompare(b.status || '');
            }
            if (sort === 'client') {
                return (a.client_name || '').localeCompare(b.client_name || '');
            }
            if (sort === 'order_id') {
                return Number(b.order_id || 0) - Number(a.order_id || 0);
            }

            const dateA = new Date(a.requested_at || 0).getTime();
            const dateB = new Date(b.requested_at || 0).getTime();
            return dateB - dateA;
        });

        renderRequestsTable(state.elements.requestsBody, sorted);
        setText(state.elements.requestsTotal, `Показано ${sorted.length} заявок`);
        setText(state.elements.requestsDates, `Диапазон: ${filters.date_from || '—'} — ${filters.date_to || '—'}`);
    }

    function applyClientFilters(state) {
        const data = Array.isArray(state.clientsData) ? state.clientsData : [];
        const filters = state.clientFilters || {};

        const filtered = data.filter((client) => {
            if (filters.status && client.status !== filters.status) {
                return false;
            }

            if (filters.type && client.type !== filters.type) {
                return false;
            }

            if (filters.search) {
                const haystack = `${client.name || ''} ${client.phone || ''} ${client.email || ''}`.toLowerCase();
                if (!haystack.includes(filters.search.toLowerCase())) {
                    return false;
                }
            }

            const registered = client.registered_at ? new Date(client.registered_at) : null;
            if (filters.date_from) {
                const from = new Date(filters.date_from);
                if (registered && registered < from) {
                    return false;
                }
            }

            if (filters.date_to) {
                const to = new Date(filters.date_to);
                if (registered && registered > to) {
                    return false;
                }
            }

            return true;
        });

        const sorted = [...filtered].sort((a, b) => {
            const sort = filters.sort || 'id';
            if (sort === 'name') {
                return (a.name || '').localeCompare(b.name || '');
            }
            if (sort === 'email') {
                return (a.email || '').localeCompare(b.email || '');
            }

            return Number(b.id || 0) - Number(a.id || 0);
        });

        renderClientsTable(state.elements.clientsBody, sorted);
        setText(state.elements.clientsTotal, `Показано ${sorted.length} клиентов`);
        setText(state.elements.clientsDates, `Диапазон: ${filters.date_from || '—'} — ${filters.date_to || '—'}`);
    }

    function applyReportFilters(state) {
        const data = Array.isArray(state.reportsData) ? state.reportsData : [];
        const filters = state.reportFilters || {};

        const filtered = data.filter((report) => {
            if (filters.type && report.type !== filters.type) {
                return false;
            }

            if (filters.status && report.status !== filters.status) {
                return false;
            }

            if (filters.search) {
                const haystack = `${report.id} ${report.recipient}`.toLowerCase();
                if (!haystack.includes(filters.search.toLowerCase())) {
                    return false;
                }
            }

            const updated = report.updated_at ? new Date(report.updated_at) : null;
            if (filters.date_from) {
                const from = new Date(filters.date_from);
                if (updated && updated < from) {
                    return false;
                }
            }

            if (filters.date_to) {
                const to = new Date(filters.date_to);
                if (updated && updated > to) {
                    return false;
                }
            }

            return true;
        });

        renderReportsTable(state.elements.reportsBody, filtered);
        setText(state.elements.reportsTotal, `Показано ${filtered.length} отчётов`);
        setText(state.elements.reportsDates, `Диапазон: ${filters.date_from || '—'} — ${filters.date_to || '—'}`);
    }

    function exportDataset(scope, rows, columns, format = 'csv') {
        if (!Array.isArray(rows) || rows.length === 0) {
            alert(`Нет данных для экспорта: ${scope}`);
            return;
        }

        const separator = format === 'csv' ? ';' : ',';
        const headers = columns.map((col) => col.label).join(separator);
        const lines = rows.map((row) => columns.map((col) => {
            const value = typeof col.get === 'function' ? col.get(row) : row[col.key];
            return typeof value === 'string' ? value.replace(/\s+/g, ' ').trim() : value ?? '';
        }).join(separator));

        const content = [headers, ...lines].join('\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `${scope}.${format === 'pdf' ? 'txt' : format}`;
        link.click();
        URL.revokeObjectURL(url);
    }

    async function loadOverview(state, options = {}) {
        const { force = false } = options;
        const service = getService();
        if (!service) {
            return;
        }

        if (!force && state.loadedPanels.has('overview')) {
            return;
        }

        const elements = state.elements;
        const filters = state.filters || {};

        setHTML(elements.topClients, '<li class="admin-dashboard__muted">Загрузка…</li>');
        setHTML(elements.revenueOverview, '<div class="admin-dashboard__muted">Загрузка динамики…</div>');
        if (elements.onlineStats) {
            setHTML(elements.onlineStats, '<div class="admin-dashboard__muted">Загрузка…</div>');
        }
        if (elements.visitsChart) {
            setHTML(elements.visitsChart, '<div class="admin-dashboard__muted">Загрузка…</div>');
        }

        try {
            const [summary, clients, revenueData, activeUsers, problemOrders, requestsOverview, onlineStats] = await Promise.all([
                service.fetchSummary(filters),
                service.fetchTopClients().catch(() => []),
                service.fetchRevenueTimeseries(30).catch(() => ({ labels: [], data: [], points: [] })),
                service.fetchActiveUsers().catch(() => null),
                service.fetchProblemOrders().catch(() => ({ problems: {} })),
                service.fetchRequestsOverview().catch(() => ({})),
                (typeof service.fetchOnlineStats === 'function' ? service.fetchOnlineStats() : Promise.resolve({ current_online: 0, hourly_visits: [], has_visibility: false })).catch(() => ({ current_online: 0, hourly_visits: [], has_visibility: false })),
            ]);

            updateKeyMetrics(elements, summary);
            updateSecondaryMetrics(elements, summary);
            updateMetrics(elements, summary, activeUsers, requestsOverview);
            updateSummaryMeta(elements, summary);
            renderTopClients(elements.topClients, clients);
            renderRevenueOverview(elements.revenueOverview, revenueData);
            renderProblemOrders(elements.problemOrders, problemOrders.problems || {});
            
            if (elements.onlineStats) {
                renderOnlineStats(elements.onlineStats, onlineStats);
            }
            if (elements.visitsChart) {
                renderVisitsChart(elements.visitsChart, onlineStats);
            }

            // Рендерим графики для ключевых метрик
            if (elements.keyMetricCharts && elements.keyMetricCharts.revenue) {
                renderRevenueSparkline(elements.keyMetricCharts.revenue, revenueData);
            }
            if (elements.keyMetricCharts && elements.keyMetricCharts.profit) {
                renderProfitSparkline(elements.keyMetricCharts.profit, summary);
            }
            if (elements.keyMetricCharts && elements.keyMetricCharts.orders) {
                renderOrdersStatus(elements.keyMetricCharts.orders, summary);
            }
            if (elements.keyMetricCharts && elements.keyMetricCharts.clients) {
                renderClientsGrowth(elements.keyMetricCharts.clients, summary);
            }

            state.loadedPanels.add('overview');
        } catch (error) {
            console.error('Ошибка загрузки панели дашборда:', error);
            setHTML(elements.topClients, '<li class="admin-dashboard__empty">Не удалось загрузить клиентов</li>');
            setHTML(elements.revenueOverview, '<div class="admin-dashboard__empty">Не удалось получить данные</div>');
            if (elements.onlineStats) {
                setHTML(elements.onlineStats, '<div class="admin-dashboard__empty">Не удалось загрузить статистику онлайна</div>');
            }
            if (elements.visitsChart) {
                setHTML(elements.visitsChart, '<div class="admin-dashboard__empty">Не удалось загрузить график посещаемости</div>');
            }
        }
    }

    async function loadOrdersPanel(state, options = {}) {
        const { force = false } = options;
        const service = getService();
        if (!service) {
            return;
        }

        if (!force && state.loadedPanels.has('orders')) {
            return;
        }

        const elements = state.elements;
        const filters = state.filters || {};
        const body = elements.ordersBody;
        const totalElement = elements.ordersTotal;

        setHTML(body, '<tr><td colspan="6" class="admin-dashboard__empty">Загрузка…</td></tr>');
        setText(totalElement, 'Показано 0 заказов');
        setHTML(elements.recentOrders, '<div class="admin-dashboard__empty">Загрузка…</div>');

        try {
            const [ordersPayload, statusFunnel] = await Promise.all([
                service.fetchOrders({ page: 1, perPage: 10, sortField: 'order_date', sortDir: 'desc' }),
                service.fetchStatusFunnel(filters).catch(() => ({ funnel: [] })),
            ]);

            renderOrdersTable(body, ordersPayload.orders);
            const total = Number(ordersPayload.total) || 0;
            const shown = Array.isArray(ordersPayload.orders) ? ordersPayload.orders.length : 0;
            setText(totalElement, `Показано ${shown} из ${formatNumber(total)} заказов`);

            const recentOrders = Array.isArray(ordersPayload.orders)
                ? ordersPayload.orders.slice(0, 5)
                : [];
            renderRecentOrders(elements.recentOrders, recentOrders);
            renderStatusFunnel(elements.statusFunnel, statusFunnel.funnel || []);

            state.loadedPanels.add('orders');
        } catch (error) {
            console.error('Ошибка загрузки заказов для админки:', error);
            setHTML(body, '<tr><td colspan="6" class="admin-dashboard__empty">Не удалось загрузить список заказов</td></tr>');
            setHTML(elements.recentOrders, '<div class="admin-dashboard__empty">Не удалось загрузить недавние заказы</div>');
        }
    }

    async function loadAnalytics(state, options = {}) {
        const service = getService();
        if (!service) {
            return;
        }

        const { force = false, period } = options;
        const selectedPeriod = period || state.analyticsPeriod || 'month';
        state.analyticsPeriod = selectedPeriod;

        if (!force && state.loadedPanels.has('analytics')) {
            return;
        }

        const elements = state.elements;
        const filters = state.filters || {};

        setHTML(elements.citiesBody, '<tr><td colspan="5" class="admin-dashboard__empty">Загрузка…</td></tr>');
        setHTML(elements.paymentTypes, '<li class="admin-dashboard__muted">Загрузка…</li>');
        showTrendsPlaceholder(state, 'Данные загружаются…');

        try {
            const [cities, payments, trends, warehouses, paymentStats, clientSegments] = await Promise.all([
                service.fetchCitiesStats(),
                service.fetchPaymentTypes(),
                service.fetchTrends(selectedPeriod),
                service.fetchWarehousesStats(filters).catch(() => ({ data: [] })),
                service.fetchPaymentStats(filters).catch(() => ({ data: [] })),
                service.fetchClientSegments(filters).catch(() => ({ segments: {} })),
            ]);

            renderCitiesTable(elements.citiesBody, cities);
            renderPaymentTypes(elements.paymentTypes, payments);
            state.trendsData = Array.isArray(trends) ? trends : [];
            renderTrendsChart(state);
            setText(elements.citiesMetric, cities.metric === 'payments' ? 'По выручке' : 'По отправлениям');

            renderTopWarehouses(elements.topWarehouses, warehouses.data || []);
            renderPaymentStats(elements.paymentStats, paymentStats);
            renderClientSegments(elements.clientSegments, clientSegments.segments || {});

            state.loadedPanels.add('analytics');
        } catch (error) {
            console.error('Ошибка загрузки аналитики администратора:', error);
            setHTML(elements.citiesBody, '<tr><td colspan="5" class="admin-dashboard__empty">Не удалось загрузить данные по городам</td></tr>');
            setHTML(elements.paymentTypes, '<li class="admin-dashboard__empty">Не удалось загрузить данные по оплатам</li>');
            showTrendsPlaceholder(state, 'Не удалось загрузить тренды');
        }
    }

    async function loadRequestsPanel(state, options = {}) {
        const { force = false } = options;
        const service = getService();
        if (!service) {
            return;
        }

        if (!force && state.loadedPanels.has('requests')) {
            return;
        }

        const elements = state.elements;
        setHTML(elements.requestsBody, '<tr><td colspan="6" class="admin-dashboard__empty">Загрузка…</td></tr>');
        setText(elements.requestsTotal, 'Показано 0 заявок');

        try {
            const filters = state.requestFilters || {};
            const requests = await service.fetchPickupRequests({
                status: filters.status,
                dateFrom: filters.date_from,
                dateTo: filters.date_to,
            });

            const prepared = (requests || []).map((request, index) => ({
                ...request,
                type: request.type || (request.order_id ? 'delivery' : 'pickup'),
                client_name: request.client_name || request.contact_name || request.company_name || `Клиент ${index + 1}`,
                requested_at: request.requested_at || request.accepted_at || new Date().toISOString(),
            }));

            state.requestsData = prepared;
            applyRequestFilters(state);
            state.loadedPanels.add('requests');
        } catch (error) {
            console.error('Ошибка загрузки заявок администратора:', error);
            setHTML(elements.requestsBody, '<tr><td colspan="6" class="admin-dashboard__empty">Не удалось загрузить заявки</td></tr>');
        }
    }

    async function loadClientsPanel(state, options = {}) {
        const { force = false } = options;
        const service = getService();
        if (!service) {
            return;
        }

        if (!force && state.loadedPanels.has('clients')) {
            return;
        }

        const elements = state.elements;
        setHTML(elements.clientsBody, '<tr><td colspan="6" class="admin-dashboard__empty">Загрузка…</td></tr>');
        setText(elements.clientsTotal, 'Показано 0 клиентов');

        try {
            const clients = await service.fetchClientsList();
            const prepared = (clients || []).map((client, index) => {
                const name = [client.first_name, client.last_name].filter(Boolean).join(' ').trim() || client.email;
                const type = client.email && client.email.includes('corp') ? 'b2b' : (client.id % 2 === 0 ? 'b2b' : 'b2c');
                const statusOptions = ['new', 'active', 'returning'];
                const status = statusOptions[index % statusOptions.length];
                const registeredAt = new Date(Date.now() - index * 24 * 3600 * 1000).toISOString();
                return {
                    ...client,
                    name,
                    type,
                    status,
                    registered_at: client.registered_at || registeredAt,
                };
            });

            state.clientsData = prepared;
            applyClientFilters(state);
            state.loadedPanels.add('clients');
        } catch (error) {
            console.error('Ошибка загрузки клиентов администратора:', error);
            setHTML(elements.clientsBody, '<tr><td colspan="6" class="admin-dashboard__empty">Не удалось загрузить клиентов</td></tr>');
        }
    }

    async function loadReportsPanel(state, options = {}) {
        const { force = false } = options;
        const service = getService();
        if (!service) {
            return;
        }

        if (!force && state.loadedPanels.has('reports')) {
            return;
        }

        const elements = state.elements;
        setHTML(elements.reportsBody, '<tr><td colspan="6" class="admin-dashboard__empty">Загрузка…</td></tr>');
        setText(elements.reportsTotal, 'Показано 0 отчётов');

        try {
            const reports = await service.fetchReportsDigest();
            state.reportsData = reports || [];
            applyReportFilters(state);
            state.loadedPanels.add('reports');
        } catch (error) {
            console.error('Ошибка загрузки отчётов администратора:', error);
            setHTML(elements.reportsBody, '<tr><td colspan="6" class="admin-dashboard__empty">Не удалось загрузить отчёты</td></tr>');
        }
    }

    function switchTab(state, targetTab) {
        if (!targetTab || state.activeTab === targetTab) {
            return;
        }

        state.activeTab = targetTab;
        const { root } = state;
        const tabs = root.querySelectorAll('[data-dashboard-tab]');
        const panels = root.querySelectorAll('[data-dashboard-panel]');

        tabs.forEach((button) => {
            const name = button.getAttribute('data-dashboard-tab');
            button.classList.toggle('admin-dashboard__tab--active', name === targetTab);
        });

        panels.forEach((panel) => {
            const name = panel.getAttribute('data-dashboard-panel');
            panel.classList.toggle('admin-dashboard__panel--active', name === targetTab);
        });

        if (targetTab === 'overview') {
            loadOverview(state);
            if (state.healthWidgets && typeof state.healthWidgets.resume === 'function') {
                state.healthWidgets.resume('tab-switch');
            }
        } else if (targetTab === 'orders') {
            if (state.healthWidgets && typeof state.healthWidgets.pause === 'function') {
                state.healthWidgets.pause('tab-switch');
            }
            loadOrdersPanel(state);
        } else if (targetTab === 'requests') {
            if (state.healthWidgets && typeof state.healthWidgets.pause === 'function') {
                state.healthWidgets.pause('tab-switch');
            }
            loadRequestsPanel(state);
        } else if (targetTab === 'clients') {
            if (state.healthWidgets && typeof state.healthWidgets.pause === 'function') {
                state.healthWidgets.pause('tab-switch');
            }
            loadClientsPanel(state);
        } else if (targetTab === 'reports') {
            if (state.healthWidgets && typeof state.healthWidgets.pause === 'function') {
                state.healthWidgets.pause('tab-switch');
            }
            loadReportsPanel(state);
        } else if (targetTab === 'analytics') {
            if (state.healthWidgets && typeof state.healthWidgets.pause === 'function') {
                state.healthWidgets.pause('tab-switch');
            }
            loadAnalytics(state);
        } else if (state.healthWidgets && typeof state.healthWidgets.pause === 'function') {
            state.healthWidgets.pause('tab-switch');
        }
    }

    function collectElements(root) {
        return {
            topClients: root.querySelector('[data-role="top-clients"]'),
            recentOrders: root.querySelector('[data-role="recent-orders"]'),
            revenueOverview: root.querySelector('[data-role="revenue-overview"]'),
            onlineStats: root.querySelector('[data-role="online-stats"]'),
            visitsChart: root.querySelector('[data-role="visits-chart"]'),
            systemHealthContainer: root.querySelector('[data-role="system-health-widgets"]'),
            systemHealthStatus: root.querySelector('[data-field="system-health-status"]'),
            systemHealthRefresh: root.querySelector('[data-action="refresh-system-health"]'),
            ordersBody: root.querySelector('[data-role="orders-body"]'),
            ordersTotal: root.querySelector('[data-role="orders-total"]'),
            citiesBody: root.querySelector('[data-role="cities-body"]'),
            paymentTypes: root.querySelector('[data-role="payment-types"]'),
            trendsChart: root.querySelector('[data-role="trends-chart"]'),
            trendsPlaceholder: root.querySelector('[data-role="trends-placeholder"]'),
            trendsMetricButtons: root.querySelectorAll('[data-trend-metric]'),
            citiesMetric: root.querySelector('[data-field="cities-metric"]'),
            summaryPeriod: root.querySelector('[data-field="summary-period"]'),
            summaryPrevious: root.querySelector('[data-field="summary-previous"]'),
            summaryUpdated: root.querySelector('[data-field="summary-updated"]'),
            problemOrders: root.querySelector('[data-role="problem-orders"]'),
            topWarehouses: root.querySelector('[data-role="top-warehouses"]'),
            paymentStats: root.querySelector('[data-role="payment-stats"]'),
            clientSegments: root.querySelector('[data-role="client-segments"]'),
            statusFunnel: root.querySelector('[data-role="status-funnel"]'),
            filtersBody: root.querySelector('[data-role="filters-body"]'),
            requestsBody: root.querySelector('[data-role="requests-body"]'),
            requestsTotal: root.querySelector('[data-role="requests-total"]'),
            requestsDates: root.querySelector('[data-role="requests-dates"]'),
            clientsBody: root.querySelector('[data-role="clients-body"]'),
            clientsTotal: root.querySelector('[data-role="clients-total"]'),
            clientsDates: root.querySelector('[data-role="clients-dates"]'),
            reportsBody: root.querySelector('[data-role="reports-body"]'),
            reportsTotal: root.querySelector('[data-role="reports-total"]'),
            reportsDates: root.querySelector('[data-role="reports-dates"]'),
            keyMetrics: {
                revenue: root.querySelector('[data-field="key-metric-revenue"]'),
                revenueChange: root.querySelector('[data-field="key-metric-revenue-change"]'),
                profit: root.querySelector('[data-field="key-metric-profit"]'),
                profitChange: root.querySelector('[data-field="key-metric-profit-change"]'),
                orders: root.querySelector('[data-field="key-metric-orders"]'),
                ordersChange: root.querySelector('[data-field="key-metric-orders-change"]'),
                clients: root.querySelector('[data-field="key-metric-clients"]'),
                clientsChange: root.querySelector('[data-field="key-metric-clients-change"]'),
            },
            keyMetricCharts: {
                revenue: root.querySelector('[data-role="revenue-sparkline"]'),
                profit: root.querySelector('[data-role="profit-sparkline"]'),
                orders: root.querySelector('[data-role="orders-status"]'),
                clients: root.querySelector('[data-role="clients-growth"]'),
            },
            secondaryMetrics: {
                avgOrder: root.querySelector('[data-field="secondary-avg-order"]'),
                avgOrderChange: root.querySelector('[data-field="secondary-avg-order-change"]'),
                conversion: root.querySelector('[data-field="secondary-conversion"]'),
                conversionChange: root.querySelector('[data-field="secondary-conversion-change"]'),
                returns: root.querySelector('[data-field="secondary-returns"]'),
                returnsChange: root.querySelector('[data-field="secondary-returns-change"]'),
                activeUsers: root.querySelector('[data-field="secondary-active-users"]'),
                activeUsersChange: root.querySelector('[data-field="secondary-active-users-change"]'),
            },
            metrics: {
                shipments: root.querySelector('[data-field="metric-shipments"]'),
                shipmentsChange: root.querySelector('[data-field="metric-shipments-change"]'),
                shipmentsNote: root.querySelector('[data-field="metric-shipments-note"]'),
                activeOrders: root.querySelector('[data-field="metric-active-orders"]'),
                activeOrdersChange: root.querySelector('[data-field="metric-active-orders-change"]'),
                activeOrdersNote: root.querySelector('[data-field="metric-active-orders-note"]'),
                revenue: root.querySelector('[data-field="metric-revenue"]'),
                revenueChange: root.querySelector('[data-field="metric-revenue-change"]'),
                revenueNote: root.querySelector('[data-field="metric-revenue-note"]'),
                profit: root.querySelector('[data-field="metric-profit"]'),
                profitChange: root.querySelector('[data-field="metric-profit-change"]'),
                profitNote: root.querySelector('[data-field="metric-profit-note"]'),
                clientsTotal: root.querySelector('[data-field="metric-clients-total"]'),
                clientsTotalChange: root.querySelector('[data-field="metric-clients-total-change"]'),
                clientsTotalNote: root.querySelector('[data-field="metric-clients-total-note"]'),
                clientsNew: root.querySelector('[data-field="metric-clients-new"]'),
                clientsNewChange: root.querySelector('[data-field="metric-clients-new-change"]'),
                clientsNewNote: root.querySelector('[data-field="metric-clients-new-note"]'),
                returns: root.querySelector('[data-field="metric-returns"]'),
                returnsChange: root.querySelector('[data-field="metric-returns-change"]'),
                returnsNote: root.querySelector('[data-field="metric-returns-note"]'),
                avgOrder: root.querySelector('[data-field="metric-avg-order"]'),
                avgOrderChange: root.querySelector('[data-field="metric-avg-order-change"]'),
                avgOrderNote: root.querySelector('[data-field="metric-avg-order-note"]'),
                requestsToday: root.querySelector('[data-field="metric-requests-today"]'),
                requestsTodayChange: root.querySelector('[data-field="metric-requests-today-change"]'),
                requestsWeek: root.querySelector('[data-field="metric-requests-week"]'),
                requestsWeekChange: root.querySelector('[data-field="metric-requests-week-change"]'),
                requestsMonth: root.querySelector('[data-field="metric-requests-month"]'),
                requestsMonthChange: root.querySelector('[data-field="metric-requests-month-change"]'),
                requestsNote: root.querySelector('[data-field="metric-requests-note"]'),
                conversion: root.querySelector('[data-field="metric-conversion"]'),
                conversionChange: root.querySelector('[data-field="metric-conversion-change"]'),
                conversionNote: root.querySelector('[data-field="metric-conversion-note"]'),
                activeUsers7d: root.querySelector('[data-field="metric-active-users-7d"]'),
                activeUsers7dChange: root.querySelector('[data-field="metric-active-users-7d-change"]'),
                activeUsers7dNote: root.querySelector('[data-field="metric-active-users-7d-note"]'),
            },
        };
    }

    function applyDatePreset(preset, state) {
        const today = new Date();
        const filterInputs = state.root.querySelectorAll('[data-filter]');
        let dateFrom, dateTo;

        const dayMs = 24 * 60 * 60 * 1000;

        switch (preset) {
            case 'today':
                dateFrom = dateTo = today.toISOString().slice(0, 10);
                break;
            case 'week':
                dateFrom = new Date(today.getTime() - 6 * dayMs).toISOString().slice(0, 10);
                dateTo = today.toISOString().slice(0, 10);
                break;
            case 'month':
                dateFrom = new Date(today.getTime() - 29 * dayMs).toISOString().slice(0, 10);
                dateTo = today.toISOString().slice(0, 10);
                break;
            case 'quarter':
                const quarter = Math.floor(today.getMonth() / 3);
                dateFrom = new Date(today.getFullYear(), quarter * 3, 1).toISOString().slice(0, 10);
                dateTo = today.toISOString().slice(0, 10);
                break;
            case 'year':
                dateFrom = new Date(today.getFullYear(), 0, 1).toISOString().slice(0, 10);
                dateTo = today.toISOString().slice(0, 10);
                break;
        }

        state.periodPreset = preset;

        filterInputs.forEach(input => {
            if (input.getAttribute('data-filter') === 'date_from') {
                input.value = dateFrom;
            } else if (input.getAttribute('data-filter') === 'date_to') {
                input.value = dateTo;
            }
        });
    }

    function collectFilters(root) {
        const filters = {};
        const filterInputs = root.querySelectorAll('[data-filter]');

        filterInputs.forEach(input => {
            const key = input.getAttribute('data-filter');
            const value = input.value.trim();
            if (!value) {
                return;
            }

            if (key === 'warehouse' || key === 'warehouses') {
                filters.warehouse = value;
                filters.warehouses = value;
                return;
            }

            filters[key] = value;
        });

        return filters;
    }

    function collectPanelFilters(root, attribute) {
        const filters = {};
        const selector = `[data-${attribute}-filter]`;
        const inputs = root.querySelectorAll(selector);

        inputs.forEach((input) => {
            const filterKey = input.getAttribute(`data-${attribute}-filter`);
            const value = input.value.trim();
            if (value) {
                filters[filterKey] = value;
            }
        });

        return filters;
    }

    function initializeAdminDashboard() {
        const root = document.querySelector('[data-admin-dashboard]');
        if (!root) {
            return;
        }

        const service = getService();
        if (!service) {
            return;
        }

        const existingState = root[STATE_KEY];
        if (existingState && existingState.cleanup) {
            existingState.cleanup();
        }

        const state = {
            root,
            activeTab: 'overview',
            loadedPanels: new Set(),
            analyticsPeriod: 'month',
            elements: collectElements(root),
            healthWidgets: null,
            charts: { trends: null },
            filters: {},
            requestFilters: {},
            clientFilters: {},
            reportFilters: {},
            requestsData: [],
            clientsData: [],
            reportsData: [],
            trendsData: [],
            trendMetrics: new Set(['orders', 'revenue']),
            periodPreset: 'month',
        };

        applyDatePreset('month', state);
        state.filters = collectFilters(root);
        state.filters.period = state.periodPreset;

        // Фильтры
        const toggleFiltersBtn = root.querySelector('[data-action="toggle-filters"]');
        if (toggleFiltersBtn && state.elements.filtersBody) {
            toggleFiltersBtn.addEventListener('click', () => {
                const isVisible = state.elements.filtersBody.style.display !== 'none';
                state.elements.filtersBody.style.display = isVisible ? 'none' : 'flex';
                toggleFiltersBtn.querySelector('span').textContent = isVisible ? 'Показать фильтры' : 'Скрыть фильтры';
            });
        }

        const applyFiltersBtn = root.querySelector('[data-action="apply-filters"]');
        if (applyFiltersBtn) {
            applyFiltersBtn.addEventListener('click', () => {
                const collected = collectFilters(root);
                const dateFromValue = collected.date_from ? new Date(collected.date_from) : null;
                const dateToValue = collected.date_to ? new Date(collected.date_to) : null;

                if (!state.periodPreset && dateFromValue && dateToValue) {
                    state.periodPreset = 'custom';
                }

                if (state.periodPreset) {
                    collected.period = state.periodPreset;
                }

                if (dateFromValue instanceof Date && dateToValue instanceof Date && !Number.isNaN(dateFromValue.getTime()) && !Number.isNaN(dateToValue.getTime())) {
                    const diffDays = Math.max(0, Math.round((dateToValue - dateFromValue) / (24 * 60 * 60 * 1000)));
                    collected.period_days = diffDays + 1;
                }

                state.filters = collected;
                state.loadedPanels.delete('overview');
                state.loadedPanels.delete('orders');
                state.loadedPanels.delete('analytics');

                // Перезагружаем текущую активную вкладку
                if (state.activeTab === 'overview') {
                    loadOverview(state, { force: true });
                } else if (state.activeTab === 'orders') {
                    loadOrdersPanel(state, { force: true });
                } else if (state.activeTab === 'analytics') {
                    loadAnalytics(state, { force: true });
                }
            });
        }

        const resetFiltersBtn = root.querySelector('[data-action="reset-filters"]');
        if (resetFiltersBtn) {
            resetFiltersBtn.addEventListener('click', () => {
                const filterInputs = root.querySelectorAll('[data-filter]');
                filterInputs.forEach(input => {
                    input.value = '';
                });
                state.periodPreset = 'month';
                applyDatePreset('month', state);
                state.filters = collectFilters(root);
                state.filters.period = state.periodPreset;
                state.loadedPanels.delete('overview');
                state.loadedPanels.delete('orders');
                state.loadedPanels.delete('analytics');

                // Перезагружаем текущую активную вкладку
                if (state.activeTab === 'overview') {
                    loadOverview(state, { force: true });
                } else if (state.activeTab === 'orders') {
                    loadOrdersPanel(state, { force: true });
                } else if (state.activeTab === 'analytics') {
                    loadAnalytics(state, { force: true });
                }
            });
        }

        const presetButtons = root.querySelectorAll('[data-preset]');
        presetButtons.forEach(button => {
            button.addEventListener('click', () => {
                const preset = button.getAttribute('data-preset');
                applyDatePreset(preset, state);
            });
        });

        const handleRequestFilterChange = () => {
            state.requestFilters = collectPanelFilters(root, 'request');
            if (state.loadedPanels.has('requests')) {
                applyRequestFilters(state);
            }
        };

        const handleClientFilterChange = () => {
            state.clientFilters = collectPanelFilters(root, 'client');
            if (state.loadedPanels.has('clients')) {
                applyClientFilters(state);
            }
        };

        const handleReportFilterChange = () => {
            state.reportFilters = collectPanelFilters(root, 'report');
            if (state.loadedPanels.has('reports')) {
                applyReportFilters(state);
            }
        };

        root.querySelectorAll('[data-request-filter]').forEach((input) => {
            const eventName = input.type === 'search' ? 'input' : 'change';
            input.addEventListener(eventName, handleRequestFilterChange);
        });

        root.querySelectorAll('[data-client-filter]').forEach((input) => {
            const eventName = input.type === 'search' ? 'input' : 'change';
            input.addEventListener(eventName, handleClientFilterChange);
        });

        root.querySelectorAll('[data-report-filter]').forEach((input) => {
            const eventName = input.type === 'search' ? 'input' : 'change';
            input.addEventListener(eventName, handleReportFilterChange);
        });

        const refreshProblemsBtn = root.querySelector('[data-action="refresh-problems"]');
        if (refreshProblemsBtn) {
            refreshProblemsBtn.addEventListener('click', () => {
                state.loadedPanels.delete('overview');
                loadOverview(state, { force: true });
            });
        }

        const tabButtons = root.querySelectorAll('[data-dashboard-tab]');
        tabButtons.forEach((button) => {
            button.addEventListener('click', () => {
                const target = button.getAttribute('data-dashboard-tab');
                switchTab(state, target);
            });
        });

        if (global.SystemHealthWidgets && state.elements.systemHealthContainer) {
            state.healthWidgets = global.SystemHealthWidgets.create({
                container: state.elements.systemHealthContainer,
                statusLabel: state.elements.systemHealthStatus,
                refreshButton: state.elements.systemHealthRefresh,
            });
            if (state.healthWidgets && typeof state.healthWidgets.resume === 'function') {
                state.healthWidgets.resume('init');
            }
        }

        const refreshButton = root.querySelector('[data-action="refresh-dashboard"]');
        if (refreshButton) {
            refreshButton.addEventListener('click', () => {
                state.loadedPanels.delete('overview');
                loadOverview(state, { force: true });
                if (state.activeTab === 'overview' && state.healthWidgets && typeof state.healthWidgets.refresh === 'function') {
                    state.healthWidgets.refresh('dashboard-button');
                }
            });
        }

        const recentButton = root.querySelector('[data-action="reload-recent"]');
        if (recentButton) {
            recentButton.addEventListener('click', () => {
                loadOverview(state, { force: true });
            });
        }

        const ordersButton = root.querySelector('[data-action="reload-orders"]');
        if (ordersButton) {
            ordersButton.addEventListener('click', () => {
                state.loadedPanels.delete('orders');
                loadOrdersPanel(state, { force: true });
            });
        }

        const trendsSelect = root.querySelector('[data-action="change-trends-period"]');
        if (trendsSelect) {
            trendsSelect.addEventListener('change', (event) => {
                const selected = event.target.value;
                state.loadedPanels.delete('analytics');
                loadAnalytics(state, { force: true, period: selected });
            });
        }

        if (state.elements.trendsMetricButtons && state.elements.trendsMetricButtons.forEach) {
            updateTrendMetricButtons(state.elements.trendsMetricButtons, state.trendMetrics);
            state.elements.trendsMetricButtons.forEach((button) => {
                button.addEventListener('click', () => {
                    const metric = button.getAttribute('data-trend-metric');
                    toggleTrendMetric(state, metric);
                });
            });
        }

        const refreshRequestsBtn = root.querySelector('[data-action="refresh-requests"]');
        if (refreshRequestsBtn) {
            refreshRequestsBtn.addEventListener('click', () => {
                state.loadedPanels.delete('requests');
                loadRequestsPanel(state, { force: true });
            });
        }

        const refreshClientsBtn = root.querySelector('[data-action="refresh-clients"]');
        if (refreshClientsBtn) {
            refreshClientsBtn.addEventListener('click', () => {
                state.loadedPanels.delete('clients');
                loadClientsPanel(state, { force: true });
            });
        }

        const refreshReportsBtn = root.querySelector('[data-action="refresh-reports"]');
        if (refreshReportsBtn) {
            refreshReportsBtn.addEventListener('click', () => {
                state.loadedPanels.delete('reports');
                loadReportsPanel(state, { force: true });
            });
        }

        const refreshOnlineBtn = root.querySelector('[data-action="refresh-online"]');
        if (refreshOnlineBtn) {
            refreshOnlineBtn.addEventListener('click', () => {
                const service = getService();
                if (service && typeof service.fetchOnlineStats === 'function') {
                    service.fetchOnlineStats()
                        .then((data) => {
                            renderOnlineStats(state.elements.onlineStats, data);
                            renderVisitsChart(state.elements.visitsChart, data);
                        })
                        .catch((error) => {
                            console.error('Ошибка обновления статистики онлайна:', error);
                        });
                } else {
                    console.warn('fetchOnlineStats недоступна в AccountantDataService');
                }
            });
        }

        const exportConfigs = [
            {
                selector: '[data-action="export-requests"]',
                scope: 'requests',
                columns: [
                    { key: 'id', label: 'ID' },
                    { key: 'client_name', label: 'Клиент' },
                    { key: 'status', label: 'Статус', get: (row) => mapRequestStatus(row.status) },
                    { key: 'type', label: 'Тип' },
                    { key: 'address', label: 'Адрес' },
                    { key: 'requested_at', label: 'Дата' },
                ],
                getter: () => state.requestsData,
            },
            {
                selector: '[data-action="export-clients"]',
                scope: 'clients',
                columns: [
                    { key: 'id', label: 'ID' },
                    { key: 'name', label: 'Имя' },
                    { key: 'email', label: 'Email' },
                    { key: 'phone', label: 'Телефон' },
                    { key: 'type', label: 'Тип' },
                    { key: 'status', label: 'Статус' },
                ],
                getter: () => state.clientsData,
            },
            {
                selector: '[data-action="export-reports"]',
                scope: 'reports',
                columns: [
                    { key: 'id', label: 'ID' },
                    { key: 'type', label: 'Тип' },
                    { key: 'recipient', label: 'Получатель' },
                    { key: 'status', label: 'Статус', get: (row) => mapReportStatus(row.status) },
                    { key: 'period', label: 'Период' },
                    { key: 'updated_at', label: 'Обновлён' },
                ],
                getter: () => state.reportsData,
            },
        ];

        exportConfigs.forEach((config) => {
            root.querySelectorAll(config.selector).forEach((button) => {
                button.addEventListener('click', () => {
                    const format = button.getAttribute('data-format') || 'csv';
                    const rows = config.getter();
                    exportDataset(config.scope, rows, config.columns, format);
                });
            });
        });

        const autosendButtons = [
            { selector: '[data-action="requests-autosend"]', message: 'Настройка автоматической отправки отчётов по заявкам будет доступна позже.' },
            { selector: '[data-action="clients-autosend"]', message: 'Автосообщения клиентам пока в разработке, скоро появится настройка.' },
            { selector: '[data-action="reports-autosend"]', message: 'Автоотправка отчётов подключится после подтверждения email-канала.' },
        ];

        autosendButtons.forEach((item) => {
            const button = root.querySelector(item.selector);
            if (button) {
                button.addEventListener('click', () => {
                    alert(item.message);
                });
            }
        });

        state.cleanup = () => {
            if (state.healthWidgets && typeof state.healthWidgets.destroy === 'function') {
                state.healthWidgets.destroy();
            }
            destroyTrendsChart(state);
        };

        root[STATE_KEY] = state;

        loadOverview(state, { force: true });
        switchTab(state, 'overview');
    }

    global.initializeAdminDashboard = initializeAdminDashboard;
})(window);
