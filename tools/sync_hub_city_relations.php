<?php

declare(strict_types=1);

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);

require_once __DIR__ . '/../db_connection.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($conn) || !$conn instanceof mysqli) {
    throw new RuntimeException('Ожидается активное соединение mysqli в db_connection.php');
}

/**
 * @param mixed $value
 * @return string[]
 */
function sync_extract_aliases($value): array
{
    if (!is_array($value)) {
        return [];
    }

    $aliases = [];
    foreach ($value as $alias) {
        if (!is_string($alias)) {
            continue;
        }
        $normalized = trim($alias);
        if ($normalized === '') {
            continue;
        }
        $aliases[$normalized] = $normalized;
    }

    return array_values($aliases);
}

function sync_find_city_id(mysqli $conn, string $cityName, array $aliases = []): ?int
{
    $candidates = [];
    $primary = trim($cityName);
    if ($primary !== '') {
        $candidates[] = $primary;
    }

    foreach ($aliases as $alias) {
        if (!is_string($alias)) {
            continue;
        }
        $normalized = trim($alias);
        if ($normalized !== '') {
            $candidates[] = $normalized;
        }
    }

    $uniqueCandidates = array_values(array_unique($candidates, SORT_STRING));
    if (empty($uniqueCandidates)) {
        return null;
    }

    foreach ($uniqueCandidates as $candidate) {
        $stmt = $conn->prepare('SELECT id FROM cities WHERE name = ? LIMIT 1');
        if (!$stmt instanceof mysqli_stmt) {
            throw new RuntimeException('Не удалось подготовить запрос для поиска города: ' . $conn->error);
        }

        $stmt->bind_param('s', $candidate);
        $stmt->execute();
        $stmt->bind_result($id);

        $found = $stmt->fetch();
        $stmt->close();

        if ($found === true) {
            return (int)$id;
        }
    }

    return null;
}

$configPath = __DIR__ . '/../config/logistics_hubs.php';
$config = require $configPath;
if (!is_array($config)) {
    throw new RuntimeException('Ожидается, что конфигурация вернёт массив: ' . $configPath);
}

$conn->set_charset('utf8mb4');

$deletedSelfRelations = 0;
$cleanupResult = $conn->query('DELETE FROM hub_city_relations WHERE hub_city_id = feeder_city_id');
if ($cleanupResult === false) {
    throw new RuntimeException('Не удалось удалить существующие само-ссылки: ' . $conn->error);
}
if ($cleanupResult instanceof mysqli_result) {
    $cleanupResult->close();
}
try {
    $deletedSelfRelations = max(0, (int)$conn->affected_rows);
} catch (Throwable $error) {
    if (method_exists($conn, 'getLastAffectedRowsForTest')) {
        $deletedSelfRelations = max(0, (int)$conn->getLastAffectedRowsForTest());
    } else {
        $deletedSelfRelations = 0;
    }
}

$totalRelations = 0;
$totalHubs = 0;
$missingCities = [];

foreach ($config as $hubConfig) {
    if (!is_array($hubConfig)) {
        continue;
    }

    $hubCityName = isset($hubConfig['hub_city']) ? trim((string)$hubConfig['hub_city']) : '';
    if ($hubCityName === '') {
        continue;
    }

    $hubRoutes = $hubConfig['routes'] ?? [];
    if (!is_array($hubRoutes) || empty($hubRoutes)) {
        continue;
    }

    $hubCityId = sync_find_city_id($conn, $hubCityName);
    if ($hubCityId === null) {
        $missingCities[$hubCityName] = $hubCityName;
        fwrite(STDERR, "[warn] Не найден идентификатор для хаба: {$hubCityName}\n");
        continue;
    }

    $conn->begin_transaction();
    try {
        $deleteStmt = $conn->prepare('DELETE FROM hub_city_relations WHERE hub_city_id = ?');
        if (!$deleteStmt instanceof mysqli_stmt) {
            throw new RuntimeException('Не удалось подготовить удаление направлений: ' . $conn->error);
        }
        $deleteStmt->bind_param('i', $hubCityId);
        $deleteStmt->execute();
        $deleteStmt->close();

        $insertStmt = $conn->prepare('INSERT INTO hub_city_relations (hub_city_id, feeder_city_id, offset_days) VALUES (?, ?, ?) '
            . 'ON DUPLICATE KEY UPDATE offset_days = VALUES(offset_days)');
        if (!$insertStmt instanceof mysqli_stmt) {
            throw new RuntimeException('Не удалось подготовить вставку направлений: ' . $conn->error);
        }

        $insertedForHub = 0;

        foreach ($hubRoutes as $route) {
            if (!is_array($route)) {
                continue;
            }

            $routeCityName = isset($route['city']) ? trim((string)$route['city']) : '';
            if ($routeCityName === '') {
                continue;
            }

            $aliases = sync_extract_aliases($route['aliases'] ?? []);
            $feederCityId = sync_find_city_id($conn, $routeCityName, $aliases);
            if ($feederCityId === null) {
                $missingCities[$routeCityName] = $routeCityName;
                fwrite(STDERR, "[warn] Не найден город-направление: {$routeCityName} (хаб {$hubCityName})\n");
                continue;
            }

            if ($feederCityId === $hubCityId) {
                continue;
            }

            $offsetDays = isset($route['offset_days']) ? (int)$route['offset_days'] : 0;

            $insertStmt->bind_param('iii', $hubCityId, $feederCityId, $offsetDays);
            $insertStmt->execute();
            $insertedForHub++;
        }

        $insertStmt->close();
        $conn->commit();

        if ($insertedForHub > 0) {
            $totalRelations += $insertedForHub;
            $totalHubs++;
        }
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

fwrite(STDOUT, sprintf(
    "Готово: обновлены направления для %d хабов (%d связей). Удалено %d само-ссылок.%s\n",
    $totalHubs,
    $totalRelations,
    $deletedSelfRelations,
    empty($missingCities) ? '' : ' Обратите внимание на отсутствующие города в stderr.'
));
