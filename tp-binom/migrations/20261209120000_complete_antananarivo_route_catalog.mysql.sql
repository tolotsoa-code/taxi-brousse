ALTER TABLE `city_routes`
    ADD COLUMN `distance_km` SMALLINT UNSIGNED NULL,
    ADD COLUMN `service_type` VARCHAR(40) NOT NULL DEFAULT 'Liaison régionale';

INSERT IGNORE INTO `cities` (`name`) VALUES
    ('Ambatolampy'),
    ('Ambohimandroso'),
    ('Ambositra'),
    ('Antanifotsy');

INSERT IGNORE INTO `city_routes` (`departure_city_id`, `arrival_city_id`)
SELECT departure.id, arrival.id
FROM cities AS departure
JOIN cities AS arrival
    ON departure.name = 'Antananarivo'
    AND arrival.name IN (
        'Antsirabe',
        'Toamasina',
        'Mahajanga',
        'Ambatolampy',
        'Ambohimandroso',
        'Ambositra',
        'Antanifotsy'
    );

UPDATE `city_routes`
SET `distance_km` = 355, `service_type` = 'Liaison régionale'
WHERE `departure_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antananarivo')
  AND `arrival_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Toamasina');

UPDATE `city_routes`
SET `price_ariary` = 9000, `duration_minutes` = 90, `distance_km` = 68,
    `service_type` = 'Liaison régionale'
WHERE `departure_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antananarivo')
  AND `arrival_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Ambatolampy');

UPDATE `city_routes`
SET `price_ariary` = 10000, `duration_minutes` = 120, `distance_km` = 95,
    `service_type` = 'Liaison régionale'
WHERE `departure_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antananarivo')
  AND `arrival_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Ambohimandroso');

UPDATE `city_routes`
SET `price_ariary` = 30000, `duration_minutes` = 330, `distance_km` = 261,
    `service_type` = 'Liaison régionale'
WHERE `departure_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antananarivo')
  AND `arrival_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Ambositra');

UPDATE `city_routes`
SET `price_ariary` = 12000, `duration_minutes` = 150, `distance_km` = 117,
    `service_type` = 'Liaison régionale'
WHERE `departure_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antananarivo')
  AND `arrival_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antanifotsy');

UPDATE `city_routes`
SET `distance_km` = 169, `service_type` = 'Liaison régionale'
WHERE `departure_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antananarivo')
  AND `arrival_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antsirabe');

UPDATE `city_routes`
SET `service_type` = 'Liaison express'
WHERE `departure_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antananarivo')
  AND `arrival_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Mahajanga');
