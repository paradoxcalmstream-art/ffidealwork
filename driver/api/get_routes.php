<?php
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../driver_service.php';

requireLogin();
requireRole(['driver']);

header('Content-Type: application/json; charset=utf-8');

$payload = $_GET;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $json = json_decode(file_get_contents('php://input'), true);
    if (is_array($json)) {
        $payload = $json;
    } else {
        $payload = $_POST;
    }
}

$city = trim((string)($payload['city'] ?? ''));
$date = trim((string)($payload['date'] ?? ''));
$marketplace = trim((string)($payload['marketplace'] ?? ''));

if ($city === '' || $date === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Необходимо указать город и дату.',
    ]);
    exit;
}

$chatId = driver_get_chat_id();
$routes = driver_fetch_schedule_rows($chatId, $city, $date, $marketplace);

$profile = getDriver($chatId) ?? [];
$completedProfile = (
    trim((string)($profile['driver_name'] ?? '')) !== '' &&
    trim((string)($profile['driver_phone'] ?? '')) !== '' &&
    trim((string)($profile['car_number'] ?? '')) !== '' &&
    trim((string)($profile['car_brand'] ?? '')) !== ''
);

echo json_encode([
    'success' => true,
    'routes' => $routes,
    'profileCompleted' => $completedProfile,
    'currentMarketplace' => $marketplace,
]);
