<?php

declare(strict_types=1);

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

/**
 * Простая проверка на непустое значение.
 *
 * @param mixed $value
 * @throws RuntimeException
 */
function assertNotNull($value, string $message = ''): void
{
    if ($value === null) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new RuntimeException($prefix . 'Значение не должно быть null');
    }
}

/**
 * @var array<string,mixed>
 * @phpstan-var array{
 *     cities: array<int,array{id:int,name:string}>,
 *     city_aliases: array<int,array{city_id:int,alias:string}>,
 *     hub_city_relations: array<int,array{hub_city_id:int|null,feeder_city_id:int|null,offset_days:int}>,
 *     routes: array<int,array<int,array<string,mixed>>>,
 *     route_counter: array<int,int>
 * }
 */
$TEST_DB = [
    'cities' => [],
    'city_aliases' => [],
    'hub_city_relations' => [],
    'routes' => [],
    'route_counter' => [],
];

/**
 * @param int $id
 * @param string $name
 * @param array<int,string> $aliases
 */
function test_db_insert_city(int $id, string $name, array $aliases = []): void
{
    global $TEST_DB;

    $TEST_DB['cities'][$id] = [
        'id' => $id,
        'name' => $name,
    ];

    foreach ($aliases as $alias) {
        $normalized = driver_route_assignment_normalize_whitespace((string)$alias);
        if ($normalized === '') {
            continue;
        }

        $TEST_DB['city_aliases'][] = [
            'city_id' => $id,
            'alias' => $normalized,
        ];
    }
}

/**
 * @param array{hub_city_id:int|null,feeder_city_id:int|null,offset_days:int} $relation
 */
function test_db_insert_hub_relation(array $relation): void
{
    global $TEST_DB;

    $TEST_DB['hub_city_relations'][] = $relation;
}

function test_db_reset(): void
{
    global $TEST_DB;

    $TEST_DB = [
        'cities' => [],
        'city_aliases' => [],
        'hub_city_relations' => [],
        'routes' => [],
        'route_counter' => [],
    ];
}

function test_get_conn_key(mysqli $conn): int
{
    return spl_object_id($conn);
}

/**
 * @param string $name
 * @return array{id:int,name:string}|null
 */
function test_db_find_city_by_name(string $name): ?array
{
    global $TEST_DB;

    $normalized = driver_route_assignment_normalize_whitespace($name);

    foreach ($TEST_DB['cities'] as $city) {
        if ($city['name'] === $normalized) {
            return $city;
        }
    }

    foreach ($TEST_DB['city_aliases'] as $aliasRow) {
        if ($aliasRow['alias'] !== $normalized) {
            continue;
        }

        $cityId = $aliasRow['city_id'];
        if (isset($TEST_DB['cities'][$cityId])) {
            return $TEST_DB['cities'][$cityId];
        }
    }

    return null;
}

/**
 * @return array{id:int,name:string}|null
 */
function driver_route_assignment_fetch_city_by_alias(mysqli $conn, string $alias): ?array
{
    global $TEST_DB;

    $normalized = driver_route_assignment_normalize_whitespace($alias);
    if ($normalized === '') {
        return null;
    }

    foreach ($TEST_DB['city_aliases'] as $aliasRow) {
        if ($aliasRow['alias'] !== $normalized) {
            continue;
        }

        $cityId = $aliasRow['city_id'];
        if (isset($TEST_DB['cities'][$cityId])) {
            return $TEST_DB['cities'][$cityId];
        }
    }

    foreach ($TEST_DB['cities'] as $city) {
        if ($city['name'] === $normalized) {
            return $city;
        }
    }

    return null;
}

function driver_route_assignment_fetch_city_record(mysqli $conn, int $city): ?array
{
    global $TEST_DB;

    if ($city <= 0) {
        return null;
    }

    if (isset($TEST_DB['cities'][$city])) {
        return $TEST_DB['cities'][$city];
    }

    return null;
}

function driver_route_assignment_fetch_hub_relation(mysqli $conn, int $cityId): ?array
{
    global $TEST_DB;

    foreach ($TEST_DB['hub_city_relations'] as $relation) {
        if ($relation['feeder_city_id'] === $cityId) {
            $hubId = $relation['hub_city_id'] ?? $cityId;
            return [
                'hub_city_id' => $hubId,
                'offset_days' => $relation['offset_days'],
            ];
        }
    }

    foreach ($TEST_DB['hub_city_relations'] as $relation) {
        if ($relation['hub_city_id'] === $cityId && $relation['feeder_city_id'] === $cityId) {
            return [
                'hub_city_id' => $cityId,
                'offset_days' => $relation['offset_days'],
            ];
        }
    }

    return null;
}

