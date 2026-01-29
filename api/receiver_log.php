<?php
// api/receiver_log.php
// API для записи логов приёмщика (QR, Ручная приёмка, FBS)

require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../db_connection.php';

session_start();
header('Content-Type: application/json; charset=utf-8');

// Проверка авторизации (только для приёмщиков, админов и менеджеров)
$allowedRoles = ['receiver', 'admin', 'manager'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowedRoles, true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Доступ запрещён']);
    exit;
}

// Получаем данные из POST
$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Неверный формат данных']);
    exit;
}

// Валидация обязательных полей
$blockType = $data['block_type'] ?? null;
$eventType = $data['event_type'] ?? 'info';
$message = $data['message'] ?? '';

if (!in_array($blockType, ['qr', 'manual', 'fbs'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Неверный тип блока']);
    exit;
}

if (!in_array($eventType, ['success', 'error', 'warning', 'info'], true)) {
    $eventType = 'info';
}

if (empty(trim($message))) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Сообщение обязательно']);
    exit;
}

// Получаем данные пользователя
$userId = $_SESSION['user_id'] ?? null;
if ($userId !== null) {
    $userId = (int)$userId;
    if ($userId <= 0) {
        $userId = null;
    }
}

// Получаем IP адрес
function getClientIp(): string {
    $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_REAL_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_FORWARDED',
        'HTTP_X_CLUSTER_CLIENT_IP',
        'HTTP_FORWARDED_FOR',
        'HTTP_FORWARDED',
        'REMOTE_ADDR'
    ];

    foreach ($headers as $header) {
        if (!empty($_SERVER[$header])) {
            $ip = trim($_SERVER[$header]);
            if (strpos($ip, ',') !== false) {
                $ips = explode(',', $ip);
                $ip = trim($ips[0]);
            }
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '';
}

$ipAddress = getClientIp();
$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
$requestUri = $_SERVER['REQUEST_URI'] ?? null;
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? null;

// Ограничиваем длину request_uri
if ($requestUri !== null && strlen($requestUri) > 500) {
    $requestUri = substr($requestUri, 0, 497) . '...';
}

// Подготовка данных для сохранения с ограничением размера
$requestData = isset($data['request_data']) ? json_encode($data['request_data'], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null;
if ($requestData && strlen($requestData) > 1000) {
    $requestData = substr($requestData, 0, 1000) . '... [truncated]';
}

$responseData = isset($data['response_data']) ? json_encode($data['response_data'], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null;
if ($responseData && strlen($responseData) > 1000) {
    $responseData = substr($responseData, 0, 1000) . '... [truncated]';
}

$errorStack = isset($data['error_stack']) ? substr($data['error_stack'], 0, 5000) : null; // Уменьшено с 65535 до 5000
$orderId = isset($data['order_id']) ? (int)$data['order_id'] : null;
$shipmentId = isset($data['shipment_id']) ? (int)$data['shipment_id'] : null;
$branchCode = isset($data['branch_code']) ? substr($data['branch_code'], 0, 50) : null;
$durationMs = isset($data['duration_ms']) ? (int)$data['duration_ms'] : null;
$browserInfo = isset($data['browser_info']) ? json_encode($data['browser_info'], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null;

// Очистка null значений для NULL в БД
if ($ipAddress === '') $ipAddress = null;
if ($userAgent === '') $userAgent = null;
if ($requestUri === '') $requestUri = null;
if ($requestMethod === '') $requestMethod = null;
if ($orderId !== null && $orderId <= 0) $orderId = null;
if ($shipmentId !== null && $shipmentId <= 0) $shipmentId = null;
if ($branchCode === '') $branchCode = null;
if ($durationMs !== null && $durationMs < 0) $durationMs = null;

// Вставка в БД
$sql = "INSERT INTO receiver_logs (
    block_type, event_type, message, user_id, ip_address, user_agent, 
    request_uri, request_method, request_data, response_data, error_stack,
    order_id, shipment_id, branch_code, duration_ms, browser_info
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

$stmt->bind_param(
    "sssisssssssiissi",
    $blockType,
    $eventType,
    $message,
    $userId,
    $ipAddress,
    $userAgent,
    $requestUri,
    $requestMethod,
    $requestData,
    $responseData,
    $errorStack,
    $orderId,
    $shipmentId,
    $branchCode,
    $durationMs,
    $browserInfo
);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка сохранения лога']);
    $stmt->close();
    exit;
}

$logId = $conn->insert_id;
$stmt->close();

// Отправка уведомлений в Telegram для критических ошибок
// Примечание: severity можно передать в data для критических ошибок
if ($eventType === 'error' && (isset($data['severity']) && $data['severity'] === 'critical')) {
    $telegramNotifierFile = __DIR__ . '/../lib/telegram_notifier.php';
    if (file_exists($telegramNotifierFile)) {
        require_once $telegramNotifierFile;
        if (class_exists('TelegramNotifier')) {
            try {
                $notifier = new TelegramNotifier($conn);
                $notifier->sendToAdmins(
                    "🚨 Критическая ошибка в приёмке ({$blockType}): {$message}",
                    'critical',
                    'receiver'
                );
            } catch (Exception $e) {
                // Игнорируем ошибки уведомлений
            }
        }
    }
}

echo json_encode([
    'success' => true,
    'log_id' => $logId
]);
