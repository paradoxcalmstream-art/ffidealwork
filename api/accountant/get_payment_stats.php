<?php
require_once __DIR__ . '/../../auth_helper.php';
requireRole(['admin', 'manager', 'accountant']);

require_once __DIR__ . '/../../db_connection.php';
header('Content-Type: application/json; charset=utf-8');

$dateFrom = $_GET['date_from'] ?? null;
$dateTo = $_GET['date_to'] ?? null;
$city = $_GET['city'] ?? null;
$warehouse = $_GET['warehouse'] ?? null;

try {
    // Статистика по типам оплаты с детализацией
    $sql = "
        SELECT
            COALESCE(s.payment_type, 'cash') as payment_type,
            COUNT(DISTINCT s.order_id) as orders_count,
            SUM(s.payment) as total_revenue,
            AVG(s.payment) as avg_order_value,
            MIN(s.payment) as min_order_value,
            MAX(s.payment) as max_order_value
        FROM shipments s
        WHERE 1=1
    ";

    $params = [];
    $types = '';

    if ($dateFrom) {
        $sql .= " AND DATE(s.submission_date) >= ?";
        $params[] = $dateFrom;
        $types .= 's';
    }

    if ($dateTo) {
        $sql .= " AND DATE(s.submission_date) <= ?";
        $params[] = $dateTo;
        $types .= 's';
    }

    if ($city) {
        $sql .= " AND s.city = ?";
        $params[] = $city;
        $types .= 's';
    }

    if ($warehouse) {
        $sql .= " AND s.warehouses = ?";
        $params[] = $warehouse;
        $types .= 's';
    }

    $sql .= "
        GROUP BY payment_type
        ORDER BY total_revenue DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Ошибка подготовки запроса: ' . $conn->error);
    }

    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    $paymentTypes = [];
    $totalRevenue = 0;
    $totalOrders = 0;

    // Маппинг названий типов оплаты
    $typeLabels = [
        'cash' => 'Наличные',
        'card' => 'Карта',
        'sbp' => 'Онлайн(СБП)',
        'invoice' => 'По счету',
        'debt' => 'Долг',
    ];

    while ($row = $result->fetch_assoc()) {
        $revenue = floatval($row['total_revenue']);
        $orders = intval($row['orders_count']);
        $paymentType = $row['payment_type'] ?: 'cash';

        $paymentTypes[] = [
            'payment_type' => $paymentType,
            'label' => $typeLabels[$paymentType] ?? ucfirst($paymentType),
            'orders_count' => $orders,
            'total_revenue' => $revenue,
            'avg_order_value' => floatval($row['avg_order_value']),
            'min_order_value' => floatval($row['min_order_value']),
            'max_order_value' => floatval($row['max_order_value']),
        ];

        $totalRevenue += $revenue;
        $totalOrders += $orders;
    }

    // Добавляем долю каждого типа
    foreach ($paymentTypes as &$type) {
        $type['revenue_share'] = $totalRevenue > 0
            ? ($type['total_revenue'] / $totalRevenue) * 100
            : 0;
        $type['orders_share'] = $totalOrders > 0
            ? ($type['orders_count'] / $totalOrders) * 100
            : 0;
    }

    $stmt->close();

    echo json_encode([
        'success' => true,
        'data' => $paymentTypes,
        'summary' => [
            'total_revenue' => $totalRevenue,
            'total_orders' => $totalOrders,
            'types_count' => count($paymentTypes),
        ],
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}

$conn->close();
