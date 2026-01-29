# История файла admin/settings_features.php

- 2026-01-01 — добавлены флаги для управления Telegram уведомлениями системы: system_telegram_errors_enabled (уведомления об ошибках высокого/критического уровня), system_telegram_security_enabled (уведомления о событиях безопасности), system_telegram_activity_enabled (уведомления о подозрительной активности). Добавлены соответствующие чекбоксы в UI с описаниями.
- 2025-12-31 — создана админ-панель управления флагами функций Telegram. Панель позволяет включать/выключать: привязку Telegram через ЛК, восстановление пароля через Telegram, уведомления в Telegram и уведомления на email о Telegram. Использует существующую таблицу settings и функции getSettingValue()/saveSettingValue(). Все изменения логируются через log_system_event().
