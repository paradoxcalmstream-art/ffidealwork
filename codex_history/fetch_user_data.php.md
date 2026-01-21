# История файла fetch_user_data.php

- 2025-12-31 — добавлены поля telegram_id, telegram_linked (boolean) и telegram_link_date (datetime) в ответ API. telegram_link_date получается из таблицы telegram_link_history (дата последней привязки). Используется для отображения статуса привязки Telegram в личном кабинете.
