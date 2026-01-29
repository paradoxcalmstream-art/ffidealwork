# История файла sql/expand_system_logs_table.sql

- 2026-01-01 — создана SQL миграция для расширения таблицы system_logs: добавлены поля user_id, ip_address, user_agent, request_uri, request_method, severity, category, добавлены индексы для оптимизации запросов (idx_user_id, idx_ip_address, idx_type_severity, idx_category, idx_created_at). Миграция идемпотентна и проверяет существование колонок и индексов перед добавлением.
