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
    $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
    $action = $_GET['action'] ?? null;
    $dateFrom = $_GET['date_from'] ?? null;
    $dateTo = $_GET['date_to'] ?? null;
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $perPage = isset($_GET['per_page']) ? max(1, min(100, (int)$_GET['per_page'])) : 50;
    $offset = ($page - 1) * $perPage;

    if ($userId <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Не указан ID пользователя'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Check if table exists
    $tableCheck = $conn->query("SHOW TABLES LIKE 'user_activity_logs'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        if ($tableCheck) {
            $tableCheck->free();
        }
        echo json_encode([
            'success' => true,
            'activities' => [],
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => 0,
                'total_pages' => 0
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($tableCheck) {
        $tableCheck->free();
    }

    // Build WHERE clause
    $whereConditions = ['user_id = ?'];
    $params = [$userId];
    $paramTypes = 'i';

    if ($action !== null && $action !== '') {
        $whereConditions[] = 'action = ?';
        $params[] = $action;
        $paramTypes .= 's';
    }

    if ($dateFrom !== null && $dateFrom !== '') {
        $whereConditions[] = 'created_at >= ?';
        $params[] = $dateFrom;
        $paramTypes .= 's';
    }

    if ($dateTo !== null && $dateTo !== '') {
        $whereConditions[] = 'created_at <= ?';
        $params[] = $dateTo;
        $paramTypes .= 's';
    }

    $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

    // Count total
    $countSql = "SELECT COUNT(*) as total FROM user_activity_logs {$whereClause}";
    $countStmt = $conn->prepare($countSql);
    if ($countStmt) {
        $countStmt->bind_param($paramTypes, ...$params);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $totalRow = $countResult->fetch_assoc();
        $total = (int)($totalRow['total'] ?? 0);
        $countStmt->close();
    } else {
        $total = 0;
    }

    // Get activities
    $params[] = $perPage;
    $params[] = $offset;
    $paramTypes .= 'ii';

    $sql = "SELECT id, action, page_url, ip_address, user_agent, request_method, request_data, created_at 
            FROM user_activity_logs 
            {$whereClause} 
            ORDER BY created_at DESC 
            LIMIT ? OFFSET ?";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Не удалось подготовить запрос: ' . $conn->error);
    }

    $stmt->bind_param($paramTypes, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $activities = [];
    while ($row = $result->fetch_assoc()) {
        $activities[] = [
            'id' => (int)$row['id'],
            'action' => $row['action'],
            'page_url' => $row['page_url'],
            'ip_address' => $row['ip_address'],
            'user_agent' => $row['user_agent'],
            'request_method' => $row['request_method'],
            'request_data' => $row['request_data'] ? json_decode($row['request_data'], true) : null,
            'created_at' => $row['created_at']
        ];
    }
    $result->free();
    $stmt->close();

    $totalPages = $perPage > 0 ? (int)ceil($total / $perPage) : 0;

    echo json_encode([
        'success' => true,
        'activities' => $activities,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages
        ]
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('get_user_activity.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось загрузить активность пользователя'
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}
