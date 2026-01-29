<?php
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../driver/driver_service.php';

header('Content-Type: application/json; charset=utf-8');

try {
    requireLogin();
    requireRole(['admin']);

    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($method === 'GET') {
        $chatId = isset($_GET['chat_id']) ? (int)$_GET['chat_id'] : 0;
        $scheduleId = isset($_GET['schedule_id']) ? (int)$_GET['schedule_id'] : 0;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 200;
        $limit = max(1, min(500, $limit));

        if ($chatId > 0 && $scheduleId > 0) {
            $thread = driver_chat_admin_get_thread($chatId, $scheduleId, $limit);

            echo json_encode([
                'success' => true,
                'chat_id' => $thread['chat_id'],
                'schedule_id' => $thread['schedule_id'],
                'driver' => $thread['driver'],
                'schedule' => $thread['schedule'],
                'messages' => $thread['messages'],
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $threads = driver_chat_admin_list_threads();
        echo json_encode([
            'success' => true,
            'threads' => $threads,
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    if ($method === 'POST') {
        $rawPayload = file_get_contents('php://input');
        $payload = json_decode($rawPayload, true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }

        $chatId = isset($payload['chat_id']) ? (int)$payload['chat_id'] : 0;
        $scheduleId = isset($payload['schedule_id']) ? (int)$payload['schedule_id'] : 0;
        $message = isset($payload['message']) ? (string)$payload['message'] : '';

        $result = driver_chat_admin_send_message($chatId, $scheduleId, $message);

        echo json_encode([
            'success' => true,
            'message' => $result['message'] ?? null,
            'messages' => $result['messages'] ?? [],
            'driver' => $result['driver'] ?? null,
            'schedule' => $result['schedule'] ?? null,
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
    logMsg('admin_driver_messages error: ' . $exception->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось обработать запрос.',
    ], JSON_UNESCAPED_UNICODE);
}
