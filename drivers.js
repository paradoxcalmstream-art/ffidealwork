const DRIVER_ROWS_PER_PAGE = 15;
const DRIVER_DEPARTURES_API = 'api/driver_shipments.php';
const DRIVER_REPORT_API = 'api/driver_shipments_report.php';
const DRIVER_FILTER_OPTIONS_URL = 'filter_options.php';
const DRIVER_CHAT_THREADS_API = 'api/driver_messages.php';
const DRIVER_ROUTES_API = 'api/driver_routes.php';
const DRIVER_ROUTES_DEFAULT_LIMIT = 200;
const DRIVER_ROUTES_MAX_LIMIT = 200;
const DRIVER_ROUTE_PALLETS_API = 'api/driver_route_pallets.php';
const ADMIN_ROUTE_DETACH_API = 'api/admin_route_detach.php';
const DRIVER_SHIPMENTS_STATUSES = [
    'Готов к отправке',
    'Ожидает отправки',
    'Приём заявок',
    'В пути',
    'На складе',
    'На выгрузке',
    'Завершено'
];

let driversData = [];
let filteredDrivers = [];
let currentDriverPage = 1;
let driverSearchValue = '';
let driverActiveTab = 'drivers';
let driversRequestPromise = null;

function getGlobalUserRole() {
    if (typeof userRole !== 'undefined') {
        return userRole;
    }
    if (typeof window !== 'undefined' && typeof window.userRole !== 'undefined') {
        return window.userRole;
    }
    return '';
}

function canAccessDriverShipmentsTab() {
    return getGlobalUserRole() === 'admin';
}

const driverShipmentsState = {
    includeActive: true,

    groupMode: 'date',

    viewContainer: null
};

const departuresState = {
    initialized: false,
    loading: false,
    assigning: false,
    error: '',
    filters: {
        city: '',
        warehouse: '',
        date: ''
    },
    options: {
        cities: [],
        warehouses: []
    },
    shipments: [],
    selected: new Set(),
    selectedDriver: null,
    filtersLoading: false
};

const driverChatsState = {
    loading: false,
    threads: [],
    error: '',
    selectedKey: '',
    conversation: null,
    messagesLoading: false,
    sending: false,
    messageError: ''
};

const routesState = {
    initialized: false,
    loading: false,
    error: '',
    routes: [],
    limit: DRIVER_ROUTES_DEFAULT_LIMIT,
    filters: {
        city: '',
        date: '',
        driver: '',
        hub: '',
        routeId: '',
        search: ''
    },
    options: {
        cities: [],
        drivers: [],
        hubs: []
    },
    optionsLoading: false,
    pending: new Map(),
    conversion: new Map(),
    saving: new Set(),
    validation: new Map(),
    selectedDrivers: new Map(),
    assigningDrivers: new Set(),
    detachRouteMode: new Map(),
    _adminSelectedWarehouses: new Map(),
    detaching: new Set(),
    detachErrors: new Map()
};

Object.defineProperty(routesState, 'selectedWarehouses', {
    get() {
        return this._adminSelectedWarehouses;
    },
    set(value) {
        this._adminSelectedWarehouses = value instanceof Map ? value : new Map();
    },
    enumerable: true,
    configurable: true
});

Object.defineProperty(routesState, 'adminSelectedWarehouses', {
    get() {
        return this._adminSelectedWarehouses;
    },
    set(value) {
        this._adminSelectedWarehouses = value instanceof Map ? value : new Map();
    },
    enumerable: true,
    configurable: true
});

function escapeDriverHtml(text) {
    const div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
}

function truncateChatText(text, maxLength = 120) {
    if (!text) {
        return '';
    }
    const normalized = String(text).trim();
    if (normalized.length <= maxLength) {
        return normalized;
    }
    return `${normalized.slice(0, maxLength - 1)}…`;
}

function formatChatDate(value) {
    if (!value) {
        return '';
    }
    const trimmed = String(value).trim();
    if (!trimmed) {
        return '';
    }
    let date = new Date(trimmed);
    if (Number.isNaN(date.getTime())) {
        date = new Date(trimmed.replace(' ', 'T'));
    }
    if (Number.isNaN(date.getTime())) {
        return trimmed;
    }
    return date.toLocaleDateString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric'
    });
}

function formatChatDateTime(value) {
    if (!value) {
        return '';
    }
    const trimmed = String(value).trim();
    if (!trimmed) {
        return '';
    }
    let date = new Date(trimmed);
    if (Number.isNaN(date.getTime())) {
        date = new Date(trimmed.replace(' ', 'T'));
    }
    if (Number.isNaN(date.getTime())) {
        return trimmed;
    }
    return date.toLocaleString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
    });
}

function formatDriverDate(value) {
    if (value === null || value === undefined) {
        return '';
    }

    const text = String(value).trim();
    if (!text) {
        return '';
    }

    if (/^\d{4}-\d{2}-\d{2}$/.test(text)) {
        const [year, month, day] = text.split('-');
        return `${day}.${month}.${year}`;
    }

    let date = new Date(text);
    if (Number.isNaN(date.getTime())) {
        date = new Date(text.replace(' ', 'T'));
    }
    if (Number.isNaN(date.getTime())) {
        return text;
    }

    const day = String(date.getDate()).padStart(2, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const year = date.getFullYear();
    return `${day}.${month}.${year}`;
}

function buildChatThreadKey(chatId, scheduleId) {
    return `${chatId}:${scheduleId}`;
}

async function loadDrivers(preserveSearch = false) {
    const container = document.getElementById('dynamicContent');
    if (!container) {
        return;
    }

    window.improvementContext?.setContext('drivers', driverActiveTab);

    ensureDriverStyles();

    if (!canAccessDriverShipmentsTab() && driverActiveTab === 'shipments') {
        driverActiveTab = 'drivers';
    }

    destroyDriverShipmentsTab();

    renderDriversShell(container);
    bindDriverTabs(container);

    if (driverActiveTab === 'drivers') {
        await loadDriverList(preserveSearch);
    } else if (driverActiveTab === 'departures') {
        renderDeparturesPanel();
        await initializeDeparturesTab();
    } else if (driverActiveTab === 'routes') {
        renderRoutesPanel();
        await initializeRoutesTab();
    } else if (driverActiveTab === 'chats') {
        await loadDriverChatsTab();
    } else if (driverActiveTab === 'shipments') {
        renderDriverShipmentsTab();
    }
}

function renderDriversShell(container) {
    const showShipmentsTab = canAccessDriverShipmentsTab();
    container.innerHTML = `
        <section class="drivers-section">
            <div class="drivers-tabs" role="tablist">
                <button type="button" class="drivers-tab ${driverActiveTab === 'drivers' ? 'active' : ''}" data-tab="drivers" data-section-key="drivers" data-tab-key="drivers" role="tab" aria-selected="${driverActiveTab === 'drivers'}">Водители</button>
                <button type="button" class="drivers-tab ${driverActiveTab === 'departures' ? 'active' : ''}" data-tab="departures" data-section-key="drivers" data-tab-key="departures" role="tab" aria-selected="${driverActiveTab === 'departures'}">Отправления</button>
                <button type="button" class="drivers-tab ${driverActiveTab === 'routes' ? 'active' : ''}" data-tab="routes" data-section-key="drivers" data-tab-key="routes" role="tab" aria-selected="${driverActiveTab === 'routes'}">Рейсы</button>
                <button type="button" class="drivers-tab ${driverActiveTab === 'chats' ? 'active' : ''}" data-tab="chats" data-section-key="drivers" data-tab-key="chats" role="tab" aria-selected="${driverActiveTab === 'chats'}">Чаты</button>
                ${showShipmentsTab ? `<button type="button" class="drivers-tab ${driverActiveTab === 'shipments' ? 'active' : ''}" data-tab="shipments" data-section-key="drivers" data-tab-key="shipments" role="tab" aria-selected="${driverActiveTab === 'shipments'}">Список отправлений</button>` : ''}
            </div>
            <div class="drivers-tab-panels">
                <div id="driversTabPanel" class="drivers-tab-panel ${driverActiveTab === 'drivers' ? 'active' : ''}" role="tabpanel" aria-labelledby="driversTab"></div>
                <div id="departuresTabPanel" class="drivers-tab-panel ${driverActiveTab === 'departures' ? 'active' : ''}" role="tabpanel" aria-labelledby="departuresTab"></div>
                <div id="routesTabPanel" class="drivers-tab-panel ${driverActiveTab === 'routes' ? 'active' : ''}" role="tabpanel" aria-labelledby="routesTab"></div>
                <div id="chatsTabPanel" class="drivers-tab-panel ${driverActiveTab === 'chats' ? 'active' : ''}" role="tabpanel" aria-labelledby="chatsTab"></div>
                ${showShipmentsTab ? `<div id="shipmentsTabPanel" class="drivers-tab-panel ${driverActiveTab === 'shipments' ? 'active' : ''}" role="tabpanel" aria-labelledby="shipmentsTab"></div>` : ''}
            </div>
        </section>
    `;
}

function bindDriverTabs(container) {
    container.querySelectorAll('.drivers-tab').forEach(btn => {
        btn.addEventListener('click', async () => {
            const tab = btn.dataset.tab;
            if (!tab || tab === driverActiveTab) {
                return;
            }
            if (tab === 'shipments' && !canAccessDriverShipmentsTab()) {
                return;
            }
            const previousTab = driverActiveTab;
            driverActiveTab = tab;
            container.querySelectorAll('.drivers-tab').forEach(el => {
                el.classList.toggle('active', el.dataset.tab === tab);
                el.setAttribute('aria-selected', String(el.dataset.tab === tab));
            });
            container.querySelectorAll('.drivers-tab-panel').forEach(panel => {
                let matchId = 'driversTabPanel';
                if (tab === 'departures') {
                    matchId = 'departuresTabPanel';
                } else if (tab === 'routes') {
                    matchId = 'routesTabPanel';
                } else if (tab === 'chats') {
                    matchId = 'chatsTabPanel';
                } else if (tab === 'shipments') {
                    matchId = 'shipmentsTabPanel';
                }
                panel.classList.toggle('active', panel.id === matchId);
            });

            if (previousTab === 'shipments' && tab !== 'shipments') {
                destroyDriverShipmentsTab();
            }

            if (tab === 'drivers') {
                await loadDriverList(true);
            } else if (tab === 'departures') {
                renderDeparturesPanel();
                await initializeDeparturesTab();
            } else if (tab === 'routes') {
                renderRoutesPanel();
                await initializeRoutesTab();
            } else if (tab === 'chats') {
                await loadDriverChatsTab();
            } else if (tab === 'shipments') {
                renderDriverShipmentsTab();
            }
        });
    });
}

function renderDriverShipmentsTab() {
    if (!canAccessDriverShipmentsTab()) {
        return;
    }
    const panel = document.getElementById('shipmentsTabPanel');
    if (!panel) {
        return;
    }

    destroyDriverShipmentsTab();

    panel.innerHTML = `
        <div class="driver-shipments-panel">
            <h2>Список отправлений</h2>
            <div class="driver-shipments-view"></div>
        </div>
    `;

    const viewContainer = panel.querySelector('.driver-shipments-view');
    driverShipmentsState.viewContainer = viewContainer;

    if (typeof renderShipmentReportView === 'function') {
        renderShipmentReportView(viewContainer, {
            defaultIncludeActive: driverShipmentsState.includeActive,
            defaultGroupMode: driverShipmentsState.groupMode,
            onIncludeActiveChange(value) {
                driverShipmentsState.includeActive = value;
            },
            onGroupModeChange(mode) {
                driverShipmentsState.groupMode = mode === 'trip' ? 'trip' : 'date';
            }
        });
    } else {
        viewContainer.innerHTML = '<p>Модуль списка отправлений недоступен.</p>';
    }
}

function destroyDriverShipmentsTab() {
    if (driverShipmentsState.viewContainer && typeof destroyShipmentReportView === 'function') {
        destroyShipmentReportView(driverShipmentsState.viewContainer);
    }
    driverShipmentsState.viewContainer = null;
}

function normalizeDriverListEntry(entry) {
    if (!entry || typeof entry !== 'object') {
        return null;
    }

    const normalized = { ...entry };
    const driverRecordId = parsePositiveInt(entry.id);
    const accountId = parsePositiveInt(entry.account_id ?? entry.accountId ?? null);
    const resolvedId = driverRecordId || accountId;
    if (!resolvedId) {
        return null;
    }
    normalized.id = resolvedId;
    normalized.driver_record_id = driverRecordId || null;
    normalized.account_id = accountId || null;

    const chatId = parsePositiveInt(entry.chat_id ?? entry.chatId ?? null);
    normalized.chat_id = chatId || null;

    normalized.phone = typeof entry.phone === 'string' ? entry.phone : (entry.phone != null ? String(entry.phone) : null);
    normalized.email = typeof entry.email === 'string' ? entry.email : (entry.email != null ? String(entry.email) : null);

    const profile = entry.profile && typeof entry.profile === 'object' ? entry.profile : {};
    normalized.profile = {
        fio: profile.fio || null,
        phone: profile.phone || null,
        car_number: profile.car_number || null,
        car_brand: profile.car_brand || null
    };

    const registration = entry.registration && typeof entry.registration === 'object' ? entry.registration : {};
    normalized.registration = {
        step: registration.step || null,
        fio: registration.fio || null,
        phone: registration.phone || null,
        car_number: registration.car_number || null,
        car_brand: registration.car_brand || null
    };

    normalized.profile_status = entry.profile_status || null;
    normalized.profile_status_code = entry.profile_status_code || null;
    normalized.missing_fields = Array.isArray(entry.missing_fields) ? entry.missing_fields.slice() : [];
    normalized.current_routes = Array.isArray(entry.current_routes) ? entry.current_routes.slice() : [];

    return normalized;
}

async function requestDriversList(force = false) {
    if (!force && driversData.length) {
        return driversData;
    }

    if (driversRequestPromise && !force) {
        return driversRequestPromise;
    }

    driversRequestPromise = fetch('api/get_drivers.php', {
        headers: {
            'Accept': 'application/json'
        }
    })
        .then(response => {
            if (!response.ok) {
                throw new Error(`Ошибка запроса: ${response.status}`);
            }
            return response.json();
        })
        .then(payload => {
            if (!payload.success) {
                throw new Error(payload.message || 'Не удалось загрузить список водителей.');
            }
            driversData = Array.isArray(payload.drivers)
                ? payload.drivers.map(normalizeDriverListEntry).filter(Boolean)
                : [];
            filteredDrivers = driversData.slice();
            currentDriverPage = 1;
            return driversData;
        })
        .finally(() => {
            driversRequestPromise = null;
        });

    return driversRequestPromise;
}

async function loadDriverList(preserveSearch = false) {
    const panel = document.getElementById('driversTabPanel');
    if (!panel) {
        return;
    }

    if (!preserveSearch) {
        driverSearchValue = '';
    }

    panel.innerHTML = `
        <div class="drivers-header">
            <h2>Водители</h2>
            <p class="drivers-subtitle">Загрузка данных...</p>
        </div>
    `;

    try {
        await requestDriversList(true);
        if (driverSearchValue.trim()) {
            applyDriverSearch(driverSearchValue);
        } else {
            renderDriversPage();
        }
    } catch (error) {
        console.error('loadDriverList error:', error);
        panel.innerHTML = `
            <div class="drivers-header">
                <h2>Водители</h2>
                <p class="drivers-error">${escapeDriverHtml(error.message)}</p>
            </div>
            <button class="drivers-retry" id="driversRetryBtn">Повторить попытку</button>
        `;

        const retry = document.getElementById('driversRetryBtn');
        if (retry) {
            retry.addEventListener('click', () => loadDriverList(false));
        }
    }
}

function renderDriversPage() {
    const panel = document.getElementById('driversTabPanel');
    if (!panel) {
        return;
    }

    const total = filteredDrivers.length;
    const from = (currentDriverPage - 1) * DRIVER_ROWS_PER_PAGE;
    const to = from + DRIVER_ROWS_PER_PAGE;
    const pageItems = filteredDrivers.slice(from, to);

    const tableRows = pageItems.map(buildDriverRowHtml).join('') || `
        <tr>
            <td colspan="8" class="drivers-empty">Нет зарегистрированных водителей.</td>
        </tr>
    `;

    panel.innerHTML = `
        <div class="drivers-header">
            <h2>Водители</h2>
            <div class="drivers-actions">
                <input id="driverSearch" type="search" class="drivers-search" placeholder="Поиск по телефону, email или ФИО" value="${escapeDriverHtml(driverSearchValue)}">
                <button id="addDriverBtn" class="drivers-add"><i class="fas fa-plus"></i> Новый водитель</button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="drivers-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Логин</th>
                        <th>Email</th>
                        <th>Профиль</th>
                        <th>Заполненность</th>
                        <th>Регистрация</th>
                        <th>Рейс</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody id="driversTbody">
                    ${tableRows}
                </tbody>
            </table>
        </div>
        ${buildDriversPagination(total)}
    `;

    const search = document.getElementById('driverSearch');
    if (search) {
        search.addEventListener('input', () => {
            applyDriverSearch(search.value);
        });
    }

    const addBtn = document.getElementById('addDriverBtn');
    if (addBtn) {
        addBtn.addEventListener('click', openDriverModal);
    }

    const tbody = document.getElementById('driversTbody');
    if (tbody) {
        tbody.addEventListener('click', handleDriversTableClick);
    }

    attachPaginationHandlers();
}

function buildDriverRowHtml(driver) {
    const login = escapeDriverHtml(driver.phone || driver.email || '-');
    const email = escapeDriverHtml(driver.email || '-');
    const profile = driver.profile || {};
    const reg = driver.registration || {};
    const routes = Array.isArray(driver.current_routes) ? driver.current_routes : [];
    const accountIdValue = parsePositiveInt(driver.account_id ?? null);
    const driverRecordIdValue = parsePositiveInt(driver.driver_record_id ?? null);
    const accountAttr = accountIdValue ? ` data-account-id="${accountIdValue}"` : '';
    const recordAttr = driverRecordIdValue ? ` data-driver-record-id="${driverRecordIdValue}"` : '';
    const driverIdValue = parsePositiveInt(driver.id ?? null);
    const rowAttrs = [];
    if (driverIdValue) rowAttrs.push(`data-driver-id="${driverIdValue}"`);
    if (accountIdValue) rowAttrs.push(`data-account-id="${accountIdValue}"`);
    if (driverRecordIdValue) rowAttrs.push(`data-driver-record-id="${driverRecordIdValue}"`);
    const rowAttrString = rowAttrs.length ? ' ' + rowAttrs.join(' ') : '';
    const displayId = driverIdValue || (driver.id != null ? String(driver.id) : '');

    const profileLines = [];
    if (profile.fio) profileLines.push(`<span class="drivers-tag"><i class="fas fa-id-badge"></i> ${escapeDriverHtml(profile.fio)}</span>`);
    if (profile.phone) profileLines.push(`<span class="drivers-tag"><i class="fas fa-phone"></i> ${escapeDriverHtml(profile.phone)}</span>`);
    if (profile.car_number) profileLines.push(`<span class="drivers-tag"><i class="fas fa-car"></i> ${escapeDriverHtml(profile.car_number)}</span>`);
    if (profile.car_brand) profileLines.push(`<span class="drivers-tag"><i class="fas fa-car-side"></i> ${escapeDriverHtml(profile.car_brand)}</span>`);

    const regLines = [];
    if (reg.step) regLines.push(`Этап: ${escapeDriverHtml(reg.step)}`);
    if (reg.fio && !profile.fio) regLines.push(`ФИО: ${escapeDriverHtml(reg.fio)}`);
    if (reg.phone && !profile.phone) regLines.push(`Телефон: ${escapeDriverHtml(reg.phone)}`);

    const missing = Array.isArray(driver.missing_fields) && driver.missing_fields.length
        ? `<div class="drivers-missing">Отсутствуют: ${driver.missing_fields.map(escapeDriverHtml).join(', ')}</div>`
        : '';

    const routesHtml = routes.length
        ? `<div class="drivers-route-cards">${routes.map(buildDriverRouteCardHtml).join('')}</div>`
        : '<span class="drivers-route-empty">Нет активных рейсов</span>';

    return `
        <tr class="drivers-row"${rowAttrString}>
            <td>${displayId || '-'}</td>
            <td>${login}</td>
            <td>${email}</td>
            <td>
                ${profileLines.join('<br>') || '<span class="drivers-empty">—</span>'}
            </td>
            <td>
                <div class="drivers-status drivers-status-${driver.profile_status_code || 'empty'}">
                    ${escapeDriverHtml(driver.profile_status || 'Нет данных')}
                </div>
                ${missing}
            </td>
            <td>
                ${regLines.join('<br>') || '<span class="drivers-empty">—</span>'}
            </td>
            <td class="drivers-routes-cell">
                ${routesHtml}
            </td>
            <td class="drivers-actions-cell">
                <button type="button" class="drivers-delete" data-driver-id="${driver.id}"${recordAttr}${accountAttr}>
                    <i class="fas fa-trash"></i>
                    <span>Удалить</span>
                </button>
            </td>
        </tr>
    `;
}

function extractDriverRouteSummary(route) {
    const departure = formatDriverDate(route?.departure_date || route?.accept_date || '') || '—';
    const delivery = formatDriverDate(route?.delivery_date || '') || '';
    const citiesList = Array.isArray(route?.cities)
        ? route.cities.map(city => String(city).trim()).filter(Boolean)
        : [];
    const warehousesList = Array.isArray(route?.warehouses)
        ? route.warehouses.map(name => String(name).trim()).filter(Boolean)
        : [];

    const citiesText = citiesList.length ? citiesList.join(', ') : '—';
    const warehousesText = warehousesList.length ? warehousesList.join(', ') : '—';
    const searchPieces = [
        route?.status || '',
        departure !== '—' ? departure : '',
        delivery,
        citiesText !== '—' ? citiesText : '',
        warehousesText !== '—' ? warehousesText : ''
    ].filter(Boolean);

    return { departure, delivery, citiesText, warehousesText, searchPieces };
}

function buildDriverRouteCardHtml(route) {
    if (!route || typeof route !== 'object') {
        return '';
    }

    const scheduleId = route.schedule_id != null ? String(route.schedule_id) : '';
    const { departure, citiesText, warehousesText, searchPieces } = extractDriverRouteSummary(route);

    const segments = [
        `Выезд ${escapeDriverHtml(departure)}`,
        `Города: ${escapeDriverHtml(citiesText)}`,
        `Склады: ${escapeDriverHtml(warehousesText)}`
    ];

    const attributes = [
        scheduleId ? `data-schedule-id="${escapeDriverHtml(scheduleId)}"` : '',
        searchPieces.length ? `data-search="${escapeDriverHtml(searchPieces.join(' ').toLowerCase())}"` : ''
    ].filter(Boolean).join(' ');

    return `<div class="drivers-route-card"${attributes ? ' ' + attributes : ''}>${segments.join(' · ')}</div>`;
}

async function handleDriversTableClick(event) {
    const deleteButton = event.target.closest('.drivers-delete');
    if (!deleteButton) {
        const row = event.target.closest('tr.drivers-row');
        if (!row) {
            return;
        }
        const rowDriverId = parsePositiveInt(row.dataset.driverId ?? null);
        if (!rowDriverId) {
            return;
        }
        const driver = driversData.find(item => parsePositiveInt(item.id ?? null) === rowDriverId);
        if (!driver) {
            return;
        }
        openDriverReportModal(driver);
        return;
    }
    const button = deleteButton;
    event.preventDefault();

    const driverId = Number(button.dataset.driverId);
    const driverRecordId = Number(button.dataset.driverRecordId || 0);
    const hasDriverRecordId = Number.isInteger(driverRecordId) && driverRecordId > 0;
    if (!Number.isInteger(driverId) || driverId <= 0) {
        return;
    }

    const driver = driversData.find(item => item.id === driverId);
    const accountId = driver
        ? parsePositiveInt(button.dataset.accountId ?? driver.account_id ?? null)
        : parsePositiveInt(button.dataset.accountId ?? null);
    const driverLabel = driver
        ? (driver.profile?.fio || driver.name || driver.phone || driver.email || `ID ${driverId}`)
        : `ID ${driverId}`;

    const confirmed = window.confirm(`Удалить водителя ${driverLabel}?`);
    if (!confirmed) {
        return;
    }

    button.disabled = true;

    try {
        const requestPayload = {
            driver_id: accountId || driverId,
            driver_record_id: hasDriverRecordId ? driverRecordId : driverId
        };

        const response = await fetch('api/delete_driver.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify(requestPayload)
        });

        const payload = await response.json().catch(() => ({}));
        if (!response.ok || !payload.success) {
            const message = payload && payload.message
                ? payload.message
                : `Не удалось удалить водителя (статус ${response.status}).`;
            throw new Error(message);
        }

        driversData = driversData.filter(item => item.id !== driverId);
        filteredDrivers = filteredDrivers.filter(item => item.id !== driverId);

        if (filteredDrivers.length === 0) {
            currentDriverPage = 1;
        } else {
            const totalPages = Math.max(1, Math.ceil(filteredDrivers.length / DRIVER_ROWS_PER_PAGE));
            if (currentDriverPage > totalPages) {
                currentDriverPage = totalPages;
            }
        }

        renderDriversPage();

        if (typeof showToast === 'function') {
            showToast(payload.message || 'Водитель удалён.', 'success');
        } else {
            console.log(payload.message || 'Водитель удалён.');
        }
    } catch (error) {
        console.error('handleDriversTableClick error:', error);
        if (typeof showToast === 'function') {
            showToast(error.message, 'error');
        } else {
            console.error(error.message);
        }
    } finally {
        if (button && button.isConnected) {
            button.disabled = false;
        }
    }
}

