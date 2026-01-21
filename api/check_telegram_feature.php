<?php
require_once __DIR__ . '/../session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../auth_common.php'; // For isFeatureEnabled

$userId = $_SESSION['user_id'] ?? 0;

if (!$userId) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'enabled' => false,
        'message' => 'Пользователь не авторизован'
    ]);
    exit;
}

// Check feature flag without rate limiting
$telegramLinkEnabled = isFeatureEnabled($conn, 'telegram_link_enabled', '1');

echo json_encode([
    'success' => true,
    'enabled' => $telegramLinkEnabled,
    'message' => $telegramLinkEnabled ? 'Привязка Telegram включена' : 'Привязка Telegram отключена'
]);

$conn->close();
