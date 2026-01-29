<?php
// lib/AiAssistant.php
require_once __DIR__ . '/../db_connection.php';

class AiAssistant {
    private $apiKey;
    private $model;
    private $systemPrompt;
    private $apiUrl = 'https://generativelanguage.googleapis.com/v1beta/models/';

    public function __construct() {
        $this->loadSettings();
    }

    /**
     * Загрузка настроек из БД
     */
    private function loadSettings() {
        global $conn;
        
        // Значения по умолчанию
        $settings = [
            'gemini_api_key' => '',
            'gemini_model' => 'gemini-1.5-flash',
            'ai_system_prompt' => 'Ты помощник разработчика.'
        ];

        // Пытаемся достать из БД
        if ($conn) {
            $sql = "SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('gemini_api_key', 'gemini_model', 'ai_system_prompt')";
            $result = $conn->query($sql);
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $settings[$row['setting_key']] = $row['setting_value'];
                }
            }
        }

        $this->apiKey = $settings['gemini_api_key'];
        $this->model = $settings['gemini_model'];
        $this->systemPrompt = $settings['ai_system_prompt'];
    }

    /**
     * Анализирует ошибку
     */
    public function analyzeError($errorText, $context = '') {
        if (empty($this->apiKey)) {
            return "⚠️ Ошибка: API ключ не настроен. Зайдите в раздел 'Настройки ИИ'.";
        }

        $userMessage = "ОШИБКА:\n$errorText\n\n";
        if ($context) {
            $userMessage .= "КОНТЕКСТ:\n$context";
        }

        return $this->sendRequest($this->systemPrompt, $userMessage);
    }

    /**
     * Отправка запроса (cURL)
     */
    private function sendRequest($systemInstruction, $userText) {
        $url = $this->apiUrl . $this->model . ":generateContent?key=" . $this->apiKey;

        $data = [
            "contents" => [
                [
                    "parts" => [
                        ["text" => $systemInstruction . "\n\n" . $userText]
                    ]
                ]
            ]
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);

        $response = curl_exec($ch);
        
        if (curl_errno($ch)) {
            return "Ошибка сети: " . curl_error($ch);
        }
        curl_close($ch);

        $json = json_decode($response, true);

        if (isset($json['candidates'][0]['content']['parts'][0]['text'])) {
            return $json['candidates'][0]['content']['parts'][0]['text'];
        } elseif (isset($json['error'])) {
            return "Ошибка Gemini API: " . ($json['error']['message'] ?? 'Unknown error');
        }

        return "Пустой ответ от сервера Google.";
    }
}
?>