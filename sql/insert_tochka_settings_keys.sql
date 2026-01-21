-- Добавление ключей настроек Точки для эквайринга/СБП
-- Скрипт идемпотентен, значения можно заполнить через админку

INSERT INTO `settings` (`name`, `value`) VALUES
  ('tochka_customer_code', ''),
  ('tochka_acquiring_merchant_id', '')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
