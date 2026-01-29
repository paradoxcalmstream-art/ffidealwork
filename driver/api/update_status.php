<?php
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../driver_service.php';

header('Content-Type: application/json; charset=utf-8');

try {
    requireLogin();
    requireRole(['driver']);

    $rawPayload = file_get_contents('php://input');
    $payload = json_decode($rawPayload, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $status = isset($payload['status']) ? trim((string)$payload['status']) : '';
    $scheduleIds = [];
    if (!empty($payload['schedule_ids']) && is_array($payload['schedule_ids'])) {
        $scheduleIds = array_values(array_unique(array_filter(array_map('intval', $payload['schedule_ids']), static function ($id) {
            return $id > 0;
        })));
    } elseif (isset($payload['schedule_ids']) && is_string($payload['schedule_ids'])) {
        $parts = explode(',', $payload['schedule_ids']);
        foreach ($parts as $part) {
            $id = (int)trim($part);
            if ($id > 0) {
                $scheduleIds[] = $id;
            }
        }
        if (!empty($scheduleIds)) {
            $scheduleIds = array_values(array_unique($scheduleIds));
        }
    } elseif (isset($payload['schedule_id'])) {
        $singleId = (int)$payload['schedule_id'];
        if ($singleId > 0) {
            $scheduleIds = [$singleId];
        }
    }

    if ($status === '' || empty($scheduleIds)) {
        throw new InvalidArgumentException('Некорректные параметры запроса.');
    }

    $gate = '';
    if (array_key_exists('unloading_gate', $payload)) {
        $gate = (string)$payload['unloading_gate'];
    } elseif (array_key_exists('gate', $payload)) {
        $gate = (string)$payload['gate'];
    }

    $comment = '';
    if (array_key_exists('driver_comment', $payload)) {
        $comment = (string)$payload['driver_comment'];
    } elseif (array_key_exists('comment', $payload)) {
        $comment = (string)$payload['comment'];
    }

    $chatId = driver_get_chat_id();
    $result = driver_update_route_status($chatId, $scheduleIds, $status, [
        'gate' => $gate,
        'comment' => $comment,
    ]);

    $activeRoutes = getDriverActiveSchedules($chatId);

    echo json_encode([
        'success' => true,
        'status' => $result['status'] ?? $status,
        'unloading_gate' => $result['unloading_gate'] ?? ($result['gate'] ?? ''),
        'driver_comment' => $result['driver_comment'] ?? ($result['comment'] ?? ''),
        'driver_message_at' => $result['driver_message_at'] ?? null,
        'gate' => $result['gate'] ?? '',
        'comment' => $result['comment'] ?? '',
        'updatedSchedules' => $result['schedule_ids'] ?? $scheduleIds,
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
    logMsg('driver_update_status endpoint error: ' . $exception->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось обновить статус рейса.',
    ], JSON_UNESCAPED_UNICODE);
}
