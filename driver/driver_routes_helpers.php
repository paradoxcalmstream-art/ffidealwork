<?php

declare(strict_types=1);

/**
 * Вспомогательные функции для проверки наличия таблиц и столбцов,
 * используемых в API водительских маршрутов.
 */
if (!function_exists('driver_routes_table_exists')) {
    function driver_routes_table_exists(mysqli $conn, string $table): bool
    {
        $table = trim($table);
        if ($table === '') {
            error_log('[driver_routes_table_exists] Пустое имя таблицы.');
            return false;
        }

        $sql = 'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log('[driver_routes_table_exists] Не удалось подготовить запрос.');
            return false;
        }

        $stmt->bind_param('s', $table);
        $stmt->execute();
        $stmt->store_result();
        $exists = $stmt->num_rows > 0;
        $stmt->close();

        return $exists;
    }
}

if (!function_exists('driver_routes_column_exists')) {
    function driver_routes_column_exists(mysqli $conn, string $table, string $column): bool
    {
        $table = trim($table);
        $column = trim($column);
        if ($table === '' || $column === '') {
            error_log('[driver_routes_column_exists] Пустые имена таблицы или столбца.');
            return false;
        }

        $sql = 'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log('[driver_routes_column_exists] Не удалось подготовить запрос.');
            return false;
        }

        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $stmt->store_result();
        $exists = $stmt->num_rows > 0;
        $stmt->close();

        return $exists;
    }
}
