<?php
/**
 * Скрипт для автоматической синхронизации статусов оплаты из Точка Банк
 *
 * Предназначен для запуска по расписанию (cron)
 * Рекомендуется запускать каждые 5-15 минут
 *
 * Пример cron задачи (каждые 10 минут):
 * crontab -e
 * Добавить: 0,10,20,30,40,50 * * * * php /path/to/tochka/cron_sync_payments.php
 */

// Не требуем сессию для cron
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../tochka_api.php';

// Логирование
function cron_log(string $msg, array $ctx = []): void
{
    $logFile = __DIR__ . '/../logs/tochka_cron.log';
    $time = date('Y-m-d H:i:s');
    $encoded = json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    file_put_contents($logFile, "[$time] $msg | $encoded\n", FILE_APPEND);
}

cron_log('Запуск автоматической синхронизации платежей');

try {
    global $conn;
    if (!$conn instanceof mysqli) {
        throw new Exception('Нет подключения к базе данных');
    }

    // Определяем, по какому полю искать заказ: order_id или id
    $orderIdColumn = null;
    $res = $conn->query("SHOW COLUMNS FROM `orders` LIKE 'order_id'");
    if ($res && $res->num_rows > 0) {
        $orderIdColumn = 'order_id';
    } else {
        $res = $conn->query("SHOW COLUMNS FROM `orders` LIKE 'id'");
        if ($res && $res->num_rows > 0) {
            $orderIdColumn = 'id';
        }
    }
    if ($orderIdColumn === null) {
        throw new Exception('Не найдено поле order_id или id в таблице orders');
    }

    // Проверяем наличие колонки payment_status
    $res = $conn->query("SHOW COLUMNS FROM `orders` LIKE 'payment_status'");
    if (!$res || $res->num_rows === 0) {
        throw new Exception('Колонка payment_status не найдена в таблице orders');
    }

    // Синхронизируем платежи за последние 30 дней (для первого запуска)
    // После первого запуска можно изменить на -1 day
    $fromDate = date('Y-m-d', strtotime('-30 days'));
    $toDate = date('Y-m-d');
    $status = 'APPROVED';  // Только успешно оплаченные операции

    cron_log('Параметры синхронизации', [
        'fromDate' => $fromDate,
        'toDate' => $toDate,
        'status' => $status,
    ]);

    // Вызов Tochka API: список успешно оплаченных операций
    cron_log('Вызов Tochka API');
    $apiResponse = tochka_get_payment_operation_list($fromDate, $toDate, $status);

    cron_log('Получен ответ от Tochka API', [
        'response_type' => gettype($apiResponse),
        'has_data' => isset($apiResponse['Data']),
        'response_keys' => is_array($apiResponse) ? array_keys($apiResponse) : 'not array',
    ]);

    if (!is_array($apiResponse) || !isset($apiResponse['Data'])) {
        cron_log('Некорректный ответ от Tochka API', ['response' => $apiResponse]);
        throw new Exception('Некорректный ответ от Tochka API');
    }

    $data = $apiResponse['Data'];
    $operations = [];

    // Проверяем разные варианты структуры ответа (API возвращает Operation!)
    if (isset($data['Operation']) && is_array($data['Operation'])) {
        $operations = $data['Operation'];
    } elseif (isset($data['operations']) && is_array($data['operations'])) {
        $operations = $data['operations'];
    } elseif (isset($data['Operations']) && is_array($data['Operations'])) {
        $operations = $data['Operations'];
    }

    cron_log('Обработка операций', [
        'operations_count' => count($operations),
        'operations_sample' => !empty($operations) ? array_slice($operations, 0, 2) : [],
    ]);

    if (empty($operations)) {
        cron_log('Нет операций для обработки', [
            'fromDate' => $fromDate,
            'toDate' => $toDate,
        ]);
        echo "OK: Нет операций для обработки за период $fromDate - $toDate\n";
        exit(0);
    }

    $updatedOrders = 0;
    $skipped = 0;
    $updatedOrderIds = [];

    foreach ($operations as $op) {
        // Пробуем разные варианты названия полей
        $paymentLinkId = $op['paymentLinkId'] ?? $op['PaymentLinkId'] ?? $op['payment_link_id'] ?? null;
        $opStatus = $op['status'] ?? $op['Status'] ?? '';
        $operationId = $op['operationId'] ?? $op['OperationId'] ?? $op['operation_id'] ?? null;

        // Только успешно оплаченные операции
        if ($opStatus !== 'APPROVED') {
            continue;
        }

        // Если нет paymentLinkId, пробуем достать ID из purpose
        if (empty($paymentLinkId) && !empty($op['purpose'])) {
            // Ищем номер заказа в разных форматах
            if (preg_match('/[№#]\s*(\d+)/u', $op['purpose'], $m)) {
                $paymentLinkId = $m[1];
            } elseif (preg_match('/заказ[а-я\s]*(\d+)/ui', $op['purpose'], $m)) {
                $paymentLinkId = $m[1];
            }
        }

        if (empty($paymentLinkId)) {
            $skipped++;
            continue;
        }

        $orderId = (int)$paymentLinkId;
        if ($orderId <= 0) {
            $skipped++;
            continue;
        }

        // Обновляем статус оплаты в таблице payments через shipments
        // Схема: orders <- shipments -> payments
        // ВАЖНО: payments.status = ENUM('pending','success','fail'), используем 'success'!
        $updatePaymentsStmt = $conn->prepare("
            UPDATE payments p
            INNER JOIN shipments s ON p.shipment_id = s.id
            SET p.status = 'success'
            WHERE s.order_id = ? AND p.status != 'success'
        ");

        if ($updatePaymentsStmt) {
            $updatePaymentsStmt->bind_param('i', $orderId);
            $updatePaymentsStmt->execute();
            $paymentsUpdated = $updatePaymentsStmt->affected_rows;
            $updatePaymentsStmt->close();
        } else {
            $paymentsUpdated = 0;
        }

        // Также обновляем payment_status в orders (для совместимости)
        $updateOrdersStmt = $conn->prepare("UPDATE `orders` SET `payment_status` = 'оплачен' WHERE `$orderIdColumn` = ?");
        if ($updateOrdersStmt) {
            $updateOrdersStmt->bind_param('i', $orderId);
            $updateOrdersStmt->execute();
            $ordersUpdated = $updateOrdersStmt->affected_rows;
            $updateOrdersStmt->close();
        } else {
            $ordersUpdated = 0;
        }

        if ($paymentsUpdated > 0 || $ordersUpdated > 0) {
            $updatedOrders++;
            $updatedOrderIds[] = $orderId;
            cron_log('Обновлен статус оплаты', [
                'order_id' => $orderId,
                'payments_updated' => $paymentsUpdated,
                'orders_updated' => $ordersUpdated,
            ]);
        } else {
            $skipped++;
        }
    }

    cron_log('Синхронизация завершена', [
        'updated_orders' => $updatedOrders,
        'updated_order_ids' => $updatedOrderIds,
        'total_operations' => count($operations),
        'skipped' => $skipped,
    ]);

    echo "OK: Обновлено заказов: $updatedOrders из " . count($operations) . " операций\n";
    exit(0);

} catch (Exception $e) {
    cron_log('Ошибка синхронизации', [
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString(),
    ]);

    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
