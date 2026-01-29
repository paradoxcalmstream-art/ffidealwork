<?php
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
require_once 'db_connection.php';

$role   = $_SESSION['role']    ?? 'client';
$userId = $_SESSION['user_id'] ?? 0;
$all    = isset($_GET['all']) ? (int)$_GET['all'] : 0;
$status = $_GET['status'] ?? [];
$orderIdFilter = $_GET['order_id'] ?? null;
$shipmentType = $_GET['shipment_type'] ?? null;
$cityFilter = isset($_GET['city']) ? trim((string)$_GET['city']) : '';
$routeFilterRaw = isset($_GET['route_id']) ? trim((string)$_GET['route_id']) : '';
$acceptDateFrom = isset($_GET['accept_date_from']) ? trim((string)$_GET['accept_date_from']) : '';
$acceptDateTo   = isset($_GET['accept_date_to']) ? trim((string)$_GET['accept_date_to']) : '';
$searchQuery    = isset($_GET['search']) ? trim((string)$_GET['search']) : '';

if ($acceptDateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $acceptDateFrom)) {
    $acceptDateFrom = '';
}
if ($acceptDateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $acceptDateTo)) {
    $acceptDateTo = '';
}
if ($searchQuery !== '') {
    $searchQuery = mb_substr($searchQuery, 0, 100);
}