function buildDriversPagination(total) {
    if (total <= DRIVER_ROWS_PER_PAGE) {
        return '';
    }

    const pages = Math.ceil(total / DRIVER_ROWS_PER_PAGE);
    let html = '<div class="drivers-pagination">';
    for (let i = 1; i <= pages; i++) {
        const active = i === currentDriverPage ? 'active' : '';
        html += `<button class="drivers-page ${active}" data-page="${i}">${i}</button>`;
    }
    html += '</div>';
    return html;
}

function attachPaginationHandlers() {
    document.querySelectorAll('.drivers-page').forEach(btn => {
        btn.addEventListener('click', () => {
            const page = Number(btn.dataset.page);
            if (!Number.isNaN(page)) {
                currentDriverPage = page;
                renderDriversPage();
            }
        });
    });
}

function applyDriverSearch(query) {
    driverSearchValue = query;
    const normalized = query.trim().toLowerCase();
    if (!normalized) {
        filteredDrivers = driversData.slice();
    } else {
        filteredDrivers = driversData.filter(driver => {
            const profile = driver.profile || {};
            const registration = driver.registration || {};
            const routes = Array.isArray(driver.current_routes) ? driver.current_routes : [];
            const routesText = routes.map(route => extractDriverRouteSummary(route).searchPieces.join(' ')).join(' ');
            const searchSource = [
                driver.phone || '',
                driver.email || '',
                profile.fio || '',
                profile.car_number || '',
                profile.car_brand || '',
                registration.fio || '',
                routesText
            ].join(' ').toLowerCase();
            return searchSource.includes(normalized);
        });
    }

    currentDriverPage = 1;
    renderDriversPage();
}

async function initializeRoutesTab() {
    if (!routesState.initialized) {
        routesState.initialized = true;
        routesState.optionsLoading = true;
        renderRoutesPanel();
        await loadRoutesOptions();
        routesState.optionsLoading = false;
    }

    await fetchRoutesData();
}

async function loadRoutesOptions() {
    try {
        const response = await fetch(`${DRIVER_FILTER_OPTIONS_URL}?action=all_cities`, {
            headers: {
                'Accept': 'application/json'
            }
        });
        if (!response.ok) {
            throw new Error(`Ошибка загрузки фильтров: ${response.status}`);
        }
        const data = await response.json();
        if (data && Array.isArray(data.cities)) {
            const options = data.cities
                .map(city => String(city).trim())
                .filter(city => city !== '')
                .sort((a, b) => a.localeCompare(b, 'ru', { sensitivity: 'base' }));
            routesState.options.cities = options;
        }
    } catch (error) {
        console.error('loadRoutesOptions error:', error);
    }

    try {
        const response = await fetch(`${DRIVER_FILTER_OPTIONS_URL}?action=route_drivers`, {
            headers: {
                'Accept': 'application/json'
            }
        });
        if (!response.ok) {
            throw new Error(`Ошибка загрузки водителей: ${response.status}`);
        }
        const data = await response.json();
        if (data && Array.isArray(data.drivers)) {
            const drivers = data.drivers
                .map(item => {
                    if (!item || typeof item !== 'object') {
                        return null;
                    }
                    const key = typeof item.key === 'string' ? item.key.trim() : '';
                    if (!key) {
                        return null;
                    }
                    const labelSource = typeof item.label === 'string' ? item.label.trim() : '';
                    const nameSource = typeof item.name === 'string' ? item.name.trim() : '';
                    const phoneSource = typeof item.phone === 'string' ? item.phone.trim() : '';
                    const fallbackParts = [nameSource, phoneSource]
                        .filter((part, index, arr) => part && arr.indexOf(part) === index);
                    const label = labelSource || (fallbackParts.length ? fallbackParts.join(' — ') : key);
                    return { key, label };
                })
                .filter(Boolean)
                .sort((a, b) => a.label.localeCompare(b.label, 'ru', { sensitivity: 'base' }));
            routesState.options.drivers = drivers;
            if (routesState.filters.driver && !drivers.some(driver => driver.key === routesState.filters.driver)) {
                routesState.filters.driver = '';
            }
        } else {
            routesState.options.drivers = [];
        }
    } catch (error) {
        console.error('loadRoutesOptions drivers error:', error);
        routesState.options.drivers = [];
    }
}

async function fetchRoutesData() {
    const panel = document.getElementById('routesTabPanel');
    if (!panel) {
        return;
    }

    routesState.loading = true;
    routesState.error = '';
    renderRoutesPanel();

    try {
        const params = new URLSearchParams();
        const requestedLimit = Number(routesState.limit);
        const limit = Number.isFinite(requestedLimit)
            ? Math.max(1, Math.min(requestedLimit, DRIVER_ROUTES_MAX_LIMIT))
            : DRIVER_ROUTES_DEFAULT_LIMIT;
        params.set('limit', String(limit));
        if (routesState.filters.city) {
            params.set('city', routesState.filters.city);
        }
        if (routesState.filters.date) {
            params.set('date', routesState.filters.date);
        }
        if (routesState.filters.driver) {
            params.set('driver', routesState.filters.driver);
        }
        const hubFilterParam = String(routesState.filters.hub || '').trim();
        if (hubFilterParam) {
            params.set('hub', hubFilterParam);
        }
        const routeFilter = routesState.filters.routeId.trim();
        if (routeFilter) {
            params.set('route', routeFilter);
        }

        const response = await fetch(`${DRIVER_ROUTES_API}?${params.toString()}`, {
            headers: {
                'Accept': 'application/json'
            }
        });

        if (!response.ok) {
            throw new Error(`Ошибка загрузки рейсов: ${response.status}`);
        }

        const payload = await response.json();
        if (payload && payload.success === false) {
            throw new Error(payload.message || 'Не удалось загрузить рейсы.');
        }

        const list = Array.isArray(payload.routes)
            ? payload.routes
            : Array.isArray(payload.items)
                ? payload.items
                : [];

        routesState.routes = normalizeDriverRoutes(list);
        const hubOptionsMap = new Map();
        routesState.routes.forEach(route => {
            const hubId = String(route?.hub_filter_id ?? route?.hub?.id ?? route?.hub_id ?? '').trim();
            if (!hubId) {
                return;
            }
            if (hubOptionsMap.has(hubId)) {
                return;
            }
            const labelSource = [route?.hub?.label, route?.hub?.city]
                .map(value => (typeof value === 'string' ? value.trim() : ''))
                .find(value => value);
            const label = labelSource || hubId;
            hubOptionsMap.set(hubId, { id: hubId, label });
        });
        routesState.options.hubs = Array.from(hubOptionsMap.values())
            .sort((a, b) => a.label.localeCompare(b.label, 'ru', { sensitivity: 'base' }));
        const activeHubFilter = String(routesState.filters.hub || '').trim();
        routesState.filters.hub = activeHubFilter;
        if (activeHubFilter && !hubOptionsMap.has(activeHubFilter)) {
            routesState.filters.hub = '';
        }
        const previousSelection = routesState.adminSelectedWarehouses instanceof Map
            ? routesState.adminSelectedWarehouses
            : new Map();
        routesState.pending = new Map();
        routesState.conversion = new Map();
        routesState.saving.clear();
        routesState.validation.clear();
        routesState.assigningDrivers.clear();
        routesState.detaching.clear();
        routesState.detachErrors.clear();
        routesState.adminSelectedWarehouses = new Map();
        routesState.routes.forEach(route => {
            const map = new Map();
            route.warehouses.forEach(warehouse => {
                const key = warehouse.key || normalizeRouteWarehouseKey(warehouse.name);
                map.set(key, formatPalletValue(warehouse.pallets));
            });
            routesState.pending.set(route.id, map);
            routesState.conversion.set(route.id, formatPalletValue(route.boxes_per_pallet));
            const routeKey = String(route.id);
            const previous = previousSelection.get(routeKey);
            if (previous && previous.size) {
                const allowed = new Set(route.warehouses.map(item => item.key || normalizeRouteWarehouseKey(item.name)));
                const filtered = Array.from(previous.entries()).filter(([key]) => allowed.has(key));
                if (filtered.length) {
                    routesState.adminSelectedWarehouses.set(routeKey, new Map(filtered));
                }
            }
        });
        if (routesState.selectedDrivers.size) {
            const validRouteIds = new Set(routesState.routes.map(route => String(route.id)));
            routesState.selectedDrivers = new Map(
                Array.from(routesState.selectedDrivers.entries()).filter(([key]) => validRouteIds.has(String(key)))
            );
        }
    } catch (error) {
        routesState.error = error.message;
        console.error('fetchRoutesData error:', error);
    } finally {
        routesState.loading = false;
        renderRoutesPanel();
    }
}

function renderRoutesPanel() {
    const panel = document.getElementById('routesTabPanel');
    if (!panel) {
        return;
    }

    const errorNotice = routesState.error
        ? `<div class="driver-routes-error driver-routes-error-notice">${escapeDriverHtml(routesState.error)}</div>`
        : '';

    panel.innerHTML = `
        <div class="driver-routes-panel">
            <div class="driver-routes-header">
                <h2>Рейсы</h2>
                ${routesState.loading ? '<span class="driver-routes-status">Загрузка…</span>' : ''}
            </div>
            ${errorNotice}
            ${buildRoutesFilters()}
            <div id="driverRoutesContent">
                ${buildRoutesContent()}
            </div>
        </div>
    `;

    bindRoutesPanel(panel);
}

function buildRoutesFilters() {
    const { filters, options, optionsLoading, loading } = routesState;
    const cityOptions = ['<option value="">Все города</option>']
        .concat(options.cities.map(city => {
            const selected = city === filters.city ? ' selected' : '';
            return `<option value="${escapeDriverHtml(city)}"${selected}>${escapeDriverHtml(city)}</option>`;
        }))
        .join('');

    const driverOptions = ['<option value="">Все водители</option>']
        .concat(options.drivers.map(driver => {
            const selected = driver.key === filters.driver ? ' selected' : '';
            return `<option value="${escapeDriverHtml(driver.key)}"${selected}>${escapeDriverHtml(driver.label)}</option>`;
        }))
        .join('');

    const hubOptions = ['<option value="">Все хабы</option>']
        .concat(options.hubs.map(hub => {
            const hubId = String(hub.id ?? '').trim();
            if (!hubId) {
                return '';
            }
            const selected = hubId === filters.hub ? ' selected' : '';
            const label = (typeof hub.label === 'string' ? hub.label.trim() : '')
                || (typeof hub.city === 'string' ? hub.city.trim() : '')
                || hubId;
            return `<option value="${escapeDriverHtml(hubId)}"${selected}>${escapeDriverHtml(label)}</option>`;
        }))
        .filter(Boolean)
        .join('');

    const disabledSelect = optionsLoading ? 'disabled' : '';
    const disabledRefresh = loading ? 'disabled' : '';

    return `
        <div class="driver-routes-filters">
            <label class="driver-routes-filter">
                <span>Город</span>
                <select id="driverRoutesCityFilter" ${disabledSelect}>
                    ${cityOptions}
                </select>
            </label>
            <label class="driver-routes-filter">
                <span>Дата</span>
                <input id="driverRoutesDateFilter" type="date" value="${escapeDriverHtml(filters.date)}" ${loading ? 'disabled' : ''}>
            </label>
            <label class="driver-routes-filter">
                <span>Водитель</span>
                <select id="driverRoutesDriverFilter" ${disabledSelect}>
                    ${driverOptions}
                </select>
            </label>
            <label class="driver-routes-filter">
                <span>Хаб</span>
                <select id="driverRoutesHubFilter" ${disabledSelect}>
                    ${hubOptions}
                </select>
            </label>
            <label class="driver-routes-filter">
                <span>ID маршрута</span>
                <input id="driverRoutesRouteFilter" type="search" inputmode="numeric" pattern="[0-9]*" placeholder="Например, 123" value="${escapeDriverHtml(filters.routeId)}" ${loading ? 'disabled' : ''}>
            </label>
            <label class="driver-routes-filter driver-routes-filter-search">
                <span>Поиск</span>
                <input id="driverRoutesSearch" type="search" placeholder="Поиск по водителю, рейсу или складу" value="${escapeDriverHtml(filters.search)}">
            </label>
            <button type="button" class="driver-routes-refresh" id="driverRoutesRefreshBtn" ${disabledRefresh}>Обновить</button>
        </div>
    `;
}

function buildRoutesContent() {
    if (routesState.loading && routesState.routes.length === 0) {
        return '<div class="driver-routes-loading">Загрузка рейсов...</div>';
    }

    if (routesState.error && routesState.routes.length === 0) {
        return `<div class="driver-routes-error">${escapeDriverHtml(routesState.error)}</div>`;
    }

    const routes = getFilteredRoutes();
    if (!routes.length) {
        return '<div class="driver-routes-empty">Рейсы не найдены для выбранных условий.</div>';
    }

    const cards = routes.map(buildRouteCard).join('');
    return `<div class="driver-routes-list">${cards}</div>`;
}

function getFilteredRoutes() {
    const { routes, filters } = routesState;
    const cityFilter = filters.city.trim().toLowerCase();
    const hubFilter = (filters.hub || '').trim();
    const routeIdFilter = filters.routeId.trim();
    const search = filters.search.trim().toLowerCase();

    return routes.filter(route => {
        if (cityFilter) {
            const routeCities = Array.isArray(route.cities) && route.cities.length
                ? route.cities
                : (route.city ? [route.city] : []);
            const matchesCity = routeCities.some(city => String(city || '').toLowerCase() === cityFilter);
            if (!matchesCity) {
                return false;
            }
        }
        if (hubFilter) {
            const routeHubId = String(route?.hub_filter_id ?? route?.hub?.id ?? route?.hub_id ?? '').trim();
            if (routeHubId !== hubFilter) {
                return false;
            }
        }
        if (routeIdFilter) {
            const candidates = [route.id, route.route_id]
                .map(value => String(value ?? '').trim())
                .filter(Boolean);
            if (!candidates.some(value => value === routeIdFilter)) {
                return false;
            }
        }
        if (!search) {
            return true;
        }
        const driver = route.driver || {};
        const haystack = [
            route.id,
            route.route_id,
            route.city,
            Array.isArray(route.cities) ? route.cities.join(' ') : '',
            route.status,
            route.route_status,
            formatRouteDate(route.departure_date || route.accept_date || route.delivery_date),
            driver.name,
            driver.phone,
            driver.car_number,
            driver.car_brand,
            route.key_city,
            route?.hub?.label,
            route?.hub?.city,
            route.warehouses.map(item => item.name).join(' ')
        ].join(' ').toLowerCase();
        return haystack.includes(search);
    });
}

