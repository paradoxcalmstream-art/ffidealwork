// receiver.js - Основная логика интерфейса приёмщика

// Константы
const SUCCESS_MESSAGE_DISPLAY_TIME = 10000; // Время отображения сообщения об успехе (мс)
const FBS_SUCCESS_MESSAGE_DISPLAY_TIME = 3000; // Время отображения сообщения об успехе FBS (мс)
const HISTORY_PAGE_LIMIT = 50; // Количество записей на странице истории
const MAX_PHONE_DIGITS = 12; // Максимальное количество цифр в телефоне (с учётом +7)
const MIN_PHONE_DIGITS = 11; // Минимальное количество цифр в телефоне

// Переменные для работы с филиалами
let branchInitPromise = null;
const BRANCH_STORAGE_KEY = 'receiver_branch_code';
const BRANCH_INFO_STORAGE_KEY = 'receiver_branch_info';
const BRANCH_OPTIONS_STORAGE_KEY = 'receiver_branch_options';

// Функция логирования для приёмщика (глобальная для использования в scan.js)
// Оптимизировано: логируем только ошибки и предупреждения, ограничиваем размер данных
window.logReceiverEvent = async function logReceiverEvent(blockType, eventType, message, data = {}) {
    // Логируем только ошибки и предупреждения (не логируем success и info)
    if (eventType !== 'error' && eventType !== 'warning') {
        return; // Пропускаем успешные операции и информационные сообщения
    }
    
    try {
        const startTime = performance.now();
        const branchCode = safeGetLocalStorage(BRANCH_STORAGE_KEY);
        
        // Ограничиваем размер данных для экономии места
        function limitDataSize(obj, maxSize = 1000) {
            if (!obj) return null;
            const json = JSON.stringify(obj);
            if (json.length <= maxSize) return obj;
            // Если данные слишком большие, оставляем только ключи
            if (typeof obj === 'object' && !Array.isArray(obj)) {
                const limited = {};
                for (const key in obj) {
                    if (Object.prototype.hasOwnProperty.call(obj, key)) {
                        limited[key] = typeof obj[key] === 'object' ? '[object]' : String(obj[key]).substring(0, 100);
                    }
                }
                return limited;
            }
            return { truncated: true, original_size: json.length };
        }
        
        // Ограничиваем error_stack (максимум 5KB вместо 65KB)
        let errorStack = data.error_stack || null;
        if (errorStack && errorStack.length > 5000) {
            errorStack = errorStack.substring(0, 5000) + '... [truncated]';
        }
        
        const logData = {
            block_type: blockType,
            event_type: eventType,
            message: message,
            request_data: limitDataSize(data.request_data, 1000), // Максимум 1KB
            response_data: limitDataSize(data.response_data, 1000), // Максимум 1KB
            error_stack: errorStack, // Максимум 5KB
            order_id: data.order_id || null,
            shipment_id: data.shipment_id || null,
            branch_code: branchCode || null,
            duration_ms: data.duration_ms || null,
            // Упрощаем browser_info - только самое необходимое
            browser_info: {
                userAgent: navigator.userAgent ? navigator.userAgent.substring(0, 200) : null, // Ограничиваем до 200 символов
                platform: navigator.platform || null
                // Убираем screenWidth, screenHeight, language - не критично
            }
        };

        const response = await fetch('../api/receiver_log.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(logData)
        });

        const duration = Math.round(performance.now() - startTime);
        
        // Логируем только ошибки отправки лога, чтобы не зациклиться
        if (!response.ok && duration > 1000) {
            console.warn('Медленная отправка лога:', duration + 'ms');
        }
    } catch (err) {
        // Игнорируем ошибки логирования, чтобы не ломать основной функционал
        console.warn('Не удалось отправить лог:', err);
    }
}

// Функции для работы с localStorage (безопасные)
function safeSetLocalStorage(key, value) {
    try {
        localStorage.setItem(key, value);
    } catch (error) {
        console.warn('Не удалось сохранить в localStorage:', error);
    }
}

function safeGetLocalStorage(key) {
    try {
        return localStorage.getItem(key);
    } catch (error) {
        console.warn('Не удалось прочитать из localStorage:', error);
        return null;
    }
}

function safeRemoveLocalStorage(key) {
    try {
        localStorage.removeItem(key);
    } catch (error) {
        console.warn('Не удалось удалить из localStorage:', error);
    }
}

// Утилитарные функции для безопасной работы с API
async function safeFetchJSON(url, options = {}) {
    try {
        const response = await fetch(url, options);
        
        // Проверяем, что запрос не был отменен
        if (options.signal && options.signal.aborted) {
            throw new Error('Запрос отменен');
        }
        
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        
        const text = await response.text();
        if (!text || text.trim() === '') {
            throw new Error('Пустой ответ от сервера');
        }
        
        return JSON.parse(text);
    } catch (error) {
        if (error.name === 'AbortError') {
            throw error; // Пробрасываем отмену запроса
        }
        throw error;
    }
}

// Валидация телефона
// Возвращает объект { valid: boolean, message?: string }
function validatePhone(phone) {
    if (!phone || typeof phone !== 'string') {
        return { valid: false, message: 'Пожалуйста, введите телефон отправителя.' };
    }
    
    // Убираем форматирование для проверки (оставляем только цифры)
    const phoneDigits = phone.replace(/\D/g, '');
    
    if (phoneDigits.length < MIN_PHONE_DIGITS || phoneDigits.length > MAX_PHONE_DIGITS) {
        return { valid: false, message: 'Пожалуйста, введите корректный номер телефона (10 цифр после +7).' };
    }
    
    // Проверяем, что номер начинается с 7 (после +7)
    if (phoneDigits.length === MAX_PHONE_DIGITS && !phoneDigits.startsWith('7')) {
        return { valid: false, message: 'Пожалуйста, введите корректный номер телефона.' };
    }
    
    return { valid: true };
}

// Маска ввода телефона с префиксом +7
function initPhoneMask(inputId) {
    const input = document.getElementById(inputId);
    if (!input) return;
    
    // Устанавливаем начальное значение +7
    if (!input.value || input.value.trim() === '') {
        input.value = '+7';
    }
    
    // При фокусе - если поле пустое или не начинается с +7, устанавливаем +7
    input.addEventListener('focus', function() {
        if (!this.value || !this.value.startsWith('+7')) {
            this.value = '+7';
            // Устанавливаем курсор после +7
            setTimeout(() => {
                this.setSelectionRange(2, 2);
            }, 0);
        }
    });
    
    // При вводе - обрабатываем только цифры после +7
    input.addEventListener('input', function(e) {
        let value = this.value;
        
        // Если пользователь пытается удалить +7, восстанавливаем
        if (!value.startsWith('+7')) {
            // Если начинается с 7, заменяем на +7
            if (value.startsWith('7')) {
                value = '+7' + value.substring(1);
            } else if (value.startsWith('8')) {
                // Если начинается с 8, заменяем на +7
                value = '+7' + value.substring(1);
            } else {
                // Иначе добавляем +7 в начало
                value = '+7' + value.replace(/\D/g, '');
            }
        }
        
        // Оставляем только +7 и цифры после него
        const digits = value.replace(/\D/g, '');
        let phoneDigits = '';
        if (digits.startsWith('7')) {
            phoneDigits = digits.substring(1); // Убираем первую 7
        } else if (digits.startsWith('8')) {
            phoneDigits = digits.substring(1); // Убираем первую 8
        } else {
            phoneDigits = digits;
        }
        
        // Ограничиваем до 10 цифр (после +7)
        phoneDigits = phoneDigits.substring(0, 10);
        
        // Сохраняем позицию курсора ДО изменения
        const cursorPos = this.selectionStart;
        const oldLength = this.value.length;
        
        // Форматируем: +7 (XXX) XXX-XX-XX
        let formatted = '+7';
        if (phoneDigits.length > 0) {
            formatted += ' (' + phoneDigits.substring(0, 3);
        }
        if (phoneDigits.length > 3) {
            formatted += ') ' + phoneDigits.substring(3, 6);
        }
        if (phoneDigits.length > 6) {
            formatted += '-' + phoneDigits.substring(6, 8);
        }
        if (phoneDigits.length > 8) {
            formatted += '-' + phoneDigits.substring(8, 10);
        }
        
        this.value = formatted;
        
        // Восстанавливаем позицию курсора с учётом изменений
        setTimeout(() => {
            const newLength = this.value.length;
            const lengthDiff = newLength - oldLength;
            // Вычисляем новую позицию курсора с учётом форматирования
            let newCursorPos = cursorPos + lengthDiff;
            // Ограничиваем позицию курсора в пределах значения (минимум после +7)
            newCursorPos = Math.max(2, Math.min(newCursorPos, this.value.length));
            this.setSelectionRange(newCursorPos, newCursorPos);
        }, 0);
    });
    
    // При вставке - обрабатываем как ввод
    input.addEventListener('paste', function(e) {
        e.preventDefault();
        const pasted = (e.clipboardData || window.clipboardData).getData('text');
        // Оставляем только цифры
        const digits = pasted.replace(/\D/g, '');
        if (digits.length > 0) {
            // Если начинается с 7 или 8, убираем первую цифру
            const phoneDigits = digits.startsWith('7') || digits.startsWith('8') 
                ? digits.substring(1) 
                : digits;
            // Ограничиваем до 10 цифр
            const limitedDigits = phoneDigits.substring(0, 10);
            // Форматируем
            let formatted = '+7';
            if (limitedDigits.length > 0) {
                formatted += ' (' + limitedDigits.substring(0, 3);
            }
            if (limitedDigits.length > 3) {
                formatted += ') ' + limitedDigits.substring(3, 6);
            }
            if (limitedDigits.length > 6) {
                formatted += '-' + limitedDigits.substring(6, 8);
            }
            if (limitedDigits.length > 8) {
                formatted += '-' + limitedDigits.substring(8, 10);
            }
            this.value = formatted;
            // Устанавливаем курсор в конец
            this.setSelectionRange(this.value.length, this.value.length);
        }
    });
    
    // При потере фокуса - если только +7, оставляем как есть (для валидации)
    input.addEventListener('blur', function() {
        if (this.value === '+7' || this.value === '+7 ') {
            // Оставляем +7 для валидации
            this.value = '+7';
        }
    });
}

// Заполнение select филиалами
function populateBranchSelect(selectEl, options, selectedCode) {
    if (!selectEl) return;
    selectEl.innerHTML = '';

    if (!Array.isArray(options) || options.length === 0) {
        const option = document.createElement('option');
        option.value = '';
        option.textContent = 'Нет филиалов';
        selectEl.appendChild(option);
        selectEl.disabled = true;
        return;
    }

    options.forEach((optionData) => {
        const option = document.createElement('option');
        option.value = optionData.code;
        option.textContent = optionData.name;
        selectEl.appendChild(option);
    });

    if (selectedCode && options.some((item) => item.code === selectedCode)) {
        selectEl.value = selectedCode;
    } else if (options.length > 0) {
        selectEl.value = options[0].code;
    }
}

