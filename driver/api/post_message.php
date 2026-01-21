<?php
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../driver_service.php';

header('Content-Type: application/json; charset=utf-8');

try {
    requireLogin();
    requireRole(['driver']);

    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $chatId = driver_get_chat_id();

    if ($method === 'POST') {
        $rawPayload = file_get_contents('php://input');
        $payload = json_decode($rawPayload, true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }

        $scheduleId = isset($payload['schedule_id']) ? (int)$payload['schedule_id'] : 0;
        $message = isset($payload['message']) ? (string)$payload['message'] : '';

        $result = driver_chat_driver_send_message($chatId, $scheduleId, $message);

        echo json_encode([
            'success' => true,
            'message' => $result['message'] ?? null,
            'messages' => $result['messages'] ?? [],
            'schedule' => $result['schedule'] ?? null,
            'driver' => $result['driver'] ?? null,
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    if ($method === 'GET') {
        $scheduleId = isset($_GET['schedule_id']) ? (int)$_GET['schedule_id'] : 0;
        if ($scheduleId <= 0) {
            throw new InvalidArgumentException('Укажите рейс для переписки.');
        }
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 200;
        $limit = max(1, min(500, $limit));

        $thread = driver_chat_get_thread_for_driver($chatId, $scheduleId, $limit);

        echo json_encode([
            'success' => true,
            'messages' => $thread['messages'] ?? [],
            'schedule' => $thread['schedule'] ?? null,
            'driver' => $thread['driver'] ?? null,
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Метод не поддерживается.',
    ], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $exception) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    http_response_code(500);
    logMsg('driver_post_message error: ' . $exception->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось обработать запрос.',
    ], JSON_UNESCAPED_UNICODE);
}
