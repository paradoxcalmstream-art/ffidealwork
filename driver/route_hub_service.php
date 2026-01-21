<?php

if (!function_exists('logistics_hub_normalize_city_key')) {
    function logistics_hub_normalize_city_key($value): string
    {
        if ($value === null) {
            return '';
        }
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }
        return mb_strtolower($value, 'UTF-8');
    }
}

if (!function_exists('logistics_hub_route_key')) {
    /**
     * @param array<string,mixed> $route
     */
    function logistics_hub_route_key(array $route): ?string
    {
        if (isset($route['feeder_city_id']) && $route['feeder_city_id'] !== null && $route['feeder_city_id'] !== '') {
            return 'id:' . (int)$route['feeder_city_id'];
        }

        if (isset($route['city'])) {
            $cityKey = logistics_hub_normalize_city_key($route['city']);
            if ($cityKey !== '') {
                return 'name:' . $cityKey;
            }
        }

        return null;
    }
}

if (!function_exists('logistics_hub_get_config_path')) {
    function logistics_hub_get_config_path(): string
    {
        return __DIR__ . '/../config/logistics_hubs.php';
    }
}

if (!function_exists('logistics_hub_cache_state')) {
    /**
     * @return array{config:array<int,array<string,mixed>>,index:array<string,array<string,mixed>>,initialized:bool,has_db:bool}
     */
    function &logistics_hub_cache_state(): array
    {
        static $state = [
            'config' => [],
            'index' => [],
            'initialized' => false,
            'has_db' => false,
        ];

        return $state;
    }
}

if (!function_exists('logistics_hub_reset_cache')) {
    function logistics_hub_reset_cache(): void
    {
        $state =& logistics_hub_cache_state();
        $state = [
            'config' => [],
            'index' => [],
            'initialized' => false,
            'has_db' => false,
        ];
    }
}

if (!function_exists('logistics_hub_cast_route_entry')) {
    /**
     * @param mixed $route
     */
    function logistics_hub_cast_route_entry($route, ?string $fallbackKey = null): ?array
    {
        $city = null;
        $offset = null;
        $feederCityId = null;
        $hubCityId = null;

        if (is_array($route)) {
            if (isset($route['city'])) {
                $city = trim((string)$route['city']);
            } elseif ($fallbackKey !== null) {
                $city = trim($fallbackKey);
            }

            if (isset($route['offset_days']) && $route['offset_days'] !== null && $route['offset_days'] !== '') {
                $offset = (int)$route['offset_days'];
            } elseif (isset($route['offset']) && $route['offset'] !== null && $route['offset'] !== '') {
                $offset = (int)$route['offset'];
            } elseif (isset($route['offsetDays']) && $route['offsetDays'] !== null && $route['offsetDays'] !== '') {
                $offset = (int)$route['offsetDays'];
            }

            if (isset($route['feeder_city_id']) && $route['feeder_city_id'] !== null && $route['feeder_city_id'] !== '') {
                $feederCityId = (int)$route['feeder_city_id'];
            }

            if (isset($route['hub_city_id']) && $route['hub_city_id'] !== null && $route['hub_city_id'] !== '') {
                $hubCityId = (int)$route['hub_city_id'];
            }
        } elseif (is_string($route)) {
            $city = trim($route);
            $offset = 0;
        } elseif (is_numeric($route) && $fallbackKey !== null) {
            $city = trim($fallbackKey);
            $offset = (int)$route;
        }

        if ($city === null || $city === '') {
            return null;
        }

        if ($offset === null) {
            $offset = 0;
        }

        $entry = [
            'city' => $city,
            'offset_days' => $offset,
        ];

        if ($feederCityId !== null) {
            $entry['feeder_city_id'] = $feederCityId;
        }

        if ($hubCityId !== null) {
            $entry['hub_city_id'] = $hubCityId;
        }

        return $entry;
    }
}

