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
logistics_hub_set_test_sources([
    [
        'hub_city_id' => 77,
        'hub_city_name' => 'Тестовый хаб',
        'feeder_city_id' => 77,
        'feeder_city_name' => 'Тестовый хаб',
        'offset_days' => 5,
    ],
]);

logistics_hub_prime_cache();

$config = logistics_hub_get_config();
assertCondition(isset($config[77]), 'Хаб должен присутствовать в конфигурации');

$hub = $config[77];
assertSameValue('Тестовый хаб', $hub['hub_city'], 'Название хаба должно совпадать');

assertCondition(count($hub['feeders']) >= 1, 'Должен быть хотя бы один фидер');

$selfFeeders = array_filter(
    $hub['feeders'],
    static fn (array $feeder): bool => isset($feeder['feeder_city_id']) && $feeder['feeder_city_id'] === 77
);

assertSameValue(1, count($selfFeeders), 'Fallback для хаба должен быть добавлен автоматически');

$fallback = array_values($selfFeeders)[0];
assertSameValue(0, $fallback['offset_days'], 'Fallback для хаба должен иметь offset_days = 0');

$metadata = logistics_hub_get_metadata_by_city(77);
assertSameValue(77, $metadata['hub_city_id'], 'Метаданные по городу должны возвращать идентификатор хаба');
assertSameValue(0, $metadata['offset_days'], 'Метаданные по городу должны содержать нулевой offset');
assertCondition(($metadata['is_hub_city'] ?? false) === true, 'Метаданные должны отмечать город как хаб');

logistics_hub_reset_cache();
logistics_hub_set_test_sources();

echo "RouteHubServiceSelfRelationFilterTest passed.\n";

