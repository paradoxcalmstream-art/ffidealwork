/**
 * Новая таблица с вкладками FBO и FBS
 */

let currentTab = 'fbo'; // 'fbo' или 'fbs'
let currentData = [];
let citiesList = [];
let marketplacesList = [];
let fbsCentersList = []; // Массив названий сортировочных центров для FBS

// Инициализация новой таблицы
function initNewTable() {
    // Устанавливаем текущую вкладку по умолчанию
    currentTab = 'fbo';
    
    // Обновляем фильтр оплаты
    updatePaymentFilter();
    
    // Обновляем видимость фильтров
    updateFiltersVisibility();
    
    // Загружаем города, маркетплейсы и данные
    Promise.all([
        loadCities().catch(err => console.error('Ошибка загрузки городов:', err)),
        loadMarketplaces().catch(err => console.error('Ошибка загрузки маркетплейсов:', err))
    ]).then(() => {
        loadTableData();
    }).catch(() => {
        // Если не удалось загрузить, всё равно загружаем данные
        loadTableData();
    });
}

// Загрузка списка городов
async function loadCities() {
    try {
        const response = await fetch('fetch_cities.php');
        if (!response.ok) throw new Error('Ошибка загрузки городов');
        citiesList = await response.json();
        updateCityFilter();
        return Promise.resolve();
    } catch (error) {
        console.error('Ошибка загрузки городов:', error);
        return Promise.reject(error);
    }
}

// Обновление фильтра городов (или СЦ для FBS)
function updateCityFilter() {
    const citySelect = document.getElementById('newTableCityFilter');
    if (!citySelect) return;
    
    // Определяем, что показывать в зависимости от текущей вкладки
    if (currentTab === 'fbs') {
        // Для FBS: показываем СЦ
        citySelect.innerHTML = '<option value="">Все СЦ</option>';
        
        if (!Array.isArray(fbsCentersList)) {
            console.warn('fbsCentersList не является массивом:', fbsCentersList);
            return;
        }
        
        fbsCentersList.forEach(centerName => {
            if (centerName && typeof centerName === 'string' && centerName.trim() !== '') {
                const option = document.createElement('option');
                option.value = centerName.trim();
                option.textContent = centerName.trim();
                citySelect.appendChild(option);
            }
        });
    } else {
        // Для FBO: показываем города
        citySelect.innerHTML = '<option value="">Все города</option>';
        
        if (!Array.isArray(citiesList)) {
            console.warn('citiesList не является массивом:', citiesList);
            return;
        }
        
        citiesList.forEach(city => {
            if (city && typeof city === 'string' && city.trim() !== '') {
                const option = document.createElement('option');
                option.value = city.trim();
                option.textContent = city.trim();
                citySelect.appendChild(option);
            }
        });
    }
}

// Загрузка списка маркетплейсов
async function loadMarketplaces() {
    try {
        const response = await fetch('filter_options.php?action=marketplaces');
        if (!response.ok) throw new Error('Ошибка загрузки маркетплейсов');
        const result = await response.json();
        if (result.success && Array.isArray(result.marketplaces)) {
            marketplacesList = result.marketplaces;
            updateMarketplaceFilter();
        }
        return Promise.resolve();
    } catch (error) {
        console.error('Ошибка загрузки маркетплейсов:', error);
        return Promise.reject(error);
    }
}

// Обновление фильтра маркетплейсов
function updateMarketplaceFilter() {
    const marketplaceSelect = document.getElementById('newTableMarketplaceFilter');
    if (!marketplaceSelect) return;
    
    marketplaceSelect.innerHTML = '<option value="">Все маркетплейсы</option>';
    
    if (!Array.isArray(marketplacesList)) {
        console.warn('marketplacesList не является массивом:', marketplacesList);
        return;
    }
    
    marketplacesList.forEach(marketplace => {
        if (marketplace && typeof marketplace === 'string' && marketplace.trim() !== '') {
            const option = document.createElement('option');
            option.value = marketplace.trim();
            option.textContent = marketplace.trim();
            marketplaceSelect.appendChild(option);
        }
    });
}

