-- Скрипт для очистки старых логов из таблицы receiver_logs
-- Удаляет успешные операции и информационные сообщения старше 30 дней
-- Удаляет ошибки старше 90 дней

-- Удаление success и info логов старше 30 дней
DELETE FROM receiver_logs
WHERE event_type IN ('success', 'info')
AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY);

-- Удаление error логов старше 90 дней
DELETE FROM receiver_logs
WHERE event_type = 'error'
AND created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);

-- Удаление warning логов старше 60 дней (компромисс между success и error)
DELETE FROM receiver_logs
WHERE event_type = 'warning'
AND created_at < DATE_SUB(NOW(), INTERVAL 60 DAY);
