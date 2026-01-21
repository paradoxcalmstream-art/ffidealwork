<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../db_connection.php';
session_start();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Метод не поддерживается.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$adminId = $_SESSION['admin_id'] ?? $_SESSION['user_id'] ?? null;
if (!$adminId) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Требуется авторизация администратора.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

if (!is_array($data) || (empty($data) && stripos($contentType, 'application/json') === false)) {
    $data = $_POST;
}

$title = isset($data['title']) ? trim((string)$data['title']) : '';
$description = isset($data['description']) ? trim((string)$data['description']) : '';
$details = isset($data['details']) ? trim((string)$data['details']) : '';
$contact = isset($data['contact']) ? trim((string)$data['contact']) : '';
$currentUrl = isset($data['current_url']) ? trim((string)$data['current_url']) : '';
$activeSection = isset($data['active_section']) ? trim((string)$data['active_section']) : '';
$activeTab = isset($data['active_tab']) ? trim((string)$data['active_tab']) : '';
$elementSelector = isset($data['element_selector']) ? trim((string)$data['element_selector']) : '';
$elementLabel = isset($data['element_label']) ? trim((string)$data['element_label']) : '';
$comment = isset($data['comment']) ? trim((string)$data['comment']) : '';

$sessionContact = '';

if (isset($_SESSION['improvement_contact']) && is_string($_SESSION['improvement_contact'])) {
    $sessionContact = trim($_SESSION['improvement_contact']);
}

if ($sessionContact === '') {
    $contactStmt = $conn->prepare('SELECT email, phone FROM usersff WHERE id = ? LIMIT 1');
    if ($contactStmt) {
        $adminIdInt = (int)$adminId;
        $contactStmt->bind_param('i', $adminIdInt);
        if ($contactStmt->execute()) {
            $res = $contactStmt->get_result();
            if ($res) {
                $row = $res->fetch_assoc();
                $email = isset($row['email']) ? trim((string)$row['email']) : '';
                $phone = isset($row['phone']) ? trim((string)$row['phone']) : '';
                $sessionContact = $email !== '' ? $email : $phone;
            }
            if ($res instanceof mysqli_result) {
                $res->free();
            }
        }
        $contactStmt->close();
    }
}

if ($sessionContact !== '') {
    $_SESSION['improvement_contact'] = $sessionContact;
}

if ($description === '' && $details !== '') {
    $description = $details;
}

$currentUrl = $currentUrl !== '' ? $currentUrl : null;
$activeSection = $activeSection !== '' ? $activeSection : null;
$activeTab = $activeTab !== '' ? $activeTab : null;
$elementSelector = $elementSelector !== '' ? $elementSelector : null;

$resolvedContact = $sessionContact !== '' ? $sessionContact : $contact;

if ($title === '' || $description === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Заполните тему и описание.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($resolvedContact === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось определить контакт для обратной связи.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($sessionContact === '' && $resolvedContact !== '') {
    $_SESSION['improvement_contact'] = $resolvedContact;
}

$logDir = __DIR__ . '/../logs';
if (!is_dir($logDir) && !mkdir($logDir, 0775, true) && !is_dir($logDir)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось подготовить каталог для логирования.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$uploadDir = $logDir . '/improvement_screenshots';
$screenshotPath = null;

if (!empty($_FILES['screenshot']) && is_array($_FILES['screenshot'])) {
    $uploadError = (int)($_FILES['screenshot']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($uploadError !== UPLOAD_ERR_NO_FILE) {
        if ($uploadError !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Ошибка загрузки файла: код ' . $uploadError . '.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $maxSize = 5 * 1024 * 1024;
        $fileSize = (int)($_FILES['screenshot']['size'] ?? 0);
        if ($fileSize > $maxSize) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Размер файла превышает 5 МБ.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $tmpPath = $_FILES['screenshot']['tmp_name'];
        $mimeType = $tmpPath && is_file($tmpPath) ? mime_content_type($tmpPath) : '';
        $allowedMime = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
        if ($mimeType !== '' && !in_array($mimeType, $allowedMime, true)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Разрешены только изображения PNG, JPG, WEBP или GIF.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Не удалось подготовить каталог для скриншотов.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $originalName = $_FILES['screenshot']['name'] ?? 'screenshot';
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $extension = $extension !== '' ? $extension : 'png';

        try {
            $uniqueName = 'improvement_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
        } catch (Exception $e) {
            $uniqueName = 'improvement_' . date('Ymd_His') . '_' . uniqid('', true) . '.' . $extension;
        }

        $targetPath = $uploadDir . '/' . $uniqueName;
        if (!move_uploaded_file($tmpPath, $targetPath)) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Не удалось сохранить скриншот.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $screenshotPath = 'logs/improvement_screenshots/' . $uniqueName;
    }
}

$stmt = $conn->prepare('INSERT INTO improvements (admin_id, created_by, title, description, contact, current_url, active_section, active_tab, element_selector, screenshot_path, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "new", NOW(), NOW())');
if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка подготовки запроса.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$createdBy = $adminId;
$stmt->bind_param(
    'iissssssss',
    $adminId,
    $createdBy,
    $title,
    $description,
    $resolvedContact,
    $currentUrl,
    $activeSection,
    $activeTab,
    $elementSelector,
    $screenshotPath
);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Не удалось сохранить заявку: ' . $stmt->error,
    ], JSON_UNESCAPED_UNICODE);
    $stmt->close();
    exit;
}

$newId = $stmt->insert_id;
$stmt->close();

$record = [
    'id' => $newId,
    'admin_id' => (int)$adminId,
    'created_by' => (int)$createdBy,
    'title' => $title,
    'description' => $description,
    'contact' => $resolvedContact,
    'current_url' => $currentUrl !== '' ? $currentUrl : null,
    'active_section' => $activeSection !== '' ? $activeSection : null,
    'active_tab' => $activeTab !== '' ? $activeTab : null,
    'element_selector' => $elementSelector !== '' ? $elementSelector : null,
    'element_label' => $elementLabel !== '' ? $elementLabel : null,
    'comment' => $comment !== '' ? $comment : null,
    'screenshot_path' => $screenshotPath,
    'created_at' => date('c'),
];

$logFile = $logDir . '/improvement_requests.log';
$logLine = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
file_put_contents($logFile, $logLine . PHP_EOL, FILE_APPEND | LOCK_EX);

http_response_code(201);
echo json_encode([
    'success' => true,
    'id' => $newId,
    'message' => 'Заявка сохранена.',
], JSON_UNESCAPED_UNICODE);