function buildRouteCard(route) {
    const routeKey = String(route.id);
    const pendingMap = routesState.pending.get(route.id) || new Map();
    const validationMessage = routesState.validation.get(route.id) || '';
    const isSaving = routesState.saving.has(route.id);
    const hasChanges = isRouteDirty(route.id);
    const selectionMap = routesState.adminSelectedWarehouses.get(routeKey) || new Map();
    const selectedCount = selectionMap.size || 0;
    const isDetaching = routesState.detaching.has(routeKey);
    const detachError = routesState.detachErrors.get(routeKey) || '';
    const statusText = route.status ? `<span class="driver-route-status">${escapeDriverHtml(route.status)}</span>` : '';
    const routeDateSource = route.departure_date || route.accept_date || route.delivery_date;
    const routeDate = routeDateSource ? formatRouteDate(routeDateSource) : '';
    const lastUpdated = route.last_updated_at ? formatDriverDateTime(route.last_updated_at) : '';
    const total = computeRouteDisplayTotal(route.id, route);
    const keyCity = typeof route.key_city === 'string' ? route.key_city.trim() : '';
    const hubLabel = route?.hub?.label || route?.hub?.city || '';
    const cityList = Array.isArray(route.cities) && route.cities.length
        ? route.cities.join(', ')
        : (route.city || '');
    const scheduleCount = Number.isInteger(route.total_schedules) && route.total_schedules > 0
        ? route.total_schedules
        : (Array.isArray(route.schedule_ids) ? route.schedule_ids.length : (route.schedule_ids ? 1 : 0));
    let scheduleLabel = '';
    if (scheduleCount > 0) {
        const mod100 = scheduleCount % 100;
        const mod10 = scheduleCount % 10;
        let suffix = 'отправлений';
        if (mod100 < 11 || mod100 > 14) {
            if (mod10 === 1) {
                suffix = 'отправление';
            } else if (mod10 >= 2 && mod10 <= 4) {
                suffix = 'отправления';
            }
        }
        scheduleLabel = `${scheduleCount} ${suffix}`;
    }
    const summaryItems = [];
    if (keyCity) {
        summaryItems.push(`<span class="driver-route-summary-item"><i class="fas fa-city" aria-hidden="true"></i><span>${escapeDriverHtml(keyCity)}</span></span>`);
    }
    if (hubLabel) {
        summaryItems.push(`<span class="driver-route-summary-item"><i class="fas fa-warehouse" aria-hidden="true"></i><span>${escapeDriverHtml(hubLabel)}</span></span>`);
    }
    if (cityList) {
        summaryItems.push(`<span class="driver-route-summary-item"><i class="fas fa-map-marker-alt" aria-hidden="true"></i><span>${escapeDriverHtml(cityList)}</span></span>`);
    }
    if (routeDate) {
        summaryItems.push(`<span class="driver-route-summary-item"><i class="far fa-calendar" aria-hidden="true"></i><span>${escapeDriverHtml(routeDate)}</span></span>`);
    }
    if (statusText) {
        summaryItems.push(`<span class="driver-route-summary-item driver-route-summary-status">${statusText}</span>`);
    }
    const summaryHtml = summaryItems.length
        ? summaryItems.map((item, index) => index > 0
            ? `<span class="driver-route-summary-separator">•</span>${item}`
            : item
        ).join('')
        : '';

    const statsItems = [];
    statsItems.push(`<span class="driver-route-total">Всего паллет: <span class="driver-route-total-value">${escapeDriverHtml(String(total))}</span></span>`);
    if (scheduleLabel) {
        statsItems.push(`<span class="driver-route-schedule-count">${escapeDriverHtml(scheduleLabel)}</span>`);
    }
    if (lastUpdated) {
        statsItems.push(`<span class="driver-route-last-updated">Обновлено: ${escapeDriverHtml(lastUpdated)}</span>`);
    }

    const statsHtml = statsItems.length
        ? statsItems.map((item, index) => index > 0
            ? `<span class="driver-route-summary-separator">•</span>${item}`
            : item
        ).join('')
        : '';

    const segmentsBlock = buildRouteSegments(route);

    const warehouseRows = route.warehouses.length
        ? route.warehouses.map(warehouse => {
            const key = warehouse.key || normalizeRouteWarehouseKey(warehouse.name);
            const value = pendingMap.has(key) ? pendingMap.get(key) : formatPalletValue(warehouse.pallets);
            const updatedMeta = [];
            if (warehouse.updated_by_name) {
                updatedMeta.push(escapeDriverHtml(warehouse.updated_by_name));
            }
            if (warehouse.updated_at) {
                updatedMeta.push(escapeDriverHtml(formatDriverDateTime(warehouse.updated_at)));
            }
            const meta = updatedMeta.length ? `<div class="driver-route-warehouse-meta">${updatedMeta.join(' · ')}</div>` : '';
            const scheduleIds = Array.isArray(warehouse.schedule_ids)
                ? warehouse.schedule_ids
                    .map(idValue => parseInt(idValue, 10))
                    .filter(idValue => Number.isInteger(idValue) && idValue > 0)
                : [];
            const scheduleIdsAttr = scheduleIds.join(',');
            const isChecked = selectionMap.has(key);
            return `
                <tr>
                    <td class="driver-route-warehouse-select">
                        <label class="driver-route-warehouse-checkbox-label">
                            <input
                                type="checkbox"
                                class="driver-route-warehouse-checkbox"
                                data-route-id="${route.id}"
                                data-warehouse-key="${escapeDriverHtml(key)}"
                                data-warehouse-name="${escapeDriverHtml(warehouse.name)}"
                                data-schedule-ids="${escapeDriverHtml(scheduleIdsAttr)}"
                                ${isChecked ? 'checked' : ''}
                                ${isSaving || isDetaching ? 'disabled' : ''}
                            >
                            <span class="driver-route-warehouse-checkbox-visual" aria-hidden="true"></span>
                        </label>
                    </td>
                    <td>
                        <div class="driver-route-warehouse-name">
                            ${escapeDriverHtml(warehouse.name)}
                            ${meta}
                        </div>
                    </td>
                    <td class="driver-route-warehouse-input">
                        <input
                            type="number"
                            min="0"
                            step="1"
                            class="driver-route-pallet-input"
                            data-route-id="${route.id}"
                            data-warehouse-key="${escapeDriverHtml(key)}"
                            data-warehouse-name="${escapeDriverHtml(warehouse.name)}"
                            value="${escapeDriverHtml(value || '')}"
                            ${isSaving ? 'disabled' : ''}
                        >
                    </td>
                    <td class="driver-route-warehouse-current">
                        ${warehouse.pallets != null ? escapeDriverHtml(String(warehouse.pallets)) : '<span class="driver-routes-muted">—</span>'}
                    </td>
                </tr>
            `;
        }).join('')
        : '<tr><td colspan="4" class="driver-routes-empty">Склады не указаны.</td></tr>';

    const conversionValue = routesState.conversion.has(route.id)
        ? routesState.conversion.get(route.id)
        : (route.boxes_per_pallet != null ? String(route.boxes_per_pallet) : '');

    const validationHtml = validationMessage
        ? `<div class="driver-route-validation">${escapeDriverHtml(validationMessage)}</div>`
        : '';
    const detachSummary = selectedCount
        ? `<span class="driver-route-detach-selected">Выбрано складов: ${selectedCount}</span>`
        : '<span class="driver-route-detach-selected driver-routes-muted">Склады не выбраны</span>';
    const detachLabel = isDetaching
        ? 'Отделение…'
        : (selectedCount > 0 ? `Отделить (${selectedCount})` : 'Отделить');
    const detachDisabled = isDetaching || selectedCount === 0;
    const detachErrorHtml = detachError
        ? `<div class="driver-route-detach-error">${escapeDriverHtml(detachError)}</div>`
        : '';
    const routeMode = routesState.detachRouteMode.get(routeKey) || 'copy';
    const detachModeSelect = `
        <label class="driver-route-detach-mode-wrapper">
            <span class="driver-route-detach-mode-label">Маршрут:</span>
            <select class="driver-route-detach-mode" data-route-id="${route.id}">
                <option value="copy" ${routeMode === 'copy' ? 'selected' : ''}>Использовать текущий</option>
                <option value="new" ${routeMode === 'new' ? 'selected' : ''}>Создать новый</option>
            </select>
        </label>
    `;

    const selectedDriver = routesState.selectedDrivers.get(routeKey) || null;
    const assigningDriver = routesState.assigningDrivers.has(routeKey);
    const selectionSummary = selectedDriver
        ? `<span class="driver-route-select-current"><span class="driver-route-select-name">${escapeDriverHtml(selectedDriver.name)}</span>${selectedDriver.contact ? `<span class="driver-route-select-contact">• ${escapeDriverHtml(selectedDriver.contact)}</span>` : ''}</span>`
        : '<span class="driver-route-select-current driver-route-select-empty">Не выбран</span>';
    const assignDisabled = assigningDriver || !selectedDriver;
    const assignText = assigningDriver ? 'Назначение…' : 'Назначить';

    return `
        <article class="driver-route-card${hasChanges ? ' driver-route-card-dirty' : ''}" data-route-id="${route.id}">
            <header class="driver-route-card-header">
                <div class="driver-route-card-main">
                    <div class="driver-route-card-heading">
                        <h3>Рейс №${escapeDriverHtml(String(route.id))}</h3>
                        ${(summaryHtml || statsHtml) ? `
                            <div class="driver-route-card-overview">
                                ${summaryHtml ? `<div class="driver-route-card-summary">${summaryHtml}</div>` : ''}
                                ${statsHtml ? `<div class="driver-route-card-stats">${statsHtml}</div>` : ''}
                            </div>
                        ` : ''}
                    </div>
                </div>
                <div class="driver-route-card-driver">
                    <div class="driver-route-driver-info">${buildRouteDriverInfo(route.driver)}</div>
                    <div class="driver-route-driver-actions">
                        <button type="button" class="driver-route-select" data-route-id="${route.id}" ${assigningDriver ? 'disabled' : ''}>
                            <span class="driver-route-select-label">Выбрать</span>
                            ${selectionSummary}
                        </button>
                        <button type="button" class="driver-route-assign" data-route-id="${route.id}" ${assignDisabled ? 'disabled' : ''}>${assignText}</button>
                    </div>
                </div>
            </header>
            <div class="driver-route-card-body">
                ${segmentsBlock}
                <div class="driver-route-conversion">
                    <label>Коэффициент (коробок на паллету)
                        <input type="number" class="driver-route-conversion-input" data-route-id="${route.id}" value="${escapeDriverHtml(conversionValue || '')}" placeholder="22" min="1" step="0.01">
                    </label>
                </div>
                <div class="driver-route-warehouses">
                    <table class="driver-route-warehouses-table">
                        <thead>
                            <tr>
                                <th class="driver-route-warehouse-select-header">Выбор</th>
                                <th>Склад</th>
                                <th>Паллеты</th>
                                <th>Текущее значение</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${warehouseRows}
                        </tbody>
                    </table>
                </div>
                <div class="driver-route-detach-actions">
                    <div class="driver-route-detach-summary">${detachSummary}</div>
                    ${detachModeSelect}
                    <button type="button" class="driver-route-detach" data-route-id="${route.id}" ${detachDisabled ? 'disabled' : ''}>${detachLabel}</button>
                </div>
                ${detachErrorHtml}
                ${validationHtml}
                <div class="driver-route-actions">
                    <button type="button" class="driver-route-reset" data-route-id="${route.id}" ${isSaving || !hasChanges ? 'disabled' : ''}>Сбросить</button>
                    <button type="button" class="driver-route-save" data-route-id="${route.id}" ${isSaving || !hasChanges ? 'disabled' : ''}>${isSaving ? 'Сохранение…' : 'Сохранить'}</button>
                </div>
            </div>
        </article>
    `;
}

function buildRouteDriverInfo(driver) {
    if (!driver || typeof driver !== 'object') {
        return '<div class="driver-routes-muted">Нет данных о водителе</div>';
    }
    const parts = [];
    if (driver.name) {
        parts.push(`<div class="driver-route-driver-name">${escapeDriverHtml(driver.name)}</div>`);
    }
    if (driver.phone) {
        parts.push(`<a class="driver-route-driver-phone" href="tel:${escapeDriverHtml(driver.phone)}">${escapeDriverHtml(driver.phone)}</a>`);
    }
    const carParts = [driver.car_brand, driver.car_number]
        .map(value => value ? String(value).trim() : '')
        .filter(Boolean);
    if (carParts.length) {
        parts.push(`<div class="driver-route-driver-car">${escapeDriverHtml(carParts.join(' • '))}</div>`);
    }
    if (!parts.length) {
        parts.push('<div class="driver-routes-muted">Нет данных о водителе</div>');
    }
    return parts.join('');
}

function buildRouteSegments(route) {
    if (!route || !Array.isArray(route.segments) || route.segments.length === 0) {
        return '';
    }

    const rows = route.segments.map((segment, index) => {
        const position = Number.isInteger(segment?.position)
            ? segment.position
            : index + 1;
        const scheduleId = Number.isInteger(segment?.schedule_id)
            ? segment.schedule_id
            : null;
        const city = segment?.city || segment?.raw_city || '—';
        const warehouses = Array.isArray(segment?.warehouses)
            ? segment.warehouses
                .map(entry => {
                    if (!entry) {
                        return '';
                    }
                    if (typeof entry === 'string') {
                        return entry.trim();
                    }
                    return String(entry.name ?? entry.warehouse ?? '').trim();
                })
                .filter(Boolean)
                .join(', ')
            : '';
        const offset = Number.isFinite(segment?.offset_days)
            ? segment.offset_days
            : null;
        const offsetLabel = offset === null
            ? '—'
            : `${offset > 0 ? '+' : ''}${offset} дн.`;
        const departure = segment?.departure_date ? formatRouteDate(segment.departure_date) : '';
        const planned = segment?.planned_date ? formatDriverDateTime(segment.planned_date) : '';
        const palletsTotal = Number.isFinite(segment?.pallets_total)
            ? Number(segment.pallets_total)
            : null;
        const status = segment?.status || segment?.segment_status || '—';

        return `
            <tr>
                <td class="driver-route-segment-pos">${escapeDriverHtml(String(position))}</td>
                <td class="driver-route-segment-city">
                    <div class="driver-route-segment-city-name">${escapeDriverHtml(city)}</div>
                    ${warehouses ? `<div class="driver-route-segment-warehouses">${escapeDriverHtml(warehouses)}</div>` : ''}
                    ${scheduleId ? `<div class="driver-route-segment-meta">Отправление №${escapeDriverHtml(String(scheduleId))}</div>` : ''}
                </td>
                <td class="driver-route-segment-offset">${escapeDriverHtml(offsetLabel)}</td>
                <td class="driver-route-segment-date">${escapeDriverHtml(departure || '—')}</td>
                <td class="driver-route-segment-planned">${escapeDriverHtml(planned || '—')}</td>
                <td class="driver-route-segment-pallets">${palletsTotal !== null ? escapeDriverHtml(String(palletsTotal)) : '—'}</td>
                <td class="driver-route-segment-status">${escapeDriverHtml(status)}</td>
            </tr>
        `;
    }).join('');

    return `
        <div class="driver-route-segments">
            <div class="driver-route-segments-title">Сегменты маршрута</div>
            <table class="driver-route-segments-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Город / склады</th>
                        <th>Смещение</th>
                        <th>Дата выезда</th>
                        <th>Плановая дата</th>
                        <th>Паллеты</th>
                        <th>Статус</th>
                    </tr>
                </thead>
                <tbody>
                    ${rows}
                </tbody>
            </table>
        </div>
    `;
}

function bindRoutesPanel(panel) {
    const citySelect = panel.querySelector('#driverRoutesCityFilter');
    if (citySelect) {
        citySelect.value = routesState.filters.city;
        citySelect.addEventListener('change', () => {
            routesState.filters.city = citySelect.value;
            fetchRoutesData();
        });
    }

    const dateInput = panel.querySelector('#driverRoutesDateFilter');
    if (dateInput) {
        dateInput.addEventListener('change', () => {
            routesState.filters.date = dateInput.value;
            fetchRoutesData();
        });
    }

    const driverSelect = panel.querySelector('#driverRoutesDriverFilter');
    if (driverSelect) {
        driverSelect.value = routesState.filters.driver;
        driverSelect.addEventListener('change', () => {
            routesState.filters.driver = driverSelect.value;
            fetchRoutesData();
        });
    }

    const hubSelect = panel.querySelector('#driverRoutesHubFilter');
    if (hubSelect) {
        hubSelect.value = routesState.filters.hub;
        hubSelect.addEventListener('change', () => {
            routesState.filters.hub = hubSelect.value.trim();
            fetchRoutesData();
        });
    }

    const routeFilterInput = panel.querySelector('#driverRoutesRouteFilter');
    if (routeFilterInput) {
        routeFilterInput.value = routesState.filters.routeId;
        routeFilterInput.addEventListener('change', () => {
            routesState.filters.routeId = routeFilterInput.value.trim();
            fetchRoutesData();
        });
    }

    const searchInput = panel.querySelector('#driverRoutesSearch');
    if (searchInput) {
        searchInput.addEventListener('input', () => {
            routesState.filters.search = searchInput.value;
            renderRoutesList(panel);
        });
    }

    const refreshBtn = panel.querySelector('#driverRoutesRefreshBtn');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', () => {
            fetchRoutesData();
        });
    }

    bindRoutesContent(panel);
}

function bindRoutesContent(panel) {
    panel.querySelectorAll('.driver-route-pallet-input').forEach(input => {
        input.addEventListener('input', handleRoutePalletInput);
        input.addEventListener('change', handleRoutePalletInput);
    });

    panel.querySelectorAll('.driver-route-conversion-input').forEach(input => {
        input.addEventListener('input', handleRouteConversionInput);
        input.addEventListener('change', handleRouteConversionInput);
    });

    panel.querySelectorAll('.driver-route-save').forEach(button => {
        button.addEventListener('click', async () => {
            const routeId = Number(button.dataset.routeId);
            if (Number.isInteger(routeId) && routeId > 0) {
                await handleRouteSaveClick(routeId);
            }
        });
    });

    panel.querySelectorAll('.driver-route-reset').forEach(button => {
        button.addEventListener('click', () => {
            const routeId = Number(button.dataset.routeId);
            if (Number.isInteger(routeId) && routeId > 0) {
                handleRouteReset(routeId);
            }
        });
    });

    panel.querySelectorAll('.driver-route-warehouse-checkbox').forEach(checkbox => {
        checkbox.addEventListener('change', handleRouteWarehouseToggle);
    });

    panel.querySelectorAll('.driver-route-detach').forEach(button => {
        button.addEventListener('click', async () => {
            const routeId = Number(button.dataset.routeId);
            if (Number.isInteger(routeId) && routeId > 0) {
                await handleRouteDetach(routeId);
            }
        });
    });

    panel.querySelectorAll('.driver-route-detach-mode').forEach(select => {
        select.addEventListener('change', handleRouteDetachModeChange);
    });

    panel.querySelectorAll('.driver-route-select').forEach(button => {
        button.addEventListener('click', () => {
            const routeId = Number(button.dataset.routeId);
            const routeKey = String(button.dataset.routeId || routeId);
            if (!Number.isInteger(routeId) || routeId <= 0 || routesState.assigningDrivers.has(routeKey)) {
                return;
            }
            const route = routesState.routes.find(item => Number(item.id) === Number(routeId));
            if (!route) {
                return;
            }
            const selected = routesState.selectedDrivers.get(routeKey);
            const initialDriverId = selected
                ? selected.id
                : (route.driver && route.driver.id ? route.driver.id : null);
            openDriverPickerModal({
                initialDriverId,
                onSelect: driver => {
                    routesState.selectedDrivers.set(routeKey, driver);
                    updateRouteCardMarkup(routeId);
                }
            });
        });
    });

    panel.querySelectorAll('.driver-route-assign').forEach(button => {
        button.addEventListener('click', async () => {
            const routeId = Number(button.dataset.routeId);
            if (!Number.isInteger(routeId) || routeId <= 0) {
                return;
            }
            await assignDriverToRoute(routeId);
        });
    });
}

function renderRoutesList(panel) {
    const container = panel.querySelector('#driverRoutesContent');
    if (!container) {
        return;
    }
    container.innerHTML = buildRoutesContent();
    bindRoutesContent(panel);
}

function handleRoutePalletInput(event) {
    const input = event.target;
    const routeId = Number(input.dataset.routeId);
    if (!Number.isInteger(routeId) || routeId <= 0) {
        return;
    }
    const key = input.dataset.warehouseKey || normalizeRouteWarehouseKey(input.dataset.warehouseName || '');
    if (!key) {
        return;
    }
    const sanitized = sanitizePalletInput(input.value);
    const map = routesState.pending.get(routeId) || new Map();
    map.set(key, sanitized);
    routesState.pending.set(routeId, map);
    routesState.validation.delete(routeId);
    updateRouteValidationMessage(routeId);
    updateRouteCardState(routeId);
    updateRouteTotalPreview(routeId);
}

function handleRouteConversionInput(event) {
    const input = event.target;
    const routeId = Number(input.dataset.routeId);
    if (!Number.isInteger(routeId) || routeId <= 0) {
        return;
    }
    const sanitized = sanitizePalletInput(input.value);
    routesState.conversion.set(routeId, sanitized);
    routesState.validation.delete(routeId);
    updateRouteValidationMessage(routeId);
    updateRouteCardState(routeId);
}

function handleRouteWarehouseToggle(event) {
    const checkbox = event.target;
    if (!(checkbox instanceof HTMLInputElement)) {
        return;
    }
    const routeId = Number(checkbox.dataset.routeId);
    if (!Number.isInteger(routeId) || routeId <= 0) {
        return;
    }
    const routeKey = String(routeId);
    const warehouseKey = (checkbox.dataset.warehouseKey || '').trim();
    if (!warehouseKey) {
        return;
    }
    const scheduleIds = parseRouteScheduleIds(checkbox.dataset.scheduleIds || '');
    const warehouseName = checkbox.dataset.warehouseName || warehouseKey;
    const selection = routesState.adminSelectedWarehouses.get(routeKey) || new Map();
    if (checkbox.checked) {
        selection.set(warehouseKey, {
            key: warehouseKey,
            name: warehouseName,
            scheduleIds
        });
        routesState.adminSelectedWarehouses.set(routeKey, selection);
    } else {
        selection.delete(warehouseKey);
        if (selection.size) {
            routesState.adminSelectedWarehouses.set(routeKey, selection);
        } else {
            routesState.adminSelectedWarehouses.delete(routeKey);
        }
    }
    routesState.detachErrors.delete(routeKey);
    updateRouteDetachControls(routeId);
}

function handleRouteDetachModeChange(event) {
    const select = event.target;
    if (!(select instanceof HTMLSelectElement)) {
        return;
    }
    const routeId = Number(select.dataset.routeId);
    if (!Number.isInteger(routeId) || routeId <= 0) {
        return;
    }
    const routeKey = String(select.dataset.routeId || routeId);
    const value = String(select.value || '').toLowerCase();
    const normalized = value === 'new' ? 'new' : 'copy';
    routesState.detachRouteMode.set(routeKey, normalized);
    routesState.detachErrors.delete(routeKey);
    updateRouteDetachControls(routeId);
}

function parseRouteScheduleIds(raw) {
    if (!raw) {
        return [];
    }
    return String(raw)
        .split(',')
        .map(part => parseInt(part, 10))
        .filter(idValue => Number.isInteger(idValue) && idValue > 0);
}

function updateRouteDetachControls(routeId) {
    const panel = document.getElementById('routesTabPanel');
    if (!panel) {
        return;
    }
    const card = panel.querySelector(`.driver-route-card[data-route-id="${routeId}"]`);
    if (!card) {
        return;
    }
    const routeKey = String(routeId);
    const isDetaching = routesState.detaching.has(routeKey);
    const selection = routesState.adminSelectedWarehouses.get(routeKey) || new Map();
    const selectedCount = selection.size || 0;
    const summary = card.querySelector('.driver-route-detach-summary');
    if (summary) {
        summary.innerHTML = selectedCount
            ? `<span class="driver-route-detach-selected">Выбрано складов: ${selectedCount}</span>`
            : '<span class="driver-route-detach-selected driver-routes-muted">Склады не выбраны</span>';
    }
    const modeSelect = card.querySelector('.driver-route-detach-mode');
    if (modeSelect) {
        const currentMode = routesState.detachRouteMode.get(routeKey) || 'copy';
        if (modeSelect.value !== currentMode) {
            modeSelect.value = currentMode;
        }
        modeSelect.disabled = isDetaching;
    }
    const button = card.querySelector('.driver-route-detach');
    if (button) {
        button.disabled = isDetaching || selectedCount === 0;
        button.textContent = isDetaching
            ? 'Отделение…'
            : (selectedCount > 0 ? `Отделить (${selectedCount})` : 'Отделить');
    }
    let errorEl = card.querySelector('.driver-route-detach-error');
    const errorMessage = routesState.detachErrors.get(routeKey) || '';
    if (errorMessage) {
        if (!errorEl) {
            errorEl = document.createElement('div');
            errorEl.className = 'driver-route-detach-error';
            const actions = card.querySelector('.driver-route-detach-actions');
            if (actions) {
                actions.insertAdjacentElement('afterend', errorEl);
            } else {
                const body = card.querySelector('.driver-route-card-body');
                if (body) {
                    body.appendChild(errorEl);
                } else {
                    card.appendChild(errorEl);
                }
            }
        }
        errorEl.textContent = errorMessage;
    } else if (errorEl) {
        errorEl.remove();
    }
}

