<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';

session_start();
requireRole(['admin']);

$version = time();
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Настройки хабов</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../styles/base.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="../styles/layout.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="js/settings_hubs.css?v=<?php echo $version; ?>">
    <style>
        body {
            font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: #f1f5f9;
            margin: 0;
            color: #0f172a;
        }
    </style>
    <script>
        window.assetVersion = <?php echo json_encode($version, JSON_UNESCAPED_UNICODE); ?>;
        window.HUB_SETTINGS_API_BASE = '../api';
        window.HUB_SETTINGS_ASSET_BASE = 'js';
    </script>
</head>
<body>
    <main class="hub-settings-standalone">
        <header class="hub-settings-standalone__header">
            <div>
                <a class="hub-settings-standalone__back" href="../index.php">← Назад в админку</a>
                <h1>Логистические хабы</h1>
                <p class="hub-settings-standalone__subtitle">Управление центральными городами и фидерами доставки.</p>
            </div>
        </header>
        <section data-hub-settings-root class="hub-settings-standalone__content"></section>
    </main>
    <script src="js/settings_hubs.js?v=<?php echo $version; ?>"></script>
</body>
</html>
