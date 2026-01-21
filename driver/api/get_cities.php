<?php
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../driver_service.php';

requireLogin();
requireRole(['driver']);

header('Content-Type: application/json; charset=utf-8');

$marketplace = trim((string)($_GET['marketplace'] ?? $_POST['marketplace'] ?? ''));

$cities = getAvailableDriverCities($marketplace);
$marketplaces = getAvailableDriverMarketplaces();

echo json_encode([
    'success' => true,
    'currentMarketplace' => $marketplace,
    'marketplaces' => array_values($marketplaces),
    'cities' => array_values($cities),
]);
