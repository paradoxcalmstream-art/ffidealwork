<?php
require_once 'session_init.php';
session_start();

try {
    require_once 'db_connection.php';
} catch (RuntimeException $e) {
    error_log('verify_email.php: DB connection error - ' . $e->getMessage());
    header("Location: auth_form.php?error=" . urlencode("Ошибка подключения к базе данных. Попробуйте позже."));
    exit();
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log('verify_email.php: $conn is not set or invalid');
    header("Location: auth_form.php?error=" . urlencode("Ошибка подключения к базе данных. Попробуйте позже."));
    exit();
}

$token = isset($_GET['token']) ? trim($_GET['token']) : '';
if ($token === '' || strlen($token) > 64 || !ctype_xdigit($token)) {
    header("Location: auth_form.php");
    exit();
}

$confirm = isset($_GET['confirm']) && $_GET['confirm'] === '1';

// Проверяем токен
$stmt = $conn->prepare("SELECT id, is_verified FROM usersff WHERE verify_token = ? LIMIT 1");
if (!$stmt) {
    error_log('verify_email.php: Prepare failed - ' . $conn->error);
    header("Location: auth_form.php?error=" . urlencode("Ошибка при проверке токена. Попробуйте позже."));
    exit();
}

$stmt->bind_param("s", $token);
// Обработка ошибки 1615: проверяем errno перед try-catch для совместимости
$executeSuccess = false;
try {
    $executeSuccess = $stmt->execute();
} catch (mysqli_sql_exception $e) {
    // Если исключение выброшено (при mysqli_report), обрабатываем его
    if ($e->getCode() == 1615) {
        $stmt->close();
        $stmt = $conn->prepare("SELECT id, is_verified FROM usersff WHERE verify_token = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $token);
            try {
                $executeSuccess = $stmt->execute();
            } catch (mysqli_sql_exception $e2) {
                $stmt->close();
                error_log('verify_email.php: Failed after reprepare: ' . $e2->getMessage());
                header("Location: auth_form.php?error=" . urlencode("Ошибка при проверке токена. Попробуйте позже."));
                exit();
            }
        } else {
            error_log('verify_email.php: Failed to reprepare: ' . $conn->error);
            header("Location: auth_form.php?error=" . urlencode("Ошибка при проверке токена. Попробуйте позже."));
            exit();
        }
    } else {
        $stmt->close();
        error_log('verify_email.php: ' . $e->getMessage());
        header("Location: auth_form.php?error=" . urlencode("Ошибка при проверке токена. Попробуйте позже."));
        exit();
    }
}

// Если execute() вернул false (без исключения), проверяем errno
if (!$executeSuccess && $stmt && $stmt instanceof mysqli_stmt && $stmt->errno == 1615) {
    $stmt->close();
    $stmt = $conn->prepare("SELECT id, is_verified FROM usersff WHERE verify_token = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $token);
        if (!$stmt->execute()) {
            $stmt->close();
            error_log('verify_email.php: Failed after reprepare: ' . $stmt->error);
            header("Location: auth_form.php?error=" . urlencode("Ошибка при проверке токена. Попробуйте позже."));
            exit();
        }
    } else {
        error_log('verify_email.php: Failed to reprepare: ' . $conn->error);
        header("Location: auth_form.php?error=" . urlencode("Ошибка при проверке токена. Попробуйте позже."));
        exit();
    }
} elseif (!$executeSuccess) {
    // Другая ошибка
    error_log('verify_email.php: Execute failed - ' . $stmt->error);
    $stmt->close();
    header("Location: auth_form.php?error=" . urlencode("Ошибка при проверке токена. Попробуйте позже."));
    exit();
}

$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    // Неверный или устаревший токен подтверждения
    header("Location: auth_form.php?error=" . urlencode("Недействительная ссылка подтверждения"));
    exit();
}

// Если аккаунт уже подтверждён, сразу редиректим
if (isset($user['is_verified']) && (int)$user['is_verified'] === 1) {
    header("Location: auth_form.php?success=" . urlencode("Ваш Email уже подтверждён."));
    exit();
}

