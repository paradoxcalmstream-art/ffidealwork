# История файла lib/activity_logger.php

- 2026-01-01 — создан класс ActivityLogger для логирования активности пользователей: автоматическое извлечение IP и user_agent из $_SERVER, методы logActivity() (основной), logPageView(), logOrderCreate(), logOrderStatusChange(), logLogin(), logLogout(). Все методы проверяют существование таблицы user_activity_logs перед записью.
