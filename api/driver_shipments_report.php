<?php
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';

header('Content-Type: application/json; charset=utf-8');

try {
    requireLogin();
    requireRole(['admin']);

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (strtoupper($method) !== 'GET') {
        http_response_code(405);
        echo json_encode([
            'success' => false,
            'message' => 'Метод не поддерживается',
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    $rawDriverId = $_GET['driver_id'] ?? null;
    $driverId = is_numeric($rawDriverId) ? (int)$rawDriverId : 0;
    if ($driverId <= 0) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Некорректный идентификатор водителя',
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 500;
    if ($limit <= 0) {
        $limit = 500;
    } elseif ($limit > 2000) {
        $limit = 2000;
    }

    $sql = "
        SELECT
            s.id AS schedule_id,
            s.accept_date,
            s.city,
            s.warehouses,
            s.status,
            COALESCE(SUM(sh.boxes), 0) AS boxes
        FROM schedules s
        LEFT JOIN orders o ON o.schedule_id = s.id
        LEFT JOIN shipments sh ON sh.order_id = o.order_id
        WHERE s.archived = 0
          AND s.driver_id = ?
        GROUP BY
            s.id,
            s.accept_date,
            s.city,
            s.warehouses,
            s.status
        ORDER BY
            s.accept_date DESC,
            s.id DESC
        LIMIT ?
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Не удалось подготовить запрос отчётности: ' . $conn->error);
    }

    $stmt->bind_param('ii', $driverId, $limit);
    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = [
            'schedule_id' => (int)$row['schedule_id'],
            'accept_date' => $row['accept_date'],
            'city' => $row['city'],
            'warehouse' => $row['warehouses'],
            'boxes' => (int)$row['boxes'],
            'status' => $row['status'],
        ];
    }

    $stmt->close();

    echo json_encode([
        'success' => true,
        'rows' => $rows,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}

