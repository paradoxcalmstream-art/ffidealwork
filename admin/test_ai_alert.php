<?php
// test_ai_alert.php
require_once 'lib/telegram_notifier.php';

// Удаляем файл блокировки, чтобы тест сработал сразу (игнорируя 5 минут)
@unlink(sys_get_temp_dir() . '/ff_tg_critical.lock');

echo "<h3>🚀 Запуск теста AI-уведомлений...</h3>";

// Симулируем страшную ошибку
$fakeError = "Fatal error: Uncaught mysqli_sql_exception: Table 'ffideal.users' doesn't exist in /var/www/index.php:42";

// Отправляем как критическую
$result = TelegramNotifier::send(TelegramNotifier::TOPIC_CRITICAL, "🔥 ТЕСТОВАЯ ОШИБКА:\n" . $fakeError);

if ($result) {
    echo "<p style='color:green'>✅ Успешно! Проверь свой Telegram.</p>";
    echo "<p>Ты должен увидеть ошибку + <b>совет от ИИ</b>.</p>";
} else {
    echo "<p style='color:red'>❌ Не отправлено. Проверь логи или настройки получателей.</p>";
}
?>