<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../lib/settings_helper.php';

session_start();
requireRole(['admin']);

$settingKeys = [
    'tochka_sbp_enabled',
    'tochka_api_key',
    'tochka_merchant_id',
    'tochka_account_id',
    'tochka_customer_code',
    'tochka_acquiring_merchant_id',
];

$settings = [];
foreach ($settingKeys as $key) {
    $settings[$key] = getSettingValue($conn, $key);
}

$cityPaymentTableExists = false;
if ($result = $conn->query("SHOW TABLES LIKE 'city_payment_methods'")) {
    $cityPaymentTableExists = $result->num_rows > 0;
    $result->close();
}

$cities = [];
if ($cityPaymentTableExists) {
    $query = "
        SELECT c.id, c.name, COALESCE(pm.sbp_enabled, 1) AS sbp_enabled
        FROM cities c
        LEFT JOIN city_payment_methods pm ON pm.city_id = c.id
        WHERE c.is_active = 1
        ORDER BY c.name ASC
    ";
} else {
    $query = "
        SELECT c.id, c.name, 1 AS sbp_enabled
        FROM cities c
        WHERE c.is_active = 1
        ORDER BY c.name ASC
    ";
}

if ($stmt = $conn->prepare($query)) {
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $cities[] = $row;
        }
    }
    $stmt->close();
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$rawInput = file_get_contents('php://input');
$requestJson = null;
if (is_string($rawInput) && stripos($contentType, 'application/json') !== false) {
    $requestJson = json_decode($rawInput, true);
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && (($requestJson['action'] ?? '') === 'save_city_sbp' || ($_POST['action'] ?? '') === 'save_city_sbp')
) {
    header('Content-Type: application/json; charset=utf-8');

    if (!$cityPaymentTableExists) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Таблица city_payment_methods ещё не создана']);
        exit;
    }

    $payload = $requestJson ?: $_POST;
    $citiesPayload = $payload['cities'] ?? [];

    if (!is_array($citiesPayload)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Некорректный формат данных']);
        exit;
    }

    $statuses = [];
    foreach ($citiesPayload as $item) {
        if (!is_array($item)) {
            continue;
        }
        $cityId = isset($item['city_id']) ? (int)$item['city_id'] : 0;
        if ($cityId <= 0) {
            continue;
        }
        $statuses[$cityId] = !empty($item['sbp_enabled']) ? 1 : 0;
    }

    if ($statuses === []) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Не переданы данные по городам']);
        exit;
    }

    $existingIds = [];
    if ($res = $conn->query('SELECT id FROM cities WHERE is_active = 1')) {
        while ($row = $res->fetch_assoc()) {
            $existingIds[(int)$row['id']] = true;
        }
        $res->close();
    }

    $filtered = array_intersect_key($statuses, $existingIds);
    if ($filtered === []) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Нет актуальных городов для обновления']);
        exit;
    }

    if ($stmt = $conn->prepare('INSERT INTO city_payment_methods (city_id, sbp_enabled) VALUES (?, ?) ON DUPLICATE KEY UPDATE sbp_enabled = VALUES(sbp_enabled)')) {
        foreach ($filtered as $cityId => $sbpEnabled) {
            $stmt->bind_param('ii', $cityId, $sbpEnabled);
            $stmt->execute();
        }
        $stmt->close();
    }

    echo json_encode([
        'success' => true,
        'message' => 'Настройки СБП по городам сохранены',
        'updated' => count($filtered),
    ]);
    exit;
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $settings['tochka_sbp_enabled'] = isset($_POST['tochka_sbp_enabled']) ? '1' : '0';
    $settings['tochka_api_key'] = trim($_POST['tochka_api_key'] ?? '');
    $settings['tochka_merchant_id'] = trim($_POST['tochka_merchant_id'] ?? '');
    $settings['tochka_account_id'] = trim($_POST['tochka_account_id'] ?? '');
    $settings['tochka_customer_code'] = trim($_POST['tochka_customer_code'] ?? '');
    $settings['tochka_acquiring_merchant_id'] = trim($_POST['tochka_acquiring_merchant_id'] ?? '');

    foreach ($settings as $name => $value) {
        saveSettingValue($conn, $name, $value);
    }

    $message = 'Настройки обновлены';
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Настройки СБП Точка</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f6f7fb;
            margin: 0;
            padding: 20px;
            color: #0f172a;
        }
        .container {
            max-width: 640px;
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
        .form-group {
            margin-bottom: 16px;
        }
        label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
        }
        input[type="text"] {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 14px;
            box-sizing: border-box;
        }
        .checkbox-row {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 16px;
        }
        button {
            background-color: #2563eb;
            color: #fff;
            border: none;
            padding: 12px 16px;
            font-size: 14px;
            border-radius: 8px;
            cursor: pointer;
        }
        button:hover {
            background-color: #1d4ed8;
        }
        .table-block {
            margin-top: 24px;
            border-top: 1px solid #e2e8f0;
            padding-top: 16px;
        }
        .city-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }
        .city-table th,
        .city-table td {
            padding: 8px 6px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 14px;
        }
        .city-table th {
            text-align: left;
            font-weight: 600;
            color: #475569;
        }
        .city-table td:last-child {
            text-align: center;
        }
        .message {
            padding: 12px;
            margin-bottom: 16px;
            background: #ecfdf3;
            border: 1px solid #4ade80;
            color: #166534;
            border-radius: 8px;
        }
        .message.error {
            background: #fef2f2;
            border-color: #f87171;
            color: #991b1b;
        }
    </style>
