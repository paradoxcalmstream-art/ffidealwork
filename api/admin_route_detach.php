<?php
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../driver/driver_service.php';
require_once __DIR__ . '/../driver/route_assignment.php';

header('Content-Type: application/json; charset=utf-8');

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

$transactionStarted = false;

try {
    requireLogin();
    requireRole(['admin']);

    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode([
            'success' => false,
            'message' => 'Метод не поддерживается',
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    $input = file_get_contents('php://input');
    $payload = json_decode($input, true);
    if (!is_array($payload)) {
        throw new RuntimeException('Некорректное тело запроса.');
    }

    $routeAction = driver_route_detach_normalize_route_action($payload['route_action'] ?? '');
    $routeId = (int)($payload['route_id'] ?? 0);
    $scheduleIds = array_values(array_unique(array_filter(array_map('intval', $payload['schedule_ids'] ?? []), static function ($id) {
        return $id > 0;
    })));
    if ($routeId <= 0 || empty($scheduleIds)) {
        throw new RuntimeException('Некорректные параметры рейса.');
    }

    $warehouseKeysRaw = $payload['warehouse_keys'] ?? [];
    $warehouseKeySet = [];
    if (is_array($warehouseKeysRaw)) {
        foreach ($warehouseKeysRaw as $rawKey) {
            $normalizedKey = driver_route_normalize_warehouse_key((string)$rawKey);
            if ($normalizedKey !== '') {
                $warehouseKeySet[$normalizedKey] = true;
            }
        }
    }

    $warehousesInput = $payload['warehouses'] ?? [];
    if (!is_array($warehousesInput) || empty($warehousesInput)) {
        throw new RuntimeException('Не выбраны склады для отделения.');
    }

    $warehouseEntries = [];
    foreach ($warehousesInput as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $rawKey = isset($entry['key']) ? (string)$entry['key'] : (isset($entry['warehouse']) ? (string)$entry['warehouse'] : '');
        $key = driver_route_normalize_warehouse_key($rawKey);
        if ($key === '') {
            continue;
        }
        if (!empty($warehouseKeySet) && !isset($warehouseKeySet[$key])) {
            continue;
        }
        $name = isset($entry['name']) ? trim((string)$entry['name']) : '';
        if ($name === '' && isset($entry['warehouse'])) {
            $name = trim((string)$entry['warehouse']);
        }
        $scheduleIdsRaw = isset($entry['schedule_ids']) ? $entry['schedule_ids'] : [];
        if (!is_array($scheduleIdsRaw)) {
            $scheduleIdsRaw = [];
        }
        $entryScheduleIds = array_values(array_unique(array_filter(array_map('intval', $scheduleIdsRaw), static function ($id) {
            return $id > 0;
        })));
        $warehouseEntries[$key] = [
            'key' => $key,
            'name' => $name !== '' ? $name : null,
            'schedule_ids' => $entryScheduleIds,
        ];
    }

    if (empty($warehouseEntries)) {
        throw new RuntimeException('Не выбраны склады для отделения.');
    }

    $scheduleSet = array_flip($scheduleIds);
    $scheduleSelections = [];
    foreach ($warehouseEntries as $entry) {
        $entrySchedules = !empty($entry['schedule_ids']) ? $entry['schedule_ids'] : $scheduleIds;
        foreach ($entrySchedules as $scheduleId) {
            if (!isset($scheduleSet[$scheduleId])) {
                continue;
            }
            if (!isset($scheduleSelections[$scheduleId])) {
                $scheduleSelections[$scheduleId] = [];
            }
            $scheduleSelections[$scheduleId][$entry['key']] = $entry;
        }
    }

    if (empty($scheduleSelections)) {
        throw new RuntimeException('Не найдены отправления для отделения.');
    }

    $scheduleIdsForQuery = array_keys($scheduleSelections);
    sort($scheduleIdsForQuery, SORT_NUMERIC);

    $placeholders = implode(',', array_fill(0, count($scheduleIdsForQuery), '?'));
    $types = str_repeat('i', count($scheduleIdsForQuery));

    $conn->begin_transaction();
    $transactionStarted = true;

    $sql = 'SELECT * FROM schedules WHERE id IN (' . $placeholders . ') FOR UPDATE';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Не удалось получить данные рейсов: ' . $conn->error);
    }
    bindParams($stmt, $types, $scheduleIdsForQuery);
    $stmt->execute();
    $result = $stmt->get_result();
    $scheduleRows = [];
    while ($row = $result->fetch_assoc()) {
        $scheduleId = (int)($row['id'] ?? 0);
        if ($scheduleId > 0) {
            $scheduleRows[$scheduleId] = $row;
        }
    }
    if ($result instanceof mysqli_result) {
        $result->free();
    }
    $stmt->close();

    $scheduleSegments = driver_route_detach_fetch_segments($conn, $scheduleIdsForQuery);

    $createdScheduleIds = [];
    $processedSchedules = [];
    $affectedRouteIds = [];
    $orderSyncScheduleIds = [];

    foreach ($scheduleIdsForQuery as $scheduleId) {
        if (!isset($scheduleRows[$scheduleId])) {
            throw new RuntimeException('Отправление #' . $scheduleId . ' не найдено.');
        }
        $row = $scheduleRows[$scheduleId];
        $sourceSegment = $scheduleSegments[$scheduleId] ?? null;
        $selectedEntries = $scheduleSelections[$scheduleId];
        if (empty($selectedEntries)) {
            continue;
        }

        $orderSyncScheduleIds[$scheduleId] = true;

        $existingWarehouses = driver_route_extract_warehouses($row['warehouses'] ?? '');
        if (empty($existingWarehouses)) {
            throw new RuntimeException('Для отправления #' . $scheduleId . ' не указаны склады.');
        }

        $selectedNames = [];
        $remainingNames = [];
        foreach ($existingWarehouses as $warehouseName) {
            $key = driver_route_normalize_warehouse_key($warehouseName);
            if ($key !== '' && isset($selectedEntries[$key])) {
                $selectedNames[$key] = $warehouseName;
            } else {
                $remainingNames[] = $warehouseName;
            }
        }

        foreach ($selectedEntries as $key => $entry) {
            if (!isset($selectedNames[$key])) {
                $displayName = $entry['name'] ?? $key;
                throw new RuntimeException('Склад "' . $displayName . '" не относится к отправлению #' . $scheduleId . '.');
            }
        }

        if (empty($selectedNames)) {
            continue;
        }

        $processedSchedules[] = $scheduleId;
        $createResult = driver_route_detach_create_schedule($conn, $row, array_values($selectedNames), [
            'route_action' => $routeAction,
            'source_segment' => $sourceSegment,
        ]);
        $newScheduleId = $createResult['schedule_id'];
        $createdScheduleIds[] = $newScheduleId;
        $orderSyncScheduleIds[$newScheduleId] = true;
        driver_route_detach_move_pallets($conn, $scheduleId, $newScheduleId, array_values($selectedNames));
        driver_route_detach_copy_boxes($conn, $scheduleId, $newScheduleId);
        driver_route_detach_update_original($conn, $scheduleId, $remainingNames, [
            'source_segment' => $sourceSegment,
        ]);

        $sourceRouteId = isset($row['route_id']) ? (int)$row['route_id'] : 0;
        if ($sourceRouteId > 0) {
            $affectedRouteIds[$sourceRouteId] = true;
        }
        if (!empty($createResult['route_id'])) {
            $affectedRouteIds[(int)$createResult['route_id']] = true;
        }
    }

    if (empty($processedSchedules)) {
        throw new RuntimeException('Не удалось отделить выбранные склады.');
    }

    if (!empty($orderSyncScheduleIds)) {
        driver_route_assignment_sync_order_routes($conn, array_keys($orderSyncScheduleIds));
    }

    foreach (array_keys($affectedRouteIds) as $affectedRouteId) {
        driver_route_detach_refresh_route($conn, (int)$affectedRouteId);
    }

    $conn->commit();
    $transactionStarted = false;

    echo json_encode([
        'success' => true,
        'route_id' => $routeId,
        'processed_schedule_ids' => array_values($processedSchedules),
        'created_schedule_ids' => array_values($createdScheduleIds),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    if ($transactionStarted && isset($conn) && $conn instanceof mysqli) {
        $conn->rollback();
    }
    $statusCode = $exception instanceof RuntimeException ? 400 : 500;
    http_response_code($statusCode);
    echo json_encode([
        'success' => false,
        'message' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}

function driver_route_detach_create_schedule(mysqli $conn, array $sourceRow, array $warehouses, array $options = []): array
{
    $normalizedWarehouses = array_values(array_filter(array_map(static function ($name) {
        return trim((string)$name);
    }, $warehouses), static function ($name) {
        return $name !== '';
    }));

    $context = driver_route_detach_prepare_route_context($conn, $sourceRow, $normalizedWarehouses, $options);

    $warehousesStr = implode(',', $normalizedWarehouses);

    $sql = 'INSERT INTO schedules (
            city, accept_date, accept_time, delivery_date, warehouses,
            timeslot, status, marketplace, car_number, driver_name,
            driver_phone, car_brand, acceptance_end
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Не удалось создать новый рейс: ' . $conn->error);
    }

    $city = (string)($sourceRow['city'] ?? '');
    $acceptDate = (string)($sourceRow['accept_date'] ?? '');
    $acceptTime = isset($sourceRow['accept_time']) ? (string)$sourceRow['accept_time'] : null;
    $deliveryDate = (string)($sourceRow['delivery_date'] ?? '');
    $timeslot = isset($sourceRow['timeslot']) ? (string)$sourceRow['timeslot'] : null;
    $status = (string)($sourceRow['status'] ?? '');
    $marketplace = isset($sourceRow['marketplace']) ? (string)$sourceRow['marketplace'] : null;
    $carNumber = null;
    $driverName = null;
    $driverPhone = null;
    $carBrand = null;
    $acceptanceEnd = isset($sourceRow['acceptance_end']) ? (string)$sourceRow['acceptance_end'] : null;

    $stmt->bind_param(
        'sssssssssssss',
        $city,
        $acceptDate,
        $acceptTime,
        $deliveryDate,
        $warehousesStr,
        $timeslot,
        $status,
        $marketplace,
        $carNumber,
        $driverName,
        $driverPhone,
        $carBrand,
        $acceptanceEnd
    );

    $stmt->execute();
    $newId = (int)$stmt->insert_id;
    $stmt->close();

    $updateSql = 'UPDATE schedules SET unloading_gate = NULL, driver_comment = NULL, driver_message_at = NULL, archived = 0 WHERE id = ?';
    $updateStmt = $conn->prepare($updateSql);
    if (!$updateStmt) {
        throw new RuntimeException('Не удалось обновить параметры нового рейса: ' . $conn->error);
    }
    $updateStmt->bind_param('i', $newId);
    $updateStmt->execute();
    $updateStmt->close();

    if (!empty($context['route_id'])) {
        $routeId = (int)$context['route_id'];
        driver_route_detach_assign_schedule_route($conn, $newId, $routeId);
        driver_route_detach_sync_segment($conn, $routeId, $newId, $context);
    }

    return [
        'schedule_id' => $newId,
        'route_id' => $context['route_id'] ?? null,
    ];
}

function driver_route_detach_update_original(mysqli $conn, int $scheduleId, array $remainingWarehouses, array $options = []): void
{
    $normalized = array_values(array_filter(array_map(static function ($name) {
        return trim((string)$name);
    }, $remainingWarehouses), static function ($name) {
        return $name !== '';
    }));

    if (!empty($normalized)) {
        $warehousesStr = implode(',', $normalized);
        $stmt = $conn->prepare('UPDATE schedules SET warehouses = ? WHERE id = ?');
        if (!$stmt) {
            throw new RuntimeException('Не удалось обновить исходный рейс: ' . $conn->error);
        }
        $stmt->bind_param('si', $warehousesStr, $scheduleId);
        $stmt->execute();
        $stmt->close();
        driver_route_detach_touch_segment($conn, $scheduleId);
        return;
    }

    $empty = '';
    $stmt = $conn->prepare('UPDATE schedules SET warehouses = ?, archived = 1 WHERE id = ?');
    if (!$stmt) {
        throw new RuntimeException('Не удалось обновить исходный рейс: ' . $conn->error);
    }
    $stmt->bind_param('si', $empty, $scheduleId);
    $stmt->execute();
    $stmt->close();
    driver_route_detach_mark_segment_cancelled($conn, $scheduleId);
}

function driver_route_detach_move_pallets(mysqli $conn, int $sourceScheduleId, int $targetScheduleId, array $warehouses): void
{
    if (empty($warehouses)) {
        return;
    }
    $stmt = $conn->prepare('UPDATE driver_route_pallets SET schedule_id = ? WHERE schedule_id = ? AND warehouse = ?');
    if (!$stmt) {
        throw new RuntimeException('Не удалось перенести данные о паллетах: ' . $conn->error);
    }
    $targetId = $targetScheduleId;
    $sourceId = $sourceScheduleId;
    $warehouseName = '';
    $stmt->bind_param('iis', $targetId, $sourceId, $warehouseName);
    foreach ($warehouses as $name) {
        $warehouseName = trim((string)$name);
        if ($warehouseName === '') {
            continue;
        }
        $stmt->execute();
    }
    $stmt->close();
}

function driver_route_detach_copy_boxes(mysqli $conn, int $sourceScheduleId, int $targetScheduleId): void
{
    $stmt = $conn->prepare('SELECT boxes_per_pallet FROM driver_route_pallet_settings WHERE schedule_id = ? LIMIT 1');
    if (!$stmt) {
        throw new RuntimeException('Не удалось получить коэффициент паллет: ' . $conn->error);
    }
    $stmt->bind_param('i', $sourceScheduleId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    if ($result instanceof mysqli_result) {
        $result->free();
    }
    $stmt->close();

    if (!$row || $row['boxes_per_pallet'] === null || $row['boxes_per_pallet'] === '') {
        return;
    }

    $value = (float)$row['boxes_per_pallet'];
    $insertSql = 'INSERT INTO driver_route_pallet_settings (schedule_id, boxes_per_pallet, updated_by, updated_at) VALUES (?, ?, NULL, NOW()) '
        . 'ON DUPLICATE KEY UPDATE boxes_per_pallet = VALUES(boxes_per_pallet), updated_at = NOW()';
    $insertStmt = $conn->prepare($insertSql);
    if (!$insertStmt) {
        throw new RuntimeException('Не удалось сохранить коэффициент паллет: ' . $conn->error);
    }
    $insertStmt->bind_param('id', $targetScheduleId, $value);
    $insertStmt->execute();
    $insertStmt->close();
}

function driver_route_detach_assign_schedule_route(mysqli $conn, int $scheduleId, int $routeId): void
{
    $stmt = $conn->prepare('UPDATE schedules SET route_id = ? WHERE id = ?');
    if (!$stmt) {
        throw new RuntimeException('Не удалось привязать маршрут к новому рейсу: ' . $conn->error);
    }
    $stmt->bind_param('ii', $routeId, $scheduleId);
    $stmt->execute();
    $stmt->close();
}

function driver_route_detach_sync_segment(mysqli $conn, int $routeId, int $scheduleId, array $context): void
{
    if ($routeId <= 0 || $scheduleId <= 0) {
        return;
    }

    $offsetDays = (int)($context['offset_days'] ?? 0);
    $plannedDate = isset($context['planned_date']) ? trim((string)$context['planned_date']) : '';
    if ($plannedDate === '' || stripos($plannedDate, '0000-00-00') === 0) {
        $plannedDate = '';
    }
    $position = isset($context['position']) ? (int)$context['position'] : null;
    if ($position === null || $position <= 0) {
        $position = driver_route_detach_next_position($conn, $routeId);
    }
    $status = isset($context['status']) ? trim((string)$context['status']) : '';
    if ($status === '') {
        $status = 'pending';
    }

    $sql = 'INSERT INTO route_segments (route_id, schedule_id, offset_days, planned_date, position, status) '
        . 'VALUES (?, ?, ?, NULLIF(?, \'\'), ?, ?) '
        . 'ON DUPLICATE KEY UPDATE route_id = VALUES(route_id), offset_days = VALUES(offset_days), '
        . 'planned_date = VALUES(planned_date), position = VALUES(position), status = VALUES(status), '
        . 'updated_at = CURRENT_TIMESTAMP';

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Не удалось сохранить сегмент маршрута: ' . $conn->error);
    }

    $plannedParam = $plannedDate;
    $stmt->bind_param('iiisis', $routeId, $scheduleId, $offsetDays, $plannedParam, $position, $status);
    $stmt->execute();
    $stmt->close();
}

function driver_route_detach_prepare_route_context(mysqli $conn, array $sourceRow, array $warehouses, array $options = []): array
{
    $routeAction = driver_route_detach_normalize_route_action($options['route_action'] ?? '');
    $sourceSegment = isset($options['source_segment']) && is_array($options['source_segment']) ? $options['source_segment'] : null;
    $sourceRouteId = isset($sourceRow['route_id']) ? (int)$sourceRow['route_id'] : 0;

    $segmentStatus = driver_route_detach_schedule_to_segment_status((string)($sourceRow['status'] ?? ''));
    if ($sourceSegment && isset($sourceSegment['status']) && trim((string)$sourceSegment['status']) !== '') {
        $segmentStatus = trim((string)$sourceSegment['status']);
    }

    if (empty($warehouses)) {
        return [
            'route_id' => null,
            'offset_days' => (int)($sourceSegment['offset_days'] ?? 0),
            'planned_date' => driver_route_detach_resolve_planned_date($sourceRow, $sourceSegment),
            'position' => null,
            'status' => $segmentStatus,
        ];
    }

    $routeId = null;
    $calculated = null;
    if ($routeAction === 'copy' && $sourceRouteId > 0) {
        $routeId = $sourceRouteId;
    } else {
        $calculated = driver_route_detach_calculate_route_assignment($conn, $sourceRow, $warehouses);
        if (is_array($calculated) && isset($calculated['route_id'])) {
            $routeId = (int)$calculated['route_id'];
        }
        if ($routeId === null && $sourceRouteId > 0) {
            $routeId = $sourceRouteId;
        }
    }
    if ($calculated === null) {
        $calculated = driver_route_detach_calculate_route_assignment($conn, $sourceRow, $warehouses);
    }

    $offsetDays = 0;
    if ($sourceSegment && isset($sourceSegment['offset_days'])) {
        $offsetDays = (int)$sourceSegment['offset_days'];
    } elseif ($calculated && isset($calculated['offset_days'])) {
        $offsetDays = (int)$calculated['offset_days'];
    } else {
        $metadata = logistics_hub_get_metadata_by_city($sourceRow['city'] ?? null);
        if (is_array($metadata) && isset($metadata['offset_days'])) {
            $offsetDays = (int)$metadata['offset_days'];
        }
    }

    $plannedDate = driver_route_detach_resolve_planned_date($sourceRow, $sourceSegment);
    if ($plannedDate === null && $calculated && isset($calculated['route_date'])) {
        $plannedDate = $calculated['route_date'] . ' 00:00:00';
    }

    $position = null;
    if ($routeId !== null) {
        if ($routeAction === 'copy' && $sourceSegment && isset($sourceSegment['position']) && $sourceSegment['position'] !== null) {
            $position = (int)$sourceSegment['position'];
        }
        if ($position === null || $position <= 0) {
            $position = driver_route_detach_next_position($conn, $routeId);
        }
    }

    return [
        'route_id' => $routeId,
        'offset_days' => $offsetDays,
        'planned_date' => $plannedDate,
        'position' => $position,
        'status' => $segmentStatus,
    ];
}

function driver_route_detach_normalize_route_action($value): string
{
    if (is_string($value)) {
        $normalized = mb_strtolower(trim($value), 'UTF-8');
        if (in_array($normalized, ['new', 'new_route', 'create', 'fresh'], true)) {
            return 'new';
        }
        if (in_array($normalized, ['copy', 'keep', 'reuse', 'current'], true)) {
            return 'copy';
        }
    }
    return 'copy';
}

function driver_route_detach_resolve_city_id(mysqli $conn, array $sourceRow): int
{
    if (isset($sourceRow['city_id'])) {
        $cityId = (int)$sourceRow['city_id'];
        if ($cityId > 0) {
            return $cityId;
        }
    }

    $cityName = isset($sourceRow['city']) ? trim((string)$sourceRow['city']) : '';
    if ($cityName === '') {
        return 0;
    }

    static $cache = [];
    if (isset($cache[$cityName])) {
        return $cache[$cityName];
    }

    $stmt = $conn->prepare('SELECT id FROM cities WHERE name = ? LIMIT 1');
    if (!$stmt) {
        $cache[$cityName] = 0;
        return 0;
    }

    $stmt->bind_param('s', $cityName);
    if (!$stmt->execute()) {
        $stmt->close();
        $cache[$cityName] = 0;
        return 0;
    }

    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : false;
    if ($result instanceof mysqli_result) {
        $result->free();
    }
    $stmt->close();

    $resolvedId = is_array($row) ? (int)($row['id'] ?? 0) : 0;
    $cache[$cityName] = $resolvedId;

    return $resolvedId;
}

function driver_route_detach_calculate_route_assignment(mysqli $conn, array $sourceRow, array $warehouses): ?array
{
    if (empty($warehouses)) {
        return null;
    }
    $cityId = driver_route_detach_resolve_city_id($conn, $sourceRow);
    if ($cityId <= 0) {
        return null;
    }
    $acceptDate = driver_route_detach_resolve_accept_date($sourceRow);
    if ($acceptDate === null) {
        return null;
    }
    $result = driver_route_assignment_calculate($conn, $cityId, $acceptDate, $warehouses);
    return is_array($result) ? $result : null;
}

function driver_route_detach_resolve_accept_date(array $sourceRow): ?string
{
    $candidates = [
        $sourceRow['accept_date'] ?? null,
        $sourceRow['delivery_date'] ?? null,
    ];

    foreach ($candidates as $value) {
        $date = driver_route_detach_parse_datetime($value);
        if ($date instanceof DateTimeImmutable) {
            return $date->format('Y-m-d');
        }
    }

    return null;
}

function driver_route_detach_parse_datetime($value): ?DateTimeImmutable
{
    if ($value === null) {
        return null;
    }
    $text = trim((string)$value);
    if ($text === '' || stripos($text, '0000-00-00') === 0) {
        return null;
    }

    try {
        return new DateTimeImmutable($text);
    } catch (Throwable $exception) {
        return null;
    }
}

function driver_route_detach_resolve_planned_date(array $sourceRow, ?array $sourceSegment): ?string
{
    if ($sourceSegment) {
        $planned = isset($sourceSegment['planned_date']) ? trim((string)$sourceSegment['planned_date']) : '';
        if ($planned !== '' && stripos($planned, '0000-00-00') !== 0) {
            return $planned;
        }
    }

    $delivery = driver_route_detach_parse_datetime($sourceRow['delivery_date'] ?? null);
    if ($delivery instanceof DateTimeImmutable) {
        return $delivery->format('Y-m-d H:i:s');
    }

    $accept = driver_route_detach_parse_datetime($sourceRow['accept_date'] ?? null);
    if ($accept instanceof DateTimeImmutable) {
        return $accept->format('Y-m-d H:i:s');
    }

    return null;
}

function driver_route_detach_next_position(mysqli $conn, int $routeId): int
{
    if ($routeId <= 0) {
        return 1;
    }

    $stmt = $conn->prepare('SELECT COALESCE(MAX(position), 0) + 1 AS next_position FROM route_segments WHERE route_id = ?');
    if (!$stmt) {
        return 1;
    }

    $stmt->bind_param('i', $routeId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    if ($result instanceof mysqli_result) {
        $result->free();
    }
    $stmt->close();

    $value = isset($row['next_position']) ? (int)$row['next_position'] : 1;
    if ($value <= 0) {
        return 1;
    }
    return $value;
}

function driver_route_detach_fetch_segments(mysqli $conn, array $scheduleIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id) {
        return $id > 0;
    })));

    if (empty($ids)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));
    $sql = 'SELECT schedule_id, route_id, offset_days, planned_date, position, status '
        . 'FROM route_segments WHERE schedule_id IN (' . $placeholders . ') FOR UPDATE';

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }

    bindParams($stmt, $types, $ids);
    $stmt->execute();
    $result = $stmt->get_result();
    $map = [];
    while ($row = $result->fetch_assoc()) {
        $scheduleId = isset($row['schedule_id']) ? (int)$row['schedule_id'] : 0;
        if ($scheduleId <= 0) {
            continue;
        }
        $map[$scheduleId] = $row;
    }
    if ($result instanceof mysqli_result) {
        $result->free();
    }
    $stmt->close();

    return $map;
}

