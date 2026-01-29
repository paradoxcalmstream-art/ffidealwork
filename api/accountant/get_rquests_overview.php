<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

if (!function_exists('bindParams')) {
    function bindParams(mysqli_stmt $stmt, string $types, array $params): void
    {
        if ($types === '' || empty($params)) {
            return;
        }

        $refs = [];
        foreach ($params as $i => $value) {
            $refs[$i] = &$params[$i];
        }

        $stmt->bind_param($types, ...$refs);
    }
}

function fetchCount(mysqli $conn, string $sql, string $types = '', array $params = []): int
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Ошибка подготовки запроса: ' . $conn->error);
    }

    if (!empty($params)) {
        bindParams($stmt, $types, $params);
    }

    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Ошибка выполнения запроса: ' . $stmt->error);
    }

    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$row) {
        return 0;
    }

    $value = array_values($row)[0] ?? 0;
    return (int) $value;
}

function buildRange(DateTimeImmutable $start, DateTimeImmutable $end): array
{
    return [
        $start->format('Y-m-d H:i:s'),
        $end->format('Y-m-d H:i:s'),
    ];
}

try {
    requireRole(['accountant', 'admin', 'manager']);
    header('Content-Type: application/json; charset=UTF-8');

    require_once __DIR__ . '/../../db_connection.php';

    $todayStart = (new DateTimeImmutable('today'))->setTime(0, 0, 0);
    $todayEnd = $todayStart->setTime(23, 59, 59);

    $yesterdayStart = $todayStart->modify('-1 day')->setTime(0, 0, 0);
    $yesterdayEnd = $yesterdayStart->setTime(23, 59, 59);

    $weekStart = $todayStart->modify('-6 days')->setTime(0, 0, 0);
    $weekEnd = $todayEnd;
    $previousWeekStart = $weekStart->modify('-7 days')->setTime(0, 0, 0);
    $previousWeekEnd = $weekStart->modify('-1 day')->setTime(23, 59, 59);

    $currentMonthStart = (new DateTimeImmutable('first day of this month'))->setTime(0, 0, 0);
    $currentMonthEnd = $currentMonthStart->modify('last day of this month')->setTime(23, 59, 59);
    $previousMonthStart = $currentMonthStart->modify('-1 month')->setTime(0, 0, 0);
    $previousMonthEnd = $previousMonthStart->modify('last day of this month')->setTime(23, 59, 59);

    $activeWindowDays = 7;
    $activePeriodStart = $todayStart->modify('-' . ($activeWindowDays - 1) . ' days')->setTime(0, 0, 0);
    $activePeriodEnd = $todayEnd;
    $activePrevStart = $activePeriodStart->modify('-' . $activeWindowDays . ' days')->setTime(0, 0, 0);
    $activePrevEnd = $activePeriodStart->modify('-1 day')->setTime(23, 59, 59);

    $requestsSql = 'SELECT COUNT(*) AS cnt FROM pickups WHERE requested_at BETWEEN ? AND ?';
    $requestsToday = fetchCount($conn, $requestsSql, 'ss', buildRange($todayStart, $todayEnd));
    $requestsYesterday = fetchCount($conn, $requestsSql, 'ss', buildRange($yesterdayStart, $yesterdayEnd));
    $requestsWeek = fetchCount($conn, $requestsSql, 'ss', buildRange($weekStart, $weekEnd));
    $requestsPrevWeek = fetchCount($conn, $requestsSql, 'ss', buildRange($previousWeekStart, $previousWeekEnd));
    $requestsMonth = fetchCount($conn, $requestsSql, 'ss', buildRange($currentMonthStart, $currentMonthEnd));
    $requestsPrevMonth = fetchCount($conn, $requestsSql, 'ss', buildRange($previousMonthStart, $previousMonthEnd));

    $ordersSql = 'SELECT COUNT(*) AS cnt FROM orders WHERE order_date BETWEEN ? AND ?';
    $ordersMonth = fetchCount($conn, $ordersSql, 'ss', buildRange($currentMonthStart, $currentMonthEnd));
    $ordersPrevMonth = fetchCount($conn, $ordersSql, 'ss', buildRange($previousMonthStart, $previousMonthEnd));

    $activeSql = 'SELECT COUNT(DISTINCT user_id) AS cnt FROM orders WHERE order_date BETWEEN ? AND ?';
    $activeClients = fetchCount($conn, $activeSql, 'ss', buildRange($activePeriodStart, $activePeriodEnd));
    $activeClientsPrev = fetchCount($conn, $activeSql, 'ss', buildRange($activePrevStart, $activePrevEnd));

    $conversionCurrent = $requestsMonth > 0 ? ($ordersMonth / $requestsMonth) * 100 : 0.0;
    $conversionPrevious = $requestsPrevMonth > 0 ? ($ordersPrevMonth / $requestsPrevMonth) * 100 : 0.0;

    $data = [
        'requests' => [
            'today' => [
                'current' => $requestsToday,
                'previous' => $requestsYesterday,
            ],
            'week' => [
                'current' => $requestsWeek,
                'previous' => $requestsPrevWeek,
            ],
            'month' => [
                'current' => $requestsMonth,
                'previous' => $requestsPrevMonth,
            ],
        ],
        'conversion' => [
            'current_rate' => $conversionCurrent,
            'previous_rate' => $conversionPrevious,
            'current' => [
                'requests' => $requestsMonth,
                'orders' => $ordersMonth,
            ],
            'previous' => [
                'requests' => $requestsPrevMonth,
                'orders' => $ordersPrevMonth,
            ],
            'period' => [
                'current_start' => $currentMonthStart->format('Y-m-d'),
                'current_end' => $currentMonthEnd->format('Y-m-d'),
                'previous_start' => $previousMonthStart->format('Y-m-d'),
                'previous_end' => $previousMonthEnd->format('Y-m-d'),
            ],
        ],
        'active_clients' => [
            'current' => $activeClients,
            'previous' => $activeClientsPrev,
            'window_days' => $activeWindowDays,
            'period_start' => $activePeriodStart->format('Y-m-d'),
            'period_end' => $activePeriodEnd->format('Y-m-d'),
            'previous_period_start' => $activePrevStart->format('Y-m-d'),
            'previous_period_end' => $activePrevEnd->format('Y-m-d'),
        ],
    ];

    echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
} catch (Throwable $e) {
    error_log('get_requests_overview error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось получить статистику заявок']);
    exit;
}
