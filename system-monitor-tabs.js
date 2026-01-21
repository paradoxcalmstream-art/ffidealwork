(function (global) {
    const DEFAULT_TABS = [
        { key: 'all', label: 'Все' },
        { key: 'alerts', label: 'Оповещения' },
        { key: 'infrastructure', label: 'Инфраструктура' },
        { key: 'errors', label: 'Ошибки' },
        { key: 'other', label: 'Прочее' }
    ];

    const ERROR_PATTERNS = ['error', 'ошиб', 'fail', 'fatal', 'panic', 'critical', 'критич', 'сбой'];
    const ALERT_PATTERNS = ['alert', 'оповещ', 'notify', 'уведом', 'warning', 'warn', 'предупр'];
    const INFRA_PATTERNS = ['infra', 'инфра', 'infrastructure', 'server', 'сервер', 'network', 'сеть', 'db', 'бд', 'database', 'storage'];

    const ERRORS_ENDPOINT = 'api/get_system_errors.php';
    const DEFAULT_ERRORS_PER_PAGE = 20;
    const NOTIFICATION_THROTTLE_MS = 5000;

    function createDefaultErrorDetailsState() {
        return {
            items: [],
            page: 1,
            perPage: DEFAULT_ERRORS_PER_PAGE,
            total: 0,
            totalPages: 0,
            loading: false,
            loaded: false,
            error: null,
            lastNotificationAt: 0
        };
    }

    const state = {
        container: null,
        tabBar: null,
        statusEl: null,
        logsEl: null,
        tabs: [],
        tabElements: {},
        groups: {},
        meta: {},
        availableColumns: {},
        activeTab: 'all',
        mounted: false,
        onTabChange: null,
        errorDetails: createDefaultErrorDetailsState()
    };

    function resetState() {
        state.tabs = [];
        state.tabElements = {};
        state.groups = {};
        state.meta = {};
        state.availableColumns = {};
        state.activeTab = 'all';
        state.onTabChange = null;
        state.errorDetails = createDefaultErrorDetailsState();
    }

    function mount(container, options = {}) {
        if (!container) {
            return;
        }

        resetState();

        state.container = container;
        container.innerHTML = `
            <div class="system-monitor" role="region" aria-live="polite">
                <div class="system-monitor__tabs" role="tablist"></div>
                <div class="system-monitor__filters">
                    <div class="system-monitor__filters-grid">
                        <div class="system-monitor__filter-group">
                            <label class="system-monitor__filter-label" for="filterType">Тип</label>
                            <select id="filterType" class="system-monitor__filter-input">
                                <option value="">Все</option>
                                <option value="error">Ошибка</option>
                                <option value="warning">Предупреждение</option>
                                <option value="info">Информация</option>
                            </select>
                        </div>
                        <div class="system-monitor__filter-group">
                            <label class="system-monitor__filter-label" for="filterSeverity">Серьезность</label>
                            <select id="filterSeverity" class="system-monitor__filter-input">
                                <option value="">Все</option>
                                <option value="critical">Критическая</option>
                                <option value="high">Высокая</option>
                                <option value="medium">Средняя</option>
                                <option value="low">Низкая</option>
                            </select>
                        </div>
                        <div class="system-monitor__filter-group">
                            <label class="system-monitor__filter-label" for="filterCategory">Категория</label>
                            <select id="filterCategory" class="system-monitor__filter-input">
                                <option value="">Все</option>
                                <option value="security">Безопасность</option>
                                <option value="php_error">Ошибка PHP</option>
                                <option value="auth">Авторизация</option>
                                <option value="order">Заказы</option>
                            </select>
                        </div>
                        <div class="system-monitor__filter-group">
                            <label class="system-monitor__filter-label" for="filterDateFrom">Дата от</label>
                            <input type="datetime-local" id="filterDateFrom" class="system-monitor__filter-input">
                        </div>
                        <div class="system-monitor__filter-group">
                            <label class="system-monitor__filter-label" for="filterDateTo">Дата до</label>
                            <input type="datetime-local" id="filterDateTo" class="system-monitor__filter-input">
                        </div>
                    </div>
                    <div class="system-monitor__filters-actions">
                        <div class="system-monitor__filter-group system-monitor__filter-group--search">
                            <label class="system-monitor__filter-label" for="filterSearch">Поиск по сообщению</label>
                            <input type="text" id="filterSearch" placeholder="Введите текст для поиска..." class="system-monitor__filter-input">
                        </div>
                        <button id="btnApplyFilters" class="system-monitor__filter-btn system-monitor__filter-btn--primary">Применить</button>
                        <button id="btnResetFilters" class="system-monitor__filter-btn system-monitor__filter-btn--secondary">Сбросить</button>
                        <button id="btnExportLogs" class="system-monitor__filter-btn system-monitor__filter-btn--success">Экспорт</button>
                    </div>
                </div>
                <div class="system-monitor__body">
                    <div class="system-monitor__status" role="status"></div>
                    <div class="system-monitor__logs"></div>
                </div>
            </div>
        `;

        state.tabBar = container.querySelector('.system-monitor__tabs');
        state.statusEl = container.querySelector('.system-monitor__status');
        state.logsEl = container.querySelector('.system-monitor__logs');
        if (state.logsEl) {
            state.logsEl.addEventListener('click', handleLogsClick);
        }
        state.onTabChange = typeof options.onTabChange === 'function' ? options.onTabChange : null;
        
        // Initialize filters
        initializeFilters();

        if (state.statusEl) {
            state.statusEl.textContent = '';
            state.statusEl.classList.remove('system-monitor__status--error');
            state.statusEl.hidden = true;
        }

        state.mounted = true;

        const initialTabs = DEFAULT_TABS.map(tab => ({ ...tab, count: 0 }));
        buildTabs(initialTabs, options.initialActiveTab || 'all');
        showLoading(options.loadingMessage || 'Загрузка...');
    }

    function isMounted() {
        return state.mounted && !!state.container;
    }

    function showLoading(message = 'Загрузка...') {
        if (!state.mounted || !state.statusEl) {
            return;
        }

        state.statusEl.textContent = message;
        state.statusEl.classList.remove('system-monitor__status--error');
        state.statusEl.hidden = false;

        if (state.logsEl) {
            state.logsEl.innerHTML = '';
        }
    }

    function showError(message) {
        if (!state.mounted || !state.statusEl) {
            return;
        }

        state.statusEl.textContent = message;
        state.statusEl.classList.add('system-monitor__status--error');
        state.statusEl.hidden = false;
    }

    function clearStatus() {
        if (!state.mounted || !state.statusEl) {
            return;
        }

        state.statusEl.textContent = '';
        state.statusEl.classList.remove('system-monitor__status--error');
        state.statusEl.hidden = true;
    }

    function buildTabs(tabDefs, activeKey) {
        if (!state.tabBar) {
            return;
        }

        state.tabBar.innerHTML = '';
        state.tabElements = {};
        state.tabs = tabDefs.slice();
        applyErrorTabCountToState();

        tabDefs.forEach((tab, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'system-monitor-tab';
            button.dataset.tabKey = tab.key;
            button.setAttribute('role', 'tab');
            button.setAttribute('aria-selected', 'false');
            button.setAttribute('tabindex', index === 0 ? '0' : '-1');
            button.innerHTML = `
                <span class="system-monitor-tab__label"></span>
                <span class="system-monitor-tab__counter" aria-hidden="true"></span>
            `;
            const labelSpan = button.querySelector('.system-monitor-tab__label');
            const counterSpan = button.querySelector('.system-monitor-tab__counter');
            if (labelSpan) {
                labelSpan.textContent = tab.label;
            }
            if (counterSpan) {
                counterSpan.textContent = typeof tab.count === 'number' ? tab.count : 0;
            }
            button.addEventListener('click', () => setActiveTab(tab.key));
            state.tabBar.appendChild(button);
            state.tabElements[tab.key] = button;
        });

        const targetKey = activeKey && state.tabElements[activeKey]
            ? activeKey
            : (tabDefs[0] ? tabDefs[0].key : 'all');
        setActiveTab(targetKey, { silent: true });
        updateTabLabelsAndCounts();
    }

    function setActiveTab(key, options = {}) {
        if (!state.mounted) {
            return;
        }

        state.activeTab = key;
        Object.entries(state.tabElements).forEach(([tabKey, button]) => {
            const isActive = tabKey === key;
            button.classList.toggle('is-active', isActive);
            button.setAttribute('aria-selected', isActive ? 'true' : 'false');
            button.setAttribute('tabindex', isActive ? '0' : '-1');
        });

        if (!options.silent && typeof state.onTabChange === 'function') {
            state.onTabChange(key);
        }

        if (key === 'errors') {
            const details = state.errorDetails || createDefaultErrorDetailsState();
            state.errorDetails = details;
            if (!details.loaded && !details.loading) {
                fetchErrorDetails({ page: details.page || 1, reason: 'tab-activation' });
            }
        }

        renderLogs();
    }

    function updateTabLabelsAndCounts() {
        state.tabs.forEach(tab => {
            const button = state.tabElements[tab.key];
            if (!button) {
                return;
            }

            const labelSpan = button.querySelector('.system-monitor-tab__label');
            const counterSpan = button.querySelector('.system-monitor-tab__counter');
            if (labelSpan) {
                labelSpan.textContent = tab.label;
            }
            if (counterSpan) {
                const countValue = typeof tab.count === 'number'
                    ? tab.count
                    : (Array.isArray(state.groups[tab.key]) ? state.groups[tab.key].length : 0);
                counterSpan.textContent = countValue;
            }
        });
    }

    function renderLogs() {
        if (!state.mounted || !state.logsEl) {
            return;
        }

        if (state.activeTab === 'errors') {
            renderErrorDetailsView();
            return;
        }

        const logs = state.groups[state.activeTab] || [];
        clearStatus();

        if (!Array.isArray(logs) || logs.length === 0) {
            state.logsEl.innerHTML = '<div class="system-monitor-empty">Нет событий для выбранной вкладки.</div>';
            return;
        }

        // Use buildSystemLogItemHtml if available (from lk.js), otherwise use simple fallback
        if (typeof global.buildSystemLogItemHtml === 'function') {
            const html = logs.map(log => global.buildSystemLogItemHtml(log, { availableColumns: state.availableColumns })).join('');
            state.logsEl.innerHTML = `<div class="logs-container">${html}</div>`;
        } else if (typeof window !== 'undefined' && typeof window.buildSystemLogItemHtml === 'function') {
            // Fallback to window object
            const html = logs.map(log => window.buildSystemLogItemHtml(log, { availableColumns: state.availableColumns })).join('');
            state.logsEl.innerHTML = `<div class="logs-container">${html}</div>`;
        } else {
            // Simple fallback: render basic log items
            const escapeHtmlFunc = global.escapeHtml || (typeof window !== 'undefined' ? window.escapeHtml : null);
            const html = logs.map(log => {
                const message = escapeHtmlFunc ? escapeHtmlFunc(log.message || '') : (log.message || '');
                return `<div class="log-item">${message}</div>`;
            }).join('');
            state.logsEl.innerHTML = `<div class="logs-container">${html}</div>`;
        }
    }

    function applyPayload(payload) {
        if (!state.mounted) {
            return;
        }

        const meta = payload && payload.meta ? payload.meta : {};
        state.meta = meta;
        state.availableColumns = meta.available_columns || meta.availableColumns || {};

        const groupMap = {};
        const labelMap = {};
        const countMap = {};
        const orderFromPayload = [];

        if (Array.isArray(payload && payload.groups)) {
            payload.groups.forEach(group => {
                if (!group || !group.key) {
                    return;
                }
                const key = String(group.key);
                groupMap[key] = Array.isArray(group.logs) ? group.logs : [];
                if (group.label) {
                    labelMap[key] = String(group.label);
                }
                countMap[key] = typeof group.count === 'number' ? group.count : groupMap[key].length;
                if (!orderFromPayload.includes(key)) {
                    orderFromPayload.push(key);
                }
            });
        } else if (payload && payload.groups && typeof payload.groups === 'object') {
            Object.entries(payload.groups).forEach(([key, group]) => {
                if (group && Array.isArray(group.logs)) {
                    groupMap[key] = group.logs;
                    labelMap[key] = group.label ? String(group.label) : undefined;
                    countMap[key] = typeof group.count === 'number' ? group.count : group.logs.length;
                } else if (Array.isArray(group)) {
                    groupMap[key] = group;
                    countMap[key] = group.length;
                } else {
                    groupMap[key] = [];
                    countMap[key] = 0;
                }
                orderFromPayload.push(key);
            });
        }

        ensureDefaultGroups(groupMap, labelMap);
        const tabDefs = buildTabDefinitions(orderFromPayload, groupMap, labelMap, countMap);
        updateTabsAndGroups(tabDefs, groupMap);
        renderLogs();
    }

    function ensureDefaultGroups(groupMap, labelMap) {
        DEFAULT_TABS.forEach(tab => {
            if (!groupMap.hasOwnProperty(tab.key)) {
                groupMap[tab.key] = [];
            }
            if (!labelMap[tab.key]) {
                labelMap[tab.key] = tab.label;
            }
        });
    }

    function buildTabDefinitions(orderFromPayload, groupMap, labelMap, countMap) {
        const seen = new Set();
        const order = [];

        DEFAULT_TABS.forEach(tab => {
            if (!seen.has(tab.key)) {
                order.push(tab.key);
                seen.add(tab.key);
            }
        });

        orderFromPayload.forEach(key => {
            if (!seen.has(key)) {
                order.push(key);
                seen.add(key);
            }
        });

        Object.keys(groupMap).forEach(key => {
            if (!seen.has(key)) {
                order.push(key);
                seen.add(key);
            }
        });

        return order.map(key => ({
            key,
            label: labelMap[key] || getDefaultLabel(key),
            count: typeof countMap[key] === 'number'
                ? countMap[key]
                : (Array.isArray(groupMap[key]) ? groupMap[key].length : 0)
        }));
    }

    function getDefaultLabel(key) {
        const preset = DEFAULT_TABS.find(tab => tab.key === key);
        if (preset) {
            return preset.label;
        }
        return key.charAt(0).toUpperCase() + key.slice(1);
    }

    function updateTabsAndGroups(tabDefs, groupMap) {
        const prevKeys = state.tabs.map(tab => tab.key).join('|');
        const nextKeys = tabDefs.map(tab => tab.key).join('|');
        const previousActive = state.activeTab;

        if (prevKeys !== nextKeys) {
            state.groups = {};
            tabDefs.forEach(def => {
                state.groups[def.key] = Array.isArray(groupMap[def.key]) ? groupMap[def.key] : [];
            });
            const nextActive = state.groups.hasOwnProperty(previousActive) ? previousActive : (tabDefs[0] ? tabDefs[0].key : 'all');
            buildTabs(tabDefs, nextActive);
        } else {
            state.tabs = tabDefs.slice();
            applyErrorTabCountToState();
            tabDefs.forEach(def => {
                state.groups[def.key] = Array.isArray(groupMap[def.key]) ? groupMap[def.key] : [];
            });
            updateTabLabelsAndCounts();
            if (!state.groups.hasOwnProperty(state.activeTab)) {
                const fallbackKey = tabDefs[0] ? tabDefs[0].key : 'all';
                setActiveTab(fallbackKey, { silent: true });
            } else {
                renderLogs();
            }
        }
    }

    function applyLegacy(logs) {
        const normalizedLogs = Array.isArray(logs) ? logs : [];
        const payload = buildLegacyPayload(normalizedLogs);
        applyPayload(payload);
    }

    function buildLegacyPayload(logs) {
        const meta = {
            grouping_source: 'type',
            available_columns: { channel: false, direction: false },
            generated_at: new Date().toISOString()
        };
        const groups = categorizeLogs(logs, meta.available_columns);
        const orderedGroups = Object.keys(groups).map(key => ({
            key,
            label: getDefaultLabel(key),
            logs: groups[key],
            count: groups[key].length
        }));

        return { groups: orderedGroups, meta };
    }

    function categorizeLogs(logs, availableColumns) {
        const grouped = {
            all: [],
            alerts: [],
            infrastructure: [],
            errors: [],
            other: []
        };

        logs.forEach(log => {
            grouped.all.push(log);
            const category = detectCategory(log, availableColumns);
            if (!grouped[category]) {
                grouped[category] = [];
            }
            grouped[category].push(log);
        });

        return grouped;
    }

    function detectCategory(log, availableColumns) {
        const typeValue = (log && log.type ? String(log.type) : '').toLowerCase();
        if (typeValue === 'error') {
            return 'errors';
        }
        if (typeValue === 'warning') {
            return 'alerts';
        }

        const candidates = [];
        if (availableColumns && availableColumns.direction && log && log.direction) {
            candidates.push(String(log.direction));
        }
        if (availableColumns && availableColumns.channel && log && log.channel) {
            candidates.push(String(log.channel));
        }
        if (log && log.category) {
            candidates.push(String(log.category));
        }
        if (log && log.severity) {
            candidates.push(String(log.severity));
        }
        if (typeValue) {
            candidates.push(typeValue);
        }

        const normalized = candidates
            .map(value => value.trim().toLowerCase())
            .filter(value => value.length > 0);

        if (matchesPattern(normalized, INFRA_PATTERNS)) {
            return 'infrastructure';
        }
        if (matchesPattern(normalized, ALERT_PATTERNS)) {
            return 'alerts';
        }
        if (matchesPattern(normalized, ERROR_PATTERNS)) {
            return 'errors';
        }

        return 'other';
    }

    function applyErrorTabCountToState() {
        if (!Array.isArray(state.tabs)) {
            return;
        }
        const details = state.errorDetails;
        const hasLoadedDetails = details && details.loaded;
        const count = hasLoadedDetails ? getErrorDetailsTotal(details) : null;
        state.tabs.forEach(tab => {
            if (tab && tab.key === 'errors' && count !== null) {
                tab.count = count;
            }
        });
    }

    function getErrorDetailsTotal(details) {
        if (!details) {
            return 0;
        }
        if (typeof details.total === 'number' && !Number.isNaN(details.total)) {
            return details.total;
        }
        if (Array.isArray(details.items)) {
            return details.items.length;
        }
        return 0;
    }

    function renderErrorDetailsView() {
        if (!state.logsEl) {
            return;
        }

        const details = state.errorDetails || createDefaultErrorDetailsState();
        state.errorDetails = details;

        if (details.loading && (!details.loaded || !Array.isArray(details.items) || details.items.length === 0)) {
            state.logsEl.innerHTML = '<div class="system-monitor-empty">Загрузка ошибок...</div>';
            return;
        }

        if (details.error) {
            const message = safeHtml(details.error);
            state.logsEl.innerHTML = `
                <div class="system-monitor-error" role="alert">${message}</div>
                <div class="system-errors-actions">
                    <button type="button" class="system-errors-button" data-error-action="retry">Повторить попытку</button>
                </div>
            `;
            return;
        }

        if (!details.loaded) {
            fetchErrorDetails({ page: details.page || 1, reason: 'initial-render' });
            state.logsEl.innerHTML = '<div class="system-monitor-empty">Загрузка ошибок...</div>';
            return;
        }

        if (!Array.isArray(details.items) || details.items.length === 0) {
            clearStatus();
            state.logsEl.innerHTML = '<div class="system-monitor-empty">Подробные ошибки отсутствуют.</div>';
            return;
        }

        clearStatus();
        const itemsHtml = details.items.map(buildErrorCardHtml).join('');
        const paginationHtml = buildErrorPagination(details);
        state.logsEl.innerHTML = `
            <div class="system-errors-list">${itemsHtml}</div>
            ${paginationHtml}
        `;
    }

    function buildErrorCardHtml(item) {
        const logId = item && Object.prototype.hasOwnProperty.call(item, 'id') ? item.id : null;
        const occurredAtRaw = item && item.occurred_at ? item.occurred_at : 'Неизвестно';
        const sourceRaw = item && item.source ? item.source : 'Источник не указан';
        const hintRaw = item && item.remediation_hint ? item.remediation_hint : 'Нет рекомендаций';
        const contextRaw = item && item.context ? item.context : '';
        const messageRaw = item && item.message ? item.message : '';

        const occurredAt = safeHtml(occurredAtRaw);
        const source = safeHtml(sourceRaw);
        const hint = safeHtml(hintRaw);
        const context = safeHtml(contextRaw);
        const message = safeHtml(messageRaw);
        const idAttr = logId !== null && logId !== undefined ? ` data-log-id="${safeHtml(logId)}"` : '';

        return `
            <article class="system-error-card"${idAttr}>
                <header class="system-error-card__header">
                    <span class="system-error-card__time" title="Время события">${occurredAt}</span>
                    <span class="system-error-card__source" title="Источник ошибки">${source}</span>
                </header>
                <div class="system-error-card__body">
                    ${message ? `<p class="system-error-card__message">${message}</p>` : ''}
                    ${context ? `<p class="system-error-card__context"><span class="system-error-card__context-label">Контекст:</span> ${context}</p>` : ''}
                    <p class="system-error-card__hint"><span class="system-error-card__hint-label">Подсказка:</span> ${hint}</p>
                </div>
            </article>
        `;
    }

    function buildErrorPagination(details) {
        const totalPages = details && typeof details.total_pages === 'number' ? details.total_pages : details.totalPages;
        const resolvedTotalPages = typeof totalPages === 'number' && totalPages > 0 ? totalPages : 0;
        if (resolvedTotalPages <= 1) {
            return '';
        }

        const page = details && typeof details.page === 'number' ? details.page : 1;
        const total = getErrorDetailsTotal(details);
        const infoParts = [`Страница ${page} из ${resolvedTotalPages}`];
        if (total > 0) {
            infoParts.push(`${total} ошибок`);
        }
        const infoText = infoParts.join(' · ');
        const prevDisabled = page <= 1 ? 'disabled' : '';
        const nextDisabled = page >= resolvedTotalPages ? 'disabled' : '';

        return `
            <div class="system-errors-pagination" role="navigation" aria-label="Навигация по ошибкам">
                <button type="button" class="system-errors-pagination__button" data-error-pagination="prev" ${prevDisabled}>Назад</button>
                <span class="system-errors-pagination__info">${safeHtml(infoText)}</span>
                <button type="button" class="system-errors-pagination__button" data-error-pagination="next" ${nextDisabled}>Вперёд</button>
            </div>
        `;
    }

    function fetchErrorDetails(options = {}) {
        const details = state.errorDetails || createDefaultErrorDetailsState();
        state.errorDetails = details;

        if (details.loading && !options.forceReload) {
            return Promise.resolve([]);
        }

        const requestedPage = typeof options.page === 'number' && options.page > 0 ? Math.floor(options.page) : (details.page || 1);
        const perPage = details.perPage && details.perPage > 0 ? details.perPage : DEFAULT_ERRORS_PER_PAGE;
        details.loading = true;
        details.error = null;
        details.page = requestedPage;

        if (state.activeTab === 'errors' && state.statusEl) {
            state.statusEl.textContent = 'Загрузка ошибок...';
            state.statusEl.classList.remove('system-monitor__status--error');
            state.statusEl.hidden = false;
        }

        const params = new URLSearchParams({
            page: String(requestedPage),
            per_page: String(perPage)
        });

        return fetch(`${ERRORS_ENDPOINT}?${params.toString()}`, { credentials: 'same-origin' })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                if (!data || data.success !== true) {
                    throw new Error(data && data.message ? data.message : 'Не удалось получить ошибки');
                }

                details.items = Array.isArray(data.items) ? data.items : [];
                details.page = typeof data.page === 'number' && data.page > 0 ? data.page : requestedPage;
                details.perPage = typeof data.per_page === 'number' && data.per_page > 0 ? data.per_page : perPage;
                details.total = typeof data.total === 'number' ? data.total : details.items.length;
                details.totalPages = typeof data.total_pages === 'number'
                    ? data.total_pages
                    : (details.perPage > 0 ? Math.ceil(details.total / details.perPage) : 0);
                details.loaded = true;
                details.loading = false;
                details.error = null;

                applyErrorTabCountToState();
                updateTabLabelsAndCounts();

                if (state.activeTab === 'errors') {
                    clearStatus();
                    renderErrorDetailsView();
                }

                return details.items;
            })
            .catch(error => {
                details.loading = false;
                details.error = error && error.message ? error.message : 'Не удалось загрузить ошибки системы.';
                console.error('SystemMonitorTabs: ошибка загрузки подробных ошибок', error);
                if (state.activeTab === 'errors') {
                    showError('Не удалось загрузить ошибки системы.');
                }

                const now = Date.now();
                if (!details.lastNotificationAt || now - details.lastNotificationAt > NOTIFICATION_THROTTLE_MS) {
                    notifyUser('Не удалось загрузить ошибки системы. Попробуйте повторить позже.', 'error');
                    details.lastNotificationAt = now;
                }

                if (state.activeTab === 'errors') {
                    renderErrorDetailsView();
                }

                return [];
            });
    }

    function handleLogsClick(event) {
        const target = event.target;
        if (!target) {
            return;
        }

        // Check for log item click (for detailed view)
        const logItem = target.closest('.log-item');
        if (logItem && !target.closest('button')) {
            const logId = logItem.getAttribute('data-log-id');
            if (logId) {
                showLogDetails(logId);
            }
            return;
        }

        const paginationButton = target.closest('[data-error-pagination]');
        if (paginationButton) {
            event.preventDefault();
            const action = paginationButton.getAttribute('data-error-pagination');
            const details = state.errorDetails || createDefaultErrorDetailsState();
            state.errorDetails = details;
            if (details.loading) {
                return;
            }

            const currentPage = details.page || 1;
            const totalPages = details.totalPages || 1;
            let nextPage = currentPage;
            if (action === 'prev' && currentPage > 1) {
                nextPage = currentPage - 1;
            } else if (action === 'next' && currentPage < totalPages) {
                nextPage = currentPage + 1;
            }

            if (nextPage !== currentPage) {
                fetchErrorDetails({ page: nextPage, reason: 'pagination' });
            }
            return;
        }

        const retryButton = target.closest('[data-error-action="retry"]');
        if (retryButton) {
            event.preventDefault();
            const details = state.errorDetails || createDefaultErrorDetailsState();
            state.errorDetails = details;
            if (details.loading) {
                return;
            }
            fetchErrorDetails({ page: details.page || 1, reason: 'retry', forceReload: true });
        }
    }

    function showLogDetails(logId) {
        // Find log in current groups
        let log = null;
        for (const key in state.groups) {
            if (state.groups.hasOwnProperty(key)) {
                log = state.groups[key].find(l => l.id == logId);
                if (log) {
                    break;
                }
            }
        }

        if (!log) {
            return;
        }

        // Create modal
        const overlay = document.createElement('div');
        overlay.className = 'log-details-modal';
        overlay.style.cssText = 'position: fixed; inset: 0; background: rgba(0,0,0,0.5); display: flex; align-items: center; justify-content: center; z-index: 10000;';
        
        const modal = document.createElement('div');
        modal.style.cssText = 'background: #fff; padding: 24px; border-radius: 12px; max-width: 800px; max-height: 90vh; overflow-y: auto; position: relative;';
        
        const safeHtml = (str) => {
            const div = document.createElement('div');
            div.textContent = str || '';
            return div.innerHTML;
        };

        modal.innerHTML = `
            <button onclick="this.closest('.log-details-modal').remove()" style="position: absolute; top: 12px; right: 12px; background: none; border: none; font-size: 24px; cursor: pointer; color: #666;">&times;</button>
            <h2 style="margin-top: 0; font-size: 20px; color: #1e293b;">Детали события</h2>
            <div style="display: grid; gap: 12px; margin-top: 16px;">
                <div><strong>ID:</strong> ${safeHtml(log.id || '—')}</div>
                <div><strong>Тип:</strong> ${safeHtml(log.type || '—')}</div>
                ${log.severity ? `<div><strong>Серьезность:</strong> ${safeHtml(log.severity)}</div>` : ''}
                ${log.category ? `<div><strong>Категория:</strong> ${safeHtml(log.category)}</div>` : ''}
                <div><strong>Сообщение:</strong><div style="margin-top: 4px; padding: 8px; background: #f8fafc; border-radius: 6px; white-space: pre-wrap; word-break: break-word;">${safeHtml(log.message || '—')}</div></div>
                ${log.user_id ? `<div><strong>Пользователь ID:</strong> ${safeHtml(log.user_id)}</div>` : ''}
                ${log.ip_address ? `<div><strong>IP адрес:</strong> ${safeHtml(log.ip_address)}</div>` : ''}
                ${log.user_agent ? `<div><strong>User Agent:</strong><div style="margin-top: 4px; padding: 8px; background: #f8fafc; border-radius: 6px; font-size: 12px; word-break: break-word;">${safeHtml(log.user_agent)}</div></div>` : ''}
                ${log.request_uri ? `<div><strong>URI:</strong> ${safeHtml(log.request_uri)}</div>` : ''}
                ${log.request_method ? `<div><strong>Метод:</strong> ${safeHtml(log.request_method)}</div>` : ''}
                <div><strong>Дата создания:</strong> ${safeHtml(log.created_at || '—')}</div>
                <div><strong>Прочитано:</strong> ${log.is_read ? 'Да' : 'Нет'}</div>
            </div>
        `;

        overlay.appendChild(modal);
        overlay.onclick = (e) => {
            if (e.target === overlay) {
                overlay.remove();
            }
        };
        document.body.appendChild(overlay);
    }

    function initializeFilters() {
        const filtersEl = state.container?.querySelector('.system-monitor__filters');
        if (!filtersEl) {
            return;
        }

        // Filters are now always visible, no toggle button needed

        const btnApply = filtersEl.querySelector('#btnApplyFilters');
        const btnReset = filtersEl.querySelector('#btnResetFilters');
        const btnExport = filtersEl.querySelector('#btnExportLogs');

        if (btnApply) {
            btnApply.onclick = applyFilters;
        }

        if (btnReset) {
            btnReset.onclick = resetFilters;
        }

        if (btnExport) {
            btnExport.onclick = exportLogs;
        }
    }

    function applyFilters() {
        const type = document.getElementById('filterType')?.value || '';
        const severity = document.getElementById('filterSeverity')?.value || '';
        const category = document.getElementById('filterCategory')?.value || '';
        const dateFrom = document.getElementById('filterDateFrom')?.value || '';
        const dateTo = document.getElementById('filterDateTo')?.value || '';
        const search = document.getElementById('filterSearch')?.value || '';

        const params = new URLSearchParams();
        if (type) params.set('type', type);
        if (severity) params.set('severity', severity);
        if (category) params.set('category', category);
        if (dateFrom) params.set('date_from', dateFrom);
        if (dateTo) params.set('date_to', dateTo);
        if (search) params.set('search', search);
        params.set('page', '1');
        params.set('per_page', '100');

        showLoading('Загрузка отфильтрованных логов...');

        fetch('api/get_system_logs_filtered.php?' + params.toString(), { credentials: 'same-origin' })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const logs = data.logs || [];
                    const payload = {
                        success: true,
                        groups: [{
                            key: state.activeTab,
                            label: getDefaultLabel(state.activeTab),
                            logs: logs,
                            count: logs.length
                        }],
                        total: data.pagination?.total || logs.length
                    };
                    applyPayload(payload);
                } else {
                    showError('Не удалось загрузить отфильтрованные логи: ' + (data.message || 'Неизвестная ошибка'));
                }
            })
            .catch(err => {
                showError('Ошибка загрузки: ' + err.message);
            });
    }

    function resetFilters() {
        document.getElementById('filterType').value = '';
        document.getElementById('filterSeverity').value = '';
        document.getElementById('filterCategory').value = '';
        document.getElementById('filterDateFrom').value = '';
        document.getElementById('filterDateTo').value = '';
        document.getElementById('filterSearch').value = '';
        
        // Reload original data
        if (typeof loadSystemLogs === 'function') {
            loadSystemLogs();
        }
    }

    function exportLogs() {
        const logs = state.groups[state.activeTab] || [];
        if (logs.length === 0) {
            alert('Нет данных для экспорта');
            return;
        }

        const format = prompt('Выберите формат экспорта:\n1 - CSV\n2 - JSON', '1');
        if (!format) {
            return;
        }

        if (format === '1') {
            // Export as CSV
            const headers = ['ID', 'Тип', 'Серьезность', 'Категория', 'Сообщение', 'Пользователь', 'IP', 'Дата'];
            const rows = logs.map(log => [
                log.id || '',
                log.type || '',
                log.severity || '',
                log.category || '',
                (log.message || '').replace(/"/g, '""'),
                log.user_id || '',
                log.ip_address || '',
                log.created_at || ''
            ]);

            const csvContent = [
                headers.map(h => `"${h}"`).join(','),
                ...rows.map(row => row.map(cell => `"${cell}"`).join(','))
            ].join('\n');

            const blob = new Blob(['\ufeff' + csvContent], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `system_logs_${new Date().toISOString().split('T')[0]}.csv`;
            link.click();
        } else {
            // Export as JSON
            const jsonContent = JSON.stringify(logs, null, 2);
            const blob = new Blob([jsonContent], { type: 'application/json' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `system_logs_${new Date().toISOString().split('T')[0]}.json`;
            link.click();
        }
    }

    function notifyUser(message, type = 'info') {
        const finalMessage = typeof message === 'string' && message.trim().length > 0
            ? message
            : 'Произошло событие';

        if (typeof global.showToast === 'function') {
            global.showToast(finalMessage, type);
            return;
        }

        if (typeof global.dispatchEvent === 'function' && typeof global.CustomEvent === 'function') {
            global.dispatchEvent(new CustomEvent('system-monitor:notify', {
                detail: { message: finalMessage, type }
            }));
            return;
        }

        if (type === 'error' && typeof global.alert === 'function') {
            global.alert(finalMessage);
        }
    }

    function safeHtml(value) {
        if (value === null || value === undefined) {
            return '';
        }
        const stringValue = typeof value === 'string' ? value : String(value);
        if (typeof global.escapeHtml === 'function') {
            return global.escapeHtml(stringValue);
        }
        return stringValue
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function matchesPattern(values, patterns) {
        return values.some(value => patterns.some(pattern => value.includes(pattern)));
    }

    global.SystemMonitorTabs = {
        mount,
        isMounted,
        showLoading,
        showError,
        applyPayload,
        applyLegacy,
        getActiveTab: () => state.activeTab
    };
})(window);
