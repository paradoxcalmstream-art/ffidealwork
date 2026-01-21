<?php

require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../admin/logistics_hub_admin.php';

header('Content-Type: application/json; charset=utf-8');

requireLogin();
requireRole(['admin']);

/**
 * @param mysqli $conn
 * @param list<int>|null $hubCityIds
 * @return array<int,array{hub_city_id:int,hub_city_name:string|null,feeder_city_id:int,feeder_city_name:string|null,offset_days:int}>
 */
function fetchHubCityRelations(mysqli $conn, ?array $hubCityIds = null): array
{
    $relations = [];

    $query = 'SELECT hcr.hub_city_id, hcr.feeder_city_id, hcr.offset_days, '
        . 'hub.name AS hub_city_name, feeder.name AS feeder_city_name '
        . 'FROM hub_city_relations AS hcr '
        . 'LEFT JOIN cities AS hub ON hub.id = hcr.hub_city_id '
        . 'LEFT JOIN cities AS feeder ON feeder.id = hcr.feeder_city_id';

    $types = '';
    $params = [];

    if ($hubCityIds !== null && $hubCityIds !== []) {
        $placeholders = implode(',', array_fill(0, count($hubCityIds), '?'));
        $query .= ' WHERE hcr.hub_city_id IN (' . $placeholders . ')';
        $types = str_repeat('i', count($hubCityIds));
        $params = $hubCityIds;
    }

    $query .= ' ORDER BY hub_city_name ASC, feeder_city_name ASC';

    if ($types !== '') {
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            throw new RuntimeException('Не удалось подготовить запрос связей: ' . $conn->error);
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = @$conn->query($query);
        if ($result === false) {
            throw new RuntimeException('Не удалось загрузить связи хабов: ' . $conn->error);
        }
    }

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            if (!is_array($row)) {
                continue;
            }
            $hubCityId = isset($row['hub_city_id']) ? (int)$row['hub_city_id'] : 0;
            $feederCityId = isset($row['feeder_city_id']) ? (int)$row['feeder_city_id'] : 0;
            if ($hubCityId <= 0 || $feederCityId <= 0) {
                continue;
            }

            $relations[] = [
                'hub_city_id' => $hubCityId,
                'hub_city_name' => isset($row['hub_city_name']) ? (string)$row['hub_city_name'] : null,
                'feeder_city_id' => $feederCityId,
                'feeder_city_name' => isset($row['feeder_city_name']) ? (string)$row['feeder_city_name'] : null,
                'offset_days' => isset($row['offset_days']) ? (int)$row['offset_days'] : 0,
            ];
        }
        $result->free();
        if (isset($stmt)) {
            $stmt->close();
        }
    }

    return $relations;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    try {
        $cities = [];
        $citiesResult = @$conn->query('SELECT id, name FROM cities ORDER BY name ASC');
        if ($citiesResult instanceof mysqli_result) {
            while ($row = $citiesResult->fetch_assoc()) {
                if (!is_array($row)) {
                    continue;
                }
                $cityId = isset($row['id']) ? (int)$row['id'] : 0;
                if ($cityId <= 0) {
                    continue;
                }
                $cities[] = [
                    'id' => $cityId,
                    'name' => isset($row['name']) ? (string)$row['name'] : '',
                ];
            }
            $citiesResult->free();
        } elseif ($conn->error) {
            throw new RuntimeException('Не удалось загрузить список городов: ' . $conn->error);
        }

        $relations = fetchHubCityRelations($conn);
        $map = [];
        foreach ($relations as $relation) {
            $hubCityId = $relation['hub_city_id'];
            if (!isset($map[$hubCityId])) {
                $map[$hubCityId] = [
                    'hub_city_id' => $hubCityId,
                    'hub_city_name' => $relation['hub_city_name'],
                    'feeders' => [],
                ];
            }
            $map[$hubCityId]['feeders'][] = [
                'feeder_city_id' => $relation['feeder_city_id'],
                'feeder_city_name' => $relation['feeder_city_name'],
                'offset_days' => $relation['offset_days'],
            ];
        }

        echo json_encode([
            'success' => true,
            'data' => [
                'cities' => $cities,
                'relations' => $map,
            ],
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        error_log('hub_city_relations.php GET error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Не удалось загрузить связи хабов.',
        ], JSON_UNESCAPED_UNICODE);
    }
    return;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Метод не поддерживается.',
    ], JSON_UNESCAPED_UNICODE);
    return;
}

$raw = file_get_contents('php://input');
$payload = json_decode((string)$raw, true);
if (!is_array($payload)) {
    $payload = $_POST;
}
if (!is_array($payload)) {
    $payload = [];
}

$hubCityId = isset($payload['hub_city_id']) ? (int)$payload['hub_city_id'] : 0;
$feedersInput = isset($payload['feeders']) && is_array($payload['feeders']) ? $payload['feeders'] : [];

if ($hubCityId <= 0) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Укажите центральный город.',
        'field' => 'hub_city_id',
    ], JSON_UNESCAPED_UNICODE);
    return;
}

