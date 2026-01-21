// ===== form.js =====

function resolveFormPath(relativePath) {
    if (typeof relativePath !== 'string' || !relativePath) {
        return relativePath;
    }

    // Не преобразуем уже абсолютные адреса и схемы data:
    if (/^(?:[a-z][a-z0-9+.-]*:)?\/\//i.test(relativePath) || relativePath.startsWith('data:')) {
        return relativePath;
    }

    // Если путь начинается с "/" — этого достаточно для fetch, возвращаем как есть.
    if (relativePath.startsWith('/')) {
        return relativePath;
    }

    const pickFormScriptSrc = () => {
        try {
            const current = document?.currentScript;
            if (current?.src && current.src.includes('form.js')) {
                return current.src;
            }
            const scripts = document?.querySelectorAll?.('script[src]');
            if (scripts) {
                for (const script of scripts) {
                    if (script.src?.includes('form.js')) {
                        return script.src;
                    }
                }
            }
        } catch (err) {
            console.warn('resolveFormPath: не удалось найти form.js в DOM', err);
        }
        return null;
    };

    const scriptSrc = pickFormScriptSrc();
    if (scriptSrc) {
        try {
            const scriptUrl = new URL(scriptSrc, window.location.href);
            return new URL(relativePath, scriptUrl).toString();
        } catch (err) {
            console.warn('resolveFormPath: ошибка при расчёте относительно form.js', err);
        }
    }

    try {
        return new URL(relativePath, window.location.href).toString();
    } catch (err) {
        console.warn('resolveFormPath: не удалось вычислить путь относительно страницы', err);
    }

    return relativePath;
}

function escapeAttributeValue(value) {
    return `${value ?? ''}`
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function escapeHtmlContent(value) {
    return `${value ?? ''}`
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

// 1️⃣ Автозаполнение данных пользователя
function preloadUserDataIntoForm() {
    fetch(resolveFormPath('fetch_user_data.php'))
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;
            const u = data.data;
            const senderInput = document.getElementById('sender');
            if (senderInput && u.company_name) {
                senderInput.value = u.company_name;
            }
        })
        .catch(err => console.error("Ошибка автозаполнения профиля:", err));
}

const CITY_PLACEHOLDER_LABEL = 'Выберите город';
const CITY_STORAGE_PREFIX = 'requestForm:lastCity';
const CITY_OPTIONS_CACHE = new Map();
const PAYMENT_METHODS_CACHE = new Map();

let cityStorageInstance = null;
let cityStorageChecked = false;
let lastTariffRequestToken = 0;

function focusCitySelectionElement(element) {
    if (!element || typeof element !== 'object') {
        return;
    }

    const performFocus = () => {
        try {
            if (typeof element.focus === 'function') {
                element.focus({ preventScroll: true });
            }
        } catch (err) {
            try {
                element.focus();
            } catch (innerErr) {
                console.warn('Не удалось сфокусировать селектор города:', innerErr);
            }
        }
    };

    if (typeof element.scrollIntoView === 'function') {
        try {
            element.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
            setTimeout(performFocus, 250);
            return;
        } catch (err) {
            // продолжаем выполнение и пробуем сфокусировать элемент напрямую
        }
    }

    performFocus();
}

function openCityConfirmationModal({ cityName = '', cityElement = null } = {}) {
    if (typeof document === 'undefined') {
        return Promise.resolve(true);
    }

    const normalizedCity = `${cityName ?? ''}`.trim();
    if (!normalizedCity) {
        return Promise.resolve(true);
    }

    const bodyElement = document.body;
    if (!bodyElement) {
        return Promise.resolve(true);
    }

    return new Promise((resolve) => {
        const overlay = document.createElement('div');
        overlay.className = 'city-confirm-overlay';
        overlay.setAttribute('role', 'presentation');

        const uniqueSuffix = `${Date.now()}-${Math.random().toString(16).slice(2)}`;
        const titleId = `cityConfirmTitle-${uniqueSuffix}`;

        overlay.innerHTML = `
            <div class="city-confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="${titleId}">
                <button type="button" class="city-confirm-close" data-role="close" aria-label="Закрыть предупреждение"></button>
                <div class="city-confirm-icon" aria-hidden="true">❗</div>
                <h2 class="city-confirm-title" id="${titleId}">Проверьте выбранный город</h2>
                <p class="city-confirm-message">
                    Мы собираемся отправить заявку для города <span class="city-confirm-city" data-role="city-name"></span>.
                    Всё верно?
                </p>
                <div class="city-confirm-actions">
                    <button type="button" class="city-confirm-button city-confirm-edit" data-role="edit">Изменить</button>
                    <button type="button" class="city-confirm-button city-confirm-continue" data-role="confirm">Да, продолжить</button>
                </div>
            </div>
        `;

        const dialog = overlay.querySelector('.city-confirm-dialog');
        const cityNameTarget = overlay.querySelector('[data-role="city-name"]');
        if (cityNameTarget) {
            cityNameTarget.textContent = normalizedCity;
        }

        const focusableSelectors = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
        const getFocusable = () => Array.from(dialog?.querySelectorAll(focusableSelectors) || [])
            .filter((node) => node instanceof HTMLElement && !node.hasAttribute('disabled'));

        let isResolved = false;

        const finish = (result, afterClose) => {
            if (isResolved) {
                return;
            }
            isResolved = true;

            let finalizeCalled = false;
            const finalize = () => {
                if (finalizeCalled) {
                    return;
                }
                finalizeCalled = true;

                overlay.removeEventListener('keydown', keyHandler);
                overlay.remove();
                bodyElement.classList.remove('city-confirm-open');
                if (typeof afterClose === 'function') {
                    try {
                        afterClose();
                    } catch (callbackErr) {
                        console.warn('Ошибка выполнения обработчика после закрытия окна подтверждения города:', callbackErr);
                    }
                }
                resolve(result);
            };

            overlay.classList.remove('city-confirm-overlay--visible');
            dialog?.classList.remove('city-confirm-dialog--visible');
            overlay.classList.add('city-confirm-overlay--closing');
            dialog?.classList.add('city-confirm-dialog--closing');

            const onTransitionEnd = () => {
                overlay.removeEventListener('transitionend', onTransitionEnd);
                finalize();
            };

            overlay.addEventListener('transitionend', onTransitionEnd);
            setTimeout(finalize, 220);
        };

        const closeAndFocusCity = () => {
            finish(false, () => {
                if (cityElement) {
                    focusCitySelectionElement(cityElement);
                }
            });
        };

        const keyHandler = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeAndFocusCity();
                return;
            }

            if (event.key === 'Tab') {
                const focusable = getFocusable();
                if (!focusable.length) {
                    return;
                }

                const first = focusable[0];
                const last = focusable[focusable.length - 1];

                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        };

        overlay.addEventListener('keydown', keyHandler);

        const confirmBtn = overlay.querySelector('[data-role="confirm"]');
        const editBtn = overlay.querySelector('[data-role="edit"]');
        const closeBtn = overlay.querySelector('[data-role="close"]');

        if (confirmBtn) {
            const disableConfirmButton = () => {
                if (!confirmBtn.disabled) {
                    confirmBtn.disabled = true;
                }
                if (confirmBtn.getAttribute('aria-disabled') !== 'true') {
                    confirmBtn.setAttribute('aria-disabled', 'true');
                }
                confirmBtn.classList.add('city-confirm-button--disabled');
            };

            const isConfirmButtonDisabled = () => (
                confirmBtn.disabled
                || confirmBtn.getAttribute('aria-disabled') === 'true'
                || confirmBtn.classList.contains('city-confirm-button--disabled')
            );

            confirmBtn.addEventListener('click', (event) => {
                if (isConfirmButtonDisabled()) {
                    event.preventDefault();
                    if (typeof event.stopImmediatePropagation === 'function') {
                        event.stopImmediatePropagation();
                    } else {
                        event.stopPropagation();
                    }
                    return;
                }

                disableConfirmButton();
                finish(true);
            });
        }
        editBtn?.addEventListener('click', closeAndFocusCity);
        closeBtn?.addEventListener('click', closeAndFocusCity);

        overlay.addEventListener('click', (event) => {
            if (event.target === overlay) {
                closeAndFocusCity();
            }
        });

        bodyElement.appendChild(overlay);

        requestAnimationFrame(() => {
            bodyElement.classList.add('city-confirm-open');
            overlay.classList.add('city-confirm-overlay--visible');
            dialog?.classList.add('city-confirm-dialog--visible');
            const focusable = getFocusable();
            const focusTarget = confirmBtn || focusable[0];
            if (focusTarget) {
                try {
                    focusTarget.focus({ preventScroll: true });
                } catch (err) {
                    focusTarget.focus();
                }
            }
        });
    });
}

function getCityStorage() {
    if (cityStorageChecked) {
        return cityStorageInstance;
    }

    cityStorageChecked = true;

    if (typeof window === 'undefined') {
        return null;
    }

    const storageCandidates = ['localStorage', 'sessionStorage'];
    for (const storageName of storageCandidates) {
        try {
            const storage = window[storageName];
            if (!storage) {
                continue;
            }

            const testKey = `${CITY_STORAGE_PREFIX}__test__`;
            storage.setItem(testKey, '1');
            storage.removeItem(testKey);

            cityStorageInstance = storage;
            break;
        } catch (err) {
            cityStorageInstance = null;
        }
    }

    return cityStorageInstance;
}

function buildCityStorageKey(marketplace = '', warehouse = '') {
    const marketplaceKey = (marketplace || 'all').trim().toLowerCase();
    const warehouseKey = (warehouse || 'all').trim().toLowerCase();
    return `${CITY_STORAGE_PREFIX}:${encodeURIComponent(marketplaceKey)}:${encodeURIComponent(warehouseKey)}`;
}

function getStoredCitySelection(marketplace = '', warehouse = '') {
    try {
        const storage = getCityStorage();
        if (!storage) {
            return '';
        }
        return storage.getItem(buildCityStorageKey(marketplace, warehouse)) || '';
    } catch (err) {
        console.warn('Не удалось прочитать сохранённый город формы заявки:', err);
        return '';
    }
}

function saveCitySelection(marketplace = '', warehouse = '', city = '') {
    try {
        const storage = getCityStorage();
        if (!storage) {
            return;
        }
        const key = buildCityStorageKey(marketplace, warehouse);
        const trimmedCity = `${city ?? ''}`.trim();
        if (trimmedCity) {
            storage.setItem(key, trimmedCity);
        } else {
            storage.removeItem(key);
        }
    } catch (err) {
        console.warn('Не удалось сохранить выбранный город формы заявки:', err);
    }
}

function clearStoredCitySelection(marketplace = '', warehouse = '') {
    saveCitySelection(marketplace, warehouse, '');
}

function normalizeWarehouseValue(raw = '') {
    const trimmed = `${raw ?? ''}`.trim();
    if (!trimmed) {
        return '';
    }
    const [first] = trimmed.split(',');
    return (first || '').trim();
}

async function fetchCitiesForMarketplace(marketplace = '') {
    const key = (marketplace || '').trim().toLowerCase() || '__all__';
    if (CITY_OPTIONS_CACHE.has(key)) {
        return CITY_OPTIONS_CACHE.get(key);
    }

    const params = new URLSearchParams();
    if (marketplace) {
        params.set('action', 'cities');
        params.set('marketplace', marketplace);
    } else {
        params.set('action', 'all_cities');
    }

    const url = resolveFormPath(`filter_options.php?${params.toString()}`);

    try {
        const response = await fetch(url, { credentials: 'include' });
        if (!response.ok) {
            throw new Error(`Ошибка загрузки городов: ${response.status}`);
        }

        const payload = await response.json();
        let list = [];
        if (Array.isArray(payload?.cities)) {
            list = payload.cities;
        } else if (Array.isArray(payload)) {
            list = payload;
        }

        const normalized = [];
        const seen = new Set();
        list.forEach((item) => {
            if (item === null || item === undefined) {
                return;
            }
            const text = `${item}`.trim();
            if (!text) {
                return;
            }
            const normalizedText = text.toLowerCase();
            if (seen.has(normalizedText)) {
                return;
            }
            seen.add(normalizedText);
            normalized.push(text);
        });

        normalized.sort((a, b) => a.localeCompare(b, 'ru', { sensitivity: 'base' }));
        CITY_OPTIONS_CACHE.set(key, normalized);
        return normalized;
    } catch (err) {
        console.warn('Не удалось загрузить список городов для формы заявки:', err);
        return [];
    }
}

function populateCitySelectOptions(selectElement, cities, {
    placeholderLabel = CITY_PLACEHOLDER_LABEL,
    preferredCity = '',
    fallbackCity = ''
} = {}) {
    if (!selectElement) {
        return '';
    }

    const doc = selectElement.ownerDocument || document;
    const placeholderOption = doc.createElement('option');
    placeholderOption.value = '';
    placeholderOption.textContent = placeholderLabel;
    placeholderOption.disabled = true;

    const fragment = doc.createDocumentFragment();
    fragment.appendChild(placeholderOption);

    const uniqueCities = [];
    const seen = new Set();
    const addCity = (value) => {
        if (value === null || value === undefined) {
            return;
        }
        const text = `${value}`.trim();
        if (!text) {
            return;
        }
        const normalizedText = text.toLowerCase();
        if (seen.has(normalizedText)) {
            return;
        }
        seen.add(normalizedText);
        uniqueCities.push(text);
    };

    (Array.isArray(cities) ? cities : []).forEach(addCity);
    addCity(preferredCity);
    addCity(fallbackCity);

    uniqueCities.forEach((cityName) => {
        const option = doc.createElement('option');
        option.value = cityName;
        option.textContent = cityName;
        fragment.appendChild(option);
    });

    selectElement.innerHTML = '';
    selectElement.appendChild(fragment);

    const preferredNormalized = `${preferredCity ?? ''}`.trim().toLowerCase();
    const fallbackNormalized = `${fallbackCity ?? ''}`.trim().toLowerCase();

    const pickValue = (target) => {
        if (!target) return '';
        const normalizedTarget = target.trim().toLowerCase();
        return uniqueCities.find((cityName) => cityName.toLowerCase() === normalizedTarget) || '';
    };

    let selectedValue = pickValue(preferredNormalized ? preferredCity : '');
    if (!selectedValue) {
        selectedValue = pickValue(fallbackNormalized ? fallbackCity : '');
    }

    if (selectedValue) {
        selectElement.value = selectedValue;
    } else {
        placeholderOption.selected = true;
    }

    return selectElement.value || '';
}

