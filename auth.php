<?php
require_once 'db_connection.php';
require_once 'session_init.php';
require_once 'auth_common.php';
require_once 'rate_limiter.php';
require_once 'lib/activity_logger.php';
require_once 'lib/security_detector.php';

function redirectWithParams(array $params = []): void
{
    $query = http_build_query($params);
    header('Location: auth_form.php' . ($query ? ('?' . $query) : ''));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithParams();
}

// Rate Limiting - защита от brute-force
$rateLimiter = new RateLimiter($conn);
$clientIp = getRateLimitIdentifier();
$rateCheck = $rateLimiter->check($clientIp, 'login', 5, 15, 15); // 5 попыток за 15 минут, блок на 15 минут

if (!$rateCheck['allowed']) {
    $redirectParams['error'] = $rateCheck['message'];
    redirectWithParams($redirectParams);
}

$identifier  = trim($_POST['identifier'] ?? '');
$loginMethod = $_POST['login_method'] ?? 'password';
$loginMethod = ($loginMethod === 'code') ? 'code' : 'password';
$password    = $_POST['password'] ?? '';
$remember    = !empty($_POST['remember']);

$redirectParams = [];
if ($identifier !== '') {
    $redirectParams['identifier'] = $identifier;
}
if ($loginMethod === 'code') {
    $redirectParams['mode'] = 'code';
}

if ($identifier === '') {
    $redirectParams['error'] = 'Укажите логин, email или телефон';
    redirectWithParams($redirectParams);
}

[$user] = findUserByIdentifier($conn, $identifier);

if (!$user) {
    // Log failed login attempt
    $activityLogger = new ActivityLogger($conn);
    // Try to get user_id from identifier if it's numeric
    $attemptUserId = is_numeric($identifier) ? (int)$identifier : 0;
    if ($attemptUserId > 0) {
        $activityLogger->logLogin($attemptUserId, false);
    }
    
    // Detect suspicious activity
    $securityDetector = new SecurityDetector($conn);
    $securityDetector->detectAndLog(null, 'login_failed', [
        'ip_address' => $clientIp,
        'identifier' => $identifier
    ]);
    
    $redirectParams['error'] = 'Неверный логин или пароль';
    redirectWithParams($redirectParams);
}

if ($loginMethod === 'code') {
    header('Location: verify_login_code.php');
    exit();
} else {
    if ($password === '') {
        $redirectParams['error'] = 'Введите пароль';
        redirectWithParams($redirectParams);
    }
    if (!password_verify($password, $user['password'])) {
        // Log failed login attempt
        $activityLogger = new ActivityLogger($conn);
        $activityLogger->logLogin($user['id'], false);
        
        // Detect suspicious activity
        $securityDetector = new SecurityDetector($conn);
        $securityDetector->detectAndLog($user['id'], 'login_failed', [
            'ip_address' => $clientIp,
            'identifier' => $identifier
        ]);
        
        $redirectParams['error'] = 'Неверный логин или пароль';
        redirectWithParams($redirectParams);
    }
}

if (isset($user['is_verified']) && (int)$user['is_verified'] === 0) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $resendResult = ff_resend_verification($conn, $user, $ip);
    if ($resendResult['status'] === 'ok') {
        $redirectParams['success'] = $resendResult['message'];
    } else {
        $redirectParams['error'] = $resendResult['message'];
    }
    redirectWithParams($redirectParams);
}

$cookieSecurity = ff_get_cookie_security_options();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
session_regenerate_id(true);
$_SESSION['user_id'] = $user['id'];
$_SESSION['role']    = $user['role'];
$_SESSION['password_change_required'] = false;

$roleTargets = ff_get_role_targets();
$target = $roleTargets[$user['role']] ?? 'index.php';

