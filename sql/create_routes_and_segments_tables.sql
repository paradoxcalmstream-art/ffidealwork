CREATE TABLE IF NOT EXISTS routes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hub_id VARCHAR(64) NOT NULL,
    departure_date DATE NOT NULL,
    status ENUM('planned','in_progress','completed','cancelled') NOT NULL DEFAULT 'planned',
    driver_id INT UNSIGNED DEFAULT NULL,
    warehouse_signature VARCHAR(255) NOT NULL,
    warehouse_label VARCHAR(255) DEFAULT NULL,
    total_schedules INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_routes_hub_date_signature (hub_id, departure_date, warehouse_signature),
    KEY idx_routes_hub_date (hub_id, departure_date),
    KEY idx_routes_status (status),
    KEY idx_routes_driver_id (driver_id),
    CONSTRAINT fk_routes_driver FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS route_segments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    route_id INT UNSIGNED NOT NULL,
    schedule_id INT NOT NULL,
    offset_days SMALLINT NOT NULL DEFAULT 0,
    planned_date DATETIME DEFAULT NULL,
    position SMALLINT UNSIGNED DEFAULT NULL,
    status ENUM('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_route_segments_schedule (schedule_id),
    KEY idx_route_segments_route (route_id),
    KEY idx_route_segments_status (status),
    KEY idx_route_segments_planned_date (planned_date),
    CONSTRAINT fk_route_segments_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    CONSTRAINT fk_route_segments_schedule FOREIGN KEY (schedule_id) REFERENCES schedules(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Synchronize existing route driver references with the drivers catalog before updating constraints
SET @routes_table_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'routes'
);

SET @drivers_table_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'drivers'
);

SET @usersff_table_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'usersff'
);

-- First, try to remap driver references by phone numbers
SET @update_routes_driver_by_phone_sql := IF(
    @routes_table_exists > 0 AND @drivers_table_exists > 0 AND @usersff_table_exists > 0,
    'UPDATE routes r JOIN usersff u ON r.driver_id = u.id JOIN drivers d ON d.phone = u.phone SET r.driver_id = d.id WHERE r.driver_id IS NOT NULL AND d.id <> r.driver_id',
    'SELECT ''Skip routes driver remap by phone (required tables missing)'''
);

PREPARE stmt FROM @update_routes_driver_by_phone_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Next, attempt to remap by full name (ФИО) when phones are unavailable
SET @update_routes_driver_by_name_sql := IF(
    @routes_table_exists > 0 AND @drivers_table_exists > 0 AND @usersff_table_exists > 0,
    'UPDATE routes r JOIN usersff u ON r.driver_id = u.id JOIN drivers d ON LOWER(TRIM(d.name)) = LOWER(TRIM(CONCAT_WS(" ", u.last_name, u.first_name, u.middle_name))) SET r.driver_id = d.id WHERE r.driver_id IS NOT NULL AND d.id <> r.driver_id',
    'SELECT ''Skip routes driver remap by name (required tables missing)'''
);

PREPARE stmt FROM @update_routes_driver_by_name_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Nullify orphaned driver references to avoid FK violations
SET @nullify_unmatched_routes_driver_sql := IF(
    @routes_table_exists > 0 AND @drivers_table_exists > 0,
    'UPDATE routes r LEFT JOIN drivers d ON d.id = r.driver_id SET r.driver_id = NULL WHERE r.driver_id IS NOT NULL AND d.id IS NULL',
    'SELECT ''Skip clearing unmatched route drivers (routes or drivers table missing)'''
);

PREPARE stmt FROM @nullify_unmatched_routes_driver_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Refresh foreign key to point to drivers table when legacy constraint still references usersff
SET @routes_driver_fk_to_usersff := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'routes'
      AND CONSTRAINT_NAME = 'fk_routes_driver'
      AND REFERENCED_TABLE_NAME = 'usersff'
);

SET @drop_routes_driver_fk_sql := IF(
    @routes_table_exists > 0 AND @routes_driver_fk_to_usersff > 0,
    'ALTER TABLE routes DROP FOREIGN KEY fk_routes_driver',
    'SELECT ''Foreign key fk_routes_driver already updated or routes table missing'''
);

PREPARE stmt FROM @drop_routes_driver_fk_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @routes_driver_fk_to_drivers := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'routes'
      AND CONSTRAINT_NAME = 'fk_routes_driver'
      AND REFERENCED_TABLE_NAME = 'drivers'
);

SET @add_routes_driver_fk_sql := IF(
    @routes_table_exists > 0 AND @drivers_table_exists > 0 AND @routes_driver_fk_to_drivers = 0,
    'ALTER TABLE routes ADD CONSTRAINT fk_routes_driver FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE SET NULL',
    'SELECT ''Foreign key fk_routes_driver already references drivers or prerequisites missing'''
);

PREPARE stmt FROM @add_routes_driver_fk_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Ensure schedules.route_id column exists before attempting to add it
SET @schedules_route_id_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'schedules'
      AND COLUMN_NAME = 'route_id'
);

SET @add_schedules_route_id_sql := IF(
    @schedules_route_id_exists = 0,
    'ALTER TABLE schedules ADD COLUMN route_id INT UNSIGNED DEFAULT NULL',
    'SELECT "Column schedules.route_id already exists"'
);

PREPARE stmt FROM @add_schedules_route_id_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @schedules_route_idx_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'schedules'
      AND INDEX_NAME = 'idx_schedules_route_id'
);

SET @add_schedules_route_idx_sql := IF(
    @schedules_route_idx_exists = 0,
    'ALTER TABLE schedules ADD KEY idx_schedules_route_id (route_id)',
    'SELECT "Index schedules.idx_schedules_route_id already exists"'
);

PREPARE stmt FROM @add_schedules_route_idx_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @schedules_route_fk_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND CONSTRAINT_NAME = 'fk_schedules_route'
      AND TABLE_NAME = 'schedules'
);

SET @add_schedules_route_fk_sql := IF(
    @schedules_route_fk_exists = 0,
    'ALTER TABLE schedules ADD CONSTRAINT fk_schedules_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL',
    'SELECT "Foreign key schedules.fk_schedules_route already exists"'
);

PREPARE stmt FROM @add_schedules_route_fk_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Ensure orders.route_id column exists before attempting to add it
SET @orders_route_id_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND COLUMN_NAME = 'route_id'
);

SET @add_orders_route_id_sql := IF(
    @orders_route_id_exists = 0,
    'ALTER TABLE orders ADD COLUMN route_id INT UNSIGNED DEFAULT NULL',
    'SELECT "Column orders.route_id already exists"'
);

PREPARE stmt FROM @add_orders_route_id_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @orders_route_idx_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND INDEX_NAME = 'idx_orders_route_id'
);

SET @add_orders_route_idx_sql := IF(
    @orders_route_idx_exists = 0,
    'ALTER TABLE orders ADD KEY idx_orders_route_id (route_id)',
    'SELECT "Index orders.idx_orders_route_id already exists"'
);

PREPARE stmt FROM @add_orders_route_idx_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @orders_route_fk_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND CONSTRAINT_NAME = 'fk_orders_route'
      AND TABLE_NAME = 'orders'
);

SET @add_orders_route_fk_sql := IF(
    @orders_route_fk_exists = 0,
    'ALTER TABLE orders ADD CONSTRAINT fk_orders_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL',
    'SELECT "Foreign key orders.fk_orders_route already exists"'
);

PREPARE stmt FROM @add_orders_route_fk_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
