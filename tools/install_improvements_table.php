<?php

declare(strict_types=1);

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);

require_once __DIR__ . '/../db_connection.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($conn) || !$conn instanceof mysqli) {
    throw new RuntimeException('Ожидается активное соединение mysqli из db_connection.php');
}

$conn->set_charset('utf8mb4');

/**
 * Проверяет существование таблицы в текущей базе.
 */
function improvements_table_exists(mysqli $conn, string $table): bool
{
    $sql = 'SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?';
    $stmt = $conn->prepare($sql);
    if (!$stmt instanceof mysqli_stmt) {
        throw new RuntimeException('Не удалось подготовить проверку таблицы: ' . $conn->error);
    }

    $stmt->bind_param('s', $table);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = false;
    if ($result instanceof mysqli_result) {
        $row = $result->fetch_assoc();
        $exists = ((int)($row['cnt'] ?? 0)) > 0;
        $result->free();
    }
    $stmt->close();

    return $exists;
}

/**
 * Проверяет наличие индекса в таблице.
 */
function improvements_index_exists(mysqli $conn, string $table, string $indexName): bool
{
    $sql = 'SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?';
    $stmt = $conn->prepare($sql);
    if (!$stmt instanceof mysqli_stmt) {
        throw new RuntimeException('Не удалось подготовить проверку индекса: ' . $conn->error);
    }

    $stmt->bind_param('ss', $table, $indexName);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = false;
    if ($result instanceof mysqli_result) {
        $row = $result->fetch_assoc();
        $exists = ((int)($row['cnt'] ?? 0)) > 0;
        $result->free();
    }
    $stmt->close();

    return $exists;
}

/**
 * Запускает SQL миграцию из файла с обработкой нескольких запросов.
 */
function run_improvements_sql(mysqli $conn, string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('Не найден файл миграции: ' . $path);
    }

    $sql = file_get_contents($path);
    if ($sql === false || trim($sql) === '') {
        throw new RuntimeException('Не удалось прочитать SQL миграцию: ' . $path);
    }

    if (!$conn->multi_query($sql)) {
        throw new RuntimeException('Ошибка выполнения миграции improvements: ' . $conn->error);
    }

    do {
        if ($result = $conn->store_result()) {
            $result->free();
        }
    } while ($conn->more_results() && $conn->next_result());
}

try {
    $tableExistsBefore = improvements_table_exists($conn, 'improvements');
    $indexExistsBefore = improvements_index_exists($conn, 'improvements', 'idx_improvements_status_dates');

    if ($tableExistsBefore && $indexExistsBefore) {
        fwrite(STDOUT, "[ok] Таблица improvements уже инициализирована.\n");
        return;
    }

    $sqlPath = __DIR__ . '/../sql/create_improvements_table.sql';
    fwrite(STDOUT, "[info] Применяем миграцию из {$sqlPath}\n");
    run_improvements_sql($conn, $sqlPath);

    $tableExistsAfter = improvements_table_exists($conn, 'improvements');
    $indexExistsAfter = improvements_index_exists($conn, 'improvements', 'idx_improvements_status_dates');

    if ($tableExistsAfter && $indexExistsAfter) {
        fwrite(STDOUT, "[ok] Таблица improvements и индекс готовы.\n");
    } else {
        fwrite(STDERR, "[warn] После миграции отсутствует таблица или индекс improvements.\n");
    }
} catch (Throwable $exception) {
    fwrite(STDERR, '[error] ' . $exception->getMessage() . "\n");
    exit(1);
}
