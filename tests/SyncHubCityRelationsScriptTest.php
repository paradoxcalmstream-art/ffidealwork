<?php

declare(strict_types=1);

/**
 * Тестовый драйвер базы данных для sync_hub_city_relations.php.
 */
class SyncHubCityRelationsTestMysqli extends mysqli
{
    /** @var array<string,int> */
    private array $cityIdsByName;
    /** @var array<int,array{hub_city_id:int,feeder_city_id:int,offset_days:int}> */
    private array $relations;
    private int $lastAffectedRows = 0;

    /**
     * @param array<int,array<int,string>> $cities
     * @param array<int,array{hub_city_id:int,feeder_city_id:int,offset_days:int}> $initialRelations
     */
    public function __construct(array $cities, array $initialRelations = [])
    {
        $this->cityIdsByName = [];
        foreach ($cities as $id => $names) {
            if (!is_array($names)) {
                $names = [$names];
            }
            foreach ($names as $name) {
                $normalized = mb_strtolower(trim((string)$name));
                if ($normalized === '') {
                    continue;
                }
                $this->cityIdsByName[$normalized] = (int)$id;
            }
        }

        $this->relations = [];
        foreach ($initialRelations as $relation) {
            $this->relations[] = [
                'hub_city_id' => (int)$relation['hub_city_id'],
                'feeder_city_id' => (int)$relation['feeder_city_id'],
                'offset_days' => (int)$relation['offset_days'],
            ];
        }
    }

    private function setAffectedRows(int $value): void
    {
        $this->lastAffectedRows = $value;
    }

    public function getLastAffectedRowsForTest(): int
    {
        return $this->lastAffectedRows;
    }

    public function set_charset(string $charset): bool
    {
        return true;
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

    public function query(string $query, int $resultmode = MYSQLI_STORE_RESULT): mysqli_result|bool
    {
        if (stripos($query, 'DELETE FROM hub_city_relations WHERE hub_city_id = feeder_city_id') !== false) {
            $this->deleteSelfRelations();
            return true;
        }

        throw new RuntimeException('Неожиданный запрос: ' . $query);
    }

    public function prepare(string $query): mysqli_stmt
    {
        return new SyncHubCityRelationsTestStmt($this, $query);
    }

    public function findCityIdByName(string $name): ?int
    {
        $normalized = mb_strtolower(trim($name));
        if ($normalized === '') {
            return null;
        }
        return $this->cityIdsByName[$normalized] ?? null;
    }

    public function deleteRelationsForHub(int $hubId): void
    {
        $before = count($this->relations);
        $this->relations = array_values(array_filter(
            $this->relations,
            static fn (array $relation): bool => $relation['hub_city_id'] !== $hubId
        ));
        $this->setAffectedRows($before - count($this->relations));
    }

    public function upsertRelation(int $hubId, int $feederId, int $offsetDays): void
    {
        foreach ($this->relations as &$relation) {
            if ($relation['hub_city_id'] === $hubId && $relation['feeder_city_id'] === $feederId) {
                $relation['offset_days'] = $offsetDays;
                $this->setAffectedRows(2);
                return;
            }
        }
        unset($relation);

        $this->relations[] = [
            'hub_city_id' => $hubId,
            'feeder_city_id' => $feederId,
            'offset_days' => $offsetDays,
        ];
        $this->setAffectedRows(1);
    }

    public function deleteSelfRelations(): void
    {
        $before = count($this->relations);
        $this->relations = array_values(array_filter(
            $this->relations,
            static fn (array $relation): bool => $relation['hub_city_id'] !== $relation['feeder_city_id']
        ));
        $this->setAffectedRows($before - count($this->relations));
    }

    /**
     * @return array<int,array{hub_city_id:int,feeder_city_id:int,offset_days:int}>
     */
    public function getRelations(): array
    {
        return $this->relations;
    }
}

class SyncHubCityRelationsTestStmt extends mysqli_stmt
{
    private SyncHubCityRelationsTestMysqli $conn;
    private string $query;
    /** @var array<int,mixed> */
    private array $params = [];
    /** @var array<int,mixed> */
    private array $resultBindings = [];
    private ?int $selectResultId = null;
    private bool $selectFetched = false;

