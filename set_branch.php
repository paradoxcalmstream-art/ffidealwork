<?php
require_once __DIR__ . '/session_init.php';
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$role = $_SESSION['role'] ?? null;
// Разрешаем смену филиала для админов, менеджеров и приёмщиков
$canChange = in_array($role, ['admin', 'manager', 'receiver'], true);
// Дополнительная проверка: если пользователь авторизован и роль receiver, разрешаем смену
if (!$canChange && isset($_SESSION['user_id']) && $role === 'receiver') {
    $canChange = true;
}

if (!$canChange) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Недостаточно прав для смены филиала.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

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

if (empty($branches)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Список филиалов пуст.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawInput = file_get_contents('php://input');
$payload = [];
if ($rawInput !== false && $rawInput !== '') {
    $decoded = json_decode($rawInput, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $payload = $decoded;
    }
}

$branchCode = $payload['branch'] ?? ($_POST['branch'] ?? null);
$branchCode = is_string($branchCode) ? trim($branchCode) : '';

if ($branchCode === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Не указан код филиала.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($branches[$branchCode])) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Филиал не найден.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$_SESSION['branch'] = $branchCode;

$options = [];
foreach ($branches as $code => $branch) {
    $normalizedCode = $branch['code'] ?? $code;
    $options[] = [
        'code' => $normalizedCode,
        'name' => $branch['name'] ?? $normalizedCode,
        'default_city' => $branch['default_city'] ?? ($branch['name'] ?? $normalizedCode),
    ];
}

$current = $branches[$branchCode];
$currentBranch = [
    'code' => $current['code'] ?? $branchCode,
    'name' => $current['name'] ?? ($current['code'] ?? $branchCode),
    'default_city' => $current['default_city'] ?? ($current['name'] ?? $branchCode),
];

echo json_encode([
    'success' => true,
    'branch' => $currentBranch,
    'options' => $options,
], JSON_UNESCAPED_UNICODE);