function driver_route_detach_touch_segment(mysqli $conn, int $scheduleId): void
{
    $stmt = $conn->prepare('UPDATE route_segments SET updated_at = CURRENT_TIMESTAMP WHERE schedule_id = ?');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('i', $scheduleId);
    $stmt->execute();
    $stmt->close();
}

function driver_route_detach_mark_segment_cancelled(mysqli $conn, int $scheduleId): void
{
    $stmt = $conn->prepare('UPDATE route_segments SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE schedule_id = ?');
    if (!$stmt) {
        return;
    }
    $status = 'cancelled';
    $stmt->bind_param('si', $status, $scheduleId);
    $stmt->execute();
    $stmt->close();
}

function driver_route_detach_refresh_route(mysqli $conn, int $routeId): void
{
    if ($routeId <= 0) {
        return;
    }

    $stmt = $conn->prepare('SELECT status FROM route_segments WHERE route_id = ?');
    if (!$stmt) {
        return;
    }

    $stmt->bind_param('i', $routeId);
    $stmt->execute();
    $result = $stmt->get_result();
    $statuses = [];
    while ($row = $result->fetch_assoc()) {
        $status = trim((string)($row['status'] ?? ''));
        if ($status !== '') {
            $statuses[] = $status;
        }
    }
    if ($result instanceof mysqli_result) {
        $result->free();
    }
    $stmt->close();

    $total = count($statuses);
    $routeStatus = driver_route_detach_aggregate_route_status($statuses);

    $updateStmt = $conn->prepare('UPDATE routes SET total_schedules = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    if (!$updateStmt) {
        return;
    }
    $updateStmt->bind_param('isi', $total, $routeStatus, $routeId);
    $updateStmt->execute();
    $updateStmt->close();
}

