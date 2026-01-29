<?php
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../driver_service.php';

requireLogin();
requireRole(['driver']);

header('Content-Type: application/json; charset=utf-8');

$city = trim((string)($_GET['city'] ?? $_POST['city'] ?? ''));
$marketplace = trim((string)($_GET['marketplace'] ?? $_POST['marketplace'] ?? ''));
if ($city === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Не указан город.',
    ]);
    exit;
}

$dates = driver_fetch_dates_for_city($city, $marketplace);

echo json_encode([
    'success' => true,
    'dates' => $dates,
    'hub' => logistics_hub_get_metadata_by_city($city),
]);
