<?php
require_once __DIR__ . '/../session_init.php';
session_start();

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'deliverer') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'forbidden']);
    exit;
}

require_once __DIR__ . '/../env_loader.php';

$connectionResult = createDbConnection();

if (!$connectionResult['success']) {
    http_response_code($connectionResult['http_code'] ?? 500);
    echo json_encode([
        'success' => false,
        'error' => $connectionResult['error'] ?? 'db_unavailable',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$conn = $connectionResult['conn'];

$delivererId = (int)($_SESSION['user_id'] ?? 0);
$now = date('Y-m-d H:i:s');

$periods = [
    'day' => [
        'start' => date('Y-m-d H:i:s', strtotime('-1 day', strtotime($now))),
        'end' => $now,
    ],
    'week' => [
        'start' => date('Y-m-d H:i:s', strtotime('-7 days', strtotime($now))),
        'end' => $now,
    ],
    'month' => [
        'start' => date('Y-m-d H:i:s', strtotime('-30 days', strtotime($now))),
        'end' => $now,
    ],
];

$responsePeriods = [];

foreach ($periods as $key => $range) {
    $responsePeriods[$key] = fetchStatsForPeriod($conn, $delivererId, $range['start'], $range['end']);
}

echo json_encode([
    'success' => true,
    'periods' => $responsePeriods,
], JSON_UNESCAPED_UNICODE);

function fetchStatsForPeriod(mysqli $conn, int $delivererId, string $from, string $to): array
{
    $sql = "
        SELECT
            COUNT(*) AS completed_count,
            AVG(TIMESTAMPDIFF(MINUTE, p.accepted_at, p.completed_at)) AS avg_completion_minutes,
            SUM(CASE WHEN sc.delivery_date IS NOT NULL AND p.completed_at <= sc.delivery_date THEN 1 ELSE 0 END) AS on_time_count,
            SUM(CASE WHEN sc.delivery_date IS NOT NULL THEN 1 ELSE 0 END) AS on_time_total
        FROM (
            SELECT
                id,
                order_id,
                assigned_to,
                status,
                accepted_at,
                COALESCE(delivered_at, picked_up_at) AS completed_at
            FROM pickups
            WHERE assigned_to = ?
              AND status IN ('picked_up', 'delivered')
        ) AS p
        LEFT JOIN orders o ON o.order_id = p.order_id
        LEFT JOIN schedules sc ON sc.id = o.schedule_id
        WHERE p.completed_at IS NOT NULL
          AND p.accepted_at IS NOT NULL
          AND p.completed_at >= ? AND p.completed_at <= ?
    "
    ;

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [
            'completed' => 0,
            'avg_completion_minutes' => null,
            'on_time_count' => 0,
            'on_time_total' => 0,
            'error' => 'prepare_error',
        ];
    }

    $stmt->bind_param('iss', $delivererId, $from, $to);
    if (!$stmt->execute()) {
        $stmt->close();
        return [
            'completed' => 0,
            'avg_completion_minutes' => null,
            'on_time_count' => 0,
            'on_time_total' => 0,
            'error' => 'execute_error',
        ];
    }

    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return [
        'completed' => isset($row['completed_count']) ? (int)$row['completed_count'] : 0,
        'avg_completion_minutes' => isset($row['avg_completion_minutes']) ? (float)$row['avg_completion_minutes'] : null,
        'on_time_count' => isset($row['on_time_count']) ? (int)$row['on_time_count'] : 0,
        'on_time_total' => isset($row['on_time_total']) ? (int)$row['on_time_total'] : 0,
    ];
}

function createDbConnection(): array
{
    mysqli_report(MYSQLI_REPORT_OFF);

    $host = env('DB_HOST', 'localhost');
    $username = env('DB_USER', 'u3026869_default');
    $password = env('DB_PASSWORD', '');
    $dbname = env('DB_NAME', 'u3026869_default');

    if (empty($password)) {
        error_log('SECURITY: Database password not set in .env file');

        return [
            'success' => false,
            'error' => 'db_config_missing',
            'http_code' => 500,
        ];
    }

    $conn = @new mysqli($host, $username, $password, $dbname);

    if ($conn->connect_errno) {
        error_log('DB Connection Error: ' . $conn->connect_error);

        return [
            'success' => false,
            'error' => 'db_unavailable',
            'http_code' => 503,
        ];
    }

    $conn->set_charset('utf8mb4');

    return [
        'success' => true,
        'conn' => $conn,
    ];
}

