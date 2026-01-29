<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../tochka_api.php';

session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Не авторизован']);
    exit;
}

requireRole(['admin']);

// Берём фильтры из GET, разрешаем и camelCase, и snake_case.
$fromDateParam  = $_GET['fromDate']  ?? $_GET['from_date']  ?? null;
$toDateParam    = $_GET['toDate']    ?? $_GET['to_date']    ?? null;
$statusParam    = $_GET['status']    ?? null;
$pageParam      = $_GET['page']      ?? null;
$perPageParam   = $_GET['perPage']   ?? $_GET['per_page']   ?? null;

$fromDate = $fromDateParam !== '' ? $fromDateParam : null;
$toDate   = $toDateParam   !== '' ? $toDateParam   : null;
$status   = $statusParam   !== '' ? strtoupper($statusParam) : null;

$page    = ($pageParam !== null && $pageParam !== '') ? (int)$pageParam : null;
$perPage = ($perPageParam !== null && $perPageParam !== '') ? (int)$perPageParam : null;

try {
    $data = tochka_get_payment_operation_list($fromDate, $toDate, $status, $page, $perPage);

    echo json_encode([
        'success' => true,
        'filters' => [
            'fromDate' => $fromDate,
            'toDate'   => $toDate,
            'status'   => $status,
            'page'     => $page,
            'perPage'  => $perPage,
        ],
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
