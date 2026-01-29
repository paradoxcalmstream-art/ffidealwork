<?php

declare(strict_types=1);

/**
 * @throws RuntimeException
 */
function assertStringContains(string $needle, string $haystack, string $message = ''): void
{
    if (mb_strpos($haystack, $needle) === false) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new RuntimeException($prefix . 'Не найдено вхождение "' . $needle . '"');
    }
}

$sqlPath = __DIR__ . '/../sql/create_hub_city_relations_table.sql';
$sqlContents = file_get_contents($sqlPath);
if ($sqlContents === false) {
    throw new RuntimeException('Не удалось прочитать файл миграции: ' . $sqlPath);
}

$normalizedSql = preg_replace('/\s+/', ' ', $sqlContents) ?: $sqlContents;

assertStringContains('CREATE TABLE IF NOT EXISTS hub_city_relations', $normalizedSql, 'Отсутствует создание таблицы hub_city_relations');

assertStringContains('UNIQUE KEY uniq_hub_city_relations_pair (hub_city_id, feeder_city_id)', $normalizedSql, 'Отсутствует уникальный индекс по паре хаб-город');
assertStringContains(
    'CONSTRAINT fk_hub_city_relations_hub_city FOREIGN KEY (hub_city_id) REFERENCES cities (id) ON DELETE CASCADE ON UPDATE CASCADE',
    $normalizedSql,
    'Отсутствует внешний ключ на центральный город с каскадными операциями'
);
assertStringContains(
    'CONSTRAINT fk_hub_city_relations_feeder_city FOREIGN KEY (feeder_city_id) REFERENCES cities (id) ON DELETE CASCADE ON UPDATE CASCADE',
    $normalizedSql,
    'Отсутствует внешний ключ на фидер с каскадными операциями'
);

if (mb_stripos($normalizedSql, 'logistics_hubs') !== false) {
    throw new RuntimeException('Миграция не должна содержать определение или заполнение таблицы logistics_hubs');
}

if (mb_stripos($normalizedSql, 'created_at') !== false || mb_stripos($normalizedSql, 'updated_at') !== false) {
    throw new RuntimeException('Миграция не должна определять колонки created_at/updated_at');
}