function updateDirectionSummary(city, warehouse) {
    const directionDisplay = document.getElementById('legacyDirection');
    if (!directionDisplay) {
        return;
    }
    const left = city && city.trim() ? city.trim() : '—';
    const right = warehouse && warehouse.trim() ? warehouse.trim() : '—';
    directionDisplay.textContent = `${left} → ${right}`;
}

async function setupCitySelector({
    form,
    selectElement,
    marketplace = '',
    initialCity = '',
    getWarehouseValue = () => '',
    overrideCities = null,
    onCityChange
} = {}) {
    if (!selectElement) {
        return (initialCity || '').trim();
    }

    const marketplaceValue = `${marketplace ?? ''}`.trim();
    const warehouseValue = normalizeWarehouseValue(typeof getWarehouseValue === 'function' ? getWarehouseValue() : '');
    const storedCity = getStoredCitySelection(marketplaceValue, warehouseValue);
    const placeholderLabel = selectElement.dataset?.placeholderLabel || CITY_PLACEHOLDER_LABEL;

    selectElement.disabled = true;
    selectElement.dataset.loading = 'true';

    const overrideListRaw = Array.isArray(overrideCities) ? overrideCities : [];
    const overrideList = [];
    const seenOverride = new Set();
    overrideListRaw.forEach((item) => {
        if (item === null || item === undefined) {
            return;
        }
        let rawValue = '';
        if (typeof item === 'string') {
            rawValue = item;
        } else if (typeof item === 'object') {
            if (typeof item.city === 'string') {
                rawValue = item.city;
            } else if (typeof item.name === 'string') {
                rawValue = item.name;
            } else if (typeof item.label === 'string') {
                rawValue = item.label;
            }
        }
        const text = `${rawValue ?? ''}`.trim();
        if (!text) {
            return;
        }
        const key = text.toLowerCase();
        if (seenOverride.has(key)) {
            return;
        }
        seenOverride.add(key);
        overrideList.push(text);
    });

    const cities = overrideList.length > 0
        ? overrideList
        : await fetchCitiesForMarketplace(marketplaceValue).catch(() => []);
    const selectedCity = populateCitySelectOptions(selectElement, cities, {
        placeholderLabel,
        preferredCity: storedCity,
        fallbackCity: initialCity
    });

    delete selectElement.dataset.loading;
    selectElement.disabled = false;

    const finalCity = (selectedCity || '').trim();
    const currentWarehouse = normalizeWarehouseValue(typeof getWarehouseValue === 'function' ? getWarehouseValue() : '');

    if (finalCity) {
        saveCitySelection(marketplaceValue, currentWarehouse, finalCity);
    } else {
        clearStoredCitySelection(marketplaceValue, currentWarehouse);
    }

    if (form) {
        form.dataset.selectedCity = finalCity;
    }

    updateDirectionSummary(finalCity, currentWarehouse);
    
    // Обновляем типы отправки при загрузке формы, если город уже выбран
    if (finalCity && form) {
        updatePackagingOptionsForCity(finalCity, form);
    }

    const handler = () => {
        const nextWarehouse = normalizeWarehouseValue(typeof getWarehouseValue === 'function' ? getWarehouseValue() : '');
        const value = (selectElement.value || '').trim();
        if (value) {
            saveCitySelection(marketplaceValue, nextWarehouse, value);
        } else {
            clearStoredCitySelection(marketplaceValue, nextWarehouse);
        }
        updateDirectionSummary(value, nextWarehouse);
        if (typeof onCityChange === 'function') {
            try {
                const maybePromise = onCityChange(value, nextWarehouse, marketplaceValue);
                if (maybePromise && typeof maybePromise.then === 'function') {
                    maybePromise.catch((asyncErr) => {
                        console.warn('Ошибка асинхронного обработчика изменения города формы заявки:', asyncErr);
                    });
                }
            } catch (err) {
                console.warn('Ошибка обработчика изменения города формы заявки:', err);
            }
        }
        
        // Обновляем доступность типов отправки при изменении города
        const form = selectElement.closest('form') || selectElement.closest('#requestForm');
        if (form && value) {
            updatePackagingOptionsForCity(value, form);
        }
    };

    if (selectElement._requestFormCityChange) {
        selectElement.removeEventListener('change', selectElement._requestFormCityChange);
    }
    selectElement.addEventListener('change', handler);
    selectElement._requestFormCityChange = handler;

    selectElement.dataset.loadedMarketplace = marketplaceValue;
    selectElement.dataset.loadedWarehouse = currentWarehouse;

    return finalCity;
}

async function updateTariffFor(city, warehouse) {
    const normalizedCity = `${city ?? ''}`.trim();
    const normalizedWarehouse = normalizeWarehouseValue(warehouse);
    const requestToken = ++lastTariffRequestToken;

    const applyDefaults = () => {
        setupVolumeCalculator(650, null, 7000, 1);
        const tariffRate = document.getElementById('tariff_rate');
        if (tariffRate) {
            tariffRate.textContent = '650 ₽ (по умолчанию)';
        }
        const packaging = document.querySelector('input[name="packaging_type"]:checked');
        if (packaging && packaging.value === 'Pallet') {
            calculatePalletCost();
        }
    };

    if (!normalizedCity || !normalizedWarehouse) {
        console.warn('Нет города или склада — тариф не загружается');
        applyDefaults();
        return;
    }

    try {
        const tariffUrl = resolveFormPath(
            `get_tariff.php?city=${encodeURIComponent(normalizedCity)}&warehouse=${encodeURIComponent(normalizedWarehouse)}`
        );
        const response = await fetch(tariffUrl);
        if (!response.ok) {
            throw new Error(`get_tariff.php вернул статус ${response.status}`);
        }
        const data = await response.json();
        if (requestToken !== lastTariffRequestToken) {
            return;
        }
        if (data && data.success) {
            const perLiter = Number(data.per_liter);
            setupVolumeCalculator(
                Number(data.base_price),
                Number.isFinite(perLiter) && perLiter > 0 ? perLiter : null,
                Number(data.pallet_price),
                Number(data.box_coef)
            );
            const tariffRate = document.getElementById('tariff_rate');
            if (tariffRate) {
                tariffRate.textContent = `${data.base_price} ₽`;
            }
            const packaging = document.querySelector('input[name="packaging_type"]:checked');
            if (packaging && packaging.value === 'Pallet') {
                calculatePalletCost();
            }
        } else {
            console.warn('Тариф не найден:', data && data.message);
            applyDefaults();
        }
    } catch (err) {
        if (requestToken === lastTariffRequestToken) {
            console.error('Ошибка загрузки тарифа:', err);
            applyDefaults();
        }
    }
}

// 2️⃣ Отрисовка формы (HTML) с блоком customBoxWarning
// form.js (загружается до requestForm.js)

