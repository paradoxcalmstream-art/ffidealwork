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

if (!defined('FF_DRIVER_SHIPMENTS_SKIP_AUTO_RUN')) {
    try {
        requireLogin();
        requireRole(['admin']);

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            handleGet($conn);
            return;
        }

        if ($method === 'POST') {
            handlePost($conn);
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
}

function handleGet(mysqli $conn): void
{
    $city = trim((string)($_GET['city'] ?? ''));
    $warehouse = trim((string)($_GET['warehouse'] ?? ''));
    $status = $_GET['status'] ?? '';
    $dateFrom = trim((string)($_GET['date_from'] ?? ''));
    $dateTo = trim((string)($_GET['date_to'] ?? ''));
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 200;

    if ($limit <= 0) {
        $limit = 200;
    } elseif ($limit > 1000) {
        $limit = 1000;
    }

    $conditions = ['archived = 0'];
    $params = [];
    $types = '';

    if ($city !== '') {
        $conditions[] = 'city = ?';
        $params[] = $city;
        $types .= 's';
    }

    if ($warehouse !== '') {
        $conditions[] = 'warehouses = ?';
        $params[] = $warehouse;
        $types .= 's';
    }

    $statusList = [];
    if (is_array($status)) {
        $statusList = array_filter(array_map('trim', $status), static function ($value) {
            return $value !== '';
        });
    } elseif ($status !== '') {
        $parts = explode(',', (string)$status);
        foreach ($parts as $part) {
            $value = trim($part);
            if ($value !== '') {
                $statusList[] = $value;
            }
        }
    }

    if (!empty($statusList)) {
        $placeholders = implode(',', array_fill(0, count($statusList), '?'));
        $conditions[] = 'status IN (' . $placeholders . ')';
        foreach ($statusList as $statusValue) {
            $params[] = $statusValue;
            $types .= 's';
        }
    }

    if ($dateFrom !== '') {
        $conditions[] = 'DATE(accept_date) >= ?';
        $params[] = $dateFrom;
        $types .= 's';
    }

    if ($dateTo !== '') {
        $conditions[] = 'DATE(accept_date) <= ?';
        $params[] = $dateTo;
        $types .= 's';
    }

    $sql = 'SELECT id, city, warehouses, accept_date, delivery_date, status, driver_name, driver_phone, car_number, car_brand, '
        . 'unloading_gate, driver_comment, driver_message_at FROM schedules';

    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $sql .= ' ORDER BY accept_date DESC, id DESC LIMIT ' . $limit;

    if ($types !== '') {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Не удалось подготовить запрос: ' . $conn->error);
        }
        bindParams($stmt, $types, $params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($sql);
    }

    if (!$result) {
        throw new RuntimeException('Ошибка при выполнении запроса: ' . $conn->error);
    }

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = [
            'id' => (int)$row['id'],
            'city' => $row['city'],
            'warehouse' => $row['warehouses'],
            'accept_date' => $row['accept_date'],
            'delivery_date' => $row['delivery_date'],
            'status' => $row['status'],
            'driver' => [
                'name' => $row['driver_name'],
                'phone' => $row['driver_phone'],
                'car_number' => $row['car_number'],
                'car_brand' => $row['car_brand'],
            ],
            'unloading_gate' => $row['unloading_gate'] ?? null,
            'driver_comment' => $row['driver_comment'] ?? null,
            'driver_message_at' => $row['driver_message_at'] ?? null,
        ];
    }

    if (isset($stmt)) {
        $stmt->close();
    }

    echo json_encode([
        'success' => true,
        'schedules' => $rows,
    ], JSON_UNESCAPED_UNICODE);
}

function handlePost(mysqli $conn, ?array $overridePayload = null): void
{
    $payload = $overridePayload;
    if ($payload === null) {
        $input = file_get_contents('php://input');
        $payload = json_decode($input, true);
    }

    if (!is_array($payload)) {
        throw new RuntimeException('Некорректное тело запроса');
    }

    $result = assignDriverSchedules($conn, $payload);

    echo json_encode($result, JSON_UNESCAPED_UNICODE);
}

