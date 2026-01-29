<?php
/**
 * Helper функции для работы с базой данных
 * Обработка ошибки MySQL 1615 (Prepared statement needs to be re-prepared)
 */

if (!function_exists('executeWithRetry')) {
    /**
     * Выполняет prepared statement с обработкой ошибки 1615.
     * 
     * @param mysqli $conn Соединение с БД
     * @param string $sql SQL запрос
     * @param string $types Типы параметров для bind_param (например, "ssi")
     * @param array $params Массив параметров для bind_param
     * @param int $maxAttempts Максимальное количество попыток (по умолчанию 3)
     * @return mysqli_stmt|false Возвращает statement при успехе, false при ошибке
     */
    function executeWithRetry(mysqli $conn, string $sql, string $types = '', array $params = [], int $maxAttempts = 3): mysqli_stmt|false {
        $stmt = null;
        
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            // Закрываем предыдущий statement, если он был
            if ($stmt) {
                $stmt->close();
            }
            
            // Подготавливаем statement
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                // Если это последняя попытка - возвращаем false
                if ($attempt === $maxAttempts - 1) {
                    return false;
                }
                // Иначе продолжаем цикл
                continue;
            }
            
            // Привязываем параметры, если они есть
            if ($types !== '' && !empty($params)) {
                $refs = [];
                foreach ($params as $i => $value) {
                    $refs[$i] = &$params[$i];
                }
                $stmt->bind_param($types, ...$refs);
            }
            
            // Выполняем statement
            if ($stmt->execute()) {
                return $stmt;
            }
            
            // Проверяем ошибку 1615
            if ($stmt->errno == 1615) {
                // Если это не последняя попытка - продолжаем цикл
                if ($attempt < $maxAttempts - 1) {
                    continue;
                }
                // Если это последняя попытка - возвращаем false
                return false;
            }
            
            // Другая ошибка - возвращаем false
            return false;
        }
        
        return false;
    }
}

if (!function_exists('executeWithRetryAndFallback')) {
    /**
     * Выполняет prepared statement с обработкой ошибки 1615 и fallback на обычный запрос.
     * 
     * @param mysqli $conn Соединение с БД
     * @param string $sql SQL запрос с плейсхолдерами
     * @param string $types Типы параметров для bind_param
     * @param array $params Массив параметров для bind_param
     * @param callable|null $fallbackFn Функция для создания fallback SQL запроса
     * @param int $maxAttempts Максимальное количество попыток (по умолчанию 3)
     * @return mysqli_stmt|bool Возвращает statement при успехе, результат fallback или false при ошибке
     */
    function executeWithRetryAndFallback(
        mysqli $conn,
        string $sql,
        string $types = '',
        array $params = [],
        ?callable $fallbackFn = null,
        int $maxAttempts = 3
    ): mysqli_stmt|bool {
        $stmt = null;
        
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($stmt) {
                $stmt->close();
            }
            
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                if ($attempt === $maxAttempts - 1) {
                    // Последняя попытка - используем fallback
                    if ($fallbackFn !== null) {
                        return $fallbackFn($conn);
                    }
                    return false;
                }
                continue;
            }
            
            if ($types !== '' && !empty($params)) {
                $refs = [];
                foreach ($params as $i => $value) {
                    $refs[$i] = &$params[$i];
                }
                $stmt->bind_param($types, ...$refs);
            }
            
            if ($stmt->execute()) {
                return $stmt;
            }
            
            // Проверяем ошибку 1615
            if ($stmt->errno == 1615) {
                if ($attempt === $maxAttempts - 1) {
                    // Последняя попытка - используем fallback
                    $stmt->close();
                    $stmt = null;
                    if ($fallbackFn !== null) {
                        return $fallbackFn($conn);
                    }
                    return false;
                }
                continue;
            }
            
            // Другая ошибка
            if ($attempt === $maxAttempts - 1) {
                if ($fallbackFn !== null) {
                    $stmt->close();
                    return $fallbackFn($conn);
                }
                return false;
            }
        }
        
        return false;
    }
}