// Объявляем функцию как раньше
function renderFormHTML(scheduleData = {}) {
    const {
        id = '',
        city = '',
        warehouses = '',
        accept_date = '',
        delivery_date = '',
        accept_time = '',
        driver_name = '',
        driver_phone = '',
        car_number = '',
        car_brand = '',
        sender = '',
        marketplace = ''
    } = scheduleData;

    const attrMarketplace = escapeAttributeValue(marketplace);
    const attrCity = escapeAttributeValue(city);
    const attrWarehouses = escapeAttributeValue(warehouses);
    const cityOptionText = escapeHtmlContent(city);
    const marketplaceDisplay = marketplace ? escapeHtmlContent(marketplace) : '—';
    const warehouseDisplay = warehouses ? escapeHtmlContent(warehouses) : '—';
    const marketplaceTitle = marketplace ? escapeAttributeValue(marketplace) : '';
    const warehouseTitle = warehouses ? escapeAttributeValue(warehouses) : '';

    // Склеиваем две даты в одну строку «выезд → сдача»
    const combinedDates = accept_date && delivery_date
        ? `${accept_date} → ${delivery_date}`
        : accept_date || delivery_date;
    const combinedDatesDisplay = combinedDates ? escapeHtmlContent(combinedDates) : '—';
    const directionLeft = city ? escapeHtmlContent(city) : '—';
    const directionRight = warehouses ? escapeHtmlContent(warehouses) : '—';

    // назначаем tabindex и фокус для удобного перехода по форме
    setTimeout(() => {
        const fields = document.querySelectorAll('.form-group input, .form-group select, .form-group textarea');
        fields.forEach((f, i) => f.setAttribute('tabindex', i + 1));
        if (fields.length) fields[0].focus();
    }, 100);

    return `
<div class="request-modal request-modal--inline">
  <header class="modal-header-with-close">
    <h2 class="request-modal__title">Оформление заявки</h2>
  </header>
  <section class="modal-body request-modal__body">
    <div class="section-container modal-section request-modal__content">
      <form id="dataForm" enctype="multipart/form-data" data-marketplace="${attrMarketplace}" data-schedule-city="${attrCity}" data-schedule-warehouse="${attrWarehouses}">
        <h3 class="section-subtitle">ПРИЁМКА</h3>

        <input type="hidden" name="schedule_id" id="formScheduleId" value="${id}">
        <input type="hidden" name="accept_date" id="acceptDateField" value="${accept_date}">
        <input type="hidden" name="delivery_date" id="deliveryDateField" value="${delivery_date}">
        <input type="hidden" name="date_of_delivery" id="deliveryDateAlias" value="${delivery_date}">
        <input type="hidden" name="accept_time" id="acceptTimeField" value="${accept_time}">
        <input type="hidden" name="direction" id="directionField" value="${warehouses}">

        <div class="request-modal__summary">
          <div class="modal-row request-modal__summary-row">
            <span class="modal-row-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8">
                <path d="M4 12h11"></path>
                <path d="M13 8l5 4-5 4"></path>
                <path d="M4 5h5"></path>
                <path d="M4 19h5"></path>
              </svg>
            </span>
            <span class="modal-label">Направление:</span>
            <span class="modal-value">${directionLeft} → ${directionRight}</span>
          </div>

          <div class="modal-row request-modal__summary-row">
            <span class="modal-row-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8">
                <rect x="3" y="4" width="18" height="17" rx="2"></rect>
                <path d="M16 2v4"></path>
                <path d="M8 2v4"></path>
                <path d="M3 10h18"></path>
                <rect x="8" y="14" width="4" height="4" fill="currentColor" stroke="none"></rect>
              </svg>
            </span>
            <span class="modal-label">Выезд → Сдача:</span>
            <span class="modal-value">${combinedDatesDisplay}</span>
          </div>
        </div>

        <div class="request-modal__selection" aria-live="polite">
          <div class="request-modal__selection-info">
            <div class="request-modal__selection-item">
              <span class="request-modal__selection-label">Маркетплейс</span>
              <span class="request-modal__selection-value" id="legacyMarketplace" title="${marketplaceTitle}">${marketplaceDisplay}</span>
            </div>
            <div class="request-modal__selection-item">
              <span class="request-modal__selection-label">Склад</span>
              <span class="request-modal__selection-value" id="legacyWarehouse" title="${warehouseTitle}">${warehouseDisplay}</span>
            </div>
          </div>
          <button type="button" class="request-modal__selection-change" data-action="change-marketplace" aria-label="Изменить маркетплейс и склад">
            Изменить
          </button>
        </div>
        <input type="hidden" id="cityField" name="city" value="${attrCity}">
        <input type="hidden" id="warehouses" name="warehouses" value="${warehouses}">
        <input type="hidden" id="driver_name" name="driver_name" value="${driver_name}">
        <input type="hidden" id="driver_phone" name="driver_phone" value="${driver_phone}">
        <input type="hidden" id="car_number" name="car_number" value="${car_number}">
        <input type="hidden" id="car_brand" name="car_brand" value="${car_brand}">
        <input type="hidden" id="sender" name="sender" value="${sender}">

        <div id="cityDependentFields" class="request-form__city-dependent">
          <div class="form-group request-form__group">
            <label class="section-label">Тип упаковки:</label>
            <div class="request-modal__option-group request-form__radio-row">
              <label class="request-modal__option request-form__option"><input type="radio" name="packaging_type" value="Box" checked> Коробка</label>
              <label class="request-modal__option request-form__option"><input type="radio" name="packaging_type" value="Pallet"> Паллета</label>
            </div>
          </div>

          <div class="form-group request-form__group">
            <label for="boxes">Количество:</label>
            <input type="number" id="boxes" name="boxes" min="1" required>
          </div>

          <div id="palletInputBlock" class="form-group request-form__group request-modal__custom-box request-form__pallet-group request-form__hidden">
            <label>Параметры палет:</label>
            <div id="palletFields" class="request-modal__pallet-fields request-form__pallet-grid"></div>
            <p id="palletWarning" class="request-modal__warning request-form__warning form-error text-danger request-form__hidden">Максимум 20 палет</p>
          </div>

          <div class="form-group request-form__group" id="boxTypeBlock">
            <label class="section-label">Тип коробки:</label>
            <div class="request-modal__option-group request-form__radio-row">
              <label class="request-modal__option request-form__option"><input type="radio" name="box_type" value="standard" checked> Стандарт (60×40×40)</label>
              <label class="request-modal__option request-form__option"><input type="radio" name="box_type" value="custom"> Свои размеры</label>
            </div>
          </div>

          <div class="form-group request-form__group request-form__box-dimensions" id="boxSizeBlock">
            <label>Габариты одной коробки (см):</label>
            <div class="request-modal__dimensions request-form__dimensions">
              <input type="number" id="box_length" name="box_length" placeholder="Длина" class="request-modal__dimension-input request-form__dimension-input">
              <input type="number" id="box_width" name="box_width" placeholder="Ширина" class="request-modal__dimension-input request-form__dimension-input">
              <input type="number" id="box_height" name="box_height" placeholder="Высота" class="request-modal__dimension-input request-form__dimension-input">
            </div>
          </div>

          <div class="form-group request-form__group request-modal__custom-box request-form__custom-box request-form__hidden" id="customBoxFieldsBlock">
            <label>Свои группы коробов:</label>
            <p class="request-modal__hint">Одна группа = коробки одного размера. Сначала укажите размеры, затем количество.</p>

            <div id="customBoxWizard" class="request-form__wizard">
              <div class="wizard-step" data-step="1">
                <div class="request-modal__dimensions request-form__dimensions">
                  <input type="number" id="wizard_box_length" placeholder="Длина, см" min="1" step="0.1" class="request-modal__dimension-input request-form__dimension-input">
                  <input type="number" id="wizard_box_width"  placeholder="Ширина, см" min="1" step="0.1" class="request-modal__dimension-input request-form__dimension-input">
                  <input type="number" id="wizard_box_height" placeholder="Высота, см" min="1" step="0.1" class="request-modal__dimension-input request-form__dimension-input">
                </div>
                <button type="button" id="wizardNextBtn" class="secondary-button">Далее</button>
              </div>

              <div class="wizard-step request-form__hidden" data-step="2">
                <label class="request-modal__box-field request-form__box-field">
                  <span class="request-form__box-field-title">Сколько коробок такого размера?</span>
                  <input type="number" id="wizard_box_count" min="1" step="1" class="request-modal__dimension-input request-form__dimension-input">
                </label>
                <div class="wizard-actions">
                  <button type="button" id="wizardBackBtn" class="ghost-button">Назад</button>
                  <button type="button" id="wizardAddBtn" class="primary-button">Добавить группу</button>
                </div>
              </div>

              <div id="wizardAfter" class="wizard-after request-form__hidden">
                <button type="button" id="wizardAddMoreBtn" class="ghost-button">Добавить ещё размер</button>
              </div>
            </div>

            <input type="hidden" id="customBoxGroupCount" name="custom_box_group_count">
            <div class="request-form__group-counter" id="customBoxGroupCounter" aria-live="polite">
              <svg class="request-form__group-counter-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5s-3 1.34-3 3 1.34 3 3 3Zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3Zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5C18 14.17 13.33 13 11 13Zm8 0c-.29 0-.62.02-.97.05C19.18 14.1 21 15.36 21 16.5V19h3v-2.5c0-2.33-4.67-3.5-7-3.5Z" fill="currentColor"/>
              </svg>
              <span class="request-form__group-counter-label">Группы:</span>
              <span class="request-form__group-counter-value" id="customBoxGroupCountDisplay">0</span>
            </div>
            <div id="customBoxFields" class="request-modal__custom-fields request-form__custom-fields"></div>
            <p id="customBoxWarning" class="request-modal__warning request-form__warning form-error text-danger request-form__hidden">Сумма количеств в группах не должна превышать общее количество коробов</p>
          </div>

          <div class="form-group request-form__group request-form__summary"><label>Общий объём:</label><span id="box_volume" class="request-form__summary-value">—</span></div>
          <div class="form-group request-form__group request-form__summary"><label>Тариф:</label><span id="tariff_rate" class="request-form__summary-value">—</span></div>
          <div class="form-group request-form__group"><label for="payment">Сумма оплаты:</label>
            <input type="number" id="payment" name="payment" readonly>
            <div class="form-group request-form__group">
              <label class="request-modal__option request-form__option"><input type="radio" name="payment_type" value="cash" checked> Наличные</label>
              <label class="request-modal__option request-form__option"><input type="radio" name="payment_type" value="sbp"> СБП (Онлайн)</label>
            </div>
          </div>

          <div class="form-group request-form__group request-form__checkbox">
            <label>
              <input type="checkbox" id="pickupCheckbox" name="pickup_checkbox">
              Забрать груз с адреса отправителя
            </label>
          </div>

          <div id="pickupAddressFields" class="request-modal__pickup request-form__pickup request-form__hidden">
            <div class="request-card">
              <div class="request-card__body">
                <div id="pickupMap" class="request-card__map request-modal__map request-form__map"></div>

                <input type="hidden" id="pickupLat" name="pickup_lat">
                <input type="hidden" id="pickupLng" name="pickup_lng">
                <input type="hidden" id="pickupAddress" name="pickup_address">

                <div class="request-card__field">
                  <label for="clientPhone" class="request-card__label request-modal__pickup-label request-form__pickup-label">Номер для связи:</label>
                  <input type="tel" id="clientPhone" name="client_phone" placeholder="+7 (999) 123-45-67" class="request-card__input request-modal__pickup-phone request-form__pickup-input">
                </div>

                <div id="routeBlock" class="request-card__route request-modal__route request-form__route request-form__hidden">
                  <span class="request-card__route-label request-modal__route-label request-form__route-label">Ссылка для навигатора:</span>
                  <div class="request-card__routes request-modal__route-links request-form__route-links">
                    <div class="request-card__route-group">
                      <a id="routeLinkYandex" href="#" target="_blank" class="link-button request-card__link request-modal__route-link request-form__route-link"></a>
                      <button type="button" id="routeCopyBtn" class="ghost-button request-card__copy request-modal__route-copy request-form__route-copy">Копировать</button>
                    </div>
                    <a id="routeLinkGoogle" href="#" target="_blank" class="link-button request-card__link request-modal__route-link request-form__route-link"></a>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="form-group request-form__group">
            <label for="comment">Комментарий:</label>
            <textarea id="comment" name="comment" rows="3" placeholder="Введите комментарий"></textarea>
          </div>
          <div class="modal-actions request-form__actions">
            <button type="submit" class="primary-button request-form__submit">
              <span class="button__label">Отправить</span>
            </button>
          </div>
        </div>
      </form>
      <p id="status" class="request-form__status"></p>
    </div>
  </section>
</div>`;
}

// При необходимости, чтобы функция была доступна глобально:
window.renderFormHTML = renderFormHTML;


const REQUEST_FORM_HIDDEN_CLASS = 'request-form__hidden';

const PAYMENT_METHODS_NOTICE_ID = 'sbpAvailabilityNotice';

function ensureSbpNoticeElement() {
    let notice = document.getElementById(PAYMENT_METHODS_NOTICE_ID);
    if (notice) {
        return notice;
    }

    const paymentField = document.getElementById('payment');
    const paymentGroup = paymentField ? paymentField.closest('.form-group') : null;
    if (!paymentGroup) {
        return null;
    }

    notice = document.createElement('p');
    notice.id = PAYMENT_METHODS_NOTICE_ID;
    notice.className = 'payment-hint';
    notice.style.marginTop = '8px';
    notice.style.color = '#b45309';
    notice.setAttribute('role', 'status');
    notice.classList.add(REQUEST_FORM_HIDDEN_CLASS);
    paymentGroup.appendChild(notice);
    return notice;
}

function updateSbpNotice(message) {
    const notice = ensureSbpNoticeElement();
    if (!notice) {
        return;
    }

    const text = `${message ?? ''}`.trim();
    if (text === '') {
        notice.textContent = '';
        notice.classList.add(REQUEST_FORM_HIDDEN_CLASS);
        return;
    }

    notice.textContent = text;
    notice.classList.remove(REQUEST_FORM_HIDDEN_CLASS);
}

function applyPaymentAvailabilityToForm({ sbpEnabled, cityName, hasError = false }) {
    const sbpRadio = document.querySelector('input[name="payment_type"][value="sbp"]');
    const cashRadio = document.querySelector('input[name="payment_type"][value="cash"]');
    const sbpLabel = sbpRadio ? sbpRadio.closest('label') : null;

    if (!sbpRadio || !cashRadio) {
        return;
    }

    const normalizedCity = `${cityName ?? ''}`.trim();
    const disabledMessage = hasError
        ? 'Не удалось проверить доступность СБП. Выберите оплату наличными.'
        : (normalizedCity
            ? `СБП недоступен для города «${normalizedCity}». Доступна оплата наличными.`
            : 'Для выбора СБП сначала укажите город.');

    if (sbpEnabled) {
        sbpRadio.disabled = false;
        if (sbpLabel) {
            sbpLabel.classList.remove(REQUEST_FORM_HIDDEN_CLASS);
        }
        updateSbpNotice('');
    } else {
        sbpRadio.checked = false;
        sbpRadio.disabled = true;
        if (sbpLabel) {
            sbpLabel.classList.add(REQUEST_FORM_HIDDEN_CLASS);
        }
        cashRadio.checked = true;
        updateSbpNotice(disabledMessage);
    }
}

async function fetchPaymentMethodsForCity(cityName) {
    const normalizedCity = `${cityName ?? ''}`.trim();
    if (!normalizedCity) {
        return { success: true, sbp_enabled: false, methods: ['cash'], city_id: null };
    }

    const cacheKey = normalizedCity.toLowerCase();

    if (PAYMENT_METHODS_CACHE.has(cacheKey)) {
        return PAYMENT_METHODS_CACHE.get(cacheKey);
    }

    const url = resolveFormPath('get_city_payment_methods.php');
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ city: normalizedCity })
    });

    const data = await response.json();
    if (!response.ok || !data || data.success !== true) {
        throw new Error(data && data.message ? data.message : 'Не удалось получить методы оплаты');
    }

    PAYMENT_METHODS_CACHE.set(cacheKey, data);
    return data;
}

async function updatePaymentAvailabilityForCity(cityName) {
    try {
        const data = await fetchPaymentMethodsForCity(cityName);
        applyPaymentAvailabilityToForm({ sbpEnabled: !!data.sbp_enabled, cityName: cityName });
    } catch (err) {
        console.warn('Ошибка проверки доступности СБП по городу:', err);
        applyPaymentAvailabilityToForm({ sbpEnabled: false, cityName: cityName, hasError: true });
    }
}

/**
 * Загружает доступность типов отправки для города и обновляет форму
 */
async function fetchPackagingOptionsForCity(cityName) {
    if (!cityName) {
        return null;
    }

    const normalizedCity = `${cityName ?? ''}`.trim();
    if (!normalizedCity) {
        return null;
    }

    try {
        const url = resolveFormPath('api/get_city_packaging_options.php');
        const response = await fetch(`${url}?city=${encodeURIComponent(normalizedCity)}`);
        
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }
        
        // Проверяем Content-Type перед парсингом
        const contentType = response.headers.get('content-type') || '';
        
        // Всегда читаем как текст, чтобы можно было обработать и JSON, и HTML
        const text = await response.text();
        
        if (!contentType.toLowerCase().includes('application/json')) {
            // Если не JSON, логируем для диагностики
            console.warn('Сервер вернул не JSON при загрузке настроек типов отправки:', text.slice(0, 200));
            throw new Error('Сервер вернул не JSON ответ');
        }
        
        // Парсим JSON вручную
        let data;
        try {
            data = JSON.parse(text);
        } catch (parseError) {
            console.error('Ошибка парсинга JSON при загрузке настроек типов отправки. Ответ сервера:', text.slice(0, 200));
            throw new Error('Ошибка парсинга JSON ответа');
        }
        
        if (!data || data.success !== true) {
            throw new Error(data && data.message ? data.message : 'Не удалось получить настройки типов отправки');
        }
        
        return data;
    } catch (err) {
        // Улучшенное логирование ошибок
        if (err instanceof SyntaxError) {
            console.error('Ошибка парсинга JSON при загрузке настроек типов отправки. Возможно, сервер вернул HTML вместо JSON:', err);
        } else {
            console.warn('Ошибка загрузки настроек типов отправки для города:', err);
        }
        return null;
    }
}

/**
 * Обновляет доступность типов упаковки в форме на основе данных города
 */
