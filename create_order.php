<?php
function log_debug($msg, $context = []) {
    $log_file = __DIR__ . '/logs/shipments_debug.log';
    $time = date('Y-m-d H:i:s');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
    $session = $_SESSION['role'] ?? 'none';
    $user = $_SESSION['user_id'] ?? '0';
    $ctx = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    file_put_contents($log_file, "[$time][$ip][uid:$user][role:$session] $msg | $ctx\n", FILE_APPEND);
}
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connection.php';
require_once 'lib/activity_logger.php';

$rawData = file_get_contents('php://input');
$data = json_decode($rawData, true);
if (!$data || !is_array($data)) {
    echo json_encode(["success" => false, "message" => "Неверный формат JSON"]);
    exit;
}

$company_name  = trim($data['company_name'] ?? '');
$store_name    = trim($data['store_name'] ?? '');
$shipment_type = $data['shipment_type'] ?? 'FBO';
$comment       = trim($data['comment'] ?? '');
$packaging_raw = $data['packaging_type'] ?? 'Box';
$marketplace_wb = !empty($data['marketplace_wildberries']) ? 1 : 0;
$marketplace_ozon = !empty($data['marketplace_ozon']) ? 1 : 0;
$items = $data['items'] ?? [];
$schedule_id = isset($data['schedule_id']) ? (int)$data['schedule_id'] : 0;

if ($company_name === '' || !is_array($items) || count($items) === 0) {
    echo json_encode(["success" => false, "message" => "Заполните ИП и добавьте товары"]);
    exit;
}

$userId = $_SESSION['user_id'] ?? 0;
if ($userId === 0) {
    echo json_encode(["success" => false, "message" => "Пользователь не авторизован"]);
    exit;
}

$translations = [
    "Box" => "Коробка",
    "box" => "Коробка",
    "Envelope" => "Конверт",
    "envelope" => "Конверт",
    "Pallet" => "Паллета",
    "pallet" => "Паллета"
];
$packaging_type = $translations[$packaging_raw] ?? $packaging_raw;

// Получаем данные расписания
$schedule_city = $schedule_accept_date = $schedule_accept_time = $schedule_timeslot = $schedule_delivery_date = $schedule_marketplace = $schedule_warehouses = null;
$schedule_route_id = null;

if ($schedule_id) {
    $stmt = $conn->prepare("SELECT city, accept_date, accept_time, timeslot, delivery_date, marketplace, warehouses, route_id FROM schedules WHERE id = ?");
    if (!$stmt) {
        echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
        exit;
    }
    $stmt->bind_param("i", $schedule_id);
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $stmt->close();
            $stmt = $conn->prepare("SELECT city, accept_date, accept_time, timeslot, delivery_date, marketplace, warehouses, route_id FROM schedules WHERE id = ?");
            if (!$stmt) {
                echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
                exit;
            }
            $stmt->bind_param("i", $schedule_id);
        }
        $executeSuccess = $stmt->execute();
        if ($executeSuccess) {
            break;
        }
        if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) {
            continue;
        }
        // Другая ошибка или последняя попытка
        $errorMsg = $stmt->error; // Сохраняем ошибку ДО закрытия
        $stmt->close();
        echo json_encode(["success" => false, "message" => "Ошибка выполнения запроса: " . $errorMsg]);
        exit;
    }
    $stmt->bind_result($schedule_city, $schedule_accept_date, $schedule_accept_time, $schedule_timeslot, $schedule_delivery_date, $schedule_marketplace, $schedule_warehouses, $schedule_route_id);
    $stmt->fetch();
    $stmt->close();
}

$order_route_id = ($schedule_route_id !== null && (int)$schedule_route_id > 0) ? (int)$schedule_route_id : null;

