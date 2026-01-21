<?php
require_once '../session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

$DEFAULT_BRANCH = 'main';

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Доступ запрещён']);
    exit;
}

if (!isset($_FILES['pdf']) || !is_array($_FILES['pdf'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Не передан PDF-файл']);
    exit;
}

$fileError = $_FILES['pdf']['error'] ?? UPLOAD_ERR_NO_FILE;
if ($fileError !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Ошибка загрузки файла']);
    exit;
}

$tmpPath = $_FILES['pdf']['tmp_name'];
if (!is_uploaded_file($tmpPath)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Некорректный файл']);
    exit;
}

$storageDir = realpath(__DIR__ . '/../bridge/bridge/data');
if ($storageDir === false) {
    $storageDir = __DIR__ . '/../bridge/bridge/data';
}
$pdfDir = $storageDir . '/fbs_prints';
if (!is_dir($pdfDir) && !mkdir($pdfDir, 0775, true)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось создать каталог для печати']);
    exit;
}

try {
    $fileName = 'fbs_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.pdf';
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось сгенерировать имя файла']);
    exit;
}

$targetPath = $pdfDir . '/' . $fileName;
if (!move_uploaded_file($tmpPath, $targetPath)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось сохранить файл']);
    exit;
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
$relativePath = '/bridge/bridge/data/fbs_prints/' . $fileName;
$pdfUrl = $scheme . '://' . $host . $relativePath;

$queueDir = $storageDir;
$queueFile = $queueDir . '/queue.json';
if (!is_dir($queueDir) && !mkdir($queueDir, 0775, true)) {
    unlink($targetPath);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось подготовить очередь']);
    exit;
}
if (!file_exists($queueFile) && file_put_contents($queueFile, '[]') === false) {
    unlink($targetPath);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось инициализировать очередь']);
    exit;
}

$text = 'PDF:' . $pdfUrl;
$branch = $_POST['branch'] ?? ($_SESSION['branch'] ?? $DEFAULT_BRANCH);
$branch = trim((string) $branch);
if ($branch === '') {
    $branch = $DEFAULT_BRANCH;
}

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
    $queue[] = ['ts' => time(), 'branch' => $branch, 'text' => $text];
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
    echo json_encode(['success' => false, 'message' => 'Не удалось добавить задание в очередь']);
    exit;
}

echo json_encode(['success' => true, 'url' => $pdfUrl]);