<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../db_connection.php';

header('Content-Type: application/json; charset=utf-8');

try {
    requireRole(['admin', 'manager']);

    $metrics = [];

    // 1. Отправления
    $sql = "SELECT COUNT(*) as count FROM shipments WHERE date_of_delivery >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        $metrics['shipments'] = [
            'label' => 'Отправлений (30 дней)',
            'value' => (int)$row['count']
        ];
        $result->free();
    }

    // 2. Активные заказы
    $sql = "SELECT COUNT(DISTINCT order_id) as count FROM orders WHERE status NOT IN ('Доставлен', 'Завершен', 'Отменен')";
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        $metrics['active_orders'] = [
            'label' => 'Активные заказы',
            'value' => (int)$row['count']
        ];
        $result->free();
    }

    // 3. Выручка (30 дней)
    $sql = "SELECT COALESCE(SUM(payment), 0) as total FROM shipments WHERE date_of_delivery >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        $metrics['revenue'] = [
            'label' => 'Выручка (30 дней)',
            'value' => number_format((float)$row['total'], 2, '.', ''),
            'currency' => '₽'
        ];
        $result->free();
    }

    // 4. Всего клиентов
    $sql = "SELECT COUNT(*) as count FROM usersff";
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        $metrics['total_clients'] = [
            'label' => 'Всего клиентов',
            'value' => (int)$row['count']
        ];
        $result->free();
    }

    // 5. Заявки сегодня
    $sql = "SELECT COUNT(*) as count FROM pickups WHERE DATE(requested_at) = CURDATE()";
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        $metrics['requests_today'] = [
            'label' => 'Заявки сегодня',
            'value' => (int)$row['count']
        ];
        $result->free();
    }

    // 6. Средний чек
    $sql = "SELECT COALESCE(AVG(payment), 0) as avg FROM shipments WHERE payment > 0 AND date_of_delivery >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        $metrics['average_check'] = [
            'label' => 'Средний чек (30 дней)',
            'value' => number_format((float)$row['avg'], 2, '.', ''),
            'currency' => '₽'
        ];
        $result->free();
    }

    $conn->close();

    echo json_encode([
        'success' => true,
        'metrics' => $metrics,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log('Dashboard metrics error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка получения метрик: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
