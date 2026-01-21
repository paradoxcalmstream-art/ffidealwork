<?php
require_once __DIR__ . '/../../auth_helper.php';
requireRole(['admin', 'manager', 'accountant']);

require_once __DIR__ . '/../../db_connection.php';
header('Content-Type: application/json; charset=utf-8');

$dateFrom = $_GET['date_from'] ?? null;
$dateTo = $_GET['date_to'] ?? null;
$city = $_GET['city'] ?? null;
$paymentType = $_GET['payment_type'] ?? null;

try {
    // Базовый запрос статистики по складам
    $sql = "
        SELECT
            s.warehouses as warehouse_name,
            s.city,
            COUNT(DISTINCT s.order_id) as orders_count,
            SUM(s.payment) as total_revenue,
            AVG(s.payment) as avg_order_value,
            SUM(s.boxes) as total_boxes,
            COUNT(DISTINCT o.user_id) as unique_clients
        FROM shipments s
        INNER JOIN orders o ON s.order_id = o.order_id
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

    if ($paymentType) {
        $sql .= " AND s.payment_type = ?";
        $params[] = $paymentType;
        $types .= 's';
    }

    $sql .= "
        GROUP BY s.warehouses, s.city
        ORDER BY total_revenue DESC
        LIMIT 20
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

    $warehouses = [];
    $totalRevenue = 0;
    $totalOrders = 0;

    while ($row = $result->fetch_assoc()) {
        $revenue = floatval($row['total_revenue']);
        $orders = intval($row['orders_count']);

        $warehouses[] = [
            'warehouse_name' => $row['warehouse_name'] ?: 'Не указан',
            'city' => $row['city'] ?: '—',
            'orders_count' => $orders,
            'total_revenue' => $revenue,
            'avg_order_value' => floatval($row['avg_order_value']),
            'total_boxes' => intval($row['total_boxes']),
            'unique_clients' => intval($row['unique_clients']),
        ];

        $totalRevenue += $revenue;
        $totalOrders += $orders;
    }

    // Добавляем долю каждого склада
    foreach ($warehouses as &$warehouse) {
        $warehouse['revenue_share'] = $totalRevenue > 0
            ? ($warehouse['total_revenue'] / $totalRevenue) * 100
            : 0;
        $warehouse['orders_share'] = $totalOrders > 0
            ? ($warehouse['orders_count'] / $totalOrders) * 100
            : 0;
    }

    $stmt->close();

    echo json_encode([
        'success' => true,
        'data' => $warehouses,
        'summary' => [
            'total_revenue' => $totalRevenue,
            'total_orders' => $totalOrders,
            'warehouses_count' => count($warehouses),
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
