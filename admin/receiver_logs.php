<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';

session_start();
requireRole(['admin', 'manager']);

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Логи приёмщика - IDEAL TranSport</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background-color: #f5f5f5;
            padding: 20px;
            color: #333;
        }
        .container {
            max-width: 1600px;
            margin: 0 auto;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            padding: 24px;
        }
        .header {
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 2px solid #e0e0e0;
        }
        .header h1 {
            font-size: 24px;
            font-weight: 600;
            color: #1a1a1a;
            margin-bottom: 8px;
        }
        .header .back-link {
            color: #2563eb;
            text-decoration: none;
            font-size: 14px;
        }
        .header .back-link:hover {
            text-decoration: underline;
        }
        .filters {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
            padding: 20px;
            background: #f9fafb;
            border-radius: 6px;
        }
        .filter-group {
            display: flex;
            flex-direction: column;
        }
        .filter-group label {
            font-size: 12px;
            font-weight: 500;
            color: #6b7280;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .filter-group select,
        .filter-group input {
            padding: 8px 12px;
            border: 1px solid #d1d5db;
            border-radius: 4px;
            font-size: 14px;
            background: white;
        }
        .filter-group input[type="search"] {
            width: 100%;
        }
        .filter-actions {
            display: flex;
            gap: 8px;
            align-items: flex-end;
        }
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-primary {
            background: #2563eb;
            color: white;
        }
        .btn-primary:hover {
            background: #1d4ed8;
        }
        .btn-secondary {
            background: #6b7280;
            color: white;
        }
        .btn-secondary:hover {
            background: #4b5563;
        }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-card {
            padding: 16px;
            background: #f9fafb;
            border-radius: 6px;
            border-left: 4px solid #2563eb;
        }
        .stat-card.error {
            border-left-color: #dc2626;
        }
        .stat-card.warning {
            border-left-color: #f59e0b;
        }
        .stat-card.success {
            border-left-color: #10b981;
        }
        .stat-card-label {
            font-size: 12px;
            color: #6b7280;
            margin-bottom: 4px;
        }
        .stat-card-value {
            font-size: 24px;
            font-weight: 600;
            color: #1a1a1a;
        }
        .logs-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
        }
        .logs-table th {
            background: #f9fafb;
            padding: 12px;
            text-align: left;
            font-size: 12px;
            font-weight: 600;
            color: #6b7280;
            text-transform: uppercase;
            border-bottom: 2px solid #e5e7eb;
        }
        .logs-table td {
            padding: 12px;
            border-bottom: 1px solid #e5e7eb;
            font-size: 14px;
        }
        .logs-table tr:hover {
            background: #f9fafb;
        }
        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .badge-qr { background: #dbeafe; color: #1e40af; }
        .badge-manual { background: #fef3c7; color: #92400e; }
        .badge-fbs { background: #e0e7ff; color: #3730a3; }
        .badge-success { background: #d1fae5; color: #065f46; }
        .badge-error { background: #fee2e2; color: #991b1b; }
        .badge-warning { background: #fef3c7; color: #92400e; }
        .badge-info { background: #dbeafe; color: #1e40af; }
        .log-message {
            max-width: 400px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .log-details {
            cursor: pointer;
            color: #2563eb;
        }
        .log-details:hover {
            text-decoration: underline;
        }
        .pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid #e5e7eb;
        }
        .pagination-info {
            color: #6b7280;
            font-size: 14px;
        }
        .pagination-controls {
            display: flex;
            gap: 8px;
        }
        .loading {
            text-align: center;
            padding: 40px;
            color: #6b7280;
        }
        .empty {
            text-align: center;
            padding: 40px;
            color: #6b7280;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            overflow-y: auto;
        }
        .modal-content {
            max-width: 900px;
            margin: 40px auto;
            background: white;
            border-radius: 8px;
            padding: 24px;
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid #e5e7eb;
        }
        .modal-header h2 {
            font-size: 20px;
            font-weight: 600;
        }
        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #6b7280;
        }
        .modal-close:hover {
            color: #1a1a1a;
        }
        .modal-body {
            max-height: 70vh;
            overflow-y: auto;
        }
        .detail-section {
            margin-bottom: 20px;
        }
        .detail-section h3 {
            font-size: 14px;
            font-weight: 600;
            color: #6b7280;
            margin-bottom: 8px;
            text-transform: uppercase;
        }
        .detail-section pre {
            background: #f9fafb;
            padding: 12px;
            border-radius: 4px;
            overflow-x: auto;
            font-size: 12px;
            max-height: 300px;
            overflow-y: auto;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <a href="system_dashboard.php" class="back-link">
                <i class="fas fa-arrow-left"></i> Назад к дашборду
            </a>
            <h1><i class="fas fa-clipboard-list"></i> Логи приёмщика</h1>
        </div>

        <div class="filters">
            <div class="filter-group">
                <label>Тип блока</label>
                <select id="filterBlockType">
                    <option value="">Все</option>
                    <option value="qr">QR приёмка</option>
                    <option value="manual">Ручная приёмка</option>
                    <option value="fbs">FBS</option>
                </select>
            </div>
            <div class="filter-group">
                <label>Тип события</label>
                <select id="filterEventType">
                    <option value="">Все</option>
                    <option value="error">Ошибки</option>
                    <option value="warning">Предупреждения</option>
                    <option value="success">Успех</option>
                    <option value="info">Информация</option>
                </select>
            </div>
            <div class="filter-group">
                <label>Дата от</label>
                <input type="date" id="filterDateFrom">
            </div>
            <div class="filter-group">
                <label>Дата до</label>
                <input type="date" id="filterDateTo">
            </div>
            <div class="filter-group">
                <label>Поиск</label>
                <input type="search" id="filterSearch" placeholder="Поиск по тексту...">
            </div>
            <div class="filter-actions">
                <button class="btn btn-primary" onclick="loadLogs()">
                    <i class="fas fa-search"></i> Применить
                </button>
                <button class="btn btn-secondary" onclick="resetFilters()">
                    <i class="fas fa-redo"></i> Сбросить
                </button>
            </div>
        </div>

        <div class="stats" id="statsContainer">
            <div class="stat-card">
                <div class="stat-card-label">Всего логов</div>
                <div class="stat-card-value" id="statTotal">0</div>
            </div>
        </div>

        <div id="logsContainer">
            <div class="loading">Загрузка логов...</div>
        </div>
    </div>

    <div class="modal" id="logModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Детали лога</h2>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body" id="modalBody"></div>
        </div>
    </div>

    <script>
        let currentPage = 0;
        const pageSize = 50;

        function loadLogs(page = 0) {
            currentPage = page;
            const params = new URLSearchParams();
            
            const blockType = document.getElementById('filterBlockType').value;
            const eventType = document.getElementById('filterEventType').value;
            const dateFrom = document.getElementById('filterDateFrom').value;
            const dateTo = document.getElementById('filterDateTo').value;
            const search = document.getElementById('filterSearch').value;

            if (blockType) params.append('block_type', blockType);
            if (eventType) params.append('event_type', eventType);
            if (dateFrom) params.append('date_from', dateFrom);
            if (dateTo) params.append('date_to', dateTo);
            if (search) params.append('search', search);
            
            params.append('limit', pageSize);
            params.append('offset', page * pageSize);

            document.getElementById('logsContainer').innerHTML = '<div class="loading">Загрузка логов...</div>';

            fetch(`../api/get_receiver_logs.php?${params.toString()}`)
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        renderLogs(data.logs);
                        renderStats(data.stats);
                        renderPagination(data.total, page);
                    } else {
                        document.getElementById('logsContainer').innerHTML = 
                            '<div class="empty">Ошибка загрузки логов</div>';
                    }
                })
                .catch(err => {
                    console.error(err);
                    document.getElementById('logsContainer').innerHTML = 
                        '<div class="empty">Ошибка загрузки логов</div>';
                });
        }

        function renderLogs(logs) {
            if (logs.length === 0) {
                document.getElementById('logsContainer').innerHTML = 
                    '<div class="empty">Логи не найдены</div>';
                return;
            }

            let html = '<table class="logs-table"><thead><tr>' +
                '<th>Время</th><th>Блок</th><th>Событие</th><th>Сообщение</th>' +
                '<th>Пользователь</th><th>Детали</th></tr></thead><tbody>';

            logs.forEach(log => {
                const time = new Date(log.created_at).toLocaleString('ru-RU');
                const blockBadge = `<span class="badge badge-${log.block_type}">${log.block_type.toUpperCase()}</span>`;
                const eventBadge = `<span class="badge badge-${log.event_type}">${log.event_type}</span>`;
                const message = log.message.length > 100 ? log.message.substring(0, 100) + '...' : log.message;
                const userId = log.user_id || '—';

                html += `<tr>
                    <td>${time}</td>
                    <td>${blockBadge}</td>
                    <td>${eventBadge}</td>
                    <td class="log-message" title="${log.message}">${escapeHtml(message)}</td>
                    <td>${userId}</td>
                    <td><span class="log-details" onclick="showLogDetails(${log.id})">Подробнее</span></td>
                </tr>`;
            });

            html += '</tbody></table>';
            document.getElementById('logsContainer').innerHTML = html;
        }

        function renderStats(stats) {
            const total = stats.reduce((sum, s) => sum + parseInt(s.count), 0);
            document.getElementById('statTotal').textContent = total;

            let statsHtml = '<div class="stat-card"><div class="stat-card-label">Всего логов</div><div class="stat-card-value">' + total + '</div></div>';
            
            stats.forEach(stat => {
                const blockName = stat.block_type === 'qr' ? 'QR' : stat.block_type === 'manual' ? 'Ручная' : 'FBS';
                const eventName = stat.event_type === 'error' ? 'Ошибки' : stat.event_type === 'warning' ? 'Предупреждения' : stat.event_type === 'success' ? 'Успех' : 'Инфо';
                const cardClass = stat.event_type === 'error' ? 'error' : stat.event_type === 'warning' ? 'warning' : stat.event_type === 'success' ? 'success' : '';
                
                statsHtml += `<div class="stat-card ${cardClass}">
                    <div class="stat-card-label">${blockName} - ${eventName}</div>
                    <div class="stat-card-value">${stat.count}</div>
                </div>`;
            });

            document.getElementById('statsContainer').innerHTML = statsHtml;
        }

        function renderPagination(total, page) {
            const totalPages = Math.ceil(total / pageSize);
            let paginationHtml = '<div class="pagination">';
            paginationHtml += `<div class="pagination-info">Показано ${page * pageSize + 1}-${Math.min((page + 1) * pageSize, total)} из ${total}</div>`;
            paginationHtml += '<div class="pagination-controls">';
            
            if (page > 0) {
                paginationHtml += `<button class="btn btn-secondary" onclick="loadLogs(${page - 1})">Назад</button>`;
            }
            if (page < totalPages - 1) {
                paginationHtml += `<button class="btn btn-secondary" onclick="loadLogs(${page + 1})">Вперёд</button>`;
            }
            
            paginationHtml += '</div></div>';
            document.getElementById('logsContainer').innerHTML += paginationHtml;
        }

        function showLogDetails(logId) {
            // Загружаем детали лога по ID
            fetch(`../api/get_receiver_logs.php?log_id=${logId}&limit=1&offset=0`)
                .then(r => {
                    if (!r.ok) {
                        throw new Error(`HTTP ${r.status}: ${r.statusText}`);
                    }
                    return r.json();
                })
                .then(data => {
                    if (!data || !data.success) {
                        throw new Error(data?.message || 'Ошибка получения данных');
                    }
                    if (!data.logs || data.logs.length === 0) {
                        throw new Error('Лог не найден');
                    }
                    const log = data.logs[0];
                        let html = '';
                        
                        html += `<div class="detail-section">
                            <h3>Основная информация</h3>
                            <pre>${JSON.stringify({
                                id: log.id,
                                block_type: log.block_type,
                                event_type: log.event_type,
                                message: log.message,
                                created_at: log.created_at,
                                user_id: log.user_id,
                                order_id: log.order_id,
                                shipment_id: log.shipment_id,
                                branch_code: log.branch_code,
                                duration_ms: log.duration_ms
                            }, null, 2)}</pre>
                        </div>`;

                        if (log.request_data) {
                            html += `<div class="detail-section">
                                <h3>Данные запроса</h3>
                                <pre>${JSON.stringify(log.request_data, null, 2)}</pre>
                            </div>`;
                        }

                        if (log.response_data) {
                            html += `<div class="detail-section">
                                <h3>Данные ответа</h3>
                                <pre>${JSON.stringify(log.response_data, null, 2)}</pre>
                            </div>`;
                        }

                        if (log.error_stack) {
                            html += `<div class="detail-section">
                                <h3>Stack Trace</h3>
                                <pre>${escapeHtml(log.error_stack)}</pre>
                            </div>`;
                        }

                        if (log.browser_info) {
                            html += `<div class="detail-section">
                                <h3>Информация о браузере</h3>
                                <pre>${JSON.stringify(log.browser_info, null, 2)}</pre>
                            </div>`;
                        }

                        document.getElementById('modalBody').innerHTML = html;
                        document.getElementById('logModal').style.display = 'block';
                    }
                })
                .catch(err => {
                    console.error('Ошибка загрузки деталей лога:', err);
                    document.getElementById('modalBody').innerHTML = 
                        `<div class="empty">Ошибка загрузки деталей лога: ${escapeHtml(err.message)}</div>`;
                    document.getElementById('logModal').style.display = 'block';
                });
        }

        function closeModal() {
            document.getElementById('logModal').style.display = 'none';
        }

        function resetFilters() {
            document.getElementById('filterBlockType').value = '';
            document.getElementById('filterEventType').value = '';
            document.getElementById('filterDateFrom').value = '';
            document.getElementById('filterDateTo').value = '';
            document.getElementById('filterSearch').value = '';
            loadLogs(0);
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Закрытие модального окна по клику вне его
        document.getElementById('logModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        // Загрузка логов при загрузке страницы
        loadLogs(0);
    </script>
</body>
</html>
