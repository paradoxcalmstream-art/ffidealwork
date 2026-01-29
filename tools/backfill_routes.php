<?php

declare(strict_types=1);

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);

require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../driver/route_hub_service.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/**
 * @param mixed $raw
 * @return string[]
 */
function backfill_parse_warehouses($raw): array
{
    if ($raw === null) {
        return [];
    }

    if (is_array($raw)) {
        $list = [];
        foreach ($raw as $value) {
            if (is_string($value)) {
                $name = trim($value);
                if ($name !== '') {
                    $list[] = $name;
                }
                continue;
            }
            if (is_array($value)) {
                $name = isset($value['name']) ? trim((string)$value['name']) : '';
                if ($name !== '') {
                    $list[] = $name;
                }
            }
        }
        return array_values(array_unique($list, SORT_STRING));
    }

    $text = trim((string)$raw);
    if ($text === '') {
        return [];
    }

    if ($text[0] === '[') {
        $decoded = json_decode($text, true);
        if (is_array($decoded)) {
            return backfill_parse_warehouses($decoded);
        }
    }

    $parts = preg_split('/[\n;,]+/u', $text);
    if (!is_array($parts)) {
        return [];
    }

    $list = [];
    foreach ($parts as $part) {
        $name = trim((string)$part);
        if ($name !== '') {
            $list[] = $name;
        }
    }

    return array_values(array_unique($list, SORT_STRING));
}

function backfill_normalize_warehouse_key(string $name): string
{
    $normalized = mb_strtolower(trim($name), 'UTF-8');
    if ($normalized === '') {
        return '';
    }

    $normalized = preg_replace('/\s+/u', ' ', $normalized);
    if (!is_string($normalized)) {
        return '';
    }

    return $normalized;
}

