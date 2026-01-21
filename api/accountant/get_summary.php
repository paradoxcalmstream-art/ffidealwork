<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

if (!function_exists('bindParams')) {
    function bindParams(mysqli_stmt $stmt, string $types, array $params): void
    {
        if ($types === '' || empty($params)) {
            return;
        }

        $refs = [];
        foreach ($params as $i => $value) {
            $refs[$i] = &$params[$i];
        }

        $stmt->bind_param($types, ...$refs);
    }
}

if (!function_exists('respondWithEmptySummary')) {
    function respondWithEmptySummary(?mysqli $conn = null): void
    {
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'data'    => [
                'shipments_count'         => 0,
                'total_payments'          => 0,
                'clients_count'           => 0,
                'returns_count'           => 0,
                'previous_shipments'      => 0,
                'previous_revenue'        => 0,
                'previous_clients'        => 0,
                'previous_returns'        => 0,
                'period_start'            => null,
                'period_end'              => null,
                'previous_period_start'   => null,
                'previous_period_end'     => null,
                'active_orders'           => 0,
                'previous_active_orders'  => 0,
                'profit'                  => 0,
                'previous_profit'         => 0,
                'profit_source'           => 'payments_only',
                'total_clients'           => 0,
                'total_clients_previous'  => 0,
                'new_clients'             => 0,
                'previous_new_clients'    => 0,
                'average_check'           => 0,
                'previous_average_check'  => 0,
                'returns_and_cancels'     => 0,
                'previous_returns_cancels'=> 0,
                'conversion_rate'         => 0,
                'previous_conversion_rate'=> 0,
                'active_users_7d'         => 0,
                'previous_active_users_7d'=> 0,
            ],
        ]);

        if ($conn instanceof mysqli) {
            $conn->close();
        }

        exit;
    }
}

function fetchTableColumns(mysqli $conn, string $table): array
{
    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM `{$table}`");

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            if (isset($row['Field'])) {
                $columns[] = $row['Field'];
            }
        }
        $result->free();
    } else {
        error_log(sprintf('Не удалось получить колонки для таблицы %s: %s', $table, $conn->error));
    }

    return $columns;
}

function pickColumn(array $availableColumns, array $candidates, string $fieldName, string $table): ?string
{
    foreach ($candidates as $index => $candidate) {
        if (in_array($candidate, $availableColumns, true)) {
            if ($index > 0) {
                error_log(sprintf('Используется запасная колонка %s.%s для поля %s', $table, $candidate, $fieldName));
            }
            return $candidate;
        }
    }

    error_log(sprintf('Не найдены подходящие колонки для %s в таблице %s', $fieldName, $table));
    return null;
}

function runPreparedQuery(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Ошибка подготовки запроса: ' . $conn->error);
    }

    if (!empty($params)) {
        bindParams($stmt, $types, $params);
    }

    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Ошибка выполнения запроса: ' . $stmt->error);
    }

    $result = $stmt->get_result();
    $row    = $result ? $result->fetch_assoc() : [];
    $stmt->close();

    return $row ?: [];
}

function calculatePreviousPeriod(DateTimeImmutable $start, DateTimeImmutable $end, ?string $period): array
{
    $period = $period ? strtolower($period) : null;

    switch ($period) {
        case 'day':
        case 'today':
            $previousStart = $start->modify('-1 day')->setTime(0, 0, 0);
            $previousEnd   = $previousStart->setTime(23, 59, 59);
            break;
        case 'week':
        case 'week_7d':
            $previousStart = $start->modify('-7 days')->setTime(0, 0, 0);
            $previousEnd   = $previousStart->modify('+6 days')->setTime(23, 59, 59);
            break;
        case 'month':
            $previousStart = $start->modify('-1 month')->setTime(0, 0, 0);
            $previousEnd   = $previousStart->modify('last day of this month')->setTime(23, 59, 59);
            break;
        case 'quarter':
            $quarterMonth  = (int) floor(((int)$start->format('n') - 1) / 3) * 3 + 1;
            $currentQStart = (new DateTimeImmutable($start->format('Y') . '-' . $quarterMonth . '-01'))->setTime(0, 0, 0);
            $previousStart = $currentQStart->modify('-3 months');
            $previousEnd   = $previousStart->modify('+2 months')->modify('last day of this month')->setTime(23, 59, 59);
            break;
        case 'year':
            $previousStart = $start->modify('-1 year')->setTime(0, 0, 0);
            $previousEnd   = $previousStart->modify('last day of December')->setTime(23, 59, 59);
            break;
        default:
            $diffDays      = (int) $start->diff($end)->days;
            $periodLength  = max(0, $diffDays);
            $previousEnd   = $start->modify('-1 day')->setTime(23, 59, 59);
            $previousStart = $previousEnd->modify('-' . $periodLength . ' days')->setTime(0, 0, 0);
            break;
    }

    return [$previousStart, $previousEnd];
}

