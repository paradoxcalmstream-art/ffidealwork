<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../notify_user.php';
require_once __DIR__ . '/route_hub_service.php';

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

if (!function_exists('prepareAndExecuteWithRetry')) {
    /**
     * @template T
     * @param callable(mysqli_stmt):T $callback
     * @param string|callable|null $prepareError
     * @return T
     */
    function prepareAndExecuteWithRetry(mysqli $conn, string $sql, callable $callback, $prepareError = null)
    {
        $attempt = 0;
        while (true) {
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                if (is_callable($prepareError)) {
                    $message = (string)$prepareError($conn);
                } elseif (is_string($prepareError)) {
                    $message = $prepareError;
                } else {
                    $message = 'Не удалось подготовить запрос: ' . $conn->error;
                }
                throw new RuntimeException($message);
            }

            try {
                $result = $callback($stmt);
                $stmt->close();
                return $result;
            } catch (mysqli_sql_exception $exception) {
                $stmt->close();
                if ((int)$exception->getCode() === 1615 && $attempt === 0) {
                    $attempt++;
                    continue;
                }
                throw $exception;
            } catch (Throwable $exception) {
                $stmt->close();
                throw $exception;
            }
        }
    }
}

if (!function_exists('driver_get_chat_id')) {
    function driver_get_chat_id(): int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (!empty($_SESSION['driver_chat_id'])) {
            return (int)$_SESSION['driver_chat_id'];
        }

        if (!empty($_SESSION['telegram_chat_id'])) {
            return (int)$_SESSION['telegram_chat_id'];
        }

        return (int)($_SESSION['user_id'] ?? 0);
    }
}

if (!function_exists('driver_normalize_phone')) {
    function driver_normalize_phone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) === 10 && $digits[0] === '9') {
            return '+7' . $digits;
        }

        if (strlen($digits) === 11) {
            if ($digits[0] === '7') {
                return '+7' . substr($digits, 1);
            }
            if ($digits[0] === '8') {
                return '+7' . substr($digits, 1);
            }
        }

        if ($phone !== '' && $phone[0] === '+' && strlen($digits) >= 10) {
            return '+' . $digits;
        }

        return '';
    }
}

if (!function_exists('logMsg')) {
    function logMsg(string $text): void
    {
        $path = __DIR__ . '/../logs/driver_portal.log';
        $line = sprintf("%s | %s\n", date('Y-m-d H:i:s'), $text);
        file_put_contents($path, $line, FILE_APPEND);
    }
}

if (!function_exists('normalizeDriverValue')) {
    function normalizeDriverValue(?string $value): string
    {
        if ($value === null) {
            return '';
        }
        $trimmed = trim((string)$value);
        if ($trimmed === '') {
            return '';
        }
        if (isDriverFieldPlaceholder($trimmed)) {
            return '';
        }
        return $trimmed;
    }
}

if (!function_exists('getDriverPlaceholderValues')) {
    function getDriverPlaceholderValues(): array
    {
        static $values = null;
        if ($values !== null) {
            return $values;
        }
        $raw = ['1', '-', '—', '–'];
        $normalized = [];
        foreach ($raw as $item) {
            $trimmed = trim((string)$item);
            if ($trimmed === '') {
                continue;
            }
            $normalized[$trimmed] = $trimmed;
        }
        $values = array_values($normalized);
        return $values;
    }
}

if (!function_exists('isDriverFieldPlaceholder')) {
    function isDriverFieldPlaceholder(?string $value): bool
    {
        if ($value === null) {
            return true;
        }
        $trimmed = trim((string)$value);
        if ($trimmed === '') {
            return true;
        }
        $placeholders = getDriverPlaceholderValues();
        $lower = mb_strtolower($trimmed, 'UTF-8');
        foreach ($placeholders as $placeholder) {
            if ($lower === mb_strtolower($placeholder, 'UTF-8')) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('getDriverAllowedStatuses')) {
    function getDriverAllowedStatuses(): array
    {
        return [
            'Готов к отправке',
            'Ожидает отправки',
            'Приём заявок',
            'В пути',
            'На складе',
            'На выгрузке',
            'Завершено',
        ];
    }
}

if (!function_exists('getDriverActiveStatuses')) {
    function getDriverActiveStatuses(): array
    {
        $inactiveStatuses = [
            'Завершено',
        ];

        $inactiveMap = [];
        foreach ($inactiveStatuses as $status) {
            $normalized = normalizeDriverValue($status);
            if ($normalized === '') {
                continue;
            }
            $inactiveMap[$normalized] = true;
        }

        $activeStatuses = [];
        foreach (array_values(array_unique(getDriverAllowedStatuses())) as $status) {
            $normalized = normalizeDriverValue($status);
            if ($normalized === '' || isset($inactiveMap[$normalized])) {
                continue;
            }
            $activeStatuses[] = $status;
        }

        return $activeStatuses;
    }
}

if (!function_exists('driver_get_status_update_values')) {
    function driver_get_status_update_values(): array
    {
        return [
            'В пути',
            'На складе',
            'На выгрузке',
            'Завершено',
        ];
    }
}

if (!function_exists('driver_status_requires_details')) {
    function driver_status_requires_details(string $status): bool
    {
        return in_array($status, ['На складе', 'На выгрузке', 'Завершено'], true);
    }
}

if (!function_exists('driver_normalize_datetime_value')) {
    function driver_normalize_datetime_value($value): ?string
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
            $normalized = str_replace('T', ' ', substr($text, 0, 19));
            return strlen($normalized) === 19 ? $normalized : null;
        }

        $timestamp = strtotime($text);
        if ($timestamp === false) {
            return null;
        }

        return date('Y-m-d H:i:s', $timestamp);
    }
}

if (!function_exists('driver_normalize_gate_value')) {
    function driver_normalize_gate_value($gate): string
    {
        if ($gate === null) {
            return '';
        }
        $value = trim((string)$gate);
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/\s+/u', ' ', $value);
        if (!is_string($value)) {
            $value = (string)$value;
        }
        return mb_substr($value, 0, 100, 'UTF-8');
    }
}

if (!function_exists('driver_normalize_comment_value')) {
    function driver_normalize_comment_value($comment): string
    {
        if ($comment === null) {
            return '';
        }
        $value = trim((string)$comment);
        if ($value === '') {
            return '';
        }
        return mb_substr($value, 0, 500, 'UTF-8');
    }
}

if (!function_exists('driver_normalize_destination_key')) {
    function driver_normalize_destination_key(string $value): string
    {
        $normalized = mb_strtolower($value, 'UTF-8');
        $normalized = preg_replace('/\s+/u', ' ', $normalized);
        if (!is_string($normalized)) {
            return '';
        }
        $normalized = preg_replace('/\s*,\s*/u', ', ', $normalized);
        if (!is_string($normalized)) {
            return '';
        }
        return trim($normalized);
    }
}

if (!function_exists('getDriver')) {
    function getDriver(int $chatId): ?array
    {
        global $conn;

        $telegramData = null;
        $stmt = $conn->prepare(
            'SELECT driver_name, driver_phone, car_number, car_brand FROM telegram_drivers WHERE chat_id = ? LIMIT 1'
        );
        if ($stmt) {
            $stmt->bind_param('i', $chatId);
            $stmt->execute();
            $result = $stmt->get_result();
            $telegramData = $result ? $result->fetch_assoc() : null;
            if ($result instanceof mysqli_result) {
                $result->free();
            }
            $stmt->close();
        } else {
            logMsg('DB ERROR (getDriver prepare failed): ' . $conn->error);
        }

        $profileName = normalizeDriverValue($telegramData['driver_name'] ?? null);
        $profilePhone = normalizeDriverValue($telegramData['driver_phone'] ?? null);
        $profileCarNumber = normalizeDriverValue($telegramData['car_number'] ?? null);
        $profileCarBrand = normalizeDriverValue($telegramData['car_brand'] ?? null);

        if ($profileName === '' || $profilePhone === '' || $profileCarNumber === '' || $profileCarBrand === '') {
            $registration = getRegistration($chatId) ?? [];

            $regName = normalizeDriverValue($registration['fio'] ?? null);
            $regPhone = normalizeDriverValue($registration['phone'] ?? null);
            $regCarNumber = normalizeDriverValue($registration['car_number'] ?? null);
            $regCarBrand = normalizeDriverValue($registration['car_brand'] ?? null);

            if ($profileName === '' && $regName !== '') {
                $profileName = $regName;
            }
            if ($profilePhone === '' && $regPhone !== '') {
                $profilePhone = $regPhone;
            }
            if ($profileCarNumber === '' && $regCarNumber !== '') {
                $profileCarNumber = $regCarNumber;
            }
            if ($profileCarBrand === '' && $regCarBrand !== '') {
                $profileCarBrand = $regCarBrand;
            }
        }

        if ($profileName === '' && $profilePhone === '' && $profileCarNumber === '' && $profileCarBrand === '') {
            return null;
        }

        return [
            'driver_name' => $profileName,
            'driver_phone' => $profilePhone,
            'car_number' => $profileCarNumber,
            'car_brand' => $profileCarBrand,
        ];
    }
}

if (!function_exists('getRegistration')) {
    function getRegistration(int $chatId): ?array
    {
        global $conn;
        $stmt = $conn->prepare(
            'SELECT step, fio, phone, car_number, car_brand FROM driver_registration WHERE chat_id = ?'
        );
        if (!$stmt) {
            logMsg('DB ERROR (getRegistration prepare failed): ' . $conn->error);
            return null;
        }
        $stmt->bind_param('i', $chatId);
        $stmt->execute();
        $registration = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $registration ?: null;
    }
}

if (!function_exists('saveDriverProfile')) {
    function saveDriverProfile(int $chatId, string $fio, string $phone, string $carNumber, string $carBrand): void
    {
        global $conn;
        $conn->begin_transaction();

        try {
            $driverStmt = $conn->prepare(
                'REPLACE INTO telegram_drivers (chat_id, driver_name, driver_phone, car_number, car_brand) VALUES (?, ?, ?, ?, ?)'
            );
            if (!$driverStmt) {
                throw new RuntimeException('prepare telegram_drivers failed: ' . $conn->error);
            }
            $driverStmt->bind_param('issss', $chatId, $fio, $phone, $carNumber, $carBrand);
            $driverStmt->execute();
            $driverStmt->close();

            $regStmt = $conn->prepare(
                'REPLACE INTO driver_registration (chat_id, step, fio, phone, car_number, car_brand) VALUES (?, ?, ?, ?, ?, ?)'
            );
            if (!$regStmt) {
                throw new RuntimeException('prepare driver_registration failed: ' . $conn->error);
            }
            $step = 4;
            $regStmt->bind_param('iissss', $chatId, $step, $fio, $phone, $carNumber, $carBrand);
            $regStmt->execute();
            $regStmt->close();

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            logMsg('saveDriverProfile error: ' . $e->getMessage());
            throw $e;
        }
    }
}

if (!function_exists('getAvailableDriverMarketplaces')) {
    function getAvailableDriverMarketplaces(): array
    {
        global $conn;
        $statuses = getDriverAllowedStatuses();
        if (empty($statuses)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($statuses), '?'));
        $sql = "SELECT DISTINCT TRIM(marketplace) AS marketplace FROM schedules WHERE archived = 0 AND marketplace IS NOT NULL AND TRIM(marketplace) <> '' AND accept_date >= CURDATE() AND status IN ($placeholders) ORDER BY marketplace";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            logMsg('DB ERROR (getAvailableDriverMarketplaces prepare failed): ' . $conn->error);
            return [];
        }
        $types = str_repeat('s', count($statuses));
        bindParams($stmt, $types, $statuses);
        $stmt->execute();
        $result = $stmt->get_result();
        $marketplaces = [];
        while ($row = $result->fetch_assoc()) {
            $value = trim((string)($row['marketplace'] ?? ''));
            if ($value === '') {
                continue;
            }
            $marketplaces[] = [
                'value' => $value,
                'label' => $value,
            ];
        }
        $stmt->close();
        return $marketplaces;
    }
}

if (!function_exists('getAvailableDriverCities')) {
    function getAvailableDriverCities(?string $marketplace = ''): array
    {
        global $conn;
        $statuses = getDriverAllowedStatuses();
        if (empty($statuses)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($statuses), '?'));
        $sql = "SELECT DISTINCT s.city AS raw_city, CASE WHEN s.city REGEXP '^[0-9]+$' THEN COALESCE(NULLIF(TRIM(c.name), ''), s.city) ELSE s.city END AS city_name FROM schedules AS s LEFT JOIN cities AS c ON (s.city REGEXP '^[0-9]+$' AND c.id = CAST(s.city AS UNSIGNED)) WHERE s.archived = 0 AND s.city IS NOT NULL AND s.city <> '' AND s.accept_date >= CURDATE() AND s.status IN ($placeholders)";
        $params = $statuses;
        $types = str_repeat('s', count($statuses));
        $marketplaceValue = trim((string)$marketplace);
        if ($marketplaceValue !== '') {
            $sql .= ' AND s.marketplace = ?';
            $params[] = $marketplaceValue;
            $types .= 's';
        }
        $sql .= ' ORDER BY city_name';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            logMsg('DB ERROR (getAvailableDriverCities prepare failed): ' . $conn->error);
            return [];
        }
        bindParams($stmt, $types, $params);
        $stmt->execute();
        $result = $stmt->get_result();
        $cities = [];
        while ($row = $result->fetch_assoc()) {
            $raw = trim((string)($row['raw_city'] ?? ''));
            if ($raw === '') {
                continue;
            }
            $label = trim((string)($row['city_name'] ?? ''));
            if ($label === '') {
                $label = $raw;
            }
            $cities[] = [
                'value' => $raw,
                'label' => $label,
                'hub' => logistics_hub_get_metadata_by_city($raw),
            ];
        }
        $stmt->close();
        return $cities;
    }
}

if (!function_exists('driver_fetch_dates_for_city')) {
    function driver_fetch_dates_for_city(string $cityValue, ?string $marketplace = ''): array
    {
        global $conn;
        $city = trim($cityValue);
        if ($city === '') {
            return [];
        }
        $statuses = getDriverAllowedStatuses();
        if (empty($statuses)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($statuses), '?'));
        $sql = "SELECT DISTINCT DATE(accept_date) AS dt FROM schedules WHERE city = ? AND archived = 0 AND accept_date >= CURDATE() AND status IN ($placeholders)";
        $marketplaceValue = trim((string)$marketplace);
        $params = [$city];
        $types = 's';
        foreach ($statuses as $status) {
            $params[] = $status;
            $types .= 's';
        }
        if ($marketplaceValue !== '') {
            $sql .= ' AND marketplace = ?';
            $params[] = $marketplaceValue;
            $types .= 's';
        }
        $sql .= ' ORDER BY dt';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            logMsg('DB ERROR (driver_fetch_dates_for_city prepare failed): ' . $conn->error);
            return [];
        }
        bindParams($stmt, $types, $params);
        $stmt->execute();
        $result = $stmt->get_result();
        $dates = [];
        while ($row = $result->fetch_assoc()) {
            if (!empty($row['dt'])) {
                $dates[] = $row['dt'];
            }
        }
        $stmt->close();
        return $dates;
    }
}

