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

if ($apiKey === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'В настройках не задан API-ключ (Bearer)']);
    exit;
}

$url = 'https://enter.tochka.com/uapi/open-banking/v1.0/customers';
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

$customers = $decoded['Data']['Customer'] ?? [];
$business = null;
foreach ($customers as $c) {
    if (($c['customerType'] ?? '') === 'Business') {
        $business = $c;
        break;
    }
}

if (!$business && !empty($customers)) {
    $business = $customers[0];
}

if (!$business) {
    echo json_encode(['success' => false, 'message' => 'Customer с типом Business не найден', 'response' => $decoded]);
    exit;
}

$customerCode = $business['customerCode'] ?? '';

echo json_encode([
    'success' => true,
    'customer_code' => $customerCode,
    'details' => "Найден customerCode: {$customerCode}",
    'raw' => $business,
]);
exit;
?>