function assignDriverSchedules(mysqli $conn, array $payload): array
{
    $rawDriverId = $payload['driver_id'] ?? null;
    $rawDriverRecordId = $payload['driver_record_id'] ?? null;
    $rawDriverAccountId = $payload['driver_account_id'] ?? null;
    $scheduleIds = $payload['schedule_ids'] ?? [];
    $rawRouteId = $payload['route_id'] ?? null;

    if (!is_array($scheduleIds)) {
        throw new RuntimeException('Параметр schedule_ids должен быть массивом');
    }

    $scheduleIds = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id) {
        return $id > 0;
    })));

    if (empty($scheduleIds)) {
        throw new RuntimeException('Список расписаний пуст');
    }

    $routeId = 0;
    if ($rawRouteId !== null) {
        if (is_string($rawRouteId)) {
            $trimmed = trim($rawRouteId);
            if ($trimmed !== '') {
                if (!ctype_digit($trimmed)) {
                    throw new RuntimeException('Некорректный идентификатор маршрута');
                }
                $routeId = (int)$trimmed;
            }
        } elseif (is_int($rawRouteId) || is_float($rawRouteId) || is_numeric($rawRouteId)) {
            $routeId = (int)$rawRouteId;
        } elseif ($rawRouteId !== '') {
            throw new RuntimeException('Некорректный идентификатор маршрута');
        }

        if ($routeId < 0) {
            $routeId = 0;
        }
    }

    $driverRecordId = driver_shipments_normalize_positive_int($rawDriverRecordId);
    $driverAccountId = driver_shipments_normalize_positive_int($rawDriverAccountId);

    if ($driverRecordId === null && $driverAccountId === null) {
        $driverRecordId = driver_shipments_normalize_positive_int($rawDriverId);
    }

    $clearMode = ($driverRecordId === null && $driverAccountId === null);

    $driverProfile = null;
    if (!$clearMode) {
        if ($driverAccountId !== null) {
            $driverProfile = loadDriverProfileFromAccount($conn, $driverAccountId);
        } elseif ($driverRecordId !== null) {
            $driverProfile = loadDriverProfile($conn, $driverRecordId);
        } else {
            throw new RuntimeException('Не удалось определить водителя');
        }
    }

    $conn->begin_transaction();

    try {
        $placeholders = implode(',', array_fill(0, count($scheduleIds), '?'));
        $stmt = $conn->prepare('SELECT id, status, driver_name, route_id FROM schedules WHERE archived = 0 AND id IN (' . $placeholders . ') FOR UPDATE');
        if (!$stmt) {
            throw new RuntimeException('Не удалось подготовить запрос блокировки: ' . $conn->error);
        }
        $types = str_repeat('i', count($scheduleIds));
        bindParams($stmt, $types, $scheduleIds);
        $stmt->execute();
        $result = $stmt->get_result();

        $existing = [];
        while ($row = $result->fetch_assoc()) {
            $scheduleId = (int)$row['id'];
            $routeForSchedule = isset($row['route_id']) ? (int)$row['route_id'] : 0;
            if ($routeForSchedule <= 0) {
                $routeForSchedule = 0;
            }
            if ($routeId > 0 && $routeForSchedule > 0 && $routeForSchedule !== $routeId) {
                throw new RuntimeException('Некоторые отправления не принадлежат указанному маршруту.');
            }
            $row['route_id'] = $routeForSchedule > 0 ? $routeForSchedule : null;
            $existing[$scheduleId] = $row;
        }
        $stmt->close();

        $allowedStatuses = getDriverAllowedStatuses();

        $processed = [];
        $skipped = [];
        $released = [];
        $routeIdsForAssignment = [];
        $routeIdsForReset = [];

        foreach ($scheduleIds as $scheduleId) {
            if (!isset($existing[$scheduleId])) {
                $skipped[] = $scheduleId;
                continue;
            }

            $row = $existing[$scheduleId];
            $status = $row['status'];
            $scheduleRouteId = isset($row['route_id']) ? (int)$row['route_id'] : 0;

            if (!in_array($status, $allowedStatuses, true)) {
                $skipped[] = $scheduleId;
                continue;
            }

            if ($clearMode) {
                releaseDriverSchedules($conn, [$scheduleId]);
                $processed[] = $scheduleId;
                if (!in_array($scheduleId, $released, true)) {
                    $released[] = $scheduleId;
                }
                if ($scheduleRouteId > 0) {
                    $routeIdsForReset[$scheduleRouteId] = $scheduleRouteId;
                }
                continue;
            }

            $currentDriverName = normalizeDriverValue($row['driver_name'] ?? null);
            $newDriverName = $driverProfile['driver_name'];

            if ($currentDriverName !== '' && $currentDriverName !== normalizeDriverValue($newDriverName)) {
                releaseDriverSchedules($conn, [$scheduleId], $currentDriverName);
                if (!in_array($scheduleId, $released, true)) {
                    $released[] = $scheduleId;
                }
                if ($scheduleRouteId > 0) {
                    $routeIdsForReset[$scheduleRouteId] = $scheduleRouteId;
                }
            }

            $updateStmt = $conn->prepare('UPDATE schedules SET driver_name = ?, driver_phone = ?, car_number = ?, car_brand = ? WHERE id = ?');
            if (!$updateStmt) {
                throw new RuntimeException('Не удалось подготовить запрос обновления: ' . $conn->error);
            }
            $updateStmt->bind_param(
                'ssssi',
                $driverProfile['driver_name'],
                $driverProfile['driver_phone'],
                $driverProfile['car_number'],
                $driverProfile['car_brand'],
                $scheduleId
            );
            $updateStmt->execute();
            $processed[] = $scheduleId;
            if ($scheduleRouteId > 0) {
                $routeIdsForAssignment[$scheduleRouteId] = $scheduleRouteId;
            }
            $updateStmt->close();
        }

        if (!empty($processed)) {
            if ($clearMode) {
                if ($routeId > 0) {
                    $routeIdsForReset[$routeId] = $routeId;
                }
                if (!empty($routeIdsForReset)) {
                    updateRoutesDriverId($conn, array_values($routeIdsForReset), null);
                }
            } else {
                if ($routeId > 0) {
                    $routeIdsForAssignment[$routeId] = $routeId;
                }
                if (!empty($routeIdsForAssignment)) {
                    $routeDriverId = isset($driverProfile['driver_id']) ? (int)$driverProfile['driver_id'] : null;
                    if ($routeDriverId !== null && $routeDriverId <= 0) {
                        $routeDriverId = null;
                    }
                    updateRoutesDriverId($conn, array_values($routeIdsForAssignment), $routeDriverId);
                }
            }
        }

        $conn->commit();

        if (!empty($released)) {
            cleanupDriverRouteSequence($conn, $released);
        }

        if (!$clearMode && $driverProfile !== null) {
            $chatId = resolveDriverChatId($conn, $driverProfile);
            $currentAssignments = fetchDriverAssignments($conn, $driverProfile['driver_name']);
            driver_sync_route_sequence($chatId, $currentAssignments);
            driver_clear_route_payload($chatId, $released);
        }

        return [
            'success' => true,
            'processed_ids' => $processed,
            'skipped_ids' => $skipped,
        ];
    } catch (Throwable $exception) {
        $conn->rollback();
        throw $exception;
    }
}

