<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

try {
    requireRole(['accountant', 'admin', 'manager']);
    header('Content-Type: application/json; charset=UTF-8');

    $period = $_GET['period'] ?? 'month';
    $validPeriods = ['week', 'month', 'quarter', 'year'];
    if (!in_array($period, $validPeriods, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid period']);
        exit;
    }

    require_once __DIR__ . '/../../db_connection.php';

    $dateExpression = "DATE(o.order_date)";

    switch ($period) {
        case 'week':
            $days = 6; // последние 7 дней
            $labelSelect = "DATE_FORMAT($dateExpression, '%d.%m')";
            break;
        case 'month':
            $days = 29; // последние 30 дней
            $labelSelect = "DATE_FORMAT($dateExpression, '%d.%m')";
            break;
        case 'quarter':
            $days = 89; // последние 90 дней
            $labelSelect = "DATE_FORMAT($dateExpression, '%d.%m')";
            break;
        case 'year':
        default:
            $days = 364; // последние 365 дней
            $labelSelect = "DATE_FORMAT($dateExpression, '%m.%Y')";
            break;
    }

    $sql = "SELECT $dateExpression AS date,
                   $labelSelect AS label,
                   COUNT(*) AS orders,
                   COALESCE(SUM(s.payment), 0) AS revenue
            FROM orders o
            LEFT JOIN shipments s ON s.order_id = o.order_id
            WHERE o.order_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
            GROUP BY $dateExpression
            ORDER BY $dateExpression";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $days);
    $stmt->execute();
    $result = $stmt->get_result();

    $existingPoints = [];
    while ($row = $result->fetch_assoc()) {
        $existingPoints[$row['date']] = [
            'date' => $row['date'],
            'label' => $row['label'],
            'orders' => (int)$row['orders'],
            'revenue' => (float)$row['revenue']
        ];
    }

    $stmt->close();
    $conn->close();

    $endDate = new DateTimeImmutable('today');
    $startDate = $endDate->sub(new DateInterval('P' . $days . 'D'));
    $interval = new DateInterval('P1D');
    $labelFormat = $period === 'year' ? 'm.Y' : 'd.m';

    $points = [];
    $periodIterator = new DatePeriod($startDate, $interval, $endDate->add($interval));
    foreach ($periodIterator as $date) {
        $formattedDate = $date->format('Y-m-d');
        if (isset($existingPoints[$formattedDate])) {
            $points[] = $existingPoints[$formattedDate];
            continue;
        }

        $points[] = [
            'date' => $formattedDate,
            'label' => $date->format($labelFormat),
            'orders' => 0,
            'revenue' => 0.0
        ];
    }

    usort($points, static function (array $a, array $b): int {
        return strcmp($a['date'], $b['date']);
    });

    echo json_encode(['success' => true, 'data' => $points]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal Server Error']);
    exit;
}
?>
