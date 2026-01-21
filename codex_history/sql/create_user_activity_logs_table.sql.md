# История файла sql/create_user_activity_logs_table.sql

- 2026-01-01 — создана SQL миграция для таблицы user_activity_logs: логирование активности пользователей (user_id, action, page_url, ip_address, user_agent, request_method, request_data JSON), добавлены индексы (idx_user_id, idx_action, idx_created_at, idx_user_action) и внешний ключ на usersff с каскадным удалением. Миграция идемпотентна.
