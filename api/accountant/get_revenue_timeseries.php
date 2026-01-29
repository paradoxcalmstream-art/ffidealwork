<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

try {
    requireRole(['accountant', 'admin', 'manager']);
    header('Content-Type: application/json; charset=UTF-8');

    $allowedPeriods = [7, 30, 90];
    $daysParam = isset($_GET['days']) ? intval($_GET['days']) : 30;
    $days = in_array($daysParam, $allowedPeriods, true) ? $daysParam : 30;

    require_once __DIR__ . '/../../db_connection.php';
    $endDate = new DateTime('today');
    $startDate = (clone $endDate)->modify('-' . ($days - 1) . ' days');

    $sql = "SELECT DATE(submission_date) AS date, COALESCE(SUM(payment),0) AS amount
            FROM shipments
            WHERE submission_date >= ? AND submission_date < DATE_ADD(?, INTERVAL 1 DAY)
            GROUP BY DATE(submission_date)
            ORDER BY DATE(submission_date)";

    $stmt = $conn->prepare($sql);
    $startDateStr = $startDate->format('Y-m-d');
    $endDateStr = $endDate->format('Y-m-d');
    $stmt->bind_param('ss', $startDateStr, $endDateStr);
    $stmt->execute();
    $result = $stmt->get_result();

    $timeseries = [];
    while ($row = $result->fetch_assoc()) {
        $timeseries[$row['date']] = (float)$row['amount'];
    }
    $stmt->close();

    $period = new DatePeriod($startDate, new DateInterval('P1D'), (clone $endDate)->modify('+1 day'));
    $normalizedSeries = [];
    foreach ($period as $date) {
        $dateKey = $date->format('Y-m-d');
        $normalizedSeries[] = [
            'date' => $dateKey,
            'amount' => $timeseries[$dateKey] ?? 0.0
        ];
    }

    echo json_encode(['success' => true, 'data' => $normalizedSeries]);
    $conn->close();
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal Server Error']);
    exit;
}
?>
