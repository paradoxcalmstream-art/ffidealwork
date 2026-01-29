-- Migration: create hub_city_relations table
-- Purpose: define hub to city mapping based on legacy PHP config

CREATE TABLE IF NOT EXISTS hub_city_relations (
    hub_city_id INT UNSIGNED NOT NULL,
    feeder_city_id INT UNSIGNED NOT NULL,
    offset_days SMALLINT NOT NULL DEFAULT 0,
    UNIQUE KEY uniq_hub_city_relations_pair (hub_city_id, feeder_city_id),
    CONSTRAINT fk_hub_city_relations_hub_city FOREIGN KEY (hub_city_id)
        REFERENCES cities (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_hub_city_relations_feeder_city FOREIGN KEY (feeder_city_id)
        REFERENCES cities (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