// Инициализация состояния филиала
async function initBranchState() {
    if (branchInitPromise) {
        return branchInitPromise;
    }

    branchInitPromise = (async () => {
        const branchSelect = document.getElementById('branchSelect');
        if (branchSelect && !branchSelect.dataset.branchListenerAttached) {
            branchSelect.addEventListener('change', handleBranchSelectChange);
            branchSelect.dataset.branchListenerAttached = 'true';
        }

        let payload = null;

        try {
            const response = await fetch('../get_branch.php', { credentials: 'include' });
            const data = await response.json().catch(() => null);
            if (response.ok && data && data.success) {
                payload = data;
            } else if (data && data.message) {
                console.error('Не удалось получить данные филиалов:', data.message);
            }
        } catch (error) {
            console.error('Ошибка запроса текущего филиала:', error);
        }

        if (payload) {
            const options = Array.isArray(payload.options) ? payload.options : [];
            window.branchOptions = options;
            if (payload.branch) {
                window.currentBranch = payload.branch;
            }

            if (window.currentBranch && window.currentBranch.code) {
                safeSetLocalStorage(BRANCH_STORAGE_KEY, window.currentBranch.code);
                safeSetLocalStorage(BRANCH_INFO_STORAGE_KEY, JSON.stringify(window.currentBranch));
            }
            if (options.length) {
                safeSetLocalStorage(BRANCH_OPTIONS_STORAGE_KEY, JSON.stringify(options));
            }

            if (branchSelect) {
                populateBranchSelect(branchSelect, options, window.currentBranch ? window.currentBranch.code : null);
                const canChange = Boolean(payload.can_change);
                branchSelect.disabled = !canChange;
                branchSelect.classList.toggle('branch-select--readonly', !canChange);
            }

            dispatchBranchChangedEvent();
            return;
        }

        // Fallback на localStorage
        const storedOptionsRaw = safeGetLocalStorage(BRANCH_OPTIONS_STORAGE_KEY);
        if (storedOptionsRaw) {
            try {
                const storedOptions = JSON.parse(storedOptionsRaw);
                if (Array.isArray(storedOptions)) {
                    window.branchOptions = storedOptions;
                }
            } catch (error) {
                console.warn('Не удалось прочитать сохранённые варианты филиалов:', error);
                safeRemoveLocalStorage(BRANCH_OPTIONS_STORAGE_KEY);
            }
        }

        const storedBranchRaw = safeGetLocalStorage(BRANCH_INFO_STORAGE_KEY);
        let storedBranch = null;
        if (storedBranchRaw) {
            try {
                const parsed = JSON.parse(storedBranchRaw);
                if (parsed && typeof parsed === 'object') {
                    storedBranch = parsed;
                }
            } catch (error) {
                console.warn('Не удалось прочитать сохранённый филиал:', error);
                safeRemoveLocalStorage(BRANCH_INFO_STORAGE_KEY);
            }
        }

        if (!storedBranch) {
            const storedCode = safeGetLocalStorage(BRANCH_STORAGE_KEY);
            if (storedCode && Array.isArray(window.branchOptions)) {
                storedBranch = window.branchOptions.find((item) => item.code === storedCode) || null;
            }
        }

        if (branchSelect && Array.isArray(window.branchOptions) && window.branchOptions.length > 0) {
            populateBranchSelect(branchSelect, window.branchOptions, storedBranch ? storedBranch.code : null);
        }

        if (storedBranch) {
            window.currentBranch = storedBranch;
            dispatchBranchChangedEvent();
        }
    })();

    return branchInitPromise;
}

// Обработчик изменения филиала
async function handleBranchSelectChange(event) {
    const selectEl = event.currentTarget;
    const newCode = selectEl.value;
    const previousCode = window.currentBranch ? window.currentBranch.code : '';

    if (!newCode || newCode === previousCode) {
        return;
    }

    selectEl.disabled = true;

    try {
        const response = await fetch('../set_branch.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify({ branch: newCode }),
        });

        const data = await response.json().catch(() => null);

        if (!response.ok || !data || !data.success) {
            const errorMessage = (data && data.message) ? data.message : 'Не удалось сменить филиал.';
            throw new Error(errorMessage);
        }

        const options = Array.isArray(data.options) ? data.options : window.branchOptions;
        window.branchOptions = options;
        if (options && options.length) {
            safeSetLocalStorage(BRANCH_OPTIONS_STORAGE_KEY, JSON.stringify(options));
        }

        window.currentBranch = data.branch || null;
        if (window.currentBranch && window.currentBranch.code) {
            safeSetLocalStorage(BRANCH_STORAGE_KEY, window.currentBranch.code);
            safeSetLocalStorage(BRANCH_INFO_STORAGE_KEY, JSON.stringify(window.currentBranch));
        }

        populateBranchSelect(selectEl, window.branchOptions, window.currentBranch ? window.currentBranch.code : newCode);
        selectEl.disabled = false;
        selectEl.classList.remove('branch-select--readonly');

        dispatchBranchChangedEvent();
    } catch (error) {
        console.error('Ошибка смены филиала:', error);
        alert(error.message || 'Не удалось сменить филиал.');
        selectEl.value = previousCode;
        selectEl.disabled = false;
        if (!selectEl.disabled) {
            selectEl.classList.remove('branch-select--readonly');
        }
    }
}

// Событие изменения филиала
function dispatchBranchChangedEvent() {
    if (!window.currentBranch) {
        return;
    }
    const event = new CustomEvent('branchChanged', {
        detail: { branch: window.currentBranch }
    });
    document.dispatchEvent(event);
}

// Переключение вкладок
document.addEventListener('DOMContentLoaded', function() {
    initTabs();
    initQRScanner();
    // Инициализация ручной приёмки происходит при первом открытии вкладки
    // initFBS() удалена - инициализация происходит при первом открытии вкладки
    initBranchState(); // Инициализация филиала
});

// Функция очистки активных запросов
function cleanupActiveRequests() {
    if (currentCityRequest) {
        currentCityRequest.abort();
        currentCityRequest = null;
    }
    if (currentWarehouseRequest) {
        currentWarehouseRequest.abort();
        currentWarehouseRequest = null;
    }
}

function initTabs() {
    const tabs = document.querySelectorAll('.receiver-tab');
    const contents = document.querySelectorAll('.receiver-content');

    tabs.forEach(tab => {
        tab.addEventListener('click', function() {
            const targetTab = this.dataset.tab;

            // Отменяем активные запросы при переключении вкладок
            // (защита от обновления DOM неактивной формы)
            cleanupActiveRequests();

            // Убираем активность со всех вкладок и контента
            tabs.forEach(t => t.classList.remove('active'));
            contents.forEach(c => c.classList.remove('active'));

            // Активируем выбранную вкладку и контент
            this.classList.add('active');
            const targetContent = document.getElementById(targetTab + 'Content');
            if (targetContent) {
                targetContent.classList.add('active');
            }

            // Инициализация контента при первом открытии
            if (targetTab === 'manual' && !document.getElementById('manualReceptionContainer').dataset.loaded) {
                loadManualReception();
            } else if (targetTab === 'fbs' && !document.getElementById('fbsReceptionContainer').dataset.loaded) {
                loadFBSReception();
            } else if (targetTab === 'history' && !document.getElementById('receiverHistoryContainer').dataset.loaded) {
                loadReceiverHistory();
            }
        });
    });
}

// ===== QR Сканер =====
function initQRScanner() {
    const startBtn = document.getElementById('startScannerBtn');
    const stopBtn = document.getElementById('stopScannerBtn');
    const statusEl = document.getElementById('scannerStatus');
    const readerEl = document.getElementById('reader');

    if (startBtn) {
        startBtn.addEventListener('click', function() {
            if (typeof startScanner === 'function') {
                startScanner();
                startBtn.style.display = 'none';
                if (stopBtn) stopBtn.style.display = 'flex';
                if (statusEl) statusEl.textContent = 'Сканер активен';
            } else {
                console.error('startScanner не найден - проверьте подключение scan.js');
            }
        });
    }

    if (stopBtn) {
        stopBtn.addEventListener('click', function() {
            if (typeof stopScanner === 'function') {
                stopScanner();
                startBtn.style.display = 'flex';
                stopBtn.style.display = 'none';
                if (statusEl) statusEl.textContent = '';
                if (readerEl) readerEl.innerHTML = '';
            } else {
                console.error('stopScanner не найден - проверьте подключение scan.js');
            }
        });
    }
}

// ===== Ручная приёмка =====

// Контроллеры для отмены устаревших запросов (защита от race conditions)
let currentCityRequest = null;
let currentWarehouseRequest = null;

// Функции для показа/скрытия индикаторов загрузки
function showLoading(selectElement, placeholder = 'Загрузка...') {
    if (!selectElement) return;
    selectElement.disabled = true;
    selectElement.innerHTML = `<option value="">${placeholder}</option>`;
    selectElement.classList.add('loading');
}

function hideLoading(selectElement) {
    if (!selectElement) return;
    selectElement.classList.remove('loading');
}

function loadManualReception() {
    const container = document.getElementById('manualReceptionContainer');
    if (!container || container.dataset.loaded) return;
    container.dataset.loaded = 'true';

    container.innerHTML = `
        <form id="manualReceptionForm" class="reception-form">
            <div class="form-group">
                <label class="form-label" for="marketplaceSelect">Маркетплейс</label>
                <select class="select-field" id="marketplaceSelect" name="marketplace" required>
                    <option value="">Загрузка...</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="citySelect">Город отправления</label>
                <select class="select-field" id="citySelect" name="city" disabled required>
                    <option value="">Выберите маркетплейс сначала</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="warehouseSelect">Склад (направление)</label>
                <select class="select-field" id="warehouseSelect" name="warehouses" disabled required>
                    <option value="">Выберите город сначала</option>
                </select>
            </div>

            <div class="form-group" id="dateGroup" style="display:none;">
                <label class="form-label" for="dateSelect">Дата сдачи</label>
                <select class="select-field" id="dateSelect" name="date"></select>
            </div>

            <input type="hidden" id="scheduleId" name="schedule_id">
            <input type="hidden" id="directionInput" name="direction">
            <input type="hidden" id="dateOfDeliveryInput" name="date_of_delivery">

            <div class="form-group">
                <label class="form-label" for="ipInput">ИП</label>
                <input type="text" class="input-field" id="ipInput" name="ip" required placeholder="Введите ИП">
            </div>

            <div class="form-group">
                <label class="form-label" for="senderPhone">Телефон отправителя</label>
                <input type="tel" class="input-field" id="senderPhone" name="sender" required placeholder="+7 (___) ___-__-__" value="+7">
            </div>

            <div class="form-group">
                <label class="form-label" for="shipmentType">Тип отправки</label>
                <select class="select-field" id="shipmentType" name="packaging_type" required>
                    <option value="">Выберите тип</option>
                    <option value="Box">Короба</option>
                    <option value="Pallet">Паллеты</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="boxes">Количество мест/паллет</label>
                <input type="number" class="input-field" id="boxes" name="boxes" min="1" required placeholder="1">
            </div>

            <div class="form-group">
                <label class="form-label" for="paymentAmount">Сумма оплаты (₽)</label>
                <input type="number" class="input-field" id="paymentAmount" name="payment" step="0.01" min="0" inputmode="decimal" required placeholder="0.00">
            </div>

            <div class="form-group">
                <label class="form-label" for="discountPercent">Скидка/наценка (%)</label>
                <input type="number" class="input-field" id="discountPercent" name="discount_percent" step="0.1" inputmode="decimal" placeholder="0.0">
                <span class="form-hint">Положительное значение = наценка, отрицательное = скидка (например: 10 = +10%, -5 = -5%)</span>
            </div>

            <div class="form-group">
                <label class="form-label" for="paymentType">Способ оплаты</label>
                <select class="select-field" id="paymentType" name="payment_type" required>
                    <option value="">Выберите способ оплаты</option>
                    <option value="Наличные">Наличные</option>
                    <option value="Онлайн(СБП)">Онлайн(СБП)</option>
                    <option value="Долг">Долг</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="commentInput">Комментарий</label>
                <textarea class="input-field" id="commentInput" name="comment" rows="3" placeholder="Опционально"></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Фотографии</label>
                <div class="photo-upload" id="photoUploadArea">
                    <i class="fas fa-camera" style="font-size: 24px; color: var(--text-muted); margin-bottom: 8px;"></i>
                    <div style="font-size: 14px; color: var(--text-secondary);">Нажмите для добавления фото</div>
                </div>
                <input type="file" id="filePhotos" name="photos[]" accept="image/*" multiple style="display:none" capture="environment">
                <div id="photoPreview" class="photo-preview"></div>
            </div>

            <div id="manualStatus" class="status-message" style="display:none;"></div>

            <button type="submit" class="btn-primary">
                <i class="fas fa-check"></i>
                <span>Отправить заявку</span>
            </button>
        </form>
    `;

    // Инициализация формы
    initManualReceptionForm();
}