try {
    $cityStmt = $conn->prepare('SELECT id, name FROM cities WHERE id = ? LIMIT 1');
    if (!$cityStmt) {
        throw new RuntimeException('Не удалось подготовить запрос города: ' . $conn->error);
    }
    $cityStmt->bind_param('i', $hubCityId);
    $cityStmt->execute();
    $cityResult = $cityStmt->get_result();
    $hubCityRow = $cityResult ? $cityResult->fetch_assoc() : null;
    if ($cityResult instanceof mysqli_result) {
        $cityResult->free();
    }
    $cityStmt->close();

    if (!$hubCityRow) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Центральный город не найден.',
            'field' => 'hub_city_id',
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    $hubCityName = isset($hubCityRow['name']) ? (string)$hubCityRow['name'] : '';

    $normalized = [];
    foreach ($feedersInput as $item) {
        if (!is_array($item)) {
            continue;
        }
        $feederId = isset($item['feeder_city_id']) ? (int)$item['feeder_city_id'] : 0;
        if ($feederId <= 0) {
            continue;
        }
        $offsetDays = isset($item['offset_days']) ? (int)$item['offset_days'] : 0;

        try {
            admin_logistics_hub_assert_not_self_feeder($hubCityId, $feederId);
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => $exception->getMessage(),
                'field' => 'feeders',
                'errors' => [
                    'feeders' => $exception->getMessage(),
                ],
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            admin_logistics_hub_validate_offset($offsetDays);
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => $exception->getMessage(),
                'field' => 'offset_days',
            ], JSON_UNESCAPED_UNICODE);
            return;
        }
        $normalized[$feederId] = [
            'feeder_city_id' => $feederId,
            'offset_days' => $offsetDays,
        ];
    }

    $feederIds = array_keys($normalized);
    if ($feederIds !== []) {
        $placeholders = implode(',', array_fill(0, count($feederIds), '?'));
        $types = str_repeat('i', count($feederIds));
        $stmt = $conn->prepare('SELECT id FROM cities WHERE id IN (' . $placeholders . ')');
        if (!$stmt) {
            throw new RuntimeException('Не удалось подготовить проверку городов: ' . $conn->error);
        }
        $stmt->bind_param($types, ...$feederIds);
        $stmt->execute();
        $result = $stmt->get_result();
        $found = [];
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                if (!is_array($row)) {
                    continue;
                }
                $id = isset($row['id']) ? (int)$row['id'] : 0;
                if ($id > 0) {
                    $found[$id] = true;
                }
            }
        }
        $stmt->close();

        foreach ($feederIds as $feederId) {
            if (!isset($found[$feederId])) {
                http_response_code(422);
                echo json_encode([
                    'success' => false,
                    'message' => 'Некорректный фидер: ' . $feederId,
                    'field' => 'feeders',
                ], JSON_UNESCAPED_UNICODE);
                return;
            }
        }
    }

    $conn->begin_transaction();

    $deleteStmt = $conn->prepare('DELETE FROM hub_city_relations WHERE hub_city_id = ?');
    if (!$deleteStmt) {
        throw new RuntimeException('Не удалось подготовить удаление связей: ' . $conn->error);
    }
    $deleteStmt->bind_param('i', $hubCityId);
    if (!$deleteStmt->execute()) {
        throw new RuntimeException('Не удалось удалить старые связи: ' . $deleteStmt->error);
    }
    $deleteStmt->close();

    if ($normalized !== []) {
        $insertStmt = $conn->prepare('INSERT INTO hub_city_relations (hub_city_id, feeder_city_id, offset_days) VALUES (?, ?, ?)');
        if (!$insertStmt) {
            throw new RuntimeException('Не удалось подготовить добавление связей: ' . $conn->error);
        }
        foreach ($normalized as $entry) {
            $feederId = $entry['feeder_city_id'];
            $offsetDays = $entry['offset_days'];
            $insertStmt->bind_param('iii', $hubCityId, $feederId, $offsetDays);
            if (!$insertStmt->execute()) {
                throw new RuntimeException('Не удалось добавить связь: ' . $insertStmt->error);
            }
        }
        $insertStmt->close();
    }

    $conn->commit();

    $updatedRelations = fetchHubCityRelations($conn, [$hubCityId]);
    $feeders = [];
    foreach ($updatedRelations as $relation) {
        $feeders[] = [
            'feeder_city_id' => $relation['feeder_city_id'],
            'feeder_city_name' => $relation['feeder_city_name'],
            'offset_days' => $relation['offset_days'],
        ];
    }

    echo json_encode([
        'success' => true,
        'message' => 'Связи обновлены.',
        'data' => [
            'hub_city_id' => $hubCityId,
            'hub_city_name' => $hubCityName,
            'feeders' => $feeders,
        ],
    ], JSON_UNESCAPED_UNICODE);
    return;
} catch (Throwable $e) {
    if ($conn->errno) {
        @$conn->rollback();
    }
    error_log('hub_city_relations.php POST error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось сохранить связи хаба.',
    ], JSON_UNESCAPED_UNICODE);
}