function sanitizePalletInput(value) {
    if (value === null || value === undefined) {
        return '';
    }
    return String(value).trim();
}

function formatPalletValue(value) {
    if (value === null || value === undefined) {
        return '';
    }
    if (typeof value === 'number' && Number.isFinite(value)) {
        return String(value);
    }
    return String(value).trim();
}

function parsePalletNumber(value) {
    const sanitized = sanitizePalletInput(value);
    if (!sanitized) {
        return null;
    }
    const normalized = sanitized.replace(',', '.');
    if (!/^\d+(?:\.\d+)?$/.test(normalized)) {
        return null;
    }
    const numeric = Number(normalized);
    if (!Number.isFinite(numeric) || numeric < 0) {
        return null;
    }
    if (!Number.isInteger(numeric)) {
        return null;
    }
    return numeric;
}

function computeRouteDisplayTotal(routeId, routeOverride) {
    const route = routeOverride || routesState.routes.find(item => Number(item.id) === Number(routeId));
    if (!route) {
        return 0;
    }
    const pending = routesState.pending.get(routeId) || new Map();
    const handled = new Set();
    let total = 0;
    let hasNumeric = false;

    route.warehouses.forEach(warehouse => {
        const key = warehouse.key || normalizeRouteWarehouseKey(warehouse.name);
        if (!key) {
            return;
        }
        const hasPending = pending.has(key);
        const value = hasPending
            ? pending.get(key)
            : formatPalletValue(warehouse.pallets);
        let numeric = parsePalletNumber(value);
        if (numeric === null && hasPending && sanitizePalletInput(value) !== '') {
            numeric = parsePalletNumber(formatPalletValue(warehouse.pallets));
        }
        if (numeric !== null) {
            total += numeric;
            hasNumeric = true;
        }
        handled.add(key);
    });

    pending.forEach((value, key) => {
        if (handled.has(key)) {
            return;
        }
        const numeric = parsePalletNumber(value);
        if (numeric !== null) {
            total += numeric;
            hasNumeric = true;
        }
    });

    if (!hasNumeric && Number.isFinite(route.server_pallets_total)) {
        return route.server_pallets_total;
    }

    if (!Number.isFinite(total) || total < 0) {
        return 0;
    }

    return total;
}

function updateRouteTotalPreview(routeId) {
    const card = document.querySelector(`.driver-route-card[data-route-id="${routeId}"]`);
    if (!card) {
        return;
    }
    const totalEl = card.querySelector('.driver-route-total-value');
    if (!totalEl) {
        return;
    }
    const route = routesState.routes.find(item => Number(item.id) === Number(routeId));
    const total = computeRouteDisplayTotal(routeId, route);
    totalEl.textContent = String(total);
}

function isRouteDirty(routeId) {
    const route = routesState.routes.find(item => Number(item.id) === Number(routeId));
    if (!route) {
        return false;
    }
    const pending = routesState.pending.get(routeId) || new Map();
    const baseline = new Map();
    route.warehouses.forEach(warehouse => {
        const key = warehouse.key || normalizeRouteWarehouseKey(warehouse.name);
        baseline.set(key, formatPalletValue(warehouse.pallets));
    });

    if (pending.size !== baseline.size) {
        return true;
    }

    for (const [key, current] of pending.entries()) {
        const expected = baseline.has(key) ? baseline.get(key) : '';
        if (sanitizePalletInput(current) !== sanitizePalletInput(expected)) {
            return true;
        }
    }

    const baselineConversion = sanitizePalletInput(formatPalletValue(route.boxes_per_pallet));
    const pendingConversion = routesState.conversion.has(routeId)
        ? sanitizePalletInput(routesState.conversion.get(routeId))
        : baselineConversion;
    if (pendingConversion !== baselineConversion) {
        return true;
    }

    return false;
}

function updateRouteCardState(routeId) {
    const card = document.querySelector(`.driver-route-card[data-route-id="${routeId}"]`);
    if (!card) {
        return;
    }
    const hasChanges = isRouteDirty(routeId);
    const isSaving = routesState.saving.has(routeId);
    const saveBtn = card.querySelector('.driver-route-save');
    const resetBtn = card.querySelector('.driver-route-reset');
    if (saveBtn) {
        saveBtn.disabled = isSaving || !hasChanges;
        saveBtn.textContent = isSaving ? 'Сохранение…' : 'Сохранить';
    }
    if (resetBtn) {
        resetBtn.disabled = isSaving || !hasChanges;
    }
    card.classList.toggle('driver-route-card-dirty', hasChanges);
    updateRouteTotalPreview(routeId);
}

function handleRouteReset(routeId) {
    const route = routesState.routes.find(item => Number(item.id) === Number(routeId));
    if (!route) {
        return;
    }
    const map = new Map();
    route.warehouses.forEach(warehouse => {
        const key = warehouse.key || normalizeRouteWarehouseKey(warehouse.name);
        map.set(key, formatPalletValue(warehouse.pallets));
    });
    routesState.pending.set(routeId, map);
    routesState.conversion.set(routeId, formatPalletValue(route.boxes_per_pallet));
    routesState.validation.delete(routeId);
    updateRouteValidationMessage(routeId);
    const panel = document.getElementById('routesTabPanel');
    if (panel) {
        renderRoutesList(panel);
    }
}

async function handleRouteSaveClick(routeId) {
    if (routesState.saving.has(routeId)) {
        return;
    }

    const route = routesState.routes.find(item => Number(item.id) === Number(routeId));
    if (!route) {
        const message = 'Рейс не найден.';
        routesState.validation.set(routeId, message);
        updateRouteValidationMessage(routeId);
        if (typeof showToast === 'function') {
            showToast(message, 'error');
        }
        return;
    }

    const validation = validateRouteEntries(routeId, route);
    if (validation.error) {
        routesState.validation.set(routeId, validation.error);
        updateRouteValidationMessage(routeId);
        if (typeof showToast === 'function') {
            showToast(validation.error, 'error');
        }
        return;
    }

    routesState.validation.delete(routeId);
    updateRouteValidationMessage(routeId);

    routesState.saving.add(routeId);
    updateRouteCardState(routeId);

    try {
        const scheduleIds = Array.isArray(route.schedule_ids) && route.schedule_ids.length
            ? Array.from(new Set(route.schedule_ids.map(id => parseInt(id, 10)).filter(id => Number.isInteger(id) && id > 0)))
            : [routeId];

        const entriesByKey = new Map();
        validation.entries.forEach(entry => {
            const key = entry.key || normalizeRouteWarehouseKey(entry.warehouse || '');
            if (!key) {
                return;
            }
            entriesByKey.set(key, entry);
        });

        const schedulePayloadMap = new Map();
        const handledKeys = new Set();

        const ensureScheduleMap = (scheduleId) => {
            if (!schedulePayloadMap.has(scheduleId)) {
                schedulePayloadMap.set(scheduleId, new Map());
            }
            return schedulePayloadMap.get(scheduleId);
        };

        route.warehouses.forEach(warehouse => {
            const key = warehouse.key || normalizeRouteWarehouseKey(warehouse.name);
            if (!key || !entriesByKey.has(key)) {
                return;
            }
            const entry = entriesByKey.get(key);
            handledKeys.add(key);
            const targets = Array.isArray(warehouse.schedule_ids) && warehouse.schedule_ids.length
                ? warehouse.schedule_ids
                    .map(id => parseInt(id, 10))
                    .filter(id => Number.isInteger(id) && id > 0)
                : scheduleIds;
            const scheduleNames = warehouse.schedule_names && typeof warehouse.schedule_names === 'object'
                ? warehouse.schedule_names
                : {};
            targets.forEach(scheduleId => {
                const map = ensureScheduleMap(scheduleId);
                const name = scheduleNames[scheduleId] || warehouse.name;
                const payloadEntry = entry.remove
                    ? { warehouse: name }
                    : { warehouse: name, pallets: entry.pallets };
                map.set(key, payloadEntry);
            });
        });

        entriesByKey.forEach((entry, key) => {
            if (handledKeys.has(key)) {
                return;
            }
            const name = entry.warehouse || key;
            scheduleIds.forEach(scheduleId => {
                const map = ensureScheduleMap(scheduleId);
                const payloadEntry = entry.remove
                    ? { warehouse: name }
                    : { warehouse: name, pallets: entry.pallets };
                map.set(key, payloadEntry);
            });
        });

        let processedCount = 0;
        for (const scheduleId of scheduleIds) {
            const map = schedulePayloadMap.get(scheduleId) || new Map();
            const entries = Array.from(map.values());
            if (!entries.length && !(validation.conversion && validation.conversion.changed)) {
                continue;
            }
            const requestBody = {
                schedule_id: scheduleId,
                entries
            };
            if (validation.conversion && validation.conversion.changed) {
                requestBody.boxes_per_pallet = validation.conversion.value;
            }

            const response = await fetch(DRIVER_ROUTE_PALLETS_API, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(requestBody)
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok || data.success === false) {
                const message = data && data.message ? data.message : `Ошибка сохранения паллет (код ${response.status}).`;
                throw new Error(message);
            }
            processedCount += 1;
        }

        await fetchRoutesData();
        if (typeof showToast === 'function') {
            if (processedCount > 1) {
                showToast(`Данные о паллетах сохранены для ${processedCount} отправлений.`, 'success');
            } else {
                showToast('Данные о паллетах сохранены.', 'success');
            }
        }
    } catch (error) {
        routesState.validation.set(routeId, error.message);
        updateRouteValidationMessage(routeId);
        if (typeof showToast === 'function') {
            showToast(error.message, 'error');
        } else {
            console.error('handleRouteSaveClick error:', error);
        }
    } finally {
        routesState.saving.delete(routeId);
        updateRouteCardState(routeId);
    }
}

async function handleRouteDetach(routeId) {
    const routeKey = String(routeId);
    if (routesState.detaching.has(routeKey)) {
        return;
    }

    const route = routesState.routes.find(item => Number(item.id) === Number(routeId));
    if (!route) {
        const message = 'Рейс не найден.';
        routesState.detachErrors.set(routeKey, message);
        updateRouteDetachControls(routeId);
        if (typeof showToast === 'function') {
            showToast(message, 'error');
        }
        return;
    }

    const selection = routesState.adminSelectedWarehouses.get(routeKey);
    if (!selection || selection.size === 0) {
        const message = 'Выберите хотя бы один склад для отделения.';
        routesState.detachErrors.set(routeKey, message);
        updateRouteDetachControls(routeId);
        if (typeof showToast === 'function') {
            showToast(message, 'error');
        }
        return;
    }

    const warehouseLookup = new Map();
    route.warehouses.forEach(warehouse => {
        const key = warehouse.key || normalizeRouteWarehouseKey(warehouse.name);
        if (key) {
            warehouseLookup.set(key, warehouse);
        }
    });

    const warehousesPayload = [];
    const scheduleIdSet = new Set();

    selection.forEach(item => {
        const key = item && item.key ? item.key : null;
        if (!key) {
            return;
        }
        const source = warehouseLookup.get(key) || null;
        const scheduleIds = (item && Array.isArray(item.scheduleIds) && item.scheduleIds.length)
            ? item.scheduleIds
            : (source && Array.isArray(source.schedule_ids) ? source.schedule_ids : []);
        const normalizedScheduleIds = scheduleIds
            .map(idValue => parseInt(idValue, 10))
            .filter(idValue => Number.isInteger(idValue) && idValue > 0);
        normalizedScheduleIds.forEach(idValue => scheduleIdSet.add(idValue));
        const warehouseName = item && item.name ? item.name : (source ? source.name : key);
        warehousesPayload.push({
            key,
            name: warehouseName,
            schedule_ids: normalizedScheduleIds
        });
    });

    if (!warehousesPayload.length) {
        const message = 'Выберите хотя бы один склад для отделения.';
        routesState.detachErrors.set(routeKey, message);
        updateRouteDetachControls(routeId);
        if (typeof showToast === 'function') {
            showToast(message, 'error');
        }
        return;
    }

    if (!scheduleIdSet.size) {
        (Array.isArray(route.schedule_ids) ? route.schedule_ids : []).forEach(idValue => {
            const numeric = parseInt(idValue, 10);
            if (Number.isInteger(numeric) && numeric > 0) {
                scheduleIdSet.add(numeric);
            }
        });
    }

    const scheduleIds = Array.from(scheduleIdSet);
    if (!scheduleIds.length) {
        const message = 'Не удалось определить отправления для отделения.';
        routesState.detachErrors.set(routeKey, message);
        updateRouteDetachControls(routeId);
        if (typeof showToast === 'function') {
            showToast(message, 'error');
        }
        return;
    }

    const routeAction = routesState.detachRouteMode.get(routeKey) || 'copy';
    const payload = {
        route_id: routeId,
        schedule_ids: scheduleIds,
        warehouse_keys: warehousesPayload.map(entry => entry.key),
        warehouses: warehousesPayload,
        route_action: routeAction
    };

    routesState.detaching.add(routeKey);
    routesState.detachErrors.delete(routeKey);
    updateRouteDetachControls(routeId);

    try {
        const response = await fetch(ADMIN_ROUTE_DETACH_API, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || data.success === false) {
            const message = data && data.message ? data.message : `Ошибка отделения складов (код ${response.status}).`;
            throw new Error(message);
        }
        routesState.adminSelectedWarehouses.delete(routeKey);
        if (typeof showToast === 'function') {
            const detachedCount = warehousesPayload.length;
            const suffix = detachedCount === 1 ? 'склад' : (detachedCount >= 2 && detachedCount <= 4 ? 'склада' : 'складов');
            showToast(`Отделено ${detachedCount} ${suffix}.`, 'success');
        }
        await fetchRoutesData();
    } catch (error) {
        routesState.detachErrors.set(routeKey, error.message);
        updateRouteDetachControls(routeId);
        if (typeof showToast === 'function') {
            showToast(error.message, 'error');
        } else {
            console.error('handleRouteDetach error:', error);
        }
    } finally {
        routesState.detaching.delete(routeKey);
        updateRouteDetachControls(routeId);
    }
}

function validateRouteEntries(routeId, routeOverride) {
    const route = routeOverride || routesState.routes.find(item => Number(item.id) === Number(routeId));
    if (!route) {
        return { entries: [], conversion: { changed: false, value: null }, error: 'Рейс не найден.' };
    }

    const pending = routesState.pending.get(routeId) || new Map();
    const payload = [];
    const handled = new Set();

    const appendEntry = (warehouse, key, sourceWarehouse = null) => {
        handled.add(key);
        const rawValue = pending.has(key) ? sanitizePalletInput(pending.get(key)) : '';
        if (rawValue === '') {
            if (sourceWarehouse && sourceWarehouse.has_mixed_values) {
                return;
            }
            payload.push({ warehouse, key, remove: true });
            return;
        }
        const normalized = rawValue.replace(',', '.');
        if (!/^(?:\d+)(?:\.\d+)?$/.test(normalized)) {
            throw new Error(`Количество паллет для склада "${warehouse}" указано некорректно.`);
        }
        const numeric = Number(normalized);
        if (!Number.isFinite(numeric) || numeric < 0) {
            throw new Error(`Количество паллет для склада "${warehouse}" указано некорректно.`);
        }
        if (!Number.isInteger(numeric)) {
            throw new Error(`Количество паллет для склада "${warehouse}" должно быть целым числом.`);
        }
        payload.push({ warehouse, key, pallets: numeric, remove: false });
    };

    try {
        route.warehouses.forEach(warehouse => {
            const key = warehouse.key || normalizeRouteWarehouseKey(warehouse.name);
            if (key) {
                appendEntry(warehouse.name, key, warehouse);
            }
        });
        pending.forEach((value, key) => {
            if (handled.has(key)) {
                return;
            }
            appendEntry(key, key);
        });
    } catch (error) {
        return { entries: [], conversion: { changed: false, value: null }, error: error.message };
    }

    const baselineConversion = sanitizePalletInput(formatPalletValue(route.boxes_per_pallet));
    const pendingConversionRaw = routesState.conversion.has(routeId)
        ? routesState.conversion.get(routeId)
        : baselineConversion;
    const pendingConversion = sanitizePalletInput(pendingConversionRaw);
    let conversionChanged = false;
    let conversionValue = null;

    if (pendingConversion !== baselineConversion) {
        if (pendingConversion === '') {
            conversionChanged = true;
            conversionValue = null;
        } else {
            const normalized = pendingConversion.replace(',', '.');
            if (!/^\d+(?:\.\d+)?$/.test(normalized)) {
                return { entries: payload, conversion: { changed: false, value: null }, error: 'Коэффициент паллет указан некорректно.' };
            }
            const numeric = Number(normalized);
            if (!Number.isFinite(numeric) || numeric <= 0) {
                return { entries: payload, conversion: { changed: false, value: null }, error: 'Коэффициент паллет указан некорректно.' };
            }
            if (numeric > 10000) {
                return { entries: payload, conversion: { changed: false, value: null }, error: 'Коэффициент паллет слишком велик.' };
            }
            conversionChanged = true;
            conversionValue = numeric;
        }
    }

    return { entries: payload, conversion: { changed: conversionChanged, value: conversionValue }, error: '' };
}

function updateRouteValidationMessage(routeId) {
    const card = document.querySelector(`.driver-route-card[data-route-id="${routeId}"]`);
    if (!card) {
        return;
    }
    let messageEl = card.querySelector('.driver-route-validation');
    const message = routesState.validation.get(routeId);
    if (message) {
        if (!messageEl) {
            messageEl = document.createElement('div');
            messageEl.className = 'driver-route-validation';
            const body = card.querySelector('.driver-route-card-body');
            const actions = card.querySelector('.driver-route-actions');
            if (body && actions) {
                body.insertBefore(messageEl, actions);
            } else {
                card.appendChild(messageEl);
            }
        }
        messageEl.textContent = message;
    } else if (messageEl) {
        messageEl.remove();
    }
}

function applySavedWarehouses(routeId, warehouses, boxesPerPalletValue) {
    const route = routesState.routes.find(item => Number(item.id) === Number(routeId));
    if (!route) {
        return;
    }
    const normalized = normalizeRouteWarehouses(warehouses);
    if (normalized.length) {
        const originalMap = new Map();
        route.warehouses.forEach(warehouse => {
            const key = warehouse.key || normalizeRouteWarehouseKey(warehouse.name);
            if (key) {
                originalMap.set(key, warehouse);
            }
        });
        normalized.forEach(entry => {
            const key = entry.key || normalizeRouteWarehouseKey(entry.name);
            if (!key || !originalMap.has(key)) {
                return;
            }
            const source = originalMap.get(key);
            if ((!entry.schedule_ids || entry.schedule_ids.length === 0) && source.schedule_ids) {
                entry.schedule_ids = source.schedule_ids.slice();
            }
            if ((!entry.schedule_names || Object.keys(entry.schedule_names).length === 0) && source.schedule_names) {
                entry.schedule_names = { ...source.schedule_names };
            }
            if (typeof entry.has_mixed_values === 'undefined' && typeof source.has_mixed_values !== 'undefined') {
                entry.has_mixed_values = Boolean(source.has_mixed_values);
            }
        });
        route.warehouses = normalized;
    } else {
        route.warehouses = [];
    }
    if (typeof boxesPerPalletValue !== 'undefined') {
        if (boxesPerPalletValue === null || boxesPerPalletValue === '') {
            route.boxes_per_pallet = null;
        } else {
            const numericValue = Number(boxesPerPalletValue);
            route.boxes_per_pallet = Number.isFinite(numericValue) ? numericValue : null;
        }
    }
    updateRouteAggregates(route);

    const map = new Map();
    route.warehouses.forEach(warehouse => {
        const key = warehouse.key || normalizeRouteWarehouseKey(warehouse.name);
        map.set(key, formatPalletValue(warehouse.pallets));
    });
    routesState.pending.set(routeId, map);
    routesState.conversion.set(routeId, formatPalletValue(route.boxes_per_pallet));
}

function updateRouteAggregates(route) {
    let total = 0;
    let hasNumeric = false;
    route.warehouses.forEach(warehouse => {
        if (!warehouse) {
            return;
        }
        const pallets = Number.isFinite(warehouse.pallets) ? warehouse.pallets : null;
        if (pallets !== null) {
            total += pallets;
            hasNumeric = true;
        }
    });
    if (hasNumeric) {
        route.pallets_total = total;
    } else if (Number.isFinite(route.server_pallets_total)) {
        route.pallets_total = route.server_pallets_total;
    } else {
        route.pallets_total = 0;
    }
    route.last_updated_at = route.warehouses.reduce((latest, warehouse) => {
        const value = warehouse && warehouse.updated_at ? String(warehouse.updated_at) : '';
        if (!value) {
            return latest;
        }
        if (!latest || value > latest) {
            return value;
        }
        return latest;
    }, null);
    route.schedule_count = Array.isArray(route.schedule_ids) ? route.schedule_ids.length : (route.schedule_ids ? 1 : 0);
}

function normalizeRouteHub(hub, fallbackId) {
    if (hub && typeof hub === 'object') {
        const id = String(hub.id ?? hub.hub_id ?? fallbackId ?? '').trim();
        const city = String(hub.city ?? hub.hub_city ?? '').trim();
        const label = String(hub.label ?? hub.name ?? '').trim();
        if (id || city || label) {
            return {
                id,
                city,
                label: label || city || id
            };
        }
        return null;
    }

    const id = typeof fallbackId === 'string'
        ? fallbackId.trim()
        : String(fallbackId ?? '').trim();
    if (!id) {
        return null;
    }
    return {
        id,
        city: '',
        label: id
    };
}

