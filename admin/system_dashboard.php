<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';

session_start();
requireRole(['admin']);

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Дашборд системы</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background-color: #f6f7fb;
            margin: 0;
            padding: 20px;
            color: #0f172a;
        }
        .container {
            max-width: 1400px;
            margin: 0 auto;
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
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 32px;
        }
        .stat-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        }
        .stat-card-title {
            font-size: 14px;
            color: #64748b;
            margin-bottom: 8px;
        }
        .stat-card-value {
            font-size: 32px;
            font-weight: 700;
            color: #1e293b;
        }
        .chart-container {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 24px;
            margin-bottom: 32px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        }
        .chart-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 16px;
            color: #1e293b;
        }
        .top-errors-list {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        }
        .error-item {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
        }
        .error-item:last-child {
            border-bottom: none;
        }
        .error-message {
            font-size: 14px;
            color: #1e293b;
            margin-bottom: 4px;
        }
        .error-count {
            font-size: 12px;
            color: #64748b;
        }
        .loading {
            text-align: center;
            padding: 40px;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <a href="settings.php" class="nav-link">← Назад в центр управления</a>
            <h1>Дашборд системы</h1>
        </div>

        <div id="statsContainer" class="loading">Загрузка статистики...</div>
    </div>

    <script>
        let errorsChart = null;
        let severityChart = null;

        function loadStats(period = '7d') {
            fetch(`api/get_system_stats.php?period=${period}`, { credentials: 'same-origin' })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        renderStats(data.stats, data.period);
                    } else {
                        document.getElementById('statsContainer').innerHTML = '<div class="loading">Ошибка загрузки статистики</div>';
                    }
                })
                .catch(err => {
                    console.error('Error loading stats:', err);
                    document.getElementById('statsContainer').innerHTML = '<div class="loading">Ошибка загрузки статистики</div>';
                });
        }

        function renderStats(stats, period) {
            const container = document.getElementById('statsContainer');
            
            // Calculate totals
            const totalErrors = stats.errors_by_type.reduce((sum, item) => sum + item.count, 0);
            const criticalErrors = stats.errors_by_severity.find(s => s.severity === 'critical')?.count || 0;
            const securityEvents = stats.security_events?.count || 0;
            const todayErrors = stats.errors_timeline.filter(e => {
                const date = new Date(e.time);
                const today = new Date();
                return date.toDateString() === today.toDateString();
            }).reduce((sum, item) => sum + item.count, 0);

            container.innerHTML = `
                <div style="margin-bottom: 16px;">
                    <label style="margin-right: 12px;">Период:</label>
                    <select id="periodSelect" onchange="loadStats(this.value)" style="padding: 6px 12px; border: 1px solid #e2e8f0; border-radius: 6px;">
                        <option value="1d" ${period === '1d' ? 'selected' : ''}>Последние 24 часа</option>
                        <option value="7d" ${period === '7d' ? 'selected' : ''}>Последние 7 дней</option>
                        <option value="30d" ${period === '30d' ? 'selected' : ''}>Последние 30 дней</option>
                        <option value="90d" ${period === '90d' ? 'selected' : ''}>Последние 90 дней</option>
                    </select>
                </div>

                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-card-title">Всего ошибок</div>
                        <div class="stat-card-value">${totalErrors}</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-card-title">Критических ошибок</div>
                        <div class="stat-card-value" style="color: #dc2626;">${criticalErrors}</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-card-title">События безопасности</div>
                        <div class="stat-card-value" style="color: #f59e0b;">${securityEvents}</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-card-title">Ошибок за сегодня</div>
                        <div class="stat-card-value">${todayErrors}</div>
                    </div>
                </div>

                <div class="chart-container">
                    <div class="chart-title">График ошибок по времени</div>
                    <canvas id="errorsChart" style="max-height: 300px;"></canvas>
                </div>

                <div class="chart-container">
                    <div class="chart-title">Ошибки по серьезности</div>
                    <canvas id="severityChart" style="max-height: 300px;"></canvas>
                </div>

                <div class="top-errors-list">
                    <div class="chart-title">Топ ошибок</div>
                    <div id="topErrorsList"></div>
                </div>
            `;

            // Render charts
            renderErrorsChart(stats.errors_timeline);
            renderSeverityChart(stats.errors_by_severity);
            renderTopErrors(stats.top_errors);
        }

        function renderErrorsChart(timeline) {
            const ctx = document.getElementById('errorsChart');
            if (!ctx) return;

            if (errorsChart) {
                errorsChart.destroy();
            }

            errorsChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: timeline.map(item => item.time),
                    datasets: [{
                        label: 'Количество ошибок',
                        data: timeline.map(item => item.count),
                        borderColor: '#dc2626',
                        backgroundColor: 'rgba(220, 38, 38, 0.1)',
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        }

        function renderSeverityChart(severityData) {
            const ctx = document.getElementById('severityChart');
            if (!ctx) return;

            if (severityChart) {
                severityChart.destroy();
            }

            const colors = {
                critical: '#dc2626',
                high: '#f59e0b',
                medium: '#3b82f6',
                low: '#10b981'
            };

            severityChart = new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: severityData.map(item => item.severity),
                    datasets: [{
                        data: severityData.map(item => item.count),
                        backgroundColor: severityData.map(item => colors[item.severity] || '#64748b')
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true
                }
            });
        }

        function renderTopErrors(topErrors) {
            const container = document.getElementById('topErrorsList');
            if (!container) return;

            if (topErrors.length === 0) {
                container.innerHTML = '<div class="error-item">Нет данных</div>';
                return;
            }

            container.innerHTML = topErrors.map(item => `
                <div class="error-item">
                    <div class="error-message">${escapeHtml(item.message)}</div>
                    <div class="error-count">Встречается ${item.count} раз</div>
                </div>
            `).join('');
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Load stats on page load
        loadStats('7d');
    </script>
</body>
</html>
