<?php
// error_handler.php
// Global error handling with file and database logging
// Logs errors to both file and system_logs table

$__logFile = __DIR__ . '/php-error.log';
$__maxLogSize = 5 * 1024 * 1024; // 5 MB

ini_set('display_errors', 0);
ini_set('html_errors', 0);  // Отключаем HTML-формат ошибок
ini_set('log_errors', 1);
ini_set('error_log', $__logFile);

/**
 * Rotates log file if it exceeds maximum size.
 */
function __rotateLog(string $file, int $maxSize): void {
    if (file_exists($file) && filesize($file) >= $maxSize) {
        $timestamp = date('Ymd_His');
        @rename($file, $file . '.' . $timestamp);
    }
}

/**
 * Logs message to file with rotation.
 */
function __logError(string $message): void {
    global $__logFile, $__maxLogSize;
    __rotateLog($__logFile, $__maxLogSize);
    error_log($message);
}

/**
 * Builds request data for logging.
 */
function __requestData(): array {
    return [
        'method' => $_SERVER['REQUEST_METHOD'] ?? '',
        'params' => $_REQUEST ?? []
    ];
}

/**
 * Maps PHP error severity to our severity levels.
 */
function __mapSeverity(int $phpSeverity): string {
    switch ($phpSeverity) {
        case E_ERROR:
        case E_CORE_ERROR:
        case E_COMPILE_ERROR:
        case E_PARSE:
        case E_RECOVERABLE_ERROR:
            return 'critical';
        case E_WARNING:
        case E_CORE_WARNING:
        case E_COMPILE_WARNING:
        case E_USER_WARNING:
            return 'high';
        case E_NOTICE:
        case E_USER_NOTICE:
        case E_DEPRECATED:
        case E_USER_DEPRECATED:
        case E_STRICT:
            return 'medium';
        default:
            return 'medium';
    }
}

/**
 * Logs error to database if connection is available.
 */
function __logToDatabase(string $type, string $message, string $severity, array $context = []): void {
    // Try to get database connection
    static $conn = null;
    static $logSystemEventAvailable = null;
    
    if ($logSystemEventAvailable === null) {
        $logSystemEventAvailable = function_exists('log_system_event');
    }
    
    if (!$logSystemEventAvailable) {
        return;
    }
    
    if ($conn === null) {
        // Try to get connection from global scope or create new one
        if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
            $conn = $GLOBALS['conn'];
        } else {
            // Try to include db_connection.php
            $dbFile = __DIR__ . '/db_connection.php';
            if (file_exists($dbFile)) {
                try {
                    require_once $dbFile;
                    if (isset($conn) && $conn instanceof mysqli) {
                        // Connection available
                    } else {
                        return; // Cannot get connection
                    }
                } catch (Exception $e) {
                    return; // Cannot load db_connection
                }
            } else {
                return; // db_connection.php not found
            }
        }
    }
    
    if ($conn === null || !($conn instanceof mysqli)) {
        return;
    }
    
    // Prepare options for log_system_event
    $options = [
        'severity' => $severity,
        'category' => 'php_error',
        'ip_address' => __getClientIp(),
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        'request_uri' => $_SERVER['REQUEST_URI'] ?? null,
        'request_method' => $_SERVER['REQUEST_METHOD'] ?? null
    ];
    
    // Add user_id from session if available
    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user_id'])) {
        $options['user_id'] = (int)$_SESSION['user_id'];
    }
    
    // Log to database
    try {
        log_system_event($type, $message, $conn, $options);
        
        // If we have context (file, line, stack), save to system_log_details
        if (!empty($context)) {
            $logId = $conn->insert_id;
            if ($logId > 0) {
                __saveErrorDetails($conn, $logId, $context);
            }
        }
    } catch (Exception $e) {
        // Silently fail - don't break error handling
    }
}

/**
 * Checks for attack patterns in error message and logs security event if detected
 */
