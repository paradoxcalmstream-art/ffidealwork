<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../auth_common.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../email_templates.php';
require_once __DIR__ . '/../log_system_event.php';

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

// Get user data with telegram_id
$stmt = $conn->prepare("SELECT id, email, first_name, last_name, telegram_id FROM usersff WHERE id = ? LIMIT 1");
if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка подготовки запроса'
    ]);
    exit;
}

$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Пользователь не найден'
    ]);
    exit;
}

if (empty($user['telegram_id'])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Telegram не привязан к вашему аккаунту'
    ]);
    exit;
}

$chatId = (int)$user['telegram_id'];
$clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
if (strpos($clientIp, ',') !== false) {
    $clientIp = trim(explode(',', $clientIp)[0]);
}

// Unlink Telegram
$updateStmt = $conn->prepare("UPDATE usersff SET telegram_id = NULL WHERE id = ?");
if (!$updateStmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка подготовки запроса обновления'
    ]);
    exit;
}

$updateStmt->bind_param("i", $userId);
if (!$updateStmt->execute()) {
    $updateStmt->close();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка при отвязке Telegram'
    ]);
    exit;
}
$updateStmt->close();

// Record in history if table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'telegram_link_history'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    $tableCheck->close();
    $historyStmt = $conn->prepare("INSERT INTO telegram_link_history (user_id, action, chat_id, ip) VALUES (?, 'unlink', ?, ?)");
    if ($historyStmt) {
        $historyStmt->bind_param("iis", $userId, $chatId, $clientIp);
        $historyStmt->execute();
        $historyStmt->close();
    }
} else {
    if ($tableCheck) {
        $tableCheck->close();
    }
}

// Send notification to Telegram if enabled
if (isFeatureEnabled($conn, 'telegram_notifications_enabled', '1')) {
    $botToken = TG_AUTH_TOKEN;
    
    // Проверка наличия токена перед формированием URL
    if (!empty($botToken)) {
        $apiUrl = "https://api.telegram.org/bot{$botToken}/";
        $message = "⚠️ Ваш аккаунт FFIDEAL.RU отвязан от Telegram.\n\nЕсли это были не вы, немедленно свяжитесь с поддержкой.";
        $data = [
            'chat_id' => $chatId,
            'text' => $message,
            'parse_mode' => 'HTML'
        ];
        
        $response = @file_get_contents($apiUrl . 'sendMessage?' . http_build_query($data));
        // Log if failed (but don't fail the request)
        if ($response === false) {
            log_system_event('warning', "Failed to send Telegram unlink notification to chat_id={$chatId}, user_id={$userId}", $conn);
        }
    } else {
        log_system_event('warning', "TG_AUTH_TOKEN is not set. Cannot send Telegram unlink notification to chat_id={$chatId}, user_id={$userId}", $conn);
    }
}

// Send email notification if enabled
if (isFeatureEnabled($conn, 'telegram_email_notifications_enabled', '1') && !empty($user['email'])) {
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
    
    $fullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
    $greeting = $fullName !== '' ? "Здравствуйте, {$fullName}!" : 'Здравствуйте!';
    
    $subject = 'FFIDEAL.RU — Telegram отвязан от аккаунта';
    $message = ff_render_email_template(
        $subject,
        [
            $greeting,
            'Ваш аккаунт FFIDEAL.RU отвязан от Telegram.',
            'Если это были не вы, немедленно свяжитесь с поддержкой.'
        ],
        $scheme . '://' . $host . '/index.php',
        'Перейти в личный кабинет',
        'Письмо отправлено автоматически, пожалуйста, не отвечайте на него.'
    );
    
    $headers = "From: security@ffideal.ru\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    @mail($user['email'], $subject, $message, $headers);
}

// Log event
log_system_event('info', "User #{$userId} unlinked Telegram (chat_id={$chatId}), IP={$clientIp}", $conn);

echo json_encode([
    'success' => true,
    'message' => 'Telegram успешно отвязан от вашего аккаунта'
]);

$conn->close();
