<?php
/**
 * РЕГИСТРАЦИЯ WEBHOOK ДЛЯ УВЕДОМЛЕНИЙ О ПЛАТЕЖАХ
 * Запускается ОДИН РАЗ для настройки
 */

require_once __DIR__ . '/../tochka_api.php';

header('Content-Type: text/plain; charset=utf-8');

echo "=== РЕГИСТРАЦИЯ WEBHOOK В ТОЧКА БАНК ===\n\n";

// URL вашего webhook
$webhookUrl = "https://ffideal.ru/tochka/webhook.php";

echo "URL webhook: $webhookUrl\n";
echo "События: Платежи (Acquiring)\n\n";

// Подготовка данных для регистрации webhook
$data = [
    'url' => $webhookUrl,
    'events' => ['payment'] // События о платежах
];

echo "Отправка запроса на создание webhook...\n";

// Получаем токен доступа из функции API
try {
    $tokenData = tochka_get_access_token();
    if (!$tokenData || !isset($tokenData['access_token'])) {
        echo "❌ ОШИБКА: Не удалось получить access_token\n";
        exit(1);
    }
    $accessToken = $tokenData['access_token'];
} catch (Exception $e) {
    echo "❌ ОШИБКА получения токена: " . $e->getMessage() . "\n";
    exit(1);
}

// Создаём webhook через API
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'https://enter.tochka.com/api/v1/webhooks');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $accessToken,
    'Content-Type: application/json'
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "\nОтвет сервера (HTTP $httpCode):\n";
echo $response . "\n\n";

if ($httpCode === 200 || $httpCode === 201) {
    echo "✅ WEBHOOK УСПЕШНО ЗАРЕГИСТРИРОВАН!\n\n";
    echo "Теперь при каждой оплате Точка Банк будет отправлять уведомление на:\n";
    echo "$webhookUrl\n\n";
    echo "Проверить логи webhook:\n";
    echo "tail -f logs/tochka_webhook.log\n";
} else {
    echo "❌ ОШИБКА РЕГИСТРАЦИИ\n";
    echo "Возможные причины:\n";
    echo "1. Нет прав ManageWebhookData\n";
    echo "2. URL недоступен (должен быть HTTPS на порту 443)\n";
    echo "3. Webhook уже существует\n\n";
    echo "Обратитесь в поддержку Точка Банк для активации прав\n";
}
