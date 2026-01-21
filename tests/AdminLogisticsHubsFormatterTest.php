<?php

declare(strict_types=1);

require_once __DIR__ . '/../admin/logistics_hub_admin.php';

function assertSameValue($expected, $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new RuntimeException($prefix . 'Expected ' . var_export($expected, true) . ' got ' . var_export($actual, true));
    }
}

function assertThrows(callable $fn, string $message = ''): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        return;
    }
    throw new RuntimeException($message !== '' ? $message : 'Ожидалось исключение, но его не произошло.');
}

$rows = [
    [
        'hub_city_id' => 10,
        'hub_city_name' => 'Москва',
        'feeder_city_id' => 20,
        'feeder_city_name' => 'Тверь',
        'offset_days' => '1',
    ],
    [
        'hub_city_id' => 30,
        'hub_city_name' => 'Санкт-Петербург',
        'feeder_city_id' => 40,
        'feeder_city_name' => 'СПб',
        'offset_days' => '-1',
    ],
];

$result = admin_logistics_hub_build_response($rows);
assertSameValue(2, count($result), 'Должно быть два хаба в ответе');

$moscow = $result[0];
assertSameValue(10, $moscow['hub_city_id'], 'Первый хаб должен иметь hub_city_id=10');
assertSameValue('Москва', $moscow['hub_city_name'], 'Название хаба должно быть Москва');
assertSameValue(1, count($moscow['feeders']), 'Для Москвы должен остаться только внешний фидер');
assertSameValue(20, $moscow['feeders'][0]['feeder_city_id'], 'Фидер должен соответствовать городу Тверь');
assertSameValue(1, $moscow['feeders'][0]['offset_days'], 'Смещение фидера должно быть 1');

$spb = $result[1];
assertSameValue(30, $spb['hub_city_id'], 'Второй хаб должен иметь hub_city_id=30');
assertSameValue('Санкт-Петербург', $spb['hub_city_name'], 'Название второго хаба должно быть Санкт-Петербург');
assertSameValue(1, count($spb['feeders']), 'Для Санкт-Петербурга должен быть один фидер');
assertSameValue(-1, $spb['feeders'][0]['offset_days'], 'Смещение для СПб должно быть -1');

admin_logistics_hub_validate_offset(0);
admin_logistics_hub_validate_offset(ADMIN_HUB_OFFSET_MIN);
admin_logistics_hub_validate_offset(ADMIN_HUB_OFFSET_MAX);

assertThrows(function () {
    admin_logistics_hub_validate_offset(ADMIN_HUB_OFFSET_MAX + 1);
}, 'Ожидалась ошибка при превышении максимального смещения');

assertThrows(function () {
    admin_logistics_hub_validate_offset(ADMIN_HUB_OFFSET_MIN - 1);
}, 'Ожидалась ошибка при смещении ниже минимума');

assertSameValue(true, admin_logistics_hub_value_to_bool('true'), 'Строка true должна приводиться к true');
assertSameValue(false, admin_logistics_hub_value_to_bool('0'), 'Строка 0 должна приводиться к false');
assertSameValue(false, admin_logistics_hub_value_to_bool(null), 'Null должен приводиться к false');

echo "AdminLogisticsHubsFormatterTest passed.\n";

