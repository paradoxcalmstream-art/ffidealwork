/**
 * FFIdeal Admin Dashboard Remaster Core
 * Оживляет интерфейс: переключает вкладки и грузит данные.
 */

document.addEventListener('DOMContentLoaded', () => {
    initNavigation();
    loadOverview(); // Загружаем главную сразу
});

// --- 1. Навигация (Табы) ---
function initNavigation() {
    const tabs = document.querySelectorAll('[data-dashboard-tab]');
    const panels = document.querySelectorAll('[data-dashboard-panel]');

    tabs.forEach(tab => {
        tab.addEventListener('click', (e) => {
            e.preventDefault();
            const targetName = tab.getAttribute('data-dashboard-tab');

            // 1. UI: Переключаем активный класс в меню
            tabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');

            // 2. UI: Показываем нужную панель
            panels.forEach(panel => {
                if (panel.getAttribute('data-dashboard-panel') === targetName) {
                    panel.classList.remove('d-none');
                    // 3. DATA: Подгружаем данные, если открыли впервые
                    loadSectionData(targetName, panel);
                } else {
                    panel.classList.add('d-none');
                }
            });
        });
    });
}

// --- 2. Маршрутизатор загрузки ---
// Чтобы не грузить всё сразу, грузим по запросу
const loadedSections = { overview: true };

function loadSectionData(sectionName, panelEl) {
    if (loadedSections[sectionName]) return; // Уже загружено

    console.log(`📡 Загрузка данных раздела: ${sectionName}...`);
    
    switch (sectionName) {
        case 'orders':
            fetchAndRenderTable('/get_orders.php', panelEl.querySelector('[data-role="orders-body"]'), 'orders');
            break;
        case 'requests':
            fetchAndRenderTable('/get_pickup_requests.php', panelEl.querySelector('[data-role="requests-body"]'), 'requests');
            break;
        case 'clients':
            fetchAndRenderTable('/get_clients.php', panelEl.querySelector('[data-role="clients-body"]'), 'clients');
            break;
        case 'analytics':
            // Тут можно вызвать построение графиков
            break;
    }
    loadedSections[sectionName] = true;
}

// --- 3. Универсальный загрузчик таблиц ---
async function fetchAndRenderTable(url, tbody, type) {
    if (!tbody) return;
    
    tbody.innerHTML = '<tr><td colspan="10" class="text-muted text-center"><i class="fas fa-spinner fa-spin"></i> Загрузка данных...</td></tr>';

    try {
        const res = await fetch(url);
        // Пытаемся понять, что вернул сервер (JSON или HTML)
        const contentType = res.headers.get("content-type");
        
        let data;
        if (contentType && contentType.includes("application/json")) {
            const json = await res.json();
            data = json.data || json; // Адаптация под разные форматы API
        } else {
            // Если сервер вернул HTML (старый стиль), это сложнее.
            // Пока предположим, что API переписаны на JSON. 
            // Если нет — скажите, я переделаю этот блок.
            throw new Error('Сервер вернул HTML вместо JSON. Нужен API.');
        }

        if (!Array.isArray(data)) {
            // Если пришел объект {success:true, orders: [...] }
            if (data.orders) data = data.orders;
            else if (data.clients) data = data.clients;
            else if (data.requests) data = data.requests;
            else throw new Error('Некорректный формат ответа');
        }

        renderRows(tbody, data, type);

    } catch (err) {
        console.error(`Ошибка загрузки ${type}:`, err);
        tbody.innerHTML = `<tr><td colspan="10" class="text-danger text-center">Ошибка: ${err.message}</td></tr>`;
    }
}

// --- 4. Рендеринг (HTML генерация) ---
function renderRows(tbody, data, type) {
    if (data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="10" class="text-center">Нет данных</td></tr>';
        return;
    }

    let html = '';
    data.forEach(item => {
        if (type === 'orders') {
            html += `
                <tr>
                    <td><a href="#" class="fw-bold">#${item.order_number || item.id}</a></td>
                    <td>${item.client_name || 'Не указан'}</td>
                    <td>${item.total_amount || 0} ₽</td>
                    <td>${item.warehouse || '-'}</td>
                    <td>${getStatusBadge(item.status)}</td>
                    <td>${item.created_at || item.date}</td>
                </tr>`;
        } else if (type === 'requests') {
            html += `
                <tr>
                    <td>${item.id}</td>
                    <td>${item.client_name || 'Гость'}</td>
                    <td>${getStatusBadge(item.status)}</td>
                    <td>${item.type || 'Забор'}</td>
                    <td>${item.address || '-'}</td>
                    <td>${item.created_at}</td>
                </tr>`;
        } else if (type === 'clients') {
            html += `
                <tr>
                    <td>${item.id}</td>
                    <td>${item.name}</td>
                    <td>${item.phone || item.email}</td>
                    <td>${item.type || 'Физ.лицо'}</td>
                    <td><span class="badge badge-success">Активен</span></td>
                    <td>${item.created_at || '-'}</td>
                </tr>`;
        }
    });
    tbody.innerHTML = html;
    
    // Обновляем счетчики (если есть)
    const countEl = document.querySelector(`[data-role="${type}-total"]`);
    if (countEl) countEl.innerText = `Всего записей: ${data.length}`;
}

// Вспомогательная: цвета статусов
function getStatusBadge(status) {
    const map = {
        'new': '<span class="badge badge-primary">Новый</span>',
        'pending': '<span class="badge badge-warning">В работе</span>',
        'completed': '<span class="badge badge-success">Выполнен</span>',
        'cancelled': '<span class="badge badge-danger">Отменен</span>'
    };
    return map[status] || `<span class="badge badge-neutral">${status}</span>`;
}

// --- 5. Заглушка для Обзора ---
function loadOverview() {
    // Тут можно дернуть get_dashboard_stats.php, если он есть
    // Пока оставим пустым, так как system-health-widgets.js работает сам по себе
}