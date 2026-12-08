# Gestion des comptes

Application PHP en français centrée sur l’authentification, les comptes et les rôles.

La page d’accueil est publique. La page Destinations affiche les villes enregistrées dans la table SQLite `cities`. L’accès à Réservation demande une connexion; après connexion, l’utilisateur revient vers cette page. Le formulaire de réservation n’est pas encore implémenté.

## Installation

Depuis le dossier du projet :

```bash
composer install
[ -f app/config/config.php ] || cp app/config/config_sample.php app/config/config.php
[ -f .env ] || cp .env.example .env
php runway migrate
composer start
```

Ouvrir [http://localhost:8000](http://localhost:8000). Le projet utilise SQLite par défaut. Pour MySQL, configurer `DB_DRIVER=mysql`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD` dans `.env`, puis lancer les migrations.

Extensions PHP requises : `json`, `pdo`, `pdo_sqlite`, `mbstring`, `dom`, `xml` et `xmlwriter`. `pdo_mysql` est nécessaire avec MySQL. `dom`, `xml` et `xmlwriter` servent aussi aux outils de test.

## Fonctions

- Inscription avec rôle initial `utilisateur`, connexion et déconnexion.
- Réinitialisation de mot de passe par courriel; configurer `APP_URL`, `MAIL_FROM` et le service local `mail()`.
- Profil personnel et changement de mot de passe avec vérification du mot de passe actuel.
- Pages privées protégées par session, jeton CSRF et vérification côté serveur.
- Accueil public avec navigation vers les destinations, les offres, l’aide et la réservation.
- Liste publique des villes lue depuis la table `cities` (alimentée par la migration des villes).
- Gestion des comptes réservée au rôle `administrateur` : consulter les comptes, modifier leur rôle ou les désactiver.
- Rôles disponibles : `utilisateur`, `gestionnaire`, `administrateur`. L’administrateur ne peut pas se retirer lui-même ses droits ni désactiver le dernier administrateur actif.

Le compte administrateur n’est pas créé automatiquement. Après inscription, attribuer le premier rôle depuis le terminal :

```bash
php runway user-role adresse@example.test administrateur
```

Le même outil accepte aussi les rôles `utilisateur` et `gestionnaire`. Les mots de passe ne sont jamais fournis ou conservés en clair.

## Sécurité et configuration

Les paramètres de développement sont dans `app/config/config.php`; les paramètres propres à l’environnement sont dans `.env`. En production, utiliser HTTPS, désactiver le mode debug, configurer les cookies de session selon l’hébergement et utiliser un fournisseur de courriel adapté. Ne jamais publier `.env`.

Une base SQLite déjà présente n’est pas effacée par ces changements. Les anciennes tables éventuelles ne sont plus utilisées par l’application; sauvegarder la base avant toute suppression manuelle.

## Vérification

```bash
composer check
```
