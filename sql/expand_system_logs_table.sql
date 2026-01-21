-- Расширение таблицы system_logs для поддержки дополнительных полей
-- Скрипт идемпотентен и может выполняться повторно

-- Проверка существования колонок перед добавлением
SET @user_id_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND COLUMN_NAME = 'user_id'
);

SET @ip_address_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND COLUMN_NAME = 'ip_address'
);

SET @user_agent_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND COLUMN_NAME = 'user_agent'
);

SET @request_uri_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND COLUMN_NAME = 'request_uri'
);

SET @request_method_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND COLUMN_NAME = 'request_method'
);

SET @severity_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND COLUMN_NAME = 'severity'
);

SET @category_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND COLUMN_NAME = 'category'
);

-- Добавление колонки user_id
SET @add_user_id_sql := IF(
    @user_id_exists = 0,
    'ALTER TABLE `system_logs` ADD COLUMN `user_id` INT NULL AFTER `id`',
    'SELECT "Column user_id already exists"'
);
PREPARE stmt FROM @add_user_id_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Добавление колонки ip_address
SET @add_ip_address_sql := IF(
    @ip_address_exists = 0,
    'ALTER TABLE `system_logs` ADD COLUMN `ip_address` VARCHAR(45) NULL AFTER `user_id`',
    'SELECT "Column ip_address already exists"'
);
PREPARE stmt FROM @add_ip_address_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Добавление колонки user_agent
SET @add_user_agent_sql := IF(
    @user_agent_exists = 0,
    'ALTER TABLE `system_logs` ADD COLUMN `user_agent` TEXT NULL AFTER `ip_address`',
    'SELECT "Column user_agent already exists"'
);
PREPARE stmt FROM @add_user_agent_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Добавление колонки request_uri
SET @add_request_uri_sql := IF(
    @request_uri_exists = 0,
    'ALTER TABLE `system_logs` ADD COLUMN `request_uri` VARCHAR(500) NULL AFTER `user_agent`',
    'SELECT "Column request_uri already exists"'
);
PREPARE stmt FROM @add_request_uri_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Добавление колонки request_method
SET @add_request_method_sql := IF(
    @request_method_exists = 0,
    'ALTER TABLE `system_logs` ADD COLUMN `request_method` VARCHAR(10) NULL AFTER `request_uri`',
    'SELECT "Column request_method already exists"'
);
PREPARE stmt FROM @add_request_method_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Добавление колонки severity
SET @add_severity_sql := IF(
    @severity_exists = 0,
    'ALTER TABLE `system_logs` ADD COLUMN `severity` ENUM(\'low\', \'medium\', \'high\', \'critical\') DEFAULT \'medium\' AFTER `type`',
    'SELECT "Column severity already exists"'
);
PREPARE stmt FROM @add_severity_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Добавление колонки category
SET @add_category_sql := IF(
    @category_exists = 0,
    'ALTER TABLE `system_logs` ADD COLUMN `category` VARCHAR(50) NULL AFTER `severity`',
    'SELECT "Column category already exists"'
);
PREPARE stmt FROM @add_category_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Проверка существования индексов перед добавлением
SET @idx_user_id_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND INDEX_NAME = 'idx_user_id'
);

SET @idx_ip_address_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND INDEX_NAME = 'idx_ip_address'
);

SET @idx_type_severity_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND INDEX_NAME = 'idx_type_severity'
);

SET @idx_category_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND INDEX_NAME = 'idx_category'
);

-- Добавление индекса idx_user_id
SET @add_idx_user_id_sql := IF(
    @idx_user_id_exists = 0 AND @user_id_exists > 0,
    'ALTER TABLE `system_logs` ADD INDEX `idx_user_id` (`user_id`)',
    'SELECT "Index idx_user_id already exists or column missing"'
);
PREPARE stmt FROM @add_idx_user_id_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Добавление индекса idx_ip_address
SET @add_idx_ip_address_sql := IF(
    @idx_ip_address_exists = 0 AND @ip_address_exists > 0,
    'ALTER TABLE `system_logs` ADD INDEX `idx_ip_address` (`ip_address`)',
    'SELECT "Index idx_ip_address already exists or column missing"'
);
PREPARE stmt FROM @add_idx_ip_address_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Добавление индекса idx_type_severity
SET @add_idx_type_severity_sql := IF(
    @idx_type_severity_exists = 0 AND @severity_exists > 0,
    'ALTER TABLE `system_logs` ADD INDEX `idx_type_severity` (`type`, `severity`)',
    'SELECT "Index idx_type_severity already exists or column missing"'
);
PREPARE stmt FROM @add_idx_type_severity_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Добавление индекса idx_category
SET @add_idx_category_sql := IF(
    @idx_category_exists = 0 AND @category_exists > 0,
    'ALTER TABLE `system_logs` ADD INDEX `idx_category` (`category`)',
    'SELECT "Index idx_category already exists or column missing"'
);
PREPARE stmt FROM @add_idx_category_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Проверка существования индекса idx_created_at (может уже существовать)
SET @idx_created_at_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
      AND INDEX_NAME = 'idx_created_at'
);

-- Добавление индекса idx_created_at если его нет
SET @add_idx_created_at_sql := IF(
    @idx_created_at_exists = 0,
    'ALTER TABLE `system_logs` ADD INDEX `idx_created_at` (`created_at`)',
    'SELECT "Index idx_created_at already exists"'
);
PREPARE stmt FROM @add_idx_created_at_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
