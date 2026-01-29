-- Создание таблицы user_sessions для отслеживания активных сессий и видимости
-- Скрипт идемпотентен и может выполняться повторно

SET @usersff_id_type := (
  SELECT COLUMN_TYPE
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'usersff'
    AND COLUMN_NAME = 'id'
  LIMIT 1
);

SET @user_sessions_exists := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.TABLES
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'user_sessions'
);

SET @create_user_sessions_sql := IF(
  @user_sessions_exists = 0,
  CONCAT(
    'CREATE TABLE `user_sessions` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `user_id` ', @usersff_id_type, ' NOT NULL,
      `session_id` VARCHAR(255) NOT NULL,
      `ip_address` VARCHAR(45) NULL,
      `user_agent` TEXT NULL,
      `page_url` VARCHAR(500) NULL,
      `last_activity` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uniq_session` (`session_id`),
      KEY `idx_user_id` (`user_id`),
      KEY `idx_last_activity` (`last_activity`),
      KEY `idx_user_activity` (`user_id`, `last_activity`),
      CONSTRAINT `fk_user_sessions_user`
        FOREIGN KEY (`user_id`) REFERENCES `usersff`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
  ),
  'SELECT "Table user_sessions already exists"'
);

PREPARE stmt FROM @create_user_sessions_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
