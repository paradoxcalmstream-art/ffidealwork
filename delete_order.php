<?php
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connection.php';

$data = json_decode(file_get_contents("php://input"), true);
$orderId = $data['order_id'] ?? 0;
$role    = $_SESSION['role'] ?? 'client';
$userId  = $_SESSION['user_id'] ?? 0;

if (!$orderId) {
    echo json_encode(["success" => false, "message" => "Некорректный ID заказа"]);
    exit;
}

// Проверяем, существует ли заказ и его статус
$stmt = $conn->prepare("SELECT user_id, status FROM orders WHERE order_id = ?");
if (!$stmt) {
    echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
    exit;
}
$stmt->bind_param("i", $orderId);
// Обработка ошибки 1615
$maxAttempts = 3;
$executeSuccess = false;
for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
    if ($attempt > 0) {
        $stmt->close();
        $stmt = $conn->prepare("SELECT user_id, status FROM orders WHERE order_id = ?");
        if (!$stmt) {
            echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
            exit;
        }
        $stmt->bind_param("i", $orderId);
    }
    $executeSuccess = $stmt->execute();
    if ($executeSuccess) break;
    
    $errorCode = $stmt->errno;
    $errorMsg = $stmt->error;
    
    if ($errorCode == 1615) {
        if ($attempt < $maxAttempts - 1) {
            error_log("delete_order.php: ERROR 1615 на попытке " . ($attempt + 1) . " для SELECT заказа, повторяем...");
            continue;
        } else {
            // Последняя попытка тоже 1615 - критическая ошибка
            error_log("delete_order.php: ERROR 1615 на последней попытке для SELECT заказа order_id=$orderId, user_id=$userId, role=$role");
            $stmt->close();
            echo json_encode(["success" => false, "message" => "Ошибка базы данных. Попробуйте позже."]);
            exit;
        }
    }
    
    // Другая ошибка
    error_log("delete_order.php: Ошибка выполнения SELECT заказа: errno=$errorCode, error=$errorMsg, order_id=$orderId");
    $stmt->close();
    echo json_encode(["success" => false, "message" => "Ошибка выполнения запроса: " . $errorMsg]);
    exit;
}
$result = $stmt->get_result();
if ($result === false) {
    $stmt->close();
    echo json_encode(["success" => false, "message" => "Ошибка получения результата запроса"]);
    exit;
}
$order = $result->fetch_assoc();
$stmt->close();

if (!$order) {
    echo json_encode(["success" => false, "message" => "Заказ не найден"]);
    exit;
}

// Ограничения по ролям
if ($role === 'client') {
    if ($order['user_id'] != $userId) {
        echo json_encode(["success" => false, "message" => "Можно удалять только свои заказы"]);
        exit;
    }
    if (trim($order['status']) !== 'Выгрузите товар') {
        echo json_encode(["success" => false, "message" => "Удаление возможно только до выгрузки"]);
        exit;
    }
}

// Начинаем транзакцию
if (!$conn->begin_transaction()) {
    echo json_encode(["success" => false, "message" => "Ошибка начала транзакции: " . $conn->error]);
    exit;
}

