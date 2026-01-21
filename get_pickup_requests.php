<?php
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

$role = $_SESSION['role'] ?? '';

if (!in_array($role, ['admin', 'manager', 'deliverer'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Доступ запрещён']);
    exit;
}

require_once 'db_connection.php';

$delivererId = (int)($_SESSION['user_id'] ?? 0);

$statusParam = $_GET['status'] ?? null;
$rawStatuses = [];

if (is_string($statusParam)) {
    $rawStatuses = explode(',', (string) $statusParam);
} elseif (is_array($statusParam)) {
    array_walk_recursive($statusParam, static function ($item) use (&$rawStatuses) {
        $rawStatuses[] = (string) $item;
    });
} elseif ($statusParam !== null) {
    $rawStatuses[] = (string) $statusParam;
}

$rawStatuses = array_map('trim', $rawStatuses);
$rawStatuses = array_filter($rawStatuses, static function ($status) {
    return $status !== '';
});
$allowedStatuses = ['new', 'accepted', 'picked_up', 'delivered', 'in_transit'];
$statuses = array_values(array_intersect($allowedStatuses, $rawStatuses));

$filterParam = $_GET['filter'] ?? 'active';
if (!is_string($filterParam)) {
    $filterParam = 'active';
}

$allowedFilters = ['active', 'own', 'archive'];
$filter = in_array($filterParam, $allowedFilters, true) ? $filterParam : 'active';

if (!function_exists('logPickupDebug')) {
    function logPickupDebug($message)
    {
        $logDir = __DIR__ . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $logFile = $logDir . '/pickup_requests.log';
        error_log($message . PHP_EOL, 3, $logFile);
    }
}

try {
    $sql = "SELECT
                p.id,
                p.order_id,
                o.user_id AS order_user_id,
                p.address,
                p.latitude,
                p.longitude,
                p.contact_name,
                p.contact_phone,
                p.goods_list,
                p.status,
                p.requested_at,
                p.accepted_at,
                p.picked_up_at,
                s.date_of_delivery AS delivered_at,
                p.assigned_to,
                p.task_number,
                o.company_name,
                o.store_name,
                o.comment AS order_comment,
                s.accept_time,
                client.first_name  AS client_first_name,
                client.last_name   AS client_last_name,
                client.phone       AS client_phone,
                courier.first_name AS courier_first_name,
                courier.last_name  AS courier_last_name,
                courier.phone      AS courier_phone
            FROM pickups p
            LEFT JOIN orders o    ON o.order_id = p.order_id
            LEFT JOIN shipments s ON s.order_id = p.order_id
            LEFT JOIN usersff client  ON client.id  = o.user_id
            LEFT JOIN usersff courier ON courier.id = p.assigned_to";

    $params = [];
    $types  = '';

    $conditions = [];

    switch ($filter) {
        case 'own':
            $conditions[] = "p.status IN ('accepted','in_transit')";
            if ($role === 'deliverer' && $delivererId > 0) {
                $conditions[] = 'p.assigned_to = ?';
                $params[]     = $delivererId;
                $types       .= 'i';
            } else {
                $conditions[] = 'p.assigned_to IS NOT NULL';
            }
            break;
        case 'archive':
            $conditions[] = "p.status IN ('picked_up','delivered')";
            break;
        case 'active':
        default:
            $conditions[] = "p.status = 'new'";
            break;
    }

    if (!empty($statuses)) {
        $placeholders = implode(',', array_fill(0, count($statuses), '?'));
        $conditions[] = "p.status IN ($placeholders)";
        $params       = array_merge($params, $statuses);
        $types       .= str_repeat('s', count($statuses));
    }

    $statusesJson = json_encode($statuses, JSON_UNESCAPED_UNICODE);
    if ($statusesJson === false) {
        $statusesJson = 'JSON_ENCODE_ERROR';
    }

    logPickupDebug(sprintf(
        'Pickup requests filter applied | user_id: %s | role: %s | filter: %s | statuses: %s',
        $_SESSION['user_id'] ?? 'N/A',
        $role,
        $filter,
        $statusesJson
    ));

    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $sql .= " ORDER BY\n" .
        "        p.status ASC,\n" .
        "        p.accepted_at ASC,\n" .
        "        p.requested_at ASC";

    $paramsJson = json_encode($params, JSON_UNESCAPED_UNICODE);
    if ($paramsJson === false) {
        $paramsJson = 'JSON_ENCODE_ERROR';
    }

    logPickupDebug(sprintf(
        'Preparing pickup SQL | SQL: %s | Types: %s | Params: %s',
        $sql,
        $types !== '' ? $types : 'N/A',
        $paramsJson
    ));

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Ошибка подготовки запроса: ' . $conn->error);
    }

    if (!empty($params)) {
        $refs = [];
        foreach ($params as $i => $value) {
            $refs[$i] = &$params[$i];
        }
        array_unshift($refs, null);
        $refs[0] = &$types;
        call_user_func_array([$stmt, 'bind_param'], $refs);
    }

    logPickupDebug(sprintf(
        'Executing pickup SQL | SQL: %s | Types: %s | Params: %s',
        $sql,
        $types !== '' ? $types : 'N/A',
        $paramsJson
    ));

    if ($stmt->execute() === false) {
        throw new Exception('Ошибка выполнения запроса: ' . $stmt->error);
    }

    if ($stmt->bind_result(
        $id,
        $orderId,
        $orderUserId,
        $address,
        $latitude,
        $longitude,
        $contactName,
        $contactPhone,
        $goodsList,
        $statusValue,
        $requestedAt,
        $acceptedAt,
        $pickedUpAt,
        $deliveredAt,
        $assignedTo,
        $taskNumber,
        $companyName,
        $storeName,
        $orderComment,
        $acceptTime,
        $clientFirstName,
        $clientLastName,
        $clientPhoneDb,
        $courierFirstName,
        $courierLastName,
        $courierPhone
    ) === false) {
        throw new Exception('Ошибка привязки результатов запроса: ' . $stmt->error);
    }

    $requests   = [];
    $requestIds = [];
    while ($stmt->fetch()) {
        $clientNameParts = array_filter([
            $clientLastName ?? '',
            $clientFirstName ?? ''
        ]);
        $clientName = trim(implode(' ', $clientNameParts));

        if ($clientName === '' && !empty($storeName)) {
            $clientName = trim((string) $storeName);
        }

        if ($clientName === '' && !empty($companyName)) {
            $clientName = trim((string) $companyName);
        }

        if ($clientName === '' && !empty($contactName)) {
            $clientName = trim((string) $contactName);
        }

        $clientPhone = $clientPhoneDb ?? '';
        if ($clientPhone === '' && !empty($contactPhone)) {
            $clientPhone = trim((string) $contactPhone);
        }

        $courierNameParts = array_filter([
            $courierLastName ?? '',
            $courierFirstName ?? ''
        ]);
        $courierName = trim(implode(' ', $courierNameParts));

        $requestIds[] = $id !== null ? (int) $id : 0;

        $requests[] = [
            'id'            => $id !== null ? (int) $id : 0,
            'order_id'      => $orderId ?? null,
            'client_id'     => $orderUserId !== null ? (int) $orderUserId : null,
            'status'        => $statusValue ?? null,
            'address'       => $address ?? '',
            'latitude'      => $latitude,
            'longitude'     => $longitude,
            'contact_name'  => $contactName ?? '',
            'contact_phone' => $contactPhone ?? '',
            'goods_list'    => $goodsList ?? '',
            'requested_at'  => $requestedAt ?? null,
            'accepted_at'   => $acceptedAt ?? null,
            'picked_up_at'  => $pickedUpAt ?? null,
            'delivered_at'  => $deliveredAt ?? null,
            'accept_time'   => $acceptTime ?? null,
            'comment'       => $orderComment ?? '',
            'client_name'   => $clientName,
            'client_phone'  => $clientPhone,
            'task_number'   => $taskNumber ?? null,
            'assigned_to'   => $assignedTo !== null ? (int) $assignedTo : null,
            'courier_name'  => $courierName,
            'courier_phone' => $courierPhone ?? ''
        ];
    }

    $totalRequests = count($requests);
    $previewIds    = array_slice(array_filter($requestIds, static function ($value) {
        return $value !== 0;
    }), 0, 5);

    $previewIdsJson = json_encode($previewIds, JSON_UNESCAPED_UNICODE);
    if ($previewIdsJson === false) {
        $previewIdsJson = 'JSON_ENCODE_ERROR';
    }

    logPickupDebug(sprintf(
        'Fetched %d pickup requests | sample_ids: %s',
        $totalRequests,
        $previewIdsJson
    ));

    $stmt->close();

    echo json_encode([
        'success'  => true,
        'requests' => $requests
    ]);
} catch (Throwable $e) {
    http_response_code(500);

    $paramsForLog = $params ?? [];
    if (!is_array($paramsForLog)) {
        $paramsForLog = [$paramsForLog];
    }

    $paramsJson = json_encode($paramsForLog, JSON_UNESCAPED_UNICODE);
    if ($paramsJson === false) {
        $paramsJson = 'JSON_ENCODE_ERROR';
    }

    logPickupDebug(sprintf(
        'Pickup requests error: %s | Trace: %s',
        $e->getMessage(),
        $e->getTraceAsString()
    ));

    logPickupDebug(sprintf(
        'Pickup requests error context | SQL: %s | Types: %s | Params: %s',
        $sql ?? 'N/A',
        $types ?? 'N/A',
        $paramsJson
    ));

    echo json_encode([
        'success' => false,
        'message' => 'Произошла ошибка при получении заявок на забор.'
    ]);
}

$conn->close();
