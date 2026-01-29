<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../db_connection.php';
require_once __DIR__ . '/../../driver/driver_service.php';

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
    requireRole(['admin', 'accountant']);

    $filters = parseFilters($_GET ?? []);
    $result = fetchOrderDetails($conn, $filters);

    echo json_encode([
        'success' => true,
        'data' => [
            'generated_at' => date(DATE_ATOM),
            'filters' => [
                'date_from' => $filters['date_from'],
                'date_to' => $filters['date_to'],
                'cities' => array_values($result['available_cities']),
                'warehouses' => array_values($result['available_warehouses']),
                'limit' => $filters['limit'],
            ],
            'orders' => $result['orders'],
            'count' => count($result['orders']),
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    $code = (int)$exception->getCode();
    if ($code < 400 || $code >= 600) {
        $code = 500;
    }
    http_response_code($code);
    echo json_encode([
        'success' => false,
        'message' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}

function parseFilters(array $query): array
{
    $dateFromRaw = isset($query['date_from']) ? trim((string)$query['date_from']) : '';
    $dateToRaw = isset($query['date_to']) ? trim((string)$query['date_to']) : '';
    $today = new DateTimeImmutable('today');

    if ($dateToRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateToRaw)) {
        $dateTo = $dateToRaw;
    } else {
        $dateTo = $today->format('Y-m-d');
    }

    if ($dateFromRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFromRaw)) {
        $dateFrom = $dateFromRaw;
    } else {
        $dateFrom = $today->sub(new DateInterval('P14D'))->format('Y-m-d');
    }

    if ($dateFrom > $dateTo) {
        [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
    }

    $limitRaw = isset($query['limit']) ? (int)$query['limit'] : 50;
    $maxLimit = 5000;
    if ($limitRaw <= 0) {
        $limit = null;
    } else {
        if ($limitRaw > $maxLimit) {
            $limitRaw = $maxLimit;
        }
        $limit = $limitRaw;
    }

    return [
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'limit' => $limit,
        'cities' => normalizeListValue($query['city'] ?? $query['cities'] ?? ''),
        'warehouses' => normalizeListValue($query['warehouse'] ?? $query['warehouses'] ?? ''),
    ];
}

function normalizeListValue($value): array
{
    if (is_array($value)) {
        $items = $value;
    } else {
        $items = preg_split('/[,;]/u', (string)$value);
    }

    $normalized = [];
    foreach ($items as $item) {
        $trimmed = trim((string)$item);
        if ($trimmed === '') {
            continue;
        }
        $normalized[] = mb_strtolower($trimmed, 'UTF-8');
    }

    return array_values(array_unique($normalized));
}

function fetchOrderDetails(mysqli $conn, array $filters): array
{
    $sql = 'SELECT o.order_id, CONCAT(u.first_name, " ", u.last_name) AS client_name, o.company_name, '
        . 'COALESCE(d.payment, sh.payment, 0) AS payment, '
        . 'COALESCE(d.payment_type, sh.payment_type, \'\') AS payment_type, '
        . 'o.status AS order_status, '
        . 'o.order_date, sh.submission_date, '
        . 'COALESCE(sh.city, sch.city, o.schedule_city) AS order_city, '
        . 'COALESCE(sh.warehouses, o.schedule_warehouses, sch.warehouses) AS order_warehouses, '
        . 'o.schedule_id, sch.city AS schedule_city, sch.marketplace, sch.warehouses AS schedule_warehouses, '
        . 'sch.status AS schedule_status, sch.accept_date, sch.delivery_date '
        . 'FROM orders AS o '
        . 'JOIN usersff AS u ON u.id = o.user_id '
        . 'INNER JOIN schedules AS sch ON sch.id = o.schedule_id '
        . 'LEFT JOIN shipments AS sh ON sh.order_id = o.order_id '
        . 'LEFT JOIN order_reception_details AS d ON d.order_id = o.order_id ';

    $conditions = ['o.is_deleted = 0', 'o.schedule_id IS NOT NULL', 'o.schedule_id > 0'];
    $params = [];
    $types = '';

    $dateExpr = 'COALESCE(o.order_date, sch.accept_date, sch.delivery_date)';
    $conditions[] = "$dateExpr BETWEEN ? AND ?";
    $types .= 'ss';
    $params[] = $filters['date_from'];
    $params[] = $filters['date_to'];

    if (!empty($filters['cities'])) {
        $placeholders = implode(',', array_fill(0, count($filters['cities']), '?'));
        $cityExpr = 'LOWER(COALESCE(NULLIF(TRIM(sh.city), \'\'), NULLIF(TRIM(sch.city), \'\'), NULLIF(TRIM(o.schedule_city), \'\')))';
        $conditions[] = $cityExpr . ' IN (' . $placeholders . ')';
        foreach ($filters['cities'] as $city) {
            $params[] = $city;
            $types .= 's';
        }
    }

    if (!empty($filters['warehouses'])) {
        foreach ($filters['warehouses'] as $warehouse) {
            $warehouseExpr = 'LOWER(COALESCE(sch.warehouses, sh.warehouses, o.schedule_warehouses, \'\'))';
            $conditions[] = '(' . $warehouseExpr . ' LIKE ?)';
            $like = '%' . $warehouse . '%';
            $params[] = $like;
            $types .= 's';
        }
    }

    $sql .= 'WHERE ' . implode(' AND ', $conditions)
        . ' ORDER BY COALESCE(o.order_date, sch.accept_date, sch.delivery_date) DESC, o.order_id DESC';
    if ($filters['limit'] !== null) {
        $sql .= ' LIMIT ?';
        $params[] = $filters['limit'];
        $types .= 'i';
    }

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Не удалось подготовить запрос по заказам: ' . $conn->error, 500);
    }
    bindParams($stmt, $types, $params);
    $stmt->execute();
    $res = $stmt->get_result();

    $rows = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    if ($res instanceof mysqli_result) {
        $res->free();
    }
    $stmt->close();

    if (empty($rows)) {
        $catalog = fetchCitiesCatalog($conn);
        return [
            'orders' => [],
            'available_cities' => $catalog,
            'available_warehouses' => [],
        ];
    }

    $scheduleCityMap = [];
    $scheduleIds = [];
    $orderIds = [];
    foreach ($rows as $row) {
        $scheduleId = (int)$row['schedule_id'];
        if ($scheduleId > 0) {
            $scheduleIds[] = $scheduleId;
            $scheduleCityMap[$scheduleId] = trim((string)($row['schedule_city'] ?? ''));
        }
        $orderIds[] = (int)$row['order_id'];
    }

    $scheduleIds = array_values(array_unique(array_filter($scheduleIds)));
    $orderIds = array_values(array_unique(array_filter($orderIds)));

    $conversionMap = [];
    if (!empty($scheduleIds)) {
        $conversionMap = driver_route_fetch_pallet_settings($conn, $scheduleIds);
    }

    $orderPayloads = !empty($orderIds)
        ? buildOrderPayloads($conn, $orderIds, $scheduleCityMap, $conversionMap)
        : [];

    $orders = [];
    $availableCities = [];
    $availableWarehouses = [];

    foreach ($rows as $row) {
        $orderId = (int)$row['order_id'];
        $scheduleId = (int)$row['schedule_id'];
        $payload = $orderPayloads[$orderId] ?? null;

        $cityName = determineCityName($payload['city'] ?? null, $row['order_city'] ?? null, $row['schedule_city'] ?? null);
        $cityKey = normalizeCityKey($cityName);
        if ($cityKey !== '') {
            $availableCities[$cityKey] = [
                'key' => $cityKey,
                'label' => $cityName,
            ];
        }

        $warehouseSource = trim((string)($row['order_warehouses'] ?? ''));
        if ($warehouseSource === '') {
            $warehouseSource = trim((string)($row['schedule_warehouses'] ?? ''));
        }
        $warehouses = driver_route_extract_warehouses($warehouseSource);
        $warehouseKeys = [];
        foreach ($warehouses as $name) {
            $key = driver_route_normalize_warehouse_key($name);
            if ($key === '') {
                continue;
            }
            $availableWarehouses[$key] = [
                'key' => $key,
                'label' => $name,
            ];
            $warehouseKeys[] = $key;
        }

        $bucket = $payload['bucket'] ?? driver_finalize_payload_bucket(driver_create_payload_bucket());
        $metrics = extractMetricsFromBucket($bucket);

        $warehousesBreakdown = buildWarehouseBreakdown($warehouses, $metrics);

        $orders[] = [
            'order_id' => $orderId,
            'schedule_id' => $scheduleId,
            'client' => determineClientName($row),
            'city' => $cityName,
            'city_key' => $cityKey,
            'warehouses' => $warehouses,
            'warehouse_keys' => $warehouseKeys,
            'status' => trim((string)($row['order_status'] ?? '')),
            'schedule_status' => trim((string)($row['schedule_status'] ?? '')),
            'payment' => (float)($row['payment'] ?? 0),
            'payment_type' => trim((string)($row['payment_type'] ?? '')),
            'author' => trim((string)($row['author'] ?? '')),
            'order_date' => normalizeDateValue($row['order_date'] ?? null),
            'submission_date' => normalizeDateValue($row['submission_date'] ?? null),
            'accept_date' => normalizeDateValue($row['accept_date'] ?? null),
            'delivery_date' => normalizeDateValue($row['delivery_date'] ?? null),
            'metrics' => $metrics,
            'city_breakdown' => [[
                'name' => $cityName,
                'boxes' => $metrics['boxes_total'],
                'pallets' => $metrics['pallets_total'],
                'volume_m3' => $metrics['volume_m3'],
            ]],
            'warehouse_breakdown' => $warehousesBreakdown,
        ];
    }

    usort($orders, static function (array $a, array $b): int {
        $dateA = $a['order_date'] ?? '';
        $dateB = $b['order_date'] ?? '';
        if ($dateA === $dateB) {
            return $b['order_id'] <=> $a['order_id'];
        }
        return strcmp($dateB, $dateA);
    });

    $cityCatalog = fetchCitiesCatalog($conn);
    foreach ($cityCatalog as $catalogCity) {
        $key = $catalogCity['key'];
        if (!isset($availableCities[$key])) {
            $availableCities[$key] = $catalogCity;
        } else {
            $availableCities[$key]['id'] = $catalogCity['id'];
            if ($availableCities[$key]['label'] === '') {
                $availableCities[$key]['label'] = $catalogCity['label'];
            }
        }
    }

    uasort($availableCities, static function (array $a, array $b): int {
        return strcmp($a['label'] ?? '', $b['label'] ?? '');
    });

    return [
        'orders' => $orders,
        'available_cities' => $availableCities,
        'available_warehouses' => $availableWarehouses,
    ];
}

function determineCityName(?string ...$candidates): string
{
    foreach ($candidates as $candidate) {
        $trimmed = trim((string)$candidate);
        if ($trimmed !== '') {
            return $trimmed;
        }
    }
    return 'Не указан';
}

function determineClientName(array $row): string
{
    $candidate = trim((string)($row['client_name'] ?? ''));
    if ($candidate !== '') {
        return $candidate;
    }
    $fallback = trim((string)($row['company_name'] ?? ''));
    if ($fallback !== '') {
        return $fallback;
    }
    return '—';
}

function normalizeCityKey(string $name): string
{
    $trimmed = trim($name);
    if ($trimmed === '') {
        return '';
    }
    return mb_strtolower($trimmed, 'UTF-8');
}

function normalizeDateValue($value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    $timestamp = strtotime((string)$value);
    if ($timestamp === false) {
        return null;
    }
    return date('Y-m-d', $timestamp);
}

function buildOrderPayloads(mysqli $conn, array $orderIds, array $scheduleCityMap, array $conversionMap): array
{
    if (empty($orderIds)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $types = str_repeat('i', count($orderIds));
    $sql = "SELECT o.order_id, o.schedule_id, o.packaging_type AS order_packaging, o.status AS order_status, "
        . "COALESCE(d.packaging_type, o.packaging_type, '') AS packaging_type, "
        . "COALESCE(d.boxes, s.boxes, 0) AS box_count, "
        . "COALESCE(NULLIF(s.city, ''), NULLIF(d.warehouses, ''), '') AS shipment_city, "
        . "COALESCE(d.box_length, s.box_length) AS base_length, "
        . "COALESCE(d.box_width, s.box_width) AS base_width, "
        . "COALESCE(d.box_height, s.box_height) AS base_height, "
        . "d.pallet_data AS pallet_data "
        . "FROM orders AS o "
        . "LEFT JOIN shipments AS s ON s.order_id = o.order_id "
        . "LEFT JOIN order_reception_details AS d ON d.order_id = o.order_id "
        . "WHERE o.order_id IN ($placeholders)";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Не удалось подготовить запрос по метрикам заказов: ' . $conn->error, 500);
    }
    bindParams($stmt, $types, $orderIds);
    $stmt->execute();
    $res = $stmt->get_result();

    $orders = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $orderId = (int)$row['order_id'];
        $scheduleId = (int)$row['schedule_id'];
        if ($orderId <= 0 || $scheduleId <= 0) {
            continue;
        }
        $orders[$orderId] = [
            'order_id' => $orderId,
            'schedule_id' => $scheduleId,
            'packaging_type' => driver_normalize_packaging_type($row['packaging_type'] ?? $row['order_packaging'] ?? ''),
            'box_count' => driver_normalize_positive_int($row['box_count'] ?? 0),
            'shipment_city' => trim((string)($row['shipment_city'] ?? '')),
            'base_length' => driver_normalize_dimension_value($row['base_length'] ?? null),
            'base_width' => driver_normalize_dimension_value($row['base_width'] ?? null),
            'base_height' => driver_normalize_dimension_value($row['base_height'] ?? null),
            'pallet_data' => driver_parse_pallet_data($row['pallet_data'] ?? null),
        ];
    }
    if ($res instanceof mysqli_result) {
        $res->free();
    }
    $stmt->close();

    if (empty($orders)) {
        return [];
    }

    $customBoxes = fetchOrderCustomBoxes($conn, array_keys($orders));

    foreach ($orders as $orderId => &$orderData) {
        $scheduleId = $orderData['schedule_id'];
        $cityName = $orderData['shipment_city'];
        if ($cityName === '' && isset($scheduleCityMap[$scheduleId])) {
            $cityName = trim((string)$scheduleCityMap[$scheduleId]);
        }
        if ($cityName === '') {
            $cityName = 'Не указан';
        }

        $bucket = driver_create_payload_bucket();
        $packagingType = $orderData['packaging_type'];
        $boxCount = $orderData['box_count'];
        $baseLength = $orderData['base_length'];
        $baseWidth = $orderData['base_width'];
        $baseHeight = $orderData['base_height'];
        $palletData = is_array($orderData['pallet_data']) ? array_values($orderData['pallet_data']) : [];

        if ($packagingType === 'Pallet') {
            $palletCount = $boxCount;
            if ($palletCount <= 0) {
                $validCount = 0;
                foreach ($palletData as $heightValue) {
                    if (driver_normalize_dimension_value($heightValue) !== null) {
                        $validCount++;
                    }
                }
                if ($validCount > 0) {
                    $palletCount = $validCount;
                } elseif (!empty($palletData)) {
                    $palletCount = count($palletData);
                }
            }
            driver_add_pallets($bucket, $palletCount, $palletData, $baseLength, $baseWidth, $baseHeight);
        } else {
            $custom = $customBoxes[$orderId] ?? [];
            if (!empty($custom)) {
                foreach ($custom as $customBox) {
                    $length = (float)$customBox['length_cm'];
                    $width = (float)$customBox['width_cm'];
                    $height = (float)$customBox['height_cm'];
                    $count = (int)$customBox['count'];
                    driver_add_custom_box($bucket, $length, $width, $height, $count);
                }
            } else {
                driver_add_standard_boxes($bucket, $boxCount);
            }
        }

        $boxesPerPallet = driver_route_resolve_boxes_per_pallet($conversionMap[$scheduleId] ?? null);
        $bucket['segments'][] = driver_payload_create_segment_from_bucket($bucket, $boxesPerPallet, 0.0);

        $orderData = [
            'order_id' => $orderId,
            'schedule_id' => $scheduleId,
            'city' => $cityName,
            'bucket' => driver_finalize_payload_bucket($bucket),
        ];
    }
    unset($orderData);

    return $orders;
}

function fetchOrderCustomBoxes(mysqli $conn, array $orderIds): array
{
    if (empty($orderIds)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $types = str_repeat('i', count($orderIds));
    $sql = "SELECT order_id, box_length, box_width, box_height, box_count FROM order_boxes WHERE order_id IN ($placeholders)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }
    bindParams($stmt, $types, $orderIds);
    $stmt->execute();
    $res = $stmt->get_result();

    $customBoxes = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $orderId = (int)($row['order_id'] ?? 0);
        if ($orderId <= 0) {
            continue;
        }
        $length = driver_normalize_dimension_value($row['box_length'] ?? null);
        $width = driver_normalize_dimension_value($row['box_width'] ?? null);
        $height = driver_normalize_dimension_value($row['box_height'] ?? null);
        $count = driver_normalize_positive_int($row['box_count'] ?? 0);
        if ($length === null || $width === null || $height === null || $count <= 0) {
            continue;
        }
        if (!isset($customBoxes[$orderId])) {
            $customBoxes[$orderId] = [];
        }
        $customBoxes[$orderId][] = [
            'length_cm' => $length,
            'width_cm' => $width,
            'height_cm' => $height,
            'count' => $count,
        ];
    }
    if ($res instanceof mysqli_result) {
        $res->free();
    }
    $stmt->close();

    return $customBoxes;
}

function extractMetricsFromBucket(array $bucket): array
{
    $standard = (int)($bucket['standard']['count'] ?? 0);
    $custom = driver_payload_calculate_custom_box_count($bucket);
    $palletsCount = (int)($bucket['pallets']['count'] ?? 0);
    $totalVolume = (float)($bucket['total_volume']['volume_m3'] ?? 0.0);

    return [
        'boxes_total' => $standard + $custom,
        'boxes_standard' => $standard,
        'boxes_custom' => $custom,
        'pallets_physical' => $palletsCount,
        'pallets_total' => (float)($bucket['pallets_total'] ?? $palletsCount),
        'pallets_manual' => (float)($bucket['manual_pallets_total'] ?? 0.0),
        'pallets_calculated' => (float)($bucket['calculated_pallets_total'] ?? 0.0),
        'volume_m3' => $totalVolume,
    ];
}

function buildWarehouseBreakdown(array $warehouses, array $metrics): array
{
    if (empty($warehouses)) {
        return [];
    }

    $count = count($warehouses);
    $divider = $count > 0 ? $count : 1;
    $perWarehouse = [
        'boxes' => $metrics['boxes_total'] / $divider,
        'pallets' => $metrics['pallets_total'] / $divider,
        'volume_m3' => $metrics['volume_m3'] / $divider,
    ];

    $result = [];
    foreach ($warehouses as $name) {
        $result[] = [
            'name' => $name,
            'boxes' => round($perWarehouse['boxes'], 2),
            'pallets' => round($perWarehouse['pallets'], 2),
            'volume_m3' => round($perWarehouse['volume_m3'], 3),
        ];
    }
    return $result;
}

function fetchCitiesCatalog(mysqli $conn): array
{
    $catalog = [];
    $sql = 'SELECT id, name FROM cities ORDER BY name';
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $name = trim((string)($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $key = normalizeCityKey($name);
            if ($key === '') {
                continue;
            }
            $catalog[$key] = [
                'id' => (int)$row['id'],
                'key' => $key,
                'label' => $name,
            ];
        }
        $result->free();
    }
    return $catalog;
}
