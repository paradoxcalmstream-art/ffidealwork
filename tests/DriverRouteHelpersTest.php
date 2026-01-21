<?php

declare(strict_types=1);

require_once __DIR__ . '/../driver/driver_route_helpers.php';

date_default_timezone_set('UTC');

/**
 * @param mixed $expected
 * @param mixed $actual
 * @throws RuntimeException
 */
function assertSameValue($expected, $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new RuntimeException($prefix . 'Expected ' . var_export($expected, true) . ' got ' . var_export($actual, true));
    }
}

$now = strtotime('2024-06-01 10:00:00');

$routes = [
    [
        'schedule_id' => 1,
        'departure_date' => '2024-05-20',
        'delivery_date' => '2024-05-21',
        'accept_date' => '2024-05-18',
    ],
    [
        'schedule_id' => 2,
        'departure_date' => '2024-06-02',
        'delivery_date' => '2024-06-03',
        'accept_date' => '2024-05-30',
    ],
    [
        'schedule_id' => 3,
        'departure_date' => '2024-06-05',
        'delivery_date' => '2024-06-06',
        'accept_date' => '2024-05-31',
    ],
];

$result = driver_filter_current_routes($routes, 1, $now);
assertSameValue(1, count($result), 'Должен остаться только один маршрут');
assertSameValue(3, $result[0]['schedule_id'], 'Должен остаться маршрут с самой поздней датой выезда');

$routesWithNulls = [
    [
        'schedule_id' => 4,
        'departure_date' => '2024-06-10',
        'delivery_date' => '2024-06-11',
        'accept_date' => '2024-06-08',
    ],
    [
        'schedule_id' => 5,
        'departure_date' => '2024-06-15',
        'delivery_date' => null,
        'accept_date' => '2024-06-14',
    ],
    [
        'schedule_id' => 6,
        'departure_date' => null,
        'delivery_date' => '2024-06-20',
        'accept_date' => '2024-06-19',
    ],
];

$resultWithLimit = driver_filter_current_routes($routesWithNulls, 2, $now);
assertSameValue([5, 4], array_column($resultWithLimit, 'schedule_id'), 'Маршруты должны быть отсортированы по дате выезда по убыванию');

$pastRoutes = [
    [
        'schedule_id' => 7,
        'departure_date' => '2024-05-10',
        'delivery_date' => '2024-05-11',
        'accept_date' => '2024-05-09',
    ],
];

assertSameValue([], driver_filter_current_routes($pastRoutes, 1, $now), 'Прошедшие маршруты должны исключаться');

echo "DriverRouteHelpersTest passed.\n";
