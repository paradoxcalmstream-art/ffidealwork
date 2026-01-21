<?php
require_once __DIR__ . '/../session_init.php';
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'deliverer') {
    http_response_code(403);
    exit('forbidden');
}

session_write_close();

require_once __DIR__ . '/../db_connection.php';

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');

@set_time_limit(0);
@ini_set('output_buffering', 'off');
@ini_set('zlib.output_compression', false);
ob_implicit_flush(true);

$lastId = isset($_GET['last_id']) ? (int)$_GET['last_id'] : 0;
if (!empty($_SERVER['HTTP_LAST_EVENT_ID'])) {
    $lastId = max($lastId, (int)$_SERVER['HTTP_LAST_EVENT_ID']);
}

$pollInterval = 3;
$timeoutSeconds = 25;
$startedAt = time();

function sendHeartbeat() {
    echo ": keep-alive\n\n";
}

function sendPickupEvent(array $payload, int $eventId) {
    echo 'id: ' . $eventId . "\n";
    echo "event: new-pickups\n";
    echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
}

while ((time() - $startedAt) < $timeoutSeconds) {
    $stmt = $conn->prepare("
        SELECT p.id, p.order_id, p.address, p.contact_name, p.contact_phone,
               p.goods_list, p.latitude, p.longitude, p.task_number,
               p.requested_at, s.accept_time, sc.accept_date AS schedule_accept_date,
               COALESCE(c.name, sc.city) AS pickup_city
        FROM pickups p
        LEFT JOIN shipments s ON s.order_id = p.order_id
        LEFT JOIN orders o ON o.order_id = p.order_id
        LEFT JOIN schedules sc ON sc.id = o.schedule_id
        LEFT JOIN cities c ON c.id = sc.city
        WHERE p.status = 'new' AND (p.assigned_to IS NULL OR p.assigned_to = 0) AND p.id > ?
        ORDER BY p.id ASC
    ");
    $stmt->bind_param('i', $lastId);
    $stmt->execute();
    $res = $stmt->get_result();

    $newPickups = [];
    while ($row = $res->fetch_assoc()) {
        $pickupId = (int)$row['id'];
        $lastId = max($lastId, $pickupId);
        $newPickups[] = [
            'id' => $pickupId,
            'order_id' => (int)($row['order_id'] ?? 0),
            'task_number' => $row['task_number'] ?? '',
            'address' => $row['address'] ?? '',
            'contact_name' => $row['contact_name'] ?? '',
            'contact_phone' => $row['contact_phone'] ?? '',
            'goods_list' => $row['goods_list'] ?? '',
            'latitude' => $row['latitude'],
            'longitude' => $row['longitude'],
            'requested_at' => $row['requested_at'] ?? '',
            'accept_time' => $row['accept_time'] ?? '',
            'schedule_accept_date' => $row['schedule_accept_date'] ?? '',
            'pickup_city' => $row['pickup_city'] ?? ''
        ];
    }
    $stmt->close();

    if (!empty($newPickups)) {
        sendPickupEvent([
            'pickups' => $newPickups,
            'last_id' => $lastId,
        ], $lastId);
    } else {
        sendHeartbeat();
    }

    @ob_flush();
    flush();

    if (connection_aborted()) {
        break;
    }

    sleep($pollInterval);
}

$conn->close();
exit;
