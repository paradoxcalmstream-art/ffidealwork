<?php
require_once 'auth_helper.php';

requireLogin();
requireRole(['admin', 'manager', 'system', 'receiver']);

header('Content-Type: application/json; charset=utf-8');

$defaultBranch = defined('PRINT_BRANCH_DEFAULT') ? PRINT_BRANCH_DEFAULT : 'main';

$branch = $_POST['branch'] ?? ($_SESSION['branch'] ?? $defaultBranch);
$branch = trim((string) $branch);
if ($branch === '') {
    $branch = $defaultBranch;
}

$sourceRaw = $_POST['source'] ?? 'manual';
$source = preg_replace('/[^0-9a-z_\-]+/i', '_', (string) $sourceRaw);
$source = trim($source, '_-');
if ($source === '') {
    $source = 'print';
}
if (strlen($source) > 40) {
    $source = substr($source, 0, 40);
    $source = trim($source, '_-');
    if ($source === '') {
        $source = 'print';
    }
}

$fileInfo = null;
if (isset($_FILES['pdf']) && is_array($_FILES['pdf'])) {
    $fileInfo = $_FILES['pdf'];
} elseif (isset($_FILES['file']) && is_array($_FILES['file'])) {
    $fileInfo = $_FILES['file'];
}

if ($fileInfo === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Не передан PDF-файл'], JSON_UNESCAPED_UNICODE);
    exit;
}

$fileError = $fileInfo['error'] ?? UPLOAD_ERR_NO_FILE;
if ($fileError !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Ошибка загрузки файла'], JSON_UNESCAPED_UNICODE);
    exit;
}

$tmpPath = $fileInfo['tmp_name'] ?? '';
if (!is_uploaded_file($tmpPath)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Некорректный файл'], JSON_UNESCAPED_UNICODE);
    exit;
}

$storageDir = realpath(__DIR__ . '/bridge/bridge/data');
if ($storageDir === false) {
    $storageDir = __DIR__ . '/bridge/bridge/data';
}

$pdfDir = $storageDir . '/queued_prints';
if (!is_dir($pdfDir) && !mkdir($pdfDir, 0775, true)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось создать каталог для печати'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $fileName = $source . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.pdf';
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось сгенерировать имя файла'], JSON_UNESCAPED_UNICODE);
    exit;
}

$targetPath = $pdfDir . '/' . $fileName;
if (!move_uploaded_file($tmpPath, $targetPath)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось сохранить файл'], JSON_UNESCAPED_UNICODE);
    exit;
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
$relativePath = '/bridge/bridge/data/queued_prints/' . $fileName;
$pdfUrl = $scheme . '://' . $host . $relativePath;

$queueDir = $storageDir;
$queueFile = $queueDir . '/queue.json';
if (!is_dir($queueDir) && !mkdir($queueDir, 0775, true)) {
    unlink($targetPath);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось подготовить очередь'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!file_exists($queueFile) && file_put_contents($queueFile, '[]') === false) {
    unlink($targetPath);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось инициализировать очередь'], JSON_UNESCAPED_UNICODE);
    exit;
}

$text = 'PDF:' . $pdfUrl;

$retry = 0;
$success = false;
while ($retry < 3 && !$success) {
    $handle = fopen($queueFile, 'c+');
    if (!$handle) {
        $retry++;
        usleep(50000);
        continue;
    }

    flock($handle, LOCK_EX);
    $content = stream_get_contents($handle);
    $queue = $content ? json_decode($content, true) : [];
    if (!is_array($queue)) {
        $queue = [];
    }
    $queue[] = [
        'ts' => time(),
        'branch' => $branch,
        'text' => $text,
        'source' => $source,
    ];
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($queue, JSON_UNESCAPED_UNICODE));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    $success = true;
}

if (!$success) {
    unlink($targetPath);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось добавить задание в очередь'], JSON_UNESCAPED_UNICODE);
    exit;
}

$response = [
    'success' => true,
    'queued' => true,
    'url' => $pdfUrl,
    'message' => 'Документ поставлен в очередь печати.',
];

echo json_encode($response, JSON_UNESCAPED_UNICODE);
exit;