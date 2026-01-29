<?php
require_once __DIR__ . '/../../auth_helper.php';
requireRole(['admin', 'manager', 'accountant']);

require_once __DIR__ . '/../../db_connection.php';
header('Content-Type: application/json; charset=utf-8');

$dateFrom = $_GET['date_from'] ?? null;
$dateTo = $_GET['date_to'] ?? null;

try {
    // Получаем распределение заказов по статусам
    $sql = "
        SELECT
            status,
            COUNT(*) as orders_count,
            SUM(s.payment) as total_revenue
        FROM orders o
        LEFT JOIN shipments s ON o.order_id = s.order_id
        WHERE 1=1
    ";

    $params = [];
    $types = '';

    if ($dateFrom) {
        $sql .= " AND DATE(o.order_date) >= ?";
        $params[] = $dateFrom;
        $types .= 's';
    }

    if ($dateTo) {
        $sql .= " AND DATE(o.order_date) <= ?";
        $params[] = $dateTo;
        $types .= 's';
    }

    $sql .= "
        GROUP BY status
        ORDER BY orders_count DESC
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

    $statuses = [];
    $totalOrders = 0;
    $totalRevenue = 0;

    while ($row = $result->fetch_assoc()) {
        $ordersCount = intval($row['orders_count']);
        $revenue = floatval($row['total_revenue']);

        $statuses[] = [
            'status' => $row['status'] ?: 'Без статуса',
            'orders_count' => $ordersCount,
            'total_revenue' => $revenue,
        ];

        $totalOrders += $ordersCount;
        $totalRevenue += $revenue;
    }

    // Добавляем процент от общего количества
    foreach ($statuses as &$status) {
        $status['percentage'] = $totalOrders > 0
            ? ($status['orders_count'] / $totalOrders) * 100
            : 0;
    }

    $stmt->close();

    // Сортируем статусы в логическом порядке воронки
    $statusOrder = [
        'Выгрузите товар' => 1,
        'В обработке' => 2,
        'Готов к отправке' => 3,
        'В пути' => 4,
        'Доставлено' => 5,
        'Завершён' => 6,
    ];

    usort($statuses, function($a, $b) use ($statusOrder) {
        $orderA = $statusOrder[$a['status']] ?? 999;
        $orderB = $statusOrder[$b['status']] ?? 999;
        return $orderA <=> $orderB;
    });

    echo json_encode([
        'success' => true,
        'funnel' => $statuses,
        'summary' => [
            'total_orders' => $totalOrders,
            'total_revenue' => $totalRevenue,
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
