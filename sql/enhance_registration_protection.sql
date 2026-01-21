-- Добавление индексов для улучшения производительности проверок регистрации
-- Скрипт идемпотентен и может выполняться повторно

-- ============================================
-- Индексы на таблицу registration_attempts
-- ============================================

-- Проверка существования таблицы registration_attempts
SET @registration_attempts_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
);

-- Проверка существования индекса idx_fingerprint_hash
SET @idx_fingerprint_hash_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND INDEX_NAME = 'idx_fingerprint_hash'
);

-- Проверка существования колонки fingerprint_hash
SET @fingerprint_hash_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND COLUMN_NAME = 'fingerprint_hash'
);

-- Добавление индекса idx_fingerprint_hash
SET @add_idx_fingerprint_hash_sql := IF(
    @registration_attempts_exists > 0 AND @idx_fingerprint_hash_exists = 0 AND @fingerprint_hash_exists > 0,
    'ALTER TABLE `registration_attempts` ADD INDEX `idx_fingerprint_hash` (`fingerprint_hash`)',
    'SELECT "Index idx_fingerprint_hash already exists or table/column missing"'
);
PREPARE stmt FROM @add_idx_fingerprint_hash_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Проверка существования индекса idx_phone
SET @idx_phone_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND INDEX_NAME = 'idx_phone'
);

-- Проверка существования колонки phone
SET @phone_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND COLUMN_NAME = 'phone'
);

-- Добавление индекса idx_phone
SET @add_idx_phone_sql := IF(
    @registration_attempts_exists > 0 AND @idx_phone_exists = 0 AND @phone_exists > 0,
    'ALTER TABLE `registration_attempts` ADD INDEX `idx_phone` (`phone`)',
    'SELECT "Index idx_phone already exists or table/column missing"'
);
PREPARE stmt FROM @add_idx_phone_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Проверка существования индекса idx_email
SET @idx_email_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND INDEX_NAME = 'idx_email'
);

-- Проверка существования колонки email
SET @email_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND COLUMN_NAME = 'email'
);

-- Добавление индекса idx_email
SET @add_idx_email_sql := IF(
    @registration_attempts_exists > 0 AND @idx_email_exists = 0 AND @email_exists > 0,
    'ALTER TABLE `registration_attempts` ADD INDEX `idx_email` (`email`)',
    'SELECT "Index idx_email already exists or table/column missing"'
);
PREPARE stmt FROM @add_idx_email_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Проверка существования индекса idx_real_ip
SET @idx_real_ip_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND INDEX_NAME = 'idx_real_ip'
);

-- Проверка существования колонки real_ip
SET @real_ip_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND COLUMN_NAME = 'real_ip'
);

-- Добавление индекса idx_real_ip
SET @add_idx_real_ip_sql := IF(
    @registration_attempts_exists > 0 AND @idx_real_ip_exists = 0 AND @real_ip_exists > 0,
    'ALTER TABLE `registration_attempts` ADD INDEX `idx_real_ip` (`real_ip`)',
    'SELECT "Index idx_real_ip already exists or table/column missing"'
);
PREPARE stmt FROM @add_idx_real_ip_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Проверка существования индекса idx_created_at
SET @idx_created_at_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND INDEX_NAME = 'idx_created_at'
);

-- Проверка существования колонки created_at
SET @created_at_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND COLUMN_NAME = 'created_at'
);

-- Добавление индекса idx_created_at
SET @add_idx_created_at_sql := IF(
    @registration_attempts_exists > 0 AND @idx_created_at_exists = 0 AND @created_at_exists > 0,
    'ALTER TABLE `registration_attempts` ADD INDEX `idx_created_at` (`created_at`)',
    'SELECT "Index idx_created_at already exists or table/column missing"'
);
PREPARE stmt FROM @add_idx_created_at_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Проверка существования индекса idx_is_blocked
SET @idx_is_blocked_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND INDEX_NAME = 'idx_is_blocked'
);

-- Проверка существования колонки is_blocked
SET @is_blocked_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'registration_attempts'
      AND COLUMN_NAME = 'is_blocked'
);

-- Добавление индекса idx_is_blocked
SET @add_idx_is_blocked_sql := IF(
    @registration_attempts_exists > 0 AND @idx_is_blocked_exists = 0 AND @is_blocked_exists > 0,
    'ALTER TABLE `registration_attempts` ADD INDEX `idx_is_blocked` (`is_blocked`)',
    'SELECT "Index idx_is_blocked already exists or table/column missing"'
);
PREPARE stmt FROM @add_idx_is_blocked_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ============================================
-- Индексы на таблицу rate_limits
-- ============================================

-- Проверка существования таблицы rate_limits
SET @rate_limits_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'rate_limits'
);

-- Проверка существования индекса idx_last_attempt
SET @idx_last_attempt_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'rate_limits'
      AND INDEX_NAME = 'idx_last_attempt'
);

-- Проверка существования колонки last_attempt
SET @last_attempt_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'rate_limits'
      AND COLUMN_NAME = 'last_attempt'
);

-- Добавление индекса idx_last_attempt
SET @add_idx_last_attempt_sql := IF(
    @rate_limits_exists > 0 AND @idx_last_attempt_exists = 0 AND @last_attempt_exists > 0,
    'ALTER TABLE `rate_limits` ADD INDEX `idx_last_attempt` (`last_attempt`)',
    'SELECT "Index idx_last_attempt already exists or table/column missing"'
);
PREPARE stmt FROM @add_idx_last_attempt_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Примечание: индекс idx_blocked уже создается автоматически при создании таблицы через createTableIfNotExists в rate_limiter.php
-- Поэтому дополнительное добавление не требуется

-- Примечание: индекс idx_identifier_action не добавляется, так как уже существует
-- UNIQUE KEY unique_action (identifier, action) в таблице rate_limits, который автоматически создает индекс