    public string $error = '';

    public function __construct(SyncHubCityRelationsTestMysqli $conn, string $query)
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

    public function bind_result(&...$vars): bool
    {
        $this->resultBindings = [];
        foreach ($vars as &$var) {
            $this->resultBindings[] =& $var;
        }
        unset($var);
        return true;
    }

    public function execute(?array $params = null): bool
    {
        if ($params !== null) {
            $this->params = $params;
        }

        if (stripos($this->query, 'SELECT id FROM cities WHERE name = ?') !== false) {
            $candidate = isset($this->params[0]) ? (string)$this->params[0] : '';
            $this->selectResultId = $this->conn->findCityIdByName($candidate);
            $this->selectFetched = false;
            return true;
        }

        if (stripos($this->query, 'DELETE FROM hub_city_relations WHERE hub_city_id = ?') !== false) {
            $hubId = isset($this->params[0]) ? (int)$this->params[0] : 0;
            $this->conn->deleteRelationsForHub($hubId);
            return true;
        }

        if (stripos($this->query, 'INSERT INTO hub_city_relations') !== false) {
            $hubId = isset($this->params[0]) ? (int)$this->params[0] : 0;
            $feederId = isset($this->params[1]) ? (int)$this->params[1] : 0;
            $offsetDays = isset($this->params[2]) ? (int)$this->params[2] : 0;
            $this->conn->upsertRelation($hubId, $feederId, $offsetDays);
            return true;
        }

        throw new RuntimeException('Неожиданный подготовленный запрос: ' . $this->query);
    }

    public function fetch(): ?bool
    {
        if (stripos($this->query, 'SELECT id FROM cities WHERE name = ?') === false) {
            return null;
        }

        if ($this->selectFetched) {
            return null;
        }

        $this->selectFetched = true;

        if ($this->selectResultId === null) {
            return null;
        }

        if (!empty($this->resultBindings)) {
            $value =& $this->resultBindings[0];
            $value = $this->selectResultId;
        }

        return true;
    }

    public function close(): true
    {
        return true;
    }
}

/**
 * @param array<int,array{hub_city_id:int,feeder_city_id:int,offset_days:int}> $relations
 */
function assert_no_self_relations(array $relations): void
{
    foreach ($relations as $relation) {
        if ($relation['hub_city_id'] === $relation['feeder_city_id']) {
            throw new RuntimeException('Обнаружена само-ссылка в отношениях хаба.');
        }
    }
}

$cityCatalog = [
    10 => ['Москва', 'Moscow'],
    11 => ['Зеленоград'],
    12 => ['Химки'],
    13 => ['Мытищи'],
    14 => ['Подольск'],
    20 => ['Санкт-Петербург', 'Saint Petersburg', 'СПб'],
    21 => ['Колпино'],
    22 => ['Пушкин'],
    23 => ['Гатчина'],
    30 => ['Новосибирск'],
    31 => ['Бердск'],
    32 => ['Обь'],
    33 => ['Искитим'],
    40 => ['Хасавюрт'],
    41 => ['Махачкала'],
    42 => ['Грозный'],
    43 => ['Кизилюрт'],
    44 => ['Кизляр'],
];

$initialRelations = [
    ['hub_city_id' => 10, 'feeder_city_id' => 10, 'offset_days' => 0],
    ['hub_city_id' => 20, 'feeder_city_id' => 20, 'offset_days' => 0],
    ['hub_city_id' => 10, 'feeder_city_id' => 11, 'offset_days' => 0],
];

$GLOBALS['ff_test_db_connection'] = new SyncHubCityRelationsTestMysqli($cityCatalog, $initialRelations);

ob_start();
require __DIR__ . '/../tools/sync_hub_city_relations.php';
ob_end_clean();

$connection = $GLOBALS['ff_test_db_connection'];
assert_no_self_relations($connection->getRelations());

echo "SyncHubCityRelationsScriptTest passed.\n";