if (!function_exists('logistics_hub_normalize_routes')) {
    /**
     * @param mixed $routes
     * @return array<int,array<string,mixed>>
     */
    function logistics_hub_normalize_routes($routes): array
    {
        if (!is_array($routes)) {
            return [];
        }

        $normalized = [];
        $order = [];
        foreach ($routes as $key => $route) {
            $fallback = is_string($key) ? $key : null;
            $entry = logistics_hub_cast_route_entry($route, $fallback);
            if ($entry === null) {
                continue;
            }

            $routeKey = logistics_hub_route_key($entry);
            if ($routeKey === null) {
                continue;
            }

            if (!array_key_exists($routeKey, $normalized)) {
                $order[] = $routeKey;
            }

            $normalized[$routeKey] = [
                'city' => $entry['city'],
                'offset_days' => (int)$entry['offset_days'],
            ];

            if (isset($entry['feeder_city_id'])) {
                $normalized[$routeKey]['feeder_city_id'] = (int)$entry['feeder_city_id'];
            }

            if (isset($entry['hub_city_id'])) {
                $normalized[$routeKey]['hub_city_id'] = (int)$entry['hub_city_id'];
            }
        }

        $result = [];
        foreach ($order as $routeKey) {
            if (isset($normalized[$routeKey])) {
                $result[] = $normalized[$routeKey];
            }
        }

        return $result;
    }
}

if (!function_exists('logistics_hub_ensure_hub_city_route')) {
    /**
     * @param array<int,array<string,mixed>> $routes
     * @return array<int,array<string,mixed>>
     */
    function logistics_hub_ensure_hub_city_route(string $hubCity, array $routes, ?int $hubCityId = null): array
    {
        if ($hubCityId !== null) {
            foreach ($routes as $route) {
                if (isset($route['feeder_city_id']) && (int)$route['feeder_city_id'] === $hubCityId) {
                    return $routes;
                }
            }

            $routes[] = [
                'city' => $hubCity,
                'offset_days' => 0,
                'feeder_city_id' => $hubCityId,
                'hub_city_id' => $hubCityId,
            ];

            return $routes;
        }

        $hubKey = logistics_hub_normalize_city_key($hubCity);
        if ($hubKey === '') {
            return $routes;
        }

        foreach ($routes as $route) {
            if (logistics_hub_normalize_city_key($route['city']) === $hubKey) {
                return $routes;
            }
        }

        $routes[] = [
            'city' => $hubCity,
            'offset_days' => 0,
        ];

        return $routes;
    }
}

if (!function_exists('logistics_hub_build_config_from_file')) {
    /**
     * @return array<int,array{hub_city_id:int,hub_city:string,feeders:array<int,array<string,mixed>>}>
     */
    function logistics_hub_build_config_from_file(): array
    {
        $raw = null;
        if (isset($GLOBALS['logistics_hub_test_sources']) && is_array($GLOBALS['logistics_hub_test_sources'])) {
            $sources = $GLOBALS['logistics_hub_test_sources'];
            if (isset($sources['fallback']) && is_array($sources['fallback'])) {
                $raw = $sources['fallback'];
            }
        }

        if ($raw === null) {
            $path = logistics_hub_get_config_path();
            if (!file_exists($path)) {
                return [];
            }

            $raw = require $path;
        }

        if (!is_array($raw)) {
            return [];
        }

        $result = [];
        $fallbackId = -1;
        foreach ($raw as $hubEntry) {
            if (!is_array($hubEntry)) {
                continue;
            }

            $hubCity = isset($hubEntry['hub_city']) ? trim((string)$hubEntry['hub_city']) : '';
            if ($hubCity === '') {
                continue;
            }

            $hubCityId = null;
            if (isset($hubEntry['hub_city_id']) && $hubEntry['hub_city_id'] !== '' && $hubEntry['hub_city_id'] !== null) {
                $hubCityId = (int)$hubEntry['hub_city_id'];
            }

            if ($hubCityId === null || $hubCityId === 0) {
                $hubCityId = $fallbackId;
                $fallbackId--;
            }

            $routes = logistics_hub_normalize_routes($hubEntry['routes'] ?? []);
            $routes = logistics_hub_ensure_hub_city_route($hubCity, $routes, $hubCityId > 0 ? $hubCityId : null);

            $feeders = [];
            foreach ($routes as $route) {
                if (!is_array($route)) {
                    continue;
                }

                $feeders[] = [
                    'feeder_city_id' => isset($route['feeder_city_id']) && $route['feeder_city_id'] !== '' && $route['feeder_city_id'] !== null
                        ? (int)$route['feeder_city_id']
                        : null,
                    'feeder_city' => $route['city'] ?? '',
                    'offset_days' => isset($route['offset_days']) ? (int)$route['offset_days'] : 0,
                ];
            }

            $result[$hubCityId] = [
                'hub_city_id' => $hubCityId,
                'hub_city' => $hubCity,
                'feeders' => $feeders,
            ];
        }

        ksort($result, SORT_NUMERIC);

        return $result;
    }
}

