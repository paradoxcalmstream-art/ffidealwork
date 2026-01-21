<?php
/**
 * Административный эндпоинт для создания аккаунта водителя.
 *
 * Контракт запроса (JSON или form-data):
 * - phone: телефон водителя (обязательно).
 * - password: пароль для входа водителя (обязательно).
 * - email: email водителя (необязателен, может быть пустым, подтверждение не требуется).
 *   При создании через этот эндпоинт аккаунт сразу помечается как подтверждённый.
 * - fio: ФИО водителя (необязательно).
 * - car_number: номер автомобиля (необязательно).
 * - car_brand: марка автомобиля (необязательно).
 *   Если администратор укажет все три поля профиля, профиль будет сохранён сразу.
 *
 * Ответ всегда JSON. В случае успеха возвращает идентификатор пользователя и,
 * при переданных данных профиля — заполненный профиль. В случае ошибок
 * возвращает сообщение и описание проблемы. Все исключения логируются через
 * error_log().
 */

require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../auth_common.php';
require_once __DIR__ . '/../driver/driver_service.php';

header('Content-Type: application/json; charset=utf-8');

requireLogin();
requireRole(['admin']);

$rawInput = file_get_contents('php://input');
$payload = json_decode($rawInput, true);
if (!is_array($payload)) {
    $payload = $_POST;
}
if (!is_array($payload)) {
    $payload = [];
}

$phone = trim((string)($payload['phone'] ?? ''));
$password = (string)($payload['password'] ?? '');
$email = trim((string)($payload['email'] ?? ''));
$fio = trim((string)($payload['fio'] ?? $payload['full_name'] ?? ''));
$carNumber = trim((string)($payload['car_number'] ?? $payload['carNumber'] ?? ''));
$carBrand = trim((string)($payload['car_brand'] ?? $payload['carBrand'] ?? ''));

if ($phone === '' || $password === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Телефон и пароль являются обязательными полями.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$normalizedPhone = driver_normalize_phone($phone);
if ($normalizedPhone === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Укажите корректный номер телефона.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // Проверка конфликтов по телефону.
    $phoneCheck = $conn->prepare('SELECT id FROM usersff WHERE phone = ? LIMIT 1');
    if (!$phoneCheck) {
        throw new RuntimeException('Не удалось подготовить запрос проверки телефона: ' . $conn->error);
    }
    $phoneCheck->bind_param('s', $normalizedPhone);
    $phoneCheck->execute();
    $phoneCheck->store_result();
    if ($phoneCheck->num_rows > 0) {
        $phoneCheck->close();
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'Пользователь с таким телефоном уже существует.',
            'field' => 'phone',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $phoneCheck->close();

    if ($email !== '') {
        $emailCheck = $conn->prepare('SELECT id FROM usersff WHERE email = ? LIMIT 1');
        if (!$emailCheck) {
            throw new RuntimeException('Не удалось подготовить запрос проверки email: ' . $conn->error);
        }
        $emailCheck->bind_param('s', $email);
        $emailCheck->execute();
        $emailCheck->store_result();
        if ($emailCheck->num_rows > 0) {
            $emailCheck->close();
            http_response_code(409);
            echo json_encode([
                'success' => false,
                'message' => 'Пользователь с таким email уже существует.',
                'field' => 'email',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $emailCheck->close();
    }

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    $firstName = '';
    $lastName = '';
    $middleName = '';
    if ($fio !== '') {
        $parts = preg_split('/\s+/u', $fio);
        if (is_array($parts) && count($parts) > 0) {
            $lastName = (string)($parts[0] ?? '');
            $firstName = (string)($parts[1] ?? '');
            $middleName = (string)($parts[2] ?? '');
        }
    }

    $emailValue = $email !== '' ? $email : null;
    $role = 'driver';
    $companyName = '';
    $storeName = '';
    $isVerified = 1; // Для администратора подтверждение не требуется.
    $verifyToken = 'verified_' . bin2hex(random_bytes(8));

    $stmt = $conn->prepare(
        'INSERT INTO usersff (email, phone, password, role, first_name, last_name, middle_name, company_name, store_name, verify_token, is_verified) '
        . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) {
        throw new RuntimeException('Не удалось подготовить запрос вставки пользователя: ' . $conn->error);
    }

    $stmt->bind_param(
        'ssssssssssi',
        $emailValue,
        $normalizedPhone,
        $hashedPassword,
        $role,
        $firstName,
        $lastName,
        $middleName,
        $companyName,
        $storeName,
        $verifyToken,
        $isVerified
    );

    if (!$stmt->execute()) {
        throw new RuntimeException('Ошибка при создании пользователя: ' . $stmt->error);
    }

    $userId = (int)$stmt->insert_id;
    $stmt->close();

    $profileData = null;
    $hasProfilePayload = ($fio !== '') && ($carNumber !== '') && ($carBrand !== '');
    if ($hasProfilePayload) {
        $formattedCarNumber = mb_strtoupper($carNumber, 'UTF-8');
        $formattedCarBrand = mb_convert_case($carBrand, MB_CASE_TITLE, 'UTF-8');
        $profilePhone = $normalizedPhone;

        try {
            saveDriverProfile($userId, $fio, $profilePhone, $formattedCarNumber, $formattedCarBrand);
            $profileData = [
                'fio' => $fio,
                'phone' => $profilePhone,
                'car_number' => $formattedCarNumber,
                'car_brand' => $formattedCarBrand,
            ];
        } catch (Throwable $profileError) {
            $cleanup = $conn->prepare('DELETE FROM usersff WHERE id = ? LIMIT 1');
            if ($cleanup) {
                $cleanup->bind_param('i', $userId);
                $cleanup->execute();
                $cleanup->close();
            }
            throw $profileError;
        }
    }

    http_response_code(201);
    echo json_encode([
        'success' => true,
        'user_id' => $userId,
        'profile' => $profileData,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('create_driver.php error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    $status = http_response_code();
    if ($status < 400) {
        http_response_code(500);
    }
    echo json_encode([
        'success' => false,
        'message' => 'Произошла ошибка при создании водителя.',
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
