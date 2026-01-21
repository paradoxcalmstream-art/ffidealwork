<?php
/**
 * ActivityLogger - logs user activity to user_activity_logs table
 * Automatically extracts IP, user agent, and request information
 */

class ActivityLogger {
    private $conn;
    private $tableName = 'user_activity_logs';

    public function __construct($dbConnection) {
        $this->conn = $dbConnection;
    }

    /**
     * Gets client IP address from various headers
     * @return string IP address or empty string
     */
    private function getClientIp(): string {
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
     * Logs user activity
     * @param int $userId User ID
     * @param string $action Action name (e.g., 'page_view', 'order_create', 'status_change', 'login', 'logout')
     * @param string|null $pageUrl Page URL (default: from $_SERVER['REQUEST_URI'])
     * @param array|null $requestData Additional request data to store as JSON (default: null)
     * @return bool True on success, false on failure
     */
    public function logActivity(int $userId, string $action, ?string $pageUrl = null, ?array $requestData = null): bool {
        if ($userId <= 0) {
            return false;
        }

        // Check if table exists
        $tableCheck = $this->conn->query("SHOW TABLES LIKE '{$this->tableName}'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            if ($tableCheck) {
                $tableCheck->free();
            }
            return false;
        }
        if ($tableCheck) {
            $tableCheck->free();
        }

        // Extract page URL if not provided
        if ($pageUrl === null) {
            $pageUrl = $_SERVER['REQUEST_URI'] ?? null;
        }
        if ($pageUrl !== null && strlen($pageUrl) > 500) {
            $pageUrl = substr($pageUrl, 0, 497) . '...';
        }

        // Extract IP address
        $ipAddress = $this->getClientIp();
        if ($ipAddress === '') {
            $ipAddress = null;
        }

        // Extract user agent
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
        if ($userAgent !== null && $userAgent === '') {
            $userAgent = null;
        }

        // Extract request method
        $requestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        if ($requestMethod !== null && $requestMethod === '') {
            $requestMethod = null;
        }

        // Prepare request data JSON
        $requestDataJson = null;
        if ($requestData !== null) {
            $requestDataJson = json_encode($requestData, JSON_UNESCAPED_UNICODE);
            if ($requestDataJson === false) {
                $requestDataJson = null;
            }
        }

        // Insert into database
        $stmt = $this->conn->prepare("INSERT INTO {$this->tableName} (user_id, action, page_url, ip_address, user_agent, request_method, request_data) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("issssss", 
            $userId, 
            $action, 
            $pageUrl, 
            $ipAddress, 
            $userAgent, 
            $requestMethod, 
            $requestDataJson
        );

        $result = $stmt->execute();
        $stmt->close();

        return $result;
    }

    /**
     * Logs page view activity
     * @param int $userId User ID
     * @param string|null $pageUrl Page URL (default: from $_SERVER['REQUEST_URI'])
     * @return bool True on success, false on failure
     */
    public function logPageView(int $userId, ?string $pageUrl = null): bool {
        return $this->logActivity($userId, 'page_view', $pageUrl);
    }

    /**
     * Logs order creation
     * @param int $userId User ID
     * @param int $orderId Order ID
     * @param array|null $orderData Additional order data
     * @return bool True on success, false on failure
     */
    public function logOrderCreate(int $userId, int $orderId, ?array $orderData = null): bool {
        $requestData = [
            'order_id' => $orderId
        ];
        if ($orderData !== null) {
            $requestData = array_merge($requestData, $orderData);
        }
        return $this->logActivity($userId, 'order_create', null, $requestData);
    }

    /**
     * Logs order status change
     * @param int $userId User ID
     * @param int $orderId Order ID
     * @param string $oldStatus Old status
     * @param string $newStatus New status
     * @return bool True on success, false on failure
     */
    public function logOrderStatusChange(int $userId, int $orderId, string $oldStatus, string $newStatus): bool {
        $requestData = [
            'order_id' => $orderId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus
        ];
        return $this->logActivity($userId, 'order_status_change', null, $requestData);
    }

    /**
     * Logs login activity
     * @param int $userId User ID
     * @param bool $success Whether login was successful
     * @return bool True on success, false on failure
     */
    public function logLogin(int $userId, bool $success = true): bool {
        $action = $success ? 'login' : 'login_failed';
        $requestData = [
            'success' => $success
        ];
        return $this->logActivity($userId, $action, null, $requestData);
    }

    /**
     * Logs logout activity
     * @param int $userId User ID
     * @return bool True on success, false on failure
     */
    public function logLogout(int $userId): bool {
        return $this->logActivity($userId, 'logout');
    }
}
