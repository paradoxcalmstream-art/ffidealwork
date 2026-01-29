<?php

declare(strict_types=1);

require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../db_connection.php';

header('Content-Type: application/json; charset=utf-8');

requireLogin();
requireRole(['admin']);

$status = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
$badge  = isset($_GET['badge']) ? trim((string)$_GET['badge']) : '';
$search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';

$allowedStatuses = ['draft', 'published', 'scheduled'];
if ($status !== '' && $status !== 'all' && !in_array($status, $allowedStatuses, true)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Недопустимый статус фильтра.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$whereClauses = [];
$params = [];
$types  = '';

if ($status !== '' && $status !== 'all') {
    $whereClauses[] = 'status = ?';
    $params[] = $status;
    $types .= 's';
}

if ($badge !== '') {
    $whereClauses[] = 'badge = ?';
    $params[] = $badge;
    $types .= 's';
}

if ($search !== '') {
    $whereClauses[] = 'title LIKE ?';
    $params[] = '%' . $search . '%';
    $types .= 's';
}

$query = 'SELECT id, title, body, media_url, badge, button_url, status, is_pinned, published_at, scheduled_for, created_at, updated_at'
    . ' FROM posts';

if (!empty($whereClauses)) {
    $query .= ' WHERE ' . implode(' AND ', $whereClauses);
}

$query .= ' ORDER BY is_pinned DESC, COALESCE(published_at, created_at) DESC, id DESC';

$stmt = null;

try {
    $stmt = $conn->prepare($query);

    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $posts = [];
    while ($row = $result->fetch_assoc()) {
        $posts[] = [
            'id' => (int)$row['id'],
            'title' => $row['title'],
            'body' => $row['body'],
            'media_url' => $row['media_url'],
            'badge' => $row['badge'],
            'button_url' => $row['button_url'],
            'status' => $row['status'],
            'is_pinned' => (int)$row['is_pinned'],
            'published_at' => $row['published_at'],
            'scheduled_for' => $row['scheduled_for'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }

    echo json_encode([
        'success' => true,
        'data' => $posts,
    ], JSON_UNESCAPED_UNICODE);
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка при получении списка постов: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
}
