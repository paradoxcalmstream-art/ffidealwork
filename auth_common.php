<?php
/**
 * Common helper functions for authentication.
 */

if (!function_exists('normalizePhone')) {
    /**
     * Normalizes phone number to format +7XXXXXXXXXX (11 characters: +7 + 10 digits).
     * Первая цифра после +7 всегда должна быть 9 (российские мобильные номера).
     * Handles formats: 89289500400, 79289500400, 9289500400, +79289500400
     */
    function normalizePhone(string $phone): string
    {
        $phone = trim($phone);
        if ($phone === '') {
            return '';
        }

        // If already in correct format +79289500400 - return as is (проверяем, что первая цифра - 9)
        if (preg_match('/^\+79[0-9]{9}$/', $phone)) {
            return $phone;
        }

        // Remove all non-digit characters
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits === '') {
            return '';
        }

        $digitsLength = strlen($digits);

        // 10 digits: только номера, начинающиеся с 9 (российские мобильные номера)
        if ($digitsLength === 10 && $digits[0] === '9') {
            return '+7' . $digits;
        }

        // 11 digits: leading 7/8 converted to format +7XXXXXXXXXX (проверяем, что вторая цифра - 9)
        if ($digitsLength === 11 && ($digits[0] === '8' || $digits[0] === '7')) {
            $afterPrefix = substr($digits, 1);
            // Проверяем, что после удаления первой цифры номер начинается с 9
            if (strlen($afterPrefix) === 10 && $afterPrefix[0] === '9') {
                return '+7' . $afterPrefix;
            }
        }

        // If format not recognized - return empty string
        return '';
    }
}

if (!function_exists('usersffHasColumn')) {
    /**
     * Checks if column exists in usersff table (with caching).
     */
    function usersffHasColumn(mysqli $conn, string $column): bool
    {
        static $cache = [];
        if (array_key_exists($column, $cache)) {
            return $cache[$column];
        }
        $colEsc = $conn->real_escape_string($column);
        $res = $conn->query("SHOW COLUMNS FROM usersff LIKE '{$colEsc}'");
        $cache[$column] = $res && $res->num_rows > 0;
        if ($res instanceof mysqli_result) {
            $res->free();
        }
        return $cache[$column];
    }
}

if (!function_exists('ff_update_last_login')) {
    /**
     * Updates last_login field for user, if column is available.
     */
    function ff_update_last_login(mysqli $conn, int $userId): void
    {
        if (!usersffHasColumn($conn, 'last_login')) {
            return;
        }

        $stmt = $conn->prepare('UPDATE usersff SET last_login = NOW() WHERE id = ?');
        if (!$stmt) {
            return;
        }

        $stmt->bind_param('i', $userId);
        // Обработка ошибки 1615
        $maxAttempts = 3;
        $executeSuccess = false;
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                $stmt->close();
                $stmt = $conn->prepare('UPDATE usersff SET last_login = NOW() WHERE id = ?');
                if (!$stmt) break;
                $stmt->bind_param('i', $userId);
            }
            $executeSuccess = $stmt->execute();
            if ($executeSuccess) break;
            if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
            break;
        }
        $stmt->close();
    }
}

if (!function_exists('ensureLoginCodesTableExists')) {
    /**
     * Ensures login codes table exists.
     * On first call reads SQL from sql/create_login_codes_table.sql and executes it.
     */
    function ensureLoginCodesTableExists(mysqli $conn): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }

        $checked = true;

        $res = $conn->query("SHOW TABLES LIKE 'login_codes'");
        $exists = $res instanceof mysqli_result && $res->num_rows > 0;
        if ($res instanceof mysqli_result) {
            $res->free();
        }

        if ($exists) {
            return;
        }

        $sqlPath = __DIR__ . '/sql/create_login_codes_table.sql';
        if (!is_file($sqlPath) || !is_readable($sqlPath)) {
            error_log('Failed to read login_codes migration file: ' . $sqlPath);
            return;
        }

        $sql = file_get_contents($sqlPath);
        if ($sql === false) {
            error_log('Failed to load login_codes SQL migration: ' . $sqlPath);
            return;
        }

        if (!$conn->multi_query($sql)) {
            error_log('Error executing login_codes migration: ' . $conn->error);
            return;
        }

        do {
            if ($result = $conn->store_result()) {
                $result->free();
            }
        } while ($conn->more_results() && $conn->next_result());
    }
}