if (!function_exists('logistics_hub_set_test_sources')) {
    function logistics_hub_set_test_sources(?array $relations = null, ?array $fallback = null): void
    {
        if ($relations === null && $fallback === null) {
            unset($GLOBALS['logistics_hub_test_sources']);
            return;
        }

        $storedRelations = is_array($relations) ? array_values($relations) : [];
        $payload = [
            'relations' => $storedRelations,
        ];

        if (is_array($fallback)) {
            $payload['fallback'] = array_values($fallback);
        }

        $GLOBALS['logistics_hub_test_sources'] = $payload;
    }
}

if (!function_exists('logistics_hub_fetch_db_rows')) {
    /**
     * @return array{relations:array<int,array<string,mixed>>}
     */
    function logistics_hub_fetch_db_rows(mysqli $conn): array
    {
        if (isset($GLOBALS['logistics_hub_test_sources']) && is_array($GLOBALS['logistics_hub_test_sources'])) {
            $sources = $GLOBALS['logistics_hub_test_sources'];
            return [
                'relations' => isset($sources['relations']) && is_array($sources['relations']) ? $sources['relations'] : [],
            ];
        }

        $relations = [];
        $query = 'SELECT hcr.hub_city_id, hcr.feeder_city_id, hcr.offset_days, '
            . 'hub_cities.name AS hub_city_name, feeder_cities.name AS feeder_city_name '
            . 'FROM hub_city_relations AS hcr '
            . 'LEFT JOIN cities AS hub_cities ON hub_cities.id = hcr.hub_city_id '
            . 'LEFT JOIN cities AS feeder_cities ON feeder_cities.id = hcr.feeder_city_id';

        $result = @$conn->query($query);
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                if (!is_array($row)) {
                    continue;
                }

                if (!isset($row['hub_city_id'])) {
                    continue;
                }

                $hubCityId = (int)$row['hub_city_id'];
                if ($hubCityId <= 0) {
                    continue;
                }

                $relations[] = [
                    'hub_city_id' => $hubCityId,
                    'feeder_city_id' => isset($row['feeder_city_id']) && $row['feeder_city_id'] !== null && $row['feeder_city_id'] !== ''
                        ? (int)$row['feeder_city_id']
                        : null,
                    'offset_days' => isset($row['offset_days']) ? (int)$row['offset_days'] : 0,
                    'hub_city_name' => isset($row['hub_city_name']) ? (string)$row['hub_city_name'] : null,
                    'feeder_city_name' => isset($row['feeder_city_name']) ? (string)$row['feeder_city_name'] : null,
                ];
            }
            $result->free();
        }

        return [
            'relations' => $relations,
        ];
    }
}

