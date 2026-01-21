<?php
require_once __DIR__ . '/../session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../db_connection.php';

$role = $_SESSION['role'] ?? '';
if ($role !== 'admin') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Доступ только для администратора'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // Get time period parameters (default: last 7 days)
    $period = $_GET['period'] ?? '7d';
    $dateFrom = null;
    $dateTo = date('Y-m-d H:i:s');
    
    switch ($period) {
        case '1d':
            $dateFrom = date('Y-m-d H:i:s', strtotime('-1 day'));
            break;
        case '7d':
            $dateFrom = date('Y-m-d H:i:s', strtotime('-7 days'));
            break;
        case '30d':
            $dateFrom = date('Y-m-d H:i:s', strtotime('-30 days'));
            break;
        case '90d':
            $dateFrom = date('Y-m-d H:i:s', strtotime('-90 days'));
            break;
        default:
            $dateFrom = date('Y-m-d H:i:s', strtotime('-7 days'));
    }

    // Check if extended columns exist
    $columnsExist = checkExtendedColumns($conn);
    
    $stats = [
        'errors_by_type' => [],
        'errors_by_severity' => [],
        'errors_by_category' => [],
        'errors_timeline' => [],
        'top_errors' => [],
        'top_users_activity' => [],
        'security_events' => []
    ];

    // Errors by type
    $sql = "SELECT type, COUNT(*) as count FROM system_logs WHERE created_at >= ? AND created_at <= ? GROUP BY type ORDER BY count DESC";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("ss", $dateFrom, $dateTo);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $stats['errors_by_type'][] = [
                'type' => $row['type'],
                'count' => (int)$row['count']
            ];
        }
        $result->free();
        $stmt->close();
    }

    // Errors by severity (if extended columns exist)
    if ($columnsExist) {
        $sql = "SELECT severity, COUNT(*) as count FROM system_logs WHERE created_at >= ? AND created_at <= ? AND severity IS NOT NULL GROUP BY severity ORDER BY FIELD(severity, 'critical', 'high', 'medium', 'low')";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("ss", $dateFrom, $dateTo);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $stats['errors_by_severity'][] = [
                    'severity' => $row['severity'],
                    'count' => (int)$row['count']
                ];
            }
            $result->free();
            $stmt->close();
        }

        // Errors by category
        $sql = "SELECT category, COUNT(*) as count FROM system_logs WHERE created_at >= ? AND created_at <= ? AND category IS NOT NULL GROUP BY category ORDER BY count DESC";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("ss", $dateFrom, $dateTo);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $stats['errors_by_category'][] = [
                    'category' => $row['category'],
                    'count' => (int)$row['count']
                ];
            }
            $result->free();
            $stmt->close();
        }

        // Security events
        $sql = "SELECT COUNT(*) as count FROM system_logs WHERE created_at >= ? AND created_at <= ? AND category = 'security'";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("ss", $dateFrom, $dateTo);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $stats['security_events']['count'] = (int)($row['count'] ?? 0);
            $result->free();
            $stmt->close();
        }
    }

    // Errors timeline (grouped by hour for last 24 hours, or by day for longer periods)
    $groupBy = 'HOUR';
    $dateFormat = '%Y-%m-%d %H:00:00';
    if ($period === '30d' || $period === '90d') {
        $groupBy = 'DAY';
        $dateFormat = '%Y-%m-%d';
    }
    
    $sql = "SELECT DATE_FORMAT(created_at, ?) as time_period, COUNT(*) as count FROM system_logs WHERE created_at >= ? AND created_at <= ? AND type = 'error' GROUP BY time_period ORDER BY time_period ASC";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("sss", $dateFormat, $dateFrom, $dateTo);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $stats['errors_timeline'][] = [
                'time' => $row['time_period'],
                'count' => (int)$row['count']
            ];
        }
        $result->free();
        $stmt->close();
    }

    // Top errors (most frequent error messages)
    $sql = "SELECT message, COUNT(*) as count FROM system_logs WHERE created_at >= ? AND created_at <= ? AND type = 'error' GROUP BY message ORDER BY count DESC LIMIT 10";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("ss", $dateFrom, $dateTo);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $message = $row['message'];
            if (strlen($message) > 200) {
                $message = substr($message, 0, 197) . '...';
            }
            $stats['top_errors'][] = [
                'message' => $message,
                'count' => (int)$row['count']
            ];
        }
        $result->free();
        $stmt->close();
    }

    // Top users by activity (if user_activity_logs table exists)
    $tableCheck = $conn->query("SHOW TABLES LIKE 'user_activity_logs'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $tableCheck->free();
        
        $sql = "SELECT u.id, u.first_name, u.last_name, u.email, COUNT(*) as activity_count 
                FROM user_activity_logs ual 
                INNER JOIN usersff u ON u.id = ual.user_id 
                WHERE ual.created_at >= ? AND ual.created_at <= ? 
                GROUP BY u.id, u.first_name, u.last_name, u.email 
                ORDER BY activity_count DESC 
                LIMIT 10";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("ss", $dateFrom, $dateTo);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $stats['top_users_activity'][] = [
                    'user_id' => (int)$row['id'],
                    'name' => trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                    'email' => $row['email'] ?? '',
                    'activity_count' => (int)$row['activity_count']
                ];
            }
            $result->free();
            $stmt->close();
        }
    } else {
        if ($tableCheck) {
            $tableCheck->free();
        }
    }

    echo json_encode([
        'success' => true,
        'period' => $period,
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'stats' => $stats
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('get_system_stats.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось получить статистику системы'
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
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
