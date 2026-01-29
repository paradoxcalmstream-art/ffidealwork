-- Phone migration to unified format +79289500400
-- Normalizes all existing formats

-- Create a temporary function to normalize a phone number
DELIMITER $$

DROP FUNCTION IF EXISTS normalize_phone_for_migration$$
CREATE FUNCTION normalize_phone_for_migration(phone_value VARCHAR(20)) RETURNS VARCHAR(20)
READS SQL DATA
DETERMINISTIC
BEGIN
    DECLARE digits_only VARCHAR(20);
    DECLARE phone_length INT;
    
    -- Strip all non-digit characters
    SET digits_only = REGEXP_REPLACE(phone_value, '[^0-9]', '');
    
    -- If empty, return as-is
    IF digits_only = '' OR digits_only IS NULL THEN
        RETURN phone_value;
    END IF;
    
    SET phone_length = LENGTH(digits_only);
    
    -- 10 digits starting with 9: 9289500400 -> +79289500400
    -- 10 digits: allow leading 7/8/9 for backward compatibility
    IF phone_length = 10 AND LEFT(digits_only, 1) IN ('7', '8', '9') THEN
        RETURN CONCAT('+7', digits_only);
    END IF;
    
    -- 11 digits starting with 7 or 8: 79289500400/89289500400 -> +79289500400
    IF phone_length = 11 AND LEFT(digits_only, 1) IN ('7', '8') THEN
        RETURN CONCAT('+7', SUBSTRING(digits_only, 2));
    END IF;
    
    -- Anything else (including already +7) remains unchanged
    RETURN phone_value;
END$$

DELIMITER ;

-- Update all phone numbers in usersff table
UPDATE usersff 
SET phone = normalize_phone_for_migration(phone)
WHERE phone IS NOT NULL 
  AND phone != ''
  AND phone NOT REGEXP '^\\+7[0-9]{10}$'
  AND REGEXP_REPLACE(phone, '[^0-9]', '') != '';

-- Drop the temporary function
DROP FUNCTION IF EXISTS normalize_phone_for_migration;

-- Check: show statistics of updated phone numbers
SELECT 
    COUNT(*) as total_users,
    SUM(CASE WHEN phone REGEXP '^\\+7[0-9]{10}$' THEN 1 ELSE 0 END) as normalized_phones,
    SUM(CASE WHEN phone NOT REGEXP '^\\+7[0-9]{10}$' AND phone IS NOT NULL AND phone != '' THEN 1 ELSE 0 END) as remaining_unnormalized
FROM usersff;