function loadDriverProfile(mysqli $conn, int $driverId): array
{
    $sql = <<<SQL
        SELECT
            d.id AS driver_id,
            d.name AS driver_name_primary,
            d.phone AS driver_phone_primary,
            d.car_number AS driver_car_number_primary,
            d.telegram_id AS driver_telegram_id,
            COALESCE(u_chat.id, u_id.id) AS account_id,
            COALESCE(u_chat.phone, u_id.phone) AS account_phone,
            COALESCE(u_chat.email, u_id.email) AS account_email,
            COALESCE(u_chat.telegram_id, u_id.telegram_id) AS account_telegram_id,
            td.chat_id AS telegram_chat_id,
            td.driver_name AS telegram_driver_name,
            td.driver_phone AS telegram_driver_phone,
            td.car_number AS telegram_car_number,
            td.car_brand AS telegram_car_brand,
            dr.chat_id AS registration_chat_id,
            dr.fio AS registration_fio,
            dr.phone AS registration_phone,
            dr.car_number AS registration_car_number,
            dr.car_brand AS registration_car_brand
        FROM drivers d
        LEFT JOIN usersff u_chat ON u_chat.telegram_id = d.telegram_id
        LEFT JOIN usersff u_id ON u_id.id = d.telegram_id
        LEFT JOIN telegram_drivers td ON td.chat_id = COALESCE(
            d.telegram_id,
            u_chat.telegram_id,
            u_id.telegram_id,
            u_chat.id,
            u_id.id
        )
        LEFT JOIN driver_registration dr ON dr.chat_id = COALESCE(
            d.telegram_id,
            u_chat.telegram_id,
            u_id.telegram_id,
            u_chat.id,
            u_id.id
        )
        WHERE d.id = ?
        LIMIT 1
    SQL;

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Не удалось подготовить запрос профиля водителя: ' . $conn->error);
    }
    $stmt->bind_param('i', $driverId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$row) {
        throw new RuntimeException('Водитель не найден');
    }

    return buildDriverProfilePayload($row);
}

