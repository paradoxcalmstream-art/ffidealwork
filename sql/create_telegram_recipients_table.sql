CREATE TABLE IF NOT EXISTS `telegram_recipients` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL COMMENT 'Имя сотрудника',
  `chat_id` varchar(50) NOT NULL COMMENT 'Telegram ID',
  `topics` text NOT NULL COMMENT 'JSON список подписок: ["critical", "order", "security"]',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_chat_id` (`chat_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
