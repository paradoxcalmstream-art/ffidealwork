<?php
require_once __DIR__ . '/../session_init.php';
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'deliverer') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'forbidden']);
    exit;
}

require_once __DIR__ . '/../db_connection.php';

header('Content-Type: application/json; charset=utf-8');

$delivererId = (int)($_SESSION['user_id'] ?? 0);
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'active';
$cityParam = isset($_GET['city']) ? trim((string)$_GET['city']) : 'all';
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
$limit = max(1, min($limit, 100));
$lastId = isset($_GET['last_id']) ? (int)$_GET['last_id'] : 0;

$statusCondition = '';
switch ($filter) {
    case 'own':
        $statusCondition = "p.status IN ('accepted','in_transit') AND p.assigned_to = " . $delivererId;
        break;
    case 'archive':
        $statusCondition = "p.status IN ('picked_up','delivered')";
        break;
    case 'active':
    default:
        $statusCondition = "p.status = 'new' AND p.assigned_to IS NULL";
        break;
}

$conditions = [];
if ($statusCondition !== '') {
    $conditions[] = $statusCondition;
}

if ($cityParam !== 'all') {
    if ($cityParam === '') {
        $conditions[] = "(COALESCE(c.name, sc.city) = '' OR COALESCE(c.name, sc.city) IS NULL)";
    } else {
        $cityEscaped = mysqli_real_escape_string($conn, $cityParam);
        $conditions[] = "COALESCE(c.name, sc.city) = '" . $cityEscaped . "'";
    }
}

if ($lastId > 0) {
    $conditions[] = 'p.id < ' . $lastId;
}

$query = "SELECT p.id, p.order_id, p.address, p.contact_name, p.contact_phone, "
        . "p.goods_list, p.latitude, p.longitude, p.status, p.assigned_to, p.task_number, p.accepted_at, "
        . "p.requested_at, s.accept_time, sc.accept_date AS schedule_accept_date, "
        . "COALESCE(c.name, sc.city) AS pickup_city "
        . "FROM pickups p "
        . "LEFT JOIN shipments s ON s.order_id = p.order_id "
        . "LEFT JOIN orders o ON o.order_id = p.order_id "
        . "LEFT JOIN schedules sc ON sc.id = o.schedule_id "
        . "LEFT JOIN cities c ON c.id = sc.city ";

$whereClause = $conditions ? ('WHERE ' . implode(' AND ', $conditions) . ' ') : '';
$query .= $whereClause . "ORDER BY p.id DESC LIMIT " . $limit;

$result = $conn->query($query);
if (!$result) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'db_error',
        'message' => $conn->error,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$pickups = [];
while ($row = $result->fetch_assoc()) {
    $address = trim((string)($row['address'] ?? ''));
    if ($address === '') {
        $address = sprintf('%s, %s', $row['latitude'], $row['longitude']);
    }

    $pickups[] = [
        'id' => (int)$row['id'],
        'order_id' => (int)($row['order_id'] ?? 0),
        'task_number' => $row['task_number'] ?? '',
        'address' => $address,
        'contact_name' => $row['contact_name'] ?? '',
        'contact_phone' => $row['contact_phone'] ?? '',
        'goods_list' => $row['goods_list'] ?? '',
        'latitude' => $row['latitude'],
        'longitude' => $row['longitude'],
        'status' => $row['status'] ?? 'new',
        'assigned_to' => (int)($row['assigned_to'] ?? 0),
        'accepted_at' => $row['accepted_at'] ?? '',
        'requested_at' => $row['requested_at'] ?? '',
        'accept_time' => $row['accept_time'] ?? '',
        'schedule_accept_date' => $row['schedule_accept_date'] ?? '',
        'pickup_city' => $row['pickup_city'] ?? '',
    ];
}

$nextCursor = null;
if (!empty($pickups)) {
    $ids = array_column($pickups, 'id');
    $nextCursor = min($ids);
}

$response = [
    'success' => true,
    'pickups' => $pickups,
    'next_cursor' => $nextCursor,
    'has_more' => count($pickups) === $limit,
];

echo json_encode($response, JSON_UNESCAPED_UNICODE);
