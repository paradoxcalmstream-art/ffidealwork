<?php

declare(strict_types=1);

require_once __DIR__ . '/ApiTestHelpers.php';

if (!function_exists('driver_route_assignment_group_pending')) {
    function driver_route_assignment_group_pending(mysqli $conn): array
    {
        return [
            'success' => true,
            'processed_schedules' => 0,
            'processed_groups' => 0,
            'routes' => [],
            'skipped' => [],
        ];
    }
}

if (!function_exists('driver_routes_column_exists')) {
    function driver_routes_column_exists(mysqli $conn, string $table, string $column): bool
    {
        return false;
    }
}

class DriverRoutesEndpointTestMysqli extends mysqli
{
    /** @var array<int,array<string,mixed>> */
    public array $routes;
    /** @var array<int,array<int,array<string,mixed>>> */
    public array $segments;
    /** @var array<int,array<string,mixed>> */
    public array $schedules;
    /** @var array<int,array<int,array<string,mixed>>> */
    public array $pallets;
    /** @var array<int,float> */
    public array $palletSettings;

    /**
     * @param array<int,array<string,mixed>> $routes
     * @param array<int,array<string,mixed>> $segments
     * @param array<int,array<string,mixed>> $schedules
     * @param array<int,array<string,mixed>> $pallets
     * @param array<int,mixed> $palletSettings
     */
    public function __construct(
        array $routes,
        array $segments,
        array $schedules,
        array $pallets = [],
        array $palletSettings = []
    ) {
        $this->routes = [];
        foreach ($routes as $route) {
            $id = (int)($route['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $this->routes[$id] = [
                'id' => $id,
                'hub_id' => $route['hub_id'] ?? null,
                'departure_date' => $route['departure_date'] ?? null,
                'status' => $route['status'] ?? null,
                'warehouse_label' => $route['warehouse_label'] ?? null,
                'driver_id' => $route['driver_id'] ?? null,
            ];
        }

        $this->segments = [];
        foreach ($segments as $segment) {
            $routeId = (int)($segment['route_id'] ?? 0);
            $scheduleId = (int)($segment['schedule_id'] ?? 0);
            if ($routeId <= 0 || $scheduleId <= 0) {
                continue;
            }
            if (!isset($this->segments[$routeId])) {
                $this->segments[$routeId] = [];
            }
            $this->segments[$routeId][$scheduleId] = [
                'route_id' => $routeId,
                'schedule_id' => $scheduleId,
                'offset_days' => $segment['offset_days'] ?? 0,
                'planned_date' => $segment['planned_date'] ?? null,
                'position' => $segment['position'] ?? null,
                'status' => $segment['status'] ?? null,
            ];
        }

        $this->schedules = [];
        foreach ($schedules as $schedule) {
            $id = (int)($schedule['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $this->schedules[$id] = $schedule;
        }

        $this->pallets = [];
        foreach ($pallets as $entry) {
            $scheduleId = (int)($entry['schedule_id'] ?? 0);
            if ($scheduleId <= 0) {
                continue;
            }
            if (!isset($this->pallets[$scheduleId])) {
                $this->pallets[$scheduleId] = [];
            }
            $this->pallets[$scheduleId][] = $entry;
        }

        $this->palletSettings = [];
        foreach ($palletSettings as $scheduleId => $value) {
            $scheduleKey = (int)$scheduleId;
            if ($scheduleKey <= 0) {
                continue;
            }
            if ($value === null) {
                continue;
            }
            $this->palletSettings[$scheduleKey] = (float)$value;
        }
    }

    public function prepare(string $query): mysqli_stmt
    {
        return new DriverRoutesEndpointTestStmt($this, $query);
    }

    public function set_charset(string $charset): bool
    {
        return true;
    }
}

class DriverRoutesEndpointTestStmt extends mysqli_stmt
{
    private DriverRoutesEndpointTestMysqli $conn;
    private string $query;
    /** @var array<int,mixed> */
    private array $params = [];
    /** @var array<int,array<string,mixed>> */
    private array $resultRows = [];
    private int $storedRowCount = 0;

    public function __construct(DriverRoutesEndpointTestMysqli $conn, string $query)
    {
        $this->conn = $conn;
        $this->query = $query;
    }

    public function bind_param(string $types, &...$vars): bool
    {
        $this->params = [];
        foreach ($vars as &$value) {
            $this->params[] = $value;
        }
        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->resultRows = [];
        $this->storedRowCount = 0;

        $query = $this->query;
        if (stripos($query, 'SELECT r.id FROM routes r') !== false) {
            $limit = null;
            if (!empty($this->params)) {
                $limit = (int)end($this->params);
            }
            $routes = array_values($this->conn->routes);
            usort($routes, static function (array $left, array $right): int {
                $leftDate = (string)($left['departure_date'] ?? '');
                $rightDate = (string)($right['departure_date'] ?? '');
                if ($leftDate === $rightDate) {
                    return ($right['id'] ?? 0) <=> ($left['id'] ?? 0);
                }
                return strcmp($rightDate, $leftDate);
            });
            if ($limit === null || $limit <= 0) {
                $limit = count($routes);
            }
            $routes = array_slice($routes, 0, $limit);
            foreach ($routes as $route) {
                $this->resultRows[] = ['id' => $route['id']];
            }
        } elseif (stripos($query, 'FROM routes r WHERE r.id IN') !== false) {
            $ids = array_map('intval', $this->params);
            foreach ($ids as $id) {
                if (!isset($this->conn->routes[$id])) {
                    continue;
                }
                $route = $this->conn->routes[$id];
                $segments = $this->conn->segments[$id] ?? [];
                $this->resultRows[] = [
                    'id' => $route['id'],
                    'hub_id' => $route['hub_id'],
                    'departure_date' => $route['departure_date'],
                    'status' => $route['status'],
                    'warehouse_label' => $route['warehouse_label'],
                    'total_schedules' => count($segments),
                    'driver_id' => $route['driver_id'],
                ];
            }
        } elseif (stripos($query, 'FROM route_segments seg') !== false) {
            $ids = array_map('intval', $this->params);
            foreach ($ids as $routeId) {
                if (!isset($this->conn->segments[$routeId])) {
                    continue;
                }
                foreach ($this->conn->segments[$routeId] as $segment) {
                    $scheduleId = (int)$segment['schedule_id'];
                    $schedule = $this->conn->schedules[$scheduleId] ?? [];
                    $this->resultRows[] = [
                        'route_id' => $routeId,
                        'schedule_id' => $scheduleId,
                        'offset_days' => $segment['offset_days'],
                        'planned_date' => $segment['planned_date'],
                        'position' => $segment['position'],
                        'segment_status' => $segment['status'],
                        'city' => $schedule['city'] ?? null,
                        'warehouses' => $schedule['warehouses'] ?? null,
                        'schedule_status' => $schedule['status'] ?? null,
                        'driver_name' => $schedule['driver_name'] ?? null,
                        'driver_phone' => $schedule['driver_phone'] ?? null,
                        'car_number' => $schedule['car_number'] ?? null,
                        'car_brand' => $schedule['car_brand'] ?? null,
                        'accept_date' => $schedule['accept_date'] ?? null,
                        'delivery_date' => $schedule['delivery_date'] ?? null,
                        'driver_message_at' => $schedule['driver_message_at'] ?? null,
                        'unloading_gate' => $schedule['unloading_gate'] ?? null,
                        'driver_comment' => $schedule['driver_comment'] ?? null,
                    ];
                }
            }
        } elseif (stripos($query, 'FROM driver_route_pallets') !== false) {
            $ids = array_map('intval', $this->params);
            foreach ($ids as $scheduleId) {
                if (empty($this->conn->pallets[$scheduleId])) {
                    continue;
                }
                foreach ($this->conn->pallets[$scheduleId] as $entry) {
                    $this->resultRows[] = [
                        'schedule_id' => $scheduleId,
                        'warehouse' => $entry['warehouse'] ?? null,
                        'pallets' => $entry['pallets'] ?? null,
                        'updated_at' => $entry['updated_at'] ?? null,
                        'updated_by' => $entry['updated_by'] ?? null,
                    ];
                }
            }
        } elseif (stripos($query, 'FROM driver_route_pallet_settings') !== false) {
            $ids = array_map('intval', $this->params);
            foreach ($ids as $scheduleId) {
                if (!array_key_exists($scheduleId, $this->conn->palletSettings)) {
                    continue;
                }
                $this->resultRows[] = [
                    'schedule_id' => $scheduleId,
                    'boxes_per_pallet' => $this->conn->palletSettings[$scheduleId],
                ];
            }
        } elseif (stripos($query, 'FROM information_schema.COLUMNS') !== false) {
            $this->resultRows = [];
        }

        $this->storedRowCount = count($this->resultRows);
        return true;
    }

    public function get_result(): mysqli_result|false
    {
        return new DriverRoutesEndpointTestResult($this->resultRows);
    }

    public function store_result(): bool
    {
        $this->storedRowCount = count($this->resultRows);
        return true;
    }

    public function __get(string $name)
    {
        if ($name === 'num_rows') {
            return $this->storedRowCount;
        }

        trigger_error('Undefined property: ' . static::class . '::$' . $name, E_USER_NOTICE);
        return null;
    }

    public function close(): true
    {
        return true;
    }
}

class DriverRoutesEndpointTestResult extends mysqli_result
{
    /** @var array<int,array<string,mixed>> */
    private array $rows;
    private int $index = 0;

    /**
     * @param array<int,array<string,mixed>> $rows
     */
    public function __construct(array $rows)
    {
        $this->rows = array_values($rows);
    }

    public function fetch_assoc(): ?array
    {
        if ($this->index >= count($this->rows)) {
            return null;
        }
        return $this->rows[$this->index++];
    }

    public function free(): void
    {
        $this->rows = [];
    }
}

api_test_reset_environment();
api_test_authenticate_admin();

$routes = [
    [
        'id' => 101,
        'hub_id' => null,
        'departure_date' => '2024-06-01',
        'status' => 'ready',
        'warehouse_label' => 'Склад 1',
        'driver_id' => 55,
    ],
];

$segments = [
    [
        'route_id' => 101,
        'schedule_id' => 201,
        'offset_days' => 0,
        'planned_date' => '2024-06-01 08:00:00',
        'position' => 1,
        'status' => 'assigned',
    ],
    [
        'route_id' => 101,
        'schedule_id' => 202,
        'offset_days' => 1,
        'planned_date' => '2024-06-02 09:30:00',
        'position' => 2,
        'status' => 'assigned',
    ],
];

$schedules = [
    201 => [
        'id' => 201,
        'city' => 'Москва',
        'warehouses' => json_encode([['name' => 'Склад 1']]),
        'status' => 'new',
        'driver_name' => 'Иван',
        'driver_phone' => '+70000000001',
        'car_number' => 'А123БВ77',
        'car_brand' => 'ГАЗель',
        'accept_date' => '2024-05-31 12:00:00',
        'delivery_date' => '2024-06-02 18:00:00',
        'driver_message_at' => '2024-05-31 09:00:00',
        'unloading_gate' => '5',
        'driver_comment' => 'Комментарий 1',
    ],
    202 => [
        'id' => 202,
        'city' => 'Тула',
        'warehouses' => json_encode([['name' => 'Склад 2']]),
        'status' => 'in_progress',
        'driver_name' => 'Иван',
        'driver_phone' => '+70000000001',
        'car_number' => 'А123БВ77',
        'car_brand' => 'ГАЗель',
        'accept_date' => '2024-06-01 07:00:00',
        'delivery_date' => '2024-06-03 16:00:00',
        'driver_message_at' => '2024-06-01 06:30:00',
        'unloading_gate' => '6',
        'driver_comment' => 'Комментарий 2',
    ],
];

$pallets = [
    ['schedule_id' => 201, 'warehouse' => 'Склад 1', 'pallets' => 3, 'updated_at' => '2024-05-31 10:00:00', 'updated_by' => 1],
    ['schedule_id' => 202, 'warehouse' => 'Склад 2', 'pallets' => 5, 'updated_at' => '2024-06-01 11:00:00', 'updated_by' => 2],
];

$palletSettings = [
    201 => 12.5,
    202 => 10.0,
];

$GLOBALS['ff_test_db_connection'] = new DriverRoutesEndpointTestMysqli(
    $routes,
    $segments,
    $schedules,
    $pallets,
    $palletSettings
);

$_SERVER['REQUEST_METHOD'] = 'GET';

ob_start();
require __DIR__ . '/../api/driver_routes.php';
$output = (string)ob_get_clean();

$decoded = json_decode($output, true);
if (!is_array($decoded)) {
    throw new RuntimeException('Ответ не является валидным JSON: ' . $output);
}

api_test_assert_same(200, http_response_code(), 'Должен вернуться код 200');
api_test_assert_array_has_key('success', $decoded, 'Ответ должен содержать ключ success');
api_test_assert_same(true, $decoded['success'], 'Ответ должен сигнализировать об успехе');
api_test_assert_array_has_key('routes', $decoded, 'Ответ должен содержать маршруты');

$routesData = $decoded['routes'];
if (!is_array($routesData) || empty($routesData)) {
    throw new RuntimeException('Список маршрутов должен быть непустым');
}

$route = $routesData[0];
api_test_assert_same(101, $route['id'] ?? null, 'Идентификатор маршрута должен совпадать');
api_test_assert_same(2, $route['total_schedules'] ?? null, 'Количество рейсов должно вычисляться из сегментов');
api_test_assert_same(2, $route['meta']['total_schedules'] ?? null, 'Метаданные должны содержать вычисленное количество рейсов');
api_test_assert_same([201, 202], $route['schedule_ids'] ?? [], 'Должны вернуться оба расписания сегментов');

echo "DriverRoutesEndpointWithoutTotalSchedulesTest passed.\n";
