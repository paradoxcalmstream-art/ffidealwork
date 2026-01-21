<?php
require_once 'auth_helper.php';
require_once 'print_config.php';

requireLogin();
requireRole(['admin', 'manager', 'system']);

header('Content-Type: application/json; charset=utf-8');

$branches = defined('PRINT_BRANCHES') ? PRINT_BRANCHES : [];
$defaultBranch = defined('PRINT_BRANCH_DEFAULT') ? PRINT_BRANCH_DEFAULT : null;
$role = $_SESSION['role'] ?? null;

if (empty($branches)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не сконфигурированы серверы печати по филиалам.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$activeBranchCode = $_SESSION['branch'] ?? $defaultBranch ?? array_key_first($branches);

$overrideBranch = null;
if (array_key_exists('branch', $_POST)) {
    $requestedBranch = trim((string)$_POST['branch']);
    if ($requestedBranch !== '') {
        $allowedOverrideRoles = ['admin', 'manager', 'system'];
        if (!in_array($role, $allowedOverrideRoles, true)) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Недостаточно прав для выбора филиала печати.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $overrideBranch = $requestedBranch;
    }
}

if ($overrideBranch !== null) {
    $activeBranchCode = $overrideBranch;
}

if (!isset($branches[$activeBranchCode])) {
    if ($overrideBranch !== null) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Выбран неизвестный филиал печати.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $activeBranchCode = $defaultBranch ?? array_key_first($branches);
}

if (!isset($branches[$activeBranchCode])) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не найден конфиг для филиала печати.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$activeBranch = $branches[$activeBranchCode];

if (empty($activeBranch['service_url']) || empty($activeBranch['token'])) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Настройки сервера печати для выбранного филиала не заполнены.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$serviceUrl = rtrim($activeBranch['service_url'], '/');
$serviceToken = $activeBranch['token'];
$branchDetails = [
    'code' => $activeBranchCode,
    'title' => $activeBranch['title'] ?? $activeBranchCode,
    'service_url' => $activeBranch['service_url'],
    'is_default' => $activeBranchCode === ($defaultBranch ?? ''),
];

$type = $_POST['type'] ?? $_GET['type'] ?? '';

try {
    if ($type === 'file') {
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Файл не загружен');
        }
        $ch = curl_init($serviceUrl . '/print/file');
        $cfile = new CURLFile($_FILES['file']['tmp_name'], 'application/pdf', $_FILES['file']['name']);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, ['file' => $cfile]);
    } elseif ($type === 'text') {
        $text = trim($_POST['text'] ?? '');
        if ($text === '') {
            throw new Exception('Текст пустой');
        }
        $payload = [
            'text' => $text,
        ];
        if (isset($_POST['encoding']) && $_POST['encoding'] !== '') {
            $payload['encoding'] = $_POST['encoding'];
        }
        if (isset($_POST['cut']) && $_POST['cut'] !== '') {
            $payload['cut'] = $_POST['cut'];
        }
        $ch = curl_init($serviceUrl . '/print/text');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    } elseif ($type === 'status') {
        $ch = curl_init($serviceUrl . '/status');
        curl_setopt($ch, CURLOPT_HTTPGET, true);
    } else {
        throw new Exception('Некорректный тип запроса');
    }

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, PRINT_SERVICE_TIMEOUT);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-Auth-Token: ' . $serviceToken,
    ]);
    $response = curl_exec($ch);
    if ($response === false) {
        throw new Exception(curl_error($ch));
    }
    $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($statusCode < 200 || $statusCode >= 300) {
        $message = "Сервер печати вернул код {$statusCode}";
        if ($statusCode === 401 || $statusCode === 403) {
            $message = 'Не удалось авторизоваться на сервере печати';
        }
        throw new Exception($message);
    }

    $data = json_decode($response, true);
    if (!$data) {
        throw new Exception('Некорректный ответ сервера печати');
    }

    $result = [
        'success' => !empty($data['success']),
        'message' => $data['message'] ?? ''
    ];

    if (array_key_exists('ready', $data)) {
        $result['ready'] = (bool)$data['ready'];
    }

    $result['details'] = isset($data['details']) && is_array($data['details'])
        ? $data['details']
        : [];

    $result['details']['branch'] = $branchDetails;

    echo json_encode($result);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
