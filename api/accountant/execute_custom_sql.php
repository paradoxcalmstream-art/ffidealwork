<?php
// Включаем отображение ошибок для отладки
ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

try {
    requireRole(['accountant', 'admin', 'manager']);
    header('Content-Type: application/json; charset=UTF-8');

    require_once __DIR__ . '/../../db_connection.php';

    // Получаем тело запроса
    $input = file_get_contents('php://input');
    $body = json_decode($input, true);

    if (!isset($body['sql']) || trim($body['sql']) === '') {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'SQL запрос не предоставлен'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $customSql = trim($body['sql']);

    // Логируем запрос для отладки
    error_log('execute_custom_sql: ' . $customSql);

    // Выполняем запрос
    $result = $conn->query($customSql);

    if ($result === false) {
        $errorMsg = 'Ошибка выполнения SQL: ' . $conn->error;
        error_log($errorMsg . ' | SQL: ' . $customSql);
        throw new RuntimeException($errorMsg);
    }

    // Если это SELECT запрос, возвращаем данные
    if ($result instanceof mysqli_result) {
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $result->free();

        // Логируем результат
        error_log('execute_custom_sql result: ' . count($rows) . ' rows');
        if (count($rows) > 0) {
            error_log('First row: ' . json_encode($rows[0]));
        }

        echo json_encode([
            'success' => true,
            'data' => $rows,
            'row_count' => count($rows),
            'sql_executed' => $customSql
        ], JSON_UNESCAPED_UNICODE);
    } else {
        // Для INSERT, UPDATE, DELETE запросов
        echo json_encode([
            'success' => true,
            'affected_rows' => $conn->affected_rows,
            'message' => 'Запрос выполнен успешно',
            'sql_executed' => $customSql
        ], JSON_UNESCAPED_UNICODE);
    }

    $conn->close();
    exit;
} catch (Throwable $e) {
    $errorDetails = [
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ];

    error_log('execute_custom_sql error: ' . json_encode($errorDetails));

    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка выполнения запроса',
        'error' => $e->getMessage(),
        'debug' => [
            'file' => basename($e->getFile()),
            'line' => $e->getLine()
        ]
    ], JSON_UNESCAPED_UNICODE);

    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
    exit;
}
