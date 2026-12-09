CREATE TABLE IF NOT EXISTS `city_routes` (
    `departure_city_id` INT UNSIGNED NOT NULL,
    `arrival_city_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`departure_city_id`, `arrival_city_id`),
    KEY `idx_city_routes_arrival` (`arrival_city_id`),
    CONSTRAINT `fk_city_routes_departure`
        FOREIGN KEY (`departure_city_id`) REFERENCES `cities` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_city_routes_arrival`
        FOREIGN KEY (`arrival_city_id`) REFERENCES `cities` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_city_routes_distinct_cities`
        CHECK (`departure_city_id` <> `arrival_city_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `city_routes` (`departure_city_id`, `arrival_city_id`)
SELECT departure.id, arrival.id
FROM cities AS departure
JOIN cities AS arrival ON (
    (departure.name = 'Antananarivo' AND arrival.name IN ('Antsirabe', 'Mahajanga', 'Toamasina'))
);
