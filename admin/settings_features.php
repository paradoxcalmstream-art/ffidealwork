<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../lib/settings_helper.php';
require_once __DIR__ . '/../log_system_event.php';

session_start();
requireRole(['admin']);

$settingKeys = [
    'telegram_link_enabled',
    'telegram_password_recovery_enabled',
    'telegram_notifications_enabled',
    'telegram_email_notifications_enabled',
    'system_telegram_errors_enabled',
    'system_telegram_security_enabled',
    'system_telegram_activity_enabled',
];

$settings = [];
foreach ($settingKeys as $key) {
    $value = getSettingValue($conn, $key);
    $settings[$key] = $value !== '' ? $value : '1'; // Default to enabled
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$rawInput = file_get_contents('php://input');
$requestJson = null;
if (is_string($rawInput) && stripos($contentType, 'application/json') !== false) {
    $requestJson = json_decode($rawInput, true);
}

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $oldSettings = $settings;
    
    // Get values from POST or JSON
    $payload = $requestJson ?: $_POST;
    
    $settings['telegram_link_enabled'] = isset($payload['telegram_link_enabled']) && $payload['telegram_link_enabled'] === '1' ? '1' : '0';
    $settings['telegram_password_recovery_enabled'] = isset($payload['telegram_password_recovery_enabled']) && $payload['telegram_password_recovery_enabled'] === '1' ? '1' : '0';
    $settings['telegram_notifications_enabled'] = isset($payload['telegram_notifications_enabled']) && $payload['telegram_notifications_enabled'] === '1' ? '1' : '0';
    $settings['telegram_email_notifications_enabled'] = isset($payload['telegram_email_notifications_enabled']) && $payload['telegram_email_notifications_enabled'] === '1' ? '1' : '0';
    $settings['system_telegram_errors_enabled'] = isset($payload['system_telegram_errors_enabled']) && $payload['system_telegram_errors_enabled'] === '1' ? '1' : '0';
    $settings['system_telegram_security_enabled'] = isset($payload['system_telegram_security_enabled']) && $payload['system_telegram_security_enabled'] === '1' ? '1' : '0';
    $settings['system_telegram_activity_enabled'] = isset($payload['system_telegram_activity_enabled']) && $payload['system_telegram_activity_enabled'] === '1' ? '1' : '0';

    // Save all settings
    foreach ($settings as $name => $value) {
        saveSettingValue($conn, $name, $value);
    }

    // Log changes
    $changes = [];
    foreach ($settings as $name => $value) {
        if (isset($oldSettings[$name]) && $oldSettings[$name] !== $value) {
            $changes[] = "{$name}: {$oldSettings[$name]} → {$value}";
        }
    }
    
    if (!empty($changes)) {
        $adminId = $_SESSION['user_id'] ?? 0;
        log_system_event(
            'info',
            sprintf('Admin #%d updated Telegram feature flags: %s', (int)$adminId, implode(', ', $changes)),
            $conn
        );
    }

    $message = 'Настройки обновлены';
    $messageType = 'success';
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Управление функциями Telegram</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f6f7fb;
            margin: 0;
            padding: 20px;
            color: #0f172a;
        }
        .container {
            max-width: 640px;
            margin: 0 auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.06);
            padding: 24px;
        }
        h1 {
            margin-top: 0;
            font-size: 22px;
        }
        .form-group {
            margin-bottom: 20px;
            padding: 16px;
            background: #f8fafc;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        .checkbox-row {
            display: flex;
            align-items: flex-start;
            gap: 12px;
        }
        .checkbox-row input[type="checkbox"] {
            margin-top: 2px;
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        .checkbox-row label {
            flex: 1;
            cursor: pointer;
            font-weight: 500;
            margin: 0;
        }
        .checkbox-description {
            margin-top: 6px;
            margin-left: 30px;
            font-size: 13px;
            color: #64748b;
            line-height: 1.5;
        }
        button {
            background-color: #2563eb;
            color: #fff;
            border: none;
            padding: 12px 24px;
            font-size: 14px;
            font-weight: 500;
            border-radius: 8px;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        button:hover {
            background-color: #1d4ed8;
        }
        .message {
            padding: 12px 16px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-size: 14px;
        }
        .message.success {
            background: #ecfdf3;
            border: 1px solid #4ade80;
            color: #166534;
        }
        .message.error {
            background: #fef2f2;
            border: 1px solid #f87171;
            color: #991b1b;
        }
        .section-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 16px;
            color: #1e293b;
        }
    </style>
</head>
<body>
    <div class="container">
        <div style="margin-bottom: 16px;">
            <a href="settings.php" style="text-decoration: none; color: #2563eb; display: inline-block; margin-right: 12px;">← Назад в центр управления</a>
            <a href="../index.php" style="text-decoration: none; color: #64748b; display: inline-block; font-size: 14px;">Админка</a>
        </div>
        <h1>Управление функциями Telegram</h1>
        <?php if ($message !== ''): ?>
            <div class="message <?php echo htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>
        <form method="post" id="featuresForm">
            <div class="section-title">Настройки функций</div>
            
            <div class="form-group">
                <div class="checkbox-row">
                    <input type="checkbox" id="telegram_link_enabled" name="telegram_link_enabled" value="1" <?php echo $settings['telegram_link_enabled'] === '1' ? 'checked' : ''; ?>>
                    <label for="telegram_link_enabled">Привязка Telegram через личный кабинет</label>
                </div>
                <div class="checkbox-description">
                    Позволяет пользователям привязывать Telegram аккаунт через личный кабинет. При отключении пользователи не смогут привязать или отвязать Telegram.
                </div>
            </div>

            <div class="form-group">
                <div class="checkbox-row">
                    <input type="checkbox" id="telegram_password_recovery_enabled" name="telegram_password_recovery_enabled" value="1" <?php echo $settings['telegram_password_recovery_enabled'] === '1' ? 'checked' : ''; ?>>
                    <label for="telegram_password_recovery_enabled">Восстановление пароля через Telegram</label>
                </div>
                <div class="checkbox-description">
                    Позволяет использовать Telegram для получения кода восстановления пароля. При отключении будет доступен только Email.
                </div>
            </div>

            <div class="form-group">
                <div class="checkbox-row">
                    <input type="checkbox" id="telegram_notifications_enabled" name="telegram_notifications_enabled" value="1" <?php echo $settings['telegram_notifications_enabled'] === '1' ? 'checked' : ''; ?>>
                    <label for="telegram_notifications_enabled">Уведомления в Telegram</label>
                </div>
                <div class="checkbox-description">
                    Отправка уведомлений в Telegram при привязке или отвязке аккаунта. При отключении уведомления в Telegram не будут отправляться.
                </div>
            </div>

            <div class="form-group">
                <div class="checkbox-row">
                    <input type="checkbox" id="telegram_email_notifications_enabled" name="telegram_email_notifications_enabled" value="1" <?php echo $settings['telegram_email_notifications_enabled'] === '1' ? 'checked' : ''; ?>>
                    <label for="telegram_email_notifications_enabled">Уведомления на Email о Telegram</label>
                </div>
                <div class="checkbox-description">
                    Отправка уведомлений на email при привязке или отвязке Telegram аккаунта. При отключении email уведомления не будут отправляться.
                </div>
            </div>

            <div class="section-title" style="margin-top: 32px;">Уведомления системы</div>

            <div class="form-group">
                <div class="checkbox-row">
                    <input type="checkbox" id="system_telegram_errors_enabled" name="system_telegram_errors_enabled" value="1" <?php echo $settings['system_telegram_errors_enabled'] === '1' ? 'checked' : ''; ?>>
                    <label for="system_telegram_errors_enabled">Уведомления об ошибках системы</label>
                </div>
                <div class="checkbox-description">
                    Отправка уведомлений в Telegram при возникновении ошибок высокого или критического уровня. При отключении уведомления об ошибках не будут отправляться.
                </div>
            </div>

            <div class="form-group">
                <div class="checkbox-row">
                    <input type="checkbox" id="system_telegram_security_enabled" name="system_telegram_security_enabled" value="1" <?php echo $settings['system_telegram_security_enabled'] === '1' ? 'checked' : ''; ?>>
                    <label for="system_telegram_security_enabled">Уведомления о безопасности</label>
                </div>
                <div class="checkbox-description">
                    Отправка уведомлений в Telegram при обнаружении подозрительной активности или событий безопасности. При отключении уведомления о безопасности не будут отправляться.
                </div>
            </div>

            <div class="form-group">
                <div class="checkbox-row">
                    <input type="checkbox" id="system_telegram_activity_enabled" name="system_telegram_activity_enabled" value="1" <?php echo $settings['system_telegram_activity_enabled'] === '1' ? 'checked' : ''; ?>>
                    <label for="system_telegram_activity_enabled">Уведомления о подозрительной активности</label>
                </div>
                <div class="checkbox-description">
                    Отправка уведомлений в Telegram при обнаружении подозрительных паттернов активности пользователей. При отключении уведомления о подозрительной активности не будут отправляться.
                </div>
            </div>

            <button type="submit">Сохранить настройки</button>
        </form>
    </div>
</body>
</html>