// Если город расписания числовой, заменяем на название города
if ($schedule_city !== null && is_numeric($schedule_city)) {
    $stmtCity = $conn->prepare("SELECT name FROM cities WHERE id = ?");
    if (!$stmtCity) {
        echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
        exit;
    }
    $cityId = (int)$schedule_city;
    $stmtCity->bind_param("i", $cityId);
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $stmtCity->close();
            $stmtCity = $conn->prepare("SELECT name FROM cities WHERE id = ?");
            if (!$stmtCity) {
                echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
                exit;
            }
            $stmtCity->bind_param("i", $cityId);
        }
        $executeSuccess = $stmtCity->execute();
        if ($executeSuccess) {
            break;
        }
        if ($stmtCity->errno == 1615 && $attempt < $maxAttempts - 1) {
            continue;
        }
        // Другая ошибка или последняя попытка
        $errorMsg = $stmtCity->error; // Сохраняем ошибку ДО закрытия
        $stmtCity->close();
        echo json_encode(["success" => false, "message" => "Ошибка выполнения запроса: " . $errorMsg]);
        exit;
    }
    $resCity = $stmtCity->get_result();
    if ($resCity === false) {
        $stmtCity->close();
        $conn->close();
        echo json_encode(["success" => false, "message" => "Ошибка получения результата запроса"]);
        exit;
    }
    if ($rowCity = $resCity->fetch_assoc()) {
        $schedule_city = $rowCity['name'];
    } else {
        $stmtCity->close();
        $conn->close();
        echo json_encode(["success" => false, "message" => "Некорректный город"]);
        exit;
    }
    $stmtCity->close();
}

// Проверка доступности типа отправки для города
if ($schedule_city !== null) {
    // Определяем ID города для проверки
    // После строки 86 $schedule_city уже преобразован в название города
    $cityIdForCheck = null;
    $stmtCityCheck = $conn->prepare("SELECT id FROM cities WHERE name = ? LIMIT 1");
    if ($stmtCityCheck) {
        $stmtCityCheck->bind_param("s", $schedule_city);
        // Обработка ошибки 1615
        $maxAttempts = 3;
        $executeSuccess = false;
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                $stmtCityCheck->close();
                $stmtCityCheck = $conn->prepare("SELECT id FROM cities WHERE name = ? LIMIT 1");
                if (!$stmtCityCheck) {
                    break;
                }
                $stmtCityCheck->bind_param("s", $schedule_city);
            }
            $executeSuccess = $stmtCityCheck->execute();
            if ($executeSuccess) {
                break;
            }
            if ($stmtCityCheck->errno == 1615 && $attempt < $maxAttempts - 1) {
                continue;
            }
            // Другая ошибка - выходим из цикла
            break;
        }
        if ($executeSuccess) {
            $resCityCheck = $stmtCityCheck->get_result();
            if ($resCityCheck !== false) {
                if ($rowCityCheck = $resCityCheck->fetch_assoc()) {
                    $cityIdForCheck = (int)$rowCityCheck['id'];
                }
            }
        }
        $stmtCityCheck->close();
    }
    
    if ($cityIdForCheck) {
        $stmtPackaging = $conn->prepare("SELECT boxes_enabled, pallets_enabled FROM cities WHERE id = ? LIMIT 1");
        if ($stmtPackaging) {
            $stmtPackaging->bind_param("i", $cityIdForCheck);
            // Обработка ошибки 1615
            $maxAttempts = 3;
            $executeSuccess = false;
            for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                if ($attempt > 0) {
                    $stmtPackaging->close();
                    $stmtPackaging = $conn->prepare("SELECT boxes_enabled, pallets_enabled FROM cities WHERE id = ? LIMIT 1");
                    if (!$stmtPackaging) {
                        break;
                    }
                    $stmtPackaging->bind_param("i", $cityIdForCheck);
                }
                $executeSuccess = $stmtPackaging->execute();
                if ($executeSuccess) {
                    break;
                }
                if ($stmtPackaging->errno == 1615 && $attempt < $maxAttempts - 1) {
                    continue;
                }
                // Другая ошибка - выходим из цикла
                break;
            }
            if ($executeSuccess) {
                $resPackaging = $stmtPackaging->get_result();
                if ($resPackaging !== false) {
                    if ($rowPackaging = $resPackaging->fetch_assoc()) {
                        $isBox = in_array(strtolower($packaging_raw), ['box', 'коробка', 'короба']);
                        $isPallet = in_array(strtolower($packaging_raw), ['pallet', 'паллета', 'паллет']);
                        
                        if ($isBox && !$rowPackaging['boxes_enabled']) {
                            echo json_encode(["success" => false, "message" => "Тип отправки 'Короба' недоступен для этого города"], JSON_UNESCAPED_UNICODE);
                            exit;
                        }
                        
                        if ($isPallet && !$rowPackaging['pallets_enabled']) {
                            echo json_encode(["success" => false, "message" => "Тип отправки 'Паллета' недоступен для этого города"], JSON_UNESCAPED_UNICODE);
                            exit;
                        }
                    }
                }
            }
            $stmtPackaging->close();
        }
    }
}

