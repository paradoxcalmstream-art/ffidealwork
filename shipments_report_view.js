(function () {
    const instances = new WeakMap();

    function createState(options = {}) {
        return {
            includeActive: options.defaultIncludeActive !== undefined ? Boolean(options.defaultIncludeActive) : true,
            showIncludeActiveCheckbox: options.showIncludeActiveCheckbox !== false,
            defaultDate: options.defaultDate || new Date().toISOString().slice(0, 10),
            groupMode: options.defaultGroupMode === 'trip' ? 'trip' : 'date',
            showGroupModeSelector: options.showGroupModeSelector !== false,
            onReloadStart: typeof options.onReloadStart === 'function' ? options.onReloadStart : null,
            onReloadEnd: typeof options.onReloadEnd === 'function' ? options.onReloadEnd : null,
            onError: typeof options.onError === 'function' ? options.onError : null,
            onIncludeActiveChange: typeof options.onIncludeActiveChange === 'function' ? options.onIncludeActiveChange : null,
            onGroupModeChange: typeof options.onGroupModeChange === 'function' ? options.onGroupModeChange : null,
            abortControllers: [],
            lastRows: [],
            tableContainer: null
        };
    }

    function renderShipmentReportView(container, options) {
        if (!(container instanceof HTMLElement)) {
            return;
        }

        destroyShipmentReportView(container);

        const state = createState(options);
        instances.set(container, state);

        const filtersMarkup = `
            <div class="driver-shipments-panel">
                <div id="shipmentReportFilters" class="driver-shipments-filters">
                    <div class="driver-shipments-filters__field">
                        <label>Маркетплейс</label>
                        <select data-role="shipment-filter-marketplace" class="styled-filter"></select>
                    </div>
                    <div class="driver-shipments-filters__field">
                        <label>Город</label>
                        <select data-role="shipment-filter-city" class="styled-filter"></select>
                    </div>
                    <div class="driver-shipments-filters__field">
                        <label>Склад</label>
                        <select data-role="shipment-filter-warehouse" class="styled-filter"></select>
                    </div>
                    ${state.showGroupModeSelector
                        ? `<div class="driver-shipments-filters__field">
                                <label>Группировка</label>
                                <select data-role="shipment-group-mode" class="styled-filter">
                                    <option value="date">По дате</option>
                                    <option value="trip">По рейсам</option>
                                </select>
                           </div>`
                        : ''
                    }
                    <div class="driver-shipments-filters__field driver-shipments-filters__field--date">
                        <label>Дата</label>
                        <input type="date" data-role="shipment-filter-date" class="styled-filter">
                        ${state.showIncludeActiveCheckbox
                            ? `<label class="driver-shipments-filters__checkbox">
                                    <input type="checkbox" data-role="shipment-include-active">
                                    <span>Показать выехавшие (≤4 дней)</span>
                               </label>`
                            : ''
                        }
                    </div>
                    <div class="driver-shipments-filters__actions">
                        <button data-role="shipment-apply" class="primary driver-shipments-filters__button">Применить</button>
                    </div>
                </div>
                <div class="driver-shipments-divider" aria-hidden="true"></div>
                <div data-role="shipment-table"></div>
            </div>
        `;

        container.innerHTML = filtersMarkup;

        state.tableContainer = container.querySelector('[data-role="shipment-table"]');


        const dateInput = container.querySelector('[data-role="shipment-filter-date"]');
        if (dateInput) {
            dateInput.value = state.defaultDate;
            dateInput.removeAttribute('min');
        }

        const groupModeSelect = container.querySelector('[data-role="shipment-group-mode"]');
        if (groupModeSelect) {
            groupModeSelect.value = state.groupMode;
            groupModeSelect.addEventListener('change', () => {
                const newMode = groupModeSelect.value === 'trip' ? 'trip' : 'date';
                if (newMode === state.groupMode) {
                    return;
                }
                state.groupMode = newMode;
                if (state.onGroupModeChange) {
                    state.onGroupModeChange(state.groupMode);
                }
                if (state.tableContainer) {
                    renderShipmentsTable(state.tableContainer, state.lastRows, state);
                }
            });
            if (state.onGroupModeChange) {
                state.onGroupModeChange(state.groupMode);
            }
        }


        const includeActiveCheckbox = container.querySelector('[data-role="shipment-include-active"]');
        if (includeActiveCheckbox) {
            includeActiveCheckbox.checked = state.includeActive;
            includeActiveCheckbox.addEventListener('change', () => {
                state.includeActive = includeActiveCheckbox.checked;
                if (state.onIncludeActiveChange) {
                    state.onIncludeActiveChange(state.includeActive);
                }
            });
            if (state.onIncludeActiveChange) {
                state.onIncludeActiveChange(state.includeActive);
            }
        }

        const applyBtn = container.querySelector('[data-role="shipment-apply"]');
        if (applyBtn) {
            applyBtn.addEventListener('click', () => reloadShipmentReportView(container));
        }

        loadFilterOptions(container, state);
        reloadShipmentReportView(container);
    }

    function loadFilterOptions(container, state) {
        fetchOptions('filter_options.php?action=marketplaces', state)
            .then(data => {
                const select = container.querySelector('[data-role="shipment-filter-marketplace"]');
                if (select) {
                    const marketplaces = Array.isArray(data?.marketplaces) ? data.marketplaces : [];
                    select.innerHTML = `<option value="">Все</option>` + marketplaces.map(mp => `<option value="${mp}">${mp}</option>`).join('');
                }
            })
            .catch(() => {});

        fetchOptions('filter_options.php?action=all_cities', state)
            .then(data => {
                const select = container.querySelector('[data-role="shipment-filter-city"]');
                if (select) {
                    const cities = Array.isArray(data?.cities) ? data.cities : [];
                    select.innerHTML = `<option value="">Все</option>` + cities.map(city => `<option value="${city}">${city}</option>`).join('');
                }
            })
            .catch(() => {});

        fetchOptions('filter_options.php?action=all_warehouses', state)
            .then(data => {
                const select = container.querySelector('[data-role="shipment-filter-warehouse"]');
                if (select) {
                    const warehouses = Array.isArray(data?.warehouses) ? data.warehouses : [];
                    select.innerHTML = `<option value="">Все</option>` + warehouses.map(w => `<option value="${w}">${w}</option>`).join('');
                }
            })
            .catch(() => {});
    }

    function fetchOptions(url, state) {
        const controller = new AbortController();
        state.abortControllers.push(controller);
        return fetch(url, { signal: controller.signal })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Ошибка загрузки справочника');
                }
                return response.json();
            })
            .finally(() => {
                state.abortControllers = state.abortControllers.filter(ctrl => ctrl !== controller);
            });
    }

    function reloadShipmentReportView(container) {
        const state = instances.get(container);
        if (!state) {
            return;
        }

        state.lastRows = [];

        const marketplace = container.querySelector('[data-role="shipment-filter-marketplace"]')?.value || '';
        const city = container.querySelector('[data-role="shipment-filter-city"]')?.value || '';
        const warehouse = container.querySelector('[data-role="shipment-filter-warehouse"]')?.value || '';
        const date = container.querySelector('[data-role="shipment-filter-date"]')?.value || '';
        const includeActiveCheckbox = container.querySelector('[data-role="shipment-include-active"]');
        const includeActive = includeActiveCheckbox ? includeActiveCheckbox.checked : state.includeActive;
        state.includeActive = includeActive;
        if (includeActiveCheckbox && state.onIncludeActiveChange) {
            state.onIncludeActiveChange(includeActive);
        }

        const params = [];
        if (marketplace) params.push(`marketplace=${encodeURIComponent(marketplace)}`);
        if (city) params.push(`city=${encodeURIComponent(city)}`);
        if (warehouse) params.push(`warehouse=${encodeURIComponent(warehouse)}`);
        if (date) params.push(`date=${encodeURIComponent(date)}`);
        if (state.showIncludeActiveCheckbox) {
            params.push(`include_active=${includeActive ? '1' : '0'}`);
        }

        let url = 'get_schedules.php';
        if (params.length) {
            url += `?${params.join('&')}`;
        }

        const tableBlock = state.tableContainer || container.querySelector('[data-role="shipment-table"]');
        state.tableContainer = tableBlock || null;
        if (tableBlock) {
            tableBlock.innerHTML = 'Загрузка…';
        }

        if (state.onReloadStart) {
            state.onReloadStart({ includeActive });
        }

        const controller = new AbortController();
        state.abortControllers.push(controller);

        fetch(url, { signal: controller.signal })
            .then(response => response.json())
            .then(data => {
                if (!Array.isArray(data)) {
                    if (tableBlock) {
                        renderEmptyShipments(tableBlock);
                    }
                    return;
                }
                data.sort((a, b) => {
                    const dateA = new Date(a.accept_deadline || a.acceptance_end || a.accept_date || 0);
                    const dateB = new Date(b.accept_deadline || b.acceptance_end || b.accept_date || 0);
                    return dateA - dateB;
                });
                state.lastRows = data.slice();
                if (tableBlock) {
                    renderShipmentsTable(tableBlock, state.lastRows, state);
                }
                if (state.onReloadEnd) {
                    state.onReloadEnd({ includeActive, rows: data });
                }
            })
            .catch(error => {
                if (error?.name === 'AbortError') {
                    return;
                }
                if (tableBlock) {
                    tableBlock.innerHTML = '<p>Ошибка загрузки данных</p>';
                }
                if (state.onError) {
                    state.onError(error);
                }
                console.error('Ошибка reloadShipmentReportView:', error);
            })
            .finally(() => {
                state.abortControllers = state.abortControllers.filter(ctrl => ctrl !== controller);
            });
    }

    function renderEmptyShipments(target) {
        if (target) {
            target.innerHTML = '<p>Нет данных для отображения</p>';
        }
    }

    function renderShipmentsTable(target, rows, state = {}) {
        if (!target) {
            return;
        }

        const today = new Date().toISOString().slice(0, 10);
        const safeRows = Array.isArray(rows) ? rows : [];
        const mode = state.groupMode === 'trip' ? 'trip' : 'date';
        const tableBody = buildShipmentsTableBody(safeRows, today, mode);

        const html = `
            <div class="driver-shipments-table-wrapper">
                <table class="driver-shipments-table">
                    <thead>
                        <tr>
                            <th class="driver-shipments-table__header driver-shipments-table__header--status" data-column="status">Статус</th>
                            <th class="driver-shipments-table__header driver-shipments-table__header--date" data-column="departure-date">Дата отправления</th>
                            <th class="driver-shipments-table__header driver-shipments-table__header--route" data-column="route">Маршрут</th>
                            <th class="driver-shipments-table__header driver-shipments-table__header--date" data-column="delivery-date">Дата сдачи</th>
                            <th class="driver-shipments-table__header driver-shipments-table__header--driver" data-column="driver">Водитель</th>
                            <th class="driver-shipments-table__header driver-shipments-table__header--phone" data-column="phone">Телефон</th>
                            <th class="driver-shipments-table__header driver-shipments-table__header--auto" data-column="auto">Авто</th>
                            <th class="driver-shipments-table__header driver-shipments-table__header--reception" data-column="reception">Приёмка</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${tableBody}
                    </tbody>
                </table>
            </div>
        `;

        target.innerHTML = html;
    }

    function buildShipmentsTableBody(rows, today, mode) {
        if (!rows.length) {
            return '<tr class="driver-shipments-table__row driver-shipments-table__row--empty"><td class="driver-shipments-table__cell driver-shipments-table__cell--empty" colspan="8">Нет отправлений по выбранным условиям</td></tr>';
        }

        if (mode === 'trip') {
            return renderShipmentsByTrip(rows, today);
        }

        return renderShipmentsByDate(rows, today);
    }

    function renderShipmentsByDate(rows, today) {
        let currentDate = '';
        const parts = [];
        for (const item of rows) {
            const acceptDate = safeDatePart(item.accept_date);
            if (acceptDate !== currentDate) {
                currentDate = acceptDate;
                parts.push(`
                    <tr class="driver-shipments-table__row driver-shipments-table__row--group driver-shipments-table__row--group-date">
                        <td class="driver-shipments-table__cell driver-shipments-table__cell--group" colspan="8">${acceptDate || '—'}</td>
                    </tr>
                `);
            }
            parts.push(renderShipmentRow(item, today));
        }
        return parts.join('');
    }

    function renderShipmentsByTrip(rows, today) {
        const groups = new Map();
        const orderedGroups = [];

        rows.forEach((item, index) => {
            const key = buildTripGroupKey(item, index);
            let group = groups.get(key);
            if (!group) {
                group = {
                    key,
                    rows: [],
                    statuses: new Set(),
                    warehouses: new Set(),
                    cities: new Set(),
                    acceptDates: new Set(),
                    deliveryDates: new Set(),
                    driverName: '',
                    driverPhone: '',
                    carNumber: '',
                    carBrand: '',
                    departureDate: extractDepartureDate(item)
                };
                groups.set(key, group);
                orderedGroups.push(group);
            }

            group.rows.push(item);
            if (item.status) {
                group.statuses.add(item.status);
            }
            if (item.city) {
                group.cities.add(item.city);
            }
            parseWarehouses(item.warehouses).forEach(value => group.warehouses.add(value));

            const acceptDate = safeDatePart(item.accept_date);
            if (acceptDate) {
                group.acceptDates.add(acceptDate);
            }
            const deliveryDate = safeDatePart(item.delivery_date);
            if (deliveryDate) {
                group.deliveryDates.add(deliveryDate);
            }

            group.driverName = pickPreferredText(group.driverName, item.driver_name);
            group.driverPhone = pickPreferredText(group.driverPhone, item.driver_phone);
            group.carNumber = pickPreferredText(group.carNumber, item.car_number);
            group.carBrand = pickPreferredText(group.carBrand, item.car_brand);

            const departureDate = extractDepartureDate(item);
            if (departureDate && (!group.departureDate || departureDate < group.departureDate)) {
                group.departureDate = departureDate;
            }
        });

        if (!orderedGroups.length) {
            return '<tr class="driver-shipments-table__row driver-shipments-table__row--empty"><td class="driver-shipments-table__cell driver-shipments-table__cell--empty" colspan="8">Нет отправлений по выбранным условиям</td></tr>';
        }

        const rowsHtml = [];
        orderedGroups.forEach(group => {
            group.rows.sort(compareShipmentsByDate);

            const statuses = Array.from(group.statuses).sort(localeComparator);
            const warehouses = Array.from(group.warehouses).sort(localeComparator);
            const cities = Array.from(group.cities).sort(localeComparator);
            const acceptDates = Array.from(group.acceptDates).sort();
            const deliveryDates = Array.from(group.deliveryDates).sort();

            rowsHtml.push(`
                <tr class="driver-shipments-table__row driver-shipments-table__row--group driver-shipments-table__row--group-trip">
                    <td class="driver-shipments-table__cell driver-shipments-table__cell--group" colspan="8">
                        <div class="driver-shipments-table__trip-title">
                            ${group.departureDate || '—'} · ${cities.length ? cities.join(', ') : '—'} → ${warehouses.length ? warehouses.join(', ') : '—'} (${group.rows.length})
                        </div>
                        <div class="driver-shipments-table__trip-meta">
                            <span class="driver-shipments-table__trip-meta-item">Водитель: ${group.driverName || '—'}</span>
                            <span class="driver-shipments-table__trip-meta-item">Телефон: ${group.driverPhone || '—'}</span>
                            <span class="driver-shipments-table__trip-meta-item">Авто: ${(group.carBrand || '—') + (group.carNumber ? ` (${group.carNumber})` : '')}</span>
                        </div>
                        <div class="driver-shipments-table__trip-meta">
                            <span class="driver-shipments-table__trip-meta-item">Статусы: ${statuses.length ? statuses.join(', ') : '—'}</span>
                            <span class="driver-shipments-table__trip-meta-item">Отправления: ${acceptDates.length ? acceptDates.join(', ') : '—'}</span>
                            <span class="driver-shipments-table__trip-meta-item">Сдача: ${deliveryDates.length ? deliveryDates.join(', ') : '—'}</span>
                        </div>
                    </td>
                </tr>
            `);

            group.rows.forEach(item => {
                rowsHtml.push(renderShipmentRow(item, today));
            });
        });

        return rowsHtml.join('');
    }

    function getShipmentStatusClass(statusText) {
        const status = (statusText || '').trim().toLowerCase();
        const classes = ['driver-shipments-status'];

        if (!status) {
            return classes.join(' ');
        }

        if (/(заверш|на складе|достав|принят|выдан)/.test(status)) {
            classes.push('driver-shipments-status--active', 'driver-shipments-status--completed');
            return classes.join(' ');
        }

        if (/(в пути|принимается|отправлен|выполняется)/.test(status)) {
            classes.push('driver-shipments-status--active');
            return classes.join(' ');
        }

        classes.push('driver-shipments-status--pending');
        return classes.join(' ');
    }

    function renderShipmentRow(item, today) {
        const reception = computeReceptionStatus(item, today);
        const statusText = escapeHtml((item.status || '—').trim() || '—');
        const statusClass = getShipmentStatusClass(item.status);
        const acceptDate = escapeHtml((item.accept_date || '—').trim() || '—');
        const deliveryDate = escapeHtml((item.delivery_date || '—').trim() || '—');
        const routeDisplay = formatRouteDisplay(item);
        const routeTitle = formatRouteTitle(item);
        const driverName = (item.driver_name || '—').trim() || '—';
        const driverPhone = (item.driver_phone || '—').trim() || '—';
        const carBrand = item.car_brand || '—';
        const carNumber = item.car_number || '—';
        return `
            <tr class="driver-shipments-table__row">
                <td class="driver-shipments-table__cell driver-shipments-table__cell--status ${statusClass}" data-column="status">${statusText}</td>
                <td class="driver-shipments-table__cell driver-shipments-table__cell--date" data-column="departure-date">${acceptDate}</td>
                <td class="driver-shipments-table__cell driver-shipments-table__cell--route" data-column="route" title="${escapeHtml(routeTitle)}"><span class="driver-shipments-table__route-text">${routeDisplay}</span></td>
                <td class="driver-shipments-table__cell driver-shipments-table__cell--date" data-column="delivery-date">${deliveryDate}</td>
                <td class="driver-shipments-table__cell driver-shipments-table__cell--driver" data-column="driver">${escapeHtml(driverName)}</td>
                <td class="driver-shipments-table__cell driver-shipments-table__cell--phone" data-column="phone">${escapeHtml(driverPhone)}</td>
                <td class="driver-shipments-table__cell driver-shipments-table__cell--auto" data-column="auto">${formatAutoCell(carBrand, carNumber)}</td>
                <td class="driver-shipments-table__cell driver-shipments-table__cell--reception" data-column="reception">${reception}</td>
            </tr>
        `;
    }

    function formatRouteDisplay(item) {
        const city = escapeHtml((item.city || '—').trim() || '—');
        const warehouses = escapeHtml(getWarehousesText(item));
        return `${city} <span class="driver-shipments-table__route-separator">→</span> ${warehouses}`;
    }

    function formatRouteTitle(item) {
        const city = (item.city || '—').trim() || '—';
        const warehouses = getWarehousesText(item);
        return `${city} → ${warehouses}`;
    }

    function getWarehousesText(item) {
        const warehouses = parseWarehouses(item.warehouses);
        if (warehouses.length) {
            return warehouses.join(', ');
        }
        const raw = (item.warehouses || '').trim();
        return raw || '—';
    }

    function formatAutoCell(brand, number) {
        const brandText = escapeHtml((brand || '—').trim() || '—');
        const numberText = escapeHtml((number || '—').trim() || '—');
        return `<span class="driver-shipments-table__auto-brand">${brandText}</span><span class="driver-shipments-table__auto-number">${numberText}</span>`;
    }

    function escapeHtml(value) {
        const text = String(value);
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        };
        return text.replace(/[&<>"']/g, char => map[char] || char);
    }

    function computeReceptionStatus(item, today) {
        const status = (item.status || '').trim();
        if (status === 'Завершено' || status === 'На складе') {
            return 'Завершена';
        }
        if (status === 'В пути') {
            if (item.delivery_date && safeDatePart(item.delivery_date) <= today) {
                return 'Принимается';
            }
            return 'Ожидается';
        }
        if (status === 'Ожидает отправки' || status === 'Приём заявок' || status === 'Готов к отправке') {
            return 'Ожидается';
        }
        return '—';
    }

    function compareShipmentsByDate(a, b) {
        const dateA = safeDatePart(a.accept_date) || safeDatePart(a.delivery_date) || '';
        const dateB = safeDatePart(b.accept_date) || safeDatePart(b.delivery_date) || '';
        if (dateA === dateB) {
            return 0;
        }
        return dateA < dateB ? -1 : 1;
    }

    function safeDatePart(value) {
        if (!value) {
            return '';
        }
        const text = String(value).trim();
        const match = text.match(/^(\d{4}-\d{2}-\d{2})/);
        return match ? match[1] : '';
    }

    function extractDepartureDate(item) {
        return safeDatePart(item.accept_date) || safeDatePart(item.delivery_date) || '';
    }

    function parseWarehouses(value) {
        if (!value) {
            return [];
        }
        return String(value)
            .split(/[\n;,]+/)
            .map(part => part.trim())
            .filter(Boolean);
    }

    function pickPreferredText(current, candidate) {
        const currentText = (current || '').trim();
        const candidateText = (candidate || '').trim();
        if (!candidateText) {
            return currentText;
        }
        if (!currentText) {
            return candidateText;
        }
        return candidateText.length > currentText.length ? candidateText : currentText;
    }

    function buildTripGroupKey(item, index) {
        const name = (item.driver_name || '').trim().toLowerCase();
        const normalizedPhone = normalizePhone(item.driver_phone);
        const phone = (normalizedPhone || (item.driver_phone || '').trim()).toLowerCase();
        const carNumber = (item.car_number || '').trim().toLowerCase();
        const departureDate = extractDepartureDate(item);
        const parts = [name, phone, carNumber, departureDate || ''];
        const key = parts.join('|');
        if (key === '|||') {
            const identifier = item.id || item.schedule_id || `row-${index}`;
            return `schedule-${identifier}`;
        }
        return key;
    }

    function normalizePhone(phone) {
        if (!phone) {
            return '';
        }
        const digits = String(phone).replace(/\D+/g, '');
        if (!digits) {
            return '';
        }
        if (digits.length === 11 && digits.startsWith('8')) {
            return '7' + digits.slice(1);
        }
        if (digits.length === 10) {
            return '7' + digits;
        }
        return digits;
    }

    function localeComparator(a, b) {
        return a.localeCompare(b, 'ru', { sensitivity: 'base' });
    }

    function destroyShipmentReportView(container) {
        const state = instances.get(container);
        if (!state) {
            return;
        }
        state.abortControllers.forEach(controller => {
            try {
                controller.abort();
            } catch (_) {
                // ignore
            }
        });
        state.lastRows = [];
        state.tableContainer = null;

        instances.delete(container);
        if (container instanceof HTMLElement) {
            container.innerHTML = '';
        }
    }

    function closeShipmentReportModal() {
        const modal = document.getElementById('shipmentReportModal');
        const container = document.getElementById('shipmentReportText');
        if (container) {
            destroyShipmentReportView(container);
        }
        if (modal) {
            modal.style.display = 'none';
        }
    }

    window.renderShipmentReportView = renderShipmentReportView;
    window.reloadShipmentReportView = reloadShipmentReportView;
    window.destroyShipmentReportView = destroyShipmentReportView;
    window.closeShipmentReportModal = closeShipmentReportModal;
})();
