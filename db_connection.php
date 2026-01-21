<?php
// db_connection.php
// -------------------------

if (isset($GLOBALS['ff_test_db_connection'])) {
    $conn = $GLOBALS['ff_test_db_connection'];
    return;
}

// Загружаем переменные окружения из .env
require_once __DIR__ . '/env_loader.php';

// !!! КРИТИЧЕСКОЕ ИСПРАВЛЕНИЕ: Отключаем автоматические исключения для ошибок MySQL
// Это необходимо для корректной работы retry-логики при ошибке 1615
mysqli_report(MYSQLI_REPORT_OFF);

// Получаем credentials из переменных окружения
$host     = env('DB_HOST', 'localhost');
$username = env('DB_USER', 'u3026869_default');
$password = env('DB_PASSWORD', '');
$dbname   = env('DB_NAME', 'u3026869_default');

// Проверка наличия пароля - выбрасываем исключение вместо die()
if (empty($password)) {
    error_log('SECURITY: Database password not set in .env file');
    throw new RuntimeException('Database configuration error. Please contact administrator.');
}

// Создаем подключение
$conn = new mysqli($host, $username, $password, $dbname);

// Проверяем соединение - выбрасываем исключение вместо die()
if ($conn->connect_error) {
    // Отправляем уведомление в Telegram при ошибке соединения
    try {
        require_once __DIR__ . '/lib/telegram_notifier.php';
        TelegramNotifier::send(TelegramNotifier::TOPIC_CRITICAL, "🔥 FATAL DB ERROR: " . $conn->connect_error);
    } catch (Exception $e) {
        // Игнорируем ошибки отправки уведомлений
    }
    
    error_log('DB Connection Error: ' . $conn->connect_error);
    throw new RuntimeException('Ошибка подключения к базе данных. Попробуйте позже.');
}

// Устанавливаем кодировку
$conn->set_charset("utf8mb4");
