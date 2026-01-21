<?php
require_once 'session_init.php';
session_start();
require_once 'db_connection.php';
require_once 'auth_common.php';
require_once 'log_system_event.php';
require_once 'email_templates.php';

ensureLoginCodesTableExists($conn);

const LOGIN_CODE_TTL_SECONDS = 600; // 10 минут
const LOGIN_CODE_RATE_LIMIT_WINDOW = 900; // 15 минут
const LOGIN_CODE_MAX_PER_IP = 5;
const LOGIN_CODE_MAX_PER_USER = 5;

$genericResponse = 'Если указанные данные есть в нашей базе, мы отправили одноразовый код на email.';

function redirectWithMessage(string $identifier, string $message, bool $asError = false): void
{
    $params = [
        'mode' => 'code',
    ];
    if ($identifier !== '') {
        $params['identifier'] = $identifier;
    }
    $key = $asError ? 'error' : 'code_message';
    $params[$key] = $message;
    header('Location: auth_form.php?' . http_build_query($params));
    exit();
}

function logSuspicious(mysqli $conn, string $identifier, string $ip, string $reason): void
{
    $identifierHash = $identifier === '' ? 'empty' : hash('sha256', mb_strtolower($identifier));
    $message = sprintf(
        'Запрос одноразового кода помечен как подозрительный (%s). IP=%s, identifier_hash=%s',
        $reason,
        $ip ?: 'unknown',
        $identifierHash
    );
    log_system_event('security', $message, $conn);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('', $genericResponse);
}

$identifier = trim($_POST['identifier'] ?? '');
if ($identifier === '') {
    redirectWithMessage('', 'Укажите email, логин или телефон', true);
}

[$user, $normalizedPhone] = findUserByIdentifier($conn, $identifier);
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$now = time();
$windowStart = date('Y-m-d H:i:s', $now - LOGIN_CODE_RATE_LIMIT_WINDOW);

$rateLimited = false;

if ($ip !== '') {
    $stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM login_codes WHERE request_ip = ? AND created_at >= ?');
    if ($stmt) {
        $stmt->bind_param('ss', $ip, $windowStart);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $ipCount = $row ? (int)$row['cnt'] : 0;
        if ($ipCount >= LOGIN_CODE_MAX_PER_IP) {
            $rateLimited = true;
            logSuspicious($conn, $identifier, $ip, 'превышен лимит по IP');
        }
        $stmt->close();
    }
}

if (!$rateLimited && $user) {
    $stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM login_codes WHERE user_id = ? AND created_at >= ?');
    if ($stmt) {
        $stmt->bind_param('is', $user['id'], $windowStart);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $userCount = $row ? (int)$row['cnt'] : 0;
        if ($userCount >= LOGIN_CODE_MAX_PER_USER) {
            $rateLimited = true;
            logSuspicious($conn, $identifier, $ip, 'превышен лимит по пользователю');
        }
        $stmt->close();
    }
}

if ($rateLimited) {
    redirectWithMessage($normalizedPhone ?? $identifier, $genericResponse);
}

// Очистка устаревших записей, чтобы таблица не разрасталась бесконтрольно.
if ($cleanup = $conn->prepare('DELETE FROM login_codes WHERE expires_at < (NOW() - INTERVAL 1 DAY) OR (used_at IS NOT NULL AND used_at < (NOW() - INTERVAL 1 DAY))')) {
    $cleanup->execute();
    $cleanup->close();
}

if (!$user || empty($user['email'])) {
    // Возможность расширить до CAPTCHA: при множестве подобных случаев можно потребовать дополнительную проверку.
    redirectWithMessage($normalizedPhone ?? $identifier, $genericResponse);
}

try {
    $rawCode = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
} catch (Exception $e) {
    logSuspicious($conn, $identifier, $ip, 'не удалось сгенерировать код: ' . $e->getMessage());
    redirectWithMessage($normalizedPhone ?? $identifier, $genericResponse);
}

$codeHash = password_hash($rawCode, PASSWORD_DEFAULT);
$expiresAt = date('Y-m-d H:i:s', $now + LOGIN_CODE_TTL_SECONDS);

$stmt = $conn->prepare('INSERT INTO login_codes (user_id, code_hash, expires_at, request_ip) VALUES (?, ?, ?, ?)');
if ($stmt) {
    $stmt->bind_param('isss', $user['id'], $codeHash, $expiresAt, $ip);
    if (!$stmt->execute()) {
        logSuspicious($conn, $identifier, $ip, 'ошибка записи в login_codes: ' . $stmt->error);
    }
    $stmt->close();
} else {
    logSuspicious($conn, $identifier, $ip, 'ошибка подготовки INSERT: ' . $conn->error);
}

$to = $user['email'];
$subject = 'Код для входа в систему';
$message = ff_render_login_code_email($rawCode);
$headers  = "From: security@ffideal.ru\r\n";
$headers .= "Content-Type: text/html; charset=UTF-8\r\n";

// Отправка письма с проверкой результата
$mailSent = @mail($to, $subject, $message, $headers);
if (!$mailSent) {
    error_log("send_login_code.php: Failed to send email to {$to} for user_id={$user['id']}, identifier={$identifier}");
    log_system_event('warning', "Failed to send login code email. UserID: {$user['id']}, Email: {$to}, Identifier: {$identifier}", $conn);
}

redirectWithMessage($normalizedPhone ?? $identifier, $genericResponse);
