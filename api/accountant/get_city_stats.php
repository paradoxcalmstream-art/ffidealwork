<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

try {
    requireRole(['accountant', 'admin', 'manager']);
    header('Content-Type: application/json; charset=UTF-8');

    require_once __DIR__ . '/../../db_connection.php';

    $coordinatesDictionary = require __DIR__ . '/../../tools/city_coordinates.php';
    if (!is_array($coordinatesDictionary)) {
        $coordinatesDictionary = [];
    }

    $normalizeCityName = static function (?string $cityName): string {
        if ($cityName === null) {
            return '';
        }

        $name = trim($cityName);
        $name = preg_replace('/^г\.?\s*/iu', '', $name);
        $name = preg_replace('/^город\s+/iu', '', $name);
        $name = preg_replace('/\s+г\.?\s*/iu', ' ', $name);
        $name = preg_replace('/\s*\(.*\)$/u', '', $name);

        $lowercaseCallback = function_exists('mb_strtolower') ? 'mb_strtolower' : 'strtolower';

        return $lowercaseCallback($name ?? '');
    };

    $normalizedCoordinates = [];
    foreach ($coordinatesDictionary as $cityName => $coords) {
        if (!is_array($coords)) {
            continue;
        }

        $normalizedCoordinates[$normalizeCityName($cityName)] = [
            'lat' => isset($coords['lat']) ? (float)$coords['lat'] : null,
            'lng' => isset($coords['lng']) ? (float)$coords['lng'] : null,
        ];
    }

    $metric = $_GET['metric'] ?? 'orders';
    $allowedMetrics = ['orders', 'payments'];
    if (!in_array($metric, $allowedMetrics, true)) {
        $metric = 'orders';
    }

    $topLimit = isset($_GET['top']) ? (int)$_GET['top'] : 5;
    if ($topLimit < 1) {
        $topLimit = 5;
    }
    if ($topLimit > 20) {
        $topLimit = 20;
    }

    $sql = "SELECT city, COUNT(*) AS orders_count, COALESCE(SUM(payment), 0) AS total_payment
            FROM shipments
            GROUP BY city";

    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $result = $stmt->get_result();

    $cities = [];
    $totalOrders = 0;
    $totalPayments = 0.0;

    while ($row = $result->fetch_assoc()) {
        $cityName = $row['city'] ?: 'Не указан';
        $ordersCount = (int)$row['orders_count'];
        $totalPayment = (float)$row['total_payment'];

        $normalized = $normalizeCityName($cityName);
        $coords = $normalized !== '' && isset($normalizedCoordinates[$normalized])
            ? $normalizedCoordinates[$normalized]
            : ['lat' => null, 'lng' => null];

        $cities[] = [
            'name' => $cityName,
            'orders' => $ordersCount,
            'payments' => $totalPayment,
            'latitude' => $coords['lat'],
            'longitude' => $coords['lng'],
        ];

        $totalOrders += $ordersCount;
        $totalPayments += $totalPayment;
    }

    foreach ($cities as &$cityData) {
        $cityData['orders_share'] = $totalOrders > 0 ? round(($cityData['orders'] / $totalOrders) * 100, 2) : 0.0;
        $cityData['payments_share'] = $totalPayments > 0 ? round(($cityData['payments'] / $totalPayments) * 100, 2) : 0.0;
    }
    unset($cityData);

    usort($cities, static function ($a, $b) use ($metric) {
        $field = $metric === 'payments' ? 'payments' : 'orders';
        return $b[$field] <=> $a[$field];
    });

    $labels = array_column($cities, 'name');
    $data = array_map(static function ($city) use ($metric) {
        return $metric === 'payments' ? (float)$city['payments'] : (int)$city['orders'];
    }, $cities);

    $topCities = array_slice($cities, 0, $topLimit);

    $stmt->close();
    $conn->close();

    echo json_encode([
        'success' => true,
        'metric' => $metric,
        'labels' => $labels,
        'data' => $data,
        'totalOrders' => $totalOrders,
        'totalPayments' => $totalPayments,
        'topLimit' => $topLimit,
        'topCities' => $topCities,
        'cities' => $cities,
    ]);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal Server Error']);
    exit;
}
?>
