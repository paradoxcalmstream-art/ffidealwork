// Раздел "Долги" - управление долгами клиентов

let expandedClients = new Set(); // Множество раскрытых клиентов (client_id + client_type)
let debtsTableClickHandler = null; // Ссылка на обработчик событий таблицы для предотвращения дублирования

async function loadDebts() {
    const dynamicContent = document.getElementById('dynamicContent');
    if (!dynamicContent) return;
    
    setActiveSection('debts');
    dynamicContent.style.display = 'block';
    dynamicContent.innerHTML = `
        <h2>Долги клиентов</h2>
        <div id="debtsContainer">
            <div class="loading-message">Загрузка данных...</div>
        </div>
    `;
    
    await fetchAndRenderDebts();
}

async function fetchAndRenderDebts() {
    const container = document.getElementById('debtsContainer');
    if (!container) return;
    
    try {
        const response = await fetch('api/admin/debts/list.php');
        
        // Получаем сырой текст для диагностики
        const text = await response.text();
        
        if (!text || text.trim() === '') {
            console.error('ОШИБКА: Ответ сервера пустой!', {status: response.status});
            container.innerHTML = '<div class="error-message">Ошибка: сервер вернул пустой ответ (статус ' + response.status + ')</div>';
            return;
        }
        
        let result;
        try {
            result = JSON.parse(text);
        } catch (parseError) {
            console.error('ОШИБКА парсинга JSON:', parseError);
            console.error('Сырой ответ:', text);
            container.innerHTML = `<div class="error-message">Ошибка парсинга ответа: ${parseError.message}<br><small>Статус: ${response.status}, Длина ответа: ${text.length}</small></div>`;
            return;
        }
        
        if (!result.success) {
            container.innerHTML = `<div class="error-message">Ошибка загрузки данных: ${result.message || 'Неизвестная ошибка'}</div>`;
            return;
        }
        
        const clients = result.clients || [];
        
        if (clients.length === 0) {
            container.innerHTML = '<div class="info-message">Нет клиентов с долгами</div>';
            return;
        }
        
        await renderDebtsTable(clients);
    } catch (error) {
        console.error('Ошибка загрузки долгов:', error);
        container.innerHTML = `<div class="error-message">Ошибка загрузки данных: ${error.message}</div>`;
    }
}