try {
    $sql = "
        SELECT o.*,
               COALESCE(c.name, s.city) AS schedule_city,
               s.warehouses       AS schedule_warehouses,
               s.accept_date      AS schedule_accept_date,
               s.acceptance_end   AS schedule_accept_deadline,
               s.delivery_date    AS schedule_delivery_date,
               COALESCE(o.schedule_marketplace, s.marketplace) AS schedule_marketplace,
               s.driver_name      AS schedule_driver_name,
               s.driver_phone     AS schedule_driver_phone,
               s.car_brand        AS schedule_car_brand,
               s.car_number       AS schedule_car_number,
               s.route_id         AS schedule_route_id,
               COALESCE(o.route_id, s.route_id) AS resolved_route_id,
               r.hub_id           AS route_hub_id,
               r.departure_date   AS route_departure_date,
               r.status           AS route_status,
               r.warehouse_label  AS route_warehouse_label,
               d.boxes            AS reception_boxes,
               d.payment          AS reception_payment,
               d.payment_type     AS reception_payment_type,
               d.packaging_type   AS reception_packaging,
               d.photo_path       AS reception_photo,
               p.manager_id       AS processing_manager,
               p.started_at       AS processing_started,
               p.finished_at      AS processing_finished,
               p.is_completed     AS processing_done,
               p.comment          AS processing_comment,
               p.photo_path       AS processing_photo,
               u.first_name       AS client_first_name,
               u.last_name        AS client_last_name,
               u.phone            AS client_phone,
               MAX(orc.qr_code)        AS qr_code,
               MAX(pk.requested_at)    AS pickup_requested_at,
               MAX(sh.accept_time)     AS shipment_accept_time,
               MAX(pay.status)         AS sbp_payment_status,
               MAX(pay.pay_url)        AS sbp_payment_url,
               MAX(pay.external_id)    AS sbp_payment_external_id,
               MAX(pay.payment_type)   AS sbp_payment_type,
               MAX(pay.provider_name)  AS sbp_payment_provider
        FROM orders o
        LEFT JOIN schedules                s ON o.schedule_id = s.id
        LEFT JOIN routes                   r ON r.id = COALESCE(o.route_id, s.route_id)
        LEFT JOIN cities                   c ON c.id = s.city
        LEFT JOIN order_reception_details  d ON o.order_id   = d.order_id
        LEFT JOIN order_processing_details p ON o.order_id   = p.order_id
        LEFT JOIN usersff                  u ON o.user_id    = u.id
        LEFT JOIN order_reception_confirmations orc ON o.order_id = orc.order_id
        LEFT JOIN pickups                  pk ON o.order_id   = pk.order_id
        LEFT JOIN shipments                sh ON o.order_id   = sh.order_id
        LEFT JOIN payments                 pay ON sh.id       = pay.shipment_id
    ";
    $params = [];
    $types  = [];

    if ($orderIdFilter) {
        // IDOR FIX: Проверяем владельца заказа для клиентов
        if ($role === 'client' && $userId > 0) {
            $sql    .= " WHERE o.order_id = ? AND o.user_id = ?";
            $params[] = $orderIdFilter;
            $types[]  = "i";
            $params[] = $userId;
            $types[]  = "i";
        } else {
            $sql    .= " WHERE o.order_id = ?";
            $params[] = $orderIdFilter;
            $types[]  = "i";
        }
    } elseif ($role === 'client' && $userId > 0) {
        $sql    .= " WHERE o.user_id = ?";
        $params[] = $userId;
        $types[]  = "i";
    } elseif (!$all && $userId > 0) {
        $sql    .= " WHERE o.user_id = ?";
        $params[] = $userId;
        $types[]  = "i";
    }

    if (!empty($shipmentType)) {
        $sql    .= (empty($params) ? " WHERE" : " AND") . " o.shipment_type = ?";
        $params[] = $shipmentType;
        $types[]  = "s";
    }

    if (!is_array($status)) {
        $status = [$status];
    }
    if (!empty($status)) {
        $placeholders = implode(',', array_fill(0, count($status), '?'));
        $sql    .= (empty($params) ? " WHERE" : " AND") . " o.status IN ($placeholders)";
        foreach ($status as $st) {
            $params[] = $st;
            $types[]  = "s";
        }
    }

    if ($cityFilter !== '') {
        $sql    .= (empty($params) ? " WHERE" : " AND") . " COALESCE(c.name, s.city) = ?";
        $params[] = $cityFilter;
        $types[]  = "s";
    }

    if ($routeFilterRaw !== '') {
        $routeParts = preg_split('/[\s,]+/', $routeFilterRaw, -1, PREG_SPLIT_NO_EMPTY);
        $routeIds = array_values(array_unique(array_filter(array_map('intval', $routeParts), static function ($id) {
            return $id > 0;
        })));
        if (!empty($routeIds)) {
            $placeholders = implode(',', array_fill(0, count($routeIds), '?'));
            $sql .= (empty($params) ? " WHERE" : " AND") . " COALESCE(o.route_id, s.route_id) IN ($placeholders)";
            foreach ($routeIds as $rid) {
                $params[] = $rid;
                $types[]  = "i";
            }
        }
    }

    if ($acceptDateFrom !== '') {
        $sql    .= (empty($params) ? " WHERE" : " AND") . " DATE(s.accept_date) >= ?";
        $params[] = $acceptDateFrom;
        $types[]  = "s";
    }

    if ($acceptDateTo !== '') {
        $sql    .= (empty($params) ? " WHERE" : " AND") . " DATE(s.accept_date) <= ?";
        $params[] = $acceptDateTo;
        $types[]  = "s";
    }

    if ($searchQuery !== '') {
        $sql    .= (empty($params) ? " WHERE" : " AND") . " (" .
            "CAST(o.order_id AS CHAR) LIKE ? OR " .
            "o.company_name LIKE ? OR " .
            "o.store_name LIKE ? OR " .
            "u.first_name LIKE ? OR " .
            "u.last_name LIKE ? OR " .
            "CONCAT_WS(' ', u.first_name, u.last_name) LIKE ?" .
        ")";
        $likeValue = '%' . $searchQuery . '%';
        for ($i = 0; $i < 6; $i++) {
            $params[] = $likeValue;
            $types[]  = "s";
        }
    }

    // Исключаем удалённые заказы
    $sql .= (empty($params) ? " WHERE" : " AND") . " o.is_deleted = 0 AND o.status <> 'Удалён клиентом'";

    $sql .= " GROUP BY o.order_id";
    $sql .= " ORDER BY o.order_date DESC";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Ошибка подготовки запроса: " . $conn->error);
    }
    if (!empty($params)) {
        $stmt->bind_param(implode('', $types), ...$params);
    }
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $stmt->close();
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Ошибка подготовки запроса: " . $conn->error);
            }
            if (!empty($params)) {
                $stmt->bind_param(implode('', $types), ...$params);
            }
        }
        $executeSuccess = $stmt->execute();
        if ($executeSuccess) break;
        if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
        throw new Exception("Ошибка выполнения запроса: " . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $stmt->close();
        throw new Exception("Ошибка получения результата запроса");
    }

    $orderRows = [];
    $orderIds  = [];
    while ($row = $result->fetch_assoc()) {
        $orderRows[] = $row;
        if (!empty($row['order_id'])) {
            $orderIds[] = (int)$row['order_id'];
        }
    }
    $stmt->close();

    $itemsByOrder = [];
    if (!empty($orderIds)) {
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $itemsSql = "
            SELECT order_id,
                   barcode,
                   total_qty,
                   koledino_qty,
                   elektrostal_qty,
                   tula_qty,
                   kazan_qty,
                   ryazan_qty,
                   kotovsk_qty,
                   krasnodar_qty,
                   nevinnomyssk_qty,
                   remaining_qty
            FROM order_items
            WHERE order_id IN ($placeholders)
        ";
        $itemsStmt = $conn->prepare($itemsSql);
        if (!$itemsStmt) {
            throw new Exception("Ошибка подготовки запроса товаров: " . $conn->error);
        }
        $itemsTypes = str_repeat('i', count($orderIds));
        $itemsStmt->bind_param($itemsTypes, ...$orderIds);
        // Обработка ошибки 1615
        $itemsMaxAttempts = 3;
        $itemsExecuteSuccess = false;
        for ($itemsAttempt = 0; $itemsAttempt < $itemsMaxAttempts; $itemsAttempt++) {
            if ($itemsAttempt > 0) {
                $itemsStmt->close();
                $itemsStmt = $conn->prepare($itemsSql);
                if (!$itemsStmt) {
                    throw new Exception("Ошибка подготовки запроса товаров: " . $conn->error);
                }
                $itemsStmt->bind_param($itemsTypes, ...$orderIds);
            }
            $itemsExecuteSuccess = $itemsStmt->execute();
            if ($itemsExecuteSuccess) break;
            if ($itemsStmt->errno == 1615 && $itemsAttempt < $itemsMaxAttempts - 1) continue;
            throw new Exception("Ошибка выполнения запроса товаров: " . $itemsStmt->error);
        }
        $itemsResult = $itemsStmt->get_result();
        if ($itemsResult === false) {
            $itemsStmt->close();
            throw new Exception("Ошибка получения результата запроса товаров");
        }
        while ($itemRow = $itemsResult->fetch_assoc()) {
            $id = (int)$itemRow['order_id'];
            if (!isset($itemsByOrder[$id])) {
                $itemsByOrder[$id] = [];
            }
            $itemsByOrder[$id][] = [
                'barcode'            => $itemRow['barcode'] ?? '',
                'total_qty'          => (int)($itemRow['total_qty'] ?? 0),
                'koledino_qty'       => (int)($itemRow['koledino_qty'] ?? 0),
                'elektrostal_qty'    => (int)($itemRow['elektrostal_qty'] ?? 0),
                'tula_qty'           => (int)($itemRow['tula_qty'] ?? 0),
                'kazan_qty'          => (int)($itemRow['kazan_qty'] ?? 0),
                'ryazan_qty'         => (int)($itemRow['ryazan_qty'] ?? 0),
                'kotovsk_qty'        => (int)($itemRow['kotovsk_qty'] ?? 0),
                'krasnodar_qty'      => (int)($itemRow['krasnodar_qty'] ?? 0),
                'nevinnomyssk_qty'   => (int)($itemRow['nevinnomyssk_qty'] ?? 0),
                'remaining_qty'      => (int)($itemRow['remaining_qty'] ?? 0),
            ];
        }
        $itemsStmt->close();
    }

    $orders = [];
    foreach ($orderRows as $row) {
        $decodedPhoto = json_decode($row['reception_photo'] ?? '', true);

        // Получаем информацию о коробках нестандартных размеров
        $boxGroups = [];
        $stmtB = $conn->prepare("SELECT box_length, box_width, box_height, box_count FROM order_boxes WHERE order_id = ?");
        if ($stmtB) {
            $stmtB->bind_param("i", $row['order_id']);
            // Обработка ошибки 1615
            $boxMaxAttempts = 3;
            $boxExecuteSuccess = false;
            for ($boxAttempt = 0; $boxAttempt < $boxMaxAttempts; $boxAttempt++) {
                if ($boxAttempt > 0) {
                    $stmtB->close();
                    $stmtB = $conn->prepare("SELECT box_length, box_width, box_height, box_count FROM order_boxes WHERE order_id = ?");
                    if (!$stmtB) break;
                    $stmtB->bind_param("i", $row['order_id']);
                }
                $boxExecuteSuccess = $stmtB->execute();
                if ($boxExecuteSuccess) break;
                if ($stmtB->errno == 1615 && $boxAttempt < $boxMaxAttempts - 1) continue;
                break; // Пропускаем коробки для этого заказа при ошибке
            }
            if ($boxExecuteSuccess) {
                $resB = $stmtB->get_result();
                if ($resB !== false) {
                    while ($b = $resB->fetch_assoc()) {
                        $boxGroups[] = $b;
                    }
                }
            }
            $stmtB->close();
        }

        $orders[] = [
            "order_id"      => $row['order_id'] ?? 0,
            "order_date"    => $row['order_date'] ?? '—',
            "company_name"  => $row['company_name'] ?? '—',
            "store_name"    => $row['store_name'] ?? '—',
            "shipment_type" => $row['shipment_type'] ?? '—',
            "comment"       => $row['comment'] ?? '—',
            "status"        => $row['status'] ?? 'Не указан',
            "packaging_type"=> $row['packaging_type'] ?? '—',
            "marketplace_wildberries" => !empty($row['marketplace_wildberries']),
            "marketplace_ozon"       => !empty($row['marketplace_ozon']),
            "client_id"     => $row['user_id'] ?? 0,
            "route_id"      => !empty($row['resolved_route_id']) ? (int)$row['resolved_route_id'] : null,
            "source_order_id" => $row['source_order_id'] ?? null,
            "items"         => $itemsByOrder[(int)$row['order_id']] ?? [],
            "is_rejected"   => false,
            "requested_at"  => $row['pickup_requested_at'] ?? null,
            "accept_time"   => $row['shipment_accept_time'] ?? null,
            "client_info"   => [
                "first_name" => $row['client_first_name'] ?? '',
                "last_name"  => $row['client_last_name'] ?? '',
                "phone"      => $row['client_phone'] ?? ''
            ],
            "schedule"      => [
                "id"              => $row['schedule_id'] ?? null,
                "route_id"       => !empty($row['schedule_route_id']) ? (int)$row['schedule_route_id'] : null,
                "city"            => $row['schedule_city'] ?? null,
                "warehouses"      => $row['schedule_warehouses'] ?? null,
                "accept_date"     => $row['schedule_accept_date'] ?? null,
                "accept_deadline" => $row['schedule_accept_deadline'] ?? null,
                "delivery_date"   => $row['schedule_delivery_date'] ?? null,
                "driver_name"     => $row['schedule_driver_name'] ?? null,
                "driver_phone"    => $row['schedule_driver_phone'] ?? null,
                "car_brand"       => $row['schedule_car_brand'] ?? null,
                "car_number"      => $row['schedule_car_number'] ?? null,
                "marketplace"     => $row['schedule_marketplace'] ?? null
            ],
            "route" => [
                "id"              => !empty($row['resolved_route_id']) ? (int)$row['resolved_route_id'] : null,
                "hub_id"          => $row['route_hub_id'] ?? null,
                "departure_date"  => $row['route_departure_date'] ?? null,
                "status"          => $row['route_status'] ?? null,
                "warehouse_label" => $row['route_warehouse_label'] ?? null
            ],
            "reception" => [
                "boxes"          => $row['reception_boxes'] ?? 0,
                "payment"        => $row['reception_payment'] ?? 0.00,
                "payment_type"   => $row['reception_payment_type'] ?? '',
                "packaging_type" => $row['reception_packaging'] ?? '',
                "photo_path"     => is_array($decodedPhoto) ? $decodedPhoto : []
            ],
            "processing" => [
                "manager_id"    => $row['processing_manager'] ?? null,
                "started_at"    => $row['processing_started'] ?? null,
                "finished_at"   => $row['processing_finished'] ?? null,
                "is_completed"  => !empty($row['processing_done']),
                "comment"       => $row['processing_comment'] ?? '',
                "photo_path"    => $row['processing_photo'] ?? ''
            ],
            "qr_code"      => $row['qr_code'] ?? null,
            "schedule_marketplace" => $row['schedule_marketplace'] ?? null,
            "custom_boxes" => $boxGroups,
            "sbp_payment_status" => $row['sbp_payment_status'] ?? null,
            "sbp_payment_url" => $row['sbp_payment_url'] ?? null,
            "sbp_payment_external_id" => $row['sbp_payment_external_id'] ?? null,
            "sbp_payment_type" => $row['sbp_payment_type'] ?? null,
            "sbp_payment_provider" => $row['sbp_payment_provider'] ?? null,
            "payment_status" => $row['payment_status'] ?? 'не оплачен'
        ];
    }
    echo json_encode(["success" => true, "orders" => $orders]);
} catch (Exception $e) {
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}
$conn->close();
?>
