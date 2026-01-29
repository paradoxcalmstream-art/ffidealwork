<?php

require_once __DIR__ . '/route_hub_service.php';

if (!function_exists('driver_route_assignment_normalize_whitespace')) {
    function driver_route_assignment_normalize_whitespace(string $value): string
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($value));
        return is_string($normalized) ? $normalized : trim($value);
    }
}

if (!function_exists('driver_route_assignment_normalize_warehouse_key')) {
    function driver_route_assignment_normalize_warehouse_key(string $value): string
    {
        $normalized = mb_strtolower(driver_route_assignment_normalize_whitespace($value), 'UTF-8');
        return $normalized === '' ? '' : $normalized;
    }
}

if (!function_exists('driver_route_assignment_prepare_warehouses')) {
    /**
     * @param mixed $warehouses
     * @return string[]
     */
    function driver_route_assignment_prepare_warehouses($warehouses): array
    {
        $values = [];

        if (is_array($warehouses)) {
            $values = $warehouses;
        } elseif (is_string($warehouses)) {
            $text = trim($warehouses);
            if ($text !== '') {
                if ($text[0] === '[') {
                    $decoded = json_decode($text, true);
                    if (is_array($decoded)) {
                        return driver_route_assignment_prepare_warehouses($decoded);
                    }
                }
                $values = preg_split('/[\n;,]+/u', $text) ?: [];
            }
        } elseif ($warehouses !== null) {
            $values = [ (string)$warehouses ];
        }

        $result = [];
        $seen = [];
        foreach ($values as $value) {
            if (is_array($value)) {
                $name = isset($value['name']) ? (string)$value['name'] : '';
            } else {
                $name = (string)$value;
            }
            $trimmed = driver_route_assignment_normalize_whitespace($name);
            if ($trimmed === '') {
                continue;
            }
            $key = driver_route_assignment_normalize_warehouse_key($trimmed);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $result[] = $trimmed;
        }

        return $result;
    }
}

if (!function_exists('driver_route_assignment_fetch_city_by_alias')) {
    /**
     * @return array{id:int,name:string}|null
     */
    function driver_route_assignment_fetch_city_by_alias(mysqli $conn, string $alias): ?array
    {
        $normalized = driver_route_assignment_normalize_whitespace($alias);
        if ($normalized === '') {
            return null;
        }

        $sql = 'SELECT c.id, c.name FROM city_aliases AS ca '
            . 'INNER JOIN cities AS c ON c.id = ca.city_id '
            . 'WHERE ca.alias = ? LIMIT 1';

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('s', $normalized);
            if ($stmt->execute()) {
                $result = $stmt->get_result();
                $row = $result ? $result->fetch_assoc() : false;
                if ($result instanceof mysqli_result) {
                    $result->free();
                }
                $stmt->close();

                if (is_array($row)) {
                    $resolvedId = isset($row['id']) ? (int)$row['id'] : 0;
                    $resolvedName = isset($row['name']) ? (string)$row['name'] : '';
                    if ($resolvedId > 0) {
                        return [
                            'id' => $resolvedId,
                            'name' => $resolvedName,
                        ];
                    }
                }
            } else {
                $stmt->close();
            }
        }

        $stmt = $conn->prepare('SELECT id, name FROM cities WHERE name = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $normalized);
            if ($stmt->execute()) {
                $result = $stmt->get_result();
                $row = $result ? $result->fetch_assoc() : false;
                if ($result instanceof mysqli_result) {
                    $result->free();
                }
                $stmt->close();

                if (is_array($row)) {
                    $resolvedId = isset($row['id']) ? (int)$row['id'] : 0;
                    $resolvedName = isset($row['name']) ? (string)$row['name'] : '';
                    if ($resolvedId > 0) {
                        return [
                            'id' => $resolvedId,
                            'name' => $resolvedName,
                        ];
                    }
                }
            } else {
                $stmt->close();
            }
        }

        return null;
    }
}

