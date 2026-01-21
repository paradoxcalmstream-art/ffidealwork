<?php
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../driver/driver_service.php';
require_once __DIR__ . '/../driver/driver_route_helpers.php';

/**
 * Собирает данные водителя из строки выборки, применяя ту же нормализацию,
 * которая используется для записей в таблице drivers. При необходимости
 * допускает отсутствие идентификатора водителя (для аккаунтов без строки
 * в drivers), но сохраняет структуру ответа.
 */
function prepareDriverPayload(array $row, bool $requireDriverId = true): ?array
{
    $driverId = isset($row['driver_id']) ? (int)$row['driver_id'] : 0;
    if ($requireDriverId && $driverId <= 0) {
        return null;
    }

    if (!$requireDriverId && $driverId <= 0) {
        $driverId = null;
    }

    $accountId = isset($row['account_id']) ? (int)$row['account_id'] : null;
    if ($accountId !== null && $accountId <= 0) {
        $accountId = null;
    }

    $profileFioCandidates = [
        normalizeDriverValue($row['driver_name_primary'] ?? ''),
        normalizeDriverValue($row['telegram_driver_name'] ?? ''),
        normalizeDriverValue($row['registration_fio'] ?? ''),
    ];
    $profileFio = '';
    foreach ($profileFioCandidates as $candidate) {
        if ($candidate !== '') {
            $profileFio = $candidate;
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

    $regFio = normalizeDriverValue($row['registration_fio'] ?? '') ?: '';
    $regPhone = normalizeDriverValue($row['registration_phone'] ?? '') ?: '';
    $regCarNumber = normalizeDriverValue($row['registration_car_number'] ?? '') ?: '';
    $regCarBrand = normalizeDriverValue($row['registration_car_brand'] ?? '') ?: '';
    $regStep = normalizeDriverValue($row['registration_step'] ?? '') ?: '';

    if ($profileFio === '' && $regFio !== '') {
        $profileFio = $regFio;
    }
    if ($profilePhone === '' && $regPhone !== '') {
        $profilePhone = $regPhone;
    }

    $hasFullProfile = ($profileFio !== '' && $profileCarNumber !== '' && $profileCarBrand !== '');
    $hasPartialProfile = $hasFullProfile || $profileFio !== '' || $profilePhone !== '' || $profileCarNumber !== '' || $profileCarBrand !== '';

    $missingFields = [];
    if ($profileFio === '') {
        $missingFields[] = 'ФИО';
    }
    if ($profilePhone === '') {
        $missingFields[] = 'Телефон';
    }
    if ($profileCarNumber === '') {
        $missingFields[] = 'Номер авто';
    }
    if ($profileCarBrand === '') {
        $missingFields[] = 'Марка авто';
    }

    if ($hasFullProfile) {
        $profileStatus = 'Полный профиль';
        $profileStatusCode = 'full';
        $missingFields = [];
    } elseif ($hasPartialProfile) {
        $profileStatus = 'Частично заполнен';
        $profileStatusCode = 'partial';
    } else {
        $profileStatus = 'Не заполнен';
        $profileStatusCode = 'empty';
    }

    $fullName = trim(
        ($row['account_last_name'] ?? '') . ' '
        . ($row['account_first_name'] ?? '') . ' '
        . ($row['account_middle_name'] ?? '')
    );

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
        'id' => $driverId,
        'account_id' => $accountId,
        'chat_id' => $resolvedChatId,
        'phone' => $row['account_phone'] ?? null,
        'email' => $row['account_email'] ?? null,
        'name' => $fullName !== '' ? $fullName : null,
        'profile' => [
            'fio' => $profileFio !== '' ? $profileFio : null,
            'phone' => $profilePhone !== '' ? $profilePhone : null,
            'car_number' => $profileCarNumber !== '' ? $profileCarNumber : null,
            'car_brand' => $profileCarBrand !== '' ? $profileCarBrand : null,
        ],
        'registration' => [
            'step' => $regStep !== '' ? $regStep : null,
            'fio' => $regFio !== '' ? $regFio : null,
            'phone' => $regPhone !== '' ? $regPhone : null,
            'car_number' => $regCarNumber !== '' ? $regCarNumber : null,
            'car_brand' => $regCarBrand !== '' ? $regCarBrand : null,
        ],
        'profile_status' => $profileStatus,
        'profile_status_code' => $profileStatusCode,
        'missing_fields' => $missingFields,
        'current_routes' => [],
    ];
}

/**
 * Собирает наборы ключей для поиска дубликатов по телефону, ФИО и чату.
 */
function collectDriverDedupKeys(array $driver): array
{
    $phoneCandidates = [];
    $rawPhones = [
        $driver['phone'] ?? null,
        $driver['profile']['phone'] ?? null,
        $driver['registration']['phone'] ?? null,
    ];

    foreach ($rawPhones as $rawPhone) {
        $normalized = normalizeDriverValue($rawPhone ?? '');
        if ($normalized === '') {
            continue;
        }

        $normalizedPhone = driver_normalize_phone($normalized);
        if ($normalizedPhone !== '') {
            $phoneCandidates[$normalizedPhone] = true;
        }

        $digitsOnly = preg_replace('/\D+/', '', $normalized);
        if ($digitsOnly !== '') {
            $phoneCandidates[$digitsOnly] = true;
        }

        $phoneCandidates[$normalized] = true;
    }

    $nameCandidates = [];
    $rawNames = [
        $driver['profile']['fio'] ?? null,
        $driver['registration']['fio'] ?? null,
        $driver['name'] ?? null,
    ];

    foreach ($rawNames as $rawName) {
        $normalizedName = normalizeDriverValue($rawName ?? '');
        if ($normalizedName === '') {
            continue;
        }
        $nameKey = mb_strtolower($normalizedName, 'UTF-8');
        $nameCandidates[$nameKey] = true;
    }

    $chatCandidates = [];
    $chatId = $driver['chat_id'] ?? null;
    if ($chatId !== null) {
        $intChat = (int)$chatId;
        if ($intChat > 0) {
            $chatCandidates[$intChat] = true;
        }
    }

    return [
        'phones' => array_keys($phoneCandidates),
        'names' => array_keys($nameCandidates),
        'chats' => array_keys($chatCandidates),
    ];
}

header('Content-Type: application/json; charset=utf-8');

try {
    requireLogin();
    requireRole(['admin']);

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
            COALESCE(u_chat.first_name, u_id.first_name) AS account_first_name,
            COALESCE(u_chat.last_name, u_id.last_name) AS account_last_name,
            COALESCE(u_chat.middle_name, u_id.middle_name) AS account_middle_name,
            COALESCE(u_chat.telegram_id, u_id.telegram_id) AS account_telegram_id,
            td.chat_id AS telegram_chat_id,
            td.driver_name AS telegram_driver_name,
            td.driver_phone AS telegram_driver_phone,
            td.car_number AS telegram_car_number,
            td.car_brand AS telegram_car_brand,
            dr.chat_id AS registration_chat_id,
            dr.step AS registration_step,
            dr.fio AS registration_fio,
            dr.phone AS registration_phone,
            dr.car_number AS registration_car_number,
            dr.car_brand AS registration_car_brand
        FROM drivers d
        LEFT JOIN usersff u_chat ON u_chat.telegram_id = d.telegram_id
        LEFT JOIN usersff u_id ON u_id.id = d.telegram_id
        LEFT JOIN telegram_drivers td ON (
            (d.telegram_id IS NOT NULL AND d.telegram_id <> '' AND td.chat_id = d.telegram_id)
            OR (u_chat.telegram_id IS NOT NULL AND u_chat.telegram_id <> '' AND td.chat_id = u_chat.telegram_id)
            OR (u_id.telegram_id IS NOT NULL AND u_id.telegram_id <> '' AND td.chat_id = u_id.telegram_id)
            OR (u_chat.id IS NOT NULL AND td.chat_id = u_chat.id)
            OR (u_id.id IS NOT NULL AND td.chat_id = u_id.id)
        )
        LEFT JOIN driver_registration dr ON (
            (d.telegram_id IS NOT NULL AND d.telegram_id <> '' AND dr.chat_id = d.telegram_id)
            OR (u_chat.telegram_id IS NOT NULL AND u_chat.telegram_id <> '' AND dr.chat_id = u_chat.telegram_id)
            OR (u_id.telegram_id IS NOT NULL AND u_id.telegram_id <> '' AND dr.chat_id = u_id.telegram_id)
            OR (u_chat.id IS NOT NULL AND dr.chat_id = u_chat.id)
            OR (u_id.id IS NOT NULL AND dr.chat_id = u_id.id)
        )
        ORDER BY d.id DESC
    SQL;

    $result = $conn->query($sql);
    if (!$result) {
        throw new RuntimeException('Не удалось получить список водителей: ' . $conn->error);
    }

    $drivers = [];
    while ($row = $result->fetch_assoc()) {
        $driverPayload = prepareDriverPayload($row);
        if ($driverPayload === null) {
            continue;
        }
        $drivers[] = $driverPayload;
    }

    $result->free();

    // Подтягиваем аккаунты водителей без записи в drivers.
    $userSql = <<<SQL
        SELECT
            NULL AS driver_id,
            NULL AS driver_name_primary,
            NULL AS driver_phone_primary,
            NULL AS driver_car_number_primary,
            u.telegram_id AS driver_telegram_id,
            u.id AS account_id,
            u.phone AS account_phone,
            u.email AS account_email,
            u.first_name AS account_first_name,
            u.last_name AS account_last_name,
            u.middle_name AS account_middle_name,
            u.telegram_id AS account_telegram_id,
            td.chat_id AS telegram_chat_id,
            td.driver_name AS telegram_driver_name,
            td.driver_phone AS telegram_driver_phone,
            td.car_number AS telegram_car_number,
            td.car_brand AS telegram_car_brand,
            dr.chat_id AS registration_chat_id,
            dr.step AS registration_step,
            dr.fio AS registration_fio,
            dr.phone AS registration_phone,
            dr.car_number AS registration_car_number,
            dr.car_brand AS registration_car_brand
        FROM usersff u
        LEFT JOIN drivers d_existing ON (
            d_existing.telegram_id = u.telegram_id
            OR d_existing.telegram_id = u.id
            OR d_existing.phone = u.phone
        )
        LEFT JOIN telegram_drivers td ON (
            (u.telegram_id IS NOT NULL AND u.telegram_id <> '' AND td.chat_id = u.telegram_id)
            OR td.chat_id = u.id
        )
        LEFT JOIN driver_registration dr ON (
            (u.telegram_id IS NOT NULL AND u.telegram_id <> '' AND dr.chat_id = u.telegram_id)
            OR dr.chat_id = u.id
        )
        WHERE u.role = 'driver' AND d_existing.id IS NULL
        ORDER BY u.id DESC
    SQL;

    $userResult = $conn->query($userSql);
    if (!$userResult) {
        throw new RuntimeException('Не удалось получить аккаунты водителей: ' . $conn->error);
    }

    $knownPhones = [];
    $knownNames = [];
    $knownChats = [];

    foreach ($drivers as $existingDriver) {
        $keys = collectDriverDedupKeys($existingDriver);
        foreach ($keys['phones'] as $phoneKey) {
            $knownPhones[$phoneKey] = true;
        }
        foreach ($keys['names'] as $nameKey) {
            $knownNames[$nameKey] = true;
        }
        foreach ($keys['chats'] as $chatKey) {
            $knownChats[$chatKey] = true;
        }
    }

    while ($userRow = $userResult->fetch_assoc()) {
        $driverPayload = prepareDriverPayload($userRow, false);
        if ($driverPayload === null) {
            continue;
        }

        $keys = collectDriverDedupKeys($driverPayload);
        $isDuplicate = false;

        foreach ($keys['phones'] as $phoneKey) {
            if (isset($knownPhones[$phoneKey])) {
                $isDuplicate = true;
                break;
            }
        }

        if (!$isDuplicate) {
            foreach ($keys['names'] as $nameKey) {
                if (isset($knownNames[$nameKey])) {
                    $isDuplicate = true;
                    break;
                }
            }
        }

        if (!$isDuplicate) {
            foreach ($keys['chats'] as $chatKey) {
                if (isset($knownChats[$chatKey])) {
                    $isDuplicate = true;
                    break;
                }
            }
        }

        if ($isDuplicate) {
            continue;
        }

        $drivers[] = $driverPayload;

        foreach ($keys['phones'] as $phoneKey) {
            $knownPhones[$phoneKey] = true;
        }
        foreach ($keys['names'] as $nameKey) {
            $knownNames[$nameKey] = true;
        }
        foreach ($keys['chats'] as $chatKey) {
            $knownChats[$chatKey] = true;
        }
    }

    $userResult->free();

    if (!empty($drivers)) {
        $currentTimestamp = time();
        $phoneMap = [];
        $nameMap = [];

        foreach ($drivers as $index => $driver) {
            $phoneCandidates = [];
            $rawPhones = [
                $driver['phone'] ?? null,
                $driver['profile']['phone'] ?? null,
                $driver['registration']['phone'] ?? null,
            ];

            foreach ($rawPhones as $rawPhone) {
                $normalized = normalizeDriverValue($rawPhone ?? '');
                if ($normalized === '') {
                    continue;
                }

                $normalizedPhone = driver_normalize_phone($normalized);
                if ($normalizedPhone !== '') {
                    $phoneCandidates[$normalizedPhone] = true;
                }

                $digitsOnly = preg_replace('/\D+/', '', $normalized);
                if ($digitsOnly !== '') {
                    $phoneCandidates[$digitsOnly] = true;
                }

                $phoneCandidates[$normalized] = true;
            }

            foreach (array_keys($phoneCandidates) as $phoneKey) {
                if (!isset($phoneMap[$phoneKey])) {
                    $phoneMap[$phoneKey] = [];
                }
                $phoneMap[$phoneKey][] = $index;
            }

            $nameCandidates = [];
            $rawNames = [
                $driver['profile']['fio'] ?? null,
                $driver['registration']['fio'] ?? null,
                $driver['name'] ?? null,
            ];

            foreach ($rawNames as $rawName) {
                $normalizedName = normalizeDriverValue($rawName ?? '');
                if ($normalizedName === '') {
                    continue;
                }
                $nameKey = mb_strtolower($normalizedName, 'UTF-8');
                $nameCandidates[$nameKey] = true;
            }

            foreach (array_keys($nameCandidates) as $nameKey) {
                if (!isset($nameMap[$nameKey])) {
                    $nameMap[$nameKey] = [];
                }
                $nameMap[$nameKey][] = $index;
            }
        }

        $activeStatuses = array_values(array_filter(array_map('normalizeDriverValue', getDriverActiveStatuses())));
        $activeStatusMap = [];
        foreach ($activeStatuses as $status) {
            $activeStatusMap[$status] = true;
        }
        $statusPlaceholders = !empty($activeStatuses)
            ? implode(',', array_fill(0, count($activeStatuses), '?'))
            : '';

        $scheduleSql = 'SELECT id, city, warehouses, accept_date, delivery_date, status, driver_name, driver_phone '
            . 'FROM schedules '
            . 'WHERE archived = 0 '
            . 'AND (TRIM(IFNULL(driver_phone, "")) <> "" OR TRIM(IFNULL(driver_name, "")) <> "")';

        $scheduleTypes = '';
        $scheduleParams = [];
        if ($statusPlaceholders !== '') {
            $scheduleSql .= ' AND status IN (' . $statusPlaceholders . ')';
            $scheduleTypes .= str_repeat('s', count($activeStatuses));
            foreach ($activeStatuses as $status) {
                $scheduleParams[] = $status;
            }
        }

        $scheduleSql .= ' ORDER BY accept_date DESC, id DESC LIMIT 5000';

        $scheduleStmt = null;
        if ($scheduleTypes !== '') {
            $scheduleStmt = $conn->prepare($scheduleSql);
            if (!$scheduleStmt) {
                throw new RuntimeException('Не удалось подготовить запрос расписаний: ' . $conn->error);
            }
            bindParams($scheduleStmt, $scheduleTypes, $scheduleParams);
            $scheduleStmt->execute();
            $scheduleResult = $scheduleStmt->get_result();
        } else {
            $scheduleResult = $conn->query($scheduleSql);
            if (!$scheduleResult) {
                throw new RuntimeException('Не удалось получить активные расписания: ' . $conn->error);
            }
        }

        $scheduleRows = [];
        $rawCityValues = [];
        while ($scheduleRow = $scheduleResult->fetch_assoc()) {
            $normalizedStatus = normalizeDriverValue($scheduleRow['status'] ?? '');
            if ($normalizedStatus === '' || !isset($activeStatusMap[$normalizedStatus])) {
                continue;
            }

            $scheduleRow['_normalized_status'] = $normalizedStatus;
            $scheduleRows[] = $scheduleRow;
            $rawCity = $scheduleRow['city'] ?? '';
            if ($rawCity !== null && $rawCity !== '') {
                $rawCityValues[$rawCity] = $rawCity;

                $decodedCities = json_decode((string)$rawCity, true);
                if (is_array($decodedCities)) {
                    foreach ($decodedCities as $cityValue) {
                        $cityText = trim((string)$cityValue);
                        if ($cityText !== '') {
                            $rawCityValues[$cityText] = $cityText;
                        }
                    }
                } else {
                    $parts = preg_split('/[,;\n\r]+/', (string)$rawCity);
                    if ($parts !== false && count($parts) > 1) {
                        foreach ($parts as $part) {
                            $cityText = trim((string)$part);
                            if ($cityText !== '') {
                                $rawCityValues[$cityText] = $cityText;
                            }
                        }
                    }
                }
            }
        }

        if ($scheduleStmt instanceof mysqli_stmt) {
            $scheduleStmt->close();
        } elseif ($scheduleResult instanceof mysqli_result) {
            $scheduleResult->free();
        }

        if (!empty($scheduleRows)) {
            $cityMap = resolveCityNames($conn, array_values($rawCityValues));

            foreach ($scheduleRows as $scheduleRow) {
                $candidateIndexes = [];

                $schedulePhoneRaw = normalizeDriverValue($scheduleRow['driver_phone'] ?? '');
                if ($schedulePhoneRaw !== '') {
                    $phoneCandidates = [];
                    $normalizedSchedulePhone = driver_normalize_phone($schedulePhoneRaw);
                    if ($normalizedSchedulePhone !== '') {
                        $phoneCandidates[$normalizedSchedulePhone] = true;
                    }
                    $digitsOnly = preg_replace('/\D+/', '', $schedulePhoneRaw);
                    if ($digitsOnly !== '') {
                        $phoneCandidates[$digitsOnly] = true;
                    }
                    $phoneCandidates[$schedulePhoneRaw] = true;

                    foreach (array_keys($phoneCandidates) as $phoneKey) {
                        if (isset($phoneMap[$phoneKey])) {
                            foreach ($phoneMap[$phoneKey] as $index) {
                                $candidateIndexes[$index] = true;
                            }
                        }
                    }
                }

                $scheduleName = normalizeDriverValue($scheduleRow['driver_name'] ?? '');
                if ($scheduleName !== '') {
                    $nameKey = mb_strtolower($scheduleName, 'UTF-8');
                    if (isset($nameMap[$nameKey])) {
                        foreach ($nameMap[$nameKey] as $index) {
                            $candidateIndexes[$index] = true;
                        }
                    }
                }

                if (empty($candidateIndexes)) {
                    continue;
                }

                $acceptDate = formatDateTimeValue($scheduleRow['accept_date'] ?? null);
                $deliveryDate = formatDateTimeValue($scheduleRow['delivery_date'] ?? null);
                $departureDate = driver_route_extract_departure_date($deliveryDate, $acceptDate);

                if ($deliveryDate !== null) {
                    $deliveryDateOnly = substr($deliveryDate, 0, 10);
                    if ($deliveryDateOnly !== '') {
                        $deliveryTimestamp = strtotime($deliveryDateOnly . ' 23:59:59');
                        if ($deliveryTimestamp !== false && $deliveryTimestamp < $currentTimestamp) {
                            continue;
                        }
                    }
                }

                $cityRaw = $scheduleRow['city'] ?? '';
                $cities = [];
                if ($cityRaw !== null && $cityRaw !== '') {
                    $decodedCities = json_decode((string)$cityRaw, true);
                    if (is_array($decodedCities)) {
                        foreach ($decodedCities as $cityValue) {
                            $cityText = trim((string)$cityValue);
                            if ($cityText === '') {
                                continue;
                            }
                            $cityName = $cityMap[$cityText] ?? formatCityValue($cityText);
                            if ($cityName !== null && $cityName !== '') {
                                $cities[$cityName] = $cityName;
                            }
                        }
                    } else {
                        $parts = preg_split('/[,;\n\r]+/', (string)$cityRaw);
                        if ($parts !== false && count($parts) > 1) {
                            foreach ($parts as $part) {
                                $cityText = trim((string)$part);
                                if ($cityText === '') {
                                    continue;
                                }
                                $cityName = $cityMap[$cityText] ?? formatCityValue($cityText);
                                if ($cityName !== null && $cityName !== '') {
                                    $cities[$cityName] = $cityName;
                                }
                            }
                        } else {
                            $cityName = $cityMap[$cityRaw] ?? formatCityValue($cityRaw);
                            if ($cityName !== null && $cityName !== '') {
                                $cities[$cityName] = $cityName;
                            }
                        }
                    }
                }
                $cities = array_values($cities);

                $warehouses = parseWarehousesList($scheduleRow['warehouses'] ?? '');

                $routeStatus = $scheduleRow['_normalized_status'] ?? normalizeDriverValue($scheduleRow['status'] ?? '');
                if ($routeStatus === '' || !isset($activeStatusMap[$routeStatus])) {
                    continue;
                }

                $routePayload = [
                    'schedule_id' => (int)($scheduleRow['id'] ?? 0),
                    'status' => $routeStatus,
                    'departure_date' => $departureDate,
                    'accept_date' => $acceptDate !== null ? substr($acceptDate, 0, 10) : null,
                    'delivery_date' => $deliveryDate !== null ? substr($deliveryDate, 0, 10) : null,
                    'cities' => $cities,
                    'warehouses' => $warehouses,
                ];

                foreach (array_keys($candidateIndexes) as $driverIndex) {
                    $drivers[$driverIndex]['current_routes'][] = $routePayload;
                }
            }
        }

        foreach ($drivers as &$driver) {
            if (!empty($driver['current_routes'])) {
                $driver['current_routes'] = driver_filter_current_routes($driver['current_routes'], 1, $currentTimestamp);
            }
        }
        unset($driver);
    }

    echo json_encode([
        'success' => true,
        'drivers' => $drivers,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