if (!function_exists('findUserByIdentifier')) {
    /**
     * Searches for user by email, phone or username.
     * Returns array: [user|null, normalized phone, match field].
     */
    function findUserByIdentifier(mysqli $conn, string $identifier): array
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return [null, null, null];
        }

        $email = null;
        $phone = null;
        $username = null;
        $normalizedPhone = null;
        $detectedType = 'username';

        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $email = $identifier;
            $detectedType = 'email';
        } else {
            $normalizedPhone = normalizePhone($identifier);
            if ($normalizedPhone !== '') {
                $phone = $normalizedPhone;
                $detectedType = 'phone';
            } else {
                $username = $identifier;
            }
        }

        $phoneParam = $phone;
        $emailParam = $email;
        $usernameParam = $username;

        $usernameColumn = 'username';
        if (!usersffHasColumn($conn, $usernameColumn) && usersffHasColumn($conn, 'login')) {
            $usernameColumn = 'login';
        }

        // Search by normalized phone
        if ($phone !== null) {
            $stmt = $conn->prepare("SELECT * FROM usersff WHERE phone = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('s', $phoneParam);
                // Обработка ошибки 1615
                $maxAttempts = 3;
                $executeSuccess = false;
                for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                    if ($attempt > 0) {
                        $stmt->close();
                        $stmt = $conn->prepare("SELECT * FROM usersff WHERE phone = ? LIMIT 1");
                        if (!$stmt) break;
                        $stmt->bind_param('s', $phoneParam);
                    }
                    $executeSuccess = $stmt->execute();
                    if ($executeSuccess) break;
                    if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
                    break;
                }
                if ($executeSuccess) {
                    $res = $stmt->get_result();
                    $user = $res ? $res->fetch_assoc() : null;
                } else {
                    $user = null;
                }
                $stmt->close();
                
                if ($user) {
                    return [$user, $normalizedPhone, $detectedType];
                }
            }
            
            // If not found by normalized - try search by alternative formats (backward compatibility)
            // Generate alternative formats for search
            $digits = preg_replace('/\D+/', '', $normalizedPhone);
            if (strlen($digits) === 11 && $digits[0] === '7') {
                $altFormats = [
                    '8' . substr($digits, 1),  // 89289500400
                    $digits,                    // 79289500400
                    substr($digits, 1)          // 9289500400
                ];
                
                // Add original format if it was entered by user (for format 87996311715)
                $originalDigits = preg_replace('/\D+/', '', $identifier);
                if (strlen($originalDigits) === 11 && $originalDigits[0] === '8') {
                    $altFormats[] = $originalDigits; // 87996311715 (original format)
                }
                
                foreach ($altFormats as $altFormat) {
                    $stmt = $conn->prepare("SELECT * FROM usersff WHERE phone = ? LIMIT 1");
                    if ($stmt) {
                        $stmt->bind_param('s', $altFormat);
                        // Обработка ошибки 1615
                        $maxAttempts = 3;
                        $executeSuccess = false;
                        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                            if ($attempt > 0) {
                                $stmt->close();
                                $stmt = $conn->prepare("SELECT * FROM usersff WHERE phone = ? LIMIT 1");
                                if (!$stmt) break;
                                $stmt->bind_param('s', $altFormat);
                            }
                            $executeSuccess = $stmt->execute();
                            if ($executeSuccess) break;
                            if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
                            break;
                        }
                        if ($executeSuccess) {
                            $res = $stmt->get_result();
                            $user = $res ? $res->fetch_assoc() : null;
                        } else {
                            $user = null;
                        }
                        $stmt->close();
                        
                        if ($user) {
                            // Update phone in DB to normalized format
                            $updateStmt = $conn->prepare("UPDATE usersff SET phone = ? WHERE id = ? LIMIT 1");
                            if ($updateStmt) {
                                $updateStmt->bind_param('si', $normalizedPhone, $user['id']);
                                // Обработка ошибки 1615 для UPDATE
                                $updateMaxAttempts = 3;
                                $updateSuccess = false;
                                for ($updateAttempt = 0; $updateAttempt < $updateMaxAttempts; $updateAttempt++) {
                                    if ($updateAttempt > 0) {
                                        $updateStmt->close();
                                        $updateStmt = $conn->prepare("UPDATE usersff SET phone = ? WHERE id = ? LIMIT 1");
                                        if (!$updateStmt) break;
                                        $updateStmt->bind_param('si', $normalizedPhone, $user['id']);
                                    }
                                    $updateSuccess = $updateStmt->execute();
                                    if ($updateSuccess) break;
                                    if ($updateStmt->errno == 1615 && $updateAttempt < $updateMaxAttempts - 1) continue;
                                    break;
                                }
                                $updateStmt->close();
                            }
                            return [$user, $normalizedPhone, $detectedType];
                        }
                    }
                }
            }
        }

        // Search by email or username
        $stmt = $conn->prepare("SELECT * FROM usersff WHERE (email = ? OR {$usernameColumn} = ?) LIMIT 1");
        if (!$stmt) {
            return [null, $normalizedPhone, $detectedType];
        }

        $stmt->bind_param('ss', $emailParam, $usernameParam);
        // Обработка ошибки 1615
        $maxAttempts = 3;
        $executeSuccess = false;
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                $stmt->close();
                $stmt = $conn->prepare("SELECT * FROM usersff WHERE (email = ? OR {$usernameColumn} = ?) LIMIT 1");
                if (!$stmt) break;
                $stmt->bind_param('ss', $emailParam, $usernameParam);
            }
            $executeSuccess = $stmt->execute();
            if ($executeSuccess) break;
            if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
            break;
        }
        if ($executeSuccess) {
            $res = $stmt->get_result();
            $user = $res ? $res->fetch_assoc() : null;
        } else {
            $user = null;
        }
        $stmt->close();

        return [$user, $normalizedPhone, $detectedType];
    }
}

