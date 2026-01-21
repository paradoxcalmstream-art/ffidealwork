<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Метод не поддерживается.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

requireRole(['admin', 'manager']);

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$id = isset($payload['id']) ? (int)$payload['id'] : 0;
$status = isset($payload['status']) ? trim((string)$payload['status']) : '';
$resolutionComment = isset($payload['resolution_comment']) ? trim((string)$payload['resolution_comment']) : '';

$allowedStatuses = ['new', 'done'];
if ($id <= 0 || !in_array($status, $allowedStatuses, true)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Некорректные параметры запроса.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$resolvedAtSql = $status === 'done' ? 'NOW()' : 'NULL';
$sql = "UPDATE improvements SET status = ?, resolution_comment = ?, resolved_at = $resolvedAtSql, updated_at = NOW() WHERE id = ?";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка подготовки запроса.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt->bind_param('ssi', $status, $resolutionComment, $id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось обновить статус: ' . $stmt->error,
    ], JSON_UNESCAPED_UNICODE);
    $stmt->close();
    exit;
}

if ($stmt->affected_rows === 0) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Заявка не найдена.',
    ], JSON_UNESCAPED_UNICODE);
    $stmt->close();
    exit;
}

$stmt->close();

echo json_encode([
    'success' => true,
    'message' => 'Статус обновлён.',
], JSON_UNESCAPED_UNICODE);