if (!function_exists('driver_fetch_schedule_rows')) {
    function driver_fetch_schedule_rows(int $chatId, string $cityValue, string $date, ?string $marketplace = ''): array
    {
        global $conn;
        $statuses = getDriverAllowedStatuses();
        if (empty($statuses)) {
            return [];
        }
        $date = trim($date);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return [];
        }
        $city = trim($cityValue);
        if ($city === '') {
            return [];
        }

        $driver = getDriver($chatId);
        $driverName = $driver ? normalizeDriverValue($driver['driver_name'] ?? null) : '';

        $placeholders = implode(',', array_fill(0, count($statuses), '?'));
        $sql = "SELECT s.id, s.warehouses, s.status, s.driver_name, s.driver_phone, s.car_number, s.car_brand, s.marketplace, "
            . "s.route_id, seg.offset_days, seg.planned_date, seg.position AS segment_position, seg.status AS segment_status, "
            . "r.hub_id AS route_hub_id, r.departure_date AS route_departure_date "
            . "FROM schedules AS s "
            . "LEFT JOIN route_segments AS seg ON seg.schedule_id = s.id "
            . "LEFT JOIN routes AS r ON r.id = seg.route_id "
            . "WHERE DATE(s.accept_date) = ? AND s.city = ? AND s.archived = 0 AND s.status IN ($placeholders)";
        $marketplaceValue = trim((string)$marketplace);
        $params = [$date, $city];
        $types = 'ss';
        foreach ($statuses as $status) {
            $params[] = $status;
            $types .= 's';
        }
        if ($marketplaceValue !== '') {
            $sql .= ' AND marketplace = ?';
            $params[] = $marketplaceValue;
            $types .= 's';
        }
        $sql .= ' ORDER BY s.warehouses';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            logMsg('DB ERROR (driver_fetch_schedule_rows prepare failed): ' . $conn->error);
            return [];
        }
        bindParams($stmt, $types, $params);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $assignedRaw = $row['driver_name'] ?? null;
            $assignedNormalized = normalizeDriverValue($assignedRaw);
            $isMine = ($driverName !== '' && $assignedNormalized === $driverName);
            $isFree = ($assignedNormalized === '');
            $routeId = isset($row['route_id']) ? (int)$row['route_id'] : 0;
            $offsetDays = isset($row['offset_days']) ? (int)$row['offset_days'] : null;
            $segmentDepartureDate = null;
            $routeDepartureRaw = $row['route_departure_date'] ?? null;
            if ($routeDepartureRaw !== null && $routeDepartureRaw !== '' && $offsetDays !== null) {
                $base = DateTimeImmutable::createFromFormat('Y-m-d', substr((string)$routeDepartureRaw, 0, 10));
                if ($base instanceof DateTimeImmutable) {
                    $segmentDepartureDate = $base->modify(($offsetDays >= 0 ? '+' : '') . $offsetDays . ' days')->format('Y-m-d');
                }
            }

            $rows[] = [
                'id' => (int)$row['id'],
                'warehouses' => $row['warehouses'] ?? '',
                'status' => $row['status'] ?? '',
                'selected' => $isMine,
                'locked' => !$isMine && !$isFree,
                'assigned_driver' => $assignedRaw,
                'driver_phone' => $row['driver_phone'] ?? '',
                'car_number' => $row['car_number'] ?? '',
                'car_brand' => $row['car_brand'] ?? '',
                'marketplace' => $row['marketplace'] ?? '',
                'route_id' => $routeId > 0 ? $routeId : null,
                'route_hub_id' => $row['route_hub_id'] ?? null,
                'route_departure_date' => $row['route_departure_date'] ?? null,
                'segment_offset_days' => $offsetDays,
                'segment_departure_date' => $segmentDepartureDate,
                'segment_planned_date' => $row['planned_date'] ?? null,
                'segment_status' => $row['segment_status'] ?? null,
                'hub' => logistics_hub_get_metadata_by_city($city),
            ];
        }
        $stmt->close();
        return $rows;
    }
}

if (!function_exists('driver_get_latest_route_history')) {
    function driver_get_latest_route_history(int $chatId, array $scheduleIds): array
    {
        global $conn;
        $ids = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id) {
            return $id > 0;
        })));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = 'i' . str_repeat('i', count($ids));
        $params = array_merge([$chatId], $ids);

        try {
            return prepareAndExecuteWithRetry(
                $conn,
                "SELECT h.id, h.schedule_id, h.status, h.gate, h.comment, h.created_at
                   FROM driver_route_history AS h
                   INNER JOIN (
                       SELECT schedule_id, MAX(id) AS max_id
                       FROM driver_route_history
                       WHERE chat_id = ? AND schedule_id IN ($placeholders)
                       GROUP BY schedule_id
                   ) AS last
                   ON last.schedule_id = h.schedule_id AND last.max_id = h.id",
                static function (mysqli_stmt $stmt) use ($types, $params): array {
                    bindParams($stmt, $types, $params);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $map = [];
                    while ($result && ($row = $result->fetch_assoc())) {
                        $scheduleId = (int)($row['schedule_id'] ?? 0);
                        if ($scheduleId <= 0) {
                            continue;
                        }
                        $map[$scheduleId] = [
                            'history_id' => (int)($row['id'] ?? 0),
                            'status' => $row['status'] ?? '',
                            'gate' => driver_normalize_gate_value($row['gate'] ?? ''),
                            'comment' => driver_normalize_comment_value($row['comment'] ?? ''),
                            'created_at' => driver_normalize_datetime_value($row['created_at'] ?? null),
                        ];
                    }
                    if ($result instanceof mysqli_result) {
                        $result->free();
                    }
                    return $map;
                }
            );
        } catch (Throwable $exception) {
            logMsg('driver_get_latest_route_history error: ' . $exception->getMessage());
            return [];
        }
    }
}

if (!function_exists('driver_normalize_packaging_type')) {
    function driver_normalize_packaging_type(?string $value): string
    {
        if ($value === null) {
            return 'Box';
        }
        $trimmed = trim((string)$value);
        if ($trimmed === '') {
            return 'Box';
        }
        $lower = mb_strtolower($trimmed, 'UTF-8');
        if ($lower === 'pallet' || $lower === 'паллета' || $lower === 'паллет') {
            return 'Pallet';
        }
        if ($lower === 'box' || $lower === 'короб' || $lower === 'короба') {
            return 'Box';
        }
        return $trimmed;
    }
}

if (!function_exists('driver_normalize_dimension_value')) {
    function driver_normalize_dimension_value($value): ?float
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value) && trim($value) === '') {
            return null;
        }
        $numeric = is_numeric($value) ? (float)$value : null;
        if ($numeric === null || $numeric <= 0) {
            return null;
        }
        return $numeric;
    }
}

if (!function_exists('driver_normalize_positive_int')) {
    function driver_normalize_positive_int($value): int
    {
        if ($value === null) {
            return 0;
        }
        if (is_string($value) && trim($value) === '') {
            return 0;
        }
        $intValue = (int)$value;
        if ($intValue < 0) {
            return 0;
        }
        return $intValue;
    }
}

if (!function_exists('driver_calculate_standard_box_volume_value')) {
    function driver_calculate_standard_box_volume_value(int $count): float
    {
        if ($count <= 0) {
            return 0.0;
        }
        $volumePerBox = (0.6 * 0.4 * 0.4); // 60×40×40 см в м³
        return $volumePerBox * $count;
    }
}

if (!function_exists('driver_calculate_box_volume_cm')) {
    function driver_calculate_box_volume_cm(float $lengthCm, float $widthCm, float $heightCm, int $count): float
    {
        if ($count <= 0 || $lengthCm <= 0 || $widthCm <= 0 || $heightCm <= 0) {
            return 0.0;
        }
        $lengthM = $lengthCm / 100.0;
        $widthM = $widthCm / 100.0;
        $heightM = $heightCm / 100.0;
        return $lengthM * $widthM * $heightM * $count;
    }
}

if (!function_exists('driver_calculate_pallet_volume_value')) {
    function driver_calculate_pallet_volume_value(int $count, array $heightsCm, ?float $baseLengthCm, ?float $baseWidthCm, ?float $fallbackHeightCm): float
    {
        if ($count <= 0) {
            return 0.0;
        }

        $baseLengthM = $baseLengthCm !== null ? $baseLengthCm / 100.0 : 1.2;
        $baseWidthM = $baseWidthCm !== null ? $baseWidthCm / 100.0 : 0.8;
        $baseArea = $baseLengthM * $baseWidthM;
        if ($baseArea <= 0) {
            return 0.0;
        }

        $volume = 0.0;
        $heightsUsed = 0;
        $heightSum = 0.0;

        foreach ($heightsCm as $heightCm) {
            $heightValue = driver_normalize_dimension_value($heightCm);
            if ($heightValue === null) {
                continue;
            }
            $heightM = $heightValue / 100.0;
            $volume += $baseArea * $heightM;
            $heightSum += $heightValue;
            $heightsUsed++;
            if ($heightsUsed >= $count) {
                break;
            }
        }

        if ($heightsUsed < $count) {
            $fallback = null;
            if ($fallbackHeightCm !== null && $fallbackHeightCm > 0) {
                $fallback = $fallbackHeightCm;
            } elseif ($heightsUsed > 0) {
                $fallback = $heightSum / $heightsUsed;
            }

            if ($fallback !== null && $fallback > 0) {
                $volume += $baseArea * ($fallback / 100.0) * ($count - $heightsUsed);
            }
        }

        return $volume;
    }
}

if (!function_exists('driver_create_payload_bucket')) {
    function driver_create_payload_bucket(): array
    {
        return [
            'standard' => ['count' => 0, 'volume_m3' => 0.0],
            'pallets' => ['count' => 0, 'volume_m3' => 0.0],
            'custom_groups' => [],
            'total_volume' => ['volume_m3' => 0.0],
            'segments' => [],
        ];
    }
}

if (!function_exists('driver_add_standard_boxes')) {
    function driver_add_standard_boxes(array &$bucket, int $count): void
    {
        if ($count <= 0) {
            return;
        }
        $volume = driver_calculate_standard_box_volume_value($count);
        $bucket['standard']['count'] += $count;
        $bucket['standard']['volume_m3'] += $volume;
        $bucket['total_volume']['volume_m3'] += $volume;
    }
}

if (!function_exists('driver_format_custom_group_key')) {
    function driver_format_custom_group_key(float $lengthCm, float $widthCm, float $heightCm): string
    {
        return implode('×', [
            number_format($lengthCm, 2, '.', ''),
            number_format($widthCm, 2, '.', ''),
            number_format($heightCm, 2, '.', ''),
        ]);
    }
}

if (!function_exists('driver_add_custom_box')) {
    function driver_add_custom_box(array &$bucket, float $lengthCm, float $widthCm, float $heightCm, int $count): void
    {
        if ($count <= 0 || $lengthCm <= 0 || $widthCm <= 0 || $heightCm <= 0) {
            return;
        }
        $volume = driver_calculate_box_volume_cm($lengthCm, $widthCm, $heightCm, $count);
        $key = driver_format_custom_group_key($lengthCm, $widthCm, $heightCm);
        if (!isset($bucket['custom_groups'][$key])) {
            $bucket['custom_groups'][$key] = [
                'key' => $key,
                'length_cm' => $lengthCm,
                'width_cm' => $widthCm,
                'height_cm' => $heightCm,
                'count' => 0,
                'volume_m3' => 0.0,
            ];
        }
        $bucket['custom_groups'][$key]['count'] += $count;
        $bucket['custom_groups'][$key]['volume_m3'] += $volume;
        $bucket['total_volume']['volume_m3'] += $volume;
    }
}

if (!function_exists('driver_add_pallets')) {
    function driver_add_pallets(array &$bucket, int $count, array $heightsCm, ?float $baseLengthCm, ?float $baseWidthCm, ?float $fallbackHeightCm): void
    {
        if ($count <= 0) {
            return;
        }
        $volume = driver_calculate_pallet_volume_value($count, $heightsCm, $baseLengthCm, $baseWidthCm, $fallbackHeightCm);
        $bucket['pallets']['count'] += $count;
        $bucket['pallets']['volume_m3'] += $volume;
        $bucket['total_volume']['volume_m3'] += $volume;
    }
}

if (!function_exists('driver_merge_payload_bucket')) {
    function driver_merge_payload_bucket(array &$target, array $source): void
    {
        $target['standard']['count'] += $source['standard']['count'] ?? 0;
        $target['standard']['volume_m3'] += $source['standard']['volume_m3'] ?? 0.0;
        $target['pallets']['count'] += $source['pallets']['count'] ?? 0;
        $target['pallets']['volume_m3'] += $source['pallets']['volume_m3'] ?? 0.0;
        $target['total_volume']['volume_m3'] += $source['total_volume']['volume_m3'] ?? 0.0;
        if (!isset($target['segments']) || !is_array($target['segments'])) {
            $target['segments'] = [];
        }
        if (!empty($source['segments']) && is_array($source['segments'])) {
            foreach ($source['segments'] as $segment) {
                if (is_array($segment)) {
                    $target['segments'][] = $segment;
                }
            }
        }

        if (!empty($source['custom_groups']) && is_array($source['custom_groups'])) {
            foreach ($source['custom_groups'] as $key => $entry) {
                if (is_int($key) && isset($entry['key'])) {
                    $key = $entry['key'];
                }
                if (!is_string($key) || $key === '') {
                    continue;
                }
                if (!isset($target['custom_groups'][$key])) {
                    $target['custom_groups'][$key] = $entry;
                    if (!isset($target['custom_groups'][$key]['key'])) {
                        $target['custom_groups'][$key]['key'] = $key;
                    }
                } else {
                    $target['custom_groups'][$key]['count'] += $entry['count'] ?? 0;
                    $target['custom_groups'][$key]['volume_m3'] += $entry['volume_m3'] ?? 0.0;
                    if (!isset($target['custom_groups'][$key]['key'])) {
                        $target['custom_groups'][$key]['key'] = $key;
                    }
                }
            }
        }
    }
}

if (!function_exists('driver_payload_calculate_custom_box_count')) {
    function driver_payload_calculate_custom_box_count(array $bucket): int
    {
        $total = 0;
        if (!empty($bucket['custom_groups']) && is_array($bucket['custom_groups'])) {
            foreach ($bucket['custom_groups'] as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $count = isset($entry['count']) ? (int)$entry['count'] : 0;
                $total += $count;
            }
        }
        return $total;
    }
}

if (!function_exists('driver_route_resolve_boxes_per_pallet')) {
    function driver_route_resolve_boxes_per_pallet($value): float
    {
        $number = null;
        if (is_numeric($value)) {
            $number = (float)$value;
        } elseif (is_string($value) && trim($value) !== '') {
            $normalized = str_replace(',', '.', trim($value));
            if (is_numeric($normalized)) {
                $number = (float)$normalized;
            }
        }

        if ($number === null || $number <= 0) {
            return 22.0;
        }

        return $number;
    }
}