function initManualReceptionForm() {
    // Загрузка маркетплейсов
    loadMarketplaces();

    // Обработка фото
    const photoUploadArea = document.getElementById('photoUploadArea');
    const filePhotos = document.getElementById('filePhotos');
    const photoPreview = document.getElementById('photoPreview');

    if (photoUploadArea && filePhotos) {
        photoUploadArea.addEventListener('click', () => filePhotos.click());
        filePhotos.addEventListener('change', handlePhotoSelect);
    }
    
    // Инициализация обработчиков удаления фото
    initPhotoRemovalHandlers();

    // Обработка отправки формы
    const form = document.getElementById('manualReceptionForm');
    if (form) {
        form.addEventListener('submit', handleManualReceptionSubmit);
    }
    
    // Обработчик для выбора даты
    const dateSelect = document.getElementById('dateSelect');
    if (dateSelect) {
        dateSelect.onchange = handleDateChange;
    }
    
    // Обработчики для автоматического пересчёта стоимости
    const shipmentType = document.getElementById('shipmentType');
    const boxesInput = document.getElementById('boxes');
    const discountPercentInput = document.getElementById('discountPercent');
    
    if (shipmentType) {
        shipmentType.addEventListener('change', updateManualReceptionCost);
    }
    
    if (boxesInput) {
        boxesInput.addEventListener('input', updateManualReceptionCost);
    }
    
    if (discountPercentInput) {
        discountPercentInput.addEventListener('input', updateManualReceptionCost);
    }
    
    // Защита от перезаписи ручных изменений в paymentAmount
    const paymentAmountInput = document.getElementById('paymentAmount');
    if (paymentAmountInput) {
        paymentAmountInput.addEventListener('input', function() {
            this.dataset.manual = '1';
        });
        paymentAmountInput.addEventListener('focus', function() {
            // При фокусе тоже помечаем как ручное изменение
            this.dataset.manual = '1';
        });
    }
    
    // Инициализация маски телефона
    initPhoneMask('senderPhone');
}

function handlePhotoSelect(e) {
    const files = Array.from(e.target.files);
    const preview = document.getElementById('photoPreview');
    if (!preview) return;

    preview.innerHTML = '';
    files.forEach((file, index) => {
        const reader = new FileReader();
        reader.onload = function(e) {
            const div = document.createElement('div');
            div.className = 'photo-preview-item';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'remove-photo';
            button.dataset.photoIndex = index;
            button.innerHTML = '<i class="fas fa-times"></i>';
            div.innerHTML = `<img src="${e.target.result}" alt="Preview ${index + 1}">`;
            div.appendChild(button);
            preview.appendChild(div);
        };
        reader.readAsDataURL(file);
    });
}

// Обработчик удаления фото через делегирование событий
function initPhotoRemovalHandlers() {
    const photoPreview = document.getElementById('photoPreview');
    if (photoPreview && !photoPreview.dataset.handlerAttached) {
        photoPreview.addEventListener('click', function(e) {
            const removeBtn = e.target.closest('.remove-photo');
            if (removeBtn) {
                e.preventDefault();
                const index = parseInt(removeBtn.dataset.photoIndex, 10);
                if (!isNaN(index)) {
                    removePhoto(index);
                }
            }
        });
        photoPreview.dataset.handlerAttached = 'true';
    }
}

function removePhoto(index) {
    const input = document.getElementById('filePhotos');
    if (!input) return;
    
    const dt = new DataTransfer();
    Array.from(input.files).forEach((file, i) => {
        if (i !== index) dt.items.add(file);
    });
    input.files = dt.files;
    handlePhotoSelect({ target: input });
}

// Загрузка маркетплейсов
async function loadMarketplaces() {
    const select = document.getElementById('marketplaceSelect');
    if (!select) return;
    
    try {
        const data = await safeFetchJSON('../filter_options.php?action=marketplaces');
        
        // Проверка структуры ответа
        if (!data || typeof data !== 'object') {
            console.error('Некорректная структура ответа:', data);
            select.innerHTML = '<option value="">Ошибка: некорректный ответ сервера</option>';
            return;
        }
        
        // Проверка на ошибку от сервера
        if (data.success === false) {
            select.innerHTML = `<option value="">Ошибка: ${data.message || 'Не удалось загрузить маркетплейсы'}</option>`;
            console.error('Ошибка загрузки маркетплейсов:', data.message || data);
            return;
        }
        
        // Извлекаем массив маркетплейсов из ответа
        const marketplaces = Array.isArray(data.marketplaces) ? data.marketplaces : [];
        
        select.innerHTML = '<option value="">Выберите маркетплейс</option>';
        
        if (marketplaces.length === 0) {
            select.innerHTML = '<option value="">Маркетплейсы не найдены</option>';
            console.warn('Маркетплейсы не найдены в ответе:', data);
            return;
        }
        
        marketplaces.forEach(marketplace => {
            if (marketplace && typeof marketplace === 'string') {
                const option = document.createElement('option');
                option.value = marketplace;
                option.textContent = marketplace;
                select.appendChild(option);
            }
        });
        
        // Обработка выбора маркетплейса (onchange вместо addEventListener для избежания дублирования)
        select.onchange = handleMarketplaceChange;
    } catch (error) {
        // Игнорируем ошибки отмены запроса
        if (error.name === 'AbortError' || error.message === 'Запрос отменен') {
            console.log('Запрос маркетплейсов отменен');
            return;
        }
        
        console.error('Ошибка загрузки маркетплейсов:', error);
        if (select) {
            const errorMsg = error.message || 'Неизвестная ошибка';
            select.innerHTML = `<option value="">Ошибка загрузки: ${errorMsg}</option>`;
        }
    }
}

// Обработка выбора маркетплейса
async function handleMarketplaceChange(e) {
    const marketplace = e.target.value;
    const citySelect = document.getElementById('citySelect');
    const warehouseSelect = document.getElementById('warehouseSelect');
    const dateGroup = document.getElementById('dateGroup');
    
    // Отменяем предыдущий запрос городов, если он еще выполняется
    if (currentCityRequest) {
        currentCityRequest.abort();
        currentCityRequest = null;
    }
    
    // Отменяем предыдущий запрос складов, если он еще выполняется
    if (currentWarehouseRequest) {
        currentWarehouseRequest.abort();
        currentWarehouseRequest = null;
    }
    
    // Сбрасываем зависимые поля
    if (citySelect) {
        citySelect.disabled = true;
        citySelect.innerHTML = '<option value="">Выберите маркетплейс сначала</option>';
        hideLoading(citySelect);
    }
    if (warehouseSelect) {
        warehouseSelect.disabled = true;
        warehouseSelect.innerHTML = '<option value="">Выберите город сначала</option>';
        hideLoading(warehouseSelect);
    }
    const directionInput = document.getElementById('directionInput');
    if (directionInput) {
        directionInput.value = '';
    }
    if (dateGroup) dateGroup.style.display = 'none';
    
    if (!marketplace) {
        return;
    }
    
    // Создаем новый контроллер для текущего запроса
    const controller = new AbortController();
    currentCityRequest = controller;
    
    // Показываем индикатор загрузки
    showLoading(citySelect, 'Загрузка городов...');
    
    // Загружаем города по маркетплейсу
    try {
        const data = await safeFetchJSON(
            `../filter_options.php?action=cities&marketplace=${encodeURIComponent(marketplace)}`,
            { signal: controller.signal }
        );
        
        // Проверяем актуальность запроса перед обновлением DOM
        if (controller.signal.aborted) {
            console.log('Запрос городов устарел - игнорируем ответ');
            return;
        }
        
        // Проверка структуры ответа
        if (!data || typeof data !== 'object') {
            console.error('Некорректная структура ответа:', data);
            if (citySelect) {
                hideLoading(citySelect);
                citySelect.disabled = true;
                citySelect.innerHTML = '<option value="">Ошибка: некорректный ответ сервера</option>';
            }
            return;
        }
        
        if (citySelect) {
            // Проверка на ошибку от сервера
            if (data.success === false) {
                citySelect.disabled = true;
                citySelect.innerHTML = `<option value="">Ошибка: ${data.message || 'Не удалось загрузить города'}</option>`;
                hideLoading(citySelect);
                console.error('Ошибка загрузки городов:', data.message || data);
                return;
            }
            
            // Извлекаем массив городов из ответа
            const cities = Array.isArray(data.cities) ? data.cities : [];
            
            hideLoading(citySelect);
            citySelect.disabled = false;
            citySelect.innerHTML = '<option value="">Выберите город</option>';
            
            if (cities.length === 0) {
                citySelect.innerHTML = '<option value="">Города не найдены</option>';
                console.warn('Города не найдены для маркетплейса:', marketplace, data);
                return;
            }
            
            cities.forEach(city => {
                if (city && typeof city === 'string') {
                    const option = document.createElement('option');
                    option.value = city;
                    option.textContent = city;
                    citySelect.appendChild(option);
                }
            });
            
            // Обработка выбора города (onchange вместо addEventListener для избежания дублирования)
            citySelect.onchange = handleCityChange;
        }
        
        // Очищаем контроллер после успешного завершения
        currentCityRequest = null;
    } catch (error) {
        // Игнорируем ошибки отмены запроса
        if (error.name === 'AbortError' || error.message === 'Запрос отменен') {
            console.log('Запрос городов отменен');
            return;
        }
        
        console.error('Ошибка загрузки городов:', error);
        if (citySelect && !controller.signal.aborted) {
            hideLoading(citySelect);
            citySelect.disabled = true;
            const errorMsg = error.message || 'Неизвестная ошибка';
            citySelect.innerHTML = `<option value="">Ошибка загрузки: ${errorMsg}</option>`;
        }
        
        currentCityRequest = null;
    }
}


