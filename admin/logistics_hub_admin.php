<?php

const ADMIN_HUB_OFFSET_MIN = -14;
const ADMIN_HUB_OFFSET_MAX = 14;

/**
 * @param mixed $value
 * @return string[]
 */
function admin_logistics_hub_normalize_aliases($value): array
{
    if ($value === null) {
        return [];
    }

    if (is_array($value)) {
        $result = [];
        foreach ($value as $item) {
            foreach (admin_logistics_hub_normalize_aliases($item) as $alias) {
                $result[] = $alias;
            }
        }
        return $result;
    }

    if (is_string($value)) {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return [];
        }
        $decoded = json_decode($trimmed, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return admin_logistics_hub_normalize_aliases($decoded);
        }
        return [$trimmed];
    }

    if (is_scalar($value)) {
        return [(string)$value];
    }

    return [];
}

/**
 * @param mixed $value
 */
function admin_logistics_hub_value_to_bool($value): bool
{
    if (is_bool($value)) {
        return $value;
    }

    if (is_int($value) || is_float($value)) {
        return (int)$value !== 0;
    }

    if ($value === null) {
        return false;
    }

    $text = mb_strtolower(trim((string)$value), 'UTF-8');
    if ($text === '') {
        return false;
    }

    return !in_array($text, ['0', 'false', 'no', 'off', 'inactive', 'disabled'], true);
}

function admin_logistics_hub_validate_offset(int $offset): void
{
    if ($offset < ADMIN_HUB_OFFSET_MIN || $offset > ADMIN_HUB_OFFSET_MAX) {
        throw new InvalidArgumentException(
            sprintf('Смещение должно быть в диапазоне от %d до %d.', ADMIN_HUB_OFFSET_MIN, ADMIN_HUB_OFFSET_MAX)
        );
    }
}

function admin_logistics_hub_assert_not_self_feeder(int $hubCityId, int $feederCityId): void
{
    if ($hubCityId > 0 && $feederCityId > 0 && $hubCityId === $feederCityId) {
        throw new InvalidArgumentException('Нельзя добавить хаб как собственный фидер.');
    }
}

/**
 * @param array<int,array<string,mixed>> $rows
 * @return array<int,array{hub_city_id:int,hub_city_name:string|null,feeders:array<int,array{feeder_city_id:int,feeder_city_name:string|null,offset_days:int}>}>
 */
function admin_logistics_hub_build_response(array $rows): array
{
    $hubs = [];

    foreach ($rows as $row) {
        $hubCityId = isset($row['hub_city_id']) ? (int)$row['hub_city_id'] : 0;
        if ($hubCityId <= 0) {
            continue;
        }

        if (!isset($hubs[$hubCityId])) {
            $hubCityName = isset($row['hub_city_name']) ? (string)$row['hub_city_name'] : null;
            $hubs[$hubCityId] = [
                'hub_city_id' => $hubCityId,
                'hub_city_name' => $hubCityName,
                'feeders' => [],
            ];
        }

        $feederCityId = isset($row['feeder_city_id']) ? (int)$row['feeder_city_id'] : 0;
        if ($feederCityId <= 0) {
            continue;
        }

        $feederCityName = isset($row['feeder_city_name']) ? (string)$row['feeder_city_name'] : null;
        $hubs[$hubCityId]['feeders'][$feederCityId] = [
            'feeder_city_id' => $feederCityId,
            'feeder_city_name' => $feederCityName,
            'offset_days' => isset($row['offset_days']) ? (int)$row['offset_days'] : 0,
        ];
    }

    foreach ($hubs as &$hub) {
        $feeders = array_values($hub['feeders']);
        usort($feeders, static function (array $a, array $b): int {
            $nameA = isset($a['feeder_city_name']) ? (string)$a['feeder_city_name'] : '';
            $nameB = isset($b['feeder_city_name']) ? (string)$b['feeder_city_name'] : '';
            $cmp = strnatcasecmp($nameA, $nameB);
            if ($cmp !== 0) {
                return $cmp;
            }
            return $a['feeder_city_id'] <=> $b['feeder_city_id'];
        });
        $hub['feeders'] = $feeders;
    }
    unset($hub);

    uasort($hubs, static function (array $a, array $b): int {
        $nameA = isset($a['hub_city_name']) ? (string)$a['hub_city_name'] : '';
        $nameB = isset($b['hub_city_name']) ? (string)$b['hub_city_name'] : '';
        $cmp = strnatcasecmp($nameA, $nameB);
        if ($cmp !== 0) {
            return $cmp;
        }
        return $a['hub_city_id'] <=> $b['hub_city_id'];
    });

    return array_values($hubs);
}

