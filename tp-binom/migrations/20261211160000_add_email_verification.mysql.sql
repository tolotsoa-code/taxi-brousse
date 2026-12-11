ALTER TABLE `users`
    ADD COLUMN `email_verified_at` DATETIME NULL,
    ADD COLUMN `pending_email` VARCHAR(190) NULL,
    ADD UNIQUE KEY `uq_users_pending_email` (`pending_email`);

UPDATE `users`
SET `email_verified_at` = COALESCE(`created_at`, CURRENT_TIMESTAMP)
WHERE `email_verified_at` IS NULL;

CREATE TABLE IF NOT EXISTS `email_verifications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_email_verifications_token` (`token_hash`),
    KEY `idx_email_verifications_user_created` (`user_id`, `created_at`),
    CONSTRAINT `fk_email_verifications_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;