<?php
/**
 * Тестовый endpoint для проверки создания заказа
 */

// Отключаем вывод ошибок в HTML, только JSON
ini_set('display_errors', 0);
error_reporting(E_ALL);

// Логирование ошибок в файл
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/php_errors.log');

header('Content-Type: application/json; charset=utf-8');

try {
    // Проверяем POST данные
    $testData = [
        'user_id' => $_POST['user_id'] ?? 'NOT SET',
        'company_name' => $_POST['sender'] ?? 'NOT SET',
        'packaging_type' => $_POST['packaging_type'] ?? 'NOT SET',
        'schedule_id' => $_POST['schedule_id'] ?? 'NOT SET',
        'boxes' => $_POST['boxes'] ?? 'NOT SET',
    ];

    // Проверяем подключение к БД
    require_once __DIR__ . '/db_connection.php';
    global $conn;

    if (!$conn) {
        throw new Exception('Нет подключения к БД');
    }

    // Тестовый запрос на проверку дубликатов (с безопасными значениями)
    $userId = 1;
    $sender = 'Test Company';
    $packaging_type = 'box';
    $schedule_id = 1;
    $boxes = 1;

    $checkDuplicateStmt = $conn->prepare("
        SELECT order_id FROM orders
        WHERE user_id = ?
        AND company_name = ?
        AND packaging_type = ?
        AND schedule_id = ?
        AND boxes = ?
        AND order_date >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
        ORDER BY order_date DESC
        LIMIT 1
    ");

    if (!$checkDuplicateStmt) {
        throw new Exception('Ошибка подготовки запроса: ' . $conn->error);
    }

    $checkDuplicateStmt->bind_param("issii", $userId, $sender, $packaging_type, $schedule_id, $boxes);

    if (!$checkDuplicateStmt->execute()) {
        throw new Exception('Ошибка выполнения запроса: ' . $checkDuplicateStmt->error);
    }

    $result = $checkDuplicateStmt->get_result();
    $duplicates = $result->num_rows;
    $checkDuplicateStmt->close();

    echo json_encode([
        'success' => true,
        'message' => 'Запрос выполнен успешно',
        'test_data' => $testData,
        'duplicate_check' => [
            'found_duplicates' => $duplicates,
            'test_params' => [
                'user_id' => $userId,
                'company_name' => $sender,
                'packaging_type' => $packaging_type,
                'schedule_id' => $schedule_id,
                'boxes' => $boxes
            ]
        ]
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Error $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'PHP Error: ' . $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
