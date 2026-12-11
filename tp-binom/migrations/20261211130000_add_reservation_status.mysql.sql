ALTER TABLE `reservations`
    ADD COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'en_attente',
    ADD CONSTRAINT `chk_reservations_status`
        CHECK (`status` IN ('en_attente', 'validee'));
