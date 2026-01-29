<?php
require_once 'session_init.php';
session_start();
require_once 'db_connection.php';
require_once 'auth_common.php';
require_once 'email_templates.php';
require_once 'rate_limiter.php';
require_once 'log_system_event.php';

// Phone normalization helper is provided by auth_common.php.
// Message placeholders.
$error = null;
$info  = null;
$showCodeForm = false;
$selectedMethod = 'email'; // Default method
$prefillEmail = ''; // Сохраняет email/телефон между шагами формы

// Cache feature flag value to avoid multiple calls
$telegramRecoveryEnabled = isFeatureEnabled($conn, 'telegram_password_recovery_enabled', '1');

// Ensure password_reset_codes table exists (table should already be created via migration)
// This check is kept for backward compatibility
$tableCheck = $conn->query("SHOW TABLES LIKE 'password_reset_codes'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    $createTableSql = "CREATE TABLE IF NOT EXISTS password_reset_codes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        code_hash VARCHAR(255) NOT NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME DEFAULT NULL,
        request_ip VARCHAR(45) DEFAULT NULL,
        attempts INT NOT NULL DEFAULT 0,
        blocked_until DATETIME DEFAULT NULL,
        method ENUM('email', 'telegram') NOT NULL DEFAULT 'email',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user_active (user_id, used_at),
        INDEX idx_expires (expires_at),
        INDEX idx_request_ip (request_ip, created_at),
        INDEX idx_user_created (user_id, created_at),
        CONSTRAINT fk_password_reset_codes_user
            FOREIGN KEY (user_id) REFERENCES usersff(id)
            ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $conn->query($createTableSql);
}
if ($tableCheck) {
    $tableCheck->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // First step: code not sent yet.
    if (empty($_POST['code'])) {
        $input = trim($_POST['email_or_phone'] ?? '');
        $selectedMethod = $_POST['method'] ?? 'email';
        
        if (empty($input)) {
            $error = "Укажите Email или номер телефона.";
        } else {
            // Rate limiting check
            $rateLimiter = new RateLimiter($conn);
            $clientIp = getRateLimitIdentifier();
            
            // Check rate limit by IP
            $ipCheck = $rateLimiter->check($clientIp, 'password_reset', 5, 60, 60);
            if (!$ipCheck['allowed']) {
                $error = $ipCheck['message'] ?? 'Слишком много запросов. Попробуйте позже.';
            } else {
                // Normalize phone using shared helper from auth_common.php.
                $normalizedPhone = normalizePhone($input);
                $isEmail = filter_var($input, FILTER_VALIDATE_EMAIL);
                
                // Find user by email or phone.
                $stmt = $conn->prepare("SELECT * FROM usersff WHERE email = ? OR phone = ? LIMIT 1");
                if (!$stmt) {
                    $error = "Ошибка подготовки запроса: " . $conn->error;
                } else {
                    $stmt->bind_param("ss", $input, $normalizedPhone);
                    // Обработка ошибки 1615
                    $maxAttempts = 3;
                    $executeSuccess = false;
                    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                        if ($attempt > 0) {
                            $stmt->close();
                            $stmt = $conn->prepare("SELECT * FROM usersff WHERE email = ? OR phone = ? LIMIT 1");
                            if (!$stmt) {
                                $error = "Ошибка подготовки запроса: " . $conn->error;
                                break;
                            }
                            $stmt->bind_param("ss", $input, $normalizedPhone);
                        }
                        $executeSuccess = $stmt->execute();
                        if ($executeSuccess) break;
                        if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
                        $errorMsg = $stmt->error; // Сохраняем ошибку ДО закрытия
                        $stmt->close();
                        $error = "Ошибка выполнения запроса: " . $errorMsg;
                        break;
                    }
                    if ($executeSuccess) {
                        $user = $stmt->get_result()->fetch_assoc();
                        $stmt->close();
                    } else {
                        $user = null;
                        if ($stmt) {
                            $stmt->close();
                        }
                    }
                }
                
                if (!$error) {
                    if (!$user) {
                        // Do not disclose details (security): generic response.
                        $error = "Пользователь с такими данными не найден.";
                        log_system_event('security', 'Password reset requested for non-existent user: IP=' . $clientIp . ', input=' . substr($input, 0, 10) . '...', $conn);
                    } else {
                        // Additional rate limiting by email/phone
                        if ($isEmail && !empty($user['email'])) {
                            $emailCheck = $rateLimiter->checkByEmail($user['email'], 'password_reset', 3, 60, 60);
                            if (!$emailCheck['allowed']) {
                                $error = $emailCheck['message'] ?? 'Слишком много запросов для этого email. Попробуйте позже.';
                            }
                        } elseif ($normalizedPhone || !empty($user['phone'])) {
                            $phoneCheck = $rateLimiter->checkByPhone($normalizedPhone ?: $user['phone'], 'password_reset', 3, 60, 60);
                            if (!$phoneCheck['allowed']) {
                                $error = $phoneCheck['message'] ?? 'Слишком много запросов для этого телефона. Попробуйте позже.';
                            }
                        }
                    }
                }
                
                if (!$error && $user) {
                    // Check if user has telegram_id and method is telegram
                    if ($selectedMethod === 'telegram' && empty($user['telegram_id'])) {
                        $error = "У вас не привязан Telegram. Используйте восстановление через email.";
                        $selectedMethod = 'email';
                    }
                    
                    if (!$error) {
                            // User found and rate limits passed.
                            // Generate random 6-digit code.
                            $resetCode = random_int(100000, 999999);
                            $codeHash = password_hash((string)$resetCode, PASSWORD_DEFAULT);
                            
                            // Set expiry time (15 minutes from now).
                            $expiresAt = date('Y-m-d H:i:s', time() + 15 * 60);
                            
                            // Mark all previous codes as used (only one active code per user)
                            $cleanupStmt = $conn->prepare("UPDATE password_reset_codes SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
                            if ($cleanupStmt) {
                                $cleanupStmt->bind_param("i", $user['id']);
                                // Обработка ошибки 1615
                                $maxAttempts = 3;
                                for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                                    if ($attempt > 0) {
                                        $cleanupStmt->close();
                                        $cleanupStmt = $conn->prepare("UPDATE password_reset_codes SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
                                        if (!$cleanupStmt) break;
                                        $cleanupStmt->bind_param("i", $user['id']);
                                    }
                                    $executeSuccess = $cleanupStmt->execute();
                                    if ($executeSuccess) break;
                                    if ($cleanupStmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
                                    break;
                                }
                                $cleanupStmt->close();
                            }
                            
                            // Store code hash in password_reset_codes table
                            $stmt = $conn->prepare("INSERT INTO password_reset_codes (user_id, code_hash, expires_at, request_ip, method) VALUES (?, ?, ?, ?, ?)");
                            if (!$stmt) {
                                $error = "Ошибка при создании кода восстановления. Попробуйте позже.";
                                log_system_event('error', 'Failed to create password reset code: user_id=' . $user['id'] . ', error=' . $conn->error, $conn);
                            } else {
                                $stmt->bind_param("issss", $user['id'], $codeHash, $expiresAt, $clientIp, $selectedMethod);
                                
                                // Обработка ошибки 1615
                                $maxAttempts = 3;
                                $executeSuccess = false;
                                for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                                    if ($attempt > 0) {
                                        $stmt->close();
                                        $stmt = $conn->prepare("INSERT INTO password_reset_codes (user_id, code_hash, expires_at, request_ip, method) VALUES (?, ?, ?, ?, ?)");
                                        if (!$stmt) {
                                            $error = "Ошибка при создании кода восстановления. Попробуйте позже.";
                                            log_system_event('error', 'Failed to create password reset code: user_id=' . $user['id'] . ', error=' . $conn->error, $conn);
                                            break;
                                        }
                                        $stmt->bind_param("issss", $user['id'], $codeHash, $expiresAt, $clientIp, $selectedMethod);
                                    }
                                    $executeSuccess = $stmt->execute();
                                    if ($executeSuccess) break;
                                    if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
                                    $errorMsg = $stmt->error; // Сохраняем ошибку ДО закрытия
                                    $stmt->close();
                                    $error = "Ошибка при создании кода восстановления. Попробуйте позже.";
                                    log_system_event('error', 'Failed to create password reset code: user_id=' . $user['id'] . ', error=' . $errorMsg, $conn);
                                    break;
                                }
                                
                                if ($executeSuccess) {
                                    $stmt->close();
                                    
                                    // Log successful code generation
                                    log_system_event('security', 'Password reset code generated: user_id=' . $user['id'] . ', method=' . $selectedMethod . ', IP=' . $clientIp, $conn);
                                    
                                    // Send code based on selected method
                                    if ($selectedMethod === 'telegram' && !empty($user['telegram_id']) && $telegramRecoveryEnabled) {
                                        // Send via Telegram
                                        require_once 'config.php';
                                        $botToken = TG_AUTH_TOKEN;
                                        
                                        // Проверка наличия токена перед формированием URL
                                        if (!empty($botToken)) {
                                            $apiUrl = "https://api.telegram.org/bot{$botToken}/";
                                            $message = "🔐 Код для восстановления пароля FFIDEAL.RU:\n\n" . $resetCode . "\n\nКод действителен 15 минут.";
                                            $data = [
                                                'chat_id' => $user['telegram_id'],
                                                'text' => $message,
                                                'parse_mode' => 'HTML'
                                            ];
                                            $response = @file_get_contents($apiUrl . 'sendMessage?' . http_build_query($data));
                                        } else {
                                            $response = false;
                                            log_system_event('warning', "TG_AUTH_TOKEN is not set. Cannot send Telegram password reset code to user_id={$user['id']}, IP={$clientIp}", $conn);
                                        }
                                        
                                        // Check if Telegram notification failed (but don't fail the request)
                                        if ($response === false) {
                                            log_system_event('warning', "Failed to send Telegram password reset code to chat_id={$user['telegram_id']}, user_id={$user['id']}, IP={$clientIp}", $conn);
                                            // Fallback to email
                                            $to      = $user['email'];
                                            $subject = 'FFIDEAL.RU — Восстановление пароля';
                                            $message = ff_render_password_reset_email($resetCode, $user['email']);
                                            $headers  = "From: recovery@ffideal.ru\r\n";
                                            $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
                                            mail($to, $subject, $message, $headers);
                                            $showCodeForm = true;
                                            $prefillEmail = $input; // Сохраняем email/телефон для формы Шага 2
                                            $info = "Не удалось отправить код в Telegram. Код отправлен на вашу почту. Введите полученный код и новый пароль.";
                                        } else {
                                            $showCodeForm = true;
                                            $prefillEmail = $input; // Сохраняем email/телефон для формы Шага 2
                                            $info = "Код отправлен в Telegram. Введите полученный код и новый пароль.";
                                        }
                                    } else {
                                        // Send via email (default)
                                        $to      = $user['email'];
                                        $subject = 'FFIDEAL.RU — Восстановление пароля';
                                        $message = ff_render_password_reset_email($resetCode, $user['email']);
                                        $headers  = "From: recovery@ffideal.ru\r\n";
                                        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
                                        mail($to, $subject, $message, $headers);
                                        
                                        $showCodeForm = true;
                                        $prefillEmail = $input; // Сохраняем email/телефон для формы Шага 2
                                        $info = "Код отправлен на вашу почту. Введите полученный код и новый пароль — после сброса мы сразу авторизуем вас.";
                                    }
                                } else {
                                    if ($stmt) {
                                        $stmt->close();
                                    }
                                    $error = "Ошибка при создании кода восстановления. Попробуйте позже.";
                                    log_system_event('error', 'Failed to create password reset code: user_id=' . $user['id'] . ', error=' . $conn->error, $conn);
                                }
                            }
                        }
                    }
                }
            }
        }
    // Second step: code already sent.
    else {
        $showCodeForm = true;
        $code     = trim($_POST['code'] ?? '');
        $newPass  = $_POST['password'] ?? '';
        $confPass = $_POST['confirm_password'] ?? '';
        $emailOrPhone = trim($_POST['email_or_phone'] ?? $_GET['email'] ?? '');
        
        if ($code === '' || $newPass === '' || $confPass === '') {
            $error = "Пожалуйста, заполните все поля.";
        } elseif ($emailOrPhone === '') {
            $error = "Ошибка: не указан email или телефон. Пожалуйста, запросите код заново.";
        } elseif ($newPass !== $confPass) {
            $error = "Пароли не совпадают.";
        } else {
            // Validate password complexity
            $passwordValidation = validatePasswordComplexity($newPass);
            if (!$passwordValidation['valid']) {
                $error = $passwordValidation['error'];
            } else {
                $clientIp = getRateLimitIdentifier();
                
                // Find user by email or phone before code verification
                $normalizedPhone = normalizePhone($emailOrPhone);
                $stmt = $conn->prepare("SELECT * FROM usersff WHERE email = ? OR phone = ? LIMIT 1");
                if (!$stmt) {
                    $error = "Ошибка подготовки запроса: " . $conn->error;
                } else {
                    $stmt->bind_param("ss", $emailOrPhone, $normalizedPhone);
                    // Обработка ошибки 1615
                    $maxAttempts = 3;
                    $executeSuccess = false;
                    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                        if ($attempt > 0) {
                            $stmt->close();
                            $stmt = $conn->prepare("SELECT * FROM usersff WHERE email = ? OR phone = ? LIMIT 1");
                            if (!$stmt) {
                                $error = "Ошибка подготовки запроса: " . $conn->error;
                                break;
                            }
                            $stmt->bind_param("ss", $emailOrPhone, $normalizedPhone);
                        }
                        $executeSuccess = $stmt->execute();
                        if ($executeSuccess) break;
                        if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
                        $errorMsg = $stmt->error; // Сохраняем ошибку ДО закрытия
                        $stmt->close();
                        $error = "Ошибка выполнения запроса: " . $errorMsg;
                        break;
                    }
                    if ($executeSuccess) {
                        $user = $stmt->get_result()->fetch_assoc();
                        $stmt->close();
                    } else {
                        $user = null;
                        if ($stmt) {
                            $stmt->close();
                        }
                    }
                }
                
                if (!$error && !$user) {
                    $error = "Пользователь не найден. Пожалуйста, запросите код заново.";
                    log_system_event('security', 'Password reset code verification failed: user not found, email_or_phone=' . substr($emailOrPhone, 0, 10) . '..., IP=' . $clientIp, $conn);
                } elseif (!$error) {
                    // $user найден и нет ошибок - продолжаем проверку кода
                    $codeFound = false;
                    $resetCodeRecord = null;
                    
                    // Try new method first: password_reset_codes table
                    // FIXED: Filter by user_id for security
                    $stmt = $conn->prepare("SELECT id, user_id, code_hash, expires_at, attempts, blocked_until, used_at FROM password_reset_codes WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY created_at DESC LIMIT 1");
                    if (!$stmt) {
                        $error = "Ошибка подготовки запроса: " . $conn->error;
                    } else {
                        $stmt->bind_param("i", $user['id']);
                        // Обработка ошибки 1615
                        $maxAttempts = 3;
                        $executeSuccess = false;
                        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                            if ($attempt > 0) {
                                $stmt->close();
                                $stmt = $conn->prepare("SELECT id, user_id, code_hash, expires_at, attempts, blocked_until, used_at FROM password_reset_codes WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY created_at DESC LIMIT 1");
                                if (!$stmt) {
                                    $error = "Ошибка подготовки запроса: " . $conn->error;
                                    break;
                                }
                                $stmt->bind_param("i", $user['id']);
                            }
                            $executeSuccess = $stmt->execute();
                            if ($executeSuccess) break;
                            if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
                            $errorMsg = $stmt->error; // Сохраняем ошибку ДО закрытия
                            $stmt->close();
                            $error = "Ошибка выполнения запроса: " . $errorMsg;
                            break;
                        }
                        if ($executeSuccess) {
                            $result = $stmt->get_result();
                            $latestCodeRecord = $result->fetch_assoc();
                            $stmt->close();
                        } else {
                            $latestCodeRecord = null;
                            if ($stmt) {
                                $stmt->close();
                            }
                        }
                    }
                    
                    if (!$error && $latestCodeRecord) {
                        // Check if blocked
                        if ($latestCodeRecord['blocked_until'] && strtotime($latestCodeRecord['blocked_until']) > time()) {
                            $error = "Превышено количество попыток. Код заблокирован. Запросите новый код.";
                            log_system_event('security', 'Password reset blocked code used: user_id=' . $latestCodeRecord['user_id'] . ', IP=' . $clientIp, $conn);
                        } elseif (password_verify($code, $latestCodeRecord['code_hash'])) {
                            // Code is valid
                            $resetCodeRecord = $latestCodeRecord;
                            $codeFound = true;
                        } else {
                            // Invalid code - increment attempts
                            $newAttempts = ($latestCodeRecord['attempts'] ?? 0) + 1;
                            $blockedUntil = null;
                            
                            // Block after 3 attempts
                            if ($newAttempts >= 3) {
                                $blockMinutes = min(60, 3 * pow(2, $newAttempts - 3)); // 3, 6, 12, 24, 48, 60 minutes
                                $blockedUntil = date('Y-m-d H:i:s', time() + ($blockMinutes * 60));
                            }
                            
                            $updateStmt = $conn->prepare("UPDATE password_reset_codes SET attempts = ?, blocked_until = ? WHERE id = ?");
                            if ($updateStmt) {
                                $updateStmt->bind_param("isi", $newAttempts, $blockedUntil, $latestCodeRecord['id']);
                                $updateStmt->execute();
                                $updateStmt->close();
                            }
                            
                            $error = "Неверный код. Проверьте и попробуйте ещё раз.";
                            log_system_event('security', 'Password reset failed: invalid code, user_id=' . $latestCodeRecord['user_id'] . ', attempts=' . $newAttempts . ', IP=' . $clientIp, $conn);
                        }
                    }
                    
                    // If not found in new table, try old method (backward compatibility)
                    // FIXED: Filter by user_id for security
                    if (!$codeFound && !$error) {
                        $stmt = $conn->prepare("SELECT id, role, reset_expires FROM usersff WHERE id = ? AND reset_code = ? LIMIT 1");
                        if ($stmt) {
                            $stmt->bind_param("is", $user['id'], $code);
                            $stmt->execute();
                            $result = $stmt->get_result();
                            $oldUser = $result->fetch_assoc();
                            $stmt->close();
                            
                            if ($oldUser && strtotime($oldUser['reset_expires']) >= time()) {
                                // Old method - code is valid
                                $codeFound = true;
                                $resetCodeRecord = ['user_id' => $oldUser['id'], 'id' => null, 'old_method' => true];
                            } else {
                                $error = "Неверный код. Проверьте и попробуйте ещё раз.";
                                log_system_event('security', 'Password reset failed: invalid code (old method), user_id=' . $user['id'] . ', IP=' . $clientIp, $conn);
                            }
                        } else {
                            $error = "Ошибка подготовки запроса: " . $conn->error;
                        }
                    }
                }
                
                if ($codeFound && !$error) {
                    // Code is valid: user already found above, verify user_id matches
                    if (isset($resetCodeRecord['old_method'])) {
                        $userId = $resetCodeRecord['user_id'];
                        // Security check: verify user_id matches
                        if ($userId != $user['id']) {
                            $error = "Ошибка безопасности. Пожалуйста, запросите код заново.";
                            log_system_event('security', 'Password reset security check failed: user_id mismatch, expected=' . $user['id'] . ', got=' . $userId . ', IP=' . $clientIp, $conn);
                        } else {
                            // Clear old reset code
                            $upd = $conn->prepare("UPDATE usersff SET reset_code = NULL, reset_expires = NULL WHERE id = ?");
                            if ($upd) {
                                $upd->bind_param("i", $userId);
                                $upd->execute();
                                $upd->close();
                            }
                        }
                    } else {
                        $userId = $resetCodeRecord['user_id'];
                        // Security check: verify user_id matches
                        if ($userId != $user['id']) {
                            $error = "Ошибка безопасности. Пожалуйста, запросите код заново.";
                            log_system_event('security', 'Password reset security check failed: user_id mismatch, expected=' . $user['id'] . ', got=' . $userId . ', IP=' . $clientIp, $conn);
                        } else {
                            // Mark code as used
                            $upd = $conn->prepare("UPDATE password_reset_codes SET used_at = NOW() WHERE id = ?");
                            if ($upd) {
                                $upd->bind_param("i", $resetCodeRecord['id']);
                                $upd->execute();
                                $upd->close();
                            }
                        }
                    }
                    
                    if ($user && !$error) {
                        // Save new password
                        $newHash = password_hash($newPass, PASSWORD_DEFAULT);
                        $upd = $conn->prepare("UPDATE usersff
                                               SET password = ?, reset_code = NULL, reset_expires = NULL,
                                                   remember_token = NULL, token_expiry = NULL,
                                                   verify_token = NULL, is_verified = 1
                                               WHERE id = ?");
                        if (!$upd) {
                            $error = "Ошибка подготовки запроса: " . $conn->error;
                        } else {
                            $upd->bind_param("si", $newHash, $user['id']);
                            // Обработка ошибки 1615
                            $maxAttempts = 3;
                            $executeSuccess = false;
                            for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                                if ($attempt > 0) {
                                    $upd->close();
                                    $upd = $conn->prepare("UPDATE usersff
                                                           SET password = ?, reset_code = NULL, reset_expires = NULL,
                                                               remember_token = NULL, token_expiry = NULL,
                                                               verify_token = NULL, is_verified = 1
                                                           WHERE id = ?");
                                    if (!$upd) {
                                        $error = "Ошибка подготовки запроса: " . $conn->error;
                                        break;
                                    }
                                    $upd->bind_param("si", $newHash, $user['id']);
                                }
                                $executeSuccess = $upd->execute();
                                if ($executeSuccess) break;
                                if ($upd->errno == 1615 && $attempt < $maxAttempts - 1) continue;
                                $errorMsg = $upd->error; // Сохраняем ошибку ДО закрытия
                                $upd->close();
                                $error = "Ошибка выполнения запроса: " . $errorMsg;
                                break;
                            }
                            if ($executeSuccess) {
                                $upd->close();
                                
                                // Log successful password reset
                                log_system_event('security', 'Password reset successful: user_id=' . $user['id'] . ', IP=' . $clientIp, $conn);
                                
                                $remember = !empty($_POST['remember_me']);
                                $cookieSecurity = ff_get_cookie_security_options();
                                if (session_status() !== PHP_SESSION_ACTIVE) {
                                    session_start();
                                }
                                session_regenerate_id(true);
                                $_SESSION['user_id'] = $user['id'];
                                $_SESSION['role']    = $user['role'];
                                $_SESSION['password_change_required'] = false;
                                $_SESSION['auth_success_message'] = 'Пароль обновлён, вы автоматически авторизованы.';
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
                                        $rememberStmt->execute();
                                        $rememberStmt->close();
                                        $cookieOptions = array_merge([
                                            'expires' => $tokenExpiry,
                                            'path' => '/',
                                        ], $cookieSecurity);
                                        setcookie('remember_token', $token, $cookieOptions);
                                        setcookie('remember_user', (string) $user['id'], $cookieOptions);
                                    }
                                } else {
                                    $clearRemember = $conn->prepare('UPDATE usersff SET remember_token = NULL, token_expiry = NULL WHERE id = ?');
                                    if ($clearRemember) {
                                        $clearRemember->bind_param('i', $user['id']);
                                        $clearRemember->execute();
                                        $clearRemember->close();
                                    }
                                    $expiredOptions = array_merge([
                                        'expires' => time() - 3600,
                                        'path' => '/',
                                    ], $cookieSecurity);
                                    setcookie('remember_token', '', $expiredOptions);
                                    setcookie('remember_user', '', $expiredOptions);
                                }
                                header('Location: ' . $target);
                                exit();
                            } else {
                                if ($upd) {
                                    $upd->close();
                                }
                                $error = "Ошибка при обновлении пароля. Попробуйте позже.";
                                log_system_event('error', 'Failed to update password: user_id=' . $user['id'] . ', error=' . $conn->error, $conn);
                            }
                        }
                    } else {
                        if (!$error) {
                            $error = "Пользователь не найден.";
                        }
                    }
                }
            }
        }
    }
}

