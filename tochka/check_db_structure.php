<?php
require_once __DIR__ . '/../db_connection.php';

header('Content-Type: text/plain; charset=utf-8');

global $conn;

echo "=== СТРУКТУРА ТАБЛИЦЫ payments ===\n";
$result = $conn->query('SHOW COLUMNS FROM payments');
while ($row = $result->fetch_assoc()) {
    echo $row['Field'] . ' | ' . $row['Type'] . ' | Key: ' . $row['Key'] . "\n";
}

echo "\n=== СТРУКТУРА ТАБЛИЦЫ shipments ===\n";
$result = $conn->query('SHOW COLUMNS FROM shipments');
while ($row = $result->fetch_assoc()) {
    echo $row['Field'] . ' | ' . $row['Type'] . ' | Key: ' . $row['Key'] . "\n";
}

echo "\n=== ПРИМЕР СВЯЗИ orders -> shipments -> payments ===\n";
$result = $conn->query("
    SELECT o.order_id, s.id as shipment_id, p.*
    FROM orders o
    LEFT JOIN shipments s ON o.order_id = s.order_id
    LEFT JOIN payments p ON s.id = p.shipment_id
    WHERE o.order_id IN (6770, 6733, 6730)
    LIMIT 5
");

while ($row = $result->fetch_assoc()) {
    echo "order_id: " . $row['order_id'] . " | shipment_id: " . $row['shipment_id'] . " | payment fields: " . implode(', ', array_keys($row)) . "\n";
}
