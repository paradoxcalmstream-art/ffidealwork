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

function respondError(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode([
        'success' => false,
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$allowedStatuses = ['draft', 'published', 'scheduled'];

$id = isset($payload['id']) ? (int)$payload['id'] : 0;
$title = trim((string)($payload['title'] ?? ''));
$body = (string)($payload['body'] ?? '');
$mediaUrl = trim((string)($payload['media_url'] ?? ''));
$badge = trim((string)($payload['badge'] ?? ''));
$buttonUrl = trim((string)($payload['button_url'] ?? ''));
$status = (string)($payload['status'] ?? 'draft');
$scheduledForRaw = trim((string)($payload['scheduled_for'] ?? ''));
$publishedAtRaw = trim((string)($payload['published_at'] ?? ''));
$isPinned = !empty($payload['is_pinned']) ? 1 : 0;

if ($title === '') {
    respondError(422, 'Укажите заголовок поста.');
}

if (!in_array($status, $allowedStatuses, true)) {
    respondError(422, 'Недопустимый статус поста.');
}

if ($buttonUrl !== '') {
    if (!filter_var($buttonUrl, FILTER_VALIDATE_URL)) {
        respondError(422, 'Поле button_url должно содержать корректную ссылку.');
    }
    $buttonScheme = strtolower((string)parse_url($buttonUrl, PHP_URL_SCHEME));
    if (!in_array($buttonScheme, ['http', 'https'], true)) {
        respondError(422, 'Ссылка кнопки должна начинаться с http:// или https://.');
    }
}

if ($mediaUrl !== '') {
    if (!filter_var($mediaUrl, FILTER_VALIDATE_URL)) {
        respondError(422, 'Поле медиа должно содержать корректный URL.');
    }
    $mediaScheme = strtolower((string)parse_url($mediaUrl, PHP_URL_SCHEME));
    if ($mediaScheme !== '' && !in_array($mediaScheme, ['http', 'https'], true)) {
        respondError(422, 'Медиа-файл должен быть доступен по http или https.');
    }
}

$scheduledFor = null;
if ($scheduledForRaw !== '') {
    $scheduledDate = DateTime::createFromFormat('Y-m-d\TH:i', $scheduledForRaw);
    if (!$scheduledDate) {
        $scheduledDate = DateTime::createFromFormat('Y-m-d H:i:s', $scheduledForRaw);
    }
    if (!$scheduledDate) {
        respondError(422, 'Не удалось распознать дату отложенной публикации.');
    }
    $scheduledFor = $scheduledDate->format('Y-m-d H:i:s');
}

if ($status === 'draft' && $scheduledFor !== null) {
    $status = 'scheduled';
}

if ($status === 'scheduled' && $scheduledFor === null) {
    respondError(422, 'Для отложенной публикации необходимо указать дату и время.');
}

$publishedAt = null;
if ($status === 'published') {
    if ($publishedAtRaw !== '') {
        $publishedDate = DateTime::createFromFormat('Y-m-d\TH:i', $publishedAtRaw);
        if (!$publishedDate) {
            $publishedDate = DateTime::createFromFormat('Y-m-d H:i:s', $publishedAtRaw);
        }
        if (!$publishedDate) {
            respondError(422, 'Не удалось распознать дату публикации.');
        }
        $publishedAt = $publishedDate->format('Y-m-d H:i:s');
    } else {
        $publishedAt = date('Y-m-d H:i:s');
    }
} elseif ($status === 'scheduled' && $publishedAtRaw !== '') {
    $publishedDate = DateTime::createFromFormat('Y-m-d\TH:i', $publishedAtRaw);
    if ($publishedDate) {
        $publishedAt = $publishedDate->format('Y-m-d H:i:s');
    }
}

$transactionStarted = false;
$checkStmt = null;
$unpinStmt = null;
$updateStmt = null;
$insertStmt = null;
$postStmt = null;

try {
    $conn->begin_transaction();
    $transactionStarted = true;

    if ($id > 0) {
        $checkStmt = $conn->prepare('SELECT id FROM posts WHERE id = ? LIMIT 1');
        $checkStmt->bind_param('i', $id);
        $checkStmt->execute();
        $checkStmt->store_result();
        if ($checkStmt->num_rows === 0) {
            $checkStmt->close();
            $checkStmt = null;
            $conn->rollback();
            $transactionStarted = false;
            respondError(404, 'Пост не найден.');
        }
        $checkStmt->close();
        $checkStmt = null;
    }

    if ($isPinned === 1) {
        if ($id > 0) {
            $unpinStmt = $conn->prepare('UPDATE posts SET is_pinned = 0 WHERE is_pinned = 1 AND id <> ?');
            $unpinStmt->bind_param('i', $id);
            $unpinStmt->execute();
            $unpinStmt->close();
            $unpinStmt = null;
        } else {
            $unpinStmt = $conn->prepare('UPDATE posts SET is_pinned = 0 WHERE is_pinned = 1');
            $unpinStmt->execute();
            $unpinStmt->close();
            $unpinStmt = null;
        }
    }

    if ($id > 0) {
        $updateStmt = $conn->prepare('UPDATE posts SET title = ?, body = ?, media_url = ?, badge = ?, button_url = ?, status = ?, is_pinned = ?, published_at = ?, scheduled_for = ?, updated_at = NOW() WHERE id = ?');
        $updateStmt->bind_param(
            'ssssssissi',
            $title,
            $body,
            $mediaUrl !== '' ? $mediaUrl : null,
            $badge !== '' ? $badge : null,
            $buttonUrl !== '' ? $buttonUrl : null,
            $status,
            $isPinned,
            $publishedAt,
            $scheduledFor,
            $id
        );
        $updateStmt->execute();
        $updateStmt->close();
        $updateStmt = null;
        $postId = $id;
    } else {
        $insertStmt = $conn->prepare('INSERT INTO posts (title, body, media_url, badge, button_url, status, is_pinned, published_at, scheduled_for) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $insertStmt->bind_param(
            'ssssssiss',
            $title,
            $body,
            $mediaUrl !== '' ? $mediaUrl : null,
            $badge !== '' ? $badge : null,
            $buttonUrl !== '' ? $buttonUrl : null,
            $status,
            $isPinned,
            $publishedAt,
            $scheduledFor
        );
        $insertStmt->execute();
        $postId = (int)$insertStmt->insert_id;
        $insertStmt->close();
        $insertStmt = null;
    }

    $conn->commit();
    $transactionStarted = false;

    $postStmt = $conn->prepare('SELECT id, title, body, media_url, badge, button_url, status, is_pinned, published_at, scheduled_for, created_at, updated_at FROM posts WHERE id = ?');
    $postStmt->bind_param('i', $postId);
    $postStmt->execute();
    $result = $postStmt->get_result();
    $post = $result->fetch_assoc();
    $postStmt->close();
    $postStmt = null;

    echo json_encode([
        'success' => true,
        'data' => $post,
    ], JSON_UNESCAPED_UNICODE);
} catch (mysqli_sql_exception $e) {
    if ($transactionStarted) {
        $conn->rollback();
    }
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка при сохранении поста: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if ($checkStmt instanceof mysqli_stmt) {
        $checkStmt->close();
    }
    if ($unpinStmt instanceof mysqli_stmt) {
        $unpinStmt->close();
    }
    if ($updateStmt instanceof mysqli_stmt) {
        $updateStmt->close();
    }
    if ($insertStmt instanceof mysqli_stmt) {
        $insertStmt->close();
    }
    if ($postStmt instanceof mysqli_stmt) {
        $postStmt->close();
    }
}
