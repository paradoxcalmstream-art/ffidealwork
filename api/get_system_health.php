<?php
/**
 * API Endpoint: System Health Monitor (Soft Error Mode)
 */

// 1. Настройки безопасности вывода
ini_set('display_errors', 0); // Прячем системные ошибки от браузера
ini_set('log_errors', 1);     // Пишем их в лог сервера
error_reporting(E_ALL);

// 2. Включаем буфер, чтобы перехватить любой случайный вывод
ob_start();

header('Content-Type: application/json; charset=utf-8');

// Заготовка ответа
$response = [
    'success' => false,
    'message' => 'Неизвестная ошибка инициализации'
];

try {
    // 3. Подключение ядра (внутри try, чтобы ловить ошибки include/require)
    $root = __DIR__ . '/..';
    
    if (!file_exists($root . '/db_connection.php')) {
        throw new Exception('Файл db_connection.php не найден');
    }

    // Подключаем файлы по очереди
    // Используем suppress (@) для session_start внутри init, если сессия уже активна
    require_once $root . '/error_handler.php';
    require_once $root . '/session_init.php';
    require_once $root . '/db_connection.php';

    // Запускаем сессию перед проверкой прав
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    // Проверка соединения с БД
    if (!isset($conn) || !($conn instanceof mysqli)) {
        throw new Exception('Переменная $conn не инициализирована или не является MySQLi');
    }

    if ($conn->connect_error) {
        throw new Exception('Ошибка БД: ' . $conn->connect_error);
    }

    // --- НАЧАЛО ЗАМЕНЫ ---
    // Проверка прав с отладкой
    $role = $_SESSION['role'] ?? 'НЕТ РОЛИ';
    $sessId = session_id() ?: 'НЕТ ID';
    $cookie = $_COOKIE['PHPSESSID'] ?? 'НЕТ КУКИ';
    
    // Разрешаем и 'admin', и 'Admin' (на всякий случай)
    if (strcasecmp($role, 'admin') !== 0) {
        throw new Exception("Доступ запрещен. Сервер видит роль: '$role'. SessionID: $sessId. Cookie: $cookie");
    }
    // --- КОНЕЦ ЗАМЕНЫ ---

    // --- Функция проверки таблиц ---
    function dbEntityExists(mysqli $conn, string $name, string $type = 'BASE TABLE'): bool {
        $sql = $type === 'VIEW' 
            ? "SELECT 1 FROM INFORMATION_SCHEMA.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
            : "SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND TABLE_TYPE = ?";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) return false;
        
        if ($type === 'VIEW') $stmt->bind_param('s', $name);
        else $stmt->bind_param('ss', $name, $type);
        
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = $res && $res->num_rows > 0;
        $stmt->close();
        return $exists;
    }

    // --- Сбор данных ---
    $data = [
        'unread_errors' => ['count' => 0, 'last_error_at' => null],
        'notifications_by_direction' => [],
        'background_tasks' => []
    ];
    $metaErrors = [];

    // 1. Ошибки (System Logs)
    if (dbEntityExists($conn, 'system_logs')) {
        $stmt = $conn->prepare("SELECT COUNT(*) as cnt, MAX(created_at) as last_at FROM system_logs WHERE type='error' AND is_read=0");
        if ($stmt && $stmt->execute()) {
            $row = $stmt->get_result()->fetch_assoc();
            $data['unread_errors'] = [
                'count' => (int)($row['cnt'] ?? 0),
                'last_error_at' => $row['last_at']
            ];
            $stmt->close();
        }
    }

    // 2. Уведомления
    if (dbEntityExists($conn, 'vw_notification_unread_by_direction', 'VIEW')) {
        $res = $conn->query("SELECT direction_code, unread_count, last_notification_at FROM vw_notification_unread_by_direction LIMIT 10");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $data['notifications_by_direction'][] = [
                    'direction' => $row['direction_code'],
                    'unread' => (int)$row['unread_count'],
                    'last_notification_at' => $row['last_notification_at']
                ];
            }
        }
    } elseif (dbEntityExists($conn, 'notifications') && dbEntityExists($conn, 'user_notifications')) {
        $sql = "SELECT COALESCE(nd.direction_code, 'general') as d_code, COUNT(*) as cnt, MAX(n.created_at) as last_at 
                FROM notifications n
                JOIN user_notifications un ON n.id = un.notification_id
                LEFT JOIN notification_directions nd ON n.id = nd.notification_id
                WHERE un.read_at IS NULL GROUP BY d_code LIMIT 10";
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $data['notifications_by_direction'][] = [
                    'direction' => $row['d_code'],
                    'unread' => (int)$row['cnt'],
                    'last_notification_at' => $row['last_at']
                ];
            }
        }
    }

    // 3. Фоновые задачи
    if (dbEntityExists($conn, 'background_task_statuses')) {
        $res = $conn->query("SELECT task_code, task_name, last_status, last_run_finished_at, last_error FROM background_task_statuses");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $data['background_tasks'][] = $row;
            }
        }
    }

    $response = [
        'success' => true,
        'collected_at' => date('c'),
        'auto_refresh_interval_ms' => 60000,
        'data' => $data,
        'meta' => ['errors' => $metaErrors]
    ];

} catch (Throwable $e) {
    // ВАЖНО: Отдаем 200 OK, чтобы JS прочитал текст ошибки
    http_response_code(200);
    $response = [
        'success' => false,
        'message' => 'Ошибка сервера: ' . $e->getMessage()
    ];
}

// 4. Очищаем буфер и отдаем чистый JSON
ob_clean();
echo json_encode($response, JSON_UNESCAPED_UNICODE);
exit;
?>