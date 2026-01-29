-- Создание таблицы user_activity_logs для логирования активности пользователей
-- Скрипт идемпотентен и может выполняться повторно

SET @user_activity_logs_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'user_activity_logs'
);

SET @create_user_activity_logs_sql := IF(
    @user_activity_logs_exists = 0,
    'CREATE TABLE `user_activity_logs` (
        `id` INT NOT NULL AUTO_INCREMENT,
        `user_id` INT NOT NULL,
        `action` VARCHAR(100) NOT NULL,
        `page_url` VARCHAR(500) NULL,
        `ip_address` VARCHAR(45) NULL,
        `user_agent` TEXT NULL,
        `request_method` VARCHAR(10) NULL,
        `request_data` JSON NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_user_id` (`user_id`),
        KEY `idx_action` (`action`),
        KEY `idx_created_at` (`created_at`),
        KEY `idx_user_action` (`user_id`, `action`),
        CONSTRAINT `fk_user_activity_logs_user`
            FOREIGN KEY (`user_id`) REFERENCES `usersff`(`id`)
            ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    'SELECT "Table user_activity_logs already exists"'
);

PREPARE stmt FROM @create_user_activity_logs_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Пересчитываем наличие таблицы после возможного создания
SET @user_activity_logs_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'user_activity_logs'
);

-- Проверка существования внешнего ключа
SET @fk_user_activity_logs_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'user_activity_logs'
      AND CONSTRAINT_NAME = 'fk_user_activity_logs_user'
);

-- Добавление внешнего ключа если таблица существует, но ключа нет
SET @add_fk_user_activity_logs_sql := IF(
    @user_activity_logs_exists > 0 AND @fk_user_activity_logs_exists = 0,
    'ALTER TABLE `user_activity_logs`
        ADD CONSTRAINT `fk_user_activity_logs_user`
        FOREIGN KEY (`user_id`) REFERENCES `usersff`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE',
    'SELECT "Foreign key fk_user_activity_logs_user already exists or prerequisites missing"'
);

PREPARE stmt FROM @add_fk_user_activity_logs_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