function updatePackagingOptionsForCity(cityName, formElement) {
    if (!cityName || !formElement) {
        // Если нет города или формы, разрешаем все типы
        enableAllPackagingTypes(formElement);
        return;
    }
    
    fetchPackagingOptionsForCity(cityName).then(data => {
        if (!data) {
            // Если не удалось загрузить, разрешаем все типы
            enableAllPackagingTypes(formElement);
            return;
        }
        
        const boxRadio = formElement.querySelector('input[name="packaging_type"][value="Box"]');
        const palletRadio = formElement.querySelector('input[name="packaging_type"][value="Pallet"]');
        
        // Обновляем доступность коробов
        if (boxRadio) {
            const boxLabel = boxRadio.closest('label');
            if (data.boxes_enabled) {
                boxRadio.disabled = false;
                if (boxLabel) {
                    boxLabel.style.opacity = '1';
                    boxLabel.style.pointerEvents = 'auto';
                    boxLabel.style.cursor = 'pointer';
                }
            } else {
                boxRadio.disabled = true;
                if (boxLabel) {
                    boxLabel.style.opacity = '0.5';
                    boxLabel.style.pointerEvents = 'none';
                    boxLabel.style.cursor = 'not-allowed';
                }
                // Если выбран недоступный тип, переключаем на доступный
                if (boxRadio.checked && palletRadio && !palletRadio.disabled) {
                    palletRadio.checked = true;
                    boxRadio.checked = false;
                    // Безопасный вызов updatePackaging
                    if (typeof updatePackaging === 'function') {
                        updatePackaging();
                    } else {
                        // Если функция недоступна, обновляем вручную
                        const boxTypeBlock = formElement.querySelector('#boxTypeBlock');
                        const boxSizeBlock = formElement.querySelector('#boxSizeBlock');
                        const palletBlock = formElement.querySelector('#palletInputBlock');
                        if (boxTypeBlock) boxTypeBlock.style.display = 'none';
                        if (boxSizeBlock) boxSizeBlock.style.display = 'none';
                        if (palletBlock) palletBlock.style.display = '';
                    }
                }
            }
        }
        
        // Обновляем доступность паллет
        if (palletRadio) {
            const palletLabel = palletRadio.closest('label');
            if (data.pallets_enabled) {
                palletRadio.disabled = false;
                if (palletLabel) {
                    palletLabel.style.opacity = '1';
                    palletLabel.style.pointerEvents = 'auto';
                    palletLabel.style.cursor = 'pointer';
                }
            } else {
                palletRadio.disabled = true;
                if (palletLabel) {
                    palletLabel.style.opacity = '0.5';
                    palletLabel.style.pointerEvents = 'none';
                    palletLabel.style.cursor = 'not-allowed';
                }
                // Если выбран недоступный тип, переключаем на доступный
                if (palletRadio.checked && boxRadio && !boxRadio.disabled) {
                    boxRadio.checked = true;
                    palletRadio.checked = false;
                    // Безопасный вызов updatePackaging
                    if (typeof updatePackaging === 'function') {
                        updatePackaging();
                    } else {
                        // Если функция недоступна, обновляем вручную
                        const boxTypeBlock = formElement.querySelector('#boxTypeBlock');
                        const boxSizeBlock = formElement.querySelector('#boxSizeBlock');
                        const palletBlock = formElement.querySelector('#palletInputBlock');
                        if (boxTypeBlock) boxTypeBlock.style.display = '';
                        if (boxSizeBlock) boxSizeBlock.style.display = '';
                        if (palletBlock) palletBlock.style.display = 'none';
                    }
                }
            }
        }
        
        // Если оба типа недоступны - показываем предупреждение и блокируем форму
        if ((!data.boxes_enabled && !data.pallets_enabled) && boxRadio && palletRadio) {
            console.error('Для этого города недоступны ни короба, ни паллеты');
            
            // Блокируем оба варианта
            boxRadio.disabled = true;
            palletRadio.disabled = true;
            
            // Показываем сообщение пользователю
            const statusEl = formElement.querySelector('#status');
            if (statusEl) {
                statusEl.textContent = 'Внимание: для этого города недоступны типы отправки. Обратитесь к администратору.';
                statusEl.style.color = 'red';
                statusEl.style.display = 'block';
            }
            
            // Блокируем кнопку отправки формы
            const submitBtn = formElement.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.title = 'Невозможно создать заявку: нет доступных типов отправки для этого города';
            }
        } else {
            // Если хотя бы один тип доступен, разблокируем кнопку
            const submitBtn = formElement.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.title = '';
            }
        }
    }).catch(err => {
        console.error('Ошибка при обновлении типов отправки:', err);
        enableAllPackagingTypes(formElement);
    });
}

/**
 * Разрешает все типы упаковки (используется по умолчанию или при ошибке)
 */
function enableAllPackagingTypes(formElement) {
    if (!formElement) return;
    
    const boxRadio = formElement.querySelector('input[name="packaging_type"][value="Box"]');
    const palletRadio = formElement.querySelector('input[name="packaging_type"][value="Pallet"]');
    
    [boxRadio, palletRadio].forEach(radio => {
        if (radio) {
            radio.disabled = false;
            const label = radio.closest('label');
            if (label) {
                label.style.opacity = '1';
                label.style.pointerEvents = 'auto';
                label.style.cursor = 'pointer';
            }
        }
    });
}

function hideRequestFormElement(element) {
    if (!element) return;
    element.classList.add(REQUEST_FORM_HIDDEN_CLASS);
}

function showRequestFormElement(element) {
    if (!element) return;
    element.classList.remove(REQUEST_FORM_HIDDEN_CLASS);
}



// 3️⃣ Показ/скрытие блоков по типу упаковки
function updatePackaging() {
    const selected = document.querySelector('input[name="packaging_type"]:checked');
    const pack = selected ? selected.value : 'Box';
    const boxTypeBlock = document.getElementById('boxTypeBlock');
    const boxSizeBlock = document.getElementById('boxSizeBlock');
    const customBlock = document.getElementById('customBoxFieldsBlock');
    const palletBlock = document.getElementById('palletInputBlock');

    if (pack === 'Box') {
        showRequestFormElement(boxTypeBlock);
        showRequestFormElement(boxSizeBlock);
        hideRequestFormElement(customBlock);
        hideRequestFormElement(palletBlock);
        updateBoxType();
    } else {
        hideRequestFormElement(boxTypeBlock);
        hideRequestFormElement(boxSizeBlock);
        hideRequestFormElement(customBlock);
        showRequestFormElement(palletBlock);
    }
}

// 4️⃣ Тип коробки: стандарт или свои
function updateBoxType() {
    const type = document.querySelector('input[name="box_type"]:checked').value;
    const sizeBlock = document.getElementById('boxSizeBlock');
    const customBlock = document.getElementById('customBoxFieldsBlock');
    if (type === 'standard') {
        hideRequestFormElement(sizeBlock);
        hideRequestFormElement(customBlock);
        ['box_length','box_width','box_height','customBoxGroupCount'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });
        const cf = document.getElementById('customBoxFields');
        if (cf) cf.innerHTML = '';
        if (typeof window.resetCustomBoxWizard === 'function') {
            window.resetCustomBoxWizard();
        }
    } else {
        hideRequestFormElement(sizeBlock);
        showRequestFormElement(customBlock);
        if (typeof window.resetCustomBoxWizard === 'function') {
            window.resetCustomBoxWizard();
        }
    }
}

// 5️⃣ Обработчики переключения
function setupPackagingToggle() {
    document.getElementsByName('packaging_type')
        .forEach(r => r.addEventListener('change', updatePackaging));
    document.getElementsByName('box_type')
        .forEach(r => r.addEventListener('change', updateBoxType));
    updatePackaging();
}

// 6️⃣ Генерация полей для своих коробов + привязка recalcBox
function normalizePreservedValues(fieldConfigs, preservedValues) {
    if (!preservedValues || typeof preservedValues !== 'object') {
        return null;
    }

    const normalized = {};
    let hasAny = false;

    fieldConfigs.forEach((field) => {
        const values = Array.isArray(preservedValues[field.key])
            ? preservedValues[field.key].map(value => `${value ?? ''}`)
            : [];
        if (values.length) {
            hasAny = true;
        }
        normalized[field.key] = values;
    });

    return hasAny ? normalized : null;
}

function generateBoxFields(count, preservedValues = null) {
    const block = document.getElementById("customBoxFields");
    if (!block) {
        return;
    }
    const fieldConfigs = [
        {
            key: 'length',
            name: 'box_length[]',
            label: 'Длина, см',
            placeholder: 'Например, 60',
            min: '1',
            step: '0.1',
        },
        {
            key: 'width',
            name: 'box_width[]',
            label: 'Ширина, см',
            placeholder: 'Например, 40',
            min: '1',
            step: '0.1',
        },
        {
            key: 'height',
            name: 'box_height[]',
            label: 'Высота, см',
            placeholder: 'Например, 30',
            min: '1',
            step: '0.1',
        },
        {
            key: 'count',
            name: 'box_count[]',
            label: 'Кол-во',
            placeholder: 'Например, 5',
            min: '1',
            step: '1',
        },
    ];

    const normalizedPreserved = normalizePreservedValues(fieldConfigs, preservedValues);

    const existingValues = normalizedPreserved || fieldConfigs.reduce((acc, field) => {
        acc[field.key] = Array.from(block.querySelectorAll(`input[name="${field.name}"]`)).map(input => input.value);
        return acc;
    }, {});

    if (count < 1 || count > 10) {
        block.innerHTML = '<p class="request-modal__warning request-form__warning form-error text-danger">Укажите от 1 до 10 групп</p>';
        return;
    }

    const html = Array.from({ length: count }, (_, groupIndex) => {
        const fieldsHtml = fieldConfigs.map((field) => [
            '          <label class="request-modal__box-field request-form__box-field">',
            `            <span class="request-form__box-field-title">${escapeHtmlContent(field.label)}</span>`,
            `            <input type="number" name="${escapeAttributeValue(field.name)}" placeholder="${escapeAttributeValue(field.placeholder)}" min="${escapeAttributeValue(field.min)}" step="${escapeAttributeValue(field.step)}" required class="request-modal__dimension-input request-form__dimension-input">`,
            '          </label>',
        ].join('\n')).join('\n');

        return `
      <div class="request-modal__box-group request-form__box-group box-group-item" data-group-index="${groupIndex}">
        <div class="request-modal__box-group-header request-form__box-group-header">
          <strong class="request-modal__box-group-title request-form__box-group-title">Группа ${groupIndex + 1}:</strong>
        </div>
        <div class="request-modal__box-group-actions request-form__box-group-actions">
          <button type="button" class="ghost-button request-form__remove-box-group" data-action="remove-box-group" data-group-index="${groupIndex}" aria-label="Удалить группу ${groupIndex + 1}">
            <svg class="request-form__remove-box-group-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
              <path d="M9 3h6l.75 2H21v2h-2v12a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V7H3V5h5.25L9 3Zm2 4v10h2V7h-2Z" fill="currentColor"/>
            </svg>
            <span class="request-form__remove-box-group-text">Удалить</span>
          </button>
        </div>
        <div class="request-modal__box-group-inputs request-form__box-group-inputs">
${fieldsHtml}
        </div>
      </div>
    `;
    }).join('');

    block.innerHTML = html;

    const inputs = fieldConfigs.reduce((acc, field) => {
        acc[field.key] = block.querySelectorAll(`input[name="${field.name}"]`);
        return acc;
    }, {});

    fieldConfigs.forEach(({ key }) => {
        inputs[key].forEach((input, index) => {
            if (existingValues[key] && existingValues[key][index] !== undefined) {
                input.value = existingValues[key][index];
            }
            if (typeof window.recalcBox === 'function') {
                input.addEventListener('input', window.recalcBox);
            }
        });
    });
}

