<?php
// Конфигурация удалённого сервера печати
// Укажите URL и токен авторизации для каждого филиала.
// URL не должен заканчиваться символом "/".

const PRINT_BRANCHES = [
    'khasavyurt' => [
        'title' => 'Хасавюрт',
        'service_url' => 'http://178.213.25.99:5000',
        'token' => '9f1e3c4a-6b2d-4a5e-b3c2-1d7f9a8b0c2d',
    ],
    'makhachkala' => [
        'title' => 'Махачкала',
        'service_url' => 'http://178.213.25.99:5001',
        'token' => 'c2f67d2c-0a54-4e55-b9c2-66f9b8a1d3e4',
    ],
];

const PRINT_BRANCH_DEFAULT = 'khasavyurt';

define('PRINT_SERVICE_TIMEOUT', 15); // секунд ожидания ответа сервера печати

// Обратная совместимость со старой конфигурацией, если она используется в других скриптах.
if (!defined('PRINT_SERVICE_URL')) {
    $defaultBranch = PRINT_BRANCHES[PRINT_BRANCH_DEFAULT] ?? [];
    if (!empty($defaultBranch['service_url'])) {
        define('PRINT_SERVICE_URL', $defaultBranch['service_url']);
    }
}

if (!defined('PRINT_SERVICE_TOKEN')) {
    $defaultBranch = PRINT_BRANCHES[PRINT_BRANCH_DEFAULT] ?? [];
    if (!empty($defaultBranch['token'])) {
        define('PRINT_SERVICE_TOKEN', $defaultBranch['token']);
    }
}
