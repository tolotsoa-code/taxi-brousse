ALTER TABLE reservations
    ADD COLUMN status TEXT NOT NULL DEFAULT 'en_attente'
    CHECK (status IN ('en_attente', 'validee'));