function normalizeRouteWarehouses(list) {
    if (!Array.isArray(list)) {
        return [];
    }
    return list.map(normalizeRouteWarehouseEntry).filter(Boolean);
}

function normalizeRouteWarehouseEntry(entry) {
    if (!entry) {
        return null;
    }
    if (typeof entry === 'string') {
        const name = entry.trim();
        if (!name) {
            return null;
        }
        return {
            name,
            key: normalizeRouteWarehouseKey(name),
            pallets: null,
            updated_at: null,
            updated_by: null,
            updated_by_name: null,
            schedule_ids: [],
            schedule_names: {}
        };
    }
    const name = String(entry.name ?? entry.warehouse ?? '').trim();
    if (!name) {
        return null;
    }
    let palletsValue = entry.pallets;
    if (palletsValue === null || palletsValue === undefined || palletsValue === '') {
        palletsValue = null;
    } else {
        const numeric = Number(palletsValue);
        palletsValue = Number.isFinite(numeric) ? numeric : null;
    }
    const scheduleIds = Array.isArray(entry.schedule_ids)
        ? entry.schedule_ids
            .map(value => parseInt(value, 10))
            .filter(value => Number.isInteger(value) && value > 0)
        : [];
    const scheduleNames = {};
    const rawScheduleNames = entry.schedule_names || entry.schedule_map || {};
    if (rawScheduleNames && typeof rawScheduleNames === 'object') {
        Object.keys(rawScheduleNames).forEach(key => {
            const id = parseInt(key, 10);
            if (!Number.isInteger(id) || id <= 0) {
                return;
            }
            const label = String(rawScheduleNames[key] ?? '').trim();
            if (label) {
                scheduleNames[id] = label;
                if (!scheduleIds.includes(id)) {
                    scheduleIds.push(id);
                }
            }
        });
    }
    scheduleIds.sort((a, b) => a - b);
    const hasMixedValues = Boolean(entry.has_mixed_values || entry.hasMixedValues);
    return {
        name,
        key: entry.key ? String(entry.key).trim() : normalizeRouteWarehouseKey(name),
        pallets: palletsValue,
        updated_at: entry.updated_at || entry.updatedAt || null,
        updated_by: entry.updated_by || entry.updatedBy || null,
        updated_by_name: entry.updated_by_name || entry.updatedByName || null,
        schedule_ids: scheduleIds,
        schedule_names: scheduleNames,
        has_mixed_values: hasMixedValues
    };
}

function parsePositiveInt(value) {
    if (value === null || value === undefined) {
        return null;
    }
    if (typeof value === 'number') {
        const intValue = Number(value);
        return Number.isInteger(intValue) && intValue > 0 ? intValue : null;
    }
    if (typeof value === 'string') {
        const trimmed = value.trim();
        if (!trimmed) {
            return null;
        }
        if (!/^\d+$/.test(trimmed)) {
            return null;
        }
        const parsed = Number.parseInt(trimmed, 10);
        return Number.isInteger(parsed) && parsed > 0 ? parsed : null;
    }
    if (typeof value === 'bigint') {
        const numeric = Number(value);
        return Number.isInteger(numeric) && numeric > 0 ? numeric : null;
    }
    return null;
}

function normalizeRouteDriver(driver, fallbackId = null) {
    const source = driver && typeof driver === 'object' ? driver : {};
    const name = source.name || source.full_name || source.fio || source.driver_name || '';
    const phone = source.phone || source.driver_phone || '';
    const carNumber = source.car_number || source.carNumber || '';
    const carBrand = source.car_brand || source.carBrand || '';
    const idCandidates = [
        source.id,
        source.driver_id,
        source.driverId,
        fallbackId
    ];
    let id = null;
    for (let i = 0; i < idCandidates.length; i += 1) {
        const parsed = parsePositiveInt(idCandidates[i]);
        if (parsed) {
            id = parsed;
            break;
        }
    }
    return {
        id,
        name,
        phone,
        car_number: carNumber,
        car_brand: carBrand
    };
}

function normalizeRouteSegments(segments) {
    if (!Array.isArray(segments)) {
        return [];
    }

    return segments.map(segment => {
        if (!segment || typeof segment !== 'object') {
            return null;
        }
        const scheduleId = Number(segment.schedule_id ?? segment.scheduleId ?? 0);
        const offsetDays = Number(segment.offset_days ?? segment.offsetDays ?? null);
        const plannedDate = segment.planned_date || segment.plannedDate || '';
        const departureDate = segment.departure_date || segment.departureDate || segment.segment_departure_date || '';
        const status = segment.status || segment.segment_status || '';
        const rawCity = segment.raw_city || segment.rawCity || segment.city || '';
        const city = typeof segment.city === 'string' && segment.city.trim()
            ? segment.city.trim()
            : (typeof rawCity === 'string' ? rawCity.trim() : '');
        const warehouses = Array.isArray(segment.warehouses)
            ? segment.warehouses.map(entry => {
                if (!entry) {
                    return null;
                }
                if (typeof entry === 'string') {
                    const name = entry.trim();
                    return name ? { name, pallets: null } : null;
                }
                const name = String(entry.name ?? entry.warehouse ?? '').trim();
                if (!name) {
                    return null;
                }
                const palletsValue = Number(entry.pallets);
                return {
                    name,
                    pallets: Number.isFinite(palletsValue) ? palletsValue : null
                };
            }).filter(Boolean)
            : [];

        return {
            schedule_id: Number.isInteger(scheduleId) && scheduleId > 0 ? scheduleId : null,
            offset_days: Number.isFinite(offsetDays) ? offsetDays : null,
            planned_date: plannedDate || '',
            departure_date: departureDate || '',
            position: Number.isInteger(segment.position) ? segment.position : null,
            status: status,
            segment_status: segment.segment_status || '',
            city,
            raw_city: rawCity,
            accept_date: segment.accept_date || segment.acceptDate || '',
            delivery_date: segment.delivery_date || segment.deliveryDate || '',
            driver: normalizeRouteDriver(segment.driver || {}),
            unloading_gate: segment.unloading_gate || segment.gate || '',
            driver_comment: segment.driver_comment || segment.comment || '',
            driver_message_at: segment.driver_message_at || segment.driverMessageAt || '',
            warehouses,
            pallets_total: Number.isFinite(segment.pallets_total) ? Number(segment.pallets_total) : null,
        };
    }).filter(Boolean);
}

function normalizeDriverRoutes(routes) {
    if (!Array.isArray(routes)) {
        return [];
    }

    return routes.map(item => {
        const rawRouteId = Number(item.route_id ?? item.id ?? item.routeId ?? 0);
        const fallbackScheduleId = Number(item.schedule_id ?? item.scheduleId ?? 0);
        const scheduleIds = Array.isArray(item.schedule_ids)
            ? item.schedule_ids
                .map(idValue => parseInt(idValue, 10))
                .filter(idValue => Number.isInteger(idValue) && idValue > 0)
            : [];
        if (!scheduleIds.length && Number.isInteger(fallbackScheduleId) && fallbackScheduleId > 0) {
            scheduleIds.push(fallbackScheduleId);
        }
        const uniqueScheduleIds = Array.from(new Set(scheduleIds)).sort((a, b) => a - b);
        const resolvedRouteId = Number.isInteger(rawRouteId) && rawRouteId > 0
            ? rawRouteId
            : (uniqueScheduleIds[0] ?? (Number.isInteger(fallbackScheduleId) ? fallbackScheduleId : 0));
        const warehouses = normalizeRouteWarehouses(item.warehouses ?? []);
        const driverFallbackId = parsePositiveInt(item.driver_id ?? item.driverId ?? null);
        const driver = normalizeRouteDriver(item.driver || item.assigned_driver || {}, driverFallbackId);
        if (!driver.id && driverFallbackId) {
            driver.id = driverFallbackId;
        }
        const rawCities = Array.isArray(item.cities)
            ? item.cities
            : (item.city ? [item.city] : []);
        const cities = rawCities
            .map(city => String(city || '').trim())
            .filter(city => city !== '')
            .filter((city, index, arr) => arr.findIndex(other => other.toLowerCase() === city.toLowerCase()) === index);
        const cityLabel = cities[0] || (item.city || item.destination || '');
        const statusList = Array.isArray(item.status_list) ? item.status_list : [];
        const statusValue = item.status || (statusList.length === 1 ? statusList[0] : '');
        const serverTotal = Number.isFinite(item.pallets_total) ? Number(item.pallets_total) : null;
        const hubIdCandidates = [
            item.hub_filter_id,
            item.hubFilterId,
            item.hub_key,
            item.hubKey,
            item.hub_id,
            item.hubId,
            item?.hub?.hub_id,
            item?.hub?.hubId,
            item?.hub?.key,
            item?.hub?.original_id
        ];
        const originalHubId = hubIdCandidates
            .map(candidate => {
                if (candidate === undefined || candidate === null) {
                    return '';
                }
                if (typeof candidate === 'object') {
                    return '';
                }
                const value = String(candidate).trim();
                return value || '';
            })
            .find(Boolean) || '';
        const hub = normalizeRouteHub(item.hub, originalHubId || (item.hub_id ?? item.hubId ?? ''));
        const normalizedSegments = normalizeRouteSegments(item.segments ?? []);
        const totalSchedules = Number.isInteger(item.total_schedules)
            ? item.total_schedules
            : uniqueScheduleIds.length;
        const keyCity = typeof item.key_city === 'string' && item.key_city.trim()
            ? item.key_city.trim()
            : (hub && hub.city ? hub.city : cityLabel);
        const driverId = driver.id ? driver.id : driverFallbackId || null;
        const route = {
            id: Number.isInteger(resolvedRouteId) ? resolvedRouteId : 0,
            route_id: Number.isInteger(resolvedRouteId) ? resolvedRouteId : 0,
            schedule_ids: uniqueScheduleIds,
            city: cityLabel,
            cities,
            accept_date: item.accept_date || item.date || item.acceptDate || '',
            delivery_date: item.delivery_date || item.deliveryDate || '',
            departure_date: item.departure_date || item.departureDate || '',
            status: statusValue,
            status_list: statusList,
            schedule_statuses: item.schedule_statuses || {},
            driver_id: driverId || null,
            driver,
            unloading_gate: item.unloading_gate || item.gate || '',
            driver_comment: item.driver_comment || item.comment || '',
            driver_message_at: item.driver_message_at || item.driverMessageAt || '',
            warehouses,
            pallets_total: serverTotal != null ? serverTotal : warehouses.reduce((sum, warehouse) => sum + (Number.isFinite(warehouse.pallets) ? warehouse.pallets : 0), 0),
            server_pallets_total: serverTotal,
            last_updated_at: item.last_updated_at || null,
            boxes_per_pallet: Number.isFinite(item.boxes_per_pallet) ? Number(item.boxes_per_pallet) : null,
            hub,
            hub_id: hub ? hub.id : String(item.hub_id ?? item.hubId ?? '').trim(),
            hub_filter_id: originalHubId || (hub ? hub.id : ''),
            key_city: keyCity,
            route_status: item.route_status || '',
            warehouse_label: item.warehouse_label || '',
            total_schedules: totalSchedules,
            segments: normalizedSegments,
        };
        route.segment_count = normalizedSegments.length;
        updateRouteAggregates(route);
        return route;
    });
}

function normalizeRouteWarehouseKey(name) {
    if (!name) {
        return '';
    }
    return name.trim().toLowerCase().replace(/\s+/g, ' ');
}

function updateRouteCardMarkup(routeId) {
    const panel = document.getElementById('routesTabPanel');
    if (!panel) {
        return;
    }
    const route = routesState.routes.find(item => Number(item.id) === Number(routeId));
    const card = panel.querySelector(`.driver-route-card[data-route-id="${routeId}"]`);
    if (!route || !card) {
        return;
    }
    const wrapper = document.createElement('div');
    wrapper.innerHTML = buildRouteCard(route);
    const newCard = wrapper.firstElementChild;
    if (newCard) {
        card.replaceWith(newCard);
        bindRoutesContent(panel);
    }
}

async function assignDriverToRoute(routeId) {
    const routeKey = String(routeId);
    if (routesState.assigningDrivers.has(routeKey)) {
        return;
    }

    const route = routesState.routes.find(item => Number(item.id) === Number(routeId));
    if (!route) {
        const message = 'Рейс не найден.';
        if (typeof showToast === 'function') {
            showToast(message, 'error');
        }
        return;
    }

    const selectedDriver = routesState.selectedDrivers.get(routeKey);
    if (!selectedDriver) {
        const message = 'Выберите водителя для назначения.';
        if (typeof showToast === 'function') {
            showToast(message, 'error');
        }
        return;
    }

    const scheduleIds = Array.isArray(route.schedule_ids)
        ? Array.from(new Set(route.schedule_ids.map(id => parseInt(id, 10)).filter(id => Number.isInteger(id) && id > 0)))
        : [];

    if (!scheduleIds.length) {
        const message = 'Не найдены отправления для назначения.';
        if (typeof showToast === 'function') {
            showToast(message, 'error');
        }
        return;
    }

    routesState.assigningDrivers.add(routeKey);
    updateRouteCardMarkup(routeId);

    const driverRecordId = parsePositiveInt(selectedDriver.driver_record_id ?? null);
    const driverAccountId = parsePositiveInt(selectedDriver.account_id ?? null);

    let refreshed = false;

    try {
        const response = await fetch(DRIVER_DEPARTURES_API, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                driver_id: selectedDriver.id,
                driver_record_id: driverRecordId,
                driver_account_id: driverAccountId,
                schedule_ids: scheduleIds,
                route_id: routeId
            })
        });

        const payload = await response.json().catch(() => ({ success: false }));
        if (!response.ok || !payload.success) {
            const message = payload.message || `Ошибка назначения водителя (код ${response.status}).`;
            throw new Error(message);
        }

        if (typeof showToast === 'function') {
            const processedCount = Array.isArray(payload.processed_ids) ? payload.processed_ids.length : scheduleIds.length;
            const skippedCount = Array.isArray(payload.skipped_ids) ? payload.skipped_ids.length : 0;
            const message = skippedCount
                ? `Назначение выполнено частично: успешно ${processedCount}, пропущено ${skippedCount}.`
                : `Водитель ${selectedDriver.name} назначен на рейс №${routeId}.`;
            showToast(message, skippedCount ? 'info' : 'success');
        }

        routesState.selectedDrivers.delete(routeKey);
        refreshed = true;
        await fetchRoutesData();
    } catch (error) {
        console.error('assignDriverToRoute error:', error);
        if (typeof showToast === 'function') {
            showToast(error.message, 'error');
        }
    } finally {
        routesState.assigningDrivers.delete(routeKey);
        if (!refreshed) {
            updateRouteCardMarkup(routeId);
        }
    }
}

function formatRouteDate(value) {
    if (!value) {
        return '';
    }
    const text = String(value).trim();
    if (!text) {
        return '';
    }
    if (/^\d{4}-\d{2}-\d{2}/.test(text)) {
        const parts = text.split(/[ T]/)[0].split('-');
        if (parts.length >= 3) {
            const [year, month, day] = parts;
            return `${day.padStart(2, '0')}.${month.padStart(2, '0')}.${year}`;
        }
    }
    const parsed = new Date(text.replace(' ', 'T'));
    if (!Number.isNaN(parsed.getTime())) {
        return parsed.toLocaleDateString('ru-RU');
    }
    return text;
}

async function initializeDeparturesTab() {
    if (!departuresState.initialized) {
        departuresState.initialized = true;
        departuresState.filtersLoading = true;
        renderDeparturesPanel();
        await loadDepartureOptions();
        departuresState.filtersLoading = false;
        renderDeparturesPanel();
    }

    await fetchDeparturesData();
}

async function loadDepartureOptions() {
    try {
        const [citiesResponse, warehousesResponse] = await Promise.all([
            fetch(`${DRIVER_FILTER_OPTIONS_URL}?action=all_cities`, {
                headers: {
                    'Accept': 'application/json'
                }
            }),
            fetch(buildWarehousesUrl(departuresState.filters.city), {
                headers: {
                    'Accept': 'application/json'
                }
            })
        ]);

        const citiesData = await citiesResponse.json().catch(() => ({ success: false }));
        const warehousesData = await warehousesResponse.json().catch(() => ({ success: false }));

        if (citiesResponse.ok && citiesData.success) {
            departuresState.options.cities = Array.isArray(citiesData.cities) ? citiesData.cities : [];
        } else {
            console.warn('Не удалось загрузить города для фильтров отправлений.');
        }

        if (warehousesResponse.ok && warehousesData.success) {
            departuresState.options.warehouses = Array.isArray(warehousesData.warehouses) ? warehousesData.warehouses : [];
        } else {
            console.warn('Не удалось загрузить склады для фильтров отправлений.');
        }
    } catch (error) {
        console.error('loadDepartureOptions error:', error);
    }
}

async function loadDepartureWarehouses(city) {
    departuresState.filtersLoading = true;
    renderDeparturesPanel();
    try {
        const response = await fetch(buildWarehousesUrl(city), {
            headers: {
                'Accept': 'application/json'
            }
        });
        const payload = await response.json().catch(() => ({ success: false }));
        if (response.ok && payload.success) {
            departuresState.options.warehouses = Array.isArray(payload.warehouses) ? payload.warehouses : [];
        } else {
            throw new Error(payload.message || 'Не удалось получить список складов.');
        }
    } catch (error) {
        console.error('loadDepartureWarehouses error:', error);
        if (typeof showToast === 'function') {
            showToast(error.message, 'error');
        }
    } finally {
        departuresState.filtersLoading = false;
        renderDeparturesPanel();
    }
}

function buildWarehousesUrl(city) {
    const params = new URLSearchParams({ action: 'all_warehouses' });
    if (city) {
        params.set('city', city);
    }
    return `${DRIVER_FILTER_OPTIONS_URL}?${params.toString()}`;
}

async function fetchDeparturesData() {
    const panel = document.getElementById('departuresTabPanel');
    if (!panel) {
        return;
    }

    departuresState.loading = true;
    departuresState.error = '';
    renderDeparturesPanel();

    try {
        const params = new URLSearchParams();
        params.set('limit', '200');
        if (departuresState.filters.city) params.set('city', departuresState.filters.city);
        if (departuresState.filters.warehouse) params.set('warehouse', departuresState.filters.warehouse);
        if (departuresState.filters.date) {
            params.set('date_from', departuresState.filters.date);
            params.set('date_to', departuresState.filters.date);
        }
        if (Array.isArray(DRIVER_SHIPMENTS_STATUSES) && DRIVER_SHIPMENTS_STATUSES.length) {
            params.set('status', DRIVER_SHIPMENTS_STATUSES.join(','));
        }

        const response = await fetch(`${DRIVER_DEPARTURES_API}?${params.toString()}`, {
            headers: {
                'Accept': 'application/json'
            }
        });

        if (!response.ok) {
            throw new Error(`Ошибка загрузки отправлений: ${response.status}`);
        }

        const payload = await response.json();
        if (!payload.success) {
            throw new Error(payload.message || 'Не удалось загрузить отправления.');
        }

        const list = Array.isArray(payload.departures)
            ? payload.departures
            : Array.isArray(payload.shipments)
                ? payload.shipments
                : Array.isArray(payload.schedules)
                    ? payload.schedules
                    : [];

        const normalizedList = normalizeDeparturesList(list);
        departuresState.shipments = normalizedList;
        const availableIds = new Set(normalizedList.map(resolveDepartureId).filter(Boolean));
        Array.from(departuresState.selected).forEach(id => {
            if (!availableIds.has(id)) {
                departuresState.selected.delete(id);
            }
        });
    } catch (error) {
        departuresState.error = error.message;
        console.error('fetchDeparturesData error:', error);
    } finally {
        departuresState.loading = false;
        renderDeparturesPanel();
    }
}

function normalizeDeparturesList(list) {
    if (!Array.isArray(list)) {
        return [];
    }

    return list.map(item => {
        if (!item || typeof item !== 'object') {
            return item;
        }

        const normalized = { ...item };
        const driver = item.driver && typeof item.driver === 'object' ? item.driver : null;

        const driverName = firstNonEmpty(
            item.assigned_driver,
            item.driver_name,
            driver && (driver.driver_name || driver.name || driver.full_name || driver.fio)
        );

        const driverPhone = firstNonEmpty(
            item.driver_phone,
            driver && (driver.driver_phone || driver.phone)
        );

        const carNumber = firstNonEmpty(
            item.car_number,
            driver && (driver.car_number || driver.carNumber || driver.car)
        );

        const carBrand = firstNonEmpty(
            item.car_brand,
            driver && (driver.car_brand || driver.carBrand)
        );

        if (driverName) {
            normalized.assigned_driver = driverName;
            normalized.driver_name = driverName;
        }

        if (driverPhone) {
            normalized.driver_phone = driverPhone;
        }

        if (carNumber) {
            normalized.car_number = carNumber;
        }

        if (carBrand) {
            normalized.car_brand = carBrand;
        }

        normalized.unloading_gate = firstNonEmpty(
            item.unloading_gate,
            item.gate
        );

        normalized.driver_comment = firstNonEmpty(
            item.driver_comment,
            item.status_comment
        );

        normalized.driver_message_at = firstNonEmpty(
            item.driver_message_at,
            item.status_updated_at,
            item.updated_at
        );

        return normalized;
    });
}

function firstNonEmpty(...values) {
    for (const value of values) {
        if (value == null) {
            continue;
        }
        const text = String(value).trim();
        if (text) {
            return text;
        }
    }
    return '';
}

