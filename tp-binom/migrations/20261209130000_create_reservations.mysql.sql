CREATE TABLE IF NOT EXISTS `reservations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `departure_city_id` INT UNSIGNED NOT NULL,
    `arrival_city_id` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_reservations_user_created` (`user_id`, `created_at`),
    CONSTRAINT `fk_reservations_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_reservations_route`
        FOREIGN KEY (`departure_city_id`, `arrival_city_id`)
        REFERENCES `city_routes` (`departure_city_id`, `arrival_city_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
