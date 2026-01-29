<?php
require_once 'db_connection.php';

$logFile = __DIR__ . '/logs/export_to_excel.log';

function logExportEvent(string $message, string $logFile): void
{
    $timestamp = date('Y-m-d H:i:s');
    error_log("[$timestamp] $message\n", 3, $logFile);
}

try {
    $sql = "SELECT * FROM shipments";
    $result = $conn->query($sql);

    if (!$result) {
        throw new Exception('Ошибка запроса: ' . $conn->error);
    }

    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="exported_data.xls"');

    // Вывод BOM для корректного отображения UTF-8 в Excel
    echo "\xEF\xBB\xBF";

    $columns = [
        'ID', 'Город', 'Отправитель', 'Направление', 'Дата сдачи',
        'Тип отправки', 'Количество', 'Оплата', 'Способ оплаты',
        'Время приёмки', 'Дата отправки', 'Комментарий'
    ];

    echo implode("\t", $columns) . "\n";
    while ($row = $result->fetch_assoc()) {
        echo implode("\t", [
            $row['id'],
            $row['city'],
            $row['sender'],
            $row['direction'],
            $row['date_of_delivery'],
            $row['shipment_type'],
            $row['boxes'],
            $row['payment'],
            $row['payment_type'],
            $row['accept_time'],
            $row['submission_date'],
            $row['comment']
        ]) . "\n";
    }

    logExportEvent('Успешная выгрузка Excel: ' . $result->num_rows . ' строк', $logFile);
} catch (Throwable $e) {
    http_response_code(500);
    $safeMessage = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    logExportEvent('Ошибка экспорта: ' . $safeMessage, $logFile);
    echo 'Ошибка экспорта: ' . $safeMessage;
} finally {
    if (isset($result) && $result instanceof mysqli_result) {
        $result->free();
    }

    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}

exit;