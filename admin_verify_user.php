<?php
require_once 'error_handler.php';
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Доступ запрещён: требуется роль администратора.'
    ]);
    exit;
}

require_once 'db_connection.php';
require_once 'log_system_event.php';

$adminId = $_SESSION['user_id'] ?? 0;

$input = file_get_contents('php://input');
$data = json_decode($input, true);

// ЛОГИРОВАНИЕ: Входящие данные
error_log("admin_verify_user.php: START - AdminID=$adminId, Input: " . substr($input, 0, 200));

if (!is_array($data)) {
    $data = $_POST;
}

// Проверяем различные варианты ключей
$userId = 0;
if (isset($data['user_id'])) {
    $userId = (int) $data['user_id'];
} elseif (isset($data['userId'])) {
    $userId = (int) $data['userId'];
} elseif (isset($data['id'])) {
    $userId = (int) $data['id'];
}

if ($userId <= 0) {
    // Логируем только при ошибке для отладки
    $logMessage = 'admin_verify_user.php: Invalid user_id. Input: ' . substr($input, 0, 500) . ', Data: ' . print_r($data, true) . ', POST: ' . print_r($_POST, true);
    error_log($logMessage);
    log_system_event('error', 'Попытка подтверждения пользователя с невалидным user_id. AdminID=' . $adminId, $conn, [
        'category' => 'admin_verify_user',
        'severity' => 'high'
    ]);
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Необходимо указать корректного пользователя.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

error_log("admin_verify_user.php: Processing user_id=$userId");

$columnCheck = $conn->query("SHOW COLUMNS FROM usersff LIKE 'is_verified'");
if (!$columnCheck) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось проверить наличие колонки is_verified.'
    ]);
    $conn->close();
    exit;
}

if ($columnCheck->num_rows === 0) {
    $columnCheck->free();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Колонка is_verified не найдена в таблице пользователей.'
    ]);
    $conn->close();
    exit;
}

$columnCheck->free();

$stmt = $conn->prepare('SELECT id, is_verified, verify_token, first_name, last_name, email FROM usersff WHERE id = ? LIMIT 1');
if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось подготовить запрос пользователя.'
    ]);
    $conn->close();
    exit;
}

$stmt->bind_param('i', $userId);
try {
    if (!$stmt->execute()) {
        $stmt->close();
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Не удалось подготовить запрос пользователя.'
        ]);
        $conn->close();
        exit;
    }
} catch (mysqli_sql_exception $e) {
    if ($e->getCode() == 1615) {
        $stmt->close();
        $stmt = $conn->prepare('SELECT id, is_verified, verify_token, first_name, last_name, email FROM usersff WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            try {
                if (!$stmt->execute()) {
                    $stmt->close();
                    error_log('admin_verify_user.php: Failed to execute SELECT after reprepare: ' . $stmt->error);
                    http_response_code(500);
                    echo json_encode([
                        'success' => false,
                        'message' => 'Ошибка при получении данных пользователя.'
                    ]);
                    $conn->close();
                    exit;
                }
            } catch (mysqli_sql_exception $e2) {
                $stmt->close();
                error_log('admin_verify_user.php: Failed to execute SELECT after reprepare: ' . $e2->getMessage());
                http_response_code(500);
                echo json_encode([
                    'success' => false,
                    'message' => 'Ошибка при получении данных пользователя.'
                ]);
                $conn->close();
                exit;
            }
        } else {
            error_log('admin_verify_user.php: Failed to reprepare SELECT: ' . $conn->error);
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Ошибка при получении данных пользователя.'
            ]);
            $conn->close();
            exit;
        }
    } else {
        $stmt->close();
        error_log('admin_verify_user.php: Failed to execute SELECT: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Ошибка при получении данных пользователя.'
        ]);
        $conn->close();
        exit;
    }
}
$result = $stmt->get_result();
$user = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$user) {
    error_log("admin_verify_user.php: User not found - user_id=$userId");
    log_system_event('warning', "Попытка подтверждения несуществующего пользователя #$userId. AdminID=$adminId", $conn, [
        'category' => 'admin_verify_user',
        'severity' => 'medium'
    ]);
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Пользователь не найден.'
    ]);
    $conn->close();
    exit;
}

