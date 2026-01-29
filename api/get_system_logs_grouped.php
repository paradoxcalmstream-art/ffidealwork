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
    $tableName = 'system_logs';
    $columnsToCheck = ['channel', 'direction'];
    $columnAvailability = [];

    $checkSql = 'SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?';
    $checkStmt = $conn->prepare($checkSql);
    if (!$checkStmt) {
        throw new RuntimeException('Не удалось подготовить проверку столбцов: ' . $conn->error);
    }

    foreach ($columnsToCheck as $column) {
        $checkStmt->bind_param('ss', $tableName, $column);
        $checkStmt->execute();
        $result = $checkStmt->get_result();
        $exists = 0;
        if ($result) {
            $row = $result->fetch_assoc();
            $exists = (int)($row['cnt'] ?? 0);
            $result->free();
        }
        $columnAvailability[$column] = $exists > 0;
    }
    $checkStmt->close();

    $selectColumns = ['id', 'type', 'message', 'created_at', 'is_read'];
    if (!empty($columnAvailability['channel'])) {
        $selectColumns[] = 'channel';
    }
    if (!empty($columnAvailability['direction'])) {
        $selectColumns[] = 'direction';
    }

    $selectList = implode(', ', array_map(static function ($column) {
        return '`' . $column . '`';
    }, $selectColumns));

    $sql = "SELECT $selectList FROM `system_logs` ORDER BY `created_at` DESC LIMIT 200";
    $queryResult = $conn->query($sql);
    if (!$queryResult) {
        throw new RuntimeException('Не удалось получить системные логи: ' . $conn->error);
    }

    $logs = [];
    while ($row = $queryResult->fetch_assoc()) {
        $row['id'] = isset($row['id']) ? (int)$row['id'] : null;
        $row['is_read'] = isset($row['is_read']) ? (int)$row['is_read'] : 0;
        $logs[] = $row;
    }
    $queryResult->free();

    $groupingColumn = !empty($columnAvailability['direction']) ? 'direction'
        : (!empty($columnAvailability['channel']) ? 'channel' : 'type');

    $groupDefinitions = [
        'all' => 'Все',
        'alerts' => 'Оповещения',
        'infrastructure' => 'Инфраструктура',
        'errors' => 'Ошибки',
        'other' => 'Прочее'
    ];

    $valueMap = [
        'alerts' => [],
        'infrastructure' => [],
        'errors' => [],
        'other' => []
    ];
    $valueMapNormalized = [
        'alerts' => [],
        'infrastructure' => [],
        'errors' => [],
        'other' => []
    ];

    $groups = [
        'all' => [],
        'alerts' => [],
        'infrastructure' => [],
        'errors' => [],
        'other' => []
    ];

    foreach ($logs as $log) {
        $groups['all'][] = $log;
        $category = detectLogCategory($log, $groupingColumn);
        if (!array_key_exists($category, $groups)) {
            $groups[$category] = [];
            $valueMap[$category] = [];
            $valueMapNormalized[$category] = [];
        }
        $groups[$category][] = $log;

        $rawValue = extractGroupingValue($log, $groupingColumn);
        if ($rawValue !== null && $rawValue !== '') {
            if (!array_key_exists($category, $valueMap)) {
                $valueMap[$category] = [];
                $valueMapNormalized[$category] = [];
            }
            $normalizedRaw = normalizeValue($rawValue);
            if ($normalizedRaw !== '' && !in_array($normalizedRaw, $valueMapNormalized[$category], true)) {
                $valueMap[$category][] = $rawValue;
                $valueMapNormalized[$category][] = $normalizedRaw;
            }
        }
    }

    $groupsPayload = [];
    foreach ($groupDefinitions as $key => $label) {
        if (!array_key_exists($key, $groups)) {
            $groups[$key] = [];
        }
        $groupsPayload[] = [
            'key' => $key,
            'label' => $label,
            'logs' => $groups[$key],
            'count' => count($groups[$key])
        ];
    }

    foreach ($groups as $key => $logList) {
        if (array_key_exists($key, $groupDefinitions)) {
            continue;
        }
        $groupsPayload[] = [
            'key' => $key,
            'label' => formatGroupLabel($key),
            'logs' => $logList,
            'count' => count($logList)
        ];
    }

    echo json_encode([
        'success' => true,
        'groups' => $groupsPayload,
        'meta' => [
            'grouping_source' => $groupingColumn,
            'available_columns' => [
                'channel' => !empty($columnAvailability['channel']),
                'direction' => !empty($columnAvailability['direction'])
            ],
            'value_map' => $valueMap,
            'generated_at' => date(DATE_ATOM)
        ],
        'total' => count($logs)
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('get_system_logs_grouped.php error: ' . $e->getMessage());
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

function detectLogCategory(array $log, string $groupingColumn): string
{
    $errorPatterns = ['error', 'ошиб', 'fail', 'fatal', 'panic', 'critical', 'критич', 'сбой'];
    $alertPatterns = ['alert', 'оповещ', 'notify', 'уведом', 'warning', 'warn', 'предупр'];
    $infraPatterns = ['infra', 'инфра', 'infrastructure', 'server', 'сервер', 'network', 'сеть', 'db', 'бд', 'database', 'storage'];

    $type = normalizeValue($log['type'] ?? '');
    if ($type === 'error') {
        return 'errors';
    }
    if ($type === 'warning') {
        return 'alerts';
    }

    $candidates = [];
    if ($groupingColumn === 'direction' && !empty($log['direction'])) {
        $candidates[] = $log['direction'];
    }
    if ($groupingColumn === 'channel' && !empty($log['channel'])) {
        $candidates[] = $log['channel'];
    }
    if (!empty($log['direction'])) {
        $candidates[] = $log['direction'];
    }
    if (!empty($log['channel'])) {
        $candidates[] = $log['channel'];
    }
    if (!empty($log['category'])) {
        $candidates[] = $log['category'];
    }
    if (!empty($log['severity'])) {
        $candidates[] = $log['severity'];
    }
    if (!empty($type)) {
        $candidates[] = $type;
    }

    $normalizedCandidates = array_filter(array_map('normalizeValue', $candidates), static function ($value) {
        return $value !== '';
    });

    if (matchesAnyPattern($normalizedCandidates, $infraPatterns)) {
        return 'infrastructure';
    }
    if (matchesAnyPattern($normalizedCandidates, $alertPatterns)) {
        return 'alerts';
    }
    if (matchesAnyPattern($normalizedCandidates, $errorPatterns)) {
        return 'errors';
    }

    return 'other';
}

function extractGroupingValue(array $log, string $groupingColumn): ?string
{
    $value = null;
    if ($groupingColumn === 'direction' && !empty($log['direction'])) {
        $value = $log['direction'];
    } elseif ($groupingColumn === 'channel' && !empty($log['channel'])) {
        $value = $log['channel'];
    } elseif (!empty($log['type'])) {
        $value = $log['type'];
    }

    if ($value === null) {
        return null;
    }

    $trimmed = trim((string)$value);
    return $trimmed === '' ? null : $trimmed;
}

function normalizeValue($value): string
{
    $stringValue = trim((string)$value);
    if ($stringValue === '') {
        return '';
    }

    if (function_exists('mb_strtolower')) {
        return mb_strtolower($stringValue, 'UTF-8');
    }

    return strtolower($stringValue);
}

function matchesAnyPattern(array $values, array $patterns): bool
{
    foreach ($values as $value) {
        foreach ($patterns as $pattern) {
            $position = function_exists('mb_strpos')
                ? mb_strpos($value, $pattern)
                : strpos($value, $pattern);
            if ($position !== false) {
                return true;
            }
        }
    }

    return false;
}

function formatGroupLabel(string $key): string
{
    $clean = trim($key);
    if ($clean === '') {
        return 'Прочее';
    }

    $clean = str_replace(['_', '-'], ' ', $clean);
    if (function_exists('mb_convert_case')) {
        return mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
    }

    $lower = strtolower($clean);
    return ucwords($lower);
}
