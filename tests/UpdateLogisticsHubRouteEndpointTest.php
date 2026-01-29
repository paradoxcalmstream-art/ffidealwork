<?php

declare(strict_types=1);

require_once __DIR__ . '/ApiTestHelpers.php';

api_test_reset_environment();
api_test_authenticate_admin();

$hubId = 202;
$GLOBALS['ff_test_db_connection'] = new ApiTestMysqli([
    ['id' => $hubId, 'name' => 'Хаб'],
]);

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    'hub_city_id' => $hubId,
    'feeders' => [
        [
            'feeder_city_id' => $hubId,
            'offset_days' => 1,
        ],
    ],
];

ob_start();
require __DIR__ . '/../api/update_logistics_hub_route.php';
$output = (string)ob_get_clean();

$decoded = json_decode($output, true);
if (!is_array($decoded)) {
    throw new RuntimeException('Ответ не является валидным JSON: ' . $output);
}

api_test_assert_same(422, http_response_code(), 'Должен вернуться код 422');
api_test_assert_array_has_key('success', $decoded, 'Ответ должен содержать ключ success');
api_test_assert_same(false, $decoded['success'], 'Ответ должен сигнализировать об ошибке');
api_test_assert_same('Нельзя добавить хаб как собственный фидер.', $decoded['message'] ?? null, 'Сообщение об ошибке должно совпадать с ожиданием');
api_test_assert_same('feeders', $decoded['field'] ?? null, 'Поле ошибки должно указывать на feeders');

if (isset($decoded['errors'])) {
    api_test_assert_array_has_key('feeders', (array)$decoded['errors'], 'Детализация ошибок должна содержать ключ feeders');
}

echo "UpdateLogisticsHubRouteEndpointTest passed.\n";
