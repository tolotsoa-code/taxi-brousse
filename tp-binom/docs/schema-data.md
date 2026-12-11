# Schéma du modèle de données

Ce diagramme décrit les tables SQLite définies dans [`schema.sql`](../schema.sql).
Le bloc Mermaid est rendu automatiquement par les plateformes qui prennent en
charge Mermaid, notamment l’aperçu Markdown de GitHub.

```mermaid
erDiagram
    USERS {
        INTEGER id PK
        TEXT full_name
        TEXT email UK
        TEXT password_hash
        TEXT role
        INTEGER is_active
        TEXT created_at
        TEXT updated_at
    }

    PASSWORD_RESETS {
        INTEGER id PK
        INTEGER user_id FK
        TEXT token_hash UK
        TEXT expires_at
        TEXT used_at
        TEXT created_at
    }

    CITIES {
        INTEGER id PK
        TEXT name UK
        TEXT created_at
    }

    CITY_ROUTES {
        INTEGER departure_city_id PK, FK
        INTEGER arrival_city_id PK, FK
        TEXT created_at
        INTEGER price_ariary
        INTEGER duration_minutes
        INTEGER distance_km
        TEXT service_type
    }

    RESERVATIONS {
        INTEGER id PK
        INTEGER user_id FK
        INTEGER departure_city_id FK
        INTEGER arrival_city_id FK
        TEXT created_at
    }

    CITIES ||--o{ CITY_ROUTES : departure
    CITIES ||--o{ CITY_ROUTES : arrival
    USERS ||--o{ PASSWORD_RESETS : password_reset
    USERS ||--o{ RESERVATIONS : makes
    CITY_ROUTES ||--o{ RESERVATIONS : booked_for
```

## Contraintes importantes

- `CITY_ROUTES` possède une clé primaire composée de `departure_city_id` et
  `arrival_city_id`. Les deux villes doivent être différentes.
- Dans `RESERVATIONS`, le couple `(departure_city_id, arrival_city_id)` est une
  clé étrangère composée vers le couple correspondant de `CITY_ROUTES`.
- Les e-mails et noms de villes sont uniques sans distinction de casse.
- Le rôle d’un compte est limité à `utilisateur`, `gestionnaire` ou
  `administrateur`. `is_active` vaut `0` ou `1`.
- Désactiver un compte avec `is_active = 0` le conserve dans la base. En revanche,
  les clés étrangères utilisent `ON DELETE CASCADE` : supprimer un compte
  supprime ses réinitialisations et réservations ; supprimer une ville supprime
  ses trajets, puis les réservations liées à ces trajets.
