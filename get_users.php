<?php
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Доступ запрещён: требуется роль администратора.'
    ]);
    exit;
}

require_once 'db_connection.php';
require_once 'auth_common.php';

function ff_bind_dynamic(mysqli_stmt $stmt, string $types, array $params): void
{
    if ($types === '' || empty($params)) {
        return;
    }

    $bindParams = [];
    $bindParams[] = $types;
    foreach ($params as $key => $value) {
        $bindParams[] = &$params[$key];
    }

    $stmt->bind_param(...$bindParams);
}

$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$perPage = isset($_GET['per_page']) ? (int) $_GET['per_page'] : 20;
$search = trim((string) ($_GET['search'] ?? ''));
$roleFilter = trim((string) ($_GET['role'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$verifiedFilter = trim((string) ($_GET['verified'] ?? ''));
$sortKey = trim((string) ($_GET['sort'] ?? 'last_login'));
$sortDirection = strtoupper(trim((string) ($_GET['direction'] ?? 'DESC')));

if ($page < 1) {
    $page = 1;
}
if ($perPage < 1) {
    $perPage = 20;
}
if ($perPage > 100) {
    $perPage = 100;
}
if ($sortDirection !== 'ASC') {
    $sortDirection = 'DESC';
}

$statusColumnExists = usersffHasColumn($conn, 'status');
$verifiedColumnExists = usersffHasColumn($conn, 'is_verified');
$lastLoginColumnExists = usersffHasColumn($conn, 'last_login');
$middleNameColumnExists = usersffHasColumn($conn, 'middle_name');
$companyColumnExists = usersffHasColumn($conn, 'company_name');
$storeColumnExists = usersffHasColumn($conn, 'store_name');

$selectColumns = ['id', 'first_name', 'last_name', 'email', 'phone', 'role'];
if ($middleNameColumnExists) {
    $selectColumns[] = 'middle_name';
}
if ($companyColumnExists) {
    $selectColumns[] = 'company_name';
}
if ($storeColumnExists) {
    $selectColumns[] = 'store_name';
}
if ($statusColumnExists) {
    $selectColumns[] = 'status';
}
if ($verifiedColumnExists) {
    $selectColumns[] = 'is_verified';
}
if ($lastLoginColumnExists) {
    $selectColumns[] = 'last_login';
}

$allowedSorts = ['id', 'first_name', 'last_name', 'email', 'phone', 'role'];
if ($statusColumnExists) {
    $allowedSorts[] = 'status';
}
if ($verifiedColumnExists) {
    $allowedSorts[] = 'is_verified';
}
if ($lastLoginColumnExists) {
    $allowedSorts[] = 'last_login';
}

if (!in_array($sortKey, $allowedSorts, true)) {
    $sortKey = $lastLoginColumnExists ? 'last_login' : 'id';
}

$where = [];
$params = [];
$types = '';

if ($roleFilter !== '') {
    $where[] = 'role = ?';
    $params[] = $roleFilter;
    $types .= 's';
}

if ($statusColumnExists && $statusFilter !== '') {
    $where[] = 'status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}

if ($verifiedColumnExists && $verifiedFilter !== '' && ($verifiedFilter === '0' || $verifiedFilter === '1')) {
    $where[] = 'is_verified = ?';
    $params[] = (int) $verifiedFilter;
    $types .= 'i';
}

if ($search !== '') {
    $searchLike = '%' . $search . '%';
    $where[] = "(CONCAT_WS(' ', COALESCE(first_name, ''), COALESCE(last_name, '')) LIKE ? OR email LIKE ? OR phone LIKE ?)";
    $params[] = $searchLike;
    $params[] = $searchLike;
    $params[] = $searchLike;
    $types .= 'sss';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countSql = "SELECT COUNT(*) AS total FROM usersff $whereSql";
$countStmt = $conn->prepare($countSql);
if (!$countStmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось подготовить запрос подсчёта пользователей.']);
    $conn->close();
    exit;
}

ff_bind_dynamic($countStmt, $types, $params);
$countStmt->execute();
$countResult = $countStmt->get_result();
$totalRows = 0;
if ($countResult) {
    $row = $countResult->fetch_assoc();
    if ($row && isset($row['total'])) {
        $totalRows = (int) $row['total'];
    }
    $countResult->free();
}
$countStmt->close();

$totalPages = $totalRows > 0 ? (int) ceil($totalRows / $perPage) : 1;
if ($totalPages < 1) {
    $totalPages = 1;
}
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$dataSql = 'SELECT ' . implode(', ', $selectColumns) . " FROM usersff $whereSql ORDER BY $sortKey $sortDirection LIMIT ? OFFSET ?";
$dataStmt = $conn->prepare($dataSql);
if (!$dataStmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось подготовить запрос пользователей.']);
    $conn->close();
    exit;
}

$dataParams = $params;
$dataTypes = $types . 'ii';
$dataParams[] = $perPage;
$dataParams[] = $offset;

ff_bind_dynamic($dataStmt, $dataTypes, $dataParams);
$dataStmt->execute();
$dataResult = $dataStmt->get_result();
$users = [];
if ($dataResult) {
    while ($row = $dataResult->fetch_assoc()) {
        $users[] = $row;
    }
    $dataResult->free();
}
$dataStmt->close();

// Получаем все разрешенные роли (не только те, что есть в базе)
$allowedRoles = ['admin', 'manager', 'accountant', 'client', 'deliverer', 'driver', 'receiver'];
// Также получаем роли из базы (на случай, если есть какие-то нестандартные)
$rolesQuery = $conn->query("SELECT DISTINCT role FROM usersff WHERE role IS NOT NULL ORDER BY role ASC");
if ($rolesQuery instanceof mysqli_result) {
    while ($roleRow = $rolesQuery->fetch_assoc()) {
        if ($roleRow['role'] !== null && !in_array($roleRow['role'], $allowedRoles, true)) {
            $allowedRoles[] = $roleRow['role']; // Добавляем нестандартные роли
        }
    }
    $rolesQuery->free();
}
$roles = $allowedRoles; // Используем полный список разрешенных ролей

$statuses = [];
if ($statusColumnExists) {
    $statusesQuery = $conn->query("SELECT DISTINCT status FROM usersff WHERE status IS NOT NULL ORDER BY status ASC");
    if ($statusesQuery instanceof mysqli_result) {
        while ($statusRow = $statusesQuery->fetch_assoc()) {
            if ($statusRow['status'] !== null) {
                $statuses[] = $statusRow['status'];
            }
        }
        $statusesQuery->free();
    }
}

$conn->close();

echo json_encode([
    'success' => true,
    'users' => $users,
    'pagination' => [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $totalRows,
        'total_pages' => $totalPages
    ],
    'meta' => [
        'roles' => $roles,
        'statuses' => $statuses,
        'supports_status' => $statusColumnExists,
        'supports_verification' => $verifiedColumnExists,
        'supports_last_login' => $lastLoginColumnExists,
        'allowed_sort' => $allowedSorts
    ],
    'sort' => [
        'key' => $sortKey,
        'direction' => strtolower($sortDirection)
    ]
]);
