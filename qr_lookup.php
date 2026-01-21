<?php
// qr_lookup.php
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connection.php';
require_once 'session_init.php';
session_start();

$data = json_decode(file_get_contents("php://input"), true);
$qrCode = trim($data['qr_code'] ?? '');
if ($qrCode === '' || !preg_match('/^[A-Za-z0-9\-_]{1,64}$/', $qrCode)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Неверный формат QR-кода']);
    exit;
}

// Найдём order_id и проверим статус приёмки
$stmt = $conn->prepare("SELECT order_id, confirmed_at FROM order_reception_confirmations WHERE qr_code = ? LIMIT 1");
$stmt->bind_param("s", $qrCode);
$stmt->execute();
$result = $stmt->get_result();
$orderRow = $result->fetch_assoc();
$stmt->close();
if (!$orderRow) {
    echo json_encode(['success' => false, 'error' => 'Заказ по QR не найден']);
    exit;
}
$orderId = (int)$orderRow['order_id'];
// Проверяем, была ли уже обработана приёмка (для передачи в ответ)
$receptionProcessed = !empty($orderRow['confirmed_at']);

// Получаем всё нужное
$stmt = $conn->prepare("
    SELECT
        o.order_id,
        o.status AS order_status,
        o.company_name AS sender,
        o.store_name,
        o.shipment_type,
        o.marketplace_wildberries,
        o.marketplace_ozon,
        o.order_date,
        o.packaging_type AS order_packaging_type,
        o.comment,
        u.phone AS sender_phone,
        u.first_name,
        u.last_name,
        u.middle_name,
        s.city,
        s.warehouses,
        s.accept_date,
        s.delivery_date,
        d.boxes,
        d.packaging_type AS reception_packaging_type,
        d.discount_per_box,
        d.payment,
        d.payment_type,
        d.warehouses AS reception_warehouses,
        pay.status AS sbp_payment_status,
        pay.external_id AS sbp_external_id,
        orc.payment_confirmed AS cash_paid
    FROM orders o
    LEFT JOIN schedules s ON o.schedule_id = s.id
    LEFT JOIN usersff u ON o.user_id = u.id
    LEFT JOIN order_reception_details d ON o.order_id = d.order_id
    LEFT JOIN shipments sh ON o.order_id = sh.order_id
    LEFT JOIN payments pay ON sh.id = pay.shipment_id
    LEFT JOIN order_reception_confirmations orc ON o.order_id = orc.order_id AND orc.qr_code = ?
    WHERE o.order_id = ?
    LIMIT 1
");
$stmt->bind_param("si", $qrCode, $orderId);
$stmt->execute();
$stmt->bind_result(
    $id, $orderStatus, $sender, $storeName, $shipmentType, $marketplaceWildberries, $marketplaceOzon, $orderDate, $orderPackagingType,
    $comment, $senderPhone, $firstName, $lastName, $middleName,
    $city, $warehouses, $acceptDate, $deliveryDate,
    $boxes, $receptionPackagingType, $discountPerBox,
    $receptionPayment, $receptionPaymentType, $receptionWarehouses,
    $sbpPaymentStatus, $sbpExternalId, $cashPaidFlag
);
$stmt->fetch();
$stmt->close();

$paymentTypeNormalized = '';
if (is_string($receptionPaymentType)) {
    $lowerType = mb_strtolower(trim($receptionPaymentType), 'UTF-8');
    // Нормализация с поддержкой всех вариантов (как в других обработчиках)
    if (in_array($lowerType, ['cash', 'наличные'], true)) {
        $paymentTypeNormalized = 'cash';
    } elseif (in_array($lowerType, ['sbp', 'сбп', 'тбанк', 'т-банк', 'онлайн(сбп)'], true)) {
        $paymentTypeNormalized = 'sbp';
    } elseif (in_array($lowerType, ['debt', 'долг'], true)) {
        $paymentTypeNormalized = 'debt';
    }
}

$cashPaid = !empty($cashPaidFlag);
$statusFromPayments = is_string($sbpPaymentStatus) ? strtolower(trim($sbpPaymentStatus)) : '';

if ($paymentTypeNormalized === '' && $statusFromPayments !== '') {
    $paymentTypeNormalized = 'sbp';
}

// Для долга статус всегда 'debt'
if ($paymentTypeNormalized === 'debt') {
    $paymentStatus = 'debt';
} elseif ($paymentTypeNormalized === 'sbp') {
    $paymentStatus = $statusFromPayments !== '' ? $statusFromPayments : 'unpaid';
} else {
    $paymentStatus = $cashPaid ? 'paid' : 'unpaid';
}

// Определяем тип упаковки (из order_reception_details или orders)
$packagingType = $receptionPackagingType ?? $orderPackagingType ?? '';

// Проверяем наличие записей о нестандартных коробках
$hasNonStandardBoxes = false;
$boxStmt = $conn->prepare("SELECT 1 FROM order_boxes WHERE order_id = ? LIMIT 1");
if ($boxStmt) {
    $boxStmt->bind_param("i", $orderId);
    $boxStmt->execute();
    $boxStmt->store_result();
    $hasNonStandardBoxes = $boxStmt->num_rows > 0;
    $boxStmt->close();
}

// Ответ
echo json_encode([
    'success' => true,
    'data' => [
        'order_id'            => $id,
        'order_status'        => $orderStatus ?? '',
        'reception_processed' => $receptionProcessed,
        'order_date'          => $orderDate,
        'sender'              => $sender,
        'store_name'          => $storeName,
        'shipment_type'       => $shipmentType,
        'marketplace_wildberries' => !empty($marketplaceWildberries),
        'marketplace_ozon'    => !empty($marketplaceOzon),
        'client_first_name'   => $firstName,
        'client_last_name'    => $lastName,
        'client_middle_name'  => $middleName,
        'comment'             => $comment,
        'sender_phone'        => $senderPhone,
        'city'                => $city,
        'warehouses'          => $warehouses,
        'accept_date'         => $acceptDate,
        'delivery_date'       => $deliveryDate,
        'boxes'               => $boxes,
        'packaging_type'      => $packagingType,
        'discount_per_box'    => $discountPerBox,
        'payment'             => $receptionPayment,
        'payment_type'        => $receptionPaymentType,
        'payment_status'      => $paymentStatus,
        'cash_paid'           => $cashPaid,
        'sbp_external_id'     => $sbpExternalId,
        'reception_warehouses'=> $receptionWarehouses,
        'has_nonstandard_boxes' => $hasNonStandardBoxes
    ]
], JSON_UNESCAPED_UNICODE);
?>
