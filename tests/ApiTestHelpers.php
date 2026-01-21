<?php

declare(strict_types=1);

/**
 * @param mixed $expected
 * @param mixed $actual
 * @throws RuntimeException
 */
function api_test_assert_same($expected, $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new RuntimeException($prefix . 'Expected ' . var_export($expected, true) . ' got ' . var_export($actual, true));
    }
}

/**
 * @throws RuntimeException
 */
function api_test_assert_array_has_key(string $key, array $array, string $message = ''): void
{
    if (!array_key_exists($key, $array)) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new RuntimeException($prefix . 'Ключ ' . $key . ' не найден в массиве');
    }
}

function api_test_reset_environment(): void
{
    $_GET = [];
    $_POST = [];
    $_SERVER = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        session_unset();
        session_write_close();
    }
    unset($GLOBALS['ff_test_db_connection']);
    http_response_code(200);
}

function api_test_authenticate_admin(): void
{
    require_once __DIR__ . '/../session_init.php';
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_id('api-test-' . bin2hex(random_bytes(4)));
        session_start();
    }
    $_SESSION['user_id'] = 1;
    $_SESSION['role'] = 'admin';
}

class ApiTestMysqli extends mysqli
{
    /** @var array<int,array{id:int,name:string}> */
    private array $cities;

    public int $errno = 0;
    public string $error = '';

    /**
     * @param array<int,array{id:int,name:string}> $cities
     */
    public function __construct(array $cities = [])
    {
        $this->cities = [];
        foreach ($cities as $city) {
            if (!isset($city['id'])) {
                continue;
            }
            $this->cities[(int)$city['id']] = [
                'id' => (int)$city['id'],
                'name' => isset($city['name']) ? (string)$city['name'] : '',
            ];
        }
    }

    public function prepare(string $query): mysqli_stmt
    {
        return new ApiTestMysqliStmt($this, $query);
    }

    public function begin_transaction(int $flags = 0, ?string $name = null): bool
    {
        return true;
    }

    public function commit(int $flags = 0, ?string $name = null): bool
    {
        return true;
    }

    public function rollback(int $flags = 0, ?string $name = null): bool
    {
        return true;
    }

    public function getCityRow(int $id): ?array
    {
        return $this->cities[$id] ?? null;
    }
}

class ApiTestMysqliStmt extends mysqli_stmt
{
    private ApiTestMysqli $conn;
    private string $query;
    /** @var array<int,mixed> */
    private array $params = [];
    /** @var array<int,array<string,mixed>> */
    private array $resultRows = [];
    public string $error = '';

    public function __construct(ApiTestMysqli $conn, string $query)
    {
        $this->conn = $conn;
        $this->query = $query;
    }

    public function bind_param(string $types, &...$vars): bool
    {
        $this->params = [];
        foreach ($vars as $value) {
            $this->params[] = $value;
        }
        return true;
    }

    public function execute(?array $params = null): bool
    {
        if (stripos($this->query, 'SELECT id, name FROM cities WHERE id = ?') !== false) {
            $id = isset($this->params[0]) ? (int)$this->params[0] : 0;
            $row = $this->conn->getCityRow($id);
            $this->resultRows = $row !== null ? [$row] : [];
        }
        return true;
    }

    public function get_result(): mysqli_result|false
    {
        if ($this->resultRows !== []) {
            return new ApiTestMysqliResult($this->resultRows);
        }
        if (stripos($this->query, 'SELECT id, name FROM cities WHERE id = ?') !== false) {
            return new ApiTestMysqliResult([]);
        }
        return false;
    }

    public function close(): true
    {
        return true;
    }
}

class ApiTestMysqliResult extends mysqli_result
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
