<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connection.php';

try {
    $city = trim($_GET['city'] ?? '');
    
    if ($city !== '') {
        // Фильтрация по городу
        $stmt = $conn->prepare("
            SELECT DISTINCT warehouses AS name
            FROM schedules
            WHERE warehouses IS NOT NULL AND TRIM(warehouses) != '' 
                AND status != 'Удалено' AND city = ?
            ORDER BY warehouses ASC
        ");
        if (!$stmt) {
            throw new Exception('Ошибка подготовки запроса: ' . $conn->error);
        }
        $stmt->bind_param("s", $city);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        // Все склады без фильтрации по городу
        $result = $conn->query("
            SELECT DISTINCT warehouses AS name
            FROM schedules
            WHERE warehouses IS NOT NULL AND TRIM(warehouses) != '' AND status != 'Удалено'
            ORDER BY warehouses ASC
        ");
    }

    $warehouses = [];

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $warehouses[] = ['name' => $row['name']];
        }
        if (isset($stmt)) {
            $stmt->close();
        } else {
            $result->free();
        }
    }

    echo json_encode($warehouses);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Ошибка: ' . $e->getMessage()]);
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}
