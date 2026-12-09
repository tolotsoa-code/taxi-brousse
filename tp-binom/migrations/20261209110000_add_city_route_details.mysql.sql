ALTER TABLE `city_routes`
    ADD COLUMN `price_ariary` INT UNSIGNED NULL,
    ADD COLUMN `duration_minutes` SMALLINT UNSIGNED NULL;

UPDATE `city_routes`
SET `price_ariary` = 25000, `duration_minutes` = 240
WHERE `departure_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antananarivo')
  AND `arrival_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antsirabe');

UPDATE `city_routes`
SET `price_ariary` = 45000, `duration_minutes` = 480
WHERE `departure_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antananarivo')
  AND `arrival_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Toamasina');

UPDATE `city_routes`
SET `price_ariary` = 60000, `duration_minutes` = 600
WHERE `departure_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Antananarivo')
  AND `arrival_city_id` = (SELECT `id` FROM `cities` WHERE `name` = 'Mahajanga');
