# История файла api/get_telegram_link.php

- 2025-12-31 — создан API для генерации ссылки на бота с user_id. API проверяет авторизацию пользователя, проверяет флаг telegram_link_enabled, применяет rate limiting (5 попыток в час), формирует ссылку вида https://t.me/{TG_AUTH_USERNAME}?start={user_id} и возвращает JSON с ссылкой, именем бота и инструкцией.