if ($remember) {
    $token     = bin2hex(random_bytes(16));
    $tokenHash = password_hash($token, PASSWORD_DEFAULT);
    $tokenExpiry    = time() + 60 * 24 * 60 * 60;
    $tokenExpiryStr = date('Y-m-d H:i:s', $tokenExpiry);

    // Обработка ошибки 1615: Prepared statement needs to be re-prepared
    try {
        $update = $conn->prepare('UPDATE usersff SET remember_token = ?, token_expiry = ? WHERE id = ?');
        if ($update) {
            $update->bind_param('ssi', $tokenHash, $tokenExpiryStr, $user['id']);
            try {
                $update->execute();
            } catch (mysqli_sql_exception $e) {
                // Если ошибка 1615, переподготавливаем statement
                if ($e->getCode() == 1615) {
                    $update->close();
                    $update = $conn->prepare('UPDATE usersff SET remember_token = ?, token_expiry = ? WHERE id = ?');
                    if ($update) {
                        $update->bind_param('ssi', $tokenHash, $tokenExpiryStr, $user['id']);
                        try {
                            $update->execute();
                        } catch (mysqli_sql_exception $e2) {
                            error_log('auth.php: Failed to execute after reprepare: ' . $e2->getMessage());
                        }
                    } else {
                        error_log('auth.php: Failed to reprepare statement: ' . $conn->error);
                    }
                } else {
                    error_log('auth.php: Failed to execute statement: ' . $e->getMessage());
                }
            }
            if ($update) {
                $update->close();
            }
        }
    } catch (mysqli_sql_exception $e) {
        // Обработка ошибки при prepare (если prepare тоже выбрасывает исключение)
        if ($e->getCode() == 1615) {
            error_log('auth.php: Error 1615 during prepare, retrying...');
            try {
                $update = $conn->prepare('UPDATE usersff SET remember_token = ?, token_expiry = ? WHERE id = ?');
                if ($update) {
                    $update->bind_param('ssi', $tokenHash, $tokenExpiryStr, $user['id']);
                    $update->execute();
                    $update->close();
                }
            } catch (mysqli_sql_exception $e2) {
                error_log('auth.php: Failed to retry after prepare error: ' . $e2->getMessage());
            }
        } else {
            error_log('auth.php: Database error: ' . $e->getMessage());
        }
    }
    
    $cookieOptions = array_merge([
        'expires' => $tokenExpiry,
        'path' => '/',
    ], $cookieSecurity);
    setcookie('remember_token', $token, $cookieOptions);
    setcookie('remember_user', (string)$user['id'], $cookieOptions);
} else {
    // Обработка ошибки 1615: Prepared statement needs to be re-prepared
    try {
        $clearRemember = $conn->prepare('UPDATE usersff SET remember_token = NULL, token_expiry = NULL WHERE id = ?');
        if ($clearRemember) {
            $clearRemember->bind_param('i', $user['id']);
            try {
                $clearRemember->execute();
            } catch (mysqli_sql_exception $e) {
                // Если ошибка 1615, переподготавливаем statement
                if ($e->getCode() == 1615) {
                    $clearRemember->close();
                    $clearRemember = $conn->prepare('UPDATE usersff SET remember_token = NULL, token_expiry = NULL WHERE id = ?');
                    if ($clearRemember) {
                        $clearRemember->bind_param('i', $user['id']);
                        try {
                            $clearRemember->execute();
                        } catch (mysqli_sql_exception $e2) {
                            error_log('auth.php: Failed to execute after reprepare: ' . $e2->getMessage());
                        }
                    } else {
                        error_log('auth.php: Failed to reprepare statement: ' . $conn->error);
                    }
                } else {
                    error_log('auth.php: Failed to execute statement: ' . $e->getMessage());
                }
            }
            if ($clearRemember) {
                $clearRemember->close();
            }
        }
    } catch (mysqli_sql_exception $e) {
        // Обработка ошибки при prepare (если prepare тоже выбрасывает исключение)
        if ($e->getCode() == 1615) {
            error_log('auth.php: Error 1615 during prepare, retrying...');
            try {
                $clearRemember = $conn->prepare('UPDATE usersff SET remember_token = NULL, token_expiry = NULL WHERE id = ?');
                if ($clearRemember) {
                    $clearRemember->bind_param('i', $user['id']);
                    $clearRemember->execute();
                    $clearRemember->close();
                }
            } catch (mysqli_sql_exception $e2) {
                error_log('auth.php: Failed to retry after prepare error: ' . $e2->getMessage());
            }
        } else {
            error_log('auth.php: Database error: ' . $e->getMessage());
        }
    }

    $expiredCookieOptions = array_merge([
        'expires' => time() - 3600,
        'path' => '/',
    ], $cookieSecurity);
    setcookie('remember_token', '', $expiredCookieOptions);
    setcookie('remember_user', '', $expiredCookieOptions);
}

// Сброс rate limit после успешной авторизации
$rateLimiter->reset($clientIp, 'login');

ff_update_last_login($conn, (int)$user['id']);

// Log successful login
$activityLogger = new ActivityLogger($conn);
$activityLogger->logLogin($user['id'], true);

header('Location: ' . $target);
exit();