if (!function_exists('driver_payload_create_segment_from_bucket')) {
    function driver_payload_create_segment_from_bucket(array $bucket, float $boxesPerPallet, float $manualTotal = 0.0): array
    {
        $standardCount = isset($bucket['standard']['count']) ? (int)$bucket['standard']['count'] : 0;
        $customCount = driver_payload_calculate_custom_box_count($bucket);
        $palletCount = isset($bucket['pallets']['count']) ? (int)$bucket['pallets']['count'] : 0;
        $boxesPerPallet = driver_route_resolve_boxes_per_pallet($boxesPerPallet);

        return [
            'boxes' => $standardCount + $customCount,
            'pallets' => $palletCount,
            'manual_total' => max(0.0, (float)$manualTotal),
            'boxes_per_pallet' => $boxesPerPallet,
        ];
    }
}

if (!function_exists('driver_payload_calculate_totals_from_segments')) {
    function driver_payload_calculate_totals_from_segments(array $segments): array
    {
        $calculatedTotal = 0.0;
        $manualTotal = 0.0;
        $finalTotal = 0.0;

        foreach ($segments as $segment) {
            if (!is_array($segment)) {
                continue;
            }
            $boxes = isset($segment['boxes']) ? (float)$segment['boxes'] : 0.0;
            $pallets = isset($segment['pallets']) ? (float)$segment['pallets'] : 0.0;
            $manual = isset($segment['manual_total']) ? (float)$segment['manual_total'] : 0.0;
            $ratio = driver_route_resolve_boxes_per_pallet($segment['boxes_per_pallet'] ?? null);
            $converted = 0.0;
            if ($boxes > 0 && $ratio > 0) {
                $converted = ceil($boxes / $ratio);
            }
            $segmentCalculated = $pallets + $converted;
            $calculatedTotal += $segmentCalculated;
            if ($manual > 0) {
                $manualTotal += $manual;
                $finalTotal += $manual;
            } else {
                $finalTotal += $segmentCalculated;
            }
        }

        return [
            'calculated' => $calculatedTotal,
            'manual' => $manualTotal,
            'total' => $finalTotal,
        ];
    }
}

if (!function_exists('driver_route_sum_manual_pallets')) {
    function driver_route_sum_manual_pallets(array $entries): int
    {
        $total = 0;
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (isset($entry['pallets']) && is_numeric($entry['pallets'])) {
                $total += (int)$entry['pallets'];
            }
        }
        return $total;
    }
}

if (!function_exists('driver_finalize_payload_bucket')) {
    function driver_finalize_payload_bucket(array $bucket): array
    {
        $round = static function (float $value): float {
            return round($value, 4);
        };

        $bucket['standard']['count'] = (int)($bucket['standard']['count'] ?? 0);
        $bucket['standard']['volume_m3'] = $round((float)($bucket['standard']['volume_m3'] ?? 0.0));
        $bucket['pallets']['count'] = (int)($bucket['pallets']['count'] ?? 0);
        $bucket['pallets']['volume_m3'] = $round((float)($bucket['pallets']['volume_m3'] ?? 0.0));
        $bucket['total_volume']['volume_m3'] = $round((float)($bucket['total_volume']['volume_m3'] ?? 0.0));

        $customGroups = [];
        if (!empty($bucket['custom_groups']) && is_array($bucket['custom_groups'])) {
            foreach ($bucket['custom_groups'] as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $group = [
                    'length_cm' => isset($entry['length_cm']) ? round((float)$entry['length_cm'], 2) : null,
                    'width_cm' => isset($entry['width_cm']) ? round((float)$entry['width_cm'], 2) : null,
                    'height_cm' => isset($entry['height_cm']) ? round((float)$entry['height_cm'], 2) : null,
                    'count' => (int)($entry['count'] ?? 0),
                    'volume_m3' => $round((float)($entry['volume_m3'] ?? 0.0)),
                ];
                if (isset($entry['key'])) {
                    $group['key'] = (string)$entry['key'];
                }
                $customGroups[] = $group;
            }
            usort($customGroups, static function (array $a, array $b): int {
                $volumeDiff = ($b['volume_m3'] <=> $a['volume_m3']);
                if ($volumeDiff !== 0) {
                    return $volumeDiff;
                }
                return ($b['count'] ?? 0) <=> ($a['count'] ?? 0);
            });
        }
        $bucket['custom_groups'] = $customGroups;

        $segments = [];
        if (!empty($bucket['segments']) && is_array($bucket['segments'])) {
            $segments = array_values(array_filter($bucket['segments'], 'is_array'));
        }

        $totals = driver_payload_calculate_totals_from_segments($segments);
        $bucket['calculated_pallets_total'] = $round((float)($totals['calculated'] ?? 0.0));
        $bucket['manual_pallets_total'] = $round((float)($totals['manual'] ?? 0.0));
        $bucket['pallets_total'] = $round((float)($totals['total'] ?? 0.0));

        unset($bucket['segments']);

        return $bucket;
    }
}

if (!function_exists('driver_parse_pallet_data')) {
    function driver_parse_pallet_data($raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        if (is_array($raw)) {
            return $raw;
        }
        if (!is_string($raw)) {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $heights = [];
        foreach ($decoded as $item) {
            if (is_array($item) && isset($item['height'])) {
                $heights[] = $item['height'];
            } elseif (is_numeric($item)) {
                $heights[] = $item;
            }
        }
        return $heights;
    }
}

if (!function_exists('driver_build_schedule_payload_map')) {
    function driver_build_schedule_payload_map(mysqli $conn, array $scheduleIds, array $scheduleCityMap, array $manualPalletMap = [], array $conversionMap = []): array
    {
        $scheduleIds = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id) {
            return $id > 0;
        })));
        if (empty($scheduleIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($scheduleIds), '?'));
        $types = str_repeat('i', count($scheduleIds));

        $sql = "SELECT o.order_id, o.schedule_id, o.packaging_type AS order_packaging, o.status AS order_status, " .
            "COALESCE(d.packaging_type, o.packaging_type, '') AS packaging_type, " .
            "COALESCE(d.boxes, s.boxes, 0) AS box_count, " .
            "COALESCE(NULLIF(s.city, ''), NULLIF(d.warehouses, ''), '') AS shipment_city, " .
            "COALESCE(d.box_length, s.box_length) AS base_length, " .
            "COALESCE(d.box_width, s.box_width) AS base_width, " .
            "COALESCE(d.box_height, s.box_height) AS base_height, " .
            "d.pallet_data AS pallet_data " .
            "FROM orders AS o " .
            "LEFT JOIN shipments AS s ON s.order_id = o.order_id " .
            "LEFT JOIN order_reception_details AS d ON d.order_id = o.order_id " .
            "WHERE o.is_deleted = 0 AND o.schedule_id IN ($placeholders)";

        $orders = [];
        $orderIds = [];
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            logMsg('DB ERROR (driver_build_schedule_payload_map prepare failed): ' . $conn->error);
            return [];
        }

        bindParams($stmt, $types, $scheduleIds);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && ($row = $result->fetch_assoc())) {
            $orderId = (int)($row['order_id'] ?? 0);
            $scheduleId = (int)($row['schedule_id'] ?? 0);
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
            $orderIds[] = $orderId;
        }
        if ($result instanceof mysqli_result) {
            $result->free();
        }
        $stmt->close();

        if (empty($orders)) {
            return [];
        }

        $orderIds = array_values(array_unique($orderIds));
        $customBoxes = [];
        $placeholdersBoxes = implode(',', array_fill(0, count($orderIds), '?'));
        $typesBoxes = str_repeat('i', count($orderIds));
        $sqlBoxes = "SELECT order_id, box_length, box_width, box_height, box_count FROM order_boxes WHERE order_id IN ($placeholdersBoxes)";
        $stmtBoxes = $conn->prepare($sqlBoxes);
        if ($stmtBoxes) {
            bindParams($stmtBoxes, $typesBoxes, $orderIds);
            $stmtBoxes->execute();
            $resBoxes = $stmtBoxes->get_result();
            while ($resBoxes && ($row = $resBoxes->fetch_assoc())) {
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
            if ($resBoxes instanceof mysqli_result) {
                $resBoxes->free();
            }
            $stmtBoxes->close();
        }

        $scheduleMap = [];
        foreach ($orders as $orderId => $orderData) {
            $scheduleId = $orderData['schedule_id'];
            if (!isset($scheduleMap[$scheduleId])) {
                $scheduleMap[$scheduleId] = [
                    'overall' => driver_create_payload_bucket(),
                    'cities' => [],
                ];
            }

            $city = $orderData['shipment_city'];
            if ($city === '' && isset($scheduleCityMap[$scheduleId])) {
                $city = trim((string)$scheduleCityMap[$scheduleId]);
            }
            if ($city === '') {
                $city = 'Не указан';
            }

            if (!isset($scheduleMap[$scheduleId]['cities'][$city])) {
                $scheduleMap[$scheduleId]['cities'][$city] = driver_create_payload_bucket();
            }

            $packagingType = $orderData['packaging_type'];
            $boxCount = $orderData['box_count'];
            $baseLength = $orderData['base_length'];
            $baseWidth = $orderData['base_width'];
            $baseHeight = $orderData['base_height'];
            $palletData = is_array($orderData['pallet_data']) ? array_values($orderData['pallet_data']) : [];

            $targets = [&$scheduleMap[$scheduleId]['overall'], &$scheduleMap[$scheduleId]['cities'][$city]];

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
                foreach ($targets as &$bucket) {
                    driver_add_pallets($bucket, $palletCount, $palletData, $baseLength, $baseWidth, $baseHeight);
                }
                unset($bucket);
                continue;
            }

            $custom = $customBoxes[$orderId] ?? [];
            if (!empty($custom)) {
                foreach ($custom as $customBox) {
                    $length = (float)$customBox['length_cm'];
                    $width = (float)$customBox['width_cm'];
                    $height = (float)$customBox['height_cm'];
                    $count = (int)$customBox['count'];
                    foreach ($targets as &$bucket) {
                        driver_add_custom_box($bucket, $length, $width, $height, $count);
                    }
                    unset($bucket);
                }
            } else {
                foreach ($targets as &$bucket) {
                    driver_add_standard_boxes($bucket, $boxCount);
                }
                unset($bucket);
            }
        }

        foreach ($scheduleMap as $scheduleId => &$scheduleData) {
            $manualTotal = 0;
            if (isset($manualPalletMap[$scheduleId]) && is_array($manualPalletMap[$scheduleId])) {
                $manualTotal = driver_route_sum_manual_pallets($manualPalletMap[$scheduleId]);
            }
            $resolvedBoxesPerPallet = driver_route_resolve_boxes_per_pallet($conversionMap[$scheduleId] ?? null);
            $overallSegment = driver_payload_create_segment_from_bucket($scheduleData['overall'], $resolvedBoxesPerPallet, $manualTotal);
            $scheduleData['overall']['segments'][] = $overallSegment;
            $scheduleData['overall']['boxes_per_pallet'] = $resolvedBoxesPerPallet;
            $scheduleData['overall']['manual_total_pallets'] = $manualTotal;

            foreach ($scheduleData['cities'] as $cityName => &$cityBucket) {
                $citySegment = driver_payload_create_segment_from_bucket($cityBucket, $resolvedBoxesPerPallet, 0.0);
                $cityBucket['segments'][] = $citySegment;
            }
            unset($cityBucket);
        }
        unset($scheduleData);

        return $scheduleMap;
    }
}

