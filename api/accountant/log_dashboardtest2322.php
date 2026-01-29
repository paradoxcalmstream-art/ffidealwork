<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

session_start();

if (!isset($_SESSION['role'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Доступ запрещён']);
    return;
}

requireRole(['admin', 'manager']);

header('Content-Type: application/json; charset=utf-8');

$rawInput = file_get_contents('php://input');
$payload = json_decode($rawInput ?? '', true);

if (!is_array($payload)) {
    $payload = ['raw' => $rawInput];
}

$logFile = __DIR__ . '/../../logs/dashboardtest2322.log';
$logRecord = [
    'timestamp' => date('c'),
    'user_id'   => $_SESSION['user_id'] ?? null,
    'role'      => $_SESSION['role'] ?? null,
    'ip'        => $_SERVER['REMOTE_ADDR'] ?? 'CLI',
    'event'     => $payload['event'] ?? 'unknown',
    'method'    => $payload['method'] ?? null,
    'args'      => $payload['args'] ?? null,
    'result'    => $payload['result'] ?? null,
    'error'     => $payload['error'] ?? null,
    'stack'     => $payload['stack'] ?? null,
    'duration'  => $payload['duration_ms'] ?? null,
    'meta'      => [
        'page'      => $payload['page'] ?? null,
        'timestamp' => $payload['timestamp'] ?? null,
        'status'    => $payload['status'] ?? null,
    ],
];

$encoded = json_encode($logRecord, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
file_put_contents($logFile, $encoded . PHP_EOL, FILE_APPEND);

echo json_encode(['success' => true]);
