<?php
/**
 * SecurityRules - applies automatic security rules based on log entries
 * Performs actions like IP blocking, user notifications, etc.
 */

class SecurityRules {
    private $conn;
    private $rateLimiter;

    public function __construct($dbConnection) {
        $this->conn = $dbConnection;
        require_once __DIR__ . '/../rate_limiter.php';
        $this->rateLimiter = new RateLimiter($dbConnection);
    }

    /**
     * Gets client IP address from log entry or $_SERVER
     * @param array|null $logEntry Log entry with ip_address field
     * @return string IP address or empty string
     */
    private function getIpFromLog(?array $logEntry): string {
        if ($logEntry !== null && !empty($logEntry['ip_address'])) {
            return $logEntry['ip_address'];
        }

        $headers = [
            'HTTP_CF_CONNECTING_IP',
            'HTTP_X_REAL_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        ];

        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ip = trim($_SERVER[$header]);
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
     * Blocks IP address by creating/updating rate limit entry
     * @param string $ipAddress IP address to block
     * @param string $action Action name
     * @param int $blockMinutes Block duration in minutes
     * @return bool True on success
     */
    private function blockIp(string $ipAddress, string $action, int $blockMinutes = 60): bool {
        if (empty($ipAddress)) {
            return false;
        }

        try {
            // Create or update rate limit entry to block IP
            $blockedUntil = date('Y-m-d H:i:s', time() + ($blockMinutes * 60));
            $now = date('Y-m-d H:i:s');
            
            $stmt = $this->conn->prepare("
                INSERT INTO rate_limits (identifier, action, attempts, first_attempt, last_attempt, blocked_until)
                VALUES (?, ?, 999, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    blocked_until = VALUES(blocked_until),
                    attempts = 999,
                    last_attempt = VALUES(last_attempt)
            ");
            
            if ($stmt) {
                $stmt->bind_param('sssss', $ipAddress, $action, $now, $now, $blockedUntil);
                $stmt->execute();
                $stmt->close();
                return true;
            }
            
            return false;
        } catch (Exception $e) {
            error_log('SecurityRules: Failed to block IP ' . $ipAddress . ': ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Sends notification to admins via Telegram
     * @param string $message Notification message
     * @param string $severity Severity level
     * @param string|null $category Event category
     * @return void
     */
    private function notifyAdmins(string $message, string $severity = 'high', ?string $category = null): void {
        $telegramNotifierFile = __DIR__ . '/telegram_notifier.php';
        if (file_exists($telegramNotifierFile)) {
            require_once $telegramNotifierFile;
            if (class_exists('TelegramNotifier')) {
                try {
                    $notifier = new TelegramNotifier($this->conn);
                    $notifier->sendToAdmins($message, $severity, $category);
                } catch (Exception $e) {
                    error_log('SecurityRules: Failed to send Telegram notification: ' . $e->getMessage());
                }
            }
        }
    }

    /**
     * Applies security rules based on log entry
     * @param array $logEntry Log entry from system_logs table
     * @return array Result with 'actions_taken' array
     */
    public function applyRules(array $logEntry): array {
        $actionsTaken = [];
        $type = $logEntry['type'] ?? '';
        $category = $logEntry['category'] ?? null;
        $severity = $logEntry['severity'] ?? 'medium';
        $message = $logEntry['message'] ?? '';
        $ipAddress = $this->getIpFromLog($logEntry);
        $userId = isset($logEntry['user_id']) && $logEntry['user_id'] !== null ? (int)$logEntry['user_id'] : null;

        // Rule 1: Multiple failed login attempts - block IP
        if ($category === 'security' && (strpos($message, 'failed login') !== false || strpos($message, 'Multiple failed login attempts') !== false)) {
            if (!empty($ipAddress)) {
                // Check current failed attempts count
                $checkResult = $this->rateLimiter->check($ipAddress, 'login', 10, 15, 60);
                if (!$checkResult['allowed']) {
                    // Already blocked by RateLimiter, but we can extend the block
                    $this->blockIp($ipAddress, 'login', 120); // Block for 2 hours
                    $actionsTaken[] = 'ip_blocked';
                    
                    $notifyMessage = "IP адрес {$ipAddress} заблокирован на 2 часа из-за множественных неудачных попыток входа.";
                    $this->notifyAdmins($notifyMessage, 'high', 'security');
                    $actionsTaken[] = 'admin_notified';
                }
            }
        }

        // Rule 2: SQL injection or XSS detected - block IP and notify
        if ($category === 'security' && (strpos($message, 'SQL injection') !== false || strpos($message, 'XSS') !== false || strpos($message, 'attack pattern') !== false)) {
            if (!empty($ipAddress)) {
                // Block IP for 24 hours
                $this->blockIp($ipAddress, 'security_attack', 1440);
                $actionsTaken[] = 'ip_blocked';
                
                $notifyMessage = "Обнаружена попытка атаки (SQL injection/XSS) с IP {$ipAddress}. IP заблокирован на 24 часа.\n\nСообщение: " . mb_substr($message, 0, 200);
                $this->notifyAdmins($notifyMessage, 'critical', 'security');
                $actionsTaken[] = 'admin_notified';
            }
        }

        // Rule 3: Critical errors - notify admins
        if ($type === 'error' && $severity === 'critical') {
            $notifyMessage = "Критическая ошибка системы:\n\n" . mb_substr($message, 0, 300);
            $this->notifyAdmins($notifyMessage, 'critical', null);
            $actionsTaken[] = 'admin_notified';
        }

        // Rule 4: Unauthorized access attempts - notify and potentially block
        if ($category === 'security' && strpos($message, 'Unauthorized access') !== false) {
            if (!empty($ipAddress)) {
                // Check if this is a repeated pattern
                $checkResult = $this->rateLimiter->check($ipAddress, 'unauthorized_access', 5, 60, 60);
                if (!$checkResult['allowed']) {
                    // Block IP for 1 hour after 5 unauthorized access attempts
                    $this->blockIp($ipAddress, 'unauthorized_access', 60);
                    $actionsTaken[] = 'ip_blocked';
                }
                
                $notifyMessage = "Попытка несанкционированного доступа:\n\n" . mb_substr($message, 0, 300) . "\n\nIP: {$ipAddress}";
                $this->notifyAdmins($notifyMessage, 'high', 'security');
                $actionsTaken[] = 'admin_notified';
            }
        }

        // Rule 5: Anomalous user activity - notify admins
        if ($category === 'security' && strpos($message, 'Anomalous activity') !== false) {
            if ($userId !== null && $userId > 0) {
                $notifyMessage = "Обнаружена аномальная активность пользователя:\n\n" . mb_substr($message, 0, 300) . "\n\nUser ID: {$userId}";
                $this->notifyAdmins($notifyMessage, 'medium', 'security');
                $actionsTaken[] = 'admin_notified';
            }
        }

        return [
            'actions_taken' => $actionsTaken,
            'ip_blocked' => in_array('ip_blocked', $actionsTaken, true),
            'admin_notified' => in_array('admin_notified', $actionsTaken, true)
        ];
    }

    /**
     * Checks if IP should be blocked based on recent security events
     * @param string $ipAddress IP address to check
     * @param int $timeWindowMinutes Time window in minutes (default: 60)
     * @param int $maxSecurityEvents Maximum security events allowed (default: 5)
     * @return bool True if IP should be blocked
     */
    public function shouldBlockIp(string $ipAddress, int $timeWindowMinutes = 60, int $maxSecurityEvents = 5): bool {
        if (empty($ipAddress)) {
            return false;
        }

        // Check if extended columns exist
        $columnsExist = checkExtendedColumns($this->conn);
        if (!$columnsExist) {
            return false;
        }

        $sql = "SELECT COUNT(*) as event_count 
                FROM system_logs 
                WHERE ip_address = ? 
                AND category = 'security' 
                AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)";
        
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("si", $ipAddress, $timeWindowMinutes);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $eventCount = (int)($row['event_count'] ?? 0);
        $stmt->close();

        return $eventCount >= $maxSecurityEvents;
    }
}

/**
 * Checks if extended columns exist in system_logs table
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
