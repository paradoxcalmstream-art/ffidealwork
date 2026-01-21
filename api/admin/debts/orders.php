<?php
// ПЕРВЫМ делом подключаем error_handler, чтобы перехватывать все ошибки
require_once __DIR__ . '/../../../error_handler.php';

// СРАЗУ устанавливаем заголовок JSON, чтобы даже при ошибках вернуть JSON
header('Content-Type: application/json; charset=utf-8');

try {
    // Теперь подключаем остальные файлы
    require_once __DIR__ . '/../../../session_init.php';
    require_once __DIR__ . '/../../../auth_helper.php';
    requireRole(['admin', 'manager', 'accountant']);
    require_once __DIR__ . '/../../../db_connection.php';

    // Проверяем, что соединение установлено
    if (!isset($conn) || !($conn instanceof mysqli)) {
        throw new RuntimeException('Ошибка подключения к базе данных');
    }

    $clientId = $_GET['client_id'] ?? '';
    $clientType = $_GET['client_type'] ?? '';

    if (empty($clientId) || empty($clientType)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Не указаны client_id и client_type'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!in_array($clientType, ['user', 'sender'], true)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Недопустимый client_type'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($clientType === 'user') {
        // Обычные заявки - по user_id
        $userId = (int)$clientId;
        if ($userId <= 0) {
            throw new RuntimeException('Некорректный user_id');
        }
        
        $sql = "
            SELECT 
                o.order_id,
                o.order_date,
                COALESCE(s.submission_date, o.order_date) AS submission_date,
                COALESCE(d.payment, s.payment, 0) AS payment,
                COALESCE(d.payment_type, s.payment_type) AS payment_type,
                s.city,
                s.warehouses
            FROM orders o
            INNER JOIN shipments s ON s.order_id = o.order_id
            LEFT JOIN order_reception_details d ON o.order_id = d.order_id
            WHERE o.user_id = ?
              AND (s.payment_type = 'debt' OR s.payment_type = 'Долг')
              AND o.is_deleted = 0
            ORDER BY COALESCE(s.submission_date, o.order_date) DESC
        ";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Ошибка подготовки запроса: ' . $conn->error);
        }
        $stmt->bind_param('i', $userId);
    } else {
        // Ручная приёмка - по sender
        $sender = trim($clientId);
        if (empty($sender)) {
            throw new RuntimeException('Некорректный sender');
        }
        
        $sql = "
            SELECT 
                o.order_id,
                o.order_date,
                COALESCE(s.submission_date, o.order_date) AS submission_date,
                COALESCE(d.payment, s.payment, 0) AS payment,
                COALESCE(d.payment_type, s.payment_type) AS payment_type,
                s.city,
                s.warehouses
            FROM shipments s
            INNER JOIN orders o ON s.order_id = o.order_id
            LEFT JOIN order_reception_details d ON o.order_id = d.order_id
            WHERE TRIM(s.sender) = ?
              AND (s.payment_type = 'debt' OR s.payment_type = 'Долг')
              AND (o.user_id IS NULL OR o.user_id = 3)
              AND o.is_deleted = 0
            ORDER BY COALESCE(s.submission_date, o.order_date) DESC
        ";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Ошибка подготовки запроса: ' . $conn->error);
        }
        $stmt->bind_param('s', $sender);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    $orders = [];
    while ($row = $result->fetch_assoc()) {
        $orders[] = [
            'order_id' => (int)$row['order_id'],
            'order_date' => $row['order_date'],
            'submission_date' => $row['submission_date'],
            'payment' => (float)$row['payment'],
            'payment_type' => $row['payment_type'],
            'city' => $row['city'],
            'warehouses' => $row['warehouses']
        ];
    }

    $stmt->close();

    echo json_encode([
        'success' => true,
        'orders' => $orders
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    // Убеждаемся, что заголовок установлен
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
    }
    
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка сервера: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
} finally {
    // Закрываем соединение только если оно было установлено
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}