// 🧭 Новый пошаговый мастер для «Своих размеров»
function initCustomBoxWizard() {
    const customBlock = document.getElementById('customBoxFieldsBlock');
    if (!customBlock) return;

    const fieldsContainer = document.getElementById('customBoxFields');
    const groupCountInput = document.getElementById('customBoxGroupCount');
    const groupCountDisplay = document.getElementById('customBoxGroupCountDisplay');

    const updateGroupCounter = (count) => {
        const numeric = Number.isFinite(count) ? count : Number(count);
        const normalized = Number.isFinite(numeric) && numeric > 0 ? Math.floor(numeric) : 0;

        if (groupCountInput) {
            groupCountInput.value = normalized > 0 ? String(normalized) : '';
        }

        if (groupCountDisplay) {
            groupCountDisplay.textContent = normalized > 0 ? String(normalized) : '0';
        }
    };

    const step1 = customBlock.querySelector('.wizard-step[data-step="1"]');
    const step2 = customBlock.querySelector('.wizard-step[data-step="2"]');
    const after = document.getElementById('wizardAfter');

    const nextBtn = document.getElementById('wizardNextBtn');
    const backBtn = document.getElementById('wizardBackBtn');
    const addBtn = document.getElementById('wizardAddBtn');
    const addMoreBtn = document.getElementById('wizardAddMoreBtn');

    const Lw = document.getElementById('wizard_box_length');
    const Ww = document.getElementById('wizard_box_width');
    const Hw = document.getElementById('wizard_box_height');
    const Cw = document.getElementById('wizard_box_count');

    const MAX_GROUPS = 10;
    const show = (el) => showRequestFormElement(el);
    const hide = (el) => hideRequestFormElement(el);

    if (fieldsContainer) {
        fieldsContainer.addEventListener('click', (event) => {
            const removeButton = event.target.closest('button[data-action="remove-box-group"]');
            if (!removeButton || !fieldsContainer.contains(removeButton)) {
                return;
            }

            event.preventDefault();

            const groupIndex = Number(removeButton.dataset.groupIndex);
            if (!Number.isInteger(groupIndex)) {
                return;
            }

            const collectValues = (selector) => Array.from(fieldsContainer.querySelectorAll(selector)).map(input => input.value);

            const lengths = collectValues('input[name="box_length[]"]');
            if (groupIndex < 0 || groupIndex >= lengths.length) {
                return;
            }

            const widths  = collectValues('input[name="box_width[]"]');
            const heights = collectValues('input[name="box_height[]"]');
            const counts  = collectValues('input[name="box_count[]"]');

            const removeAtIndex = (values) => {
                const copy = values.slice();
                copy.splice(groupIndex, 1);
                return copy;
            };

            const preserved = {
                length: removeAtIndex(lengths),
                width:  removeAtIndex(widths),
                height: removeAtIndex(heights),
                count:  removeAtIndex(counts),
            };

            const newGroupCount = preserved.count.length;
            updateGroupCounter(newGroupCount);

            if (newGroupCount > 0) {
                generateBoxFields(newGroupCount, preserved);
            } else {
                fieldsContainer.innerHTML = '';
            }

            const warn = document.getElementById('customBoxWarning');
            if (warn) {
                hide(warn);
            }

            if (typeof window.recalcBox === 'function') {
                window.recalcBox();
            }

            if (newGroupCount === 0) {
                resetWizardFields();
                showStep(1);
            } else {
                showStep('after');
            }
        });
    }

    function resetWizardFields() {
        if (Lw) Lw.value = '';
        if (Ww) Ww.value = '';
        if (Hw) Hw.value = '';
        if (Cw) Cw.value = '';
    }

    function showStep(step) {
        if (!step1 || !step2 || !after) return;
        if (step === 1) { show(step1); hide(step2); hide(after); }
        else if (step === 2) { hide(step1); show(step2); hide(after); }
        else if (step === 'after') { hide(step1); hide(step2); show(after); }
    }

    function getGroupsCount() {
        return fieldsContainer ? fieldsContainer.querySelectorAll('.box-group-item').length : 0;
    }

    function sumGroupCounts() {
        return Array.from(fieldsContainer.querySelectorAll('input[name="box_count[]"]'))
            .reduce((s, i) => s + (parseInt(i.value, 10) || 0), 0);
    }

    function totalBoxes() {
        const Cnt = document.getElementById('boxes');
        return parseInt(Cnt?.value, 10) || 0;
    }

    function addGroup(length, width, height, count) {
        const currentCount = getGroupsCount();
        const warn = document.getElementById('customBoxWarning');

        if (currentCount >= MAX_GROUPS) {
            if (warn) { warn.textContent = 'Максимум 10 групп размеров'; show(warn); }
            return;
        }

        const prospectiveSum = sumGroupCounts() + (parseInt(count, 10) || 0);
        if (totalBoxes() && prospectiveSum > totalBoxes()) {
            if (warn) { warn.textContent = 'Сумма количеств в группах не должна превышать общее количество коробов'; show(warn); }
            return;
        } else if (warn) {
            hide(warn);
        }

        const block = fieldsContainer;
        const oldLengths = Array.from(block.querySelectorAll('input[name="box_length[]"]')).map(i => i.value);
        const oldWidths  = Array.from(block.querySelectorAll('input[name="box_width[]"]')).map(i => i.value);
        const oldHeights = Array.from(block.querySelectorAll('input[name="box_height[]"]')).map(i => i.value);
        const oldCounts  = Array.from(block.querySelectorAll('input[name="box_count[]"]')).map(i => i.value);

        const newLengths = oldLengths.concat(String(length || ''));
        const newWidths  = oldWidths.concat(String(width || ''));
        const newHeights = oldHeights.concat(String(height || ''));
        const newCounts  = oldCounts.concat(String(count || ''));

        const newTotalGroups = newCounts.length;
        updateGroupCounter(newTotalGroups);

        generateBoxFields(newTotalGroups);

        const applyValues = (selector, values) => {
            Array.from(block.querySelectorAll(selector)).forEach((input, idx) => { input.value = values[idx] ?? ''; });
        };
        applyValues('input[name="box_length[]"]', newLengths);
        applyValues('input[name="box_width[]"]',  newWidths);
        applyValues('input[name="box_height[]"]', newHeights);
        applyValues('input[name="box_count[]"]',  newCounts);

        if (typeof window.recalcBox === 'function') window.recalcBox();
        showStep('after');
        resetWizardFields();
    }

    if (nextBtn) {
        nextBtn.addEventListener('click', () => {
            const l = parseFloat(Lw?.value), w = parseFloat(Ww?.value), h = parseFloat(Hw?.value);
            if (Number.isFinite(l) && l >= 1 && Number.isFinite(w) && w >= 1 && Number.isFinite(h) && h >= 1) {
                showStep(2);
                if (Cw) Cw.focus();
            } else {
                [Lw, Ww, Hw].forEach(el => el && el.dispatchEvent(new Event('input', { bubbles: true })));
            }
        });
    }

    if (backBtn) {
        backBtn.addEventListener('click', () => showStep(1));
    }

    if (addBtn) {
        addBtn.addEventListener('click', () => {
            const l = parseFloat(Lw?.value), w = parseFloat(Ww?.value), h = parseFloat(Hw?.value), c = parseInt(Cw?.value, 10);
            if (Number.isFinite(l) && l >= 1 && Number.isFinite(w) && w >= 1 && Number.isFinite(h) && h >= 1 && Number.isFinite(c) && c >= 1) {
                addGroup(l, w, h, c);
            } else {
                [Lw, Ww, Hw, Cw].forEach(el => el && el.dispatchEvent(new Event('input', { bubbles: true })));
            }
        });
    }

    if (addMoreBtn) {
        addMoreBtn.addEventListener('click', () => showStep(1));
    }

    // Экспорт для updateBoxType
    window.resetCustomBoxWizard = () => {
        resetWizardFields();
        showStep(1);
        updateGroupCounter(getGroupsCount());
    };

    // Инициализируем стартовое состояние
    window.resetCustomBoxWizard();
}

function collectCustomBoxGroups(form) {
    if (!form) return [];

    const safeNumber = (value) => {
        const num = Number(value);
        return Number.isFinite(num) ? num : null;
    };

    const collect = (name) => Array.from(form.querySelectorAll(`input[name="${name}"]`));
    const lengths = collect('box_length[]');
    const widths  = collect('box_width[]');
    const heights = collect('box_height[]');
    const counts  = collect('box_count[]');

    const groups = [];
    const groupSize = Math.min(lengths.length, widths.length, heights.length, counts.length);

    for (let i = 0; i < groupSize; i++) {
        const L = safeNumber(lengths[i].value);
        const W = safeNumber(widths[i].value);
        const H = safeNumber(heights[i].value);
        const C = safeNumber(counts[i].value);

        if (L > 0 && W > 0 && H > 0 && C > 0) {
            groups.push({ length: L, width: W, height: H, count: C });
        }
    }

    if (groups.length === 0) {
        const wizardLength = safeNumber(document.getElementById('wizard_box_length')?.value);
        const wizardWidth  = safeNumber(document.getElementById('wizard_box_width')?.value);
        const wizardHeight = safeNumber(document.getElementById('wizard_box_height')?.value);
        const wizardCount  = safeNumber(document.getElementById('wizard_box_count')?.value);

        if (wizardLength > 0 && wizardWidth > 0 && wizardHeight > 0 && wizardCount > 0) {
            groups.push({ length: wizardLength, width: wizardWidth, height: wizardHeight, count: wizardCount });
        }
    }

    return groups;
}

function buildFormDataWithCustomBoxes(form) {
    const rawFormData = new FormData(form);
    const boxType = rawFormData.get('box_type') || 'standard';

    // Добавляем маркетплейс из data-атрибута формы, если он не передан в полях
    // Это необходимо, так как маркетплейс хранится в data-marketplace, а не в скрытом поле
    if (!rawFormData.has('marketplace') && form.dataset?.marketplace) {
        rawFormData.append('marketplace', form.dataset.marketplace);
    }

    if (boxType !== 'custom') {
        return rawFormData;
    }

    const groups = collectCustomBoxGroups(form);
    if (groups.length === 0) {
        throw new Error('Добавьте хотя бы одну группу коробок со всеми размерами и количеством.');
    }

    const sanitized = new FormData();
    rawFormData.forEach((value, key) => {
        if (key === 'box_length[]' || key === 'box_width[]' || key === 'box_height[]' || key === 'box_count[]') {
            return;
        }
        sanitized.append(key, value);
    });
    
    // Убеждаемся, что marketplace добавлен и в sanitized FormData (для кастомных коробок)
    if (!sanitized.has('marketplace') && form.dataset?.marketplace) {
        sanitized.append('marketplace', form.dataset.marketplace);
    }

    groups.forEach((group) => {
        sanitized.append('box_length[]', String(group.length));
        sanitized.append('box_width[]',  String(group.width));
        sanitized.append('box_height[]', String(group.height));
        sanitized.append('box_count[]',  String(group.count));
    });

    return sanitized;
}

// 7️⃣ Триггер генерации своих коробов (сохранён для совместимости)
function setupBoxFieldsTrigger() {
    const qtyInput = document.getElementById("customBoxGroupCount");
    qtyInput?.addEventListener("change", () => {
        const cnt = parseInt(qtyInput.value) || 0;
        const display = document.getElementById('customBoxGroupCountDisplay');
        if (display) {
            display.textContent = cnt > 0 ? String(cnt) : '0';
        }
        generateBoxFields(cnt);
        if (typeof window.recalcBox === 'function') window.recalcBox();
    });
}

const STANDARD_BOX_DIMENSIONS_CM = Object.freeze([60, 40, 40]);
const STANDARD_BOX_DIM_TOLERANCE_CM = 0;
const STANDARD_BOX_MAX_TOTAL_DEVIATION_CM = 5;
const STANDARD_BOX_VOLUME_LITERS = (60 * 40 * 40) / 1000;

function parseNonNegativeNumber(value) {
    const numeric = Number(value);
    return Number.isFinite(numeric) && numeric >= 0 ? numeric : null;
}

function getGroupDimensionTolerance(group, key) {
    if (!group || typeof group !== 'object') {
        return 0;
    }

    const specificKeys = [
        `${key}Tolerance`,
        `${key}_tolerance`,
        `${key}Allow`,
        `${key}_allow`,
        `${key}Allowance`,
        `${key}_allowance`,
        `${key}Delta`,
        `${key}_delta`
    ];

    let specificTolerance = 0;
    for (const candidate of specificKeys) {
        const parsed = parseNonNegativeNumber(group?.[candidate]);
        if (parsed !== null) {
            specificTolerance = Math.max(specificTolerance, parsed);
        }
    }

    const generalKeys = [
        'tolerance',
        'tolerances',
        'dimensionTolerance',
        'dimensionsTolerance',
        'boxTolerance',
        'box_tolerance',
        'dimension_tolerance'
    ];

    let generalTolerance = 0;
    for (const candidate of generalKeys) {
        const parsed = parseNonNegativeNumber(group?.[candidate]);
        if (parsed !== null) {
            generalTolerance = Math.max(generalTolerance, parsed);
        }
    }

    return generalTolerance + specificTolerance;
}

function isStandardBoxDimensions(group, baseTolerance = STANDARD_BOX_DIM_TOLERANCE_CM) {
    if (!group || typeof group !== 'object') {
        return false;
    }

    const dimensionKeys = ['length', 'width', 'height'];
    const dimensions = [];

    for (const key of dimensionKeys) {
        const numeric = Number(group?.[key]);
        if (!Number.isFinite(numeric) || numeric <= 0) {
            return false;
        }
        const tolerance = getGroupDimensionTolerance(group, key);
        dimensions.push({ key, value: numeric, tolerance });
    }

    const sortedActual = dimensions.sort((a, b) => a.value - b.value);
    const sortedStandard = [...STANDARD_BOX_DIMENSIONS_CM].sort((a, b) => a - b);

    let cumulativeDeviation = 0;

    for (let index = 0; index < sortedActual.length; index += 1) {
        const dimension = sortedActual[index];
        const standardValue = sortedStandard[index];
        const deviation = Math.abs(dimension.value - standardValue);
        const allowed = Number.isFinite(dimension.tolerance) && dimension.tolerance > 0
            ? dimension.tolerance + baseTolerance
            : baseTolerance;
        const residual = Math.max(0, deviation - allowed);

        if (residual > STANDARD_BOX_MAX_TOTAL_DEVIATION_CM) {
            return false;
        }

        cumulativeDeviation += residual;
        if (cumulativeDeviation > STANDARD_BOX_MAX_TOTAL_DEVIATION_CM) {
            return false;
        }
    }

    return true;
}

function calculateCustomBoxTotals(boxGroups, basePrice, boxCoef = 1, perLiterOverride = null) {
    const effectiveCoef = boxCoef > 0 ? boxCoef : 1;
    const pricePerLiter = (typeof perLiterOverride === 'number' && perLiterOverride > 0)
        ? perLiterOverride
        : (STANDARD_BOX_VOLUME_LITERS > 0 ? basePrice / STANDARD_BOX_VOLUME_LITERS : 0);

    let totalVolumeLiters = 0;
    let rawPayment = 0;
    let totalBoxes = 0;

    boxGroups.forEach((group) => {
        if (!group) {
            return;
        }
        const length = Number(group.length) || 0;
        const width  = Number(group.width)  || 0;
        const height = Number(group.height) || 0;
        const count  = Number(group.count)  || 0;

        if (length <= 0 || width <= 0 || height <= 0 || count <= 0) {
            return;
        }

        const volumeLiters = (length * width * height) / 1000;
        if (volumeLiters <= 0) {
            return;
        }

        totalBoxes += count;
        totalVolumeLiters += volumeLiters * count;
        if (pricePerLiter > 0) {
            const groupCoef = isStandardBoxDimensions(group) ? 1 : effectiveCoef;
            rawPayment += volumeLiters * count * pricePerLiter * groupCoef;
        }
    });

    const roundedPayment = rawPayment > 0 ? Math.ceil(rawPayment) : 0;

    return {
        volumeLiters: totalVolumeLiters,
        volumeCubicMeters: totalVolumeLiters / 1000,
        rawPayment,
        roundedPayment,
        totalBoxes
    };
}

window.calculateCustomBoxTotals = calculateCustomBoxTotals;

