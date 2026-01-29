<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/driver/route_assignment.php';
require_once __DIR__ . '/driver/route_hub_service.php';

date_default_timezone_set('Europe/Moscow');

if (!function_exists('auto_route_grouping_log')) {
    function auto_route_grouping_log(string $message): void
    {
        $logDir = __DIR__ . '/logs';
        if (!is_dir($logDir)) {
            return;
        }

        $line = sprintf('[%s] %s', date('Y-m-d H:i:s'), $message);
        file_put_contents($logDir . '/auto_route_grouping.log', $line . PHP_EOL, FILE_APPEND);
    }
}

if (!function_exists('auto_route_grouping_lock')) {
    /**
     * @return resource|null
     */
    function auto_route_grouping_lock()
    {
        $lockDir = __DIR__ . '/logs';
        if (!is_dir($lockDir)) {
            return null;
        }

        $handle = fopen($lockDir . '/auto_route_grouping.lock', 'c');
        if ($handle === false) {
            return null;
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return null;
        }

        return $handle;
    }
}

if (!function_exists('auto_route_grouping_release_lock')) {
    /**
     * @param resource|null $handle
     */
    function auto_route_grouping_release_lock($handle): void
    {
        if ($handle === null) {
            return;
        }

        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    auto_route_grouping_log('Прерывание: нет подключения к базе данных.');
    exit(1);
}

$lockHandle = auto_route_grouping_lock();
if ($lockHandle === null) {
    auto_route_grouping_log('Пропуск запуска: не удалось получить блокировку.');
    exit(0);
}

register_shutdown_function(static function () use ($lockHandle): void {
    auto_route_grouping_release_lock($lockHandle);
});

auto_route_grouping_log('Запуск авто-группировки маршрутов.');

try {
    $summary = driver_route_assignment_group_pending($conn);

    if ($summary['processed_schedules'] === 0 && $summary['processed_groups'] === 0) {
        auto_route_grouping_log('Нет расписаний для обработки.');
    } else {
        auto_route_grouping_log(sprintf(
            'Готово: обработано расписаний %d, групп %d, маршрутов %d.',
            $summary['processed_schedules'],
            $summary['processed_groups'],
            count($summary['routes'])
        ));
    }

    if (!empty($summary['skipped'])) {
        foreach ($summary['skipped'] as $skip) {
            if (isset($skip['id'])) {
                auto_route_grouping_log('Пропуск расписания #' . $skip['id'] . ': ' . $skip['reason']);
            } elseif (isset($skip['group'])) {
                auto_route_grouping_log('Пропуск группы ' . $skip['group'] . ': ' . $skip['reason']);
            }
        }
    }

    echo json_encode($summary, JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $e) {
    auto_route_grouping_log('Ошибка: ' . $e->getMessage());
    fwrite(STDERR, 'Ошибка: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
