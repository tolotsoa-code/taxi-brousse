# Modèle de données

La base traduit le contexte taxi-brousse. Les tarifs sont enregistrés en ariary entiers; une réservation conserve son prix unitaire au moment de la vente afin qu’un changement de tarif de ligne ne modifie pas l’historique.

```mermaid
erDiagram
    USERS ||--o{ ORDERS : cree
    CUSTOMERS ||--o{ ORDERS : passe
    CATEGORIES ||--o{ PRODUCTS : classe
    PRODUCTS ||--o{ TRIPS : dessert
    VEHICLES ||--o{ TRIPS : assure
    TRIPS ||--o{ ORDERS : concerne
    ORDERS ||--|{ ORDER_LINES : contient
    PRODUCTS ||--o{ ORDER_LINES : tarif
    USERS ||--o{ AUDIT_LOGS : effectue
    USERS ||--o{ PASSWORD_RESETS : demande

    USERS {
        int id PK
        string full_name
        string email UK
        string password_hash
        string role
        bool is_active
        datetime created_at
        datetime updated_at
    }
    CUSTOMERS {
        int id PK
        string first_name
        string last_name
        string phone
        string email
        string address
        string notes
        datetime deleted_at
    }
    CATEGORIES {
        int id PK
        string name UK
        string description
        bool active
    }
    PRODUCTS {
        int id PK
        int category_id FK
        string name
        string origin_city
        string destination_city
        int duration_minutes
        int base_price
        bool active
        datetime deleted_at
    }
    VEHICLES {
        int id PK
        string registration UK
        string model
        int seat_count
        bool active
        datetime deleted_at
    }
    TRIPS {
        int id PK
        int product_id FK
        int vehicle_id FK
        datetime departure_at
        string status
        datetime deleted_at
    }
    ORDERS {
        int id PK
        string reference UK
        int customer_id FK
        int trip_id FK
        int created_by FK
        string status
        int total_amount
        datetime deleted_at
    }
    ORDER_LINES {
        int id PK
        int order_id FK
        int product_id FK
        int quantity
        int unit_price
    }
    PASSWORD_RESETS {
        int id PK
        int user_id FK
        string token_hash UK
        datetime expires_at
        datetime used_at
    }
    AUDIT_LOGS {
        int id PK
        int user_id FK
        string action
        string entity
        int entity_id
        string details
        datetime created_at
    }
```

## Entités et contraintes principales

| Table | Attributs métier | Clés et règles |
|---|---|---|
| `users` | nom, e-mail, hash de mot de passe, rôle, actif | e-mail unique; rôle limité à `utilisateur`, `gestionnaire`, `administrateur` |
| `customers` | prénom, nom, téléphone, e-mail, adresse, notes | suppression logique via `deleted_at`; un client peut avoir plusieurs réservations |
| `categories` | nom, description, actif | nom unique; classification des lignes commerciales |
| `products` | nom de ligne, villes, durée, tarif de base, actif | catégorie obligatoire; durée positive, tarif entier non négatif |
| `vehicles` | immatriculation, modèle, capacité, actif | immatriculation unique; capacité positive |
| `trips` | ligne, véhicule, date/heure, statut, notes | ligne et véhicule obligatoires; statut parmi programmé, terminé ou annulé |
| `orders` | référence, passager, départ, créateur, statut, montant | référence unique; passager, départ et utilisateur référencés; montant non négatif |
| `order_lines` | réservation, ligne, quantité, tarif unitaire | quantité positive; prix unitaire figé; lié à une réservation et à un produit |
| `password_resets` | utilisateur, empreinte du jeton, expiration, utilisation | jeton à usage unique et stocké sous forme de hash |
| `audit_logs` | acteur, action, entité, identifiant, détails JSON | conserve les événements métier; acteur nullable si compte supprimé |

Les clés étrangères protègent l’intégrité référentielle; les suppressions métier sont logiques et les références SQL critiques utilisent `RESTRICT`, `CASCADE` ou `SET NULL` selon la relation. La capacité est validée dans une transaction lors de la réservation. Les colonnes et index exacts, y compris les horodatages techniques, sont définis dans les migrations SQLite et MySQL.

## Données de démonstration

La migration ajoute deux catégories, trois lignes, deux véhicules, deux passagers et trois départs fictifs. Elle ne contient pas de mot de passe de démonstration ni de compte administrateur : créer un compte puis lui attribuer le rôle nécessaire avec `php runway user-role`.
