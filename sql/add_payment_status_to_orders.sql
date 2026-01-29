-- Добавление колонки payment_status в таблицу orders для отслеживания статуса оплаты
-- Статусы: 'не оплачен' (по умолчанию), 'оплачен'

ALTER TABLE `orders`
ADD COLUMN `payment_status` VARCHAR(50) DEFAULT 'не оплачен' COMMENT 'Статус оплаты заказа' AFTER `status`;
