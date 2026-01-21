-- Добавление полей element_selector, screenshot_path и details в таблицу improvements
-- Скрипт идемпотентен и использует INFORMATION_SCHEMA для проверки существования таблицы и столбцов

SET @improvements_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'improvements'
);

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
    'ALTER TABLE `improvements` ADD COLUMN `screenshot_path` VARCHAR(500) NULL AFTER `element_selector`',
    'SELECT "Column screenshot_path already exists or table missing"'
);

PREPARE stmt FROM @add_screenshot_path_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- details
SET @details_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'improvements'
      AND COLUMN_NAME = 'details'
);

SET @add_details_sql := IF(
    @improvements_exists > 0 AND @details_exists = 0,
    'ALTER TABLE `improvements` ADD COLUMN `details` TEXT NULL AFTER `screenshot_path`',
    'SELECT "Column details already exists or table missing"'
);

PREPARE stmt FROM @add_details_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
