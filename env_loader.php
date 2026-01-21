<?php
/**
 * Загрузчик переменных окружения из .env файла
 */

function load_env($file = __DIR__ . '/.env') {
    if (!file_exists($file)) {
        throw new Exception('.env file not found');
    }

    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        // Пропускаем комментарии
        if (strpos(trim($line), '#') === 0) {
            continue;
        }

        // Парсим KEY=VALUE
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // Убираем кавычки
            $value = trim($value, '"\'');

            // Устанавливаем переменную окружения
            if (!array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $value;
                putenv("$key=$value");
            }
        }
    }
}

function env($key, $default = null) {
    return $_ENV[$key] ?? getenv($key) ?: $default;
}

// Автоматически загружаем при подключении файла
load_env();
