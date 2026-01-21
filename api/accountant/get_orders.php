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

try {
    requireRole(['accountant', 'admin', 'manager']);

    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    require_once __DIR__ . '/../../db_connection.php';

    $city       = $_GET['city']        ?? null;
    $warehouses = [];
    if (isset($_GET['warehouses'])) {
        $rawWarehouses = is_array($_GET['warehouses']) ? implode(',', $_GET['warehouses']) : (string)$_GET['warehouses'];
        $warehouses = array_filter(array_map('trim', explode(',', $rawWarehouses)));
    }
    $client_id  = isset($_GET['client_id']) ? (int)$_GET['client_id'] : null;
    $date_from  = $_GET['date_from']   ?? null;
    $date_to    = $_GET['date_to']     ?? null;
    $date_field = $_GET['date_field']  ?? 'submission_date';

    $dateFieldMap = [
        'submission_date' => 's.submission_date',
        'order_date'      => 'o.order_date',
    ];
    $dateColumn = $dateFieldMap[$date_field] ?? 's.submission_date';

    $page     = max(1, (int)($_GET['page'] ?? 1));
    $per_page = max(1, min(100, (int)($_GET['per_page'] ?? 20)));
    $offset   = ($page - 1) * $per_page;

    $sort_field = $_GET['sort_field'] ?? 'order_date';
    $sort_dir   = strtolower($_GET['sort_dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';

    $sort_map = [
        'order_id'        => 'o.order_id',
        'order_date'      => 'o.order_date',
        'submission_date' => 's.submission_date',
        'city'            => 's.city',
        'payment'         => 'payment',
        'status'          => 'o.status',
        'client'          => 'client_name',
    ];
    $order_by = $sort_map[$sort_field] ?? 'o.order_date';

    $whereParts = ['1=1'];
    $params     = [];
    $types      = '';

    if ($city !== null && $city !== '') {
        $whereParts[] = 's.city = ?';
        $params[]     = $city;
        $types       .= 's';
    }

    if ($client_id) {
        $whereParts[] = 'o.user_id = ?';
        $params[]     = $client_id;
        $types       .= 'i';
    }

    if ($date_from) {
        $whereParts[] = "{$dateColumn} >= ?";
        $params[]     = $date_from;
        $types       .= 's';
    }

    if ($date_to) {
        $whereParts[] = "{$dateColumn} <= ?";
        $params[]     = $date_to;
        $types       .= 's';
    }

    if (!empty($warehouses)) {
        $whParts = [];
        foreach ($warehouses as $wh) {
            $whParts[] = 's.warehouses LIKE ?';
            $params[]  = '%' . $wh . '%';
            $types    .= 's';
        }
        $whereParts[] = '(' . implode(' OR ', $whParts) . ')';
    }

    $whereSql = ' WHERE ' . implode(' AND ', $whereParts);

    // Подсчёт общего количества
    $countSql = "
        SELECT COUNT(*)
        FROM orders o
        JOIN shipments s ON s.order_id = o.order_id
        JOIN usersff u ON o.user_id = u.id
        LEFT JOIN order_reception_details d ON o.order_id = d.order_id
        {$whereSql}
    ";

    $stmt = $conn->prepare($countSql);
    if (!$stmt) {
        throw new RuntimeException('MySQL prepare error (count): ' . $conn->error);
    }
    if ($types !== '' && !empty($params)) {
        bindParams($stmt, $types, $params);
    }
    if (!$stmt->execute()) {
        throw new RuntimeException('MySQL execute error (count): ' . $stmt->error);
    }

    if (!$stmt->bind_result($total)) {
        throw new RuntimeException('MySQL bind_result error (count): ' . $stmt->error);
    }

    if ($stmt->fetch() === false) {
        throw new RuntimeException('MySQL fetch error (count): ' . $stmt->error);
    }
    $stmt->close();

    // Основной запрос данных
    $sql = "
        SELECT
            o.order_id,
            o.order_date,
            s.submission_date,
            s.city,
            s.warehouses,
            CONCAT(u.first_name, ' ', u.last_name) AS client_name,
            COALESCE(d.payment, s.payment, 0)     AS payment,
            COALESCE(d.payment_type, s.payment_type) AS payment_type,
            o.status
        FROM orders o
        JOIN shipments s ON s.order_id = o.order_id
        JOIN usersff u ON o.user_id = u.id
        LEFT JOIN order_reception_details d ON o.order_id = d.order_id
        {$whereSql}
        ORDER BY {$order_by} {$sort_dir}
        LIMIT ? OFFSET ?
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('MySQL prepare error (data): ' . $conn->error);
    }

    $bindTypes  = $types . 'ii';
    $bindParams = $params;
    $bindParams[] = $per_page;
    $bindParams[] = $offset;

    bindParams($stmt, $bindTypes, $bindParams);

    if (!$stmt->execute()) {
        throw new RuntimeException('MySQL execute error (data): ' . $stmt->error);
    }

    if (
        !$stmt->bind_result(
            $order_id,
            $order_date,
            $submission_date,
            $cityValue,
            $warehousesValue,
            $client_name,
            $payment,
            $payment_type,
            $status
        )
    ) {
        throw new RuntimeException('MySQL bind_result error (data): ' . $stmt->error);
    }

    $orders = [];
    while (true) {
        $fetchResult = $stmt->fetch();
        if ($fetchResult === false) {
            throw new RuntimeException('MySQL fetch error (data): ' . $stmt->error);
        }
        if ($fetchResult === null) {
            break;
        }

        $orders[] = [
            'order_id'        => (int)$order_id,
            'order_date'      => $order_date,
            'submission_date' => $submission_date,
            'city'            => $cityValue,
            'warehouses'      => $warehousesValue,
            'client'          => $client_name,
            'payment'         => (float)$payment,
            'payment_type'    => $payment_type,
            'status'          => $status,
        ];
    }
    $stmt->close();

    echo json_encode([
        'success' => true,
        'data'    => [
            'orders' => $orders,
            'total'  => (int)$total,
        ],
    ]);
    $conn->close();
    exit;
} catch (Throwable $e) {
    error_log('get_orders.php exception: ' . $e->getMessage());

    if (isset($stmt) && $stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'get_orders.php: ' . $e->getMessage(),
    ]);
    exit;
}
?>