function formatDriverDateTime(value) {
    if (value === null || value === undefined) {
        return '';
    }

    let date;
    if (value instanceof Date) {
        date = value;
    } else if (typeof value === 'number') {
        date = new Date(value);
    } else {
        const text = String(value).trim();
        if (!text) {
            return '';
        }
        const normalized = text.replace(' ', 'T');
        date = new Date(normalized);
        if (Number.isNaN(date.getTime())) {
            return '';
        }
    }

    if (!(date instanceof Date) || Number.isNaN(date.getTime())) {
        return '';
    }

    const day = String(date.getDate()).padStart(2, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const year = date.getFullYear();
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');

    return `${day}.${month}.${year} ${hours}:${minutes}`;
}

function resolveDepartureId(item) {
    if (!item || typeof item !== 'object') {
        return '';
    }
    if (item.id != null) return String(item.id);
    if (item.shipment_id != null) return String(item.shipment_id);
    if (item.order_id != null) return String(item.order_id);
    if (item.schedule_id != null) return String(item.schedule_id);
    return '';
}

function renderDeparturesPanel() {
    const panel = document.getElementById('departuresTabPanel');
    if (!panel) {
        return;
    }

    const content = `
        <div class="departures-panel">
            <h2>Отправления</h2>
            ${buildDeparturesFilters()}
            ${buildDeparturesActions({ withIds: false, variant: 'inline' })}
            ${buildDeparturesTable()}
        </div>
    `;

    panel.innerHTML = content;

    const citySelect = panel.querySelector('#departureCityFilter');
    if (citySelect) {
        citySelect.addEventListener('change', event => {
            handleDepartureFilterChange('city', event.target.value);
        });
    }

    const warehouseSelect = panel.querySelector('#departureWarehouseFilter');
    if (warehouseSelect) {
        warehouseSelect.addEventListener('change', event => {
            handleDepartureFilterChange('warehouse', event.target.value);
        });
    }

    const dateInput = panel.querySelector('#departureDateFilter');
    if (dateInput) {
        dateInput.addEventListener('change', event => {
            handleDepartureFilterChange('date', event.target.value);
        });
    }

    const refreshBtn = panel.querySelector('#departuresRefreshBtn');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', () => {
            fetchDeparturesData();
        });
    }

    const selectAll = panel.querySelector('#departuresSelectAll');
    if (selectAll) {
        selectAll.addEventListener('change', () => {
            toggleSelectAllDepartures(selectAll.checked);
        });
    }

    panel.querySelectorAll('.departures-checkbox').forEach(checkbox => {
        checkbox.addEventListener('change', () => {
            toggleDepartureSelection(checkbox.dataset.id || '', checkbox.checked);
        });
    });

    const pickDriverBtns = panel.querySelectorAll('[data-role="departure-driver-pick"]');
    pickDriverBtns.forEach(pickDriverBtn => {
        pickDriverBtn.addEventListener('click', () => {
            if (departuresState.assigning) {
                return;
            }
            openDriverPickerModal({
                initialDriverId: departuresState.selectedDriver ? departuresState.selectedDriver.id : null,
                onSelect: driver => {
                    departuresState.selectedDriver = driver;
                    renderDeparturesPanel();
                }
            });
        });
    });

    const assignBtns = panel.querySelectorAll('[data-role="departure-assign"]');
    assignBtns.forEach(assignBtn => {
        assignBtn.addEventListener('click', submitDepartureAssignments);
    });
}

function buildDeparturesFilters() {
    const { filters, options, filtersLoading } = departuresState;

    const cityOptions = ['<option value="">Все города</option>']
        .concat(options.cities.map(city => {
            const selected = city === filters.city ? ' selected' : '';
            return `<option value="${escapeDriverHtml(city)}"${selected}>${escapeDriverHtml(city)}</option>`;
        }))
        .join('');

    const warehouseOptions = ['<option value="">Все склады</option>']
        .concat(options.warehouses.map(warehouse => {
            const selected = warehouse === filters.warehouse ? ' selected' : '';
            return `<option value="${escapeDriverHtml(warehouse)}"${selected}>${escapeDriverHtml(warehouse)}</option>`;
        }))
        .join('');

    const disabled = filtersLoading ? 'disabled' : '';

    return `
        <div class="departures-filters">
            <label class="departures-filter">
                <span>Город</span>
                <select id="departureCityFilter" class="departures-select" ${disabled}>
                    ${cityOptions}
                </select>
            </label>
            <label class="departures-filter">
                <span>Склад</span>
                <select id="departureWarehouseFilter" class="departures-select" ${disabled}>
                    ${warehouseOptions}
                </select>
            </label>
            <label class="departures-filter">
                <span>Дата выезда</span>
                <input id="departureDateFilter" type="date" class="departures-date" value="${escapeDriverHtml(filters.date)}" ${disabled}>
            </label>
            <button type="button" class="departures-refresh" id="departuresRefreshBtn" ${disabled}>Обновить</button>
        </div>
    `;
}

function buildDeparturesTable() {
    if (departuresState.loading) {
        return '<div class="departures-loading">Загрузка отправлений...</div>';
    }

    if (departuresState.error) {
        return `<div class="departures-error">${escapeDriverHtml(departuresState.error)}</div>`;
    }

    if (!departuresState.shipments.length) {
        return '<div class="departures-empty">Отправлений не найдено для выбранных фильтров.</div>';
    }

    const allSelected = departuresState.shipments.length > 0 && departuresState.shipments.every(item => departuresState.selected.has(resolveDepartureId(item)));

    const rows = departuresState.shipments.map(item => {
        const id = resolveDepartureId(item);
        const disabled = id ? '' : 'disabled';
        const checked = id && departuresState.selected.has(id) ? 'checked' : '';
        const reference = item.reference || item.code || item.number || item.order_number || item.order_id || item.id || '—';
        const city = item.city || item.city_name || '—';
        const warehouse = item.warehouse || item.warehouses || item.wh_name || '—';
        const departureDate = item.departure_date || item.accept_date || item.date || item.schedule_date || '—';
        const driver = item.assigned_driver || item.driver_name || 'Не назначен';
        const gate = firstNonEmpty(item.unloading_gate, item.gate);
        const gateContent = gate
            ? `<span class="departures-gate">${escapeDriverHtml(gate)}</span>`
            : '<span class="departures-gate departures-gate-empty">—</span>';
        const driverComment = firstNonEmpty(item.driver_comment);
        const driverMessageAt = formatDriverDateTime(item.driver_message_at);
        let commentHtml;
        if (driverComment) {
            const timeHtml = driverMessageAt
                ? `<div class="departures-comment-time">${escapeDriverHtml(driverMessageAt)}</div>`
                : '';
            commentHtml = `<div class="departures-comment"><div class="departures-comment-text">${escapeDriverHtml(driverComment)}</div>${timeHtml}</div>`;
        } else if (driverMessageAt) {
            commentHtml = `<div class="departures-comment"><div class="departures-comment-time">${escapeDriverHtml(driverMessageAt)}</div></div>`;
        } else {
            commentHtml = '<span class="departures-comment-empty">—</span>';
        }
        return `
            <tr>
                <td><input type="checkbox" class="departures-checkbox" data-id="${escapeDriverHtml(id)}" ${checked} ${disabled}></td>
                <td>${escapeDriverHtml(String(reference))}</td>
                <td>${escapeDriverHtml(String(city))}</td>
                <td>${escapeDriverHtml(String(warehouse))}</td>
                <td>${escapeDriverHtml(String(departureDate || '—'))}</td>
                <td>${escapeDriverHtml(String(driver || 'Не назначен'))}</td>
                <td>${gateContent}</td>
                <td>${commentHtml}</td>
            </tr>
        `;
    }).join('');

    return `
        <div class="table-responsive departures-table-wrapper">
            <table class="departures-table">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="departuresSelectAll" ${allSelected ? 'checked' : ''}></th>
                        <th>Отправление</th>
                        <th>Город</th>
                        <th>Склад</th>
                        <th>Дата выезда</th>
                        <th>Водитель</th>
                        <th>Ворота</th>
                        <th>Комментарий водителя</th>
                    </tr>
                </thead>
                <tbody>
                    ${rows}
                </tbody>
            </table>
        </div>
    `;
}

function buildDeparturesActions(options = {}) {
    const { sticky = false, withIds = true, variant = '' } = options;
    const selectionCount = departuresState.selected.size;
    const driver = departuresState.selectedDriver;
    const disabled = departuresState.assigning || !driver || selectionCount === 0;
    const assignText = departuresState.assigning ? 'Назначение...' : 'Назначить';

    const classes = ['departures-actions'];
    if (sticky) {
        classes.push('departures-actions-sticky');
    }
    if (variant) {
        classes.push(`departures-actions-${variant}`);
    }

    const pickAttrs = `${withIds ? 'id="departureDriverPickBtn"' : ''} data-role="departure-driver-pick"`;
    const assignAttrs = `${withIds ? 'id="departureAssignBtn"' : ''} data-role="departure-assign"`;

    const driverInfo = driver
        ? `<div class="departures-driver-summary"><strong>${escapeDriverHtml(driver.name)}</strong>${driver.contact ? `<span class="departures-driver-contact">${escapeDriverHtml(driver.contact)}</span>` : ''}</div>`
        : '<div class="departures-driver-summary departures-driver-empty">Водитель не выбран</div>';

    return `
        <div class="${classes.join(' ')}">
            <div class="departures-selection">${selectionCount ? `Выбрано отправлений: ${selectionCount}` : 'Отправления не выбраны'}</div>
            <div class="departures-driver-info">
                <span class="departures-driver-label">Текущий выбор:</span>
                ${driverInfo}
            </div>
            <div class="departures-action-buttons">
                <button type="button" class="departures-driver-select" ${pickAttrs} ${departuresState.assigning ? 'disabled' : ''}>Выбрать водителя</button>
                <button type="button" class="departures-assign" ${assignAttrs} ${disabled ? 'disabled' : ''}>${assignText}</button>
            </div>
        </div>
    `;
}

async function handleDepartureFilterChange(type, value) {
    switch (type) {
        case 'city':
            departuresState.filters.city = value;
            departuresState.filters.warehouse = '';
            departuresState.selected.clear();
            renderDeparturesPanel();
            await loadDepartureWarehouses(value);
            await fetchDeparturesData();
            break;
        case 'warehouse':
            departuresState.filters.warehouse = value;
            departuresState.selected.clear();
            await fetchDeparturesData();
            break;
        case 'date':
            departuresState.filters.date = value;
            await fetchDeparturesData();
            break;
        default:
            break;
    }
}

function toggleDepartureSelection(id, checked) {
    if (!id) {
        return;
    }
    if (checked) {
        departuresState.selected.add(id);
    } else {
        departuresState.selected.delete(id);
    }
    renderDeparturesPanel();
}

function toggleSelectAllDepartures(checked) {
    if (checked) {
        departuresState.selected = new Set(departuresState.shipments.map(resolveDepartureId).filter(Boolean));
    } else {
        departuresState.selected.clear();
    }
    renderDeparturesPanel();
}

let driverPickerEscapeHandler = null;

async function openDriverPickerModal(options = {}) {
    const { onSelect, initialDriverId = null } = options;
    if (typeof onSelect !== 'function') {
        console.warn('openDriverPickerModal: onSelect handler is required.');
        return;
    }

    closeDriverPickerModal();

    const overlay = document.createElement('div');
    overlay.id = 'driverPickerOverlay';
    overlay.className = 'driver-picker-overlay';
    overlay.innerHTML = `
        <div class="driver-picker-modal" role="dialog" aria-modal="true">
            <button type="button" class="driver-picker-close" aria-label="Закрыть">&times;</button>
            <h3>Выбор водителя</h3>
            <input type="search" class="driver-picker-search" placeholder="Поиск по имени, телефону или email" autocomplete="off">
            <div class="driver-picker-status">Загрузка списка водителей...</div>
            <div class="driver-picker-list" role="listbox"></div>
            <div class="driver-picker-actions">
                <button type="button" class="driver-picker-cancel">Отмена</button>
                <button type="button" class="driver-picker-confirm" disabled>Выбрать</button>
            </div>
        </div>
    `;

    document.body.appendChild(overlay);

    const modal = overlay.querySelector('.driver-picker-modal');
    const closeBtn = overlay.querySelector('.driver-picker-close');
    const cancelBtn = overlay.querySelector('.driver-picker-cancel');
    const confirmBtn = overlay.querySelector('.driver-picker-confirm');
    const listEl = overlay.querySelector('.driver-picker-list');
    const statusEl = overlay.querySelector('.driver-picker-status');
    const searchInput = overlay.querySelector('.driver-picker-search');

    let list = [];
    let filtered = [];
    let selectedId = initialDriverId != null ? String(initialDriverId) : null;

    function applyPickerFilter(query) {
        const normalized = query.trim().toLowerCase();
        if (!normalized) {
            filtered = list.slice();
        } else {
            filtered = list.filter(driver => {
                const profile = driver.profile || {};
                const registration = driver.registration || {};
                const haystack = [
                    profile.fio || '',
                    registration.fio || '',
                    profile.phone || '',
                    registration.phone || '',
                    driver.phone || '',
                    driver.email || ''
                ].join(' ').toLowerCase();
                return haystack.includes(normalized);
            });
        }
        renderPickerList();
    }

    function renderPickerList() {
        if (!filtered.length) {
            listEl.innerHTML = '<div class="driver-picker-empty">Водители не найдены.</div>';
            confirmBtn.disabled = !selectedId;
            return;
        }

        const itemsHtml = filtered.map(driver => {
            const id = String(driver.id);
            const display = formatDriverDisplay(driver);
            const active = selectedId === id ? ' active' : '';
            const subtitle = display.subtitle ? `<span class="driver-picker-subtitle">${escapeDriverHtml(display.subtitle)}</span>` : '';
            return `
                <button type="button" class="driver-picker-item${active}" data-id="${escapeDriverHtml(id)}" title="${escapeDriverHtml(display.full)}">
                    <span class="driver-picker-title">${escapeDriverHtml(display.title)}</span>
                    ${subtitle}
                </button>
            `;
        }).join('');

        listEl.innerHTML = itemsHtml;
        confirmBtn.disabled = !selectedId;
    }

    function handlePickerEscape(event) {
        if (event.key === 'Escape') {
            closeDriverPickerModal();
        }
    }

    driverPickerEscapeHandler = handlePickerEscape;
    document.addEventListener('keydown', driverPickerEscapeHandler);

    overlay.addEventListener('click', event => {
        if (event.target === overlay) {
            closeDriverPickerModal();
        }
    });

    if (closeBtn) {
        closeBtn.addEventListener('click', closeDriverPickerModal);
    }
    if (cancelBtn) {
        cancelBtn.addEventListener('click', closeDriverPickerModal);
    }

    listEl.addEventListener('click', event => {
        const target = event.target.closest('.driver-picker-item');
        if (!target) {
            return;
        }
        selectedId = target.dataset.id || null;
        renderPickerList();
    });

    if (confirmBtn) {
        confirmBtn.addEventListener('click', () => {
            if (!selectedId) {
                return;
            }
            const driver = list.find(item => String(item.id) === selectedId);
            if (!driver) {
                return;
            }
            const display = formatDriverDisplay(driver);
            try {
                onSelect({
                    id: driver.id,
                    name: display.title,
                    contact: display.subtitle,
                    account_id: parsePositiveInt(driver.account_id ?? null),
                    chat_id: parsePositiveInt(driver.chat_id ?? null)
                });
            } catch (error) {
                console.error('Driver selection handler error:', error);
            }
            closeDriverPickerModal();
        });
    }

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            applyPickerFilter(searchInput.value);
        });
        setTimeout(() => searchInput.focus(), 0);
    }

    try {
        const drivers = await requestDriversList();
        list = Array.isArray(drivers) ? drivers.slice() : [];
        filtered = list.slice();
        if (statusEl) {
            statusEl.textContent = '';
            statusEl.style.display = 'none';
        }
        renderPickerList();
    } catch (error) {
        console.error('openDriverPickerModal error:', error);
        if (statusEl) {
            statusEl.textContent = error.message || 'Не удалось загрузить список водителей.';
            statusEl.classList.add('driver-picker-error');
        }
    }
}

function closeDriverPickerModal() {
    const overlay = document.getElementById('driverPickerOverlay');
    if (overlay) {
        overlay.remove();
    }
    if (driverPickerEscapeHandler) {
        document.removeEventListener('keydown', driverPickerEscapeHandler);
        driverPickerEscapeHandler = null;
    }
}

function formatDriverDisplay(driver) {
    const profile = driver.profile || {};
    const registration = driver.registration || {};
    const name = profile.fio || registration.fio || driver.fio || '';
    const phone = profile.phone || registration.phone || driver.phone || '';
    const email = driver.email || '';
    const car = profile.car_number || '';

    const title = name || phone || email || `ID ${driver.id}`;
    const subtitleParts = [];
    if (phone && phone !== title) {
        subtitleParts.push(phone);
    }
    if (email && email !== title) {
        subtitleParts.push(email);
    }
    if (car) {
        subtitleParts.push(car);
    }

    return {
        title,
        subtitle: subtitleParts.join(' • '),
        full: [title].concat(subtitleParts).join(' • ')
    };
}

async function submitDepartureAssignments() {
    if (departuresState.assigning) {
        return;
    }

    const shipments = Array.from(departuresState.selected);
    if (!shipments.length || !departuresState.selectedDriver) {
        return;
    }

    const scheduleIds = shipments
        .map(id => parseInt(id, 10))
        .filter(id => Number.isInteger(id) && id > 0);

    if (!scheduleIds.length) {
        return;
    }

    departuresState.assigning = true;
    renderDeparturesPanel();

    const driverRecordId = parsePositiveInt(departuresState.selectedDriver.driver_record_id ?? null);
    const driverAccountId = parsePositiveInt(departuresState.selectedDriver.account_id ?? null);

    try {
        const response = await fetch(DRIVER_DEPARTURES_API, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                driver_id: departuresState.selectedDriver.id,
                driver_record_id: driverRecordId,
                driver_account_id: driverAccountId,
                schedule_ids: scheduleIds
            })
        });

        const payload = await response.json().catch(() => ({ success: false }));
        if (!response.ok || !payload.success) {
            const message = payload.message || `Ошибка назначения водителя (код ${response.status}).`;
            throw new Error(message);
        }

        if (typeof showToast === 'function') {
            const processedCount = Array.isArray(payload.processed_ids) ? payload.processed_ids.length : scheduleIds.length;
            const skippedCount = Array.isArray(payload.skipped_ids) ? payload.skipped_ids.length : 0;
            const message = skippedCount
                ? `Назначение выполнено частично: успешно ${processedCount}, пропущено ${skippedCount}.`
                : 'Водитель назначен для выбранных отправлений.';
            showToast(message, skippedCount ? 'info' : 'success');
        }

        departuresState.selected.clear();
        await fetchDeparturesData();
    } catch (error) {
        console.error('submitDepartureAssignments error:', error);
        if (typeof showToast === 'function') {
            showToast(error.message, 'error');
        }
    } finally {
        departuresState.assigning = false;
        renderDeparturesPanel();
    }
}

async function fetchDriverChatThreads() {
    const response = await fetch(DRIVER_CHAT_THREADS_API, {
        headers: {
            'Accept': 'application/json'
        }
    });
    if (!response.ok) {
        throw new Error(`Ошибка ${response.status}`);
    }
    const data = await response.json();
    if (data.success === false) {
        throw new Error(data.message || 'Не удалось загрузить чаты.');
    }
    const threads = Array.isArray(data.threads) ? data.threads : [];
    driverChatsState.threads = threads;
    if (driverChatsState.selectedKey) {
        const exists = threads.some(thread => buildChatThreadKey(thread.chat_id, thread.schedule_id) === driverChatsState.selectedKey);
        if (!exists) {
            driverChatsState.selectedKey = '';
            driverChatsState.conversation = null;
        }
    }
    return threads;
}

async function loadDriverChatsTab() {
    renderDriverChatsPanel();
    driverChatsState.loading = true;
    driverChatsState.error = '';
    renderDriverChatThreadList();
    try {
        await fetchDriverChatThreads();
    } catch (error) {
        driverChatsState.error = error.message;
    } finally {
        driverChatsState.loading = false;
        renderDriverChatThreadList();
        renderDriverChatConversation();
    }
}

function renderDriverChatsPanel() {
    const panel = document.getElementById('chatsTabPanel');
    if (!panel) {
        return;
    }
    panel.innerHTML = `
        <div class="driver-chat-layout">
            <aside class="driver-chat-sidebar">
                <div class="driver-chat-sidebar-header">
                    <h3>Активные чаты</h3>
                </div>
                <div class="driver-chat-thread-list" id="driverChatThreadsContainer"></div>
            </aside>
            <section class="driver-chat-conversation" id="driverChatConversation"></section>
        </div>
    `;
}

