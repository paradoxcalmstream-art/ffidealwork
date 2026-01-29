<?php
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../driver/driver_service.php';
require_once __DIR__ . '/../driver/route_assignment.php';
require_once __DIR__ . '/../driver/driver_routes_helpers.php';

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

    $cityFilter = trim((string)($_GET['city'] ?? ''));
    $dateFilter = trim((string)($_GET['date'] ?? ''));
    $driverFilterRaw = trim((string)($_GET['driver'] ?? ''));
    $hubFilter = trim((string)($_GET['hub'] ?? ''));
    $routeFilterRaw = trim((string)($_GET['route'] ?? $_GET['route_id'] ?? ''));
    $routeFilter = ctype_digit($routeFilterRaw) ? (int)$routeFilterRaw : 0;

    $driverFilterMeta = null;
    if ($driverFilterRaw !== '') {
        $decodedDriver = base64_decode($driverFilterRaw, true);
        if ($decodedDriver !== false) {
            $meta = json_decode($decodedDriver, true);
            if (is_array($meta)) {
                $driverName = trim((string)($meta['name'] ?? ''));
                $driverPhone = trim((string)($meta['phone'] ?? ''));
                if ($driverName !== '' || $driverPhone !== '') {
                    $driverFilterMeta = [
                        'name' => $driverName,
                        'phone' => $driverPhone,
                    ];
                }
            }
        }
    }

    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 200;
    if ($limit <= 0) {
        $limit = 200;
    } elseif ($limit > 1000) {
        $limit = 1000;
    }

    $routeConditions = [];
    $routeTypes = '';
    $routeParams = [];

    if ($hubFilter !== '') {
        $routeConditions[] = 'r.hub_id = ?';
        $routeTypes .= 's';
        $routeParams[] = $hubFilter;
    }

    if ($routeFilter > 0) {
        $routeConditions[] = 'r.id = ?';
        $routeTypes .= 'i';
        $routeParams[] = $routeFilter;
    }

    if ($dateFilter !== '') {
        $routeConditions[] = 'r.departure_date = ?';
        $routeTypes .= 's';
        $routeParams[] = $dateFilter;
    }

    if ($cityFilter !== '') {
        $cityValues = resolveCityFilterValues($conn, $cityFilter);
        if (!empty($cityValues)) {
            $cityPlaceholders = implode(',', array_fill(0, count($cityValues), '?'));
            $cityFilterSql = sprintf(
                "EXISTS (\n" .
                "    SELECT 1\n" .
                "    FROM route_segments seg\n" .
                "    INNER JOIN schedules s ON s.id = seg.schedule_id\n" .
                "    WHERE seg.route_id = r.id AND s.city IN (%s)\n" .
                ")",
                $cityPlaceholders
            );
            $routeConditions[] = $cityFilterSql;
            $routeTypes .= str_repeat('s', count($cityValues));
            foreach ($cityValues as $value) {
                $routeParams[] = $value;
            }
        }
    }

    if ($driverFilterMeta !== null) {
        $driverConditions = [];
        $driverTypes = '';
        $driverParams = [];

        if ($driverFilterMeta['phone'] !== '') {
            $normalizedPhone = driver_normalize_phone($driverFilterMeta['phone']);
            $driverConditions[] = 'TRIM(s.driver_phone) = ?';
            $driverTypes .= 's';
            $driverParams[] = $normalizedPhone !== '' ? $normalizedPhone : $driverFilterMeta['phone'];
        }

        if ($driverFilterMeta['name'] !== '') {
            $driverConditions[] = 'TRIM(s.driver_name) = ?';
            $driverTypes .= 's';
            $driverParams[] = $driverFilterMeta['name'];
        }

        if (!empty($driverConditions)) {
            $driverConditionsSql = implode(' OR ', $driverConditions);
            $driverFilterSql = "EXISTS (\n" .
                "    SELECT 1\n" .
                "    FROM route_segments seg\n" .
                "    INNER JOIN schedules s ON s.id = seg.schedule_id\n" .
                "    WHERE seg.route_id = r.id AND (%s)\n" .
                ")";
            $routeConditions[] = sprintf($driverFilterSql, $driverConditionsSql);
            $routeTypes .= $driverTypes;
            foreach ($driverParams as $param) {
                $routeParams[] = $param;
            }
        }
    } elseif ($driverFilterRaw !== '') {
        $routeConditions[] = 'EXISTS (
            SELECT 1
            FROM route_segments seg
            INNER JOIN schedules s ON s.id = seg.schedule_id
            WHERE seg.route_id = r.id AND (s.driver_name LIKE ? OR s.driver_phone LIKE ?)
        )';
        $routeTypes .= 'ss';
        $routeParams[] = '%' . $driverFilterRaw . '%';
        $routeParams[] = '%' . $driverFilterRaw . '%';
    }

    $routeParams[] = $limit;
    $routeTypes .= 'i';

    $requiredTables = ['routes', 'route_segments'];
    $missingTables = [];
    foreach ($requiredTables as $requiredTable) {
        if (!driver_routes_table_exists($conn, $requiredTable)) {
            $missingTables[] = $requiredTable;
        }
    }

    if (!empty($missingTables)) {
        error_log(
            'driver_routes.php предупреждение: отсутствуют таблицы — ' .
            implode(', ', $missingTables)
        );

        echo json_encode([
            'success' => true,
            'routes' => [],
            'message' => 'Не найдены таблицы маршрутов (' . implode(', ', $missingTables) . '). '
                . 'Обратитесь к администратору для проверки структуры базы данных.',
        ], JSON_UNESCAPED_UNICODE);

        return;
    }

    driver_route_assignment_group_pending($conn);

    $routeSql = 'SELECT r.id FROM routes r';
    if (!empty($routeConditions)) {
        $routeSql .= ' WHERE ' . implode(' AND ', $routeConditions);
    }
    $routeSql .= ' ORDER BY r.departure_date DESC, r.id DESC LIMIT ?';

    $stmt = $conn->prepare($routeSql);
    if (!$stmt) {
        throw new RuntimeException('Не удалось подготовить запрос маршрутов: ' . $conn->error);
    }
    bindParams($stmt, $routeTypes, $routeParams);
    $stmt->execute();
    $result = $stmt->get_result();
    $routeIds = [];
    while ($row = $result->fetch_assoc()) {
        $id = (int)($row['id'] ?? 0);
        if ($id > 0) {
            $routeIds[] = $id;
        }
    }
    $stmt->close();

    if (empty($routeIds)) {
        echo json_encode([
            'success' => true,
            'routes' => [],
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    $placeholders = implode(',', array_fill(0, count($routeIds), '?'));
    $idTypes = str_repeat('i', count($routeIds));

    $hasTotalSchedulesColumn = driver_routes_column_exists($conn, 'routes', 'total_schedules');
    $totalSchedulesExpression = '(SELECT COUNT(*) FROM route_segments seg WHERE seg.route_id = r.id)';
    if ($hasTotalSchedulesColumn) {
        $totalSchedulesExpression = 'COALESCE(r.total_schedules, ' . $totalSchedulesExpression . ')';
    }

    $metaSql = 'SELECT r.id, r.hub_id, r.departure_date, r.status, r.warehouse_label, '
        . $totalSchedulesExpression . ' AS total_schedules, r.driver_id '
        . 'FROM routes r WHERE r.id IN (' . $placeholders . ')';
    $metaStmt = $conn->prepare($metaSql);
    if (!$metaStmt) {
        throw new RuntimeException('Не удалось подготовить запрос параметров маршрутов: ' . $conn->error);
    }
    bindParams($metaStmt, $idTypes, $routeIds);
    $metaStmt->execute();
    $metaResult = $metaStmt->get_result();
    $metaMap = [];
    while ($row = $metaResult->fetch_assoc()) {
        $routeId = (int)($row['id'] ?? 0);
        if ($routeId <= 0) {
            continue;
        }
        if (isset($row['driver_id'])) {
            $driverId = (int)$row['driver_id'];
            $row['driver_id'] = $driverId > 0 ? $driverId : null;
        }
        if (array_key_exists('total_schedules', $row)) {
            $totalSchedulesValue = $row['total_schedules'];
            $row['total_schedules'] = is_numeric($totalSchedulesValue) ? (int)$totalSchedulesValue : null;
        }
        $metaMap[$routeId] = $row;
    }
    $metaStmt->close();

    $segmentSql = 'SELECT seg.route_id, seg.schedule_id, seg.offset_days, seg.planned_date, seg.position, seg.status AS segment_status, '
        . 's.city, s.warehouses, s.status AS schedule_status, s.driver_name, s.driver_phone, s.car_number, s.car_brand, '
        . 's.accept_date, s.delivery_date, s.driver_message_at, s.unloading_gate, s.driver_comment '
        . 'FROM route_segments seg '
        . 'INNER JOIN schedules s ON s.id = seg.schedule_id '
        . 'WHERE seg.route_id IN (' . $placeholders . ') '
        . 'ORDER BY seg.route_id, COALESCE(seg.position, 0), seg.id';

    $segmentStmt = $conn->prepare($segmentSql);
    if (!$segmentStmt) {
        throw new RuntimeException('Не удалось подготовить запрос сегментов маршрутов: ' . $conn->error);
    }
    bindParams($segmentStmt, $idTypes, $routeIds);
    $segmentStmt->execute();
    $segmentResult = $segmentStmt->get_result();

    $segmentRows = [];
    $scheduleIds = [];
    $rawCities = [];
    while ($row = $segmentResult->fetch_assoc()) {
        $segmentRows[] = $row;
        $scheduleId = (int)($row['schedule_id'] ?? 0);
        if ($scheduleId > 0) {
            $scheduleIds[$scheduleId] = $scheduleId;
        }
        $cityRaw = $row['city'] ?? '';
        if ($cityRaw !== null && $cityRaw !== '') {
            $rawCities[$cityRaw] = $cityRaw;
        }
    }
    $segmentStmt->close();

    if (empty($segmentRows)) {
        echo json_encode([
            'success' => true,
            'routes' => [],
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    $scheduleIdList = array_values($scheduleIds);
    $cityMap = resolveCityNames($conn, array_values($rawCities));
    $palletsMap = driver_route_fetch_pallet_map($conn, $scheduleIdList);
    $palletSettings = driver_route_fetch_pallet_settings($conn, $scheduleIdList);

    $routeData = [];
    foreach ($routeIds as $routeId) {
        $meta = $metaMap[$routeId] ?? [
            'id' => $routeId,
            'hub_id' => null,
            'departure_date' => null,
            'status' => null,
            'warehouse_label' => null,
            'total_schedules' => null,
            'driver_id' => null,
        ];
        if (array_key_exists('total_schedules', $meta) && !is_null($meta['total_schedules'])) {
            $meta['total_schedules'] = (int)$meta['total_schedules'];
        }
        $metaMap[$routeId] = $meta;
        $driverId = isset($meta['driver_id']) ? (int)$meta['driver_id'] : null;
        $driverId = $driverId > 0 ? $driverId : null;
        $routeData[$routeId] = [
            'meta' => $meta,
            'schedule_ids' => [],
            'driver' => [
                'id' => $driverId,
                'name' => null,
                'phone' => null,
                'car_number' => null,
                'car_brand' => null,
            ],
            'driver_id' => $driverId,
            'cities' => [],
            'statuses' => [],
            'schedule_statuses' => [],
            'accept_dates' => [],
            'delivery_dates' => [],
            'warehouses' => [],
            'last_updated_at' => null,
            'boxes_values' => [],
            'driver_comment' => null,
            'unloading_gate' => null,
            'driver_message_at' => null,
            'segments' => [],
        ];
    }

    foreach ($segmentRows as $row) {
        $routeId = (int)($row['route_id'] ?? 0);
        if ($routeId <= 0 || !isset($routeData[$routeId])) {
            continue;
        }

        $scheduleId = (int)($row['schedule_id'] ?? 0);
        if ($scheduleId <= 0) {
            continue;
        }

        $bucket = &$routeData[$routeId];
        $bucket['schedule_ids'][$scheduleId] = $scheduleId;

        $bucket['driver']['name'] = driver_route_pick_preferred_value($bucket['driver']['name'], $row['driver_name'] ?? null);
        $bucket['driver']['phone'] = driver_route_pick_preferred_value($bucket['driver']['phone'], $row['driver_phone'] ?? null);
        $bucket['driver']['car_number'] = driver_route_pick_preferred_value($bucket['driver']['car_number'], $row['car_number'] ?? null);
        $bucket['driver']['car_brand'] = driver_route_pick_preferred_value($bucket['driver']['car_brand'], $row['car_brand'] ?? null);

        $cityRaw = $row['city'] ?? '';
        $cityName = $cityMap[$cityRaw] ?? formatCityValue($cityRaw);
        if ($cityName !== null && $cityName !== '') {
            $bucket['cities'][$cityName] = $cityName;
        }

        $status = trim((string)($row['schedule_status'] ?? ''));
        if ($status !== '') {
            $bucket['statuses'][$status] = $status;
        }
        $bucket['schedule_statuses'][$scheduleId] = $status;

        $acceptDate = formatDateTimeValue($row['accept_date'] ?? null);
        if ($acceptDate !== null) {
            $bucket['accept_dates'][$scheduleId] = $acceptDate;
        }

        $deliveryDate = formatDateTimeValue($row['delivery_date'] ?? null);
        if ($deliveryDate !== null) {
            $bucket['delivery_dates'][$scheduleId] = $deliveryDate;
        }

        $bucket['driver_comment'] = driver_route_pick_preferred_value($bucket['driver_comment'], $row['driver_comment'] ?? null);
        $bucket['unloading_gate'] = driver_route_pick_preferred_value($bucket['unloading_gate'], $row['unloading_gate'] ?? null);

        $driverMessageAt = formatDateTimeValue($row['driver_message_at'] ?? null);
        if ($driverMessageAt !== null) {
            $bucket['driver_message_at'] = driver_route_pick_latest_value($bucket['driver_message_at'], $driverMessageAt);
        }

        $warehouses = parseWarehousesList($row['warehouses'] ?? '');
        $warehouseEntries = buildWarehouseEntries($warehouses, $palletsMap[$scheduleId] ?? []);
        if ($warehouseEntries['lastUpdated'] !== null) {
            $bucket['last_updated_at'] = driver_route_pick_latest_value($bucket['last_updated_at'], $warehouseEntries['lastUpdated']);
        }

        if (array_key_exists($scheduleId, $palletSettings)) {
            $value = $palletSettings[$scheduleId];
            $bucket['boxes_values'][$scheduleId] = $value !== null && $value !== '' ? (float)$value : null;
        }

        foreach ($warehouseEntries['items'] as $item) {
            $warehouseKey = isset($item['key']) ? (string)$item['key'] : driver_route_normalize_warehouse_key($item['name'] ?? '');
            if ($warehouseKey === '') {
                continue;
            }
            if (!isset($bucket['warehouses'][$warehouseKey])) {
                $bucket['warehouses'][$warehouseKey] = [
                    'name' => $item['name'] ?? $warehouseKey,
                    'key' => $warehouseKey,
                    'schedule_ids' => [],
                    'schedule_names' => [],
                    'pallets_values' => [],
                    'updated_at' => null,
                    'updated_by' => null,
                    'updated_by_name' => null,
                ];
            }

            $entry = &$bucket['warehouses'][$warehouseKey];
            $entry['schedule_ids'][$scheduleId] = $scheduleId;
            $displayName = isset($item['name']) ? trim((string)$item['name']) : '';
            if ($displayName !== '') {
                $entry['schedule_names'][$scheduleId] = $displayName;
            }
            if (isset($item['pallets']) && $item['pallets'] !== null && $item['pallets'] !== '') {
                $entry['pallets_values'][$scheduleId] = (int)$item['pallets'];
            }
            $updatedAt = $item['updated_at'] ?? null;
            if ($updatedAt !== null) {
                $normalizedUpdatedAt = formatDateTimeValue($updatedAt);
                if ($normalizedUpdatedAt !== null) {
                    $entry['updated_at'] = driver_route_pick_latest_value($entry['updated_at'], $normalizedUpdatedAt);
                    if (isset($item['updated_by'])) {
                        $entry['updated_by'] = $item['updated_by'];
                    }
                    if (isset($item['updated_by_name'])) {
                        $entry['updated_by_name'] = $item['updated_by_name'];
                    }
                }
            }
            unset($entry);
        }

        $meta = $bucket['meta'];
        $offsetDays = (int)($row['offset_days'] ?? 0);
        $segmentDepartureDate = null;
        $routeDepartureRaw = $meta['departure_date'] ?? null;
        if ($routeDepartureRaw !== null && $routeDepartureRaw !== '') {
            $baseDate = DateTimeImmutable::createFromFormat('Y-m-d', substr((string)$routeDepartureRaw, 0, 10));
            if ($baseDate instanceof DateTimeImmutable) {
                $segmentDepartureDate = $baseDate->modify(($offsetDays >= 0 ? '+' : '') . $offsetDays . ' days')->format('Y-m-d');
            }
        }

        $segment = [
            'schedule_id' => $scheduleId,
            'offset_days' => $offsetDays,
            'planned_date' => formatDateTimeValue($row['planned_date'] ?? null),
            'position' => isset($row['position']) ? (int)$row['position'] : null,
            'segment_status' => $row['segment_status'] ?? null,
            'status' => $status,
            'schedule_status' => $status,
            'city' => $cityName,
            'raw_city' => $cityRaw,
            'accept_date' => $acceptDate,
            'delivery_date' => $deliveryDate,
            'departure_date' => $segmentDepartureDate,
            'driver' => [
                'name' => $row['driver_name'] ?? null,
                'phone' => $row['driver_phone'] ?? null,
                'car_number' => $row['car_number'] ?? null,
                'car_brand' => $row['car_brand'] ?? null,
            ],
            'unloading_gate' => $row['unloading_gate'] ?? null,
            'driver_comment' => $row['driver_comment'] ?? null,
            'driver_message_at' => $driverMessageAt,
            'warehouses' => $warehouseEntries['items'],
            'pallets_total' => driver_route_cast_aggregated_number((float)($warehouseEntries['total'] ?? 0)),
        ];

        $bucket['segments'][] = $segment;
        unset($bucket);
    }

    $routes = [];
    foreach ($routeIds as $routeId) {
        $bucket = $routeData[$routeId];
        if (empty($bucket['schedule_ids'])) {
            continue;
        }

        $scheduleIdsSorted = array_values($bucket['schedule_ids']);
        sort($scheduleIdsSorted, SORT_NUMERIC);

        $warehouses = [];
        $groupPalletsTotalValue = 0.0;
        foreach ($bucket['warehouses'] as $warehouse) {
            $warehouseScheduleIds = array_values($warehouse['schedule_ids']);
            sort($warehouseScheduleIds, SORT_NUMERIC);
            $resolved = driver_route_resolve_warehouse_value($warehouse['pallets_values'], $warehouseScheduleIds);
            if (!empty($resolved['has_numeric_values'])) {
                $groupPalletsTotalValue += $resolved['aggregated_total'];
            }
            $warehouses[] = [
                'name' => $warehouse['name'],
                'key' => $warehouse['key'],
                'pallets' => $resolved['has_numeric_values'] ? $resolved['value'] : null,
                'has_mixed_values' => $resolved['has_any_value'] && !$resolved['consistent'],
                'schedule_ids' => $warehouseScheduleIds,
                'schedule_names' => $warehouse['schedule_names'],
                'updated_at' => $warehouse['updated_at'],
                'updated_by' => $warehouse['updated_by'],
                'updated_by_name' => $warehouse['updated_by_name'],
            ];
        }

        $groupPalletsTotal = driver_route_cast_aggregated_number((float)$groupPalletsTotalValue);

        $cities = array_values($bucket['cities']);
        $statusList = array_values($bucket['statuses']);
        sort($statusList, SORT_STRING);
        $statusLabel = '';
        if (count($statusList) === 1) {
            $statusLabel = $statusList[0];
        } elseif (!empty($statusList)) {
            $statusLabel = implode(', ', $statusList);
        }

        $boxesPerPallet = driver_route_compute_common_float_value($bucket['boxes_values'], $scheduleIdsSorted);
        $acceptDate = driver_route_pick_earliest_date($bucket['accept_dates']);
        $deliveryDate = driver_route_pick_earliest_date($bucket['delivery_dates']);

        $meta = $bucket['meta'];
        $metaTotalSchedules = null;
        if (isset($meta['total_schedules']) && is_numeric($meta['total_schedules'])) {
            $metaTotalSchedules = (int)$meta['total_schedules'];
        }
        if ($metaTotalSchedules === null) {
            $metaTotalSchedules = count($scheduleIdsSorted);
        }
        $meta['total_schedules'] = $metaTotalSchedules;
        $bucket['meta'] = $meta;
        $routeData[$routeId]['meta'] = $meta;
        $hubMeta = logistics_hub_get_metadata_by_id($meta['hub_id'] ?? null);
        $hubInfo = null;
        $keyCity = null;
        if ($hubMeta !== null) {
            $labelCity = trim((string)($hubMeta['hub_city'] ?? ''));
            $hubInfo = [
                'id' => isset($hubMeta['hub_city_id']) ? (int)$hubMeta['hub_city_id'] : null,
                'city' => $labelCity,
                'label' => $labelCity !== '' ? $labelCity : (string)($hubMeta['hub_city_id'] ?? ''),
            ];
            $keyCity = $labelCity !== '' ? $labelCity : null;
        }
        if ($keyCity === null && !empty($cities)) {
            $keyCity = $cities[0];
        }

        $segments = $bucket['segments'];
        usort($segments, static function (array $left, array $right): int {
            $leftPos = $left['position'] ?? null;
            $rightPos = $right['position'] ?? null;
            if ($leftPos === $rightPos) {
                return ($left['schedule_id'] ?? 0) <=> ($right['schedule_id'] ?? 0);
            }
            if ($leftPos === null) {
                return 1;
            }
            if ($rightPos === null) {
                return -1;
            }
            return $leftPos <=> $rightPos;
        });

        $driverId = isset($bucket['driver_id']) ? $bucket['driver_id'] : (isset($bucket['driver']['id']) ? $bucket['driver']['id'] : null);
        $driverId = is_numeric($driverId) ? (int)$driverId : null;
        if ($driverId !== null && $driverId <= 0) {
            $driverId = null;
        }

        $routes[] = [
            'id' => $routeId,
            'route_id' => $routeId,
            'meta' => $meta,
            'schedule_ids' => $scheduleIdsSorted,
            'city' => $cities[0] ?? null,
            'cities' => $cities,
            'hub_id' => $meta['hub_id'] ?? null,
            'hub' => $hubInfo,
            'key_city' => $keyCity,
            'accept_date' => $acceptDate,
            'delivery_date' => $deliveryDate,
            'departure_date' => $meta['departure_date'] ?? null,
            'status' => $statusLabel,
            'status_list' => $statusList,
            'schedule_statuses' => $bucket['schedule_statuses'],
            'driver_id' => $driverId,
            'driver' => [
                'id' => $driverId,
                'name' => $bucket['driver']['name'],
                'phone' => $bucket['driver']['phone'],
                'car_number' => $bucket['driver']['car_number'],
                'car_brand' => $bucket['driver']['car_brand'],
            ],
            'unloading_gate' => $bucket['unloading_gate'],
            'driver_comment' => $bucket['driver_comment'],
            'driver_message_at' => $bucket['driver_message_at'],
            'warehouses' => $warehouses,
            'pallets_total' => $groupPalletsTotal,
            'last_updated_at' => $bucket['last_updated_at'],
            'boxes_per_pallet' => $boxesPerPallet,
            'route_status' => $meta['status'] ?? null,
            'warehouse_label' => $meta['warehouse_label'] ?? null,
            'total_schedules' => $metaTotalSchedules,
            'segments' => $segments,
        ];
    }

    echo json_encode([
        'success' => true,
        'routes' => $routes,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}

function resolveCityFilterValues(mysqli $conn, string $city): array
{
    $city = trim($city);
    if ($city === '') {
        return [];
    }

    $values = [$city];
    if (preg_match('/^\d+$/', $city)) {
        return array_values(array_unique($values, SORT_STRING));
    }

    $stmt = $conn->prepare('SELECT id FROM cities WHERE name = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('s', $city);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $values[] = (string)$row['id'];
        }
        $stmt->close();
    }

    return array_values(array_unique($values, SORT_STRING));
}

function resolveCityNames(mysqli $conn, array $rawValues): array
{
    if (empty($rawValues)) {
        return [];
    }

    $map = [];
    $numericIds = [];
    foreach ($rawValues as $value) {
        $text = trim((string)$value);
        if ($text === '') {
            continue;
        }
        $map[$value] = formatCityValue($text);
        if (preg_match('/^\d+$/', $text)) {
            $numericIds[$text] = (int)$text;
        }
    }

    if (!empty($numericIds)) {
        $placeholders = implode(',', array_fill(0, count($numericIds), '?'));
        $types = str_repeat('i', count($numericIds));
        $ids = array_values($numericIds);

        $stmt = $conn->prepare("SELECT id, name FROM cities WHERE id IN ($placeholders)");
        if ($stmt) {
            bindParams($stmt, $types, $ids);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $id = (int)$row['id'];
                $name = trim((string)($row['name'] ?? ''));
                if ($name !== '') {
                    $map[(string)$id] = $name;
                }
            }
            $stmt->close();
        }
    }

    return $map;
}

function formatCityValue(?string $value): ?string
{
    $value = trim((string)$value);
    if ($value === '') {
        return null;
    }
    return $value;
}

function formatDateTimeValue($value): ?string
{
    if ($value === null) {
        return null;
    }
    if ($value instanceof DateTimeInterface) {
        return $value->format('Y-m-d H:i:s');
    }
    $text = trim((string)$value);
    if ($text === '') {
        return null;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}:\d{2})?$/', $text)) {
        return str_replace('T', ' ', substr($text, 0, 19));
    }
    $timestamp = strtotime($text);
    if ($timestamp === false) {
        return null;
    }
    return date('Y-m-d H:i:s', $timestamp);
}

function parseWarehousesList($raw): array
{
    if ($raw === null) {
        return [];
    }

    if (is_array($raw)) {
        $list = [];
        foreach ($raw as $value) {
            if (is_string($value)) {
                $list[] = trim($value);
            } elseif (is_array($value)) {
                $name = isset($value['name']) ? trim((string)$value['name']) : '';
                if ($name !== '') {
                    $list[] = $name;
                }
            }
        }
        return array_values(array_unique(array_filter($list, 'strlen')));
    }

    $text = trim((string)$raw);
    if ($text === '') {
        return [];
    }

    if ($text[0] === '[') {
        $decoded = json_decode($text, true);
        if (is_array($decoded)) {
            return parseWarehousesList($decoded);
        }
    }

    $parts = preg_split('/[\n;,]+/u', $text);
    if (!is_array($parts)) {
        return [];
    }

    $list = [];
    foreach ($parts as $part) {
        $name = trim($part);
        if ($name !== '') {
            $list[] = $name;
        }
    }

    return array_values(array_unique($list));
}

function buildWarehouseEntries(array $warehouses, array $pallets): array
{
    $items = [];
    $total = 0;
    $lastUpdated = null;
    $seen = [];

    foreach ($warehouses as $warehouse) {
        $key = driver_route_normalize_warehouse_key($warehouse);
        $entry = $pallets[$key] ?? null;
        $palletCount = $entry['pallets'] ?? null;
        if (is_numeric($palletCount)) {
            $total += (int)$palletCount;
        }
        $updatedAt = $entry['updated_at'] ?? null;
        if ($updatedAt !== null && ($lastUpdated === null || $updatedAt > $lastUpdated)) {
            $lastUpdated = $updatedAt;
        }
        $items[] = [
            'name' => $warehouse,
            'key' => $key,
            'pallets' => $palletCount,
            'updated_at' => $updatedAt,
            'updated_by' => $entry['updated_by'] ?? null,
            'updated_by_name' => $entry['updated_by_name'] ?? null,
        ];
        $seen[$key] = true;
    }

    foreach ($pallets as $key => $entry) {
        if (isset($seen[$key])) {
            continue;
        }
        $palletCount = $entry['pallets'] ?? null;
        if (is_numeric($palletCount)) {
            $total += (int)$palletCount;
        }
        $updatedAt = $entry['updated_at'] ?? null;
        if ($updatedAt !== null && ($lastUpdated === null || $updatedAt > $lastUpdated)) {
            $lastUpdated = $updatedAt;
        }
        $items[] = [
            'name' => $entry['warehouse'] ?? $key,
            'key' => $key,
            'pallets' => $palletCount,
            'updated_at' => $updatedAt,
            'updated_by' => $entry['updated_by'] ?? null,
            'updated_by_name' => $entry['updated_by_name'] ?? null,
        ];
    }

    return [
        'items' => $items,
        'total' => $total,
        'lastUpdated' => $lastUpdated,
    ];
}

function driver_route_extract_departure_date($deliveryDate, $acceptDate): ?string
{
    $delivery = formatDateTimeValue($deliveryDate);
    $accept = formatDateTimeValue($acceptDate);
    $base = $accept ?? $delivery;
    if ($base === null) {
        return null;
    }
    return substr($base, 0, 10);
}

function driver_route_build_group_key(array $row, ?string $departureDate, int $scheduleId): string
{
    $name = trim((string)($row['driver_name'] ?? ''));
    $phoneRaw = trim((string)($row['driver_phone'] ?? ''));
    $normalizedPhone = driver_normalize_phone($phoneRaw);
    $phone = $normalizedPhone !== '' ? $normalizedPhone : $phoneRaw;
    $carNumber = trim((string)($row['car_number'] ?? ''));

    if ($name === '' && $phone === '' && $carNumber === '') {
        return 'schedule-' . $scheduleId;
    }

    $parts = [
        mb_strtolower($name, 'UTF-8'),
        mb_strtolower($phone, 'UTF-8'),
        mb_strtolower($carNumber, 'UTF-8'),
        $departureDate ?? '',
    ];

    $key = implode('|', $parts);

    return $key;
}

function driver_route_pick_preferred_value($current, $candidate)
{
    $currentText = trim((string)$current);
    $candidateText = trim((string)$candidate);
    if ($candidateText === '') {
        return $currentText !== '' ? $currentText : null;
    }
    if ($currentText === '') {
        return $candidateText;
    }
    if (mb_strlen($candidateText, 'UTF-8') > mb_strlen($currentText, 'UTF-8')) {
        return $candidateText;
    }
    return $currentText;
}

function driver_route_pick_latest_value($current, $candidate)
{
    $currentText = trim((string)$current);
    $candidateText = trim((string)$candidate);
    if ($candidateText === '') {
        return $currentText !== '' ? $currentText : null;
    }
    if ($currentText === '' || $candidateText > $currentText) {
        return $candidateText;
    }
    return $currentText;
}

function driver_route_pick_earliest_date(array $map): ?string
{
    $earliest = null;
    foreach ($map as $value) {
        $text = trim((string)$value);
        if ($text === '') {
            continue;
        }
        if ($earliest === null || $text < $earliest) {
            $earliest = $text;
        }
    }
    return $earliest;
}

function driver_route_compute_common_float_value(array $values, array $scheduleIds): ?float
{
    $common = null;
    $initialized = false;
    foreach ($scheduleIds as $scheduleId) {
        if (!array_key_exists($scheduleId, $values)) {
            return null;
        }
        $value = $values[$scheduleId];
        if ($value === null) {
            return null;
        }
        $floatValue = (float)$value;
        if (!$initialized) {
            $common = $floatValue;
            $initialized = true;
            continue;
        }
        if (abs($floatValue - $common) > 0.0001) {
            return null;
        }
    }

    return $initialized ? $common : null;
}

function driver_route_resolve_warehouse_value(array $values, array $scheduleIds): array
{
    $selected = [];
    foreach ($scheduleIds as $scheduleId) {
        if (array_key_exists($scheduleId, $values)) {
            $selected[$scheduleId] = $values[$scheduleId];
        }
    }

    if (empty($selected)) {
        $selected = $values;
    }

    $aggregate = driver_route_aggregate_numeric_values($selected);
    $hasNumeric = !empty($aggregate['unique_values']);
    $total = $hasNumeric ? $aggregate['total'] : 0.0;
    $value = $hasNumeric ? driver_route_cast_aggregated_number((float)$total) : null;

    return [
        'value' => $value,
        'aggregated_total' => $total,
        'has_numeric_values' => $hasNumeric,
        'consistent' => $aggregate['consistent'] && $hasNumeric,
        'has_any_value' => $aggregate['has_any'],
        'unique_values' => $aggregate['unique_values'],
    ];
}
