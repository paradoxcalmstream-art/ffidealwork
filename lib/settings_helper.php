<?php
/**
 * Settings Helper Functions
 * Common functions for working with settings table
 */

if (!function_exists('getSettingValue')) {
    /**
     * Get setting value by key.
     * 
     * @param mysqli $conn Database connection
     * @param string $name Setting name
     * @return string Setting value or empty string if not found
     */
    function getSettingValue(mysqli $conn, string $name): string
    {
        $value = '';
        $query = 'SELECT `value` FROM `settings` WHERE `name` = ? LIMIT 1';
        if ($stmt = $conn->prepare($query)) {
            $stmt->bind_param('s', $name);
            if ($stmt->execute()) {
                $stmt->bind_result($value);
                if (!$stmt->fetch()) {
                    $value = '';
                }
            }
            $stmt->close();
        }
        return $value;
    }
}

if (!function_exists('hasSetting')) {
    /**
     * Check if setting exists in database.
     * 
     * @param mysqli $conn Database connection
     * @param string $name Setting name
     * @return bool True if setting exists, false otherwise
     */
    function hasSetting(mysqli $conn, string $name): bool
    {
        $exists = false;
        $query = 'SELECT 1 FROM `settings` WHERE `name` = ? LIMIT 1';
        if ($stmt = $conn->prepare($query)) {
            $stmt->bind_param('s', $name);
            if ($stmt->execute()) {
                $stmt->store_result();
                $exists = $stmt->num_rows > 0;
            }
            $stmt->close();
        }
        return $exists;
    }
}

if (!function_exists('saveSettingValue')) {
    /**
     * Save setting value via UPSERT.
     * 
     * @param mysqli $conn Database connection
     * @param string $name Setting name
     * @param string $value Setting value
     * @return void
     */
    function saveSettingValue(mysqli $conn, string $name, string $value): void
    {
        $query = 'INSERT INTO `settings` (`name`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)';
        if ($stmt = $conn->prepare($query)) {
            $stmt->bind_param('ss', $name, $value);
            $stmt->execute();
            $stmt->close();
        }
    }
}
