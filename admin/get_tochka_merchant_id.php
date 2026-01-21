<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../lib/settings_helper.php';

session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Не авторизован']);
    exit;
}

requireRole(['admin']);

$apiKey = getSettingValue($conn, 'tochka_api_key');
$customerCode = getSettingValue($conn, 'tochka_customer_code');

if ($apiKey === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'В настройках не задан API-ключ (Bearer)']);
    exit;
}

if ($customerCode === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Сначала получите customerCode']);
    exit;
}

$url = 'https://enter.tochka.com/uapi/acquiring/v1.0/retailers?customerCode=' . urlencode($customerCode);
$headers = [
    'Accept: application/json',
    'Authorization: Bearer ' . $apiKey,
];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr = curl_error($ch);
curl_close($ch);

if ($response === false) {
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Ошибка запроса к Tochka API: ' . $curlErr]);
    exit;
}

$decoded = json_decode($response, true);
if (!is_array($decoded)) {
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Некорректный ответ Tochka API', 'raw' => $response]);
    exit;
}

if ($httpCode < 200 || $httpCode >= 300) {
    $msg = $decoded['message'] ?? ('HTTP ' . $httpCode);
    http_response_code($httpCode);
    echo json_encode(['success' => false, 'message' => 'Ошибка Tochka API: ' . $msg, 'response' => $decoded]);
    exit;
}

$retailers = $decoded['Data']['Retailer'] ?? [];
$merchantId = '';
$statusText = '';

foreach ($retailers as $retailer) {
    if (!empty($retailer['merchantId'])) {
        $merchantId = (string)$retailer['merchantId'];
        $statusText = ($retailer['status'] ?? '') . ', isActive=' . (isset($retailer['isActive']) && $retailer['isActive'] ? 'true' : 'false');
        break;
    }
}

if ($merchantId === '') {
    echo json_encode([
        'success' => false,
        'message' => 'merchantId не найден, проверьте статус эквайринга',
        'response' => $decoded,
    ]);
    exit;
}

$details = 'Найден merchantId: ' . $merchantId;
if ($statusText !== '') {
    $details .= ' (статус: ' . $statusText . ')';
}

echo json_encode([
    'success' => true,
    'merchant_id' => $merchantId,
    'details' => $details,
    'raw' => $retailers,
]);
