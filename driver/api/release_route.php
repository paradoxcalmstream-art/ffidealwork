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

$rawScheduleIds = $payload['schedule_ids'] ?? null;
if (is_array($rawScheduleIds)) {
    $scheduleIds = array_values(array_unique(array_filter(array_map('intval', $rawScheduleIds), static function ($id) {
        return $id > 0;
    })));
} else {
    $scheduleId = (int)($payload['schedule_id'] ?? 0);
    $scheduleIds = $scheduleId > 0 ? [$scheduleId] : [];
}

if (empty($scheduleIds)) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Некорректный список рейсов.',
    ]);
    exit;
}

$chatId = driver_get_chat_id();

releaseDriverRoutes($chatId, $scheduleIds);

$routes = getDriverActiveSchedules($chatId);

echo json_encode([
    'success' => true,
    'activeRoutes' => $routes,
]);
