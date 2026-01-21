<?php

declare(strict_types=1);

require_once __DIR__ . '/../driver/route_hub_service.php';

function assertSameValue($expected, $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new RuntimeException($prefix . 'Expected ' . var_export($expected, true) . ' got ' . var_export($actual, true));
    }
}

function assertCondition(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

logistics_hub_reset_cache();
$relations = [
    [
        'hub_city_id' => 10,
        'hub_city_name' => 'Москва',
        'feeder_city_id' => 20,
        'feeder_city_name' => 'Тула',
        'offset_days' => 1,
    ],
    [
        'hub_city_id' => 30,
        'hub_city_name' => 'Санкт-Петербург',
        'feeder_city_id' => 35,
        'feeder_city_name' => 'Пушкин',
        'offset_days' => -1,
    ],
];
logistics_hub_set_test_sources($relations);
logistics_hub_prime_cache();

$config = logistics_hub_get_config();
assertCondition(isset($config[10]), 'В конфиге должен появиться хаб с ID 10');
assertCondition(isset($config[30]), 'В конфиге должен появиться хаб с ID 30');

$moscow = $config[10];
assertSameValue('Москва', $moscow['hub_city'], 'Название хаба должно совпадать');
assertCondition(count($moscow['feeders']) >= 2, 'Для Москвы должен присутствовать fallback для хаба и фидер из БД');

$hasHubItself = false;
foreach ($moscow['feeders'] as $feeder) {
    if ($feeder['feeder_city_id'] === 10) {
        $hasHubItself = true;
        assertSameValue(0, $feeder['offset_days'], 'Fallback для хаба должен иметь offset_days = 0');
    }
}
assertCondition($hasHubItself, 'Fallback-запись для хаба должна быть добавлена автоматически');

$metadataById = logistics_hub_get_metadata_by_city(20);
assertSameValue(10, $metadataById['hub_city_id'], 'Город Тула должен относиться к хабу 10');
assertSameValue(1, $metadataById['offset_days'], 'Для Тулы должен применяться сдвиг в 1 день');
assertCondition(!array_key_exists('hub_id', $metadataById), 'Метаданные маршрута не должны содержать строковый hub_id');

$metadataByName = logistics_hub_get_metadata_by_city('Тула');
$normalizeMeta = static function (array $meta): array {
    if (array_key_exists('requested_city', $meta)) {
        unset($meta['requested_city']);
    }
    return $meta;
};
assertSameValue($normalizeMeta($metadataById), $normalizeMeta($metadataByName), 'По имени города должны возвращаться такие же данные');

$hubMeta = logistics_hub_get_metadata_by_id('city:10');
assertSameValue(10, $hubMeta['hub_city_id'], 'Метаданные по хабу должны возвращать числовой идентификатор');
assertCondition(is_array($hubMeta['feeders']), 'Метаданные по хабу должны содержать список фидеров');
assertCondition(!array_key_exists('hub_id', $hubMeta), 'Метаданные по хабу не должны содержать строковый hub_id');

$spb = $config[30];
$spbHasFallback = false;
foreach ($spb['feeders'] as $feeder) {
    if ($feeder['feeder_city_id'] === 30) {
        $spbHasFallback = true;
        assertSameValue(0, $feeder['offset_days'], 'Fallback для Санкт-Петербурга должен иметь offset_days = 0');
    }
}
assertCondition($spbHasFallback, 'Для Санкт-Петербурга должен быть добавлен fallback-фидер хаба');

logistics_hub_reset_cache();
logistics_hub_set_test_sources([]);
logistics_hub_prime_cache();

$fallbackConfig = logistics_hub_get_config();
assertCondition(!empty($fallbackConfig), 'Файл конфигурации должен использоваться как запасной источник');
$firstHub = reset($fallbackConfig);
assertCondition(is_array($firstHub) && isset($firstHub['hub_city']), 'Fallback-хаб должен содержать название города');

echo "RouteHubServiceTest passed.\n";