// Загрузка списка сортировочных центров для FBS
async function loadFBSCenters() {
    try {
        const response = await fetch('fbs/centers.php');
        if (!response.ok) throw new Error('Ошибка загрузки СЦ');
        const centers = await response.json();
        
        // Извлекаем названия СЦ из массива объектов
        fbsCentersList = centers.map(center => center.name || '').filter(name => name.trim() !== '');
        
        // Добавляем вручную нужные СЦ, если их нет в ответе (как в старом коде)
        const extraCenters = ['СЦ Махачкала', 'СЦ Владикавказ'];
        extraCenters.forEach(scName => {
            if (!fbsCentersList.includes(scName)) {
                fbsCentersList.push(scName);
            }
        });
        
        updateCityFilter();
        return Promise.resolve();
    } catch (error) {
        console.error('Ошибка загрузки СЦ:', error);
        return Promise.reject(error);
    }
}

// Переключение вкладки
async function switchNewTableTab(tab) {
    if (currentTab === tab) return;
    currentTab = tab;
    
    // Обновляем активную вкладку
    document.querySelectorAll('.new-table-tab').forEach(el => {
        el.classList.remove('active');
    });
    const tabElement = document.getElementById(`tab-${tab}`);
    if (tabElement) tabElement.classList.add('active');
    
    // Обновляем фильтр оплаты
    updatePaymentFilter();
    
    // Обновляем видимость фильтров
    updateFiltersVisibility();
    
    // Загружаем соответствующие данные для фильтра городов/СЦ и ждём их загрузки
    if (currentTab === 'fbs') {
        // Для FBS: загружаем СЦ и ждём их загрузки перед загрузкой данных таблицы
        try {
            await loadFBSCenters();
        } catch (err) {
            console.error('Ошибка загрузки СЦ:', err);
            // Всё равно обновляем фильтр (возможно, данные уже были загружены ранее)
            updateCityFilter();
        }
    } else {
        // Для FBO: загружаем города, если они ещё не загружены
        if (citiesList.length === 0) {
            try {
                await loadCities();
            } catch (err) {
                console.error('Ошибка загрузки городов:', err);
            }
        } else {
            updateCityFilter();
        }
    }
    
    // Загружаем данные таблицы после загрузки фильтров
    loadTableData();
}

// Обновление видимости фильтров в зависимости от вкладки
function updateFiltersVisibility() {
    const marketplaceFilter = document.getElementById('newTableMarketplaceFilter');
    const phoneFilter = document.getElementById('newTablePhoneFilter');
    const searchFilter = document.getElementById('newTableSearch');
    
    if (currentTab === 'fbo') {
        // Для FBO: показываем маркетплейс и поиск, скрываем телефон
        if (marketplaceFilter) marketplaceFilter.style.display = 'block';
        if (phoneFilter) {
            phoneFilter.style.display = 'none';
            phoneFilter.value = ''; // Очищаем значение при скрытии
        }
        if (searchFilter) searchFilter.style.display = 'block';
    } else {
        // Для FBS: показываем телефон, скрываем маркетплейс и поиск
        if (marketplaceFilter) {
            marketplaceFilter.style.display = 'none';
            marketplaceFilter.value = ''; // Очищаем значение при скрытии
        }
        if (phoneFilter) phoneFilter.style.display = '';
        if (searchFilter) {
            searchFilter.style.display = 'none';
            searchFilter.value = ''; // Очищаем значение при скрытии
        }
    }
    
    // Обновляем фильтр городов/СЦ только если данные уже загружены для текущей вкладки
    // Это предотвращает двойной вызов updateCityFilter() и пустой фильтр
    if (currentTab === 'fbo' && citiesList.length > 0) {
        updateCityFilter();
    } else if (currentTab === 'fbs' && fbsCentersList.length > 0) {
        updateCityFilter();
    }
    // Если данные не загружены, фильтр обновится после их загрузки в switchNewTableTab()
}

