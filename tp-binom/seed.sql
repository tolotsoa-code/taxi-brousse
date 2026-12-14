INSERT INTO cities (name) VALUES
    ('Antananarivo'),
    ('Antsirabe'),
    ('Mahajanga'),
    ('Toamasina'),
    ('Ambatolampy'),
    ('Ambohimandroso'),
    ('Ambositra'),
    ('Antanifotsy');

INSERT INTO city_routes (
    departure_city_id,
    arrival_city_id,
    price_ariary,
    duration_minutes,
    distance_km,
    service_type
)
SELECT departure.id, arrival.id,
    CASE arrival.name
        WHEN 'Antsirabe' THEN 25000
        WHEN 'Mahajanga' THEN 60000
        WHEN 'Toamasina' THEN 45000
        WHEN 'Ambatolampy' THEN 9000
        WHEN 'Ambohimandroso' THEN 10000
        WHEN 'Ambositra' THEN 30000
        WHEN 'Antanifotsy' THEN 12000
    END,
    CASE arrival.name
        WHEN 'Antsirabe' THEN 240
        WHEN 'Mahajanga' THEN 600
        WHEN 'Toamasina' THEN 480
        WHEN 'Ambatolampy' THEN 90
        WHEN 'Ambohimandroso' THEN 120
        WHEN 'Ambositra' THEN 330
        WHEN 'Antanifotsy' THEN 150
    END,
    CASE arrival.name
        WHEN 'Antsirabe' THEN 169
        WHEN 'Mahajanga' THEN NULL
        WHEN 'Toamasina' THEN 355
        WHEN 'Ambatolampy' THEN 68
        WHEN 'Ambohimandroso' THEN 95
        WHEN 'Ambositra' THEN 261
        WHEN 'Antanifotsy' THEN 117
    END,
    CASE arrival.name
        WHEN 'Mahajanga' THEN 'Liaison express'
        ELSE 'Liaison régionale'
    END
FROM cities AS departure
CROSS JOIN cities AS arrival
WHERE departure.name = 'Antananarivo'
  AND arrival.name IN (
      'Antsirabe', 'Mahajanga', 'Toamasina', 'Ambatolampy',
      'Ambohimandroso', 'Ambositra', 'Antanifotsy'
  );

INSERT INTO _migrations (name, applied_at) VALUES
    ('20261207184500_create_auth.sql', CURRENT_TIMESTAMP),
    ('20261208140000_create_cities.sql', CURRENT_TIMESTAMP),
    ('20261209100000_create_city_routes.sql', CURRENT_TIMESTAMP),
    ('20261209110000_add_city_route_details.sql', CURRENT_TIMESTAMP),
    ('20261209120000_complete_antananarivo_route_catalog.sql', CURRENT_TIMESTAMP),
    ('20261209130000_create_reservations.sql', CURRENT_TIMESTAMP),
    ('20261211130000_add_reservation_status.sql', CURRENT_TIMESTAMP),
    ('20261211160000_add_email_verification.sql', CURRENT_TIMESTAMP),
    ('20261214120000_allow_immediate_login.sql', CURRENT_TIMESTAMP),
    ('20261214140000_add_reservation_notifications.sql', CURRENT_TIMESTAMP);
