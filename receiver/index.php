<?php
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';

session_start();
$allowedRoles = ['receiver', 'admin', 'manager'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowedRoles, true)) {
    header('Location: /index.php');
    exit();
}
requireRole($allowedRoles);

// Функция для получения версии файла (timestamp последнего изменения)
function asset_version($relativePath) {
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);
    if (file_exists($fullPath)) {
        $timestamp = filemtime($fullPath);
        return $timestamp !== false ? $timestamp : time();
    }
    return time();
}

// Получаем данные пользователя
$userId = $_SESSION['user_id'] ?? 0;
$userName = 'Приёмщик';
if ($userId) {
    $stmt = $conn->prepare("SELECT first_name, last_name FROM usersff WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->bind_result($firstName, $lastName);
        if ($stmt->fetch()) {
            $fullName = trim(($firstName ?? '') . ' ' . ($lastName ?? ''));
            if ($fullName !== '') {
                $userName = $fullName;
            }
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Приёмка - IDEAL TranSport</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="styles/receiver.css?v=<?php echo asset_version('styles/receiver.css'); ?>">
    <link rel="stylesheet" href="../styles/components.css?v=<?php echo asset_version('../styles/components.css'); ?>">
</head>
<body>
    <div class="receiver-container">
        <!-- Верхняя панель -->
        <header class="receiver-header">
            <div class="header-content">
                <h1 class="header-title">📦 Приёмка</h1>
                <div class="header-actions">
                    <div class="branch-select-wrapper">
                        <label for="branchSelect" class="branch-label">Филиал:</label>
                        <select id="branchSelect" class="branch-select">
                            <option value="">Загрузка…</option>
                        </select>
                    </div>
                    <div class="header-user">
                        <span class="user-name"><?php echo htmlspecialchars($userName); ?></span>
                        <a href="../logout.php" class="logout-link" title="Выйти">
                            <i class="fas fa-sign-out-alt"></i>
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <!-- Вкладки -->
        <div class="receiver-tabs">
            <button class="receiver-tab active" data-tab="qr">
                <i class="fas fa-qrcode"></i>
                <span>QR</span>
            </button>
            <button class="receiver-tab" data-tab="manual">
                <i class="fas fa-edit"></i>
                <span>Ручная</span>
            </button>
            <button class="receiver-tab" data-tab="fbs">
                <i class="fas fa-box"></i>
                <span>FBS</span>
            </button>
            <button class="receiver-tab" data-tab="history">
                <i class="fas fa-history"></i>
                <span>История</span>
            </button>
        </div>

        <!-- Контент вкладок -->
        <main class="receiver-main">
            <!-- QR Приёмка -->
            <section class="receiver-content active" id="qrContent">
                <div class="qr-scanner-section">
                    <div id="qrScannerContainer" class="scanner-container">
                        <div id="reader" class="scanner-view"></div>
                        <div class="scanner-controls">
                            <button id="startScannerBtn" class="btn-primary">
                                <i class="fas fa-play"></i>
                                <span>Запустить сканер</span>
                            </button>
                            <button id="stopScannerBtn" class="btn-secondary" style="display: none;">
                                <i class="fas fa-stop"></i>
                                <span>Остановить</span>
                            </button>
                        </div>
                        <div class="scanner-status" id="scannerStatus"></div>
                    </div>
                </div>
            </section>

            <!-- Ручная приёмка -->
            <section class="receiver-content" id="manualContent">
                <div class="form-section">
                    <h2 class="section-title">Ручная приёмка</h2>
                    <div id="manualReceptionContainer"></div>
                </div>
            </section>

            <!-- FBS -->
            <section class="receiver-content" id="fbsContent">
                <div class="form-section">
                    <h2 class="section-title">FBS Приёмка</h2>
                    <div id="fbsReceptionContainer"></div>
                </div>
            </section>

            <!-- История приёмок -->
            <section class="receiver-content" id="historyContent">
                <div class="form-section">
                    <h2 class="section-title">История приёмок</h2>
                    <div id="receiverHistoryContainer"></div>
                </div>
            </section>
        </main>
    </div>

    <!-- Модальные окна будут добавляться динамически -->
    <div id="receiverModal" class="receiver-modal" style="display: none;"></div>

    <!-- Подключаем необходимые библиотеки -->
    <script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/pdfmake.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/vfs_fonts.js"></script>
    <script src="../scan.js?v=<?php echo asset_version('../scan.js'); ?>"></script>
    <script src="js/receiver.js?v=<?php echo asset_version('js/receiver.js'); ?>"></script>
</body>
</html>