async function handleCityChange(e) {
    const city = e.target.value;
    const marketplaceSelect = document.getElementById('marketplaceSelect');
    const marketplace = marketplaceSelect ? marketplaceSelect.value : '';
    const warehouseSelect = document.getElementById('warehouseSelect');
    const dateGroup = document.getElementById('dateGroup');
    
    // Отменяем предыдущий запрос складов, если он еще выполняется
    if (currentWarehouseRequest) {
        currentWarehouseRequest.abort();
        currentWarehouseRequest = null;
    }
    
    if (!city) {
        if (warehouseSelect) {
            warehouseSelect.disabled = true;
            warehouseSelect.innerHTML = '<option value="">Выберите город сначала</option>';
            hideLoading(warehouseSelect);
        }
        const directionInput = document.getElementById('directionInput');
        if (directionInput) {
            directionInput.value = '';
        }
        if (dateGroup) dateGroup.style.display = 'none';
        return;
    }
    
    if (!marketplace) {
        if (warehouseSelect) {
            warehouseSelect.disabled = true;
            warehouseSelect.innerHTML = '<option value="">Выберите маркетплейс сначала</option>';
            hideLoading(warehouseSelect);
        }
        const directionInput = document.getElementById('directionInput');
        if (directionInput) {
            directionInput.value = '';
        }
        return;
    }

    // Создаем новый контроллер для текущего запроса
    const controller = new AbortController();
    currentWarehouseRequest = controller;
    
    // Показываем индикатор загрузки
    showLoading(warehouseSelect, 'Загрузка складов...');

    // Загрузка складов по маркетплейсу + городу
    try {
        const data = await safeFetchJSON(
            `../filter_options.php?action=warehouses&marketplace=${encodeURIComponent(marketplace)}&city=${encodeURIComponent(city)}`,
            { signal: controller.signal }
        );
        
        // Проверяем актуальность запроса перед обновлением DOM
        if (controller.signal.aborted) {
            console.log('Запрос складов устарел - игнорируем ответ');
            return;
        }
        
        // Проверка структуры ответа
        if (!data || typeof data !== 'object') {
            console.error('Некорректная структура ответа:', data);
            if (warehouseSelect) {
                hideLoading(warehouseSelect);
                warehouseSelect.disabled = true;
                warehouseSelect.innerHTML = '<option value="">Ошибка: некорректный ответ сервера</option>';
            }
            return;
        }
        
        if (warehouseSelect) {
            // Проверка на ошибку от сервера
            if (data.success === false) {
                warehouseSelect.disabled = true;
                warehouseSelect.innerHTML = `<option value="">Ошибка: ${data.message || 'Не удалось загрузить склады'}</option>`;
                hideLoading(warehouseSelect);
                console.error('Ошибка загрузки складов:', data.message || data);
                return;
            }
            
            // Извлекаем массив складов из ответа
            const warehouses = Array.isArray(data.warehouses) ? data.warehouses : [];
            
            hideLoading(warehouseSelect);
            warehouseSelect.disabled = false;
            warehouseSelect.innerHTML = '<option value="">Выберите склад</option>';
            
            if (warehouses.length === 0) {
                warehouseSelect.innerHTML = '<option value="">Склады не найдены</option>';
                console.warn('Склады не найдены для маркетплейса и города:', marketplace, city, data);
                return;
            }
            
            warehouses.forEach(wh => {
                // Обрабатываем как строку или объект
                const warehouseName = typeof wh === 'string' ? wh : (wh && typeof wh === 'object' ? (wh.name || wh) : String(wh));
                if (warehouseName && warehouseName.trim() !== '') {
                    const option = document.createElement('option');
                    option.value = warehouseName;
                    option.textContent = warehouseName;
                    warehouseSelect.appendChild(option);
                }
            });
            
            // Устанавливаем обработчик для выбора склада
            warehouseSelect.onchange = handleWarehouseChange;
        }
        
        // Очищаем контроллер после успешного завершения
        currentWarehouseRequest = null;
    } catch (error) {
        // Игнорируем ошибки отмены запроса
        if (error.name === 'AbortError' || error.message === 'Запрос отменен') {
            console.log('Запрос складов отменен');
            return;
        }
        
        console.error('Ошибка загрузки складов:', error);
        if (warehouseSelect && !controller.signal.aborted) {
            hideLoading(warehouseSelect);
            warehouseSelect.disabled = true;
            const errorMsg = error.message || 'Неизвестная ошибка';
            warehouseSelect.innerHTML = `<option value="">Ошибка загрузки: ${errorMsg}</option>`;
        }
        
        currentWarehouseRequest = null;
    }
}

// Обработка выбора склада - загрузка расписаний (дат)
async function handleWarehouseChange(e) {
    const warehouse = e.target.value;
    const marketplaceSelect = document.getElementById('marketplaceSelect');
    const citySelect = document.getElementById('citySelect');
    const dateSelect = document.getElementById('dateSelect');
    const dateGroup = document.getElementById('dateGroup');
    const scheduleIdInput = document.getElementById('scheduleId');
    const dateOfDeliveryInput = document.getElementById('dateOfDeliveryInput');
    const directionInput = document.getElementById('directionInput');
    
    const marketplace = marketplaceSelect ? marketplaceSelect.value : '';
    const city = citySelect ? citySelect.value : '';
    
    // Заполняем direction значением склада
    if (directionInput) {
        directionInput.value = warehouse || '';
    }
    
    // Очищаем предыдущие значения
    if (scheduleIdInput) scheduleIdInput.value = '';
    if (dateOfDeliveryInput) dateOfDeliveryInput.value = '';
    if (dateSelect) dateSelect.innerHTML = '';
    if (dateGroup) dateGroup.style.display = 'none';
    
    if (!warehouse) {
        // Очищаем direction при сбросе склада
        if (directionInput) {
            directionInput.value = '';
        }
        return;
    }
    
    if (!marketplace) {
        if (dateGroup) dateGroup.style.display = 'none';
        return;
    }
    
    if (!city) {
        if (dateGroup) dateGroup.style.display = 'none';
        return;
    }
    
    // Показываем индикатор загрузки
    if (dateGroup) {
        dateGroup.style.display = 'block';
    }
    if (dateSelect) {
        dateSelect.disabled = true;
        dateSelect.innerHTML = '<option value="">Загрузка дат...</option>';
    }
    
    try {
        // Загружаем расписания с фильтрацией по маркетплейсу, городу и складу
        const params = new URLSearchParams({
            archived: '0',
            marketplace: marketplace,
            city: city,
            warehouse: warehouse
        });
        
        const response = await fetch(`../schedule.php?${params.toString()}`);
        
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        
        // Безопасный парсинг JSON
        let data;
        try {
            const text = await response.text();
            if (!text || text.trim() === '') {
                throw new Error('Пустой ответ от сервера');
            }
            data = JSON.parse(text);
        } catch (parseError) {
            console.error('Ошибка парсинга JSON при загрузке расписаний:', parseError);
            if (dateSelect) {
                dateSelect.disabled = false;
                dateSelect.innerHTML = '<option value="">Ошибка: неверный формат ответа</option>';
            }
            if (dateGroup) dateGroup.style.display = 'none';
            return;
        }
        
        // Проверка структуры ответа
        if (!Array.isArray(data)) {
            console.error('Некорректная структура ответа расписаний:', data);
            if (dateSelect) {
                dateSelect.disabled = false;
                dateSelect.innerHTML = '<option value="">Ошибка: некорректный ответ сервера</option>';
            }
            if (dateGroup) dateGroup.style.display = 'none';
            return;
        }
        
        // Фильтруем расписания: только будущие даты (accept_date >= сегодня)
        // Оптимизация: используем строковое сравнение дат вместо создания объектов Date
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        const todayStr = today.toISOString().split('T')[0]; // YYYY-MM-DD
        
        const filteredSchedules = data.filter(schedule => {
            if (!schedule.accept_date) return false;
            // Сравнение строк быстрее, чем создание объектов Date
            return schedule.accept_date >= todayStr;
        });
        
        if (filteredSchedules.length === 0) {
            if (dateSelect) {
                dateSelect.disabled = false;
                dateSelect.innerHTML = '<option value="">Нет доступных дат</option>';
            }
            if (dateGroup) dateGroup.style.display = 'none';
            return;
        }
        
        // Извлекаем уникальные даты
        const dates = [...new Set(filteredSchedules.map(s => s.accept_date))].sort();
        
        if (dates.length === 1) {
            // Если только одна дата - автоматически выбираем её
            const schedule = filteredSchedules.find(s => s.accept_date === dates[0]);
            if (schedule) {
                if (scheduleIdInput) scheduleIdInput.value = schedule.id || '';
                if (dateOfDeliveryInput) dateOfDeliveryInput.value = schedule.accept_date || '';
                
                // Загружаем тариф после автоматического выбора даты
                loadTariffForManualReception(city, warehouse);
            }
            if (dateGroup) dateGroup.style.display = 'none';
        } else {
            // Если несколько дат - показываем выбор
            if (dateSelect) {
                dateSelect.disabled = false;
                dateSelect.innerHTML = '<option value="">Выберите дату</option>';
                
                dates.forEach(date => {
                    const option = document.createElement('option');
                    option.value = date;
                    // Форматируем дату для отображения (ДД.ММ.ГГГГ)
                    const dateObj = new Date(date);
                    const formattedDate = dateObj.toLocaleDateString('ru-RU', {
                        day: '2-digit',
                        month: '2-digit',
                        year: 'numeric'
                    });
                    option.textContent = formattedDate;
                    dateSelect.appendChild(option);
                });
            }
            if (dateGroup) dateGroup.style.display = 'block';
        }
    } catch (error) {
        console.error('Ошибка загрузки расписаний:', error);
        if (dateSelect) {
            dateSelect.disabled = false;
            const errorMsg = error.message || 'Неизвестная ошибка';
            dateSelect.innerHTML = `<option value="">Ошибка загрузки: ${errorMsg}</option>`;
        }
        if (dateGroup) dateGroup.style.display = 'none';
    }
}

// Переменные для хранения тарифа
let currentTariff = {
    basePrice: null,
    palletPrice: null
};

// Загрузка тарифа из get_tariff.php
async function loadTariffForManualReception(city, warehouse) {
    if (!city || !warehouse) {
        currentTariff.basePrice = null;
        currentTariff.palletPrice = null;
        updateManualReceptionCost();
        return;
    }

    try {
        const response = await fetch(
            `../get_tariff.php?city=${encodeURIComponent(city)}&warehouse=${encodeURIComponent(warehouse)}`
        );
        
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        
        const text = await response.text();
        if (!text || text.trim() === '') {
            throw new Error('Пустой ответ от сервера');
        }
        
        const data = JSON.parse(text);
        
        if (data && data.success) {
            currentTariff.basePrice = parseFloat(data.base_price) || null;
            currentTariff.palletPrice = parseFloat(data.pallet_price) || null;
        } else {
            currentTariff.basePrice = null;
            currentTariff.palletPrice = null;
        }
        
        updateManualReceptionCost();
    } catch (error) {
        console.error('Ошибка загрузки тарифа:', error);
        currentTariff.basePrice = null;
        currentTariff.palletPrice = null;
        updateManualReceptionCost();
    }
}