if (!function_exists('logistics_hub_build_config_from_relations')) {
    /**
     * @param array<int,array<string,mixed>> $relations
     * @return array<int,array{hub_city_id:int,hub_city:string,feeders:array<int,array<string,mixed>>}>
     */
    function logistics_hub_build_config_from_relations(array $relations): array
    {
        if (empty($relations)) {
            return [];
        }

        $grouped = [];
        foreach ($relations as $row) {
            if (!is_array($row)) {
                continue;
            }

            $hubCityId = isset($row['hub_city_id']) ? (int)$row['hub_city_id'] : 0;
            if ($hubCityId <= 0) {
                continue;
            }

            $hubCityName = isset($row['hub_city_name']) ? trim((string)$row['hub_city_name']) : '';
            if (!isset($grouped[$hubCityId])) {
                $grouped[$hubCityId] = [
                    'hub_city_id' => $hubCityId,
                    'hub_city' => $hubCityName,
                    'feeders' => [],
                ];
            } elseif ($grouped[$hubCityId]['hub_city'] === '' && $hubCityName !== '') {
                $grouped[$hubCityId]['hub_city'] = $hubCityName;
            }

            $feederCityId = isset($row['feeder_city_id']) ? (int)$row['feeder_city_id'] : null;
            if ($feederCityId !== null && $feederCityId <= 0) {
                $feederCityId = null;
            }

            $feederCityName = isset($row['feeder_city_name']) ? trim((string)$row['feeder_city_name']) : '';
            if ($feederCityId !== null && $feederCityId === $hubCityId) {
                // такие записи должны удаляться миграциями/скриптами, но защищаемся дополнительно,
                // чтобы fallback формировался автоматически со смещением 0
                continue;
            }

            $offset = isset($row['offset_days']) ? (int)$row['offset_days'] : 0;
            $feederKey = $feederCityId !== null ? 'id:' . $feederCityId : 'name:' . logistics_hub_normalize_city_key($feederCityName);

            if ($feederKey === 'name:') {
                continue;
            }

            $feeders = $grouped[$hubCityId]['feeders'];
            $replaced = false;
            foreach ($feeders as $index => $existing) {
                if (!is_array($existing)) {
                    continue;
                }

                $existingId = isset($existing['feeder_city_id']) ? $existing['feeder_city_id'] : null;
                $existingKey = $existingId !== null ? 'id:' . $existingId : 'name:' . logistics_hub_normalize_city_key($existing['feeder_city'] ?? '');

                if ($existingKey === $feederKey) {
                    $feeders[$index] = [
                        'feeder_city_id' => $feederCityId,
                        'feeder_city' => $feederCityName,
                        'offset_days' => $offset,
                    ];
                    $replaced = true;
                    break;
                }
            }

            if (!$replaced) {
                $feeders[] = [
                    'feeder_city_id' => $feederCityId,
                    'feeder_city' => $feederCityName,
                    'offset_days' => $offset,
                ];
            }

            $grouped[$hubCityId]['feeders'] = $feeders;
        }

        foreach ($grouped as $hubCityId => &$hub) {
            if (!is_array($hub)) {
                continue;
            }

            $hubCityName = isset($hub['hub_city']) ? trim((string)$hub['hub_city']) : '';
            $feeders = isset($hub['feeders']) && is_array($hub['feeders']) ? $hub['feeders'] : [];
            $hasHubFeeder = false;
            foreach ($feeders as $feeder) {
                if (!is_array($feeder)) {
                    continue;
                }

                $feederId = isset($feeder['feeder_city_id']) ? $feeder['feeder_city_id'] : null;
                $feederName = isset($feeder['feeder_city']) ? trim((string)$feeder['feeder_city']) : '';

                if ($feederId !== null && $feederId === $hubCityId) {
                    $hasHubFeeder = true;
                    break;
                }

                if ($feederId === null && $hubCityName !== '' && logistics_hub_normalize_city_key($feederName) === logistics_hub_normalize_city_key($hubCityName)) {
                    $hasHubFeeder = true;
                    break;
                }
            }

            if (!$hasHubFeeder && $hubCityName !== '') {
                $hub['feeders'][] = [
                    'feeder_city_id' => $hubCityId,
                    'feeder_city' => $hubCityName,
                    'offset_days' => 0,
                ];
            }
        }
        unset($hub);

        ksort($grouped, SORT_NUMERIC);

        return $grouped;
    }
}

