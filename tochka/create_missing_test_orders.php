<?php
/**
 * СОЗДАНИЕ ОТСУТСТВУЮЩИХ ТЕСТОВЫХ ЗАКАЗОВ
 * Для 15 тестовых платежей, которые есть в Точка Банк, но нет в БД
 */

require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../tochka_api.php';

header('Content-Type: text/plain; charset=utf-8');

echo "=== СОЗДАНИЕ ТЕСТОВЫХ ЗАКАЗОВ ДЛЯ СИНХРОНИЗАЦИИ ===\n\n";

try {
    global $conn;
    if (!$conn instanceof mysqli) {
        throw new Exception('Нет подключения к базе данных');
    }

    // Получаем список ВСЕХ APPROVED операций
    $fromDate = date('Y-m-d', strtotime('-30 days'));
    $toDate = date('Y-m-d');

    $apiResponse = tochka_get_payment_operation_list($fromDate, $toDate, 'APPROVED');

    if (!is_array($apiResponse) || !isset($apiResponse['Data'])) {
        throw new Exception('Некорректный ответ от API');
    }

    $data = $apiResponse['Data'];
    $operations = $data['Operation'] ?? $data['operations'] ?? $data['Operations'] ?? [];

    echo "Всего операций APPROVED: " . count($operations) . "\n\n";

    $created = 0;
    $skipped = 0;

    foreach ($operations as $op) {
        $paymentLinkId = $op['paymentLinkId'] ?? null;
        $amount = $op['amount'] ?? 0;
        $paidAt = $op['paidAt'] ?? null;
        $operationId = $op['operationId'] ?? null;

        if (empty($paymentLinkId)) {
            continue;
        }

        $orderId = (int)$paymentLinkId;
        if ($orderId <= 0) {
            continue;
        }

        // Проверяем существует ли заказ
        $checkStmt = $conn->prepare("SELECT order_id FROM orders WHERE order_id = ?");
        $checkStmt->bind_param('i', $orderId);
        $checkStmt->execute();
        $result = $checkStmt->get_result();

        if ($result->num_rows > 0) {
            // Заказ уже существует
            $checkStmt->close();
            $skipped++;
            continue;
        }
        $checkStmt->close();

        echo "📝 Создаю тестовый заказ #$orderId (сумма: $amount руб, оплачен: $paidAt)\n";

        // Создаём минимальную запись в orders
        $insertOrderStmt = $conn->prepare("
            INSERT INTO orders (
                order_id,
                company_name,
                store_name,
                shipment_type,
                status,
                payment_status,
                user_id,
                order_date
            ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        $companyName = "ТЕСТОВЫЙ ПЛАТЕЖ";
        $storeName = "Точка Банк";
        $shipmentType = "FBO";
        $status = "Выгрузите товар";
        $paymentStatus = "оплачен";
        $userId = 1; // ID администратора

        $insertOrderStmt->bind_param(
            'isssssi',
            $orderId,
            $companyName,
            $storeName,
            $shipmentType,
            $status,
            $paymentStatus,
            $userId
        );

        if (!$insertOrderStmt->execute()) {
            echo "   ❌ Ошибка создания заказа: " . $insertOrderStmt->error . "\n";
            $insertOrderStmt->close();
            continue;
        }
        $insertOrderStmt->close();

        // Создаём запись в shipments
        $insertShipmentStmt = $conn->prepare("
            INSERT INTO shipments (
                order_id,
                city,
                sender,
                direction,
                shipment_type,
                payment,
                submission_date
            ) VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");

        $city = "Москва";
        $sender = "Тест";
        $direction = "Тест";
        $shipmentType = "FBO";
        $payment = $amount;

        $insertShipmentStmt->bind_param(
            'issssd',
            $orderId,
            $city,
            $sender,
            $direction,
            $shipmentType,
            $payment
        );

        if (!$insertShipmentStmt->execute()) {
            echo "   ❌ Ошибка создания shipment: " . $insertShipmentStmt->error . "\n";
            $insertShipmentStmt->close();
            continue;
        }

        $shipmentId = $conn->insert_id;
        $insertShipmentStmt->close();

        // Создаём запись в payments
        $insertPaymentStmt = $conn->prepare("
            INSERT INTO payments (
                shipment_id,
                amount,
                payment_type,
                status,
                pay_url,
                created_at
            ) VALUES (?, ?, ?, ?, ?, NOW())
        ");

        $paymentType = "sbp";
        $statusValue = "success";
        $payUrl = "https://merch.tochka.com/order/?uuid=" . $operationId;

        $insertPaymentStmt->bind_param(
            'idsss',
            $shipmentId,
            $amount,
            $paymentType,
            $statusValue,
            $payUrl
        );

        if (!$insertPaymentStmt->execute()) {
            echo "   ❌ Ошибка создания payment: " . $insertPaymentStmt->error . "\n";
            $insertPaymentStmt->close();
            continue;
        }
        $insertPaymentStmt->close();

        echo "   ✅ Создано: order #$orderId → shipment #$shipmentId → payment с статусом 'success'\n\n";
        $created++;
    }

    echo str_repeat("=", 80) . "\n";
    echo "\n✅ ЗАВЕРШЕНО\n";
    echo "Создано новых заказов: $created\n";
    echo "Пропущено существующих: $skipped\n";
    echo "\nТеперь запустите синхронизацию:\n";
    echo "php tochka/cron_sync_payments.php\n";

} catch (Exception $e) {
    echo "\n❌ ОШИБКА: " . $e->getMessage() . "\n";
    echo "Трассировка:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
