<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

try {
    requireRole(['accountant', 'admin', 'manager']);
    header('Content-Type: application/json; charset=UTF-8');

    require_once __DIR__ . '/../../db_connection.php';

    $periodParam = isset($_GET['period']) ? (int)$_GET['period'] : 30;
    if ($periodParam <= 0) {
        $periodParam = 30;
    }
    if ($periodParam > 365) {
        $periodParam = 365;
    }

    $limitParam = isset($_GET['limit']) ? (int)$_GET['limit'] : 5;
    if ($limitParam <= 0) {
        $limitParam = 5;
    }
    if ($limitParam > 20) {
        $limitParam = 20;
    }

    $normalizeDate = static function (?string $value): ?DateTime {
        if ($value === null || $value === '') {
            return null;
        }

        $date = DateTime::createFromFormat('Y-m-d', $value);
        if ($date instanceof DateTime) {
            $date->setTime(0, 0, 0);
            return $date;
        }

        return null;
    };

    $endDate = $normalizeDate($_GET['end_date'] ?? null) ?: new DateTime('now');
    $endDate->setTime(23, 59, 59);

    $startDate = $normalizeDate($_GET['start_date'] ?? null);
    if (!$startDate) {
        $startDate = clone $endDate;
        $startDate->setTime(0, 0, 0);
        if ($periodParam > 1) {
            $startDate->modify(sprintf('-%d days', $periodParam - 1));
        }
    } else {
        $startDate->setTime(0, 0, 0);
    }

    if ($startDate > $endDate) {
        [$startDate, $endDate] = [$endDate, $startDate];
    }

    $startDateStr = $startDate->format('Y-m-d H:i:s');
    $endDateStr = $endDate->format('Y-m-d H:i:s');

    $sql = <<<'SQL'
        SELECT
            CASE
                WHEN s.warehouses IS NULL OR TRIM(s.warehouses) = '' THEN 'Не указан'
                ELSE TRIM(s.warehouses)
            END AS warehouse_name,
            COUNT(DISTINCT s.order_id) AS orders_count,
            COUNT(*) AS shipments_count,
            COALESCE(SUM(COALESCE(d.payment, s.payment, 0)), 0) AS total_payment
        FROM shipments s
        JOIN orders o ON o.order_id = s.order_id
        LEFT JOIN order_reception_details d ON d.order_id = s.order_id
        WHERE s.submission_date >= ? AND s.submission_date <= ?
        GROUP BY warehouse_name
    SQL;

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Ошибка подготовки запроса статистики по складам: ' . $conn->error);
    }

    $stmt->bind_param('ss', $startDateStr, $endDateStr);
    if (!$stmt->execute()) {
        throw new RuntimeException('Ошибка выполнения запроса статистики по складам: ' . $stmt->error);
    }

    $result = $stmt->get_result();
    $warehouses = [];
    $totalOrders = 0;
    $totalShipments = 0;
    $totalPayments = 0.0;

    while ($row = $result->fetch_assoc()) {
        $ordersCount = (int)$row['orders_count'];
        $shipmentsCount = (int)$row['shipments_count'];
        $paymentsAmount = (float)$row['total_payment'];

        $warehouses[] = [
            'name' => $row['warehouse_name'] ?? 'Не указан',
            'orders' => $ordersCount,
            'shipments' => $shipmentsCount,
            'payments' => $paymentsAmount,
        ];

        $totalOrders += $ordersCount;
        $totalShipments += $shipmentsCount;
        $totalPayments += $paymentsAmount;
    }

    $stmt->close();
    $conn->close();

    usort($warehouses, static function (array $a, array $b): int {
        $ordersDiff = $b['orders'] <=> $a['orders'];
        if ($ordersDiff !== 0) {
            return $ordersDiff;
        }

        return $b['payments'] <=> $a['payments'];
    });

    foreach ($warehouses as &$warehouse) {
        $orders = max(0, (int)$warehouse['orders']);
        $payments = (float)$warehouse['payments'];

        $warehouse['orders_share'] = $totalOrders > 0 ? round(($orders / $totalOrders) * 100, 2) : 0.0;
        $warehouse['payments_share'] = $totalPayments > 0 ? round(($payments / $totalPayments) * 100, 2) : 0.0;
        $warehouse['avg_payment'] = $orders > 0 ? round($payments / $orders, 2) : 0.0;
    }
    unset($warehouse);

    $topWarehouses = array_slice($warehouses, 0, $limitParam);

    $responseData = [
        'labels' => array_column($topWarehouses, 'name'),
        'orders' => array_map(static fn ($warehouse) => (int)$warehouse['orders'], $topWarehouses),
        'payments' => array_map(static fn ($warehouse) => (float)$warehouse['payments'], $topWarehouses),
        'warehouses' => $topWarehouses,
        'totalOrders' => $totalOrders,
        'totalShipments' => $totalShipments,
        'totalPayments' => $totalPayments,
    ];

    $meta = [
        'start_date' => $startDate->format('Y-m-d'),
        'end_date' => $endDate->format('Y-m-d'),
        'period_days' => $periodParam,
        'limit' => $limitParam,
    ];

    echo json_encode([
        'success' => true,
        'data' => $responseData,
        'meta' => $meta,
    ], JSON_UNESCAPED_UNICODE);
    exit;
} catch (Throwable $e) {
    error_log('get_warehouse_stats.php exception: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось получить статистику по складам',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