if (!function_exists('logistics_hub_build_config_from_db')) {
    /**
     * @return array<int,array{hub_city_id:int,hub_city:string,feeders:array<int,array<string,mixed>>}>
     */
    function logistics_hub_build_config_from_db(mysqli $conn): array
    {
        $sources = logistics_hub_fetch_db_rows($conn);
        $relations = isset($sources['relations']) && is_array($sources['relations']) ? $sources['relations'] : [];

        return logistics_hub_build_config_from_relations($relations);
    }
}

// merge helpers removed in favour of direct aggregation

if (!function_exists('logistics_hub_build_index')) {
    /**
     * @param array<int,array<string,mixed>> $config
     * @return array<string,array<string,mixed>>
     */
    function logistics_hub_build_index(array $config): array
    {
        $index = [];
        foreach ($config as $hubCityId => $hub) {
            if (!is_array($hub)) {
                continue;
            }

            $hubCityId = isset($hub['hub_city_id']) ? (int)$hub['hub_city_id'] : (int)$hubCityId;
            $hubCityName = isset($hub['hub_city']) ? (string)$hub['hub_city'] : '';
            $feeders = isset($hub['feeders']) && is_array($hub['feeders']) ? $hub['feeders'] : [];

            foreach ($feeders as $feeder) {
                if (!is_array($feeder)) {
                    continue;
                }

                $feederId = null;
                if (isset($feeder['feeder_city_id']) && $feeder['feeder_city_id'] !== null && $feeder['feeder_city_id'] !== '') {
                    $candidateId = (int)$feeder['feeder_city_id'];
                    if ($candidateId > 0) {
                        $feederId = $candidateId;
                    }
                }

                $feederCity = isset($feeder['feeder_city']) ? trim((string)$feeder['feeder_city']) : '';
                $offset = isset($feeder['offset_days']) ? (int)$feeder['offset_days'] : 0;

                $isHubCity = false;
                if ($feederId !== null) {
                    $isHubCity = $hubCityId > 0 && $feederId === $hubCityId;
                }
                if (!$isHubCity && $hubCityName !== '' && $feederCity !== '') {
                    $isHubCity = logistics_hub_normalize_city_key($feederCity) === logistics_hub_normalize_city_key($hubCityName);
                }

                $metadata = [
                    'hub_city_id' => $hubCityId,
                    'hub_city' => $hubCityName,
                    'feeder_city_id' => $feederId,
                    'feeder_city' => $feederCity,
                    'offset_days' => $offset,
                    'is_hub_city' => $isHubCity,
                ];

                if ($feederId !== null) {
                    $index['id:' . $feederId] = $metadata;
                }

                $normalizedCity = logistics_hub_normalize_city_key($feederCity);
                if ($normalizedCity !== '') {
                    $index['name:' . $normalizedCity] = $metadata;
                }
            }
        }

        return $index;
    }
}

if (!function_exists('logistics_hub_prime_cache')) {
    function logistics_hub_prime_cache(?mysqli $conn = null): void
    {
        $state =& logistics_hub_cache_state();
        if ($state['initialized']) {
            if ($state['has_db'] || $conn === null) {
                return;
            }
        }

        $config = [];
        $dbLoaded = false;

        $testRelations = [];
        if (isset($GLOBALS['logistics_hub_test_sources']) && is_array($GLOBALS['logistics_hub_test_sources'])) {
            $sources = $GLOBALS['logistics_hub_test_sources'];
            if (isset($sources['relations']) && is_array($sources['relations']) && !empty($sources['relations'])) {
                $testRelations = $sources['relations'];
            }
        }

        if (!empty($testRelations)) {
            $config = logistics_hub_build_config_from_relations($testRelations);
            if (!empty($config)) {
                $dbLoaded = true;
            }
        } elseif ($conn instanceof mysqli) {
            $config = logistics_hub_build_config_from_db($conn);
            if (!empty($config)) {
                $dbLoaded = true;
            }
        }

        if (!$dbLoaded) {
            $config = logistics_hub_build_config_from_file();
        }
        $index = logistics_hub_build_index($config);

        $state = [
            'config' => $config,
            'index' => $index,
            'initialized' => true,
            'has_db' => $dbLoaded,
        ];
    }
}

