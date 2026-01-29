<?php
// fbs/list_fbs.php – выдача списка FBS‑записей с пагинацией и фильтрами
header('Content-Type: application/json; charset=utf-8');

require_once '../db_connection.php'; // подключение mysqli $conn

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
    // Получение параметров
    $city        = $_GET['city']        ?? '';
    $page        = max((int)($_GET['page'] ?? 1), 1);
    $perPage     = max((int)($_GET['per_page'] ?? 10), 1);
    $sortField   = $_GET['sort']        ?? 'created_at';
    $sortOrder   = strtolower($_GET['order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
    $filterPhone  = trim($_GET['filterPhone'] ?? '');
    $filterStart  = $_GET['filterStart'] ?? '';
    $filterEnd    = $_GET['filterEnd']   ?? '';
    $filterStatus = $_GET['filterStatus'] ?? '';

    // Разрешённые поля сортировки
    $allowedSorts = ['created_at','company','phone','quantity','amount','comment','payment_status'];
    if (!in_array($sortField, $allowedSorts, true)) {
        $sortField = 'created_at';
    }

    // Сбор условий и параметров для WHERE
    $conditions = [];
    $types      = '';
    $params     = [];

    if ($city !== '') {
        $conditions[] = 'city = ?';
        $types       .= 's';
        $params[]     = $city;
    }
    if ($filterPhone !== '') {
        $conditions[] = 'phone LIKE ?';
        $types       .= 's';
        $params[]     = '%' . $filterPhone . '%';
    }
    if ($filterStart !== '') {
        $conditions[] = 'created_at >= ?';
        $types       .= 's';
        $params[]     = $filterStart . ' 00:00:00';
    }
    if ($filterEnd !== '') {
        $conditions[] = 'created_at <= ?';
        $types       .= 's';
        $params[]     = $filterEnd . ' 23:59:59';
    }
    if (in_array($filterStatus, ['paid','debt'], true)) {
        $conditions[] = 'payment_status = ?';
        $types       .= 's';
        $params[]     = $filterStatus;
    }

    $whereSql = '';
    if ($conditions) {
        $whereSql = ' WHERE ' . implode(' AND ', $conditions);
    }

    // Подсчёт общего количества записей
    $countSql = 'SELECT COUNT(*) AS total FROM fbs' . $whereSql;
    $stmt = $conn->prepare($countSql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

    if ($types !== '') {
        bindParams($stmt, $types, $params);
    }
    $stmt->execute();
    $resCount = $stmt->get_result();
    $totalRow = $resCount->fetch_assoc();
    $total    = (int)($totalRow['total'] ?? 0);
    $stmt->close();

    // Получение записей с учётом пагинации
    $offset = ($page - 1) * $perPage;
    $dataSql = 'SELECT id, city, company, phone, quantity, amount, comment, payment_status, photo_path, created_at
                FROM fbs' . $whereSql . " ORDER BY $sortField $sortOrder LIMIT ?, ?";
    $stmt = $conn->prepare($dataSql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

    $bindTypes  = $types . 'ii';
    $bindParams = $params;
    $bindParams[] = $offset;
    $bindParams[] = $perPage;
    bindParams($stmt, $bindTypes, $bindParams);
    $stmt->execute();
    $resData = $stmt->get_result();
    $records = [];
    while ($row = $resData->fetch_assoc()) {
        $records[] = $row;
    }
    $stmt->close();

    echo json_encode([
        'success'  => true,
        'data'     => $records,
        'total'    => $total,
        'page'     => $page,
        'per_page' => $perPage
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка: ' . $e->getMessage()
    ]);
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}
