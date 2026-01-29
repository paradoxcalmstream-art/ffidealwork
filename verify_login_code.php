<?php
require_once 'session_init.php';
session_start();
require_once 'db_connection.php';
require_once 'auth_common.php';
require_once 'log_system_event.php';

ensureLoginCodesTableExists($conn);

const VERIFY_CODE_RATE_LIMIT = 5;
const VERIFY_CODE_RATE_WINDOW = 600; // 10 минут

$genericError = 'Не удалось подтвердить код или срок его действия истёк.';

function redirectWithError(string $identifier, string $message): void
{
    $params = [
        'mode' => 'code',
        'error' => $message,
    ];
    if ($identifier !== '') {
        $params['identifier'] = $identifier;
    }
    header('Location: auth_form.php?' . http_build_query($params));
    exit();
}

function logVerifyEvent(mysqli $conn, string $identifier, string $ip, string $details): void
{
    $identifierHash = $identifier === '' ? 'empty' : hash('sha256', mb_strtolower($identifier));
    $message = sprintf(
        'Проверка одноразового кода: %s. IP=%s, identifier_hash=%s',
        $details,
        $ip ?: 'unknown',
        $identifierHash
    );
    log_system_event('security', $message, $conn);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithError('', $genericError);
}

$identifier = trim($_POST['identifier'] ?? '');
$code = trim($_POST['login_code'] ?? '');
$remember = !empty($_POST['remember']);

