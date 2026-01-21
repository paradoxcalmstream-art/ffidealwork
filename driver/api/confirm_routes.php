<?php
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../driver_service.php';

requireLogin();
requireRole(['driver']);

header('Content-Type: application/json; charset=utf-8');

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$marketplace = trim((string)($payload['marketplace'] ?? ''));
$city = trim((string)($payload['city'] ?? ''));
$date = trim((string)($payload['date'] ?? ''));
$selected = $payload['selected'] ?? [];

if ($city === '' || $date === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Укажите город и дату отправления.',
    ]);
    exit;
}

if (!is_array($selected)) {
    $selected = [];
}

$chatId = driver_get_chat_id();

try {
    $assigned = driver_confirm_selection($chatId, $marketplace, $city, $date, $selected);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ]);
    exit;
} catch (RuntimeException $e) {
    http_response_code(409);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось сохранить выбор рейсов.',
    ]);
    exit;
}

$routes = getDriverActiveSchedules($chatId);

echo json_encode([
    'success' => true,
    'assigned' => $assigned,
    'activeRoutes' => $routes,
]);