// Автоматический расчёт стоимости для ручной приёмки
function updateManualReceptionCost() {
    const shipmentType = document.getElementById('shipmentType');
    const boxesInput = document.getElementById('boxes');
    const paymentAmountInput = document.getElementById('paymentAmount');
    const discountPercentInput = document.getElementById('discountPercent');
    
    if (!shipmentType || !boxesInput || !paymentAmountInput) {
        return;
    }
    
    // Если поле было изменено вручную - не перезаписываем
    if (paymentAmountInput.dataset.manual === '1') {
        return;
    }
    
    const type = shipmentType.value;
    const quantity = parseInt(boxesInput.value, 10) || 0;
    const discountPercentRaw = discountPercentInput?.value?.trim();
    const discountPercent = (discountPercentRaw !== '' && discountPercentRaw !== undefined) 
        ? (isFinite(parseFloat(discountPercentRaw)) ? parseFloat(discountPercentRaw) : 0)
        : 0;
    
    // Если нет тарифа или количество = 0, очищаем поле
    if (!currentTariff.basePrice && !currentTariff.palletPrice) {
        if (quantity === 0) {
            paymentAmountInput.value = '';
            delete paymentAmountInput.dataset.manual;
        }
        return;
    }
    
    if (quantity <= 0) {
        paymentAmountInput.value = '';
        delete paymentAmountInput.dataset.manual;
        return;
    }
    
    // Определяем цену за единицу в зависимости от типа
    let pricePerUnit = null;
    if (type === 'Box') {
        pricePerUnit = currentTariff.basePrice;
    } else if (type === 'Pallet') {
        pricePerUnit = currentTariff.palletPrice;
    }
    
    if (pricePerUnit === null || pricePerUnit === undefined) {
        paymentAmountInput.value = '';
        delete paymentAmountInput.dataset.manual;
        return;
    }
    
    // Рассчитываем стоимость: (цена * количество) * (1 + процент/100)
    const baseCost = pricePerUnit * quantity;
    const multiplier = 1 + (discountPercent / 100);
    const finalCost = baseCost * multiplier;
    
    // Округляем до 2 знаков после запятой
    paymentAmountInput.value = finalCost.toFixed(2);
    delete paymentAmountInput.dataset.manual;
}

// Обработчик выбора даты
async function handleDateChange(e) {
    const date = e.target.value;
    const marketplaceSelect = document.getElementById('marketplaceSelect');
    const citySelect = document.getElementById('citySelect');
    const warehouseSelect = document.getElementById('warehouseSelect');
    const scheduleIdInput = document.getElementById('scheduleId');
    const dateOfDeliveryInput = document.getElementById('dateOfDeliveryInput');
    
    const marketplace = marketplaceSelect ? marketplaceSelect.value : '';
    const city = citySelect ? citySelect.value : '';
    const warehouse = warehouseSelect ? warehouseSelect.value : '';
    
    if (!date || !marketplace || !city || !warehouse) {
        if (scheduleIdInput) scheduleIdInput.value = '';
        if (dateOfDeliveryInput) dateOfDeliveryInput.value = '';
        currentTariff.basePrice = null;
        currentTariff.palletPrice = null;
        updateManualReceptionCost();
        return;
    }
    
    // Загружаем расписания для поиска нужного schedule_id
    try {
        const params = new URLSearchParams({
            archived: '0',
            marketplace: marketplace,
            city: city,
            warehouse: warehouse,
            date: date
        });
        
        const response = await fetch(`../schedule.php?${params.toString()}`);
        
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }
        
        const data = await response.json();
        
        if (Array.isArray(data) && data.length > 0) {
            // Находим расписание с нужной датой
            const schedule = data.find(s => s.accept_date === date);
            if (schedule) {
                if (scheduleIdInput) scheduleIdInput.value = schedule.id || '';
                if (dateOfDeliveryInput) dateOfDeliveryInput.value = schedule.accept_date || '';
                
                // После получения schedule_id загружаем тариф
                await loadTariffForManualReception(city, warehouse);
            }
        }
    } catch (error) {
        console.error('Ошибка загрузки расписания для даты:', error);
        currentTariff.basePrice = null;
        currentTariff.palletPrice = null;
        updateManualReceptionCost();
    }
}

// Флаг для защиты от двойной отправки
let isManualReceptionSubmitting = false;
let isFBSSubmitting = false;

// Валидация формы ручной приёмки
function validateManualReceptionForm() {
    const marketplace = document.getElementById('marketplaceSelect')?.value;
    const city = document.getElementById('citySelect')?.value;
    const sender = document.getElementById('ipInput')?.value?.trim();
    const senderPhone = document.getElementById('senderPhone')?.value?.trim();
    const boxes = parseInt(document.getElementById('boxes')?.value || '0', 10);
    const paymentAmount = parseFloat(document.getElementById('paymentAmount')?.value || '0');
    const scheduleIdInput = document.getElementById('scheduleId');
    const directionInput = document.getElementById('directionInput');
    const scheduleId = scheduleIdInput?.value?.trim();
    const direction = directionInput?.value?.trim();

    if (!marketplace) {
        return { valid: false, message: 'Пожалуйста, выберите маркетплейс.' };
    }

    if (!city) {
        return { valid: false, message: 'Пожалуйста, выберите город отправления.' };
    }
    
    if (!sender || sender === '') {
        return { valid: false, message: 'Пожалуйста, введите ИП.' };
    }
    
    // Валидация телефона
    const phoneValidation = validatePhone(senderPhone);
    if (!phoneValidation.valid) {
        return { valid: false, message: phoneValidation.message };
    }
    
    if (!boxes || boxes <= 0) {
        return { valid: false, message: 'Пожалуйста, укажите количество мест/паллет (минимум 1).' };
    }
    
    if (isNaN(paymentAmount) || paymentAmount < 0) {
        return { valid: false, message: 'Пожалуйста, укажите корректную сумму оплаты.' };
    }
    
    if (!scheduleId) {
        return { valid: false, message: 'Пожалуйста, выберите дату сдачи.' };
    }
    
    if (!direction) {
        return { valid: false, message: 'Пожалуйста, выберите склад (направление).' };
    }

    return { 
        valid: true, 
        data: { marketplace, city, sender, senderPhone, boxes, paymentAmount } 
    };
}

// Восстановление кнопки отправки
function restoreSubmitButton(submitBtn, originalText = '<i class="fas fa-check"></i> <span>Отправить заявку</span>') {
    if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    }
}

// Сброс формы ручной приёмки
function resetManualReceptionForm() {
    const form = document.getElementById('manualReceptionForm');
    if (!form) return;
    
    form.reset();
    
    // Восстанавливаем начальное состояние зависимых полей
    const citySelect = document.getElementById('citySelect');
    const warehouseSelect = document.getElementById('warehouseSelect');
    const directionInput = document.getElementById('directionInput');
    const dateGroup = document.getElementById('dateGroup');
    const photoPreview = document.getElementById('photoPreview');
    
    if (citySelect) {
        citySelect.disabled = true;
        citySelect.innerHTML = '<option value="">Выберите маркетплейс сначала</option>';
    }
    if (warehouseSelect) {
        warehouseSelect.disabled = true;
        warehouseSelect.innerHTML = '<option value="">Выберите город сначала</option>';
    }
    if (directionInput) {
        directionInput.value = '';
    }
    if (dateGroup) {
        dateGroup.style.display = 'none';
    }
    if (photoPreview) {
        photoPreview.innerHTML = '';
    }
    
    // Перезагружаем маркетплейсы для обновления списка
    loadMarketplaces();
}

// Обработка успешного ответа ручной приёмки
function handleManualReceptionSuccess(result, formData, startTime) {
    const statusEl = document.getElementById('manualStatus');
    const qrCode = result.qr_code || '';
    const orderId = result.order_id || '';
    const { sender, senderPhone, boxes } = formData;
    
    // Собираем данные для PDF перед сбросом формы
    const citySelect = document.getElementById('citySelect');
    const warehouseSelect = document.getElementById('warehouseSelect');
    const dateOfDeliveryInput = document.getElementById('dateOfDeliveryInput');
    
    // Проверка существования элементов
    if (!citySelect || !warehouseSelect) {
        console.error('Не найдены необходимые элементы DOM для формирования PDF');
    }
    
    const cityName = (citySelect && citySelect.selectedIndex >= 0) 
        ? citySelect.options[citySelect.selectedIndex]?.text || '' 
        : '';
    const warehouse = (warehouseSelect && warehouseSelect.selectedIndex >= 0)
        ? warehouseSelect.options[warehouseSelect.selectedIndex]?.text || ''
        : '';
    
    // Получаем дату доставки из скрытого поля или из select
    let deliveryDate = dateOfDeliveryInput?.value || '';
    if (!deliveryDate) {
        const dateSelect = document.getElementById('dateSelect');
        deliveryDate = dateSelect?.options[dateSelect.selectedIndex]?.text || '';
    }
    
    // Форматируем дату доставки (если нужно)
    let formattedDeliveryDate = deliveryDate;
    if (deliveryDate && deliveryDate.includes('-')) {
        const parts = deliveryDate.split('-');
        if (parts.length === 3) {
            formattedDeliveryDate = `${parts[2]}.${parts[1]}.${parts[0]}`;
        }
    } else if (deliveryDate && deliveryDate.includes('.')) {
        // Если дата уже в формате DD.MM.YYYY, оставляем как есть
        formattedDeliveryDate = deliveryDate;
    }
    
    showStatus('success', 'Заявка успешно создана!');
    
    // Собираем данные для PDF - печать должна происходить ВСЕГДА при успешном создании заявки
    // Убрана проверка if (qrCode), так как QR-код всегда создаётся в log_data.php
    // Даже если QR-код пустой, печать должна работать
    const pdfData = {
        orderId: orderId || '',
        sender: sender || '—',
        phone: senderPhone || '—',
        deliveryDate: formattedDeliveryDate || '—',
        boxCount: boxes || 1,
        qrCode: qrCode || '', // Используем пустую строку, если QR-код отсутствует
        city: cityName || '—',
        warehouses: warehouse || '—'
    };
    
    // Автоматическая отправка на печать (как в QR приёмке)
    if (typeof window.sendLabelsToPrintQueue === 'function') {
        window.sendLabelsToPrintQueue(pdfData, { source: 'manual_reception' })
            .then(({ success, message }) => {
                if (success) {
                    console.log('✅ Ярлыки успешно отправлены на печать для заявки #' + orderId);
                } else {
                    console.warn('⚠️ Не удалось отправить на печать:', message);
                    // Не показываем ошибку пользователю, чтобы не мешать работе
                }
            })
            .catch((err) => {
                console.error('❌ Ошибка отправки на печать:', err);
                // Не показываем ошибку пользователю, чтобы не мешать работе
            });
    } else {
        // КРИТИЧНО: Добавляем явное логирование, если функция не найдена
        console.error('❌ Функция window.sendLabelsToPrintQueue не найдена!');
        console.error('Проверьте:');
        console.error('1. Загружен ли scan.js перед receiver.js');
        console.error('2. Нет ли ошибок в консоли при загрузке scan.js');
        console.error('3. Доступные функции на window:', Object.keys(window).filter(key => 
            typeof window[key] === 'function' && (key.includes('print') || key.includes('Print') || key.includes('Label'))
        ));
    }
    
    // Добавляем кнопку скачивания PDF в сообщение об успехе
    if (statusEl && typeof window.downloadLabelsPdf === 'function') {
        const downloadBtn = document.createElement('button');
        downloadBtn.type = 'button';
        downloadBtn.className = 'btn-secondary';
        downloadBtn.style.marginTop = '10px';
        downloadBtn.style.width = '100%';
        downloadBtn.innerHTML = '<i class="fas fa-download"></i> <span>📥 Скачать PDF</span>';
        downloadBtn.addEventListener('click', () => {
            try {
                if (typeof window.downloadLabelsPdf === 'function') {
                    window.downloadLabelsPdf(pdfData);
                } else {
                    console.error('Функция downloadLabelsPdf не найдена');
                    alert('Функция скачивания PDF недоступна');
                }
            } catch (err) {
                console.error('Ошибка скачивания PDF:', err);
                alert('Не удалось скачать PDF: ' + (err.message || 'Неизвестная ошибка'));
            }
        });
        statusEl.appendChild(downloadBtn);
    }
    
    resetManualReceptionForm();
    
    setTimeout(() => {
        showStatus('', '');
    }, SUCCESS_MESSAGE_DISPLAY_TIME);
}