// Если пользователь нажал "Подтвердить" (confirm=1)
if ($confirm) {
    // Проверяем наличие id пользователя
    if (!isset($user['id'])) {
        error_log('verify_email.php: user id is not set');
        header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
        exit();
    }
    
    // Дополнительная проверка на случай race condition
    $checkStmt = $conn->prepare("SELECT id, is_verified FROM usersff WHERE verify_token = ? AND id = ? LIMIT 1");
    if (!$checkStmt) {
        error_log('verify_email.php: Check prepare failed - ' . $conn->error);
        header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
        exit();
    }
    
    $checkStmt->bind_param("si", $token, $user['id']);
    // Обработка ошибки 1615: проверяем errno перед try-catch для совместимости
    $checkSuccess = false;
    try {
        $checkSuccess = $checkStmt->execute();
    } catch (mysqli_sql_exception $e) {
        // Если исключение выброшено (при mysqli_report), обрабатываем его
        if ($e->getCode() == 1615) {
            $checkStmt->close();
            $checkStmt = $conn->prepare("SELECT id, is_verified FROM usersff WHERE verify_token = ? AND id = ? LIMIT 1");
            if ($checkStmt) {
                $checkStmt->bind_param("si", $token, $user['id']);
                try {
                    $checkSuccess = $checkStmt->execute();
                } catch (mysqli_sql_exception $e2) {
                    $checkStmt->close();
                    error_log('verify_email.php: Check failed after reprepare: ' . $e2->getMessage());
                    header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
                    exit();
                }
            } else {
                error_log('verify_email.php: Check failed to reprepare: ' . $conn->error);
                header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
                exit();
            }
        } else {
            $checkStmt->close();
            error_log('verify_email.php: Check ' . $e->getMessage());
            header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
            exit();
        }
    }
    
    // Если execute() вернул false (без исключения), проверяем errno
    if (!$checkSuccess && $checkStmt && $checkStmt instanceof mysqli_stmt && $checkStmt->errno == 1615) {
        $checkStmt->close();
        $checkStmt = $conn->prepare("SELECT id, is_verified FROM usersff WHERE verify_token = ? AND id = ? LIMIT 1");
        if ($checkStmt) {
            $checkStmt->bind_param("si", $token, $user['id']);
            if (!$checkStmt->execute()) {
                $errorMsg = $checkStmt->error; // Сохраняем ошибку ДО закрытия
                $checkStmt->close();
                error_log('verify_email.php: Check failed after reprepare: ' . $errorMsg);
                header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
                exit();
            }
        } else {
            error_log('verify_email.php: Check failed to reprepare: ' . $conn->error);
            header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
            exit();
        }
    } elseif (!$checkSuccess) {
        // Другая ошибка
        $errorMsg = $checkStmt->error; // Сохраняем ошибку ДО закрытия
        $checkStmt->close();
        error_log('verify_email.php: Check execute failed - ' . $errorMsg);
        header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
        exit();
    }
    
    $checkResult = $checkStmt->get_result();
    $checkUser = $checkResult->fetch_assoc();
    $checkStmt->close();
    
    if (!$checkUser || (isset($checkUser['is_verified']) && (int)$checkUser['is_verified'] === 1)) {
        // Токен уже использован или аккаунт уже подтверждён
        header("Location: auth_form.php?success=" . urlencode("Ваш Email уже подтверждён."));
        exit();
    }
    
    // Помечаем пользователя подтверждённым
    $upd = $conn->prepare("UPDATE usersff SET is_verified = 1, verify_token = NULL WHERE id = ? AND verify_token = ?");
    if (!$upd) {
        error_log('verify_email.php: Update prepare failed - ' . $conn->error);
        header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
        exit();
    }
    
    $upd->bind_param("is", $user['id'], $token);
    
    // Обработка ошибки 1615: проверяем errno перед try-catch для совместимости
    $updateSuccess = false;
    try {
        $updateSuccess = $upd->execute();
    } catch (mysqli_sql_exception $e) {
        // Если исключение выброшено (при mysqli_report), обрабатываем его
        if ($e->getCode() == 1615) {
            $upd->close();
            $upd = $conn->prepare("UPDATE usersff SET is_verified = 1, verify_token = NULL WHERE id = ? AND verify_token = ?");
            if ($upd) {
                $upd->bind_param("is", $user['id'], $token);
                try {
                    $updateSuccess = $upd->execute();
                } catch (mysqli_sql_exception $e2) {
                    $upd->close();
                    error_log('verify_email.php: Update failed after reprepare: ' . $e2->getMessage());
                    header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
                    exit();
                }
            } else {
                error_log('verify_email.php: Update failed to reprepare: ' . $conn->error);
                header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
                exit();
            }
        } else {
            $upd->close();
            error_log('verify_email.php: Update ' . $e->getMessage());
            header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
            exit();
        }
    }
    
    // Если execute() вернул false (без исключения), проверяем errno
    if (!$updateSuccess && $upd && $upd instanceof mysqli_stmt && $upd->errno == 1615) {
        $upd->close();
        $upd = $conn->prepare("UPDATE usersff SET is_verified = 1, verify_token = NULL WHERE id = ? AND verify_token = ?");
        if ($upd) {
            $upd->bind_param("is", $user['id'], $token);
            if (!$upd->execute()) {
                $errorMsg = $upd->error; // Сохраняем ошибку ДО закрытия
                $upd->close();
                error_log('verify_email.php: Update failed after reprepare: ' . $errorMsg);
                header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
                exit();
            }
        } else {
            error_log('verify_email.php: Update failed to reprepare: ' . $conn->error);
            header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
            exit();
        }
    } elseif (!$updateSuccess) {
        // Другая ошибка
        if ($upd && $upd instanceof mysqli_stmt) {
            $errorMsg = $upd->error; // Сохраняем ошибку ДО закрытия
            $upd->close();
            error_log('verify_email.php: Update execute failed - ' . $errorMsg);
        } else {
            error_log('verify_email.php: Update execute failed - statement недоступен');
        }
        header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
        exit();
    }
    
    if (!$upd || !($upd instanceof mysqli_stmt)) {
        error_log('verify_email.php: Update statement недоступен для получения affected_rows');
        header("Location: auth_form.php?error=" . urlencode("Ошибка при подтверждении. Попробуйте позже."));
        exit();
    }
    $rowsUpdated = $upd->affected_rows;
    $upd->close();
    
    if ($rowsUpdated <= 0) {
        // Обновление не произошло (токен уже был использован или изменён)
        header("Location: auth_form.php?success=" . urlencode("Ваш Email уже подтверждён."));
        exit();
    }
    
    // Перенаправляем на форму входа с сообщением об успешном подтверждении
    header("Location: auth_form.php?success=" . urlencode("Ваш Email успешно подтверждён."));
    exit();
}

