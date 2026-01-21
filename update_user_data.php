<?php
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connection.php';

$userId = $_SESSION['user_id'] ?? 0;
if (!$userId) {
    echo json_encode(['success' => false, 'message' => 'Не авторизован']);
    exit;
}

$data = $_POST;
if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Нет данных']);
    exit;
}

$first_name = $data['firstName'] ?? $data['first_name'] ?? '';
$last_name = $data['lastName'] ?? $data['last_name'] ?? '';
$middle_name = $data['middleName'] ?? $data['middle_name'] ?? '';
$company_name = $data['companyName'] ?? $data['company_name'] ?? '';
$store_name = $data['storeName'] ?? $data['store_name'] ?? '';
$phone = $data['phone'] ?? '';
$email = $data['email'] ?? '';

$sql = "UPDATE usersff SET phone=?, email=?, first_name=?, last_name=?, middle_name=?, company_name=?, store_name=? WHERE id=?";
$maxAttempts = 3;
$updateSuccess = false;
$stmt = null;

// Функция для формирования успешного ответа
$successResponse = function() use ($phone, $email, $first_name, $last_name, $middle_name, $company_name, $store_name) {
    return json_encode([
        'success' => true,
        'data' => [
            'phone' => $phone,
            'email' => $email,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'middle_name' => $middle_name,
            'company_name' => $company_name,
            'store_name' => $store_name
        ]
    ]);
};

// Цикл с несколькими попытками
for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
    if ($stmt) {
        $stmt->close();
    }
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        if ($attempt === $maxAttempts - 1) {
            echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса: ' . $conn->error]);
            $conn->close();
            exit;
        }
        continue;
    }
    
    $stmt->bind_param("sssssssi", $phone, $email, $first_name, $last_name, $middle_name, $company_name, $store_name, $userId);
    
    try {
        if ($stmt->execute()) {
            echo $successResponse();
            $updateSuccess = true;
            break;
        }
        
        // Проверяем ошибку 1615 даже если execute() вернул false
        if ($stmt->errno == 1615) {
            // Если это последняя попытка - используем fallback
            if ($attempt === $maxAttempts - 1) {
                $stmt->close();
                $stmt = null;
                
                // Fallback на обычный запрос с экранированием
                $userIdEscaped = $conn->real_escape_string((string)$userId);
                $phoneEscaped = $conn->real_escape_string($phone);
                $emailEscaped = $conn->real_escape_string($email);
                $first_nameEscaped = $conn->real_escape_string($first_name);
                $last_nameEscaped = $conn->real_escape_string($last_name);
                $middle_nameEscaped = $conn->real_escape_string($middle_name);
                $company_nameEscaped = $conn->real_escape_string($company_name);
                $store_nameEscaped = $conn->real_escape_string($store_name);
                
                $fallbackSql = "UPDATE usersff SET phone='$phoneEscaped', email='$emailEscaped', first_name='$first_nameEscaped', last_name='$last_nameEscaped', middle_name='$middle_nameEscaped', company_name='$company_nameEscaped', store_name='$store_nameEscaped' WHERE id=$userIdEscaped LIMIT 1";
                
                if ($conn->query($fallbackSql)) {
                    echo $successResponse();
                    $updateSuccess = true;
                    break;
                } else {
                    echo json_encode(['success' => false, 'message' => 'Ошибка при выполнении fallback запроса: ' . $conn->error]);
                    $conn->close();
                    exit;
                }
            }
            // Не последняя попытка - продолжим цикл
            continue;
        }
        
        // Другая ошибка (не 1615)
        if ($attempt === $maxAttempts - 1) {
            echo json_encode(['success' => false, 'message' => 'Ошибка при обновлении: ' . $stmt->error]);
            $stmt->close();
            $conn->close();
            exit;
        }
        
    } catch (mysqli_sql_exception $e) {
        // Обработка исключения с кодом 1615
        if ($e->getCode() == 1615) {
            // Если это последняя попытка - используем fallback
            if ($attempt === $maxAttempts - 1) {
                if ($stmt) {
                    $stmt->close();
                }
                $stmt = null;
                
                // Fallback на обычный запрос с экранированием
                $userIdEscaped = $conn->real_escape_string((string)$userId);
                $phoneEscaped = $conn->real_escape_string($phone);
                $emailEscaped = $conn->real_escape_string($email);
                $first_nameEscaped = $conn->real_escape_string($first_name);
                $last_nameEscaped = $conn->real_escape_string($last_name);
                $middle_nameEscaped = $conn->real_escape_string($middle_name);
                $company_nameEscaped = $conn->real_escape_string($company_name);
                $store_nameEscaped = $conn->real_escape_string($store_name);
                
                $fallbackSql = "UPDATE usersff SET phone='$phoneEscaped', email='$emailEscaped', first_name='$first_nameEscaped', last_name='$last_nameEscaped', middle_name='$middle_nameEscaped', company_name='$company_nameEscaped', store_name='$store_nameEscaped' WHERE id=$userIdEscaped LIMIT 1";
                
                if ($conn->query($fallbackSql)) {
                    echo $successResponse();
                    $updateSuccess = true;
                    break;
                } else {
                    echo json_encode(['success' => false, 'message' => 'Ошибка при выполнении fallback запроса: ' . $conn->error]);
                    $conn->close();
                    exit;
                }
            }
            // Не последняя попытка - продолжим цикл
            continue;
        }
        
        // Другое исключение (не 1615)
        if ($attempt === $maxAttempts - 1) {
            echo json_encode(['success' => false, 'message' => 'Ошибка при обновлении: ' . $e->getMessage()]);
            if ($stmt) {
                $stmt->close();
            }
            $conn->close();
            exit;
        }
    }
}

if ($stmt) {
    $stmt->close();
}
$conn->close();
?>
