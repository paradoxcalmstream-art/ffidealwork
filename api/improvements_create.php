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

$title = isset($payload['title']) ? trim((string)$payload['title']) : '';
$description = isset($payload['description']) ? trim((string)$payload['description']) : '';
$contact = isset($payload['contact']) ? trim((string)$payload['contact']) : '';
$currentUrl = isset($payload['current_url']) ? trim((string)$payload['current_url']) : '';
$activeSection = isset($payload['active_section']) ? trim((string)$payload['active_section']) : '';

if ($title === '' || $description === '' || $contact === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Заполните тему, описание и контакт.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$adminId = $_SESSION['admin_id'] ?? $_SESSION['user_id'] ?? null;
if (!$adminId) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось определить пользователя.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = $conn->prepare('INSERT INTO improvements (admin_id, title, description, contact, current_url, active_section, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, "new", NOW(), NOW())');
if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка подготовки запроса.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt->bind_param(
    'isssss',
    $adminId,
    $title,
    $description,
    $contact,
    $currentUrl,
    $activeSection
);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось сохранить заявку: ' . $stmt->error,
    ], JSON_UNESCAPED_UNICODE);
    $stmt->close();
    exit;
}

$newId = $stmt->insert_id;
$stmt->close();

http_response_code(201);
echo json_encode([
    'success' => true,
    'id' => $newId,
    'message' => 'Заявка создана.',
], JSON_UNESCAPED_UNICODE);