function driver_route_detach_aggregate_route_status(array $segmentStatuses): string
{
    if (empty($segmentStatuses)) {
        return 'planned';
    }

    $normalized = [];
    foreach ($segmentStatuses as $status) {
        $value = trim((string)$status);
        if ($value !== '') {
            $normalized[$value] = $value;
        }
    }

    if (empty($normalized)) {
        return 'planned';
    }

    $unique = array_values($normalized);

    if (in_array('in_progress', $unique, true)) {
        return 'in_progress';
    }

    if (in_array('pending', $unique, true)) {
        return 'planned';
    }

    if (count($unique) === 1 && $unique[0] === 'cancelled') {
        return 'cancelled';
    }

    if (count($unique) === 1 && $unique[0] === 'completed') {
        return 'completed';
    }

    if (in_array('completed', $unique, true) && in_array('cancelled', $unique, true)) {
        return 'in_progress';
    }

    return 'planned';
}

function driver_route_detach_schedule_to_segment_status(string $status): string
{
    $normalized = mb_strtolower(trim($status), 'UTF-8');
    if ($normalized === '') {
        return 'pending';
    }

    switch ($normalized) {
        case 'в пути':
        case 'на выгрузке':
            return 'in_progress';
        case 'товар отправлен':
        case 'завершено':
            return 'completed';
        case 'отменено':
        case 'отменён':
        case 'отменен':
            return 'cancelled';
        default:
            return 'pending';
    }
}
