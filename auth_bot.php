<?php
// auth_bot.php
// -----------------------------
// Вебхук «авторизационного» бота: привязка аккаунта по токену
// -----------------------------

require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/lib/settings_helper.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth_common.php';
require_once __DIR__ . '/rate_limiter.php';
require_once __DIR__ . '/email_templates.php';
require_once __DIR__ . '/log_system_event.php';

$botToken = TG_AUTH_TOKEN;

// Проверка наличия токена перед формированием URL
if (empty($botToken)) {
    http_response_code(503);
    error_log('SECURITY: TG_AUTH_TOKEN is not set. Telegram bot webhook cannot function.');
    exit('Telegram bot token is not configured.');
}

$apiUrl = "https://api.telegram.org/bot{$botToken}/";

// Чтение «сырых» данных и логирование
$rawInput = file_get_contents('php://input');
file_put_contents(
    __DIR__ . '/auth_bot.log',
    date('Y-m-d H:i:s') . " RAW: " . $rawInput . PHP_EOL,
    FILE_APPEND
);

$update = json_decode($rawInput, true);
file_put_contents(
    __DIR__ . '/auth_bot.log',
    date('Y-m-d H:i:s') . " UPDATE: " . json_encode($update) . PHP_EOL,
    FILE_APPEND
);

if (json_last_error() !== JSON_ERROR_NONE) {
    file_put_contents(
        __DIR__ . '/auth_bot.log',
        date('Y-m-d H:i:s') . " JSON ERROR: " . json_last_error_msg() . PHP_EOL,
        FILE_APPEND
    );
    exit;
}
if (empty($update['message'])) {
    exit;
}

function logMessage(string $msg): void {
    file_put_contents(
        __DIR__ . '/auth_bot.log',
        date('Y-m-d H:i:s') . " LOG: " . $msg . PHP_EOL,
        FILE_APPEND
    );
}

function sendMessage(int $chatId, string $text): bool {
    global $apiUrl;
    $data = [
        'chat_id'    => $chatId,
        'text'       => $text,
        'parse_mode' => 'HTML'
    ];
    $response = @file_get_contents($apiUrl . 'sendMessage?' . http_build_query($data));
    logMessage("→ {$chatId}: {$text}");
    
    // Check response for errors
    if ($response !== false) {
        $responseData = json_decode($response, true);
        if (isset($responseData['ok']) && $responseData['ok'] === true) {
            return true;
        } else {
            $errorCode = $responseData['error_code'] ?? 0;
            $errorDesc = $responseData['description'] ?? 'Unknown error';
            logMessage("ERROR sending to {$chatId}: [{$errorCode}] {$errorDesc}");
            return false;
        }
    }
    return false;
}

