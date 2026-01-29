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
require_once 'auth_common.php';
require_once 'email_templates.php';
require_once 'log_system_event.php';

// Ensure password_reset_codes table exists (table should already be created via migration)
// This check is kept for backward compatibility
$tableCheck = $conn->query("SHOW TABLES LIKE 'password_reset_codes'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    $createTableSql = "CREATE TABLE IF NOT EXISTS password_reset_codes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        code_hash VARCHAR(255) NOT NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME DEFAULT NULL,
        request_ip VARCHAR(45) DEFAULT NULL,
        attempts INT NOT NULL DEFAULT 0,
        blocked_until DATETIME DEFAULT NULL,
        method ENUM('email', 'telegram') NOT NULL DEFAULT 'email',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user_active (user_id, used_at),
        INDEX idx_expires (expires_at),
        INDEX idx_request_ip (request_ip, created_at),
        INDEX idx_user_created (user_id, created_at),
        CONSTRAINT fk_password_reset_codes_user
            FOREIGN KEY (user_id) REFERENCES usersff(id)
            ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $conn->query($createTableSql);
}
if ($tableCheck) {
    $tableCheck->close();
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);
if (!is_array($data)) {
    $data = $_POST;
}

$userId = isset($data['user_id']) ? (int) $data['user_id'] : 0;
if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Не указан идентификатор пользователя.']);
    exit;
}

$stmt = $conn->prepare('SELECT id, email, first_name, last_name FROM usersff WHERE id = ? LIMIT 1');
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

$email = trim((string) ($user['email'] ?? ''));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'У пользователя не указан корректный email.']);
    exit;
}

try {
    $resetCode = random_int(100000, 999999);
} catch (Exception $exception) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось сгенерировать код сброса.']);
    exit;
}

$expiresAt = date('Y-m-d H:i:s', time() + 15 * 60);
$codeHash = password_hash((string)$resetCode, PASSWORD_DEFAULT);
$clientIp = $_SERVER['REMOTE_ADDR'] ?? 'admin';

// Try to use new password_reset_codes table first
$stmt = $conn->prepare('INSERT INTO password_reset_codes (user_id, code_hash, expires_at, request_ip, method) VALUES (?, ?, ?, ?, ?)');
if ($stmt) {
    $method = 'email';
    $stmt->bind_param('issss', $userId, $codeHash, $expiresAt, $clientIp, $method);
    if ($stmt->execute()) {
        $stmt->close();
        // Successfully saved to new table
    } else {
        $stmt->close();
        // Fallback to old method if new table fails
        $update = $conn->prepare('UPDATE usersff SET reset_code = ?, reset_expires = ? WHERE id = ?');
        if ($update) {
            $update->bind_param('ssi', $resetCode, $expiresAt, $userId);
            $update->execute();
            $update->close();
        }
    }
} else {
    // Fallback to old method if table doesn't exist
    $update = $conn->prepare('UPDATE usersff SET reset_code = ?, reset_expires = ? WHERE id = ?');
    if (!$update) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Не удалось подготовить запрос обновления сброса.']);
        exit;
    }
    $update->bind_param('ssi', $resetCode, $expiresAt, $userId);
    if (!$update->execute()) {
        $update->close();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Не удалось сохранить код сброса.']);
        exit;
    }
    $update->close();
}

$scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
    $forwardedProto = strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']);
    if (strpos($forwardedProto, ',') !== false) {
        $forwardedProto = trim(explode(',', $forwardedProto)[0]);
    }
    if (in_array($forwardedProto, ['https', 'http'], true)) {
        $scheme = $forwardedProto;
    }
}
$host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
$link = $scheme . '://' . $host . '/forgot_password.php?email=' . urlencode($email);

$subject = 'FFIDEAL.RU — Сброс пароля';
$message = ff_render_email_template(
    $subject,
    [
        'По запросу администратора мы отправили вам код для смены пароля.',
        'Ваш код для сброса: ' . $resetCode,
        'Введите код на странице восстановления и задайте новый пароль в течение 15 минут.'
    ],
    $link,
    'Перейти к восстановлению',
    'Если вы не запрашивали сброс пароля, свяжитесь с поддержкой.'
);

$headers = "From: recovery@ffideal.ru
" . "Content-Type: text/html; charset=UTF-8
";
$mailSent = mail($email, $subject, $message, $headers);
if (!$mailSent) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось отправить письмо пользователю.']);
    exit;
}

$adminId = $_SESSION['user_id'] ?? 0;
log_system_event(
    'info',
    sprintf('Администратор #%d отправил сброс пароля для пользователя #%d (%s).', (int) $adminId, $userId, $email),
    $conn
);

$conn->close();

echo json_encode([
    'success' => true,
    'message' => 'Инструкция по сбросу пароля отправлена на указанный email.'
]);
