<?php
/**
 * AttackerTracker - system for logging and identifying attackers
 * Collects fingerprint data, determines real IP, logs all registration attempts
 */

class AttackerTracker {
    private $conn;
    private $tableName = 'registration_attempts';

    public function __construct($dbConnection) {
        $this->conn = $dbConnection;
    }

    /**
     * Determines real IP address (considering all headers and WebRTC)
     */
    public function getRealIp($webrtcIps = []) {
        // First check WebRTC IP (most reliable way to get real IP)
        if (!empty($webrtcIps) && is_array($webrtcIps)) {
            foreach ($webrtcIps as $ip) {
                if ($this->isPublicIP($ip)) {
                    return $ip;
                }
            }
        }

        // Then check proxy headers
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
                
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }

        // Final fallback
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }

    /**
     * Checks if IP is public (not private)
     */
    private function isPublicIP($ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        
        // Check that IP is not private and not local
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    /**
     * Gets all IPs from X-Forwarded-For header
     */
    public function getForwardedIPs() {
        $forwardedFor = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        if (empty($forwardedFor)) {
            return null;
        }
        
        $ips = array_map('trim', explode(',', $forwardedFor));
        return json_encode($ips);
    }

    /**
     * Creates hash from fingerprint data
     */
    public function getFingerprintHash($fingerprintData) {
        if (empty($fingerprintData)) {
            return null;
        }

        // If fingerprint_data is JSON string, decode it
        if (is_string($fingerprintData)) {
            $data = json_decode($fingerprintData, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return null;
            }
        } else {
            $data = $fingerprintData;
        }

        // Create string from key parameters for hashing
        $hashComponents = [
            $data['screen']['width'] ?? '',
            $data['screen']['height'] ?? '',
            $data['timezone'] ?? '',
            $data['language'] ?? '',
            $data['platform'] ?? '',
            $data['hardwareConcurrency'] ?? 0,
            $data['deviceMemory'] ?? 0,
            substr($data['canvas'] ?? '', 0, 100) // First 100 characters of canvas
        ];

        $hashString = implode('|', $hashComponents);
        return hash('sha256', $hashString);
    }

    /**
     * Detects proxy/VPN by IP and headers
     */
    public function detectProxy($ip) {
        $isProxy = false;
        $isTor = false;

        // Check for Tor exit nodes (can be extended with list of known nodes)
        if ($this->isTorExitNode($ip)) {
            $isTor = true;
            $isProxy = true;
        }

        // Check for proxy headers
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR']) || 
            !empty($_SERVER['HTTP_X_REAL_IP']) || 
            !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $isProxy = true;
        }

        return [
            'is_proxy' => $isProxy,
            'is_tor' => $isTor
        ];
    }

    /**
     * Simple Tor check (can be extended with query to exit nodes list)
     */
    private function isTorExitNode($ip) {
        // Basic format check (can be extended)
        // In real system better to use API or list of known nodes
        return false;
    }

    /**
     * Gets geolocation by IP (simplified version)
     * In real system can use MaxMind GeoIP2 or other services
     */
    public function getGeoLocation($ip) {
        // Stub - in real system use GeoIP2 or API
        // Can integrate with free APIs like ipapi.co, ip-api.com
        return [
            'country_code' => null,
            'country_name' => null,
            'city' => null
        ];
    }

    /**
     * Logs registration attempt to database
     */
    public function logAttempt($data) {
        try {
            // Determine IP
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            $webrtcIps = !empty($data['webrtc_ips']) ? 
                (is_string($data['webrtc_ips']) ? json_decode($data['webrtc_ips'], true) : $data['webrtc_ips']) : 
                [];
            $realIp = $this->getRealIp($webrtcIps);
            $forwardedIps = $this->getForwardedIPs();

            // Detect proxy/VPN
            $proxyInfo = $this->detectProxy($ipAddress);

            // Get geolocation
            $geo = $this->getGeoLocation($ipAddress);

            // Create fingerprint hash
            $fingerprintHash = null;
            if (!empty($data['fingerprint_data'])) {
                $fingerprintHash = $this->getFingerprintHash($data['fingerprint_data']);
            }

            // Prepare data for insertion
            $stmt = $this->conn->prepare("
                INSERT INTO {$this->tableName} (
                    ip_address, real_ip, forwarded_ips, user_agent,
                    email, phone, first_name, last_name,
                    fingerprint_hash, screen_resolution, timezone, language, platform,
                    canvas_hash, webrtc_ips,
                    country_code, country_name, city, is_proxy, is_tor,
                    is_blocked, block_reason,
                    raw_data, form_fill_time
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $screenRes = null;
            $canvasHash = null;
            $webrtcIpsJson = null;

            if (!empty($data['fingerprint_data'])) {
                $fp = is_string($data['fingerprint_data']) ? 
                    json_decode($data['fingerprint_data'], true) : 
                    $data['fingerprint_data'];
                
                if ($fp && isset($fp['screen'])) {
                    $screenRes = ($fp['screen']['width'] ?? 0) . 'x' . ($fp['screen']['height'] ?? 0);
                }
                
                if ($fp && !empty($fp['canvas'])) {
                    $canvasHash = hash('sha256', substr($fp['canvas'], 0, 200));
                }

                if (!empty($fp['webrtc_ips']) && is_array($fp['webrtc_ips'])) {
                    $webrtcIpsJson = json_encode($fp['webrtc_ips']);
                }
            }

            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $email = $data['email'] ?? null;
            $phone = $data['phone'] ?? null;
            $firstName = $data['first_name'] ?? null;
            $lastName = $data['last_name'] ?? null;
            $timezone = null;
            $language = null;
            $platform = null;

            if (!empty($data['fingerprint_data'])) {
                $fp = is_string($data['fingerprint_data']) ? 
                    json_decode($data['fingerprint_data'], true) : 
                    $data['fingerprint_data'];
                $timezone = $fp['timezone'] ?? null;
                $language = $fp['language'] ?? null;
                $platform = $fp['platform'] ?? null;
            }

            $isBlocked = $data['is_blocked'] ?? 0;
            $blockReason = $data['block_reason'] ?? null;
            $formFillTime = !empty($data['form_fill_time']) ? (int)$data['form_fill_time'] : null;
            
            // Save all raw data in JSON
            $rawData = json_encode($data, JSON_UNESCAPED_UNICODE);

            $stmt->bind_param(
                'sssssssssssssssssssiissi',
                $ipAddress,
                $realIp,
                $forwardedIps,
                $userAgent,
                $email,
                $phone,
                $firstName,
                $lastName,
                $fingerprintHash,
                $screenRes,
                $timezone,
                $language,
                $platform,
                $canvasHash,
                $webrtcIpsJson,
                $geo['country_code'],
                $geo['country_name'],
                $geo['city'],
                $proxyInfo['is_proxy'],
                $proxyInfo['is_tor'],
                $isBlocked,
                $blockReason,
                $rawData,
                $formFillTime
            );

            $result = $stmt->execute();
            $attemptId = $stmt->insert_id;
            $stmt->close();

            return [
                'success' => $result,
                'attempt_id' => $attemptId
            ];
        } catch (Exception $e) {
            error_log("AttackerTracker::logAttempt error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Finds related registration attempts
     */
    public function findRelatedAttempts($criteria) {
        $where = [];
        $params = [];
        $types = '';

        if (!empty($criteria['fingerprint_hash'])) {
            $where[] = 'fingerprint_hash = ?';
            $params[] = $criteria['fingerprint_hash'];
            $types .= 's';
        }

        if (!empty($criteria['ip'])) {
            $where[] = '(ip_address = ? OR real_ip = ?)';
            $params[] = $criteria['ip'];
            $params[] = $criteria['ip'];
            $types .= 'ss';
        }

        if (!empty($criteria['email'])) {
            $where[] = 'email = ?';
            $params[] = $criteria['email'];
            $types .= 's';
        }

        if (!empty($criteria['phone'])) {
            $where[] = 'phone = ?';
            $params[] = $criteria['phone'];
            $types .= 's';
        }

        if (empty($where)) {
            return [];
        }

        $whereClause = implode(' OR ', $where);
        $sql = "SELECT * FROM {$this->tableName} WHERE {$whereClause} ORDER BY created_at DESC LIMIT 100";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }

        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $attempts = [];

        while ($row = $result->fetch_assoc()) {
            $attempts[] = $row;
        }

        $stmt->close();
        return $attempts;
    }

    /**
     * Checks number of registrations from same fingerprint for specified period
     * @param string $fingerprintHash - fingerprint hash
     * @param int $hours - period in hours (default 24)
     * @param bool $countSuccessfulOnly - count only successful registrations (is_blocked = 0) or all attempts
     * @return int - number of attempts
     */
    public function checkFingerprintDuplicates($fingerprintHash, $hours = 24, $countSuccessfulOnly = false) {
        if (empty($fingerprintHash)) {
            return 0;
        }

        if ($countSuccessfulOnly) {
            // Count only successful registrations (is_blocked = 0)
            $stmt = $this->conn->prepare("
                SELECT COUNT(*) as count
                FROM {$this->tableName}
                WHERE fingerprint_hash = ?
                AND is_blocked = 0
                AND created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
            ");
        } else {
            // Count all attempts (both successful and blocked)
            $stmt = $this->conn->prepare("
                SELECT COUNT(*) as count
                FROM {$this->tableName}
                WHERE fingerprint_hash = ?
                AND created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
            ");
        }
        
        if (!$stmt) {
            return 0;
        }

        $stmt->bind_param('si', $fingerprintHash, $hours);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        return (int)($row['count'] ?? 0);
    }

    /**
     * Checks history of attempts by phone and email for specified period
     * @param string $phone - phone number (normalized)
     * @param string $email - email address
     * @param int $hours - period in hours (default 24)
     * @return array - information about found attempts
     */
    public function checkPhoneEmailHistory($phone, $email, $hours = 24) {
        $result = [
            'phone_attempts' => 0,
            'email_attempts' => 0,
            'blocked_attempts' => 0,
            'has_blocked_history' => false
        ];

        if (!empty($phone)) {
            $stmt = $this->conn->prepare("
                SELECT COUNT(*) as count, SUM(CASE WHEN is_blocked = 1 THEN 1 ELSE 0 END) as blocked
                FROM {$this->tableName}
                WHERE phone = ?
                AND created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
            ");
            
            if ($stmt) {
                $stmt->bind_param('si', $phone, $hours);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res->fetch_assoc();
                $result['phone_attempts'] = (int)($row['count'] ?? 0);
                $result['blocked_attempts'] += (int)($row['blocked'] ?? 0);
                $stmt->close();
            }
        }

        if (!empty($email)) {
            $stmt = $this->conn->prepare("
                SELECT COUNT(*) as count, SUM(CASE WHEN is_blocked = 1 THEN 1 ELSE 0 END) as blocked
                FROM {$this->tableName}
                WHERE email = ?
                AND created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
            ");
            
            if ($stmt) {
                $stmt->bind_param('si', $email, $hours);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res->fetch_assoc();
                $result['email_attempts'] = (int)($row['count'] ?? 0);
                $result['blocked_attempts'] += (int)($row['blocked'] ?? 0);
                $stmt->close();
            }
        }

        $result['has_blocked_history'] = $result['blocked_attempts'] > 0;
        return $result;
    }

    /**
     * Analyzes suspicious patterns in data
     * @param array $data - registration data
     * @return array - analysis result
     */
    public function isSuspiciousPattern($data) {
        $suspicious = false;
        $reasons = [];

        // Check form fill time (too fast = bot)
        if (isset($data['form_fill_time']) && $data['form_fill_time'] !== null) {
            if ($data['form_fill_time'] < 5) {
                $suspicious = true;
                $reasons[] = 'Form filled too quickly (' . $data['form_fill_time'] . ' seconds)';
            }
        }

        // Check for advertising text in names
        $spamKeywords = [
            'advert', 'ad', 'promo', 'promotion', 'marketing',
            'sale', 'discount', 'free', 'bonus', 'gift',
            'prize', 'winner', 'lottery', 'investment', 'crypto',
            'earn', 'income', 'profit', 'subscribe', 'followers',
            'boost', 'traffic'
        ];
        
        $nameFields = [
            'first_name' => $data['first_name'] ?? '',
            'last_name' => $data['last_name'] ?? '',
            'middle_name' => $data['middle_name'] ?? ''
        ];

        foreach ($nameFields as $field => $value) {
            $valueLower = mb_strtolower($value, 'UTF-8');
            foreach ($spamKeywords as $keyword) {
                if (mb_strpos($valueLower, $keyword, 0, 'UTF-8') !== false) {
                    $suspicious = true;
                    $reasons[] = "Spam keyword '$keyword' found in $field";
                    break;
                }
            }
        }

        return [
            'is_suspicious' => $suspicious,
            'reasons' => $reasons
        ];
    }
}
?>