if (!function_exists('driver_route_assignment_fetch_city_record')) {
    /**
     * @return array{id:int,name:string}|null
     */
    function driver_route_assignment_fetch_city_record(mysqli $conn, int $cityId): ?array
    {
        if ($cityId <= 0) {
            return null;
        }

        $stmt = $conn->prepare('SELECT id, name FROM cities WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('i', $cityId);
        if (!$stmt->execute()) {
            $stmt->close();
            return null;
        }

        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : false;
        if ($result instanceof mysqli_result) {
            $result->free();
        }
        $stmt->close();

        if (!is_array($row)) {
            return null;
        }

        $resolvedId = isset($row['id']) ? (int)$row['id'] : 0;
        $resolvedName = isset($row['name']) ? (string)$row['name'] : '';

        if ($resolvedId <= 0) {
            return null;
        }

        return [
            'id' => $resolvedId,
            'name' => $resolvedName,
        ];
    }
}

if (!function_exists('driver_route_assignment_resolve_city_id')) {
    function driver_route_assignment_resolve_city_id(mysqli $conn, $rawCity): ?int
    {
        $cityText = trim((string)$rawCity);
        if ($cityText === '') {
            return null;
        }

        if (preg_match('/^-?\d+$/', $cityText)) {
            $cityId = (int)$cityText;
            if ($cityId > 0) {
                return $cityId;
            }
        }

        $byAlias = driver_route_assignment_fetch_city_by_alias($conn, $cityText);
        if ($byAlias !== null && isset($byAlias['id'])) {
            $candidate = (int)$byAlias['id'];
            if ($candidate > 0) {
                return $candidate;
            }
        }

        $stmt = $conn->prepare('SELECT id FROM cities WHERE name = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $cityText);
            if ($stmt->execute()) {
                $result = $stmt->get_result();
                if ($row = $result->fetch_assoc()) {
                    $candidate = isset($row['id']) ? (int)$row['id'] : 0;
                    if ($candidate > 0) {
                        $result->free();
                        $stmt->close();
                        return $candidate;
                    }
                }
                $result->free();
            }
            $stmt->close();
        }

        $metadata = logistics_hub_get_metadata_by_city($cityText);
        if (is_array($metadata)) {
            if (!empty($metadata['feeder_city_id'])) {
                $candidate = (int)$metadata['feeder_city_id'];
                if ($candidate > 0) {
                    return $candidate;
                }
            }
            if (!empty($metadata['hub_city_id']) && !empty($metadata['is_hub_city'])) {
                $candidate = (int)$metadata['hub_city_id'];
                if ($candidate > 0) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}

if (!function_exists('driver_route_assignment_fetch_hub_relation')) {
    /**
     * @return array{hub_city_id:int,offset_days:int}|null
     */
    function driver_route_assignment_fetch_hub_relation(mysqli $conn, int $cityId): ?array
    {
        if ($cityId <= 0) {
            return null;
        }

        $queries = [
            'SELECT hub_city_id, offset_days FROM hub_city_relations '
            . 'WHERE feeder_city_id = ? ORDER BY hub_city_id ASC LIMIT 1',
            'SELECT hub_city_id, offset_days FROM hub_city_relations '
            . 'WHERE hub_city_id = ? AND feeder_city_id = hub_city_id ORDER BY hub_city_id ASC LIMIT 1',
        ];

        foreach ($queries as $sql) {
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                continue;
            }

            $stmt->bind_param('i', $cityId);
            if (!$stmt->execute()) {
                $stmt->close();
                continue;
            }

            $result = $stmt->get_result();
            $row = $result ? $result->fetch_assoc() : false;
            if ($result instanceof mysqli_result) {
                $result->free();
            }
            $stmt->close();

            if (!is_array($row)) {
                continue;
            }

            $hubCityId = isset($row['hub_city_id']) ? (int)$row['hub_city_id'] : 0;
            $offset = isset($row['offset_days']) ? (int)$row['offset_days'] : 0;

            if ($hubCityId > 0) {
                return [
                    'hub_city_id' => $hubCityId,
                    'offset_days' => $offset,
                ];
            }
        }

        return null;
    }
}

if (!function_exists('driver_route_assignment_build_hub_identifier')) {
    function driver_route_assignment_build_hub_identifier(int $hubCityId): string
    {
        return 'city:' . $hubCityId;
    }
}

if (!function_exists('driver_route_assignment_build_signature')) {
    /**
     * @param string[] $warehouses
     */
    function driver_route_assignment_build_signature(array $warehouses): string
    {
        if (empty($warehouses)) {
            return '__none__';
        }

        $normalized = [];
        foreach ($warehouses as $warehouse) {
            $key = driver_route_assignment_normalize_warehouse_key($warehouse);
            if ($key === '') {
                continue;
            }
            $normalized[$key] = $key;
        }

        if (empty($normalized)) {
            return '__none__';
        }

        ksort($normalized, SORT_STRING);
        return implode('|', array_values($normalized));
    }
}

if (!function_exists('driver_route_assignment_format_label')) {
    /**
     * @param string[] $warehouses
     */
    function driver_route_assignment_format_label(array $warehouses): ?string
    {
        if (empty($warehouses)) {
            return null;
        }

        $unique = [];
        foreach ($warehouses as $warehouse) {
            $trimmed = driver_route_assignment_normalize_whitespace($warehouse);
            if ($trimmed === '') {
                continue;
            }
            $unique[$trimmed] = $trimmed;
        }

        if (empty($unique)) {
            return null;
        }

        ksort($unique, SORT_STRING);
        return implode(', ', array_values($unique));
    }
}

if (!function_exists('driver_route_assignment_lookup_route_id')) {
    function driver_route_assignment_lookup_route_id(mysqli $conn, string $hubId, string $routeDate, string $signature): ?int
    {
        $stmt = $conn->prepare('SELECT id FROM routes WHERE hub_id = ? AND departure_date = ? AND warehouse_signature = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('sss', $hubId, $routeDate, $signature);
        if (!$stmt->execute()) {
            $stmt->close();
            return null;
        }

        $result = $stmt->get_result();
        $routeId = null;
        if ($row = $result->fetch_assoc()) {
            $routeId = isset($row['id']) ? (int)$row['id'] : null;
        }
        $result->free();
        $stmt->close();

        return $routeId;
    }
}

if (!function_exists('driver_route_assignment_create_route')) {
    function driver_route_assignment_create_route(mysqli $conn, string $hubId, string $routeDate, string $signature, ?string $label): ?int
    {
        $stmt = $conn->prepare('INSERT INTO routes (hub_id, departure_date, status, warehouse_signature, warehouse_label, total_schedules) VALUES (?, ?, ?, ?, NULLIF(?, \'\'), 0)');
        if (!$stmt) {
            return null;
        }

        $status = 'planned';
        $labelParam = $label ?? '';
        $stmt->bind_param('sssss', $hubId, $routeDate, $status, $signature, $labelParam);
        if (!$stmt->execute()) {
            $stmt->close();
            return null;
        }

        $routeId = (int)$conn->insert_id;
        $stmt->close();
        return $routeId > 0 ? $routeId : null;
    }
}

if (!function_exists('driver_route_assignment_update_label')) {
    function driver_route_assignment_update_label(mysqli $conn, int $routeId, ?string $label): void
    {
        $labelParam = $label ?? '';
        $stmt = $conn->prepare('UPDATE routes SET warehouse_label = NULLIF(?, \'\') WHERE id = ?');
        if (!$stmt) {
            return;
        }

        $stmt->bind_param('si', $labelParam, $routeId);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('driver_route_assignment_ensure_route')) {
    /**
     * @param string[] $warehouses
     */
    function driver_route_assignment_ensure_route(mysqli $conn, string $hubId, string $routeDate, array $warehouses): ?array
    {
        $signature = driver_route_assignment_build_signature($warehouses);
        $label = driver_route_assignment_format_label($warehouses);

        $routeId = driver_route_assignment_lookup_route_id($conn, $hubId, $routeDate, $signature);
        if ($routeId === null) {
            $routeId = driver_route_assignment_create_route($conn, $hubId, $routeDate, $signature, $label);
        } elseif ($label !== null) {
            driver_route_assignment_update_label($conn, $routeId, $label);
        }

        if ($routeId === null) {
            return null;
        }

        return [
            'route_id' => $routeId,
            'warehouse_signature' => $signature,
            'warehouse_label' => $label,
        ];
    }
}

if (!function_exists('driver_route_assignment_calculate')) {
    /**
     * @param string[] $warehouses
     */
    function driver_route_assignment_calculate(mysqli $conn, int $cityId, string $acceptDate, array $warehouses): ?array
    {
        if (empty($warehouses)) {
            return null;
        }

        $cityRecord = driver_route_assignment_fetch_city_record($conn, $cityId);
        if (!is_array($cityRecord)) {
            return null;
        }

        $cityId = isset($cityRecord['id']) ? (int)$cityRecord['id'] : 0;
        if ($cityId <= 0) {
            return null;
        }

        $relation = driver_route_assignment_fetch_hub_relation($conn, $cityId);
        if ($relation !== null) {
            $hubCityId = isset($relation['hub_city_id']) ? (int)$relation['hub_city_id'] : $cityId;
            $offset = isset($relation['offset_days']) ? (int)$relation['offset_days'] : 0;
            if ($hubCityId <= 0) {
                $hubCityId = $cityId;
            }
        } else {
            $hubCityId = $cityId;
            $offset = 0;
        }

        $hubId = driver_route_assignment_build_hub_identifier($hubCityId);

        $accept = DateTimeImmutable::createFromFormat('Y-m-d', $acceptDate);
        if (!($accept instanceof DateTimeImmutable)) {
            try {
                $accept = new DateTimeImmutable($acceptDate);
            } catch (Throwable $e) {
                return null;
            }
        }

        $routeDate = $accept->modify(sprintf('%+d day', $offset));
        if (!($routeDate instanceof DateTimeImmutable)) {
            return null;
        }

        $routeDateText = $routeDate->format('Y-m-d');
        $routeContext = driver_route_assignment_ensure_route($conn, $hubId, $routeDateText, $warehouses);
        if ($routeContext === null) {
            return null;
        }

        return array_merge($routeContext, [
            'hub_id' => $hubId,
            'hub_city_id' => $hubCityId,
            'city_id' => $cityId,
            'route_date' => $routeDateText,
            'offset_days' => $offset,
        ]);
    }
}

if (!function_exists('driver_route_assignment_increment_total')) {
    function driver_route_assignment_increment_total(mysqli $conn, int $routeId): void
    {
        $stmt = $conn->prepare('UPDATE routes SET total_schedules = total_schedules + 1 WHERE id = ?');
        if (!$stmt) {
            return;
        }

        $stmt->bind_param('i', $routeId);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('driver_route_assignment_format_planned_datetime')) {
    function driver_route_assignment_format_planned_datetime(?string $acceptDate, ?string $acceptTime, ?string $deliveryDate): ?string
    {
        $delivery = trim((string)$deliveryDate);
        if ($delivery !== '' && stripos($delivery, '0000-00-00') !== 0) {
            try {
                $deliveryDateTime = new DateTimeImmutable($delivery);
                return $deliveryDateTime->format('Y-m-d') . ' 00:00:00';
            } catch (Throwable $exception) {
                // ignore and fallback to accept date
            }
        }

        $accept = trim((string)$acceptDate);
        if ($accept === '' || stripos($accept, '0000-00-00') === 0) {
            return null;
        }

        $time = trim((string)$acceptTime);
        if ($time === '') {
            $time = '00:00:00';
        } elseif (preg_match('/^\d{2}:\d{2}$/', $time)) {
            $time .= ':00';
        } elseif (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $time)) {
            $time = '00:00:00';
        }

        try {
            $dateTime = new DateTimeImmutable($accept . ' ' . $time);
            return $dateTime->format('Y-m-d H:i:s');
        } catch (Throwable $exception) {
            try {
                $dateOnly = new DateTimeImmutable($accept);
                return $dateOnly->format('Y-m-d') . ' ' . $time;
            } catch (Throwable $ignored) {
                return null;
            }
        }
    }
}

if (!function_exists('driver_route_assignment_schedule_to_segment_status')) {
    function driver_route_assignment_schedule_to_segment_status(string $status): string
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
}

if (!function_exists('driver_route_assignment_next_position')) {
    function driver_route_assignment_next_position(mysqli $conn, int $routeId): int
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
}

if (!function_exists('driver_route_assignment_sync_segment')) {
    function driver_route_assignment_sync_segment(mysqli $conn, int $routeId, int $scheduleId, array $context = []): void
    {
        if ($routeId <= 0 || $scheduleId <= 0) {
            return;
        }

        $offsetDays = (int)($context['offset_days'] ?? 0);

        $plannedDate = isset($context['planned_date']) ? trim((string)$context['planned_date']) : '';
        if ($plannedDate === '' || stripos($plannedDate, '0000-00-00') === 0) {
            $plannedDate = '';
        }

        $position = $context['position'] ?? null;
        if (!is_int($position)) {
            if (is_numeric($position)) {
                $position = (int)$position;
            } else {
                $position = null;
            }
        }
        if ($position === null || $position <= 0) {
            $position = driver_route_assignment_next_position($conn, $routeId);
        }

        $status = isset($context['status']) ? trim((string)$context['status']) : '';
        if ($status === '') {
            $status = 'pending';
        }

        $sql = 'INSERT INTO route_segments (route_id, schedule_id, offset_days, planned_date, position, status) '
            . "VALUES (?, ?, ?, NULLIF(?, ''), ?, ?) "
            . 'ON DUPLICATE KEY UPDATE route_id = VALUES(route_id), offset_days = VALUES(offset_days), '
            . 'planned_date = VALUES(planned_date), position = VALUES(position), status = VALUES(status), '
            . 'updated_at = CURRENT_TIMESTAMP';

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return;
        }

        $plannedParam = $plannedDate;
        $stmt->bind_param('iiisis', $routeId, $scheduleId, $offsetDays, $plannedParam, $position, $status);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('driver_route_assignment_delete_segment')) {
    function driver_route_assignment_delete_segment(mysqli $conn, int $scheduleId): void
    {
        if ($scheduleId <= 0) {
            return;
        }

        $stmt = $conn->prepare('DELETE FROM route_segments WHERE schedule_id = ?');
        if (!$stmt) {
            return;
        }

        $stmt->bind_param('i', $scheduleId);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('driver_route_assignment_aggregate_route_status')) {
    function driver_route_assignment_aggregate_route_status(array $segmentStatuses): string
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
}

if (!function_exists('driver_route_assignment_refresh_route_metadata')) {
    function driver_route_assignment_refresh_route_metadata(mysqli $conn, int $routeId): void
    {
        if ($routeId <= 0) {
            return;
        }

        $stmt = $conn->prepare('SELECT status FROM route_segments WHERE route_id = ?');
        if (!$stmt) {
            return;
        }

        $stmt->bind_param('i', $routeId);
        if (!$stmt->execute()) {
            $stmt->close();
            return;
        }

        $result = $stmt->get_result();
        $statuses = [];
        $total = 0;
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $total++;
                $status = isset($row['status']) ? trim((string)$row['status']) : '';
                if ($status !== '') {
                    $statuses[] = $status;
                }
            }
            $result->free();
        }
        $stmt->close();

        $routeStatus = driver_route_assignment_aggregate_route_status($statuses);

        $updateStmt = $conn->prepare('UPDATE routes SET total_schedules = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        if (!$updateStmt) {
            return;
        }

        $updateStmt->bind_param('isi', $total, $routeStatus, $routeId);
        $updateStmt->execute();
        $updateStmt->close();
    }
}

if (!function_exists('driver_route_assignment_sync_order_routes')) {
    /**
     * Синхронизирует route_id заказов с актуальными значениями из расписаний.
     *
     * @param int[] $scheduleIds
     */
    function driver_route_assignment_sync_order_routes(mysqli $conn, array $scheduleIds): void
    {
        $normalizedIds = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id): bool {
            return $id > 0;
        })));

        if (empty($normalizedIds)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($normalizedIds), '?'));
        $types = str_repeat('i', count($normalizedIds));
        $selectSql = 'SELECT id, route_id FROM schedules WHERE id IN (' . $placeholders . ')';

        $selectStmt = $conn->prepare($selectSql);
        if (!$selectStmt) {
            return;
        }

        $selectParams = $normalizedIds;
        $selectRefs = [];
        foreach ($selectParams as $i => &$value) {
            $selectRefs[$i] = &$selectParams[$i];
        }
        $selectStmt->bind_param($types, ...$selectRefs);
        unset($selectRefs);

        if (!$selectStmt->execute()) {
            $selectStmt->close();
            return;
        }

        $result = $selectStmt->get_result();
        $scheduleRoutes = [];
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $scheduleId = isset($row['id']) ? (int)$row['id'] : 0;
                if ($scheduleId <= 0) {
                    continue;
                }
                $routeId = array_key_exists('route_id', $row) && $row['route_id'] !== null
                    ? (int)$row['route_id']
                    : null;
                $scheduleRoutes[$scheduleId] = $routeId;
            }
            $result->free();
        }
        $selectStmt->close();

        if (empty($scheduleRoutes)) {
            return;
        }

        $groups = [];
        foreach ($scheduleRoutes as $scheduleId => $routeId) {
            $groupKey = $routeId === null ? 'null' : (string)$routeId;
            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'routeId' => $routeId,
                    'scheduleIds' => [],
                ];
            }
            $groups[$groupKey]['scheduleIds'][] = $scheduleId;
        }

        foreach ($groups as $group) {
            $scheduleList = $group['scheduleIds'];
            if (empty($scheduleList)) {
                continue;
            }

            $schedulePlaceholders = implode(',', array_fill(0, count($scheduleList), '?'));
            $scheduleTypes = str_repeat('i', count($scheduleList));

            if ($group['routeId'] === null) {
                $updateSql = 'UPDATE orders SET route_id = NULL WHERE schedule_id IN (' . $schedulePlaceholders . ')';
                $updateStmt = $conn->prepare($updateSql);
                if (!$updateStmt) {
                    continue;
                }

                $updateParams = $scheduleList;
                $updateRefs = [];
                foreach ($updateParams as $i => &$value) {
                    $updateRefs[$i] = &$updateParams[$i];
                }
                $updateStmt->bind_param($scheduleTypes, ...$updateRefs);
                unset($updateRefs);
                $updateStmt->execute();
                $updateStmt->close();
                continue;
            }

            $updateSql = 'UPDATE orders SET route_id = ? WHERE schedule_id IN (' . $schedulePlaceholders . ')';
            $updateStmt = $conn->prepare($updateSql);
            if (!$updateStmt) {
                continue;
            }

            $routeId = (int)$group['routeId'];
            $updateParams = array_merge([$routeId], $scheduleList);
            $updateTypes = 'i' . $scheduleTypes;
            $updateRefs = [];
            foreach ($updateParams as $i => &$value) {
                $updateRefs[$i] = &$updateParams[$i];
            }
            $updateStmt->bind_param($updateTypes, ...$updateRefs);
            unset($updateRefs);
            $updateStmt->execute();
            $updateStmt->close();
        }
    }
}

