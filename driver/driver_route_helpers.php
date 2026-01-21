<?php

if (!function_exists('formatCityValue')) {
    function formatCityValue(?string $value): ?string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }
        return $value;
    }
}

if (!function_exists('formatDateTimeValue')) {
    function formatDateTimeValue($value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        $text = trim((string)$value);
        if ($text === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}:\d{2})?$/', $text)) {
            return str_replace('T', ' ', substr($text, 0, 19));
        }
        $timestamp = strtotime($text);
        if ($timestamp === false) {
            return null;
        }
        return date('Y-m-d H:i:s', $timestamp);
    }
}

if (!function_exists('parseWarehousesList')) {
    function parseWarehousesList($raw): array
    {
        if ($raw === null) {
            return [];
        }

        if (is_array($raw)) {
            $list = [];
            foreach ($raw as $value) {
                if (is_string($value)) {
                    $list[] = trim($value);
                } elseif (is_array($value)) {
                    $name = isset($value['name']) ? trim((string)$value['name']) : '';
                    if ($name !== '') {
                        $list[] = $name;
                    }
                }
            }
            return array_values(array_unique(array_filter($list, 'strlen')));
        }

        $text = trim((string)$raw);
        if ($text === '') {
            return [];
        }

        if ($text[0] === '[') {
            $decoded = json_decode($text, true);
            if (is_array($decoded)) {
                return parseWarehousesList($decoded);
            }
        }

        $parts = preg_split('/[,;\n\r]+/', $text);
        if ($parts === false) {
            return [];
        }

        $normalized = [];
        foreach ($parts as $part) {
            $trimmed = trim((string)$part);
            if ($trimmed !== '') {
                $normalized[$trimmed] = $trimmed;
            }
        }

        return array_values($normalized);
    }
}

if (!function_exists('resolveCityNames')) {
    function resolveCityNames(mysqli $conn, array $rawValues): array
    {
        if (empty($rawValues)) {
            return [];
        }

        $map = [];
        $numericIds = [];
        foreach ($rawValues as $value) {
            $text = trim((string)$value);
            if ($text === '') {
                continue;
            }
            $map[$value] = formatCityValue($text);
            if (preg_match('/^\d+$/', $text)) {
                $numericIds[$text] = (int)$text;
            }
        }

        if (!empty($numericIds)) {
            $placeholders = implode(',', array_fill(0, count($numericIds), '?'));
            $types = str_repeat('i', count($numericIds));
            $ids = array_values($numericIds);

            $stmt = $conn->prepare("SELECT id, name FROM cities WHERE id IN ($placeholders)");
            if ($stmt) {
                if ($types !== '' && !empty($ids)) {
                    $stmt->bind_param($types, ...$ids);
                }
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $id = (int)$row['id'];
                    $name = trim((string)($row['name'] ?? ''));
                    if ($name !== '') {
                        $map[(string)$id] = $name;
                    }
                }
                $stmt->close();
            }
        }

        return $map;
    }
}

if (!function_exists('driver_route_extract_departure_date')) {
    function driver_route_extract_departure_date($deliveryDate, $acceptDate): ?string
    {
        $delivery = formatDateTimeValue($deliveryDate);
        $accept = formatDateTimeValue($acceptDate);
        $base = $accept ?? $delivery;
        if ($base === null) {
            return null;
        }
        return substr($base, 0, 10);
    }
}

if (!function_exists('driver_filter_current_routes')) {
    function driver_filter_current_routes(array $routes, int $limit = 1, ?int $currentTimestamp = null): array
    {
        $currentTimestamp = $currentTimestamp ?? time();

        $filtered = [];
        foreach ($routes as $route) {
            if (!is_array($route)) {
                continue;
            }

            $deliveryDate = $route['delivery_date'] ?? null;
            $deliveryNormalized = formatDateTimeValue($deliveryDate);
            if ($deliveryNormalized !== null) {
                $deliveryDateOnly = substr($deliveryNormalized, 0, 10);
                if ($deliveryDateOnly !== '') {
                    $deliveryTimestamp = strtotime($deliveryDateOnly . ' 23:59:59');
                    if ($deliveryTimestamp !== false && $deliveryTimestamp < $currentTimestamp) {
                        continue;
                    }
                }
            }

            $filtered[] = $route;
        }

        if (empty($filtered)) {
            return [];
        }

        usort($filtered, static function (array $left, array $right): int {
            $leftDeparture = isset($left['departure_date']) ? trim((string)$left['departure_date']) : '';
            $rightDeparture = isset($right['departure_date']) ? trim((string)$right['departure_date']) : '';

            $leftDeparture = $leftDeparture !== '' ? $leftDeparture : null;
            $rightDeparture = $rightDeparture !== '' ? $rightDeparture : null;

            if ($leftDeparture !== $rightDeparture) {
                if ($leftDeparture === null) {
                    return 1;
                }
                if ($rightDeparture === null) {
                    return -1;
                }

                return strcmp($rightDeparture, $leftDeparture);
            }

            $leftAccept = isset($left['accept_date']) ? trim((string)$left['accept_date']) : '';
            $rightAccept = isset($right['accept_date']) ? trim((string)$right['accept_date']) : '';

            $leftAccept = $leftAccept !== '' ? $leftAccept : null;
            $rightAccept = $rightAccept !== '' ? $rightAccept : null;

            if ($leftAccept !== $rightAccept) {
                if ($leftAccept === null) {
                    return 1;
                }
                if ($rightAccept === null) {
                    return -1;
                }

                return strcmp($rightAccept, $leftAccept);
            }

            $leftId = isset($left['schedule_id']) ? (int)$left['schedule_id'] : 0;
            $rightId = isset($right['schedule_id']) ? (int)$right['schedule_id'] : 0;

            if ($leftId === $rightId) {
                return 0;
            }

            return $rightId <=> $leftId;
        });

        if ($limit > 0 && count($filtered) > $limit) {
            $filtered = array_slice($filtered, 0, $limit);
        }

        return array_values($filtered);
    }
}
