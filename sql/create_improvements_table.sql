-- Создание таблицы improvements для хранения заявок на доработку
-- Скрипт идемпотентен, основан на проверках INFORMATION_SCHEMA

SET @improvements_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'improvements'
);

SET @create_improvements_sql := IF(
    @improvements_exists = 0,
    'CREATE TABLE `improvements` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `admin_id` INT UNSIGNED NOT NULL,
        `title` VARCHAR(200) NOT NULL,
        `description` TEXT NOT NULL,
        `contact` VARCHAR(120) NOT NULL,
        `current_url` VARCHAR(500) DEFAULT NULL,
        `active_section` VARCHAR(150) DEFAULT NULL,
        `status` ENUM("new","in_progress","done","rejected") NOT NULL DEFAULT "new",
        `resolution_comment` TEXT NULL,
        `resolved_at` DATETIME DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_improvements_admin` (`admin_id`),
        KEY `idx_improvements_status_dates` (`status`, `created_at`, `resolved_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    'SELECT "Table improvements already exists"'
);

PREPARE stmt FROM @create_improvements_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @improvements_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'improvements'
);

SET @status_dates_idx_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'improvements'
      AND INDEX_NAME = 'idx_improvements_status_dates'
);

SET @add_status_dates_idx_sql := IF(
    @improvements_exists > 0 AND @status_dates_idx_exists = 0,
    'ALTER TABLE `improvements` ADD KEY `idx_improvements_status_dates` (`status`, `created_at`, `resolved_at`)',
    'SELECT "Index idx_improvements_status_dates already exists or table missing"'
);

PREPARE stmt FROM @add_status_dates_idx_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