function detectCostColumn(mysqli $conn): ?string
{
    $tableCheck = $conn->query("SHOW TABLES LIKE 'order_reception_details'");
    if ($tableCheck instanceof mysqli_result) {
        $exists = $tableCheck->num_rows > 0;
        $tableCheck->free();
        if (!$exists) {
            return null;
        }
    }

    $possibleColumns = ['cost', 'total_cost', 'prime_cost'];
    foreach ($possibleColumns as $column) {
        $row = runPreparedQuery($conn, 'SHOW COLUMNS FROM order_reception_details LIKE ?', 's', [$column]);
        if (!empty($row)) {
            return $column;
        }
    }

    return null;
}

function fetchMaxAvailableDate(
    mysqli $conn,
    string $dateColumn,
    string $baseFrom,
    string $whereClause,
    array $params,
    string $types
): ?DateTimeImmutable {
    $maxDateSql = "SELECT MAX({$dateColumn}) AS max_date {$baseFrom}{$whereClause}";
    $stmt = $conn->prepare($maxDateSql);
    if (!$stmt) {
        error_log('MySQL prepare error: ' . mysqli_error($conn));
        return null;
    }

    if (!empty($params)) {
        bindParams($stmt, $types, $params);
    }

    if (!$stmt->execute()) {
        error_log('MySQL execute error: ' . mysqli_error($conn));
        $stmt->close();
        return null;
    }

    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    $maxDateValue = $row['max_date'] ?? null;

    if (is_string($maxDateValue)) {
        $maxDateValue = trim($maxDateValue);
    }

    if ($maxDateValue === null || $maxDateValue === '' || $maxDateValue === '0000-00-00 00:00:00') {
        return null;
    }

    $maxDate = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $maxDateValue);
    $errors = DateTimeImmutable::getLastErrors();
    $hasErrors = $maxDate === false || !empty($errors['warning_count']) || !empty($errors['error_count']);

    if ($hasErrors || !$maxDate instanceof DateTimeImmutable) {
        return null;
    }

    return $maxDate;
}

