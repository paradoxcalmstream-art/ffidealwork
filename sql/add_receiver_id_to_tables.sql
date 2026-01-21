-- Добавление receiver_id для отслеживания истории приёмок
-- Дата: 2026-01-02

-- 1. Добавляем receiver_id в shipments (для ручной приёмки)
ALTER TABLE `shipments` 
ADD COLUMN `receiver_id` INT(11) UNSIGNED DEFAULT NULL COMMENT 'ID приёмщика, который принял заказ' AFTER `user_id`,
ADD INDEX `idx_shipments_receiver_id` (`receiver_id`);

-- 2. Добавляем receiver_id в fbs (для FBS приёмки)
ALTER TABLE `fbs` 
ADD COLUMN `receiver_id` INT(11) UNSIGNED DEFAULT NULL COMMENT 'ID приёмщика, который принял FBS заказ' AFTER `cash_paid`,
ADD INDEX `idx_fbs_receiver_id` (`receiver_id`);

-- 3. Проверяем, что confirmed_by существует в order_reception_confirmations (уже есть, но убеждаемся)
-- Поле confirmed_by уже существует в таблице order_reception_confirmations
-- Добавляем индекс для быстрого поиска по приёмщику
ALTER TABLE `order_reception_confirmations` 
ADD INDEX `idx_order_reception_confirmations_confirmed_by` (`confirmed_by`);