async function handleManualReceptionSubmit(e) {
    e.preventDefault();
    
    // Защита от двойной отправки
    if (isManualReceptionSubmitting) {
        console.warn('Форма уже отправляется, игнорируем повторный запрос');
        return;
    }
    
    const form = e.target;
    const submitBtn = form.querySelector('button[type="submit"]');

    // Валидация формы
    const validation = validateManualReceptionForm();
    if (!validation.valid) {
        showStatus('error', validation.message);
        return;
    }

    const formData = new FormData(form);

    isManualReceptionSubmitting = true;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>Отправка...</span>';

    const startTime = performance.now();

    try {
        const response = await fetch('../log_data.php', {
            method: 'POST',
            body: formData
        });

        if (!response.ok) {
            const duration = Math.round(performance.now() - startTime);
            await logReceiverEvent('manual', 'error', `Ошибка HTTP ${response.status}: ${response.statusText}`, {
                request_data: validation.data,
                duration_ms: duration
            });
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }

        // Безопасный парсинг JSON с обработкой ошибок
        let result;
        try {
            const text = await response.text();
            if (!text || text.trim() === '') {
                throw new Error('Пустой ответ от сервера');
            }
            result = JSON.parse(text);
        } catch (parseError) {
            console.error('Ошибка парсинга JSON при отправке формы:', parseError);
            const duration = Math.round(performance.now() - startTime);
            await logReceiverEvent('manual', 'error', 'Ошибка парсинга JSON ответа сервера', {
                request_data: validation.data,
                error_stack: parseError.stack || parseError.toString(),
                duration_ms: duration
            });
            showStatus('error', 'Ошибка: неверный формат ответа сервера');
            isManualReceptionSubmitting = false;
            restoreSubmitButton(submitBtn);
            return;
        }
        
        // Проверка структуры ответа
        if (!result || typeof result !== 'object') {
            console.error('Некорректная структура ответа:', result);
            const duration = Math.round(performance.now() - startTime);
            await logReceiverEvent('manual', 'error', 'Некорректная структура ответа сервера', {
                request_data: validation.data,
                response_data: result,
                duration_ms: duration
            });
            showStatus('error', 'Ошибка: некорректный ответ сервера');
            isManualReceptionSubmitting = false;
            restoreSubmitButton(submitBtn);
            return;
        }

        if (result.status === 'success') {
            handleManualReceptionSuccess(result, validation.data, startTime);
        } else {
            showStatus('error', result.message || 'Ошибка при создании заявки');
        }
    } catch (error) {
        console.error('Ошибка отправки:', error);
        showStatus('error', 'Ошибка соединения: ' + error.message);
    } finally {
        isManualReceptionSubmitting = false;
        restoreSubmitButton(submitBtn);
    }
}

function showStatus(type, message) {
    const statusEl = document.getElementById('manualStatus');
    if (!statusEl) return;
    
    statusEl.className = 'status-message';
    statusEl.textContent = message;
    
    if (type) {
        statusEl.classList.add(type);
        statusEl.style.display = 'block';
    } else {
        statusEl.style.display = 'none';
    }
}

// ===== FBS Приёмка =====
function loadFBSReception() {
    const container = document.getElementById('fbsReceptionContainer');
    if (!container || container.dataset.loaded) return;
    container.dataset.loaded = 'true';

    container.innerHTML = `
        <form id="fbsReceptionForm" class="reception-form">
            <div class="form-group">
                <label class="form-label" for="fbsCity">Город</label>
                <select class="select-field" id="fbsCity" name="city" required>
                    <option value="">Загрузка...</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="fbsCompany">ИП</label>
                <input type="text" class="input-field" id="fbsCompany" name="company" required placeholder="ФИО / Наименование">
            </div>

            <div class="form-group">
                <label class="form-label" for="fbsPhone">Телефон</label>
                <input type="tel" class="input-field" id="fbsPhone" name="phone" required placeholder="+7 (___) ___-__-__" value="+7">
            </div>

            <div class="form-group">
                <label class="form-label" for="fbsQuantity">Количество</label>
                <input type="number" class="input-field" id="fbsQuantity" name="quantity" min="1" step="1" value="1" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="fbsAmount">Сумма (₽)</label>
                <input type="number" class="input-field" id="fbsAmount" name="amount" min="0" step="1" value="0" inputmode="numeric" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="fbsComment">Комментарий</label>
                <textarea class="input-field" id="fbsComment" name="comment" rows="3" placeholder="Опционально"></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Статус оплаты</label>
                <div class="radio-group">
                    <div class="radio-item">
                        <input type="radio" id="fbsPaid" name="payment_status" value="paid" checked>
                        <label for="fbsPaid">Оплачено</label>
                    </div>
                    <div class="radio-item">
                        <input type="radio" id="fbsDebt" name="payment_status" value="debt">
                        <label for="fbsDebt">Долг</label>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Фото</label>
                <div class="photo-upload" id="fbsPhotoUploadArea">
                    <i class="fas fa-camera" style="font-size: 24px; color: var(--text-muted); margin-bottom: 8px;"></i>
                    <div style="font-size: 14px; color: var(--text-secondary);">Нажмите для добавления фото</div>
                </div>
                <input type="file" id="fbsPhotoInput" name="photo" accept="image/*" style="display:none" capture="environment">
                <div id="fbsPhotoPreview" class="photo-preview"></div>
            </div>

            <div id="fbsStatus" class="status-message" style="display:none;"></div>

            <button type="submit" class="btn-primary">
                <i class="fas fa-check"></i>
                <span>Сохранить</span>
            </button>
        </form>
    `;

    initFBSForm();
}

function initFBSForm() {
    // Загрузка городов
    loadFBSCities();

    // Обработка фото
    const photoUploadArea = document.getElementById('fbsPhotoUploadArea');
    const photoInput = document.getElementById('fbsPhotoInput');

    if (photoUploadArea && photoInput) {
        photoUploadArea.addEventListener('click', () => photoInput.click());
        photoInput.addEventListener('change', handleFBSPhotoSelect);
    }
    
    // Инициализация обработчиков удаления фото
    initFBSPhotoRemovalHandlers();

    // Обработка отправки формы
    const form = document.getElementById('fbsReceptionForm');
    if (form) {
        form.addEventListener('submit', handleFBSSubmit);
    }
    
    // Скрываем кнопку печати при загрузке новой формы
    hideFBSPrintButton();
    
    // Инициализация маски телефона
    initPhoneMask('fbsPhone');
}

function handleFBSPhotoSelect(e) {
    const file = e.target.files[0];
    const preview = document.getElementById('fbsPhotoPreview');
    if (!preview || !file) return;

    const reader = new FileReader();
    reader.onload = function(e) {
        const div = document.createElement('div');
        div.className = 'photo-preview-item';
        const img = document.createElement('img');
        img.src = e.target.result;
        img.alt = 'FBS Preview';
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'remove-photo';
        button.dataset.fbsPhoto = 'true';
        button.innerHTML = '<i class="fas fa-times"></i>';
        div.appendChild(img);
        div.appendChild(button);
        preview.innerHTML = '';
        preview.appendChild(div);
    };
    reader.readAsDataURL(file);
}

// Обработчик удаления FBS фото через делегирование событий
function initFBSPhotoRemovalHandlers() {
    const photoPreview = document.getElementById('fbsPhotoPreview');
    if (photoPreview && !photoPreview.dataset.handlerAttached) {
        photoPreview.addEventListener('click', function(e) {
            const removeBtn = e.target.closest('.remove-photo');
            if (removeBtn && removeBtn.dataset.fbsPhoto === 'true') {
                e.preventDefault();
                removeFBSPhoto();
            }
        });
        photoPreview.dataset.handlerAttached = 'true';
    }
}

function removeFBSPhoto() {
    const input = document.getElementById('fbsPhotoInput');
    if (input) {
        input.value = '';
        const preview = document.getElementById('fbsPhotoPreview');
        if (preview) preview.innerHTML = '';
    }
}

async function loadFBSCities() {
    const select = document.getElementById('fbsCity');
    if (!select) return;
    
    try {
        const data = await safeFetchJSON('../fbs/centers.php');
        
        // Проверка структуры ответа
        if (!data || (typeof data !== 'object' && !Array.isArray(data))) {
            console.error('Некорректная структура ответа FBS:', data);
            select.innerHTML = '<option value="">Ошибка: некорректный ответ сервера</option>';
            return;
        }
        
        select.innerHTML = '<option value="">Выберите город</option>';
        const cities = Array.isArray(data) ? data : [];
        if (cities.length === 0) {
            select.innerHTML = '<option value="">Города не найдены</option>';
            console.error('FBS города не загружены:', data);
            return;
        }
        cities.forEach(city => {
            const option = document.createElement('option');
            // FBS центры возвращают объекты с полем name
            const cityName = typeof city === 'string' ? city : (city.name || city);
            option.value = cityName;
            option.textContent = cityName;
            select.appendChild(option);
        });
    } catch (error) {
        // Игнорируем ошибки отмены запроса
        if (error.name === 'AbortError' || error.message === 'Запрос отменен') {
            console.log('Запрос FBS городов отменен');
            return;
        }
        
        console.error('Ошибка загрузки FBS городов:', error);
        if (select) {
            const errorMsg = error.message || 'Неизвестная ошибка';
            select.innerHTML = `<option value="">Ошибка загрузки: ${errorMsg}</option>`;
        }
    }
}

