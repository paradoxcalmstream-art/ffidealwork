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
    // Get filter parameters
    $type = $_GET['type'] ?? null;
    $severity = $_GET['severity'] ?? null;
    $category = $_GET['category'] ?? null;
    $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
    $ipAddress = $_GET['ip_address'] ?? null;
    $dateFrom = $_GET['date_from'] ?? null;
    $dateTo = $_GET['date_to'] ?? null;
    $search = $_GET['search'] ?? null;
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $perPage = isset($_GET['per_page']) ? max(1, min(100, (int)$_GET['per_page'])) : 50;
    $offset = ($page - 1) * $perPage;

    // Check if extended columns exist
    $columnsExist = checkExtendedColumns($conn);
    
    // Build WHERE clause
    $whereConditions = [];
    $params = [];
    $paramTypes = '';

    if ($type !== null && $type !== '') {
        $whereConditions[] = "`type` = ?";
        $params[] = $type;
        $paramTypes .= 's';
    }

    if ($columnsExist) {
        if ($severity !== null && $severity !== '') {
            $whereConditions[] = "`severity` = ?";
            $params[] = $severity;
            $paramTypes .= 's';
        }

        if ($category !== null && $category !== '') {
            $whereConditions[] = "`category` = ?";
            $params[] = $category;
            $paramTypes .= 's';
        }

        if ($userId !== null && $userId > 0) {
            $whereConditions[] = "`user_id` = ?";
            $params[] = $userId;
            $paramTypes .= 'i';
        }

        if ($ipAddress !== null && $ipAddress !== '') {
            $whereConditions[] = "`ip_address` = ?";
            $params[] = $ipAddress;
            $paramTypes .= 's';
        }
    }

    if ($dateFrom !== null && $dateFrom !== '') {
        $whereConditions[] = "`created_at` >= ?";
        $params[] = $dateFrom;
        $paramTypes .= 's';
    }

    if ($dateTo !== null && $dateTo !== '') {
        $whereConditions[] = "`created_at` <= ?";
        $params[] = $dateTo;
        $paramTypes .= 's';
    }

    if ($search !== null && $search !== '') {
        $whereConditions[] = "`message` LIKE ?";
        $params[] = '%' . $search . '%';
        $paramTypes .= 's';
    }

    // Build SELECT clause
    $selectColumns = ['id', 'type', 'message', 'created_at', 'is_read'];
    if ($columnsExist) {
        $selectColumns = array_merge($selectColumns, ['user_id', 'ip_address', 'user_agent', 'request_uri', 'request_method', 'severity', 'category']);
    }
    $selectList = implode(', ', array_map(static function ($column) {
        return '`' . $column . '`';
    }, $selectColumns));

    // Build SQL query
    $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
    
    // Count total records
    $countSql = "SELECT COUNT(*) as total FROM `system_logs` {$whereClause}";
    $countStmt = $conn->prepare($countSql);
    if ($countStmt && !empty($params)) {
        $countStmt->bind_param($paramTypes, ...$params);
    }
    if ($countStmt) {
        if (!empty($params)) {
            $countStmt->execute();
        } else {
            $countStmt->execute();
        }
        $countResult = $countStmt->get_result();
        $totalRow = $countResult->fetch_assoc();
        $total = (int)($totalRow['total'] ?? 0);
        $countStmt->close();
    } else {
        $total = 0;
    }

    // Get filtered logs
    $sql = "SELECT {$selectList} FROM `system_logs` {$whereClause} ORDER BY `created_at` DESC LIMIT ? OFFSET ?";
    $params[] = $perPage;
    $params[] = $offset;
    $paramTypes .= 'ii';

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Не удалось подготовить запрос: ' . $conn->error);
    }

    if (!empty($params)) {
        $stmt->bind_param($paramTypes, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $logs = [];
    while ($row = $result->fetch_assoc()) {
        $row['id'] = isset($row['id']) ? (int)$row['id'] : null;
        $row['is_read'] = isset($row['is_read']) ? (int)$row['is_read'] : 0;
        if (isset($row['user_id'])) {
            $row['user_id'] = $row['user_id'] !== null ? (int)$row['user_id'] : null;
        }
        $logs[] = $row;
    }
    $result->free();
    $stmt->close();

    $totalPages = $perPage > 0 ? (int)ceil($total / $perPage) : 0;

    echo json_encode([
        'success' => true,
        'logs' => $logs,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages
        ],
        'filters' => [
            'type' => $type,
            'severity' => $severity,
            'category' => $category,
            'user_id' => $userId,
            'ip_address' => $ipAddress,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'search' => $search
        ]
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('get_system_logs_filtered.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось загрузить системные логи'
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
