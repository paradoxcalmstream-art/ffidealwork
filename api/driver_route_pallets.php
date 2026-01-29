<?php
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../driver/driver_service.php';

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

    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method === 'GET') {
        handleGetRoutePallets($conn);
        return;
    }

    if ($method === 'POST') {
        handleSaveRoutePallets($conn);
        return;
    }

    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Метод не поддерживается',
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}

function handleGetRoutePallets(mysqli $conn): void
{
    $scheduleParam = $_GET['schedule_id'] ?? ($_GET['schedule_ids'] ?? '');
    $ids = normalizeScheduleIds($scheduleParam);
    if (empty($ids)) {
        echo json_encode([
            'success' => true,
            'entries' => [],
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    $palletsMap = driver_route_fetch_pallet_map($conn, $ids);
    $conversionMap = driver_route_fetch_pallet_settings($conn, $ids);
    $entries = [];
    foreach ($palletsMap as $scheduleId => $items) {
        $entries[] = [
            'schedule_id' => $scheduleId,
            'warehouses' => array_values($items),
            'boxes_per_pallet' => isset($conversionMap[$scheduleId]) ? $conversionMap[$scheduleId] : null,
        ];
    }

    echo json_encode([
        'success' => true,
        'entries' => $entries,
    ], JSON_UNESCAPED_UNICODE);
}

function handleSaveRoutePallets(mysqli $conn): void
{
    $input = file_get_contents('php://input');
    $payload = json_decode($input, true);
    if (!is_array($payload)) {
        throw new RuntimeException('Некорректное тело запроса.');
    }

    $scheduleId = (int)($payload['schedule_id'] ?? 0);
    if ($scheduleId <= 0) {
        throw new RuntimeException('Некорректный идентификатор рейса.');
    }

    $entries = $payload['entries'] ?? [];
    if (!is_array($entries)) {
        throw new RuntimeException('Список складов должен быть массивом.');
    }

    $normalized = normalizePalletEntries($entries);

    $conversionProvided = false;
    $conversionValue = null;
    $conversionRaw = null;
    foreach (['boxes_per_pallet', 'boxesPerPallet', 'conversion_rate', 'conversionRate'] as $conversionKey) {
        if (array_key_exists($conversionKey, $payload)) {
            $conversionProvided = true;
            $conversionRaw = $payload[$conversionKey];
            break;
        }
    }

    if ($conversionProvided) {
        if ($conversionRaw === '' || $conversionRaw === null) {
            $conversionValue = null;
        } else {
            if (is_string($conversionRaw)) {
                $normalizedValue = str_replace(',', '.', trim($conversionRaw));
            } else {
                $normalizedValue = $conversionRaw;
            }
            if (!is_numeric($normalizedValue)) {
                throw new RuntimeException('Коэффициент паллет указан некорректно.');
            }
            $number = (float)$normalizedValue;
            if ($number <= 0) {
                throw new RuntimeException('Коэффициент паллет должен быть больше нуля.');
            }
            if ($number > 10000) {
                throw new RuntimeException('Коэффициент паллет слишком велик.');
            }
            $conversionValue = $number;
        }
    }

    $scheduleStmt = $conn->prepare('SELECT warehouses FROM schedules WHERE id = ? LIMIT 1');
    if (!$scheduleStmt) {
        throw new RuntimeException('Не удалось получить данные рейса: ' . $conn->error);
    }
    $scheduleStmt->bind_param('i', $scheduleId);
    $scheduleStmt->execute();
    $scheduleRes = $scheduleStmt->get_result();
    $scheduleRow = $scheduleRes ? $scheduleRes->fetch_assoc() : null;
    if ($scheduleRes instanceof mysqli_result) {
        $scheduleRes->free();
    }
    $scheduleStmt->close();

    if (!$scheduleRow) {
        throw new RuntimeException('Рейс не найден.');
    }

    $allowedWarehouses = [];
    foreach (driver_route_extract_warehouses($scheduleRow['warehouses'] ?? '') as $warehouseName) {
        $key = driver_route_normalize_warehouse_key($warehouseName);
        if ($key !== '') {
            $allowedWarehouses[$key] = $warehouseName;
        }
    }

    if (!empty($normalized['upsert']) && empty($allowedWarehouses)) {
        throw new RuntimeException('Для рейса не указан список складов, нельзя сохранить количество паллет.');
    }

    $existingMap = driver_route_fetch_pallet_map($conn, [$scheduleId]);
    $existingEntries = $existingMap[$scheduleId] ?? [];

    $normalizedUpsert = [];
    foreach ($normalized['upsert'] as $entry) {
        $warehouseName = $entry['warehouse'];
        $key = driver_route_normalize_warehouse_key($warehouseName);
        if ($key === '' || !isset($allowedWarehouses[$key])) {
            throw new RuntimeException('Склад "' . $warehouseName . '" не относится к выбранному рейсу.');
        }
        $entry['warehouse'] = $allowedWarehouses[$key];
        $normalizedUpsert[] = $entry;
    }
    $normalized['upsert'] = $normalizedUpsert;

    $existingNameMap = [];
    foreach ($existingEntries as $key => $entry) {
        $name = trim((string)($entry['warehouse'] ?? ''));
        if ($name === '') {
            $name = $key;
        }
        $existingNameMap[$key] = $name;
    }

    $deleteSet = [];
    foreach ($normalized['delete'] as $warehouseName) {
        $key = driver_route_normalize_warehouse_key($warehouseName);
        if ($key === '') {
            continue;
        }
        if (isset($allowedWarehouses[$key])) {
            $deleteSet[$key] = $allowedWarehouses[$key];
            continue;
        }
        if (isset($existingNameMap[$key])) {
            $deleteSet[$key] = $existingNameMap[$key];
            continue;
        }
        throw new RuntimeException('Склад "' . $warehouseName . '" не относится к выбранному рейсу.');
    }
    $normalized['delete'] = array_values($deleteSet);

    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

    $conn->begin_transaction();
    try {
        if (!empty($normalized['upsert'])) {
            $stmt = $conn->prepare('INSERT INTO driver_route_pallets (schedule_id, warehouse, pallets, updated_by, updated_at) '
                . 'VALUES (?, ?, ?, ?, NOW()) '
                . 'ON DUPLICATE KEY UPDATE pallets = VALUES(pallets), updated_by = VALUES(updated_by), updated_at = NOW()');
            if (!$stmt) {
                throw new RuntimeException('Не удалось подготовить запрос сохранения: ' . $conn->error);
            }
            foreach ($normalized['upsert'] as $entry) {
                $warehouse = $entry['warehouse'];
                $pallets = $entry['pallets'];
                $stmt->bind_param('isii', $scheduleId, $warehouse, $pallets, $userId);
                $stmt->execute();
            }
            $stmt->close();
        }

        if (!empty($normalized['delete'])) {
            $placeholders = implode(',', array_fill(0, count($normalized['delete']), '?'));
            $types = 'i' . str_repeat('s', count($normalized['delete']));
            $params = [$scheduleId];
            foreach ($normalized['delete'] as $warehouse) {
                $params[] = $warehouse;
            }
            $stmt = $conn->prepare("DELETE FROM driver_route_pallets WHERE schedule_id = ? AND warehouse IN ($placeholders)");
            if (!$stmt) {
                throw new RuntimeException('Не удалось подготовить запрос удаления: ' . $conn->error);
            }
            bindParams($stmt, $types, $params);
            $stmt->execute();
            $stmt->close();
        }

        if ($conversionProvided) {
            driver_route_save_boxes_per_pallet($conn, $scheduleId, $conversionValue, $userId);
        }

        $conn->commit();
    } catch (Throwable $exception) {
        $conn->rollback();
        throw $exception;
    }

    $updatedMap = driver_route_fetch_pallet_map($conn, [$scheduleId]);
    $warehouses = array_values($updatedMap[$scheduleId] ?? []);
    $conversionSettings = driver_route_fetch_pallet_settings($conn, [$scheduleId]);
    $updatedConversion = $conversionSettings[$scheduleId] ?? null;

    echo json_encode([
        'success' => true,
        'schedule_id' => $scheduleId,
        'warehouses' => $warehouses,
        'boxes_per_pallet' => $updatedConversion,
    ], JSON_UNESCAPED_UNICODE);
}

function normalizeScheduleIds($value): array
{
    if (is_array($value)) {
        $values = $value;
    } elseif (is_string($value)) {
        $values = preg_split('/[\s,;]+/', $value);
    } else {
        $values = [$value];
    }

    $ids = [];
    foreach ($values as $item) {
        $id = (int)$item;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

function normalizePalletEntries(array $entries): array
{
    $upsert = [];
    $delete = [];
    $seen = [];

    foreach ($entries as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $warehouse = trim((string)($entry['warehouse'] ?? $entry['name'] ?? ''));
        if ($warehouse === '') {
            throw new RuntimeException('Название склада не может быть пустым.');
        }
        $key = driver_route_normalize_warehouse_key($warehouse);
        if ($key === '') {
            throw new RuntimeException('Название склада указано некорректно.');
        }
        if (isset($seen[$key])) {
            throw new RuntimeException('Склад "' . $warehouse . '" указан несколько раз.');
        }
        $seen[$key] = true;

        $value = $entry['pallets'] ?? $entry['value'] ?? null;
        if ($value === '' || $value === null) {
            $delete[] = $warehouse;
            continue;
        }
        if (!is_numeric($value)) {
            throw new RuntimeException('Количество паллет для склада "' . $warehouse . '" должно быть числом.');
        }
        $number = (float)$value;
        if ($number < 0) {
            throw new RuntimeException('Количество паллет не может быть отрицательным для склада "' . $warehouse . '".');
        }
        if ($number > 10000) {
            throw new RuntimeException('Количество паллет слишком велико для склада "' . $warehouse . '".');
        }
        $pallets = (int)round($number);
        $upsert[] = [
            'warehouse' => $warehouse,
            'pallets' => $pallets,
        ];
    }

    return [
        'upsert' => $upsert,
        'delete' => $delete,
    ];
}
