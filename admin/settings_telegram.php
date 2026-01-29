<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../lib/telegram_notifier.php';

requireRole(['admin']); // Только админ

$message = '';

// --- 1. Сохранение Токена Бота ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_token') {
    $token = trim($_POST['bot_token']);
    
    // Сохраняем в таблицу настроек
    $stmt = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('telegram_bot_token', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->bind_param("s", $token);
    
    if ($stmt->execute()) {
        $message = '<div class="alert success">✅ Токен бота сохранен!</div>';
    } else {
        $message = '<div class="alert error">Ошибка сохранения: ' . $conn->error . '</div>';
    }
}

// --- 2. Добавление получателя ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_user') {
    $name = trim($_POST['name']);
    $chatId = trim($_POST['chat_id']);
    
    $topics = [];
    if (isset($_POST['topic_critical'])) $topics[] = TelegramNotifier::TOPIC_CRITICAL;
    if (isset($_POST['topic_order']))    $topics[] = TelegramNotifier::TOPIC_ORDER;
    if (isset($_POST['topic_security'])) $topics[] = TelegramNotifier::TOPIC_SECURITY;
    
    $topicsJson = json_encode($topics);

    $stmt = $conn->prepare("INSERT INTO telegram_recipients (name, chat_id, topics) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $name, $chatId, $topicsJson);
    if ($stmt->execute()) $message = '<div class="alert success">Получатель добавлен!</div>';
    else $message = '<div class="alert error">Ошибка: ' . $conn->error . '</div>';
}

// --- 3. Удаление ---
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM telegram_recipients WHERE id = $id");
    header("Location: settings_telegram.php"); exit;
}

// --- 4. Тестовая отправка ---
if (isset($_GET['test'])) {
    $testId = (int)$_GET['test'];
    $res = $conn->query("SELECT chat_id FROM telegram_recipients WHERE id = $testId");
    if ($row = $res->fetch_assoc()) {
        if (TelegramNotifier::sendForce($row['chat_id'], "🔔 <b>Тест связи!</b>\nСистема FFIdeal работает исправно.")) {
             $message = '<div class="alert success">Тестовое сообщение отправлено!</div>';
        } else {
             $message = '<div class="alert error">Ошибка отправки. Проверьте Токен Бота.</div>';
        }
    }
}

// --- Получение данных ---
// Токен
$resToken = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key='telegram_bot_token'");
$botToken = ($resToken && $row = $resToken->fetch_assoc()) ? $row['setting_value'] : '';

// Список людей
$recipients = $conn->query("SELECT * FROM telegram_recipients ORDER BY id DESC");
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Настройки Telegram</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../styles/admin_new.css">
    <style>
        .tg-container { max-width: 900px; margin: 0 auto; }
        .section-card { background: #fff; padding: 25px; border-radius: 12px; border: 1px solid var(--border); margin-bottom: 25px; box-shadow: var(--shadow); }
        .form-row { display: flex; gap: 15px; align-items: flex-end; }
        .badge { font-size: 11px; padding: 4px 8px; border-radius: 6px; }
        .badge.critical { background: #fee2e2; color: #991b1b; }
        .badge.order { background: #dcfce7; color: #166534; }
        .badge.security { background: #ffedd5; color: #9a3412; }
    </style>
</head>
<body>

<div class="admin-layout">
    <aside class="admin-sidebar">
        <div class="sidebar-header"><i class="fab fa-telegram"></i> Telegram Config</div>
        <nav class="sidebar-nav">
            <a href="dashboard_new.php" class="nav-item">← Дашборд</a>
            <a href="settings_ai.php" class="nav-item">🤖 Настройки ИИ</a>
        </nav>
    </aside>

    <main class="admin-main">
        <div class="tg-container">
            <header class="page-header">
                <div class="page-title">
                    <h1>Интеграция Telegram</h1>
                    <div class="text-muted">Управление ботом и получателями уведомлений</div>
                </div>
            </header>
            
            <?= $message ?>

            <div class="section-card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-robot"></i> Настройки Бота</h3>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="save_token">
                    <div class="form-group">
                        <label class="form-label">Bot Token (от @BotFather)</label>
                        <div class="form-row">
                            <input type="password" name="bot_token" class="form-control" style="flex:1;" 
                                   value="<?= htmlspecialchars($botToken) ?>" placeholder="123456:ABC-DEF1234ghIkl-zyx57W2v1u123ew11" required>
                            <button type="submit" class="btn btn-primary">Сохранить</button>
                        </div>
                        <div class="form-hint">
                            Если токен не задан, уведомления не будут приходить.
                        </div>
                    </div>
                </form>
            </div>

            <div class="section-card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-users"></i> Получатели уведомлений</h3>
                </div>
                
                <form method="POST" style="background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px dashed var(--border); margin-bottom: 20px;">
                    <input type="hidden" name="action" value="add_user">
                    <div style="font-weight:600; margin-bottom:10px;">Добавить сотрудника:</div>
                    <div class="form-row" style="flex-wrap: wrap;">
                        <div style="flex:1; min-width: 200px;">
                            <input type="text" name="name" class="form-control" placeholder="Имя (напр. Админ)" required>
                        </div>
                        <div style="flex:1; min-width: 200px;">
                            <input type="text" name="chat_id" class="form-control" placeholder="Chat ID (напр. 3857201)" required>
                        </div>
                    </div>
                    <div style="margin-top: 15px; display:flex; gap:20px; align-items:center;">
                        <label><input type="checkbox" name="topic_critical" checked> 🔥 Ошибки (+ИИ)</label>
                        <label><input type="checkbox" name="topic_order"> 📦 Заказы</label>
                        <label><input type="checkbox" name="topic_security"> 🛡️ Входы</label>
                        <button type="submit" class="btn btn-sm btn-primary" style="margin-left:auto;">Добавить</button>
                    </div>
                </form>

                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Имя</th>
                            <th>Chat ID</th>
                            <th>Подписки</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = $recipients->fetch_assoc()): 
                            $topics = json_decode($row['topics'], true) ?? [];
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($row['name']) ?></td>
                            <td><?= htmlspecialchars($row['chat_id']) ?></td>
                            <td>
                                <?php if(in_array('critical', $topics)) echo '<span class="badge critical">Ошибки</span>'; ?>
                                <?php if(in_array('order', $topics)) echo '<span class="badge order">Заказы</span>'; ?>
                                <?php if(in_array('security', $topics)) echo '<span class="badge security">Входы</span>'; ?>
                            </td>
                            <td>
                                <?php if($botToken): ?>
                                    <a href="?test=<?= $row['id'] ?>" class="btn btn-sm btn-secondary" title="Проверить связь"><i class="fas fa-bell"></i></a>
                                <?php endif; ?>
                                <a href="?delete=<?= $row['id'] ?>" class="btn btn-sm btn-secondary" style="color:var(--danger); border-color: var(--danger);" onclick="return confirm('Удалить?');"><i class="fas fa-trash"></i></a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </main>
</div>

</body>
</html>