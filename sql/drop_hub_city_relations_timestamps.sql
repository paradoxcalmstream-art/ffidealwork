-- Migration: drop timestamp columns from hub_city_relations
-- Purpose: remove unused created_at/updated_at fields and assert no dependent objects remain

SET @schema_name := DATABASE();

-- Ensure there are no foreign keys referencing the timestamp columns
SELECT 1/0 AS dependency_detected
FROM (
    SELECT COUNT(*) AS cnt
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = @schema_name
      AND REFERENCED_TABLE_NAME = 'hub_city_relations'
      AND REFERENCED_COLUMN_NAME IN ('created_at', 'updated_at')
) AS fk_usage
WHERE fk_usage.cnt > 0;

-- Ensure there are no views depending on the timestamp columns
SELECT 1/0 AS dependency_detected
FROM (
    SELECT COUNT(*) AS cnt
    FROM information_schema.VIEW_COLUMN_USAGE
    WHERE TABLE_SCHEMA = @schema_name
      AND TABLE_NAME = 'hub_city_relations'
      AND COLUMN_NAME IN ('created_at', 'updated_at')
) AS view_usage
WHERE view_usage.cnt > 0;

-- Drop obsolete columns if present
ALTER TABLE hub_city_relations
    DROP COLUMN IF EXISTS created_at,
    DROP COLUMN IF EXISTS updated_at;
