<?php
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Доступ запрещён: требуется роль администратора.'
    ]);
    exit;
}

require_once 'db_connection.php';
require_once 'auth_common.php';

function ff_bind_dynamic(mysqli_stmt $stmt, string $types, array $params): void
{
    if ($types === '' || empty($params)) {
        return;
    }

    $bindParams = [];
    $bindParams[] = $types;
    foreach ($params as $key => $value) {
        $bindParams[] = &$params[$key];
    }

    $stmt->bind_param(...$bindParams);
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);
if (!is_array($data)) {
    $data = $_POST;
}

$userId = isset($data['user_id']) ? (int) $data['user_id'] : 0;
if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Не указан идентификатор пользователя.']);
    exit;
}

$fields = [];

$email = isset($data['email']) ? trim((string) $data['email']) : null;
if ($email !== null) {
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Укажите корректный адрес электронной почты.']);
        exit;
    }
    if ($email !== '') {
        $emailCheck = $conn->prepare('SELECT id FROM usersff WHERE email = ? AND id <> ? LIMIT 1');
        if ($emailCheck) {
            $emailCheck->bind_param('si', $email, $userId);
            // Обработка ошибки 1615
            $maxAttempts = 3;
            $executeSuccess = false;
            for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                if ($attempt > 0) {
                    $emailCheck->close();
                    $emailCheck = $conn->prepare('SELECT id FROM usersff WHERE email = ? AND id <> ? LIMIT 1');
                    if (!$emailCheck) break;
                    $emailCheck->bind_param('si', $email, $userId);
                }
                $executeSuccess = $emailCheck->execute();
                if ($executeSuccess) break;
                if ($emailCheck->errno == 1615 && $attempt < $maxAttempts - 1) continue;
                break;
            }
            if ($executeSuccess) {
                $emailCheck->store_result();
                if ($emailCheck->num_rows > 0) {
                    $emailCheck->close();
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'Такой email уже используется другим пользователем.']);
                    exit;
                }
            }
            $emailCheck->close();
        }
    }
    $fields['email'] = $email;
}

$phone = isset($data['phone']) ? trim((string) $data['phone']) : null;
if ($phone !== null) {
    if ($phone === '') {
        $normalizedPhone = '';
    } else {
        $normalizedPhone = normalizePhone($phone);
        if ($normalizedPhone === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Укажите корректный номер телефона.']);
            exit;
        }
        $phone = $normalizedPhone;
    }

    if ($phone !== '') {
        $phoneCheck = $conn->prepare('SELECT id FROM usersff WHERE phone = ? AND id <> ? LIMIT 1');
        if ($phoneCheck) {
            $phoneCheck->bind_param('si', $phone, $userId);
            // Обработка ошибки 1615
            $maxAttempts = 3;
            $executeSuccess = false;
            for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                if ($attempt > 0) {
                    $phoneCheck->close();
                    $phoneCheck = $conn->prepare('SELECT id FROM usersff WHERE phone = ? AND id <> ? LIMIT 1');
                    if (!$phoneCheck) break;
                    $phoneCheck->bind_param('si', $phone, $userId);
                }
                $executeSuccess = $phoneCheck->execute();
                if ($executeSuccess) break;
                if ($phoneCheck->errno == 1615 && $attempt < $maxAttempts - 1) continue;
                break;
            }
            if ($executeSuccess) {
                $phoneCheck->store_result();
                if ($phoneCheck->num_rows > 0) {
                    $phoneCheck->close();
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'Такой номер телефона уже используется другим пользователем.']);
                    exit;
                }
            }
            $phoneCheck->close();
        }
    }
    $fields['phone'] = $phone;
}

$basicFields = [
    'first_name' => 'string',
    'last_name' => 'string',
    'middle_name' => 'string',
    'company_name' => 'string',
    'store_name' => 'string'
];

$statusColumnExists = usersffHasColumn($conn, 'status');
if ($statusColumnExists) {
    $basicFields['status'] = 'string';
}

foreach ($basicFields as $field => $_type) {
    if (array_key_exists($field, $data)) {
        $fields[$field] = trim((string) $data[$field]);
    }
}

if (empty($fields)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Нет данных для обновления.']);
    exit;
}

$updates = [];
$params = [];
$types = '';

foreach ($fields as $column => $value) {
    $updates[] = $column . " = NULLIF(?, '')";
    $params[] = $value;
    $types .= 's';
}

$updatesSql = implode(', ', $updates);
$sql = 'UPDATE usersff SET ' . $updatesSql . ' WHERE id = ? LIMIT 1';
$params[] = $userId;
$types .= 'i';

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось подготовить запрос обновления профиля.']);
    exit;
}

ff_bind_dynamic($stmt, $types, $params);
// Обработка ошибки 1615
$maxAttempts = 3;
$executeSuccess = false;
for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
    if ($attempt > 0) {
        $stmt->close();
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Не удалось подготовить запрос обновления профиля.']);
            exit;
        }
        ff_bind_dynamic($stmt, $types, $params);
    }
    $executeSuccess = $stmt->execute();
    if ($executeSuccess) break;
    if ($stmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
    $stmt->close();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось обновить профиль пользователя: ' . $stmt->error]);
    exit;
}
$stmt->close();

$selectColumns = ['id', 'first_name', 'last_name', 'email', 'phone', 'role'];
if (usersffHasColumn($conn, 'middle_name')) {
    $selectColumns[] = 'middle_name';
}
if (usersffHasColumn($conn, 'company_name')) {
    $selectColumns[] = 'company_name';
}
if (usersffHasColumn($conn, 'store_name')) {
    $selectColumns[] = 'store_name';
}
if ($statusColumnExists) {
    $selectColumns[] = 'status';
}
if (usersffHasColumn($conn, 'is_verified')) {
    $selectColumns[] = 'is_verified';
}
if (usersffHasColumn($conn, 'last_login')) {
    $selectColumns[] = 'last_login';
}

$selectSql = 'SELECT ' . implode(', ', $selectColumns) . ' FROM usersff WHERE id = ? LIMIT 1';
$selectStmt = $conn->prepare($selectSql);
if (!$selectStmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Изменения сохранены, но не удалось получить обновлённые данные.']);
    exit;
}

$selectStmt->bind_param('i', $userId);
// Обработка ошибки 1615
$maxAttempts = 3;
$executeSuccess = false;
for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
    if ($attempt > 0) {
        $selectStmt->close();
        $selectStmt = $conn->prepare($selectSql);
        if (!$selectStmt) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Изменения сохранены, но не удалось получить обновлённые данные.']);
            exit;
        }
        $selectStmt->bind_param('i', $userId);
    }
    $executeSuccess = $selectStmt->execute();
    if ($executeSuccess) break;
    if ($selectStmt->errno == 1615 && $attempt < $maxAttempts - 1) continue;
    $selectStmt->close();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Изменения сохранены, но не удалось получить обновлённые данные: ' . $selectStmt->error]);
    exit;
}
$result = $selectStmt->get_result();
$user = $result ? $result->fetch_assoc() : null;
$selectStmt->close();

$conn->close();

echo json_encode([
    'success' => true,
    'message' => 'Данные пользователя обновлены.',
    'user' => $user
]);
