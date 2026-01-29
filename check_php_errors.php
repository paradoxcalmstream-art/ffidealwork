<?php
/**
 * Проверка PHP ошибок
 */

// Включаем отображение всех ошибок
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json; charset=utf-8');

try {
    // Проверяем базовое подключение
    require_once __DIR__ . '/db_connection.php';

    global $conn;
    if (!$conn) {
        throw new Exception('Нет подключения к БД');
    }

    // Проверяем log_data.php синтаксис
    $logDataPath = __DIR__ . '/log_data.php';
    if (!file_exists($logDataPath)) {
        throw new Exception('Файл log_data.php не найден');
    }

    // Проверяем syntax
    $output = [];
    $returnVar = 0;
    exec("php -l " . escapeshellarg($logDataPath), $output, $returnVar);

    if ($returnVar !== 0) {
        echo json_encode([
            'error' => 'Синтаксическая ошибка в log_data.php',
            'details' => implode("\n", $output)
        ], JSON_PRETTY_PRINT);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Синтаксис log_data.php корректен',
        'php_version' => phpversion(),
        'db_connected' => true
    ], JSON_PRETTY_PRINT);

} catch (Exception $e) {
    echo json_encode([
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ], JSON_PRETTY_PRINT);
}
