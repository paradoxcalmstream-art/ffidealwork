<?php
// config.php
// -----------------------------
// Общая конфигурация Telegram‐ботов
// -----------------------------

// Загружаем переменные окружения
require_once __DIR__ . '/env_loader.php';

// Сначала пытаемся загрузить токены из базы данных (если доступна)
$tgAuthToken = '';
$tgAuthUsername = 'authideal_bot';
$tgDriverToken = '';
$tgDriverUsername = 'DRVFFID_BOT';

// Проверяем, доступна ли БД (избегаем ошибок, если db_connection.php не подключен)
// config.php может загружаться до db_connection.php, поэтому проверяем наличие функции и переменной
$dbLoaded = false;
if (function_exists('getSettingValue') && function_exists('hasSetting') && isset($conn) && $conn instanceof mysqli) {
    try {
        $dbLoaded = true;
        
        // Проверяем наличие записей в БД для каждого токена
        // Если запись существует, используем значение из БД (даже если пустое - это явное отключение)
        // Если записи нет, используем .env как fallback
        
        if (hasSetting($conn, 'tg_auth_token')) {
            $tgAuthToken = getSettingValue($conn, 'tg_auth_token');
        } else {
            $tgAuthToken = env('TG_AUTH_TOKEN', '');
        }
        
        if (hasSetting($conn, 'tg_auth_username')) {
            $tgAuthUsername = getSettingValue($conn, 'tg_auth_username');
            if ($tgAuthUsername === '') {
                $tgAuthUsername = 'authideal_bot';
            }
        } else {
            $tgAuthUsername = env('TG_AUTH_USERNAME', 'authideal_bot');
        }
        
        if (hasSetting($conn, 'tg_driver_token')) {
            $tgDriverToken = getSettingValue($conn, 'tg_driver_token');
        } else {
            $tgDriverToken = env('TG_DRIVER_TOKEN', '');
        }
        
        if (hasSetting($conn, 'tg_driver_username')) {
            $tgDriverUsername = getSettingValue($conn, 'tg_driver_username');
            if ($tgDriverUsername === '') {
                $tgDriverUsername = 'DRVFFID_BOT';
            }
        } else {
            $tgDriverUsername = env('TG_DRIVER_USERNAME', 'DRVFFID_BOT');
        }
    } catch (Exception $e) {
        // Игнорируем ошибки БД, используем .env
        $dbLoaded = false;
    }
}

// Если БД не загружена, используем только .env
if (!$dbLoaded) {
    $tgAuthToken = env('TG_AUTH_TOKEN', '');
    $tgAuthUsername = env('TG_AUTH_USERNAME', 'authideal_bot');
    $tgDriverToken = env('TG_DRIVER_TOKEN', '');
    $tgDriverUsername = env('TG_DRIVER_USERNAME', 'DRVFFID_BOT');
}

// Определяем константы
define('TG_AUTH_TOKEN',     $tgAuthToken);
define('TG_AUTH_USERNAME',  $tgAuthUsername);
define('TG_DRIVER_TOKEN',   $tgDriverToken);
define('TG_DRIVER_USERNAME', $tgDriverUsername);

// Проверка наличия токенов (только предупреждение, не критично)
if (empty(TG_DRIVER_TOKEN) && empty(TG_AUTH_TOKEN)) {
    error_log('SECURITY: Telegram tokens not set in database or .env file');
}
?>
