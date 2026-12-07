# Tsena Taxi — gestion d’une compagnie de taxi-brousse

Application web en français réalisée avec FlightPHP pour gérer les passagers, lignes, véhicules, départs et réservations d’une petite compagnie de taxi-brousse.

## Démarrage

### Prérequis

- PHP 8.2 ou supérieur et Composer
- Extensions PHP `json`, `pdo`, `pdo_sqlite`, `mbstring`, `dom`, `xml` et `xmlwriter` (ces trois dernières sont nécessaires aux outils de test)
- `pdo_mysql` si vous utilisez MySQL

### Installation locale

Depuis le dossier `tp-binom` :

```bash
composer install
[ -f app/config/config.php ] || cp app/config/config_sample.php app/config/config.php
[ -f .env ] || cp .env.example .env
php runway migrate
composer start
```

Ouvrir <http://localhost:8000>. Le premier démarrage crée la base SQLite et les données de démonstration. Les fichiers de configuration existants sont conservés.

Pour attribuer un rôle de gestion après avoir créé un compte depuis l’écran d’inscription :

```bash
php runway user-role adresse@example.test gestionnaire
# ou administrateur
php runway user-role adresse@example.test administrateur
```

Les nouveaux comptes reçoivent uniquement le rôle `utilisateur`. Le compte administrateur n’a volontairement aucun mot de passe de démonstration.

### Configuration

Les paramètres de développement sont dans `app/config/config.php`; les paramètres propres à l’environnement sont dans `.env`. Pour activer l’envoi de réinitialisation de mot de passe, renseigner au minimum :

```dotenv
APP_URL=http://localhost:8000
MAIL_FROM=noreply@example.test
```

La fonction PHP `mail()` doit également être configurée sur la machine. En production, utiliser HTTPS, une configuration d’envoi de courriels adaptée (SMTP/service transactionnel), des cookies de session sécurisés, et désactiver le mode debug. Ne jamais publier les identifiants de `.env`.

Pour MySQL, configurer `DB_DRIVER=mysql`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD`, puis exécuter `php runway migrate`. Les scripts SQLite et MySQL sont fournis séparément dans `migrations/`.

## Rôles et autorisations

Les droits sont vérifiés côté serveur sur les actions, en plus du masquage des liens de navigation.

| Action | Visiteur | Utilisateur (employé) | Gestionnaire | Administrateur |
|---|---:|---:|---:|---:|
| Voir les pages publiques, créer un compte, se connecter | Oui | Oui | Oui | Oui |
| Consulter le tableau de bord et les rubriques | Non | Oui | Oui | Oui |
| Créer/modifier une réservation créée par soi | Non | Oui | Oui | Oui |
| Gérer passagers, lignes, véhicules et départs | Non | Non | Oui | Oui |
| Supprimer avec confirmation et restaurer depuis la corbeille | Non | Non | Oui | Oui |
| Gérer les comptes et les rôles | Non | Non | Non | Oui |
| Consulter le journal d’audit | Non | Non | Non | Oui |

Un utilisateur ne voit et ne modifie que ses propres réservations. Les gestionnaires et administrateurs peuvent gérer toutes les réservations. Les suppressions sont logiques afin de préserver l’historique et les relations.

## Fonctionnalités

- Inscription, connexion/déconnexion, profil, changement et réinitialisation de mot de passe.
- Validation serveur, hachage de mots de passe, jetons CSRF, sessions renouvelées à l’authentification.
- Listes avec recherche, filtres, tri autorisé par rubrique et pagination côté serveur.
- Fiches détaillées et formulaires de création/modification pour passagers, lignes, véhicules, départs et réservations.
- Réservations transactionnelles : contrôle des places disponibles du véhicule et calcul du tarif.
- Demandes de réinitialisation limitées à une par compte par minute pour réduire les envois répétés.
- Tableau de bord avec indicateurs d’activité et montants confirmés.
- Corbeille restaurable et journal d’audit des actions importantes.
- Jeu de données fictif pour les catégories, lignes, véhicules, passagers et départs.

Les prix et coordonnées fournis par la migration ne sont que des exemples; aucun compte utilisateur n’est précréé.

## Modèle de données et maquettes

- [Modèle de données](docs/modele-donnees.md) : entités, clés, contraintes et relations.
- [Maquettes fonctionnelles](docs/maquettes.md) : personas, parcours et écrans basse fidélité.
- [Note de recherche](docs/recherche.md) : réponse à chaque piste du cahier des charges, avec sources.

Les vues Twig de l’application constituent les écrans implémentés; les maquettes sont des spécifications basse fidélité à valider avec les utilisateurs de la compagnie.

## Vérification

```bash
composer test
composer analyse
# ou les deux
composer check
```

Tests ciblés : authentification et rôles par défaut, contraintes de réservation, filtres/pagination, corbeille, jetons de réinitialisation et configuration.

## Points restant à configurer ou à valider

- L’envoi réel de courriels dépend du serveur `mail()` local; aucune intégration SMTP n’est incluse.
- Le délai de validité de 60 minutes des liens de réinitialisation est une valeur de projet à réexaminer selon le service de messagerie et le contexte d’exploitation.
- La limitation de réinitialisation par compte est une protection de base; ajouter une limitation par adresse IP et surveiller les demandes avant déploiement public.
- Les données de démonstration sont fictives et ne constituent pas une grille tarifaire réelle.
- Les essais de démonstration avec les agents de la compagnie, l’accessibilité et l’ergonomie doivent être réalisés avant mise en production.
- La migration MySQL est livrée mais doit être exécutée sur l’instance cible lors de son déploiement.

## Stack technique

PHP, FlightPHP, Twig, PDO/SQLite par défaut, migrations Runway, PHPUnit et PHPStan. Les requêtes utilisent des paramètres préparés; les colonnes de tri proviennent d’une liste autorisée dans le code.
