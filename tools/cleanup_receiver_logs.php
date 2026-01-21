<?php
/**
 * Скрипт для автоматической очистки старых логов из таблицы receiver_logs
 * 
 * Использование:
 * - Запуск вручную: php tools/cleanup_receiver_logs.php
 * - Настройка cron: 0 2 * * * php /path/to/tools/cleanup_receiver_logs.php
 */

require_once __DIR__ . '/../db_connection.php';

// Защита от одновременного запуска
$lockFile = __DIR__ . '/cleanup_receiver_logs.lock';
if (file_exists($lockFile)) {
    $lockTime = filemtime($lockFile);
    // Если lock файл старше 1 часа, считаем что процесс завис и удаляем lock
    if (time() - $lockTime > 3600) {
        @unlink($lockFile);
    } else {
        exit("Скрипт уже выполняется (lock файл существует)\n");
    }
}

// Создаём lock файл
file_put_contents($lockFile, getmypid());

try {
    $conn->begin_transaction();
    
    // Удаление success и info логов старше 30 дней
    $stmt1 = $conn->prepare("
        DELETE FROM receiver_logs
        WHERE event_type IN ('success', 'info')
        AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    if (!$stmt1) {
        throw new Exception('Ошибка подготовки запроса для success/info: ' . $conn->error);
    }
    $stmt1->execute();
    $deletedSuccess = $stmt1->affected_rows;
    $stmt1->close();
    
    // Удаление warning логов старше 60 дней
    $stmt2 = $conn->prepare("
        DELETE FROM receiver_logs
        WHERE event_type = 'warning'
        AND created_at < DATE_SUB(NOW(), INTERVAL 60 DAY)
    ");
    if (!$stmt2) {
        throw new Exception('Ошибка подготовки запроса для warning: ' . $conn->error);
    }
    $stmt2->execute();
    $deletedWarning = $stmt2->affected_rows;
    $stmt2->close();
    
    // Удаление error логов старше 90 дней
    $stmt3 = $conn->prepare("
        DELETE FROM receiver_logs
        WHERE event_type = 'error'
        AND created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)
    ");
    if (!$stmt3) {
        throw new Exception('Ошибка подготовки запроса для error: ' . $conn->error);
    }
    $stmt3->execute();
    $deletedError = $stmt3->affected_rows;
    $stmt3->close();
    
    $conn->commit();
    
    $total = $deletedSuccess + $deletedWarning + $deletedError;
    echo date('Y-m-d H:i:s') . " - Очистка логов завершена:\n";
    echo "  Удалено success/info (30 дней): {$deletedSuccess}\n";
    echo "  Удалено warning (60 дней): {$deletedWarning}\n";
    echo "  Удалено error (90 дней): {$deletedError}\n";
    echo "  Всего удалено: {$total}\n";
    
} catch (Exception $e) {
    $conn->rollback();
    error_log('Ошибка при очистке receiver_logs: ' . $e->getMessage());
    echo "Ошибка: " . $e->getMessage() . "\n";
    exit(1);
} finally {
    $conn->close();
    // Удаляем lock файл
    @unlink($lockFile);
}
