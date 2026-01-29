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
    <title>Центр управления</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
        .header p {
            margin: 0;
            font-size: 14px;
            color: #64748b;
        }
        .nav-link {
            display: inline-block;
            margin-bottom: 16px;
            text-decoration: none;
            color: #2563eb;
            font-size: 14px;
        }
        .nav-link:hover {
            text-decoration: underline;
        }
        .nav-link.secondary {
            color: #64748b;
            margin-left: 12px;
        }
        .settings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
        }
        .setting-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 24px;
            transition: all 0.2s;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
            display: block;
        }
        .setting-card:hover {
            border-color: #2563eb;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.1);
            transform: translateY(-2px);
        }
        .setting-card-icon {
            font-size: 32px;
            color: #2563eb;
            margin-bottom: 12px;
        }
        .setting-card-title {
            font-size: 18px;
            font-weight: 600;
            margin: 0 0 8px 0;
            color: #1e293b;
        }
        .setting-card-description {
            font-size: 14px;
            color: #64748b;
            margin: 0;
            line-height: 1.5;
        }
        @media (max-width: 768px) {
            .settings-grid {
                grid-template-columns: 1fr;
            }
            .container {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <a href="../index.php" class="nav-link">← Назад в админку</a>
            <h1>Центр управления</h1>
            <p>Управление настройками и функциями системы</p>
        </div>
        
        <div class="settings-grid">
            <a href="settings_telegram.php" class="setting-card">
                <div class="setting-card-icon">
                    <i class="fab fa-telegram"></i>
                </div>
                <div class="setting-card-title">Telegram боты</div>
                <div class="setting-card-description">
                    Управление токенами Telegram ботов: авторизация и водители
                </div>
            </a>
            
            <a href="settings_features.php" class="setting-card">
                <div class="setting-card-icon">
                    <i class="fas fa-toggle-on"></i>
                </div>
                <div class="setting-card-title">Функции Telegram</div>
                <div class="setting-card-description">
                    Управление функциями Telegram: привязка аккаунта, восстановление пароля, уведомления
                </div>
            </a>
            
            <a href="settings_sbp.php" class="setting-card">
                <div class="setting-card-icon">
                    <i class="fas fa-credit-card"></i>
                </div>
                <div class="setting-card-title">Платежи (СБП)</div>
                <div class="setting-card-description">
                    Настройка ключей API и включение/выключение СБП для городов
                </div>
            </a>
            
            <a href="settings_packaging.php" class="setting-card">
                <div class="setting-card-icon">
                    <i class="fas fa-box"></i>
                </div>
                <div class="setting-card-title">Типы отправки</div>
                <div class="setting-card-description">
                    Управление доступностью типов отправки (короба и паллеты) по городам
                </div>
            </a>
            
            <?php
            // Check if settings_hubs.php exists
            $hubsFile = __DIR__ . '/settings_hubs.php';
            if (file_exists($hubsFile)):
            ?>
            <a href="settings_hubs.php" class="setting-card">
                <div class="setting-card-icon">
                    <i class="fas fa-warehouse"></i>
                </div>
                <div class="setting-card-title">Логистические хабы</div>
                <div class="setting-card-description">
                    Настройка смещений и статусов маршрутов для хабов и фидеров
                </div>
            </a>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
