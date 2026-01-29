<?php
require_once __DIR__ . '/../../auth_helper.php';
requireRole(['admin', 'manager', 'accountant']);

require_once __DIR__ . '/../../db_connection.php';
header('Content-Type: application/json; charset=utf-8');

$dateFrom = $_GET['date_from'] ?? null;
$dateTo = $_GET['date_to'] ?? null;

try {
    // Получаем всех клиентов с их статистикой
    $sql = "
        SELECT
            o.user_id,
            u.company_name,
            COUNT(DISTINCT o.order_id) as orders_count,
            SUM(s.payment) as total_revenue,
            MIN(o.order_date) as first_order_date,
            MAX(o.order_date) as last_order_date,
            DATEDIFF(NOW(), MAX(o.order_date)) as days_since_last_order
        FROM orders o
        LEFT JOIN shipments s ON o.order_id = s.order_id
        LEFT JOIN usersff u ON o.user_id = u.id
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
        GROUP BY o.user_id, u.company_name
        HAVING orders_count > 0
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

    // Сегментация клиентов
    $segments = [
        'vip' => ['clients' => [], 'count' => 0, 'revenue' => 0, 'label' => 'VIP (>50K)'],
        'active' => ['clients' => [], 'count' => 0, 'revenue' => 0, 'label' => 'Активные (10-50K)'],
        'regular' => ['clients' => [], 'count' => 0, 'revenue' => 0, 'label' => 'Обычные (до 10K)'],
        'sleeping' => ['clients' => [], 'count' => 0, 'revenue' => 0, 'label' => 'Спящие (>30 дней)'],
        'new' => ['clients' => [], 'count' => 0, 'revenue' => 0, 'label' => 'Новые (1 заказ)'],
    ];

    $totalRevenue = 0;
    $totalClients = 0;

    while ($row = $result->fetch_assoc()) {
        $revenue = floatval($row['total_revenue']);
        $ordersCount = intval($row['orders_count']);
        $daysSinceLastOrder = intval($row['days_since_last_order']);

        $client = [
            'user_id' => intval($row['user_id']),
            'company_name' => $row['company_name'] ?: 'Клиент #' . $row['user_id'],
            'orders_count' => $ordersCount,
            'total_revenue' => $revenue,
            'first_order_date' => $row['first_order_date'],
            'last_order_date' => $row['last_order_date'],
            'days_since_last_order' => $daysSinceLastOrder,
        ];

        // Сегментация
        if ($ordersCount === 1) {
            $segments['new']['clients'][] = $client;
            $segments['new']['count']++;
            $segments['new']['revenue'] += $revenue;
        } elseif ($daysSinceLastOrder > 30) {
            $segments['sleeping']['clients'][] = $client;
            $segments['sleeping']['count']++;
            $segments['sleeping']['revenue'] += $revenue;
        } elseif ($revenue >= 50000) {
            $segments['vip']['clients'][] = $client;
            $segments['vip']['count']++;
            $segments['vip']['revenue'] += $revenue;
        } elseif ($revenue >= 10000) {
            $segments['active']['clients'][] = $client;
            $segments['active']['count']++;
            $segments['active']['revenue'] += $revenue;
        } else {
            $segments['regular']['clients'][] = $client;
            $segments['regular']['count']++;
            $segments['regular']['revenue'] += $revenue;
        }

        $totalRevenue += $revenue;
        $totalClients++;
    }

    // Сортируем клиентов внутри сегментов по выручке
    foreach ($segments as &$segment) {
        usort($segment['clients'], function($a, $b) {
            return $b['total_revenue'] <=> $a['total_revenue'];
        });
        // Оставляем только топ-10 в каждом сегменте для клиентского списка
        $segment['top_clients'] = array_slice($segment['clients'], 0, 10);
        unset($segment['clients']); // Удаляем полный список, чтобы не перегружать ответ

        // Добавляем долю
        $segment['revenue_share'] = $totalRevenue > 0
            ? ($segment['revenue'] / $totalRevenue) * 100
            : 0;
    }

    $stmt->close();

    echo json_encode([
        'success' => true,
        'segments' => $segments,
        'summary' => [
            'total_revenue' => $totalRevenue,
            'total_clients' => $totalClients,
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
