<?php
require_once __DIR__ . '/session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/db_connection.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Пользователь не авторизован']);
    exit;
}

$orderId = intval($_POST['order_id'] ?? 0);
$qrCode  = isset($_POST['qr_code']) ? trim((string)$_POST['qr_code']) : '';
$paidRaw = $_POST['paid'] ?? null;

if ($orderId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Некорректный order_id']);
    exit;
}

$paid = null;
if ($paidRaw !== null) {
    $paid = in_array(strtolower((string)$paidRaw), ['1', 'true', 'yes', 'paid', 'on'], true) ? 1 : 0;
}

if ($paid === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Не передан статус оплаты']);
    exit;
}

try {
    if ($qrCode !== '') {
        $stmt = $conn->prepare(
            "SELECT id FROM order_reception_confirmations WHERE order_id = ? AND qr_code = ? LIMIT 1"
        );
        if (!$stmt) {
            throw new RuntimeException('Ошибка подготовки запроса');
        }
        $stmt->bind_param('is', $orderId, $qrCode);
    } else {
        $stmt = $conn->prepare(
            "SELECT id FROM order_reception_confirmations WHERE order_id = ? LIMIT 1"
        );
        if (!$stmt) {
            throw new RuntimeException('Ошибка подготовки запроса');
        }
        $stmt->bind_param('i', $orderId);
    }

    $stmt->execute();
    $stmt->bind_result($confirmationId);
    $stmt->fetch();
    $stmt->close();

    if (!$confirmationId) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Подтверждение по заказу не найдено']);
        exit;
    }

    $updateStmt = $conn->prepare("UPDATE order_reception_confirmations SET payment_confirmed = ? WHERE id = ?");
    if (!$updateStmt) {
        throw new RuntimeException('Ошибка подготовки запроса');
    }

    $updateStmt->bind_param('ii', $paid, $confirmationId);
    $updateStmt->execute();
    $updateStmt->close();

    echo json_encode([
        'success' => true,
        'status'  => $paid ? 'paid' : 'unpaid'
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка сервера: ' . $e->getMessage()]);
}

$conn->close();
