<?php
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connection.php';
require_once __DIR__ . '/driver/route_hub_service.php';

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

$role = $_SESSION['role'] ?? '';

if ($role !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Доступ только для администратора']);
    exit;
}

try {
    // Чтение фильтров из GET-параметров
    $marketplace    = trim($_GET['marketplace'] ?? '');
    $city           = trim($_GET['city'] ?? '');
    $warehouse      = trim($_GET['warehouse'] ?? '');
    $dateFilter     = trim($_GET['date'] ?? '');
    $includeActive  = false;

    if (array_key_exists('include_active', $_GET)) {
        $includeActive = filter_var(
            $_GET['include_active'],
            FILTER_VALIDATE_BOOLEAN,
            FILTER_NULL_ON_FAILURE
        ) ?? false;
    }

    // Формируем WHERE-условие и параметры
    $where = [];
    $params = [];
    $types = '';

    if ($marketplace !== '') {
        $where[] = 'marketplace = ?';
        $params[] = $marketplace;
        $types .= 's';
    }
    if ($city !== '') {
        $where[] = 'city = ?';
        $params[] = $city;
        $types .= 's';
    }
    if ($warehouse !== '') {
        $where[] = 'warehouses = ?';
        $params[] = $warehouse;
        $types .= 's';
    }
    if ($dateFilter !== '') {
        $date = DateTime::createFromFormat('Y-m-d', $dateFilter);
        $errors = DateTime::getLastErrors();

        if (
            $date === false ||
            ($errors !== false && (
                ($errors['warning_count'] ?? 0) > 0 ||
                ($errors['error_count'] ?? 0) > 0
            ))
        ) {
            throw new InvalidArgumentException('Неверный формат даты. Используйте YYYY-MM-DD.');
        }

        $formattedDate = $date->format('Y-m-d');
        $condition = 'accept_date >= ?';
        $params[] = $formattedDate;
        $types .= 's';

        if ($includeActive) {
            $condition = '('
                . $condition
                . ' OR ((accept_date BETWEEN DATE_SUB(?, INTERVAL 4 DAY) AND ?)'
                . ' AND status NOT IN (?, ?)))';
            $params[] = $formattedDate;
            $params[] = $formattedDate;
            $params[] = 'Завершено';
            $params[] = 'Товар отправлен';
            $types .= 'ssss';
        }

        $where[] = $condition;
    }

    $sql = "
        SELECT id, city, warehouses, accept_date, delivery_date,
               driver_name, driver_phone, car_number, car_brand, status,
               unloading_gate, driver_comment, driver_message_at
        FROM schedules
    ";
    if (count($where) > 0) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY accept_date DESC';

    // Используем подготовленный запрос, если есть параметры
    if ($types !== '') {
        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new Exception("Ошибка подготовки запроса: " . $conn->error);
        bindParams($stmt, $types, $params);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $res = $conn->query($sql);
    }

    $list = [];
    while ($row = $res->fetch_assoc()) {
        $row['unloading_gate'] = $row['unloading_gate'] ?? null;
        $row['driver_comment'] = $row['driver_comment'] ?? null;
        $row['driver_message_at'] = $row['driver_message_at'] ?? null;
        $row['hub'] = logistics_hub_get_metadata_by_city($row['city'] ?? null);
        $list[] = $row;
    }

    echo json_encode($list);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Ошибка: ' . $e->getMessage()]);
} finally {
    $conn->close();
}