function hasRecordsInPeriod(
    mysqli $conn,
    string $dateColumn,
    string $baseFrom,
    string $whereClause,
    array $params,
    string $types,
    DateTimeImmutable $start,
    DateTimeImmutable $end
): bool {
    $sql = "SELECT 1 {$baseFrom}{$whereClause} AND {$dateColumn} BETWEEN ? AND ? LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log('MySQL prepare error: ' . mysqli_error($conn));
        return false;
    }

    $queryParams = array_merge($params, [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')]);
    $queryTypes = $types . 'ss';

    bindParams($stmt, $queryTypes, $queryParams);

    if (!$stmt->execute()) {
        error_log('MySQL execute error: ' . mysqli_error($conn));
        $stmt->close();
        return false;
    }

    $stmt->store_result();
    $hasRows = $stmt->num_rows > 0;
    $stmt->free_result();
    $stmt->close();

    return $hasRows;
}

try {
    requireRole(['accountant', 'admin', 'manager']);
    header('Content-Type: application/json; charset=UTF-8');

    require_once __DIR__ . '/../../db_connection.php';

    $city        = $_GET['city']        ?? null;
    $warehouses  = isset($_GET['warehouses']) ? array_filter(array_map('trim', explode(',', $_GET['warehouses']))) : [];
    $client_id   = isset($_GET['client_id']) ? intval($_GET['client_id']) : null;
    $date_from   = $_GET['date_from']   ?? null;
    $date_to     = $_GET['date_to']     ?? null;
    $date_field  = $_GET['date_field']  ?? 'submission_date';
    $period      = $_GET['period']      ?? null;

    $shipmentColumns = fetchTableColumns($conn, 'shipments');
    $orderColumns = fetchTableColumns($conn, 'orders');
    $receptionColumns = fetchTableColumns($conn, 'order_reception_details');

    $detectedDateColumn = pickColumn($shipmentColumns, ['submission_date', 'date_delivery'], 'дата отправки', 'shipments');
    $detectedCityColumn = pickColumn($shipmentColumns, ['city', 'city_delivery'], 'город', 'shipments');
    $detectedWarehouseColumn = pickColumn($shipmentColumns, ['warehouses', 'warehouse'], 'склад', 'shipments');
    $warehouseTableAlias = $detectedWarehouseColumn ? 's' : null;
    if (!$detectedWarehouseColumn) {
        $orderWarehouseColumn = pickColumn($orderColumns, ['warehouses', 'warehouse'], 'склад', 'orders');
        if ($orderWarehouseColumn) {
            $detectedWarehouseColumn = $orderWarehouseColumn;
            $warehouseTableAlias = 'o';
        }
    }

    $paymentCandidates = [];
    foreach (['payment', 'price'] as $paymentColumnCandidate) {
        if (in_array($paymentColumnCandidate, $shipmentColumns, true)) {
            $paymentCandidates[] = $paymentColumnCandidate;
        }
    }
    if (!empty($paymentCandidates) && $paymentCandidates[0] !== 'payment') {
        error_log(sprintf('Используется запасная колонка shipments.%s для суммы оплаты', $paymentCandidates[0]));
    }
    if (empty($paymentCandidates)) {
        error_log('Не найдены колонки payment/price в таблице shipments, сумма будет равна 0');
    }

    $shipmentsClientColumn = pickColumn($shipmentColumns, ['user_id', 'client_id'], 'клиент', 'shipments');

    $hasReceptionPayment = in_array('payment', $receptionColumns, true);

    $dateFieldMap = [
        'submission_date' => $detectedDateColumn ? 's.' . $detectedDateColumn : 'o.order_date',
        'date_delivery'   => $detectedDateColumn ? 's.' . $detectedDateColumn : 'o.order_date',
        'order_date'      => 'o.order_date',
    ];
    $dateColumn = $dateFieldMap[$date_field] ?? ($detectedDateColumn ? 's.' . $detectedDateColumn : 'o.order_date');
    $fallbackDateColumn = $detectedDateColumn ? 's.' . $detectedDateColumn : null;

    $baseFrom = "FROM shipments s
            LEFT JOIN orders o ON s.order_id = o.order_id
            LEFT JOIN usersff u ON o.user_id = u.id
            LEFT JOIN order_reception_details d ON o.order_id = d.order_id";
    $whereClause = ' WHERE 1=1';
    $baseParams = [];
    $baseTypes  = '';

    if ($city && $detectedCityColumn) {
        $whereClause .= " AND s.{$detectedCityColumn} = ?";
        $baseParams[] = $city;
        $baseTypes   .= 's';
    } elseif ($city && !$detectedCityColumn) {
        error_log('Фильтр по городу не применён: не найдены колонки city/city_delivery');
    }
    if ($client_id) {
        $whereClause .= " AND o.user_id = ?";
        $baseParams[] = $client_id;
        $baseTypes   .= 'i';
    }
    if (!empty($warehouses) && $detectedWarehouseColumn && $warehouseTableAlias) {
        $warehouseParts = [];
        foreach ($warehouses as $wh) {
            $warehouseParts[] = "{$warehouseTableAlias}.{$detectedWarehouseColumn} LIKE ?";
            $baseParams[] = '%' . $wh . '%';
            $baseTypes   .= 's';
        }
        $whereClause .= ' AND (' . implode(' OR ', $warehouseParts) . ')';
    } elseif (!empty($warehouses) && !$detectedWarehouseColumn) {
        error_log('Фильтр по складам не применён: не найдены колонки warehouses/warehouse');
    }

    $shipmentsWhere = ' WHERE 1=1';
    $shipmentsParams = [];
    $shipmentsTypes  = '';

    if ($city && $detectedCityColumn) {
        $shipmentsWhere .= " AND s.{$detectedCityColumn} = ?";
        $shipmentsParams[] = $city;
        $shipmentsTypes   .= 's';
    }

    if ($client_id) {
        if ($shipmentsClientColumn) {
            $shipmentsWhere .= " AND s.{$shipmentsClientColumn} = ?";
            $shipmentsParams[] = $client_id;
            $shipmentsTypes   .= 'i';
        } else {
            error_log('Фильтр по клиенту для fallback не применён: не найдены колонки user_id/client_id');
        }
    }

    if (!empty($warehouses) && $detectedWarehouseColumn) {
        $warehouseParts = [];
        foreach ($warehouses as $wh) {
            $warehouseParts[] = "s.{$detectedWarehouseColumn} LIKE ?";
            $shipmentsParams[] = '%' . $wh . '%';
            $shipmentsTypes   .= 's';
        }
        $shipmentsWhere .= ' AND (' . implode(' OR ', $warehouseParts) . ')';
    }

    $currentStart = null;
    $currentEnd = null;
    $previousStart = null;
    $previousEnd = null;
    $requestedStart = null;
    $requestedEnd = null;
    $fallbackApplied = false;
    $fallbackMaxDate = null;
    $dataSource = 'joined';

    if ($date_from && $date_to) {
        try {
            $currentStart = (new DateTimeImmutable($date_from))->setTime(0, 0, 0);
            $currentEnd = (new DateTimeImmutable($date_to))->setTime(23, 59, 59);
            $requestedStart = $currentStart;
            $requestedEnd = $currentEnd;
        } catch (Exception $exception) {
            $currentStart = null;
            $currentEnd = null;
        }

        if (!$currentStart || !$currentEnd) {
            $requestedStart = null;
            $requestedEnd = null;
        }
    }

    if (!$currentStart || !$currentEnd) {
        $maxDate = fetchMaxAvailableDate($conn, $dateColumn, $baseFrom, $whereClause, $baseParams, $baseTypes);

        if ($maxDate instanceof DateTimeImmutable) {
            $currentStart = $maxDate->modify('first day of this month')->setTime(0, 0, 0);
            $currentEnd = $maxDate->modify('last day of this month')->setTime(23, 59, 59);
        }
    }

    if (!$currentStart || !$currentEnd) {
        respondWithEmptySummary($conn);
    }

    if ($requestedStart && $requestedEnd && !hasRecordsInPeriod($conn, $dateColumn, $baseFrom, $whereClause, $baseParams, $baseTypes, $requestedStart, $requestedEnd)) {
        $fallbackMaxDate = fetchMaxAvailableDate($conn, $dateColumn, $baseFrom, $whereClause, $baseParams, $baseTypes);

        if ($fallbackMaxDate instanceof DateTimeImmutable) {
            $currentStart = $fallbackMaxDate->modify('first day of this month')->setTime(0, 0, 0);
            $currentEnd = $fallbackMaxDate->modify('last day of this month')->setTime(23, 59, 59);
            $fallbackApplied = true;
            error_log(
                sprintf(
                    'get_summary fallback period applied: requested %s - %s, fallback %s - %s, date_field: %s',
                    $requestedStart->format('Y-m-d'),
                    $requestedEnd->format('Y-m-d'),
                    $currentStart->format('Y-m-d'),
                    $currentEnd->format('Y-m-d'),
                    $dateColumn
                )
            );
        }
    }

    if (!$previousStart || !$previousEnd) {
        [$previousStart, $previousEnd] = calculatePreviousPeriod($currentStart, $currentEnd, $period);
    }

    $appendDateFilter = function (string $sql, array $params, string $types, ?DateTimeImmutable $start, ?DateTimeImmutable $end) use ($dateColumn): array {
        if ($start && $end) {
            $sql     .= " AND {$dateColumn} BETWEEN ? AND ?";
            $params[] = $start->format('Y-m-d H:i:s');
            $params[] = $end->format('Y-m-d H:i:s');
            $types   .= 'ss';
        }

        return [$sql, $params, $types];
    };

    $fallbackDateFilterMissing = false;
    $appendShipmentsDateFilter = function (string $sql, array $params, string $types, ?DateTimeImmutable $start, ?DateTimeImmutable $end) use ($fallbackDateColumn, &$fallbackDateFilterMissing): array {
        if ($start && $end) {
            if ($fallbackDateColumn === null) {
                $fallbackDateFilterMissing = true;
                return [$sql, $params, $types];
            }

            $sql     .= " AND {$fallbackDateColumn} BETWEEN ? AND ?";
            $params[] = $start->format('Y-m-d H:i:s');
            $params[] = $end->format('Y-m-d H:i:s');
            $types   .= 'ss';
        }

        return [$sql, $params, $types];
    };

    $paymentExpressions = [];
    if ($hasReceptionPayment) {
        $paymentExpressions[] = 'd.payment';
    }
    foreach ($paymentCandidates as $paymentCandidate) {
        $paymentExpressions[] = 's.' . $paymentCandidate;
    }
    $paymentsCoalesce = !empty($paymentExpressions)
        ? 'COALESCE(' . implode(',', $paymentExpressions) . ', 0)'
        : '0';

    $metricsQuery = "SELECT
            COUNT(*) AS shipments_count,
            SUM({$paymentsCoalesce}) AS total_payments,
            COUNT(DISTINCT o.user_id) AS clients_count,
            SUM(CASE WHEN s.status = 'Возврат' THEN 1 ELSE 0 END) AS returns_count
        {$baseFrom}
        {$whereClause}";

    $shipmentsPayments = !empty($paymentCandidates)
        ? 'COALESCE(' . implode(',', array_map(fn($c) => 's.' . $c, $paymentCandidates)) . ', 0)'
        : '0';
    $shipmentsClientsCount = $shipmentsClientColumn
        ? "COUNT(DISTINCT s.{$shipmentsClientColumn})"
        : '0';
    $shipmentsMetricsQuery = "SELECT
            COUNT(*) AS shipments_count,
            SUM({$shipmentsPayments}) AS total_payments,
            {$shipmentsClientsCount} AS clients_count,
            SUM(CASE WHEN s.status = 'Возврат' THEN 1 ELSE 0 END) AS returns_count
        FROM shipments s
        {$shipmentsWhere}";

    $fetchMetrics = function (?DateTimeImmutable $start, ?DateTimeImmutable $end) use ($conn, $metricsQuery, $baseParams, $baseTypes, $appendDateFilter) {
        [$sql, $params, $types] = $appendDateFilter($metricsQuery, $baseParams, $baseTypes, $start, $end);
        return runPreparedQuery($conn, $sql, $types, $params);
    };

    $fetchShipmentsMetrics = function (?DateTimeImmutable $start, ?DateTimeImmutable $end) use ($conn, $shipmentsMetricsQuery, $shipmentsParams, $shipmentsTypes, $appendShipmentsDateFilter) {
        [$sql, $params, $types] = $appendShipmentsDateFilter($shipmentsMetricsQuery, $shipmentsParams, $shipmentsTypes, $start, $end);
        return runPreparedQuery($conn, $sql, $types, $params);
    };

    $activeStatusesExcluded = [
        'Доставлен', 'Завершен', 'Завершён', 'Отменен', 'Отменён', 'Отменен клиентом', 'Отменён клиентом',
        'Удален клиентом', 'Удалён клиентом', 'Удален системой', 'Удалён системой', 'Возврат', 'Возвращен', 'Возвращён',
    ];

    $activeOrdersQuery = "SELECT COUNT(DISTINCT o.order_id) AS cnt
        FROM orders o
        LEFT JOIN shipments s ON o.order_id = s.order_id
        LEFT JOIN order_reception_details d ON o.order_id = d.order_id
        LEFT JOIN usersff u ON o.user_id = u.id
        {$whereClause} AND COALESCE(o.status, s.status) NOT IN (" . implode(',', array_fill(0, count($activeStatusesExcluded), '?')) . ")";
    $activeOrdersParams = $baseParams;
    $activeOrdersTypes  = $baseTypes . str_repeat('s', count($activeStatusesExcluded));
    foreach ($activeStatusesExcluded as $status) {
        $activeOrdersParams[] = $status;
    }
    $activeOrdersBaseParams = $activeOrdersParams;
    $activeOrdersBaseTypes  = $activeOrdersTypes;

    [$activeOrdersSql, $activeOrdersParams, $activeOrdersTypes] = $appendDateFilter($activeOrdersQuery, $activeOrdersParams, $activeOrdersTypes, $currentStart, $currentEnd);
    $currentActiveOrders = runPreparedQuery($conn, $activeOrdersSql, $activeOrdersTypes, $activeOrdersParams);

    $previousActiveOrders = ['cnt' => 0];
    if ($previousStart && $previousEnd) {
        $prevParams = $activeOrdersBaseParams;
        $prevTypes  = $activeOrdersBaseTypes;
        [$prevSql, $prevParams, $prevTypes] = $appendDateFilter($activeOrdersQuery, $prevParams, $prevTypes, $previousStart, $previousEnd);
        $previousActiveOrders = runPreparedQuery($conn, $prevSql, $prevTypes, $prevParams);
    }

    $costColumn = detectCostColumn($conn);
    $costSelect = $costColumn ? "SUM(COALESCE(d.{$costColumn}, 0)) AS total_cost" : "0 AS total_cost";
    $costQuery  = "SELECT {$costSelect} {$baseFrom} {$whereClause}";
    $fetchCost  = function (?DateTimeImmutable $start, ?DateTimeImmutable $end) use ($conn, $costQuery, $baseParams, $baseTypes, $appendDateFilter) {
        [$sql, $params, $types] = $appendDateFilter($costQuery, $baseParams, $baseTypes, $start, $end);
        return runPreparedQuery($conn, $sql, $types, $params);
    };

    $returnsCancelStatuses = ['Возврат', 'Отменён', 'Отменен', 'Отказ'];
    $returnsCancelQuery = "SELECT COUNT(DISTINCT o.order_id) AS cnt
        FROM orders o
        LEFT JOIN shipments s ON o.order_id = s.order_id
        {$whereClause} AND COALESCE(o.status, s.status) IN (" . implode(',', array_fill(0, count($returnsCancelStatuses), '?')) . ")";
    $returnsParams = array_merge($baseParams, $returnsCancelStatuses);
    $returnsTypes  = $baseTypes . str_repeat('s', count($returnsCancelStatuses));
    $returnsBaseParams = $returnsParams;
    $returnsBaseTypes  = $returnsTypes;
    [$returnsSql, $returnsParams, $returnsTypes] = $appendDateFilter($returnsCancelQuery, $returnsParams, $returnsTypes, $currentStart, $currentEnd);
    $currentReturnsCancels = runPreparedQuery($conn, $returnsSql, $returnsTypes, $returnsParams);

    $previousReturnsCancels = ['cnt' => 0];
    if ($previousStart && $previousEnd) {
        $prevParams = $returnsBaseParams;
        $prevTypes  = $returnsBaseTypes;
        [$prevSql, $prevParams, $prevTypes] = $appendDateFilter($returnsCancelQuery, $prevParams, $prevTypes, $previousStart, $previousEnd);
        $previousReturnsCancels = runPreparedQuery($conn, $prevSql, $prevTypes, $prevParams);
    }

    $conversionQuery = "SELECT
            COUNT(*) AS requests,
            SUM(CASE WHEN order_id IS NOT NULL THEN 1 ELSE 0 END) AS converted
        FROM pickups WHERE requested_at BETWEEN ? AND ?";
    $conversionParamsCurrent = [
        $currentStart->format('Y-m-d 00:00:00'),
        $currentEnd->format('Y-m-d 23:59:59'),
    ];
    $conversionCurrent = runPreparedQuery($conn, $conversionQuery, 'ss', $conversionParamsCurrent);

    $conversionPrevious = ['requests' => 0, 'converted' => 0];
    if ($previousStart && $previousEnd) {
        $conversionParamsPrev = [
            $previousStart->format('Y-m-d 00:00:00'),
            $previousEnd->format('Y-m-d 23:59:59'),
        ];
        $conversionPrevious = runPreparedQuery($conn, $conversionQuery, 'ss', $conversionParamsPrev);
    }

    $activeWindow = 7;
    $activeUsersQuery = function (DateTimeImmutable $start, DateTimeImmutable $end) use ($conn): int {
        $startStr = $start->format('Y-m-d H:i:s');
        $endStr   = $end->format('Y-m-d H:i:s');

        $tableCheck = $conn->query("SHOW TABLES LIKE 'user_logins'");
        $hasUserLoginsTable = $tableCheck instanceof mysqli_result && $tableCheck->num_rows > 0;
        if ($tableCheck instanceof mysqli_result) {
            $tableCheck->free();
        }

        if ($hasUserLoginsTable) {
            $row = runPreparedQuery(
                $conn,
                'SELECT COUNT(DISTINCT user_id) AS cnt FROM user_logins WHERE login_time BETWEEN ? AND ?',
                'ss',
                [$startStr, $endStr]
            );
            return (int)($row['cnt'] ?? 0);
        }

        $columnCheck = $conn->query("SHOW COLUMNS FROM usersff LIKE 'last_login'");
        $hasLastLogin = $columnCheck instanceof mysqli_result && $columnCheck->num_rows > 0;
        if ($columnCheck instanceof mysqli_result) {
            $columnCheck->free();
        }

        if ($hasLastLogin) {
            $row = runPreparedQuery(
                $conn,
                'SELECT COUNT(*) AS cnt FROM usersff WHERE last_login BETWEEN ? AND ?',
                'ss',
                [$startStr, $endStr]
            );
            return (int)($row['cnt'] ?? 0);
        }

        $row = runPreparedQuery(
            $conn,
            'SELECT COUNT(DISTINCT user_id) AS cnt FROM orders WHERE order_date BETWEEN ? AND ?',
            'ss',
            [$startStr, $endStr]
        );
        return (int)($row['cnt'] ?? 0);
    };

    $activeCurrentStart = (clone $currentEnd)->modify('-' . ($activeWindow - 1) . ' days')->setTime(0, 0, 0);
    $activeCurrentEnd   = (clone $currentEnd)->setTime(23, 59, 59);
    $activePrevStart    = (clone $activeCurrentStart)->modify('-' . $activeWindow . ' days');
    $activePrevEnd      = (clone $activeCurrentStart)->modify('-1 day')->setTime(23, 59, 59);

    $activeUsersCurrent = $activeUsersQuery($activeCurrentStart, $activeCurrentEnd);
    $activeUsersPrev    = $activeUsersQuery($activePrevStart, $activePrevEnd);

    $currentData  = $fetchMetrics($currentStart, $currentEnd);
    $previousData = ($previousStart && $previousEnd) ? $fetchMetrics($previousStart, $previousEnd) : [];

    $currentShipmentsData = $fetchShipmentsMetrics($currentStart, $currentEnd);
    $previousShipmentsData = ($previousStart && $previousEnd) ? $fetchShipmentsMetrics($previousStart, $previousEnd) : [];

    $useShipmentsFallback = false;
    if ((int)($currentShipmentsData['shipments_count'] ?? 0) > 0) {
        $noJoinedShipments = (int)($currentData['shipments_count'] ?? 0) === 0;
        $clientsMissingForFilter = $client_id && (int)($currentData['clients_count'] ?? 0) === 0;
        if (($noJoinedShipments || $clientsMissingForFilter) && !$fallbackDateFilterMissing) {
            $useShipmentsFallback = true;
        }
    }

    if ($useShipmentsFallback) {
        $dataSource = 'shipments_only';
        $currentData = $currentShipmentsData;
        $previousData = $previousShipmentsData;
    }

    $currentCostRow  = $fetchCost($currentStart, $currentEnd);
    $previousCostRow = ($previousStart && $previousEnd) ? $fetchCost($previousStart, $previousEnd) : ['total_cost' => 0];

    $conversionCurrentRequests = (int)($conversionCurrent['requests'] ?? 0);
    $conversionCurrentOrders   = (int)($conversionCurrent['converted'] ?? 0);
    $conversionPreviousRequests = (int)($conversionPrevious['requests'] ?? 0);
    $conversionPreviousOrders   = (int)($conversionPrevious['converted'] ?? 0);

    $totalClientsRow = runPreparedQuery($conn, "SELECT COUNT(*) AS cnt FROM usersff WHERE role = 'client'");
    $totalClients = (int)($totalClientsRow['cnt'] ?? 0);

    $firstOrderSubquery = "SELECT user_id, MIN(order_date) AS first_order FROM orders GROUP BY user_id";
    $newClientsCurrent = 0;
    $newClientsPrevious = 0;
    $totalClientsPrevious = $totalClients;
    if ($currentStart && $currentEnd) {
        $newCurrentRow = runPreparedQuery(
            $conn,
            "SELECT COUNT(*) AS cnt FROM ({$firstOrderSubquery}) t WHERE t.first_order BETWEEN ? AND ?",
            'ss',
            [$currentStart->format('Y-m-d 00:00:00'), $currentEnd->format('Y-m-d 23:59:59')]
        );
        $newClientsCurrent = (int)($newCurrentRow['cnt'] ?? 0);
    }
    if ($previousStart && $previousEnd) {
        $newPrevRow = runPreparedQuery(
            $conn,
            "SELECT COUNT(*) AS cnt FROM ({$firstOrderSubquery}) t WHERE t.first_order BETWEEN ? AND ?",
            'ss',
            [$previousStart->format('Y-m-d 00:00:00'), $previousEnd->format('Y-m-d 23:59:59')]
        );
        $newClientsPrevious = (int)($newPrevRow['cnt'] ?? 0);

        $totalPrevRow = runPreparedQuery(
            $conn,
            "SELECT COUNT(*) AS cnt FROM ({$firstOrderSubquery}) t WHERE t.first_order <= ?",
            's',
            [$previousEnd->format('Y-m-d 23:59:59')]
        );
        $totalClientsPrevious = (int)($totalPrevRow['cnt'] ?? 0);
    }

    $shipmentsCount = (int)($currentData['shipments_count'] ?? 0);
    $previousShipments = (int)($previousData['shipments_count'] ?? 0);
    $totalPayments = (float)($currentData['total_payments'] ?? 0);
    $previousPayments = (float)($previousData['total_payments'] ?? 0);

    $averageCheck = $shipmentsCount > 0 ? $totalPayments / $shipmentsCount : 0;
    $previousAverageCheck = $previousShipments > 0 ? $previousPayments / $previousShipments : 0;

    $profitCurrent = $totalPayments - (float)($currentCostRow['total_cost'] ?? 0);
    $profitPrevious = $previousPayments - (float)($previousCostRow['total_cost'] ?? 0);
    $profitSource = $costColumn ? 'revenue_minus_cost' : 'payments_only';

    $conversionRateCurrent = $conversionCurrentRequests > 0
        ? ($conversionCurrentOrders / $conversionCurrentRequests) * 100
        : 0;
    $conversionRatePrevious = $conversionPreviousRequests > 0
        ? ($conversionPreviousOrders / $conversionPreviousRequests) * 100
        : 0;

    $data = [
        'shipments_count'            => $shipmentsCount,
        'total_payments'             => $totalPayments,
        'clients_count'              => (int)($currentData['clients_count'] ?? 0),
        'returns_count'              => (int)($currentData['returns_count'] ?? 0),
        'previous_shipments'         => $previousShipments,
        'previous_revenue'           => $previousPayments,
        'previous_clients'           => (int)($previousData['clients_count'] ?? 0),
        'previous_returns'           => (int)($previousData['returns_count'] ?? 0),
        'period_start'               => $currentStart ? $currentStart->format('Y-m-d') : null,
        'period_end'                 => $currentEnd ? $currentEnd->format('Y-m-d') : null,
        'previous_period_start'      => $previousStart ? $previousStart->format('Y-m-d') : null,
        'previous_period_end'        => $previousEnd ? $previousEnd->format('Y-m-d') : null,
        'active_orders'              => (int)($currentActiveOrders['cnt'] ?? 0),
        'previous_active_orders'     => (int)($previousActiveOrders['cnt'] ?? 0),
        'profit'                     => $profitCurrent,
        'previous_profit'            => $profitPrevious,
        'profit_source'              => $profitSource,
        'total_clients'              => $totalClients,
        'total_clients_previous'     => $totalClientsPrevious,
        'new_clients'                => $newClientsCurrent,
        'previous_new_clients'       => $newClientsPrevious,
        'average_check'              => $averageCheck,
        'previous_average_check'     => $previousAverageCheck,
        'returns_and_cancels'        => (int)($currentReturnsCancels['cnt'] ?? 0),
        'previous_returns_cancels'   => (int)($previousReturnsCancels['cnt'] ?? 0),
        'conversion_rate'            => $conversionRateCurrent,
        'previous_conversion_rate'   => $conversionRatePrevious,
        'conversion'                 => [
            'current_requests'  => $conversionCurrentRequests,
            'current_orders'    => $conversionCurrentOrders,
            'previous_requests' => $conversionPreviousRequests,
            'previous_orders'   => $conversionPreviousOrders,
        ],
        'active_users_7d'            => $activeUsersCurrent,
        'previous_active_users_7d'   => $activeUsersPrev,
        'requested_period_start'     => $requestedStart ? $requestedStart->format('Y-m-d') : null,
        'requested_period_end'       => $requestedEnd ? $requestedEnd->format('Y-m-d') : null,
        'fallback_applied'           => $fallbackApplied,
        'fallback_max_date'          => $fallbackMaxDate instanceof DateTimeImmutable ? $fallbackMaxDate->format('Y-m-d H:i:s') : null,
        'data_source'                => $dataSource,
    ];

    echo json_encode(['success' => true, 'data' => $data]);
    $conn->close();
    exit;
} catch (Throwable $e) {
    error_log('get_summary error: ' . $e->getMessage());
    respondWithEmptySummary(isset($conn) && $conn instanceof mysqli ? $conn : null);
}
