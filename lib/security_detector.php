<?php
/**
 * SecurityDetector - detects suspicious activity patterns
 * Analyzes user activity and logs security events
 */

class SecurityDetector {
    private $conn;
    private $rateLimiter;

    public function __construct($dbConnection) {
        $this->conn = $dbConnection;
        require_once __DIR__ . '/../rate_limiter.php';
        $this->rateLimiter = new RateLimiter($dbConnection);
    }

    /**
     * Gets client IP address
     * @return string IP address or empty string
     */
    private function getClientIp(): string {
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
     * Checks for multiple failed login attempts
     * @param int|null $userId User ID (null if unknown)
     * @param string $ipAddress IP address
     * @return array Detection result with 'suspicious' flag and 'reason'
     */
    public function checkFailedLoginAttempts(?int $userId, string $ipAddress): array {
        if (empty($ipAddress)) {
            return ['suspicious' => false, 'reason' => null];
        }

        // Check rate limits for login attempts
        $rateCheck = $this->rateLimiter->check($ipAddress, 'login', 5, 15, 15);
        
        if (!$rateCheck['allowed']) {
            return [
                'suspicious' => true,
                'reason' => "Multiple failed login attempts from IP: {$ipAddress}",
                'severity' => 'high'
            ];
        }

        // Check user-specific failed attempts if user_id is known
        if ($userId !== null && $userId > 0) {
            $userRateCheck = $this->rateLimiter->check('user_id:' . $userId, 'login', 5, 15, 15);
            if (!$userRateCheck['allowed']) {
                return [
                    'suspicious' => true,
                    'reason' => "Multiple failed login attempts for user ID: {$userId}",
                    'severity' => 'high'
                ];
            }
        }

        return ['suspicious' => false, 'reason' => null];
    }

    /**
     * Checks for suspicious access patterns (unauthorized access attempts)
     * @param int|null $userId User ID
     * @param string $requestUri Request URI
     * @param string $userRole User role
     * @return array Detection result
     */
    public function checkUnauthorizedAccess(?int $userId, string $requestUri, string $userRole): array {
        // Check for admin panel access without admin role
        if (strpos($requestUri, '/admin/') !== false && $userRole !== 'admin') {
            return [
                'suspicious' => true,
                'reason' => "Unauthorized access attempt to admin panel: {$requestUri}",
                'severity' => 'high'
            ];
        }

        // Check for manager-only endpoints
        if (strpos($requestUri, '/manager/') !== false && !in_array($userRole, ['admin', 'manager'], true)) {
            return [
                'suspicious' => true,
                'reason' => "Unauthorized access attempt to manager area: {$requestUri}",
                'severity' => 'high'
            ];
        }

        return ['suspicious' => false, 'reason' => null];
    }

    /**
     * Checks for SQL injection or XSS patterns in error messages
     * @param string $errorMessage Error message
     * @return array Detection result
     */
    public function checkAttackPatterns(string $errorMessage): array {
        $suspiciousPatterns = [
            // SQL injection patterns
            '/(\b(UNION|SELECT|INSERT|UPDATE|DELETE|DROP|CREATE|ALTER|EXEC|EXECUTE)\b)/i',
            '/[\'";].*--/',
            '/\/\*.*\*\//',
            '/\bor\b.*=.*=/i',
            '/\band\b.*=.*=/i',
            
            // XSS patterns
            '/<script/i',
            '/javascript:/i',
            '/onerror=/i',
            '/onload=/i',
            '/<iframe/i',
            '/<img.*src.*javascript:/i',
        ];

        foreach ($suspiciousPatterns as $pattern) {
            if (preg_match($pattern, $errorMessage)) {
                return [
                    'suspicious' => true,
                    'reason' => "Potential SQL injection or XSS attack detected in error message",
                    'severity' => 'critical'
                ];
            }
        }

        return ['suspicious' => false, 'reason' => null];
    }

    /**
     * Checks for anomalous user activity (too many actions in short time)
     * @param int $userId User ID
     * @param int $timeWindowMinutes Time window in minutes (default: 5)
     * @param int $maxActions Maximum actions allowed (default: 50)
     * @return array Detection result
     */
    public function checkAnomalousActivity(int $userId, int $timeWindowMinutes = 5, int $maxActions = 50): array {
        // Check if user_activity_logs table exists
        $tableCheck = $this->conn->query("SHOW TABLES LIKE 'user_activity_logs'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            if ($tableCheck) {
                $tableCheck->free();
            }
            return ['suspicious' => false, 'reason' => null];
        }
        if ($tableCheck) {
            $tableCheck->free();
        }

        $stmt = $this->conn->prepare("
            SELECT COUNT(*) as action_count
            FROM user_activity_logs
            WHERE user_id = ? 
            AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
        ");
        
        if (!$stmt) {
            return ['suspicious' => false, 'reason' => null];
        }

        $stmt->bind_param("ii", $userId, $timeWindowMinutes);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $actionCount = (int)($row['action_count'] ?? 0);
        $stmt->close();

        if ($actionCount > $maxActions) {
            return [
                'suspicious' => true,
                'reason' => "Anomalous activity detected: {$actionCount} actions in last {$timeWindowMinutes} minutes for user ID: {$userId}",
                'severity' => 'medium'
            ];
        }

        return ['suspicious' => false, 'reason' => null];
    }

    /**
     * Detects suspicious activity based on context
     * @param int|null $userId User ID
     * @param string $action Action name
     * @param array $context Additional context (ip_address, request_uri, user_role, error_message, etc.)
     * @return array Detection result with 'suspicious', 'reason', 'severity'
     */
    public function detectSuspiciousActivity(?int $userId, string $action, array $context = []): array {
        $ipAddress = $context['ip_address'] ?? $this->getClientIp();
        $requestUri = $context['request_uri'] ?? ($_SERVER['REQUEST_URI'] ?? '');
        $userRole = $context['user_role'] ?? ($_SESSION['role'] ?? '');
        $errorMessage = $context['error_message'] ?? '';

        // Check failed login attempts
        if ($action === 'login' || $action === 'login_failed') {
            $check = $this->checkFailedLoginAttempts($userId, $ipAddress);
            if ($check['suspicious']) {
                return $check;
            }
        }

        // Check unauthorized access
        if (!empty($requestUri)) {
            $check = $this->checkUnauthorizedAccess($userId, $requestUri, $userRole);
            if ($check['suspicious']) {
                return $check;
            }
        }

        // Check attack patterns in error messages
        if (!empty($errorMessage)) {
            $check = $this->checkAttackPatterns($errorMessage);
            if ($check['suspicious']) {
                return $check;
            }
        }

        // Check anomalous activity for logged-in users
        if ($userId !== null && $userId > 0) {
            $check = $this->checkAnomalousActivity($userId);
            if ($check['suspicious']) {
                return $check;
            }
        }

        return ['suspicious' => false, 'reason' => null];
    }

    /**
     * Logs security event and sends notification if suspicious activity detected
     * @param int|null $userId User ID
     * @param string $action Action name
     * @param array $context Additional context
     * @return array Detection result
     */
    public function detectAndLog(?int $userId, string $action, array $context = []): array {
        $detection = $this->detectSuspiciousActivity($userId, $action, $context);
        
        if ($detection['suspicious']) {
            $reason = $detection['reason'] ?? 'Suspicious activity detected';
            $severity = $detection['severity'] ?? 'high';
            
            // Log to system_logs
            require_once __DIR__ . '/../log_system_event.php';
            $logMessage = "Security alert: {$reason}. Action: {$action}";
            if ($userId !== null) {
                $logMessage .= ", User ID: {$userId}";
            }
            
            $ipAddress = $context['ip_address'] ?? $this->getClientIp();
            $requestUri = $context['request_uri'] ?? ($_SERVER['REQUEST_URI'] ?? '');
            
            log_system_event('warning', $logMessage, $this->conn, [
                'user_id' => $userId,
                'ip_address' => $ipAddress,
                'request_uri' => $requestUri,
                'severity' => $severity,
                'category' => 'security'
            ]);
        }
        
        return $detection;
    }
}