if ($identifier === '' || $code === '') {
    redirectWithError($identifier, 'Укажите идентификатор и код.');
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$now = time();
$bucketKey = hash('sha256', ($ip ?: 'unknown') . '|' . mb_strtolower($identifier));

if (!isset($_SESSION['login_code_rate'])) {
    $_SESSION['login_code_rate'] = [];
}

$bucket = $_SESSION['login_code_rate'][$bucketKey] ?? ['count' => 0, 'reset_at' => $now + VERIFY_CODE_RATE_WINDOW];
if ($bucket['reset_at'] < $now) {
    $bucket = ['count' => 0, 'reset_at' => $now + VERIFY_CODE_RATE_WINDOW];
}

if ($bucket['count'] >= VERIFY_CODE_RATE_LIMIT) {
    logVerifyEvent($conn, $identifier, $ip, 'превышен лимит попыток проверки');
    $_SESSION['login_code_rate'][$bucketKey] = $bucket;
    redirectWithError($identifier, $genericError);
}

[$user] = findUserByIdentifier($conn, $identifier);
if (!$user) {
    $bucket['count']++;
    $_SESSION['login_code_rate'][$bucketKey] = $bucket;
    logVerifyEvent($conn, $identifier, $ip, 'пользователь не найден');
    redirectWithError($identifier, $genericError);
}

$stmt = $conn->prepare('SELECT id, code_hash, expires_at, used_at FROM login_codes WHERE user_id = ? AND used_at IS NULL AND expires_at >= NOW() ORDER BY id DESC LIMIT 5');
if (!$stmt) {
    logVerifyEvent($conn, $identifier, $ip, 'ошибка подготовки SELECT: ' . $conn->error);
    redirectWithError($identifier, $genericError);
}

$stmt->bind_param('i', $user['id']);
// Обработка ошибки 1615: проверяем errno перед try-catch для совместимости
$executeSuccess = false;
try {
    $executeSuccess = $stmt->execute();
} catch (mysqli_sql_exception $e) {
    // Если исключение выброшено (при mysqli_report), обрабатываем его
    if ($e->getCode() == 1615) {
        $stmt->close();
        $stmt = $conn->prepare('SELECT id, code_hash, expires_at, used_at FROM login_codes WHERE user_id = ? AND used_at IS NULL AND expires_at >= NOW() ORDER BY id DESC LIMIT 5');
        if ($stmt) {
            $stmt->bind_param('i', $user['id']);
            try {
                $executeSuccess = $stmt->execute();
            } catch (mysqli_sql_exception $e2) {
                $stmt->close();
                logVerifyEvent($conn, $identifier, $ip, 'ошибка выполнения SELECT после reprepare: ' . $e2->getMessage());
                redirectWithError($identifier, $genericError);
            }
        } else {
            logVerifyEvent($conn, $identifier, $ip, 'ошибка reprepare SELECT: ' . $conn->error);
            redirectWithError($identifier, $genericError);
        }
    } else {
        $stmt->close();
        logVerifyEvent($conn, $identifier, $ip, 'ошибка выполнения SELECT: ' . $e->getMessage());
        redirectWithError($identifier, $genericError);
    }
}

// Если execute() вернул false (без исключения), проверяем errno
if (!$executeSuccess && $stmt && $stmt instanceof mysqli_stmt && $stmt->errno == 1615) {
    $stmt->close();
    $stmt = $conn->prepare('SELECT id, code_hash, expires_at, used_at FROM login_codes WHERE user_id = ? AND used_at IS NULL AND expires_at >= NOW() ORDER BY id DESC LIMIT 5');
    if ($stmt) {
            $stmt->bind_param('i', $user['id']);
            if (!$stmt->execute()) {
                $errorMsg = $stmt->error; // Сохраняем ошибку ДО закрытия
                $stmt->close();
                logVerifyEvent($conn, $identifier, $ip, 'ошибка выполнения SELECT после reprepare: ' . $errorMsg);
                redirectWithError($identifier, $genericError);
            }
    } else {
        logVerifyEvent($conn, $identifier, $ip, 'ошибка reprepare SELECT: ' . $conn->error);
        redirectWithError($identifier, $genericError);
    }
} elseif (!$executeSuccess) {
    // Другая ошибка
    if ($stmt && $stmt instanceof mysqli_stmt) {
        $errorMsg = $stmt->error; // Сохраняем ошибку ДО закрытия
        $stmt->close();
        logVerifyEvent($conn, $identifier, $ip, 'ошибка выполнения SELECT: ' . $errorMsg);
    } else {
        logVerifyEvent($conn, $identifier, $ip, 'ошибка выполнения SELECT: statement недоступен');
    }
    redirectWithError($identifier, $genericError);
}

// Проверяем, что statement валиден перед получением результата
if (!$stmt || !($stmt instanceof mysqli_stmt)) {
    logVerifyEvent($conn, $identifier, $ip, 'ошибка: statement недоступен для получения результата');
    redirectWithError($identifier, $genericError);
}
$result = $stmt->get_result();
$codes = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
$stmt->close();

$matchedCode = null;
foreach ($codes as $codeRow) {
    if (password_verify($code, $codeRow['code_hash'])) {
        $matchedCode = $codeRow;
        break;
    }
}

if (!$matchedCode) {
    $bucket['count']++;
    $_SESSION['login_code_rate'][$bucketKey] = $bucket;
    logVerifyEvent($conn, $identifier, $ip, 'код не подошёл или просрочен');
    redirectWithError($identifier, $genericError);
}

$update = $conn->prepare('UPDATE login_codes SET used_at = ? WHERE id = ? AND used_at IS NULL');
if (!$update) {
    logVerifyEvent($conn, $identifier, $ip, 'ошибка подготовки UPDATE: ' . $conn->error);
    redirectWithError($identifier, $genericError);
}

$usedAt = date('Y-m-d H:i:s');
$update->bind_param('si', $usedAt, $matchedCode['id']);
// Обработка ошибки 1615: проверяем errno перед try-catch для совместимости
$updateSuccess = false;
try {
    $updateSuccess = $update->execute();
} catch (mysqli_sql_exception $e) {
    // Если исключение выброшено (при mysqli_report), обрабатываем его
    if ($e->getCode() == 1615) {
        $update->close();
        $update = $conn->prepare('UPDATE login_codes SET used_at = ? WHERE id = ? AND used_at IS NULL');
        if ($update) {
            $update->bind_param('si', $usedAt, $matchedCode['id']);
            try {
                $updateSuccess = $update->execute();
            } catch (mysqli_sql_exception $e2) {
                $update->close();
                logVerifyEvent($conn, $identifier, $ip, 'ошибка выполнения UPDATE после reprepare: ' . $e2->getMessage());
                redirectWithError($identifier, $genericError);
            }
        } else {
            logVerifyEvent($conn, $identifier, $ip, 'ошибка reprepare UPDATE: ' . $conn->error);
            redirectWithError($identifier, $genericError);
        }
    } else {
        $update->close();
        logVerifyEvent($conn, $identifier, $ip, 'ошибка выполнения UPDATE: ' . $e->getMessage());
        redirectWithError($identifier, $genericError);
    }
}

// Если execute() вернул false (без исключения), проверяем errno
if (!$updateSuccess && $update && $update instanceof mysqli_stmt && $update->errno == 1615) {
    $update->close();
    $update = $conn->prepare('UPDATE login_codes SET used_at = ? WHERE id = ? AND used_at IS NULL');
    if ($update) {
        $update->bind_param('si', $usedAt, $matchedCode['id']);
        if (!$update->execute()) {
            $errorMsg = $update->error; // Сохраняем ошибку ДО закрытия
            $update->close();
            logVerifyEvent($conn, $identifier, $ip, 'ошибка выполнения UPDATE после reprepare: ' . $errorMsg);
            redirectWithError($identifier, $genericError);
        }
    } else {
        logVerifyEvent($conn, $identifier, $ip, 'ошибка reprepare UPDATE: ' . $conn->error);
        redirectWithError($identifier, $genericError);
    }
} elseif (!$updateSuccess) {
    // Другая ошибка
    $errorMsg = $update->error; // Сохраняем ошибку ДО закрытия
    $update->close();
    logVerifyEvent($conn, $identifier, $ip, 'ошибка выполнения UPDATE: ' . $errorMsg);
    redirectWithError($identifier, $genericError);
}
$rowsUpdated = $update->affected_rows;
$update->close();

if ($rowsUpdated <= 0) {
    logVerifyEvent($conn, $identifier, $ip, 'код уже использован или недоступен');
    redirectWithError($identifier, $genericError);
}

// Успешная проверка — сбрасываем счётчик попыток.
unset($_SESSION['login_code_rate'][$bucketKey]);

if (isset($user['is_verified']) && (int)$user['is_verified'] === 0) {
    logVerifyEvent($conn, $identifier, $ip, 'аккаунт не подтверждён');
    $resendResult = ff_resend_verification($conn, $user, $ip);
    if ($resendResult['status'] === 'ok') {
        logVerifyEvent($conn, $identifier, $ip, 'повторная ссылка отправлена');
    } else {
        logVerifyEvent($conn, $identifier, $ip, 'не удалось отправить повторную ссылку: ' . $resendResult['message']);
    }

    $params = ['mode' => 'code'];
    if ($identifier !== '') {
        $params['identifier'] = $identifier;
    }
    $key = $resendResult['status'] === 'ok' ? 'success' : 'error';
    $params[$key] = $resendResult['message'];

    header('Location: auth_form.php?' . http_build_query($params));
    exit();
}

$cookieSecurity = ff_get_cookie_security_options();

session_regenerate_id(true);
$_SESSION['user_id'] = $user['id'];
$_SESSION['role'] = $user['role'];
$_SESSION['password_change_required'] = false;

$roleTargets = ff_get_role_targets();
$target = $roleTargets[$user['role']] ?? 'index.php';

if ($remember) {
    $token = bin2hex(random_bytes(16));
    $tokenHash = password_hash($token, PASSWORD_DEFAULT);
    $tokenExpiry = time() + 60 * 24 * 60 * 60;
    $tokenExpiryStr = date('Y-m-d H:i:s', $tokenExpiry);

    $rememberStmt = $conn->prepare('UPDATE usersff SET remember_token = ?, token_expiry = ? WHERE id = ?');
    if ($rememberStmt) {
        $rememberStmt->bind_param('ssi', $tokenHash, $tokenExpiryStr, $user['id']);
        // Обработка ошибки 1615: проверяем errno перед try-catch для совместимости
        $rememberSuccess = false;
        try {
            $rememberSuccess = $rememberStmt->execute();
        } catch (mysqli_sql_exception $e) {
            // Если исключение выброшено (при mysqli_report), обрабатываем его
            if ($e->getCode() == 1615) {
                $rememberStmt->close();
                $rememberStmt = $conn->prepare('UPDATE usersff SET remember_token = ?, token_expiry = ? WHERE id = ?');
                if ($rememberStmt) {
                    $rememberStmt->bind_param('ssi', $tokenHash, $tokenExpiryStr, $user['id']);
                    try {
                        $rememberSuccess = $rememberStmt->execute();
                    } catch (mysqli_sql_exception $e2) {
                        $rememberStmt->close();
                        error_log('verify_login_code.php: Failed to execute after reprepare: ' . $e2->getMessage());
                    }
                } else {
                    error_log('verify_login_code.php: Failed to reprepare: ' . $conn->error);
                }
            } else {
                $rememberStmt->close();
                error_log('verify_login_code.php: Failed to execute: ' . $e->getMessage());
            }
        }
        
        // Если execute() вернул false (без исключения), проверяем errno
        if (!$rememberSuccess && $rememberStmt && $rememberStmt instanceof mysqli_stmt && $rememberStmt->errno == 1615) {
            $rememberStmt->close();
            $rememberStmt = $conn->prepare('UPDATE usersff SET remember_token = ?, token_expiry = ? WHERE id = ?');
            if ($rememberStmt) {
                $rememberStmt->bind_param('ssi', $tokenHash, $tokenExpiryStr, $user['id']);
                if (!$rememberStmt->execute()) {
                    $errorMsg = $rememberStmt->error; // Сохраняем ошибку ДО закрытия
                    $rememberStmt->close();
                    error_log('verify_login_code.php: Failed to execute after reprepare: ' . $errorMsg);
                }
            } else {
                error_log('verify_login_code.php: Failed to reprepare: ' . $conn->error);
            }
        }
        
        if ($rememberStmt) {
            $rememberStmt->close();
        }

        $cookieOptions = array_merge([
            'expires' => $tokenExpiry,
            'path' => '/',
        ], $cookieSecurity);
        setcookie('remember_token', $token, $cookieOptions);
        setcookie('remember_user', (string)$user['id'], $cookieOptions);
    }
} else {
    $clearRemember = $conn->prepare('UPDATE usersff SET remember_token = NULL, token_expiry = NULL WHERE id = ?');
    if ($clearRemember) {
        $clearRemember->bind_param('i', $user['id']);
        // Обработка ошибки 1615: проверяем errno перед try-catch для совместимости
        $clearSuccess = false;
        try {
            $clearSuccess = $clearRemember->execute();
        } catch (mysqli_sql_exception $e) {
            // Если исключение выброшено (при mysqli_report), обрабатываем его
            if ($e->getCode() == 1615) {
                $clearRemember->close();
                $clearRemember = $conn->prepare('UPDATE usersff SET remember_token = NULL, token_expiry = NULL WHERE id = ?');
                if ($clearRemember) {
                    $clearRemember->bind_param('i', $user['id']);
                    try {
                        $clearSuccess = $clearRemember->execute();
                    } catch (mysqli_sql_exception $e2) {
                        $clearRemember->close();
                        error_log('verify_login_code.php: Failed to execute after reprepare: ' . $e2->getMessage());
                    }
                } else {
                    error_log('verify_login_code.php: Failed to reprepare: ' . $conn->error);
                }
            } else {
                $clearRemember->close();
                error_log('verify_login_code.php: Failed to execute: ' . $e->getMessage());
            }
        }
        
        // Если execute() вернул false (без исключения), проверяем errno
        if (!$clearSuccess && $clearRemember && $clearRemember instanceof mysqli_stmt && $clearRemember->errno == 1615) {
            $clearRemember->close();
            $clearRemember = $conn->prepare('UPDATE usersff SET remember_token = NULL, token_expiry = NULL WHERE id = ?');
            if ($clearRemember) {
                $clearRemember->bind_param('i', $user['id']);
                if (!$clearRemember->execute()) {
                    $errorMsg = $clearRemember->error; // Сохраняем ошибку ДО закрытия
                    $clearRemember->close();
                    error_log('verify_login_code.php: Failed to execute after reprepare: ' . $errorMsg);
                }
            } else {
                error_log('verify_login_code.php: Failed to reprepare: ' . $conn->error);
            }
        }
        
        if ($clearRemember) {
            $clearRemember->close();
        }
    }

    $expiredOptions = array_merge([
        'expires' => time() - 3600,
        'path' => '/',
    ], $cookieSecurity);
    setcookie('remember_token', '', $expiredOptions);
    setcookie('remember_user', '', $expiredOptions);
}

ff_update_last_login($conn, (int)$user['id']);

header('Location: ' . $target);
exit();