// Get user info for method selection if email is provided
$userForMethod = null;
// $prefillEmail уже инициализирован в начале файла и может быть установлен в POST-обработке
if (!empty($_GET['email'])) {
    $email = trim($_GET['email']);
    if (empty($prefillEmail)) {
        $prefillEmail = $email; // Устанавливаем только если не было установлено в POST
    }
    $stmt = $conn->prepare("SELECT id, email, telegram_id FROM usersff WHERE email = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $userForMethod = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        // Check if user has active password reset code
        if ($userForMethod) {
            // Check new method first: password_reset_codes table
            $stmt = $conn->prepare("SELECT id FROM password_reset_codes WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW() AND (blocked_until IS NULL OR blocked_until <= NOW()) ORDER BY created_at DESC LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $userForMethod['id']);
                $stmt->execute();
                $result = $stmt->get_result();
                $hasActiveCode = $result->num_rows > 0;
                $stmt->close();
                
                // If no active code in new table, check old method
                if (!$hasActiveCode) {
                    $stmt = $conn->prepare("SELECT id FROM usersff WHERE id = ? AND reset_code IS NOT NULL AND reset_expires > NOW() LIMIT 1");
                    if ($stmt) {
                        $stmt->bind_param("i", $userForMethod['id']);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $hasActiveCode = $result->num_rows > 0;
                        $stmt->close();
                    }
                }
                
                // If active code exists, show code input form
                if ($hasActiveCode) {
                    $showCodeForm = true;
                    $info = "Код уже отправлен. Введите полученный код и новый пароль.";
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Восстановление пароля</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Fonts and icons (same as auth_form.php) -->
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #f2f6fc, #ffffff);
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .auth-buttons {
            text-align: center;
            padding: 40px;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 24px rgba(0, 0, 0, 0.1);
            color: #333;
            width: 360px;
        }
        .auth-buttons h2 {
            font-weight: 500;
            margin-bottom: 20px;
        }
        .field {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 16px;
            padding: 12px 16px;
            border: 1px solid #ddd;
            border-radius: 8px;
            background: #f9f9f9;
            transition: border 0.2s;
            height: 48px;
            box-sizing: border-box;
            position: relative;
        }
        .field:focus-within {
            border-color: #00c853;
        }
        .field i {
            font-size: 16px;
            color: #888;
            flex-shrink: 0;
        }
        .field input {
            border: none;
            background: transparent;
            outline: none;
            color: #333;
            width: 100%;
            font-size: 15px;
            padding: 0;
        }
        .field input::placeholder {
            color: #aaa;
        }
        .auth-buttons button {
            width: 100%;
            height: 50px;
            border: none;
            background: linear-gradient(45deg, #00c853, #64dd17);
            border-radius: 30px;
            color: white;
            font-weight: 600;
            font-size: 16px;
            cursor: pointer;
            margin-top: 10px;
        }
        .auth-buttons button:hover {
            background: linear-gradient(45deg, #64dd17, #00c853);
        }
        .toggle-password {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 16px;
            color: #aaa;
            cursor: pointer;
        }
        .toggle-password:hover {
            color: #000;
        }
        p.message {
            margin: 10px 0;
            font-size: 14px;
        }
        p.message.error { color: #ff8a80; }
        p.message.info  { color: #4caf50; }
        .checkbox-field {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 16px;
            font-size: 14px;
            color: #555;
        }
        .checkbox-field input {
            width: auto;
            height: auto;
        }
        .method-selection {
            display: flex;
            gap: 10px;
            margin-bottom: 16px;
        }
        .method-option {
            flex: 1;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 8px;
            background: #f9f9f9;
            cursor: pointer;
            transition: all 0.2s;
        }
        .method-option:hover {
            border-color: #00c853;
        }
        .method-option input[type="radio"] {
            margin-right: 8px;
        }
        .method-option.selected {
            border-color: #00c853;
            background: #e8f5e9;
        }
    </style>
</head>
<body>
<div class="auth-buttons">
    <h2>Восстановление пароля</h2>
    <?php 
    // Show error or info message if present.
    if ($error): ?>
        <p class="message error"><?= htmlspecialchars($error) ?></p>
    <?php elseif ($info): ?>
        <p class="message info"><?= htmlspecialchars($info) ?></p>
    <?php endif; ?>
    
    <?php if (!$showCodeForm): ?>
        <!-- Recovery code request form (Step 1) -->
        <form method="post">
            <div class="field"><i class="fas fa-user"></i>
                <input type="text" name="email_or_phone" placeholder="Email или телефон" value="<?= !empty($prefillEmail) ? htmlspecialchars($prefillEmail, ENT_QUOTES, 'UTF-8') : '' ?>" required>
            </div>
            <?php 
            // Show method selection if user has telegram_id and feature is enabled
            if ($userForMethod && !empty($userForMethod['telegram_id']) && $telegramRecoveryEnabled): 
            ?>
                <p style="margin: 12px 0 8px 0; font-size: 14px; color: #64748b;">Выберите способ получения кода восстановления:</p>
                <div class="method-selection">
                    <label class="method-option <?= $selectedMethod === 'email' ? 'selected' : '' ?>">
                        <input type="radio" name="method" value="email" <?= $selectedMethod === 'email' ? 'checked' : '' ?> onchange="this.parentElement.classList.toggle('selected'); document.querySelector('.method-option:not(:has(input:checked))').classList.remove('selected');">
                        <i class="fas fa-envelope"></i> Email
                    </label>
                    <label class="method-option <?= $selectedMethod === 'telegram' ? 'selected' : '' ?>">
                        <input type="radio" name="method" value="telegram" <?= $selectedMethod === 'telegram' ? 'checked' : '' ?> onchange="this.parentElement.classList.toggle('selected'); document.querySelector('.method-option:not(:has(input:checked))').classList.remove('selected');">
                        <i class="fab fa-telegram"></i> Telegram
                    </label>
                </div>
            <?php else: ?>
                <input type="hidden" name="method" value="email">
            <?php endif; ?>
            <button type="submit">Отправить код</button>
        </form>
    <?php else: ?>
        <!-- Code + new password form (Step 2) -->
        <form method="post">
            <input type="hidden" name="email_or_phone" value="<?= !empty($prefillEmail) ? htmlspecialchars($prefillEmail, ENT_QUOTES, 'UTF-8') : (!empty($_GET['email']) ? htmlspecialchars($_GET['email'], ENT_QUOTES, 'UTF-8') : '') ?>">
            <div class="field"><i class="fas fa-key"></i>
                <input type="text" name="code" placeholder="Код из письма или Telegram" required>
            </div>
            <div class="field"><i class="fas fa-lock"></i>
                <input type="password" name="password" id="newPass" placeholder="Новый пароль" required autocomplete="off">
                <i class="fas fa-eye toggle-password" onclick="togglePassword('newPass', this)"></i>
            </div>
            <div class="field"><i class="fas fa-lock"></i>
                <input type="password" name="confirm_password" id="confirmPass" placeholder="Повторите пароль" required autocomplete="off">
                <i class="fas fa-eye toggle-password" onclick="togglePassword('confirmPass', this)"></i>
            </div>
            <label class="checkbox-field">
                <input type="checkbox" name="remember_me" value="1">
                <span>Запомнить меня на этом устройстве</span>
            </label>
            <button type="submit">Сбросить пароль</button>
        </form>
    <?php endif; ?>
</div>
<script>
// Toggle password visibility.
function togglePassword(inputId, icon) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const isVisible = input.type === 'text';
    input.type = isVisible ? 'password' : 'text';
    icon.classList.toggle('fa-eye');
    icon.classList.toggle('fa-eye-slash');
}
</script>
</body>
</html>
