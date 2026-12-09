CREATE TABLE IF NOT EXISTS city_routes (
    departure_city_id INTEGER NOT NULL,
    arrival_city_id INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (departure_city_id, arrival_city_id),
    FOREIGN KEY (departure_city_id) REFERENCES cities(id) ON DELETE CASCADE,
    FOREIGN KEY (arrival_city_id) REFERENCES cities(id) ON DELETE CASCADE,
    CHECK (departure_city_id <> arrival_city_id)
);

CREATE INDEX IF NOT EXISTS idx_city_routes_arrival
    ON city_routes(arrival_city_id);

INSERT OR IGNORE INTO city_routes (departure_city_id, arrival_city_id)
SELECT departure.id, arrival.id
FROM cities AS departure
JOIN cities AS arrival ON (
    (departure.name = 'Antananarivo' AND arrival.name IN ('Antsirabe', 'Mahajanga', 'Toamasina'))
);
