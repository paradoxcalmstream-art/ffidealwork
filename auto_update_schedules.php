<?php
// auto_update_schedules.php
// Автоматическая смена статуса расписания + уведомления клиентам

require_once 'db_connection.php';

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

date_default_timezone_set('Europe/Moscow');
$currentDate = date('Y-m-d');
$currentTime = date('H:i:s');

function logSkippedSchedules(array $skipped): void
{
    if (empty($skipped)) {
        return;
    }

    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir) || !is_writable($logDir)) {
        return;
    }

    $timestamp = date('Y-m-d H:i:s');
    $logLines = [];
    foreach ($skipped as $item) {
        $id = $item['id'] ?? 0;
        $name = trim((string)($item['driver_name'] ?? ''));
        $phone = trim((string)($item['driver_phone'] ?? ''));
        $active = (int)($item['active_assignments'] ?? 0);

        $reasons = [];
        if ($name !== '') {
            $reasons[] = 'driver_name';
        }
        if ($phone !== '') {
            $reasons[] = 'driver_phone';
        }
        if ($active > 0) {
            $reasons[] = 'driver_route_sequence=' . $active;
        }
        if (empty($reasons)) {
            $reasons[] = 'unknown';
        }

        $driverInfo = trim($name . ' ' . $phone);
        if ($driverInfo === '') {
            $driverInfo = 'нет данных';
        }

        $logLines[] = sprintf(
            '[%s] Пропущен рейс #%d (водитель: %s). Причины: %s',
            $timestamp,
            $id,
            $driverInfo,
            implode(', ', $reasons)
        );
    }

    if (!empty($logLines)) {
        file_put_contents($logDir . '/auto_update_schedules.log', implode(PHP_EOL, $logLines) . PHP_EOL, FILE_APPEND);
    }
}

// Шаг 1: Получаем ID расписаний, которые нужно обновить
$scheduleIds = [];

// Дополнительно собираем данные о расписаниях, пропущенных из-за назначенных водителей
$skippedSchedules = [];
$skipStmt = $conn->prepare("
    SELECT s.id,
           s.driver_name,
           s.driver_phone,
           SUM(CASE WHEN drs.schedule_id IS NOT NULL AND (drs.sequence IS NULL OR drs.sequence <> 'skip') THEN 1 ELSE 0 END) AS active_assignments
    FROM schedules AS s
    LEFT JOIN driver_route_sequence AS drs
           ON drs.schedule_id = s.id
    WHERE s.status = 'Ожидает отправки'
      AND s.accept_date <= ?
      AND s.accept_time <= ?
    GROUP BY s.id, s.driver_name, s.driver_phone
    HAVING COALESCE(NULLIF(TRIM(s.driver_name), ''), '') <> ''
        OR COALESCE(NULLIF(TRIM(s.driver_phone), ''), '') <> ''
        OR active_assignments > 0
");
if ($skipStmt) {
    $skipStmt->bind_param('ss', $currentDate, $currentTime);
    $skipStmt->execute();
    $skipRes = $skipStmt->get_result();
    while ($row = $skipRes->fetch_assoc()) {
        $skippedSchedules[] = [
            'id' => (int)$row['id'],
            'driver_name' => $row['driver_name'],
            'driver_phone' => $row['driver_phone'],
            'active_assignments' => (int)$row['active_assignments'],
        ];
    }
    $skipStmt->close();
}

$stmt = $conn->prepare("
    SELECT DISTINCT s.id
    FROM schedules AS s
    LEFT JOIN driver_route_sequence AS drs
           ON drs.schedule_id = s.id
          AND (drs.sequence IS NULL OR drs.sequence <> 'skip')
    WHERE s.status = 'Ожидает отправки'
      AND s.accept_date <= ?
      AND s.accept_time <= ?
      AND COALESCE(NULLIF(TRIM(s.driver_name), ''), '') = ''
      AND COALESCE(NULLIF(TRIM(s.driver_phone), ''), '') = ''
      AND drs.schedule_id IS NULL
");
$stmt->bind_param("ss", $currentDate, $currentTime);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $scheduleIds[] = intval($row['id']);
}
$stmt->close();

if (empty($scheduleIds)) {
    if (!empty($skippedSchedules)) {
        logSkippedSchedules($skippedSchedules);
    }
    echo json_encode(["success" => true, "message" => "Нет активных расписаний"]);
    exit;
}

// Шаг 2: Обновляем статусы только для отфильтрованных ID
$placeholders = implode(',', array_fill(0, count($scheduleIds), '?'));
$types = str_repeat('i', count($scheduleIds));
$updateStmt = $conn->prepare(
    "UPDATE schedules SET status = 'В пути' WHERE id IN ($placeholders)"
);
if ($updateStmt) {
    bindParams($updateStmt, $types, $scheduleIds);
    $updateStmt->execute();
    $updateStmt->close();
}

if (!empty($skippedSchedules)) {
    logSkippedSchedules($skippedSchedules);
}

// Шаг 3: Для каждого расписания — найти заказы, добавить уведомления
foreach ($scheduleIds as $sid) {
    $orders = $conn->prepare("SELECT order_id FROM orders WHERE schedule_id = ?");
    $orders->bind_param("i", $sid);
    $orders->execute();
    $res2 = $orders->get_result();
    while ($ord = $res2->fetch_assoc()) {
        $oid = intval($ord['order_id']);
        $msg = "Отправка началась. Ваш заказ в пути.";
        $insert = $conn->prepare("
            INSERT INTO order_history (order_id, status_change, changed_by)
            VALUES (?, ?, 'system')
        ");
        $insert->bind_param("is", $oid, $msg);
        $insert->execute();
        $insert->close();
    }
    $orders->close();
}

echo json_encode([
    "success" => true,
    "updated_schedules" => count($scheduleIds)
]);

$conn->close();
?>
