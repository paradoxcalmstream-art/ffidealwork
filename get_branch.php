<?php
require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/print_config.php';
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$role = $_SESSION['role'] ?? null;

$configPath = __DIR__ . '/branch_config.php';
if (!file_exists($configPath)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Конфигурация филиалов не найдена.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$config = require $configPath;
$branches = $config['branches'] ?? [];
$printBranches = defined('PRINT_BRANCHES') ? PRINT_BRANCHES : [];
$printDefault = defined('PRINT_BRANCH_DEFAULT') ? PRINT_BRANCH_DEFAULT : null;

if (empty($branches)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Список филиалов пуст.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$defaultCode = $config['default'] ?? array_key_first($branches);
// Разрешаем смену филиала для админов, менеджеров и приёмщиков
$canChange = in_array($role, ['admin', 'manager', 'receiver'], true);
// Дополнительная проверка: если пользователь авторизован и роль receiver, разрешаем смену
if (!$canChange && isset($_SESSION['user_id']) && $role === 'receiver') {
    $canChange = true;
}

$sessionBranch = $_SESSION['branch'] ?? $defaultCode;

if (!isset($branches[$sessionBranch])) {
    $sessionBranch = $defaultCode;
}

if (!$canChange) {
    $sessionBranch = $defaultCode;
}

$_SESSION['branch'] = $sessionBranch;

$options = [];
foreach ($branches as $code => $branch) {
    $normalizedCode = $branch['code'] ?? $code;
    $printConfig = $printBranches[$normalizedCode] ?? null;
    $options[] = [
        'code' => $normalizedCode,
        'name' => $branch['name'] ?? $normalizedCode,
        'default_city' => $branch['default_city'] ?? ($branch['name'] ?? $normalizedCode),
        'supports_printing' => $printConfig !== null,
        'print_title' => $printConfig['title'] ?? null,
        'print_service_url' => $printConfig['service_url'] ?? null,
    ];
}

$current = $branches[$sessionBranch] ?? [];
$currentCode = $current['code'] ?? $sessionBranch;
$currentBranch = [
    'code' => $currentCode,
    'name' => $current['name'] ?? $currentCode,
    'default_city' => $current['default_city'] ?? ($current['name'] ?? $currentCode),
    'print' => isset($printBranches[$currentCode]) ? [
        'title' => $printBranches[$currentCode]['title'] ?? $currentCode,
        'service_url' => $printBranches[$currentCode]['service_url'] ?? null,
        'is_default' => $currentCode === $printDefault,
    ] : null,
];

$printOptions = [];
foreach ($printBranches as $code => $printBranch) {
    $printOptions[] = [
        'code' => $code,
        'title' => $printBranch['title'] ?? $code,
        'service_url' => $printBranch['service_url'] ?? null,
        'is_default' => $code === $printDefault,
    ];
}

echo json_encode([
    'success' => true,
    'branch' => $currentBranch,
    'options' => $options,
    'can_change' => $canChange,
    'print_branches' => $printOptions,
], JSON_UNESCAPED_UNICODE);
