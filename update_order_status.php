<?php
require_once 'auth_helper.php';
requireRole(['admin','manager']);

require_once 'db_connection.php';
require_once 'notify_user.php';
require_once 'lib/activity_logger.php';
header('Content-Type: application/json; charset=utf-8');

$data      = json_decode(file_get_contents('php://input'), true);
$orderId   = intval($data['order_id'] ?? 0);
$newStatus = trim($data['status'] ?? '');

$role = $_SESSION['role'];

if (!$orderId || $newStatus === '') {
    echo json_encode(['success' => false, 'message' => 'Недостаточно данных']);
    exit;
}

$conn->begin_transaction();
try {
    // Получим старый статус
    $get = $conn->prepare("SELECT status, user_id FROM orders WHERE order_id = ?");
    if (!$get) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса: ' . $conn->error]);
        exit;
    }
    $get->bind_param("i", $orderId);
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $get->close();
            $get = $conn->prepare("SELECT status, user_id FROM orders WHERE order_id = ?");
            if (!$get) {
                $conn->rollback();
                echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса: ' . $conn->error]);
                exit;
            }
            $get->bind_param("i", $orderId);
        }
        $executeSuccess = $get->execute();
        if ($executeSuccess) {
            break;
        }
        if ($get->errno == 1615 && $attempt < $maxAttempts - 1) {
            continue;
        }
        // Другая ошибка или последняя попытка
        $get->close();
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Ошибка выполнения запроса: ' . $get->error]);
        exit;
    }
    $get->bind_result($oldStatus, $clientId);
    $get->fetch();
    $get->close();

    if (!$oldStatus) {
        echo json_encode(['success' => false, 'message' => 'Заказ не найден']);
        $conn->rollback();
        exit;
    }

    // Обновляем статус
    $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE order_id = ?");
    if (!$stmt) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса: ' . $conn->error]);
        exit;
    }
    $stmt->bind_param("si", $newStatus, $orderId);
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $stmt->close();
            $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE order_id = ?");
            if (!$stmt) {
                $conn->rollback();
                echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса: ' . $conn->error]);
                exit;
            }
            $stmt->bind_param("si", $newStatus, $orderId);
        }
        $executeSuccess = $stmt->execute();
        if ($executeSuccess) {
            break;
        }
        if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) {
            continue;
        }
        // Другая ошибка или последняя попытка
        $stmt->close();
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Ошибка выполнения запроса: ' . $stmt->error]);
        exit;
    }
    $stmt->close();

    // История
    $logText = "Статус изменён с \"$oldStatus\" на \"$newStatus\" ($role)";
    $log = $conn->prepare("INSERT INTO order_history (order_id, status_change, changed_by) VALUES (?, ?, ?)");
    if (!$log) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса: ' . $conn->error]);
        exit;
    }
    $log->bind_param("iss", $orderId, $logText, $role);
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $log->close();
            $log = $conn->prepare("INSERT INTO order_history (order_id, status_change, changed_by) VALUES (?, ?, ?)");
            if (!$log) {
                $conn->rollback();
                echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса: ' . $conn->error]);
                exit;
            }
            $log->bind_param("iss", $orderId, $logText, $role);
        }
        $executeSuccess = $log->execute();
        if ($executeSuccess) {
            break;
        }
        if ($log->errno == 1615 && $attempt < $maxAttempts - 1) {
            continue;
        }
        // Другая ошибка или последняя попытка
        $log->close();
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Ошибка выполнения запроса: ' . $log->error]);
        exit;
    }
    $log->close();

    // 🔔 Уведомление клиенту
    if ($clientId && $role !== 'client') {
        $notif = "🔄 Ваш заказ #$orderId обновлён: $newStatus";
        sendNotification($conn, $clientId, $notif);
    }

    $conn->commit();
    
    // Log activity
    $userId = $_SESSION['user_id'] ?? 0;
    if ($userId > 0) {
        $activityLogger = new ActivityLogger($conn);
        $activityLogger->logOrderStatusChange($userId, $orderId, $oldStatus, $newStatus);
    }
    
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
$conn->close();
