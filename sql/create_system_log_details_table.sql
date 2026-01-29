-- Создание таблицы system_log_details для хранения расширенных сведений об ошибках
-- Скрипт идемпотентен и может выполняться повторно

SET @system_log_details_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_log_details'
);

SET @create_system_log_details_sql := IF(
    @system_log_details_exists = 0,
    'CREATE TABLE `system_log_details` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `system_log_id` INT NOT NULL,
        `error_source` VARCHAR(255) NOT NULL,
        `error_context` TEXT NULL,
        `remediation_hint` TEXT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_system_log_details_log` (`system_log_id`),
        KEY `idx_system_log_details_created_at` (`created_at`),
        KEY `idx_system_log_details_source` (`error_source`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    'SELECT "Table system_log_details already exists"'
);

PREPARE stmt FROM @create_system_log_details_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Пересчитываем наличие таблицы после возможного создания
SET @system_log_details_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_log_details'
);

SET @system_logs_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_logs'
);

SET @fk_system_log_details_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'system_log_details'
      AND CONSTRAINT_NAME = 'fk_system_log_details_log'
);

SET @add_fk_system_log_details_sql := IF(
    @system_log_details_exists > 0 AND @system_logs_exists > 0 AND @fk_system_log_details_exists = 0,
    'ALTER TABLE `system_log_details`
        ADD CONSTRAINT `fk_system_log_details_log`
        FOREIGN KEY (`system_log_id`)
        REFERENCES `system_logs`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE',
    'SELECT "Foreign key fk_system_log_details_log already exists or prerequisites missing"'
);

PREPARE stmt FROM @add_fk_system_log_details_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