try {
    // Удаление из зависимых таблиц (полное удаление заказа - логирование не требуется)
    $tables = [
        'order_history',
        'order_items',
        'order_reception_details',
        'order_processing_details',
        'order_reception_confirmations',
        'order_reception_photos',
        'shipments'
    ];
    foreach ($tables as $t) {
        $del = $conn->prepare("DELETE FROM `$t` WHERE order_id = ?");
        if (!$del) {
            throw new Exception("Ошибка подготовки запроса удаления из $t: " . $conn->error);
        }
        $del->bind_param("i", $orderId);
        // Обработка ошибки 1615
        $delMaxAttempts = 3;
        $delExecuteSuccess = false;
        for ($delAttempt = 0; $delAttempt < $delMaxAttempts; $delAttempt++) {
            if ($delAttempt > 0) {
                $del->close();
                $del = $conn->prepare("DELETE FROM `$t` WHERE order_id = ?");
                if (!$del) {
                    throw new Exception("Ошибка подготовки запроса удаления из $t: " . $conn->error);
                }
                $del->bind_param("i", $orderId);
            }
            $delExecuteSuccess = $del->execute();
            if ($delExecuteSuccess) break;
            
            $delErrorCode = $del->errno;
            $delErrorMsg = $del->error;
            
            if ($delErrorCode == 1615) {
                if ($delAttempt < $delMaxAttempts - 1) {
                    error_log("delete_order.php: ERROR 1615 на попытке " . ($delAttempt + 1) . " для DELETE из $t, повторяем...");
                    continue;
                } else {
                    // Последняя попытка тоже 1615 - критическая ошибка
                    error_log("delete_order.php: ERROR 1615 на последней попытке для DELETE из $t order_id=$orderId");
                    throw new Exception("Ошибка базы данных при удалении из $t. Попробуйте позже.");
                }
            }
            
            throw new Exception("Ошибка выполнения запроса удаления из $t: " . $delErrorMsg);
        }
        $del->close();
    }

    // Удаление из основной таблицы
    $delOrder = $conn->prepare("DELETE FROM orders WHERE order_id = ?");
    if (!$delOrder) {
        throw new Exception("Ошибка подготовки запроса удаления заказа: " . $conn->error);
    }
    $delOrder->bind_param("i", $orderId);
    // Обработка ошибки 1615
    $delOrderMaxAttempts = 3;
    $delOrderExecuteSuccess = false;
    for ($delOrderAttempt = 0; $delOrderAttempt < $delOrderMaxAttempts; $delOrderAttempt++) {
        if ($delOrderAttempt > 0) {
            $delOrder->close();
            $delOrder = $conn->prepare("DELETE FROM orders WHERE order_id = ?");
            if (!$delOrder) {
                throw new Exception("Ошибка подготовки запроса удаления заказа: " . $conn->error);
            }
            $delOrder->bind_param("i", $orderId);
        }
        $delOrderExecuteSuccess = $delOrder->execute();
        if ($delOrderExecuteSuccess) break;
        
        $delOrderErrorCode = $delOrder->errno;
        $delOrderErrorMsg = $delOrder->error;
        
        if ($delOrderErrorCode == 1615) {
            if ($delOrderAttempt < $delOrderMaxAttempts - 1) {
                error_log("delete_order.php: ERROR 1615 на попытке " . ($delOrderAttempt + 1) . " для DELETE из orders, повторяем...");
                continue;
            } else {
                // Последняя попытка тоже 1615 - критическая ошибка
                error_log("delete_order.php: ERROR 1615 на последней попытке для DELETE из orders order_id=$orderId");
                throw new Exception("Ошибка базы данных при удалении заказа. Попробуйте позже.");
            }
        }
        
        throw new Exception("Ошибка выполнения запроса удаления заказа: " . $delOrderErrorMsg);
    }
    $success = $delOrder->affected_rows > 0;
    $delOrder->close();

    // Удаление из pickups
    if ($success) {
        $delPickup = $conn->prepare("DELETE FROM pickups WHERE order_id = ?");
        if (!$delPickup) {
            throw new Exception("Ошибка подготовки запроса удаления из pickups: " . $conn->error);
        }
        $delPickup->bind_param("i", $orderId);
        // Обработка ошибки 1615
        $delPickupMaxAttempts = 3;
        $delPickupExecuteSuccess = false;
        for ($delPickupAttempt = 0; $delPickupAttempt < $delPickupMaxAttempts; $delPickupAttempt++) {
            if ($delPickupAttempt > 0) {
                $delPickup->close();
                $delPickup = $conn->prepare("DELETE FROM pickups WHERE order_id = ?");
                if (!$delPickup) {
                    throw new Exception("Ошибка подготовки запроса удаления из pickups: " . $conn->error);
                }
                $delPickup->bind_param("i", $orderId);
            }
            $delPickupExecuteSuccess = $delPickup->execute();
            if ($delPickupExecuteSuccess) break;
            
            $delPickupErrorCode = $delPickup->errno;
            $delPickupErrorMsg = $delPickup->error;
            
            if ($delPickupErrorCode == 1615) {
                if ($delPickupAttempt < $delPickupMaxAttempts - 1) {
                    error_log("delete_order.php: ERROR 1615 на попытке " . ($delPickupAttempt + 1) . " для DELETE из pickups, повторяем...");
                    continue;
                } else {
                    // Последняя попытка тоже 1615 - критическая ошибка
                    error_log("delete_order.php: ERROR 1615 на последней попытке для DELETE из pickups order_id=$orderId");
                    throw new Exception("Ошибка базы данных при удалении из pickups. Попробуйте позже.");
                }
            }
            
            throw new Exception("Ошибка выполнения запроса удаления из pickups: " . $delPickupErrorMsg);
        }
        $success = $delPickupExecuteSuccess;
        $delPickup->close();
    }

    // Фиксируем транзакцию
    if ($success) {
        if (!$conn->commit()) {
            throw new Exception("Ошибка фиксации транзакции: " . $conn->error);
        }
        echo json_encode([
            "success" => true,
            "message" => "Заказ удалён"
        ]);
    } else {
        $conn->rollback();
        echo json_encode([
            "success" => false,
            "message" => "Ошибка удаления"
        ]);
    }
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        "success" => false,
        "message" => "Ошибка: " . $e->getMessage()
    ]);
}

$conn->close();
?>