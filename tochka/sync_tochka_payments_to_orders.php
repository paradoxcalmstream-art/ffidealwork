<?php
/**
 * Синхронизация статусов оплаты из Точка Банк в таблицу orders
 *
 * Получает список успешных операций через Tochka API и обновляет payment_status заказов
 */

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../tochka_api.php';

// Проверка прав доступа (только администратор)
requireRole(['admin']);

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
        throw new Exception('Колонка payment_status не найдена в таблице orders. Выполните миграцию sql/add_payment_status_to_orders.sql');
    }

    // Период (по умолчанию последние 3 дня)
    $fromDate = $_GET['fromDate'] ?? date('Y-m-d', strtotime('-3 days'));
    $toDate   = $_GET['toDate']   ?? date('Y-m-d');

    $status   = 'APPROVED';  // Только успешно оплаченные операции
    $page     = null;
    $perPage  = null;

    // Вызов Tochka API: список успешно оплаченных операций
    $apiResponse = tochka_get_payment_operation_list($fromDate, $toDate, $status, $page, $perPage);

    if (!is_array($apiResponse) || !isset($apiResponse['Data'])) {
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

    if (empty($operations)) {
        echo json_encode([
            'success'           => true,
            'updated_orders'    => 0,
            'total_operations'  => 0,
            'message'           => 'Нет операций для обработки за период ' . $fromDate . ' - ' . $toDate
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Подготовка запроса на обновление
    $updateStmt = $conn->prepare("UPDATE `orders` SET `payment_status` = 'оплачен' WHERE `$orderIdColumn` = ?");
    if (!$updateStmt) {
        throw new Exception('Ошибка подготовки UPDATE: ' . $conn->error);
    }

    $updatedOrders = 0;
    $skipped = [];
    $updatedOrderIds = [];

    foreach ($operations as $op) {
        // Пробуем разные варианты названия полей (case-sensitive и snake_case)
        $paymentLinkId = $op['paymentLinkId'] ?? $op['PaymentLinkId'] ?? $op['payment_link_id'] ?? null;
        $opStatus      = $op['status'] ?? $op['Status'] ?? '';
        $operationId   = $op['operationId'] ?? $op['OperationId'] ?? $op['operation_id'] ?? null;

        // Только успешно оплаченные операции
        if ($opStatus !== 'APPROVED') {
            continue;
        }

        // Если нет paymentLinkId, пробуем достать ID из purpose (назначение платежа)
        if (empty($paymentLinkId) && !empty($op['purpose'])) {
            // Ищем номер заказа в разных форматах:
            // "№123", "#123", "Заказ 123", "sbp_хххх" (из externalId в purpose)
            if (preg_match('/[№#]\s*(\d+)/u', $op['purpose'], $m)) {
                $paymentLinkId = $m[1];
            } elseif (preg_match('/заказ[а-я\s]*(\d+)/ui', $op['purpose'], $m)) {
                $paymentLinkId = $m[1];
            } elseif (preg_match('/sbp_[a-f0-9]+/i', $op['purpose'])) {
                // Это externalId, а не order_id - пропускаем
                $paymentLinkId = null;
            }
        }

        if (empty($paymentLinkId)) {
            $skipped[] = [
                'operationId'   => $operationId,
                'status'        => $opStatus,
                'purpose'       => $op['purpose'] ?? null,
                'amount'        => $op['amount'] ?? null,
                'paymentLinkId' => null,
                'reason'        => 'paymentLinkId не найден ни в поле, ни в purpose',
                'available_keys' => array_keys($op), // Показываем все доступные ключи для отладки
            ];
            continue;
        }

        $orderId = (int)$paymentLinkId;
        if ($orderId <= 0) {
            $skipped[] = [
                'operationId'   => $operationId,
                'status'        => $opStatus,
                'purpose'       => $op['purpose'] ?? null,
                'paymentLinkId' => $paymentLinkId,
                'reason'        => 'Некорректный ID заказа',
            ];
            continue;
        }

        // Обновляем payments.status (что видит клиент!)
        $updatePaymentsStmt = $conn->prepare("
            UPDATE payments p
            INNER JOIN shipments s ON p.shipment_id = s.id
            SET p.status = 'paid'
            WHERE s.order_id = ? AND p.status = 'pending'
        ");
        $paymentsUpdated = 0;
        if ($updatePaymentsStmt) {
            $updatePaymentsStmt->bind_param('i', $orderId);
            $updatePaymentsStmt->execute();
            $paymentsUpdated = $updatePaymentsStmt->affected_rows;
            $updatePaymentsStmt->close();
        }

        // Обновляем статус оплаты в orders (для совместимости)
        $updateStmt->bind_param('i', $orderId);
        $updateStmt->execute();
        $ordersUpdated = $updateStmt->affected_rows;

        if ($paymentsUpdated > 0 || $ordersUpdated > 0) {
            $updatedOrders++;
            $updatedOrderIds[] = $orderId;
        } else {
            // Проверяем, существует ли заказ
            $checkStmt = $conn->prepare("SELECT `$orderIdColumn`, `payment_status` FROM `orders` WHERE `$orderIdColumn` = ?");
            $checkStmt->bind_param('i', $orderId);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();

            if ($checkResult->num_rows === 0) {
                $skipped[] = [
                    'operationId'   => $operationId,
                    'status'        => $opStatus,
                    'purpose'       => $op['purpose'] ?? null,
                    'paymentLinkId' => $paymentLinkId,
                    'reason'        => 'Заказ не найден',
                ];
            } else {
                $orderData = $checkResult->fetch_assoc();
                $skipped[] = [
                    'operationId'   => $operationId,
                    'status'        => $opStatus,
                    'purpose'       => $op['purpose'] ?? null,
                    'paymentLinkId' => $paymentLinkId,
                    'reason'        => 'Уже обновлен (текущий статус: ' . $orderData['payment_status'] . ')',
                ];
            }
            $checkStmt->close();
        }
    }

    $updateStmt->close();

    echo json_encode([
        'success'            => true,
        'updated_orders'     => $updatedOrders,
        'updated_order_ids'  => $updatedOrderIds,
        'total_operations'   => count($operations),
        'skipped'            => $skipped,
        'skipped_count'      => count($skipped),
        'fromDate'           => $fromDate,
        'toDate'             => $toDate,
        'message'            => sprintf(
            'Обновлено заказов: %d из %d операций',
            $updatedOrders,
            count($operations)
        ),
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
