<?php
/**
 * Тестовый скрипт для проверки структуры ответа API Точка Банк
 * Помогает понять, какие поля возвращаются в списке операций
 */

session_start();
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../tochka_api.php';

// Проверка прав доступа
requireRole(['admin']);

header('Content-Type: application/json; charset=utf-8');

try {
    // Получаем операции за последние 3 дня
    $fromDate = date('Y-m-d', strtotime('-3 days'));
    $toDate = date('Y-m-d');

    echo json_encode([
        'test_info' => 'Тестирование API Точка Банк',
        'period' => [
            'from' => $fromDate,
            'to' => $toDate,
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    echo "\n\n=== ЗАПРОС К API ===\n\n";

    $response = tochka_get_payment_operation_list($fromDate, $toDate, null, null, 5);

    echo json_encode([
        'success' => true,
        'raw_response' => $response,
        'analysis' => [
            'has_Data_key' => isset($response['Data']),
            'has_operations' => isset($response['Data']['operations']) || isset($response['Data']['Operations']),
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    // Если есть операции, покажем структуру первой операции
    $operations = [];
    if (isset($response['Data']['operations'])) {
        $operations = $response['Data']['operations'];
    } elseif (isset($response['Data']['Operations'])) {
        $operations = $response['Data']['Operations'];
    }

    if (!empty($operations)) {
        echo "\n\n=== СТРУКТУРА ПЕРВОЙ ОПЕРАЦИИ ===\n\n";
        $firstOp = $operations[0];
        echo json_encode([
            'operation_keys' => array_keys($firstOp),
            'operation_sample' => $firstOp,
            'has_paymentLinkId' => isset($firstOp['paymentLinkId']),
            'has_purpose' => isset($firstOp['purpose']),
            'has_operationId' => isset($firstOp['operationId']),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    } else {
        echo "\n\n=== НЕТ ОПЕРАЦИЙ ЗА УКАЗАННЫЙ ПЕРИОД ===\n\n";
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
