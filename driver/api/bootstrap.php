<?php
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../driver_service.php';

requireLogin();
requireRole(['driver']);

header('Content-Type: application/json; charset=utf-8');

try {
    $chatId = driver_get_chat_id();
    $marketplace = trim((string)($_GET['marketplace'] ?? $_POST['marketplace'] ?? ''));

    $driver = getDriver($chatId) ?? [];
    $registration = getRegistration($chatId) ?? [];

    $fio = trim((string)($driver['driver_name'] ?? $registration['fio'] ?? ''));
    $phone = trim((string)($driver['driver_phone'] ?? $registration['phone'] ?? ''));
    $carNumber = trim((string)($driver['car_number'] ?? $registration['car_number'] ?? ''));
    $carBrand = trim((string)($driver['car_brand'] ?? $registration['car_brand'] ?? ''));

    $profile = [
        'fio' => $fio,
        'phone' => $phone,
        'car_number' => $carNumber,
        'car_brand' => $carBrand,
    ];

    $marketplaces = getAvailableDriverMarketplaces();
    $cities = getAvailableDriverCities($marketplace);
    $routes = getDriverActiveSchedules($chatId);

    $payload = [
        'success' => true,
        'profile' => $profile,
        'driver' => $driver,
        'registration' => $registration,
        'marketplaces' => array_values($marketplaces),
        'currentMarketplace' => $marketplace,
        'cities' => array_values($cities),
        'assignedRoutes' => $routes,
    ];

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    if ($json === false) {
        $errorMessage = json_last_error_msg();
        logMsg('driver_bootstrap json encode error: ' . $errorMessage);
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Ошибка формирования ответа сервера.',
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    echo $json;
} catch (Throwable $exception) {
    logMsg(sprintf(
        'driver_bootstrap error: [%s] %s (code: %s)',
        get_class($exception),
        $exception->getMessage(),
        (string)$exception->getCode()
    ));
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка обработки запроса: ' . $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}