if (!function_exists('getDriverActiveSchedules')) {
    function getDriverActiveSchedules(int $chatId): array
    {
        global $conn;
        $driver = getDriver($chatId);
        if (!$driver) {
            return [];
        }

        $conditions = [];
        $params = [];
        $types = '';

        $driverName = normalizeDriverValue($driver['driver_name'] ?? null);
        if ($driverName !== '') {
            $conditions[] = 'TRIM(driver_name) = ?';
            $params[] = $driverName;
            $types .= 's';
        }

        $driverPhone = trim((string)($driver['driver_phone'] ?? ''));
        if ($driverPhone !== '') {
            $conditions[] = 'driver_phone = ?';
            $params[] = $driverPhone;
            $types .= 's';
        }

        $carNumber = trim((string)($driver['car_number'] ?? ''));
        if ($carNumber !== '') {
            $conditions[] = 'car_number = ?';
            $params[] = $carNumber;
            $types .= 's';
        }

        if (empty($conditions)) {
            return [];
        }

        $statuses = getDriverActiveStatuses();
        if (empty($statuses)) {
            return [];
        }

        $statusPlaceholders = implode(',', array_fill(0, count($statuses), '?'));
        $sql = "SELECT id, city, DATE(COALESCE(delivery_date, accept_date)) AS dt, warehouses, status, marketplace, unloading_gate, driver_comment, driver_message_at, driver_name, driver_phone, car_number, car_brand FROM schedules WHERE archived = 0 AND status IN ($statusPlaceholders) AND (" . implode(' OR ', $conditions) . ") ORDER BY dt, id";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            logMsg('DB ERROR (getDriverActiveSchedules prepare failed): ' . $conn->error);
            return [];
        }
        $bindTypes = str_repeat('s', count($statuses)) . $types;
        $bindParams = array_merge($statuses, $params);
        bindParams($stmt, $bindTypes, $bindParams);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
        $stmt->close();

        if (empty($rows)) {
            return [];
        }

        $statusPriority = [
            'В пути' => 0,
            'На выгрузке' => 1,
            'Готов к отправке' => 2,
            'Ожидает отправки' => 3,
            'Приём заявок' => 4,
        ];
        $defaultPriority = count($statusPriority);

        $groups = [];
        $scheduleCityMap = [];
        $scheduleWarehouseMap = [];
        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }

            $dtRaw = $row['dt'] ?? null;
            $dt = '';
            if ($dtRaw !== null) {
                $dt = trim((string)$dtRaw);
                if ($dt !== '') {
                    $dt = substr($dt, 0, 10);
                }
            }

            $assignedName = normalizeDriverValue($row['driver_name'] ?? null);
            if ($assignedName === '') {
                $assignedName = normalizeDriverValue($driver['driver_name'] ?? null);
            }
            $assignedPhone = trim((string)($row['driver_phone'] ?? ''));
            if ($assignedPhone === '') {
                $assignedPhone = trim((string)($driver['driver_phone'] ?? ''));
            }
            $assignedPhoneKey = $assignedPhone !== '' ? driver_normalize_phone($assignedPhone) : '';
            $assignedCar = trim((string)($row['car_number'] ?? ''));
            if ($assignedCar === '') {
                $assignedCar = trim((string)($driver['car_number'] ?? ''));
            }
            $assignedCarKey = $assignedCar !== '' ? mb_strtoupper(preg_replace('/\s+/', '', $assignedCar), 'UTF-8') : '';
            $dtKey = $dt !== '' ? $dt : '0000-00-00';
            $groupKey = implode('|', [
                'chat:' . $chatId,
                'date:' . $dtKey,
                'name:' . mb_strtolower($assignedName, 'UTF-8'),
                'phone:' . $assignedPhoneKey,
                'car:' . $assignedCarKey,
            ]);

            $marketplace = trim((string)($row['marketplace'] ?? ''));
            $warehouse = trim((string)($row['warehouses'] ?? ''));
            $destinationLabel = $marketplace !== '' ? $marketplace : $warehouse;

            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'group_key' => $groupKey,
                    'destination' => $destinationLabel !== '' ? $destinationLabel : 'Не указан',
                    'marketplace' => $marketplace,
                    'marketplace_list' => [],
                    'warehouses' => $warehouse,
                    'warehouse_list' => [],
                    'schedule_ids' => [],
                    'schedule_statuses' => [],
                    'status_list' => [],
                    '_status_map' => [],
                    'cities' => [],
                    'dt' => null,
                    'status' => '',
                    'unloading_gate' => '',
                    'driver_comment' => '',
                    'driver_message_at' => null,
                    '_status_priority' => $defaultPriority,
                    '_city_map' => [],
                    '_warehouse_map' => [],
                    '_marketplace_map' => [],
                    '_details' => [],
                    'driver' => [
                        'name' => $assignedName,
                        'phone' => $assignedPhone,
                        'car_number' => $assignedCar,
                        'car_brand' => trim((string)($row['car_brand'] ?? ($driver['car_brand'] ?? ''))),
                    ],
                ];
            }

            $group =& $groups[$groupKey];
            $group['schedule_ids'][] = $id;
            if ($assignedName !== '' && $group['driver']['name'] === '') {
                $group['driver']['name'] = $assignedName;
            }
            if ($assignedPhone !== '' && $group['driver']['phone'] === '') {
                $group['driver']['phone'] = $assignedPhone;
            }
            if ($assignedCar !== '' && $group['driver']['car_number'] === '') {
                $group['driver']['car_number'] = $assignedCar;
            }
            $assignedBrand = trim((string)($row['car_brand'] ?? ''));
            if ($assignedBrand === '' && isset($driver['car_brand'])) {
                $assignedBrand = trim((string)$driver['car_brand']);
            }
            if ($assignedBrand !== '' && $group['driver']['car_brand'] === '') {
                $group['driver']['car_brand'] = $assignedBrand;
            }

            $group['schedule_statuses'][$id] = trim((string)($row['status'] ?? ''));

            $group['_details'][$id] = [
                'gate' => driver_normalize_gate_value($row['unloading_gate'] ?? ''),
                'comment' => driver_normalize_comment_value($row['driver_comment'] ?? ''),
                'message_at' => driver_normalize_datetime_value($row['driver_message_at'] ?? null),
            ];

            $city = trim((string)($row['city'] ?? ''));
            if ($city !== '') {
                $scheduleCityMap[$id] = $city;
                $cityKey = mb_strtolower($city, 'UTF-8');
                if (!isset($group['_city_map'][$cityKey])) {
                    $group['_city_map'][$cityKey] = $city;
                    $group['cities'][] = $city;
                }
            }

            $scheduleWarehouseMap[$id] = driver_route_extract_warehouses($row['warehouses'] ?? '');

            if ($dt !== '' && ($group['dt'] === null || $dt < $group['dt'])) {
                $group['dt'] = $dt;
            }

            $status = trim((string)($row['status'] ?? ''));
            $priority = $statusPriority[$status] ?? $defaultPriority;
            if ($group['status'] === '' || $priority < $group['_status_priority']) {
                $group['_status_priority'] = $priority;
                $group['status'] = $status;
            }
            if ($status !== '') {
                $group['_status_map'][$status] = $status;
            }

            if ($group['warehouses'] === '' && $warehouse !== '') {
                $group['warehouses'] = $warehouse;
            }
            if ($group['marketplace'] === '' && $marketplace !== '') {
                $group['marketplace'] = $marketplace;
            }

            if ($warehouse !== '') {
                $warehouseMapKey = driver_normalize_destination_key($warehouse);
                if (!isset($group['_warehouse_map'][$warehouseMapKey])) {
                    $group['_warehouse_map'][$warehouseMapKey] = $warehouse;
                    $group['warehouse_list'][] = $warehouse;
                }
            }

            if ($marketplace !== '') {
                $marketplaceMapKey = driver_normalize_destination_key($marketplace);
                if (!isset($group['_marketplace_map'][$marketplaceMapKey])) {
                    $group['_marketplace_map'][$marketplaceMapKey] = $marketplace;
                    $group['marketplace_list'][] = $marketplace;
                }
            }
        }

        unset($group);

        $allScheduleIds = [];
        foreach ($groups as $groupData) {
            foreach ($groupData['schedule_ids'] as $scheduleId) {
                $allScheduleIds[] = (int)$scheduleId;
            }
        }
        $historyMap = driver_get_latest_route_history($chatId, $allScheduleIds);
        $palletMap = driver_route_fetch_pallet_map($conn, $allScheduleIds);
        $palletSettings = driver_route_fetch_pallet_settings($conn, $allScheduleIds);
        $payloadMap = driver_build_schedule_payload_map($conn, $allScheduleIds, $scheduleCityMap, $palletMap, $palletSettings);
        $calculatedTotalsMap = [];
        foreach ($payloadMap as $scheduleId => $payloadData) {
            if (!isset($payloadData['overall']['segments']) || !is_array($payloadData['overall']['segments'])) {
                continue;
            }
            $calculatedTotalsMap[$scheduleId] = driver_payload_calculate_totals_from_segments($payloadData['overall']['segments']);
        }

        $result = [];
        foreach ($groups as $group) {
            $scheduleIds = array_values(array_unique(array_map('intval', $group['schedule_ids'])));
            if (empty($scheduleIds)) {
                continue;
            }

            sort($scheduleIds, SORT_NUMERIC);
            $group['schedule_ids'] = $scheduleIds;
            $group['id'] = $scheduleIds[0];
            $group['cities'] = array_values($group['cities']);
            $group['hubs'] = logistics_hub_collect_metadata_for_cities($group['cities']);
            $group['hub'] = logistics_hub_pick_primary_metadata($group['cities']);
            $group['city_count'] = count($group['cities']);
            $group['warehouse_list'] = array_values($group['warehouse_list']);
            $group['warehouse_count'] = count($group['warehouse_list']);
            if (empty($group['warehouses']) && $group['warehouse_count'] > 0) {
                $group['warehouses'] = implode(', ', $group['warehouse_list']);
            } elseif ($group['warehouse_count'] > 1) {
                $group['warehouses'] = implode(', ', $group['warehouse_list']);
            }
            $group['marketplace_list'] = array_values($group['marketplace_list']);
            $group['marketplace_count'] = count($group['marketplace_list']);
            if ($group['marketplace_count'] === 1) {
                $group['marketplace'] = $group['marketplace_list'][0];
            } elseif ($group['marketplace_count'] > 1) {
                $group['marketplace'] = implode(', ', $group['marketplace_list']);
            }
            if ($group['dt'] === null) {
                $group['dt'] = '';
            } else {
                $group['dt'] = (string)$group['dt'];
            }
            $group['count'] = count($scheduleIds);
            $group['status_list'] = array_values($group['_status_map']);
            sort($group['status_list'], SORT_STRING);
            if ($group['status'] === '' && !empty($group['status_list'])) {
                if (count($group['status_list']) === 1) {
                    $group['status'] = $group['status_list'][0];
                } else {
                    $group['status'] = implode(', ', $group['status_list']);
                }
            }

            $latestHistory = null;
            foreach ($scheduleIds as $scheduleId) {
                if (!isset($historyMap[$scheduleId])) {
                    continue;
                }
                $history = $historyMap[$scheduleId];
                if ($latestHistory === null || ($history['history_id'] ?? 0) > ($latestHistory['history_id'] ?? 0)) {
                    $latestHistory = $history;
                }
            }

            $latestGate = '';
            $latestComment = '';
            $latestMessageAt = null;

            foreach ($scheduleIds as $scheduleId) {
                if (!isset($group['_details'][$scheduleId])) {
                    continue;
                }
                $detail = $group['_details'][$scheduleId];
                $detailGate = $detail['gate'] ?? '';
                $detailComment = $detail['comment'] ?? '';
                $detailMessageAt = $detail['message_at'] ?? null;

                if ($detailMessageAt !== null) {
                    if ($latestMessageAt === null || $detailMessageAt > $latestMessageAt) {
                        $latestMessageAt = $detailMessageAt;
                        $latestGate = $detailGate;
                        $latestComment = $detailComment;
                    }
                } elseif ($latestMessageAt === null && ($detailGate !== '' || $detailComment !== '')) {
                    $latestGate = $detailGate;
                    $latestComment = $detailComment;
                }
            }

            if ($latestHistory !== null) {
                $historyGate = $latestHistory['gate'] ?? '';
                $historyComment = $latestHistory['comment'] ?? '';
                $historyMessageAt = driver_normalize_datetime_value($latestHistory['created_at'] ?? null);
                $hasHistoryDetails = $historyGate !== '' || $historyComment !== '' || $historyMessageAt !== null;
                if ($hasHistoryDetails) {
                    if ($historyMessageAt !== null && ($latestMessageAt === null || $historyMessageAt > $latestMessageAt)) {
                        $latestMessageAt = $historyMessageAt;
                        $latestGate = $historyGate;
                        $latestComment = $historyComment;
                    } elseif ($latestMessageAt === null && ($historyGate !== '' || $historyComment !== '')) {
                        $latestGate = $historyGate;
                        $latestComment = $historyComment;
                    }
                }
            }

            $group['unloading_gate'] = $latestGate;
            $group['driver_comment'] = $latestComment;
            $group['driver_message_at'] = $latestMessageAt !== null ? $latestMessageAt : null;
            $group['gate'] = $latestGate;
            $group['status_comment'] = $latestComment;

            $destinationParts = [];
            if (!empty($group['cities'])) {
                $destinationParts[] = implode(', ', $group['cities']);
            }
            if (!empty($group['marketplace'])) {
                $destinationParts[] = $group['marketplace'];
            }
            if (!empty($group['warehouses'])) {
                $destinationParts[] = $group['warehouses'];
            }
            if (!empty($destinationParts)) {
                $group['destination'] = implode(' • ', array_filter($destinationParts));
            }

            $payloadBucket = driver_create_payload_bucket();
            $cityBuckets = [];
            foreach ($scheduleIds as $scheduleId) {
                if (!isset($payloadMap[$scheduleId])) {
                    continue;
                }
                $schedulePayload = $payloadMap[$scheduleId];
                driver_merge_payload_bucket($payloadBucket, $schedulePayload['overall']);
                if (!empty($schedulePayload['cities']) && is_array($schedulePayload['cities'])) {
                    foreach ($schedulePayload['cities'] as $cityName => $cityBucket) {
                        if (!isset($cityBuckets[$cityName])) {
                            $cityBuckets[$cityName] = driver_create_payload_bucket();
                        }
                        driver_merge_payload_bucket($cityBuckets[$cityName], $cityBucket);
                    }
                }
            }

            $payloadSummary = driver_finalize_payload_bucket($payloadBucket);
            $citySummary = [];
            foreach ($cityBuckets as $cityName => $bucketData) {
                $citySummary[$cityName] = driver_finalize_payload_bucket($bucketData);
            }
            if (!empty($citySummary)) {
                ksort($citySummary, SORT_FLAG_CASE | SORT_NATURAL);
            }
            $payloadSummary['city_breakdown'] = $citySummary;

            $scheduleWarehouses = [];
            foreach ($scheduleIds as $scheduleId) {
                $scheduleWarehouses[$scheduleId] = $scheduleWarehouseMap[$scheduleId] ?? [];
            }
            $allocations = driver_route_build_warehouse_allocations($scheduleWarehouses, $palletMap, $calculatedTotalsMap);
            $group['warehouse_allocations'] = $allocations;

            if (is_array($payloadSummary)) {
                $payloadSummary['pallets_total'] = $allocations['pallets_total'];
                $payloadSummary['manual_pallets_total'] = $allocations['manual_total_pallets'];
                $payloadSummary['calculated_pallets_total'] = $allocations['calculated_total_pallets'];
            }
            $group['payload_summary'] = $payloadSummary;

            unset($group['_status_priority'], $group['_city_map'], $group['_warehouse_map'], $group['_marketplace_map'], $group['_details'], $group['_status_map']);
            $result[] = $group;
        }

        usort($result, static function (array $a, array $b): int {
            $dtA = $a['dt'] ?? '';
            $dtB = $b['dt'] ?? '';
            if ($dtA !== '' && $dtB !== '') {
                return $dtA <=> $dtB;
            }
            if ($dtA === '' && $dtB !== '') {
                return 1;
            }
            if ($dtA !== '' && $dtB === '') {
                return -1;
            }
            $destA = mb_strtolower((string)($a['destination'] ?? ''), 'UTF-8');
            $destB = mb_strtolower((string)($b['destination'] ?? ''), 'UTF-8');
            return $destA <=> $destB;
        });

        return $result;
    }
}

