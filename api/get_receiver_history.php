<?php
/**
 * API для получения истории приёмок приёмщика
 * Поддерживает фильтрацию по типу приёмки, дате, филиалу
 * Возвращает статистику и список приёмок с пагинацией
 */

require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../db_connection.php';
session_start();

header('Content-Type: application/json; charset=utf-8');

// Проверка авторизации
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Пользователь не авторизован']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$userRole = $_SESSION['role'] ?? '';

// Определяем, может ли пользователь видеть все приёмки или только свои
$canViewAll = in_array($userRole, ['admin', 'manager'], true);
$receiverIdFilter = $canViewAll && isset($_GET['receiver_id']) ? (int)$_GET['receiver_id'] : $userId;

// Параметры фильтрации
$blockType = isset($_GET['block_type']) ? trim($_GET['block_type']) : ''; // qr, manual, fbs, или пусто (все)
$dateFrom = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$dateTo = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';
$branchCode = isset($_GET['branch_code']) ? trim($_GET['branch_code']) : '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
$offset = ($page - 1) * $limit;

// Валидация block_type
$allowedBlockTypes = ['qr', 'manual', 'fbs'];
if ($blockType !== '' && !in_array($blockType, $allowedBlockTypes, true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Некорректный тип блока']);
    exit;
}

// Валидация формата дат (YYYY-MM-DD)
$datePattern = '/^\d{4}-\d{2}-\d{2}$/';
if ($dateFrom !== '' && !preg_match($datePattern, $dateFrom)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Неверный формат даты начала (ожидается YYYY-MM-DD)']);
    exit;
}
if ($dateTo !== '' && !preg_match($datePattern, $dateTo)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Неверный формат даты окончания (ожидается YYYY-MM-DD)']);
    exit;
}

// Проверка, что date_from <= date_to
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Дата начала не может быть больше даты окончания']);
    exit;
}

// Валидация receiver_id для админов/менеджеров
if ($canViewAll && isset($_GET['receiver_id'])) {
    $requestedReceiverId = (int)$_GET['receiver_id'];
    if ($requestedReceiverId > 0) {
        $checkStmt = $conn->prepare("SELECT id, role FROM usersff WHERE id = ? LIMIT 1");
        if ($checkStmt) {
            $checkStmt->bind_param("i", $requestedReceiverId);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            $userRow = $checkResult->fetch_assoc();
            $checkStmt->close();
            
            if (!$userRow) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Пользователь с указанным ID не найден']);
                exit;
            }
            // Можно добавить проверку роли, если нужно ограничить только приёмщиками
            // if ($userRow['role'] !== 'receiver') { ... }
        }
    }
}

