CREATE TABLE IF NOT EXISTS login_codes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    request_ip VARCHAR(45) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_codes_user_active (user_id, used_at),
    INDEX idx_login_codes_expires_at (expires_at),
    INDEX idx_login_codes_request_ip_created (request_ip, created_at),
    INDEX idx_login_codes_user_created (user_id, created_at),
    CONSTRAINT fk_login_codes_user
        FOREIGN KEY (user_id) REFERENCES usersff(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
