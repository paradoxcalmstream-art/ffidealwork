<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../lib/telegram_notifier.php';

session_start();
if (($_SESSION['role'] ?? '') !== 'admin') { 
    header('Location: ../index.php'); 
    exit; 
}

$msg = '';
$msgType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $topics = [];
    if (isset($_POST['t_crit'])) $topics[] = 'critical';
    if (isset($_POST['t_ord']))  $topics[] = 'order';
    if (isset($_POST['t_sec']))  $topics[] = 'security';
    
    if (empty($topics)) {
        $msg = 'Выберите хотя бы одну подписку';
        $msgType = 'error';
    } else {
        $name = trim($_POST['name'] ?? '');
        $chatId = trim($_POST['chat_id'] ?? '');
        
        if (empty($name) || empty($chatId)) {
            $msg = 'Заполните все поля';
            $msgType = 'error';
        } else {
            $stmt = $conn->prepare("INSERT INTO telegram_recipients (name, chat_id, topics) VALUES (?, ?, ?)");
            $json = json_encode($topics);
            $stmt->bind_param("sss", $name, $chatId, $json);
            if ($stmt->execute()) {
                $msg = "Добавлено!";
                $msgType = 'success';
            } else {
                $msg = "Ошибка: " . $stmt->error;
                $msgType = 'error';
            }
            $stmt->close();
        }
    }
}

if (isset($_GET['del'])) {
    $id = (int)$_GET['del'];
    $conn->query("DELETE FROM telegram_recipients WHERE id = $id");
    header("Location: settings_telegram_recipients.php"); 
    exit;
}

if (isset($_GET['test'])) {
    $id = (int)$_GET['test'];
    $result = $conn->query("SELECT chat_id FROM telegram_recipients WHERE id = $id");
    if ($result && $row = $result->fetch_assoc()) {
        if (TelegramNotifier::sendForce($row['chat_id'], "🔔 Тест связи OK!")) {
            $msg = "Тест отправлен!";
            $msgType = 'success';
        } else {
            $msg = "Ошибка отправки";
            $msgType = 'error';
        }
    } else {
        $msg = "Получатель не найден";
        $msgType = 'error';
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Управление получателями Telegram</title>
    <link rel="stylesheet" href="../styles/admin.css">
    <style>
        body { padding: 20px; max-width: 800px; margin: 0 auto; background: #fff; }
        .message { padding: 12px; margin-bottom: 20px; border-radius: 8px; }
        .message.success { background: #ecfdf3; border: 1px solid #4ade80; color: #166534; }
        .message.error { background: #fef2f2; border: 1px solid #f87171; color: #991b1b; }
        form { background: #eee; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        input[type="text"] { width: 100%; padding: 8px; margin: 8px 0; box-sizing: border-box; }
        label { display: block; margin: 8px 0; }
        button { padding: 10px 20px; background: #2563eb; color: white; border: none; border-radius: 8px; cursor: pointer; }
        button:hover { background: #1d4ed8; }
        .recipient { padding: 10px; margin: 10px 0; background: #f8f9fa; border-radius: 8px; }
        a { color: #2563eb; text-decoration: none; margin: 0 5px; }
        a:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <div>
        <h2>Telegram Настройки получателей</h2>
        <p><a href="settings.php">← Назад в центр управления</a></p>
        
        <?php if ($msg): ?>
            <div class="message <?= $msgType ?>"><?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>
        
        <form method="post">
            <input type="hidden" name="action" value="add">
            <input type="text" placeholder="Имя сотрудника" name="name" required>
            <input type="text" placeholder="Chat ID" name="chat_id" required>
            <br><br>
            <label><input type="checkbox" name="t_crit" checked> Ошибки (critical)</label>
            <label><input type="checkbox" name="t_ord" checked> Заказы (order)</label>
            <label><input type="checkbox" name="t_sec"> Безопасность (security)</label>
            <br><br>
            <button type="submit">Добавить сотрудника</button>
        </form>
        
        <hr>
        <h3>Список получателей</h3>
        <?php 
        $res = $conn->query("SELECT * FROM telegram_recipients ORDER BY created_at DESC");
        if ($res && $res->num_rows > 0) {
            while($row = $res->fetch_assoc()) {
                $status = $row['is_active'] ? '✅' : '❌';
                echo "<div class='recipient'>";
                echo "<strong>{$status} {$row['name']}</strong> ({$row['chat_id']})<br>";
                echo "Подписки: {$row['topics']}<br>";
                echo "[<a href='?test={$row['id']}'>TEST</a>] ";
                echo "[<a href='?del={$row['id']}' onclick='return confirm(\"Удалить?\");'>DEL</a>]";
                echo "</div>";
            }
        } else {
            echo "<p>Получатели не добавлены</p>";
        }
        ?>
    </div>
</body>
</html>
