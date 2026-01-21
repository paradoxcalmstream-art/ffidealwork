<?php
// payment_methods.php
// Утилиты для проверки доступности методов оплаты по городам.

require_once __DIR__ . '/db_connection.php';

if (!function_exists('payment_methods_normalize_city_key')) {
    function payment_methods_normalize_city_key(string $value): string
    {
        $normalized = str_replace('ё', 'е', $value);
        $normalized = mb_strtolower($normalized, 'UTF-8');
        $normalized = preg_replace('/\s+/u', ' ', $normalized);
        return trim($normalized);
    }
}

if (!function_exists('payment_methods_resolve_city')) {
    /**
     * Возвращает массив с id и именем города или null, если найти не удалось.
     * @return array{id:int,name:string}|null
     */
    function payment_methods_resolve_city(mysqli $conn, string $cityValue): ?array
    {
        $normalized = payment_methods_normalize_city_key($cityValue);
        if ($normalized === '') {
            return null;
        }

        if (ctype_digit($normalized)) {
            $cityId = (int)$normalized;
            $stmtById = $conn->prepare('SELECT id, name FROM cities WHERE id = ? LIMIT 1');
            if ($stmtById) {
                $stmtById->bind_param('i', $cityId);
                if ($stmtById->execute()) {
                    $result = $stmtById->get_result();
                    $row = $result ? $result->fetch_assoc() : false;
                    if ($result instanceof mysqli_result) {
                        $result->free();
                    }
                    $stmtById->close();

                    if (is_array($row) && isset($row['id'])) {
                        return [
                            'id' => (int)$row['id'],
                            'name' => (string)$row['name'],
                        ];
                    }
                } else {
                    $stmtById->close();
                }
            }
        }

        $stmtAlias = $conn->prepare(
            'SELECT c.id, c.name '
            . 'FROM city_aliases AS ca '
            . 'INNER JOIN cities AS c ON c.id = ca.city_id '
            . 'WHERE LOWER(REPLACE(TRIM(ca.alias), "ё", "е")) = ? '
            . 'LIMIT 1'
        );
        if ($stmtAlias) {
            $stmtAlias->bind_param('s', $normalized);
            if ($stmtAlias->execute()) {
                $result = $stmtAlias->get_result();
                $row = $result ? $result->fetch_assoc() : false;
                if ($result instanceof mysqli_result) {
                    $result->free();
                }
                $stmtAlias->close();

                if (is_array($row) && isset($row['id'])) {
                    return [
                        'id' => (int)$row['id'],
                        'name' => (string)$row['name'],
                    ];
                }
            } else {
                $stmtAlias->close();
            }
        }

        $stmtCity = $conn->prepare('SELECT id, name FROM cities WHERE LOWER(REPLACE(TRIM(name), "ё", "е")) = ? LIMIT 1');
        if ($stmtCity) {
            $stmtCity->bind_param('s', $normalized);
            if ($stmtCity->execute()) {
                $result = $stmtCity->get_result();
                $row = $result ? $result->fetch_assoc() : false;
                if ($result instanceof mysqli_result) {
                    $result->free();
                }
                $stmtCity->close();

                if (is_array($row) && isset($row['id'])) {
                    return [
                        'id' => (int)$row['id'],
                        'name' => (string)$row['name'],
                    ];
                }
            } else {
                $stmtCity->close();
            }
        }

        return null;
    }
}

if (!function_exists('payment_methods_is_sbp_globally_enabled')) {
    function payment_methods_is_sbp_globally_enabled(mysqli $conn): bool
    {
        $stmt = $conn->prepare('SELECT `value` FROM settings WHERE name = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $settingName = 'tochka_sbp_enabled';
        $stmt->bind_param('s', $settingName);
        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }
        $stmt->bind_result($value);
        $hasRow = $stmt->fetch();
        $stmt->close();

        if (!$hasRow) {
            return false;
        }

        return (int)$value === 1;
    }
}

if (!function_exists('payment_methods_is_sbp_allowed_for_city')) {
    function payment_methods_is_sbp_allowed_for_city(mysqli $conn, ?int $cityId): bool
    {
        if ($cityId === null || $cityId <= 0) {
            return false;
        }

        $tableExists = false;
        if ($result = $conn->query("SHOW TABLES LIKE 'city_payment_methods'")) {
            $tableExists = $result->num_rows > 0;
            $result->close();
        }

        if (!$tableExists) {
            return false;
        }

        $stmt = $conn->prepare('SELECT sbp_enabled FROM city_payment_methods WHERE city_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $cityId);
            if ($stmt->execute()) {
                $result = $stmt->get_result();
                $row = $result ? $result->fetch_assoc() : false;
                if ($result instanceof mysqli_result) {
                    $result->free();
                }
                $stmt->close();

                if (is_array($row) && array_key_exists('sbp_enabled', $row)) {
                    return (int)$row['sbp_enabled'] === 1;
                }
            } else {
                $stmt->close();
            }
        }

        return true;
    }
}

if (!function_exists('payment_methods_get_available_for_city')) {
    /**
     * @return array{city_id:int|null, sbp_enabled:bool, methods:string[]}
     */
    function payment_methods_get_available_for_city(mysqli $conn, string $cityValue): array
    {
        $resolved = payment_methods_resolve_city($conn, $cityValue);
        $cityId = $resolved['id'] ?? null;

        $globalSbp = payment_methods_is_sbp_globally_enabled($conn);
        $citySbp   = payment_methods_is_sbp_allowed_for_city($conn, $cityId);
        $sbpEnabled = $globalSbp && $citySbp;

        $methods = ['cash'];
        if ($sbpEnabled) {
            $methods[] = 'sbp';
        }

        return [
            'city_id' => $cityId,
            'sbp_enabled' => $sbpEnabled,
            'methods' => $methods,
        ];
    }
}
