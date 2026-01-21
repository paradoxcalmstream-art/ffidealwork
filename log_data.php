<?php
// log_data.php
require_once 'session_init.php';
session_start();
require_once 'db_connection.php';
require_once __DIR__ . '/payment_methods.php';
header('Content-Type: application/json; charset=utf-8');
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}
ini_set('default_charset', 'UTF-8');

// Функция логирования с ротацией и ограничением размера
function log_debug($msg, $context = []) {
    $log_file = __DIR__ . '/logs/pickups_debug.log';
    $max_size = 10 * 1024 * 1024; // 10 MB
    
    // Ротация логов при превышении размера
    if (file_exists($log_file) && filesize($log_file) >= $max_size) {
        $timestamp = date('Ymd_His');
        @rename($log_file, $log_file . '.' . $timestamp);
    }
    
    $time = date('Y-m-d H:i:s');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
    $uid = $_SESSION['user_id'] ?? '0';
    
    // Ограничиваем размер контекста (максимум 2KB на запись)
    $ctx = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    if (strlen($ctx) > 2000) {
        $ctx = substr($ctx, 0, 2000) . '... [truncated]';
    }
    
    file_put_contents($log_file, "[$time][$ip][uid:$uid] $msg | $ctx\n", FILE_APPEND);
}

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

    // Логирование удалено для оптимизации (избыточная информация)

    $roundedPayment = $rawPayment > 0 ? ceil($rawPayment) : 0;

    return [
        'volume_liters'       => $totalVolumeLiters,
        'volume_cubic_meters' => $totalVolumeLiters / 1000,
        'raw_payment'         => $rawPayment,
        'rounded_payment'     => $roundedPayment,
        'boxes_counted'       => $totalBoxes,
    ];
}

/**
 * Нормализуем строку для "грубого" сравнения (без удаления скобок, но с приведением к нижнему регистру).
 */
function normalizeForExactMatch(string $value): string {
    $normalized = str_replace('ё', 'е', $value);
    $normalized = mb_strtolower($normalized, 'UTF-8');
    return trim($normalized);
}

/**
 * Полная нормализация названия склада (как в get_tariff.php).
 */
function normalizeName(string $value): string {
    $norm = mb_strtolower($value, 'UTF-8');
    $norm = str_replace('ё', 'е', $norm);
    $norm = preg_replace('/\s*\(.+?\)\s*/u', '', $norm);
    $norm = preg_replace('/\s*(ozon|озон)\s*$/u', '', $norm);
    $norm = preg_replace('/\s+/u', ' ', $norm);
    return trim($norm);
}

/**
 * Формирует нормализованные значения и ключ для проверки дубликатов.
 */
function buildDuplicateKey(array $fields): array {
    $normalized = [];

    foreach ($fields as $name => $value) {
        if (is_int($value) || is_float($value)) {
            $normalized[$name] = number_format((float)$value, 2, '.', '');
            continue;
        }

        if ($value === null) {
            $normalized[$name] = '';
            continue;
        }

        $normalized[$name] = trim((string)$value);
    }

    $keyString = implode('|', $normalized);
    $hash = hash('sha256', $keyString);

    return [$hash, $normalized];
}

// Проверка авторизации
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Пользователь не авторизован']);
    exit;
}
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['role'] ?? '';

// Определяем, является ли текущий пользователь приёмщиком
$isReceiver = ($userRole === 'receiver');
$receiverId = $isReceiver ? $userId : null;

// Получаем данные текущего пользователя
$currentUser = [];
if ($stmtUser = $conn->prepare("SELECT company_name FROM usersff WHERE id = ? LIMIT 1")) {
    $stmtUser->bind_param("i", $userId);
    $stmtUser->execute();
    $resUser = $stmtUser->get_result();
    $currentUser = $resUser ? $resUser->fetch_assoc() : [];
    $stmtUser->close();
}

// Читаем данные формы
$sender         = trim($_POST['sender'] ?? '');
$comment        = trim($_POST['comment'] ?? '');
$city           = trim($_POST['city'] ?? '');
$warehouses     = trim($_POST['warehouses'] ?? '');
$boxes          = intval($_POST['boxes'] ?? 0);
$boxLengthRaw   = $_POST['box_length'] ?? 0;
$boxWidthRaw    = $_POST['box_width'] ?? 0;
$boxHeightRaw   = $_POST['box_height'] ?? 0;
$boxLength      = is_array($boxLengthRaw) ? 0.0 : floatval($boxLengthRaw);
$boxWidth       = is_array($boxWidthRaw)  ? 0.0 : floatval($boxWidthRaw);
$boxHeight      = is_array($boxHeightRaw) ? 0.0 : floatval($boxHeightRaw);
$payment        = floatval($_POST['payment'] ?? 0);
$discountPerBox = floatval($_POST['discount_per_box'] ?? 0);
$discountPercent = null; // Процент скидки/наценки (положительное = наценка, отрицательное = скидка)
if (isset($_POST['discount_percent']) && $_POST['discount_percent'] !== '') {
    $discountPercentValue = floatval($_POST['discount_percent']);
    // Проверяем, что значение валидное (не NaN, не Infinity)
    if (is_finite($discountPercentValue)) {
        $discountPercent = $discountPercentValue;
    }
}
$packaging_type = $_POST['packaging_type'] ?? 'Box';
$box_type       = $_POST['box_type'] ?? 'standard';
$schedule_id    = intval($_POST['schedule_id'] ?? 0);
$payment_type   = trim($_POST['payment_type'] ?? '');
$marketplace    = trim($_POST['marketplace'] ?? '');