function loadDriverProfileFromAccount(mysqli $conn, int $accountId): array
{
    $sql = <<<SQL
        SELECT
            d.id AS driver_id,
            d.name AS driver_name_primary,
            d.phone AS driver_phone_primary,
            d.car_number AS driver_car_number_primary,
            d.telegram_id AS driver_telegram_id,
            u.id AS account_id,
            u.phone AS account_phone,
            u.email AS account_email,
            u.telegram_id AS account_telegram_id,
            td.chat_id AS telegram_chat_id,
            td.driver_name AS telegram_driver_name,
            td.driver_phone AS telegram_driver_phone,
            td.car_number AS telegram_car_number,
            td.car_brand AS telegram_car_brand,
            dr.chat_id AS registration_chat_id,
            dr.fio AS registration_fio,
            dr.phone AS registration_phone,
            dr.car_number AS registration_car_number,
            dr.car_brand AS registration_car_brand
        FROM usersff u
        LEFT JOIN drivers d ON (
            (u.telegram_id IS NOT NULL AND u.telegram_id <> '' AND d.telegram_id = u.telegram_id)
            OR d.telegram_id = u.id
            OR (u.phone IS NOT NULL AND u.phone <> '' AND d.phone = u.phone)
        )
        LEFT JOIN telegram_drivers td ON (
            (u.telegram_id IS NOT NULL AND u.telegram_id <> '' AND td.chat_id = u.telegram_id)
            OR td.chat_id = u.id
        )
        LEFT JOIN driver_registration dr ON (
            (u.telegram_id IS NOT NULL AND u.telegram_id <> '' AND dr.chat_id = u.telegram_id)
            OR dr.chat_id = u.id
        )
        WHERE u.id = ?
        LIMIT 1
    SQL;

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Не удалось подготовить запрос профиля аккаунта водителя: ' . $conn->error);
    }
    $stmt->bind_param('i', $accountId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$row) {
        throw new RuntimeException('Водитель не найден');
    }

    return buildDriverProfilePayload($row);
}

function buildDriverProfilePayload(array $row): array
{
    $driverId = isset($row['driver_id']) ? (int)$row['driver_id'] : null;
    if ($driverId !== null && $driverId <= 0) {
        $driverId = null;
    }

    $profileNameCandidates = [
        normalizeDriverValue($row['driver_name_primary'] ?? ''),
        normalizeDriverValue($row['telegram_driver_name'] ?? ''),
        normalizeDriverValue($row['registration_fio'] ?? ''),
    ];
    $profileName = '';
    foreach ($profileNameCandidates as $candidate) {
        if ($candidate !== '') {
            $profileName = $candidate;
            break;
        }
    }

    $profilePhoneCandidates = [
        normalizeDriverValue($row['driver_phone_primary'] ?? ''),
        normalizeDriverValue($row['telegram_driver_phone'] ?? ''),
        normalizeDriverValue($row['registration_phone'] ?? ''),
        normalizeDriverValue($row['account_phone'] ?? ''),
    ];
    $profilePhone = '';
    foreach ($profilePhoneCandidates as $candidate) {
        if ($candidate !== '') {
            $profilePhone = $candidate;
            break;
        }
    }

    $profileCarNumberCandidates = [
        normalizeDriverValue($row['driver_car_number_primary'] ?? ''),
        normalizeDriverValue($row['telegram_car_number'] ?? ''),
        normalizeDriverValue($row['registration_car_number'] ?? ''),
    ];
    $profileCarNumber = '';
    foreach ($profileCarNumberCandidates as $candidate) {
        if ($candidate !== '') {
            $profileCarNumber = $candidate;
            break;
        }
    }

    $profileCarBrandCandidates = [
        normalizeDriverValue($row['telegram_car_brand'] ?? ''),
        normalizeDriverValue($row['registration_car_brand'] ?? ''),
    ];
    $profileCarBrand = '';
    foreach ($profileCarBrandCandidates as $candidate) {
        if ($candidate !== '') {
            $profileCarBrand = $candidate;
            break;
        }
    }

    if ($profileName === '' || $profilePhone === '' || $profileCarNumber === '' || $profileCarBrand === '') {
        throw new RuntimeException('Профиль водителя заполнен не полностью');
    }

    $accountId = isset($row['account_id']) ? (int)$row['account_id'] : null;
    if ($accountId !== null && $accountId <= 0) {
        $accountId = null;
    }

    $chatIdCandidates = [
        $row['telegram_chat_id'] ?? null,
        $row['driver_telegram_id'] ?? null,
        $row['account_telegram_id'] ?? null,
        $row['registration_chat_id'] ?? null,
        $accountId,
    ];
    $resolvedChatId = null;
    foreach ($chatIdCandidates as $candidate) {
        if ($candidate === null || $candidate === '') {
            continue;
        }
        $intCandidate = (int)$candidate;
        if ($intCandidate > 0) {
            $resolvedChatId = $intCandidate;
            break;
        }
    }

    return [
        'driver_id' => $driverId,
        'driver_name' => $profileName,
        'driver_phone' => $profilePhone,
        'car_number' => $profileCarNumber,
        'car_brand' => $profileCarBrand,
        'chat_id' => $resolvedChatId,
        'driver_telegram_id' => isset($row['driver_telegram_id']) ? (int)$row['driver_telegram_id'] : null,
        'account_id' => $accountId,
        'account_telegram_id' => isset($row['account_telegram_id']) ? (int)$row['account_telegram_id'] : null,
    ];
}