// Обновление фильтра оплаты в зависимости от вкладки
function updatePaymentFilter() {
    const paymentSelect = document.getElementById('newTablePaymentFilter');
    if (!paymentSelect) return;
    
    if (currentTab === 'fbo') {
        paymentSelect.innerHTML = `
            <option value="">Все типы оплаты</option>
            <option value="cash">Наличные</option>
            <option value="card">Карта</option>
            <option value="sbp">Онлайн(СБП)</option>
            <option value="invoice">По счету</option>
            <option value="безналичные">Безналичные</option>
            <option value="paid">Оплачено</option>
            <option value="debt">Долг</option>
        `;
    } else {
        paymentSelect.innerHTML = `
            <option value="">Все статусы</option>
            <option value="paid">Оплачено</option>
            <option value="debt">Долг</option>
        `;
    }
}

// Загрузка данных таблицы
async function loadTableData() {
    const container = document.getElementById('newTableContent');
    if (!container) return;
    
    container.innerHTML = '<div class="loading-state">Загрузка данных...</div>';
    
    try {
        const city = document.getElementById('newTableCityFilter')?.value || '';
        const payment = document.getElementById('newTablePaymentFilter')?.value || '';
        const dateFrom = document.getElementById('newTableDateFrom')?.value || '';
        const dateTo = document.getElementById('newTableDateTo')?.value || '';
        
        // Добавляем параметры пагинации для оптимизации загрузки (по умолчанию 100 записей)
        const limit = 100;
        const offset = 0;
        
        let url;
        if (currentTab === 'fbo') {
            // Для FBO: используем маркетплейс и поиск
            const marketplace = document.getElementById('newTableMarketplaceFilter')?.value || '';
            const search = document.getElementById('newTableSearch')?.value || '';
            url = `api/get_fbo_data.php?city=${encodeURIComponent(city)}&payment_type=${encodeURIComponent(payment)}&marketplace=${encodeURIComponent(marketplace)}&date_from=${encodeURIComponent(dateFrom)}&date_to=${encodeURIComponent(dateTo)}&search=${encodeURIComponent(search)}&limit=${limit}&offset=${offset}`;
        } else {
            // Для FBS: используем телефон вместо поиска
            const phone = document.getElementById('newTablePhoneFilter')?.value || '';
            url = `api/get_fbs_data.php?city=${encodeURIComponent(city)}&payment_status=${encodeURIComponent(payment)}&date_from=${encodeURIComponent(dateFrom)}&date_to=${encodeURIComponent(dateTo)}&phone=${encodeURIComponent(phone)}&limit=${limit}&offset=${offset}`;
        }
        
        const response = await fetch(url);
        if (!response.ok) throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        
        let result;
        try {
            result = await response.json();
        } catch (jsonError) {
            throw new Error('Сервер вернул невалидный JSON. Возможно, произошла ошибка на сервере.');
        }
        
        if (!result.success) throw new Error(result.message || 'Ошибка загрузки данных');
        
        currentData = result.data || [];
        renderTable(currentData);
    } catch (error) {
        console.error('Ошибка загрузки данных:', error);
        const errorMessage = error && error.message ? escapeHtml(String(error.message)) : 'Неизвестная ошибка';
        container.innerHTML = `<div class="error-state">Ошибка загрузки: ${errorMessage}</div>`;
    }
}

