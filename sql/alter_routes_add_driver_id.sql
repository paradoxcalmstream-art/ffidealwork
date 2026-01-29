ALTER TABLE routes
    ADD COLUMN IF NOT EXISTS driver_id INT UNSIGNED DEFAULT NULL,
    ADD KEY IF NOT EXISTS idx_routes_driver_id (driver_id);

ALTER TABLE routes
    ADD CONSTRAINT fk_routes_driver FOREIGN KEY (driver_id) REFERENCES usersff(id) ON DELETE SET NULL;
