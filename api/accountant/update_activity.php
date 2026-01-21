<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

try {
    session_start();
    requireRole(['accountant', 'admin', 'manager', 'client', 'deliverer']);
    header('Content-Type: application/json; charset=utf-8');

    $userId = $_SESSION['user_id'] ?? null;
    $sessionId = session_id();

    if (!$userId || !$sessionId) {
        echo json_encode(['success' => false, 'message' => 'Не авторизован']);
        exit;
    }

    require_once __DIR__ . '/../../db_connection.php';

    // Проверяем наличие таблицы
    $tableCheck = $conn->query("SHOW TABLES LIKE 'user_sessions'");
    $hasTable = $tableCheck instanceof mysqli_result && $tableCheck->num_rows > 0;
    if ($tableCheck instanceof mysqli_result) {
        $tableCheck->free();
    }

    if (!$hasTable) {
        // Если таблицы нет, просто возвращаем успех
        echo json_encode(['success' => true, 'message' => 'Table not available']);
        $conn->close();
        exit;
    }

    // Определяем тип user_id динамически для совместимости
    $userIdType = 'i'; // По умолчанию integer
    $typeCheck = $conn->query("
        SELECT COLUMN_TYPE 
        FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_SCHEMA = DATABASE() 
          AND TABLE_NAME = 'usersff' 
          AND COLUMN_NAME = 'id' 
        LIMIT 1
    ");
    if ($typeCheck instanceof mysqli_result && $typeCheck->num_rows > 0) {
        $typeRow = $typeCheck->fetch_assoc();
        $columnType = strtoupper($typeRow['COLUMN_TYPE'] ?? '');
        // Если BIGINT, используем 's' (string), иначе 'i' (integer)
        if (strpos($columnType, 'BIGINT') !== false) {
            $userIdType = 's';
        }
        $typeCheck->free();
    }

    $pageUrl = $_POST['page_url'] ?? $_GET['page_url'] ?? null;
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;

    // Обновляем или создаем запись о сессии
    $stmt = $conn->prepare('
        INSERT INTO user_sessions (user_id, session_id, ip_address, user_agent, page_url, last_activity)
        VALUES (?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
            last_activity = NOW(),
            page_url = COALESCE(?, page_url),
            ip_address = COALESCE(?, ip_address),
            user_agent = COALESCE(?, user_agent)
    ');

    if (!$stmt) {
        throw new RuntimeException('Failed to prepare statement: ' . $conn->error);
    }

    $bindTypes = $userIdType . 'sssssss'; // user_id + 7 строковых параметров
    $stmt->bind_param($bindTypes, 
        $userId, 
        $sessionId, 
        $ipAddress, 
        $userAgent, 
        $pageUrl,
        $pageUrl,
        $ipAddress,
        $userAgent
    );

    // Обработка ошибки 1615: Prepared statement needs to be re-prepared
    if (!$stmt->execute()) {
        if ($stmt->errno == 1615) {
            $stmt->close();
            $stmt = $conn->prepare('
                INSERT INTO user_sessions (user_id, session_id, ip_address, user_agent, page_url, last_activity)
                VALUES (?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    last_activity = NOW(),
                    page_url = COALESCE(?, page_url),
                    ip_address = COALESCE(?, ip_address),
                    user_agent = COALESCE(?, user_agent)
            ');
            if ($stmt) {
                $stmt->bind_param($bindTypes, 
                    $userId, 
                    $sessionId, 
                    $ipAddress, 
                    $userAgent, 
                    $pageUrl,
                    $pageUrl,
                    $ipAddress,
                    $userAgent
                );
                if (!$stmt->execute()) {
                    error_log('update_activity.php: Failed to execute after reprepare: ' . $stmt->error);
                }
            } else {
                error_log('update_activity.php: Failed to reprepare statement: ' . $conn->error);
            }
        } else {
            error_log('update_activity.php: Failed to execute statement: ' . $stmt->error);
        }
    }
    if ($stmt) {
        $stmt->close();
    }

    // Удаляем старые записи (старше 30 минут неактивности) с обработкой ошибки 1615
    $cleanupStmt = $conn->prepare('DELETE FROM user_sessions WHERE last_activity < DATE_SUB(NOW(), INTERVAL 30 MINUTE)');
    if ($cleanupStmt) {
        if (!$cleanupStmt->execute()) {
            if ($cleanupStmt->errno == 1615) {
                $cleanupStmt->close();
                $cleanupStmt = $conn->prepare('DELETE FROM user_sessions WHERE last_activity < DATE_SUB(NOW(), INTERVAL 30 MINUTE)');
                if ($cleanupStmt) {
                    if (!$cleanupStmt->execute()) {
                        error_log('update_activity.php: Failed to execute cleanup after reprepare: ' . $cleanupStmt->error);
                    }
                } else {
                    error_log('update_activity.php: Failed to reprepare cleanup statement: ' . $conn->error);
                }
            } else {
                error_log('update_activity.php: Failed to execute cleanup statement: ' . $cleanupStmt->error);
            }
        }
        if ($cleanupStmt) {
            $cleanupStmt->close();
        }
    }

    echo json_encode([
        'success' => true,
        'updated_at' => (new DateTimeImmutable())->format(DATE_ATOM),
    ], JSON_UNESCAPED_UNICODE);

    $conn->close();
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal Server Error']);
    exit;
}
?>
