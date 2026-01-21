<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../auth_common.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../rate_limiter.php';

session_start();
header('Content-Type: application/json; charset=utf-8');

$userId = $_SESSION['user_id'] ?? 0;

if (!$userId) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Пользователь не авторизован'
    ]);
    exit;
}

// Check if telegram link feature is enabled
if (!isFeatureEnabled($conn, 'telegram_link_enabled', '1')) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Привязка Telegram временно отключена администратором'
    ]);
    exit;
}

// Rate limiting
$rateLimiter = new RateLimiter($conn);
$clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
if (strpos($clientIp, ',') !== false) {
    $clientIp = trim(explode(',', $clientIp)[0]);
}

$rateCheck = $rateLimiter->check($clientIp, 'telegram_link_request', 5, 60, 60);
if (!$rateCheck['allowed']) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => $rateCheck['message'] ?? 'Слишком много запросов. Попробуйте позже.'
    ]);
    exit;
}

// Get bot username from config with fallback
$botUsername = defined('TG_AUTH_USERNAME') && TG_AUTH_USERNAME !== '' ? TG_AUTH_USERNAME : 'authideal_bot';

// Generate link
$link = "https://t.me/{$botUsername}?start={$userId}";

echo json_encode([
    'success' => true,
    'link' => $link,
    'bot_username' => $botUsername,
    'user_id' => $userId,
    'message' => 'Нажмите на ссылку ниже, чтобы перейти к боту и привязать аккаунт. После перехода нажмите /start в боте.'
]);

$conn->close();
