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
    $detailsTableExists = 0;
    $tableCheckSql = 'SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?';
    $tableCheckStmt = $conn->prepare($tableCheckSql);
    if (!$tableCheckStmt) {
        throw new RuntimeException('Не удалось подготовить проверку таблиц: ' . $conn->error);
    }

    $tableName = 'system_log_details';
    $tableCheckStmt->bind_param('s', $tableName);
    $tableCheckStmt->execute();
    $tableResult = $tableCheckStmt->get_result();
    if ($tableResult) {
        $row = $tableResult->fetch_assoc();
        $detailsTableExists = (int)($row['cnt'] ?? 0);
        $tableResult->free();
    }
    $tableCheckStmt->close();

    if ($detailsTableExists === 0) {
        echo json_encode([
            'success' => true,
            'items' => [],
            'page' => 1,
            'per_page' => 20,
            'total' => 0,
            'total_pages' => 0,
            'message' => 'Таблица подробностей по ошибкам отсутствует'
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    $page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['default' => 1]]);
    $perPage = filter_input(INPUT_GET, 'per_page', FILTER_VALIDATE_INT, ['options' => ['default' => 20]]);

    if (!is_int($page) || $page < 1) {
        $page = 1;
    }
    if (!is_int($perPage) || $perPage < 1) {
        $perPage = 20;
    }

    $perPage = max(1, min($perPage, 100));
    $offset = ($page - 1) * $perPage;

    $logsTableExists = 0;
    $tableCheckStmt = $conn->prepare($tableCheckSql);
    if (!$tableCheckStmt) {
        throw new RuntimeException('Не удалось подготовить повторную проверку таблиц: ' . $conn->error);
    }
    $logsTableName = 'system_logs';
    $tableCheckStmt->bind_param('s', $logsTableName);
    $tableCheckStmt->execute();
    $tableResult = $tableCheckStmt->get_result();
    if ($tableResult) {
        $row = $tableResult->fetch_assoc();
        $logsTableExists = (int)($row['cnt'] ?? 0);
        $tableResult->free();
    }
    $tableCheckStmt->close();

    if ($logsTableExists === 0) {
        echo json_encode([
            'success' => true,
            'items' => [],
            'page' => $page,
            'per_page' => $perPage,
            'total' => 0,
            'total_pages' => 0,
            'message' => 'Таблица системных логов отсутствует'
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    $countSql = 'SELECT COUNT(*) AS cnt
        FROM system_log_details d
        INNER JOIN system_logs l ON l.id = d.system_log_id
        WHERE l.type = ?';

    $countStmt = $conn->prepare($countSql);
    if (!$countStmt) {
        throw new RuntimeException('Не удалось подготовить подсчёт ошибок: ' . $conn->error);
    }

    $type = 'error';
    $countStmt->bind_param('s', $type);
    $countStmt->execute();
    $countResult = $countStmt->get_result();
    if (!$countResult) {
        throw new RuntimeException('Не удалось получить количество ошибок: ' . $conn->error);
    }

    $countRow = $countResult->fetch_assoc();
    $total = (int)($countRow['cnt'] ?? 0);
    $countResult->free();
    $countStmt->close();

    $dataSql = 'SELECT
            l.id AS log_id,
            l.created_at AS log_created_at,
            l.message AS log_message,
            d.error_source,
            d.error_context,
            d.remediation_hint,
            d.created_at AS detail_created_at,
            d.updated_at AS detail_updated_at
        FROM system_log_details d
        INNER JOIN system_logs l ON l.id = d.system_log_id
        WHERE l.type = ?
        ORDER BY COALESCE(d.created_at, l.created_at) DESC
        LIMIT ? OFFSET ?';

    $dataStmt = $conn->prepare($dataSql);
    if (!$dataStmt) {
        throw new RuntimeException('Не удалось подготовить выборку ошибок: ' . $conn->error);
    }

    $type = 'error';
    $limit = $perPage;
    $offsetValue = $offset;
    $dataStmt->bind_param('sii', $type, $limit, $offsetValue);
    $dataStmt->execute();
    $dataResult = $dataStmt->get_result();

    $items = [];
    if ($dataResult) {
        while ($row = $dataResult->fetch_assoc()) {
            $items[] = [
                'id' => isset($row['log_id']) ? (int)$row['log_id'] : null,
                'occurred_at' => $row['log_created_at'] ?? null,
                'source' => $row['error_source'] ?? null,
                'context' => $row['error_context'] ?? null,
                'message' => $row['log_message'] ?? null,
                'remediation_hint' => $row['remediation_hint'] ?? null,
                'detail_created_at' => $row['detail_created_at'] ?? null,
                'detail_updated_at' => $row['detail_updated_at'] ?? null
            ];
        }
        $dataResult->free();
    }
    $dataStmt->close();

    $totalPages = $perPage > 0 ? (int)ceil($total / $perPage) : 0;

    echo json_encode([
        'success' => true,
        'items' => $items,
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'total_pages' => $totalPages
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('get_system_errors.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось загрузить ошибки системы'
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}