// Cleanup expired tokens
function cleanupExpiredTokens($conn): void {
    $stmt = $conn->prepare("DELETE FROM telegram_link_tokens WHERE created_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
    if ($stmt) {
        $stmt->execute();
        $stmt->close();
    }
}

$chatId = (int)$update['message']['chat']['id'];
$text   = trim($update['message']['text'] ?? '');

// Cleanup expired tokens
cleanupExpiredTokens($conn);

// Обработка /start <token> или /start <user_id>
if (preg_match('/^\/start\s+(.+)$/', $text, $m)) {
    $param = $m[1];
    logMessage("start-param: {$chatId} → {$param}");

    $userId = null;
    $linkMethod = 'unknown';

    // Try to parse as user_id (numeric)
    if (preg_match('/^\d+$/', $param)) {
        $userId = (int)$param;
        $linkMethod = 'user_id';
    } else {
        // Try old token method
        $stmt = $conn->prepare("
            SELECT user_id
              FROM telegram_link_tokens
             WHERE token = ?
             LIMIT 1
        ");
        $stmt->bind_param("s", $param);
        $stmt->execute();
        $link = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($link) {
            $userId = (int)$link['user_id'];
            $linkMethod = 'token';
        }
    }

    if ($userId) {
        // Check if telegram link feature is enabled
        if (!isFeatureEnabled($conn, 'telegram_link_enabled', '1')) {
            sendMessage($chatId, "❌ Привязка Telegram временно отключена. Обратитесь к администратору.");
            log_system_event('info', "Telegram link attempt blocked (feature disabled): chat_id={$chatId}, user_id={$userId}", $conn);
            $conn->close();
            exit;
        }

        // Rate limiting
        $rateLimiter = new RateLimiter($conn);
        $rateCheck = $rateLimiter->check("chat:{$chatId}", 'telegram_link', 3, 60, 60);
        if (!$rateCheck['allowed']) {
            sendMessage($chatId, "❌ Слишком много попыток. Попробуйте позже.");
            log_system_event('security', "Telegram link rate limited: chat_id={$chatId}, user_id={$userId}", $conn);
            $conn->close();
            exit;
        }

        // Validate user exists
        $stmt = $conn->prepare("SELECT id, email, first_name, last_name, telegram_id FROM usersff WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            sendMessage($chatId, "❌ Пользователь не найден.");
            log_system_event('security', "Telegram link attempt for non-existent user: chat_id={$chatId}, user_id={$userId}", $conn);
            $conn->close();
            exit;
        }

        // Check for duplicate binding
        if (!empty($user['telegram_id'])) {
            if ((int)$user['telegram_id'] === $chatId) {
                // Already linked to this chat - allow re-linking
                sendMessage($chatId, "✅ Ваш аккаунт уже привязан к этому Telegram.");
                $conn->close();
                exit;
            } else {
                // Linked to different chat - reject
                sendMessage($chatId, "❌ Этот аккаунт уже привязан к другому Telegram. Обратитесь к администратору.");
                log_system_event('security', "Telegram link attempt for already linked account: chat_id={$chatId}, user_id={$userId}, existing_chat_id={$user['telegram_id']}", $conn);
                $conn->close();
                exit;
            }
        }

        // Link Telegram to user
        $upd = $conn->prepare("UPDATE usersff SET telegram_id = ? WHERE id = ?");
        $upd->bind_param("ii", $chatId, $userId);
        $upd->execute();
        $upd->close();

        // Delete token if used old method
        if ($linkMethod === 'token') {
            $del = $conn->prepare("DELETE FROM telegram_link_tokens WHERE token = ?");
            $del->bind_param("s", $param);
            $del->execute();
            $del->close();
        }

        // Record in history if table exists
        $tableCheck = $conn->query("SHOW TABLES LIKE 'telegram_link_history'");
        if ($tableCheck && $tableCheck->num_rows > 0) {
            $tableCheck->close();
            $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            if (strpos($clientIp, ',') !== false) {
                $clientIp = trim(explode(',', $clientIp)[0]);
            }
            $historyStmt = $conn->prepare("INSERT INTO telegram_link_history (user_id, action, chat_id, ip) VALUES (?, 'link', ?, ?)");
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

        // Send success message (always send - user must know about successful linking)
        $successMsg = "✅ Ваш аккаунт FFIDEAL.RU успешно привязан к Telegram.\n\nТеперь вы можете получать коды восстановления пароля через Telegram.";
        sendMessage($chatId, $successMsg);

        // Send email notification if enabled
        if (isFeatureEnabled($conn, 'telegram_notifications_enabled', '1') && isFeatureEnabled($conn, 'telegram_email_notifications_enabled', '1') && !empty($user['email'])) {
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
            
            $subject = 'FFIDEAL.RU — Telegram привязан к аккаунту';
            $message = ff_render_email_template(
                $subject,
                [
                    $greeting,
                    'Ваш аккаунт FFIDEAL.RU привязан к Telegram.',
                    'Теперь вы можете получать коды восстановления пароля через Telegram.'
                ],
                $scheme . '://' . $host . '/index.php',
                'Перейти в личный кабинет',
                'Письмо отправлено автоматически, пожалуйста, не отвечайте на него.'
            );
            
            $headers = "From: security@ffideal.ru\r\n";
            $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
            $mailResult = @mail($user['email'], $subject, $message, $headers);
            if (!$mailResult) {
                log_system_event('warning', "Failed to send email notification for Telegram link. UserID: {$userId}, Email: {$user['email']}", $conn);
            }
        }

        // Log successful link
        log_system_event('info', "Telegram linked successfully: chat_id={$chatId}, user_id={$userId}, method={$linkMethod}", $conn);
    } else {
        sendMessage($chatId, "❌ Неверный или просроченный токен.");
        log_system_event('security', "Telegram link attempt with invalid token/user_id: chat_id={$chatId}, param={$param}", $conn);
    }
}

$conn->close();
