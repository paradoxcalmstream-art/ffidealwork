<?php
// Отключаем вывод ошибок в браузер, но логируем их
ini_set('display_errors', 0);
error_reporting(E_ALL);

// Устанавливаем заголовок JSON в самом начале
header('Content-Type: application/json; charset=utf-8');

// Обработка фатальных ошибок
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        // Очищаем любой вывод, который мог быть
        if (ob_get_level() > 0) {
            ob_clean();
        }
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Внутренняя ошибка сервера'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
});

try {
    require_once __DIR__ . '/../db_connection.php';

    $city = trim($_GET['city'] ?? $_POST['city'] ?? '');

    if (empty($city)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Город не указан']);
        exit;
    }

    // Если город передан как ID (число), используем его напрямую
    // Если как название - ищем по name
    $isNumeric = is_numeric($city);
    $query = $isNumeric 
        ? "SELECT id, name, boxes_enabled, pallets_enabled FROM cities WHERE id = ? LIMIT 1"
        : "SELECT id, name, boxes_enabled, pallets_enabled FROM cities WHERE name = ? LIMIT 1";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
        exit;
    }

    $stmt->bind_param($isNumeric ? "i" : "s", $city);
    if (!$stmt->execute()) {
        http_response_code(500);
        echo json_encode([
            'success' => false, 
            'message' => 'Ошибка выполнения запроса: ' . $stmt->error
        ], JSON_UNESCAPED_UNICODE);
        $stmt->close();
        $conn->close();
        exit;
    }
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    if (!$row) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Город не найден']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'city_id' => (int)$row['id'],
        'city_name' => $row['name'],
        'boxes_enabled' => (bool)$row['boxes_enabled'],
        'pallets_enabled' => (bool)$row['pallets_enabled']
    ], JSON_UNESCAPED_UNICODE);
    $conn->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Внутренняя ошибка сервера'
    ], JSON_UNESCAPED_UNICODE);
    error_log('get_city_packaging_options error: ' . $e->getMessage());
    exit;
}
?>