function resolveDriverChatId(mysqli $conn, array $driverProfile): int
{
    $candidateKeys = ['chat_id', 'driver_telegram_id', 'account_telegram_id', 'account_id', 'driver_id'];
    $candidates = [];
    foreach ($candidateKeys as $key) {
        if (!array_key_exists($key, $driverProfile)) {
            continue;
        }
        $value = $driverProfile[$key];
        if ($value === null || $value === '') {
            continue;
        }
        $intValue = (int)$value;
        if ($intValue > 0) {
            $candidates[] = $intValue;
        }
    }

    if (empty($candidates)) {
        return 0;
    }

    $uniqueCandidates = array_values(array_unique($candidates));
    $placeholders = implode(',', array_fill(0, count($uniqueCandidates), '?'));
    $foundMap = [];

    if ($placeholders !== '') {
        $stmt = $conn->prepare('SELECT chat_id FROM telegram_drivers WHERE chat_id IN (' . $placeholders . ')');
        if ($stmt) {
            $types = str_repeat('i', count($uniqueCandidates));
            bindParams($stmt, $types, $uniqueCandidates);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($result && ($row = $result->fetch_assoc())) {
                $chatId = isset($row['chat_id']) ? (int)$row['chat_id'] : 0;
                if ($chatId > 0) {
                    $foundMap[$chatId] = true;
                }
            }
            if ($result instanceof mysqli_result) {
                $result->free();
            }
            $stmt->close();
        }
    }

    foreach ($candidates as $candidate) {
        if (isset($foundMap[$candidate])) {
            return $candidate;
        }
    }

    return $candidates[0];
}

function fetchDriverAssignments(mysqli $conn, string $driverName): array
{
    $normalizedName = normalizeDriverValue($driverName);
    if ($normalizedName === '') {
        return [];
    }

    $stmt = $conn->prepare('SELECT id FROM schedules WHERE TRIM(driver_name) = ? AND archived = 0');
    if (!$stmt) {
        throw new RuntimeException('Не удалось получить назначения водителя: ' . $conn->error);
    }

    $stmt->bind_param('s', $normalizedName);
    $stmt->execute();
    $result = $stmt->get_result();
    $ids = [];
    while ($row = $result->fetch_assoc()) {
        $ids[] = (int)$row['id'];
    }
    $stmt->close();

    return $ids;
}

function driver_shipments_normalize_positive_int($value): ?int
{
    if ($value === null) {
        return null;
    }
    if (is_int($value)) {
        return $value > 0 ? $value : null;
    }
    if (is_float($value)) {
        $intValue = (int)$value;
        return $intValue > 0 ? $intValue : null;
    }
    if (is_string($value)) {
        $trimmed = trim($value);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $intValue = (int)$trimmed;
        return $intValue > 0 ? $intValue : null;
    }
    return null;
}

function cleanupDriverRouteSequence(mysqli $conn, array $scheduleIds): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id) {
        return $id > 0;
    })));

    if (empty($ids)) {
        return;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("DELETE FROM driver_route_sequence WHERE schedule_id IN ($placeholders)");
    if (!$stmt) {
        throw new RuntimeException('Не удалось очистить последовательности рейсов: ' . $conn->error);
    }

    $types = str_repeat('i', count($ids));
    bindParams($stmt, $types, $ids);
    $stmt->execute();
    $stmt->close();
}
