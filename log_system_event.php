<?php
// log_system_event.php
// Enhanced system event logging with extended context information
require_once 'db_connection.php';

/**
 * Gets client IP address from various headers
 * @return string IP address or empty string
 */
function getClientIp(): string {
    $headers = [
        'HTTP_CF_CONNECTING_IP',      // Cloudflare
        'HTTP_X_REAL_IP',             // Nginx
        'HTTP_X_FORWARDED_FOR',       // Standard proxy header
        'HTTP_X_FORWARDED',
        'HTTP_X_CLUSTER_CLIENT_IP',
        'HTTP_FORWARDED_FOR',
        'HTTP_FORWARDED',
        'REMOTE_ADDR'
    ];

    foreach ($headers as $header) {
        if (!empty($_SERVER[$header])) {
            $ip = trim($_SERVER[$header]);
            
            // X-Forwarded-For may contain multiple IPs separated by comma
            if (strpos($ip, ',') !== false) {
                $ips = explode(',', $ip);
                $ip = trim($ips[0]);
            }
            
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    
    return '';
}

/**
 * Logs system event with extended context information
 * @param string $type Event type: 'error', 'warning', 'info'
 * @param string $message Event message
 * @param mysqli $conn Database connection
 * @param array $options Additional options:
 *   - user_id: User ID (default: from session if available)
 *   - ip_address: IP address (default: auto-detect from $_SERVER)
 *   - user_agent: User agent (default: from $_SERVER)
 *   - request_uri: Request URI (default: from $_SERVER)
 *   - request_method: HTTP method (default: from $_SERVER)
 *   - severity: 'low', 'medium', 'high', 'critical' (default: 'medium')
 *   - category: Event category (default: null)
 */
function log_system_event($type, $message, $conn, $options = []) {
    // Extract user_id from session if not provided
    $userId = $options['user_id'] ?? null;
    if ($userId === null && session_status() === PHP_SESSION_ACTIVE) {
        $userId = $_SESSION['user_id'] ?? null;
    }
    if ($userId !== null) {
        $userId = (int)$userId;
        if ($userId <= 0) {
            $userId = null;
        }
    }

    // Extract IP address
    $ipAddress = $options['ip_address'] ?? null;
    if ($ipAddress === null || $ipAddress === '') {
        $ipAddress = getClientIp();
    }
    if ($ipAddress === '') {
        $ipAddress = null;
    }

    // Extract user agent
    $userAgent = $options['user_agent'] ?? null;
    if ($userAgent === null) {
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
    }
    if ($userAgent !== null && $userAgent === '') {
        $userAgent = null;
    }

    // Extract request URI
    $requestUri = $options['request_uri'] ?? null;
    if ($requestUri === null) {
        $requestUri = $_SERVER['REQUEST_URI'] ?? null;
    }
    if ($requestUri !== null && $requestUri === '') {
        $requestUri = null;
    }
    // Limit request_uri length to 500 characters
    if ($requestUri !== null && strlen($requestUri) > 500) {
        $requestUri = substr($requestUri, 0, 497) . '...';
    }

    // Extract request method
    $requestMethod = $options['request_method'] ?? null;
    if ($requestMethod === null) {
        $requestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    }
    if ($requestMethod !== null && $requestMethod === '') {
        $requestMethod = null;
    }

    // Extract severity (default: 'medium')
    $severity = $options['severity'] ?? 'medium';
    if (!in_array($severity, ['low', 'medium', 'high', 'critical'], true)) {
        $severity = 'medium';
    }

    // Extract category
    $category = $options['category'] ?? null;
    if ($category !== null && $category === '') {
        $category = null;
    }

    // Check if extended columns exist
    $columnsExist = checkExtendedColumns($conn);
    $logId = null;
    
    if ($columnsExist) {
        // Insert with extended columns
        $sql = "INSERT INTO system_logs (type, severity, category, message, user_id, ip_address, user_agent, request_uri, request_method) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("ssssissss", 
                $type, 
                $severity, 
                $category, 
                $message, 
                $userId, 
                $ipAddress, 
                $userAgent, 
                $requestUri, 
                $requestMethod
            );
            $stmt->execute();
            $logId = $conn->insert_id;
            $stmt->close();
        }
    } else {
        // Fallback to old format for backward compatibility
        $stmt = $conn->prepare("INSERT INTO system_logs (type, message) VALUES (?, ?)");
        if ($stmt) {
            $stmt->bind_param("ss", $type, $message);
            $stmt->execute();
            $logId = $conn->insert_id;
            $stmt->close();
        }
    }

    // Apply security rules if log entry was created and it's a security event or critical error
    if ($logId !== null && ($category === 'security' || ($type === 'error' && $severity === 'critical'))) {
        $securityRulesFile = __DIR__ . '/lib/security_rules.php';
        if (file_exists($securityRulesFile)) {
            require_once $securityRulesFile;
            if (class_exists('SecurityRules')) {
                try {
                    // Fetch the log entry we just created
                    $fetchSql = "SELECT * FROM system_logs WHERE id = ?";
                    $fetchStmt = $conn->prepare($fetchSql);
                    if ($fetchStmt) {
                        $fetchStmt->bind_param("i", $logId);
                        $fetchStmt->execute();
                        $fetchResult = $fetchStmt->get_result();
                        $logEntry = $fetchResult->fetch_assoc();
                        $fetchStmt->close();
                        
                        if ($logEntry) {
                            $securityRules = new SecurityRules($conn);
                            $securityRules->applyRules($logEntry);
                        }
                    }
                } catch (Exception $e) {
                    // Silently fail - don't break logging
                    error_log('SecurityRules apply failed: ' . $e->getMessage());
                }
            }
        }
    }

    // Send Telegram notifications for errors and security events
    if ($type === 'error' && ($severity === 'high' || $severity === 'critical')) {
        // Try to load TelegramNotifier
        $telegramNotifierFile = __DIR__ . '/lib/telegram_notifier.php';
        if (file_exists($telegramNotifierFile)) {
            require_once $telegramNotifierFile;
            if (class_exists('TelegramNotifier')) {
                try {
                    $notifier = new TelegramNotifier($conn);
                    $notifier->sendToAdmins($message, $severity, $category);
                } catch (Exception $e) {
                    // Silently fail - don't break logging
                }
            }
        }
    }
    
    // Send Telegram notifications for security events regardless of severity
    if ($category === 'security') {
        $telegramNotifierFile = __DIR__ . '/lib/telegram_notifier.php';
        if (file_exists($telegramNotifierFile)) {
            require_once $telegramNotifierFile;
            if (class_exists('TelegramNotifier')) {
                try {
                    $notifier = new TelegramNotifier($conn);
                    $notifier->sendToAdmins($message, $severity, $category);
                } catch (Exception $e) {
                    // Silently fail - don't break logging
                }
            }
        }
    }
    
    // Legacy notification logic (keep for backward compatibility)
    if ($type === 'error') {
        // Get all admins
        $admins = $conn->query("SELECT id FROM usersff WHERE role = 'admin'");
        if ($admins) {
            while ($row = $admins->fetch_assoc()) {
                $adminId = (int)$row['id'];
                $msg = "🚨 Ошибка: " . mb_substr($message, 0, 255);

                $notify = curl_init(__DIR__ . '/notify_user.php');
                curl_setopt_array($notify, [
                    CURLOPT_POST => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                    CURLOPT_POSTFIELDS => json_encode([
                        'user_id' => $adminId,
                        'message' => $msg
                    ])
                ]);
                curl_exec($notify);
                curl_close($notify);
            }
            $admins->free();
        }
    }
}

/**
 * Checks if extended columns exist in system_logs table
 * @param mysqli $conn Database connection
 * @return bool True if extended columns exist
 */
function checkExtendedColumns(mysqli $conn): bool {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $requiredColumns = ['user_id', 'ip_address', 'severity', 'category'];
    $existingColumns = [];

    $stmt = $conn->prepare("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'system_logs' AND COLUMN_NAME IN (?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("ssss", ...$requiredColumns);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $existingColumns[] = $row['COLUMN_NAME'];
        }
        $stmt->close();
    }

    $cache = count($existingColumns) === count($requiredColumns);
    return $cache;
}
