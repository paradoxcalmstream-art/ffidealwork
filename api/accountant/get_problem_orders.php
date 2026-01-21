<?php
require_once __DIR__ . '/../../auth_helper.php';
requireRole(['admin', 'manager', 'accountant']);

require_once __DIR__ . '/../../db_connection.php';
header('Content-Type: application/json; charset=utf-8');

try {
    $problems = [];

    // 1. Неоплаченные заказы СБП (статус pending)
    $sqlUnpaidSBP = "
        SELECT COUNT(*) as count, SUM(amount) as total_amount
        FROM payments
        WHERE payment_type = 'sbp'
        AND status = 'pending'
        AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
    ";
    $resultSBP = $conn->query($sqlUnpaidSBP);
    if ($resultSBP && $row = $resultSBP->fetch_assoc()) {
        $problems['unpaid_sbp'] = [
            'label' => 'Неоплаченные СБП',
            'count' => intval($row['count']),
            'amount' => floatval($row['total_amount']),
            'severity' => $row['count'] > 10 ? 'critical' : ($row['count'] > 5 ? 'warning' : 'ok'),
        ];
    }

    // 2. Заказы в обработке более 3 дней
    $sqlLongProcessing = "
        SELECT COUNT(*) as count
        FROM orders
        WHERE status IN ('Выгрузите товар', 'В обработке')
        AND order_date < DATE_SUB(NOW(), INTERVAL 3 DAY)
    ";
    $resultLong = $conn->query($sqlLongProcessing);
    if ($resultLong && $row = $resultLong->fetch_assoc()) {
        $problems['long_processing'] = [
            'label' => 'Долгая обработка (>3 дней)',
            'count' => intval($row['count']),
            'severity' => $row['count'] > 20 ? 'critical' : ($row['count'] > 10 ? 'warning' : 'ok'),
        ];
    }

    // 3. Просроченные доставки (дата доставки в прошлом, но статус не "Доставлено")
    $sqlOverdue = "
        SELECT COUNT(*) as count
        FROM shipments s
        INNER JOIN orders o ON s.order_id = o.order_id
        WHERE s.date_of_delivery < CURDATE()
        AND o.status NOT IN ('Доставлено', 'Завершён', 'Отменён')
        AND s.date_of_delivery IS NOT NULL
    ";
    $resultOverdue = $conn->query($sqlOverdue);
    if ($resultOverdue && $row = $resultOverdue->fetch_assoc()) {
        $problems['overdue_delivery'] = [
            'label' => 'Просрочка доставки',
            'count' => intval($row['count']),
            'severity' => $row['count'] > 15 ? 'critical' : ($row['count'] > 5 ? 'warning' : 'ok'),
        ];
    }

    // 4. Заказы с возвратами за последние 7 дней
    $sqlReturns = "
        SELECT COUNT(*) as count
        FROM orders
        WHERE status LIKE '%возврат%'
        AND order_date > DATE_SUB(NOW(), INTERVAL 7 DAY)
    ";
    $resultReturns = $conn->query($sqlReturns);
    if ($resultReturns && $row = $resultReturns->fetch_assoc()) {
        $problems['recent_returns'] = [
            'label' => 'Возвраты за неделю',
            'count' => intval($row['count']),
            'severity' => $row['count'] > 20 ? 'warning' : 'ok',
        ];
    }

    // 5. Заказы без координат забора (если был выбран забор)
    $sqlNoCoords = "
        SELECT COUNT(*) as count
        FROM pickups
        WHERE (latitude IS NULL OR longitude IS NULL OR latitude = 0 OR longitude = 0)
        AND status = 'new'
    ";
    $resultCoords = $conn->query($sqlNoCoords);
    if ($resultCoords && $row = $resultCoords->fetch_assoc()) {
        $problems['missing_coordinates'] = [
            'label' => 'Заборы без координат',
            'count' => intval($row['count']),
            'severity' => $row['count'] > 5 ? 'warning' : 'ok',
        ];
    }

    // 6. Заказы без оператора (созданные клиентом, но не взятые в работу)
    $sqlNoOperator = "
        SELECT COUNT(*) as count
        FROM orders
        WHERE status = 'Выгрузите товар'
        AND order_date > DATE_SUB(NOW(), INTERVAL 1 DAY)
    ";
    $resultNoOp = $conn->query($sqlNoOperator);
    if ($resultNoOp && $row = $resultNoOp->fetch_assoc()) {
        $problems['pending_acceptance'] = [
            'label' => 'Ожидают приёмки',
            'count' => intval($row['count']),
            'severity' => $row['count'] > 30 ? 'warning' : 'ok',
        ];
    }

    // Общая оценка состояния
    $criticalCount = 0;
    $warningCount = 0;
    foreach ($problems as $problem) {
        if ($problem['severity'] === 'critical') {
            $criticalCount++;
        } elseif ($problem['severity'] === 'warning') {
            $warningCount++;
        }
    }

    $overallStatus = 'ok';
    if ($criticalCount > 0) {
        $overallStatus = 'critical';
    } elseif ($warningCount > 0) {
        $overallStatus = 'warning';
    }

    echo json_encode([
        'success' => true,
        'problems' => $problems,
        'overall_status' => $overallStatus,
        'critical_count' => $criticalCount,
        'warning_count' => $warningCount,
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}

$conn->close();