// Валидация маркетплейса (обязательное поле для ручной приёмки)
if (empty($marketplace)) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Маркетплейс обязателен для заполнения'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Нормализация типа оплаты (как в confirm_reception.php)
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
$paymentTypeKey = mb_strtolower($payment_type, 'UTF-8');
$paymentType = $paymentTypeMap[$paymentTypeKey] ?? 'cash'; // по умолчанию cash
$allowedPaymentTypes = ['cash', 'sbp', 'debt'];
if (!in_array($paymentType, $allowedPaymentTypes, true)) {
    echo json_encode(['status' => 'error', 'message' => 'Недопустимый способ оплаты']);
    exit;
}
// Используем нормализованное значение для сохранения
$payment_type = $paymentType;

// Определяем флаги маркетплейса
$marketplace_wildberries = 0;
$marketplace_ozon = 0;
if ($marketplace !== '') {
    $marketplaceLower = mb_strtolower(trim($marketplace), 'UTF-8');
    // Точное сравнение для основных маркетплейсов
    if ($marketplaceLower === 'wildberries' || $marketplaceLower === 'wb') {
        $marketplace_wildberries = 1;
    } elseif ($marketplaceLower === 'ozon') {
        $marketplace_ozon = 1;
    } else {
        // Fallback: проверка на вхождение подстроки для совместимости с вариациями
        if (strpos($marketplaceLower, 'wildberries') !== false || strpos($marketplaceLower, 'wb') !== false) {
            $marketplace_wildberries = 1;
        }
        if (strpos($marketplaceLower, 'ozon') !== false && $marketplace_wildberries === 0) {
            // Устанавливаем Ozon только если не установлен Wildberries (избегаем двойного определения)
            $marketplace_ozon = 1;
        }
    }
}

$direction      = trim($_POST['direction'] ?? '');
$date_of_delivery = trim($_POST['date_of_delivery'] ?? '');
$accept_time    = trim($_POST['accept_time'] ?? '');

// shipment_type для orders: 'Коробка' или 'Паллета'
$shipment_type = ($packaging_type === 'Pallet') ? 'Паллета'
    : ($packaging_type === 'Box' ? 'Коробка' : $packaging_type);

// Если направление не задано — берем из warehouses
if ($direction === '') {
    $direction = $warehouses;
}

// Дата создания заявки
$submission_date = date('Y-m-d H:i:s');

// Заполняем недостающие поля из расписания
if ($schedule_id > 0) {
    $stmtSch = $conn->prepare("SELECT city, accept_time, delivery_date, warehouses FROM schedules WHERE id = ?");
    $stmtSch->bind_param("i", $schedule_id);
    $stmtSch->execute();
    $stmtSch->bind_result($scCity, $scAcceptTime, $scDeliveryDate, $scWarehouses);
    if ($stmtSch->fetch()) {
        if ($date_of_delivery === '' && $scDeliveryDate) $date_of_delivery = $scDeliveryDate;
        if ($accept_time === '')       $accept_time= $scAcceptTime;
        if ($warehouses === '')        $warehouses = $scWarehouses;
        if ($direction === '')         $direction  = $scWarehouses;

        if ($city === '' && !empty($scCity)) {
            $stmtSch->close();
            log_debug('Город отправления не выбран оператором при создании заявки', [
                'schedule_id' => $schedule_id,
                'suggested_city' => $scCity,
            ]);
            echo json_encode([
                'status'  => 'error',
                'message' => 'Не указан город отправления. Пожалуйста, выберите его в форме вручную.',
            ]);
            exit;
        }
    }
    $stmtSch->close();
}

// Проверяем обязательные поля
if (!$sender || !$city || !$warehouses || !$boxes) {
    echo json_encode(['status' => 'error', 'message' => 'Не все обязательные поля заполнены']);
    exit;
}