if (!function_exists('driver_update_route_status')) {
    function driver_update_route_status(int $chatId, array $scheduleIds, string $status, array $details = []): array
    {
        global $conn;

        $status = trim((string)$status);
        if ($status === '') {
            throw new InvalidArgumentException('Некорректный статус.');
        }

        $allowed = driver_get_status_update_values();
        if (!in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('Этот статус недоступен.');
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id) {
            return $id > 0;
        })));
        if (empty($ids)) {
            throw new InvalidArgumentException('Некорректный список рейсов.');
        }

        $driver = getDriver($chatId);
        if (!$driver) {
            throw new RuntimeException('Профиль водителя не найден.');
        }

        $driverName = normalizeDriverValue($driver['driver_name'] ?? null);
        $driverPhone = trim((string)($driver['driver_phone'] ?? ''));
        $carNumber = trim((string)($driver['car_number'] ?? ''));
        $carBrand = trim((string)($driver['car_brand'] ?? ''));
        if ($driverName === '' || $driverPhone === '' || $carNumber === '' || $carBrand === '') {
            throw new RuntimeException('Чтобы обновлять статус, заполните профиль водителя.');
        }

        $requiresDetails = driver_status_requires_details($status);
        $gate = driver_normalize_gate_value($details['gate'] ?? '');
        $comment = driver_normalize_comment_value($details['comment'] ?? '');
        if ($requiresDetails && $gate === '') {
            throw new InvalidArgumentException('Укажите номер ворот.');
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $stmt = $conn->prepare("SELECT id, driver_name, driver_phone, car_number, car_brand, city, accept_date, delivery_date, unloading_gate FROM schedules WHERE id IN ($placeholders) AND archived = 0");
        if (!$stmt) {
            throw new RuntimeException('Не удалось получить данные рейсов: ' . $conn->error);
        }
        bindParams($stmt, $types, $ids);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($result && ($row = $result->fetch_assoc())) {
            $rows[(int)$row['id']] = $row;
        }
        if ($result instanceof mysqli_result) {
            $result->free();
        }
        $stmt->close();

        foreach ($ids as $scheduleId) {
            if (!isset($rows[$scheduleId])) {
                throw new RuntimeException('Рейс недоступен для обновления.');
            }
            $row = $rows[$scheduleId];
            $assignedName = normalizeDriverValue($row['driver_name'] ?? null);
            if ($assignedName === '' || $assignedName !== $driverName) {
                throw new RuntimeException('Рейс не закреплён за вашим профилем.');
            }
            $assignedPhone = trim((string)($row['driver_phone'] ?? ''));
            if ($assignedPhone !== '' && $assignedPhone !== $driverPhone) {
                throw new RuntimeException('Рейс уже закреплён за другим водителем.');
            }
            $assignedCar = trim((string)($row['car_number'] ?? ''));
            if ($assignedCar !== '' && $assignedCar !== $carNumber) {
                throw new RuntimeException('Рейс закреплён за другим автомобилем.');
            }
        }

        if (!$conn->begin_transaction()) {
            throw new RuntimeException('Не удалось начать транзакцию: ' . $conn->error);
        }

        try {
            $updateStmt = $conn->prepare('UPDATE schedules SET status = ?, unloading_gate = ?, driver_comment = ?, driver_message_at = ? WHERE id = ?');
            if (!$updateStmt) {
                throw new RuntimeException('Не удалось подготовить обновление статуса: ' . $conn->error);
            }
            $statusParam = $status;
            $gateParam = $gate !== '' ? $gate : null;
            $commentParam = $comment !== '' ? $comment : null;
            $messageAtParam = date('Y-m-d H:i:s');
            $scheduleIdParam = 0;
            $updateStmt->bind_param('ssssi', $statusParam, $gateParam, $commentParam, $messageAtParam, $scheduleIdParam);
            foreach ($ids as $scheduleId) {
                $scheduleIdParam = $scheduleId;
                $updateStmt->execute();
                if (!isset($rows[$scheduleId])) {
                    $rows[$scheduleId] = ['id' => $scheduleId];
                }
                $rows[$scheduleId]['unloading_gate'] = $gate !== '' ? $gate : ($rows[$scheduleId]['unloading_gate'] ?? null);
                $rows[$scheduleId]['driver_comment'] = $comment !== '' ? $comment : ($rows[$scheduleId]['driver_comment'] ?? null);
            }
            $updateStmt->close();

            try {
                $historyStmt = $conn->prepare('INSERT INTO driver_route_history (chat_id, schedule_id, status, gate, comment, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
            } catch (mysqli_sql_exception $exception) {
                $historyStmt = false;
                logMsg('DB ERROR (driver_update_route_status history prepare failed): ' . $exception->getMessage());
            }
            if ($historyStmt instanceof mysqli_stmt) {
                $historyChatId = $chatId;
                $historyScheduleId = 0;
                $historyStatus = $status;
                $historyGate = $gate;
                $historyComment = $comment;
                $historyStmt->bind_param('iisss', $historyChatId, $historyScheduleId, $historyStatus, $historyGate, $historyComment);
                foreach ($ids as $scheduleId) {
                    $historyScheduleId = $scheduleId;
                    try {
                        $historyStmt->execute();
                    } catch (mysqli_sql_exception $exception) {
                        logMsg('DB ERROR (driver_update_route_status history execute failed): ' . $exception->getMessage());
                    }
                }
                $historyStmt->close();
            }

            $conn->commit();
        } catch (Throwable $exception) {
            $conn->rollback();
            throw $exception;
        }

        $notificationStatuses = ['На складе', 'На выгрузке', 'Завершено'];
        if (in_array($status, $notificationStatuses, true)) {
            $scheduleMeta = [];
            foreach ($ids as $scheduleId) {
                $row = $rows[$scheduleId] ?? [];
                $city = trim((string)($row['city'] ?? ''));
                $dateRaw = $row['delivery_date'] ?? $row['accept_date'] ?? null;
                $dateFormatted = '';
                if ($dateRaw !== null && $dateRaw !== '') {
                    try {
                        $date = new DateTime((string)$dateRaw);
                        $dateFormatted = $date->format('d.m.Y');
                    } catch (Exception $e) {
                        $dateFormatted = (string)$dateRaw;
                    }
                }
                $gateValue = $gate !== '' ? $gate : trim((string)($row['unloading_gate'] ?? ''));

                $scheduleMeta[$scheduleId] = [
                    'city' => $city !== '' ? $city : 'Город не указан',
                    'date' => $dateFormatted !== '' ? $dateFormatted : 'Дата не указана',
                    'gate' => $gateValue !== '' ? $gateValue : 'не указаны',
                ];
            }

            $clientMap = [];
            if (!empty($ids)) {
                $clientPlaceholders = implode(',', array_fill(0, count($ids), '?'));
                $clientTypes = str_repeat('i', count($ids));
                $clientStmt = $conn->prepare("SELECT DISTINCT schedule_id, user_id AS client_id FROM orders WHERE schedule_id IN ($clientPlaceholders) AND user_id IS NOT NULL AND user_id <> 0");
                if ($clientStmt instanceof mysqli_stmt) {
                    bindParams($clientStmt, $clientTypes, $ids);
                    $clientStmt->execute();
                    if ($clientResult = $clientStmt->get_result()) {
                        while ($clientRow = $clientResult->fetch_assoc()) {
                            $scheduleId = (int)($clientRow['schedule_id'] ?? 0);
                            $clientId = (int)($clientRow['client_id'] ?? 0);
                            if ($scheduleId > 0 && $clientId > 0) {
                                if (!isset($clientMap[$scheduleId])) {
                                    $clientMap[$scheduleId] = [];
                                }
                                $clientMap[$scheduleId][$clientId] = $clientId;
                            }
                        }
                        $clientResult->free();
                    }
                    $clientStmt->close();
                } else {
                    logMsg('DB ERROR (driver_update_route_status client fetch prepare failed): ' . $conn->error);
                }
            }

            foreach ($ids as $scheduleId) {
                $clients = isset($clientMap[$scheduleId]) ? array_values($clientMap[$scheduleId]) : [];
                if (empty($clients)) {
                    continue;
                }
                $meta = $scheduleMeta[$scheduleId] ?? ['city' => 'Город не указан', 'date' => 'Дата не указана', 'gate' => 'не указаны'];
                $message = sprintf(
                    'Рейс №%d (%s, %s): статус «%s». Ворота: %s.',
                    $scheduleId,
                    $meta['city'],
                    $meta['date'],
                    $status,
                    $meta['gate']
                );

                foreach ($clients as $clientId) {
                    if (!sendNotification($conn, $clientId, $message)) {
                        logMsg(sprintf('driver_update_route_status notification failed: schedule_id=%d client_id=%d', $scheduleId, $clientId));
                    }
                }
            }
        }

        logMsg(sprintf(
            'driver_update_route_status success: chat_id=%d status=%s schedules=%s',
            $chatId,
            $status,
            implode(',', $ids)
        ));

        return [
            'status' => $status,
            'gate' => $gate,
            'comment' => $comment,
            'unloading_gate' => $gate,
            'driver_comment' => $comment,
            'driver_message_at' => $messageAtParam,
            'schedule_ids' => $ids,
        ];
    }
}

if (!function_exists('updateRoutesDriverId')) {
    function updateRoutesDriverId(mysqli $conn, array $routeIds, ?int $driverId): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $routeIds), static function ($id) {
            return $id > 0;
        })));

        if (empty($ids)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        if ($driverId !== null) {
            $sql = "UPDATE routes SET driver_id = ?, updated_at = NOW() WHERE id IN ($placeholders)";
            $types = 'i' . str_repeat('i', count($ids));
            $params = array_merge([$driverId], $ids);
        } else {
            $sql = "UPDATE routes SET driver_id = NULL, updated_at = NOW() WHERE id IN ($placeholders)";
            $types = str_repeat('i', count($ids));
            $params = $ids;
        }

        prepareAndExecuteWithRetry(
            $conn,
            $sql,
            static function (mysqli_stmt $stmt) use ($types, $params): void {
                bindParams($stmt, $types, $params);
                $stmt->execute();
            }
        );
    }
}

if (!function_exists('releaseDriverSchedules')) {
    function releaseDriverSchedules(mysqli $conn, array $scheduleIds, ?string $driverName = null): void
    {
        $scheduleIds = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id) {
            return $id > 0;
        })));
        if (empty($scheduleIds)) {
            return;
        }

        $routeIds = [];
        $routePlaceholders = implode(',', array_fill(0, count($scheduleIds), '?'));
        $routeTypes = str_repeat('i', count($scheduleIds));
        try {
            $fetched = prepareAndExecuteWithRetry(
                $conn,
                "SELECT DISTINCT route_id FROM schedules WHERE route_id IS NOT NULL AND id IN ($routePlaceholders)",
                static function (mysqli_stmt $stmt) use ($routeTypes, $scheduleIds): array {
                    bindParams($stmt, $routeTypes, $scheduleIds);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $ids = [];
                    while ($row = $result->fetch_assoc()) {
                        $routeId = (int)($row['route_id'] ?? 0);
                        if ($routeId > 0) {
                            $ids[$routeId] = $routeId;
                        }
                    }
                    return array_values($ids);
                }
            );
            $routeIds = $fetched;
        } catch (RuntimeException $exception) {
            logMsg('DB ERROR (releaseDriverSchedules fetch routes failed): ' . $exception->getMessage());
        } catch (mysqli_sql_exception $exception) {
            logMsg('DB ERROR (releaseDriverSchedules fetch routes failed): ' . $exception->getMessage());
        }

        $placeholders = implode(',', array_fill(0, count($scheduleIds), '?'));
        $sql = "UPDATE schedules SET status = 'Ожидает отправки', driver_name = NULL, driver_phone = NULL, car_number = NULL, car_brand = NULL, unloading_gate = NULL, driver_comment = NULL, driver_message_at = NULL WHERE id IN ($placeholders)";
        $types = str_repeat('i', count($scheduleIds));
        $params = $scheduleIds;
        $driverNameFilter = $driverName !== null ? normalizeDriverValue($driverName) : '';
        if ($driverNameFilter !== '') {
            $sql .= ' AND TRIM(driver_name) = ?';
            $types .= 's';
            $params[] = $driverNameFilter;
        }
        try {
            prepareAndExecuteWithRetry(
                $conn,
                $sql,
                static function (mysqli_stmt $stmt) use ($types, $params): void {
                    bindParams($stmt, $types, $params);
                    $stmt->execute();
                }
            );
        } catch (RuntimeException $exception) {
            logMsg('DB ERROR (releaseDriverSchedules prepare failed): ' . $exception->getMessage());
        } catch (mysqli_sql_exception $exception) {
            logMsg('DB ERROR (releaseDriverSchedules execute failed): ' . $exception->getMessage());
        }

        if (!empty($scheduleIds)) {
            $palletPlaceholders = implode(',', array_fill(0, count($scheduleIds), '?'));
            $palletTypes = str_repeat('i', count($scheduleIds));
            $palletParams = array_values($scheduleIds);
            try {
                prepareAndExecuteWithRetry(
                    $conn,
                    "DELETE FROM driver_route_pallets WHERE schedule_id IN ($palletPlaceholders)",
                    static function (mysqli_stmt $stmt) use ($palletTypes, $palletParams): void {
                        bindParams($stmt, $palletTypes, $palletParams);
                        $stmt->execute();
                    }
                );
            } catch (RuntimeException $exception) {
                logMsg('DB ERROR (releaseDriverSchedules pallets prepare failed): ' . $exception->getMessage());
            } catch (mysqli_sql_exception $exception) {
                logMsg('DB ERROR (releaseDriverSchedules pallets execute failed): ' . $exception->getMessage());
            }
            try {
                driver_route_delete_boxes_per_pallet($conn, $scheduleIds);
            } catch (Throwable $exception) {
                logMsg('DB ERROR (releaseDriverSchedules pallet settings failed): ' . $exception->getMessage());
            }
        }

        if (!empty($routeIds)) {
            try {
                updateRoutesDriverId($conn, $routeIds, null);
            } catch (Throwable $exception) {
                logMsg('DB ERROR (releaseDriverSchedules routes failed): ' . $exception->getMessage());
            }
        }
    }
}

if (!function_exists('releaseDriverRoutes')) {
    function releaseDriverRoutes(int $chatId, array $scheduleIds): void
    {
        global $conn;
        $ids = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id) {
            return $id > 0;
        })));
        if (empty($ids)) {
            return;
        }

        $driver = getDriver($chatId);
        $driverName = $driver ? normalizeDriverValue($driver['driver_name'] ?? null) : null;
        releaseDriverSchedules($conn, $ids, $driverName);

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = 'i' . str_repeat('i', count($ids));
        $params = array_merge([$chatId], $ids);

        try {
            prepareAndExecuteWithRetry(
                $conn,
                "DELETE FROM driver_route_sequence WHERE chat_id = ? AND schedule_id IN ($placeholders)",
                static function (mysqli_stmt $stmt) use ($types, $params): void {
                    bindParams($stmt, $types, $params);
                    $stmt->execute();
                }
            );
        } catch (RuntimeException $exception) {
            logMsg('DB ERROR (releaseDriverRoutes sequence prepare failed): ' . $exception->getMessage());
        } catch (mysqli_sql_exception $exception) {
            logMsg('DB ERROR (releaseDriverRoutes sequence execute failed): ' . $exception->getMessage());
        }

        driver_clear_route_payload($chatId, $ids);
    }
}

if (!function_exists('driver_sync_route_sequence')) {
    function driver_sync_route_sequence(int $chatId, array $selectedIds): void
    {
        global $conn;
        $selected = array_values(array_unique(array_filter(array_map('intval', $selectedIds), static function ($id) {
            return $id > 0;
        })));

        $existing = [];
        $stmt = $conn->prepare('SELECT schedule_id FROM driver_route_sequence WHERE chat_id = ? AND schedule_id <> 0');
        if ($stmt) {
            $stmt->bind_param('i', $chatId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $existing[] = (int)$row['schedule_id'];
            }
            $stmt->close();
        }

        $toDelete = array_diff($existing, $selected);
        if (!empty($toDelete)) {
            $placeholders = implode(',', array_fill(0, count($toDelete), '?'));
            $types = 'i' . str_repeat('i', count($toDelete));
            $params = array_merge([$chatId], array_values($toDelete));
            $del = $conn->prepare("DELETE FROM driver_route_sequence WHERE chat_id = ? AND schedule_id IN ($placeholders)");
            if ($del) {
                bindParams($del, $types, $params);
                $del->execute();
                $del->close();
            }
        }

        $toInsert = array_diff($selected, $existing);
        if (!empty($toInsert)) {
            $ins = $conn->prepare('INSERT INTO driver_route_sequence (chat_id, schedule_id, sequence) VALUES (?, ?, NULL)');
            if ($ins) {
                foreach ($toInsert as $scheduleId) {
                    $sid = (int)$scheduleId;
                    $ins->bind_param('ii', $chatId, $sid);
                    $ins->execute();
                }
                $ins->close();
            }
        }
    }
}

