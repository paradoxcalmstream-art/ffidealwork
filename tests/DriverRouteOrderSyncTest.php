<?php

declare(strict_types=1);

require_once __DIR__ . '/../driver/route_assignment.php';

/**
 * @param mixed $expected
 * @param mixed $actual
 * @throws RuntimeException
 */
function driver_route_order_sync_assert_same($expected, $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new RuntimeException($prefix . 'Expected ' . var_export($expected, true) . ' got ' . var_export($actual, true));
    }
}

class DriverRouteOrderSyncTestMysqli extends mysqli
{
    /** @var array<int,array{id:int,route_id:int|null}> */
    public array $schedules;
    /** @var array<int,array{id:int,schedule_id:int,route_id:int|null}> */
    public array $orders;

    /**
     * @param array<int,array{id:int,route_id:int|null}> $schedules
     * @param array<int,array{id:int,schedule_id:int,route_id:int|null}> $orders
     */
    public function __construct(array $schedules, array $orders)
    {
        $this->schedules = [];
        foreach ($schedules as $schedule) {
            $id = (int)($schedule['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $routeId = array_key_exists('route_id', $schedule) && $schedule['route_id'] !== null
                ? (int)$schedule['route_id']
                : null;
            $this->schedules[$id] = [
                'id' => $id,
                'route_id' => $routeId,
            ];
        }

        $this->orders = [];
        foreach ($orders as $order) {
            $this->orders[] = [
                'id' => (int)($order['id'] ?? 0),
                'schedule_id' => (int)($order['schedule_id'] ?? 0),
                'route_id' => array_key_exists('route_id', $order) && $order['route_id'] !== null
                    ? (int)$order['route_id']
                    : null,
            ];
        }
    }

    public function prepare(string $query): mysqli_stmt
    {
        return new DriverRouteOrderSyncTestStmt($this, $query);
    }
}

class DriverRouteOrderSyncTestStmt extends mysqli_stmt
{
    private DriverRouteOrderSyncTestMysqli $conn;
    private string $query;
    /** @var array<int,mixed> */
    private array $params = [];
    /** @var array<int,array<string,mixed>> */
    private array $resultRows = [];

    public function __construct(DriverRouteOrderSyncTestMysqli $conn, string $query)
    {
        $this->conn = $conn;
        $this->query = $query;
    }

    public function bind_param(string $types, &...$vars): bool
    {
        $this->params = [];
        foreach ($vars as &$value) {
            $this->params[] = &$value;
        }
        return true;
    }

    public function execute(?array $params = null): bool
    {
        if (stripos($this->query, 'SELECT id, route_id FROM schedules WHERE id IN') !== false) {
            $ids = array_map('intval', $this->params);
            $rows = [];
            foreach ($ids as $id) {
                if (isset($this->conn->schedules[$id])) {
                    $rows[] = [
                        'id' => $id,
                        'route_id' => $this->conn->schedules[$id]['route_id'],
                    ];
                }
            }
            $this->resultRows = $rows;
            return true;
        }

        if (stripos($this->query, 'UPDATE orders SET route_id = NULL') !== false) {
            $scheduleIds = array_map('intval', $this->params);
            foreach ($this->conn->orders as &$order) {
                if (in_array($order['schedule_id'], $scheduleIds, true)) {
                    $order['route_id'] = null;
                }
            }
            unset($order);
            return true;
        }

        if (stripos($this->query, 'UPDATE orders SET route_id = ?') !== false) {
            $routeId = isset($this->params[0]) ? (int)$this->params[0] : 0;
            $scheduleIds = array_map('intval', array_slice($this->params, 1));
            foreach ($this->conn->orders as &$order) {
                if (in_array($order['schedule_id'], $scheduleIds, true)) {
                    $order['route_id'] = $routeId;
                }
            }
            unset($order);
            return true;
        }

        return true;
    }

    public function get_result(): mysqli_result|false
    {
        return new DriverRouteOrderSyncTestResult($this->resultRows);
    }

    public function close(): true
    {
        return true;
    }
}

class DriverRouteOrderSyncTestResult extends mysqli_result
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

$schedules = [
    ['id' => 1, 'route_id' => 100],
    ['id' => 2, 'route_id' => null],
    ['id' => 3, 'route_id' => 200],
];

$orders = [
    ['id' => 11, 'schedule_id' => 1, 'route_id' => null],
    ['id' => 12, 'schedule_id' => 1, 'route_id' => 999],
    ['id' => 21, 'schedule_id' => 2, 'route_id' => 555],
    ['id' => 31, 'schedule_id' => 3, 'route_id' => 150],
];

$conn = new DriverRouteOrderSyncTestMysqli($schedules, $orders);

driver_route_assignment_sync_order_routes($conn, [1, 2, 3, 999]);

foreach ($conn->orders as $order) {
    $scheduleId = $order['schedule_id'];
    $expectedRoute = $conn->schedules[$scheduleId]['route_id'] ?? null;
    driver_route_order_sync_assert_same(
        $expectedRoute,
        $order['route_id'],
        'route_id заказа #' . $order['id'] . ' должен совпадать с расписанием #' . $scheduleId
    );
}

echo "DriverRouteOrderSyncTest passed.\n";
