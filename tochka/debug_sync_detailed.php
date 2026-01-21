<?php
/**
 * ДЕТАЛЬНАЯ ОТЛАДКА: почему 15 из 49 операций не обновились
 */

require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../tochka_api.php';

header('Content-Type: text/plain; charset=utf-8');

echo "=== ДЕТАЛЬНЫЙ АНАЛИЗ СИНХРОНИЗАЦИИ ===\n\n";

try {
    global $conn;
    if (!$conn instanceof mysqli) {
        throw new Exception('Нет подключения к базе данных');
    }

    // Запрос к API за последние 30 дней
    $fromDate = date('Y-m-d', strtotime('-30 days'));
    $toDate = date('Y-m-d');

    echo "Запрос операций за период: $fromDate - $toDate\n\n";

    $apiResponse = tochka_get_payment_operation_list($fromDate, $toDate, 'APPROVED');

    if (!is_array($apiResponse) || !isset($apiResponse['Data'])) {
        echo "❌ ОШИБКА: Некорректный ответ от API\n";
        exit(1);
    }

    $data = $apiResponse['Data'];
    $operations = [];

    if (isset($data['Operation']) && is_array($data['Operation'])) {
        $operations = $data['Operation'];
    } elseif (isset($data['operations']) && is_array($data['operations'])) {
        $operations = $data['operations'];
    } elseif (isset($data['Operations']) && is_array($data['Operations'])) {
        $operations = $data['Operations'];
    }

    echo "Всего операций APPROVED: " . count($operations) . "\n\n";
    echo str_repeat("=", 80) . "\n\n";

    $categories = [
        'already_paid' => [],
        'no_payment_record' => [],
        'no_order' => [],
        'updated_now' => [],
    ];

    foreach ($operations as $i => $op) {
        $paymentLinkId = $op['paymentLinkId'] ?? null;
        $operationId = $op['operationId'] ?? '?';
        $amount = $op['amount'] ?? 0;
        $paidAt = $op['paidAt'] ?? '?';

        if (empty($paymentLinkId)) {
            echo "⚠️  Операция #" . ($i + 1) . " (opId: $operationId): НЕТ paymentLinkId\n";
            continue;
        }

        $orderId = (int)$paymentLinkId;

        echo "🔍 Операция #" . ($i + 1) . " → Заказ #$orderId (сумма: $amount руб, оплачен: $paidAt)\n";

        // Проверяем заказ в orders
        $checkOrderStmt = $conn->prepare("SELECT order_id, payment_status FROM orders WHERE order_id = ?");
        $checkOrderStmt->bind_param('i', $orderId);
        $checkOrderStmt->execute();
        $orderResult = $checkOrderStmt->get_result();

        if ($orderResult->num_rows === 0) {
            echo "   ❌ ЗАКАЗ НЕ НАЙДЕН в таблице orders\n";
            $categories['no_order'][] = $orderId;
            $checkOrderStmt->close();
            echo "\n";
            continue;
        }

        $orderData = $orderResult->fetch_assoc();
        $currentOrderStatus = $orderData['payment_status'];
        $checkOrderStmt->close();

        echo "   📋 orders.payment_status = '$currentOrderStatus'\n";

        // Проверяем payments
        $checkPaymentStmt = $conn->prepare("
            SELECT p.payment_id, p.status, p.shipment_id
            FROM payments p
            INNER JOIN shipments s ON p.shipment_id = s.id
            WHERE s.order_id = ?
        ");
        $checkPaymentStmt->bind_param('i', $orderId);
        $checkPaymentStmt->execute();
        $paymentResult = $checkPaymentStmt->get_result();

        if ($paymentResult->num_rows === 0) {
            echo "   ❌ НЕТ ЗАПИСИ в payments (нет shipment или payment)\n";
            $categories['no_payment_record'][] = $orderId;
            $checkPaymentStmt->close();
            echo "\n";
            continue;
        }

        $paymentData = $paymentResult->fetch_assoc();
        $currentPaymentStatus = $paymentData['status'];
        $paymentId = $paymentData['payment_id'];
        $shipmentId = $paymentData['shipment_id'];
        $checkPaymentStmt->close();

        echo "   💳 payments.status = '$currentPaymentStatus' (payment_id=$paymentId, shipment_id=$shipmentId)\n";

        // Проверяем нужно ли обновление
        $needsUpdate = ($currentPaymentStatus !== 'paid') || ($currentOrderStatus !== 'оплачен');

        if (!$needsUpdate) {
            echo "   ✅ УЖЕ ОПЛАЧЕН (не требует обновления)\n";
            $categories['already_paid'][] = $orderId;
        } else {
            echo "   🔄 ТРЕБУЕТ ОБНОВЛЕНИЯ\n";

            // Обновляем payments
            if ($currentPaymentStatus !== 'paid') {
                $updatePaymentStmt = $conn->prepare("UPDATE payments SET status = 'paid' WHERE payment_id = ?");
                $updatePaymentStmt->bind_param('i', $paymentId);
                $updatePaymentStmt->execute();
                $payUpdated = $updatePaymentStmt->affected_rows;
                $updatePaymentStmt->close();
                echo "      ✓ payments.status → 'paid' (затронуто строк: $payUpdated)\n";
            }

            // Обновляем orders
            if ($currentOrderStatus !== 'оплачен') {
                $updateOrderStmt = $conn->prepare("UPDATE orders SET payment_status = 'оплачен' WHERE order_id = ?");
                $updateOrderStmt->bind_param('i', $orderId);
                $updateOrderStmt->execute();
                $ordUpdated = $updateOrderStmt->affected_rows;
                $updateOrderStmt->close();
                echo "      ✓ orders.payment_status → 'оплачен' (затронуто строк: $ordUpdated)\n";
            }

            $categories['updated_now'][] = $orderId;
        }

        echo "\n";
    }

    // ИТОГИ
    echo str_repeat("=", 80) . "\n";
    echo "\n=== ИТОГОВАЯ СТАТИСТИКА ===\n\n";
    echo "Всего операций APPROVED: " . count($operations) . "\n\n";

    echo "✅ УЖЕ БЫЛИ ОПЛАЧЕНЫ (" . count($categories['already_paid']) . "):\n";
    if (!empty($categories['already_paid'])) {
        echo "   Заказы: " . implode(', ', $categories['already_paid']) . "\n";
    }
    echo "\n";

    echo "🔄 ОБНОВЛЕНЫ СЕЙЧАС (" . count($categories['updated_now']) . "):\n";
    if (!empty($categories['updated_now'])) {
        echo "   Заказы: " . implode(', ', $categories['updated_now']) . "\n";
    }
    echo "\n";

    echo "❌ НЕТ ЗАПИСИ В PAYMENTS (" . count($categories['no_payment_record']) . "):\n";
    if (!empty($categories['no_payment_record'])) {
        echo "   Заказы: " . implode(', ', $categories['no_payment_record']) . "\n";
        echo "   ⚠️  ВАЖНО: Эти заказы ОПЛАЧЕНЫ в Точка Банке, но нет связки shipments->payments!\n";
    }
    echo "\n";

    echo "❌ ЗАКАЗ НЕ НАЙДЕН В БД (" . count($categories['no_order']) . "):\n";
    if (!empty($categories['no_order'])) {
        echo "   Заказы: " . implode(', ', $categories['no_order']) . "\n";
    }
    echo "\n";

    echo str_repeat("=", 80) . "\n";
    echo "\n✅ АНАЛИЗ ЗАВЕРШЁН\n";

} catch (Exception $e) {
    echo "\n❌ ОШИБКА: " . $e->getMessage() . "\n";
    echo "Трассировка:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