if (!function_exists('driver_clear_route_payload')) {
    function driver_clear_route_payload(int $chatId, array $removedScheduleIds): void
    {
        global $conn;
        if (empty($removedScheduleIds)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($removedScheduleIds), '?'));
        $types = 'i' . str_repeat('i', count($removedScheduleIds));
        $params = array_merge([$chatId], array_values($removedScheduleIds));
        try {
            prepareAndExecuteWithRetry(
                $conn,
                'DELETE FROM driver_route_sequence WHERE chat_id = ? AND schedule_id = 0',
                static function (mysqli_stmt $stmt) use ($chatId): void {
                    $stmt->bind_param('i', $chatId);
                    $stmt->execute();
                }
            );
        } catch (RuntimeException $exception) {
            logMsg('DB ERROR (driver_clear_route_payload sequence prepare failed): ' . $exception->getMessage());
        } catch (mysqli_sql_exception $exception) {
            logMsg('DB ERROR (driver_clear_route_payload sequence execute failed): ' . $exception->getMessage());
        }

        try {
            prepareAndExecuteWithRetry(
                $conn,
                "DELETE FROM driver_route_history WHERE chat_id = ? AND schedule_id IN ($placeholders)",
                static function (mysqli_stmt $stmt) use ($types, $params): void {
                    bindParams($stmt, $types, $params);
                    $stmt->execute();
                }
            );
        } catch (RuntimeException $exception) {
            logMsg('DB ERROR (driver_clear_route_payload history prepare failed): ' . $exception->getMessage());
        } catch (mysqli_sql_exception $exception) {
            logMsg('DB ERROR (driver_clear_route_payload history execute failed): ' . $exception->getMessage());
        }

        $scheduleTypes = str_repeat('i', count($removedScheduleIds));
        $scheduleParams = array_values($removedScheduleIds);
        if (!empty($scheduleParams)) {
            try {
                prepareAndExecuteWithRetry(
                    $conn,
                    "DELETE FROM driver_route_pallets WHERE schedule_id IN ($placeholders)",
                    static function (mysqli_stmt $stmt) use ($scheduleTypes, $scheduleParams): void {
                        bindParams($stmt, $scheduleTypes, $scheduleParams);
                        $stmt->execute();
                    }
                );
            } catch (RuntimeException $exception) {
                logMsg('DB ERROR (driver_clear_route_payload pallets prepare failed): ' . $exception->getMessage());
            } catch (mysqli_sql_exception $exception) {
                logMsg('DB ERROR (driver_clear_route_payload pallets execute failed): ' . $exception->getMessage());
            }
        }

        if (!empty($scheduleParams)) {
            try {
                driver_route_delete_boxes_per_pallet($conn, $scheduleParams);
            } catch (Throwable $exception) {
                logMsg('DB ERROR (driver_clear_route_payload pallet settings failed): ' . $exception->getMessage());
            }
        }
    }
}

if (!function_exists('driver_route_normalize_warehouse_key')) {
    function driver_route_normalize_warehouse_key(string $name): string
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
}

if (!function_exists('driver_route_extract_warehouses')) {
    /**
     * @param mixed $raw
     * @return string[]
     */
    function driver_route_extract_warehouses($raw): array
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
                return driver_route_extract_warehouses($decoded);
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
}

if (!function_exists('driver_route_fetch_pallet_map')) {
    function driver_route_fetch_pallet_map(mysqli $conn, array $scheduleIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id) {
            return $id > 0;
        })));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $entries = [];

        $palletsQuery = "SELECT schedule_id, warehouse, pallets, updated_at, updated_by FROM driver_route_pallets WHERE schedule_id IN ($placeholders)";
        try {
            prepareAndExecuteWithRetry(
                $conn,
                $palletsQuery,
                static function (mysqli_stmt $stmt) use ($types, $ids, &$entries): void {
                    bindParams($stmt, $types, $ids);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $scheduleId = (int)($row['schedule_id'] ?? 0);
                        if ($scheduleId <= 0) {
                            continue;
                        }
                        $warehouse = trim((string)($row['warehouse'] ?? ''));
                        if ($warehouse === '') {
                            continue;
                        }
                        $entries[] = [
                            'schedule_id' => $scheduleId,
                            'warehouse' => $warehouse,
                            'pallets' => (int)($row['pallets'] ?? 0),
                            'updated_at' => driver_normalize_datetime_value($row['updated_at'] ?? null),
                            'updated_by' => isset($row['updated_by']) ? (int)$row['updated_by'] : null,
                        ];
                    }
                }
            );
        } catch (RuntimeException | mysqli_sql_exception $exception) {
            $idsText = implode(',', $ids);
            logMsg(sprintf(
                'driver_route_fetch_pallet_map failed for IDs [%s]: %s (code: %s, sql: %s)',
                $idsText,
                $exception->getMessage(),
                (string)$exception->getCode(),
                $palletsQuery
            ));
            return [];
        }

        if (empty($entries)) {
            return [];
        }

        $map = [];
        $userIds = [];
        foreach ($entries as $entry) {
            $scheduleId = $entry['schedule_id'];
            $key = driver_route_normalize_warehouse_key($entry['warehouse']);
            if ($key === '') {
                continue;
            }
            if (!isset($map[$scheduleId])) {
                $map[$scheduleId] = [];
            }
            $map[$scheduleId][$key] = [
                'warehouse' => $entry['warehouse'],
                'pallets' => $entry['pallets'],
                'updated_at' => $entry['updated_at'],
                'updated_by' => $entry['updated_by'],
                'updated_by_name' => null,
            ];
            if (!empty($entry['updated_by'])) {
                $userIds[$entry['updated_by']] = $entry['updated_by'];
            }
        }

        if (!empty($userIds)) {
            $userPlaceholders = implode(',', array_fill(0, count($userIds), '?'));
            $userTypes = str_repeat('i', count($userIds));
            $userValues = array_values($userIds);

            $usersQuery = "SELECT id, name, email FROM users WHERE id IN ($userPlaceholders)";
            try {
                prepareAndExecuteWithRetry(
                    $conn,
                    $usersQuery,
                    static function (mysqli_stmt $stmt) use ($userTypes, $userValues, &$map): void {
                        bindParams($stmt, $userTypes, $userValues);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $labels = [];
                        while ($row = $result->fetch_assoc()) {
                            $userId = (int)($row['id'] ?? 0);
                            $name = trim((string)($row['name'] ?? ''));
                            $email = trim((string)($row['email'] ?? ''));
                            if ($name !== '') {
                                $labels[$userId] = $name;
                            } elseif ($email !== '') {
                                $labels[$userId] = $email;
                            } else {
                                $labels[$userId] = 'ID ' . $userId;
                            }
                        }
                        foreach ($map as &$entriesList) {
                            foreach ($entriesList as &$entry) {
                                $uid = $entry['updated_by'];
                                if ($uid && isset($labels[$uid])) {
                                    $entry['updated_by_name'] = $labels[$uid];
                                }
                            }
                            unset($entry);
                        }
                        unset($entriesList);
                    }
                );
            } catch (RuntimeException | mysqli_sql_exception $exception) {
                $userIdsText = implode(',', $userValues);
                logMsg(sprintf(
                    'driver_route_fetch_pallet_map user lookup failed for IDs [%s]: %s (code: %s, sql: %s)',
                    $userIdsText,
                    $exception->getMessage(),
                    (string)$exception->getCode(),
                    $usersQuery
                ));
            }
        }

        return $map;
    }
}

if (!function_exists('driver_route_fetch_pallet_settings')) {
    function driver_route_fetch_pallet_settings(mysqli $conn, array $scheduleIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id) {
            return $id > 0;
        })));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $settings = [];

        $settingsQuery = "SELECT schedule_id, boxes_per_pallet FROM driver_route_pallet_settings WHERE schedule_id IN ($placeholders)";
        try {
            prepareAndExecuteWithRetry(
                $conn,
                $settingsQuery,
                static function (mysqli_stmt $stmt) use ($types, $ids, &$settings): void {
                    bindParams($stmt, $types, $ids);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $scheduleId = (int)($row['schedule_id'] ?? 0);
                        if ($scheduleId <= 0) {
                            continue;
                        }
                        if (!isset($row['boxes_per_pallet'])) {
                            continue;
                        }
                        $value = $row['boxes_per_pallet'];
                        if ($value === null) {
                            continue;
                        }
                        $settings[$scheduleId] = (float)$value;
                    }
                }
            );
        } catch (RuntimeException | mysqli_sql_exception $exception) {
            $idsText = implode(',', $ids);
            logMsg(sprintf(
                'driver_route_fetch_pallet_settings failed for IDs [%s]: %s (code: %s, sql: %s)',
                $idsText,
                $exception->getMessage(),
                (string)$exception->getCode(),
                $settingsQuery
            ));
            return [];
        }

        return $settings;
    }
}

if (!function_exists('driver_route_save_boxes_per_pallet')) {
    function driver_route_save_boxes_per_pallet(mysqli $conn, int $scheduleId, ?float $boxesPerPallet, ?int $userId = null): void
    {
        $scheduleId = (int)$scheduleId;
        if ($scheduleId <= 0) {
            return;
        }

        if ($boxesPerPallet === null || $boxesPerPallet <= 0) {
            driver_route_delete_boxes_per_pallet($conn, [$scheduleId]);
            return;
        }

        $stmt = $conn->prepare('INSERT INTO driver_route_pallet_settings (schedule_id, boxes_per_pallet, updated_by, updated_at) VALUES (?, ?, NULLIF(?, 0), NOW()) '
            . 'ON DUPLICATE KEY UPDATE boxes_per_pallet = VALUES(boxes_per_pallet), updated_by = VALUES(updated_by), updated_at = NOW()');
        if (!$stmt) {
            throw new RuntimeException('Не удалось сохранить коэффициент паллет: ' . $conn->error);
        }
        $userParam = $userId !== null ? (int)$userId : 0;
        $stmt->bind_param('idi', $scheduleId, $boxesPerPallet, $userParam);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('driver_route_delete_boxes_per_pallet')) {
    function driver_route_delete_boxes_per_pallet(mysqli $conn, array $scheduleIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $scheduleIds), static function ($id) {
            return $id > 0;
        })));
        if (empty($ids)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        prepareAndExecuteWithRetry(
            $conn,
            "DELETE FROM driver_route_pallet_settings WHERE schedule_id IN ($placeholders)",
            static function (mysqli_stmt $stmt) use ($types, $ids): void {
                bindParams($stmt, $types, $ids);
                $stmt->execute();
            }
        );
    }
}

if (!function_exists('driver_route_values_have_any')) {
    function driver_route_values_have_any($value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (driver_route_values_have_any($item)) {
                    return true;
                }
            }
            return false;
        }

        if ($value === null) {
            return false;
        }

        if (is_string($value)) {
            return trim($value) !== '';
        }

        return is_numeric($value);
    }
}

if (!function_exists('driver_route_collect_numeric_values')) {
    function driver_route_collect_numeric_values($value, array &$collected): void
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                driver_route_collect_numeric_values($item, $collected);
            }
            return;
        }

        if ($value === null) {
            return;
        }

        if (is_string($value)) {
            $normalized = trim(str_replace(',', '.', $value));
            if ($normalized === '' || !is_numeric($normalized)) {
                return;
            }
            $value = $normalized;
        }

        if (!is_numeric($value)) {
            return;
        }

        $numeric = (float)$value;
        if (!is_finite($numeric)) {
            return;
        }

        $collected[] = $numeric;
    }
}

if (!function_exists('driver_route_normalize_numeric_key')) {
    function driver_route_normalize_numeric_key(float $value): string
    {
        $rounded = round($value);
        if (abs($value - $rounded) < 0.0001) {
            return (string)(int)$rounded;
        }

        return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
    }
}

if (!function_exists('driver_route_cast_aggregated_number')) {
    function driver_route_cast_aggregated_number(float $value)
    {
        $rounded = round($value);
        if (abs($value - $rounded) < 0.0001) {
            return (int)$rounded;
        }

        return $value;
    }
}

if (!function_exists('driver_route_aggregate_numeric_values')) {
    function driver_route_aggregate_numeric_values(array $values): array
    {
        $collected = [];
        driver_route_collect_numeric_values($values, $collected);
        $hasAny = driver_route_values_have_any($values);

        if (empty($collected)) {
            return [
                'total' => 0.0,
                'has_any' => $hasAny,
                'consistent' => true,
                'unique_values' => [],
                'values' => [],
            ];
        }

        $uniqueMap = [];
        foreach ($collected as $numeric) {
            $key = driver_route_normalize_numeric_key($numeric);
            $uniqueMap[$key] = $numeric;
        }

        $uniqueValues = array_values($uniqueMap);
        $consistent = count($uniqueValues) <= 1;
        $total = $consistent ? $uniqueValues[0] : array_sum($uniqueValues);

        return [
            'total' => $total,
            'has_any' => $hasAny,
            'consistent' => $consistent,
            'unique_values' => $uniqueValues,
            'values' => $collected,
        ];
    }
}

if (!function_exists('driver_route_collapse_numeric_list')) {
    function driver_route_collapse_numeric_list(array $values)
    {
        $aggregate = driver_route_aggregate_numeric_values($values);
        if (empty($aggregate['unique_values'])) {
            return null;
        }

        return driver_route_cast_aggregated_number($aggregate['total']);
    }
}

