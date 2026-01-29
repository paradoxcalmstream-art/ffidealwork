(function (window, document) {
    'use strict';

    const STYLESHEET_ID = 'admin-hub-settings-style';
    const DEFAULT_API_BASE = 'api';
    const OFFSET_MIN = typeof window.ADMIN_HUB_OFFSET_MIN === 'number' ? window.ADMIN_HUB_OFFSET_MIN : -14;
    const OFFSET_MAX = typeof window.ADMIN_HUB_OFFSET_MAX === 'number' ? window.ADMIN_HUB_OFFSET_MAX : 14;

    const state = {
        container: null,
        loaderEl: null,
        listEl: null,
        messageEl: null,
        summaryEl: null,
        citySelect: null,
        addSelect: null,
        addButton: null,
        saveButton: null,
        refreshButton: null,
        data: {
            cities: [],
            relations: {},
        },
        currentHubId: null,
        feeders: new Map(),
        invalidFeeders: new Set(),
        dirty: false,
    };

    function getVersion() {
        if (typeof window.assetVersion !== 'undefined') {
            return String(window.assetVersion);
        }
        return String(Date.now());
    }

    function getAssetBase() {
        const configured = typeof window.HUB_SETTINGS_ASSET_BASE === 'string' ? window.HUB_SETTINGS_ASSET_BASE.trim() : '';
        return configured !== '' ? configured.replace(/\/$/, '') : 'admin/js';
    }

    function ensureStylesheet() {
        if (document.getElementById(STYLESHEET_ID)) {
            return;
        }
        const link = document.createElement('link');
        link.id = STYLESHEET_ID;
        link.rel = 'stylesheet';
        link.href = getAssetBase() + '/settings_hubs.css?v=' + encodeURIComponent(getVersion());
        document.head.appendChild(link);
    }

    function getApiBase() {
        const configured = typeof window.HUB_SETTINGS_API_BASE === 'string' ? window.HUB_SETTINGS_API_BASE.trim() : '';
        return configured !== '' ? configured.replace(/\/$/, '') : DEFAULT_API_BASE;
    }

    function findCityNameById(cityId) {
        const numericId = Number.parseInt(cityId, 10);
        if (!Number.isInteger(numericId) || numericId <= 0) {
            return '';
        }
        for (let i = 0; i < state.data.cities.length; i += 1) {
            const city = state.data.cities[i];
            if (Number(city.id) === numericId) {
                return typeof city.name === 'string' ? city.name : '';
            }
        }
        return '';
    }

    function setMessage(type, text) {
        if (!state.messageEl) {
            return;
        }
        state.messageEl.innerHTML = '';
        if (!text) {
            return;
        }
        const div = document.createElement('div');
        div.className = 'hub-settings__message';
        if (type === 'error') {
            div.classList.add('hub-settings__message--error');
        } else if (type === 'success') {
            div.classList.add('hub-settings__message--success');
        } else if (type === 'info') {
            div.classList.add('hub-settings__message--info');
        }
        div.textContent = text;
        state.messageEl.appendChild(div);
    }

    function showLoader(isVisible) {
        if (!state.loaderEl) {
            return;
        }
        state.loaderEl.hidden = !isVisible;
    }

    function updateSaveButtonState() {
        if (!state.saveButton) {
            return;
        }
        const hasHub = typeof state.currentHubId === 'string' && state.currentHubId !== '';
        const hasInvalid = state.invalidFeeders.size > 0;
        const disabled = !hasHub || !state.dirty || hasInvalid;
        state.saveButton.disabled = disabled;
    }

    function updateSummary() {
        if (!state.summaryEl) {
            return;
        }
        const hasHub = typeof state.currentHubId === 'string' && state.currentHubId !== '';
        if (!hasHub) {
            state.summaryEl.textContent = 'Выберите центральный город, чтобы увидеть связанные фидеры.';
            return;
        }
        const hubId = Number.parseInt(state.currentHubId, 10);
        const hubName = findCityNameById(hubId) || 'Город #' + hubId;
        const feedersCount = state.feeders.size;
        const feedersWord = feedersCount === 1 ? 'фидер' : (feedersCount >= 2 && feedersCount <= 4 ? 'фидера' : 'фидеров');
        state.summaryEl.textContent = `${hubName} — ${feedersCount} ${feedersWord}.`;
    }

    function clearFeederList() {
        if (state.listEl) {
            state.listEl.innerHTML = '';
        }
    }

    function renderEmptyState(message) {
        if (!state.listEl) {
            return;
        }
        state.listEl.innerHTML = '';
        const empty = document.createElement('div');
        empty.className = 'hub-settings__empty';
        empty.textContent = message || 'Данные недоступны.';
        state.listEl.appendChild(empty);
    }

    function updateAddOptions() {
        if (!state.addSelect) {
            return;
        }
        const hasHub = typeof state.currentHubId === 'string' && state.currentHubId !== '';
        state.addSelect.innerHTML = '';
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = hasHub ? 'Выберите город для добавления' : 'Сначала выберите центральный город';
        placeholder.disabled = true;
        placeholder.selected = true;
        state.addSelect.appendChild(placeholder);

        if (!hasHub) {
            if (state.addButton) {
                state.addButton.disabled = true;
            }
            return;
        }

        const feedersKeys = new Set();
        state.feeders.forEach((value, key) => {
            feedersKeys.add(String(key));
        });
        let currentHubKey = null;
        if (hasHub) {
            const parsedHubId = Number.parseInt(state.currentHubId, 10);
            if (Number.isInteger(parsedHubId) && parsedHubId > 0) {
                currentHubKey = String(parsedHubId);
            }
        }
        const options = state.data.cities
            .filter((city) => {
                const key = String(city.id);
                if (currentHubKey && key === currentHubKey) {
                    return false;
                }
                return !feedersKeys.has(key);
            })
            .sort((a, b) => {
                const nameA = (a.name || '').toString();
                const nameB = (b.name || '').toString();
                return nameA.localeCompare(nameB, 'ru', { sensitivity: 'base' });
            });

        options.forEach((city) => {
            const option = document.createElement('option');
            option.value = String(city.id);
            option.textContent = city.name || `Город #${city.id}`;
            state.addSelect.appendChild(option);
        });

        if (state.addButton) {
            state.addButton.disabled = options.length === 0;
        }
    }

    function updateCityOptions() {
        if (!state.citySelect) {
            return;
        }
        const current = typeof state.currentHubId === 'string' ? state.currentHubId : '';
        state.citySelect.innerHTML = '';
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Выберите центральный город';
        placeholder.disabled = true;
        if (!current) {
            placeholder.selected = true;
        }
        state.citySelect.appendChild(placeholder);

        state.data.cities
            .slice()
            .sort((a, b) => {
                const nameA = (a.name || '').toString();
                const nameB = (b.name || '').toString();
                return nameA.localeCompare(nameB, 'ru', { sensitivity: 'base' });
            })
            .forEach((city) => {
                const option = document.createElement('option');
                const value = String(city.id);
                option.value = value;
                option.textContent = city.name || `Город #${city.id}`;
                if (value === current) {
                    option.selected = true;
                }
                state.citySelect.appendChild(option);
            });
    }

    function updateRowError(row, message) {
        if (!row) {
            return;
        }
        const errorEl = row.querySelector('[data-hub-feeder-error]');
        if (errorEl) {
            errorEl.textContent = message || '';
        }
    }

    function handleOffsetChange(feederId, input, showFeedback) {
        if (!input) {
            return;
        }
        const key = String(feederId);
        const value = String(input.value).trim();
        let message = '';
        let isValid = true;
        if (value === '') {
            message = 'Укажите смещение.';
            isValid = false;
        } else {
            const parsed = Number.parseInt(value, 10);
            if (!Number.isInteger(parsed)) {
                message = 'Смещение должно быть целым числом.';
                isValid = false;
            } else if (parsed < OFFSET_MIN || parsed > OFFSET_MAX) {
                message = `Допустимое смещение: от ${OFFSET_MIN} до ${OFFSET_MAX}.`;
                isValid = false;
            } else {
                const feeder = state.feeders.get(key);
                if (feeder) {
                    feeder.offset_days = parsed;
                    state.feeders.set(key, feeder);
                }
            }
        }

        const row = input.closest('tr');
        if (isValid) {
            input.classList.remove('hub-feeder__offset-input--invalid');
            state.invalidFeeders.delete(key);
            if (showFeedback) {
                updateRowError(row, '');
            }
        } else {
            input.classList.add('hub-feeder__offset-input--invalid');
            state.invalidFeeders.add(key);
            if (showFeedback) {
                updateRowError(row, message);
            }
        }
        state.dirty = true;
        updateSaveButtonState();
    }

    function handleRemoveFeeder(feederId) {
        const key = String(feederId);
        if (!state.feeders.has(key)) {
            return;
        }
        state.feeders.delete(key);
        state.invalidFeeders.delete(key);
        state.dirty = true;
        renderFeederList();
        updateAddOptions();
        updateSaveButtonState();
    }

    function renderFeederList() {
        if (!state.listEl) {
            return;
        }
        const hasHub = typeof state.currentHubId === 'string' && state.currentHubId !== '';
        if (!hasHub) {
            renderEmptyState('Выберите центральный город, чтобы настроить фидеры.');
            updateSummary();
            return;
        }
        const feeders = Array.from(state.feeders.values());
        if (feeders.length === 0) {
            renderEmptyState('Для выбранного города нет связанных фидеров. Добавьте города, чтобы настроить смещения.');
            updateSummary();
            return;
        }

        const sorted = feeders.sort((a, b) => {
            const hubId = Number.parseInt(state.currentHubId, 10);
            const aIsHub = Number(a.feeder_city_id) === hubId;
            const bIsHub = Number(b.feeder_city_id) === hubId;
            if (aIsHub && !bIsHub) {
                return -1;
            }
            if (!aIsHub && bIsHub) {
                return 1;
            }
            const nameA = (a.feeder_city_name || '').toString();
            const nameB = (b.feeder_city_name || '').toString();
            return nameA.localeCompare(nameB, 'ru', { sensitivity: 'base' });
        });

        state.listEl.innerHTML = '';
        const table = document.createElement('table');
        table.className = 'hub-feeders';
        const thead = document.createElement('thead');
        const headerRow = document.createElement('tr');
        ['Город', 'Смещение (дни)', 'Действия'].forEach((label) => {
            const th = document.createElement('th');
            th.textContent = label;
            headerRow.appendChild(th);
        });
        thead.appendChild(headerRow);
        table.appendChild(thead);

        const tbody = document.createElement('tbody');
        sorted.forEach((feeder) => {
            const key = String(feeder.feeder_city_id);
            const row = document.createElement('tr');
            row.dataset.feederId = key;
            if (Number.parseInt(state.currentHubId, 10) === Number(feeder.feeder_city_id)) {
                row.classList.add('hub-feeder__row--hub');
            }

            const nameCell = document.createElement('td');
            const name = document.createElement('div');
            name.className = 'hub-feeder__name';
            name.textContent = feeder.feeder_city_name || `Город #${feeder.feeder_city_id}`;
            nameCell.appendChild(name);
            row.appendChild(nameCell);

            const offsetCell = document.createElement('td');
            const offsetWrapper = document.createElement('div');
            offsetWrapper.style.display = 'flex';
            offsetWrapper.style.flexDirection = 'column';
            offsetWrapper.style.gap = '6px';
            const offsetInput = document.createElement('input');
            offsetInput.type = 'number';
            offsetInput.className = 'hub-feeder__offset-input';
            offsetInput.value = String(feeder.offset_days);
            offsetInput.setAttribute('min', String(OFFSET_MIN));
            offsetInput.setAttribute('max', String(OFFSET_MAX));
            offsetInput.addEventListener('input', () => handleOffsetChange(feeder.feeder_city_id, offsetInput, false));
            offsetInput.addEventListener('blur', () => handleOffsetChange(feeder.feeder_city_id, offsetInput, true));
            if (state.invalidFeeders.has(key)) {
                offsetInput.classList.add('hub-feeder__offset-input--invalid');
            }
            offsetWrapper.appendChild(offsetInput);
            const error = document.createElement('div');
            error.className = 'hub-feeder__error';
            error.setAttribute('data-hub-feeder-error', '1');
            if (state.invalidFeeders.has(key)) {
                error.textContent = 'Проверьте значение смещения.';
            }
            offsetWrapper.appendChild(error);
            offsetCell.appendChild(offsetWrapper);
            row.appendChild(offsetCell);

            const actionsCell = document.createElement('td');
            const actions = document.createElement('div');
            actions.className = 'hub-feeder__actions';
            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'hub-feeder__remove';
            removeButton.textContent = 'Удалить';
            removeButton.addEventListener('click', () => handleRemoveFeeder(feeder.feeder_city_id));
            actions.appendChild(removeButton);
            actionsCell.appendChild(actions);
            row.appendChild(actionsCell);

            tbody.appendChild(row);
        });

        table.appendChild(tbody);
        state.listEl.appendChild(table);
        updateSummary();
    }

    function setCurrentHub(hubCityId, options) {
        const opts = options || {};
        const normalized = hubCityId ? String(hubCityId) : '';
        state.currentHubId = normalized || null;
        if (!opts.skipSelectUpdate && state.citySelect) {
            state.citySelect.value = normalized;
        }

        state.feeders = new Map();
        state.invalidFeeders = new Set();
        state.dirty = false;

        if (!normalized) {
            renderFeederList();
            updateAddOptions();
            updateSaveButtonState();
            return;
        }

        const entry = state.data.relations[normalized] || state.data.relations[Number(normalized)];
        if (entry && Array.isArray(entry.feeders)) {
            entry.feeders.forEach((item) => {
                if (!item) {
                    return;
                }
                const feederId = Number.parseInt(item.feeder_city_id, 10);
                if (!Number.isInteger(feederId) || feederId <= 0) {
                    return;
                }
                const key = String(feederId);
                const offset = Number.parseInt(item.offset_days, 10);
                state.feeders.set(key, {
                    feeder_city_id: feederId,
                    feeder_city_name: typeof item.feeder_city_name === 'string' && item.feeder_city_name !== ''
                        ? item.feeder_city_name
                        : findCityNameById(feederId),
                    offset_days: Number.isInteger(offset) ? offset : 0,
                });
            });
        }

        renderFeederList();
        updateAddOptions();
        updateSaveButtonState();
    }

    function handleAddFeeder() {
        if (!state.addSelect) {
            return;
        }
        const value = state.addSelect.value;
        setMessage(null, '');
        if (!value) {
            return;
        }
        const feederId = Number.parseInt(value, 10);
        if (!Number.isInteger(feederId) || feederId <= 0) {
            return;
        }
        const hubId = typeof state.currentHubId === 'string' && state.currentHubId !== ''
            ? Number.parseInt(state.currentHubId, 10)
            : 0;
        if (Number.isInteger(hubId) && hubId > 0 && hubId === feederId) {
            setMessage('error', 'Центральный город нельзя добавить в качестве фидера.');
            if (state.addSelect.options && state.addSelect.options.length > 0) {
                state.addSelect.selectedIndex = 0;
            } else {
                state.addSelect.value = '';
            }
            if (state.addButton) {
                const availableOptions = Array.from(state.addSelect.options || [])
                    .filter((option) => !option.disabled);
                state.addButton.disabled = availableOptions.length === 0;
            }
            return;
        }
        const key = String(feederId);
        if (state.feeders.has(key)) {
            return;
        }
        state.feeders.set(key, {
            feeder_city_id: feederId,
            feeder_city_name: findCityNameById(feederId),
            offset_days: 0,
        });
        state.dirty = true;
        state.invalidFeeders.delete(key);
        renderFeederList();
        updateAddOptions();
        updateSaveButtonState();
        state.addSelect.value = '';
    }

    function saveRelations() {
        if (!state.saveButton) {
            return;
        }
        if (state.saveButton.disabled) {
            return;
        }
        const hubId = typeof state.currentHubId === 'string' && state.currentHubId !== ''
            ? Number.parseInt(state.currentHubId, 10)
            : 0;
        if (!Number.isInteger(hubId) || hubId <= 0) {
            setMessage('error', 'Выберите центральный город перед сохранением.');
            return;
        }

        const payload = {
            hub_city_id: hubId,
            feeders: Array.from(state.feeders.values()).map((feeder) => ({
                feeder_city_id: feeder.feeder_city_id,
                offset_days: feeder.offset_days,
            })),
        };

        setMessage(null, '');
        showLoader(true);
        state.saveButton.disabled = true;
        state.saveButton.dataset.originalText = state.saveButton.dataset.originalText || state.saveButton.textContent;
        state.saveButton.textContent = 'Сохраняем…';
        if (state.addButton) {
            state.addButton.disabled = true;
        }
        if (state.addSelect) {
            state.addSelect.disabled = true;
        }
        if (state.citySelect) {
            state.citySelect.disabled = true;
        }

        const url = getApiBase() + '/hub_city_relations.php';
        fetch(url, {
            method: 'POST',
            credentials: 'include',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(payload),
        })
            .then(async (response) => {
                let data = null;
                try {
                    data = await response.json();
                } catch (error) {
                    data = null;
                }
                if (!response.ok || !data || data.success !== true) {
                    const message = data && data.message ? data.message : 'Не удалось сохранить связи.';
                    throw new Error(message);
                }
                return data;
            })
            .then((data) => {
                const hubData = data.data || {};
                const hubKey = String(hubData.hub_city_id || hubId);
                state.data.relations[hubKey] = {
                    hub_city_id: hubData.hub_city_id || hubId,
                    hub_city_name: hubData.hub_city_name || findCityNameById(hubId),
                    feeders: Array.isArray(hubData.feeders) ? hubData.feeders : [],
                };
                setCurrentHub(hubKey, { skipSelectUpdate: true });
                updateCityOptions();
                setMessage('success', data.message || 'Изменения сохранены.');
            })
            .catch((error) => {
                setMessage('error', error && error.message ? error.message : 'Не удалось сохранить изменения.');
            })
            .finally(() => {
                showLoader(false);
                if (state.saveButton) {
                    state.saveButton.textContent = state.saveButton.dataset.originalText || 'Сохранить изменения';
                    updateSaveButtonState();
                }
                if (state.addButton) {
                    state.addButton.disabled = false;
                }
                if (state.addSelect) {
                    state.addSelect.disabled = false;
                }
                if (state.citySelect) {
                    state.citySelect.disabled = false;
                }
            });
    }

    function applyFetchedData(data) {
        const cities = Array.isArray(data.cities) ? data.cities : [];
        const relationsInput = data.relations && typeof data.relations === 'object' ? data.relations : {};
        const relations = {};
        Object.keys(relationsInput).forEach((key) => {
            const entry = relationsInput[key];
            if (!entry || typeof entry !== 'object') {
                return;
            }
            const hubId = entry.hub_city_id !== undefined ? entry.hub_city_id : key;
            const normalizedKey = String(hubId);
            relations[normalizedKey] = {
                hub_city_id: Number.parseInt(hubId, 10),
                hub_city_name: typeof entry.hub_city_name === 'string' ? entry.hub_city_name : null,
                feeders: Array.isArray(entry.feeders) ? entry.feeders : [],
            };
        });
        state.data.cities = cities.map((city) => ({
            id: Number.parseInt(city.id, 10),
            name: city.name || '',
        }));
        state.data.relations = relations;
    }

    function determineDefaultHubId() {
        if (typeof state.currentHubId === 'string' && state.currentHubId !== '') {
            return state.currentHubId;
        }
        const relationKeys = Object.keys(state.data.relations);
        if (relationKeys.length > 0) {
            return relationKeys[0];
        }
        if (state.data.cities.length > 0) {
            return String(state.data.cities[0].id);
        }
        return '';
    }

    function fetchData() {
        const url = getApiBase() + '/hub_city_relations.php';
        showLoader(true);
        setMessage(null, '');
        fetch(url, { credentials: 'include' })
            .then(async (response) => {
                let data = null;
                try {
                    data = await response.json();
                } catch (error) {
                    data = null;
                }
                if (!response.ok || !data || data.success !== true) {
                    const message = data && data.message ? data.message : 'Не удалось загрузить данные.';
                    throw new Error(message);
                }
                return data.data || {};
            })
            .then((data) => {
                applyFetchedData(data);
                const defaultHubId = determineDefaultHubId();
                updateCityOptions();
                setCurrentHub(defaultHubId, { skipSelectUpdate: true });
                if (state.citySelect) {
                    state.citySelect.value = defaultHubId;
                }
                updateAddOptions();
                if (state.data.cities.length === 0) {
                    renderEmptyState('Не найдены города для настройки хабов.');
                }
            })
            .catch((error) => {
                renderEmptyState('Не удалось загрузить данные. Попробуйте обновить позже.');
                setMessage('error', error && error.message ? error.message : 'Не удалось загрузить данные.');
            })
            .finally(() => {
                showLoader(false);
            });
    }

    function renderBase(container) {
        container.innerHTML = `
            <section class="hub-settings">
                <header class="hub-settings__header">
                    <div>
                        <h1 class="hub-settings__title">Логистические хабы</h1>
                        <p class="hub-settings__description">Управляйте центральными городами и фидерами доставки.</p>
                    </div>
                    <div class="hub-settings__actions">
                        <button type="button" class="hub-settings__refresh" data-hub-refresh>
                            ↻ Обновить
                        </button>
                    </div>
                </header>
                <div class="hub-settings__messages" data-hub-messages></div>
                <div class="hub-settings__controls">
                    <label class="hub-settings__field">
                        <span class="hub-settings__label">Центральный город</span>
                        <select class="hub-settings__select" data-hub-select></select>
                    </label>
                    <div class="hub-settings__field hub-settings__field--grow">
                        <span class="hub-settings__label">Добавить фидер</span>
                        <div class="hub-settings__add-controls">
                            <select class="hub-settings__select" data-hub-add-select></select>
                            <button type="button" class="hub-settings__add-btn" data-hub-add>Добавить</button>
                        </div>
                    </div>
                </div>
                <div class="hub-settings__summary" data-hub-summary></div>
                <div class="hub-settings__content">
                    <div class="hub-settings__loader" data-hub-loader hidden>Загрузка данных…</div>
                    <div class="hub-settings__list" data-hub-list></div>
                </div>
                <footer class="hub-settings__footer">
                    <button type="button" class="hub-settings__save" data-hub-save disabled>Сохранить изменения</button>
                </footer>
            </section>
        `;

        state.loaderEl = container.querySelector('[data-hub-loader]');
        state.listEl = container.querySelector('[data-hub-list]');
        state.messageEl = container.querySelector('[data-hub-messages]');
        state.summaryEl = container.querySelector('[data-hub-summary]');
        state.citySelect = container.querySelector('[data-hub-select]');
        state.addSelect = container.querySelector('[data-hub-add-select]');
        state.addButton = container.querySelector('[data-hub-add]');
        state.saveButton = container.querySelector('[data-hub-save]');
        state.refreshButton = container.querySelector('[data-hub-refresh]');

        if (state.citySelect) {
            state.citySelect.addEventListener('change', (event) => {
                const value = event.target && event.target.value ? event.target.value : '';
                setCurrentHub(value, { skipSelectUpdate: true });
                updateAddOptions();
            });
        }
        if (state.addButton) {
            state.addButton.addEventListener('click', () => handleAddFeeder());
        }
        if (state.saveButton) {
            state.saveButton.addEventListener('click', () => saveRelations());
        }
        if (state.refreshButton) {
            state.refreshButton.addEventListener('click', () => fetchData());
        }
    }

    const AdminHubSettings = {
        mount(target) {
            if (!target) {
                return;
            }
            ensureStylesheet();
            state.container = target;
            renderBase(target);
            fetchData();
        },
        reload() {
            fetchData();
        },
    };

    window.AdminHubSettings = AdminHubSettings;

    window.loadHubSettings = function loadHubSettings() {
        if (typeof window.userRole === 'string' && window.userRole !== 'admin') {
            alert('Доступ к настройкам хабов разрешён только администраторам.');
            return;
        }
        const container = document.getElementById('dynamicContent');
        if (!container) {
            console.warn('Не найден контейнер dynamicContent для отображения настроек хабов.');
            return;
        }
        AdminHubSettings.mount(container);
    };

    document.addEventListener('DOMContentLoaded', () => {
        const autoMount = document.querySelector('[data-hub-settings-root]');
        if (autoMount) {
            ensureStylesheet();
            AdminHubSettings.mount(autoMount);
        }
    });
})(window, document);