</head>
<body>
    <div class="container">
        <div style="margin-bottom: 16px;">
            <a href="settings.php" style="text-decoration: none; color: #2563eb; display: inline-block; margin-right: 12px;">← Назад в центр управления</a>
            <a href="../index.php" style="text-decoration: none; color: #64748b; display: inline-block; font-size: 14px;">Админка</a>
        </div>
        <h1>Настройки СБП Точка</h1>
        <?php if ($message !== ''): ?>
            <div class="message"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <form method="post">
            <div class="checkbox-row">
                <input type="checkbox" id="tochka_sbp_enabled" name="tochka_sbp_enabled" value="1" <?php echo $settings['tochka_sbp_enabled'] === '1' ? 'checked' : ''; ?>>
                <label for="tochka_sbp_enabled">Включить оплату через СБП</label>
            </div>
            <div class="form-group">
                <label for="tochka_api_key">API-ключ</label>
                <input type="text" id="tochka_api_key" name="tochka_api_key" value="<?php echo htmlspecialchars($settings['tochka_api_key'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="form-group">
                <label for="tochka_merchant_id">Merchant ID</label>
                <input type="text" id="tochka_merchant_id" name="tochka_merchant_id" value="<?php echo htmlspecialchars($settings['tochka_merchant_id'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="form-group">
                <label for="tochka_account_id">Account ID</label>
                <input type="text" id="tochka_account_id" name="tochka_account_id" value="<?php echo htmlspecialchars($settings['tochka_account_id'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="form-group">
                <label for="tochka_customer_code">Customer Code (эквайринг)</label>
                <div style="display:flex; gap:8px; align-items:center;">
                    <input type="text" id="tochka_customer_code" name="tochka_customer_code" value="<?php echo htmlspecialchars($settings['tochka_customer_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" style="flex:1;">
                    <button type="button" id="btnFetchCustomerCode" style="width:180px;">Получить из API</button>
                </div>
                <small>Забирается из GET /open-banking/v1.0/customers (customerType = Business).</small>
                <div id="customerCodeStatus" style="font-size:13px; color:#475569; margin-top:6px;"></div>
            </div>
            <div class="form-group">
                <label for="tochka_acquiring_merchant_id">Merchant ID (эквайринг, 15 цифр)</label>
                <div style="display:flex; gap:8px; align-items:center;">
                    <input type="text" id="tochka_acquiring_merchant_id" name="tochka_acquiring_merchant_id" value="<?php echo htmlspecialchars($settings['tochka_acquiring_merchant_id'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" style="flex:1;">
                    <button type="button" id="btnFetchAcqMerchant" style="width:180px;">Получить из API</button>
                </div>
                <small>GET /acquiring/v1.0/retailers?customerCode=... (нужен customerCode)</small>
                <div id="merchantIdStatus" style="font-size:13px; color:#475569; margin-top:6px;"></div>
            </div>
            <button type="submit">Сохранить</button>
        </form>
        <div class="table-block">
            <h2 style="margin: 0 0 8px; font-size: 18px;">СБП по городам</h2>
            <p style="margin: 0 0 12px; color: #475569;">Включайте или отключайте приём оплаты через СБП в каждом городе. По умолчанию все города активны.</p>
            <div id="citySaveResult" class="message" style="display:none;"></div>
            <?php if (count($cities) === 0): ?>
                <p style="color:#475569;">Нет активных городов для отображения.</p>
            <?php else: ?>
                <form id="citySbpForm">
                    <table class="city-table">
                        <thead>
                            <tr>
                                <th>Город</th>
                                <th>СБП</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cities as $city): ?>
                                <tr data-city-id="<?php echo (int)$city['id']; ?>">
                                    <td><?php echo htmlspecialchars($city['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <input
                                            type="checkbox"
                                            name="city_sbp[]"
                                            value="<?php echo (int)$city['id']; ?>"
                                            <?php echo ((int)$city['sbp_enabled'] === 1) ? 'checked' : ''; ?>
                                        >
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <button type="submit" style="margin-top:12px;">Сохранить статусы</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
<script>
document.getElementById('btnFetchCustomerCode')?.addEventListener('click', async () => {
    const statusEl = document.getElementById('customerCodeStatus');
    const inputEl = document.getElementById('tochka_customer_code');
    statusEl.textContent = 'Запрос к Tochka API...';
    try {
        const res = await fetch('get_tochka_customer_code.php');
        const text = await res.text();
        let data;
        try {
            data = JSON.parse(text);
        } catch (e) {
            throw new Error('Некорректный ответ (не JSON): ' + text.slice(0, 200));
        }
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Ошибка запроса');
        }
        inputEl.value = data.customer_code || '';
        statusEl.textContent = data.details || 'Код получен';
    } catch (err) {
        statusEl.textContent = 'Ошибка: ' + (err?.message || err);
    }
});

const statusMerchant = document.getElementById('merchantIdStatus');
const inputMerchant = document.getElementById('tochka_acquiring_merchant_id');
document.getElementById('btnFetchAcqMerchant')?.addEventListener('click', async () => {
    statusMerchant.textContent = 'Запрос к Tochka API...';
    try {
        const res = await fetch('get_tochka_merchant_id.php');
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Ошибка запроса');
        }
        inputMerchant.value = data.merchant_id || '';
        statusMerchant.textContent = data.details || 'Merchant ID получен';
    } catch (err) {
        statusMerchant.textContent = 'Ошибка: ' + (err?.message || err);
    }
});

const cityForm = document.getElementById('citySbpForm');
const cityResult = document.getElementById('citySaveResult');
cityForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!cityForm || !cityResult) return;

    const checkboxes = cityForm.querySelectorAll('input[name="city_sbp[]"]');
    const payload = Array.from(checkboxes).map((checkbox) => ({
        city_id: Number(checkbox.value),
        sbp_enabled: checkbox.checked ? 1 : 0,
    }));

    cityResult.style.display = 'block';
    cityResult.classList.remove('error');
    cityResult.textContent = 'Сохранение...';

    try {
        const response = await fetch('settings_sbp.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                action: 'save_city_sbp',
                cities: payload,
            }),
        });

        const data = await response.json();
        if (!response.ok || !data.success) {
            throw new Error(data?.message || 'Ошибка сохранения');
        }

        cityResult.textContent = data.message + (data.updated ? ` (обновлено: ${data.updated})` : '');
    } catch (error) {
        cityResult.classList.add('error');
        cityResult.textContent = 'Ошибка: ' + (error?.message || error);
    }
});
</script>
</body>
</html>
