<?php

declare(strict_types=1);

/**
 * @param bool $condition
 * @throws RuntimeException
 */
function assertCondition(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$path = __DIR__ . '/../sql/create_routes_and_segments_tables.sql';
assertCondition(file_exists($path), 'Не найден файл миграции маршрутов');

$sql = file_get_contents($path);
if ($sql === false) {
    throw new RuntimeException('Не удалось прочитать файл миграции маршрутов');
}

assertCondition(stripos($sql, 'CREATE TABLE IF NOT EXISTS routes') !== false, 'Таблица routes должна создаваться миграцией');
assertCondition(stripos($sql, 'CREATE TABLE IF NOT EXISTS route_segments') !== false, 'Таблица route_segments должна создаваться миграцией');
assertCondition(stripos($sql, 'FOREIGN KEY (route_id) REFERENCES routes') !== false, 'route_segments должны ссылаться на routes');
assertCondition(stripos($sql, 'ALTER TABLE schedules') !== false && stripos($sql, 'FOREIGN KEY (route_id) REFERENCES routes') !== false, 'schedules должны ссылаться на routes');
assertCondition(stripos($sql, 'ALTER TABLE orders') !== false && stripos($sql, 'FOREIGN KEY (route_id) REFERENCES routes') !== false, 'orders должны ссылаться на routes');
assertCondition(stripos($sql, 'driver_id INT UNSIGNED DEFAULT NULL') !== false, 'routes должны содержать столбец driver_id');
assertCondition(stripos($sql, 'KEY idx_routes_driver_id (driver_id)') !== false, 'routes должны индексировать driver_id');
assertCondition(stripos($sql, 'FOREIGN KEY (driver_id) REFERENCES drivers(id)') !== false, 'routes должны ссылаться на drivers по driver_id');

echo "RoutesSchemaTest passed.\n";