async function renderDebtsTable(clients) {
    const container = document.getElementById('debtsContainer');
    if (!container) return;
    
    let html = `
        <table class="data-table debts-table">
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
        const isExpanded = expandedClients.has(clientKey);
        const phone = client.client_phone || '—';
        const formattedDebt = formatMoney(client.total_debt);
        
        // Заранее вычисляем класс иконки и текст кнопки, чтобы избежать ошибки парсинга
        const chevronClass = isExpanded ? 'up' : 'down';
        const buttonText = isExpanded ? 'Скрыть' : 'Детали';
        const iconClass = `fas fa-chevron-${chevronClass}`;
        
        html += `
            <tr class="debt-client-row" data-client-id="${escapeHtml(client.client_id)}" data-client-type="${escapeHtml(client.client_type)}">
                <td><strong>${escapeHtml(client.display_name)}</strong></td>
                <td>${escapeHtml(phone)}</td>
                <td><strong>${formattedDebt}</strong></td>
                <td>${client.orders_count}</td>
                <td>
                    <button class="btn-toggle-details" data-client-id="${escapeHtml(client.client_id)}" data-client-type="${escapeHtml(client.client_type)}">
                        <i class="${iconClass}"></i>
                        ${buttonText}
                    </button>
                </td>
            </tr>
        `;
        
        if (isExpanded) {
            html += `
                <tr class="debt-orders-row" data-client-id="${escapeHtml(client.client_id)}" data-client-type="${escapeHtml(client.client_type)}">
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
                padding: 4px 8px;
                background: transparent;
                color: #666;
                border: 1px solid #ddd;
                border-radius: 3px;
                cursor: pointer;
                font-size: 13px;
                transition: all 0.2s;
            }
            .btn-toggle-details:hover {
                background-color: #f5f5f5;
                border-color: #bbb;
                color: #333;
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
    `;
    
    container.innerHTML = html;
    
    // Добавляем делегирование событий для кнопок "Детали"
    // После innerHTML старая таблица удалена, обработчик с ней тоже удален
    // Просто очищаем ссылку и создаем новый обработчик для новой таблицы
    const table = container.querySelector('.debts-table');
    if (table) {
        // Очищаем ссылку на старый обработчик (старая таблица уже удалена)
        debtsTableClickHandler = null;
        
        // Создаем новый обработчик и сохраняем ссылку на него
        debtsTableClickHandler = function(event) {
            const button = event.target.closest('.btn-toggle-details');
            if (!button) return;
            
            const clientId = button.getAttribute('data-client-id');
            const clientType = button.getAttribute('data-client-type');
            if (clientId && clientType) {
                toggleClientDetails(clientId, clientType);
            }
        };
        
        table.addEventListener('click', debtsTableClickHandler);
    }
    
    // Загружаем заказы для уже раскрытых клиентов
    // Используем for...of вместо forEach для поддержки await
    for (const client of clients) {
        const clientKey = `${client.client_type}_${client.client_id}`;
        if (expandedClients.has(clientKey)) {
            await loadClientOrders(client.client_id, client.client_type);
        }
    }
}

async function toggleClientDetails(clientId, clientType) {
    const clientKey = `${clientType}_${clientId}`;
    
    // Используем надежный способ поиска элементов через перебор
    const container = document.getElementById('debtsContainer');
    const clientRow = findElementByDataAttributes(
        container,
        'debt-client-row',
        {
            'data-client-id': String(clientId),
            'data-client-type': String(clientType)
        }
    );
    
    if (!clientRow) return;
    
    const button = clientRow.querySelector('.btn-toggle-details');
    if (!button) return;
    
    if (expandedClients.has(clientKey)) {
        expandedClients.delete(clientKey);
        // Удаляем строку с заказами
        const ordersRow = findElementByDataAttributes(
            container,
            'debt-orders-row',
            {
                'data-client-id': String(clientId),
                'data-client-type': String(clientType)
            }
        );
        if (ordersRow) {
            ordersRow.remove();
        }
        // Обновляем иконку и текст кнопки
        button.innerHTML = '<i class="fas fa-chevron-down"></i> Детали';
    } else {
        expandedClients.add(clientKey);
        // Добавляем строку с заказами
        const ordersRow = document.createElement('tr');
        ordersRow.className = 'debt-orders-row';
        // setAttribute автоматически экранирует значения, не нужно использовать escapeHtml
        ordersRow.setAttribute('data-client-id', String(clientId));
        ordersRow.setAttribute('data-client-type', String(clientType));
        ordersRow.innerHTML = `
            <td colspan="5">
                <div class="debt-orders-container">
                    <div class="loading-orders">Загрузка заказов...</div>
                </div>
            </td>
        `;
        clientRow.insertAdjacentElement('afterend', ordersRow);
        // Обновляем иконку и текст кнопки
        button.innerHTML = '<i class="fas fa-chevron-up"></i> Скрыть';
        await loadClientOrders(clientId, clientType);
    }
}

async function loadClientOrders(clientId, clientType) {
    // Используем надежный способ поиска элементов через перебор
    const debtsContainer = document.getElementById('debtsContainer');
    const ordersRow = findElementByDataAttributes(
        debtsContainer,
        'debt-orders-row',
        {
            'data-client-id': String(clientId),
            'data-client-type': String(clientType)
        }
    );
    
    if (!ordersRow) return;
    
    const container = ordersRow.querySelector('.debt-orders-container');
    if (!container) return;
    
    try {
        const response = await fetch(`api/admin/debts/orders.php?client_id=${encodeURIComponent(clientId)}&client_type=${encodeURIComponent(clientType)}`);
        
        // Получаем сырой текст для диагностики
        const text = await response.text();
        
        if (!text || text.trim() === '') {
            console.error('ОШИБКА: Ответ сервера пустой!', {status: response.status});
            container.innerHTML = '<div class="error-message">Ошибка: сервер вернул пустой ответ (статус ' + response.status + ')</div>';
            return;
        }
        
        let result;
        try {
            result = JSON.parse(text);
        } catch (parseError) {
            console.error('ОШИБКА парсинга JSON:', parseError);
            console.error('Сырой ответ:', text);
            container.innerHTML = `<div class="error-message">Ошибка парсинга ответа: ${parseError.message}<br><small>Статус: ${response.status}, Длина ответа: ${text.length}</small></div>`;
            return;
        }
        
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
            const orderDate = formatDate(order.submission_date || order.order_date);
            const formattedPayment = formatMoney(order.payment);
            
            // Убеждаемся, что order_id и payment - это числа для безопасной вставки в onclick
            const orderIdNum = Number(order.order_id) || 0;
            const paymentNum = Number(order.payment) || 0;
            
            html += `
                <tr>
                    <td>#${order.order_id}</td>
                    <td>${orderDate}</td>
                    <td><strong>${formattedPayment}</strong></td>
                    <td>${escapeHtml(order.city || '—')}</td>
                    <td>${escapeHtml(order.warehouses || '—')}</td>
                    <td>
                        <button class="btn-pay-debt" onclick="payDebt(${orderIdNum}, ${paymentNum})">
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

function payDebt(orderId, paymentAmount) {
    // Убеждаемся, что это числа
    const orderIdNum = Number(orderId) || 0;
    const paymentNum = Number(paymentAmount) || 0;
    
    // Создаём модальное окно для выбора типа оплаты
    const modal = document.createElement('div');
    modal.className = 'modal';
    modal.id = 'payDebtModal';
    modal.innerHTML = `
        <div class="modal-content" style="max-width: 500px;">
            <span class="modal-close" onclick="closePayDebtModal()">&times;</span>
            <h3>Погашение долга</h3>
            <p><strong>Заказ #${orderIdNum}</strong></p>
            <p>Сумма: <strong>${formatMoney(paymentNum)}</strong></p>
            <div style="margin: 20px 0;">
                <label for="paymentTypeSelect">Тип оплаты:</label>
                <select id="paymentTypeSelect" style="width: 100%; padding: 8px; margin-top: 8px;">
                    <option value="Наличные">Наличные</option>
                    <option value="Онлайн(СБП)">Онлайн(СБП)</option>
                </select>
            </div>
            <div style="text-align: right; margin-top: 20px;">
                <button onclick="closePayDebtModal()" style="padding: 8px 16px; margin-right: 10px; background-color: #ccc; border: none; border-radius: 4px; cursor: pointer;">Отмена</button>
                <button onclick="confirmPayDebt(${orderIdNum}, ${paymentNum})" style="padding: 8px 16px; background-color: #4CAF50; color: white; border: none; border-radius: 4px; cursor: pointer;">Погасить</button>
            </div>
        </div>
        <style>
            .modal {
                display: block;
                position: fixed;
                z-index: 1000;
                left: 0;
                top: 0;
                width: 100%;
                height: 100%;
                background-color: rgba(0,0,0,0.5);
            }
            .modal-content {
                background-color: #fefefe;
                margin: 15% auto;
                padding: 20px;
                border: 1px solid #888;
                border-radius: 8px;
                box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            }
            .modal-close {
                color: #aaa;
                float: right;
                font-size: 28px;
                font-weight: bold;
                cursor: pointer;
            }
            .modal-close:hover {
                color: #000;
            }
        </style>
    `;
    
    document.body.appendChild(modal);
    
    // Закрытие по клику вне модального окна
    modal.addEventListener('click', function(event) {
        if (event.target === modal) {
            closePayDebtModal();
        }
    });
}

function closePayDebtModal() {
    const modal = document.getElementById('payDebtModal');
    if (modal) {
        modal.remove();
    }
}

async function confirmPayDebt(orderId, paymentAmount) {
    const paymentTypeSelect = document.getElementById('paymentTypeSelect');
    if (!paymentTypeSelect) {
        alert('Ошибка: не найден выбор типа оплаты');
        return;
    }
    
    const paymentType = paymentTypeSelect.value;
    
    try {
        const response = await fetch('api/accountant/update_payment.php', {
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
        
        // Получаем сырой текст для диагностики
        const text = await response.text();
        
        if (!text || text.trim() === '') {
            console.error('ОШИБКА: Ответ сервера пустой!', {status: response.status});
            alert('Ошибка: сервер вернул пустой ответ (статус ' + response.status + ')');
            return;
        }
        
        let result;
        try {
            result = JSON.parse(text);
        } catch (parseError) {
            console.error('ОШИБКА парсинга JSON:', parseError);
            console.error('Сырой ответ:', text);
            alert('Ошибка парсинга ответа: ' + parseError.message);
            return;
        }
        
        if (result.success) {
            closePayDebtModal();
            alert('Долг успешно погашен');
            // Перезагружаем список долгов
            await fetchAndRenderDebts();
        } else {
            alert('Ошибка при погашении долга: ' + (result.message || 'Неизвестная ошибка'));
        }
    } catch (error) {
        console.error('Ошибка погашения долга:', error);
        alert('Ошибка при погашении долга: ' + error.message);
    }
}

function formatMoney(amount) {
    return new Intl.NumberFormat('ru-RU', {
        style: 'currency',
        currency: 'RUB',
        minimumFractionDigits: 2
    }).format(amount);
}

function formatDate(dateString) {
    if (!dateString) return '—';
    const date = new Date(dateString);
    if (isNaN(date.getTime())) return dateString;
    return date.toLocaleDateString('ru-RU', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
    });
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Надежный поиск элемента по data-атрибутам без использования CSS селекторов
// Используется как альтернатива querySelector для случаев, когда CSS.escape недоступен
function findElementByDataAttributes(container, className, dataAttributes) {
    if (!container) return null;
    
    const elements = container.querySelectorAll('.' + className);
    for (let i = 0; i < elements.length; i++) {
        const element = elements[i];
        let matches = true;
        
        for (const [attr, value] of Object.entries(dataAttributes)) {
            // Нормализуем значения для сравнения: браузер автоматически декодирует HTML-сущности
            // при парсинге, поэтому сравниваем строковые представления
            const elementValue = element.getAttribute(attr);
            const searchValue = String(value);
            
            // Проверяем на null и сравниваем нормализованные значения
            // getAttribute() всегда возвращает string | null, но не undefined
            if (elementValue === null || elementValue !== searchValue) {
                matches = false;
                break;
            }
        }
        
        if (matches) {
            return element;
        }
    }
    
    return null;
}