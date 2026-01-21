<?php
// api/get_receiver_logs.php
// API для получения логов приёмщика с фильтрацией

require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';

session_start();
requireRole(['admin', 'manager']);

header('Content-Type: application/json; charset=utf-8');

// Получаем параметры фильтрации
$blockType = $_GET['block_type'] ?? null;
$eventType = $_GET['event_type'] ?? null;
$userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
$orderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : null;
$shipmentId = isset($_GET['shipment_id']) ? (int)$_GET['shipment_id'] : null;
$branchCode = $_GET['branch_code'] ?? null;
$dateFrom = $_GET['date_from'] ?? null;
$dateTo = $_GET['date_to'] ?? null;
$search = $_GET['search'] ?? null;
$logId = isset($_GET['log_id']) ? (int)$_GET['log_id'] : null;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

// Ограничения
if ($limit > 1000) $limit = 1000;
if ($limit < 1) $limit = 100;
if ($offset < 0) $offset = 0;

// Построение запроса
$where = [];
$params = [];
$types = '';

// Фильтр по типу блока
if ($blockType !== null && in_array($blockType, ['qr', 'manual', 'fbs'], true)) {
    $where[] = "block_type = ?";
    $params[] = $blockType;
    $types .= 's';
}

// Фильтр по типу события
if ($eventType !== null && in_array($eventType, ['success', 'error', 'warning', 'info'], true)) {
    $where[] = "event_type = ?";
    $params[] = $eventType;
    $types .= 's';
}

// Фильтр по пользователю
if ($userId !== null && $userId > 0) {
    $where[] = "user_id = ?";
    $params[] = $userId;
    $types .= 'i';
}

// Фильтр по заказу
if ($orderId !== null && $orderId > 0) {
    $where[] = "order_id = ?";
    $params[] = $orderId;
    $types .= 'i';
}

// Фильтр по отправлению
if ($shipmentId !== null && $shipmentId > 0) {
    $where[] = "shipment_id = ?";
    $params[] = $shipmentId;
    $types .= 'i';
}

// Фильтр по ID лога (для прямого поиска)
if ($logId !== null && $logId > 0) {
    $where[] = "id = ?";
    $params[] = $logId;
    $types .= 'i';
}

// Фильтр по филиалу
if ($branchCode !== null && $branchCode !== '') {
    $where[] = "branch_code = ?";
    $params[] = $branchCode;
    $types .= 's';
}

// Фильтр по дате от
if ($dateFrom !== null && $dateFrom !== '') {
    $where[] = "created_at >= ?";
    $params[] = $dateFrom . ' 00:00:00';
    $types .= 's';
}

// Фильтр по дате до
if ($dateTo !== null && $dateTo !== '') {
    $where[] = "created_at <= ?";
    $params[] = $dateTo . ' 23:59:59';
    $types .= 's';
}

// Поиск по тексту
if ($search !== null && $search !== '') {
    $where[] = "(message LIKE ? OR request_data LIKE ? OR response_data LIKE ?)";
    $searchTerm = '%' . $search . '%';
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= 'sss';
}

$whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Сохраняем оригинальные params и types для статистики (до добавления limit/offset)
$originalParams = $params;
$originalTypes = $types;

// Получение общего количества
$countSql = "SELECT COUNT(*) as total FROM receiver_logs $whereClause";
$countStmt = $conn->prepare($countSql);
if ($countStmt && !empty($params)) {
    $countStmt->bind_param($types, ...$params);
    $countStmt->execute();
    $countResult = $countStmt->get_result();
    $total = $countResult->fetch_assoc()['total'] ?? 0;
    $countStmt->close();
} else {
    if ($countStmt) $countStmt->close();
    $countResult = $conn->query($countSql);
    $total = $countResult->fetch_assoc()['total'] ?? 0;
}

// Получение логов
$sql = "SELECT 
    id, block_type, event_type, message, user_id, ip_address, user_agent,
    request_uri, request_method, request_data, response_data, error_stack,
    order_id, shipment_id, branch_code, duration_ms, browser_info, created_at
FROM receiver_logs 
$whereClause
ORDER BY created_at DESC 
LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

// Добавляем limit и offset к параметрам
$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

$stmt->bind_param($types, ...$params);

$stmt->execute();
$result = $stmt->get_result();

$logs = [];
while ($row = $result->fetch_assoc()) {
    // Парсим JSON поля
    $row['request_data'] = $row['request_data'] ? json_decode($row['request_data'], true) : null;
    $row['response_data'] = $row['response_data'] ? json_decode($row['response_data'], true) : null;
    $row['browser_info'] = $row['browser_info'] ? json_decode($row['browser_info'], true) : null;
    
    $logs[] = $row;
}

$stmt->close();

// Получение статистики
$statsSql = "SELECT 
    block_type,
    event_type,
    COUNT(*) as count
FROM receiver_logs
$whereClause
GROUP BY block_type, event_type";

$statsStmt = $conn->prepare($statsSql);
$stats = [];

if ($statsStmt) {
    // Используем оригинальные params и types (без limit/offset)
    if (!empty($originalParams)) {
        $statsStmt->bind_param($originalTypes, ...$originalParams);
    }
    $statsStmt->execute();
    $statsResult = $statsStmt->get_result();
    while ($statRow = $statsResult->fetch_assoc()) {
        $stats[] = $statRow;
    }
    $statsStmt->close();
} else {
    $statsResult = $conn->query($statsSql);
    while ($statRow = $statsResult->fetch_assoc()) {
        $stats[] = $statRow;
    }
}

echo json_encode([
    'success' => true,
    'logs' => $logs,
    'total' => (int)$total,
    'limit' => $limit,
    'offset' => $offset,
    'stats' => $stats
], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