function __checkSecurityPatterns(string $message): void {
    $securityDetectorFile = __DIR__ . '/lib/security_detector.php';
    if (file_exists($securityDetectorFile)) {
        require_once $securityDetectorFile;
        if (class_exists('SecurityDetector')) {
            try {
                // Try to get connection
                $conn = null;
                if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
                    $conn = $GLOBALS['conn'];
                } else {
                    $dbFile = __DIR__ . '/db_connection.php';
                    if (file_exists($dbFile)) {
                        require_once $dbFile;
                        if (isset($conn) && $conn instanceof mysqli) {
                            // Connection available
                        } else {
                            return;
                        }
                    } else {
                        return;
                    }
                }
                
                if ($conn !== null && $conn instanceof mysqli) {
                    $securityDetector = new SecurityDetector($conn);
                    $userId = null;
                    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user_id'])) {
                        $userId = (int)$_SESSION['user_id'];
                    }
                    
                    $detection = $securityDetector->checkAttackPatterns($message);
                    if ($detection['suspicious']) {
                        $securityDetector->detectAndLog($userId, 'error_with_attack_pattern', [
                            'error_message' => $message,
                            'ip_address' => __getClientIp(),
                            'request_uri' => $_SERVER['REQUEST_URI'] ?? ''
                        ]);
                    }
                }
            } catch (Exception $e) {
                // Silently fail
            }
        }
    }
}

/**
 * Gets client IP address.
 */
function __getClientIp(): string {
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
 * Saves error details to system_log_details table.
 */
function __saveErrorDetails(mysqli $conn, int $logId, array $context): void {
    // Check if system_log_details table exists
    $tableCheck = $conn->query("SHOW TABLES LIKE 'system_log_details'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        if ($tableCheck) {
            $tableCheck->free();
        }
        return;
    }
    if ($tableCheck) {
        $tableCheck->free();
    }
    
    $errorSource = $context['file'] ?? 'unknown';
    $errorContext = json_encode([
        'file' => $context['file'] ?? null,
        'line' => $context['line'] ?? null,
        'stack' => $context['stack'] ?? null,
        'request' => $context['request'] ?? null
    ], JSON_UNESCAPED_UNICODE);
    
    $remediationHint = null;
    if (isset($context['file']) && isset($context['line'])) {
        $remediationHint = "Check file: {$context['file']} at line {$context['line']}";
    }
    
    $stmt = $conn->prepare("INSERT INTO system_log_details (system_log_id, error_source, error_context, remediation_hint) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE error_context = VALUES(error_context), remediation_hint = VALUES(remediation_hint)");
    if ($stmt) {
        $stmt->bind_param("isss", $logId, $errorSource, $errorContext, $remediationHint);
        $stmt->execute();
        $stmt->close();
    }
}

set_error_handler(function ($severity, $message, $file, $line) {
    $entry = [
        'type'    => 'error',
        'severity'=> $severity,
        'message' => $message,
        'file'    => $file,
        'line'    => $line,
        'request' => __requestData(),
        'stack'   => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)
    ];
    
    // Log to file
    __logError(json_encode($entry, JSON_UNESCAPED_UNICODE));
    
    // Check for security patterns
    __checkSecurityPatterns($message);
    
    // Log to database
    $severityLevel = __mapSeverity($severity);
    $logMessage = "[{$file}:{$line}] {$message}";
    __logToDatabase('error', $logMessage, $severityLevel, [
        'file' => $file,
        'line' => $line,
        'stack' => $entry['stack'],
        'request' => $entry['request']
    ]);
    
    // Подавляем стандартный обработчик ошибок, чтобы предотвратить вывод HTML
    return true; // Suppress default error handler
});