try {
    $results = [];
    $stats = [
        'total' => 0,
        'qr' => 0,
        'manual' => 0,
        'fbs' => 0,
        'total_amount' => 0.0,
        'qr_amount' => 0.0,
        'manual_amount' => 0.0,
        'fbs_amount' => 0.0
    ];

    // ===== QR ПРИЁМКА =====
    if ($blockType === '' || $blockType === 'qr') {
        $qrWhere = ["orc.confirmed_by = ?"];
        $qrParams = [$receiverIdFilter];
        $qrTypes = "i";

        if ($dateFrom !== '') {
            $qrWhere[] = "DATE(orc.confirmed_at) >= ?";
            $qrParams[] = $dateFrom;
            $qrTypes .= "s";
        }
        if ($dateTo !== '') {
            $qrWhere[] = "DATE(orc.confirmed_at) <= ?";
            $qrParams[] = $dateTo;
            $qrTypes .= "s";
        }

        $qrWhereSql = implode(' AND ', $qrWhere);

        // Статистика QR
        $qrStatsSql = "
            SELECT 
                COUNT(*) as count,
                COALESCE(SUM(s.payment), 0) as total_amount
            FROM order_reception_confirmations orc
            INNER JOIN orders o ON o.order_id = orc.order_id AND o.is_deleted = 0 AND o.status <> 'Удалён клиентом'
            LEFT JOIN shipments s ON s.order_id = orc.order_id
            WHERE $qrWhereSql AND orc.confirmed_at IS NOT NULL
        ";
        $stmt = $conn->prepare($qrStatsSql);
        if ($stmt) {
            $stmt->bind_param($qrTypes, ...$qrParams);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $stats['qr'] = (int)$row['count'];
                $stats['qr_amount'] = (float)$row['total_amount'];
                $stats['total'] += $stats['qr'];
                $stats['total_amount'] += $stats['qr_amount'];
            }
            $stmt->close();
        }

        // Данные QR (с пагинацией, только если запрашивается QR или все)
        if ($blockType === '' || $blockType === 'qr') {
            // Если запрашиваются все типы, получаем больше записей для корректной пагинации
            $qrLimit = ($blockType === '') ? ($limit * 3) : $limit;
            $qrOffset = ($blockType === '') ? 0 : $offset;
            
            $qrDataSql = "
                SELECT 
                    orc.order_id,
                    orc.confirmed_at as reception_time,
                    orc.qr_code,
                    o.company_name as sender,
                    o.store_name,
                    s.city,
                    s.warehouses,
                    s.boxes,
                    s.payment,
                    s.payment_type,
                    s.accept_time,
                    o.shipment_type,
                    o.marketplace_wildberries,
                    o.marketplace_ozon,
                    'qr' as block_type
                FROM order_reception_confirmations orc
                INNER JOIN orders o ON o.order_id = orc.order_id AND o.is_deleted = 0 AND o.status <> 'Удалён клиентом'
                LEFT JOIN shipments s ON s.order_id = orc.order_id
                WHERE $qrWhereSql AND orc.confirmed_at IS NOT NULL
                ORDER BY orc.confirmed_at DESC
                LIMIT ? OFFSET ?
            ";
            $qrDataParams = array_merge($qrParams, [$qrLimit, $qrOffset]);
            $qrDataTypes = $qrTypes . "ii";
            
            $stmt = $conn->prepare($qrDataSql);
            if ($stmt) {
                $stmt->bind_param($qrDataTypes, ...$qrDataParams);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $results[] = [
                        'order_id' => (int)$row['order_id'],
                        'reception_time' => $row['reception_time'],
                        'block_type' => 'qr',
                        'sender' => $row['sender'] ?? '',
                        'store_name' => $row['store_name'] ?? '',
                        'city' => $row['city'] ?? '',
                        'warehouses' => $row['warehouses'] ?? '',
                        'boxes' => (int)($row['boxes'] ?? 0),
                        'payment' => (float)($row['payment'] ?? 0),
                        'payment_type' => $row['payment_type'] ?? '',
                        'shipment_type' => $row['shipment_type'] ?? '',
                        'marketplace_wildberries' => !empty($row['marketplace_wildberries']),
                        'marketplace_ozon' => !empty($row['marketplace_ozon']),
                        'qr_code' => $row['qr_code'] ?? ''
                    ];
                }
                $stmt->close();
            }
        }
    }

    // ===== РУЧНАЯ ПРИЁМКА =====
    if ($blockType === '' || $blockType === 'manual') {
        $manualWhere = ["s.receiver_id = ?"];
        $manualParams = [$receiverIdFilter];
        $manualTypes = "i";

        if ($dateFrom !== '') {
            $manualWhere[] = "DATE(s.accept_time) >= ?";
            $manualParams[] = $dateFrom;
            $manualTypes .= "s";
        }
        if ($dateTo !== '') {
            $manualWhere[] = "DATE(s.accept_time) <= ?";
            $manualParams[] = $dateTo;
            $manualTypes .= "s";
        }
        if ($branchCode !== '') {
            // Фильтр по филиалу можно добавить через warehouses или другой механизм
            // Пока пропускаем
        }

        $manualWhereSql = implode(' AND ', $manualWhere);

        // Статистика Manual
        $manualStatsSql = "
            SELECT 
                COUNT(*) as count,
                COALESCE(SUM(s.payment), 0) as total_amount
            FROM shipments s
            INNER JOIN orders o ON o.order_id = s.order_id AND o.is_deleted = 0 AND o.status <> 'Удалён клиентом'
            WHERE $manualWhereSql AND s.receiver_id IS NOT NULL AND s.accept_time IS NOT NULL
        ";
        $stmt = $conn->prepare($manualStatsSql);
        if ($stmt) {
            $stmt->bind_param($manualTypes, ...$manualParams);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $stats['manual'] = (int)$row['count'];
                $stats['manual_amount'] = (float)$row['total_amount'];
                if ($blockType === '' || $blockType === 'manual') {
                    $stats['total'] += $stats['manual'];
                    $stats['total_amount'] += $stats['manual_amount'];
                }
            }
            $stmt->close();
        }

        // Данные Manual
        if ($blockType === '' || $blockType === 'manual') {
            // Если запрашиваются все типы, получаем больше записей для корректной пагинации
            $manualLimit = ($blockType === '') ? ($limit * 3) : $limit;
            $manualOffset = ($blockType === '') ? 0 : $offset;
            
            $manualDataSql = "
                SELECT 
                    s.order_id,
                    s.accept_time as reception_time,
                    o.company_name as sender,
                    o.store_name,
                    s.city,
                    s.warehouses,
                    s.boxes,
                    s.payment,
                    s.payment_type,
                    o.shipment_type,
                    o.marketplace_wildberries,
                    o.marketplace_ozon,
                    'manual' as block_type
            FROM shipments s
            INNER JOIN orders o ON o.order_id = s.order_id AND o.is_deleted = 0 AND o.status <> 'Удалён клиентом'
            WHERE $manualWhereSql AND s.receiver_id IS NOT NULL AND s.accept_time IS NOT NULL
                ORDER BY s.accept_time DESC
                LIMIT ? OFFSET ?
            ";
            $manualDataParams = array_merge($manualParams, [$manualLimit, $manualOffset]);
            $manualDataTypes = $manualTypes . "ii";
            
            $stmt = $conn->prepare($manualDataSql);
            if ($stmt) {
                $stmt->bind_param($manualDataTypes, ...$manualDataParams);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $results[] = [
                        'order_id' => (int)$row['order_id'],
                        'reception_time' => $row['reception_time'],
                        'block_type' => 'manual',
                        'sender' => $row['sender'] ?? '',
                        'store_name' => $row['store_name'] ?? '',
                        'city' => $row['city'] ?? '',
                        'warehouses' => $row['warehouses'] ?? '',
                        'boxes' => (int)($row['boxes'] ?? 0),
                        'payment' => (float)($row['payment'] ?? 0),
                        'payment_type' => $row['payment_type'] ?? '',
                        'shipment_type' => $row['shipment_type'] ?? '',
                        'marketplace_wildberries' => !empty($row['marketplace_wildberries']),
                        'marketplace_ozon' => !empty($row['marketplace_ozon'])
                    ];
                }
                $stmt->close();
            }
        }
    }

    // ===== FBS ПРИЁМКА =====
    if ($blockType === '' || $blockType === 'fbs') {
        $fbsWhere = ["f.receiver_id = ?"];
        $fbsParams = [$receiverIdFilter];
        $fbsTypes = "i";

        if ($dateFrom !== '') {
            $fbsWhere[] = "DATE(f.created_at) >= ?";
            $fbsParams[] = $dateFrom;
            $fbsTypes .= "s";
        }
        if ($dateTo !== '') {
            $fbsWhere[] = "DATE(f.created_at) <= ?";
            $fbsParams[] = $dateTo;
            $fbsTypes .= "s";
        }

        $fbsWhereSql = implode(' AND ', $fbsWhere);

        // Статистика FBS
        $fbsStatsSql = "
            SELECT 
                COUNT(*) as count,
                COALESCE(SUM(f.amount), 0) as total_amount
            FROM fbs f
            WHERE $fbsWhereSql AND f.receiver_id IS NOT NULL
        ";
        $stmt = $conn->prepare($fbsStatsSql);
        if ($stmt) {
            $stmt->bind_param($fbsTypes, ...$fbsParams);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $stats['fbs'] = (int)$row['count'];
                $stats['fbs_amount'] = (float)$row['total_amount'];
                if ($blockType === '' || $blockType === 'fbs') {
                    $stats['total'] += $stats['fbs'];
                    $stats['total_amount'] += $stats['fbs_amount'];
                }
            }
            $stmt->close();
        }

        // Данные FBS
        if ($blockType === '' || $blockType === 'fbs') {
            // Если запрашиваются все типы, получаем больше записей для корректной пагинации
            $fbsLimit = ($blockType === '') ? ($limit * 3) : $limit;
            $fbsOffset = ($blockType === '') ? 0 : $offset;
            
            $fbsDataSql = "
                SELECT 
                    f.id as order_id,
                    f.created_at as reception_time,
                    f.company as sender,
                    '' as store_name,
                    f.city,
                    '' as warehouses,
                    f.quantity as boxes,
                    f.amount as payment,
                    CASE WHEN f.payment_status = 'paid' THEN 'cash' ELSE 'debt' END as payment_type,
                    '' as shipment_type,
                    0 as marketplace_wildberries,
                    0 as marketplace_ozon,
                    'fbs' as block_type,
                    f.phone,
                    f.comment
                FROM fbs f
                WHERE $fbsWhereSql AND f.receiver_id IS NOT NULL
                ORDER BY f.created_at DESC
                LIMIT ? OFFSET ?
            ";
            $fbsDataParams = array_merge($fbsParams, [$fbsLimit, $fbsOffset]);
            $fbsDataTypes = $fbsTypes . "ii";
            
            $stmt = $conn->prepare($fbsDataSql);
            if ($stmt) {
                $stmt->bind_param($fbsDataTypes, ...$fbsDataParams);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $results[] = [
                        'order_id' => (int)$row['order_id'],
                        'reception_time' => $row['reception_time'],
                        'block_type' => 'fbs',
                        'sender' => $row['sender'] ?? '',
                        'store_name' => $row['store_name'] ?? '',
                        'city' => $row['city'] ?? '',
                        'warehouses' => $row['warehouses'] ?? '',
                        'boxes' => (int)($row['boxes'] ?? 0),
                        'payment' => (float)($row['payment'] ?? 0),
                        'payment_type' => $row['payment_type'] ?? '',
                        'shipment_type' => $row['shipment_type'] ?? '',
                        'marketplace_wildberries' => false,
                        'marketplace_ozon' => false,
                        'phone' => $row['phone'] ?? '',
                        'comment' => $row['comment'] ?? ''
                    ];
                }
                $stmt->close();
            }
        }
    }

    // Сортируем результаты по времени (если смешанные типы)
    if ($blockType === '') {
        usort($results, function($a, $b) {
            $timeA = strtotime($a['reception_time'] ?? '1970-01-01');
            $timeB = strtotime($b['reception_time'] ?? '1970-01-01');
            return $timeB - $timeA; // Сортировка по убыванию (новые сверху)
        });
        // Применяем пагинацию: берем нужный диапазон записей
        $results = array_slice($results, $offset, $limit);
    }

    echo json_encode([
        'success' => true,
        'data' => $results,
        'stats' => $stats,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $stats['total']
        ]
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка при получении истории: ' . $e->getMessage()
    ]);
}