if (!function_exists('logistics_hub_get_config')) {
    function logistics_hub_get_config(): array
    {
        logistics_hub_prime_cache();
        $state = logistics_hub_cache_state();
        return $state['config'];
    }
}

if (!function_exists('logistics_hub_get_city_index')) {
    function logistics_hub_get_city_index(): array
    {
        logistics_hub_prime_cache();
        $state = logistics_hub_cache_state();
        return $state['index'];
    }
}

if (!function_exists('logistics_hub_get_metadata_by_city')) {
    function logistics_hub_get_metadata_by_city($city): ?array
    {
        $index = logistics_hub_get_city_index();
        $metadata = null;

        if (is_int($city)) {
            $cityId = $city;
        } elseif (is_string($city)) {
            $trimmedCity = trim($city);
            if ($trimmedCity !== '' && preg_match('/^-?\d+$/', $trimmedCity)) {
                $cityId = (int)$trimmedCity;
            } else {
                $cityId = null;
            }
        } else {
            $cityId = null;
        }

        if ($cityId !== null) {
            if ($cityId !== 0) {
                $idKey = 'id:' . $cityId;
                if (isset($index[$idKey])) {
                    $metadata = $index[$idKey];
                }
            }
        }

        if ($metadata === null) {
            $normalized = logistics_hub_normalize_city_key($city);
            if ($normalized === '') {
                return null;
            }

            $nameKey = 'name:' . $normalized;
            if (!isset($index[$nameKey])) {
                return null;
            }

            $metadata = $index[$nameKey];
        }

        $metadata['requested_city'] = trim((string)$city);
        return $metadata;
    }
}

if (!function_exists('logistics_hub_collect_metadata_for_cities')) {
    function logistics_hub_collect_metadata_for_cities(array $cities): array
    {
        $result = [];
        foreach ($cities as $city) {
            $cityText = trim((string)$city);
            if ($cityText === '') {
                continue;
            }
            $meta = logistics_hub_get_metadata_by_city($cityText);
            if ($meta !== null) {
                $result[$cityText] = $meta;
            }
        }
        return $result;
    }
}

if (!function_exists('logistics_hub_pick_primary_metadata')) {
    function logistics_hub_pick_primary_metadata(array $cities)
    {
        foreach ($cities as $city) {
            $meta = logistics_hub_get_metadata_by_city($city);
            if ($meta !== null) {
                return $meta;
            }
        }
        return null;
    }
}

if (!function_exists('logistics_hub_get_metadata_by_id')) {
    function logistics_hub_get_metadata_by_id($hubId): ?array
    {
        if (is_int($hubId)) {
            $hubCityId = $hubId;
        } elseif (is_string($hubId)) {
            $trimmed = trim($hubId);
            if ($trimmed === '') {
                return null;
            }

            if (preg_match('/^city:(-?\d+)$/i', $trimmed, $matches) === 1) {
                $hubCityId = (int)$matches[1];
            } elseif (preg_match('/^-?\d+$/', $trimmed) === 1) {
                $hubCityId = (int)$trimmed;
            } else {
                return null;
            }
        } else {
            return null;
        }

        $config = logistics_hub_get_config();
        if (!isset($config[$hubCityId]) || !is_array($config[$hubCityId])) {
            return null;
        }

        $hub = $config[$hubCityId];
        $feeders = isset($hub['feeders']) && is_array($hub['feeders']) ? $hub['feeders'] : [];

        return [
            'hub_city_id' => $hubCityId,
            'hub_city' => $hub['hub_city'] ?? '',
            'feeders' => $feeders,
        ];
    }
}