if (!function_exists('driver_route_build_warehouse_allocations')) {
    function driver_route_build_warehouse_allocations(array $scheduleWarehouses, array $palletMap, array $calculatedTotals = []): array
    {
        $overallLastUpdated = null;
        $overallMap = [];
        $overallOrder = [];
        $scheduleSummaries = [];
        $overallManualValues = [];
        $overallCalculatedValues = [];
        $overallResolvedValues = [];

        foreach ($scheduleWarehouses as $scheduleId => $warehouses) {
            $scheduleId = (int)$scheduleId;
            if ($scheduleId <= 0) {
                continue;
            }

            if (!is_array($warehouses)) {
                $warehouses = driver_route_extract_warehouses($warehouses);
            }

            $warehouses = array_values(array_filter($warehouses, static function ($value) {
                return trim((string)$value) !== '';
            }));

            $scheduleEntries = $palletMap[$scheduleId] ?? [];
            $items = [];
            $seen = [];
            $scheduleWarehouseValues = [];
            $scheduleCalculated = null;
            $scheduleManual = null;
            $scheduleResolved = null;

            if (isset($calculatedTotals[$scheduleId])) {
                $totalsEntry = $calculatedTotals[$scheduleId];
                if (is_array($totalsEntry)) {
                    if (isset($totalsEntry['manual']) && is_numeric($totalsEntry['manual'])) {
                        $scheduleManual = max(0.0, (float)$totalsEntry['manual']);
                    }
                    if (isset($totalsEntry['calculated']) && is_numeric($totalsEntry['calculated'])) {
                        $scheduleCalculated = max(0.0, (float)$totalsEntry['calculated']);
                    }
                    if (isset($totalsEntry['total']) && is_numeric($totalsEntry['total'])) {
                        $scheduleResolved = max(0.0, (float)$totalsEntry['total']);
                    }
                } elseif (is_numeric($totalsEntry)) {
                    $scheduleResolved = max(0.0, (float)$totalsEntry);
                }
            }

            if ($scheduleResolved === null) {
                if ($scheduleManual !== null) {
                    $scheduleResolved = $scheduleManual;
                } elseif ($scheduleCalculated !== null) {
                    $scheduleResolved = $scheduleCalculated;
                }
            }

            $scheduleLastUpdated = null;

            foreach ($warehouses as $warehouseName) {
                $name = trim((string)$warehouseName);
                if ($name === '') {
                    continue;
                }

                $key = driver_route_normalize_warehouse_key($name);
                if ($key === '') {
                    continue;
                }

                $seen[$key] = true;

                $entry = $scheduleEntries[$key] ?? null;
                $displayName = $entry['warehouse'] ?? $name;
                $palletCount = null;
                if (isset($entry['pallets']) && is_numeric($entry['pallets'])) {
                    $palletCount = (int)$entry['pallets'];
                    if (!isset($scheduleWarehouseValues[$key])) {
                        $scheduleWarehouseValues[$key] = [];
                    }
                    $scheduleWarehouseValues[$key][] = $palletCount;
                }

                if (!isset($overallMap[$key])) {
                    $overallMap[$key] = [
                        'name' => $displayName,
                        'key' => $key,
                        'values' => [],
                        'updated_at' => null,
                    ];
                    $overallOrder[] = $key;
                } elseif ($displayName !== '' && trim((string)$overallMap[$key]['name']) === '') {
                    $overallMap[$key]['name'] = $displayName;
                }

                if ($palletCount !== null) {
                    if (!isset($overallMap[$key]['values'][$scheduleId])) {
                        $overallMap[$key]['values'][$scheduleId] = [];
                    }
                    $overallMap[$key]['values'][$scheduleId][] = $palletCount;
                }

                $updatedAt = $entry['updated_at'] ?? null;
                if ($updatedAt !== null && ($scheduleLastUpdated === null || $updatedAt > $scheduleLastUpdated)) {
                    $scheduleLastUpdated = $updatedAt;
                }
                if ($updatedAt !== null && ($overallLastUpdated === null || $updatedAt > $overallLastUpdated)) {
                    $overallLastUpdated = $updatedAt;
                }
                if ($updatedAt !== null && ($overallMap[$key]['updated_at'] === null || $updatedAt > $overallMap[$key]['updated_at'])) {
                    $overallMap[$key]['updated_at'] = $updatedAt;
                }

                $items[] = [
                    'name' => $displayName,
                    'key' => $key,
                    'pallets' => $palletCount,
                    'updated_at' => $updatedAt,
                    'updated_by' => $entry['updated_by'] ?? null,
                    'updated_by_name' => $entry['updated_by_name'] ?? null,
                ];
            }

            foreach ($scheduleEntries as $key => $entry) {
                if (isset($seen[$key])) {
                    continue;
                }

                $displayName = trim((string)($entry['warehouse'] ?? ''));
                if ($displayName === '') {
                    $displayName = $key;
                }

                $palletCount = null;
                if (isset($entry['pallets']) && is_numeric($entry['pallets'])) {
                    $palletCount = (int)$entry['pallets'];
                    if (!isset($scheduleWarehouseValues[$key])) {
                        $scheduleWarehouseValues[$key] = [];
                    }
                    $scheduleWarehouseValues[$key][] = $palletCount;
                }

                if (!isset($overallMap[$key])) {
                    $overallMap[$key] = [
                        'name' => $displayName,
                        'key' => $key,
                        'values' => [],
                        'updated_at' => null,
                    ];
                    $overallOrder[] = $key;
                } elseif ($displayName !== '' && trim((string)$overallMap[$key]['name']) === '') {
                    $overallMap[$key]['name'] = $displayName;
                }

                if ($palletCount !== null) {
                    if (!isset($overallMap[$key]['values'][$scheduleId])) {
                        $overallMap[$key]['values'][$scheduleId] = [];
                    }
                    $overallMap[$key]['values'][$scheduleId][] = $palletCount;
                }

                $updatedAt = $entry['updated_at'] ?? null;
                if ($updatedAt !== null && ($scheduleLastUpdated === null || $updatedAt > $scheduleLastUpdated)) {
                    $scheduleLastUpdated = $updatedAt;
                }
                if ($updatedAt !== null && ($overallLastUpdated === null || $updatedAt > $overallLastUpdated)) {
                    $overallLastUpdated = $updatedAt;
                }
                if ($updatedAt !== null && ($overallMap[$key]['updated_at'] === null || $updatedAt > $overallMap[$key]['updated_at'])) {
                    $overallMap[$key]['updated_at'] = $updatedAt;
                }

                $items[] = [
                    'name' => $displayName,
                    'key' => $key,
                    'pallets' => $palletCount,
                    'updated_at' => $updatedAt,
                    'updated_by' => $entry['updated_by'] ?? null,
                    'updated_by_name' => $entry['updated_by_name'] ?? null,
                ];
            }

            $scheduleTotalValue = 0.0;
            foreach ($scheduleWarehouseValues as $values) {
                $aggregate = driver_route_aggregate_numeric_values($values);
                if (!empty($aggregate['unique_values'])) {
                    $scheduleTotalValue += $aggregate['total'];
                }
            }

            $scheduleTotal = driver_route_cast_aggregated_number((float)$scheduleTotalValue);

            $finalTotal = $scheduleResolved;
            if ($finalTotal === null) {
                if ($scheduleManual !== null) {
                    $finalTotal = $scheduleManual;
                } elseif ($scheduleCalculated !== null) {
                    $finalTotal = $scheduleCalculated;
                } else {
                    $finalTotal = (float)$scheduleTotal;
                }
            }

            $scheduleSummaries[] = [
                'schedule_id' => $scheduleId,
                'warehouses' => $items,
                'total_pallets' => $scheduleTotal,
                'last_updated_at' => $scheduleLastUpdated,
                'pallets_total' => $finalTotal,
                'manual_total_pallets' => $scheduleManual,
                'calculated_total_pallets' => $scheduleCalculated,
            ];

            if ($scheduleManual !== null) {
                $overallManualValues[$scheduleId] = $scheduleManual;
            }
            if ($scheduleCalculated !== null) {
                $overallCalculatedValues[$scheduleId] = $scheduleCalculated;
            }
            if ($finalTotal !== null) {
                $overallResolvedValues[$scheduleId] = $finalTotal;
            }
        }

        $overallWarehouses = [];
        $overallTotalValue = 0.0;

        foreach ($overallOrder as $key) {
            if (!isset($overallMap[$key])) {
                continue;
            }

            $warehouseEntry = $overallMap[$key];
            $aggregate = driver_route_aggregate_numeric_values($warehouseEntry['values']);
            $hasNumeric = !empty($aggregate['unique_values']);
            $aggregatedTotal = $hasNumeric ? $aggregate['total'] : 0.0;

            if ($hasNumeric) {
                $overallTotalValue += $aggregatedTotal;
            }

            $scheduleValues = [];
            foreach ($warehouseEntry['values'] as $scheduleId => $values) {
                $scheduleValues[(int)$scheduleId] = driver_route_collapse_numeric_list((array)$values);
            }

            ksort($scheduleValues, SORT_NUMERIC);

            $overallWarehouses[] = [
                'name' => $warehouseEntry['name'],
                'key' => $warehouseEntry['key'],
                'pallets' => $hasNumeric ? driver_route_cast_aggregated_number((float)$aggregatedTotal) : null,
                'has_mixed_values' => $aggregate['has_any'] && !$aggregate['consistent'],
                'updated_at' => $warehouseEntry['updated_at'],
                'schedule_values' => $scheduleValues,
            ];
        }

        $overallManualAggregate = driver_route_aggregate_numeric_values($overallManualValues);
        $overallCalculatedAggregate = driver_route_aggregate_numeric_values($overallCalculatedValues);
        $overallResolvedAggregate = driver_route_aggregate_numeric_values($overallResolvedValues);

        $overallTotal = driver_route_cast_aggregated_number((float)$overallTotalValue);
        $overallManualTotal = !empty($overallManualAggregate['unique_values']) ? $overallManualAggregate['total'] : 0.0;
        $overallCalculatedTotal = !empty($overallCalculatedAggregate['unique_values']) ? $overallCalculatedAggregate['total'] : 0.0;
        $overallResolvedTotal = !empty($overallResolvedAggregate['unique_values']) ? $overallResolvedAggregate['total'] : 0.0;

        return [
            'total_pallets' => $overallTotal,
            'pallets_total' => $overallResolvedTotal,
            'manual_total_pallets' => $overallManualTotal,
            'calculated_total_pallets' => $overallCalculatedTotal,
            'last_updated_at' => $overallLastUpdated,
            'warehouses' => $overallWarehouses,
            'schedules' => $scheduleSummaries,
        ];
    }
}
if (!function_exists('driver_confirm_selection')) {
    function driver_confirm_selection(int $chatId, ?string $marketplace, string $city, string $date, array $selectedIds): array
    {
        global $conn;

        $city = trim($city);
        $date = trim($date);
        if ($city === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new InvalidArgumentException('Некорректные город или дата');
        }
        $marketplaceValue = trim((string)$marketplace);

        $driver = getDriver($chatId);
        if (!$driver) {
            throw new RuntimeException('Сначала заполните профиль водителя.');
        }
        $driverName = normalizeDriverValue($driver['driver_name'] ?? null);
        $driverPhone = trim((string)($driver['driver_phone'] ?? ''));
        $carNumber = trim((string)($driver['car_number'] ?? ''));
        $carBrand = trim((string)($driver['car_brand'] ?? ''));

        if ($driverName === '' || $driverPhone === '' || $carNumber === '' || $carBrand === '') {
            throw new RuntimeException('Для бронирования рейсов необходимо заполнить профиль.');
        }

        $selected = array_values(array_unique(array_filter(array_map('intval', $selectedIds), static function ($id) {
            return $id > 0;
        })));

        $statuses = getDriverAllowedStatuses();
        if (empty($statuses)) {
            return [];
        }

        $conn->begin_transaction();
        try {
            $sqlCurrent = "SELECT id FROM schedules WHERE city = ? AND DATE(accept_date) = ? AND archived = 0 AND TRIM(driver_name) = ?";
            $paramsCurrent = [$city, $date, $driverName];
            $typesCurrent = 'sss';
            if ($marketplaceValue !== '') {
                $sqlCurrent .= ' AND marketplace = ?';
                $paramsCurrent[] = $marketplaceValue;
                $typesCurrent .= 's';
            }
            $currentStmt = $conn->prepare($sqlCurrent);
            if (!$currentStmt) {
                throw new RuntimeException('prepare current schedules failed: ' . $conn->error);
            }
            bindParams($currentStmt, $typesCurrent, $paramsCurrent);
            $currentStmt->execute();
            $currentRes = $currentStmt->get_result();
            $alreadyAssigned = [];
            while ($row = $currentRes->fetch_assoc()) {
                $alreadyAssigned[] = (int)$row['id'];
            }
            $currentStmt->close();

            $toRelease = array_diff($alreadyAssigned, $selected);
            if (!empty($toRelease)) {
                releaseDriverSchedules($conn, $toRelease, $driverName);
            }

            if (!empty($selected)) {
                $lockStmt = $conn->prepare(
                    'SELECT id, city, DATE(accept_date) AS dt, driver_name, status, marketplace FROM schedules WHERE id = ? FOR UPDATE'
                );
                $updStmt = $conn->prepare(
                    'UPDATE schedules SET driver_name = ?, driver_phone = ?, car_number = ?, car_brand = ? WHERE id = ?'
                );
                if (!$lockStmt || !$updStmt) {
                    throw new RuntimeException('prepare assignment failed: ' . $conn->error);
                }

                foreach ($selected as $scheduleId) {
                    $sid = (int)$scheduleId;
                    $lockStmt->bind_param('i', $sid);
                    $lockStmt->execute();
                    $lockRes = $lockStmt->get_result();
                    $row = $lockRes ? $lockRes->fetch_assoc() : null;
                    if ($lockRes instanceof mysqli_result) {
                        $lockRes->free();
                    }
                    if (!$row || $row['city'] !== $city || $row['dt'] !== $date) {
                        throw new RuntimeException('Рейс больше недоступен.');
                    }
                    $rowMarketplace = trim((string)($row['marketplace'] ?? ''));
                    if ($marketplaceValue !== '' && $rowMarketplace !== $marketplaceValue) {
                        throw new RuntimeException('Рейс относится к другому маркетплейсу.');
                    }
                    if (!in_array($row['status'], $statuses, true)) {
                        throw new RuntimeException('Статус рейса недоступен для назначения.');
                    }
                    $assignedNormalized = normalizeDriverValue($row['driver_name'] ?? null);
                    if ($assignedNormalized !== '' && $assignedNormalized !== $driverName) {
                        throw new RuntimeException('Рейс уже занят другим водителем.');
                    }
                    $updStmt->bind_param('ssssi', $driverName, $driverPhone, $carNumber, $carBrand, $sid);
                    $updStmt->execute();
                }

                $lockStmt->close();
                $updStmt->close();
            }

            driver_sync_route_sequence($chatId, $selected);
            driver_clear_route_payload($chatId, $toRelease ?? []);
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            logMsg('driver_confirm_selection error: ' . $e->getMessage());
            throw $e;
        }

        $assigned = [];
        if (!empty($selected)) {
            $placeholders = implode(',', array_fill(0, count($selected), '?'));
            $types = str_repeat('i', count($selected));
            $stmt = $conn->prepare("SELECT id, warehouses, status, marketplace FROM schedules WHERE id IN ($placeholders) ORDER BY accept_date, id");
            if ($stmt) {
                bindParams($stmt, $types, $selected);
                $stmt->execute();
                $assigned = $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
                $stmt->close();
            }
        }
        return $assigned;
    }
}

if (!function_exists('releaseDriverRouteById')) {
    function releaseDriverRouteById(int $chatId, int $scheduleId): void
    {
        releaseDriverRoutes($chatId, [$scheduleId]);
    }
}

if (!function_exists('driver_chat_normalize_message_text')) {
    function driver_chat_normalize_message_text(string $message): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $message);
        $normalized = preg_replace("/\s+$/mu", '', $normalized ?? '');
        $normalized = preg_replace("/^[\t ]+/mu", '', $normalized ?? '');
        $normalized = trim((string)$normalized);
        if ($normalized === '') {
            return '';
        }
        if (mb_strlen($normalized, 'UTF-8') > 2000) {
            $normalized = mb_substr($normalized, 0, 2000, 'UTF-8');
        }
        return $normalized;
    }
}

if (!function_exists('driver_chat_require_driver_profile')) {
    function driver_chat_require_driver_profile(int $chatId): array
    {
        $driver = getDriver($chatId) ?? [];
        $registration = getRegistration($chatId) ?? [];

        $fio = normalizeDriverValue($driver['driver_name'] ?? $registration['fio'] ?? '');
        $phone = trim((string)($driver['driver_phone'] ?? $registration['phone'] ?? ''));
        $carNumber = trim((string)($driver['car_number'] ?? $registration['car_number'] ?? ''));
        $carBrand = trim((string)($driver['car_brand'] ?? $registration['car_brand'] ?? ''));

        if ($fio === '' || $phone === '' || $carNumber === '' || $carBrand === '') {
            throw new RuntimeException('Чтобы отправлять сообщения, заполните профиль водителя.');
        }

        return [
            'fio' => $fio,
            'phone' => $phone,
            'car_number' => $carNumber,
            'car_brand' => $carBrand,
            'driver' => $driver,
            'registration' => $registration,
        ];
    }
}

