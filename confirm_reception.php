<?php
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connection.php';

if (!function_exists('log_debug')) {
    function log_debug($msg, $context = []) {
        $log_file = __DIR__ . '/logs/pickups_debug.log';
        $time = date('Y-m-d H:i:s');
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
        $uid = $_SESSION['user_id'] ?? '0';
        $ctx = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        file_put_contents($log_file, "[$time][$ip][uid:$uid] $msg | $ctx\n", FILE_APPEND);
    }
}

// Вспомогательная функция для обработки ошибки 1615
if (!function_exists('executeWith1615Retry')) {
    function executeWith1615Retry(mysqli_stmt $stmt, mysqli $conn, string $sql, string $types, array $params, int $maxAttempts = 3): bool {
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                $stmt->close();
                $stmt = $conn->prepare($sql);
                if (!$stmt) {
                    return false;
                }
                if ($types !== '' && !empty($params)) {
                    $refs = [];
                    foreach ($params as $i => $value) {
                        $refs[$i] = &$params[$i];
                    }
                    $stmt->bind_param($types, ...$refs);
                }
            }
            $executeSuccess = $stmt->execute();
            if ($executeSuccess) {
                return true;
            }
            if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) {
                continue;
            }
            return false;
        }
        return false;
    }
}

// Проверяем авторизацию
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Пользователь не авторизован']);
    exit;
}

