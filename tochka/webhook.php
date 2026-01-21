<?php
/**
 * Webhook endpoint для получения уведомлений о статусе платежей от Точка Банк
 *
 * Обрабатывает уведомления об изменении статуса платежа и обновляет payment_status в таблице orders
 */

// Отключаем стандартную сессию для webhook
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../tochka_api.php';

header('Content-Type: application/json; charset=utf-8');

// Логирование для отладки
function webhook_log(string $msg, array $ctx = []): void
{
    $logFile = __DIR__ . '/../logs/tochka_webhook.log';
    $time = date('Y-m-d H:i:s');
    $encoded = json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    file_put_contents($logFile, "[$time] $msg | $encoded\n", FILE_APPEND);
}

try {
    global $conn;
    if (!$conn instanceof mysqli) {
        throw new Exception('Нет подключения к базе данных');
    }

    // Читаем тело запроса
    $rawBody = file_get_contents('php://input');
    webhook_log('Получен webhook запрос', [
        'raw_body' => $rawBody,
        'headers' => getallheaders(),
        'method' => $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN',
    ]);

    if (empty($rawBody)) {
        throw new Exception('Пустое тело запроса');
    }

    $data = json_decode($rawBody, true);
    if (!is_array($data)) {
        throw new Exception('Некорректный JSON в теле запроса');
    }

    // Проверяем структуру webhook (может отличаться в зависимости от API Точки)
    // Обычно webhook содержит информацию о платеже
    $paymentLinkId = null;
    $status = null;
    $operationId = null;

    // Возможные варианты структуры данных от Точки
    if (isset($data['Data'])) {
        $paymentData = $data['Data'];
        $paymentLinkId = $paymentData['paymentLinkId'] ?? $paymentData['PaymentLinkId'] ?? null;
        $status = $paymentData['status'] ?? $paymentData['Status'] ?? null;
        $operationId = $paymentData['operationId'] ?? $paymentData['OperationId'] ?? null;
    } elseif (isset($data['paymentLinkId']) || isset($data['status'])) {
        $paymentLinkId = $data['paymentLinkId'] ?? $data['PaymentLinkId'] ?? null;
        $status = $data['status'] ?? $data['Status'] ?? null;
        $operationId = $data['operationId'] ?? $data['OperationId'] ?? null;
    }

    webhook_log('Разобраны данные webhook', [
        'paymentLinkId' => $paymentLinkId,
        'status' => $status,
        'operationId' => $operationId,
    ]);

    if (empty($paymentLinkId)) {
        throw new Exception('В webhook отсутствует paymentLinkId');
    }

    if (empty($status)) {
        throw new Exception('В webhook отсутствует статус платежа');
    }

    // Обновляем payment_status только если статус APPROVED (успешно оплачен)
    if ($status === 'APPROVED') {
        $orderId = (int)$paymentLinkId;

        if ($orderId <= 0) {
            throw new Exception('Некорректный ID заказа: ' . $paymentLinkId);
        }

        // Определяем название столбца с ID заказа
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

        // Обновляем статус оплаты
        $stmt = $conn->prepare("UPDATE `orders` SET `payment_status` = 'оплачен' WHERE `$orderIdColumn` = ?");
        if (!$stmt) {
            throw new Exception('Ошибка подготовки UPDATE: ' . $conn->error);
        }

        $stmt->bind_param('i', $orderId);
        $stmt->execute();
        $affectedRows = $stmt->affected_rows;
        $stmt->close();

        webhook_log('Обновлён статус оплаты заказа', [
            'order_id' => $orderId,
            'new_status' => 'оплачен',
            'affected_rows' => $affectedRows,
            'operation_id' => $operationId,
        ]);

        // Возвращаем успешный ответ
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Статус оплаты обновлён',
            'order_id' => $orderId,
        ], JSON_UNESCAPED_UNICODE);
    } else {
        // Другие статусы (CREATED, EXPIRED, REFUNDED и т.д.) логируем, но не обновляем
        webhook_log('Получен статус, не требующий обновления', [
            'paymentLinkId' => $paymentLinkId,
            'status' => $status,
            'operationId' => $operationId,
        ]);

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Webhook обработан, обновление не требуется',
            'status' => $status,
        ], JSON_UNESCAPED_UNICODE);
    }

} catch (Exception $e) {
    webhook_log('Ошибка обработки webhook', [
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString(),
    ]);

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