async function handleFBSSubmit(e) {
    e.preventDefault();
    
    // Защита от двойной отправки
    if (isFBSSubmitting) {
        console.warn('FBS форма уже отправляется, игнорируем повторный запрос');
        return;
    }
    
    const form = e.target;
    const statusEl = document.getElementById('fbsStatus');
    const submitBtn = form.querySelector('button[type="submit"]');

    const formData = new FormData(form);
    const paymentStatus = form.querySelector('input[name="payment_status"]:checked')?.value;
    formData.append('payment_status', paymentStatus || 'paid');
    
    // Валидация обязательных полей
    const city = document.getElementById('fbsCity')?.value?.trim();
    const company = document.getElementById('fbsCompany')?.value?.trim();
    const phone = document.getElementById('fbsPhone')?.value?.trim();
    const quantity = parseInt(document.getElementById('fbsQuantity')?.value || '0', 10);
    const amount = parseFloat(document.getElementById('fbsAmount')?.value || '0');
    
    if (!city || city === '') {
        showFBSStatus('error', 'Пожалуйста, выберите город.');
        return;
    }
    
    if (!company || company === '') {
        showFBSStatus('error', 'Пожалуйста, введите ИП.');
        return;
    }
    
    // Валидация телефона
    const phoneValidation = validatePhone(phone);
    if (!phoneValidation.valid) {
        showFBSStatus('error', phoneValidation.message);
        return;
    }
    
    if (!quantity || quantity <= 0) {
        showFBSStatus('error', 'Пожалуйста, укажите количество (минимум 1).');
        return;
    }
    
    if (isNaN(amount) || amount < 0) {
        showFBSStatus('error', 'Пожалуйста, укажите корректную сумму.');
        return;
    }

    isFBSSubmitting = true;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>Сохранение...</span>';

    const startTime = performance.now();

    try {
        const response = await fetch('../fbs/save_fbs.php', {
            method: 'POST',
            body: formData
        });

        if (!response.ok) {
            const duration = Math.round(performance.now() - startTime);
            await logReceiverEvent('fbs', 'error', `Ошибка HTTP ${response.status}: ${response.statusText}`, {
                request_data: { city, company, phone, quantity, amount, payment_status: paymentStatus },
                duration_ms: duration
            });
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }

        // Безопасный парсинг JSON с обработкой ошибок
        let result;
        try {
            const text = await response.text();
            if (!text || text.trim() === '') {
                throw new Error('Пустой ответ от сервера');
            }
            result = JSON.parse(text);
        } catch (parseError) {
            console.error('Ошибка парсинга JSON при отправке FBS формы:', parseError);
            const duration = Math.round(performance.now() - startTime);
            await logReceiverEvent('fbs', 'error', 'Ошибка парсинга JSON ответа сервера', {
                request_data: { city, company, phone, quantity, amount, payment_status: paymentStatus },
                error_stack: parseError.stack || parseError.toString(),
                duration_ms: duration
            });
            showFBSStatus('error', 'Ошибка: неверный формат ответа сервера');
            // Восстанавливаем кнопку перед выходом
            isFBSSubmitting = false;
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-check"></i> <span>Сохранить</span>';
            }
            return;
        }
        
        // Проверка структуры ответа
        if (!result || typeof result !== 'object') {
            console.error('Некорректная структура ответа FBS:', result);
            const duration = Math.round(performance.now() - startTime);
            await logReceiverEvent('fbs', 'error', 'Некорректная структура ответа сервера', {
                request_data: { city, company, phone, quantity, amount, payment_status: paymentStatus },
                response_data: result,
                duration_ms: duration
            });
            showFBSStatus('error', 'Ошибка: некорректный ответ сервера');
            // Восстанавливаем кнопку перед выходом
            isFBSSubmitting = false;
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-check"></i> <span>Сохранить</span>';
            }
            return;
        }

        const duration = Math.round(performance.now() - startTime);

        if (result.success) {
            // Сохраняем данные для печати ПЕРЕД сбросом формы
            window.lastFbsData = {
                city: city,
                company: company,
                phone: phone,
                quantity: quantity,
                amount: amount.toFixed(2),
                comment: document.getElementById('fbsComment')?.value?.trim() || '',
                payment_status: paymentStatus
            };
            
            showFBSStatus('success', '✅ Данные успешно сохранены');
            form.reset();
            const preview = document.getElementById('fbsPhotoPreview');
            if (preview) preview.innerHTML = '';
            
            // Показываем кнопку печати после успешного сохранения
            showFBSPrintButton();
            
            // Перезагружаем города для обновления списка (аналогично ручной приёмке)
            loadFBSCities();
            
            setTimeout(() => {
                showFBSStatus('', '');
            }, FBS_SUCCESS_MESSAGE_DISPLAY_TIME);
        } else {
            await logReceiverEvent('fbs', 'error', `Ошибка при сохранении FBS: ${result.message || 'Неизвестная ошибка'}`, {
                request_data: { city, company, phone, quantity, amount, payment_status: paymentStatus },
                response_data: result,
                duration_ms: duration
            });
            showFBSStatus('error', result.message || 'Ошибка при сохранении');
        }
    } catch (error) {
        console.error('Ошибка отправки FBS:', error);
        const duration = Math.round(performance.now() - startTime);
        await logReceiverEvent('fbs', 'error', `Ошибка при отправке FBS: ${error.message}`, {
            request_data: { city, company, phone, quantity, amount, payment_status: paymentStatus },
            error_stack: error.stack || error.toString(),
            duration_ms: duration
        });
        showFBSStatus('error', 'Ошибка соединения: ' + error.message);
    } finally {
        isFBSSubmitting = false;
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-check"></i> <span>Сохранить</span>';
        }
    }
}

function showFBSStatus(type, message) {
    const statusEl = document.getElementById('fbsStatus');
    if (!statusEl) return;
    
    statusEl.className = 'status-message';
    statusEl.textContent = message;
    
    if (type) {
        statusEl.classList.add(type);
        statusEl.style.display = 'block';
    } else {
        statusEl.style.display = 'none';
    }
}

// Показать кнопку печати после успешного сохранения
function showFBSPrintButton() {
    const form = document.getElementById('fbsReceptionForm');
    if (!form) return;
    
    // Проверяем, существует ли уже кнопка печати
    let printBtn = document.getElementById('fbsPrintBtn');
    if (!printBtn) {
        // Создаём кнопку печати
        printBtn = document.createElement('button');
        printBtn.id = 'fbsPrintBtn';
        printBtn.type = 'button';
        printBtn.className = 'btn-primary';
        printBtn.style.marginTop = '10px';
        printBtn.innerHTML = '<i class="fas fa-print"></i> <span>Печать</span>';
        printBtn.onclick = handleFBSPrint;
        
        // Вставляем кнопку после кнопки сохранения (более надежный способ)
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn && submitBtn.parentNode) {
            submitBtn.parentNode.insertBefore(printBtn, submitBtn.nextSibling);
        } else if (form) {
            // Если не удалось найти submitBtn.parentNode, добавляем в конец формы
            form.appendChild(printBtn);
        }
    }
    
    // Показываем кнопку
    printBtn.style.display = 'block';
}

// Скрыть кнопку печати (при открытии новой формы)
function hideFBSPrintButton() {
    const printBtn = document.getElementById('fbsPrintBtn');
    if (printBtn) {
        printBtn.style.display = 'none';
    }
}

