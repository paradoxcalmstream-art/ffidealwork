# История файла api/get_user_activity.php

- 2026-01-01 — создан API endpoint для получения активности пользователя: фильтрация по user_id (обязательный), action, date_from, date_to, пагинация (page, per_page), возврат данных из user_activity_logs (id, action, page_url, ip_address, user_agent, request_method, request_data JSON, created_at), проверка существования таблицы user_activity_logs перед запросом.