if (!function_exists('driver_route_assignment_group_pending')) {
    /**
     * Автоматически группирует расписания без маршрутов и синхронизирует сегменты.
     *
     * @return array{
     *     success:bool,
     *     processed_schedules:int,
     *     processed_groups:int,
     *     routes:int[],
     *     skipped:array<int,array<string,string|int>>
     * }
     */
    function driver_route_assignment_group_pending(mysqli $conn): array
    {
        $totalSchedules = 0;
        $processedGroups = 0;
        $routesTouched = [];
        $skipped = [];
        $transactionStarted = false;
        $updateScheduleStmt = null;
        $insertSegmentStmt = null;
        $updateRouteTotalsStmt = null;

        $conn->set_charset('utf8mb4');
        logistics_hub_prime_cache($conn);

        try {
            $schedulesSql = "SELECT id, city, accept_date, accept_time, delivery_date, warehouses, status FROM schedules WHERE route_id IS NULL AND archived = 0";
            $result = $conn->query($schedulesSql);
            if (!$result) {
                throw new RuntimeException('Не удалось получить расписания: ' . $conn->error);
            }

            $groups = [];
            $scheduleIds = [];

            while ($row = $result->fetch_assoc()) {
                $scheduleId = (int)($row['id'] ?? 0);
                if ($scheduleId <= 0) {
                    continue;
                }

                $cityRaw = isset($row['city']) ? (string)$row['city'] : '';
                $cityId = driver_route_assignment_resolve_city_id($conn, $cityRaw);

                $relation = null;
                if ($cityId !== null) {
                    $relation = driver_route_assignment_fetch_hub_relation($conn, $cityId);
                }

                $hubCityId = $cityId ?? 0;
                $offsetDays = 0;
                if ($relation !== null) {
                    $hubCityId = isset($relation['hub_city_id']) ? (int)$relation['hub_city_id'] : $hubCityId;
                    $offsetDays = isset($relation['offset_days']) ? (int)$relation['offset_days'] : 0;
                } else {
                    $metadata = logistics_hub_get_metadata_by_city($cityId ?? $cityRaw);
                    if (is_array($metadata)) {
                        if (!empty($metadata['hub_city_id'])) {
                            $hubCityId = (int)$metadata['hub_city_id'];
                        }
                        if (isset($metadata['offset_days'])) {
                            $offsetDays = (int)$metadata['offset_days'];
                        }
                    }
                }

                if ($hubCityId <= 0 && $cityId !== null) {
                    $hubCityId = $cityId;
                }

                if ($hubCityId <= 0) {
                    $skipped[] = [
                        'id' => $scheduleId,
                        'reason' => 'Не удалось определить хаб для города: ' . $cityRaw,
                    ];
                    continue;
                }

                $acceptDateRaw = trim((string)($row['accept_date'] ?? ''));
                if ($acceptDateRaw === '' || stripos($acceptDateRaw, '0000-00-00') === 0) {
                    $skipped[] = [
                        'id' => $scheduleId,
                        'reason' => 'Некорректная дата приёмки',
                    ];
                    continue;
                }

                $acceptDate = DateTimeImmutable::createFromFormat('Y-m-d', substr($acceptDateRaw, 0, 10));
                if (!($acceptDate instanceof DateTimeImmutable)) {
                    try {
                        $acceptDate = new DateTimeImmutable($acceptDateRaw);
                    } catch (Throwable $e) {
                        $skipped[] = [
                            'id' => $scheduleId,
                            'reason' => 'Не удалось распарсить дату приёмки',
                        ];
                        continue;
                    }
                }

                $routeDate = $acceptDate->modify(sprintf('%+d day', $offsetDays));
                if (!($routeDate instanceof DateTimeImmutable)) {
                    $skipped[] = [
                        'id' => $scheduleId,
                        'reason' => 'Не удалось вычислить дату маршрута',
                    ];
                    continue;
                }
                $routeDateText = $routeDate->format('Y-m-d');

                $warehousesRaw = $row['warehouses'] ?? null;
                $warehouses = driver_route_assignment_prepare_warehouses($warehousesRaw);
                if (empty($warehouses)) {
                    $skipped[] = [
                        'id' => $scheduleId,
                        'reason' => 'Отсутствуют склады',
                    ];
                    continue;
                }

                $signature = driver_route_assignment_build_signature($warehouses);
                $hubId = driver_route_assignment_build_hub_identifier($hubCityId);

                $acceptTimeRaw = trim((string)($row['accept_time'] ?? ''));
                $plannedDateString = $acceptDate->format('Y-m-d') . ' 00:00:00';
                if ($acceptTimeRaw !== '') {
                    $time = $acceptTimeRaw;
                    if (preg_match('/^\d{2}:\d{2}$/', $time)) {
                        $time .= ':00';
                    }
                    if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $time)) {
                        $plannedDateString = $acceptDate->format('Y-m-d') . ' ' . $time;
                    }
                }

                $segmentStatus = driver_route_assignment_schedule_to_segment_status((string)($row['status'] ?? ''));

                $groupKey = implode('::', [$hubId, $routeDateText, $signature]);
                if (!isset($groups[$groupKey])) {
                    $groups[$groupKey] = [
                        'hub_id' => $hubId,
                        'hub_city_id' => $hubCityId,
                        'route_date' => $routeDateText,
                        'warehouses' => $warehouses,
                        'signature' => $signature,
                        'schedules' => [],
                    ];
                }

                $groups[$groupKey]['schedules'][] = [
                    'id' => $scheduleId,
                    'offset_days' => $offsetDays,
                    'planned_date' => $plannedDateString,
                    'segment_status' => $segmentStatus,
                ];

                $scheduleIds[] = $scheduleId;
            }
            $result->free();

            if (empty($groups)) {
                return [
                    'success' => true,
                    'processed_schedules' => 0,
                    'processed_groups' => 0,
                    'routes' => [],
                    'skipped' => $skipped,
                ];
            }

            $existingSegments = [];
            if (!empty($scheduleIds)) {
                $scheduleIds = array_values(array_unique($scheduleIds));
                $placeholders = implode(',', array_fill(0, count($scheduleIds), '?'));
                $types = str_repeat('i', count($scheduleIds));
                $stmt = $conn->prepare('SELECT schedule_id, planned_date, status FROM route_segments WHERE schedule_id IN (' . $placeholders . ')');
                if ($stmt) {
                    $params = $scheduleIds;
                    $refs = [];
                    foreach ($params as $i => $value) {
                        $refs[$i] = &$params[$i];
                    }
                    $stmt->bind_param($types, ...$refs);
                    if ($stmt->execute()) {
                        $res = $stmt->get_result();
                        while ($row = $res->fetch_assoc()) {
                            $sid = (int)($row['schedule_id'] ?? 0);
                            if ($sid > 0) {
                                $existingSegments[$sid] = [
                                    'planned_date' => $row['planned_date'] ?? null,
                                    'status' => $row['status'] ?? null,
                                ];
                            }
                        }
                        $res->free();
                    }
                    $stmt->close();
                }
            }

            if (!$conn->begin_transaction()) {
                throw new RuntimeException('Не удалось начать транзакцию: ' . $conn->error);
            }
            $transactionStarted = true;

            $updateScheduleStmt = $conn->prepare('UPDATE schedules SET route_id = ? WHERE id = ?');
            if (!$updateScheduleStmt) {
                throw new RuntimeException('Не удалось подготовить обновление расписания: ' . $conn->error);
            }

            $insertSegmentStmt = $conn->prepare(
                'INSERT INTO route_segments (route_id, schedule_id, offset_days, planned_date, position, status) '
                . "VALUES (?, ?, ?, NULLIF(?, ''), ?, ?) "
                . 'ON DUPLICATE KEY UPDATE route_id = VALUES(route_id), offset_days = VALUES(offset_days), '
                . 'planned_date = VALUES(planned_date), position = VALUES(position), status = VALUES(status), '
                . 'updated_at = CURRENT_TIMESTAMP'
            );
            if (!$insertSegmentStmt) {
                throw new RuntimeException('Не удалось подготовить сохранение сегмента: ' . $conn->error);
            }

            $updateRouteTotalsStmt = $conn->prepare('UPDATE routes SET total_schedules = (SELECT COUNT(*) FROM route_segments WHERE route_id = ?) WHERE id = ?');
            if (!$updateRouteTotalsStmt) {
                throw new RuntimeException('Не удалось подготовить обновление маршрута: ' . $conn->error);
            }

            $orderSyncScheduleIds = [];

            foreach ($groups as $group) {
                $processedGroups++;
                $hubId = $group['hub_id'];
                $routeDate = $group['route_date'];
                $warehouses = $group['warehouses'];

                $routeContext = driver_route_assignment_ensure_route($conn, $hubId, $routeDate, $warehouses);
                if ($routeContext === null || empty($routeContext['route_id'])) {
                    $skipped[] = [
                        'group' => $hubId . ' ' . $routeDate,
                        'reason' => 'Не удалось создать маршрут',
                    ];
                    continue;
                }

                $routeId = (int)$routeContext['route_id'];
                if ($routeId <= 0) {
                    continue;
                }

                $routesTouched[$routeId] = true;

                $schedules = $group['schedules'];
                usort($schedules, static function (array $a, array $b): int {
                    $timeA = strtotime((string)($a['planned_date'] ?? '')) ?: 0;
                    $timeB = strtotime((string)($b['planned_date'] ?? '')) ?: 0;
                    if ($timeA === $timeB) {
                        return $a['id'] <=> $b['id'];
                    }
                    return $timeA <=> $timeB;
                });

                $position = 1;
                foreach ($schedules as $item) {
                    $scheduleId = (int)$item['id'];
                    if ($scheduleId <= 0) {
                        continue;
                    }

                    $plannedDate = $existingSegments[$scheduleId]['planned_date'] ?? $item['planned_date'];
                    if ($plannedDate === null || trim((string)$plannedDate) === '') {
                        $plannedDate = $item['planned_date'];
                    }

                    $status = $existingSegments[$scheduleId]['status'] ?? $item['segment_status'];
                    if ($status === null || trim((string)$status) === '') {
                        $status = $item['segment_status'];
                    }

                    $offsetDays = (int)$item['offset_days'];

                    $routeIdParam = $routeId;
                    $scheduleIdParam = $scheduleId;
                    $updateScheduleStmt->bind_param('ii', $routeIdParam, $scheduleIdParam);
                    $updateScheduleStmt->execute();

                    $orderSyncScheduleIds[$scheduleId] = true;

                    $plannedParam = $plannedDate === null ? '' : (string)$plannedDate;
                    $statusParam = (string)$status;
                    $insertSegmentStmt->bind_param('iiisis', $routeIdParam, $scheduleIdParam, $offsetDays, $plannedParam, $position, $statusParam);
                    $insertSegmentStmt->execute();

                    $totalSchedules++;
                    $position++;
                }

                $updateRouteTotalsStmt->bind_param('ii', $routeId, $routeId);
                $updateRouteTotalsStmt->execute();
            }

            if (!empty($orderSyncScheduleIds)) {
                driver_route_assignment_sync_order_routes($conn, array_keys($orderSyncScheduleIds));
            }

            $conn->commit();
            $transactionStarted = false;

            return [
                'success' => true,
                'processed_schedules' => $totalSchedules,
                'processed_groups' => $processedGroups,
                'routes' => array_keys($routesTouched),
                'skipped' => array_values($skipped),
            ];
        } catch (Throwable $exception) {
            if ($transactionStarted) {
                try {
                    $conn->rollback();
                } catch (Throwable $rollbackError) {
                    // ignore
                }
                $transactionStarted = false;
            }

            throw $exception;
        } finally {
            if ($updateScheduleStmt instanceof mysqli_stmt) {
                $updateScheduleStmt->close();
            }
            if ($insertSegmentStmt instanceof mysqli_stmt) {
                $insertSegmentStmt->close();
            }
            if ($updateRouteTotalsStmt instanceof mysqli_stmt) {
                $updateRouteTotalsStmt->close();
            }
        }
    }
}