function renderDriverChatThreadList() {
    const container = document.getElementById('driverChatThreadsContainer');
    if (!container) {
        return;
    }
    if (driverChatsState.loading) {
        container.innerHTML = '<div class="driver-chat-loading">Загрузка чатов…</div>';
        return;
    }
    if (driverChatsState.error) {
        container.innerHTML = `<div class="driver-chat-error">${escapeDriverHtml(driverChatsState.error)}</div>`;
        return;
    }
    const threads = driverChatsState.threads;
    if (!threads.length) {
        container.innerHTML = '<div class="driver-chat-empty">Нет активных переписок.</div>';
        return;
    }
    container.innerHTML = threads.map((thread) => {
        const key = buildChatThreadKey(thread.chat_id, thread.schedule_id);
        const driverName = thread.driver?.fio || 'Без имени';
        const schedule = thread.schedule || {};
        const scheduleParts = [];
        if (schedule.date) {
            scheduleParts.push(formatChatDate(schedule.date));
        }
        if (schedule.marketplace) {
            scheduleParts.push(schedule.marketplace);
        }
        if (schedule.warehouses) {
            scheduleParts.push(schedule.warehouses);
        }
        const scheduleInfo = scheduleParts.filter(Boolean).join(' · ');
        const lastMessage = thread.last_message || {};
        const lastText = truncateChatText(lastMessage.message || '');
        const lastTime = formatChatDateTime(lastMessage.created_at_iso || lastMessage.created_at || '');
        const lastFromDriver = (lastMessage.sender_role || '') === 'driver';
        const activeClass = driverChatsState.selectedKey === key ? ' active' : '';
        const incomingClass = lastFromDriver ? ' incoming' : '';
        const previewHtml = lastText ? `<div class="driver-chat-thread-preview">${escapeDriverHtml(lastText)}</div>` : '';
        const timeHtml = lastTime ? `<div class="driver-chat-thread-time">${escapeDriverHtml(lastTime)}</div>` : '';
        const badgeHtml = lastFromDriver
            ? '<span class="driver-chat-thread-badge">Новый ответ</span>'
            : '';
        const titleHtml = `<span>${escapeDriverHtml(driverName)}</span>${badgeHtml}`;
        return `
            <div class="driver-chat-thread${activeClass}${incomingClass}" data-key="${escapeDriverHtml(key)}">
                <div class="driver-chat-thread-title">${titleHtml}</div>
                <div class="driver-chat-thread-meta">${escapeDriverHtml(scheduleInfo || 'Без деталей')}</div>
                ${previewHtml}
                ${timeHtml}
            </div>
        `;
    }).join('');
    container.querySelectorAll('.driver-chat-thread').forEach(item => {
        item.addEventListener('click', () => {
            const key = item.dataset.key;
            if (key) {
                selectDriverChatThread(key);
            }
        });
    });
}

function renderDriverChatConversation() {
    const container = document.getElementById('driverChatConversation');
    if (!container) {
        return;
    }
    if (driverChatsState.messagesLoading) {
        container.innerHTML = '<div class="driver-chat-loading">Загрузка переписки…</div>';
        return;
    }
    if (driverChatsState.messageError) {
        container.innerHTML = `<div class="driver-chat-error">${escapeDriverHtml(driverChatsState.messageError)}</div>`;
        return;
    }
    const conversation = driverChatsState.conversation;
    if (!conversation) {
        container.innerHTML = '<div class="driver-chat-empty">Выберите чат слева, чтобы просмотреть переписку.</div>';
        return;
    }
    const { driver = {}, schedule = {}, messages = [] } = conversation;
    const driverName = driver.fio || 'Без имени';
    const driverPhone = driver.phone || '';
    const carInfo = [driver.car_brand, driver.car_number].filter(Boolean).join(' · ');
    const scheduleParts = [];
    if (schedule.id) {
        scheduleParts.push(`Рейс №${schedule.id}`);
    }
    if (schedule.date) {
        scheduleParts.push(formatChatDate(schedule.date));
    }
    if (schedule.marketplace) {
        scheduleParts.push(schedule.marketplace);
    }
    if (schedule.warehouses) {
        scheduleParts.push(schedule.warehouses);
    }
    if (schedule.status) {
        scheduleParts.push(`Статус: ${schedule.status}`);
    }
    const scheduleInfo = scheduleParts.filter(Boolean).join(' · ');
    const disabled = driverChatsState.sending ? 'disabled' : '';
    const errorHtml = driverChatsState.messageError
        ? `<div class="driver-chat-error">${escapeDriverHtml(driverChatsState.messageError)}</div>`
        : '';
    const messagesHtml = messages.length
        ? messages.map((message) => {
            const roleClass = message.sender_role === 'driver' ? 'driver' : 'admin';
            const text = escapeDriverHtml(message.message || '');
            const time = formatChatDateTime(message.created_at_iso || message.created_at || '');
            const metaHtml = time ? `<div class="meta">${escapeDriverHtml(time)}</div>` : '';
            return `<div class="driver-chat-message ${roleClass}"><div class="text">${text}</div>${metaHtml}</div>`;
        }).join('')
        : '<div class="driver-chat-empty">Сообщений ещё нет.</div>';

    container.innerHTML = `
        <header class="driver-chat-conversation-header">
            <div class="driver-chat-contact">
                <h3>${escapeDriverHtml(driverName)}</h3>
                ${driverPhone ? `<a href="tel:${escapeDriverHtml(driverPhone)}">${escapeDriverHtml(driverPhone)}</a>` : ''}
                ${carInfo ? `<div class="driver-chat-contact-car">${escapeDriverHtml(carInfo)}</div>` : ''}
            </div>
            <div class="driver-chat-conversation-meta">${escapeDriverHtml(scheduleInfo)}</div>
        </header>
        <div class="driver-chat-conversation-body" id="driverChatMessages">${messagesHtml}</div>
        <form class="driver-chat-form" id="driverChatReplyForm">
            <textarea name="message" placeholder="Введите ответ водителю" rows="3" ${disabled}></textarea>
            <div class="driver-chat-form-actions">
                <button type="submit" ${disabled}>Отправить</button>
            </div>
            ${errorHtml}
        </form>
    `;

    const messagesContainer = container.querySelector('#driverChatMessages');
    if (messagesContainer) {
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
    }

    const form = container.querySelector('#driverChatReplyForm');
    if (form) {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            await submitDriverChatMessage(form);
        });
    }
}

async function selectDriverChatThread(key) {
    if (!key || key === driverChatsState.selectedKey) {
        return;
    }
    driverChatsState.selectedKey = key;
    driverChatsState.messageError = '';
    driverChatsState.conversation = null;
    driverChatsState.messagesLoading = true;
    renderDriverChatThreadList();
    renderDriverChatConversation();

    const [chatIdRaw, scheduleIdRaw] = key.split(':');
    const chatId = Number(chatIdRaw);
    const scheduleId = Number(scheduleIdRaw);
    if (!Number.isInteger(chatId) || !Number.isInteger(scheduleId)) {
        driverChatsState.messagesLoading = false;
        driverChatsState.messageError = 'Некорректный идентификатор чата.';
        renderDriverChatConversation();
        return;
    }

    try {
        const response = await fetch(`${DRIVER_CHAT_THREADS_API}?chat_id=${chatId}&schedule_id=${scheduleId}`, {
            headers: {
                'Accept': 'application/json'
            }
        });
        if (!response.ok) {
            throw new Error(`Ошибка ${response.status}`);
        }
        const data = await response.json();
        if (data.success === false) {
            throw new Error(data.message || 'Не удалось загрузить переписку.');
        }
        driverChatsState.conversation = {
            chat_id: data.chat_id || chatId,
            schedule_id: data.schedule_id || scheduleId,
            driver: data.driver || {},
            schedule: data.schedule || {},
            messages: Array.isArray(data.messages) ? data.messages : []
        };
        driverChatsState.messageError = '';
    } catch (error) {
        driverChatsState.conversation = null;
        driverChatsState.messageError = error.message;
    } finally {
        driverChatsState.messagesLoading = false;
        renderDriverChatConversation();
    }
}

async function submitDriverChatMessage(form) {
    if (!driverChatsState.conversation) {
        return;
    }
    const textarea = form.querySelector('textarea[name="message"]');
    if (!textarea) {
        return;
    }
    const text = textarea.value.trim();
    if (!text) {
        driverChatsState.messageError = 'Введите текст сообщения.';
        renderDriverChatConversation();
        return;
    }

    driverChatsState.sending = true;
    driverChatsState.messageError = '';
    renderDriverChatConversation();

    const chatId = driverChatsState.conversation.chat_id;
    const scheduleId = driverChatsState.conversation.schedule_id;

    try {
        const response = await fetch(DRIVER_CHAT_THREADS_API, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                chat_id: chatId,
                schedule_id: scheduleId,
                message: text
            })
        });
        const data = await response.json();
        if (!response.ok || data.success === false) {
            const message = data?.message || `Ошибка ${response.status}`;
            throw new Error(message);
        }
        driverChatsState.conversation = {
            chat_id: chatId,
            schedule_id: scheduleId,
            driver: data.driver || driverChatsState.conversation.driver,
            schedule: data.schedule || driverChatsState.conversation.schedule,
            messages: Array.isArray(data.messages) ? data.messages : []
        };
        driverChatsState.messageError = '';
        textarea.value = '';
        await fetchDriverChatThreads();
        renderDriverChatThreadList();
    } catch (error) {
        driverChatsState.messageError = error.message;
    } finally {
        driverChatsState.sending = false;
        renderDriverChatConversation();
        if (!driverChatsState.messageError) {
            const updatedTextarea = document.querySelector('#driverChatReplyForm textarea[name="message"]');
            if (updatedTextarea) {
                updatedTextarea.focus();
            }
        }
    }
}

function ensureDriverStyles() {
    let style = document.getElementById('driversStyles');
    if (!style) {
        style = document.createElement('style');
        style.id = 'driversStyles';
        document.head.appendChild(style);
    }

    style.textContent = `
        .drivers-section { padding: 24px; display: flex; flex-direction: column; gap: 20px; }
        .drivers-tabs { display: inline-flex; gap: 12px; background: rgba(17, 24, 39, 0.04); padding: 6px; border-radius: 999px; align-self: flex-start; }
        .drivers-tab { border: none; background: transparent; padding: 8px 18px; border-radius: 999px; font-weight: 600; cursor: pointer; color: #4b5563; }
        .drivers-tab.active { background: var(--primary-soft, rgba(37, 99, 235, 0.12)); color: var(--primary, #2563eb); }
        .drivers-tab-panel { display: none; flex-direction: column; gap: 20px; }
        .drivers-tab-panel.active { display: flex; }
        .driver-chat-layout { display: grid; gap: 20px; grid-template-columns: minmax(240px, 320px) 1fr; align-items: stretch; }
        .driver-chat-sidebar { border: 1px solid #e5e7eb; border-radius: 12px; background: #fff; display: flex; flex-direction: column; min-height: 420px; }
        .driver-chat-sidebar-header { padding: 16px 18px; border-bottom: 1px solid #e5e7eb; }
        .driver-chat-sidebar-header h3 { margin: 0; font-size: 1rem; }
        .driver-chat-thread-list { flex: 1; overflow-y: auto; display: flex; flex-direction: column; }
        .driver-chat-thread { padding: 14px 16px; border-bottom: 1px solid #e5e7eb; cursor: pointer; display: grid; gap: 4px; transition: background 0.2s ease, border-color 0.2s ease; background: #fff; border-left: 4px solid transparent; }
        .driver-chat-thread:hover { background: rgba(37, 99, 235, 0.08); }
        .driver-chat-thread.active { background: rgba(37, 99, 235, 0.16); }
        .driver-chat-thread.incoming { border-left-color: var(--primary, #2563eb); background: rgba(37, 99, 235, 0.08); }
        .driver-chat-thread.active.incoming { background: rgba(37, 99, 235, 0.2); }
        .driver-chat-thread-title { font-weight: 600; color: #111827; display: flex; align-items: center; gap: 6px; }
        .driver-chat-thread-meta { font-size: 0.85rem; color: #6b7280; }
        .driver-chat-thread-preview { font-size: 0.85rem; color: #4b5563; }
        .driver-chat-thread-time { font-size: 0.75rem; color: #6b7280; justify-self: flex-end; }
        .driver-chat-thread-badge { display: inline-flex; align-items: center; gap: 4px; background: rgba(16, 185, 129, 0.18); color: #047857; border-radius: 999px; padding: 2px 8px; font-size: 0.7rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; }
        .driver-chat-loading, .driver-chat-empty, .driver-chat-error { padding: 20px; text-align: center; color: #6b7280; }
        .driver-chat-error { color: #b91c1c; }
        .driver-chat-conversation { border: 1px solid #e5e7eb; border-radius: 12px; background: #fff; display: flex; flex-direction: column; min-height: 420px; }
        .driver-chat-conversation-header { padding: 18px 20px; border-bottom: 1px solid #e5e7eb; display: flex; flex-direction: column; gap: 6px; }
        .driver-chat-contact h3 { margin: 0; font-size: 1.1rem; }
        .driver-chat-contact a { color: var(--primary, #2563eb); text-decoration: none; font-weight: 600; }
        .driver-chat-contact-car { font-size: 0.85rem; color: #6b7280; }
        .driver-chat-conversation-meta { font-size: 0.85rem; color: #6b7280; }
        .driver-chat-conversation-body { flex: 1; padding: 20px; overflow-y: auto; display: flex; flex-direction: column; gap: 12px; }
        .driver-chat-message { max-width: 70%; padding: 12px 16px; border-radius: 14px; background: #f1f5f9; display: flex; flex-direction: column; gap: 6px; }
        .driver-chat-message.driver { align-self: flex-start; background: rgba(37, 99, 235, 0.15); }
        .driver-chat-message.admin { align-self: flex-end; background: rgba(16, 185, 129, 0.18); }
        .driver-chat-message .text { white-space: pre-wrap; word-break: break-word; }
        .driver-chat-message .meta { font-size: 0.75rem; color: #6b7280; align-self: flex-end; }
        .driver-chat-form { border-top: 1px solid #e5e7eb; padding: 16px 20px; display: flex; flex-direction: column; gap: 12px; }
        .driver-chat-form textarea { resize: vertical; min-height: 100px; border: 1px solid #d1d5db; border-radius: 10px; padding: 10px 12px; font-size: 0.95rem; }
        .driver-chat-form-actions { display: flex; justify-content: flex-end; }
        .driver-chat-form button { background: var(--primary, #2563eb); color: #fff; border: none; border-radius: 8px; padding: 10px 18px; cursor: pointer; font-weight: 600; }
        .driver-chat-form button:disabled { opacity: 0.6; cursor: not-allowed; }
        .drivers-subtitle { color: #6b7280; margin: 0; }
        .drivers-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; }
        .drivers-actions { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .drivers-search { min-width: 240px; padding: 8px 12px; border-radius: 6px; border: 1px solid #d0d7de; }
        .drivers-add { background: var(--primary, #2f80ed); color: #fff; border: none; padding: 8px 16px; border-radius: 6px; cursor: pointer; display: flex; align-items: center; gap: 8px; }
        .drivers-add:hover { background: #1c64d1; }
        .drivers-table { width: 100%; border-collapse: collapse; }
        .drivers-table th, .drivers-table td { padding: 12px 16px; border-bottom: 1px solid #e1e4e8; vertical-align: top; }
        .drivers-table th { text-align: left; font-weight: 600; background: #f6f8fa; }
        .drivers-routes-cell { min-width: 220px; }
        .drivers-route-cards { display: flex; flex-direction: column; gap: 6px; }
        .drivers-route-card { display: inline-flex; flex-wrap: wrap; gap: 6px; align-items: baseline; font-size: 0.9rem; line-height: 1.4; color: #111827; padding: 2px 0; white-space: normal; word-break: break-word; max-width: 100%; }
        .drivers-route-empty { color: #9ca3af; font-style: italic; font-size: 0.9rem; padding: 2px 0; }
        .drivers-actions-cell { white-space: nowrap; }
        .drivers-delete { display: inline-flex; align-items: center; gap: 6px; background: #fee2e2; color: #b91c1c; border: none; padding: 6px 12px; border-radius: 6px; cursor: pointer; font-weight: 600; transition: background 0.2s ease, color 0.2s ease; }
        .drivers-delete:hover { background: #fecaca; color: #991b1b; }
        .drivers-delete:disabled { opacity: 0.6; cursor: not-allowed; }
        .drivers-empty { color: #6b7280; }
        .drivers-tag { display: inline-flex; align-items: center; gap: 6px; background: #eef2ff; border-radius: 999px; padding: 4px 10px; font-size: 0.85rem; margin-bottom: 4px; }
        .drivers-status { font-weight: 600; margin-bottom: 4px; }
        .drivers-status-full { color: #047857; }
        .drivers-status-partial { color: #d97706; }
        .drivers-status-empty { color: #9ca3af; }
        .drivers-missing { font-size: 0.85rem; color: #ef4444; }
        .drivers-pagination { display: flex; gap: 8px; align-items: center; }
        .drivers-page { padding: 6px 12px; border-radius: 4px; border: 1px solid #d1d5db; background: #fff; cursor: pointer; }
        .drivers-page.active { background: #111827; color: #fff; border-color: #111827; }
        .driver-routes-panel { display: flex; flex-direction: column; gap: 20px; }
        .driver-routes-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
        .driver-routes-header h2 { margin: 0; }
        .driver-routes-status { color: #6b7280; font-size: 0.9rem; }
        .driver-routes-filters { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; }
        .driver-routes-filter { display: flex; flex-direction: column; gap: 6px; min-width: 180px; }
        .driver-routes-filter input,
        .driver-routes-filter select { border: 1px solid #d1d5db; border-radius: 8px; padding: 8px 12px; font-size: 0.95rem; }
        .driver-routes-filter-search { flex: 1 1 220px; }
        .driver-routes-refresh { align-self: flex-start; background: var(--primary, #2563eb); color: #fff; border: none; border-radius: 8px; padding: 8px 16px; font-weight: 600; cursor: pointer; }
        .driver-routes-refresh:disabled { opacity: 0.6; cursor: not-allowed; }
        .driver-routes-list { display: flex; flex-direction: column; gap: 16px; }
        .driver-route-card { border: 1px solid #e5e7eb; border-radius: 12px; background: #fff; display: flex; flex-direction: column; overflow: hidden; }
        .driver-route-card-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid #e5e7eb; background: #f9fafb; }
        .driver-route-card-main { display: flex; flex-direction: column; gap: 6px; flex: 1 1 auto; min-width: 0; }
        .driver-route-card-heading { display: inline-flex; align-items: center; flex-wrap: wrap; gap: 12px; min-width: 0; }
        .driver-route-card-heading h3 { margin: 0; font-size: 1.05rem; }
        .driver-route-card-overview { display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; row-gap: 4px; }
        .driver-route-card-summary { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 6px; color: #4b5563; font-size: 0.85rem; line-height: 1.35; }
        .driver-route-card-stats { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 6px; color: #374151; font-size: 0.85rem; line-height: 1.35; }
        .driver-route-card-summary + .driver-route-card-stats::before { content: '•'; color: #d1d5db; margin: 0 6px; }
        .driver-route-summary-item { display: inline-flex; align-items: center; gap: 4px; }
        .driver-route-summary-item i { font-size: 0.8rem; color: #9ca3af; }
        .driver-route-summary-separator { color: #d1d5db; font-size: 0.75rem; }
        .driver-route-status { display: inline-flex; align-items: center; gap: 4px; background: rgba(37, 99, 235, 0.12); color: var(--primary, #2563eb); padding: 2px 8px; border-radius: 999px; font-weight: 600; font-size: 0.78rem; }
        .driver-route-card-driver { display: inline-flex; align-items: center; justify-content: flex-end; gap: 12px; min-width: 220px; flex-wrap: nowrap; }
        .driver-route-driver-info { display: flex; flex-direction: column; gap: 4px; text-align: right; }
        .driver-route-driver-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: 8px; flex-wrap: wrap; }
        .driver-route-driver-actions button { flex: 0 0 auto; }
        .driver-route-driver-name { font-weight: 600; }
        .driver-route-driver-phone { color: var(--primary, #2563eb); text-decoration: none; font-weight: 600; }
        .driver-route-driver-car { color: #6b7280; font-size: 0.88rem; }
        .driver-route-card-body { display: flex; flex-direction: column; gap: 14px; padding: 16px 18px; }
        .driver-route-total-value { font-weight: 700; }
        .driver-route-schedule-count { font-weight: 500; color: #4b5563; }
        .driver-route-last-updated { font-weight: 500; color: #6b7280; }
        .driver-route-warehouses { overflow-x: auto; }
        .driver-route-warehouses-table { width: 100%; border-collapse: collapse; }
        .driver-route-warehouses-table th,
        .driver-route-warehouses-table td { border-bottom: 1px solid #e5e7eb; padding: 10px 12px; vertical-align: top; text-align: left; }
        .driver-route-warehouses-table th { background: #f3f4f6; font-weight: 600; }
        .driver-route-warehouse-select-header { width: 70px; text-align: center; }
        .driver-route-warehouse-select { width: 70px; text-align: center; vertical-align: middle; }
        .driver-route-warehouse-checkbox-label { display: inline-flex; align-items: center; justify-content: center; width: 100%; }
        .driver-route-warehouse-checkbox { width: 18px; height: 18px; }
        .driver-route-warehouse-checkbox-visual { display: none; }
        .driver-route-warehouse-input input { width: 120px; max-width: 100%; border: 1px solid #d1d5db; border-radius: 6px; padding: 6px 10px; }
        .driver-route-warehouse-meta { margin-top: 4px; color: #6b7280; font-size: 0.8rem; }
        .driver-route-warehouse-current { color: #111827; font-weight: 600; }
        .driver-route-detach-actions { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        .driver-route-detach-summary { font-size: 0.95rem; color: #1f2937; }
        .driver-route-detach-mode-wrapper { display: flex; align-items: center; gap: 8px; }
        .driver-route-detach-mode-label { font-size: 0.9rem; color: #4b5563; }
        .driver-route-detach-mode { border: 1px solid #d1d5db; border-radius: 8px; padding: 6px 10px; font-size: 0.95rem; min-width: 220px; }
        .driver-route-detach-mode:disabled { background: #f9fafb; color: #9ca3af; cursor: not-allowed; }
        .driver-route-detach-selected.driver-routes-muted { color: #6b7280; }
        .driver-route-detach { border: none; border-radius: 8px; padding: 8px 16px; font-weight: 600; background: #111827; color: #fff; cursor: pointer; transition: background 0.2s ease, color 0.2s ease; }
        .driver-route-detach:hover:not(:disabled) { background: #1f2937; }
        .driver-route-detach:disabled { opacity: 0.6; cursor: not-allowed; }
        .driver-route-detach-error { color: #b91c1c; font-size: 0.9rem; }
        .driver-route-actions { display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap; }
        .driver-route-save, .driver-route-reset { border: none; border-radius: 8px; padding: 8px 16px; font-weight: 600; cursor: pointer; transition: background 0.2s ease, color 0.2s ease; }
        .driver-route-save { background: var(--primary, #2563eb); color: #fff; }
        .driver-route-save:hover:not(:disabled) { background: #1d4ed8; }
        .driver-route-save:disabled { opacity: 0.6; cursor: not-allowed; }
        .driver-route-reset { background: #e5e7eb; color: #1f2937; }
        .driver-route-reset:hover:not(:disabled) { background: #d1d5db; }
        .driver-route-reset:disabled { opacity: 0.6; cursor: not-allowed; }
        .driver-route-validation { color: #b91c1c; font-size: 0.9rem; }
        .driver-routes-loading, .driver-routes-error, .driver-routes-empty { padding: 24px; text-align: center; border: 1px dashed #d1d5db; border-radius: 12px; background: #f9fafb; color: #4b5563; }
        .driver-routes-error { color: #b91c1c; border-color: #fca5a5; background: #fef2f2; }
        .driver-routes-muted { color: #9ca3af; font-size: 0.9rem; }
        .driver-route-card.driver-route-card-dirty { border-color: rgba(37, 99, 235, 0.45); box-shadow: 0 0 0 1px rgba(37, 99, 235, 0.18); }
        .drivers-error { color: #ef4444; }
        .drivers-retry { align-self: flex-start; background: var(--primary, #2f80ed); color: #fff; border: none; border-radius: 6px; padding: 8px 16px; cursor: pointer; }
        .departures-panel { display: flex; flex-direction: column; gap: 20px; padding-bottom: 110px; }
        .departures-filters { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; }
        .departures-filter { display: flex; flex-direction: column; gap: 6px; min-width: 180px; }
        .departures-select, .departures-date { padding: 8px 12px; border-radius: 6px; border: 1px solid #d1d5db; background: #fff; }
        .departures-select:disabled, .departures-date:disabled { background: #f3f4f6; cursor: not-allowed; }
        .departures-refresh { padding: 10px 18px; border-radius: 6px; border: 1px solid #d1d5db; background: #fff; cursor: pointer; font-weight: 600; }
        .departures-refresh:disabled { opacity: 0.6; cursor: not-allowed; }
        .departures-loading, .departures-error, .departures-empty { padding: 16px; border-radius: 8px; background: #f9fafb; border: 1px solid #e5e7eb; }
        .departures-error { color: #b91c1c; background: #fef2f2; border-color: #fecaca; }
        .departures-table-wrapper { border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
        .departures-table { width: 100%; border-collapse: collapse; }
        .departures-table th, .departures-table td { padding: 12px 16px; border-bottom: 1px solid #e5e7eb; }
        .departures-table th { background: #f9fafb; text-align: left; font-weight: 600; }
        .departures-table tbody tr:hover { background: rgba(37, 99, 235, 0.05); }
        .departures-gate { font-weight: 600; color: #111827; white-space: nowrap; }
        .departures-gate-empty { color: #9ca3af; font-weight: 500; }
        .departures-comment { display: flex; flex-direction: column; gap: 4px; }
        .departures-comment-text { color: #111827; white-space: pre-line; }
        .departures-comment-time { font-size: 0.8rem; color: #6b7280; }
        .departures-comment-empty { color: #9ca3af; }
        .departures-actions { display: flex; flex-wrap: wrap; gap: 16px; align-items: center; justify-content: space-between; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px 20px; background: #f9fafb; }
        .departures-actions-inline { position: relative; z-index: 1; }
        .departures-actions-sticky { position: sticky; bottom: 16px; z-index: 20; box-shadow: 0 8px 20px rgba(17, 24, 39, 0.08); border-color: #dbeafe; background: rgba(249, 250, 251, 0.98); backdrop-filter: blur(4px); }
        .departures-actions-sticky .departures-action-buttons button { box-shadow: 0 4px 12px rgba(37, 99, 235, 0.18); }
        .departures-action-buttons { display: flex; gap: 12px; }
        .departures-driver-select, .departures-assign { border: none; border-radius: 8px; padding: 10px 18px; cursor: pointer; font-weight: 600; }
        .departures-driver-select { background: #fff; border: 1px solid #d1d5db; }
        .departures-driver-select:disabled { opacity: 0.6; cursor: not-allowed; }
        .departures-assign { background: var(--primary, #2563eb); color: #fff; }
        .departures-assign:disabled { background: #9ca3af; cursor: not-allowed; }
        .departures-selection { font-weight: 600; color: #374151; }
        .departures-driver-info { display: flex; flex-direction: column; gap: 4px; min-width: 200px; }
        .departures-driver-label { font-size: 0.85rem; color: #6b7280; }
        .departures-driver-summary { font-size: 0.95rem; display: flex; flex-direction: column; gap: 2px; }
        .departures-driver-summary strong { font-weight: 700; color: #111827; }
        .departures-driver-contact { font-size: 0.85rem; color: #4b5563; }
        .departures-driver-empty { color: #9ca3af; font-style: italic; }
        @media (max-width: 960px) {
            .departures-panel { padding-bottom: 140px; }
            .departures-actions { flex-direction: column; align-items: stretch; gap: 12px; }
            .departures-action-buttons { width: 100%; justify-content: flex-start; }
            .departures-action-buttons button { width: 100%; }
            .departures-driver-info, .departures-selection { width: 100%; }
        }
        .driver-picker-overlay { position: fixed; inset: 0; background: rgba(17, 24, 39, 0.55); display: flex; align-items: center; justify-content: center; z-index: 4000; animation: driversFadeIn 0.15s ease; }
        .driver-picker-modal { background: #fff; border-radius: 12px; width: min(520px, 92vw); max-height: 90vh; overflow: hidden; display: flex; flex-direction: column; padding: 20px; box-shadow: 0 20px 45px rgba(15, 23, 42, 0.25); position: relative; gap: 16px; }
        .driver-picker-close { position: absolute; top: 12px; right: 12px; border: none; background: transparent; font-size: 1.4rem; cursor: pointer; color: #6b7280; }
        .driver-picker-search { width: 100%; padding: 8px 12px; border: 1px solid #d1d5db; border-radius: 8px; }
        .driver-picker-status { font-size: 0.9rem; color: #6b7280; }
        .driver-picker-error { color: #b91c1c; }
        .driver-picker-list { display: flex; flex-direction: column; gap: 8px; overflow-y: auto; padding-right: 4px; }
        .driver-picker-item { display: flex; flex-direction: column; align-items: flex-start; gap: 4px; border: 1px solid #d1d5db; border-radius: 10px; padding: 10px 12px; background: #fff; cursor: pointer; text-align: left; }
        .driver-picker-item.active { border-color: var(--primary, #2563eb); background: rgba(37, 99, 235, 0.08); }
        .driver-picker-title { font-weight: 600; color: #111827; }
        .driver-picker-subtitle { font-size: 0.85rem; color: #4b5563; }
        .driver-picker-empty { text-align: center; padding: 16px; color: #6b7280; border: 1px dashed #d1d5db; border-radius: 10px; }
        .driver-picker-actions { display: flex; justify-content: flex-end; gap: 12px; }
        .driver-picker-cancel, .driver-picker-confirm { padding: 10px 18px; border-radius: 8px; border: none; cursor: pointer; font-weight: 600; }
        .driver-picker-cancel { background: #e5e7eb; color: #111827; }
        .driver-picker-confirm { background: var(--primary, #2563eb); color: #fff; }
        .driver-picker-confirm:disabled { background: #9ca3af; cursor: not-allowed; }
        .driver-modal-overlay { position: fixed; inset: 0; background: rgba(17, 24, 39, 0.55); display: flex; align-items: center; justify-content: center; z-index: 4000; animation: driversFadeIn 0.15s ease; }
        .driver-modal { background: #fff; border-radius: 12px; width: min(520px, 92vw); max-height: 90vh; overflow-y: auto; padding: 24px; box-shadow: 0 20px 45px rgba(15, 23, 42, 0.25); position: relative; }
        .driver-modal h3 { margin-top: 0; margin-bottom: 16px; }
        .driver-close { position: absolute; top: 12px; right: 12px; border: none; background: transparent; font-size: 1.4rem; cursor: pointer; color: #6b7280; }
        .driver-form { display: flex; flex-direction: column; gap: 16px; }
        .driver-field { display: flex; flex-direction: column; gap: 6px; }
        .driver-field label { font-weight: 600; }
        .driver-field input { padding: 8px 12px; border-radius: 6px; border: 1px solid #d1d5db; }
        .driver-required::after { content: ' *'; color: #ef4444; }
        .driver-actions { display: flex; justify-content: flex-end; gap: 12px; margin-top: 12px; }
        .driver-submit { background: var(--primary, #2563eb); color: #fff; border: none; border-radius: 8px; padding: 10px 20px; cursor: pointer; }
        .driver-submit:disabled { opacity: 0.7; cursor: not-allowed; }
        .driver-cancel { border: 1px solid #d1d5db; background: #fff; border-radius: 8px; padding: 10px 20px; cursor: pointer; }
        .driver-errors { color: #ef4444; font-size: 0.9rem; }
        .driver-tip { font-size: 0.85rem; color: #6b7280; }
        .driver-report-subtitle { margin: 0 0 12px; font-size: 0.9rem; color: #4b5563; }
        .driver-report-status { margin-bottom: 8px; font-size: 0.9rem; color: #6b7280; }
        .driver-report-table-wrapper { max-height: 420px; overflow-y: auto; border: 1px solid #e5e7eb; border-radius: 8px; }
        .driver-report-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        .driver-report-table th, .driver-report-table td { padding: 8px 10px; border-bottom: 1px solid #e5e7eb; text-align: left; }
        .driver-report-table th { background: #f9fafb; font-weight: 600; position: sticky; top: 0; z-index: 1; }
        .driver-report-empty { padding: 8px 10px; font-size: 0.9rem; color: #6b7280; }
        @keyframes driversFadeIn { from { opacity: 0; } to { opacity: 1; } }
    `;
}

