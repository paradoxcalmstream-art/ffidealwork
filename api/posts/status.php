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

$id = isset($payload['id']) ? (int)$payload['id'] : 0;
$action = isset($payload['action']) ? trim((string)$payload['action']) : '';

if ($id <= 0 || ($action !== 'publish' && $action !== 'unpublish')) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Некорректные параметры запроса.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$postStmt = null;
$stmt = null;
$unpinStmt = null;

try {
    $postStmt = $conn->prepare('SELECT id, is_pinned FROM posts WHERE id = ?');
    $postStmt->bind_param('i', $id);
    $postStmt->execute();
    $result = $postStmt->get_result();
    $post = $result->fetch_assoc();

    if (!$post) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Пост не найден.',
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    if ($action === 'publish') {
        if ((int)$post['is_pinned'] === 1) {
            $unpinStmt = $conn->prepare('UPDATE posts SET is_pinned = 0 WHERE is_pinned = 1 AND id <> ?');
            $unpinStmt->bind_param('i', $id);
            $unpinStmt->execute();
        }

        $stmt = $conn->prepare("UPDATE posts SET status = 'published', published_at = NOW(), scheduled_for = NULL, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
    } else {
        $stmt = $conn->prepare("UPDATE posts SET status = 'draft', published_at = NULL, scheduled_for = NULL, is_pinned = 0, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
    }

    echo json_encode([
        'success' => true,
    ], JSON_UNESCAPED_UNICODE);
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка при изменении статуса поста: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if ($postStmt instanceof mysqli_stmt) {
        $postStmt->close();
    }
    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
    if ($unpinStmt instanceof mysqli_stmt) {
        $unpinStmt->close();
    }
}
