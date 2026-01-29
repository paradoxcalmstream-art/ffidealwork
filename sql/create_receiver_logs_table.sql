-- Создание таблицы для логов приёмщика
-- Логи разделены по блокам: QR приёмка, Ручная приёмка, FBS

CREATE TABLE IF NOT EXISTS `receiver_logs` (
  `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `block_type` ENUM('qr', 'manual', 'fbs') NOT NULL COMMENT 'Тип блока: QR приёмка, Ручная приёмка, FBS',
  `event_type` ENUM('success', 'error', 'warning', 'info') NOT NULL DEFAULT 'info' COMMENT 'Тип события',
  `message` TEXT NOT NULL COMMENT 'Сообщение',
  `user_id` INT(11) UNSIGNED DEFAULT NULL COMMENT 'ID пользователя',
  `ip_address` VARCHAR(45) DEFAULT NULL COMMENT 'IP адрес',
  `user_agent` TEXT DEFAULT NULL COMMENT 'User Agent браузера',
  `request_uri` VARCHAR(500) DEFAULT NULL COMMENT 'URI запроса',
  `request_method` VARCHAR(10) DEFAULT NULL COMMENT 'HTTP метод',
  `request_data` LONGTEXT DEFAULT NULL COMMENT 'Данные запроса (JSON)',
  `response_data` LONGTEXT DEFAULT NULL COMMENT 'Данные ответа (JSON)',
  `error_stack` TEXT DEFAULT NULL COMMENT 'Stack trace ошибки',
  `order_id` INT(11) UNSIGNED DEFAULT NULL COMMENT 'ID заказа (если есть)',
  `shipment_id` INT(11) UNSIGNED DEFAULT NULL COMMENT 'ID отправления (если есть)',
  `branch_code` VARCHAR(50) DEFAULT NULL COMMENT 'Код филиала',
  `duration_ms` INT(11) UNSIGNED DEFAULT NULL COMMENT 'Время выполнения в миллисекундах',
  `browser_info` TEXT DEFAULT NULL COMMENT 'Информация о браузере (JSON)',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Время создания',
  PRIMARY KEY (`id`),
  KEY `idx_block_type` (`block_type`),
  KEY `idx_event_type` (`event_type`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_order_id` (`order_id`),
  KEY `idx_shipment_id` (`shipment_id`),
  KEY `idx_branch_code` (`branch_code`),
  KEY `idx_block_event` (`block_type`, `event_type`),
  KEY `idx_created_block` (`created_at`, `block_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Логи приёмщика (QR, Ручная приёмка, FBS)';
