CREATE TABLE IF NOT EXISTS reservations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    departure_city_id INTEGER NOT NULL,
    arrival_city_id INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (departure_city_id, arrival_city_id)
        REFERENCES city_routes(departure_city_id, arrival_city_id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_reservations_user_created
    ON reservations(user_id, created_at);
