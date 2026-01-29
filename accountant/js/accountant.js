// Современный интерфейс бухгалтера
class AccountantApp {
    constructor() {
        this.currentSection = 'dashboard';
        this.currentPage = 1;
        this.pageSize = 20;
        this.sortField = 'order_date';
        this.sortDirection = 'desc';
        this.filters = {};
        this.selectedPeriod = 'month';
        this.selectedWarehouses = [];
        this.periodButtons = [];
        this.customRangeContainer = null;
        this.warehouseSelect = null;
        this.charts = {};
        this.cityMap = null;
        this.cityMarkersLayer = null;

        this.activeUsersTimer = null;
        this.activeUsersIntervalMs = 60000;

        this.refreshTimer = null;
        this.autoRefreshIntervalMs = 120000;
        this.lastUpdatedElement = null;

        this.dataService = window.AccountantDataService || null;

        // Параметры для работы с клиентами
        this.clientSearchQuery = '';
        this.clientSort = 'name';

        // Параметры для работы с долгами
        this.expandedDebtClients = new Set();

        this.init();
    }

    init() {
        this.cacheDomElements();
        this.setupPeriodControls();
        this.setupNavigation();
        this.setupEventListeners();
        this.loadWarehouseOptions();
        this.startActiveUsersUpdates();
        this.loadDashboard().finally(() => {
            this.restartAutoRefresh();
        });
    }

    cacheDomElements() {
        this.lastUpdatedElement = document.getElementById('lastUpdated');
        this.periodButtons = Array.from(document.querySelectorAll('.period-toggle-btn'));
        this.customRangeContainer = document.getElementById('customDateRange');
        this.warehouseSelect = document.getElementById('warehouseFilter');
    }

    setupPeriodControls() {
        this.updatePeriodButtonsState();
        this.toggleCustomRangeVisibility();
    }

    updatePeriodButtonsState() {
        if (!Array.isArray(this.periodButtons) || this.periodButtons.length === 0) {
            return;
        }

        this.periodButtons.forEach((btn) => {
            if (!btn || !(btn instanceof HTMLElement)) {
                return;
            }

            if (btn.dataset.period === this.selectedPeriod) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
    }

    toggleCustomRangeVisibility() {
        if (!this.customRangeContainer) {
            return;
        }

        if (this.selectedPeriod === 'custom') {
            this.customRangeContainer.style.display = 'flex';
        } else {
            this.customRangeContainer.style.display = 'none';
        }
    }

    async loadWarehouseOptions() {
        if (!this.warehouseSelect) {
            return;
        }

        try {
            this.warehouseSelect.innerHTML = '';
            const response = await fetch('../warehouses.php');
            const data = await response.json();

            if (Array.isArray(data) && data.length > 0) {
                const fragment = document.createDocumentFragment();

                data.forEach((item) => {
                    const name = typeof item === 'string' ? item : item?.name;
                    if (!name) {
                        return;
                    }

                    const option = document.createElement('option');
                    option.value = name;
                    option.textContent = name;
                    option.selected = this.selectedWarehouses.includes(name);
                    fragment.appendChild(option);
                });

                this.warehouseSelect.appendChild(fragment);
            } else {
                const option = document.createElement('option');
                option.value = '';
                option.textContent = 'Склады не найдены';
                option.disabled = true;
                option.selected = true;
                this.warehouseSelect.appendChild(option);
            }
        } catch (error) {
            console.error('Ошибка загрузки списка складов:', error);
            this.warehouseSelect.innerHTML = '';
            const option = document.createElement('option');
            option.value = '';
            option.textContent = 'Не удалось загрузить';
            option.disabled = true;
            option.selected = true;
            this.warehouseSelect.appendChild(option);
        }

        this.updateSelectedWarehouses();
    }

    updateSelectedWarehouses() {
        if (!this.warehouseSelect) {
            this.selectedWarehouses = [];
            return;
        }

        this.selectedWarehouses = Array.from(this.warehouseSelect.selectedOptions || [])
            .map((option) => option.value)
            .filter((value) => Boolean(value));
    }

    getDateFilters() {
        const today = new Date();
        let dateFrom = '';
        let dateTo = '';
        let dateField = 'submission_date';

        switch (this.selectedPeriod) {
            case 'day': {
                dateFrom = this.formatDateForFilter(today);
                dateTo = dateFrom;
                dateField = 'submission_date';
                break;
            }
            case 'week': {
                const start = new Date(today);
                start.setDate(today.getDate() - 6);
                dateFrom = this.formatDateForFilter(start);
                dateTo = this.formatDateForFilter(today);
                dateField = 'submission_date';
                break;
            }
            case 'month': {
                const start = new Date(today.getFullYear(), today.getMonth(), 1);
                const end = new Date(today.getFullYear(), today.getMonth() + 1, 0);
                dateFrom = this.formatDateForFilter(start);
                dateTo = this.formatDateForFilter(end);
                dateField = 'order_date';
                break;
            }
            case 'custom': {
                const fromInput = document.getElementById('dateFrom');
                const toInput = document.getElementById('dateTo');
                dateFrom = fromInput ? fromInput.value : '';
                dateTo = toInput ? toInput.value : '';
                dateField = 'submission_date';
                break;
            }
            default: {
                dateFrom = '';
                dateTo = '';
                dateField = 'submission_date';
            }
        }

        return { dateFrom, dateTo, dateField };
    }

    formatDateForFilter(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    updateLastUpdatedTimestamp() {
        if (!this.lastUpdatedElement) {
            this.lastUpdatedElement = document.getElementById('lastUpdated');
        }

        if (!this.lastUpdatedElement) {
            return;
        }

        const now = new Date();
        this.lastUpdatedElement.textContent = `Обновлено: ${now.toLocaleString('ru-RU', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        })}`;
    }

    clearAutoRefresh() {
        if (this.refreshTimer) {
            clearInterval(this.refreshTimer);
            this.refreshTimer = null;
        }
    }

    restartAutoRefresh() {
        this.clearAutoRefresh();
        this.refreshTimer = setInterval(() => {
            this.refreshCurrentSection();
        }, this.autoRefreshIntervalMs);
    }

    setupNavigation() {
        const navItems = document.querySelectorAll('.nav-item');
        navItems.forEach(item => {
            item.addEventListener('click', async (e) => {
                e.preventDefault();
                const section = item.dataset.section;
                await this.switchSection(section);

                // Обновляем активные состояния
                navItems.forEach(nav => nav.classList.remove('active'));
                item.classList.add('active');
            });
        });

        // Обработчики для ссылок "Посмотреть все"
        document.querySelectorAll('.view-all-link').forEach(link => {
            link.addEventListener('click', async (e) => {
                e.preventDefault();
                const section = link.dataset.section;
                if (section) {
                    await this.switchSection(section);
                    document.querySelector(`[data-section="${section}"]`).classList.add('active');
                    document.querySelectorAll('.nav-item').forEach(nav => {
                        if (nav.dataset.section !== section) {
                            nav.classList.remove('active');
                        }
                    });
                }
            });
        });
    }

    setupEventListeners() {
        // Кнопки в заголовке
        document.getElementById('refreshBtn').addEventListener('click', () => {
            this.refreshCurrentSection({ showToast: true }).finally(() => this.restartAutoRefresh());
        });

        document.getElementById('exportBtn').addEventListener('click', () => {
            this.exportData();
        });

        // Фильтры заказов
        if (Array.isArray(this.periodButtons) && this.periodButtons.length) {
            this.periodButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    const period = btn.dataset.period || 'custom';
                    this.selectedPeriod = period;
                    this.updatePeriodButtonsState();
                    this.toggleCustomRangeVisibility();
                });
            });
        }

        if (this.warehouseSelect) {
            this.warehouseSelect.addEventListener('change', () => {
                this.updateSelectedWarehouses();
            });
        }

        document.getElementById('applyFilters').addEventListener('click', () => {
            this.applyFilters();
        });

        document.getElementById('resetFilters').addEventListener('click', () => {
            this.resetFilters();
        });

        // Пагинация
        document.getElementById('prevPage').addEventListener('click', () => {
            if (this.currentPage > 1) {
                this.currentPage--;
                this.loadOrders();
            }
        });

        document.getElementById('nextPage').addEventListener('click', () => {
            this.currentPage++;
            this.loadOrders();
        });

