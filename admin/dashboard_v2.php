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
    <title>Дашборд v2</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #f5f5f5;
            padding: 20px;
        }

        .dashboard {
            max-width: 1400px;
            margin: 0 auto;
        }

        .dashboard-header {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }

        .dashboard-header h1 {
            font-size: 24px;
            color: #333;
            margin-bottom: 10px;
        }

        .dashboard-header .subtitle {
            color: #666;
            font-size: 14px;
        }

        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .metric-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }

        .metric-card .label {
            color: #666;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .metric-card .value {
            font-size: 32px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }

        .metric-card .change {
            font-size: 14px;
            color: #666;
        }

        .metric-card .change.positive {
            color: #10b981;
        }

        .metric-card .change.negative {
            color: #ef4444;
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: #666;
        }

        .error {
            background: #fee;
            color: #c00;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .refresh-btn {
            background: #2563eb;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .refresh-btn:hover {
            background: #1d4ed8;
        }

        .status {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <div class="dashboard-header">
            <h1>Дашборд Администратора v2</h1>
            <p class="subtitle">Новая версия - простая и рабочая</p>
            <button class="refresh-btn" onclick="loadDashboard()">Обновить данные</button>
            <div class="status" id="status">Готов к загрузке</div>
        </div>

        <div id="error-container"></div>

        <div class="metrics-grid" id="metrics-grid">
            <div class="loading">Загрузка метрик...</div>
        </div>
    </div>

    <script src="js/dashboard_v2.js"></script>
</body>
</html>
