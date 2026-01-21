<?php
/**
 * Отладочный скрипт для проверки данных заказов и платежей
 */

session_start();
require_once __DIR__ . '/auth_helper.php';
requireRole(['admin', 'client']);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_connection.php';

try {
    global $conn;

    $orderId = $_GET['order_id'] ?? null;

    if (!$orderId) {
        echo json_encode(['error' => 'Укажите order_id'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Проверяем данные заказа
    $orderQuery = "SELECT * FROM orders WHERE order_id = ?";
    $stmt = $conn->prepare($orderQuery);
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $orderResult = $stmt->get_result();
    $order = $orderResult->fetch_assoc();
    $stmt->close();

    // Проверяем shipment
    $shipmentQuery = "SELECT * FROM shipments WHERE order_id = ?";
    $stmt = $conn->prepare($shipmentQuery);
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $shipmentResult = $stmt->get_result();
    $shipment = $shipmentResult->fetch_assoc();
    $stmt->close();

    // Проверяем payment
    $paymentQuery = "SELECT * FROM payments WHERE shipment_id = ?";
    $payment = null;
    if ($shipment && isset($shipment['id'])) {
        $stmt = $conn->prepare($paymentQuery);
        $stmt->bind_param('i', $shipment['id']);
        $stmt->execute();
        $paymentResult = $stmt->get_result();
        $payment = $paymentResult->fetch_assoc();
        $stmt->close();
    }

    // Проверяем, что возвращает get_orders.php
    $getOrdersQuery = "
        SELECT
            o.order_id,
            o.status,
            MAX(pay.status)         AS sbp_payment_status,
            MAX(pay.pay_url)        AS sbp_payment_url,
            MAX(pay.external_id)    AS sbp_payment_external_id,
            MAX(pay.payment_type)   AS sbp_payment_type,
            MAX(pay.provider_name)  AS sbp_payment_provider
        FROM orders o
        LEFT JOIN shipments sh ON o.order_id = sh.order_id
        LEFT JOIN payments pay ON sh.id = pay.shipment_id
        WHERE o.order_id = ?
        GROUP BY o.order_id
    ";
    $stmt = $conn->prepare($getOrdersQuery);
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $getOrdersResult = $stmt->get_result();
    $getOrdersData = $getOrdersResult->fetch_assoc();
    $stmt->close();

    echo json_encode([
        'order_id' => $orderId,
        'order' => $order,
        'shipment' => $shipment,
        'payment' => $payment,
        'get_orders_result' => $getOrdersData,
        'analysis' => [
            'has_order' => $order !== null,
            'has_shipment' => $shipment !== null,
            'has_payment' => $payment !== null,
            'pay_url_in_payment' => $payment ? $payment['pay_url'] ?? 'NULL' : 'NO PAYMENT',
            'pay_url_in_get_orders' => $getOrdersData ? $getOrdersData['sbp_payment_url'] ?? 'NULL' : 'NO DATA',
            'shipment_id_in_payment' => $payment ? $payment['shipment_id'] ?? 'NULL' : 'NO PAYMENT',
            'shipment_id_actual' => $shipment ? $shipment['id'] ?? 'NULL' : 'NO SHIPMENT',
        ]
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
