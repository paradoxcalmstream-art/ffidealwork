<?php
header('Content-Type: application/json; charset=utf-8');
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

register_shutdown_function(static function () use ($conn): void {
    if ($conn instanceof mysqli) {
        $conn->close();
    }
});

/**
 * Отправляет контролируемый JSON-ответ об ошибке.
 */
function sendControlledError(string $message, int $statusCode = 500): void
{
    http_response_code($statusCode);
    $fallback = json_encode([
        'success' => false,
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE);

    if ($fallback === false) {
        error_log('filter_options fallback encode error: ' . json_last_error_msg());
        echo '{"success":false,"message":"Server error"}';
        return;
    }

    echo $fallback;
}

$action = $_GET['action'] ?? '';

switch ($action) {
    // Уникальные маркетплейсы с расписаниями
    case 'marketplaces':
        $res = $conn->query("SELECT DISTINCT marketplace FROM schedules WHERE status != 'Завершено' AND marketplace IS NOT NULL AND marketplace != ''");
        if (!$res) {
            error_log('filter_options marketplaces query error: ' . $conn->error);
            sendControlledError('Не удалось получить список маркетплейсов');
            return;
        }

        $data = [];
        while ($row = $res->fetch_assoc()) {
            $data[] = $row['marketplace'];
        }

        $payload = json_encode([
            'success' => true,
            'marketplaces' => $data,
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            error_log('filter_options marketplaces encode error: ' . json_last_error_msg());
            sendControlledError('Не удалось получить список маркетплейсов');
            return;
        }

        echo $payload;
        return;

    // Города по маркетплейсу
    case 'cities':
        $marketplace = trim($_GET['marketplace'] ?? '');
        if ($marketplace === '') {
            $payload = json_encode([
                'success' => false,
                'message' => 'marketplace required',
            ], JSON_UNESCAPED_UNICODE);

            if ($payload === false) {
                error_log('filter_options cities encode error: ' . json_last_error_msg());
                sendControlledError('Не удалось получить список городов');
                return;
            }

            echo $payload;
            return;
        }
        $stmt = $conn->prepare("SELECT DISTINCT city FROM schedules WHERE status != 'Завершено' AND marketplace = ? AND city IS NOT NULL AND city != ''");
        $stmt->bind_param("s", $marketplace);
        $stmt->execute();
        $res = $stmt->get_result();
        if (!$res) {
            error_log('filter_options cities query error: ' . $stmt->error);
            $stmt->close();
            sendControlledError('Не удалось получить список городов');
            return;
        }
        $data = [];
        while ($row = $res->fetch_assoc()) $data[] = $row['city'];
        $stmt->close();
        $payload = json_encode([
            'success' => true,
            'cities' => $data,
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            error_log('filter_options cities encode error: ' . json_last_error_msg());
            sendControlledError('Не удалось получить список городов');
            return;
        }

        echo $payload;
        return;

    // Склады по маркетплейсу и городу
    case 'warehouses':
        $marketplace = trim($_GET['marketplace'] ?? '');
        $city = trim($_GET['city'] ?? '');
        if ($marketplace === '' || $city === '') {
            $payload = json_encode([
                'success' => false,
                'message' => 'marketplace and city required',
            ], JSON_UNESCAPED_UNICODE);

            if ($payload === false) {
                error_log('filter_options warehouses encode error: ' . json_last_error_msg());
                sendControlledError('Не удалось получить список складов');
                return;
            }

            echo $payload;
            return;
        }
        $stmt = $conn->prepare("SELECT DISTINCT warehouses FROM schedules WHERE status != 'Завершено' AND marketplace = ? AND city = ? AND warehouses IS NOT NULL AND warehouses != ''");
        $stmt->bind_param("ss", $marketplace, $city);
        $stmt->execute();
        $res = $stmt->get_result();
        if (!$res) {
            error_log('filter_options warehouses query error: ' . $stmt->error);
            $stmt->close();
            sendControlledError('Не удалось получить список складов');
            return;
        }
        $data = [];
        while ($row = $res->fetch_assoc()) $data[] = $row['warehouses'];
        $stmt->close();
        $payload = json_encode([
            'success' => true,
            'warehouses' => $data,
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            error_log('filter_options warehouses encode error: ' . json_last_error_msg());
            sendControlledError('Не удалось получить список складов');
            return;
        }

        echo $payload;
        return;

    // --- ВСЕ ГОРОДА (по всем маркетплейсам) ---
    case 'all_cities':
        $res = $conn->query("
            SELECT DISTINCT
                CASE
                    WHEN city REGEXP '^[0-9]+$' THEN (
                        SELECT name FROM cities WHERE id = schedules.city LIMIT 1
                    )
                    ELSE city
                END AS city_name
            FROM schedules
            WHERE city IS NOT NULL AND city <> ''
        ");
        if (!$res) {
            error_log('filter_options all_cities query error: ' . $conn->error);
            sendControlledError('Не удалось получить список городов');
            return;
        }
        $cities = [];
        while ($row = $res->fetch_assoc()) {
            $name = trim($row['city_name']);
            if ($name !== '') {
                $cities[] = $name;
            }
        }
        $payload = json_encode([
            'success' => true,
            'cities' => $cities,
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            error_log('filter_options all_cities encode error: ' . json_last_error_msg());
            sendControlledError('Не удалось получить список городов');
            return;
        }

        echo $payload;
        return;

    case 'route_drivers':
        $sql = "SELECT DISTINCT
                    TRIM(COALESCE(driver_name, '')) AS driver_name,
                    TRIM(COALESCE(driver_phone, '')) AS driver_phone
                FROM schedules
                WHERE (driver_name IS NOT NULL AND driver_name <> '')
                   OR (driver_phone IS NOT NULL AND driver_phone <> '')
                ORDER BY driver_name ASC, driver_phone ASC";
        $res = $conn->query($sql);
        if (!$res) {
            error_log('filter_options route_drivers query error: ' . $conn->error);
            sendControlledError('Не удалось сформировать список водителей');
            return;
        }

        $drivers = [];
        $seen = [];
        while ($row = $res->fetch_assoc()) {
            $name = trim((string)($row['driver_name'] ?? ''));
            $phone = trim((string)($row['driver_phone'] ?? ''));
            if ($name === '' && $phone === '') {
                continue;
            }

            $payload = json_encode([
                'name' => $name,
                'phone' => $phone,
            ], JSON_UNESCAPED_UNICODE);
            if ($payload === false) {
                continue;
            }
            $key = base64_encode($payload);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $labelParts = [];
            if ($name !== '') {
                $labelParts[] = $name;
            }
            if ($phone !== '' && $phone !== $name) {
                $labelParts[] = $phone;
            }
            $label = $labelParts ? implode(' — ', $labelParts) : ($phone !== '' ? $phone : $name);

            $drivers[] = [
                'key' => $key,
                'label' => $label,
                'name' => $name,
                'phone' => $phone,
            ];
        }

        if ($res instanceof mysqli_result) {
            $res->free();
        }

        $json = json_encode([
            'success' => true,
            'drivers' => $drivers,
        ], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        if ($json === false) {
            $errorMessage = json_last_error_msg();
            error_log('filter_options route_drivers encode error: ' . $errorMessage);
            sendControlledError('Не удалось сформировать список водителей');
            return;
        }

        echo $json;
        return;


    // --- ВСЕ СКЛАДЫ (по всем городам/маркетплейсам или по конкретному городу) ---
    case 'all_warehouses':
        $sql = "SELECT DISTINCT warehouses FROM schedules
                WHERE warehouses IS NOT NULL
                  AND warehouses != ''
                  AND status != 'Завершено'
                  AND accept_date >= CURDATE()";
        $params = [];
        $types  = "";

        $marketplace = isset($_GET['marketplace']) ? trim($_GET['marketplace']) : '';
        $city = isset($_GET['city']) ? trim($_GET['city']) : '';

        if ($marketplace !== '') {
            $sql     .= " AND marketplace = ?";
            $params[] = $marketplace;
            $types   .= "s";
        }

        if ($city !== '') {
            $sql     .= " AND city = ?";
            $params[] = $city;
            $types   .= "s";
        }
        $stmt = $conn->prepare($sql);
        if ($params) {
            bindParams($stmt, $types, $params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        if (!$res) {
            error_log('filter_options all_warehouses query error: ' . $stmt->error);
            $stmt->close();
            sendControlledError('Не удалось получить список складов');
            return;
        }
        $whs = [];
        while ($row = $res->fetch_assoc()) {
            $whs[] = $row['warehouses'];
        }
        $stmt->close();
        $payload = json_encode([
            'success' => true,
            'warehouses' => $whs,
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            error_log('filter_options all_warehouses encode error: ' . json_last_error_msg());
            sendControlledError('Не удалось получить список складов');
            return;
        }

        echo $payload;
        return;


    default:
        $payload = json_encode([
            'success' => false,
            'message' => 'Unknown action',
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            error_log('filter_options default encode error: ' . json_last_error_msg());
            sendControlledError('Неизвестное действие');
            return;
        }

        echo $payload;
        return;
}
?>