if (!function_exists('driver_chat_load_schedule')) {
    function driver_chat_load_schedule(int $scheduleId): ?array
    {
        global $conn;

        $stmt = $conn->prepare(
            'SELECT id, city, warehouses, marketplace, status, driver_name, driver_phone, car_number, car_brand, archived, ' .
            'DATE(COALESCE(delivery_date, accept_date)) AS dt FROM schedules WHERE id = ?'
        );
        if (!$stmt) {
            throw new RuntimeException('Не удалось получить данные рейса: ' . $conn->error);
        }
        $stmt->bind_param('i', $scheduleId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();

        return $row ?: null;
    }
}

if (!function_exists('driver_chat_get_schedule_for_driver')) {
    function driver_chat_get_schedule_for_driver(int $chatId, int $scheduleId): array
    {
        if ($scheduleId <= 0) {
            throw new InvalidArgumentException('Некорректный идентификатор рейса.');
        }

        $profile = driver_chat_require_driver_profile($chatId);
        $schedule = driver_chat_load_schedule($scheduleId);

        if (!$schedule) {
            throw new RuntimeException('Рейс не найден.');
        }
        if ((int)($schedule['archived'] ?? 0) === 1) {
            throw new RuntimeException('Рейс архивирован.');
        }

        $assignedName = normalizeDriverValue($schedule['driver_name'] ?? null);
        if ($assignedName === '' || $assignedName !== $profile['fio']) {
            throw new RuntimeException('Рейс не закреплён за вашим профилем.');
        }

        $assignedPhone = trim((string)($schedule['driver_phone'] ?? ''));
        if ($assignedPhone !== '' && $assignedPhone !== $profile['phone']) {
            throw new RuntimeException('Рейс уже закреплён за другим водителем.');
        }

        $assignedCar = trim((string)($schedule['car_number'] ?? ''));
        if ($assignedCar !== '' && $assignedCar !== $profile['car_number']) {
            throw new RuntimeException('Рейс закреплён за другим автомобилем.');
        }

        return [
            'schedule' => $schedule,
            'profile' => $profile,
        ];
    }
}

if (!function_exists('driver_chat_build_schedule_summary')) {
    function driver_chat_build_schedule_summary(?array $scheduleRow): array
    {
        if (!is_array($scheduleRow) || empty($scheduleRow)) {
            return [
                'id' => 0,
                'city' => '',
                'marketplace' => '',
                'warehouses' => '',
                'status' => '',
                'date' => '',
                'archived' => false,
            ];
        }

        $date = '';
        $dtRaw = isset($scheduleRow['dt']) ? trim((string)$scheduleRow['dt']) : '';
        if ($dtRaw !== '') {
            $date = substr($dtRaw, 0, 10);
        }

        return [
            'id' => (int)($scheduleRow['id'] ?? 0),
            'city' => trim((string)($scheduleRow['city'] ?? '')),
            'marketplace' => trim((string)($scheduleRow['marketplace'] ?? '')),
            'warehouses' => trim((string)($scheduleRow['warehouses'] ?? '')),
            'status' => trim((string)($scheduleRow['status'] ?? '')),
            'date' => $date,
            'archived' => (bool)(int)($scheduleRow['archived'] ?? 0),
        ];
    }
}

if (!function_exists('driver_chat_resolve_driver_info')) {
    function driver_chat_resolve_driver_info(int $chatId, ?array $scheduleRow = null): array
    {
        $name = '';
        $phone = '';
        $carNumber = '';
        $carBrand = '';

        if (is_array($scheduleRow)) {
            $name = normalizeDriverValue($scheduleRow['driver_name'] ?? '');
            $phone = trim((string)($scheduleRow['driver_phone'] ?? ''));
            $carNumber = trim((string)($scheduleRow['car_number'] ?? ''));
            $carBrand = trim((string)($scheduleRow['car_brand'] ?? ''));
        }

        if ($name === '' || $phone === '' || $carNumber === '' || $carBrand === '') {
            $driver = getDriver($chatId) ?? [];
            $registration = getRegistration($chatId) ?? [];

            if ($name === '') {
                $name = normalizeDriverValue($driver['driver_name'] ?? $registration['fio'] ?? '');
            }
            if ($phone === '') {
                $phone = trim((string)($driver['driver_phone'] ?? $registration['phone'] ?? ''));
            }
            if ($carNumber === '') {
                $carNumber = trim((string)($driver['car_number'] ?? $registration['car_number'] ?? ''));
            }
            if ($carBrand === '') {
                $carBrand = trim((string)($driver['car_brand'] ?? $registration['car_brand'] ?? ''));
            }
        }

        return [
            'fio' => $name,
            'phone' => $phone,
            'car_number' => $carNumber,
            'car_brand' => $carBrand,
        ];
    }
}

if (!function_exists('driver_chat_format_message')) {
    function driver_chat_format_message(array $row): array
    {
        $createdAt = trim((string)($row['created_at'] ?? ''));
        $iso = null;
        if ($createdAt !== '') {
            try {
                $date = new DateTimeImmutable($createdAt);
                $iso = $date->format(DATE_ATOM);
            } catch (Exception $e) {
                $iso = null;
            }
        }

        return [
            'id' => (int)($row['id'] ?? 0),
            'schedule_id' => (int)($row['schedule_id'] ?? 0),
            'chat_id' => (int)($row['chat_id'] ?? 0),
            'sender_role' => (string)($row['sender_role'] ?? ''),
            'message' => (string)($row['message'] ?? ''),
            'created_at' => $createdAt,
            'created_at_iso' => $iso,
            'is_driver' => ($row['sender_role'] ?? '') === 'driver',
        ];
    }
}

if (!function_exists('driver_chat_get_messages')) {
    function driver_chat_get_messages(int $scheduleId, int $chatId, int $limit = 200): array
    {
        global $conn;

        $limit = max(1, min(500, $limit));
        $stmt = $conn->prepare(
            'SELECT id, schedule_id, chat_id, sender_role, message, created_at FROM driver_route_messages ' .
            'WHERE schedule_id = ? AND chat_id = ? ORDER BY created_at ASC, id ASC LIMIT ?'
        );
        if (!$stmt) {
            throw new RuntimeException('Не удалось получить сообщения: ' . $conn->error);
        }
        $stmt->bind_param('iii', $scheduleId, $chatId, $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        $messages = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $messages[] = driver_chat_format_message($row);
            }
            $result->free();
        }
        $stmt->close();

        return $messages;
    }
}

if (!function_exists('driver_chat_insert_message')) {
    function driver_chat_insert_message(int $scheduleId, int $chatId, string $senderRole, string $message): array
    {
        global $conn;

        $stmt = $conn->prepare(
            'INSERT INTO driver_route_messages (schedule_id, chat_id, sender_role, message, created_at) VALUES (?, ?, ?, ?, NOW())'
        );
        if (!$stmt) {
            throw new RuntimeException('Не удалось сохранить сообщение: ' . $conn->error);
        }
        $stmt->bind_param('iiss', $scheduleId, $chatId, $senderRole, $message);
        $stmt->execute();
        $messageId = (int)$stmt->insert_id;
        if ($messageId <= 0) {
            $messageId = (int)$conn->insert_id;
        }
        $stmt->close();

        try {
            $touchStmt = $conn->prepare('UPDATE schedules SET driver_message_at = NOW() WHERE id = ?');
            if ($touchStmt) {
                $touchStmt->bind_param('i', $scheduleId);
                $touchStmt->execute();
                $touchStmt->close();
            }
        } catch (Throwable $e) {
            logMsg('driver_chat_insert_message touch error: ' . $e->getMessage());
        }

        $selectStmt = $conn->prepare(
            'SELECT id, schedule_id, chat_id, sender_role, message, created_at FROM driver_route_messages WHERE id = ?'
        );
        if ($selectStmt) {
            $selectStmt->bind_param('i', $messageId);
            $selectStmt->execute();
            $row = $selectStmt->get_result()->fetch_assoc();
            $selectStmt->close();
        } else {
            $row = null;
        }

        if (!$row) {
            $row = [
                'id' => $messageId,
                'schedule_id' => $scheduleId,
                'chat_id' => $chatId,
                'sender_role' => $senderRole,
                'message' => $message,
                'created_at' => date('Y-m-d H:i:s'),
            ];
        }

        return driver_chat_format_message($row);
    }
}

if (!function_exists('driver_chat_get_thread_for_driver')) {
    function driver_chat_get_thread_for_driver(int $chatId, int $scheduleId, int $limit = 200): array
    {
        $data = driver_chat_get_schedule_for_driver($chatId, $scheduleId);
        $messages = driver_chat_get_messages($scheduleId, $chatId, $limit);

        return [
            'schedule' => driver_chat_build_schedule_summary($data['schedule']),
            'driver' => [
                'fio' => $data['profile']['fio'],
                'phone' => $data['profile']['phone'],
                'car_number' => $data['profile']['car_number'],
                'car_brand' => $data['profile']['car_brand'],
            ],
            'messages' => $messages,
        ];
    }
}

if (!function_exists('driver_chat_driver_send_message')) {
    function driver_chat_driver_send_message(int $chatId, int $scheduleId, string $message): array
    {
        if ($scheduleId <= 0) {
            throw new InvalidArgumentException('Некорректные параметры сообщения.');
        }

        $normalized = driver_chat_normalize_message_text($message);
        if ($normalized === '') {
            throw new InvalidArgumentException('Введите текст сообщения.');
        }

        $data = driver_chat_get_schedule_for_driver($chatId, $scheduleId);
        $inserted = driver_chat_insert_message($scheduleId, $chatId, 'driver', $normalized);
        logMsg(sprintf('driver_chat_message: chat_id=%d schedule_id=%d id=%d', $chatId, $scheduleId, $inserted['id'] ?? 0));
        $messages = driver_chat_get_messages($scheduleId, $chatId, 200);

        return [
            'message' => $inserted,
            'messages' => $messages,
            'schedule' => driver_chat_build_schedule_summary($data['schedule']),
            'driver' => [
                'fio' => $data['profile']['fio'],
                'phone' => $data['profile']['phone'],
                'car_number' => $data['profile']['car_number'],
                'car_brand' => $data['profile']['car_brand'],
            ],
        ];
    }
}

if (!function_exists('driver_chat_admin_list_threads')) {
    function driver_chat_admin_list_threads(): array
    {
        global $conn;

        $sql = "SELECT m.id, m.schedule_id, m.chat_id, m.sender_role, m.message, m.created_at, " .
            "s.city, s.warehouses, s.marketplace, s.status, s.driver_name, s.driver_phone, s.car_number, s.car_brand, s.archived, " .
            "DATE(COALESCE(s.delivery_date, s.accept_date)) AS dt, " .
            "COALESCE(NULLIF(TRIM(s.driver_name), ''), dr.driver_name, reg.fio) AS resolved_name, " .
            "COALESCE(NULLIF(TRIM(s.driver_phone), ''), dr.driver_phone, reg.phone) AS resolved_phone, " .
            "COALESCE(NULLIF(TRIM(s.car_number), ''), dr.car_number, reg.car_number) AS resolved_car_number, " .
            "COALESCE(NULLIF(TRIM(s.car_brand), ''), dr.car_brand, reg.car_brand) AS resolved_car_brand " .
            "FROM driver_route_messages m " .
            "JOIN (SELECT MAX(id) AS last_id FROM driver_route_messages GROUP BY chat_id, schedule_id) lm ON lm.last_id = m.id " .
            "LEFT JOIN schedules s ON s.id = m.schedule_id " .
            "LEFT JOIN telegram_drivers dr ON dr.chat_id = m.chat_id " .
            "LEFT JOIN driver_registration reg ON reg.chat_id = m.chat_id " .
            "ORDER BY m.created_at DESC, m.id DESC";

        $result = $conn->query($sql);
        if (!$result) {
            throw new RuntimeException('Не удалось получить список чатов: ' . $conn->error);
        }

        $threads = [];
        while ($row = $result->fetch_assoc()) {
            $threads[] = [
                'chat_id' => (int)($row['chat_id'] ?? 0),
                'schedule_id' => (int)($row['schedule_id'] ?? 0),
                'driver' => [
                    'fio' => normalizeDriverValue($row['resolved_name'] ?? ''),
                    'phone' => trim((string)($row['resolved_phone'] ?? '')),
                    'car_number' => trim((string)($row['resolved_car_number'] ?? '')),
                    'car_brand' => trim((string)($row['resolved_car_brand'] ?? '')),
                ],
                'schedule' => driver_chat_build_schedule_summary($row),
                'last_message' => driver_chat_format_message($row),
            ];
        }

        $result->free();

        return $threads;
    }
}

if (!function_exists('driver_chat_admin_get_thread')) {
    function driver_chat_admin_get_thread(int $chatId, int $scheduleId, int $limit = 200): array
    {
        if ($chatId <= 0 || $scheduleId <= 0) {
            throw new InvalidArgumentException('Некорректные параметры чата.');
        }

        $schedule = driver_chat_load_schedule($scheduleId);
        if (!$schedule) {
            throw new RuntimeException('Рейс не найден.');
        }

        $messages = driver_chat_get_messages($scheduleId, $chatId, $limit);
        $driverInfo = driver_chat_resolve_driver_info($chatId, $schedule);

        return [
            'chat_id' => $chatId,
            'schedule_id' => $scheduleId,
            'driver' => $driverInfo,
            'schedule' => driver_chat_build_schedule_summary($schedule),
            'messages' => $messages,
        ];
    }
}

if (!function_exists('driver_chat_admin_send_message')) {
    function driver_chat_admin_send_message(int $chatId, int $scheduleId, string $message): array
    {
        if ($chatId <= 0 || $scheduleId <= 0) {
            throw new InvalidArgumentException('Некорректные параметры сообщения.');
        }

        $normalized = driver_chat_normalize_message_text($message);
        if ($normalized === '') {
            throw new InvalidArgumentException('Введите текст сообщения.');
        }

        $schedule = driver_chat_load_schedule($scheduleId);
        if (!$schedule) {
            throw new RuntimeException('Рейс не найден.');
        }

        $inserted = driver_chat_insert_message($scheduleId, $chatId, 'admin', $normalized);
        logMsg(sprintf('admin_chat_message: chat_id=%d schedule_id=%d id=%d', $chatId, $scheduleId, $inserted['id'] ?? 0));
        $messages = driver_chat_get_messages($scheduleId, $chatId, 200);
        $driverInfo = driver_chat_resolve_driver_info($chatId, $schedule);

        return [
            'message' => $inserted,
            'messages' => $messages,
            'driver' => $driverInfo,
            'schedule' => driver_chat_build_schedule_summary($schedule),
        ];
    }
}

?>