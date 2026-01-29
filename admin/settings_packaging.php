<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';

session_start();
requireRole(['admin']);

$message = '';

// Обработка сохранения настроек
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'save_city_packaging') {
        header('Content-Type: application/json; charset=utf-8');
        
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }
        
        $cityIds = $input['city_ids'] ?? [];
        $boxesEnabled = $input['boxes_enabled'] ?? [];
        $palletsEnabled = $input['pallets_enabled'] ?? [];
        
        if (empty($cityIds) || !is_array($cityIds)) {
            echo json_encode(['success' => false, 'message' => 'Не указаны города']);
            exit;
        }
        
        $conn->begin_transaction();
        try {
            foreach ($cityIds as $cityId) {
                $cityId = (int)$cityId;
                $boxes = isset($boxesEnabled[$cityId]) ? 1 : 0;
                $pallets = isset($palletsEnabled[$cityId]) ? 1 : 0;
                
                $stmt = $conn->prepare("UPDATE cities SET boxes_enabled = ?, pallets_enabled = ? WHERE id = ?");
                $stmt->bind_param("iii", $boxes, $pallets, $cityId);
                $stmt->execute();
                $stmt->close();
            }
            
            $conn->commit();
            echo json_encode(['success' => true, 'message' => 'Настройки сохранены']);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Ошибка: ' . $e->getMessage()]);
        }
        exit;
    }
}

// Получаем список городов
$cities = [];
$query = "SELECT id, name, boxes_enabled, pallets_enabled FROM cities WHERE is_active = 1 ORDER BY name ASC";
if ($stmt = $conn->prepare($query)) {
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $cities[] = $row;
        }
    }
    $stmt->close();
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Настройки типов отправки по городам</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f6f7fb;
            margin: 0;
            padding: 20px;
            color: #0f172a;
        }
        .container {
            max-width: 900px;
            margin: 0 auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.06);
            padding: 24px;
        }
        h1 {
            margin-top: 0;
            font-size: 22px;
        }
        .back-link {
            display: inline-block;
            margin-bottom: 16px;
            text-decoration: none;
            color: #2563eb;
        }
        .city-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
        }
        .city-table th,
        .city-table td {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }
        .city-table th {
            font-weight: 600;
            color: #475569;
            background-color: #f8fafc;
        }
        .city-table td:last-child,
        .city-table td:nth-child(2),
        .city-table td:nth-child(3) {
            text-align: center;
        }
        .checkbox-cell {
            text-align: center;
        }
        button {
            background-color: #2563eb;
            color: #fff;
            border: none;
            padding: 12px 24px;
            font-size: 14px;
            border-radius: 8px;
            cursor: pointer;
            margin-top: 16px;
        }
        button:hover {
            background-color: #1d4ed8;
        }
        button:disabled {
            background-color: #94a3b8;
            cursor: not-allowed;
        }
        .message {
            padding: 12px;
            margin-bottom: 16px;
            background: #ecfdf3;
            border: 1px solid #4ade80;
            color: #166534;
            border-radius: 8px;
            display: none;
        }
        .message.error {
            background: #fef2f2;
            border-color: #f87171;
            color: #991b1b;
        }
        .message.show {
            display: block;
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="settings.php" class="back-link">← Назад в центр управления</a>
        <h1>Настройки типов отправки по городам</h1>
        <div id="message" class="message"></div>
        
        <?php if (count($cities) === 0): ?>
            <p style="color:#475569;">Нет активных городов для отображения.</p>
        <?php else: ?>
            <form id="packagingForm">
                <table class="city-table">
                    <thead>
                        <tr>
                            <th>Город</th>
                            <th class="checkbox-cell">Короба</th>
                            <th class="checkbox-cell">Паллеты</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cities as $city): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($city['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="checkbox-cell">
                                    <input
                                        type="checkbox"
                                        name="boxes_enabled[<?php echo (int)$city['id']; ?>]"
                                        value="1"
                                        <?php echo ((int)$city['boxes_enabled'] === 1) ? 'checked' : ''; ?>
                                    >
                                </td>
                                <td class="checkbox-cell">
                                    <input
                                        type="checkbox"
                                        name="pallets_enabled[<?php echo (int)$city['id']; ?>]"
                                        value="1"
                                        <?php echo ((int)$city['pallets_enabled'] === 1) ? 'checked' : ''; ?>
                                    >
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <button type="submit">Сохранить настройки</button>
            </form>
        <?php endif; ?>
    </div>
    
    <script>
        document.getElementById('packagingForm')?.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const cityIds = [];
            const boxesEnabled = {};
            const palletsEnabled = {};
            
            // Собираем данные из формы
            for (const [key, value] of formData.entries()) {
                if (key.startsWith('boxes_enabled[')) {
                    const cityId = parseInt(key.match(/\[(\d+)\]/)[1]);
                    cityIds.push(cityId);
                    boxesEnabled[cityId] = value === '1';
                } else if (key.startsWith('pallets_enabled[')) {
                    const cityId = parseInt(key.match(/\[(\d+)\]/)[1]);
                    if (!cityIds.includes(cityId)) {
                        cityIds.push(cityId);
                    }
                    palletsEnabled[cityId] = value === '1';
                }
            }
            
            // Убеждаемся, что все города имеют значения
            cityIds.forEach(id => {
                if (!(id in boxesEnabled)) boxesEnabled[id] = false;
                if (!(id in palletsEnabled)) palletsEnabled[id] = false;
            });
            
            const submitBtn = this.querySelector('button[type="submit"]');
            const messageEl = document.getElementById('message');
            
            submitBtn.disabled = true;
            submitBtn.textContent = 'Сохранение...';
            
            try {
                const response = await fetch('settings_packaging.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        action: 'save_city_packaging',
                        city_ids: cityIds,
                        boxes_enabled: boxesEnabled,
                        pallets_enabled: palletsEnabled
                    })
                });
                
                const data = await response.json();
                
                if (data.success) {
                    messageEl.textContent = data.message || 'Настройки успешно сохранены';
                    messageEl.className = 'message show';
                    setTimeout(() => {
                        messageEl.className = 'message';
                    }, 3000);
                } else {
                    messageEl.textContent = data.message || 'Ошибка при сохранении';
                    messageEl.className = 'message error show';
                }
            } catch (error) {
                messageEl.textContent = 'Ошибка сети: ' + error.message;
                messageEl.className = 'message error show';
            } finally {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Сохранить настройки';
            }
        });
    </script>
</body>
</html>
