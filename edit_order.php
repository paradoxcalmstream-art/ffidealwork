<?php
require_once 'auth_helper.php';
requireRole(['admin','manager']);

require_once 'db_connection.php';
header('Content-Type: application/json; charset=utf-8');

$data    = json_decode(file_get_contents('php://input'), true);
$orderId = $data['order_id'] ?? 0;
$comment = trim($data['comment'] ?? '');
$boxes   = isset($data['boxes']) ? intval($data['boxes']) : null;

$role = $_SESSION['role'];


if (!$orderId || ($comment === '' && $boxes === null)) {
    echo json_encode(["success" => false, "message" => "Неверные данные"]);
    exit;
}

// Обновляем комментарий
if ($comment !== '') {
    $stmt = $conn->prepare("UPDATE orders SET comment = ? WHERE order_id = ?");
    if (!$stmt) {
        echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
        exit;
    }
    $stmt->bind_param("si", $comment, $orderId);
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $stmt->close();
            $stmt = $conn->prepare("UPDATE orders SET comment = ? WHERE order_id = ?");
            if (!$stmt) {
                echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
                exit;
            }
            $stmt->bind_param("si", $comment, $orderId);
        }
        $executeSuccess = $stmt->execute();
        if ($executeSuccess) break;
        if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
        $stmt->close();
        echo json_encode(["success" => false, "message" => "Ошибка выполнения запроса: " . $stmt->error]);
        exit;
    }
    $stmt->close();

    $histText = "Комментарий обновлён пользователем ($role)";
    $hist = $conn->prepare("INSERT INTO order_history (order_id, status_change, changed_by) VALUES (?, ?, ?)");
    if (!$hist) {
        echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
        exit;
    }
    $hist->bind_param("iss", $orderId, $histText, $role);
    // Обработка ошибки 1615
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $hist->close();
            $hist = $conn->prepare("INSERT INTO order_history (order_id, status_change, changed_by) VALUES (?, ?, ?)");
            if (!$hist) {
                echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
                exit;
            }
            $hist->bind_param("iss", $orderId, $histText, $role);
        }
        $executeSuccess = $hist->execute();
        if ($executeSuccess) break;
        if ($hist->errno == 1615 && $attempt < $maxAttempts - 1) continue;
        $hist->close();
        echo json_encode(["success" => false, "message" => "Ошибка выполнения запроса: " . $hist->error]);
        exit;
    }
    $hist->close();
}

// Обновляем количество коробок
if ($boxes !== null) {
    $stmt2 = $conn->prepare("UPDATE order_reception_details SET boxes = ? WHERE order_id = ?");
    if (!$stmt2) {
        echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
        exit;
    }
    $stmt2->bind_param("ii", $boxes, $orderId);
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $stmt2->close();
            $stmt2 = $conn->prepare("UPDATE order_reception_details SET boxes = ? WHERE order_id = ?");
            if (!$stmt2) {
                echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
                exit;
            }
            $stmt2->bind_param("ii", $boxes, $orderId);
        }
        $executeSuccess = $stmt2->execute();
        if ($executeSuccess) break;
        if ($stmt2->errno == 1615 && $attempt < $maxAttempts - 1) continue;
        $stmt2->close();
        echo json_encode(["success" => false, "message" => "Ошибка выполнения запроса: " . $stmt2->error]);
        exit;
    }
    $stmt2->close();

    $histText2 = "Обновлено количество коробок: $boxes ($role)";
    $hist2 = $conn->prepare("INSERT INTO order_history (order_id, status_change, changed_by) VALUES (?, ?, ?)");
    if (!$hist2) {
        echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
        exit;
    }
    $hist2->bind_param("iss", $orderId, $histText2, $role);
    // Обработка ошибки 1615
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $hist2->close();
            $hist2 = $conn->prepare("INSERT INTO order_history (order_id, status_change, changed_by) VALUES (?, ?, ?)");
            if (!$hist2) {
                echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
                exit;
            }
            $hist2->bind_param("iss", $orderId, $histText2, $role);
        }
        $executeSuccess = $hist2->execute();
        if ($executeSuccess) break;
        if ($hist2->errno == 1615 && $attempt < $maxAttempts - 1) continue;
        $hist2->close();
        echo json_encode(["success" => false, "message" => "Ошибка выполнения запроса: " . $hist2->error]);
        exit;
    }
    $hist2->close();
}

echo json_encode([
    "success" => true,
    "message" => "Изменения сохранены"
]);

$conn->close();
?>
