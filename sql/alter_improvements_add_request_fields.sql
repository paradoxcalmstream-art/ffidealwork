-- Добавление полей для заявок на доработку: created_by, element_selector, active_tab, screenshot_path
-- Скрипт идемпотентен и проверяет наличие таблицы и столбцов через INFORMATION_SCHEMA

SET @improvements_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'improvements'
);

-- created_by
SET @created_by_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'improvements'
      AND COLUMN_NAME = 'created_by'
);

SET @add_created_by_sql := IF(
    @improvements_exists > 0 AND @created_by_exists = 0,
    'ALTER TABLE `improvements` ADD COLUMN `created_by` INT UNSIGNED NULL AFTER `admin_id`',
    'SELECT "Column created_by already exists or table missing"'
);

PREPARE stmt FROM @add_created_by_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- element_selector
SET @element_selector_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'improvements'
      AND COLUMN_NAME = 'element_selector'
);

SET @add_element_selector_sql := IF(
    @improvements_exists > 0 AND @element_selector_exists = 0,
    'ALTER TABLE `improvements` ADD COLUMN `element_selector` VARCHAR(255) NULL AFTER `active_section`',
    'SELECT "Column element_selector already exists or table missing"'
);

PREPARE stmt FROM @add_element_selector_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- active_tab
SET @active_tab_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'improvements'
      AND COLUMN_NAME = 'active_tab'
);

SET @add_active_tab_sql := IF(
    @improvements_exists > 0 AND @active_tab_exists = 0,
    'ALTER TABLE `improvements` ADD COLUMN `active_tab` VARCHAR(150) NULL AFTER `element_selector`',
    'SELECT "Column active_tab already exists or table missing"'
);

PREPARE stmt FROM @add_active_tab_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- screenshot_path
SET @screenshot_path_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'improvements'
      AND COLUMN_NAME = 'screenshot_path'
);

SET @add_screenshot_path_sql := IF(
    @improvements_exists > 0 AND @screenshot_path_exists = 0,
    'ALTER TABLE `improvements` ADD COLUMN `screenshot_path` VARCHAR(500) NULL AFTER `active_tab`',
    'SELECT "Column screenshot_path already exists or table missing"'
);

PREPARE stmt FROM @add_screenshot_path_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