// 8️⃣ Расчёт объёма и оплаты для коробок + установка цены паллет
function setupVolumeCalculator(basePrice = 500, perLiter = null, palletPrice = 1000, boxCoef = 1.15) {
    // 👇 Теперь записываем корректную глобальную переменную для калькулятора паллет
    window._pricePerPallet = palletPrice;

    const standardVolumeCubicMeters = STANDARD_BOX_VOLUME_LITERS / 1000;

    const L = document.getElementById('box_length'),
          W = document.getElementById('box_width'),
          H = document.getElementById('box_height'),
          Cnt = document.getElementById('boxes'),
          Vol = document.getElementById('box_volume'),
          Pay = document.getElementById('payment'),
          warning = document.getElementById('customBoxWarning'),
          getPack = () => document.querySelector('input[name="packaging_type"]:checked').value,
          getBoxType = () => document.querySelector('input[name="box_type"]:checked').value;

    const MIN_ERROR_CLASS = 'request-form__input-error';

    function validateMinValue(input) {
        if (!input) return false;

        const minAttr = input.getAttribute('min');
        if (!minAttr) {
            input.classList.remove(MIN_ERROR_CLASS);
            input.removeAttribute('aria-invalid');
            if (typeof input.setCustomValidity === 'function') {
                input.setCustomValidity('');
            }
            return false;
        }

        const minValue = parseFloat(minAttr);
        const valueStr = input.value;
        const hasValue = valueStr !== '';
        const numericValue = parseFloat(valueStr);
        const isNumber = Number.isFinite(numericValue);
        const isInvalid = hasValue && isNumber && numericValue < minValue;

        if (isInvalid) {
            input.classList.add(MIN_ERROR_CLASS);
            input.setAttribute('aria-invalid', 'true');
            if (typeof input.setCustomValidity === 'function') {
                input.setCustomValidity(`Минимальное значение ${minAttr}`);
            }
        } else {
            input.classList.remove(MIN_ERROR_CLASS);
            input.removeAttribute('aria-invalid');
            if (typeof input.setCustomValidity === 'function') {
                input.setCustomValidity('');
            }
        }

        return isInvalid;
    }

    window.recalcBox = function() {
        if (getBoxType() === 'custom') {
            const totalBoxes = parseInt(Cnt.value) || 0;
            const sumGroups = Array.from(document.getElementsByName('box_count[]'))
                .reduce((sum, el) => sum + (parseInt(el.value)||0), 0);
            if (sumGroups > totalBoxes) {
                showRequestFormElement(warning);
                Vol.textContent = '—';
                Pay.value = '';
                return;
            } else {
                hideRequestFormElement(warning);
            }
        }

        const fieldsToValidate = [
            L,
            W,
            H,
            Cnt,
            ...document.querySelectorAll('#customBoxFields input[type="number"]')
        ];

        let hasMinError = false;
        fieldsToValidate.forEach((input) => {
            if (validateMinValue(input)) {
                hasMinError = true;
            }
        });

        if (hasMinError) {
            if (Vol) {
                Vol.textContent = '—';
            }
            if (Pay) {
                Pay.value = '';
            }
            return;
        }

        let totalVol = 0;
        let totalCost = 0;
        const count = parseInt(Cnt.value) || 0;

        if (getPack() !== 'Box') return;

        if (getBoxType() === 'standard') {
            // ✅ Просто умножаем на цену за коробку
            totalCost = basePrice * count;
            totalVol = standardVolumeCubicMeters * count; // объём стандартных коробок
        } else {
            // 🧮 Нестандарт: считаем объём в литрах и применяем коэффициент
            const boxGroups = Array.from(document.querySelectorAll('#customBoxFields .box-group-item')).map((group) => ({
                length: group.querySelector('[name="box_length[]"]').value,
                width:  group.querySelector('[name="box_width[]"]').value,
                height: group.querySelector('[name="box_height[]"]').value,
                count:  group.querySelector('[name="box_count[]"]').value
            }));

            const totals = calculateCustomBoxTotals(boxGroups, basePrice, boxCoef, perLiter);
            totalVol = totals.volumeCubicMeters;
            totalCost = totals.rawPayment;
        }

        Vol.textContent = totalVol ? `${totalVol.toFixed(3)} м³` : '—';
        Pay.value = Math.ceil(totalCost);
    };

    [L, W, H, Cnt,
     ...document.getElementsByName('packaging_type'),
     ...document.getElementsByName('box_type')]
    .forEach(el => {
        if (!el) return;
        const ev = el.type === 'radio' ? 'change' : 'input';
        el.addEventListener(ev, window.recalcBox);
    });
    window.recalcBox();
}



// 9️⃣ Плавная наценка для палет
function getHeightMarkup(h) {
    if (h >= 160 && h <= 200) {
        return 1;
    }
    if (h < 160 && h >= 50) {
        // при 50 см: pct = 0.30; при 160 см: pct = 0
        const pct = ((160 - h) / 110) * 0.30;
        return 1 + pct;
    }
    if (h < 50) {
        return 1 + 0.30;
    }
    // h > 200
    if (h <= 220) {
        // при 200 см: pct = 0; при 220 см: pct = 0.30
        const pct = ((h - 200) / 20) * 0.30;
        return 1 + pct;
    }
    return 1 + 0.30;
}

function getWeightMarkup(w) {
    if (w <= 400) {
        return 1;
    }
    if (w <= 600) {
        // при 400 кг: pct = 0; при 600 кг: pct = 0.30
        const pct = ((w - 400) / 200) * 0.30;
        return 1 + pct;
    }
    return 1 + 0.30;
}
function calculatePalletCost() {
    let total = 0;
    const basePrice = window._pricePerPallet || 7000;
    document.querySelectorAll("#palletFields .pallet-item").forEach(row => {
        let h = parseFloat(row.querySelector(".pallet-height").value) || 0;
        let w = parseFloat(row.querySelector(".pallet-weight").value) || 0;
        // Ограничения
        if (h > 220) h = 220;
        if (w > 600) w = 600;
        if (h > 0 && w > 0) {
            total += basePrice * getHeightMarkup(h) * getWeightMarkup(w);
        }
    });
    document.getElementById("payment").value = Math.ceil(total);
}


// 10️⃣ Генерация полей для палет — обновлённая версия с автокоррекцией значений
function generatePalletFields(count) {
    const block = document.getElementById("palletFields");
    block.innerHTML = Array.from({ length: count }, (_, i) => `
      <div class="pallet-item">
        <strong>Палета ${i+1}</strong>
        <input
          type="number"
          class="pallet-height"
          name="pallet_height[]"
          min="1"
          max="220"
          placeholder="Высота, см"
          oninput="if (this.value > 220) this.value = 220; if (this.value < 1) this.value = 1;"
          onchange="calculatePalletCost()"
        >
        <input
          type="number"
          class="pallet-weight"
          name="pallet_weight[]"
          min="1"
          max="600"
          placeholder="Вес, кг"
          oninput="if (this.value > 600) this.value = 600; if (this.value < 1) this.value = 1;"
          onchange="calculatePalletCost()"
        >
      </div>
    `).join('');
}


// 11️⃣ Триггер палет
function setupPalletFieldsTrigger() {
    const packInputs   = document.getElementsByName("packaging_type");
    const qtyInput     = document.getElementById("boxes");
    const palletBlock  = document.getElementById("palletInputBlock");
    const warn         = document.getElementById("palletWarning");

    function update() {
        // Правильно получаем выбранный тип упаковки
        const selected = Array.from(packInputs).find(i => i.checked)?.value;
        const qty      = parseInt(qtyInput.value, 10) || 0;

        if (selected === "Pallet" && qty > 0 && qty <= 20) {
            showRequestFormElement(palletBlock);
            hideRequestFormElement(warn);
            generatePalletFields(qty);
            calculatePalletCost();
        } else {
            hideRequestFormElement(palletBlock);
            if (selected === "Pallet" && qty > 20) {
                showRequestFormElement(warn);
            } else {
                hideRequestFormElement(warn);
            }
        }
    }

    qtyInput?.addEventListener("input", update);
    Array.from(packInputs).forEach(i => i.addEventListener("change", update));

    // Обрабатываем начальное состояние сразу
    update();
}
// 12️⃣ Модальное окно успешной заявки
function showSuccessModal(qrText, paymentAmount, paymentMethod = 'cash', paymentQr = '', paymentUrl = '', modalIdOverride, paymentExternalId = '') {
    const lastModalId = typeof modalIdOverride === 'string' && modalIdOverride
        ? modalIdOverride
        : (typeof window !== 'undefined' && window.__lastRequestFormModalId) || 'requestModal';
    const modal = lastModalId ? document.getElementById(lastModalId) : null;

    if (modal) {
        if (typeof modal._legacyCleanup === 'function') {
            try {
                modal._legacyCleanup();
            } catch (cleanupError) {
                console.warn('showSuccessModal: ошибка при выполнении _legacyCleanup', cleanupError);
            }
        }

        modal.classList.remove('active', 'show', 'open', 'modal-open');
        modal.style.display = 'none';

        const { requestFormContentId } = modal.dataset || {};
        let content = null;
        if (requestFormContentId) {
            const datasetContent = document.getElementById(requestFormContentId);
            if (datasetContent && modal.contains(datasetContent)) {
                content = datasetContent;
            }
        }
        if (!content) {
            content = modal.querySelector('#requestModalContent');
        }
        if (content) {
            content.innerHTML = '';
        }
    }

    document.body.classList.remove('modal-open');

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.insertAdjacentHTML('beforeend', `
<style>
.modal-overlay {
  position: fixed; top: 0; left: 0; width: 100%; height: 100%;
  background: rgba(15, 23, 42, 0.7);
  backdrop-filter: blur(8px);
  display: flex; align-items: center; justify-content: center;
  z-index: 9999;
  animation: fadeIn 0.3s ease;
}
@keyframes fadeIn {
  from { opacity: 0; }
  to { opacity: 1; }
}
@keyframes slideUp {
  from {
    opacity: 0;
    transform: translateY(20px) scale(0.95);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}
.modal-content {
    max-width: 520px;
    width: 95%;
    padding: 0;
    box-sizing: border-box;
    background: #ffffff;
    border-radius: clamp(16px, 3vw, 24px);
    position: relative;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    animation: slideUp 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
    overflow: hidden;
}
.modal-header.success-header {
    margin: 0;
    padding: clamp(28px, 5vw, 36px) clamp(24px, 4vw, 32px) clamp(20px, 3vw, 24px);
    background: linear-gradient(135deg, #28C76F 0%, #22A55E 100%);
    color: #ffffff;
    position: relative;
}
.modal-header.success-header::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: url('data:image/svg+xml,<svg width="100" height="100" xmlns="http://www.w3.org/2000/svg"><circle cx="10" cy="10" r="1" fill="rgba(255,255,255,0.1)"/><circle cx="50" cy="50" r="1.5" fill="rgba(255,255,255,0.08)"/><circle cx="90" cy="20" r="1" fill="rgba(255,255,255,0.1)"/></svg>');
    opacity: 0.3;
    pointer-events: none;
}
.modal-header.success-header h2 {
    margin: 0;
    font-size: clamp(20px, 4vw, 26px);
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 12px;
    position: relative;
    z-index: 1;
}
.modal-header.success-header h2::before {
    content: '✓';
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: clamp(40px, 7vw, 52px);
    height: clamp(40px, 7vw, 52px);
    background: rgba(255, 255, 255, 0.25);
    border-radius: 50%;
    font-size: clamp(20px, 4vw, 28px);
    font-weight: 700;
    flex-shrink: 0;
}
.modal-body {
    display: flex !important;
    flex-direction: column !important;
    gap: clamp(20px, 4vw, 28px);
    align-items: center;
    overflow-x: hidden !important;
    overflow-y: visible;
    width: 100%;
    box-sizing: border-box;
    padding: clamp(24px, 4vw, 32px);
}
.close-button {
    position: absolute;
    top: clamp(16px, 3vw, 20px);
    right: clamp(16px, 3vw, 20px);
    width: 36px;
    height: 36px;
    background: rgba(255, 255, 255, 0.2);
    border: 1px solid rgba(255, 255, 255, 0.3);
    border-radius: 50%;
    cursor: pointer;
    font-size: 24px;
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s ease;
    z-index: 2;
    line-height: 1;
    padding: 0;
}
.close-button:hover {
    background: rgba(255, 255, 255, 0.3);
    transform: rotate(90deg) scale(1.1);
}
.qr-success-box {
    padding: 16px;
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    border: 2px solid #f0f0f0;
    display: inline-block;
}
.payment-card {
    width: 100%;
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: clamp(20px, 4vw, 28px);
    box-sizing: border-box;
}
.payment-title {
    margin: 0 0 16px 0;
    font-size: clamp(16px, 3vw, 18px);
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 8px;
}
.payment-amount {
    margin: 12px 0;
    font-size: clamp(14px, 2.5vw, 16px);
    color: #475569;
    display: flex;
    align-items: baseline;
    gap: 8px;
}
.payment-amount strong {
    color: #1e293b;
}
.payment-amount #modalPaymentSum {
    font-size: clamp(24px, 5vw, 32px);
    font-weight: 800;
    color: #28C76F;
}
.payment-status {
    margin: 12px 0;
    font-size: clamp(14px, 2.5vw, 15px);
    color: #64748b;
    display: flex;
    align-items: center;
    gap: 8px;
}
.pay-status-pending {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    background: rgba(251, 191, 36, 0.15);
    border: 1px solid rgba(251, 191, 36, 0.3);
    border-radius: 20px;
    color: #d97706;
    font-weight: 600;
    font-size: 13px;
}
.pay-status-pending::before {
    content: '⏱';
    font-size: 14px;
}
.pay-status-paid {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    background: rgba(40, 199, 111, 0.15);
    border: 1px solid rgba(40, 199, 111, 0.3);
    border-radius: 20px;
    color: #059669;
    font-weight: 600;
    font-size: 13px;
}
.pay-status-paid::before {
    content: '✓';
    font-size: 14px;
}
.payment-actions {
    margin-top: 20px;
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.primary-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    width: 100%;
    padding: clamp(14px, 3vw, 18px) clamp(20px, 4vw, 28px);
    background: linear-gradient(135deg, #28C76F 0%, #22A55E 100%);
    color: #ffffff;
    border: none;
    border-radius: 12px;
    font-size: clamp(15px, 3vw, 17px);
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
    box-shadow: 0 10px 25px rgba(40, 199, 111, 0.3);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}
.primary-button::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
    transition: left 0.5s ease;
}
.primary-button:hover::before {
    left: 100%;
}
.primary-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 15px 35px rgba(40, 199, 111, 0.4);
}
.primary-button:active {
    transform: translateY(0);
}
.payment-hint {
    margin: 16px 0 0 0;
    font-size: clamp(12px, 2vw, 13px);
    color: #64748b;
    line-height: 1.6;
    text-align: center;
    padding: 12px;
    background: rgba(148, 163, 184, 0.1);
    border-radius: 10px;
}
@media (max-width: 480px) {
    .modal-content {
        width: 100% !important;
        max-width: 100%;
        min-height: 100vh;
        min-height: 100dvh;
        border-radius: 0;
        display: flex;
        flex-direction: column;
    }
    .modal-body {
        gap: 20px;
        padding: 24px 20px;
        flex: 1;
    }
    .qr-success-box {
        padding: 12px;
    }
    .qr-success-box img {
        width: 180px !important;
        height: 180px !important;
    }
    .payment-card {
        padding: 20px;
    }
}
</style>`);

    let paymentBlockHtml = '';
    const normalizedPaymentUrl = `${paymentUrl ?? ''}`.trim();

    if (paymentMethod === 'sbp') {
        const hasLink = normalizedPaymentUrl !== '';
        const statusId = `payStatus-${Math.random().toString(16).slice(2)}`;
        paymentBlockHtml = `
    <div class="payment-card">
      <p class="payment-title">💳 Оплата онлайн (СБП)</p>
      <p class="payment-amount"><strong>Сумма к оплате:</strong> <span id="modalPaymentSum">${paymentAmount}</span> ₽</p>
      <p class="payment-status">Статус: <span id="${statusId}" class="pay-status-pending">Не оплачено</span></p>
      <div class="payment-actions">
        <a class="primary-button" ${hasLink ? `href="${normalizedPaymentUrl}"` : 'href="#"'} target="_blank" rel="noopener" ${!hasLink ? 'onclick="alert(\'Ссылка на оплату временно недоступна. Обновите страницу или свяжитесь с поддержкой.\'); return false;"' : ''}>
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 3h18v18"/>
            <path d="M21 3L10 14"/>
            <path d="M14 3h7v7"/>
          </svg>
          Оплатить
        </a>
      </div>
      ${!hasLink ? `<p style="color:#f59e0b;text-align:center;padding:12px;background:rgba(245,158,11,0.1);border-radius:8px;margin-top:12px;font-size:13px;">⚠️ Ссылка на оплату ещё не получена. Попробуйте обновить страницу через несколько секунд.</p>` : ''}
      <p class="payment-hint">💡 Ссылка действует ограниченное время. После оплаты статус обновится автоматически.</p>
    </div>`;
    } else {
        paymentBlockHtml = `
    <div class="payment-card">
      <p class="payment-title">💵 Оплата наличными</p>
      <p class="payment-amount"><strong>Сумма к оплате:</strong> <span id="modalPaymentSum">${paymentAmount}</span> ₽</p>
      <p class="payment-hint">💡 Оплата будет произведена при приёмке груза.</p>
    </div>`;
    }

    overlay.insertAdjacentHTML('beforeend', `
<div class="modal-content" onclick="event.stopPropagation()">
  <div class="modal-header success-header">
    <h2>Заявка успешно создана!</h2>
    <button type="button" class="close-button legacy-success-close">×</button>
  </div>
  <div class="modal-body">
    <div style="text-align:center;width:100%;">
      <p style="font-weight:600;font-size:clamp(14px,2.5vw,16px);color:#475569;margin:0 0 16px 0;">📱 QR-код заявки для менеджера приёмки</p>
      <div id="qrCodeSuccess" class="qr-success-box"></div>
    </div>
    ${paymentBlockHtml}
    ${paymentMethod === 'sbp' ? '<p style="color:#64748b;font-size:clamp(12px,2vw,13px);text-align:center;margin:0;padding:12px 16px;background:rgba(251,191,36,0.1);border-radius:10px;border:1px солид rgba(251,191,36,0.2);">⚠️ После оплаты покажите чек менеджеру приёмки для подтверждения.</p>' : ''}
  </div>
</div>`);

    document.body.appendChild(overlay);

    let autoCheckInterval = null;

    let cleanup = () => {
        if (autoCheckInterval) {
            clearInterval(autoCheckInterval);
            autoCheckInterval = null;
        }
        overlay.remove();
        if (typeof window.loadOrders === 'function') {
            try {
                window.loadOrders();
            } catch (err) {
                console.warn('loadOrders() завершился с ошибкой:', err);
            }
        }
    };

    const closeBtn = overlay.querySelector('.legacy-success-close');
    if (closeBtn) {
        closeBtn.addEventListener('click', cleanup, { once: true });
    }

    overlay.addEventListener('click', (ev) => {
        if (!ev.target.closest('.modal-content')) {
            cleanup();
        }
    });

    const qrContainer = overlay.querySelector('#qrCodeSuccess');
    if (qrContainer) {
        new QRCode(qrContainer, { text: qrText, width: 200, height: 200 });
    }

    // Автоматическая проверка статуса оплаты для СБП
    const statusId = paymentMethod === 'sbp' ? overlay.querySelector('[id^="payStatus-"]')?.id : null;
    const statusEl = statusId ? overlay.querySelector(`#${statusId}`) : null;

    if (paymentMethod === 'sbp' && statusEl && paymentExternalId) {
        // Функция проверки статуса
        const checkPaymentStatus = async () => {
            try {
                const resp = await fetch(`../get_payment_status.php?external_id=${encodeURIComponent(paymentExternalId)}`);
                const data = await resp.json();

                if (!resp.ok || !data.success) {
                    return false;
                }

                const rawStatus = (data.status || '').toLowerCase();
                if (rawStatus === 'paid') {
                    statusEl.textContent = 'Оплачено';
                    statusEl.classList.remove('pay-status-pending');
                    statusEl.classList.add('pay-status-paid');

                    // Остановить автопроверку при успешной оплате
                    if (autoCheckInterval) {
                        clearInterval(autoCheckInterval);
                        autoCheckInterval = null;
                    }

                    // Показать уведомление об успешной оплате
                    const paymentCard = overlay.querySelector('.payment-card');
                    if (paymentCard) {
                        const successMsg = document.createElement('p');
                        successMsg.style.cssText = 'color:#059669;font-size:14px;text-align:center;margin:16px 0 0 0;padding:12px 16px;background:rgba(40,199,111,0.15);border-radius:10px;border:1px solid rgba(40,199,111,0.3);font-weight:600;';
                        successMsg.textContent = '✓ Оплата успешно получена!';
                        paymentCard.appendChild(successMsg);
                    }

                    return true;
                }
                return false;
            } catch (err) {
                console.warn('Ошибка проверки статуса оплаты:', err);
                return false;
            }
        };

        // Первая проверка через 5 секунд
        setTimeout(checkPaymentStatus, 5000);

        // Затем проверяем каждые 10 секунд
        autoCheckInterval = setInterval(checkPaymentStatus, 10000);
    }
}