// Обработчик печати FBS
async function handleFBSPrint(event) {
    if (!window.lastFbsData) {
        alert('Нет данных для печати. Пожалуйста, сначала сохраните запись.');
        return;
    }
    
    const button = event.target.closest('button');
    const originalText = button ? button.innerHTML : '';
    
    if (button) {
        button.disabled = true;
        button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>Отправка...</span>';
    }
    
    try {
        // Проверяем наличие pdfMake
        if (typeof pdfMake === 'undefined' || !pdfMake.createPdf) {
            throw new Error('Модуль pdfMake не загружен');
        }
        
        // Создаём PDF
        const docDefinition = buildFBSReceiverPdfDocDefinition(window.lastFbsData);
        const generator = pdfMake.createPdf(docDefinition);
        const cityPart = sanitizeFBSReceiverFilename(window.lastFbsData.city) || 'FBS';
        const fileName = `FBS_${cityPart}_${Date.now()}.pdf`;
        
        generator.getBlob(blob => {
            const formData = new FormData();
            formData.append('pdf', blob, fileName);
            
            // Получаем код филиала для передачи в запрос на печать
            const branchCode = safeGetLocalStorage(BRANCH_STORAGE_KEY);
            if (branchCode) {
                formData.append('branch', branchCode);
            }
            
            fetch('../fbs/queue_print.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            })
            .then(async res => {
                const payload = await res.json().catch(() => ({}));
                if (!res.ok || !payload.success) {
                    const msg = payload.message || `HTTP ${res.status}`;
                    throw new Error(msg);
                }
                alert('✅ Задание на печать отправлено.');
            })
            .catch(err => {
                console.error('queueFbsPrint error', err);
                alert('Ошибка при отправке на печать: ' + err.message);
            })
            .finally(() => {
                if (button) {
                    button.disabled = false;
                    button.innerHTML = originalText;
                }
            });
        });
    } catch (err) {
        console.error('handleFBSPrint error', err);
        alert('Ошибка подготовки печати: ' + err.message);
        if (button) {
            button.disabled = false;
            button.innerHTML = originalText;
        }
    }
}

// Создание определения документа PDF для FBS в разделе приёмщика
function buildFBSReceiverPdfDocDefinition(data) {
    const content = [];
    const quantity = parseInt(data.quantity, 10) || 1;
    
    for (let i = 1; i <= quantity; i++) {
        content.push(
            { text: `ИП: ${data.company || ''}`, fontSize: 24, margin: [0, 0, 0, 4] },
            { text: `Телефон: ${data.phone || ''}`, fontSize: 24, margin: [0, 0, 0, 4] },
            { text: `Город приёмки: ${data.city || ''}`, fontSize: 24, margin: [0, 0, 0, 15] },
            { text: 'FFIDEAL.ru', fontSize: 24, alignment: 'center' }
        );
        if (i < quantity) {
            content.push({ text: '', pageBreak: 'after' });
        }
    }

    return {
        pageSize: { width: 340, height: 212 },
        pageMargins: [15, 15, 15, 20],
        defaultStyle: { font: 'Roboto' },
        content,
        footer(currentPage, pageCount) {
            return {
                text: currentPage + '/' + pageCount,
                alignment: 'center',
                fontSize: 16,
                margin: [0, 0, 0, 10]
            };
        }
    };
}

// Очистка имени файла от недопустимых символов
function sanitizeFBSReceiverFilename(value) {
    if (!value) return '';
    return String(value)
        .replace(/[^\w\s-]/g, '')
        .replace(/\s+/g, '_')
        .substring(0, 50);
}

// Функция initFBS удалена - инициализация FBS происходит при первом открытии вкладки через loadFBSReception()

// ===== История приёмок =====

let receiverHistoryState = {
    currentPage: 1,
    limit: HISTORY_PAGE_LIMIT,
    blockType: '',
    dateFrom: '',
    dateTo: '',
    loading: false
};

async function loadReceiverHistory() {
    const container = document.getElementById('receiverHistoryContainer');
    if (!container) return;
    
    container.dataset.loaded = '1';
    
    // Создаём интерфейс истории
    container.innerHTML = `
        <div class="receiver-history">
            <!-- Статистика -->
            <div class="history-stats" id="historyStats">
                <div class="stat-card">
                    <div class="stat-value" id="statTotal">0</div>
                    <div class="stat-label">Всего приёмок</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="statQR">0</div>
                    <div class="stat-label">QR</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="statManual">0</div>
                    <div class="stat-label">Ручная</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="statFBS">0</div>
                    <div class="stat-label">FBS</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="statAmount">0 ₽</div>
                    <div class="stat-label">Общая сумма</div>
                </div>
            </div>

            <!-- Фильтры -->
            <div class="history-filters">
                <select id="historyBlockType" class="filter-select">
                    <option value="">Все типы</option>
                    <option value="qr">QR</option>
                    <option value="manual">Ручная</option>
                    <option value="fbs">FBS</option>
                </select>
                <input type="date" id="historyDateFrom" class="filter-input" placeholder="От">
                <input type="date" id="historyDateTo" class="filter-input" placeholder="До">
                <button id="historyRefreshBtn" class="btn-primary">
                    <i class="fas fa-sync-alt"></i> Обновить
                </button>
            </div>

            <!-- Таблица истории -->
            <div class="history-table-container">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Дата/Время</th>
                            <th>Тип</th>
                            <th>Отправитель</th>
                            <th>Город</th>
                            <th>Коробок</th>
                            <th>Сумма</th>
                            <th>Оплата</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody id="historyTableBody">
                        <tr>
                            <td colspan="8" class="loading-cell">Загрузка...</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Пагинация -->
            <div class="history-pagination" id="historyPagination"></div>
        </div>
    `;

    // Инициализация фильтров
    const blockTypeSelect = document.getElementById('historyBlockType');
    const dateFromInput = document.getElementById('historyDateFrom');
    const dateToInput = document.getElementById('historyDateTo');
    const refreshBtn = document.getElementById('historyRefreshBtn');

    blockTypeSelect.addEventListener('change', () => {
        receiverHistoryState.blockType = blockTypeSelect.value;
        receiverHistoryState.currentPage = 1;
        fetchReceiverHistory();
    });

    dateFromInput.addEventListener('change', () => {
        receiverHistoryState.dateFrom = dateFromInput.value;
        receiverHistoryState.currentPage = 1;
        fetchReceiverHistory();
    });

    dateToInput.addEventListener('change', () => {
        receiverHistoryState.dateTo = dateToInput.value;
        receiverHistoryState.currentPage = 1;
        fetchReceiverHistory();
    });

    refreshBtn.addEventListener('click', () => {
        receiverHistoryState.currentPage = 1;
        fetchReceiverHistory();
    });

    // Делегирование событий для кнопок истории
    const historyTableContainer = document.querySelector('.history-table-container');
    if (historyTableContainer) {
        historyTableContainer.addEventListener('click', function(e) {
            const detailsBtn = e.target.closest('.btn-info');
            if (detailsBtn && detailsBtn.dataset.orderId) {
                const orderId = parseInt(detailsBtn.dataset.orderId, 10);
                const blockType = detailsBtn.dataset.blockType || '';
                if (!isNaN(orderId)) {
                    showHistoryDetails(orderId, blockType);
                }
            }
        });
    }

    // Делегирование событий для пагинации
    const paginationEl = document.getElementById('historyPagination');
    if (paginationEl) {
        paginationEl.addEventListener('click', function(e) {
            const paginationBtn = e.target.closest('.btn-pagination');
            if (paginationBtn && paginationBtn.dataset.page) {
                const page = parseInt(paginationBtn.dataset.page, 10);
                if (!isNaN(page)) {
                    historyGoToPage(page);
                }
            }
        });
    }

    // Загружаем данные
    await fetchReceiverHistory();
}

async function fetchReceiverHistory() {
    if (receiverHistoryState.loading) return;
    
    receiverHistoryState.loading = true;
    const tbody = document.getElementById('historyTableBody');
    if (tbody) {
        tbody.innerHTML = '<tr><td colspan="8" class="loading-cell">Загрузка...</td></tr>';
    }

    try {
        const params = new URLSearchParams({
            page: receiverHistoryState.currentPage,
            limit: receiverHistoryState.limit
        });

        if (receiverHistoryState.blockType) {
            params.append('block_type', receiverHistoryState.blockType);
        }
        if (receiverHistoryState.dateFrom) {
            params.append('date_from', receiverHistoryState.dateFrom);
        }
        if (receiverHistoryState.dateTo) {
            params.append('date_to', receiverHistoryState.dateTo);
        }

        const response = await fetch(`../api/get_receiver_history.php?${params.toString()}`);
        if (!response.ok) {
            throw new Error('Ошибка загрузки истории');
        }

        const data = await response.json().catch(() => {
            throw new Error('Неверный формат ответа сервера');
        });
        if (!data.success) {
            throw new Error(data.message || 'Ошибка загрузки истории');
        }

        // Обновляем статистику
        updateHistoryStats(data.stats);

        // Обновляем таблицу
        renderHistoryTable(data.data);

        // Обновляем пагинацию
        renderHistoryPagination(data.pagination);

    } catch (error) {
        console.error('Ошибка загрузки истории:', error);
        if (tbody) {
            tbody.innerHTML = `<tr><td colspan="8" class="error-cell">Ошибка: ${escapeHtml(error.message || 'Неизвестная ошибка')}</td></tr>`;
        }
    } finally {
        receiverHistoryState.loading = false;
    }
}

function updateHistoryStats(stats) {
    const statTotal = document.getElementById('statTotal');
    const statQR = document.getElementById('statQR');
    const statManual = document.getElementById('statManual');
    const statFBS = document.getElementById('statFBS');
    const statAmount = document.getElementById('statAmount');

    if (statTotal) statTotal.textContent = stats.total || 0;
    if (statQR) statQR.textContent = stats.qr || 0;
    if (statManual) statManual.textContent = stats.manual || 0;
    if (statFBS) statFBS.textContent = stats.fbs || 0;
    if (statAmount) statAmount.textContent = formatCurrency(stats.total_amount || 0);
}

function renderHistoryTable(items) {
    const tbody = document.getElementById('historyTableBody');
    if (!tbody) return;

    // Проверка, что items является массивом
    if (!Array.isArray(items)) {
        tbody.innerHTML = '<tr><td colspan="8" class="error-cell">Ошибка: неверный формат данных</td></tr>';
        return;
    }

    if (items.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty-cell">Нет данных</td></tr>';
        return;
    }

    const fragment = document.createDocumentFragment();
    items.forEach(item => {
        // Проверка валидности даты
        let dateStr = '—';
        let timeStr = '—';
        if (item.reception_time) {
            const date = new Date(item.reception_time);
            if (!isNaN(date.getTime())) {
                dateStr = date.toLocaleDateString('ru-RU');
                timeStr = date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' });
            }
        }
        
        const blockTypeLabel = {
            'qr': 'QR',
            'manual': 'Ручная',
            'fbs': 'FBS'
        }[item.block_type] || item.block_type;

        const paymentTypeLabel = {
            'cash': 'Наличные',
            'sbp': 'СБП',
            'debt': 'Долг'
        }[item.payment_type] || item.payment_type || '—';

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${dateStr}<br><small>${timeStr}</small></td>
            <td><span class="block-type-badge block-type-${item.block_type}">${blockTypeLabel}</span></td>
            <td>${escapeHtml(item.sender || '—')}</td>
            <td>${escapeHtml(item.city || '—')}</td>
            <td>${item.boxes || 0}</td>
            <td>${formatCurrency(item.payment || 0)}</td>
            <td>${paymentTypeLabel}</td>
            <td>
                <button class="btn-small btn-info" data-order-id="${item.order_id}" data-block-type="${escapeHtml(item.block_type)}">
                    <i class="fas fa-eye"></i>
                </button>
            </td>
        `;
        fragment.appendChild(tr);
    });
    tbody.innerHTML = '';
    tbody.appendChild(fragment);
}

function renderHistoryPagination(pagination) {
    const paginationEl = document.getElementById('historyPagination');
    if (!paginationEl) return;

    const totalPages = Math.ceil((pagination.total || 0) / pagination.limit);
    if (totalPages <= 1) {
        paginationEl.innerHTML = '';
        return;
    }

    const controlsDiv = document.createElement('div');
    controlsDiv.className = 'pagination-controls';
    
    if (receiverHistoryState.currentPage > 1) {
        const prevBtn = document.createElement('button');
        prevBtn.className = 'btn-pagination';
        prevBtn.dataset.page = receiverHistoryState.currentPage - 1;
        prevBtn.innerHTML = '<i class="fas fa-chevron-left"></i> Назад';
        controlsDiv.appendChild(prevBtn);
    }

    const infoSpan = document.createElement('span');
    infoSpan.className = 'pagination-info';
    infoSpan.textContent = `Страница ${receiverHistoryState.currentPage} из ${totalPages}`;
    controlsDiv.appendChild(infoSpan);

    if (receiverHistoryState.currentPage < totalPages) {
        const nextBtn = document.createElement('button');
        nextBtn.className = 'btn-pagination';
        nextBtn.dataset.page = receiverHistoryState.currentPage + 1;
        nextBtn.innerHTML = 'Вперёд <i class="fas fa-chevron-right"></i>';
        controlsDiv.appendChild(nextBtn);
    }

    paginationEl.innerHTML = '';
    paginationEl.appendChild(controlsDiv);
}

function historyGoToPage(page) {
    receiverHistoryState.currentPage = page;
    fetchReceiverHistory();
    // Прокручиваем вверх
    const container = document.getElementById('receiverHistoryContainer');
    if (container) {
        container.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function showHistoryDetails(orderId, blockType) {
    // Валидация параметров
    if (!orderId || isNaN(parseInt(orderId, 10))) {
        console.error('Некорректный ID заказа:', orderId);
        alert('Ошибка: некорректный ID заказа');
        return;
    }
    
    // TODO: Реализовать модальное окно с деталями приёмки
    // Временное решение: показываем информацию в alert
    const blockTypeLabel = {
        'qr': 'QR',
        'manual': 'Ручная',
        'fbs': 'FBS'
    }[blockType] || blockType || 'Неизвестный';
    
    console.log('Просмотр деталей приёмки:', { orderId, blockType });
    alert(`Детали приёмки #${orderId}\nТип: ${blockTypeLabel}\n\nФункция просмотра деталей находится в разработке.`);
}

function formatCurrency(amount) {
    return new Intl.NumberFormat('ru-RU', {
        style: 'currency',
        currency: 'RUB',
        minimumFractionDigits: 0,
        maximumFractionDigits: 2
    }).format(amount);
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}
