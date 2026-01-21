<?php
// admin/ai_debugger.php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../lib/AiAssistant.php';

requireRole(['admin']); // Доступ только админу

$aiResponse = '';
$errorInput = '';
$debugInfo = '';

// Если нажали кнопку "Анализировать"
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errorInput = $_POST['error_text'] ?? '';
    
    if (trim($errorInput)) {
        try {
            $ai = new AiAssistant(); // Он сам загрузит ключ из БД
            
            // Замер времени выполнения
            $start = microtime(true);
            
            // Запрос к Google Gemini
            $aiResponse = $ai->analyzeError($errorInput);
            
            $duration = round(microtime(true) - $start, 2);
            $debugInfo = "Ответ получен за {$duration} сек.";

            // Форматирование Markdown в HTML для красоты
            $aiResponse = htmlspecialchars($aiResponse);
            $aiResponse = preg_replace('/\*\*(.*?)\*\*/', '<b>$1</b>', $aiResponse); // Жирный
            $aiResponse = preg_replace('/```(.*?)```/s', '<pre style="background:#f4f4f4;padding:10px;">$1</pre>', $aiResponse); // Код
            $aiResponse = nl2br($aiResponse);

        } catch (Exception $e) {
            $aiResponse = "<span style='color:red'>Ошибка скрипта: " . $e->getMessage() . "</span>";
        }
    } else {
        $aiResponse = "⚠️ Вы не ввели текст ошибки.";
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>AI Диагностика</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../styles/admin_new.css">
    <style>
        .ai-console {
            background: #1e1e1e;
            color: #00ff00;
            font-family: 'Courier New', monospace;
            width: 100%;
            min-height: 150px;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #333;
            resize: vertical;
        }
        .ai-result {
            background: #fff;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-top: 20px;
            border-left: 5px solid #8b5cf6; /* Фиолетовый акцент AI */
            line-height: 1.6;
        }
        .ai-result h3 { margin-top: 0; color: #4b5563; }
        .badge-ai {
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
    </style>
</head>
<body>

<div class="admin-layout">
    <aside class="admin-sidebar">
        <div class="sidebar-header"><i class="fas fa-microchip"></i> AI Debugger</div>
        <nav class="sidebar-nav">
            <a href="settings_ai.php" class="nav-item">← Настройки ИИ</a>
            <a href="dashboard_new.php" class="nav-item">← Дашборд</a>
        </nav>
    </aside>

    <main class="admin-main">
        <header class="page-header">
            <div class="page-title">
                <h1>Ручная диагностика <span class="badge-ai">Gemini Pro</span></h1>
                <div class="text-muted">Вставьте ошибку, чтобы получить решение от ИИ.</div>
            </div>
        </header>

        <div class="card">
            <form method="POST">
                <label style="font-weight:bold; margin-bottom:10px; display:block;">
                    Текст ошибки (из логов или экрана):
                </label>
                <textarea name="error_text" class="ai-console" placeholder="Пример: Fatal error: Uncaught mysqli_sql_exception: Table 'users' doesn't exist..."><?= htmlspecialchars($errorInput) ?></textarea>
                
                <div style="margin-top: 15px; display:flex; justify-content:space-between; align-items:center;">
                    <div class="text-muted" style="font-size:12px;">
                        Используется модель: <b><?= htmlspecialchars($_SESSION['gemini_model_name'] ?? 'Gemini Flash') ?></b>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-magic"></i> Анализировать
                    </button>
                </div>
            </form>
        </div>

        <?php if ($aiResponse): ?>
            <div class="ai-result">
                <div style="display:flex; justify-content:space-between;">
                    <h3>🤖 Вердикт Искусственного Интеллекта:</h3>
                    <?php if($debugInfo): ?><small style="color:#999"><?= $debugInfo ?></small><?php endif; ?>
                </div>
                <hr style="margin: 10px 0; border:0; border-top:1px solid #eee;">
                
                <div style="font-size: 15px;">
                    <?= $aiResponse ?>
                </div>
            </div>
        <?php endif; ?>

    </main>
</div>

</body>
</html>