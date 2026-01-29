<?php

require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../admin/logistics_hub_admin.php';

header('Content-Type: application/json; charset=utf-8');

requireLogin();
requireRole(['admin']);

try {
    $sql = 'SELECT hcr.hub_city_id, hub.name AS hub_city_name, '
        . 'hcr.feeder_city_id, feeder.name AS feeder_city_name, hcr.offset_days '
        . 'FROM hub_city_relations AS hcr '
        . 'LEFT JOIN cities AS hub ON hub.id = hcr.hub_city_id '
        . 'LEFT JOIN cities AS feeder ON feeder.id = hcr.feeder_city_id '
        . 'ORDER BY hub_city_name ASC, feeder_city_name ASC';

    $result = $conn->query($sql);
    if (!$result) {
        throw new RuntimeException('Не удалось загрузить хабы: ' . $conn->error);
    }

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $result->free();

    $data = admin_logistics_hub_build_response($rows);

    echo json_encode([
        'success' => true,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('logistics_hubs.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось загрузить список хабов.',
    ], JSON_UNESCAPED_UNICODE);
}

