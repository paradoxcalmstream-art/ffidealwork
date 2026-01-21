<?php
require_once __DIR__ . '/session_init.php';
session_start();
require_once __DIR__ . '/db_connection.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Не авторизован']);
    exit;
}

$externalId = trim($_GET['external_id'] ?? '');
if ($externalId === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Не передан external_id']);
    exit;
}

$status = null;
$payUrl = null;
$stmt = $conn->prepare('SELECT status, pay_url FROM payments WHERE external_id = ? LIMIT 1');
if ($stmt) {
    $stmt->bind_param('s', $externalId);
    if ($stmt->execute()) {
        $stmt->bind_result($status, $payUrl);
        $stmt->fetch();
    }
    $stmt->close();
}

if ($status === null) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Платёж не найден']);
    exit;
}

echo json_encode([
    'success'     => true,
    'status'      => $status,
    'pay_url'     => $payUrl,
    'external_id' => $externalId,
]);
exit;
