<?php
/**
 * Админская страница для синхронизации статусов оплаты из Точка Банк
 */

session_start();
require_once __DIR__ . '/../auth_helper.php';
requireRole(['admin']);

$pageTitle = 'Синхронизация оплат Точка';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <link rel="stylesheet" href="/styles/layout.css">
    <style>
        .sync-container {
            max-width: 900px;
            margin: 40px auto;
            padding: 20px;
        }

        .sync-card {
            background: white;
            border-radius: 8px;
            padding: 30px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }

        .sync-card h2 {
            margin-top: 0;
            margin-bottom: 20px;
            color: #333;
        }

        .sync-form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .form-row {
            display: flex;
            gap: 15px;
            align-items: flex-end;
        }

        .form-group {
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            margin-bottom: 8px;
            font-weight: 500;
            color: #555;
        }

        .form-group input {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s;
        }

        .btn-primary {
            background: #4CAF50;
            color: white;
        }

        .btn-primary:hover {
            background: #45a049;
        }

        .btn-primary:disabled {
            background: #ccc;
            cursor: not-allowed;
        }

        .result-box {
            margin-top: 20px;
            padding: 15px;
            border-radius: 4px;
            display: none;
        }

        .result-box.success {
            background: #e8f5e9;
            border: 1px solid #4CAF50;
            color: #2e7d32;
        }

        .result-box.error {
            background: #ffebee;
            border: 1px solid #f44336;
            color: #c62828;
        }

        .result-box.info {
            background: #e3f2fd;
            border: 1px solid #2196F3;
            color: #1565c0;
        }

        .result-details {
            margin-top: 15px;
            font-size: 13px;
        }

        .result-details h4 {
            margin: 10px 0 5px 0;
            font-size: 14px;
        }

        .result-details ul {
            margin: 0;
            padding-left: 20px;
        }

        .result-details li {
            margin: 5px 0;
        }

        .info-text {
            color: #666;
            font-size: 14px;
            margin-bottom: 20px;
        }

        .spinner {
            display: none;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-top-color: white;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            margin-left: 10px;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .btn-content {
            display: flex;
            align-items: center;
            justify-content: center;
        }
    </style>
</head>
<body>
    <div class="sync-container">
        <div class="sync-card">
            <h2>📊 Синхронизация статусов оплаты Точка Банк</h2>

            <p class="info-text">
                Этот инструмент проверяет успешные оплаты через СБП в Точка Банке и автоматически обновляет
                статус <strong>payment_status</strong> в таблице заказов. Выберите период для проверки платежей.
            </p>

            <form id="syncForm" class="sync-form">
                <div class="form-row">
                    <div class="form-group">
                        <label for="fromDate">Дата от:</label>
                        <input type="date" id="fromDate" name="fromDate" required>
                    </div>

                    <div class="form-group">
                        <label for="toDate">Дата до:</label>
                        <input type="date" id="toDate" name="toDate" required>
                    </div>

                    <button type="submit" class="btn btn-primary" id="syncBtn">
                        <span class="btn-content">
                            <span>Синхронизировать</span>
                            <span class="spinner"></span>
                        </span>
                    </button>
                </div>

                <div id="resultBox" class="result-box"></div>
            </form>
        </div>

        <div class="sync-card">
            <h2>ℹ️ Информация</h2>
            <ul style="color: #666; font-size: 14px; line-height: 1.8;">
                <li>При создании платёжной ссылки ID заказа передаётся в Точка через поле <code>paymentLinkId</code></li>
                <li>После успешной оплаты клиентом статус в Точке меняется на <strong>APPROVED</strong></li>
                <li>Синхронизация проверяет все операции со статусом APPROVED за указанный период</li>
                <li>Статус <code>payment_status</code> в заказе меняется с "не оплачен" на "оплачен"</li>
                <li>Рекомендуется запускать синхронизацию несколько раз в день</li>
            </ul>
        </div>
    </div>

    <script>
        // Установка значений по умолчанию (последние 3 дня)
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date();
            const threeDaysAgo = new Date(today);
            threeDaysAgo.setDate(today.getDate() - 3);

            document.getElementById('toDate').valueAsDate = today;
            document.getElementById('fromDate').valueAsDate = threeDaysAgo;
        });

        // Обработка формы синхронизации
        document.getElementById('syncForm').addEventListener('submit', async function(e) {
            e.preventDefault();

            const syncBtn = document.getElementById('syncBtn');
            const spinner = syncBtn.querySelector('.spinner');
            const resultBox = document.getElementById('resultBox');
            const fromDate = document.getElementById('fromDate').value;
            const toDate = document.getElementById('toDate').value;

            // Показываем спиннер
            syncBtn.disabled = true;
            spinner.style.display = 'inline-block';
            resultBox.style.display = 'none';

            try {
                const response = await fetch(`/tochka/sync_tochka_payments_to_orders.php?fromDate=${fromDate}&toDate=${toDate}`, {
                    method: 'GET',
                    credentials: 'include',
                });

                const data = await response.json();

                if (data.success) {
                    resultBox.className = 'result-box success';
                    resultBox.style.display = 'block';

                    let html = `<strong>✅ ${data.message}</strong>`;

                    if (data.updated_orders > 0) {
                        html += `<div class="result-details">`;
                        html += `<h4>Обновлённые заказы (${data.updated_orders}):</h4>`;
                        html += `<ul>`;
                        data.updated_order_ids.forEach(id => {
                            html += `<li>Заказ №${id}</li>`;
                        });
                        html += `</ul>`;
                        html += `</div>`;
                    }

                    if (data.skipped && data.skipped.length > 0) {
                        html += `<div class="result-details">`;
                        html += `<h4>Пропущено операций (${data.skipped_count}):</h4>`;
                        html += `<ul>`;
                        data.skipped.slice(0, 5).forEach(item => {
                            html += `<li>${item.reason} (ID операции: ${item.operationId || 'N/A'})</li>`;
                        });
                        if (data.skipped.length > 5) {
                            html += `<li>... и ещё ${data.skipped.length - 5}</li>`;
                        }
                        html += `</ul>`;
                        html += `</div>`;
                    }

                    resultBox.innerHTML = html;
                } else {
                    resultBox.className = 'result-box error';
                    resultBox.style.display = 'block';
                    resultBox.innerHTML = `<strong>❌ Ошибка:</strong> ${data.message}`;
                }
            } catch (error) {
                resultBox.className = 'result-box error';
                resultBox.style.display = 'block';
                resultBox.innerHTML = `<strong>❌ Ошибка:</strong> ${error.message}`;
            } finally {
                // Скрываем спиннер
                syncBtn.disabled = false;
                spinner.style.display = 'none';
            }
        });
    </script>
</body>
</html>