// Экспортируем функцию глобально для использования в других частях приложения
if (typeof window !== 'undefined') {
    window.showSuccessModal = showSuccessModal;
}

/**
 * 🔹 Получение человекочитаемого адреса по координатам для забора груза
 * Работает БЕЗ API‑ключа Яндекса:
 *   - использует публичный геокодер Nominatim (OpenStreetMap)
 *   - при неудаче возвращает "lat, lon" как запасной вариант
 */
async function resolvePickupAddress(lat, lon) {
    const addressEl = document.getElementById('pickupAddress');
    let address = '';

    const url =
        'https://nominatim.openstreetmap.org/reverse?format=json' +
        '&lat=' + encodeURIComponent(lat) +
        '&lon=' + encodeURIComponent(lon) +
        '&accept-language=ru&addressdetails=1';

    try {
        const resp = await fetch(url, {
            headers: {
                'Accept': 'application/json'
            }
        });

        if (resp.ok) {
            const data = await resp.json();
            if (data && data.address) {
                const a = data.address;
                const city =
                    a.city || a.town || a.village || a.settlement || a.municipality || '';
                const street =
                    a.road || a.pedestrian || a.footway || a.street || a.highway || '';
                const house = a.house_number || a.building || '';

                const parts = [];
                if (city)  parts.push('г. ' + city);
                if (street) parts.push('ул. ' + street);
                if (house) parts.push(house);

                if (parts.length) {
                    address = parts.join(', ');
                }
            }

            if (!address && data && data.display_name) {
                address = data.display_name;
            }
        } else {
            console.warn('[Геокодирование] Nominatim HTTP error:', resp.status);
        }
    } catch (err) {
        console.warn('[Геокодирование] Ошибка запроса Nominatim:', err);
    }

    if (!address || !address.trim()) {
        address = `${lat}, ${lon}`;
    }

    const finalAddress = address.trim();
    if (addressEl) {
        addressEl.value = finalAddress;
    }

    console.log('[Геокодирование] Итоговый адрес для водителя:', finalAddress);
    return finalAddress;
}

let pickupMapInstance;
let pickupPlacemark;
let pickupMapInitPromise = null;

const YMAPS_READY_TIMEOUT = 10000;
const YMAPS_READY_CHECK_INTERVAL = 150;

function waitForYmapsGlobal(timeoutMs = YMAPS_READY_TIMEOUT, intervalMs = YMAPS_READY_CHECK_INTERVAL) {
  return new Promise((resolve, reject) => {
    const hasYmaps = () => typeof window !== 'undefined'
      && typeof window.ymaps !== 'undefined'
      && typeof window.ymaps.ready === 'function';

    if (hasYmaps()) {
      resolve(window.ymaps);
      return;
    }

    const deadline = Date.now() + Math.max(timeoutMs, 0);

    (function check() {
      if (hasYmaps()) {
        resolve(window.ymaps);
        return;
      }
      if (Date.now() > deadline) {
        reject(new Error('Глобальный объект ymaps ещё не готов'));
        return;
      }
      setTimeout(check, Math.max(intervalMs, 50));
    })();
  });
}

async function initPickupMap() {
  const mapElement = document.getElementById('pickupMap');
  if (!mapElement) {
    throw new Error('Контейнер карты забора не найден в DOM');
  }

  const currentContainer = pickupMapInstance
    && pickupMapInstance.container
    && typeof pickupMapInstance.container.getElement === 'function'
    ? pickupMapInstance.container.getElement()
    : null;

  if (pickupMapInstance && currentContainer !== mapElement) {
    try {
      if (typeof pickupMapInstance.destroy === 'function') {
        pickupMapInstance.destroy();
      }
    } catch (err) {
      console.warn('Ошибка при уничтожении предыдущего экземпляра карты забора:', err);
    }
    pickupMapInstance = null;
    pickupPlacemark = null;
    pickupMapInitPromise = null;
    if (typeof window !== 'undefined') {
      window.__pickupMapInited = false;
    }
  }

  if (pickupMapInstance) {
    if (typeof window !== 'undefined') {
      window.__pickupMapInited = true;
    }
    return pickupMapInstance;
  }

  if (pickupMapInitPromise) {
    return pickupMapInitPromise;
  }

  const createMap = () => new Promise((resolve, reject) => {
    try {
      ymaps.ready(() => {
        try {
          if (pickupMapInstance) {
            if (typeof window !== 'undefined') {
              window.__pickupMapInited = true;
            }
            resolve(pickupMapInstance);
            return;
          }

          const targetElement = document.getElementById('pickupMap');
          if (!targetElement) {
            throw new Error('Контейнер карты забора не найден в DOM');
          }

          const latEl      = document.getElementById('pickupLat');
          const lngEl      = document.getElementById('pickupLng');
          const routeBlock = document.getElementById('routeBlock');
          const yLink      = document.getElementById('routeLinkYandex');
          const gLink      = document.getElementById('routeLinkGoogle');
          const copyBtn    = document.getElementById('routeCopyBtn');

          pickupMapInstance = new ymaps.Map(targetElement, {
            center: [43.251900, 46.603400], // центр по умолчанию
            zoom: 12,
            controls: ['zoomControl']
          });
          setTimeout(() => pickupMapInstance.container.fitToViewport(), 0);

          function setPlacemark(coords) {
            if (pickupPlacemark) {
              pickupPlacemark.geometry.setCoordinates(coords);
            } else {
              pickupPlacemark = new ymaps.Placemark(coords, {}, { preset: 'islands#redIcon' });
              pickupMapInstance.geoObjects.add(pickupPlacemark);
            }
          }

          async function updateLinks(coords) {
            const lat = Number(coords[0]).toFixed(6);
            const lon = Number(coords[1]).toFixed(6);

            if (latEl) latEl.value = lat;
            if (lngEl) lngEl.value = lon;

            // 🔹 Получаем человекочитаемый адрес без API‑ключа Яндекса
            const address = await resolvePickupAddress(lat, lon);
            const addressInput = document.getElementById('pickupAddress');
            if (addressInput) {
              addressInput.value = address;
            }

            const yUrl = `https://yandex.ru/maps/?from=api-maps`
              + `&ll=${encodeURIComponent(lon)},${encodeURIComponent(lat)}`
              + `&mode=routes&rtext=~${encodeURIComponent(lat)},${encodeURIComponent(lon)}`
              + `&rtt=auto&z=14`;

            const gUrl = `https://www.google.com/maps/dir/?api=1`
              + `&destination=${encodeURIComponent(lat)},${encodeURIComponent(lon)}`
              + `&travelmode=driving`;

            if (yLink) {
              yLink.href = yUrl;
              yLink.textContent = 'Открыть в Яндекс.Картах';
            }
            if (gLink) {
              gLink.href = gUrl;
              gLink.textContent = 'Открыть в Google Maps';
            }
            if (routeBlock) {
              showRequestFormElement(routeBlock);
            }

            if (copyBtn) {
              copyBtn.onclick = () => {
                const textToCopy = address ? `${address}\n${yUrl}` : yUrl;
                navigator.clipboard.writeText(textToCopy).then(() => {
                  copyBtn.textContent = 'Скопировано!';
                  setTimeout(() => {
                    copyBtn.textContent = 'Копировать';
                  }, 1200);
                }).catch(err => {
                  console.warn('Не удалось скопировать в буфер обмена:', err);
                });
              };
            }
          }

          pickupMapInstance.events.add('click', (e) => {
            const coords = e.get('coords');
            setPlacemark(coords);
            updateLinks(coords);
          });

          if (typeof window !== 'undefined') {
            window.__pickupMapInited = true;
          }
          resolve(pickupMapInstance);
        } catch (innerErr) {
          reject(innerErr);
        }
      });
    } catch (err) {
      reject(err);
    }
  });

  pickupMapInitPromise = (async () => {
    await waitForYmapsGlobal();
    return createMap();
  })();

  try {
    return await pickupMapInitPromise;
  } catch (err) {
    pickupMapInitPromise = null;
    if (typeof window !== 'undefined') {
      window.__pickupMapInited = false;
    }
    throw err;
  }
}