set_exception_handler(function ($e) {
    // #region agent log
    $debugLogFile = __DIR__ . '/.cursor/debug.log';
    $debugEntry = [
        'timestamp' => (int)(microtime(true) * 1000),
        'location' => 'error_handler.php:set_exception_handler',
        'message' => 'ГЛОБАЛЬНЫЙ обработчик исключений сработал',
        'data' => [
            'exception_message' => $e->getMessage(),
            'exception_file' => $e->getFile(),
            'exception_line' => $e->getLine(),
            'exception_class' => get_class($e),
            'headers_sent' => headers_sent(),
            'request_uri' => $_SERVER['REQUEST_URI'] ?? ''
        ],
        'sessionId' => 'debug-session',
        'runId' => $_GET['runId'] ?? 'run1',
        'hypothesisId' => 'B'
    ];
    @file_put_contents($debugLogFile, json_encode($debugEntry, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
    // #endregion
    
    $entry = [
        'type'    => 'exception',
        'message' => $e->getMessage(),
        'file'    => $e->getFile(),
        'line'    => $e->getLine(),
        'request' => __requestData(),
        'stack'   => $e->getTrace()
    ];
    
    // Log to file
    __logError(json_encode($entry, JSON_UNESCAPED_UNICODE));
    
    // Check for security patterns
    __checkSecurityPatterns($e->getMessage());
    
    // Log to database with high severity
    $logMessage = "[{$e->getFile()}:{$e->getLine()}] {$e->getMessage()}";
    __logToDatabase('error', $logMessage, 'high', [
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'stack' => $e->getTrace(),
        'request' => $entry['request']
    ]);
    
    // Отправляем JSON-ответ клиенту только если заголовки еще не отправлены
    // и если это API запрос (не HTML страница)
    if (!headers_sent()) {
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';
        $isApiRequest = strpos($requestUri, '/api/') !== false || 
                       (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
        
        // #region agent log
        $debugEntry2 = [
            'timestamp' => (int)(microtime(true) * 1000),
            'location' => 'error_handler.php:set_exception_handler',
            'message' => 'Проверка отправки JSON ответа',
            'data' => [
                'isApiRequest' => $isApiRequest,
                'requestUri' => $requestUri,
                'headers_sent' => headers_sent()
            ],
            'sessionId' => 'debug-session',
            'runId' => $_GET['runId'] ?? 'run1',
            'hypothesisId' => 'B'
        ];
        @file_put_contents($debugLogFile, json_encode($debugEntry2, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
        // #endregion
        
        if ($isApiRequest) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(500);
            
            $jsonResponse = json_encode([
                'success' => false,
                'message' => 'Ошибка сервера: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE);
            
            // #region agent log
            $debugEntry3 = [
                'timestamp' => (int)(microtime(true) * 1000),
                'location' => 'error_handler.php:set_exception_handler',
                'message' => 'Отправка JSON ответа через глобальный обработчик',
                'data' => [
                    'json_length' => strlen($jsonResponse),
                    'json_valid' => $jsonResponse !== false
                ],
                'sessionId' => 'debug-session',
                'runId' => $_GET['runId'] ?? 'run1',
                'hypothesisId' => 'B'
            ];
            @file_put_contents($debugLogFile, json_encode($debugEntry3, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
            // #endregion
            
            // Убеждаемся, что ответ не пустой
            if ($jsonResponse !== false) {
                echo $jsonResponse;
            } else {
                echo '{"success":false,"message":"Ошибка сервера"}';
            }
            exit;
        }
    }
});

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_RECOVERABLE_ERROR], true)) {
        $entry = [
            'type'    => 'shutdown',
            'error'   => $error,
            'request' => __requestData()
        ];
        
        // Log to file
        __logError(json_encode($entry, JSON_UNESCAPED_UNICODE));
        
        // Log to database with critical severity
        $logMessage = "[{$error['file']}:{$error['line']}] {$error['message']}";
        __logToDatabase('error', $logMessage, 'critical', [
            'file' => $error['file'],
            'line' => $error['line'],
            'stack' => [],
            'request' => $entry['request']
        ]);
        
        // Отправляем JSON-ответ клиенту, если заголовки еще не отправлены
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(500);
        }
        
        echo json_encode([
            'success' => false,
            'message' => 'Критическая ошибка сервера: ' . $error['message']
        ], JSON_UNESCAPED_UNICODE);
    }
});
