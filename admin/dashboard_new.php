<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';

requireRole(['admin', 'manager']);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FFIdeal — Управление</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../styles/admin_new.css">
</head>
<body>

<div class="admin-layout" data-admin-dashboard>
    
    <aside class="admin-sidebar">
        <div class="sidebar-header">
            <i class="fas fa-box-open"></i> FFIdeal Admin
        </div>
        <nav class="sidebar-nav">
            <button class="nav-item active" data-dashboard-tab="overview">
                <i class="fas fa-home fa-fw"></i> Обзор
            </button>
            <button class="nav-item" data-dashboard-tab="orders">
                <i class="fas fa-shopping-cart fa-fw"></i> Заказы
            </button>
            <button class="nav-item" data-dashboard-tab="requests">
                <i class="fas fa-truck-loading fa-fw"></i> Заявки
            </button>
            <button class="nav-item" data-dashboard-tab="clients">
                <i class="fas fa-users fa-fw"></i> Клиенты
            </button>
            <button class="nav-item" data-dashboard-tab="analytics">
                <i class="fas fa-chart-line fa-fw"></i> Аналитика
            </button>
            <button class="nav-item" data-dashboard-tab="reports">
                <i class="fas fa-file-alt fa-fw"></i> Отчеты
            </button>
            <div style="margin-top: auto; padding-top: 20px; border-top: 1px solid rgba(255,255,255,0.1);">
                <a href="../logout.php" class="nav-item">
                    <i class="fas fa-sign-out-alt fa-fw"></i> Выход
                </a>
            </div>
        </nav>
    </aside>

    <main class="admin-main">
        
        <header class="page-header">
            <div class="page-title">
                <h1>Панель управления</h1>
                <div class="text-muted" data-field="summary-period">Загрузка периода...</div>
            </div>
            <div class="page-actions">
                <button class="btn btn-secondary" data-action="toggle-filters">
                    <i class="fas fa-filter"></i> Фильтры
                </button>
                <button class="btn btn-primary" data-action="refresh-dashboard">
                    <i class="fas fa-sync-alt"></i> Обновить
                </button>
            </div>
        </header>

        <div class="card d-none" data-role="filters-body">
            <div class="card-header">
                <h3 class="card-title">Фильтрация данных</h3>
                <button class="btn btn-sm btn-secondary" data-action="reset-filters">Сбросить</button>
            </div>
            <div class="flex-row" style="flex-wrap: wrap;">
                <input type="date" class="form-control" data-filter="date_from">
                <input type="date" class="form-control" data-filter="date_to">
                <select class="form-control" data-filter="city">
                    <option value="">Все города</option>
                    </select>
                <button class="btn btn-primary" data-action="apply-filters">Применить</button>
            </div>
        </div>

        <section data-dashboard-panel="overview">
            
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Выручка</div>
                    <div class="stat-value" data-field="key-metric-revenue">—</div>
                    <div class="stat-change" data-field="key-metric-revenue-change">—</div>
                    <div style="height: 40px; margin-top: 10px;" data-role="revenue-sparkline"></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Заказы</div>
                    <div class="stat-value" data-field="key-metric-orders">—</div>
                    <div class="stat-change" data-field="key-metric-orders-change">—</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Прибыль</div>
                    <div class="stat-value" data-field="key-metric-profit">—</div>
                    <div class="stat-change" data-field="key-metric-profit-change">—</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Сейчас онлайн</div>
                    <div class="stat-value" data-role="online-stats">—</div>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 24px;">
                
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Требуют внимания</h3>
                        <button class="btn btn-sm btn-secondary" data-action="refresh-problems"><i class="fas fa-sync"></i></button>
                    </div>
                    <div data-role="problem-orders">
                        <div class="text-muted">Загрузка проблемных заказов...</div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Топ клиенты</h3>
                    </div>
                    <ul style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 12px;" data-role="top-clients">
                        <li class="text-muted">Загрузка...</li>
                    </ul>
                </div>

            </div>

            <div class="card" style="margin-top: 24px;">
                <div class="card-header">
                    <h3 class="card-title">Состояние системы</h3>
                    <div class="flex-row">
                        <span class="badge badge-neutral" data-field="system-health-status">OK</span>
                        <button class="btn btn-sm btn-secondary" data-action="refresh-system-health"><i class="fas fa-heartbeat"></i></button>
                    </div>
                </div>
                <div data-role="system-health-widgets" class="stats-grid">
                    </div>
            </div>

        </section> <section data-dashboard-panel="orders" class="d-none">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Все заказы</h3>
                    <div class="flex-row">
                        <button class="btn btn-secondary btn-sm" data-action="reload-orders"><i class="fas fa-sync"></i></button>
                    </div>
                </div>
                <div class="table-wrapper">
                    <table class="data-table" data-role="orders-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Клиент</th>
                                <th>Сумма</th>
                                <th>Склад</th>
                                <th>Статус</th>
                                <th>Дата</th>
                            </tr>
                        </thead>
                        <tbody data-role="orders-body">
                            <tr><td colspan="6" class="text-muted" style="text-align:center;">Загрузка...</td></tr>
                        </tbody>
                    </table>
                </div>
                <div style="padding: 16px; border-top: 1px solid var(--border);" data-role="orders-total">
                    Показано 0 заказов
                </div>
            </div>
        </section>

        <section data-dashboard-panel="requests" class="d-none">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Заявки на забор/доставку</h3>
                    <div class="flex-row">
                        <input type="search" class="form-control" placeholder="Поиск заявки..." data-request-filter="search">
                        <button class="btn btn-secondary btn-sm" data-action="refresh-requests">Обновить</button>
                        <button class="btn btn-primary btn-sm" data-action="export-requests">Экспорт CSV</button>
                    </div>
                </div>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Клиент</th>
                                <th>Статус</th>
                                <th>Тип</th>
                                <th>Адрес</th>
                                <th>Дата</th>
                            </tr>
                        </thead>
                        <tbody data-role="requests-body">
                            <tr><td colspan="6" class="text-muted">Загрузка...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        
        <section data-dashboard-panel="clients" class="d-none">
            <div class="card">
                 <div class="card-header">
                    <h3 class="card-title">База клиентов</h3>
                    <div class="flex-row">
                        <input type="search" class="form-control" placeholder="Поиск клиента..." data-client-filter="search">
                        <button class="btn btn-secondary btn-sm" data-action="refresh-clients">Обновить</button>
                    </div>
                </div>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Имя</th>
                                <th>Контакты</th>
                                <th>Тип</th>
                                <th>Статус</th>
                                <th>Регистрация</th>
                            </tr>
                        </thead>
                        <tbody data-role="clients-body"></tbody>
                    </table>
                </div>
                <div style="padding: 16px;" data-role="clients-total"></div>
            </div>
        </section>

        <section data-dashboard-panel="analytics" class="d-none">
            <div class="stats-grid">
                <div class="card">
                    <div class="card-header"><h3 class="card-title">Топ Города</h3></div>
                    <table class="data-table">
                        <thead><tr><th>Город</th><th>Заказы</th><th>Выручка</th></tr></thead>
                        <tbody data-role="cities-body"></tbody>
                    </table>
                </div>
                <div class="card">
                    <div class="card-header"><h3 class="card-title">Топ Склады</h3></div>
                    <table class="data-table">
                        <thead><tr><th>Склад</th><th>Заказы</th><th>Выручка</th></tr></thead>
                        <tbody data-role="top-warehouses"></tbody>
                    </table>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Тренды (Выручка и Заказы)</h3>
                    <select class="form-control" data-action="change-trends-period">
                        <option value="week">Неделя</option>
                        <option value="month" selected>Месяц</option>
                        <option value="year">Год</option>
                    </select>
                </div>
                <div style="height: 300px; position: relative;">
                    <canvas data-role="trends-chart"></canvas>
                    <div data-role="trends-placeholder" class="text-muted" style="position: absolute; top:50%; left:50%; transform:translate(-50%, -50%);"></div>
                </div>
            </div>
        </section>

        <section data-dashboard-panel="reports" class="d-none">
             <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Системные отчеты</h3>
                    <button class="btn btn-secondary btn-sm" data-action="refresh-reports">Обновить</button>
                </div>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                             <tr>
                                <th>ID</th>
                                <th>Тип</th>
                                <th>Получатель</th>
                                <th>Статус</th>
                                <th>Обновлен</th>
                            </tr>
                        </thead>
                        <tbody data-role="reports-body"></tbody>
                    </table>
                </div>
            </div>
        </section>

    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="/accountant/js/accountant-data.js"></script>
<script src="/admin/js/system-health-widgets.js"></script>
<script src="/admin/js/dashboard_remaster.js"></script> 

<script>
    // Небольшой фикс для переключения табов в новой структуре
    document.addEventListener('DOMContentLoaded', () => {
        const tabs = document.querySelectorAll('[data-dashboard-tab]');
        tabs.forEach(tab => {
            tab.addEventListener('click', function() {
                // Удаляем активный класс у всех
                tabs.forEach(t => t.classList.remove('active'));
                // Добавляем текущему
                this.classList.add('active');
                
                // JS dashboard.js сам обработает переключение панелей, 
                // так как он слушает те же атрибуты data-dashboard-tab
            });
        });
        
        // Инициализация
        if (typeof window.initializeAdminDashboard === 'function') {
            window.initializeAdminDashboard();
        }
    });
</script>

</body>
</html>