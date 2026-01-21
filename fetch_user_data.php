<?php
require_once 'session_init.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connection.php';

$userId = $_SESSION['user_id'] ?? 0;

if (!$userId) {
    echo json_encode([
        'success' => false,
        'message' => 'Пользователь не авторизован'
    ]);
    exit;
}

$stmt = $conn->prepare("
    SELECT
        phone,
        email,
        first_name,
        last_name,
        middle_name,
        company_name,
        store_name,
        telegram_id
    FROM usersff
    WHERE id = ?
");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса']);
    exit;
}

$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Get telegram link date from history if table exists
$telegramLinkDate = null;
$tableCheck = $conn->query("SHOW TABLES LIKE 'telegram_link_history'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    $tableCheck->close();
    $historyStmt = $conn->prepare("
        SELECT created_at 
        FROM telegram_link_history 
        WHERE user_id = ? AND action = 'link' 
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    if ($historyStmt) {
        $historyStmt->bind_param("i", $userId);
        $historyStmt->execute();
        $historyResult = $historyStmt->get_result();
        if ($historyRow = $historyResult->fetch_assoc()) {
            $telegramLinkDate = $historyRow['created_at'];
        }
        $historyStmt->close();
    }
} else {
    if ($tableCheck) {
        $tableCheck->close();
    }
}

$conn->close();

if ($user) {
    // Add telegram_linked and telegram_link_date to response
    $user['telegram_linked'] = !empty($user['telegram_id']);
    $user['telegram_link_date'] = $telegramLinkDate;
    
    echo json_encode([
        'success' => true,
        'data' => $user
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Пользователь не найден'
    ]);
}
?>