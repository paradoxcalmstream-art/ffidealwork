<?php
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Доступ запрещён: требуется роль администратора.'
    ]);
    exit;
}

require_once 'db_connection.php';
require_once 'log_system_event.php';

$input = file_get_contents('php://input');
$data = json_decode($input, true);
if (!is_array($data)) {
    $data = $_POST;
}

$userId = isset($data['user_id']) ? (int) $data['user_id'] : 0;
$newRole = isset($data['role']) ? trim((string) $data['role']) : '';

if ($userId <= 0 || $newRole === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Необходимо указать пользователя и новую роль.']);
    exit;
}

$allowedRoles = ['admin', 'manager', 'accountant', 'client', 'deliverer', 'driver', 'receiver'];
if (!in_array($newRole, $allowedRoles, true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Недопустимое значение роли.']);
    exit;
}

$stmt = $conn->prepare('SELECT id, role, first_name, last_name FROM usersff WHERE id = ? LIMIT 1');
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось подготовить запрос пользователя.']);
    exit;
}

$stmt->bind_param('i', $userId);
$stmt->execute();
$result = $stmt->get_result();
$user = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$user) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Пользователь не найден.']);
    exit;
}

$oldRole = $user['role'] ?? '';
if ($oldRole === $newRole) {
    echo json_encode([
        'success' => true,
        'message' => 'Роль пользователя уже соответствует выбранной.',
        'user' => $user
    ]);
    $conn->close();
    exit;
}

$update = $conn->prepare('UPDATE usersff SET role = ? WHERE id = ? LIMIT 1');
if (!$update) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось подготовить запрос обновления роли.']);
    exit;
}

$update->bind_param('si', $newRole, $userId);
if (!$update->execute()) {
    $update->close();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось обновить роль пользователя.']);
    exit;
}
$update->close();

$adminId = $_SESSION['user_id'] ?? 0;
$message = sprintf(
    'Администратор #%d изменил роль пользователя #%d с "%s" на "%s".',
    (int) $adminId,
    $userId,
    $oldRole !== '' ? $oldRole : 'не указано',
    $newRole
);
log_system_event('info', $message, $conn);

$conn->close();

echo json_encode([
    'success' => true,
    'message' => 'Роль пользователя обновлена.',
    'user' => [
        'id' => $userId,
        'role' => $newRole,
        'first_name' => $user['first_name'] ?? '',
        'last_name' => $user['last_name'] ?? ''
    ]
]);
