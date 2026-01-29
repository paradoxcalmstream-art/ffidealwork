-- Create table for Telegram link history
-- Stores history of Telegram account linking/unlinking actions

CREATE TABLE IF NOT EXISTS telegram_link_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action ENUM('link', 'unlink') NOT NULL,
    chat_id BIGINT NULL,
    ip VARCHAR(45) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_created_at (created_at),
    CONSTRAINT fk_telegram_link_history_user
        FOREIGN KEY (user_id) REFERENCES usersff(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
