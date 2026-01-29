<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../db_connection.php';

$city = trim($_GET['city'] ?? '');
$paymentStatus = trim($_GET['payment_status'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');
$phone = trim($_GET['phone'] ?? '');
$limit = isset($_GET['limit']) ? max(1, min(1000, (int)$_GET['limit'])) : 100;
$offset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;

$conditions = [];
$params = [];
$types = '';

if ($city !== '') {
    $conditions[] = "city = ?";
    $params[] = $city;
    $types .= 's';
}

if ($paymentStatus !== '' && in_array($paymentStatus, ['paid', 'debt'], true)) {
    $conditions[] = "payment_status = ?";
    $params[] = $paymentStatus;
    $types .= 's';
}

if ($dateFrom !== '') {
    $conditions[] = "DATE(created_at) >= ?";
    $params[] = $dateFrom;
    $types .= 's';
}

if ($dateTo !== '') {
    $conditions[] = "DATE(created_at) <= ?";
    $params[] = $dateTo;
    $types .= 's';
}

if ($phone !== '') {
    $conditions[] = "phone LIKE ?";
    $params[] = '%' . $phone . '%';
    $types .= 's';
}

$whereSql = '';
if (!empty($conditions)) {
    $whereSql = ' WHERE ' . implode(' AND ', $conditions);
}

// При DESC сортировке в MySQL NULL значения автоматически идут в конец, что является желаемым поведением
$sql = "SELECT id, city, company, phone, quantity, amount, comment, payment_status, photo_path, created_at, cash_paid
        FROM fbs" . $whereSql . " ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?";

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
    // Нормализуем путь к фото
    $photoPath = $row['photo_path'] ?? '';
    $photoPaths = [];
    $photoThumb = null;
    
    if ($photoPath) {
        // Если это JSON-массив
        $decoded = json_decode($photoPath, true);
        if (is_array($decoded)) {
            // Нормируем каждый путь и фильтруем пустые значения
            $photoPaths = array_filter(array_map(function($p){
                if (empty($p) || !is_string($p)) return null;
                $normalized = '/' . ltrim($p, '/');
                // Если путь не начинается с /uploads/fbs/, добавляем префикс
                if (strpos($normalized, '/uploads/fbs/') !== 0) {
                    $normalized = '/uploads/fbs/' . ltrim($normalized, '/');
                }
                return trim($normalized, '/') !== '' ? $normalized : null;
            }, $decoded), function($path) {
                return $path !== null && $path !== '';
            });
            // Переиндексируем массив после фильтрации
            $photoPaths = array_values($photoPaths);
        } else {
            // Одиночный путь
            $normalized = '/' . ltrim($photoPath, '/');
            if (strpos($normalized, '/uploads/fbs/') !== 0) {
                $normalized = '/uploads/fbs/' . ltrim($normalized, '/');
            }
            // Проверяем, что путь не пустой
            if (trim($normalized, '/') !== '') {
                $photoPaths = [$normalized];
            } else {
                $photoPaths = [];
            }
        }
        $photoThumb = !empty($photoPaths) ? $photoPaths[0] : null;
    }
    
    $row['photo_paths'] = $photoPaths;
    $row['photo_thumb'] = $photoThumb;
    unset($row['photo_path']);
    
    $data[] = $row;
}

$stmt->close();
$conn->close();

echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
