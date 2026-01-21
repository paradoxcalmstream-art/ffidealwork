<?php
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../driver_service.php';

header('Content-Type: application/json; charset=utf-8');

try {
    requireLogin();
    requireRole(['driver']);

    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $status = isset($payload['status']) ? trim((string)$payload['status']) : '';
    $rawIds = $payload['schedule_ids'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = [$rawIds];
    }
    $scheduleIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), static function ($id) {
        return $id > 0;
    })));

    if ($status === '' || empty($scheduleIds)) {
        throw new InvalidArgumentException('Некорректные параметры запроса.');
    }

    $details = [
        'gate' => $payload['gate'] ?? '',
        'comment' => $payload['comment'] ?? '',
    ];

    $chatId = driver_get_chat_id();
    $updateResult = driver_update_route_status($chatId, $scheduleIds, $status, $details);
    $activeRoutes = getDriverActiveSchedules($chatId);

    echo json_encode([
        'success' => true,
        'status' => $updateResult['status'] ?? $status,
        'gate' => $updateResult['gate'] ?? '',
        'comment' => $updateResult['comment'] ?? '',
        'unloading_gate' => $updateResult['unloading_gate'] ?? ($updateResult['gate'] ?? ''),
        'driver_comment' => $updateResult['driver_comment'] ?? ($updateResult['comment'] ?? ''),
        'driver_message_at' => $updateResult['driver_message_at'] ?? null,
        'updatedSchedules' => $updateResult['schedule_ids'] ?? $scheduleIds,
        'activeRoutes' => $activeRoutes,
    ], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    http_response_code(500);
    logMsg('driver_update_route_status endpoint error: ' . $exception->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось обновить статус рейса.',
    ], JSON_UNESCAPED_UNICODE);
}
