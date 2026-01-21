<?php

declare(strict_types=1);

require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../db_connection.php';

header('Content-Type: application/json; charset=utf-8');

requireLogin();
requireRole(['admin']);

$rawInput = file_get_contents('php://input');
$payload = json_decode($rawInput, true);
if (!is_array($payload)) {
    $payload = $_POST;
}
if (!is_array($payload)) {
    $payload = [];
}

$id = isset($payload['id']) ? (int)$payload['id'] : (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Не передан идентификатор поста.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = null;

try {
    $stmt = $conn->prepare('DELETE FROM posts WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $affected = $stmt->affected_rows;

    if ($affected === 0) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Пост не найден.',
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    echo json_encode([
        'success' => true,
    ], JSON_UNESCAPED_UNICODE);
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка при удалении поста: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
}