async function initializeForm() {
    const form = document.getElementById('dataForm');
    if (!form) {
        // Если форма ещё не загружена — повторим после DOMContentLoaded
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initializeForm);
        }
        return;
    }

    if (form.dataset?.initialized === 'true') {
        return;
    }

    // 1) Предзаполнение и настройка переключателей
    preloadUserDataIntoForm();
    setupPackagingToggle();
    setupPalletFieldsTrigger();
    setupBoxFieldsTrigger();
    initCustomBoxWizard(); // 🔹 новый мастер для «Своих размеров»

    const toTrimmedString = (value) => {
        if (value === null || value === undefined) {
            return '';
        }
        return `${value}`.trim();
    };

    const cityField = document.getElementById('cityField');
    const warehouseField = document.getElementById('warehouses');
    const directionField = document.getElementById('directionField');
    const cityDependentContainer = document.getElementById('cityDependentFields');

    const resolveWarehouseValue = () => {
        if (warehouseField && typeof warehouseField.value === 'string' && warehouseField.value.trim()) {
            return warehouseField.value;
        }
        if (directionField && typeof directionField.value === 'string' && directionField.value.trim()) {
            return directionField.value;
        }
        if (form.dataset?.scheduleWarehouse) {
            return form.dataset.scheduleWarehouse;
        }
        if (form.dataset?.initialWarehouse) {
            return form.dataset.initialWarehouse;
        }
        return '';
    };

    const resolvedCity = toTrimmedString(
        (cityField && typeof cityField.value === 'string' && cityField.value)
            ? cityField.value
            : form.dataset?.scheduleCity || form.dataset?.initialCity || ''
    );

    const resolvedWarehouse = normalizeWarehouseValue(
        toTrimmedString(resolveWarehouseValue())
    );

    const applyPickupAvailability = (cityName) => {
        if (!pickupCheckbox) {
            return;
        }

        const normalizedCity = `${cityName ?? ''}`
            .replace(/\s+/g, '')
            .toLowerCase();
        const pickupDisabledCities = new Set(['астрахань']);
        const shouldDisablePickup = pickupDisabledCities.has(normalizedCity);
        const noticeId = 'pickupDisabledNotice';
        let noticeElement = document.getElementById(noticeId);

        if (shouldDisablePickup) {
            pickupCheckbox.checked = false;
            pickupCheckbox.disabled = true;

            if (addressFields) {
                hideRequestFormElement(addressFields);
            }

            if (phoneInput) {
                phoneInput.removeAttribute('required');
            }

            if (typeof resetMapFields === 'function') {
                resetMapFields();
            } else if (resetMapFields) {
                resetMapFields();
            }

            if (!noticeElement) {
                noticeElement = document.createElement('p');
                noticeElement.id = noticeId;
                noticeElement.className = 'request-modal__warning';
                noticeElement.textContent = 'Забор груза в выбранном городе недоступен.';

                const container = pickupCheckbox.closest('.form-group')
                    || pickupCheckbox.closest('.request-modal__field')
                    || pickupCheckbox.parentElement
                    || form;
                if (container) {
                    container.appendChild(noticeElement);
                }
            } else {
                noticeElement.style.display = '';
                noticeElement.textContent = 'Забор груза в выбранном городе недоступен.';
            }
            return;
        }

        pickupCheckbox.disabled = false;

        if (pickupCheckbox.checked) {
            if (addressFields) {
                showRequestFormElement(addressFields);
            }
            if (phoneInput) {
                phoneInput.required = true;
            }
        } else {
            if (addressFields) {
                hideRequestFormElement(addressFields);
            }
            if (phoneInput) {
                phoneInput.removeAttribute('required');
            }
        }

        if (noticeElement) {
            noticeElement.remove();
        }
    };

    if (typeof window !== 'undefined') {
        window.__applyPickupAvailability = applyPickupAvailability;

        if (typeof window.setupCitySelector === 'function' && !window.setupCitySelector.__pickupAvailabilityPatched) {
            const originalSetupCitySelector = window.setupCitySelector;
            const patchedSetupCitySelector = function patchedSetupCitySelector(options = {}) {
                const nextOptions = { ...options };
                const originalOnCityChange = nextOptions.onCityChange;
                nextOptions.onCityChange = (value, ...rest) => {
                    applyPickupAvailability(value);
                    try {
                        const maybePromise = updatePaymentAvailabilityForCity(value);
                        if (maybePromise && typeof maybePromise.catch === 'function') {
                            maybePromise.catch((err) => console.warn('Ошибка обновления доступности оплаты по городу:', err));
                        }
                    } catch (err) {
                        console.warn('Не удалось запустить обновление доступности оплаты:', err);
                    }
                    if (typeof originalOnCityChange === 'function') {
                        return originalOnCityChange(value, ...rest);
                    }
                    return undefined;
                };
                return originalSetupCitySelector.call(this, nextOptions);
            };
            patchedSetupCitySelector.__pickupAvailabilityPatched = true;
            window.setupCitySelector = patchedSetupCitySelector;
        }
    }

    if (cityField) {
        cityField.value = resolvedCity;
    }
    if (warehouseField) {
        warehouseField.value = resolvedWarehouse;
    }
    if (directionField) {
        directionField.value = resolvedWarehouse;
    }

    updateDirectionSummary(resolvedCity, resolvedWarehouse);

    if (cityDependentContainer) {
        showRequestFormElement(cityDependentContainer);
        cityDependentContainer.removeAttribute('aria-hidden');

        const interactiveElements = cityDependentContainer.querySelectorAll('input, select, textarea, button');
        interactiveElements.forEach((element) => {
            if (!element) {
                return;
            }
            if (element.type === 'hidden' || element.dataset?.cityLockIgnore === 'true') {
                return;
            }

            const shouldRemainDisabled = element.dataset?.cityLockWasDisabled === 'true';
            element.disabled = shouldRemainDisabled;
            if (!shouldRemainDisabled) {
                element.removeAttribute('disabled');
            }
            delete element.dataset.cityLockWasDisabled;
        });
    }

    try {
        await updateTariffFor(resolvedCity, resolvedWarehouse);
    } catch (err) {
        console.warn('Не удалось применить тариф после инициализации формы:', err);
    }

    try {
        await updatePaymentAvailabilityForCity(resolvedCity);
    } catch (err) {
        console.warn('Не удалось обновить доступность оплаты по городу при инициализации:', err);
    }

    // 4) Обработка отправки формы
    if (form.dataset.sbpSubmitBound === '1') {
        return; // защита от двойного навешивания слушателя (дублирующие скрипты/инициализации)
    }
    form.dataset.sbpSubmitBound = '1';

    let isSubmitting = false;
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (isSubmitting) {
            return;
        }
        isSubmitting = true;

        const status = document.getElementById('status');
        const btn = form.querySelector('button[type="submit"]');

        // Проверка координат, если выбран забор груза
        const pickCb   = document.getElementById('pickupCheckbox');
        const latInput = document.getElementById('pickupLat');
        const lngInput = document.getElementById('pickupLng');
        const addressInput = document.getElementById('pickupAddress');

        const ensurePickupAddressFilled = async () => {
            if (!pickCb || !pickCb.checked) {
                return;
            }
            const currentAddress = addressInput && addressInput.value ? addressInput.value.trim() : '';
            const latVal = latInput ? latInput.value.trim() : '';
            const lngVal = lngInput ? lngInput.value.trim() : '';
            if (!addressInput || !latVal || !lngVal || currentAddress) {
                return;
            }
            try {
                const resolved = await resolvePickupAddress(latVal, lngVal);
                addressInput.value = resolved || `${latVal}, ${lngVal}`;
            } catch (err) {
                console.warn('?ç ‘??ø>?‘?‘? óøõ‘??‘?ø ?>‘? ?øü?ç? ?ø??óø:', err);
                addressInput.value = `${latVal}, ${lngVal}`;
            }
        };

        try {
            if (pickCb && pickCb.checked) {
                if (!window.__pickupMapInited) {
                    try {
                        await initPickupMap();
                    } catch (err) {
                        console.warn('Не удалось инициализировать карту перед проверкой координат:', err);
                    }
                }
                const lat = latInput ? latInput.value.trim() : '';
                const lng = lngInput ? lngInput.value.trim() : '';
                if (!lat || !lng) {
                    if (status) {
                        status.textContent = 'Пожалуйста, выберите точку на карте';
                        status.style.color = 'red';
                    }
                    return;
                }
            }

            if (btn) { btn.disabled = true; btn.textContent = 'Отправка...'; }
            try {
                // Отправляем напрямую в корень (иначе resolveFormPath может дать /client/js/log_data.php на проде)
                await ensurePickupAddressFilled();
                const submitUrl = '/log_data.php';
                const formData = buildFormDataWithCustomBoxes(form);

                if (pickCb && pickCb.checked) {
                    const latValForSubmit = formData.get('pickup_lat') || (latInput ? latInput.value.trim() : '');
                    const lngValForSubmit = formData.get('pickup_lng') || (lngInput ? lngInput.value.trim() : '');
                    const addrValForSubmit = (addressInput && addressInput.value ? addressInput.value.trim() : '') ||
                        (document.getElementById('pickupAddressText')?.textContent?.trim() || '');
                    if (addrValForSubmit) {
                        formData.set('pickup_address', addrValForSubmit);
                    } else if (latValForSubmit && lngValForSubmit) {
                        formData.set('pickup_address', `${latValForSubmit}, ${lngValForSubmit}`);
                    }
                }

                // Логируем данные забора груза
                const pickupAddress = formData.get('pickup_address');
                const pickupLat = formData.get('pickup_lat');
                const pickupLng = formData.get('pickup_lng');
                console.log('[Отправка формы] Данные забора груза:');
                console.log('  - pickup_address:', pickupAddress || '(пусто)');
                console.log('  - pickup_lat:', pickupLat || '(пусто)');
                console.log('  - pickup_lng:', pickupLng || '(пусто)');

                const res    = await fetch(submitUrl, { method: 'POST', body: formData });
                const result = await res.json();
                if (result && result.status === 'success') {
                    const pay = document.getElementById('payment');
                    showSuccessModal(result.qr_code, pay ? pay.value : '', result.payment_type || 'cash', result.qr_base64 || '', result.pay_url || '', result.modal_id, result.payment_external_id || '');
                } else {
                    if (status) {
                        status.textContent = `⚠️ Ошибка: ${result && result.message ? result.message : 'Неизвестная ошибка'}`;
                        status.style.color = 'red';
                    }
                }
            } catch (err) {
                if (status) {
                    status.textContent = err?.message ? String(err.message) : 'Ошибка подключения: неизвестная ошибка';
                    status.style.color = 'red';
                }
            }
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'Отправить'; }
            isSubmitting = false;
        }
    });

    // 5) Логика «Забрать груз» (карта + номер телефона)
    const pickupCheckbox = document.getElementById('pickupCheckbox');
    const addressFields  = document.getElementById('pickupAddressFields');
    const phoneInput     = document.getElementById('clientPhone');
    const latInput       = document.getElementById('pickupLat');
    const lngInput       = document.getElementById('pickupLng');
    if (phoneInput) phoneInput.required = pickupCheckbox && pickupCheckbox.checked;

    // безопасный сброс полей карты
    const resetMapFields = () => {
        if (latInput) latInput.value = '';
        if (lngInput) lngInput.value = '';
        // routeBlock просто скрываем — ссылки пересчитаются при следующем клике по карте
        const rb = document.getElementById('routeBlock');
        if (rb) hideRequestFormElement(rb);
    };

    if (pickupCheckbox) {
        const ensurePickupMapReady = () => {
            return initPickupMap()
                .then(() => {
                    setTimeout(() => {
                        if (pickupMapInstance && pickupMapInstance.container) {
                            pickupMapInstance.container.fitToViewport();
                        }
                    }, 0);
                })
                .catch((err) => {
                    console.warn('Не удалось инициализировать карту забора:', err);
                });
        };

        pickupCheckbox.addEventListener('change', () => {
            if (pickupCheckbox.checked) {
                if (addressFields) showRequestFormElement(addressFields);
                if (phoneInput) phoneInput.required = true;
                ensurePickupMapReady();
            } else {
                if (addressFields) hideRequestFormElement(addressFields);
                if (phoneInput) phoneInput.required = false;
                resetMapFields();
            }
        });

        // если галочка уже была выставлена при рендере — сразу покажем блок и инициализируем карту
        if (pickupCheckbox.checked) {
            if (addressFields) showRequestFormElement(addressFields);
            if (phoneInput) phoneInput.required = true;
            ensurePickupMapReady();
        }

        applyPickupAvailability(resolvedCity);
    }

    form.dataset.initialized = 'true';
}

window.initializeForm = initializeForm;

initializeForm();