function driver_route_assignment_lookup_route_id(mysqli $conn, string $hubId, string $routeDate, string $signature): ?int
{
    global $TEST_DB;

    $key = test_get_conn_key($conn);
    if (!isset($TEST_DB['routes'][$key])) {
        return null;
    }

    foreach ($TEST_DB['routes'][$key] as $route) {
        if ($route['hub_id'] === $hubId && $route['departure_date'] === $routeDate && $route['warehouse_signature'] === $signature) {
            return $route['id'];
        }
    }

    return null;
}

function driver_route_assignment_create_route(mysqli $conn, string $hubId, string $routeDate, string $signature, ?string $label): ?int
{
    global $TEST_DB;

    $key = test_get_conn_key($conn);
    if (!isset($TEST_DB['route_counter'][$key])) {
        $TEST_DB['route_counter'][$key] = 1;
        $TEST_DB['routes'][$key] = [];
    }

    $id = $TEST_DB['route_counter'][$key]++;
    $TEST_DB['routes'][$key][] = [
        'id' => $id,
        'hub_id' => $hubId,
        'departure_date' => $routeDate,
        'status' => 'planned',
        'warehouse_signature' => $signature,
        'warehouse_label' => $label,
        'total_schedules' => 0,
    ];

    return $id;
}

function driver_route_assignment_update_label(mysqli $conn, int $routeId, ?string $label): void
{
    global $TEST_DB;

    $key = test_get_conn_key($conn);
    if (!isset($TEST_DB['routes'][$key])) {
        return;
    }

    foreach ($TEST_DB['routes'][$key] as &$route) {
        if ($route['id'] === $routeId) {
            $route['warehouse_label'] = $label;
            break;
        }
    }
    unset($route);
}

function driver_route_assignment_increment_total(mysqli $conn, int $routeId): void
{
    global $TEST_DB;

    $key = test_get_conn_key($conn);
    if (!isset($TEST_DB['routes'][$key])) {
        return;
    }

    foreach ($TEST_DB['routes'][$key] as &$route) {
        if ($route['id'] === $routeId) {
            $route['total_schedules']++;
            break;
        }
    }
    unset($route);
}

function test_setup_dagestan_dataset(): void
{
    test_db_reset();

    test_db_insert_city(101, 'Хасавюрт');
    test_db_insert_city(102, 'Махачкала', ['Махачкала (центр)']);
    test_db_insert_city(103, 'Грозный');
    test_db_insert_city(104, 'Кизилюрт', ['Кизил-Юрт']);
    test_db_insert_city(105, 'Кизляр');

    test_db_insert_hub_relation([
        'hub_city_id' => 101,
        'feeder_city_id' => 102,
        'offset_days' => -2,
    ]);
    test_db_insert_hub_relation([
        'hub_city_id' => 101,
        'feeder_city_id' => 103,
        'offset_days' => -2,
    ]);
    test_db_insert_hub_relation([
        'hub_city_id' => 101,
        'feeder_city_id' => 104,
        'offset_days' => 1,
    ]);
    // город 105 намеренно не связан, чтобы проверить fallback
}

require_once __DIR__ . '/../driver/route_assignment.php';

test_setup_dagestan_dataset();

$conn = mysqli_init();
if (!($conn instanceof mysqli)) {
    throw new RuntimeException('Не удалось инициализировать mysqli для тестов');
}

$resolvedByAlias = driver_route_assignment_resolve_city_id($conn, 'Махачкала (центр)');
assertSameValue(102, $resolvedByAlias, 'Alias "Махачкала (центр)" должен находить город 102');

$resolvedByName = driver_route_assignment_resolve_city_id($conn, 'Кизляр');
assertSameValue(105, $resolvedByName, 'Название "Кизляр" должно находить город 105 без JSON-поля');

