<?php
/**
 * Auto Login via Remember Token
 *
 * Подключать в начале защищённых страниц ПЕРЕД проверкой сессии.
 * Если сессия пустая, но есть валидный remember_token в куках —
 * автоматически восстанавливает сессию пользователя.
 *
 * Это решает проблему разлогина при переезде на новый сервер.
 */

require_once __DIR__ . '/session_init.php';

/**
 * Очищает куки remember_token
 * Определена в начале, чтобы быть доступной до первого вызова
 */
if (!function_exists('ff_clear_remember_cookies')) {
    function ff_clear_remember_cookies(): void {
        $cookieSecurity = ff_get_cookie_security_options();
        $expiredOptions = array_merge([
            'expires' => time() - 3600,
            'path' => '/',
        ], $cookieSecurity);

        setcookie('remember_token', '', $expiredOptions);
        setcookie('remember_user', '', $expiredOptions);
    }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Если уже залогинен — ничего не делаем
if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    return;
}

// Если нет кук remember — ничего не делаем
if (!isset($_COOKIE['remember_token']) || !isset($_COOKIE['remember_user'])) {
    return;
}

// Пробуем восстановить сессию по токену
require_once __DIR__ . '/db_connection.php';

$userId = (int)$_COOKIE['remember_user'];
$token = $_COOKIE['remember_token'];

if ($userId <= 0 || empty($token)) {
    ff_clear_remember_cookies();
    return;
}

$stmt = $conn->prepare("SELECT id, role, remember_token, token_expiry FROM usersff WHERE id = ? LIMIT 1");
if (!$stmt) {
    return;
}

$stmt->bind_param('i', $userId);

// Обработка ошибки 1615
$maxAttempts = 3;
$executeSuccess = false;
for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
    if ($attempt > 0) {
        $stmt->close();
        $stmt = $conn->prepare("SELECT id, role, remember_token, token_expiry FROM usersff WHERE id = ? LIMIT 1");
        if (!$stmt) break;
        $stmt->bind_param('i', $userId);
    }
    $executeSuccess = $stmt->execute();
    if ($executeSuccess) break;
    if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
    break;
}

if (!$executeSuccess) {
    if ($stmt) $stmt->close();
    return;
}

$result = $stmt->get_result();
$user = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$user) {
    ff_clear_remember_cookies();
    return;
}

// Проверяем токен
$tokenValid = !empty($user['remember_token'])
    && !empty($user['token_expiry'])
    && strtotime($user['token_expiry']) > time()
    && password_verify($token, $user['remember_token']);

if (!$tokenValid) {
    ff_clear_remember_cookies();
    return;
}

// Токен валидный — восстанавливаем сессию
session_regenerate_id(true);
$_SESSION['user_id'] = $user['id'];
$_SESSION['role'] = $user['role'];

// Обновляем куку сессии
$cookieSecurity = ff_get_cookie_security_options();
$sessionLifetime = 60 * 24 * 60 * 60; // 60 дней

$sessionOptions = array_merge([
    'expires' => time() + $sessionLifetime,
    'path' => '/',
], $cookieSecurity);

setcookie(session_name(), session_id(), $sessionOptions);