// ЛОГИРОВАНИЕ: Данные пользователя перед подтверждением
error_log("admin_verify_user.php: User found - ID=$userId, is_verified=" . ($user['is_verified'] ?? 'NULL') . ", email=" . ($user['email'] ?? 'NULL') . ", name=" . ($user['first_name'] ?? '') . " " . ($user['last_name'] ?? ''));

if ((int) ($user['is_verified'] ?? 0) === 1) {
    error_log("admin_verify_user.php: User already verified - user_id=$userId");
    echo json_encode([
        'success' => true,
        'message' => 'Пользователь уже подтверждён.',
        'user' => [
            'id' => $userId,
            'is_verified' => 1
        ]
    ]);
    $conn->close();
    exit;
}

error_log("admin_verify_user.php: Preparing UPDATE for user_id=$userId");

$updateSql = 'UPDATE usersff SET is_verified = 1, verify_token = NULL WHERE id = ? LIMIT 1';
$update = null;
$updateSuccess = false;
$maxAttempts = 3;

for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
    if ($update) {
        $update->close();
    }
    
    $update = $conn->prepare($updateSql);
    if (!$update) {
        $errorMsg = 'Failed to prepare UPDATE: ' . $conn->error;
        error_log("admin_verify_user.php: $errorMsg (attempt " . ($attempt + 1) . ")");
        if ($attempt === $maxAttempts - 1) {
            log_system_event('error', "Ошибка подготовки запроса подтверждения пользователя #$userId. AdminID=$adminId. Error: " . $conn->error, $conn, [
                'category' => 'admin_verify_user',
                'severity' => 'high'
            ]);
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Не удалось подготовить запрос обновления пользователя.'
            ]);
            $conn->close();
            exit;
        }
        continue;
    }
    
    $update->bind_param('i', $userId);
    try {
        if ($update->execute()) {
            $updateSuccess = true;
            break;
        }
        
        // Если это последняя попытка и ошибка 1615 - используем fallback
        if ($update->errno == 1615 && $attempt === $maxAttempts - 1) {
            $update->close();
            $update = null;
            error_log("admin_verify_user.php: All prepared statement attempts failed with 1615, using fallback query() for user_id=$userId");
            $userIdEscaped = $conn->real_escape_string((string)$userId);
            $fallbackSql = "UPDATE usersff SET is_verified = 1, verify_token = NULL WHERE id = $userIdEscaped LIMIT 1";
            if ($conn->query($fallbackSql)) {
                $updateSuccess = true;
                break;
            } else {
                $errorMsg = 'Failed to execute fallback UPDATE: ' . $conn->error;
                error_log("admin_verify_user.php: $errorMsg");
                log_system_event('error', "Ошибка выполнения fallback запроса подтверждения пользователя #$userId. AdminID=$adminId. Error: " . $conn->error, $conn, [
                    'category' => 'admin_verify_user',
                    'severity' => 'high'
                ]);
                http_response_code(500);
                echo json_encode([
                    'success' => false,
                    'message' => 'Не удалось подтвердить пользователя.'
                ]);
                $conn->close();
                exit;
            }
        }
        
        // Если это не ошибка 1615 - выходим с ошибкой
        if ($update->errno != 1615) {
            $errorMsg = 'Failed to execute UPDATE: ' . $update->error;
            error_log("admin_verify_user.php: $errorMsg (attempt " . ($attempt + 1) . ")");
            log_system_event('error', "Ошибка выполнения запроса подтверждения пользователя #$userId. AdminID=$adminId. Error: " . $update->error, $conn, [
                'category' => 'admin_verify_user',
                'severity' => 'high'
            ]);
            $update->close();
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Не удалось подтвердить пользователя.'
            ]);
            $conn->close();
            exit;
        }
        
        // Ошибка 1615 и не последняя попытка - продолжим цикл для reprepare
        error_log("admin_verify_user.php: Error 1615 on attempt " . ($attempt + 1) . ", repreparing UPDATE for user_id=$userId");
        
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() == 1615 && $attempt < $maxAttempts - 1) {
            // Ошибка 1615 - продолжим цикл для reprepare
            error_log("admin_verify_user.php: Error 1615 (exception) on attempt " . ($attempt + 1) . ", repreparing UPDATE for user_id=$userId");
            continue;
        }
        
        // Если это последняя попытка и ошибка 1615 - используем fallback
        if ($e->getCode() == 1615 && $attempt === $maxAttempts - 1) {
            if ($update) {
                $update->close();
            }
            $update = null;
            error_log("admin_verify_user.php: All prepared statement attempts failed with 1615 (exception), using fallback query() for user_id=$userId");
            $userIdEscaped = $conn->real_escape_string((string)$userId);
            $fallbackSql = "UPDATE usersff SET is_verified = 1, verify_token = NULL WHERE id = $userIdEscaped LIMIT 1";
            if ($conn->query($fallbackSql)) {
                $updateSuccess = true;
                break;
            } else {
                $errorMsg = 'Failed to execute fallback UPDATE: ' . $conn->error;
                error_log("admin_verify_user.php: $errorMsg");
                log_system_event('error', "Ошибка выполнения fallback запроса подтверждения пользователя #$userId. AdminID=$adminId. Error: " . $conn->error, $conn, [
                    'category' => 'admin_verify_user',
                    'severity' => 'high'
                ]);
                http_response_code(500);
                echo json_encode([
                    'success' => false,
                    'message' => 'Не удалось подтвердить пользователя.'
                ]);
                $conn->close();
                exit;
            }
        }
        
        // Другая ошибка
        $errorMsg = 'Failed to execute UPDATE (exception): ' . $e->getMessage();
        error_log("admin_verify_user.php: $errorMsg (attempt " . ($attempt + 1) . ")");
        log_system_event('error', "Ошибка выполнения запроса подтверждения пользователя #$userId. AdminID=$adminId. Error: " . $e->getMessage(), $conn, [
            'category' => 'admin_verify_user',
            'severity' => 'high'
        ]);
        if ($update) {
            $update->close();
        }
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Не удалось подтвердить пользователя.'
        ]);
        $conn->close();
        exit;
    }
}

if (!$updateSuccess) {
    $errorMsg = 'Failed to execute UPDATE after ' . $maxAttempts . ' attempts';
    error_log("admin_verify_user.php: $errorMsg for user_id=$userId");
    log_system_event('error', "Ошибка выполнения запроса подтверждения пользователя #$userId после $maxAttempts попыток. AdminID=$adminId", $conn, [
        'category' => 'admin_verify_user',
        'severity' => 'high'
    ]);
    if ($update) {
        $update->close();
    }
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось подтвердить пользователя.'
    ]);
    $conn->close();
    exit;
}

if ($update) {
    $update->close();
}

error_log("admin_verify_user.php: SUCCESS - User $userId verified by admin $adminId");

$message = sprintf(
    'Администратор #%d подтвердил пользователя #%d (%s %s).',
    (int) $adminId,
    $userId,
    $user['first_name'] ?? '',
    $user['last_name'] ?? ''
);
log_system_event('info', $message, $conn, [
    'category' => 'admin_verify_user',
    'severity' => 'low'
]);

$conn->close();

echo json_encode([
    'success' => true,
    'message' => 'Пользователь успешно подтверждён.',
    'user' => [
        'id' => $userId,
        'is_verified' => 1
    ]
]);
