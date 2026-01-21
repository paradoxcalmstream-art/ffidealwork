<?php
// *** logout.php ***
require_once 'session_init.php';
session_start();
require_once 'db_connection.php';
require_once 'lib/activity_logger.php';

// Очистка токена в БД при наличии и логирование выхода
if (!empty($_SESSION['user_id'])) {
    $userId = (int)$_SESSION['user_id'];
    
    // Log logout activity
    $activityLogger = new ActivityLogger($conn);
    $activityLogger->logLogout($userId);
    
    // Обработка ошибки 1615: Prepared statement needs to be re-prepared
    // Ошибка может выбрасываться как исключение, поэтому используем try-catch
    try {
        $stmt = $conn->prepare("UPDATE usersff SET remember_token = NULL, token_expiry = NULL WHERE id = ?");
        if (!$stmt) {
            error_log('logout.php: Failed to prepare statement: ' . $conn->error);
        } else {
            $stmt->bind_param("i", $userId);
            try {
                $stmt->execute();
            } catch (mysqli_sql_exception $e) {
                // Если ошибка 1615, переподготавливаем statement
                if ($e->getCode() == 1615) {
                    $stmt->close();
                    $stmt = $conn->prepare("UPDATE usersff SET remember_token = NULL, token_expiry = NULL WHERE id = ?");
                    if ($stmt) {
                        $stmt->bind_param("i", $userId);
                        try {
                            $stmt->execute();
                        } catch (mysqli_sql_exception $e2) {
                            error_log('logout.php: Failed to execute after reprepare: ' . $e2->getMessage());
                        }
                    } else {
                        error_log('logout.php: Failed to reprepare statement: ' . $conn->error);
                    }
                } else {
                    error_log('logout.php: Failed to execute statement: ' . $e->getMessage());
                }
            }
            if ($stmt) {
                $stmt->close();
            }
        }
    } catch (mysqli_sql_exception $e) {
        // Обработка ошибки при prepare (если prepare тоже выбрасывает исключение)
        if ($e->getCode() == 1615) {
            error_log('logout.php: Error 1615 during prepare, retrying...');
            try {
                $stmt = $conn->prepare("UPDATE usersff SET remember_token = NULL, token_expiry = NULL WHERE id = ?");
                if ($stmt) {
                    $stmt->bind_param("i", $userId);
                    $stmt->execute();
                    $stmt->close();
                }
            } catch (mysqli_sql_exception $e2) {
                error_log('logout.php: Failed to retry after prepare error: ' . $e2->getMessage());
            }
        } else {
            error_log('logout.php: Database error: ' . $e->getMessage());
        }
    }
}

// Удаление cookie «Запомнить меня» и сессии
$cookieSecurity = ff_get_cookie_security_options();
$expiredOptions = array_merge([
    'expires' => time() - 3600,
    'path' => '/',
], $cookieSecurity);
setcookie('remember_token', '', $expiredOptions);
setcookie('remember_user', '', $expiredOptions);

// Удаление cookie сессии (чтобы браузер не хранил устаревший PHPSESSID)
setcookie(session_name(), '', $expiredOptions);

// Завершение сессии на сервере
$_SESSION = [];
session_unset();
session_destroy();

// Редирект на страницу входа
header('Location: auth_form.php');
exit();
?>