function openDriverReportModal(driver) {
    closeDriverReportModal();

    if (!driver || typeof driver !== 'object') {
        return;
    }

    const profile = driver.profile || {};
    const name = profile.fio || driver.name || driver.phone || driver.email || '';
    const phone = profile.phone || driver.phone || '';
    const carParts = [];
    if (profile.car_brand) carParts.push(profile.car_brand);
    if (profile.car_number) carParts.push(profile.car_number);
    const car = carParts.join(' • ');

    const subtitleParts = [];
    if (name) subtitleParts.push(escapeDriverHtml(name));
    if (phone) subtitleParts.push(escapeDriverHtml(phone));
    if (car) subtitleParts.push(escapeDriverHtml(car));
    const subtitleHtml = subtitleParts.length
        ? `<p class="driver-report-subtitle">${subtitleParts.join(' • ')}</p>`
        : '';

    const overlay = document.createElement('div');
    overlay.id = 'driverReportOverlay';
    overlay.className = 'driver-modal-overlay';
    overlay.innerHTML = `
        <div class="driver-modal driver-report-modal" role="dialog" aria-modal="true">
            <button class="driver-close" type="button" aria-label="Закрыть">&times;</button>
            <h3>Отчётность</h3>
            ${subtitleHtml}
            <div class="driver-report-body">
                <div class="driver-report-status">Загрузка отчёта...</div>
                <div class="driver-report-table"></div>
            </div>
        </div>
    `;

    document.body.appendChild(overlay);

    const closeBtn = overlay.querySelector('.driver-close');
    if (closeBtn) {
        closeBtn.addEventListener('click', closeDriverReportModal);
    }

    overlay.addEventListener('click', event => {
        if (event.target === overlay) {
            closeDriverReportModal();
        }
    });

    document.addEventListener('keydown', handleDriverReportEscape);

    const statusEl = overlay.querySelector('.driver-report-status');
    const tableContainer = overlay.querySelector('.driver-report-table');

    loadDriverReportData(driver, {
        statusEl,
        tableContainer
    });
}

function closeDriverReportModal() {
    const overlay = document.getElementById('driverReportOverlay');
    if (overlay) {
        overlay.remove();
    }
    document.removeEventListener('keydown', handleDriverReportEscape);
}

function handleDriverReportEscape(event) {
    if (event.key === 'Escape') {
        closeDriverReportModal();
    }
}

async function loadDriverReportData(driver, context) {
    const statusEl = context && context.statusEl
        ? context.statusEl
        : document.querySelector('#driverReportOverlay .driver-report-status');
    const tableContainer = context && context.tableContainer
        ? context.tableContainer
        : document.querySelector('#driverReportOverlay .driver-report-table');

    if (!statusEl || !tableContainer) {
        return;
    }

    const driverId = parsePositiveInt(driver && driver.id != null ? driver.id : null);
    if (!driverId) {
        statusEl.textContent = 'Отчётность недоступна: не найден идентификатор водителя.';
        tableContainer.innerHTML = '';
        return;
    }

    statusEl.textContent = 'Загрузка отчёта...';
    tableContainer.innerHTML = '';

    try {
        const params = new URLSearchParams({ driver_id: String(driverId) });
        const response = await fetch(`${DRIVER_REPORT_API}?${params.toString()}`, {
            headers: {
                'Accept': 'application/json'
            }
        });

        const payload = await response.json().catch(() => null);
        if (!response.ok || !payload || payload.success !== true || !Array.isArray(payload.rows)) {
            const message = payload && payload.message
                ? payload.message
                : `Не удалось загрузить отчёт (код ${response.status}).`;
            throw new Error(message);
        }

        if (!payload.rows.length) {
            statusEl.textContent = 'Нет отправлений для этого водителя.';
            tableContainer.innerHTML = '';
            return;
        }

        statusEl.textContent = '';
        renderDriverReportTable(tableContainer, payload.rows);
    } catch (error) {
        console.error('loadDriverReportData error:', error);
        statusEl.textContent = error.message || 'Не удалось загрузить отчётность.';
        if (typeof showToast === 'function') {
            showToast(error.message || 'Не удалось загрузить отчётность.', 'error');
        }
    }
}

function renderDriverReportTable(container, rows) {
    if (!container) {
        return;
    }

    const safeRows = Array.isArray(rows) ? rows : [];
    if (!safeRows.length) {
        container.innerHTML = '<div class="driver-report-empty">Нет отправлений для этого водителя.</div>';
        return;
    }

    const bodyHtml = safeRows.map(item => {
        const dateText = formatDriverDate(item.accept_date || item.date || '');
        const city = escapeDriverHtml(item.city || '-');
        const warehouse = escapeDriverHtml(item.warehouse || item.warehouses || '-');
        const rawBoxes = item.boxes != null ? Number(item.boxes) : Number(item.total_boxes);
        const boxes = Number.isFinite(rawBoxes) && rawBoxes > 0 ? rawBoxes : 0;
        const status = escapeDriverHtml(item.status || '-');
        return `
            <tr>
                <td>${escapeDriverHtml(dateText || '-')}</td>
                <td>${city}</td>
                <td>${warehouse}</td>
                <td>${boxes}</td>
                <td>${status}</td>
            </tr>
        `;
    }).join('');

    const tableHtml = `
        <div class="driver-report-table-wrapper">
            <table class="driver-report-table">
                <thead>
                    <tr>
                        <th>Дата</th>
                        <th>Город</th>
                        <th>Склад</th>
                        <th>Короба, шт</th>
                        <th>Статус</th>
                    </tr>
                </thead>
                <tbody>
                    ${bodyHtml}
                </tbody>
            </table>
        </div>
    `;

    container.innerHTML = tableHtml;
}

function openDriverModal() {
    closeDriverModal();

    const overlay = document.createElement('div');
    overlay.id = 'driverModalOverlay';
    overlay.className = 'driver-modal-overlay';
    overlay.innerHTML = `
        <div class="driver-modal" role="dialog" aria-modal="true">
            <button class="driver-close" type="button" aria-label="Закрыть">&times;</button>
            <h3>Создание водителя</h3>
            <form class="driver-form" id="driverForm">
                <div class="driver-field driver-required" data-field="phone">
                    <label for="driverPhone">Телефон</label>
                    <input id="driverPhone" name="phone" type="tel" placeholder="+7 (___) ___-__-__" autocomplete="tel" required>
                    <p class="driver-tip">Допускаются цифры, пробелы и символ "+". Минимум 10 цифр.</p>
                </div>
                <div class="driver-field driver-required" data-field="password">
                    <label for="driverPassword">Пароль</label>
                    <input id="driverPassword" name="password" type="password" minlength="6" autocomplete="new-password" required>
                    <p class="driver-tip">Минимум 6 символов, рекомендуется комбинировать цифры и буквы.</p>
                </div>
                <div class="driver-field" data-field="email">
                    <label for="driverEmail">Email</label>
                    <input id="driverEmail" name="email" type="email" placeholder="name@example.com" autocomplete="email">
                    <p class="driver-tip">Email можно пропустить — аккаунт активируется сразу без подтверждения.</p>
                </div>
                <p class="driver-tip">Поля профиля можно заполнить сейчас или позже. Если указать ФИО и данные автомобиля, профиль будет сохранён сразу.</p>
                <div class="driver-field driver-optional" data-field="fio">
                    <label for="driverFio">ФИО</label>
                    <input id="driverFio" name="fio" type="text" placeholder="Фамилия Имя Отчество">
                </div>
                <div class="driver-field driver-optional" data-field="car_number">
                    <label for="driverCarNumber">Номер автомобиля</label>
                    <input id="driverCarNumber" name="car_number" type="text" placeholder="А000АА 00">
                </div>
                <div class="driver-field driver-optional" data-field="car_brand">
                    <label for="driverCarBrand">Марка автомобиля</label>
                    <input id="driverCarBrand" name="car_brand" type="text" placeholder="Марка и модель">
                </div>
                <div class="driver-errors" id="driverFormErrors"></div>
                <div class="driver-actions">
                    <button type="button" class="driver-cancel" id="driverCancelBtn">Отмена</button>
                    <button type="submit" class="driver-submit">Создать</button>
                </div>
            </form>
        </div>
    `;

    document.body.appendChild(overlay);

    overlay.addEventListener('click', event => {
        if (event.target === overlay) {
            closeDriverModal();
        }
    });

    const closeBtn = overlay.querySelector('.driver-close');
    if (closeBtn) {
        closeBtn.addEventListener('click', closeDriverModal);
    }

    const cancelBtn = overlay.querySelector('#driverCancelBtn');
    if (cancelBtn) {
        cancelBtn.addEventListener('click', closeDriverModal);
    }

    const form = overlay.querySelector('#driverForm');
    if (form) {
        form.addEventListener('submit', event => {
            event.preventDefault();
            submitDriverForm(form);
        });
    }

    document.addEventListener('keydown', handleDriverEscape);
}

function closeDriverModal() {
    const overlay = document.getElementById('driverModalOverlay');
    if (overlay) {
        overlay.remove();
        document.removeEventListener('keydown', handleDriverEscape);
    }
}

function handleDriverEscape(event) {
    if (event.key === 'Escape') {
        closeDriverModal();
    }
}

function submitDriverForm(form) {
    const errorsBox = form.querySelector('#driverFormErrors');
    if (errorsBox) {
        errorsBox.textContent = '';
    }

    const phone = form.elements['phone'].value.trim();
    const password = form.elements['password'].value;
    const email = form.elements['email'].value.trim();
    const fio = form.elements['fio'].value.trim();
    const carNumber = form.elements['car_number'].value.trim();
    const carBrand = form.elements['car_brand'].value.trim();

    const validationErrors = validateDriverForm({ phone, password, email });
    if (validationErrors.length) {
        if (errorsBox) {
            errorsBox.innerHTML = validationErrors.map(escapeDriverHtml).join('<br>');
        }
        return;
    }

    const submitBtn = form.querySelector('.driver-submit');
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Создание...';
    }

    const payload = {
        phone,
        password,
        email: email || undefined,
        fio: fio || undefined,
        car_number: carNumber || undefined,
        car_brand: carBrand || undefined
    };

    fetch('api/create_driver.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify(payload)
    })
        .then(async response => {
            const data = await response.json().catch(() => ({ success: false, message: 'Не удалось прочитать ответ сервера.' }));
            if (!response.ok || !data.success) {
                const message = data.message || `Ошибка создания или подтверждения водителя (код ${response.status}).`;
                throw new Error(message);
            }
            return data;
        })
        .then(data => {
            closeDriverModal();
            const profileSaved = data && typeof data.profile === 'object' && data.profile !== null;
            const successMessage = profileSaved
                ? 'Водитель создан, профиль сохранён.'
                : 'Водитель успешно создан и подтверждён.';
            if (typeof showToast === 'function') {
                showToast(successMessage, 'success');
            } else {
                alert(successMessage);
            }
            loadDrivers(true);
        })
        .catch(error => {
            console.error('createDriver error:', error);
            if (errorsBox) {
                errorsBox.textContent = error.message;
            }
            if (typeof showToast === 'function') {
                showToast(error.message, 'error');
            }
        })
        .finally(() => {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Создать';
            }
        });
}

function validateDriverForm({ phone, password, email }) {
    const errors = [];
    const digits = phone.replace(/\D+/g, '');
    if (digits.length < 10 || digits.length > 15) {
        errors.push('Укажите корректный номер телефона (минимум 10 цифр).');
    }

    if (!password || password.length < 6) {
        errors.push('Пароль должен содержать не менее 6 символов.');
    }

    if (email) {
        const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailPattern.test(email)) {
            errors.push('Укажите корректный email.');
        }
    }

    return errors;
}

window.loadDrivers = loadDrivers;
