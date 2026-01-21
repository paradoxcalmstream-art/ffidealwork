<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Метод не поддерживается.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

requireRole(['admin', 'manager']);

$allowedStatuses = ['new', 'done'];
$requestStatuses = [];
if (isset($_GET['status'])) {
    $parts = array_map('trim', explode(',', (string)$_GET['status']));
    foreach ($parts as $status) {
        if ($status !== '' && in_array($status, $allowedStatuses, true)) {
            $requestStatuses[] = $status;
        }
    }
}

if (empty($requestStatuses)) {
    $requestStatuses = $allowedStatuses;
}

$placeholders = implode(',', array_fill(0, count($requestStatuses), '?'));
$sql = "SELECT id, admin_id, created_by, title, description, details, contact, current_url, active_section, active_tab, element_selector, screenshot_path, status, resolution_comment, resolved_at, created_at, updated_at FROM improvements WHERE status IN ($placeholders) ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка подготовки запроса.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$types = str_repeat('s', count($requestStatuses));
$stmt->bind_param($types, ...$requestStatuses);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось получить заявки: ' . $stmt->error,
    ], JSON_UNESCAPED_UNICODE);
    $stmt->close();
    exit;
}

$result = $stmt->get_result();
$rows = [];
while ($row = $result->fetch_assoc()) {
    $rows[] = $row;
}
$stmt->close();

echo json_encode([
    'success' => true,
    'items' => $rows,
], JSON_UNESCAPED_UNICODE);