$userId  = $_SESSION['user_id'];
$orderId = intval($_POST['order_id'] ?? 0);
$qrCode  = trim($_POST['qr_code'] ?? '');
$action  = trim($_POST['action'] ?? '');
$paymentTypeInput = trim($_POST['payment_type'] ?? '');
$cashPaidRaw = $_POST['cash_paid'] ?? null;
$paymentTypeMap = [
    'cash'      => 'cash',
    'наличные'  => 'cash',
    'sbp'       => 'sbp',
    'сбп'       => 'sbp',
    'тбанк'     => 'sbp',  // старый вариант, для совместимости
    'т-банк'    => 'sbp',
    'онлайн(сбп)' => 'sbp',
    'debt'      => 'debt',
    'долг'      => 'debt'
];
$paymentTypeKey = mb_strtolower($paymentTypeInput, 'UTF-8');
$paymentType = $paymentTypeMap[$paymentTypeKey] ?? '';
$allowedPaymentTypes = ['cash', 'sbp', 'debt'];
if ($paymentType === '' || !in_array($paymentType, $allowedPaymentTypes, true)) {
    echo json_encode(['success' => false, 'message' => 'Недопустимый способ оплаты']);
    exit;
}
$paymentRaw  = str_replace(',', '.', trim($_POST['payment'] ?? ''));
$payment = ($paymentRaw === '') ? null : floatval($paymentRaw);
$boxesRaw = trim($_POST['boxes'] ?? '');
$boxes = null;
if ($boxesRaw !== '') {
    $boxes = filter_var($boxesRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($boxes === false) {
        $boxes = null;
    }
}
$discountRaw = str_replace(',', '.', trim($_POST['discount_per_box'] ?? ''));
$discountPerBox = null;
if ($discountRaw !== '' && is_numeric($discountRaw)) {
    $discountPerBox = floatval($discountRaw);
}
$cashPaidInput = null;
if ($cashPaidRaw !== null) {
    $cashPaidInput = in_array(strtolower((string)$cashPaidRaw), ['1', 'true', 'yes', 'paid', 'on'], true) ? 1 : 0;
}
$commentProvided = array_key_exists('comment', $_POST);
$commentRaw = $commentProvided ? $_POST['comment'] : null;
$commentInput = $commentProvided ? trim((string)$commentRaw) : '';

// Валидация входных данных
if (!$orderId || !in_array($action, ['confirm','approve','reject'])) {
    echo json_encode(['success' => false, 'message' => 'Неверные входные параметры']);
    exit;
}
if ($action === 'confirm') $action = 'approve';
if ($action === 'approve' && ($boxes === null || $boxes <= 0)) {
    echo json_encode(['success' => false, 'message' => 'Некорректное количество единиц упаковки']);
    exit;
}

if (!function_exists('normalizeName')) {
    function normalizeName($value) {
        $norm = mb_strtolower((string)$value, 'UTF-8');
        $norm = str_replace('ё', 'е', $norm);
        $norm = preg_replace('/\s*\(.+?\)\s*/u', '', $norm);
        $norm = preg_replace('/\s*(ozon|озон)\s*$/u', '', $norm);
        $norm = preg_replace('/\s+/u', ' ', $norm);
        return trim($norm);
    }
}

if (!function_exists('is_standard_box_dimensions')) {
    function is_standard_box_dimensions(float $length, float $width, float $height, float $baseTolerance = 0.0, float $maxTotalDeviation = 5.0): bool
    {
        if ($length <= 0 || $width <= 0 || $height <= 0) {
            return false;
        }

        $dimensions = [$length, $width, $height];
        sort($dimensions, SORT_NUMERIC);
        $standardDimensions = [40.0, 40.0, 60.0];

        $cumulativeDeviation = 0.0;

        foreach ($dimensions as $index => $value) {
            $standardValue = $standardDimensions[$index];
            $deviation = abs($value - $standardValue);
            $residual = max(0.0, $deviation - $baseTolerance);

            if ($residual > $maxTotalDeviation) {
                return false;
            }

            $cumulativeDeviation += $residual;
            if ($cumulativeDeviation > $maxTotalDeviation) {
                return false;
            }
        }

        return true;
    }
}

if (!function_exists('calculate_custom_box_totals')) {
    function calculate_custom_box_totals(array $lengths, array $widths, array $heights, array $counts, float $basePrice, float $boxCoef = 1.0, ?float $perLiter = null): array
    {
        $standardVolumeLiters = (60 * 40 * 40) / 1000; // объём стандартной коробки
        $effectiveCoef = $boxCoef > 0 ? $boxCoef : 1.0;
        $pricePerLiter = ($perLiter !== null && $perLiter > 0)
            ? $perLiter
            : ($standardVolumeLiters > 0 ? $basePrice / $standardVolumeLiters : 0);

        $count = min(count($lengths), count($widths), count($heights), count($counts));
        $totalVolumeLiters = 0.0;
        $rawPayment = 0.0;
        $totalBoxes = 0;
        $groupLog = [];

        for ($i = 0; $i < $count; $i++) {
            $length = max(0.0, floatval($lengths[$i]));
            $width  = max(0.0, floatval($widths[$i]));
            $height = max(0.0, floatval($heights[$i]));
            $boxCnt = max(0, intval($counts[$i]));

            if ($length <= 0 || $width <= 0 || $height <= 0 || $boxCnt <= 0) {
                continue;
            }

            $volumeLiters = ($length * $width * $height) / 1000; // литры
            if ($volumeLiters <= 0) {
                continue;
            }

            $isStandard = is_standard_box_dimensions($length, $width, $height);
            $groupCoef = $isStandard ? 1.0 : $effectiveCoef;

            $groupLog[] = [
                'length' => $length,
                'width'  => $width,
                'height' => $height,
                'count'  => $boxCnt,
                'standard' => $isStandard,
                'applied_coef' => $groupCoef,
            ];

            $totalBoxes += $boxCnt;
            $totalVolumeLiters += $volumeLiters * $boxCnt;

            if ($pricePerLiter > 0) {
                $rawPayment += $volumeLiters * $boxCnt * $pricePerLiter * $groupCoef;
            }
        }

        if (!empty($groupLog) && function_exists('log_debug')) {
            log_debug('Рассчитаны группы коробок при приёмке', [
                'box_coef' => $effectiveCoef,
                'price_per_liter' => $pricePerLiter,
                'groups' => $groupLog,
            ]);
        }

        $roundedPayment = $rawPayment > 0 ? ceil($rawPayment) : 0;

        return [
            'volume_liters'       => $totalVolumeLiters,
            'volume_cubic_meters' => $totalVolumeLiters / 1000,
            'raw_payment'         => $rawPayment,
            'rounded_payment'     => $roundedPayment,
            'boxes_counted'       => $totalBoxes,
        ];
    }
}

$conn->begin_transaction();
try {
    $userLabel = 'user#' . $userId;
    if ($stmtUser = $conn->prepare("SELECT first_name, last_name, email FROM usersff WHERE id = ?")) {
        $stmtUser->bind_param("i", $userId);
        // Обработка ошибки 1615
        $maxAttempts = 3;
        $executeSuccess = false;
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                $stmtUser->close();
                $stmtUser = $conn->prepare("SELECT first_name, last_name, email FROM usersff WHERE id = ?");
                if (!$stmtUser) break;
                $stmtUser->bind_param("i", $userId);
            }
            $executeSuccess = $stmtUser->execute();
            if ($executeSuccess) break;
            if ($stmtUser->errno == 1615 && $attempt < $maxAttempts - 1) continue;
            break;
        }
        if ($executeSuccess) {
            $stmtUser->bind_result($firstName, $lastName, $email);
            if ($stmtUser->fetch()) {
                $fullName = trim(($firstName ?? '') . ' ' . ($lastName ?? ''));
                if ($fullName !== '') {
                    $userLabel = $fullName;
                } elseif (!empty($email)) {
                    $userLabel = $email;
                }
            }
        }
        $stmtUser->close();
    }

    $now = date('Y-m-d H:i:s');
    $suffixTimestamp = date('Y-m-d H:i', strtotime($now));

    // Получаем текущий статус заказа для проверки возможности изменения
    $statusStmt = $conn->prepare("SELECT status FROM orders WHERE order_id = ?");
    if (!$statusStmt) {
        throw new Exception('Ошибка подготовки запроса для получения статуса заказа');
    }
    $statusStmt->bind_param("i", $orderId);
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $statusStmt->close();
            $statusStmt = $conn->prepare("SELECT status FROM orders WHERE order_id = ?");
            if (!$statusStmt) {
                throw new Exception('Ошибка подготовки запроса для получения статуса заказа');
            }
            $statusStmt->bind_param("i", $orderId);
        }
        $executeSuccess = $statusStmt->execute();
        if ($executeSuccess) break;
        if ($statusStmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
        $errorMsg = $statusStmt->error; // Сохраняем ошибку ДО закрытия
        $statusStmt->close();
        throw new Exception('Ошибка выполнения запроса: ' . $errorMsg);
    }
    if (!$statusStmt || !($statusStmt instanceof mysqli_stmt)) {
        throw new Exception('Statement недоступен для получения результата');
    }
    $statusStmt->bind_result($currentOrderStatus);
    $hasStatus = $statusStmt->fetch();
    $statusStmt->close();
    
    if (!$hasStatus || !$currentOrderStatus) {
        throw new Exception('Заказ не найден');
    }

    // Находим запись подтверждения по order_id и qr_code (если передан)
    if ($qrCode !== '') {
        $stmt = $conn->prepare("
            SELECT confirmed_at, payment_confirmed
            FROM order_reception_confirmations
            WHERE order_id = ? AND qr_code = ?
            FOR UPDATE
        ");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

        $stmt->bind_param("is", $orderId, $qrCode);
    } else {
        $stmt = $conn->prepare("
            SELECT confirmed_at, payment_confirmed
            FROM order_reception_confirmations
            WHERE order_id = ?
            FOR UPDATE
        ");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

        $stmt->bind_param("i", $orderId);
    }
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    $sql = ($qrCode !== '') 
        ? "SELECT confirmed_at, payment_confirmed FROM order_reception_confirmations WHERE order_id = ? AND qr_code = ? FOR UPDATE"
        : "SELECT confirmed_at, payment_confirmed FROM order_reception_confirmations WHERE order_id = ? FOR UPDATE";
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $stmt->close();
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                $conn->rollback();
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
                exit;
            }
            if ($qrCode !== '') {
                $stmt->bind_param("is", $orderId, $qrCode);
            } else {
                $stmt->bind_param("i", $orderId);
            }
        }
        $executeSuccess = $stmt->execute();
        if ($executeSuccess) break;
        if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
        $errorMsg = $stmt->error; // Сохраняем ошибку ДО закрытия
        $stmt->close();
        $conn->rollback();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Ошибка выполнения запроса: ' . $errorMsg]);
        exit;
    }
    $res = $stmt->get_result();
    if ($res === false) {
        $stmt->close();
        $conn->rollback();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Ошибка получения результата запроса']);
        exit;
    }
    $conf = $res->fetch_assoc();
    $stmt->close();

    $existingPaymentConfirmed = (is_array($conf) && isset($conf['payment_confirmed']))
        ? (int)$conf['payment_confirmed']
        : 0;

    $paymentConfirmedValue = $cashPaidInput !== null ? $cashPaidInput : $existingPaymentConfirmed;

    if (!$conf) {
        throw new Exception('Запись подтверждения не найдена');
    }

    // Проверка возможности изменения результата приёмки
    // Если приёмка уже подтверждена (статус "Готов к отправке") - запретить изменение
    if (!empty($conf['confirmed_at']) && $currentOrderStatus === 'Готов к отправке') {
        throw new Exception('Приёмка уже подтверждена. Изменение невозможно.');
    }
    // Если статус "Отклонён" и приёмка уже обработана - разрешить только подтверждение (approve), не отклонение (reject)
    if (!empty($conf['confirmed_at']) && $currentOrderStatus === 'Отклонён' && $action === 'reject') {
        throw new Exception('Приёмка уже отклонена. Можно только подтвердить приёмку.');
    }
    // Если статус "Отклонён" - разрешить подтверждение (будет изменён на "Готов к отправке" при подтверждении)
    // Если confirmed_at пустой - это первичная обработка, разрешено

    if ($commentProvided) {
        $length = function_exists('mb_strlen') ? mb_strlen($commentInput) : strlen($commentInput);
        if ($length > 2000) {
            throw new Exception('Комментарий слишком длинный (максимум 2000 символов)');
        }

        $stmtComment = $conn->prepare("SELECT comment FROM orders WHERE order_id = ? FOR UPDATE");
        if (!$stmtComment) {
            throw new Exception('Ошибка подготовки запроса для комментария');
        }
        $stmtComment->bind_param("i", $orderId);
        $stmtComment->execute();
        $stmtComment->bind_result($existingComment);
        if (!$stmtComment->fetch()) {
            $stmtComment->close();
            throw new Exception('Заказ не найден для обновления комментария');
        }
        $stmtComment->close();

        $commentForUpdate = $commentInput;
        if ($commentForUpdate !== '' && stripos($commentForUpdate, '-- Обновлено при приёмке') === false) {
            $commentForUpdate .= "\n\n-- Обновлено при приёмке {$suffixTimestamp} ({$userLabel})";
        }

        if ($commentForUpdate !== (string)$existingComment) {
            $stmtUpdateComment = $conn->prepare("UPDATE orders SET comment = ? WHERE order_id = ?");
            if (!$stmtUpdateComment) {
                throw new Exception('Ошибка подготовки запроса обновления комментария');
            }
            $stmtUpdateComment->bind_param("si", $commentForUpdate, $orderId);
            $stmtUpdateComment->execute();
            $stmtUpdateComment->close();

            if ($stmtHistory = $conn->prepare("INSERT INTO order_history (order_id, status_change, changed_by) VALUES (?, ?, ?)")) {
                $historyText = 'Комментарий обновлён при приёмке (' . $userLabel . ')';
                $stmtHistory->bind_param("iss", $orderId, $historyText, $userLabel);
                $stmtHistory->execute();
                $stmtHistory->close();
            }
        }
    }

    // Загрузка фото (одно изображение)
    $uploaded = [];
    if (!empty($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $photo = $_FILES['photo'];

        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE   => 'Размер файла превышает допустимый лимит',
            UPLOAD_ERR_FORM_SIZE  => 'Размер файла превышает допустимый лимит формы',
            UPLOAD_ERR_PARTIAL    => 'Файл был загружен только частично',
            UPLOAD_ERR_NO_FILE    => 'Файл не был загружен',
            UPLOAD_ERR_NO_TMP_DIR => 'Отсутствует временная директория',
            UPLOAD_ERR_CANT_WRITE => 'Не удалось записать файл на диск',
            UPLOAD_ERR_EXTENSION  => 'Расширение PHP остановило загрузку файла',
        ];
        if ($photo['error'] !== UPLOAD_ERR_OK) {
            throw new Exception($uploadErrors[$photo['error']] ?? 'Ошибка загрузки файла');
        }

        $maxSize = 5 * 1024 * 1024; // 5 MB
        if ($photo['size'] > $maxSize) {
            throw new Exception('Файл превышает допустимый размер 5 МБ');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($photo['tmp_name']);
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
        ];
        if (!isset($allowedTypes[$mime])) {
            throw new Exception('Недопустимый тип файла');
        }
        $ext = $allowedTypes[$mime];

        $uploadDir = __DIR__ . '/uploads/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $fname = 'confirm_' . time() . '.' . $ext;
        $fpath = $uploadDir . $fname;
        if (!move_uploaded_file($photo['tmp_name'], $fpath)) {
            throw new Exception('Не удалось сохранить файл');
        }

        $relative = 'uploads/' . $fname;
        $uploaded[] = $relative;
    }
    $photosJson = json_encode($uploaded, JSON_UNESCAPED_UNICODE);

    if ($action === 'approve') {
        // Обновляем orders: статус "Готов к отправке" по правильному ключу order_id
        $stmt = $conn->prepare("UPDATE orders SET status = 'Готов к отправке' WHERE order_id = ?");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

        $stmt->bind_param("i", $orderId);
        // Обработка ошибки 1615
        $maxAttempts = 3;
        $executeSuccess = false;
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                $stmt->close();
                $stmt = $conn->prepare("UPDATE orders SET status = 'Готов к отправке' WHERE order_id = ?");
                if (!$stmt) {
                    $conn->rollback();
                    http_response_code(500);
                    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
                    exit;
                }
                $stmt->bind_param("i", $orderId);
            }
            $executeSuccess = $stmt->execute();
            if ($executeSuccess) break;
            if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
            $stmt->close();
            $conn->rollback();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Ошибка выполнения запроса: ' . $stmt->error]);
            exit;
        }
        $stmt->close();

        $packagingTypeDb = '';
        $cityForTariff = '';
        $warehousesForTariff = '';
        $existingBoxes = 0;
        $existingDiscount = 0.0;
        $stmtInfo = $conn->prepare("SELECT o.packaging_type, COALESCE(s.city, ''), COALESCE(s.warehouses, ''), COALESCE(d.boxes, s.boxes, 0), COALESCE(d.discount_per_box, s.discount_per_box, 0) FROM orders o LEFT JOIN shipments s ON s.order_id = o.order_id LEFT JOIN order_reception_details d ON d.order_id = o.order_id WHERE o.order_id = ? LIMIT 1");
        if ($stmtInfo) {
            $stmtInfo->bind_param("i", $orderId);
            $stmtInfo->execute();
            $stmtInfo->bind_result($packagingTypeDb, $cityForTariff, $warehousesForTariff, $existingBoxes, $existingDiscount);
            $stmtInfo->fetch();
            $stmtInfo->close();
        }

        // Получаем сумму из shipments (указана при создании заявки)
        if ($payment === null) {
            $stmtSelect = $conn->prepare("SELECT payment FROM shipments WHERE order_id = ?");
            if (!$stmtSelect) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
                exit;
            }

            $stmtSelect->bind_param("i", $orderId);
            $stmtSelect->execute();
            $stmtSelect->bind_result($payment);
            $stmtSelect->fetch();
            $stmtSelect->close();
            $payment = floatval($payment);
        }

        if ($payment === null || $payment <= 0) {
            $stmtSelect = $conn->prepare("SELECT payment_amount FROM order_reception_confirmations WHERE order_id = ?");
            if (!$stmtSelect) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
                exit;
            }

            $stmtSelect->bind_param("i", $orderId);
            $stmtSelect->execute();
            $stmtSelect->bind_result($payment);
            $stmtSelect->fetch();
            $stmtSelect->close();
            $payment = floatval($payment);
        }

        $storedBoxGroups = [];
        $storedBoxesTotal = 0;
        $stmtBoxes = $conn->prepare("SELECT box_length, box_width, box_height, box_count FROM order_boxes WHERE order_id = ?");
        if ($stmtBoxes) {
            $stmtBoxes->bind_param("i", $orderId);
            $stmtBoxes->execute();
            $stmtBoxes->bind_result($bLength, $bWidth, $bHeight, $bCount);
            while ($stmtBoxes->fetch()) {
                $lengthVal = floatval($bLength);
                $widthVal  = floatval($bWidth);
                $heightVal = floatval($bHeight);
                $countVal  = intval($bCount);
                if ($lengthVal > 0 && $widthVal > 0 && $heightVal > 0 && $countVal > 0) {
                    $storedBoxGroups[] = [
                        'length' => $lengthVal,
                        'width'  => $widthVal,
                        'height' => $heightVal,
                        'count'  => $countVal,
                    ];
                    $storedBoxesTotal += $countVal;
                }
            }
            $stmtBoxes->close();
        }

        $boxesForUpdate = $boxes ?? (is_numeric($existingBoxes) ? (int)$existingBoxes : 0);
        if ($boxesForUpdate <= 0 && $storedBoxesTotal > 0) {
            $boxesForUpdate = $storedBoxesTotal;
        }
        $discountValueForUpdate = $discountPerBox;
        if ($discountValueForUpdate === null) {
            $discountValueForUpdate = is_numeric($existingDiscount) ? floatval($existingDiscount) : 0.0;
        }
        if ($discountValueForUpdate < 0) {
            $discountValueForUpdate = 0.0;
        }

        if ($boxesForUpdate > 0 && $cityForTariff !== '' && $warehousesForTariff !== '') {
            $warehousesList = strpos($warehousesForTariff, ',') !== false
                ? array_map('trim', explode(',', $warehousesForTariff))
                : [trim($warehousesForTariff)];
            $normCity = normalizeName($cityForTariff);
            $matchedTariff = null;

            foreach ($warehousesList as $warehouseName) {
                $normWarehouse = normalizeName($warehouseName);
                $stmtTariff = $conn->prepare("SELECT warehouse_to, standard_box_price, pallet_price, box_coef, per_liter FROM price_settings WHERE LOWER(REPLACE(city_from, 'ё', 'е')) = ?");
                if ($stmtTariff) {
                    $stmtTariff->bind_param('s', $normCity);
                    $stmtTariff->execute();
                    $resTariff = $stmtTariff->get_result();
                    if ($resTariff !== false) {
                        while ($rowTariff = $resTariff->fetch_assoc()) {
                            if (normalizeName($rowTariff['warehouse_to']) === $normWarehouse) {
                                $matchedTariff = [
                                    'box' => floatval($rowTariff['standard_box_price']),
                                    'pallet' => floatval($rowTariff['pallet_price']),
                                    'box_coef' => $rowTariff['box_coef'] !== null ? floatval($rowTariff['box_coef']) : null,
                                    'per_liter' => $rowTariff['per_liter'] !== null ? floatval($rowTariff['per_liter']) : null,
                                ];
                                break;
                            }
                        }
                    }
                    $stmtTariff->close(); // Закрываем statement в любом случае
                }
                if ($matchedTariff) {
                    break;
                }
            }

            if ($matchedTariff) {
                $packagingTypeLower = mb_strtolower((string)$packagingTypeDb, 'UTF-8');
                if ($packagingTypeLower === 'pallet') {
                    $pricePerUnit = $matchedTariff['pallet'];
                    if (is_numeric($pricePerUnit)) {
                        $effectiveUnit = max(floatval($pricePerUnit) - $discountValueForUpdate, 0);
                        $computedPayment = round($effectiveUnit * $boxesForUpdate, 2);
                        if ($computedPayment >= 0) {
                            $payment = $computedPayment;
                        }
                    }
                } else {
                    if (!empty($storedBoxGroups) && is_numeric($matchedTariff['box'])) {
                        $paymentBeforeRecalc = $payment;
                        $lengths = array_column($storedBoxGroups, 'length');
                        $widths  = array_column($storedBoxGroups, 'width');
                        $heights = array_column($storedBoxGroups, 'height');
                        $counts  = array_column($storedBoxGroups, 'count');

                        $boxCoefValue = ($matchedTariff['box_coef'] !== null && $matchedTariff['box_coef'] > 0)
                            ? $matchedTariff['box_coef']
                            : 1.0;
                        $perLiterValue = ($matchedTariff['per_liter'] !== null && $matchedTariff['per_liter'] > 0)
                            ? $matchedTariff['per_liter']
                            : null;

                        $totals = calculate_custom_box_totals(
                            $lengths,
                            $widths,
                            $heights,
                            $counts,
                            floatval($matchedTariff['box']),
                            $boxCoefValue,
                            $perLiterValue
                        );

                        if ($totals['rounded_payment'] > 0) {
                            $payment = $totals['rounded_payment'];
                        }

                        if (function_exists('log_debug')) {
                            log_debug('Пересчёт оплаты при приёмке по сохранённым коробкам', [
                                'order_id' => $orderId,
                                'payment_before' => $paymentBeforeRecalc,
                                'tariff_box_price' => $matchedTariff['box'],
                                'box_coef' => $boxCoefValue,
                                'per_liter' => $perLiterValue,
                                'totals' => $totals,
                            ]);
                        }
                    } else {
                        $pricePerUnit = $matchedTariff['box'];
                        if (is_numeric($pricePerUnit)) {
                            $effectiveUnit = max(floatval($pricePerUnit) - $discountValueForUpdate, 0);
                            $computedPayment = round($effectiveUnit * $boxesForUpdate, 2);
                            if ($computedPayment >= 0) {
                                $payment = $computedPayment;
                            }
                        }
                    }
                }
            }
        }

        // Обновляем shipments: время приёмки, фото и информацию об оплате
        // Также обновляем receiver_id, если текущий пользователь - приёмщик
        $userRole = $_SESSION['role'] ?? '';
        $isReceiver = ($userRole === 'receiver');
        $receiverIdForUpdate = $isReceiver ? $userId : null;
        
        if ($receiverIdForUpdate !== null) {
            $stmtUpdate = $conn->prepare("UPDATE shipments SET accept_time = ?, photo_path = ?, payment = ?, payment_type = ?, boxes = ?, discount_per_box = ?, receiver_id = ? WHERE order_id = ?");
            if (!$stmtUpdate) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
                exit;
            }
            $stmtUpdate->bind_param("ssdsidii", $now, $photosJson, $payment, $paymentType, $boxesForUpdate, $discountValueForUpdate, $receiverIdForUpdate, $orderId);
        } else {
            $stmtUpdate = $conn->prepare("UPDATE shipments SET accept_time = ?, photo_path = ?, payment = ?, payment_type = ?, boxes = ?, discount_per_box = ? WHERE order_id = ?");
            if (!$stmtUpdate) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
                exit;
            }
            $stmtUpdate->bind_param("ssdsidi", $now, $photosJson, $payment, $paymentType, $boxesForUpdate, $discountValueForUpdate, $orderId);
        }
        // Обработка ошибки 1615
        $maxAttempts = 3;
        $executeSuccess = false;
        $sqlUpdate = ($receiverIdForUpdate !== null)
            ? "UPDATE shipments SET accept_time = ?, photo_path = ?, payment = ?, payment_type = ?, boxes = ?, discount_per_box = ?, receiver_id = ? WHERE order_id = ?"
            : "UPDATE shipments SET accept_time = ?, photo_path = ?, payment = ?, payment_type = ?, boxes = ?, discount_per_box = ? WHERE order_id = ?";
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                $stmtUpdate->close();
                $stmtUpdate = $conn->prepare($sqlUpdate);
                if (!$stmtUpdate) {
                    $conn->rollback();
                    http_response_code(500);
                    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
                    exit;
                }
                if ($receiverIdForUpdate !== null) {
                    $stmtUpdate->bind_param("ssdsidii", $now, $photosJson, $payment, $paymentType, $boxesForUpdate, $discountValueForUpdate, $receiverIdForUpdate, $orderId);
                } else {
                    $stmtUpdate->bind_param("ssdsidi", $now, $photosJson, $payment, $paymentType, $boxesForUpdate, $discountValueForUpdate, $orderId);
                }
            }
            $executeSuccess = $stmtUpdate->execute();
            if ($executeSuccess) break;
            if ($stmtUpdate->errno == 1615 && $attempt < $maxAttempts - 1) continue;
            $stmtUpdate->close();
            $conn->rollback();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Ошибка выполнения запроса: ' . $stmtUpdate->error]);
            exit;
        }
        $stmtUpdate->close();

        // Сохраняем данные об оплате и фотографии в order_reception_details
        $stmt = $conn->prepare("INSERT INTO order_reception_details (order_id, payment_type, payment, photo_path, boxes, discount_per_box) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE payment_type = VALUES(payment_type), payment = VALUES(payment), photo_path = VALUES(photo_path), boxes = VALUES(boxes), discount_per_box = VALUES(discount_per_box)");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

        $stmt->bind_param("isdsid", $orderId, $paymentType, $payment, $photosJson, $boxesForUpdate, $discountValueForUpdate);
        // Обработка ошибки 1615
        $maxAttempts = 3;
        $executeSuccess = false;
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                $stmt->close();
                $stmt = $conn->prepare("INSERT INTO order_reception_details (order_id, payment_type, payment, photo_path, boxes, discount_per_box) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE payment_type = VALUES(payment_type), payment = VALUES(payment), photo_path = VALUES(photo_path), boxes = VALUES(boxes), discount_per_box = VALUES(discount_per_box)");
                if (!$stmt) {
                    $conn->rollback();
                    http_response_code(500);
                    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
                    exit;
                }
                $stmt->bind_param("isdsid", $orderId, $paymentType, $payment, $photosJson, $boxesForUpdate, $discountValueForUpdate);
            }
            $executeSuccess = $stmt->execute();
            if ($executeSuccess) break;
            if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
            $stmt->close();
            $conn->rollback();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Ошибка выполнения запроса: ' . $stmt->error]);
            exit;
        }
        $stmt->close();

        // Отмечаем подтверждение в order_reception_confirmations
        if ($qrCode !== '') {
            $stmt = $conn->prepare("
                UPDATE order_reception_confirmations
                SET confirmed_at = ?, payment_confirmed = ?, confirmed_by = ?
                WHERE order_id = ? AND qr_code = ?
            ");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

            $stmt->bind_param("siiis", $now, $paymentConfirmedValue, $userId, $orderId, $qrCode);
        } else {
            $stmt = $conn->prepare("
                UPDATE order_reception_confirmations
                SET confirmed_at = ?, payment_confirmed = ?, confirmed_by = ?
                WHERE order_id = ?
            ");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

            $stmt->bind_param("siii", $now, $paymentConfirmedValue, $userId, $orderId);
        }
        $stmt->execute();
        $stmt->close();

        // Ищем связанное задание в pickups и обновляем его статус
        if ($qrCode !== '') {
            $stmt = $conn->prepare(
                "SELECT id, status FROM pickups WHERE order_id = ? OR qr_code = ? FOR UPDATE"
            );
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

            $stmt->bind_param("is", $orderId, $qrCode);
        } else {
            $stmt = $conn->prepare(
                "SELECT id, status FROM pickups WHERE order_id = ? FOR UPDATE"
            );
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

            $stmt->bind_param("i", $orderId);
        }
        if (!$stmt->execute()) {
            $errorMsg = $stmt->error;
            $stmt->close();
            throw new Exception('Ошибка выполнения запроса для получения pickup: ' . $errorMsg);
        }
        $resPickup = $stmt->get_result();
        if ($resPickup === false) {
            $stmt->close();
            throw new Exception('Ошибка получения результата запроса для pickup');
        }
        $pickupRow = $resPickup->fetch_assoc();
        $stmt->close();

        if ($pickupRow) {
            $currentStatus = $pickupRow['status'];
            $allowed = [
                'in_transit' => ['status' => 'picked_up', 'time_field' => 'picked_up_at'],
                'picked_up'  => ['status' => 'delivered',  'time_field' => 'delivered_at'],
            ];

            if (!isset($allowed[$currentStatus])) {
                throw new Exception('Недопустимый статус для обновления');
            }

            $newStatus  = $allowed[$currentStatus]['status'];
            $timeField  = $allowed[$currentStatus]['time_field'];
            $sqlPickup  = "UPDATE pickups SET status = ?, $timeField = NOW() WHERE id = ?";
            $stmt = $conn->prepare($sqlPickup);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

            $stmt->bind_param("si", $newStatus, $pickupRow['id']);
            $stmt->execute();
            $stmt->close();
        }

        // Фиксируем транзакцию
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Приёмка подтверждена, данные об оплате сохранены. Статус: «Готов к отправке».']);
    } else {
        // Отказ по приёмке: обновляем orders по order_id
        $stmt = $conn->prepare("UPDATE orders SET status = 'Отклонён' WHERE order_id = ?");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

        $stmt->bind_param("i", $orderId);
        // Обработка ошибки 1615
        $maxAttempts = 3;
        $executeSuccess = false;
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                $stmt->close();
                $stmt = $conn->prepare("UPDATE orders SET status = 'Отклонён' WHERE order_id = ?");
                if (!$stmt) {
                    $conn->rollback();
                    http_response_code(500);
                    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
                    exit;
                }
                $stmt->bind_param("i", $orderId);
            }
            $executeSuccess = $stmt->execute();
            if ($executeSuccess) break;
            if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
            $stmt->close();
            $conn->rollback();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Ошибка выполнения запроса: ' . $stmt->error]);
            exit;
        }
        $stmt->close();

        // Записываем дату отказа в order_reception_confirmations
        if ($qrCode !== '') {
            $stmt = $conn->prepare("
                UPDATE order_reception_confirmations
                SET confirmed_at = ?, payment_confirmed = ?, confirmed_by = ?
                WHERE order_id = ? AND qr_code = ?
            ");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

            $stmt->bind_param("siiis", $now, $paymentConfirmedValue, $userId, $orderId, $qrCode);
        } else {
            $stmt = $conn->prepare("
                UPDATE order_reception_confirmations
                SET confirmed_at = ?, payment_confirmed = ?, confirmed_by = ?
                WHERE order_id = ?
            ");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

            $stmt->bind_param("siii", $now, $paymentConfirmedValue, $userId, $orderId);
        }
        $stmt->execute();
        $stmt->close();

        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Приёмка отклонена.']);
    }
} catch (Exception $e) {
    // Откатываем транзакцию при ошибке
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => 'Ошибка: ' . $e->getMessage()]);
}
$conn->close();