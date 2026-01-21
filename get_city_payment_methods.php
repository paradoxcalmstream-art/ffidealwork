<?php
require_once __DIR__ . '/session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/payment_methods.php';

if (!isset($_SESSION['role'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Не авторизован']);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true);
$cityValue = '';
if (is_array($payload) && isset($payload['city'])) {
    $cityValue = (string)$payload['city'];
} elseif (isset($_POST['city'])) {
    $cityValue = (string)$_POST['city'];
} elseif (isset($_GET['city'])) {
    $cityValue = (string)$_GET['city'];
}

$cityValue = trim($cityValue);
if ($cityValue === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Не указан город']);
    exit;
}

$result = payment_methods_get_available_for_city($conn, $cityValue);

$response = [
    'success' => true,
    'city_id' => $result['city_id'],
    'sbp_enabled' => $result['sbp_enabled'],
    'methods' => $result['methods'],
];

echo json_encode($response);