if (!function_exists('ff_get_role_targets')) {
    /**
     * Returns mapping of roles to target pages after authentication.
     */
    function ff_get_role_targets(): array
    {
        return [
            'accountant' => '/accountant/index.php',
            'client' => '/client/index.php',
            'deliverer' => '/deliver/index.php',
            'driver' => '/driver/index.php',
            'receiver' => '/receiver/index.php',
            'admin' => '/index.php',
        ];
    }
}

if (!function_exists('ff_ensure_session_started')) {
    /**
     * Ensures session is started (used for storing rate limit data).
     */
    function ff_ensure_session_started(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }
}

if (!function_exists('ff_resend_verification')) {
    /**
     * Resends verification email with rate limiting by user and IP.
     *
     * @return array{status: 'ok'|'error', message: string}
     */
    function ff_resend_verification(mysqli $conn, array $user, string $ip = ''): array
    {
        if (!isset($user['id'])) {
            return ['status' => 'error', 'message' => 'User not found.'];
        }

        if (!isset($user['email']) || trim((string)$user['email']) === '') {
            return ['status' => 'error', 'message' => 'User email is not set.'];
        }

        if (isset($user['is_verified']) && (int)$user['is_verified'] === 1) {
            return ['status' => 'error', 'message' => 'Account is already verified.'];
        }

        ff_ensure_session_started();

        $limit = 3;
        $window = 15 * 60; // 15 minutes
        $now = time();

        if (!isset($_SESSION['verify_resend_rate'])) {
            $_SESSION['verify_resend_rate'] = [];
        }

        $storage =& $_SESSION['verify_resend_rate'];
        $keys = ['user:' . (int)$user['id']];
        if ($ip !== '') {
            $keys[] = 'ip:' . $ip;
        }

        foreach ($keys as $key) {
            if (!isset($storage[$key]) || $storage[$key]['reset_at'] <= $now) {
                $storage[$key] = ['count' => 0, 'reset_at' => $now + $window];
            }

            if ($storage[$key]['count'] >= $limit) {
                return ['status' => 'error', 'message' => 'Too many requests. Please try later.'];
            }
        }

        $token = bin2hex(random_bytes(16));
        $stmt = $conn->prepare('UPDATE usersff SET verify_token = ?, is_verified = 0 WHERE id = ?');
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Failed to update verification token.'];
        }

        $stmt->bind_param('si', $token, $user['id']);
        try {
            if (!$stmt->execute()) {
                $stmt->close();
                return ['status' => 'error', 'message' => 'Failed to update verification token.'];
            }
        } catch (mysqli_sql_exception $e) {
            // Обработка ошибки 1615: Prepared statement needs to be re-prepared
            if ($e->getCode() == 1615) {
                $stmt->close();
                $stmt = $conn->prepare('UPDATE usersff SET verify_token = ?, is_verified = 0 WHERE id = ?');
                if ($stmt) {
                    $stmt->bind_param('si', $token, $user['id']);
                    try {
                        if (!$stmt->execute()) {
                            $stmt->close();
                            return ['status' => 'error', 'message' => 'Failed to update verification token.'];
                        }
                    } catch (mysqli_sql_exception $e2) {
                        $stmt->close();
                        error_log('auth_common.php ff_resend_verification: Failed after reprepare: ' . $e2->getMessage());
                        return ['status' => 'error', 'message' => 'Failed to update verification token.'];
                    }
                } else {
                    return ['status' => 'error', 'message' => 'Failed to update verification token.'];
                }
            } else {
                $stmt->close();
                error_log('auth_common.php ff_resend_verification: ' . $e->getMessage());
                return ['status' => 'error', 'message' => 'Failed to update verification token.'];
            }
        }
        $stmt->close();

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
        $link = $scheme . '://' . $host . '/verify_email.php?token=' . urlencode($token);

        $to = $user['email'];
        $subject = 'Registration confirmation';
        $message = "Hello!\nTo confirm your registration, please follow the link:\n$link\n\nIf you did not register on our site, please ignore this email.";
        $headers = "From: FFIDEAL Авторизация <verify@ffideal.ru>\r\n" . "Content-Type: text/plain; charset=UTF-8\r\n";

        $mailSent = mail($to, $subject, $message, $headers);
        if (!$mailSent) {
            return ['status' => 'error', 'message' => 'Failed to send email. Please try later.'];
        }

        foreach ($keys as $key) {
            $storage[$key]['count']++;
            $storage[$key]['reset_at'] = $now + $window;
        }

        return ['status' => 'ok', 'message' => 'Link sent again'];
    }
}

