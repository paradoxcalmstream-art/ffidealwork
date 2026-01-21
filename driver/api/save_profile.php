<?php
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../driver_service.php';

requireLogin();
requireRole(['driver']);

header('Content-Type: application/json; charset=utf-8');

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$fio = trim((string)($payload['fio'] ?? ''));
$phone = trim((string)($payload['phone'] ?? ''));
$carNumber = trim((string)($payload['car_number'] ?? ''));
$carBrand = trim((string)($payload['car_brand'] ?? ''));

if ($fio === '' || $phone === '' || $carNumber === '' || $carBrand === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Заполните все обязательные поля профиля.',
    ]);
    exit;
}

$normalizedPhone = driver_normalize_phone($phone);
if ($normalizedPhone === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Укажите корректный номер телефона.',
    ]);
    exit;
}

$carNumberFormatted = mb_strtoupper($carNumber, 'UTF-8');
$carBrandFormatted = mb_convert_case($carBrand, MB_CASE_TITLE, 'UTF-8');

$chatId = driver_get_chat_id();

try {
    saveDriverProfile($chatId, $fio, $normalizedPhone, $carNumberFormatted, $carBrandFormatted);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось сохранить профиль водителя.',
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'profile' => [
        'fio' => $fio,
        'phone' => $normalizedPhone,
        'car_number' => $carNumberFormatted,
        'car_brand' => $carBrandFormatted,
    ],
]);
