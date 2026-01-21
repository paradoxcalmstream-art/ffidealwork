<?php
// Включаем буферизацию вывода для предотвращения проблем
ob_start();

// В самом начале - ОТКЛЮЧАЕМ вывод ошибок ДАЖЕ ДО error_handler
ini_set('display_errors', 0);
ini_set('html_errors', 0);

try {
    // ПЕРВЫМ делом подключаем error_handler, чтобы перехватывать все ошибки
    require_once __DIR__ . '/../../../error_handler.php';

    // СРАЗУ устанавливаем заголовок JSON, чтобы даже при ошибках вернуть JSON
    header('Content-Type: application/json; charset=utf-8');

    // Теперь подключаем остальные файлы
    require_once __DIR__ . '/../../../session_init.php';
    require_once __DIR__ . '/../../../auth_helper.php';
    requireRole(['admin', 'manager', 'accountant']);
    require_once __DIR__ . '/../../../db_connection.php';

    // Проверяем, что соединение установлено
    if (!isset($conn) || !($conn instanceof mysqli)) {
        throw new RuntimeException('Ошибка подключения к базе данных');
    }

    if (!function_exists('bindParams')) {
        function bindParams(mysqli_stmt $stmt, string $types, array $params): void
        {
            if ($types === '' || empty($params)) {
                return;
            }

            $refs = [];
            foreach ($params as $i => $value) {
                $refs[$i] = &$params[$i];
            }

            $stmt->bind_param($types, ...$refs);
        }
    }
    // UNION запрос для двух типов клиентов: обычные заявки и ручная приёмка
    
    // 1. Клиенты с user_id (обычные заявки)
    $sqlUsers = '
        SELECT 
            CAST(o.user_id AS CHAR) AS client_id,
            "user" AS client_type,
            COALESCE(NULLIF(TRIM(u.company_name), ""), NULLIF(TRIM(CONCAT(COALESCE(u.first_name, ""), " ", COALESCE(u.last_name, ""))), ""), "Клиент") AS client_name,
            u.phone AS client_phone,
            COALESCE(NULLIF(TRIM(u.company_name), ""), NULLIF(TRIM(CONCAT(COALESCE(u.first_name, ""), " ", COALESCE(u.last_name, ""))), ""), "Клиент") AS display_name,
            SUM(COALESCE(d.payment, s.payment, 0)) AS total_debt,
            COUNT(DISTINCT o.order_id) AS orders_count
        FROM orders o
        INNER JOIN shipments s ON s.order_id = o.order_id
        LEFT JOIN usersff u ON o.user_id = u.id
        LEFT JOIN order_reception_details d ON o.order_id = d.order_id
        WHERE (s.payment_type = "debt" OR s.payment_type = "Долг")
          AND o.user_id IS NOT NULL
          AND o.user_id != 3
          AND o.is_deleted = 0
        GROUP BY o.user_id, u.company_name, u.first_name, u.last_name, u.phone
        HAVING total_debt > 0
    ';

    // 2. Клиенты из ручной приёмки (по sender)
    $sqlSenders = '
        SELECT 
            TRIM(s.sender) AS client_id,
            "sender" AS client_type,
            TRIM(s.sender) AS client_name,
            NULL AS client_phone,
            TRIM(s.sender) AS display_name,
            SUM(COALESCE(d.payment, s.payment, 0)) AS total_debt,
            COUNT(DISTINCT o.order_id) AS orders_count
        FROM shipments s
        INNER JOIN orders o ON s.order_id = o.order_id
        LEFT JOIN order_reception_details d ON o.order_id = d.order_id
        WHERE (s.payment_type = "debt" OR s.payment_type = "Долг")
          AND (o.user_id IS NULL OR o.user_id = 3)
          AND o.is_deleted = 0
          AND TRIM(s.sender) != ""
        GROUP BY TRIM(s.sender)
        HAVING total_debt > 0
    ';

    // Объединяем и сортируем
    $sql = "($sqlUsers) UNION ALL ($sqlSenders) ORDER BY total_debt DESC";
    
    $result = $conn->query($sql);
    
    if (!$result) {
        $error = 'Ошибка выполнения запроса: ' . $conn->error;
        throw new RuntimeException($error);
    }

    $clients = [];
    while ($row = $result->fetch_assoc()) {
        // Нормализуем строковые данные для безопасного JSON
        $clients[] = [
            'client_id' => (string)($row['client_id'] ?? ''),
            'client_type' => (string)($row['client_type'] ?? ''),
            'client_name' => (string)($row['client_name'] ?? ''),
            'client_phone' => $row['client_phone'] !== null ? (string)$row['client_phone'] : null,
            'display_name' => (string)($row['display_name'] ?? ''),
            'total_debt' => (float)$row['total_debt'],
            'orders_count' => (int)$row['orders_count']
        ];
    }

    $jsonResponse = json_encode([
        'success' => true,
        'clients' => $clients
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    
    // Убеждаемся, что JSON валидный и не пустой
    if ($jsonResponse === false) {
        throw new RuntimeException('Ошибка кодирования JSON: ' . json_last_error_msg());
    }
    
    // Проверяем валидность JSON через декодирование
    $testDecode = json_decode($jsonResponse, true);
    if ($testDecode === null && json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('Сгенерированный JSON невалиден: ' . json_last_error_msg());
    }
    
    // Очищаем все уровни буфера от случайного вывода перед отправкой JSON
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    echo $jsonResponse;
    exit; // Явно завершаем выполнение после вывода JSON

} catch (Throwable $e) {
    // Очищаем буфер от любого случайного вывода
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    // Убеждаемся, что заголовок установлен
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
    }
    
    $jsonResponse = json_encode([
        'success' => false,
        'message' => 'Ошибка сервера: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    
    // Убеждаемся, что JSON валидный
    if ($jsonResponse === false) {
        $jsonResponse = '{"success":false,"message":"Ошибка сервера"}';
    }
    
    echo $jsonResponse;
} finally {
    // Закрываем соединение только если оно было установлено
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}
// Убираем закрывающий тег ?> - он может добавить лишний вывод и привести к "Unexpected end of JSON input"
