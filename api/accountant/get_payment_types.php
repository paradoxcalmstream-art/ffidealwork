<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

try {
    requireRole(['accountant', 'admin', 'manager']);
    header('Content-Type: application/json; charset=UTF-8');

    require_once __DIR__ . '/../../db_connection.php';

    $sql = "SELECT COALESCE(d.payment_type, s.payment_type) AS payment_type, COUNT(*) AS cnt
            FROM shipments s
            LEFT JOIN order_reception_details d ON s.order_id = d.order_id
            GROUP BY COALESCE(d.payment_type, s.payment_type)";

    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $result = $stmt->get_result();

    // Маппинг типов оплаты на русский
    $typeLabels = [
        'cash' => 'Наличные',
        'card' => 'Карта',
        'sbp' => 'Онлайн(СБП)',
        'invoice' => 'По счету',
        'debt' => 'Долг',
    ];

    $labels = [];
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $paymentType = $row['payment_type'] ?: 'cash';
        $labels[] = $typeLabels[$paymentType] ?? ($paymentType ?: 'Не указан');
        $data[] = (int)$row['cnt'];
    }

    $stmt->close();
    $conn->close();

    echo json_encode(['success' => true, 'labels' => $labels, 'data' => $data]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal Server Error']);
    exit;
}
?>
