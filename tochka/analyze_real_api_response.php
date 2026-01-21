<?php
/**
 * АНАЛИЗАТОР РЕАЛЬНОГО ОТВЕТА API ТОЧКА БАНК
 * Показывает структуру данных, которые реально приходят от API
 */

require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../tochka_api.php';

header('Content-Type: text/plain; charset=utf-8');

echo "=== АНАЛИЗ РЕАЛЬНОГО ОТВЕТА API ТОЧКА БАНК ===\n\n";

try {
    // Запрашиваем данные за последние 30 дней
    $fromDate = date('Y-m-d', strtotime('-30 days'));
    $toDate = date('Y-m-d');

    echo "Запрос к API:\n";
    echo "  От: $fromDate\n";
    echo "  До: $toDate\n";
    echo "  Статус: APPROVED\n\n";

    // Получаем РЕАЛЬНЫЙ ответ от API
    $apiResponse = tochka_get_payment_operation_list($fromDate, $toDate, 'APPROVED');

    echo "=== ПОЛНЫЙ ОТВЕТ API ===\n";
    echo json_encode($apiResponse, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    echo "\n\n";

    if (!is_array($apiResponse) || !isset($apiResponse['Data'])) {
        echo "❌ ОШИБКА: Некорректный ответ от API\n";
        exit(1);
    }

    $data = $apiResponse['Data'];

    // Анализируем структуру
    echo "=== АНАЛИЗ СТРУКТУРЫ ===\n";
    echo "Ключи верхнего уровня в Data: " . implode(', ', array_keys($data)) . "\n\n";

    // Ищем массив операций (может быть operations или Operations)
    $operations = [];
    if (isset($data['operations']) && is_array($data['operations'])) {
        $operations = $data['operations'];
        echo "✅ Операции найдены в data['operations']\n";
    } elseif (isset($data['Operations']) && is_array($data['Operations'])) {
        $operations = $data['Operations'];
        echo "✅ Операции найдены в data['Operations']\n";
    } else {
        echo "❌ Массив операций не найден!\n";
    }

    echo "Всего операций: " . count($operations) . "\n\n";

    if (empty($operations)) {
        echo "⚠️  НЕТ ОПЕРАЦИЙ ЗА ПЕРИОД $fromDate - $toDate\n";
        echo "\nПопробуйте:\n";
        echo "1. Проверить есть ли в личном кабинете Точка Банка оплаты со статусом APPROVED\n";
        echo "2. Запустить скрипт с другими датами\n";
        echo "3. Убрать фильтр по статусу (запросить все операции)\n";
        exit(0);
    }

    // Показываем структуру ПЕРВОЙ операции
    echo "=== СТРУКТУРА ПЕРВОЙ ОПЕРАЦИИ ===\n";
    $firstOp = $operations[0];
    echo json_encode($firstOp, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    echo "\n\n";

    // Анализируем ключи
    echo "=== КЛЮЧИ В ОПЕРАЦИИ ===\n";
    $keys = array_keys($firstOp);
    foreach ($keys as $key) {
        $value = $firstOp[$key];
        $type = gettype($value);
        $preview = is_string($value) || is_numeric($value)
            ? (strlen((string)$value) > 50 ? substr((string)$value, 0, 50) . '...' : $value)
            : $type;
        echo "  $key ($type): $preview\n";
    }

    // КРИТИЧЕСКИ ВАЖНО: проверяем наличие paymentLinkId
    echo "\n=== ПРОВЕРКА КРИТИЧЕСКИХ ПОЛЕЙ ===\n";

    $hasPaymentLinkId = isset($firstOp['paymentLinkId']) || isset($firstOp['PaymentLinkId']) || isset($firstOp['payment_link_id']);
    echo "paymentLinkId присутствует: " . ($hasPaymentLinkId ? "✅ ДА" : "❌ НЕТ") . "\n";

    if ($hasPaymentLinkId) {
        $plid = $firstOp['paymentLinkId'] ?? $firstOp['PaymentLinkId'] ?? $firstOp['payment_link_id'] ?? null;
        echo "  Значение: $plid\n";
    } else {
        echo "  ⚠️  ВНИМАНИЕ: paymentLinkId НЕ НАЙДЕН!\n";
        echo "  Возможно нужно извлекать order_id из поля 'purpose'\n";
        if (isset($firstOp['purpose'])) {
            echo "  purpose: " . $firstOp['purpose'] . "\n";
        }
    }

    echo "\n=== ВСЕ ОПЕРАЦИИ (КРАТКАЯ ИНФОРМАЦИЯ) ===\n";
    foreach ($operations as $i => $op) {
        $opId = $op['operationId'] ?? $op['OperationId'] ?? 'N/A';
        $status = $op['status'] ?? $op['Status'] ?? 'N/A';
        $amount = $op['amount'] ?? 'N/A';
        $plid = $op['paymentLinkId'] ?? $op['PaymentLinkId'] ?? $op['payment_link_id'] ?? 'N/A';
        $purpose = $op['purpose'] ?? 'N/A';
        $createdAt = $op['createdAt'] ?? $op['CreatedAt'] ?? 'N/A';

        echo "\n#" . ($i + 1) . ":\n";
        echo "  operationId: $opId\n";
        echo "  status: $status\n";
        echo "  amount: $amount\n";
        echo "  paymentLinkId: $plid\n";
        echo "  purpose: " . (strlen($purpose) > 60 ? substr($purpose, 0, 60) . '...' : $purpose) . "\n";
        echo "  createdAt: $createdAt\n";
    }

    echo "\n\n✅ АНАЛИЗ ЗАВЕРШЁН\n";

} catch (Exception $e) {
    echo "\n❌ ОШИБКА: " . $e->getMessage() . "\n";
    echo "Трассировка:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
