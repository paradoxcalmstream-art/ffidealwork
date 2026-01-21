# История файла lib/telegram_notifier.php

- 2026-01-01 — создан класс TelegramNotifier для отправки уведомлений админам в Telegram: методы sendToAdmins() и sendToUser(), форматирование сообщений с эмодзи по severity (🚨 critical, ⚠️ high, 🔔 medium, ℹ️ low), проверка флагов функций из settings (telegram_notifications_enabled, system_telegram_errors_enabled, system_telegram_security_enabled), поддержка категорий (security, php_error), автоматическое получение списка админов с привязанным Telegram из usersff.
