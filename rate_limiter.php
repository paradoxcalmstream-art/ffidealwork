<?php
/**
 * Rate limiter for basic brute-force protection.
 */

class RateLimiter {
    private $conn;
    private $tableName = 'rate_limits';

    public function __construct($dbConnection) {
        $this->conn = $dbConnection;
        $this->createTableIfNotExists();
    }

    private function createTableIfNotExists() {
        $sql = "CREATE TABLE IF NOT EXISTS `{$this->tableName}` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `identifier` VARCHAR(255) NOT NULL,
            `action` VARCHAR(50) NOT NULL,
            `attempts` INT DEFAULT 1,
            `first_attempt` DATETIME NOT NULL,
            `last_attempt` DATETIME NOT NULL,
            `blocked_until` DATETIME NULL,
            UNIQUE KEY `unique_action` (`identifier`, `action`),
            INDEX `idx_blocked` (`blocked_until`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $this->conn->query($sql);
    }

    /**
     * Main rate limiting check.
     * @param string $identifier IP or user identifier
     * @param string $action Action name (login, register, etc.)
     * @param int $maxAttempts Max attempts within the time window
     * @param int $windowMinutes Sliding window in minutes
     * @param int $blockMinutes Block duration in minutes
     * @return array ['allowed' => bool, 'remaining' => int, 'blocked_until' => string|null]
     */
    public function check($identifier, $action, $maxAttempts = 5, $windowMinutes = 15, $blockMinutes = 15) {
        $this->cleanup(); // Remove old records.

        $stmt = $this->conn->prepare("
            SELECT attempts, first_attempt, blocked_until
            FROM {$this->tableName}
            WHERE identifier = ? AND action = ?
        ");
        $stmt->bind_param('ss', $identifier, $action);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        $now = date('Y-m-d H:i:s');

        // Still blocked.
        if ($row && $row['blocked_until'] && $row['blocked_until'] > $now) {
            return [
                'allowed' => false,
                'remaining' => 0,
                'blocked_until' => $row['blocked_until'],
                'message' => 'Слишком много попыток. Попробуйте через ' . $this->getMinutesUntil($row['blocked_until']) . ' минут'
            ];
        }

        // New window: reset counters.
        if (!$row || $this->isWindowExpired($row['first_attempt'], $windowMinutes)) {
            $this->reset($identifier, $action);
            $this->increment($identifier, $action);
            return [
                'allowed' => true,
                'remaining' => $maxAttempts - 1,
                'blocked_until' => null
            ];
        }

        // Limit exceeded: block.
        if ($row['attempts'] >= $maxAttempts) {
            $blockedUntil = date('Y-m-d H:i:s', strtotime("+{$blockMinutes} minutes"));
            $this->block($identifier, $action, $blockedUntil);
            return [
                'allowed' => false,
                'remaining' => 0,
                'blocked_until' => $blockedUntil,
                'message' => "Превышен лимит попыток. Заблокировано на {$blockMinutes} минут"
            ];
        }

        // Count current attempt.
        $this->increment($identifier, $action);
        return [
            'allowed' => true,
            'remaining' => $maxAttempts - ($row['attempts'] + 1),
            'blocked_until' => null
        ];
    }

    private function increment($identifier, $action) {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->conn->prepare("
            INSERT INTO {$this->tableName} (identifier, action, attempts, first_attempt, last_attempt)
            VALUES (?, ?, 1, ?, ?)
            ON DUPLICATE KEY UPDATE
                attempts = attempts + 1,
                last_attempt = VALUES(last_attempt)
        ");
        $stmt->bind_param('ssss', $identifier, $action, $now, $now);
        $stmt->execute();
        $stmt->close();
    }

    private function block($identifier, $action, $blockedUntil) {
        $stmt = $this->conn->prepare("
            UPDATE {$this->tableName}
            SET blocked_until = ?
            WHERE identifier = ? AND action = ?
        ");
        $stmt->bind_param('sss', $blockedUntil, $identifier, $action);
        $stmt->execute();
        $stmt->close();
    }

    public function reset($identifier, $action) {
        $stmt = $this->conn->prepare("
            DELETE FROM {$this->tableName}
            WHERE identifier = ? AND action = ?
        ");
        $stmt->bind_param('ss', $identifier, $action);
        $stmt->execute();
        $stmt->close();
    }

    private function isWindowExpired($firstAttempt, $windowMinutes) {
        $expiry = strtotime($firstAttempt) + ($windowMinutes * 60);
        return time() > $expiry;
    }

    private function getMinutesUntil($dateTime) {
        $diff = strtotime($dateTime) - time();
        return max(1, ceil($diff / 60));
    }

    /**
     * Phone-based rate limiting wrapper.
     * @param string $phone Normalized phone
     * @param string $action Action name
     * @param int $maxAttempts Max attempts within the time window
     * @param int $windowMinutes Sliding window in minutes
     * @param int $blockMinutes Block duration in minutes
     * @return array ['allowed' => bool, 'remaining' => int, 'blocked_until' => string|null]
     */
    public function checkByPhone($phone, $action, $maxAttempts = 3, $windowMinutes = 1440, $blockMinutes = 1440) {
        return $this->check('phone:' . $phone, $action, $maxAttempts, $windowMinutes, $blockMinutes);
    }

    /**
     * Email-based rate limiting wrapper.
     * @param string $email Email identifier
     * @param string $action Action name
     * @param int $maxAttempts Max attempts within the time window
     * @param int $windowMinutes Sliding window in minutes
     * @param int $blockMinutes Block duration in minutes
     * @return array ['allowed' => bool, 'remaining' => int, 'blocked_until' => string|null]
     */
    public function checkByEmail($email, $action, $maxAttempts = 3, $windowMinutes = 1440, $blockMinutes = 1440) {
        return $this->check('email:' . strtolower(trim($email)), $action, $maxAttempts, $windowMinutes, $blockMinutes);
    }

    private function cleanup() {
        // Remove entries older than 24 hours.
        $stmt = $this->conn->prepare("
            DELETE FROM {$this->tableName}
            WHERE last_attempt < DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $stmt->execute();
        $stmt->close();
    }
}

/**
 * Returns identifier used for rate limiting (IP only).
 */
function getRateLimitIdentifier() {
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ??
          $_SERVER['HTTP_X_FORWARDED_FOR'] ??
          $_SERVER['REMOTE_ADDR'] ??
          'unknown';

    // Extract client IP from X-Forwarded-For when present.
    if (strpos($ip, ',') !== false) {
        $ip = trim(explode(',', $ip)[0]);
    }

    return $ip;
}
?>
