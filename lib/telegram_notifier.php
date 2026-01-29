<?php
require_once __DIR__ . '/../db_connection.php';

class TelegramNotifier {
    // Топики (каналы)
    const TOPIC_CRITICAL = 'critical'; 
    const TOPIC_ORDER    = 'order';    
    const TOPIC_SECURITY = 'security'; 

    /**
     * Главный метод отправки (С защитой от спама и ИИ)
     */
    public static function send($topic, $message, $parseMode = 'HTML') {
        global $conn;

        // 1. Анти-Спам (только для ошибок)
        if ($topic === self::TOPIC_CRITICAL) {
            if (self::isRateLimited()) return false;

            // === 🤖 ИНТЕГРАЦИЯ С AI ===
            try {
                $aiFile = __DIR__ . '/AiAssistant.php';
                if (file_exists($aiFile)) {
                    require_once $aiFile;
                    $ai = new AiAssistant();
                    $aiAdvice = $ai->analyzeError($message . "\n\nЗадача: Кратко (1 предл.) объясни причину и дай SQL/код решения.");
                    $message .= "\n\n🧠 <b>Анализ AI:</b>\n" . htmlspecialchars($aiAdvice);
                }
            } catch (Exception $e) {
                // Игнорируем ошибки ИИ
            }
        }

        // 2. Получаем токен (Сначала env, потом БД)
        $botToken = self::getBotToken();
        if (empty($botToken)) {
            error_log("TelegramNotifier: Токен не найден ни в .env, ни в БД!");
            return false;
        }

        // 3. Рассылка получателям
        $sql = "SELECT chat_id FROM telegram_recipients WHERE is_active = 1 AND topics LIKE ?";
        $stmt = $conn->prepare($sql);
        $search = '%"' . $topic . '"%';
        $stmt->bind_param("s", $search);
        $stmt->execute();
        $result = $stmt->get_result();

        $successCount = 0;
        while ($row = $result->fetch_assoc()) {
            if (self::sendMessageCURL($botToken, $row['chat_id'], $message, $parseMode)) {
                $successCount++;
            }
        }
        
        return $successCount > 0;
    }

    /**
     * Принудительная отправка (Для тестов из админки)
     */
    public static function sendForce($chatId, $message) {
        $botToken = self::getBotToken();
        if (empty($botToken)) return false;
        
        return self::sendMessageCURL($botToken, $chatId, $message, 'HTML');
    }

    /**
     * Вспомогательный: Получение токена
     */
    private static function getBotToken() {
        global $conn;
        // 1. Пробуем файл
        $token = env('TELEGRAM_BOT_TOKEN', '');
        
        // 2. Если пусто — пробуем базу
        if (empty($token) && $conn) {
            $res = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key='telegram_bot_token'");
            if ($res && $row = $res->fetch_assoc()) {
                $token = $row['setting_value'];
            }
        }
        return $token;
    }

    /**
     * Отправка через cURL
     */
    private static function sendMessageCURL($token, $chatId, $text, $parseMode) {
        $url = "https://api.telegram.org/bot$token/sendMessage";
        $data = [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => $parseMode,
            'disable_web_page_preview' => true
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Если старый сервер без SSL
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        
        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($httpCode != 200) {
            error_log("TG Send Error [$chatId]: Code $httpCode. Response: $result. Curl Error: $error");
            return false;
        }
        return true;
    }

    /**
     * Глушитель (Rate Limiter)
     */
    private static function isRateLimited() {
        $lockFile = sys_get_temp_dir() . '/ff_tg_critical.lock';
        if (file_exists($lockFile)) {
            if (time() - filemtime($lockFile) < 300) return true; // 5 минут
        }
        touch($lockFile);
        return false;
    }
}
?>