function backfill_build_warehouse_signature(array $warehouses): string
{
    if (empty($warehouses)) {
        return '__none__';
    }

    $normalized = [];
    foreach ($warehouses as $warehouse) {
        $key = backfill_normalize_warehouse_key($warehouse);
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

function backfill_format_warehouse_label(array $warehouses): ?string
{
    if (empty($warehouses)) {
        return null;
    }

    $unique = [];
    foreach ($warehouses as $warehouse) {
        $name = trim($warehouse);
        if ($name === '') {
            continue;
        }
        $unique[$name] = $name;
    }

    if (empty($unique)) {
        return null;
    }

    ksort($unique, SORT_STRING);
    return implode(', ', array_values($unique));
}

function backfill_parse_datetime(?string $value): ?DateTimeImmutable
{
    $trimmed = trim((string)$value);
    if ($trimmed === '' || stripos($trimmed, '0000-00-00') === 0) {
        return null;
    }

    try {
        return new DateTimeImmutable($trimmed);
    } catch (Exception $e) {
        return null;
    }
}

function backfill_resolve_schedule_date(array $row): ?DateTimeImmutable
{
    $delivery = backfill_parse_datetime($row['delivery_date'] ?? null);
    if ($delivery instanceof DateTimeImmutable) {
        return $delivery;
    }

    $accept = backfill_parse_datetime($row['accept_date'] ?? null);
    if ($accept instanceof DateTimeImmutable) {
        return $accept;
    }

    return null;
}

function backfill_schedule_to_segment_status(string $status): string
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

function backfill_aggregate_route_status(array $segmentStatuses): string
{
    if (empty($segmentStatuses)) {
        return 'planned';
    }

    $unique = array_values(array_unique($segmentStatuses, SORT_STRING));

    if (in_array('in_progress', $unique, true)) {
        return 'in_progress';
    }

    if (in_array('pending', $unique, true)) {
        return 'planned';
    }

    $onlyCancelled = count($unique) === 1 && $unique[0] === 'cancelled';
    if ($onlyCancelled) {
        return 'cancelled';
    }

    $onlyCompleted = count($unique) === 1 && $unique[0] === 'completed';
    if ($onlyCompleted) {
        return 'completed';
    }

    if (in_array('completed', $unique, true) && in_array('cancelled', $unique, true)) {
        return 'in_progress';
    }

    return 'planned';
}

function backfill_normalize_hub_id(?array $metadata): string
{
    if ($metadata === null) {
        return 'unknown';
    }

    $hubId = isset($metadata['hub_id']) ? trim((string)$metadata['hub_id']) : '';
    if ($hubId === '') {
        return 'unknown';
    }

    return $hubId;
}

function backfill_resolve_offset_days(?array $metadata): int
{
    if ($metadata === null) {
        return 0;
    }

    return isset($metadata['offset_days']) ? (int)$metadata['offset_days'] : 0;
}

function backfill_route_date(DateTimeImmutable $scheduleDate, int $offsetDays): DateTimeImmutable
{
    $base = $scheduleDate->setTime(0, 0, 0);
    if ($offsetDays === 0) {
        return $base;
    }

    $modifier = sprintf('%+d day', -$offsetDays);
    return $base->modify($modifier);
}

function backfill_resolve_planned_date(array $row, ?DateTimeImmutable $fallback): ?DateTimeImmutable
{
    $accept = backfill_parse_datetime($row['accept_date'] ?? null);
    if ($accept instanceof DateTimeImmutable) {
        return $accept;
    }

    return $fallback;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    fwrite(STDERR, "Не удалось получить подключение к базе данных.\n");
    exit(1);
}

$conn->set_charset('utf8mb4');

try {
    $conn->begin_transaction();

    $sql = 'SELECT id, city, warehouses, accept_date, delivery_date, status, route_id FROM schedules';
    $result = $conn->query($sql);

    $groups = [];
    while ($row = $result->fetch_assoc()) {
        $scheduleId = (int)($row['id'] ?? 0);
        if ($scheduleId <= 0) {
            continue;
        }

        $scheduleDate = backfill_resolve_schedule_date($row);
        if (!($scheduleDate instanceof DateTimeImmutable)) {
            continue;
        }

        $city = $row['city'] ?? null;
        $metadata = logistics_hub_get_metadata_by_city($city);
        $hubId = backfill_normalize_hub_id($metadata);
        $offsetDays = backfill_resolve_offset_days($metadata);
        $routeDate = backfill_route_date($scheduleDate, $offsetDays);

        $warehouses = backfill_parse_warehouses($row['warehouses'] ?? null);
        $signature = backfill_build_warehouse_signature($warehouses);
        $label = backfill_format_warehouse_label($warehouses);

        $groupKey = implode('|', [$hubId, $routeDate->format('Y-m-d'), $signature]);
        if (!isset($groups[$groupKey])) {
            $groups[$groupKey] = [
                'hub_id' => $hubId,
                'route_date' => $routeDate,
                'warehouse_signature' => $signature,
                'warehouse_label' => $label,
                'warehouses' => $warehouses,
                'schedules' => [],
            ];
        }

        $plannedDate = backfill_resolve_planned_date($row, $scheduleDate);
        $segmentStatus = backfill_schedule_to_segment_status($row['status'] ?? '');

        $groups[$groupKey]['schedules'][] = [
            'id' => $scheduleId,
            'planned_date' => $plannedDate,
            'offset_days' => $offsetDays,
            'segment_status' => $segmentStatus,
            'schedule_date' => $scheduleDate,
            'metadata' => $metadata,
        ];
    }

    $result->free();

    $selectRoute = $conn->prepare('SELECT id FROM routes WHERE hub_id = ? AND departure_date = ? AND warehouse_signature = ? LIMIT 1');
    $insertRoute = $conn->prepare('INSERT INTO routes (hub_id, departure_date, status, warehouse_signature, warehouse_label, total_schedules) VALUES (?, ?, ?, ?, NULLIF(?, \'\'), ?)');
    $updateRoute = $conn->prepare('UPDATE routes SET status = ?, warehouse_label = NULLIF(?, \'\'), total_schedules = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $updateSchedule = $conn->prepare('UPDATE schedules SET route_id = ? WHERE id = ?');
    $insertSegment = $conn->prepare(
        'INSERT INTO route_segments (route_id, schedule_id, offset_days, planned_date, position, status) '
        . 'VALUES (?, ?, ?, NULLIF(?, \'\'), ?, ?) '
        . 'ON DUPLICATE KEY UPDATE route_id = VALUES(route_id), offset_days = VALUES(offset_days), '
        . 'planned_date = VALUES(planned_date), position = VALUES(position), status = VALUES(status), '
        . 'updated_at = CURRENT_TIMESTAMP'
    );
    $countSegments = $conn->prepare('SELECT COUNT(*) AS cnt FROM route_segments WHERE route_id = ?');

    $createdRoutes = 0;
    $updatedRoutes = 0;
    $linkedSchedules = 0;

    foreach ($groups as $group) {
        $hubId = $group['hub_id'];
        $routeDate = $group['route_date']->format('Y-m-d');
        $signature = $group['warehouse_signature'];
        $label = $group['warehouse_label'];
        $labelParam = $label ?? '';
        $schedules = $group['schedules'];

        if (empty($schedules)) {
            continue;
        }

        usort($schedules, static function (array $a, array $b): int {
            $aTime = $a['planned_date'] instanceof DateTimeImmutable ? $a['planned_date']->getTimestamp() : ($a['schedule_date'] instanceof DateTimeImmutable ? $a['schedule_date']->getTimestamp() : 0);
            $bTime = $b['planned_date'] instanceof DateTimeImmutable ? $b['planned_date']->getTimestamp() : ($b['schedule_date'] instanceof DateTimeImmutable ? $b['schedule_date']->getTimestamp() : 0);
            if ($aTime === $bTime) {
                return $a['id'] <=> $b['id'];
            }
            return $aTime <=> $bTime;
        });

        $statusList = [];
        foreach ($schedules as $item) {
            $statusList[] = $item['segment_status'];
        }
        $routeStatus = backfill_aggregate_route_status($statusList);

        $routeId = null;
        $selectRoute->bind_param('sss', $hubId, $routeDate, $signature);
        $selectRoute->execute();
        $routeRes = $selectRoute->get_result();
        if ($row = $routeRes->fetch_assoc()) {
            $routeId = (int)$row['id'];
        }
        $routeRes->free();

        if ($routeId === null) {
            $total = count($schedules);
            $insertRoute->bind_param('sssssi', $hubId, $routeDate, $routeStatus, $signature, $labelParam, $total);
            $insertRoute->execute();
            $routeId = (int)$conn->insert_id;
            $createdRoutes++;
        } else {
            $total = count($schedules);
            $updateRoute->bind_param('ssii', $routeStatus, $labelParam, $total, $routeId);
            $updateRoute->execute();
            $updatedRoutes++;
        }

        $position = 1;
        foreach ($schedules as $item) {
            $scheduleId = $item['id'];
            $offsetDays = $item['offset_days'];
            $segmentStatus = $item['segment_status'];
            $plannedDate = $item['planned_date'] instanceof DateTimeImmutable ? $item['planned_date']->format('Y-m-d H:i:s') : ($item['schedule_date'] instanceof DateTimeImmutable ? $item['schedule_date']->format('Y-m-d H:i:s') : null);
            $plannedDateString = $plannedDate ?? $group['route_date']->format('Y-m-d 00:00:00');

            $updateSchedule->bind_param('ii', $routeId, $scheduleId);
            $updateSchedule->execute();

            $insertSegment->bind_param('iiisis', $routeId, $scheduleId, $offsetDays, $plannedDateString, $position, $segmentStatus);
            $insertSegment->execute();

            $linkedSchedules++;
            $position++;
        }

        $countSegments->bind_param('i', $routeId);
        $countSegments->execute();
        $countRes = $countSegments->get_result();
        $countRow = $countRes->fetch_assoc();
        $segmentTotal = isset($countRow['cnt']) ? (int)$countRow['cnt'] : 0;
        $countRes->free();

        $labelTotalParam = $label ?? '';
        $updateRoute->bind_param('ssii', $routeStatus, $labelTotalParam, $segmentTotal, $routeId);
        $updateRoute->execute();
    }

    $conn->commit();

    printf(
        "Готово. Создано маршрутов: %d, обновлено маршрутов: %d, связанных расписаний: %d\n",
        $createdRoutes,
        $updatedRoutes,
        $linkedSchedules
    );
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, 'Ошибка: ' . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    if (isset($selectRoute)) {
        $selectRoute->close();
    }
    if (isset($insertRoute)) {
        $insertRoute->close();
    }
    if (isset($updateRoute)) {
        $updateRoute->close();
    }
    if (isset($updateSchedule)) {
        $updateSchedule->close();
    }
    if (isset($insertSegment)) {
        $insertSegment->close();
    }
    if (isset($countSegments)) {
        $countSegments->close();
    }
    $conn->close();
}