if (!function_exists('isFeatureEnabled')) {
    /**
     * Checks if a feature flag is enabled.
     * Uses settings table to get feature flag value.
     * 
     * @param mysqli $conn Database connection
     * @param string $featureName Feature flag name (e.g., 'telegram_link_enabled')
     * @param string $defaultValue Default value if flag not set ('1' for enabled, '0' for disabled)
     * @return bool True if feature is enabled, false otherwise
     */
    function isFeatureEnabled($conn, $featureName, $defaultValue = '1') {
        // Check if settings table exists
        $tableCheck = $conn->query("SHOW TABLES LIKE 'settings'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            // If settings table doesn't exist, return default value
            return $defaultValue === '1';
        }
        if ($tableCheck) {
            $tableCheck->close();
        }
        
        // Get setting value
        $value = '';
        $query = 'SELECT `value` FROM `settings` WHERE `name` = ? LIMIT 1';
        if ($stmt = $conn->prepare($query)) {
            $stmt->bind_param('s', $featureName);
            // Обработка ошибки 1615
            $maxAttempts = 3;
            $executeSuccess = false;
            for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                if ($attempt > 0) {
                    $stmt->close();
                    $stmt = $conn->prepare($query);
                    if (!$stmt) break;
                    $stmt->bind_param('s', $featureName);
                }
                $executeSuccess = $stmt->execute();
                if ($executeSuccess) break;
                if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
                break;
            }
            if ($executeSuccess) {
                $stmt->bind_result($value);
                if (!$stmt->fetch()) {
                    $value = '';
                }
            }
            $stmt->close();
        }
        
        // Return default if value not set, otherwise return true if value is '1'
        return $value !== '' ? ($value === '1') : ($defaultValue === '1');
    }
}

if (!function_exists('validatePasswordComplexity')) {
    /**
     * Validates password complexity requirements.
     * 
     * @param string $password Password to validate
     * @return array ['valid' => bool, 'error' => string|null] Returns validation result
     */
    function validatePasswordComplexity(string $password): array
    {
        // Check minimum length (8 characters)
        if (strlen($password) < 8) {
            return [
                'valid' => false,
                'error' => 'Пароль должен быть не менее 8 символов'
            ];
        }

        // Check for letters and numbers
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return [
                'valid' => false,
                'error' => 'Пароль должен содержать буквы и цифры'
            ];
        }

        return ['valid' => true, 'error' => null];
    }
}
