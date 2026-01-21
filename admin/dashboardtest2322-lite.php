<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';

session_start();

if (!isset($_SESSION['role'])) {
    http_response_code(403);
    echo 'Доступ запрещён';
    return;
}

requireRole(['admin', 'manager']);

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Дашборд (метрики)</title>
    <style>
        :root {
            color-scheme: light;
        }

        body {
            margin: 0;
            padding: 24px;
            font-family: "Inter", system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: #f1f5f9;
            color: #0f172a;
        }

        .admin-dashboard__container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .admin-dashboard__title {
            margin: 0 0 16px;
            font-size: 24px;
            font-weight: 700;
        }

        .admin-dashboard__metrics-grid {
            display: grid;
            gap: 16px;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        }

        .admin-dashboard__metric {
            background: #ffffff;
            border-radius: 14px;
            padding: 16px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
        }

        .admin-dashboard__metric-label {
            font-size: 13px;
            color: #64748b;
        }

        .admin-dashboard__metric-value {
            font-size: 24px;
            font-weight: 700;
        }

        .admin-dashboard__metric-change {
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: #64748b;
        }

        .admin-dashboard__metric-change--positive {
            color: #16a34a;
        }

        .admin-dashboard__metric-change--negative {
            color: #dc2626;
        }

        .admin-dashboard__metric-note {
            font-size: 12px;
            color: #94a3b8;
        }

        .admin-dashboard__metric-rows {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .admin-dashboard__metric-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 14px;
        }

        .admin-dashboard__metric-row-value {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .admin-dashboard__metric-controls {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-top: 8px;
        }

        .admin-dashboard__metric-input {
            display: flex;
            flex-direction: column;
            gap: 4px;
            font-size: 12px;
            color: #475569;
        }

        .admin-dashboard__metric-textarea {
            width: 100%;
            min-height: 64px;
            resize: vertical;
            font-family: inherit;
            font-size: 12px;
            padding: 8px 10px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: inherit;
            box-sizing: border-box;
        }

        .admin-dashboard__metric-textarea:focus {
            outline: 2px solid #cbd5e1;
            border-color: #94a3b8;
        }

        .admin-dashboard__metric-button {
            border: none;
            background: #2563eb;
            color: #ffffff;
            border-radius: 10px;
            padding: 10px 14px;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.2s ease, transform 0.1s ease;
        }

        .admin-dashboard__metric-button:hover,
        .admin-dashboard__metric-button:focus {
            background: #1d4ed8;
        }

        .admin-dashboard__metric-button:active {
            transform: translateY(1px);
        }

        .admin-dashboard__metric-status {
            font-size: 13px;
            color: #475569;
        }

        .admin-dashboard__metric-status--success {
            color: #16a34a;
        }

        .admin-dashboard__metric-status--error {
            color: #dc2626;
        }

        .admin-dashboard__metric-log {
            font-size: 12px;
            background: #f8fafc;
            border-radius: 10px;
            padding: 10px;
            margin: 0;
            white-space: pre-wrap;
            word-break: break-word;
            color: #0f172a;
        }
    </style>
</head>
<body>
<div class="admin-dashboard__container">
    <h1 class="admin-dashboard__title">Основные метрики</h1>
    <div class="admin-dashboard__metrics-grid">
        <div class="admin-dashboard__metric" data-metric="shipments">
            <span class="admin-dashboard__metric-label">Отправлений / заказов</span>
            <span class="admin-dashboard__metric-value" data-field="metric-shipments">—</span>
            <span class="admin-dashboard__metric-change" data-field="metric-shipments-change">—</span>
            <span class="admin-dashboard__metric-note" data-field="metric-shipments-note">Предыдущий период: —</span>
            <div class="admin-dashboard__metric-controls">
                <button class="admin-dashboard__metric-button" type="button" data-action="request">Запросить данные</button>
                <label class="admin-dashboard__metric-input">
                    <span>SQL-запрос</span>
                    <textarea class="admin-dashboard__metric-textarea" data-field="metric-sql-query" placeholder="SELECT COUNT(*) as total FROM shipments"></textarea>
                </label>
                <div class="admin-dashboard__metric-status" data-field="metric-status">Статус: —</div>
                <pre class="admin-dashboard__metric-log" data-field="metric-log">Лог: ожидает запроса</pre>
            </div>
        </div>
        <div class="admin-dashboard__metric" data-metric="active-orders">
            <span class="admin-dashboard__metric-label">Активные заказы</span>
            <span class="admin-dashboard__metric-value" data-field="metric-active-orders">—</span>
            <span class="admin-dashboard__metric-change" data-field="metric-active-orders-change">—</span>
            <span class="admin-dashboard__metric-note" data-field="metric-active-orders-note">Предыдущий период: —</span>
            <div class="admin-dashboard__metric-controls">
                <button class="admin-dashboard__metric-button" type="button" data-action="request">Запросить данные</button>
                <label class="admin-dashboard__metric-input">
                    <span>SQL-запрос</span>
                    <textarea class="admin-dashboard__metric-textarea" data-field="metric-sql-query" placeholder="SELECT COUNT(*) as total FROM shipments"></textarea>
                </label>
                <div class="admin-dashboard__metric-status" data-field="metric-status">Статус: —</div>
                <pre class="admin-dashboard__metric-log" data-field="metric-log">Лог: ожидает запроса</pre>
            </div>
        </div>
        <div class="admin-dashboard__metric" data-metric="revenue">
            <span class="admin-dashboard__metric-label">Выручка</span>
            <span class="admin-dashboard__metric-value" data-field="metric-revenue">—</span>
            <span class="admin-dashboard__metric-change" data-field="metric-revenue-change">—</span>
            <span class="admin-dashboard__metric-note" data-field="metric-revenue-note">Предыдущий период: —</span>
            <div class="admin-dashboard__metric-controls">
                <button class="admin-dashboard__metric-button" type="button" data-action="request">Запросить данные</button>
                <label class="admin-dashboard__metric-input">
                    <span>SQL-запрос</span>
                    <textarea class="admin-dashboard__metric-textarea" data-field="metric-sql-query" placeholder="SELECT COUNT(*) as total FROM shipments"></textarea>
                </label>
                <div class="admin-dashboard__metric-status" data-field="metric-status">Статус: —</div>
                <pre class="admin-dashboard__metric-log" data-field="metric-log">Лог: ожидает запроса</pre>
            </div>
        </div>
        <div class="admin-dashboard__metric" data-metric="profit">
            <span class="admin-dashboard__metric-label">Прибыль</span>
            <span class="admin-dashboard__metric-value" data-field="metric-profit">—</span>
            <span class="admin-dashboard__metric-change" data-field="metric-profit-change">—</span>
            <span class="admin-dashboard__metric-note" data-field="metric-profit-note">Данные о себестоимости недоступны</span>
            <div class="admin-dashboard__metric-controls">
                <button class="admin-dashboard__metric-button" type="button" data-action="request">Запросить данные</button>
                <label class="admin-dashboard__metric-input">
                    <span>SQL-запрос</span>
                    <textarea class="admin-dashboard__metric-textarea" data-field="metric-sql-query" placeholder="SELECT COUNT(*) as total FROM shipments"></textarea>
                </label>
                <div class="admin-dashboard__metric-status" data-field="metric-status">Статус: —</div>
                <pre class="admin-dashboard__metric-log" data-field="metric-log">Лог: ожидает запроса</pre>
            </div>
        </div>
        <div class="admin-dashboard__metric" data-metric="clients-total">
            <span class="admin-dashboard__metric-label">Клиентов (всего)</span>
            <span class="admin-dashboard__metric-value" data-field="metric-clients-total">—</span>
            <span class="admin-dashboard__metric-change" data-field="metric-clients-total-change">—</span>
            <span class="admin-dashboard__metric-note" data-field="metric-clients-total-note">Предыдущий период: —</span>
            <div class="admin-dashboard__metric-controls">
                <button class="admin-dashboard__metric-button" type="button" data-action="request">Запросить данные</button>
                <label class="admin-dashboard__metric-input">
                    <span>SQL-запрос</span>
                    <textarea class="admin-dashboard__metric-textarea" data-field="metric-sql-query" placeholder="SELECT COUNT(*) as total FROM shipments"></textarea>
                </label>
                <div class="admin-dashboard__metric-status" data-field="metric-status">Статус: —</div>
                <pre class="admin-dashboard__metric-log" data-field="metric-log">Лог: ожидает запроса</pre>
            </div>
        </div>
        <div class="admin-dashboard__metric" data-metric="clients-new">
            <span class="admin-dashboard__metric-label">Новые клиенты</span>
            <span class="admin-dashboard__metric-value" data-field="metric-clients-new">—</span>
            <span class="admin-dashboard__metric-change" data-field="metric-clients-new-change">—</span>
            <span class="admin-dashboard__metric-note" data-field="metric-clients-new-note">Предыдущий период: —</span>
            <div class="admin-dashboard__metric-controls">
                <button class="admin-dashboard__metric-button" type="button" data-action="request">Запросить данные</button>
                <label class="admin-dashboard__metric-input">
                    <span>SQL-запрос</span>
                    <textarea class="admin-dashboard__metric-textarea" data-field="metric-sql-query" placeholder="SELECT COUNT(*) as total FROM shipments"></textarea>
                </label>
                <div class="admin-dashboard__metric-status" data-field="metric-status">Статус: —</div>
                <pre class="admin-dashboard__metric-log" data-field="metric-log">Лог: ожидает запроса</pre>
            </div>
        </div>
        <div class="admin-dashboard__metric" data-metric="avg-order">
            <span class="admin-dashboard__metric-label">Средний чек</span>
            <span class="admin-dashboard__metric-value" data-field="metric-avg-order">—</span>
            <span class="admin-dashboard__metric-change" data-field="metric-avg-order-change">—</span>
            <span class="admin-dashboard__metric-note" data-field="metric-avg-order-note">Предыдущий период: —</span>
            <div class="admin-dashboard__metric-controls">
                <button class="admin-dashboard__metric-button" type="button" data-action="request">Запросить данные</button>
                <label class="admin-dashboard__metric-input">
                    <span>SQL-запрос</span>
                    <textarea class="admin-dashboard__metric-textarea" data-field="metric-sql-query" placeholder="SELECT COUNT(*) as total FROM shipments"></textarea>
                </label>
                <div class="admin-dashboard__metric-status" data-field="metric-status">Статус: —</div>
                <pre class="admin-dashboard__metric-log" data-field="metric-log">Лог: ожидает запроса</pre>
            </div>
        </div>
        <div class="admin-dashboard__metric" data-metric="returns">
            <span class="admin-dashboard__metric-label">Возвраты / отмены</span>
            <span class="admin-dashboard__metric-value" data-field="metric-returns">—</span>
            <span class="admin-dashboard__metric-change" data-field="metric-returns-change">—</span>
            <span class="admin-dashboard__metric-note" data-field="metric-returns-note">Предыдущий период: —</span>
            <div class="admin-dashboard__metric-controls">
                <button class="admin-dashboard__metric-button" type="button" data-action="request">Запросить данные</button>
                <label class="admin-dashboard__metric-input">
                    <span>SQL-запрос</span>
                    <textarea class="admin-dashboard__metric-textarea" data-field="metric-sql-query" placeholder="SELECT COUNT(*) as total FROM shipments"></textarea>
                </label>
                <div class="admin-dashboard__metric-status" data-field="metric-status">Статус: —</div>
                <pre class="admin-dashboard__metric-log" data-field="metric-log">Лог: ожидает запроса</pre>
            </div>
        </div>
        <div class="admin-dashboard__metric" data-metric="conversion">
            <span class="admin-dashboard__metric-label">Конверсия заявки → заказ</span>
            <span class="admin-dashboard__metric-value" data-field="metric-conversion">—</span>
            <span class="admin-dashboard__metric-change" data-field="metric-conversion-change">—</span>
            <span class="admin-dashboard__metric-note" data-field="metric-conversion-note">Предыдущий период: —</span>
            <div class="admin-dashboard__metric-controls">
                <button class="admin-dashboard__metric-button" type="button" data-action="request">Запросить данные</button>
                <label class="admin-dashboard__metric-input">
                    <span>SQL-запрос</span>
                    <textarea class="admin-dashboard__metric-textarea" data-field="metric-sql-query" placeholder="SELECT COUNT(*) as total FROM shipments"></textarea>
                </label>
                <div class="admin-dashboard__metric-status" data-field="metric-status">Статус: —</div>
                <pre class="admin-dashboard__metric-log" data-field="metric-log">Лог: ожидает запроса</pre>
            </div>
        </div>
        <div class="admin-dashboard__metric" data-metric="active-users-7d">
            <span class="admin-dashboard__metric-label">Активные пользователи (7 дней)</span>
            <span class="admin-dashboard__metric-value" data-field="metric-active-users-7d">—</span>
            <span class="admin-dashboard__metric-change" data-field="metric-active-users-7d-change">—</span>
            <span class="admin-dashboard__metric-note" data-field="metric-active-users-7d-note">Предыдущий период: —</span>
            <div class="admin-dashboard__metric-controls">
                <button class="admin-dashboard__metric-button" type="button" data-action="request">Запросить данные</button>
                <label class="admin-dashboard__metric-input">
                    <span>SQL-запрос</span>
                    <textarea class="admin-dashboard__metric-textarea" data-field="metric-sql-query" placeholder="SELECT COUNT(*) as total FROM shipments"></textarea>
                </label>
                <div class="admin-dashboard__metric-status" data-field="metric-status">Статус: —</div>
                <pre class="admin-dashboard__metric-log" data-field="metric-log">Лог: ожидает запроса</pre>
            </div>
        </div>
        <div class="admin-dashboard__metric" data-metric="requests">
            <span class="admin-dashboard__metric-label">Заявки</span>
            <div class="admin-dashboard__metric-rows">
                <div class="admin-dashboard__metric-row">
                    <span>Сегодня</span>
                    <div class="admin-dashboard__metric-row-value">
                        <span class="admin-dashboard__metric-value" data-field="metric-requests-today">—</span>
                        <span class="admin-dashboard__metric-change" data-field="metric-requests-today-change">—</span>
                    </div>
                </div>
                <div class="admin-dashboard__metric-row">
                    <span>Неделя</span>
                    <div class="admin-dashboard__metric-row-value">
                        <span class="admin-dashboard__metric-value" data-field="metric-requests-week">—</span>
                        <span class="admin-dashboard__metric-change" data-field="metric-requests-week-change">—</span>
                    </div>
                </div>
                <div class="admin-dashboard__metric-row">
                    <span>Месяц</span>
                    <div class="admin-dashboard__metric-row-value">
                        <span class="admin-dashboard__metric-value" data-field="metric-requests-month">—</span>
                        <span class="admin-dashboard__metric-change" data-field="metric-requests-month-change">—</span>
                    </div>
                </div>
            </div>
            <span class="admin-dashboard__metric-note" data-field="metric-requests-note">Предыдущие периоды: —</span>
            <div class="admin-dashboard__metric-controls">
                <button class="admin-dashboard__metric-button" type="button" data-action="request">Запросить данные</button>
                <label class="admin-dashboard__metric-input">
                    <span>SQL-запрос</span>
                    <textarea class="admin-dashboard__metric-textarea" data-field="metric-sql-query" placeholder="SELECT COUNT(*) as total FROM shipments"></textarea>
                </label>
                <div class="admin-dashboard__metric-status" data-field="metric-status">Статус: —</div>
                <pre class="admin-dashboard__metric-log" data-field="metric-log">Лог: ожидает запроса</pre>
            </div>
        </div>
    </div>
</div>
<script src="/accountant/js/accountant-data.js"></script>
<script src="/admin/js/dashboardtest2322.js"></script>
</body>
</html>