        // Модальные окна
        document.querySelectorAll('.modal-close').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const modal = e.target.closest('.modal');
                this.closeModal(modal);
            });
        });

        // Форма редактирования платежа
        document.getElementById('editPaymentForm').addEventListener('submit', (e) => {
            e.preventDefault();
            this.savePaymentEdit();
        });

        // Аналитика - переключение периодов
        document.querySelectorAll('.period-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.period-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                this.loadAnalytics(btn.dataset.period);
            });
        });

        const revenuePeriodSelect = document.getElementById('revenueChartPeriod');
        if (revenuePeriodSelect) {
            revenuePeriodSelect.addEventListener('change', async (event) => {
                const selectedPeriod = parseInt(event.target.value, 10) || 30;
                try {
                    const revenueData = await this.fetchRevenueData(selectedPeriod);
                    this.createRevenueChart(revenueData);
                } catch (error) {
                    console.error('Ошибка обновления графика выручки:', error);
                }
            });
        }

        const warehousePeriodSelect = document.getElementById('warehouseStatsPeriod');
        if (warehousePeriodSelect) {
            warehousePeriodSelect.addEventListener('change', async (event) => {
                const selectedPeriod = parseInt(event.target.value, 10) || 30;
                await this.loadWarehouseStats({ period: selectedPeriod });
            });
        }

        // Поиск клиентов
        document.getElementById('clientSearch').addEventListener('input', (e) => {
            this.searchClients(e.target.value);
        });

        // Сортировка клиентов
        document.getElementById('clientSort').addEventListener('change', (e) => {
            this.sortClients(e.target.value);
        });
    }

    async switchSection(sectionName) {
        if (!sectionName) {
            return;
        }

        const targetSection = document.getElementById(`${sectionName}-section`);
        if (!targetSection) {
            console.warn(`Секция "${sectionName}" не найдена`);
            return;
        }

        // Скрываем все секции
        document.querySelectorAll('.content-section').forEach(section => {
            section.classList.remove('active');
        });

        // Показываем выбранную секцию
        targetSection.classList.add('active');
        this.currentSection = sectionName;

        // Обновляем заголовок
        this.updatePageHeader(sectionName);

        this.clearAutoRefresh();

        // Загружаем данные для секции
        await this.loadSectionData(sectionName);

        this.restartAutoRefresh();
    }

    updatePageHeader(sectionName) {
        const titles = {
            dashboard: { title: 'Дашборд', subtitle: 'Обзор финансовых показателей' },
            orders: { title: 'Заказы', subtitle: 'Управление заказами и платежами' },
            reports: { title: 'Отчёты', subtitle: 'Формирование отчётов' },
            analytics: { title: 'Аналитика', subtitle: 'Анализ данных и трендов' },
            clients: { title: 'Клиенты', subtitle: 'Информация о клиентах' },
            debts: { title: 'Долги', subtitle: 'Контроль долгов клиентов' },
            settings: { title: 'Настройки', subtitle: 'Настройки системы' }
        };

        const config = titles[sectionName] || { title: 'Панель', subtitle: '' };
        document.getElementById('pageTitle').textContent = config.title;
        document.getElementById('pageSubtitle').textContent = config.subtitle;
    }

    async loadSectionData(sectionName) {
        let loaded = false;

        switch (sectionName) {
            case 'dashboard':
                await this.loadDashboard();
                loaded = true;
                break;
            case 'orders':
                await this.loadOrders();
                loaded = true;
                break;
            case 'reports':
                await this.loadReports();
                loaded = true;
                break;
            case 'analytics':
                await this.loadAnalytics('month');
                loaded = true;
                break;
            case 'clients':
                await this.loadClients();
                loaded = true;
                break;
            case 'debts':
                await this.loadDebts();
                loaded = true;
                break;
            case 'settings':
                await this.loadSettings();
                loaded = true;
                break;
        }

        if (loaded && sectionName !== 'dashboard') {
            this.updateLastUpdatedTimestamp();
        }

        return loaded;
    }

    async loadDashboard() {
        try {
            const dataService = this.getDataService();
            if (!dataService) {
                throw new Error('Сервис данных недоступен');
            }

            const summaryData = await dataService.fetchSummary();
            this.updateMetrics(summaryData);

            await this.fetchActiveUsers();

            // Загружаем данные для графиков
            await this.loadDashboardCharts();
            await this.loadTopClients();
            await this.loadWarehouseStats();
            await this.loadRecentOrders();

            this.updateLastUpdatedTimestamp();

        } catch (error) {
            console.error('Ошибка загрузки дашборда:', error);
            this.showToast('Ошибка загрузки данных дашборда', 'error');
        }
    }

    updateMetrics(data) {
        const shipments = Number(data.shipments_count) || 0;
        const revenue = Number(data.total_payments) || 0;
        const clients = Number(data.clients_count) || 0;
        const returns = Number(data.returns_count) || 0;

        const previousShipments = Number(data.previous_shipments) || 0;
        const previousRevenue = Number(data.previous_revenue) || 0;
        const previousClients = Number(data.previous_clients) || 0;
        const previousReturns = Number(data.previous_returns) || 0;

        const avgOrder = shipments > 0 ? revenue / shipments : 0;
        const previousAvgOrder = previousShipments > 0 ? previousRevenue / previousShipments : 0;

        const shipmentsElement = document.getElementById('totalShipments');
        if (shipmentsElement) {
            shipmentsElement.textContent = this.formatNumber(shipments);
        }

        const revenueElement = document.getElementById('totalRevenue');
        if (revenueElement) {
            revenueElement.textContent = this.formatCurrency(revenue);
        }

        const clientsElement = document.getElementById('totalClients');
        if (clientsElement) {
            clientsElement.textContent = this.formatNumber(clients);
        }

        const returnsElement = document.getElementById('totalReturns');
        if (returnsElement) {
            returnsElement.textContent = this.formatNumber(returns);
        }

        const avgOrderElement = document.getElementById('avgOrder');
        if (avgOrderElement) {
            avgOrderElement.textContent = this.formatCurrency(avgOrder);
        }

        this.updateMetricChange('shipmentsChange', shipments, previousShipments);
        this.updateMetricChange('revenueChange', revenue, previousRevenue);
        this.updateMetricChange('clientsChange', clients, previousClients);
        this.updateMetricChange('avgOrderChange', avgOrder, previousAvgOrder);
        this.updateMetricChange('returnsChange', returns, previousReturns);
    }

    updateMetricChange(elementId, currentValue, previousValue) {
        const container = document.getElementById(elementId);
        if (!container) {
            return;
        }

        const icon = container.querySelector('i');
        const textElement = container.querySelector('span');

        const hasPrevious = Number.isFinite(previousValue) && previousValue !== 0;
        let changePercent = null;

        if (hasPrevious) {
            changePercent = ((currentValue - previousValue) / previousValue) * 100;
        }

        container.classList.remove('positive', 'negative', 'neutral');

        let iconClass = 'fa-minus';
        let changeText = '—';

        if (changePercent === null) {
            container.classList.add('neutral');
        } else if (changePercent > 0) {
            container.classList.add('positive');
            iconClass = 'fa-arrow-up';
            changeText = `+${this.formatPercent(changePercent)}`;
        } else if (changePercent < 0) {
            container.classList.add('negative');
            iconClass = 'fa-arrow-down';
            changeText = this.formatPercent(changePercent);
        } else {
            container.classList.add('neutral');
            changeText = this.formatPercent(0);
        }

        if (icon) {
            icon.className = `fas ${iconClass}`;
        }

        if (textElement) {
            textElement.textContent = changeText;
        }
    }

    startActiveUsersUpdates() {
        if (this.activeUsersTimer) {
            clearInterval(this.activeUsersTimer);
        }

        this.fetchActiveUsers();
        this.activeUsersTimer = setInterval(() => this.fetchActiveUsers(), this.activeUsersIntervalMs);
    }

    async fetchActiveUsers() {
        try {
            const dataService = this.getDataService();
            if (!dataService) {
                throw new Error('Сервис данных недоступен');
            }

            const payload = await dataService.fetchActiveUsers();
            this.updateActiveUsersCard(payload);
        } catch (error) {
            console.error('Ошибка обновления активных пользователей:', error);
        }
    }

    updateActiveUsersCard(payload) {
        const countElement = document.getElementById('activeUsersCount');
        const timestampElement = document.getElementById('activeUsersUpdatedAt');

        if (countElement) {
            const count = typeof payload.count === 'number' ? payload.count : parseInt(payload.count, 10);
            countElement.textContent = Number.isFinite(count) ? count : '—';
        }

        if (timestampElement) {
            const formatted = this.formatDateTime(payload.checked_at) || '—';
            timestampElement.textContent = `Обновлено: ${formatted}`;
        }
    }

    async loadDashboardCharts(period) {
        try {
            const resolvedPeriod = period ?? (parseInt(document.getElementById('revenueChartPeriod')?.value, 10) || 30);
            // График выручки
            const revenueData = await this.fetchRevenueData(resolvedPeriod);
            this.createRevenueChart(revenueData);

        } catch (error) {
            console.error('Ошибка загрузки графиков:', error);
        }
    }

    async loadTopClients() {
        try {
            const dataService = this.getDataService();
            if (!dataService) {
                throw new Error('Сервис данных недоступен');
            }

            const clients = await dataService.fetchTopClients();
            this.renderTopClients(clients);
        } catch (error) {
            console.error('Ошибка загрузки топ клиентов:', error);
        }
    }

    renderTopClients(clients) {
        const container = document.getElementById('topClients');
        
        if (!clients || clients.length === 0) {
            container.innerHTML = '<div class="empty-state"><p>Нет данных о клиентах</p></div>';
            return;
        }

        container.innerHTML = clients.map(client => `
            <div class="client-item">
                <div class="client-avatar">
                    ${this.getInitials(client.client_name)}
                </div>
                <div class="client-info">
                    <div class="client-name">${client.client_name}</div>
                    <div class="client-stats">${client.orders_count} заказов</div>
                </div>
                <div class="client-revenue">${this.formatCurrency(client.total_revenue)}</div>
            </div>
        `).join('');
    }

    async loadRecentOrders() {
        try {
            const dataService = this.getDataService();
            if (!dataService) {
                throw new Error('Сервис данных недоступен');
            }

            const data = await dataService.fetchOrders({
                page: 1,
                perPage: 5,
                sortField: 'order_date',
                sortDir: 'desc',
            });

            const orders = Array.isArray(data.orders) ? data.orders : [];
            this.renderRecentOrders(orders);
        } catch (error) {
            console.error('Ошибка загрузки последних заказов:', error);
            this.showToast('Ошибка загрузки последних заказов', 'error');
        }
    }

    renderRecentOrders(orders) {
        const container = document.getElementById('recentOrders');

        if (!orders || orders.length === 0) {
            container.innerHTML = '<div class="empty-state"><p>Нет последних заказов</p></div>';
            return;
        }

        container.innerHTML = `
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Клиент</th>
                        <th>Сумма</th>
                        <th>Статус</th>
                        <th>Дата</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    ${orders.map(order => `
                        <tr>
                            <td>#${order.order_id}</td>
                            <td>${order.client || '—'}</td>
                            <td>${this.formatCurrency(order.payment)}</td>
                            <td><span class="status-badge ${this.getStatusClass(order.status)}">${order.status}</span></td>
                            <td>${this.formatDate(order.order_date)}</td>
                            <td>
                                <button type="button" class="btn btn-secondary btn-sm recent-order-details" data-order-id="${order.order_id}">
                                    Подробнее
                                </button>
                            </td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        `;

        container.querySelectorAll('.recent-order-details').forEach(button => {
            button.addEventListener('click', (event) => {
                event.preventDefault();
                const orderId = parseInt(button.dataset.orderId, 10);
                if (!Number.isNaN(orderId)) {
                    this.openOrderDetailsModal(orderId);
                }
            });
        });
    }

    async openOrderDetailsModal(orderId) {
        try {
            const response = await fetch(`../get_orders.php?order_id=${encodeURIComponent(orderId)}&all=1`);
            if (!response.ok) {
                throw new Error(`Request failed with status ${response.status}`);
            }
            const data = await response.json();

            if (!data.success || !Array.isArray(data.orders) || data.orders.length === 0) {
                this.showToast(data.message || 'Не удалось получить детали заказа', 'error');
                return;
            }

            this.showOrderDetailsModal(data.orders[0]);
        } catch (error) {
            console.error('Ошибка загрузки деталей заказа:', error);
            this.showToast('Ошибка загрузки деталей заказа', 'error');
        }
    }

    showOrderDetailsModal(order) {
        if (!order) {
            return;
        }

        document.querySelectorAll('.order-details-modal').forEach(existingModal => {
            this.closeModal(existingModal);
            existingModal.remove();
        });

        const safeText = (value) => {
            if (value === null || value === undefined || value === '') {
                return '—';
            }

            return value;
        };

        const clientInfo = order.client_info || {};
        const scheduleInfo = order.schedule || {};
        const receptionInfo = order.reception || {};

        const clientName = [clientInfo.first_name, clientInfo.last_name].filter(Boolean).join(' ').trim();
        const paymentAmount = this.formatCurrency(receptionInfo.payment ?? 0);
        const orderDate = this.formatDate(order.order_date);
        const submissionDate = this.formatDate(scheduleInfo.accept_date);
        const deliveryDate = this.formatDate(scheduleInfo.delivery_date);
        const requestedAt = order.requested_at ? this.formatDateTime(order.requested_at) : null;
        const acceptTime = order.accept_time ? this.formatDateTime(order.accept_time) : null;

        const modal = document.createElement('div');
        modal.className = 'modal order-details-modal';
        modal.innerHTML = `
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Заказ №${this.escapeHtml(order.order_id)}</h3>
                    <button type="button" class="modal-close" data-modal-close>&times;</button>
                </div>
                <div class="modal-body">
                    <div class="order-details-section">
                        <h4>Основная информация</h4>
                        <div class="order-details-row"><span class="details-label">Статус</span><span class="details-value">${this.escapeHtml(safeText(order.status))}</span></div>
                        <div class="order-details-row"><span class="details-label">Тип отправки</span><span class="details-value">${this.escapeHtml(safeText(order.shipment_type))}</span></div>
                        <div class="order-details-row"><span class="details-label">Дата заказа</span><span class="details-value">${this.escapeHtml(orderDate)}</span></div>
                        <div class="order-details-row"><span class="details-label">Запрошен</span><span class="details-value">${this.escapeHtml(requestedAt || '—')}</span></div>
                        <div class="order-details-row"><span class="details-label">Принят</span><span class="details-value">${this.escapeHtml(acceptTime || '—')}</span></div>
                        <div class="order-details-row"><span class="details-label">Комментарий</span><span class="details-value">${this.escapeHtml(safeText(order.comment))}</span></div>
                    </div>
                    <div class="order-details-section">
                        <h4>Клиент</h4>
                        <div class="order-details-row"><span class="details-label">Имя</span><span class="details-value">${this.escapeHtml(clientName || '—')}</span></div>
                        <div class="order-details-row"><span class="details-label">Телефон</span><span class="details-value">${this.escapeHtml(safeText(clientInfo.phone))}</span></div>
                        <div class="order-details-row"><span class="details-label">Компания</span><span class="details-value">${this.escapeHtml(safeText(order.company_name))}</span></div>
                        <div class="order-details-row"><span class="details-label">Магазин</span><span class="details-value">${this.escapeHtml(safeText(order.store_name))}</span></div>
                    </div>
                    <div class="order-details-section">
                        <h4>Логистика</h4>
                        <div class="order-details-row"><span class="details-label">Город</span><span class="details-value">${this.escapeHtml(safeText(scheduleInfo.city))}</span></div>
                        <div class="order-details-row"><span class="details-label">Склады</span><span class="details-value">${this.escapeHtml(safeText(scheduleInfo.warehouses))}</span></div>
                        <div class="order-details-row"><span class="details-label">Дата приёмки</span><span class="details-value">${this.escapeHtml(submissionDate)}</span></div>
                        <div class="order-details-row"><span class="details-label">Дата сдачи</span><span class="details-value">${this.escapeHtml(deliveryDate)}</span></div>
                        <div class="order-details-row"><span class="details-label">Водитель</span><span class="details-value">${this.escapeHtml(safeText(scheduleInfo.driver_name))}</span></div>
                        <div class="order-details-row"><span class="details-label">Телефон водителя</span><span class="details-value">${this.escapeHtml(safeText(scheduleInfo.driver_phone))}</span></div>
                    </div>
                    <div class="order-details-section">
                        <h4>Оплата и приёмка</h4>
                        <div class="order-details-row"><span class="details-label">Количество мест</span><span class="details-value">${this.escapeHtml(safeText(receptionInfo.boxes))}</span></div>
                        <div class="order-details-row"><span class="details-label">Сумма</span><span class="details-value">${this.escapeHtml(paymentAmount)}</span></div>
                        <div class="order-details-row"><span class="details-label">Тип оплаты</span><span class="details-value">${this.escapeHtml(safeText(receptionInfo.payment_type))}</span></div>
                        <div class="order-details-row"><span class="details-label">Тип упаковки</span><span class="details-value">${this.escapeHtml(safeText(receptionInfo.packaging_type))}</span></div>
                    </div>
                </div>
            </div>
        `;

        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                this.closeModal(modal);
                modal.remove();
            }
        });

        const closeButton = modal.querySelector('[data-modal-close]');
        closeButton.addEventListener('click', () => {
            this.closeModal(modal);
            modal.remove();
        });

        document.body.appendChild(modal);
        this.openModal(modal);
    }

    async loadOrders() {
        try {
            const dataService = this.getDataService();
            if (!dataService) {
                throw new Error('Сервис данных недоступен');
            }

            const data = await dataService.fetchOrders({
                ...this.filters,
                page: this.currentPage,
                perPage: this.pageSize,
                sortField: this.sortField,
                sortDir: this.sortDirection,
            });

            const orders = Array.isArray(data.orders) ? data.orders : [];
            const total = Number(data.total) || 0;

            this.renderOrdersTable(orders);
            this.updatePagination(total);
        } catch (error) {
            console.error('Ошибка загрузки заказов:', error);
            this.showToast('Ошибка загрузки заказов', 'error');
        }
    }

    renderOrdersTable(orders) {
        const tbody = document.getElementById('ordersTableBody');
        
        if (!orders || orders.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="9" class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <h3>Нет заказов</h3>
                        <p>По выбранным фильтрам заказы не найдены</p>
                    </td>
                </tr>
            `;
            return;
        }

        tbody.innerHTML = orders.map(order => `
            <tr>
                <td>#${order.order_id}</td>
                <td>${this.formatDate(order.order_date)}</td>
                <td>${this.formatDate(order.submission_date)}</td>
                <td>${order.city || '—'}${order.warehouses ? ' / ' + order.warehouses : ''}</td>
                <td>${order.client || '—'}</td>
                <td>${this.formatCurrency(order.payment)}</td>
                <td>${this.formatPaymentType(order.payment_type)}</td>
                <td><span class="status-badge ${this.getStatusClass(order.status)}">${order.status}</span></td>
                <td>
                    <div class="table-actions">
                        <button class="action-btn edit" onclick="accountantApp.editPayment(${order.order_id}, ${order.payment}, '${this.escapeHtml(order.payment_type || '')}')">
                            <i class="fas fa-edit"></i>
                        </button>
                    </div>
                </td>
            </tr>
        `).join('');

        // Добавляем сортировку
        this.setupTableSorting();
    }

    setupTableSorting() {
        const headers = document.querySelectorAll('#ordersTable th[data-sort]');
        headers.forEach(header => {
            header.addEventListener('click', () => {
                const field = header.dataset.sort;
                
                if (this.sortField === field) {
                    this.sortDirection = this.sortDirection === 'asc' ? 'desc' : 'asc';
                } else {
                    this.sortField = field;
                    this.sortDirection = 'asc';
                }

                // Обновляем визуальные индикаторы
                headers.forEach(h => {
                    h.classList.remove('sort-asc', 'sort-desc');
                });
                header.classList.add(`sort-${this.sortDirection}`);

                this.currentPage = 1;
                this.loadOrders();
            });
        });
    }

    updatePagination(total) {
        const totalPages = Math.ceil(total / this.pageSize);
        
        // Обновляем информацию
        const start = (this.currentPage - 1) * this.pageSize + 1;
        const end = Math.min(this.currentPage * this.pageSize, total);
        document.getElementById('paginationInfo').textContent = `Показано ${start}-${end} из ${total}`;

        // Обновляем кнопки
        document.getElementById('prevPage').disabled = this.currentPage <= 1;
        document.getElementById('nextPage').disabled = this.currentPage >= totalPages;

        // Генерируем номера страниц
        this.renderPageNumbers(totalPages);
    }

    renderPageNumbers(totalPages) {
        const container = document.getElementById('pageNumbers');
        const maxVisible = 5;
        const start = Math.max(1, this.currentPage - Math.floor(maxVisible / 2));
        const end = Math.min(totalPages, start + maxVisible - 1);

        let html = '';
        for (let i = start; i <= end; i++) {
            html += `
                <button class="page-btn ${i === this.currentPage ? 'active' : ''}" 
                        onclick="accountantApp.goToPage(${i})">
                    ${i}
                </button>
            `;
        }

        container.innerHTML = html;
    }

    goToPage(page) {
        this.currentPage = page;
        this.loadOrders();
    }

    applyFilters() {
        const { dateFrom, dateTo, dateField } = this.getDateFilters();
        const cityInput = document.getElementById('cityFilter');
        const clientInput = document.getElementById('clientFilter');

        this.filters = {
            period: this.selectedPeriod,
            date_field: dateField,
            date_from: dateFrom,
            date_to: dateTo,
            city: cityInput ? cityInput.value : '',
            client_id: clientInput ? clientInput.value : ''
        };

        if (this.selectedWarehouses.length > 0) {
            this.filters.warehouses = this.selectedWarehouses.join(',');
        }

        Object.keys(this.filters).forEach((key) => {
            if (!this.filters[key]) {
                delete this.filters[key];
            }
        });

        this.currentPage = 1;
        this.loadOrders();
    }

    resetFilters() {
        const dateFromInput = document.getElementById('dateFrom');
        const dateToInput = document.getElementById('dateTo');
        const cityInput = document.getElementById('cityFilter');
        const clientInput = document.getElementById('clientFilter');

        if (dateFromInput) dateFromInput.value = '';
        if (dateToInput) dateToInput.value = '';
        if (cityInput) cityInput.value = '';
        if (clientInput) clientInput.value = '';

        if (this.warehouseSelect) {
            Array.from(this.warehouseSelect.options).forEach((option) => {
                option.selected = false;
            });
        }

        this.selectedWarehouses = [];
        this.selectedPeriod = 'month';
        this.updatePeriodButtonsState();
        this.toggleCustomRangeVisibility();

        this.filters = {};
        this.currentPage = 1;
        this.loadOrders();
    }

    editPayment(orderId, currentAmount, currentType) {
        document.getElementById('editOrderId').value = orderId;
        document.getElementById('editPaymentAmount').value = currentAmount;
        // Маппим английское значение на русское для select
        document.getElementById('editPaymentType').value = this.formatPaymentType(currentType);
        
        this.openModal(document.getElementById('editPaymentModal'));
    }

    async savePaymentEdit() {
        try {
            const orderId = document.getElementById('editOrderId').value;
            const amount = parseFloat(document.getElementById('editPaymentAmount').value);
            const type = document.getElementById('editPaymentType').value;

            const response = await fetch('../api/accountant/update_payment.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    order_id: parseInt(orderId),
                    payment: amount,
                    payment_type: type
                })
            });

            const result = await response.json();

            if (result.success) {
                this.showToast('Платёж успешно обновлён', 'success');
                this.closeModal(document.getElementById('editPaymentModal'));
                this.loadOrders();
                this.loadDashboard(); // Обновляем метрики
            } else {
                this.showToast(result.message || 'Ошибка обновления платежа', 'error');
            }
        } catch (error) {
            console.error('Ошибка сохранения платежа:', error);
            this.showToast('Ошибка сохранения платежа', 'error');
        }
    }

    async loadReports() {
        // Отчёты уже отрендерены в HTML, добавляем интерактивность
        console.log('Раздел отчётов загружен');
    }

    async loadAnalytics(period = 'month') {
        try {
            // Загружаем данные для графиков аналитики
            await this.loadCitiesChart();
            await this.loadPaymentTypesChart();
            await this.loadTrendsChart(period);
        } catch (error) {
            console.error('Ошибка загрузки аналитики:', error);
        }
    }

    async loadClients() {
        try {
            const response = await fetch('../api/accountant/get_clients_stats.php');
            const data = await response.json();

            if (data.success) {
                this.renderClientsGrid(data.clients);
            }
        } catch (error) {
            console.error('Ошибка загрузки клиентов:', error);
        }
    }

    renderClientsGrid(clients) {
        const container = document.getElementById('clientsGrid');
        
        if (!clients || clients.length === 0) {
            container.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-users"></i>
                    <h3>Нет клиентов</h3>
                    <p>Клиенты не найдены</p>
                </div>
            `;
            return;
        }

        container.innerHTML = clients.map(client => `
            <div class="client-card">
                <div class="client-card-header">
                    <div class="client-card-avatar">
                        ${this.getInitials(client.name)}
                    </div>
                    <div class="client-card-info">
                        <h4>${client.name}</h4>
                        <p>${client.email || client.phone || '—'}</p>
                    </div>
                </div>
                <div class="client-card-stats">
                    <div class="stat-item">
                        <div class="stat-value">${client.orders_count}</div>
                        <div class="stat-label">Заказов</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value">${this.formatCurrency(client.total_revenue)}</div>
                        <div class="stat-label">Выручка</div>
                    </div>
                </div>
            </div>
        `).join('');
    }

    loadSettings() {
        // Настройки уже отрендерены в HTML
        console.log('Раздел настроек загружен');
    }

    async loadDebts() {
        const container = document.getElementById('debtsContainer');
        if (!container) return;

        try {
            container.innerHTML = '<div class="loading-message">Загрузка данных...</div>';

            const response = await fetch('../api/admin/debts/list.php');
            const result = await response.json();

            if (!result.success) {
                container.innerHTML = `<div class="error-message">Ошибка загрузки данных: ${result.message || 'Неизвестная ошибка'}</div>`;
                return;
            }

            const clients = result.clients || [];

            if (clients.length === 0) {
                container.innerHTML = '<div class="info-message">Нет клиентов с долгами</div>';
                return;
            }

            this.renderDebtsTable(clients);
        } catch (error) {
            console.error('Ошибка загрузки долгов:', error);
            const container = document.getElementById('debtsContainer');
            if (container) {
                container.innerHTML = `<div class="error-message">Ошибка загрузки данных: ${error.message}</div>`;
            }
        }
    }

    renderDebtsTable(clients) {
        const container = document.getElementById('debtsContainer');
        if (!container) return;

        let html = `
            <style>
                .debts-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-top: 20px;
                }
                .debts-table th,
                .debts-table td {
                    padding: 12px;
                    text-align: left;
                    border-bottom: 1px solid #e0e0e0;
                }
                .debts-table th {
                    background-color: #f5f5f5;
                    font-weight: 600;
                }
                .debt-client-row:hover {
                    background-color: #f9f9f9;
                }
                .debt-orders-row {
                    background-color: #fafafa;
                }
                .debt-orders-container {
                    padding: 20px;
                }
                .debt-orders-table {
                    width: 100%;
                    border-collapse: collapse;
                }
                .debt-orders-table th,
                .debt-orders-table td {
                    padding: 8px;
                    text-align: left;
                    border-bottom: 1px solid #e0e0e0;
                }
                .debt-orders-table th {
                    background-color: #f0f0f0;
                }
                .btn-toggle-details {
                    padding: 6px 12px;
                    background-color: #4CAF50;
                    color: white;
                    border: none;
                    border-radius: 4px;
                    cursor: pointer;
                    font-size: 14px;
                }
                .btn-toggle-details:hover {
                    background-color: #45a049;
                }
                .btn-pay-debt {
                    padding: 6px 12px;
                    background-color: #2196F3;
                    color: white;
                    border: none;
                    border-radius: 4px;
                    cursor: pointer;
                    font-size: 14px;
                }
                .btn-pay-debt:hover {
                    background-color: #0b7dda;
                }
                .loading-message,
                .error-message,
                .info-message {
                    padding: 20px;
                    text-align: center;
                }
                .error-message {
                    color: #d32f2f;
                }
                .info-message {
                    color: #666;
                }
            </style>
            <table class="debts-table">
                <thead>
                    <tr>
                        <th>Имя/ИП</th>
                        <th>Телефон</th>
                        <th>Сумма долга</th>
                        <th>Заказов</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
        `;

        clients.forEach(client => {
            const clientKey = `${client.client_type}_${client.client_id}`;
            const isExpanded = this.expandedDebtClients.has(clientKey);
            const phone = client.client_phone || '—';
            const formattedDebt = this.formatCurrency(client.total_debt);

            html += `
                <tr class="debt-client-row" data-client-id="${this.escapeHtml(client.client_id)}" data-client-type="${this.escapeHtml(client.client_type)}">
                    <td><strong>${this.escapeHtml(client.display_name)}</strong></td>
                    <td>${this.escapeHtml(phone)}</td>
                    <td><strong>${formattedDebt}</strong></td>
                    <td>${client.orders_count}</td>
                    <td>
                        <button class="btn-toggle-details" onclick="accountantApp.toggleDebtClientDetails('${this.escapeHtml(client.client_id)}', '${this.escapeHtml(client.client_type)}')">
                            <i class="fas fa-chevron-${isExpanded ? 'up' : 'down'}"></i>
                            ${isExpanded ? 'Скрыть' : 'Детали'}
                        </button>
                    </td>
                </tr>
            `;

            if (isExpanded) {
                html += `
                    <tr class="debt-orders-row" data-client-id="${this.escapeHtml(client.client_id)}" data-client-type="${this.escapeHtml(client.client_type)}">
                        <td colspan="5">
                            <div class="debt-orders-container">
                                <div class="loading-orders">Загрузка заказов...</div>
                            </div>
                        </td>
                    </tr>
                `;
            }
        });

        html += `
                </tbody>
            </table>
        `;

        container.innerHTML = html;

        // Загружаем заказы для уже раскрытых клиентов
        clients.forEach(client => {
            const clientKey = `${client.client_type}_${client.client_id}`;
            if (this.expandedDebtClients.has(clientKey)) {
                this.loadDebtClientOrders(client.client_id, client.client_type);
            }
        });
    }

    async toggleDebtClientDetails(clientId, clientType) {
        const clientKey = `${clientType}_${clientId}`;
        const clientRow = document.querySelector(`.debt-client-row[data-client-id="${this.escapeHtml(clientId)}"][data-client-type="${this.escapeHtml(clientType)}"]`);
        if (!clientRow) return;

        const button = clientRow.querySelector('.btn-toggle-details');
        if (!button) return;

        if (this.expandedDebtClients.has(clientKey)) {
            this.expandedDebtClients.delete(clientKey);
            const ordersRow = document.querySelector(`.debt-orders-row[data-client-id="${this.escapeHtml(clientId)}"][data-client-type="${this.escapeHtml(clientType)}"]`);
            if (ordersRow) {
                ordersRow.remove();
            }
            // Обновляем иконку и текст кнопки
            button.innerHTML = `<i class="fas fa-chevron-down"></i> Детали`;
        } else {
            this.expandedDebtClients.add(clientKey);
            const ordersRow = document.createElement('tr');
            ordersRow.className = 'debt-orders-row';
            ordersRow.setAttribute('data-client-id', this.escapeHtml(clientId));
            ordersRow.setAttribute('data-client-type', this.escapeHtml(clientType));
            ordersRow.innerHTML = `
                <td colspan="5">
                    <div class="debt-orders-container">
                        <div class="loading-orders">Загрузка заказов...</div>
                    </div>
                </td>
            `;
            clientRow.insertAdjacentElement('afterend', ordersRow);
            // Обновляем иконку и текст кнопки
            button.innerHTML = `<i class="fas fa-chevron-up"></i> Скрыть`;
            await this.loadDebtClientOrders(clientId, clientType);
        }
    }

    async loadDebtClientOrders(clientId, clientType) {
        const container = document.querySelector(`.debt-orders-row[data-client-id="${this.escapeHtml(clientId)}"][data-client-type="${this.escapeHtml(clientType)}"] .debt-orders-container`);
        if (!container) return;

        try {
            const response = await fetch(`../api/admin/debts/orders.php?client_id=${encodeURIComponent(clientId)}&client_type=${encodeURIComponent(clientType)}`);
            const result = await response.json();

            if (!result.success) {
                container.innerHTML = `<div class="error-message">Ошибка загрузки заказов: ${result.message || 'Неизвестная ошибка'}</div>`;
                return;
            }

            const orders = result.orders || [];

            if (orders.length === 0) {
                container.innerHTML = '<div class="info-message">Нет заказов с долгами</div>';
                return;
            }

            let html = `
                <table class="debt-orders-table">
                    <thead>
                        <tr>
                            <th>ID заказа</th>
                            <th>Дата</th>
                            <th>Сумма</th>
                            <th>Город</th>
                            <th>Склад</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
            `;

            orders.forEach(order => {
                const orderDate = this.formatDateTime(order.submission_date || order.order_date) || this.formatDate(order.submission_date || order.order_date);
                const formattedPayment = this.formatCurrency(order.payment);

                html += `
                    <tr>
                        <td>#${order.order_id}</td>
                        <td>${orderDate}</td>
                        <td><strong>${formattedPayment}</strong></td>
                        <td>${this.escapeHtml(order.city || '—')}</td>
                        <td>${this.escapeHtml(order.warehouses || '—')}</td>
                        <td>
                            <button class="btn-pay-debt" onclick="accountantApp.payDebt(${order.order_id}, ${order.payment})">
                                Погасить долг
                            </button>
                        </td>
                    </tr>
                `;
            });

            html += `
                    </tbody>
                </table>
            `;

            container.innerHTML = html;
        } catch (error) {
            console.error('Ошибка загрузки заказов:', error);
            container.innerHTML = `<div class="error-message">Ошибка загрузки заказов: ${error.message}</div>`;
        }
    }

    payDebt(orderId, paymentAmount) {
        const modal = document.createElement('div');
        modal.className = 'modal';
        modal.id = 'payDebtModal';
        modal.style.display = 'block';
        modal.innerHTML = `
            <div class="modal-content" style="max-width: 500px; margin: 15% auto; padding: 20px; background: white; border-radius: 8px;">
                <span class="modal-close" onclick="accountantApp.closePayDebtModal()" style="float: right; font-size: 28px; font-weight: bold; cursor: pointer; color: #aaa;">&times;</span>
                <h3>Погашение долга</h3>
                <p><strong>Заказ #${orderId}</strong></p>
                <p>Сумма: <strong>${this.formatCurrency(paymentAmount)}</strong></p>
                <div style="margin: 20px 0;">
                    <label for="paymentTypeSelect">Тип оплаты:</label>
                    <select id="paymentTypeSelect" style="width: 100%; padding: 8px; margin-top: 8px;">
                        <option value="Наличные">Наличные</option>
                        <option value="Онлайн(СБП)">Онлайн(СБП)</option>
                    </select>
                </div>
                <div style="text-align: right; margin-top: 20px;">
                    <button onclick="accountantApp.closePayDebtModal()" style="padding: 8px 16px; margin-right: 10px; background-color: #ccc; border: none; border-radius: 4px; cursor: pointer;">Отмена</button>
                    <button onclick="accountantApp.confirmPayDebt(${orderId}, ${paymentAmount})" style="padding: 8px 16px; background-color: #4CAF50; color: white; border: none; border-radius: 4px; cursor: pointer;">Погасить</button>
                </div>
            </div>
            <style>
                #payDebtModal {
                    position: fixed;
                    z-index: 1000;
                    left: 0;
                    top: 0;
                    width: 100%;
                    height: 100%;
                    background-color: rgba(0,0,0,0.5);
                }
                .modal-close:hover {
                    color: #000;
                }
            </style>
        `;

        document.body.appendChild(modal);

        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                this.closePayDebtModal();
            }
        });
    }

    closePayDebtModal() {
        const modal = document.getElementById('payDebtModal');
        if (modal) {
            modal.remove();
        }
    }

    async confirmPayDebt(orderId, paymentAmount) {
        const paymentTypeSelect = document.getElementById('paymentTypeSelect');
        if (!paymentTypeSelect) {
            this.showToast('Ошибка: не найден выбор типа оплаты', 'error');
            return;
        }

        const paymentType = paymentTypeSelect.value;

        try {
            const response = await fetch('../api/accountant/update_payment.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    order_id: orderId,
                    payment: paymentAmount,
                    payment_type: paymentType
                })
            });

            const result = await response.json();

            if (result.success) {
                this.closePayDebtModal();
                this.showToast('Долг успешно погашен', 'success');
                await this.loadDebts();
            } else {
                this.showToast('Ошибка при погашении долга: ' + (result.message || 'Неизвестная ошибка'), 'error');
            }
        } catch (error) {
            console.error('Ошибка погашения долга:', error);
            this.showToast('Ошибка при погашении долга: ' + error.message, 'error');
        }
    }

    // Графики
    async fetchRevenueData(days = 30) {
        const dataService = this.getDataService();
        if (!dataService) {
            throw new Error('Сервис данных недоступен');
        }

        return dataService.fetchRevenueTimeseries(days);
    }

    createRevenueChart(chartData) {
        const ctx = document.getElementById('revenueChart').getContext('2d');

        if (this.charts.revenue) {
            this.charts.revenue.destroy();
        }

        this.charts.revenue = new Chart(ctx, {
            type: 'line',
            data: {
                labels: chartData.labels,
                datasets: [{
                    label: 'Выручка',
                    data: chartData.data,
                    borderColor: '#3b82f6',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: (value) => this.formatCurrency(value)
                        }
                    }
                }
            }
        });
    }

    async loadWarehouseStats(options = {}) {
        const chartCanvas = document.getElementById('warehouseChart');
        const emptyState = document.getElementById('warehouseChartEmpty');
        const listContainer = document.getElementById('topWarehousesList');
        const summaryElement = document.getElementById('warehouseStatsSummary');

        if (!chartCanvas || !listContainer) {
            return;
        }

        listContainer.innerHTML = '<div class="empty-state"><p>Загрузка…</p></div>';

        const resolvedPeriod = options.period ?? (parseInt(document.getElementById('warehouseStatsPeriod')?.value, 10) || 30);
        const resolvedLimit = options.limit ?? 5;

        try {
            const stats = await this.fetchWarehouseStats({ period: resolvedPeriod, limit: resolvedLimit });
            if (summaryElement && stats.meta) {
                summaryElement.textContent = `За период: ${this.formatDateRange(stats.meta.start_date, stats.meta.end_date)}`;
            }

            const data = stats.data ?? {};
            const warehouses = Array.isArray(data.warehouses) ? data.warehouses : [];

            if (!warehouses.length) {
                this.showWarehouseEmptyState('Нет данных по складам за выбранный период');
                return;
            }

            if (emptyState) {
                emptyState.style.display = 'none';
            }
            chartCanvas.style.display = 'block';

            this.renderWarehouseChart(data);
            this.renderWarehouseList(data);
        } catch (error) {
            console.error('Ошибка загрузки статистики по складам:', error);
            if (summaryElement) {
                summaryElement.textContent = 'За период: —';
            }
            this.showWarehouseEmptyState('Ошибка загрузки статистики по складам');
            this.showToast('Ошибка загрузки статистики по складам', 'error');
        }
    }

    async fetchWarehouseStats({ period, limit } = {}) {
        const dataService = this.getDataService();
        if (!dataService) {
            throw new Error('Сервис данных недоступен');
        }

        return dataService.fetchWarehouseStats({ period, limit });
    }

    renderWarehouseChart(dataset) {
        const chartCanvas = document.getElementById('warehouseChart');
        const emptyState = document.getElementById('warehouseChartEmpty');

        if (!chartCanvas) {
            return;
        }

        const labels = Array.isArray(dataset.labels) ? dataset.labels : [];
        const orders = Array.isArray(dataset.orders) ? dataset.orders.map(value => Number(value) || 0) : [];
        const payments = Array.isArray(dataset.payments) ? dataset.payments.map(value => Number(value) || 0) : [];

        if (!labels.length || !orders.length) {
            this.showWarehouseEmptyState('Нет данных по складам');
            return;
        }

        if (this.charts.warehouses) {
            this.charts.warehouses.destroy();
        }

        if (emptyState) {
            emptyState.style.display = 'none';
        }
        chartCanvas.style.display = 'block';

        const ctx = chartCanvas.getContext('2d');

        this.charts.warehouses = new Chart(ctx, {
            type: 'bar',
            data: {
                labels,
                datasets: [{
                    label: 'Заказы',
                    data: orders,
                    backgroundColor: '#3b82f6',
                    borderRadius: 8,
                    maxBarThickness: 48,
                    revenueData: payments
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: (context) => {
                                const ordersValue = Number(context.parsed.y) || 0;
                                const revenueValue = Array.isArray(context.dataset.revenueData)
                                    ? Number(context.dataset.revenueData[context.dataIndex] ?? 0)
                                    : 0;

                                return [
                                    `Заказы: ${this.formatNumber(ordersValue)}`,
                                    `Выручка: ${this.formatCurrency(revenueValue)}`
                                ];
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        ticks: {
                            autoSkip: false,
                            maxRotation: 0
                        }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0,
                            callback: (value) => this.formatNumber(value)
                        }
                    }
                }
            }
        });
    }

    renderWarehouseList(dataset) {
        const listContainer = document.getElementById('topWarehousesList');

        if (!listContainer) {
            return;
        }

        const warehouses = Array.isArray(dataset.warehouses) ? dataset.warehouses : [];

        if (!warehouses.length) {
            listContainer.innerHTML = '<div class="empty-state"><p>Нет данных по складам</p></div>';
            return;
        }

        listContainer.innerHTML = warehouses.map((warehouse, index) => {
            const ordersCount = Number(warehouse.orders ?? 0);
            const paymentsAmount = Number(warehouse.payments ?? 0);
            const avgPayment = Number(warehouse.avg_payment ?? 0);
            const ordersShare = Number(warehouse.orders_share ?? 0);
            const paymentsShare = Number(warehouse.payments_share ?? 0);
            const shipmentsCount = Number(warehouse.shipments ?? 0);

            const name = this.escapeHtml(warehouse.name || '—');
            const tooltip = this.escapeHtml(
                `Выручка: ${this.formatCurrency(paymentsAmount)}\nДоля выручки: ${this.formatPercent(paymentsShare)}\nСредний чек: ${this.formatCurrency(avgPayment)}`
            );

            const shipmentsMeta = shipmentsCount > ordersCount
                ? ` · ${this.formatNumber(shipmentsCount)} отгрузок`
                : '';

            return `
                <div class="warehouse-item" data-tooltip="${tooltip}">
                    <div class="warehouse-rank">${index + 1}</div>
                    <div class="warehouse-details">
                        <div class="warehouse-name">${name}</div>
                        <div class="warehouse-meta">${this.formatNumber(ordersCount)} заказов · ${this.formatPercent(ordersShare)} от общего числа${shipmentsMeta}</div>
                    </div>
                    <div class="warehouse-value">${this.formatCurrency(paymentsAmount)}</div>
                </div>
            `;
        }).join('');
    }

    showWarehouseEmptyState(message = 'Нет данных по складам') {
        const chartCanvas = document.getElementById('warehouseChart');
        const emptyState = document.getElementById('warehouseChartEmpty');
        const listContainer = document.getElementById('topWarehousesList');

        if (this.charts.warehouses) {
            this.charts.warehouses.destroy();
            this.charts.warehouses = null;
        }

        if (chartCanvas) {
            chartCanvas.style.display = 'none';
        }

        if (emptyState) {
            emptyState.textContent = message;
            emptyState.style.display = 'flex';
        }

        if (listContainer) {
            listContainer.innerHTML = `<div class="empty-state"><p>${this.escapeHtml(message)}</p></div>`;
        }
    }

    async loadCitiesChart() {
        const chartCanvas = document.getElementById('citiesChart');
        const tableBody = document.querySelector('#topCitiesTable tbody');
        const shareHeader = document.getElementById('topCitiesShareHeader');
        const topTitle = document.getElementById('topCitiesTitle');
        const topSubtitle = document.getElementById('topCitiesSubtitle');

        if (!chartCanvas || !tableBody) {
            return;
        }

        const showEmptyState = () => {
            if (this.charts.cities) {
                this.charts.cities.destroy();
                this.charts.cities = null;
            }

            tableBody.innerHTML = '<tr class="empty-row"><td colspan="5">Нет данных по городам</td></tr>';
            this.resetCityMap();
        };

        try {
            const dataService = this.getDataService();
            if (!dataService) {
                throw new Error('Сервис данных недоступен');
            }

            const result = await dataService.fetchCitiesStats();

            const labels = Array.isArray(result.labels) ? result.labels : [];
            const dataValues = Array.isArray(result.data) ? result.data.map(value => Number(value) || 0) : [];
            const metric = result.metric || 'orders';
            const cities = Array.isArray(result.cities) ? result.cities : [];
            const topCities = Array.isArray(result.topCities) ? result.topCities : [];
            const topLimit = Number(result.topLimit) || topCities.length || labels.length;

            if (topTitle) {
                topTitle.textContent = topLimit > 0 ? `Топ ${topLimit} городов` : 'Топ городов';
            }

            if (topSubtitle) {
                topSubtitle.textContent = metric === 'payments' ? 'По выручке' : 'По отправлениям';
            }

            if (shareHeader) {
                shareHeader.textContent = metric === 'payments' ? 'Доля выручки' : 'Доля отправлений';
            }

            if (!labels.length || !dataValues.length) {
                showEmptyState();
                return;
            }

            const ctx = chartCanvas.getContext('2d');
            const baseColors = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6', '#f97316'];
            const backgroundColors = labels.map((_, index) => baseColors[index % baseColors.length]);

            if (this.charts.cities) {
                this.charts.cities.destroy();
            }

            this.charts.cities = new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels,
                    datasets: [{
                        data: dataValues,
                        backgroundColor: backgroundColors,
                        borderWidth: 1,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                        }
                    }
                }
            });

            if (topCities.length) {
                tableBody.innerHTML = topCities.map((city, index) => {
                    const orders = Number(city.orders) || 0;
                    const payments = Number(city.payments) || 0;
                    const shareValue = metric === 'payments'
                        ? Number(city.payments_share ?? 0)
                        : Number(city.orders_share ?? 0);
                    const hasCoords = Number.isFinite(Number(city.latitude)) && Number.isFinite(Number(city.longitude));
                    const coordsMeta = hasCoords
                        ? `<span class="city-meta">${Number(city.latitude).toFixed(2)}, ${Number(city.longitude).toFixed(2)}</span>`
                        : '';

                    return `<tr>
                            <td>${index + 1}</td>
                            <td>
                                <span class="city-name">${city.name || '—'}</span>
                                ${coordsMeta}
                            </td>
                            <td>${this.formatNumber(orders)}</td>
                            <td>${this.formatCurrency(payments)}</td>
                            <td>${this.formatPercent(shareValue)}</td>
                        </tr>`;
                }).join('');
            } else {
                tableBody.innerHTML = '<tr class="empty-row"><td colspan="5">Нет данных для отображения</td></tr>';
            }

            this.updateCityMap(cities, metric);
        } catch (error) {
            console.error('Ошибка загрузки статистики по городам:', error);
            this.showToast('Ошибка загрузки статистики по городам', 'error');
            showEmptyState();
        }
    }

    updateCityMap(cities, metric) {
        const mapContainer = document.getElementById('citiesMap');
        if (!mapContainer) {
            return;
        }

        if (typeof L === 'undefined') {
            if (!this.cityMap) {
                mapContainer.innerHTML = '<div class="map-empty-state">Карта недоступна</div>';
            }
            return;
        }

        if (!this.cityMap) {
            mapContainer.innerHTML = '';
            this.cityMap = L.map('citiesMap', {
                scrollWheelZoom: false,
                attributionControl: true,
            }).setView([55.751244, 37.618423], 4);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 18,
                attribution: '&copy; OpenStreetMap contributors',
            }).addTo(this.cityMap);

            this.cityMarkersLayer = typeof L.markerClusterGroup === 'function'
                ? L.markerClusterGroup({
                    showCoverageOnHover: false,
                    maxClusterRadius: 50,
                    disableClusteringAtZoom: 10,
                })
                : L.layerGroup();

            this.cityMarkersLayer.addTo(this.cityMap);
        }

        if (!this.cityMarkersLayer) {
            return;
        }

        this.cityMarkersLayer.clearLayers();

        const bounds = [];
        const shareField = metric === 'payments' ? 'payments_share' : 'orders_share';

        cities.forEach((city) => {
            const lat = Number(city.latitude);
            const lng = Number(city.longitude);

            if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
                return;
            }

            const orders = Number(city.orders) || 0;
            const payments = Number(city.payments) || 0;
            const shareValue = Number(city[shareField] ?? 0);

            const marker = L.marker([lat, lng]);

            marker.bindPopup(`
                <div class="city-popup">
                    <strong>${city.name || '—'}</strong><br>
                    Отправлений: ${this.formatNumber(orders)}<br>
                    Выручка: ${this.formatCurrency(payments)}<br>
                    Доля: ${this.formatPercent(shareValue)}
                </div>
            `);

            marker.bindTooltip(`${city.name || '—'} • ${this.formatNumber(orders)} отправлений`, {
                direction: 'top',
                offset: [0, -8],
                opacity: 0.85,
            });

            this.cityMarkersLayer.addLayer(marker);
            bounds.push([lat, lng]);
        });

        if (!bounds.length) {
            this.cityMap.setView([55.751244, 37.618423], 4);
        } else if (bounds.length === 1) {
            this.cityMap.setView(bounds[0], 9);
        } else {
            this.cityMap.fitBounds(bounds, { padding: [30, 30], maxZoom: 10 });
        }

        setTimeout(() => {
            if (this.cityMap) {
                this.cityMap.invalidateSize();
            }
        }, 200);
    }

    resetCityMap() {
        const mapContainer = document.getElementById('citiesMap');

        if (!this.cityMap) {
            if (mapContainer) {
                mapContainer.innerHTML = '<div class="map-empty-state">Нет данных для карты</div>';
            }
            return;
        }

        if (this.cityMarkersLayer) {
            this.cityMarkersLayer.clearLayers();
        }

        this.cityMap.setView([55.751244, 37.618423], 4);

        setTimeout(() => {
            if (this.cityMap) {
                this.cityMap.invalidateSize();
            }
        }, 200);
    }


    getDataService() {
        if (!this.dataService && window.AccountantDataService) {
            this.dataService = window.AccountantDataService;
        }

        return this.dataService;
    }


    async loadPaymentTypesChart() {
        const canvasId = 'paymentTypesChart';
        const canvas = document.getElementById(canvasId);
        const container = canvas.parentElement;

        try {
            const dataService = this.getDataService();
            if (!dataService) {
                throw new Error('Сервис данных недоступен');
            }

            const result = await dataService.fetchPaymentTypes();

            const labels = result.labels || [];
            const dataValues = result.data || [];

            if (!labels.length || !dataValues.length) {
                container.innerHTML = '<div class="empty-state"><p>Нет данных</p></div>';
                return;
            }

            container.innerHTML = `<canvas id="${canvasId}" width="300" height="300"></canvas>`;
            const ctx = document.getElementById(canvasId).getContext('2d');

            const data = {
                labels: labels,
                datasets: [{
                    data: dataValues,
                    backgroundColor: ['#10b981', '#3b82f6', '#ef4444', '#f59e0b', '#8b5cf6', '#ec4899', '#14b8a6', '#f97316']
                }]
            };

            if (this.charts.paymentTypes) {
                this.charts.paymentTypes.destroy();
            }

            this.charts.paymentTypes = new Chart(ctx, {
                type: 'pie',
                data: data,
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        } catch (error) {
            console.error('Ошибка загрузки статистики по типам оплаты:', error);
            this.showToast('Ошибка загрузки статистики по типам оплаты', 'error');
            container.innerHTML = '<div class="empty-state"><p>Не удалось загрузить данные</p></div>';
        }
    }



    async loadTrendsChart(period) {
        const canvasId = 'trendsChart';
        const canvas = document.getElementById(canvasId);
        const container = canvas.parentElement;

        try {
            const dataService = this.getDataService();
            if (!dataService) {
                throw new Error('Сервис данных недоступен');
            }

            const points = await dataService.fetchTrends(period);
            if (!points.length) {
                container.innerHTML = '<div class="empty-state"><p>Нет данных</p></div>';
                return;
            }

            const labels = points.map(point => point.date);
            const revenueData = points.map(point => Number(point.revenue));
            const ordersData = points.map(point => Number(point.orders));
            const formatDate = (dateString) => this.formatDate(dateString);

            container.innerHTML = `<canvas id="${canvasId}" width="400" height="300"></canvas>`;
            const ctx = document.getElementById(canvasId).getContext('2d');

            if (this.charts.trends) {
                this.charts.trends.destroy();
            }

            this.charts.trends = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Выручка',
                        data: revenueData,
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        yAxisID: 'y'
                    }, {
                        label: 'Заказы',
                        data: ordersData,
                        borderColor: '#3b82f6',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        yAxisID: 'y1'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    plugins: {
                        tooltip: {
                            callbacks: {
                                title: (tooltipItems) => {
                                    if (!tooltipItems?.length) {
                                        return '';
                                    }

                                    const index = tooltipItems[0].dataIndex;
                                    const point = points[index];
                                    return point ? formatDate(point.date) : '';
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            ticks: {
                                callback: (value, index) => {
                                    const point = points[index];
                                    return point ? formatDate(point.date) : formatDate(value);
                                }
                            }
                        },
                        y: {
                            type: 'linear',
                            display: true,
                            position: 'left',
                            ticks: {
                                callback: (value) => this.formatCurrency(value)
                            }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            grid: {
                                drawOnChartArea: false
                            }
                        }
                    }
                }
            });
        } catch (error) {
            console.error('Ошибка загрузки трендов:', error);
            this.showToast('Ошибка загрузки трендов', 'error');
            container.innerHTML = '<div class="empty-state"><p>Не удалось загрузить данные</p></div>';
        }
    }

    // Утилиты
    formatNumber(value) {
        const numeric = Number(value);
        const safeValue = Number.isFinite(numeric) ? numeric : 0;
        return new Intl.NumberFormat('ru-RU').format(safeValue);
    }

    formatPercent(value) {
        const numeric = Number(value);
        if (!Number.isFinite(numeric)) {
            return '0%';
        }

        const fractionDigits = Math.abs(numeric) >= 10 ? 1 : 2;
        return `${numeric.toFixed(fractionDigits)}%`;
    }

    formatCurrency(amount) {
        return new Intl.NumberFormat('ru-RU', {
            style: 'currency',
            currency: 'RUB',
            minimumFractionDigits: 0
        }).format(amount);
    }

    formatDate(dateString) {
        if (!dateString) return '—';
        return new Date(dateString).toLocaleDateString('ru-RU');
    }

    formatDateRange(startDate, endDate) {
        if (!startDate || !endDate) {
            return '—';
        }

        const start = new Date(startDate);
        const end = new Date(endDate);

        if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) {
            return '—';
        }

        return `${start.toLocaleDateString('ru-RU')} — ${end.toLocaleDateString('ru-RU')}`;
    }

    formatDateTime(dateTimeString) {
        if (!dateTimeString) {
            return null;
        }

        const parsed = new Date(dateTimeString);
        if (Number.isNaN(parsed.getTime())) {
            return null;
        }

        return parsed.toLocaleString('ru-RU', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    }

    escapeHtml(value) {
        if (value === null || value === undefined) {
            return '';
        }

        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    formatPaymentType(paymentType) {
        if (!paymentType) return '—';
        
        const type = String(paymentType).trim().toLowerCase();
        
        // Маппинг английских значений на русские
        const typeMap = {
            'cash': 'Наличные',
            'sbp': 'Онлайн(СБП)',
            'debt': 'Долг',
            // Обратная совместимость со старыми значениями
            'тбанк': 'Онлайн(СБП)',
            'т-банк': 'Онлайн(СБП)',
            'сбп': 'Онлайн(СБП)'
        };
        
        // Если значение уже русское, возвращаем как есть
        if (type === 'наличные' || type === 'онлайн(сбп)' || type === 'долг') {
            return paymentType; // Возвращаем исходное значение с правильным регистром
        }
        
        // Маппим английское значение на русское
        return typeMap[type] || paymentType;
    }

    getInitials(name) {
        if (!name) return '?';
        return name.split(' ').map(word => word[0]).join('').toUpperCase().slice(0, 2);
    }

    getStatusClass(status) {
        const statusMap = {
            'Выгрузите товар': 'status-pending',
            'Товар выгружен': 'status-pending',
            'Готов к отправке': 'status-pending',
            'В пути': 'status-pending',
            'Доставлен': 'status-completed',
            'Завершено': 'status-completed',
            'Отменен': 'status-cancelled',
            'Отклонён': 'status-cancelled'
        };
        
        return statusMap[status] || 'status-pending';
    }

    async refreshCurrentSection(options = {}) {
        const { showToast = false } = options;
        let success = false;

        try {
            success = await this.loadSectionData(this.currentSection);
        } catch (error) {
            console.error('Ошибка обновления текущей секции:', error);
            success = false;
        }

        if (showToast) {
            this.showToast(success ? 'Данные обновлены' : 'Не удалось обновить данные', success ? 'success' : 'error');
        }

        return success;
    }

    exportData() {
        // Экспорт данных текущей секции
        if (this.currentSection === 'orders') {
            this.exportOrders();
        } else if (this.currentSection === 'dashboard') {
            this.exportDashboard();
        }
    }

    exportOrders() {
        const params = new URLSearchParams(this.filters);
        window.open(`../api/accountant/export_orders.php?${params}`, '_blank');
    }

    exportDashboard() {
        window.open('../api/accountant/export_dashboard.php', '_blank');
    }

    async searchClients(query) {
        this.clientSearchQuery = query;

        const sortParam = this.clientSort ? `&sort=${encodeURIComponent(this.clientSort)}` : '';

        try {
            const response = await fetch(`../api/accountant/get_clients_stats.php?search=${encodeURIComponent(query)}${sortParam}`);
            const data = await response.json();

            if (data.success) {
                this.renderClientsGrid(data.clients);
            }
        } catch (error) {
            console.error('Ошибка поиска клиентов:', error);
        }
    }

    async sortClients(sortBy) {
        this.clientSort = sortBy;

        const searchParam = this.clientSearchQuery ? `&search=${encodeURIComponent(this.clientSearchQuery)}` : '';

        try {
            const response = await fetch(`../api/accountant/get_clients_stats.php?sort=${encodeURIComponent(sortBy)}${searchParam}`);
            const data = await response.json();

            if (data.success) {
                this.renderClientsGrid(data.clients);
            }
        } catch (error) {
            console.error('Ошибка сортировки клиентов:', error);
        }
    }

    // Модальные окна
    openModal(modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    closeModal(modal) {
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }

    // Уведомления
    showToast(message, type = 'info') {
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.innerHTML = `
            <div class="toast-content">
                <i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'}"></i>
                <span>${message}</span>
            </div>
        `;

        document.body.appendChild(toast);

        // Показываем toast
        setTimeout(() => toast.classList.add('show'), 100);

        // Автоматически скрываем
        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 300);
        }, 4000);
    }
}

// Функции для отчётов
function generateFinancialReport() {
    window.open('../api/accountant/reports/financial.php', '_blank');
}

function generateClientReport() {
    window.open('../api/accountant/reports/clients.php', '_blank');
}

function generateMonthlyReport() {
    const month = prompt('Введите месяц (YYYY-MM):');
    if (month) {
        window.open(`../api/accountant/reports/monthly.php?month=${month}`, '_blank');
    }
}

function closeModal(modalId) {
    const modal = typeof modalId === 'string' ? document.getElementById(modalId) : modalId;
    if (modal) {
        accountantApp.closeModal(modal);
    }
}

// Инициализация приложения
document.addEventListener('DOMContentLoaded', () => {
    window.accountantApp = new AccountantApp();
});