// Рендеринг таблицы
function renderTable(data) {
    const container = document.getElementById('newTableContent');
    if (!container) return;
    
    if (!data || data.length === 0) {
        container.innerHTML = '<div class="empty-state">Нет данных для отображения</div>';
        return;
    }
    
    // Используем массив вместо строковой конкатенации для оптимизации производительности
    const htmlParts = [];
    htmlParts.push('<div class="new-table-wrapper"><table class="new-table">');
    
    // Заголовки таблицы
    if (currentTab === 'fbo') {
        htmlParts.push(`
            <thead>
                <tr>
                    <th>Дата приёмки</th>
                    <th>Город</th>
                    <th>Отправитель</th>
                    <th>Отправитель (другое)</th>
                    <th>Направление</th>
                    <th>Дата сдачи</th>
                    <th>Тип</th>
                    <th>Кол-во</th>
                    <th>Сумма</th>
                    <th>Оплата</th>
                    <th>Фото</th>
                    <th>Комментарий</th>
                </tr>
            </thead>
        `);
    } else {
        htmlParts.push(`
            <thead>
                <tr>
                    <th>Дата создания</th>
                    <th>Город</th>
                    <th>ИП</th>
                    <th>Телефон</th>
                    <th>Кол-во</th>
                    <th>Сумма</th>
                    <th>Статус оплаты</th>
                    <th>Фото</th>
                    <th>Комментарий</th>
                </tr>
            </thead>
        `);
    }
    
    htmlParts.push('<tbody>');
    
    // Строки данных
    data.forEach(item => {
        if (currentTab === 'fbo') {
            // Форматируем даты с проверкой валидности
            let date = '—';
            if (item.submission_date) {
                try {
                    const dateObj = new Date(item.submission_date);
                    if (!isNaN(dateObj.getTime())) {
                        date = dateObj.toLocaleString('ru-RU', {
                            day: '2-digit',
                            month: '2-digit',
                            year: 'numeric',
                            hour: '2-digit',
                            minute: '2-digit'
                        });
                    }
                } catch (e) {
                    // Оставляем '—'
                }
            }
            
            let deliveryDate = '—';
            if (item.date_of_delivery) {
                try {
                    const dateObj = new Date(item.date_of_delivery);
                    if (!isNaN(dateObj.getTime())) {
                        deliveryDate = dateObj.toLocaleDateString('ru-RU');
                    }
                } catch (e) {
                    // Оставляем '—'
                }
            }
            
            // Экранируем все пользовательские данные для защиты от XSS
            const city = escapeHtml(item.city || '—');
            const senderPhone = escapeHtml(item.sender_phone || '—');
            const senderOther = escapeHtml(item.sender_other || '—');
            const direction = escapeHtml(item.direction || '—');
            const shipmentType = escapeHtml(item.shipment_type || '—');
            const paymentTypeTranslated = translatePaymentType(item.payment_type);
            const paymentType = escapeHtml(paymentTypeTranslated);
            const comment = escapeHtml(item.comment || '—');
            const photoPathsJson = JSON.stringify(item.photo_paths || []);
            const photoPathsJsonEscaped = escapeHtml(photoPathsJson);
            const photoSrc = item.photo_thumb ? escapeHtml(item.photo_thumb) : '';
            const parsedId = item.id != null ? parseInt(item.id, 10) : 0;
            const itemId = !isNaN(parsedId) ? parsedId : 0;
            
            htmlParts.push(`
                <tr>
                    <td>${date}</td>
                    <td>${city}</td>
                    <td>${senderPhone}</td>
                    <td>${senderOther}</td>
                    <td>${direction}</td>
                    <td>${deliveryDate}</td>
                    <td>${shipmentType}</td>
                    <td>${item.boxes != null ? item.boxes : 0}</td>
                    <td>${item.payment != null ? parseFloat(item.payment).toFixed(2) : '0.00'}</td>
                    <td>${paymentType}</td>
                    <td class="photo-cell">
                        ${photoSrc ? `<img src="${photoSrc}" alt="Фото" onclick="openNewTablePhoto(${itemId}, '${photoPathsJsonEscaped}')">` : '—'}
                    </td>
                    <td>${comment}</td>
                </tr>
            `);
        } else {
            // Форматируем дату с проверкой валидности
            let date = '—';
            if (item.created_at) {
                try {
                    const dateObj = new Date(item.created_at);
                    if (!isNaN(dateObj.getTime())) {
                        date = dateObj.toLocaleString('ru-RU', {
                            day: '2-digit',
                            month: '2-digit',
                            year: 'numeric',
                            hour: '2-digit',
                            minute: '2-digit'
                        });
                    }
                } catch (e) {
                    // Оставляем '—'
                }
            }
            
            const statusText = item.payment_status === 'debt' ? 'Долг' : 'Оплачено';
            const statusClass = item.payment_status === 'debt' ? 'status-debt' : 'status-paid';
            const statusIcon = item.payment_status === 'debt' ? '<i class="fas fa-exclamation-circle"></i>' : '<i class="fas fa-check-circle"></i>';
            
            // Экранируем все пользовательские данные для защиты от XSS
            const city = escapeHtml(item.city || '—');
            const company = escapeHtml(item.company || '—');
            const phone = escapeHtml(item.phone || '—');
            const comment = escapeHtml(item.comment || '—');
            const photoPathsJson = JSON.stringify(item.photo_paths || []);
            const photoPathsJsonEscaped = escapeHtml(photoPathsJson);
            const photoSrc = item.photo_thumb ? escapeHtml(item.photo_thumb) : '';
            const parsedId = item.id != null ? parseInt(item.id, 10) : 0;
            const itemId = !isNaN(parsedId) ? parsedId : 0;
            
            htmlParts.push(`
                <tr>
                    <td>${date}</td>
                    <td>${city}</td>
                    <td>${company}</td>
                    <td>${phone}</td>
                    <td>${item.quantity != null ? item.quantity : 0}</td>
                    <td>${item.amount != null ? parseFloat(item.amount).toFixed(2) : '0.00'}</td>
                    <td><span class="status-badge ${statusClass}">${statusIcon} ${statusText}</span></td>
                    <td class="photo-cell">
                        ${photoSrc ? `<img src="${photoSrc}" alt="Фото" onclick="openNewTablePhoto(${itemId}, '${photoPathsJsonEscaped}')">` : '—'}
                    </td>
                    <td>${comment}</td>
                </tr>
            `);
        }
    });
    
    htmlParts.push('</tbody></table></div>');
    // Используем join для более быстрой сборки HTML
    container.innerHTML = htmlParts.join('');
}