// Если токен валидный, но confirm ещё не нажат - показываем страницу с кнопкой
// Обработка HTTPS с учётом прокси (как в auth_common.php)
$scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
    $forwardedProto = strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']);
    if (strpos($forwardedProto, ',') !== false) {
        $forwardedProto = trim(explode(',', $forwardedProto)[0]);
    }
    if (in_array($forwardedProto, ['https', 'http'], true)) {
        $scheme = $forwardedProto;
    }
}

$host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
$verificationLink = $scheme . '://' . $host . '/verify_email.php?token=' . urlencode($token) . '&confirm=1';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Подтверждение регистрации — FFIDEAL.RU</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background: #f5f7fb;
            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .container {
            max-width: 600px;
            width: 100%;
            padding: 24px;
        }
        .card {
            background: #ffffff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
        }
        .header {
            background: #0f172a;
            padding: 24px 32px;
            text-align: center;
        }
        .header-brand {
            color: #ffffff;
            font-size: 18px;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            margin: 0;
        }
        .header-title {
            margin: 8px 0 0 0;
            font-size: 22px;
            font-weight: 700;
            color: #ffffff;
        }
        .content {
            padding: 32px;
        }
        .intro-text {
            margin: 0 0 24px 0;
            font-size: 16px;
            line-height: 1.6;
            color: #1a1a1a;
        }
        .verification-block {
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            padding: 32px;
            text-align: center;
            margin: 32px 0;
        }
        .verification-label {
            margin: 0 0 12px 0;
            font-size: 14px;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .verify-button {
            display: inline-block;
            padding: 14px 28px;
            background: #ff6b00;
            color: #ffffff;
            text-decoration: none;
            font-weight: 600;
            border-radius: 6px;
            font-size: 16px;
            transition: background 0.2s;
            margin: 16px 0;
        }
        .verify-button:hover {
            background: #e55a00;
        }
        .link-text {
            margin: 24px 0 0 0;
            font-size: 15px;
            line-height: 1.6;
            color: #64748b;
        }
        .link-fallback {
            margin: 24px 0 0 0;
            font-size: 13px;
            line-height: 1.4;
            color: #6b7280;
            word-break: break-all;
        }
        .link-fallback a {
            color: #2563eb;
            text-decoration: none;
        }
        .link-fallback a:hover {
            text-decoration: underline;
        }
        .footer {
            background: #f8fafc;
            padding: 16px 32px;
            text-align: center;
            font-size: 12px;
            color: #94a3b8;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="header">
                <div class="header-brand">FFIDEAL.RU</div>
                <div class="header-title">Подтверждение регистрации</div>
            </div>
            
            <div class="content">
                <p class="intro-text">
                    Для завершения регистрации нажмите кнопку ниже, чтобы подтвердить свой аккаунт.
                </p>
                
                <!-- Ссылка вверху (без дизайна) -->
                <p class="link-fallback" style="margin-top: 0;">
                    Если кнопка не работает, перейдите по ссылке: 
                    <a href="<?= htmlspecialchars($verificationLink, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($verificationLink, ENT_QUOTES, 'UTF-8') ?></a>
                </p>
                
                <!-- Блок с кнопкой по центру (как код в восстановлении пароля) -->
                <div class="verification-block">
                    <p class="verification-label">Подтвердите регистрацию</p>
                    <a href="<?= htmlspecialchars($verificationLink, ENT_QUOTES, 'UTF-8') ?>" class="verify-button">
                        Перейти
                    </a>
                </div>
                
                <p class="link-text">
                    После подтверждения вы будете перенаправлены на страницу входа.
                </p>
                
                <p class="link-fallback" style="margin: 32px 0 0 0; padding-top: 24px; border-top: 1px solid #e2e8f0;">
                    Если вы не регистрировались на FFIDEAL.RU, проигнорируйте это сообщение или свяжитесь с нашей поддержкой.
                </p>
            </div>
            
            <div class="footer">
                Письмо отправлено автоматически, пожалуйста, не отвечайте на него.
            </div>
        </div>
    </div>
</body>
</html>