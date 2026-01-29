-- Миграция: расширение типа chat_id до BIGINT для поддержки 64-битных идентификаторов Telegram
-- В таблице driver_route_sequence поле chat_id входит в состав первичного ключа,
-- поэтому изменение выполняется в одном операторе ALTER TABLE без удаления ключа.
ALTER TABLE driver_route_sequence
    MODIFY chat_id BIGINT NOT NULL;