// Проверка доступности типа отправки для города
if (!empty($city)) {
    // Определяем ID города
    $cityIdForCheck = null;
    if (is_numeric($city)) {
        $cityIdForCheck = (int)$city;
    } else {
        $stmtCityCheck = $conn->prepare("SELECT id FROM cities WHERE name = ? LIMIT 1");
        if ($stmtCityCheck) {
            $stmtCityCheck->bind_param("s", $city);
            if ($stmtCityCheck->execute()) {
                $resCityCheck = $stmtCityCheck->get_result();
                if ($rowCityCheck = $resCityCheck->fetch_assoc()) {
                    $cityIdForCheck = (int)$rowCityCheck['id'];
                }
            }
            $stmtCityCheck->close();
        }
    }
    
    if ($cityIdForCheck) {
        $stmtPackaging = $conn->prepare("SELECT boxes_enabled, pallets_enabled FROM cities WHERE id = ? LIMIT 1");
        if ($stmtPackaging) {
            $stmtPackaging->bind_param("i", $cityIdForCheck);
            if ($stmtPackaging->execute()) {
                $resPackaging = $stmtPackaging->get_result();
                if ($rowPackaging = $resPackaging->fetch_assoc()) {
                    $isBox = in_array(strtolower($packaging_type), ['box', 'коробка', 'короба']);
                    $isPallet = in_array(strtolower($packaging_type), ['pallet', 'паллета', 'паллет']);
                    
                    if ($isBox && !$rowPackaging['boxes_enabled']) {
                        echo json_encode([
                            'status' => 'error',
                            'message' => 'Тип отправки "Короба" недоступен для этого города'
                        ], JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                    
                    if ($isPallet && !$rowPackaging['pallets_enabled']) {
                        echo json_encode([
                            'status' => 'error',
                            'message' => 'Тип отправки "Паллета" недоступен для этого города'
                        ], JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                }
            }
            $stmtPackaging->close();
        }
    }
}

// В ручной приёмке не проверяем настройки СБП - просто отмечаем тип оплаты
// Автоматизированный СБП (с QR-кодом) работает только в QR приёмке (confirm_reception.php)

// Загрузка фото
$photoPaths = [];
if (!empty($_FILES['photos']['tmp_name'][0])) {
    $uploadDir = __DIR__ . '/uploads/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

    // Разрешенные MIME типы
    $allowedMimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $maxFileSize = 5 * 1024 * 1024; // 5MB

    foreach ($_FILES['photos']['tmp_name'] as $i => $tmp) {
        // Проверка существования файла
        if (!is_uploaded_file($tmp)) continue;

        // Проверка размера
        $fileSize = filesize($tmp);
        if ($fileSize > $maxFileSize) {
            error_log("File too large: $fileSize bytes");
            continue;
        }

        // Проверка MIME типа через finfo
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $tmp);
        finfo_close($finfo);

        if (!in_array($mimeType, $allowedMimes)) {
            error_log("Invalid MIME type: $mimeType");
            continue;
        }

        // Проверка что это действительно изображение
        $imageInfo = @getimagesize($tmp);
        if ($imageInfo === false) {
            error_log("Not a valid image file");
            continue;
        }

        // Безопасное имя файла с случайным компонентом
        $ext = ($mimeType === 'image/jpeg' || $mimeType === 'image/jpg') ? 'jpg' :
               ($mimeType === 'image/png' ? 'png' :
               ($mimeType === 'image/gif' ? 'gif' : 'webp'));
        $randomName = bin2hex(random_bytes(16));
        $fn = 'shipment_' . time() . '_' . $randomName . '.' . $ext;
        $fp = $uploadDir . $fn;

        if (move_uploaded_file($tmp, $fp)) {
            // Устанавливаем безопасные права
            chmod($fp, 0644);
            $photoPaths[] = 'uploads/' . $fn;
        }
    }
}
$photo_path = json_encode($photoPaths, JSON_UNESCAPED_UNICODE);

// Нестандартные коробки (данные для перерасчёта)
$customBoxLengths = is_array($boxLengthRaw) ? array_map('floatval', $boxLengthRaw) : [];
$customBoxWidths  = is_array($boxWidthRaw)  ? array_map('floatval', $boxWidthRaw)  : [];
$customBoxHeights = is_array($boxHeightRaw) ? array_map('floatval', $boxHeightRaw) : [];
$customBoxCountsRaw = $_POST['box_count'] ?? [];
$customBoxCounts  = is_array($customBoxCountsRaw) ? array_map('intval', $customBoxCountsRaw) : [];

$needCustomDimensions = ($packaging_type === 'Box' && $box_type === 'custom');
if ($needCustomDimensions) {
    $hasLengths = count(array_filter($customBoxLengths, function ($value) { return floatval($value) > 0; })) > 0;
    $hasWidths  = count(array_filter($customBoxWidths, function ($value) { return floatval($value) > 0; })) > 0;
    $hasHeights = count(array_filter($customBoxHeights, function ($value) { return floatval($value) > 0; })) > 0;
    $hasCounts  = count(array_filter($customBoxCounts, function ($value) { return intval($value) > 0; })) > 0;

    if (!($hasLengths && $hasWidths && $hasHeights && $hasCounts)) {
        if ($boxLength > 0 && $boxWidth > 0 && $boxHeight > 0 && $boxes > 0) {
            $customBoxLengths = [$boxLength];
            $customBoxWidths  = [$boxWidth];
            $customBoxHeights = [$boxHeight];
            $customBoxCounts  = [$boxes];

            log_debug('Заполнены отсутствующие размеры кастомных коробок из основных полей', [
                'box_length' => $boxLength,
                'box_width'  => $boxWidth,
                'box_height' => $boxHeight,
                'boxes'      => $boxes,
            ]);
        } else {
            log_debug('Не переданы размеры кастомных коробок в заявке', [
                'raw_box_length' => $boxLengthRaw,
                'raw_box_width'  => $boxWidthRaw,
                'raw_box_height' => $boxHeightRaw,
                'raw_box_count'  => $customBoxCountsRaw,
            ]);
            echo json_encode([
                'status'  => 'error',
                'message' => 'Для коробок со своими размерами укажите хотя бы одну группу с длиной, шириной, высотой и количеством.',
            ]);
            exit;
        }
    }
}

$customBoxesSummary = [
    'total_boxes' => 0,
    'avg_length' => null,
    'avg_width' => null,
    'avg_height' => null,
    'max_length' => null,
    'max_width' => null,
    'max_height' => null,
    'total_volume_liters' => 0.0,
    'first_length' => null,
    'first_width' => null,
    'first_height' => null,
];

if ($packaging_type === 'Box' && $box_type === 'custom') {
    $customGroupsCount = min(count($customBoxLengths), count($customBoxWidths), count($customBoxHeights), count($customBoxCounts));
    $sumLength = 0.0;
    $sumWidth = 0.0;
    $sumHeight = 0.0;

    for ($i = 0; $i < $customGroupsCount; $i++) {
        $length = max(0.0, floatval($customBoxLengths[$i]));
        $width  = max(0.0, floatval($customBoxWidths[$i]));
        $height = max(0.0, floatval($customBoxHeights[$i]));
        $count  = max(0, intval($customBoxCounts[$i]));

        if ($length <= 0 || $width <= 0 || $height <= 0 || $count <= 0) {
            continue;
        }

        if ($customBoxesSummary['first_length'] === null) {
            $customBoxesSummary['first_length'] = $length;
            $customBoxesSummary['first_width']  = $width;
            $customBoxesSummary['first_height'] = $height;
        }

        $customBoxesSummary['total_boxes'] += $count;
        $sumLength += $length * $count;
        $sumWidth  += $width  * $count;
        $sumHeight += $height * $count;

        $customBoxesSummary['max_length'] = max($customBoxesSummary['max_length'] ?? 0, $length);
        $customBoxesSummary['max_width']  = max($customBoxesSummary['max_width'] ?? 0, $width);
        $customBoxesSummary['max_height'] = max($customBoxesSummary['max_height'] ?? 0, $height);

        $customBoxesSummary['total_volume_liters'] += ($length * $width * $height / 1000) * $count;
    }

    if ($customBoxesSummary['total_boxes'] > 0) {
        $customBoxesSummary['avg_length'] = $sumLength / $customBoxesSummary['total_boxes'];
        $customBoxesSummary['avg_width']  = $sumWidth  / $customBoxesSummary['total_boxes'];
        $customBoxesSummary['avg_height'] = $sumHeight / $customBoxesSummary['total_boxes'];

        log_debug('Агрегированы габариты нестандартных коробок', $customBoxesSummary);
    }
}

// Данные паллет
$pallets = [];
$hArr = $_POST['pallet_height'] ?? [];
$wArr = $_POST['pallet_weight'] ?? [];
for ($i = 0; $i < min(count($hArr), count($wArr), 20); $i++) {
    $h = floatval($hArr[$i]);
    $w = floatval($wArr[$i]);
    if ($h > 0 && $w > 0) $pallets[] = ['height' => $h, 'weight' => $w];
}
$pallet_json = json_encode($pallets, JSON_UNESCAPED_UNICODE);

$originalPayment = $payment;
$computedPayment = null;
$tariffBoxPrice = null;
$tariffPalletPrice = null;
$tariffBoxCoef = null;
$tariffPerLiter = null;

if ($boxes > 0 && $city !== '' && $warehouses !== '') {
    $exactCity = normalizeForExactMatch($city);
    $exactWarehouse = normalizeForExactMatch($warehouses);

    $tariffRow = null;

    // 1. Пытаемся найти тариф по точному совпадению названия склада
    $stmtTariffExact = $conn->prepare(
        "SELECT warehouse_to, standard_box_price, pallet_price, box_coef, per_liter
         FROM price_settings
         WHERE LOWER(TRIM(REPLACE(city_from, 'ё', 'е'))) = ?
           AND LOWER(TRIM(REPLACE(warehouse_to, 'ё', 'е'))) = ?
         LIMIT 1"
    );
    if ($stmtTariffExact) {
        $stmtTariffExact->bind_param('ss', $exactCity, $exactWarehouse);
        if ($stmtTariffExact->execute()) {
            $resExact = $stmtTariffExact->get_result();
            if ($resExact) {
                $tariffRow = $resExact->fetch_assoc() ?: null;
            }
        } else {
            log_debug('Не удалось получить тариф для расчёта оплаты (точный поиск)', [
                'city'      => $city,
                'warehouse' => $warehouses,
                'error'     => $stmtTariffExact->error,
            ]);
        }
        $stmtTariffExact->close();
    } else {
        log_debug('Ошибка подготовки запроса тарифов (точный поиск)', ['error' => $conn->error]);
    }

    // 2. Если точного совпадения нет — переходим к нормализованному сравнению
    if (!$tariffRow) {
        $stmtTariff = $conn->prepare(
            "SELECT warehouse_to, standard_box_price, pallet_price, box_coef, per_liter
             FROM price_settings
             WHERE LOWER(REPLACE(city_from, 'ё', 'е')) = ?"
        );
        if ($stmtTariff) {
            $normCity = normalizeName($city);
            $stmtTariff->bind_param('s', $normCity);
            if ($stmtTariff->execute()) {
                $res = $stmtTariff->get_result();
                if ($res) {
                    $normWarehouse = normalizeName($warehouses);
                    while ($row = $res->fetch_assoc()) {
                        if (normalizeName($row['warehouse_to']) === $normWarehouse) {
                            $tariffRow = $row;
                            break;
                        }
                    }
                }
            } else {
                log_debug('Не удалось получить тариф для расчёта оплаты (нормализованный поиск)', [
                    'city'      => $city,
                    'warehouse' => $warehouses,
                    'error'     => $stmtTariff->error,
                ]);
            }
            $stmtTariff->close();
        } else {
            log_debug('Ошибка подготовки запроса тарифов (нормализованный поиск)', ['error' => $conn->error]);
        }
    }

    if ($tariffRow) {
        $tariffBoxPrice    = $tariffRow['standard_box_price'] !== null ? floatval($tariffRow['standard_box_price']) : null;
        $tariffPalletPrice = $tariffRow['pallet_price'] !== null ? floatval($tariffRow['pallet_price']) : null;
        $tariffBoxCoef     = $tariffRow['box_coef'] !== null ? floatval($tariffRow['box_coef']) : null;
        $tariffPerLiter    = $tariffRow['per_liter'] !== null ? floatval($tariffRow['per_liter']) : null;

        $pricePerUnit = null;
        if ($packaging_type === 'Pallet') {
            $pricePerUnit = $tariffPalletPrice;
        } else {
            $pricePerUnit = $tariffBoxPrice;
        }

        if ($packaging_type === 'Box' && $box_type === 'custom' && $tariffBoxPrice !== null) {
            $boxCoefValue = ($tariffBoxCoef !== null && $tariffBoxCoef > 0) ? $tariffBoxCoef : 1.0;
            $perLiterValue = ($tariffPerLiter !== null && $tariffPerLiter > 0) ? $tariffPerLiter : null;
            $totals = calculate_custom_box_totals(
                $customBoxLengths,
                $customBoxWidths,
                $customBoxHeights,
                $customBoxCounts,
                $tariffBoxPrice,
                $boxCoefValue,
                $perLiterValue
            );

            if ($totals['rounded_payment'] > 0) {
                $computedPayment = $totals['rounded_payment'];
            } else {
                $computedPayment = null;
                log_debug('Не удалось пересчитать оплату для нестандартных коробок', [
                    'original_payment' => $originalPayment,
                    'raw_payment'      => $totals['raw_payment'],
                    'volume_liters'    => $totals['volume_liters'],
                ]);
            }

            $customSum = array_sum($customBoxCounts);
            if ($customSum > $boxes) {
                log_debug('Количество коробок в группах превышает общее значение', [
                    'boxes_total'      => $boxes,
                    'custom_boxes_sum' => $customSum,
                    'order_payment'    => $computedPayment,
                ]);
            }

            $difference = abs($totals['rounded_payment'] - $originalPayment);
            if ($difference > 1) {
                log_debug('Расхождение суммы оплаты для нестандартных коробок', [
                    'original_payment' => $originalPayment,
                    'recalculated'     => $totals['rounded_payment'],
                    'raw_payment'      => $totals['raw_payment'],
                    'difference'       => $difference,
                ]);
            }
        } elseif ($pricePerUnit !== null) {
            // Если указан процент скидки/наценки (даже если 0) - применяем его
            if ($discountPercent !== null) {
                $baseCost = $pricePerUnit * $boxes;
                $multiplier = 1 + ($discountPercent / 100);
                $computedPayment = round($baseCost * $multiplier, 2);
                
                // Конвертируем процент в рубли для сохранения в discount_per_box (для совместимости)
                // discount_per_box = (baseCost * discountPercent / 100) / boxes
                if ($boxes > 0) {
                    $discountPerBox = ($baseCost * $discountPercent / 100) / $boxes;
                } else {
                    $discountPerBox = 0;
                }
            } else {
                // Иначе используем старую логику со скидкой в рублях
                $effectiveUnit = max($pricePerUnit - $discountPerBox, 0);
                $computedPayment = round($effectiveUnit * $boxes, 2);
            }
        }
    } else {
        log_debug('Тариф не найден ни по точному, ни по нормализованному названию', [
            'city'      => $city,
            'warehouse' => $warehouses,
        ]);
    }
}

if ($computedPayment !== null) {
    $payment = $computedPayment;
    // Логирование удалено для оптимизации (избыточная информация)
}

$detailBoxLength = $boxLength;
$detailBoxWidth  = $boxWidth;
$detailBoxHeight = $boxHeight;

if ($packaging_type === 'Box' && $box_type === 'custom') {
    if ($customBoxesSummary['total_boxes'] > 0) {
        $selectedLength = $customBoxesSummary['avg_length'] ?? 0;
        $selectedWidth  = $customBoxesSummary['avg_width'] ?? 0;
        $selectedHeight = $customBoxesSummary['avg_height'] ?? 0;

        if ($selectedLength <= 0 || $selectedWidth <= 0 || $selectedHeight <= 0) {
            $selectedLength = $customBoxesSummary['first_length'] ?? 0;
            $selectedWidth  = $customBoxesSummary['first_width'] ?? 0;
            $selectedHeight = $customBoxesSummary['first_height'] ?? 0;
        }

        if ($selectedLength > 0 && $selectedWidth > 0 && $selectedHeight > 0) {
            $detailBoxLength = $selectedLength;
            $detailBoxWidth  = $selectedWidth;
            $detailBoxHeight = $selectedHeight;

            log_debug('Использованы габариты кастомных коробок для order_reception_details', [
                'selected_length' => $selectedLength,
                'selected_width'  => $selectedWidth,
                'selected_height' => $selectedHeight,
                'aggregation'     => $customBoxesSummary,
            ]);
        }
    } else {
        log_debug('Кастомные коробки без валидных размеров, сохраняем исходные значения', [
            'box_length' => $boxLength,
            'box_width'  => $boxWidth,
            'box_height' => $boxHeight,
        ]);
    }
}

$shipmentId = null;

$duplicateFields = [
    'user_id' => $userId,
    'company_name' => $sender,
    'packaging_type' => $packaging_type,
    'schedule_id' => $schedule_id,
    'shipment_type' => $shipment_type,
    'sender' => $sender,
    'city' => $city,
    'direction' => $direction,
    'warehouses' => $warehouses,
    'date_of_delivery' => $date_of_delivery,
    'accept_time' => $accept_time,
    'payment_type' => $payment_type,
    'boxes' => $boxes,
    'payment' => $payment,
    'discount_per_box' => $discountPerBox,
    'box_length' => $boxLength,
    'box_width' => $boxWidth,
    'box_height' => $boxHeight,
    'comment' => $comment,
];

[$duplicateKeyHash, $normalizedDuplicateFields] = buildDuplicateKey($duplicateFields);

// Логирование удалено для оптимизации (избыточная информация)

// Защита от дублирования: проверяем, не был ли создан полностью идентичный заказ за последнюю минуту
// Проверяем через JOIN с shipments, чтобы учесть полный набор параметров
$checkDuplicateStmt = $conn->prepare("
    SELECT o.order_id FROM orders o
    LEFT JOIN shipments s ON o.order_id = s.order_id
    WHERE o.user_id = ?
    AND o.order_date >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
    AND SHA2(CONCAT_WS('|',
        o.user_id,
        IFNULL(o.company_name, ''),
        IFNULL(o.packaging_type, ''),
        IFNULL(o.schedule_id, ''),
        IFNULL(s.shipment_type, ''),
        IFNULL(s.sender, ''),
        IFNULL(s.city, ''),
        IFNULL(s.direction, ''),
        IFNULL(s.warehouses, ''),
        IFNULL(s.date_of_delivery, ''),
        IFNULL(s.accept_time, ''),
        IFNULL(s.payment_type, ''),
        CAST(ROUND(IFNULL(s.boxes, 0), 2) AS CHAR),
        CAST(ROUND(IFNULL(s.payment, 0), 2) AS CHAR),
        CAST(ROUND(IFNULL(s.discount_per_box, 0), 2) AS CHAR),
        CAST(ROUND(IFNULL(s.box_length, 0), 2) AS CHAR),
        CAST(ROUND(IFNULL(s.box_width, 0), 2) AS CHAR),
        CAST(ROUND(IFNULL(s.box_height, 0), 2) AS CHAR),
        IFNULL(s.comment, '')
    ), 256) = ?
    ORDER BY o.order_date DESC
    LIMIT 1
");
$checkDuplicateStmt->bind_param("is", $userId, $duplicateKeyHash);
$checkDuplicateStmt->execute();
$checkDuplicateResult = $checkDuplicateStmt->get_result();

if ($checkDuplicateResult->num_rows > 0) {
    $existingOrder = $checkDuplicateResult->fetch_assoc();
    $checkDuplicateStmt->close();

    log_debug('Обнаружена попытка создания дублирующегося заказа', [
        'user_id' => $userId,
        'existing_order_id' => $existingOrder['order_id'],
        'duplicate_hash' => $duplicateKeyHash,
        'fields' => $normalizedDuplicateFields,
    ]);

    // Возвращаем ошибку о дубликате
    echo json_encode([
        'success' => false,
        'message' => 'Вы уже создали аналогичный заказ недавно. Пожалуйста, подождите перед созданием нового заказа.',
        'duplicate_order_id' => $existingOrder['order_id']
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
$checkDuplicateStmt->close();

$conn->begin_transaction();
try {
    // 1. Записываем заказ в orders
    $status = 'Выгрузите товар';
    $stmtOrd = $conn->prepare("
        INSERT INTO orders (company_name, store_name, shipment_type, comment, status, user_id, packaging_type, marketplace_wildberries, marketplace_ozon, schedule_id)
        VALUES (?, '', ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$stmtOrd) {
        throw new Exception('Ошибка подготовки запроса INSERT INTO orders: ' . $conn->error);
    }
    $stmtOrd->bind_param("ssssisiii", $sender, $shipment_type, $comment, $status, $userId, $packaging_type, $marketplace_wildberries, $marketplace_ozon, $schedule_id);
    if (!$stmtOrd->execute()) {
        throw new Exception('Ошибка выполнения INSERT INTO orders: ' . $stmtOrd->error);
    }
    $orderId = $stmtOrd->insert_id;
    $stmtOrd->close();

    // 2. Записываем нестандартные коробки (если необходимо)
    if ($packaging_type === 'Box' && ($_POST['box_type'] ?? '') === 'custom') {
        $lenArr = $_POST['box_length'] ?? [];
        $widArr = $_POST['box_width']  ?? [];
        $heiArr = $_POST['box_height'] ?? [];
        $cntArr = $_POST['box_count']  ?? [];
            if (count($lenArr) === count($widArr) && count($widArr) === count($heiArr) && count($heiArr) === count($cntArr)) {
            $stmtBox = $conn->prepare("INSERT INTO order_boxes (order_id, box_length, box_width, box_height, box_count) VALUES (?, ?, ?, ?, ?)");
            if (!$stmtBox) {
                throw new Exception('Ошибка подготовки запроса INSERT INTO order_boxes: ' . $conn->error);
            }
            for ($i = 0; $i < count($lenArr); $i++) {
                $L = intval($lenArr[$i]);
                $W = intval($widArr[$i]);
                $H = intval($heiArr[$i]);
                $C = intval($cntArr[$i]);
                if ($L > 0 && $W > 0 && $H > 0 && $C > 0) {
                    $stmtBox->bind_param("iiiii", $orderId, $L, $W, $H, $C);
                    if (!$stmtBox->execute()) {
                        throw new Exception('Ошибка выполнения INSERT INTO order_boxes: ' . $stmtBox->error);
                    }
                }
            }
            $stmtBox->close();
        }
    }

    // 3. Сохраняем детали приёмки
    $stmtDet = $conn->prepare("
        INSERT INTO order_reception_details (order_id, boxes, payment, discount_per_box, packaging_type, payment_type, warehouses, box_length, box_width, box_height, pallet_data)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$stmtDet) {
        throw new Exception('Ошибка подготовки запроса INSERT INTO order_reception_details: ' . $conn->error);
    }
    $stmtDet->bind_param("iiddsssddds", $orderId, $boxes, $payment, $discountPerBox, $packaging_type, $payment_type, $warehouses, $detailBoxLength, $detailBoxWidth, $detailBoxHeight, $pallet_json);
    if (!$stmtDet->execute()) {
        throw new Exception('Ошибка выполнения INSERT INTO order_reception_details: ' . $stmtDet->error);
    }
    $stmtDet->close();

    // 4. Создаём запись в shipments
    // Используем условный SQL для обработки NULL receiver_id
    if ($receiverId !== null) {
        $stmtShip = $conn->prepare("
            INSERT INTO shipments (order_id, city, sender, direction, date_of_delivery, shipment_type, boxes, payment, discount_per_box, payment_type, accept_time, submission_date, comment, warehouses, box_length, box_width, box_height, photo_path, receiver_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if (!$stmtShip) {
            throw new Exception('Ошибка подготовки запроса INSERT INTO shipments: ' . $conn->error);
        }
        $stmtShip->bind_param("isssssiddsssssdddsi", $orderId, $city, $sender, $direction, $date_of_delivery, $shipment_type, $boxes, $payment, $discountPerBox, $payment_type, $accept_time, $submission_date, $comment, $warehouses, $boxLength, $boxWidth, $boxHeight, $photo_path, $receiverId);
    } else {
        $stmtShip = $conn->prepare("
            INSERT INTO shipments (order_id, city, sender, direction, date_of_delivery, shipment_type, boxes, payment, discount_per_box, payment_type, accept_time, submission_date, comment, warehouses, box_length, box_width, box_height, photo_path)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if (!$stmtShip) {
            throw new Exception('Ошибка подготовки запроса INSERT INTO shipments: ' . $conn->error);
        }
        $stmtShip->bind_param("isssssiddsssssddds", $orderId, $city, $sender, $direction, $date_of_delivery, $shipment_type, $boxes, $payment, $discountPerBox, $payment_type, $accept_time, $submission_date, $comment, $warehouses, $boxLength, $boxWidth, $boxHeight, $photo_path);
    }
    
    if (!$stmtShip->execute()) {
        log_debug('Ошибка выполнения INSERT INTO shipments', [
            'error' => $stmtShip->error,
            'errno' => $stmtShip->errno,
            'receiver_id' => $receiverId,
            'is_receiver' => $isReceiver,
            'user_id' => $userId,
            'order_id' => $orderId,
            'city' => $city,
            'sender' => $sender
        ]);
        throw new Exception('Ошибка выполнения INSERT INTO shipments: ' . $stmtShip->error . ' (errno: ' . $stmtShip->errno . ')');
    }
    $shipmentId = $conn->insert_id;
    $stmtShip->close();

    // 5. Создаём запись в order_reception_confirmations (QR‑код)
    $secret = bin2hex(random_bytes(4));
    $qrCode = "ORDER_{$orderId}_{$secret}";
    $stmtConf = $conn->prepare("INSERT INTO order_reception_confirmations (order_id, qr_code, payment_amount) VALUES (?, ?, ?)");
    if (!$stmtConf) {
        throw new Exception('Ошибка подготовки запроса INSERT INTO order_reception_confirmations: ' . $conn->error);
    }
    $stmtConf->bind_param("isd", $orderId, $qrCode, $payment);
    if (!$stmtConf->execute()) {
        throw new Exception('Ошибка выполнения INSERT INTO order_reception_confirmations: ' . $stmtConf->error);
    }
    $stmtConf->close();

        /**
     * Обратное геокодирование координат в строковый адрес через Nominatim.
     * Возвращает пустую строку при ошибке или если не удалось собрать адрес.
     */
    function resolvePickupAddressServer(float $lat, float $lng): string {
        $url = sprintf(
            'https://nominatim.openstreetmap.org/reverse?format=json&lat=%s&lon=%s&accept-language=ru&addressdetails=1',
            rawurlencode((string)$lat),
            rawurlencode((string)$lng)
        );

        $resp = '';
        $httpOk = false;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 4,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_HTTPHEADER => [
                    'Accept: application/json',
                    'User-Agent: WorkSiteFF/1.0 (+pickup reverse geocode)',
                ],
            ]);
            $resp = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $httpOk = ($resp !== false) && $code >= 200 && $code < 300;
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'timeout' => 4,
                    'header' => "Accept: application/json\r\nUser-Agent: WorkSiteFF/1.0 (+pickup reverse geocode)\r\n",
                ],
            ]);
            $resp = @file_get_contents($url, false, $context);
            $httpOk = $resp !== false;
        }

        if (!$httpOk) {
            return '';
        }

        $data = json_decode($resp, true);
        if (!is_array($data)) {
            return '';
        }

        $address = $data['address'] ?? null;
        if (is_array($address)) {
            $city = $address['city']
                ?? $address['town']
                ?? $address['village']
                ?? $address['settlement']
                ?? $address['municipality']
                ?? '';
            $street = $address['road']
                ?? $address['pedestrian']
                ?? $address['footway']
                ?? $address['street']
                ?? $address['highway']
                ?? '';
            $house = $address['house_number'] ?? $address['building'] ?? '';

            $parts = [];
            if ($city !== '') {
                $parts[] = 'г. ' . $city;
            }
            if ($street !== '') {
                $parts[] = 'ул. ' . $street;
            }
            if ($house !== '') {
                $parts[] = $house;
            }

            if (!empty($parts)) {
                return implode(', ', $parts);
            }
        }

        if (!empty($data['display_name'])) {
            return (string)$data['display_name'];
        }

        return '';
    }
    // 6. Отправляем уведомление (если функция определена)
    if (function_exists('sendNotification')) {
        sendNotification($conn, $userId, "🎉 Ваша заявка #$orderId успешно создана");
    }
    // Был ли выбран забор груза
    $wantPickup = !empty($_POST['pickup_checkbox']);
    
    // Данные из формы
    $pickupLat     = $_POST['pickup_lat'] ?? null;
    $pickupLng     = $_POST['pickup_lng'] ?? null;
    $contactPhone  = trim($_POST['client_phone'] ?? '');
    $contactName   = trim($currentUser['company_name'] ?? '');  // или имя клиента из профиля
    $addrText      = trim($_POST['pickup_address'] ?? ''); // если хранишь строковый адрес (необязательно)
    $goodsList     = $_POST['goods_list'] ?? '';           // если передаёшь с формы
    
    // Вставка в pickups
    if ($wantPickup) {
        if (
            $pickupLat === null || $pickupLat === '' || !is_numeric($pickupLat) ||
            $pickupLng === null || $pickupLng === '' || !is_numeric($pickupLng) ||
            $contactPhone === ''
        ) {
            $conn->rollback();
            log_debug('Не заданы координаты или телефон для забора', [
                'lat' => $pickupLat,
                'lng' => $pickupLng,
                'phone' => $contactPhone
            ]);
            echo json_encode(['status' => 'error', 'message' => 'Не указаны координаты или телефон для забора']);
            exit;
        }

        $pickupLat = (float)$pickupLat;
        $pickupLng = (float)$pickupLng;

        if (
            $pickupLat < -90 || $pickupLat > 90 ||
            $pickupLng < -180 || $pickupLng > 180
        ) {
            $conn->rollback();
            log_debug('Координаты вне допустимого диапазона', [
                'lat' => $pickupLat,
                'lng' => $pickupLng
            ]);
            echo json_encode(['status' => 'error', 'message' => 'Некорректные координаты забора']);
            exit;
        }

        if ($addrText === '') {
            $addrText = sprintf('%s, %s', $pickupLat, $pickupLng);
            log_debug('Подставлен адрес забора по координатам', [
                'order_id' => $orderId,
                'pickup_lat' => $pickupLat,
                'pickup_lng' => $pickupLng,
            ]);
        }
                $isCoordAddress = ($addrText === '') || preg_match('/^-?\d+(\\.\\d+)?\\s*,\\s*-?\\d+(\\.\\d+)?$/', $addrText);
        if ($isCoordAddress) {
            $resolved = resolvePickupAddressServer($pickupLat, $pickupLng);
            if ($resolved !== '') {
                $addrText = $resolved;
            }
        }

        if ($addrText === '') {
            $conn->rollback();
            log_debug('Отклонена заявка на забор без адреса', [
                'order_id' => $orderId,
                'pickup_lat' => $pickupLat,
                'pickup_lng' => $pickupLng,
            ]);
            echo json_encode(['status' => 'error', 'message' => 'Не удалось определить адрес забора']);
            exit;
        }

        $stmt = $conn->prepare("
            INSERT INTO pickups
                (order_id, client_id, address, latitude, longitude,
                 contact_name, contact_phone, goods_list,
                 qr_code, status, requested_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'new', NOW())
        ");
        $clientId = (int)($_SESSION['user_id'] ?? 0);
        $stmt->bind_param(
            'iisddssss',
            $orderId,       // ID из orders
            $clientId,      // кто оформил
            $addrText,      // опционально (можно пустым)
            $pickupLat,     // широта
            $pickupLng,     // долгота
            $contactName,   // имя/название клиента
            $contactPhone,  // телефон для связи
            $goodsList,     // список товаров (если надо)
            $qrCode         // QR заявки (связка с order)
        );
        if (!$stmt->execute()) {
            log_debug('Ошибка вставки в pickups', ['error' => $stmt->error]);
            $stmt->close();
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Ошибка сохранения данных забора']);
            exit;
        }
        $stmt->close();
    }

    // В ручной приёмке просто сохраняем тип оплаты, без создания автоматизированного платежа СБП
    // Автоматизированный СБП (с QR-кодом) работает только в QR приёмке (confirm_reception.php)

    $conn->commit();

    $response = [
        'status' => 'success',
        'order_id' => $orderId,  // ID созданного заказа
        'qr_code' => $qrCode,  // QR-код для приёмки (не для оплаты)
        'payment_type' => $paymentType,  // нормализованный тип оплаты
    ];

    echo json_encode($response);
} catch (Exception $e) {
    $conn->rollback();
    
    // Логируем ошибку в файл
    log_debug('КРИТИЧЕСКАЯ ОШИБКА при создании заказа в ручной приёмке', [
        'error_message' => $e->getMessage(),
        'error_code' => $e->getCode(),
        'error_file' => $e->getFile(),
        'error_line' => $e->getLine(),
        'error_trace' => substr($e->getTraceAsString(), 0, 2000), // Ограничиваем длину
        'user_id' => $userId,
        'is_receiver' => $isReceiver,
        'receiver_id' => $receiverId,
        'sender' => $sender,
        'city' => $city,
        'warehouses' => $warehouses,
        'boxes' => $boxes,
        'payment' => $payment,
        'schedule_id' => $schedule_id,
        'marketplace' => $marketplace,
        'db_error' => $conn->error ?? null,
        'db_errno' => $conn->errno ?? null
    ]);
    
    echo json_encode([
        'status' => 'error', 
        'message' => 'Ошибка: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
$conn->close();