$warehouses = ['Ногинск', 'Владимир', 'Электросталь', 'Волгоград'];
$cities = [
    ['input' => 101, 'name' => 'Хасавюрт (хаб)', 'accept' => '2024-06-20', 'expectedOffset' => 0, 'expectedHubCityId' => 101, 'expectFallback' => true],
    ['input' => 102, 'name' => 'Махачкала', 'accept' => '2024-06-22', 'expectedOffset' => -2, 'expectedHubCityId' => 101],
    ['input' => 102, 'name' => 'Махачкала (повтор)', 'accept' => '2024-06-22', 'expectedOffset' => -2, 'expectedHubCityId' => 101],
    ['input' => 103, 'name' => 'Грозный', 'accept' => '2024-06-22', 'expectedOffset' => -2, 'expectedHubCityId' => 101],
    ['input' => 104, 'name' => 'Кизилюрт', 'accept' => '2024-06-19', 'expectedOffset' => 1, 'expectedHubCityId' => 101],
    ['input' => 105, 'name' => 'Кизляр', 'accept' => '2024-06-20', 'expectedOffset' => 0, 'expectedHubCityId' => 105, 'expectFallback' => true],
];

$routeIdsByHubAndDate = [];
foreach ($cities as $cityData) {
    $result = driver_route_assignment_calculate($conn, $cityData['input'], $cityData['accept'], $warehouses);
    if ($result === null) {
        throw new RuntimeException('Маршрут не рассчитан для города ' . $cityData['name']);
    }

    assertSameValue('city:' . $cityData['expectedHubCityId'], $result['hub_id'], 'Неверный hub_id для ' . $cityData['name']);
    assertSameValue($cityData['expectedHubCityId'], $result['hub_city_id'], 'Неверный идентификатор хаба для ' . $cityData['name']);
    assertSameValue($cityData['expectedOffset'], $result['offset_days'], 'Неверное смещение для ' . $cityData['name']);

    if (!empty($cityData['expectFallback'])) {
        $relation = driver_route_assignment_fetch_hub_relation($conn, $cityData['input']);
        assertSameValue(null, $relation, 'Для ' . $cityData['name'] . ' не должно быть явной связи хаб-город');
    }

    $accept = DateTimeImmutable::createFromFormat('Y-m-d', $cityData['accept']);
    if (!($accept instanceof DateTimeImmutable)) {
        throw new RuntimeException('Некорректная дата при тестировании города ' . $cityData['name']);
    }

    $expectedRouteDate = $accept->modify(sprintf('%+d day', $cityData['expectedOffset']));
    if (!($expectedRouteDate instanceof DateTimeImmutable)) {
        throw new RuntimeException('Не удалось вычислить ожидаемую дату маршрута для ' . $cityData['name']);
    }

    assertSameValue($expectedRouteDate->format('Y-m-d'), $result['route_date'], 'Неверная дата маршрута для ' . $cityData['name']);

    assertNotNull($result['route_id'], 'Маршрут должен иметь идентификатор для ' . $cityData['name']);

    $hubDateKey = $result['hub_id'] . '::' . $result['route_date'];
    if (!isset($routeIdsByHubAndDate[$hubDateKey])) {
        $routeIdsByHubAndDate[$hubDateKey] = $result['route_id'];
    } else {
        assertSameValue($routeIdsByHubAndDate[$hubDateKey], $result['route_id'], 'Маршрут должен быть единым для ' . $hubDateKey);
    }
}

$dagestanHubRouteKey = 'city:101::2024-06-20';
$kizlyarRouteKey = 'city:105::2024-06-20';
if (isset($routeIdsByHubAndDate[$dagestanHubRouteKey], $routeIdsByHubAndDate[$kizlyarRouteKey])) {
    if ($routeIdsByHubAndDate[$dagestanHubRouteKey] === $routeIdsByHubAndDate[$kizlyarRouteKey]) {
        throw new RuntimeException('Fallback-город не должен делить route_id с хабом');
    }
}

$key = test_get_conn_key($conn);
$createdRoutes = isset($TEST_DB['routes'][$key]) ? $TEST_DB['routes'][$key] : [];

assertSameValue(count($routeIdsByHubAndDate), count($createdRoutes), 'Количество маршрутов должно соответствовать количеству уникальных пар хаб-дата');

foreach ($createdRoutes as $createdRoute) {
    assertSameValue('planned', $createdRoute['status'], 'Статус маршрута должен быть planned');
    assertSameValue('Владимир, Волгоград, Ногинск, Электросталь', $createdRoute['warehouse_label'], 'Лейбл складов должен формироваться автоматически');
}