$conn->begin_transaction();
try {
    $status = 'Выгрузите товар';
    $stmt = $conn->prepare("
        INSERT INTO orders
        (company_name, store_name, shipment_type, comment, status, user_id, packaging_type,
         marketplace_wildberries, marketplace_ozon, schedule_id, route_id,
         schedule_city, schedule_accept_date, schedule_accept_time, schedule_timeslot,
         schedule_delivery_date, schedule_marketplace, schedule_warehouses)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$stmt) {
        $conn->rollback();
        echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
        exit;
    }
    $stmt->bind_param(
        "sssssisiiiisssssss",
        $company_name,
        $store_name,
        $shipment_type,
        $comment,
        $status,
        $userId,
        $packaging_type,
        $marketplace_wb,
        $marketplace_ozon,
        $schedule_id,
        $order_route_id,
        $schedule_city,
        $schedule_accept_date,
        $schedule_accept_time,
        $schedule_timeslot,
        $schedule_delivery_date,
        $schedule_marketplace,
        $schedule_warehouses
    );
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $stmt->close();
            $stmt = $conn->prepare("
                INSERT INTO orders
                (company_name, store_name, shipment_type, comment, status, user_id, packaging_type,
                 marketplace_wildberries, marketplace_ozon, schedule_id, route_id,
                 schedule_city, schedule_accept_date, schedule_accept_time, schedule_timeslot,
                 schedule_delivery_date, schedule_marketplace, schedule_warehouses)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$stmt) {
                $conn->rollback();
                echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
                exit;
            }
            $stmt->bind_param(
                "sssssisiiiisssssss",
                $company_name,
                $store_name,
                $shipment_type,
                $comment,
                $status,
                $userId,
                $packaging_type,
                $marketplace_wb,
                $marketplace_ozon,
                $schedule_id,
                $order_route_id,
                $schedule_city,
                $schedule_accept_date,
                $schedule_accept_time,
                $schedule_timeslot,
                $schedule_delivery_date,
                $schedule_marketplace,
                $schedule_warehouses
            );
        }
        $executeSuccess = $stmt->execute();
        if ($executeSuccess) {
            break;
        }
        if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) {
            continue;
        }
        // Другая ошибка или последняя попытка
        $errorMsg = $stmt->error; // Сохраняем ошибку ДО закрытия
        $stmt->close();
        $conn->rollback();
        echo json_encode(["success" => false, "message" => "Ошибка выполнения запроса: " . $errorMsg]);
        exit;
    }
    $orderId = $stmt->insert_id;
    $stmt->close();

    $itemSQL = "
        INSERT INTO order_items (
            order_id, barcode, total_qty,
            koledino_qty, elektrostal_qty, tula_qty, kazan_qty, ryazan_qty,
            kotovsk_qty, krasnodar_qty, nevinnomyssk_qty, remaining_qty
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ";
    $itemStmt = $conn->prepare($itemSQL);
    if (!$itemStmt) {
        $conn->rollback();
        echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
        exit;
    }
    foreach ($items as $item) {
        $barcode = trim($item['barcode'] ?? '');
        $total = (int)($item['total_qty'] ?? 0);
        $koledino     = (int)($item['koledino_qty'] ?? 0);
        $elektrostal  = (int)($item['elektrostal_qty'] ?? 0);
        $tula         = (int)($item['tula_qty'] ?? 0);
        $kazan        = (int)($item['kazan_qty'] ?? 0);
        $ryazan       = (int)($item['ryazan_qty'] ?? 0);
        $kotovsk      = (int)($item['kotovsk_qty'] ?? 0);
        $krasnodar    = (int)($item['krasnodar_qty'] ?? 0);
        $nevinnomyssk = (int)($item['nevinnomyssk_qty'] ?? 0);
        $distributed = $koledino + $elektrostal + $tula + $kazan + $ryazan + $kotovsk + $krasnodar + $nevinnomyssk;
        $remaining = $total - $distributed;
        
        // Обработка ошибки 1615 для каждого элемента
        $maxAttempts = 3;
        $executeSuccess = false;
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                $itemStmt->close();
                $itemStmt = $conn->prepare($itemSQL);
                if (!$itemStmt) {
                    $conn->rollback();
                    echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
                    exit;
                }
            }
            $itemStmt->bind_param(
                "isiiiiiiiiii",
                $orderId,
                $barcode,
                $total,
                $koledino,
                $elektrostal,
                $tula,
                $kazan,
                $ryazan,
                $kotovsk,
                $krasnodar,
                $nevinnomyssk,
                $remaining
            );
            $executeSuccess = $itemStmt->execute();
            if ($executeSuccess) {
                break;
            }
            if ($itemStmt->errno == 1615 && $attempt < $maxAttempts - 1) {
                continue;
            }
            // Другая ошибка или последняя попытка
            $errorMsg = $itemStmt->error; // Сохраняем ошибку ДО закрытия
            $itemStmt->close();
            $conn->rollback();
            echo json_encode(["success" => false, "message" => "Ошибка выполнения запроса: " . $errorMsg]);
            exit;
        }
    }
    $itemStmt->close();

    $role = $_SESSION['role'] ?? 'client';
    $histText = "Заказ создан: $status";
    $hist = $conn->prepare("INSERT INTO order_history (order_id, status_change, changed_by) VALUES (?, ?, ?)");
    if (!$hist) {
        $conn->rollback();
        echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
        exit;
    }
    $hist->bind_param("iss", $orderId, $histText, $role);
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $hist->close();
            $hist = $conn->prepare("INSERT INTO order_history (order_id, status_change, changed_by) VALUES (?, ?, ?)");
            if (!$hist) {
                $conn->rollback();
                echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
                exit;
            }
            $hist->bind_param("iss", $orderId, $histText, $role);
        }
        $executeSuccess = $hist->execute();
        if ($executeSuccess) {
            break;
        }
        if ($hist->errno == 1615 && $attempt < $maxAttempts - 1) {
            continue;
        }
        // Другая ошибка или последняя попытка
        $errorMsg = $hist->error; // Сохраняем ошибку ДО закрытия
        $hist->close();
        $conn->rollback();
        echo json_encode(["success" => false, "message" => "Ошибка выполнения запроса: " . $errorMsg]);
        exit;
    }
    $hist->close();

    if ($shipment_type === 'processing') {
        $proc = $conn->prepare("
            INSERT INTO order_processing_details 
            (order_id, manager_id, started_at, is_completed)
            VALUES (?, NULL, NOW(), 0)
        ");
        if (!$proc) {
            $conn->rollback();
            echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
            exit;
        }
        $proc->bind_param("i", $orderId);
        // Обработка ошибки 1615
        $maxAttempts = 3;
        $executeSuccess = false;
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                $proc->close();
                $proc = $conn->prepare("
                    INSERT INTO order_processing_details 
                    (order_id, manager_id, started_at, is_completed)
                    VALUES (?, NULL, NOW(), 0)
                ");
                if (!$proc) {
                    $conn->rollback();
                    echo json_encode(["success" => false, "message" => "Ошибка подготовки запроса: " . $conn->error]);
                    exit;
                }
                $proc->bind_param("i", $orderId);
            }
            $executeSuccess = $proc->execute();
            if ($executeSuccess) {
                break;
            }
            if ($proc->errno == 1615 && $attempt < $maxAttempts - 1) {
                continue;
            }
            // Другая ошибка или последняя попытка
            $errorMsg = $proc->error; // Сохраняем ошибку ДО закрытия
            $proc->close();
            $conn->rollback();
            echo json_encode(["success" => false, "message" => "Ошибка выполнения запроса: " . $errorMsg]);
            exit;
        }
        $proc->close();
    }

    $conn->commit();
    
    // Log activity
    $activityLogger = new ActivityLogger($conn);
    $activityLogger->logOrderCreate($userId, $orderId, [
        'company_name' => $company_name,
        'store_name' => $store_name,
        'shipment_type' => $shipment_type,
        'packaging_type' => $packaging_type
    ]);
    
    echo json_encode(["success" => true, "order_id" => $orderId]);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(["success" => false, "message" => "Ошибка: " . $e->getMessage()]);
}
$conn->close();
?>