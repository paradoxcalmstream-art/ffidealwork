<?php

require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../admin/logistics_hub_admin.php';
require_once __DIR__ . '/../driver/route_hub_service.php';

header('Content-Type: application/json; charset=utf-8');

requireLogin();
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Метод не поддерживается.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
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
    exit;
}

$normalizedFeeders = [];
foreach ($feedersInput as $index => $item) {
    if (!is_array($item)) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'Некорректный формат списка фидеров.',
            'field' => 'feeders',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $feederCityId = isset($item['feeder_city_id']) ? (int)$item['feeder_city_id'] : 0;
    if ($feederCityId <= 0) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'Некорректный идентификатор города-фидера (позиция ' . ($index + 1) . ').',
            'field' => 'feeders',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        admin_logistics_hub_assert_not_self_feeder($hubCityId, $feederCityId);
    } catch (InvalidArgumentException $e) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage(),
            'field' => 'feeders',
            'errors' => [
                'feeders' => $e->getMessage(),
            ],
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    $offsetDays = isset($item['offset_days']) ? (int)$item['offset_days'] : 0;
    try {
        admin_logistics_hub_validate_offset($offsetDays);
    } catch (InvalidArgumentException $e) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage(),
            'field' => 'feeders',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (isset($normalizedFeeders[$feederCityId])) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'Список фидеров содержит дублирующийся город.',
            'field' => 'feeders',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $normalizedFeeders[$feederCityId] = [
        'feeder_city_id' => $feederCityId,
        'offset_days' => $offsetDays,
    ];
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
        exit;
    }

    $hubCityName = isset($hubCityRow['name']) ? (string)$hubCityRow['name'] : null;

    if ($normalizedFeeders !== []) {
        $feederIds = array_keys($normalizedFeeders);
        $placeholders = implode(',', array_fill(0, count($feederIds), '?'));
        $types = str_repeat('i', count($feederIds));
        $feedersStmt = $conn->prepare('SELECT id FROM cities WHERE id IN (' . $placeholders . ')');
        if (!$feedersStmt) {
            throw new RuntimeException('Не удалось подготовить запрос фидеров: ' . $conn->error);
        }
        $feedersStmt->bind_param($types, ...$feederIds);
        $feedersStmt->execute();
        $feedersResult = $feedersStmt->get_result();
        $foundIds = [];
        if ($feedersResult instanceof mysqli_result) {
            while ($row = $feedersResult->fetch_assoc()) {
                if (isset($row['id'])) {
                    $foundIds[] = (int)$row['id'];
                }
            }
            $feedersResult->free();
        }
        $feedersStmt->close();

        sort($feederIds);
        sort($foundIds);
        $missing = array_values(array_diff($feederIds, $foundIds));
        if ($missing !== []) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Некоторые города-фидеры не найдены: ' . implode(', ', $missing) . '.',
                'field' => 'feeders',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    $inTransaction = false;

    if (!$conn->begin_transaction()) {
        throw new RuntimeException('Не удалось начать транзакцию: ' . $conn->error);
    }
    $inTransaction = true;

    $existing = [];
    $existingStmt = $conn->prepare('SELECT feeder_city_id, offset_days FROM hub_city_relations WHERE hub_city_id = ?');
    if (!$existingStmt) {
        throw new RuntimeException('Не удалось подготовить запрос текущих фидеров: ' . $conn->error);
    }
    $existingStmt->bind_param('i', $hubCityId);
    $existingStmt->execute();
    $existingResult = $existingStmt->get_result();
    if ($existingResult instanceof mysqli_result) {
        while ($row = $existingResult->fetch_assoc()) {
            if (!is_array($row)) {
                continue;
            }
            $feederId = isset($row['feeder_city_id']) ? (int)$row['feeder_city_id'] : 0;
            if ($feederId <= 0) {
                continue;
            }
            $existing[$feederId] = isset($row['offset_days']) ? (int)$row['offset_days'] : 0;
        }
        $existingResult->free();
    }
    $existingStmt->close();

    $desiredIds = array_keys($normalizedFeeders);
    $toDelete = array_values(array_diff(array_keys($existing), $desiredIds));

    if ($toDelete !== []) {
        $deleteStmt = $conn->prepare('DELETE FROM hub_city_relations WHERE hub_city_id = ? AND feeder_city_id = ?');
        if (!$deleteStmt) {
            throw new RuntimeException('Не удалось подготовить удаление фидера: ' . $conn->error);
        }
        foreach ($toDelete as $feederId) {
            $deleteStmt->bind_param('ii', $hubCityId, $feederId);
            if (!$deleteStmt->execute()) {
                $message = 'Не удалось удалить фидер ' . $feederId . ': ' . $deleteStmt->error;
                $deleteStmt->close();
                throw new RuntimeException($message);
            }
        }
        $deleteStmt->close();
    }

    if ($normalizedFeeders !== []) {
        $upsertStmt = $conn->prepare(
            'INSERT INTO hub_city_relations (hub_city_id, feeder_city_id, offset_days) VALUES (?, ?, ?) '
            . 'ON DUPLICATE KEY UPDATE offset_days = VALUES(offset_days)'
        );
        if (!$upsertStmt) {
            throw new RuntimeException('Не удалось подготовить сохранение фидеров: ' . $conn->error);
        }
        foreach ($normalizedFeeders as $feeder) {
            $upsertStmt->bind_param('iii', $hubCityId, $feeder['feeder_city_id'], $feeder['offset_days']);
            if (!$upsertStmt->execute()) {
                $message = 'Не удалось сохранить фидер ' . $feeder['feeder_city_id'] . ': ' . $upsertStmt->error;
                $upsertStmt->close();
                throw new RuntimeException($message);
            }
        }
        $upsertStmt->close();
    }

    if (!$conn->commit()) {
        throw new RuntimeException('Не удалось зафиксировать транзакцию: ' . $conn->error);
    }
    $inTransaction = false;

    logistics_hub_reset_cache();

    $rows = [];
    $selectStmt = $conn->prepare(
        'SELECT hcr.hub_city_id, hub.name AS hub_city_name, '
        . 'hcr.feeder_city_id, feeder.name AS feeder_city_name, hcr.offset_days '
        . 'FROM hub_city_relations AS hcr '
        . 'LEFT JOIN cities AS hub ON hub.id = hcr.hub_city_id '
        . 'LEFT JOIN cities AS feeder ON feeder.id = hcr.feeder_city_id '
        . 'WHERE hcr.hub_city_id = ? '
        . 'ORDER BY feeder_city_name ASC'
    );
    if ($selectStmt) {
        $selectStmt->bind_param('i', $hubCityId);
        $selectStmt->execute();
        $selectResult = $selectStmt->get_result();
        if ($selectResult instanceof mysqli_result) {
            while ($row = $selectResult->fetch_assoc()) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            $selectResult->free();
        }
        $selectStmt->close();
    }

    $grouped = admin_logistics_hub_build_response($rows);
    $hubData = $grouped[0] ?? [
        'hub_city_id' => $hubCityId,
        'hub_city_name' => $hubCityName,
        'feeders' => [],
    ];

    echo json_encode([
        'success' => true,
        'hub' => $hubData,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if (isset($inTransaction) && $inTransaction) {
        $conn->rollback();
    }
    error_log('update_logistics_hub_route.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось сохранить изменения.',
    ], JSON_UNESCAPED_UNICODE);
}

