<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../db_connection.php';
require_once '../auth_common.php';

$city = trim($_GET['city'] ?? '');
$paymentType = trim($_GET['payment_type'] ?? '');
$marketplace = trim($_GET['marketplace'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');
$search = trim($_GET['search'] ?? '');
$limit = isset($_GET['limit']) ? max(1, min(1000, (int)$_GET['limit'])) : 100;
$offset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;

// Функция нормализации ключа маркетплейса
if (!function_exists('normalizeMarketplaceKey')) {
    function normalizeMarketplaceKey(string $value): string
    {
        $lower = mb_strtolower($value, 'UTF-8');
        return str_replace([' ', '-', '_'], '', $lower);
    }
}

// Функция для проверки, является ли значение номером телефона
// Использует normalizePhone() для более надёжной проверки всех форматов номеров
// Дополнительно проверяет номера в формате +7 с любыми цифрами (не только начинающиеся с 9)
if (!function_exists('isPhoneNumber')) {
    function isPhoneNumber(string $value): bool
    {
        $value = trim($value);
        if ($value === '') {
            return false;
        }
        
        // Сначала пробуем normalizePhone() - если она возвращает непустую строку,
        // значит это корректный российский мобильный номер телефона (начинающийся с 9)
        $normalized = normalizePhone($value);
        if ($normalized !== '') {
            return true;
        }
        
        // Дополнительная проверка: номер в формате +7 с 10 цифрами после +7
        // Это нужно для номеров, которые не начинаются с 9 (например, +7 (896) 558-55-55)
        if (preg_match('/^\+7[\s\(\)\-]*\d/', $value)) {
            // Удаляем все нецифровые символы
            $digits = preg_replace('/\D+/', '', $value);
            $digitsLength = strlen($digits);
            
            // Проверяем: должно быть 11 цифр (7 + 10 цифр номера) или 10 цифр (без 7)
            if ($digitsLength === 11 && ($digits[0] === '7' || $digits[0] === '8')) {
                // Номер в формате 7XXXXXXXXXX или 8XXXXXXXXXX
                return true;
            } elseif ($digitsLength === 10) {
                // Номер в формате XXXXXXXXXX (10 цифр)
                return true;
            }
        }
        
        return false;
    }
}

$conditions = [];
$params = [];
$types = '';

if ($city !== '') {
    $conditions[] = "s.city = ?";
    $params[] = $city;
    $types .= 's';
}

if ($paymentType !== '') {
    // Нормализуем значение фильтра: поддерживаем как английские, так и русские значения
    $paymentTypeNormalized = strtolower(trim($paymentType));
    $paymentMap = [
        'cash' => ['cash', 'наличные'],
        'card' => ['card', 'карта'],
        'sbp' => ['sbp', 'сбп', 'онлайн(сбп)'],
        'invoice' => ['invoice', 'по счету'],
        'paid' => ['paid', 'оплачено'],
        'debt' => ['debt', 'долг'],
        'безналичные' => ['безналичные'] // Старое значение
    ];
    
    // Определяем возможные варианты для фильтрации
    $paymentValues = [];
    foreach ($paymentMap as $key => $variants) {
        if (in_array($paymentTypeNormalized, $variants, true)) {
            $paymentValues = $variants;
            break;
        }
    }
    
    if (!empty($paymentValues)) {
        // Фильтруем по всем возможным вариантам
        $placeholders = implode(',', array_fill(0, count($paymentValues), '?'));
        $conditions[] = "s.payment_type IN ($placeholders)";
        foreach ($paymentValues as $val) {
            $params[] = $val;
            $types .= 's';
        }
    } else {
        // Если значение не найдено в мапе, фильтруем как есть
        $conditions[] = "s.payment_type = ?";
        $params[] = $paymentType;
        $types .= 's';
    }
}

if ($dateFrom !== '') {
    $conditions[] = "DATE(s.submission_date) >= ?";
    $params[] = $dateFrom;
    $types .= 's';
}

if ($dateTo !== '') {
    $conditions[] = "DATE(s.submission_date) <= ?";
    $params[] = $dateTo;
    $types .= 's';
}

if ($search !== '') {
    $conditions[] = "(s.sender LIKE ? OR s.direction LIKE ? OR s.comment LIKE ?)";
    $searchPattern = '%' . $search . '%';
    $params[] = $searchPattern;
    $params[] = $searchPattern;
    $params[] = $searchPattern;
    $types .= 'sss';
}

// Добавляем фильтр по маркетплейсу через JOIN с orders
// Используем INNER JOIN, так как при фильтре по маркетплейсу нужны только shipments с заказами
$joinClause = '';
if ($marketplace !== '') {
    $joinClause = ' INNER JOIN orders o ON s.order_id = o.order_id';
    
    // Нормализуем значение маркетплейса для сравнения
    $normalizedMarketplace = normalizeMarketplaceKey($marketplace);
    
    // Собираем условия: проверяем по schedule_marketplace И по флагам
    $marketplaceConditions = [];
    
    // Проверка по schedule_marketplace (нормализованное сравнение)
    // Добавляем проверку на NULL, чтобы избежать проблем с пустыми значениями
    $marketplaceConditions[] = "(o.schedule_marketplace IS NOT NULL AND REPLACE(REPLACE(REPLACE(LOWER(o.schedule_marketplace), ' ', ''), '-', ''), '_', '') = ?)";
    $params[] = $normalizedMarketplace;
    $types .= 's';
    
    // Проверка по флагам для известных маркетплейсов
    if ($normalizedMarketplace === 'wildberries') {
        $marketplaceConditions[] = "o.marketplace_wildberries = 1";
    } elseif ($normalizedMarketplace === 'ozon') {
        $marketplaceConditions[] = "o.marketplace_ozon = 1";
    }
    
    // Объединяем условия через OR (маркетплейс может быть указан либо в schedule_marketplace, либо через флаги)
    if (!empty($marketplaceConditions)) {
        $conditions[] = '(' . implode(' OR ', $marketplaceConditions) . ')';
    }
}

$whereSql = '';
if (!empty($conditions)) {
    $whereSql = ' WHERE ' . implode(' AND ', $conditions);
}

// При DESC сортировке в MySQL NULL значения автоматически идут в конец, что является желаемым поведением
// Выбираем только необходимые поля для уменьшения объёма передаваемых данных
// Добавляем префикс s. для всех полей shipments, чтобы избежать конфликтов
$sql = "SELECT s.id, s.submission_date, s.city, s.sender, s.direction, s.date_of_delivery, s.shipment_type, s.boxes, s.payment, s.payment_type, s.photo_path, s.comment 
        FROM shipments s" . $joinClause . $whereSql . " ORDER BY s.submission_date DESC, s.id DESC LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Добавляем limit и offset к параметрам
$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();
$data = [];

while ($row = $result->fetch_assoc()) {
    // Ленивая обработка фото: обрабатываем только если есть фото
    $photoPath = $row['photo_path'] ?? '';
    if ($photoPath) {
        // Декодируем JSON-массив путей
        $paths = json_decode($photoPath, true);
        if (!is_array($paths)) $paths = [];
        
        // Нормируем каждый путь и фильтруем пустые значения
        $normalized = array_filter(array_map(function($p){
            if (empty($p) || !is_string($p)) return null;
            $normalized = '/' . ltrim($p, '/');
            return trim($normalized, '/') !== '' ? $normalized : null;
        }, $paths), function($path) {
            return $path !== null && $path !== '';
        });
        
        // Переиндексируем массив после фильтрации
        $normalized = array_values($normalized);
        $thumb = count($normalized) > 0 ? $normalized[0] : null;
    } else {
        $normalized = [];
        $thumb = null;
    }
    
    $row['photo_paths'] = $normalized;
    $row['photo_thumb'] = $thumb;
    unset($row['photo_path']);
    
    // Разделяем sender на телефон и другое значение
    $sender = $row['sender'] ?? '';
    if (isPhoneNumber($sender)) {
        $row['sender_phone'] = $sender;
        $row['sender_other'] = null;
    } else {
        $row['sender_phone'] = null;
        $row['sender_other'] = $sender;
    }
    
    $data[] = $row;
}

$stmt->close();
$conn->close();

echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
