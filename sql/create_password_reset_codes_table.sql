-- Create password_reset_codes table
-- Similar structure to login_codes but with additional fields for brute-force protection
-- and method tracking (email/telegram)

CREATE TABLE IF NOT EXISTS password_reset_codes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    request_ip VARCHAR(45) DEFAULT NULL,
    attempts INT NOT NULL DEFAULT 0,
    blocked_until DATETIME DEFAULT NULL,
    method ENUM('email', 'telegram') NOT NULL DEFAULT 'email',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_active (user_id, used_at),
    INDEX idx_expires (expires_at),
    INDEX idx_request_ip (request_ip, created_at),
    INDEX idx_user_created (user_id, created_at),
    CONSTRAINT fk_password_reset_codes_user
        FOREIGN KEY (user_id) REFERENCES usersff(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
