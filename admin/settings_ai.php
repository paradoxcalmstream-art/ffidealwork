<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';

requireRole(['admin']); // Только главный админ

$message = '';

// --- Обработка сохранения ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $apiKey = trim($_POST['api_key']);
    $model = trim($_POST['model']);
    $prompt = trim($_POST['prompt']);

    // Используем Prepared Statements для безопасности
    $stmt = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    
    // Сохраняем по очереди
    $k1 = 'gemini_api_key'; $stmt->bind_param("ss", $k1, $apiKey); $stmt->execute();
    $k2 = 'gemini_model';   $stmt->bind_param("ss", $k2, $model);  $stmt->execute();
    $k3 = 'ai_system_prompt'; $stmt->bind_param("ss", $k3, $prompt); $stmt->execute();
    
    $message = '<div class="alert success">✅ Настройки ИИ успешно сохранены!</div>';
}

// --- Получение текущих данных ---
$settings = [];
$res = $conn->query("SELECT * FROM app_settings WHERE setting_key LIKE 'gemini_%' OR setting_key = 'ai_system_prompt'");
while($row = $res->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Дефолтные значения для формы, если в базе пусто
$val_key = $settings['gemini_api_key'] ?? '';
$val_model = $settings['gemini_model'] ?? 'gemini-1.5-flash';
$val_prompt = $settings['ai_system_prompt'] ?? 'Ты эксперт по логистике.';
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Настройки ИИ — FFIdeal</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../styles/admin_new.css">
    <style>
        .settings-container { max-width: 800px; margin: 0 auto; }
        .form-group { margin-bottom: 20px; }
        .form-label { display: block; margin-bottom: 8px; font-weight: 600; color: var(--text-primary); }
        .form-hint { font-size: 12px; color: var(--text-secondary); margin-top: 4px; }
        textarea.form-control { min-height: 120px; resize: vertical; font-family: monospace; }
        .api-input-group { display: flex; gap: 10px; }
        .api-input-group input { flex: 1; }
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .model-badge { display: inline-block; padding: 2px 8px; background: #e0f2fe; color: #0369a1; border-radius: 4px; font-size: 11px; font-weight: bold; margin-left: 5px; }
    </style>
</head>
<body>

<div class="admin-layout">
    <aside class="admin-sidebar">
        <div class="sidebar-header">
            <i class="fas fa-robot"></i> AI Center
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard_new.php" class="nav-item">
                <i class="fas fa-arrow-left fa-fw"></i> Назад в Дашборд
            </a>
            <a href="ai_debugger.php" class="nav-item">
                <i class="fas fa-bug fa-fw"></i> Диагностика
            </a>
            <button class="nav-item active">
                <i class="fas fa-cog fa-fw"></i> Настройки
            </button>
        </nav>
    </aside>

    <main class="admin-main">
        <div class="settings-container">
            
            <header class="page-header">
                <div class="page-title">
                    <h1>Настройки Искусственного Интеллекта</h1>
                    <div class="text-muted">Управление интеграцией Gemini API</div>
                </div>
            </header>

            <?= $message ?>

            <form method="POST" class="card">
                
                <div class="form-group">
                    <label class="form-label">Google Gemini API Key <span style="color:red">*</span></label>
                    <div class="api-input-group">
                        <input type="password" name="api_key" id="apiKeyField" class="form-control" 
                               value="<?= htmlspecialchars($val_key) ?>" placeholder="AIzaSy..." required>
                        <button type="button" class="btn btn-secondary" onclick="toggleKey()">
                            <i class="fas fa-eye" id="eyeIcon"></i>
                        </button>
                    </div>
                    <div class="form-hint">
                        Ключ можно получить бесплатно в <a href="https://aistudio.google.com/" target="_blank" style="color:var(--accent)">Google AI Studio</a>.
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Модель ИИ</label>
                    <select name="model" class="form-control">
                        <option value="gemini-1.5-flash" <?= $val_model == 'gemini-1.5-flash' ? 'selected' : '' ?>>
                            Gemini 1.5 Flash (Рекомендуется, Быстрая)
                        </option>
                        <option value="gemini-1.5-pro" <?= $val_model == 'gemini-1.5-pro' ? 'selected' : '' ?>>
                            Gemini 1.5 Pro (Умнее, но медленнее)
                        </option>
                        <option value="gemini-pro" <?= $val_model == 'gemini-pro' ? 'selected' : '' ?>>
                            Gemini 1.0 Pro (Устаревшая)
                        </option>
                    </select>
                    <div class="form-hint">Flash модель идеальна для анализа логов и быстрых ответов.</div>
                </div>

                <hr style="border: 0; border-top: 1px solid var(--border); margin: 25px 0;">

                <div class="form-group">
                    <label class="form-label">Системная роль (Личность ИИ)</label>
                    <textarea name="prompt" class="form-control"><?= htmlspecialchars($val_prompt) ?></textarea>
                    <div class="form-hint">
                        Здесь можно задать правила поведения. Например: "Ты строгий аудитор кода" или "Ты вежливая поддержка".
                    </div>
                </div>

                <div style="text-align: right;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Сохранить настройки
                    </button>
                </div>

            </form>

            <div class="card" style="background: #f8fafc; border: 1px dashed var(--border);">
                <div class="flex-row" style="justify-content: space-between;">
                    <div>
                        <strong>Статус подключения:</strong> 
                        <?php if($val_key): ?>
                            <span class="badge badge-success">Ключ установлен</span>
                        <?php else: ?>
                            <span class="badge badge-danger">Не настроено</span>
                        <?php endif; ?>
                    </div>
                    <?php if($val_key): ?>
                        <a href="ai_debugger.php" class="btn btn-sm btn-secondary">Проверить работу →</a>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </main>
</div>

<script>
function toggleKey() {
    const field = document.getElementById('apiKeyField');
    const icon = document.getElementById('eyeIcon');
    if (field.type === 'password') {
        field.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        field.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}
</script>

</body>
</html>