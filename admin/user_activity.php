<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';

session_start();
requireRole(['admin']);

$userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Активность пользователя</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background-color: #f6f7fb;
            margin: 0;
            padding: 20px;
            color: #0f172a;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.06);
            padding: 32px;
        }
        .header {
            margin-bottom: 32px;
        }
        .header h1 {
            margin: 0 0 8px 0;
            font-size: 28px;
            font-weight: 700;
            color: #1e293b;
        }
        .nav-link {
            display: inline-block;
            margin-bottom: 16px;
            text-decoration: none;
            color: #2563eb;
            font-size: 14px;
        }
        .filters {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
            margin-bottom: 24px;
            padding: 16px;
            background: #f8fafc;
            border-radius: 8px;
        }
        .filters label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 4px;
            color: #64748b;
        }
        .filters input,
        .filters select {
            width: 100%;
            padding: 6px;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            font-size: 14px;
        }
        .activity-table {
            width: 100%;
            border-collapse: collapse;
        }
        .activity-table th,
        .activity-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        .activity-table th {
            background: #f8fafc;
            font-weight: 600;
            font-size: 12px;
            color: #64748b;
            text-transform: uppercase;
        }
        .activity-table td {
            font-size: 14px;
            color: #1e293b;
        }
        .loading {
            text-align: center;
            padding: 40px;
            color: #64748b;
        }
        .pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin-top: 24px;
        }
        .pagination button {
            padding: 8px 16px;
            border: 1px solid #e2e8f0;
            background: #fff;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
        }
        .pagination button:hover:not(:disabled) {
            background: #f8fafc;
        }
        .pagination button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <a href="settings.php" class="nav-link">← Назад в центр управления</a>
            <h1>Активность пользователя</h1>
        </div>

        <div class="filters">
            <div>
                <label>ID пользователя</label>
                <input type="number" id="userIdInput" value="<?php echo htmlspecialchars($userId, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Введите ID пользователя">
            </div>
            <div>
                <label>Действие</label>
                <select id="actionFilter">
                    <option value="">Все</option>
                    <option value="page_view">Просмотр страницы</option>
                    <option value="order_create">Создание заказа</option>
                    <option value="order_status_change">Изменение статуса</option>
                    <option value="login">Вход</option>
                    <option value="logout">Выход</option>
                </select>
            </div>
            <div>
                <label>Дата от</label>
                <input type="date" id="dateFrom">
            </div>
            <div>
                <label>Дата до</label>
                <input type="date" id="dateTo">
            </div>
            <div style="display: flex; align-items: flex-end;">
                <button onclick="loadActivity()" style="padding: 8px 16px; background: #2563eb; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-size: 14px;">Загрузить</button>
            </div>
        </div>

        <div id="activityContainer" class="loading">Выберите пользователя и нажмите "Загрузить"</div>
    </div>

    <script>
        let currentPage = 1;
        let totalPages = 1;

        function loadActivity(page = 1) {
            const userId = document.getElementById('userIdInput').value;
            if (!userId || userId <= 0) {
                alert('Введите ID пользователя');
                return;
            }

            const action = document.getElementById('actionFilter').value;
            const dateFrom = document.getElementById('dateFrom').value;
            const dateTo = document.getElementById('dateTo').value;

            const params = new URLSearchParams({
                user_id: userId,
                page: page,
                per_page: 50
            });
            if (action) params.set('action', action);
            if (dateFrom) params.set('date_from', dateFrom);
            if (dateTo) params.set('date_to', dateTo);

            document.getElementById('activityContainer').innerHTML = '<div class="loading">Загрузка...</div>';

            fetch(`api/get_user_activity.php?${params.toString()}`, { credentials: 'same-origin' })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        renderActivity(data.activities || [], data.pagination || {});
                    } else {
                        document.getElementById('activityContainer').innerHTML = `<div class="loading">Ошибка: ${data.message || 'Неизвестная ошибка'}</div>`;
                    }
                })
                .catch(err => {
                    console.error('Error loading activity:', err);
                    document.getElementById('activityContainer').innerHTML = '<div class="loading">Ошибка загрузки активности</div>';
                });
        }

        function renderActivity(activities, pagination) {
            currentPage = pagination.page || 1;
            totalPages = pagination.total_pages || 1;

            const container = document.getElementById('activityContainer');
            
            if (activities.length === 0) {
                container.innerHTML = '<div class="loading">Нет данных об активности</div>';
                return;
            }

            container.innerHTML = `
                <table class="activity-table">
                    <thead>
                        <tr>
                            <th>Дата</th>
                            <th>Действие</th>
                            <th>URL</th>
                            <th>IP адрес</th>
                            <th>Метод</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${activities.map(activity => `
                            <tr>
                                <td>${escapeHtml(activity.created_at || '—')}</td>
                                <td>${escapeHtml(activity.action || '—')}</td>
                                <td style="max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${escapeHtml(activity.page_url || '')}">${escapeHtml(activity.page_url || '—')}</td>
                                <td>${escapeHtml(activity.ip_address || '—')}</td>
                                <td>${escapeHtml(activity.request_method || '—')}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
                <div class="pagination">
                    <button onclick="loadActivity(${currentPage - 1})" ${currentPage <= 1 ? 'disabled' : ''}>Назад</button>
                    <span style="padding: 8px 16px; display: flex; align-items: center;">Страница ${currentPage} из ${totalPages}</span>
                    <button onclick="loadActivity(${currentPage + 1})" ${currentPage >= totalPages ? 'disabled' : ''}>Вперед</button>
                </div>
            `;
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        <?php if ($userId > 0): ?>
        // Auto-load if user_id is provided
        window.onload = () => {
            loadActivity();
        };
        <?php endif; ?>
    </script>
</body>
</html>