// Вспомогательная функция для экранирования HTML
function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return String(text).replace(/[&<>"']/g, m => map[m]);
}

// Функция перевода типа оплаты на русский язык
function translatePaymentType(paymentType) {
    if (!paymentType) return '—';
    
    const typeMap = {
        // Английские значения
        'cash': 'Наличные',
        'card': 'Карта',
        'sbp': 'Онлайн(СБП)',
        'invoice': 'По счету',
        'paid': 'Оплачено',
        'debt': 'Долг',
        // Русские значения (на случай если уже в русском виде)
        'наличные': 'Наличные',
        'безналичные': 'Безналичные',
        'карта': 'Карта',
        'сбп': 'Онлайн(СБП)',
        'оплачено': 'Оплачено',
        'долг': 'Долг'
    };
    
    const normalized = String(paymentType).toLowerCase().trim();
    return typeMap[normalized] || paymentType;
}

// Открытие галереи фото
function openNewTablePhoto(id, photoPathsJsonEscaped) {
    try {
        // JSON был экранирован через escapeHtml, поэтому сначала декодируем HTML-сущности
        // Создаём временный элемент для декодирования
        const tempDiv = document.createElement('div');
        tempDiv.innerHTML = photoPathsJsonEscaped;
        const photoPathsJson = tempDiv.textContent || tempDiv.innerText || photoPathsJsonEscaped;
        
        const photoPaths = JSON.parse(photoPathsJson);
        if (!photoPaths || !Array.isArray(photoPaths) || photoPaths.length === 0) return;
        
        // Экранируем путь к фото перед вставкой в HTML
        const firstPhoto = escapeHtml(photoPaths[0]);
        
        // Используем существующую функцию открытия фото или создаём новую
        if (typeof openPhotoGallery === 'function') {
            openPhotoGallery(id);
        } else {
            // Простое модальное окно для просмотра фото
            const modal = document.createElement('div');
            modal.className = 'photo-modal';
            modal.innerHTML = `
                <div class="photo-modal-content">
                    <span class="photo-modal-close">&times;</span>
                    <img src="${firstPhoto}" alt="Фото">
                </div>
            `;
            document.body.appendChild(modal);
            
            const closeBtn = modal.querySelector('.photo-modal-close');
            if (closeBtn) {
                closeBtn.onclick = () => modal.remove();
            }
            modal.onclick = (e) => { 
                if (e.target === modal) {
                    modal.remove();
                }
            };
        }
    } catch (error) {
        console.error('Ошибка открытия фото:', error);
        // Если не удалось распарсить JSON, пробуем использовать как обычную строку (для обратной совместимости)
        try {
            const tempDiv = document.createElement('div');
            tempDiv.innerHTML = photoPathsJsonEscaped;
            const photoSrc = escapeHtml(tempDiv.textContent || tempDiv.innerText || photoPathsJsonEscaped);
            
            const modal = document.createElement('div');
            modal.className = 'photo-modal';
            modal.innerHTML = `
                <div class="photo-modal-content">
                    <span class="photo-modal-close">&times;</span>
                    <img src="${photoSrc}" alt="Фото">
                </div>
            `;
            document.body.appendChild(modal);
            
            const closeBtn = modal.querySelector('.photo-modal-close');
            if (closeBtn) {
                closeBtn.onclick = () => modal.remove();
            }
            modal.onclick = (e) => { 
                if (e.target === modal) {
                    modal.remove();
                }
            };
        } catch (e2) {
            console.error('Критическая ошибка открытия фото:', e2);
        }
    }
}

// Экспорт в Excel
function exportNewTableToExcel() {
    const city = document.getElementById('newTableCityFilter')?.value || '';
    const payment = document.getElementById('newTablePaymentFilter')?.value || '';
    const dateFrom = document.getElementById('newTableDateFrom')?.value || '';
    const dateTo = document.getElementById('newTableDateTo')?.value || '';
    
    let url;
    if (currentTab === 'fbo') {
        const marketplace = document.getElementById('newTableMarketplaceFilter')?.value || '';
        url = `export_to_excel.php?city=${encodeURIComponent(city)}&payment_type=${encodeURIComponent(payment)}&marketplace=${encodeURIComponent(marketplace)}`;
    } else {
        // Для FBS экспорт с параметром city (если выбран конкретный СЦ) или без него (если "Все СЦ")
        const phone = document.getElementById('newTablePhoneFilter')?.value || '';
        url = `fbs/export_fbs.php?filterStatus=${encodeURIComponent(payment)}&filterStart=${encodeURIComponent(dateFrom)}&filterEnd=${encodeURIComponent(dateTo)}&filterPhone=${encodeURIComponent(phone)}`;
        // Добавляем city, если выбран конкретный СЦ
        if (city) {
            url += `&city=${encodeURIComponent(city)}`;
        }
    }
    
    window.open(url, '_blank');
}

// Экспорт функций в глобальную область
// Используем уникальное имя, чтобы не конфликтовать с window.switchTab из scheduleList.js
window.switchNewTableTab = switchNewTableTab;
window.loadNewTableData = loadTableData;
window.exportNewTableToExcel = exportNewTableToExcel;
window.openNewTablePhoto = openNewTablePhoto;
window.initNewTable = initNewTable;
