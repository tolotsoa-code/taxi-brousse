# Gestion des comptes

Application PHP en français centrée sur l’authentification, les comptes et les rôles.

La page d’accueil est publique. La page Destinations et l’espace Réservation affichent les trajets disponibles depuis une ville de départ choisie, avec recherche et tri. Les clients connectés peuvent envoyer une demande de réservation, qui reste en attente jusqu’à sa validation par un administrateur. Les administrateurs peuvent valider ou supprimer une demande depuis la page Réservations. La sélection de date et de nombre de places n’est pas encore implémentée.

## Installation

Depuis le dossier du projet :

```bash
composer install
[ -f app/config/config.php ] || cp app/config/config_sample.php app/config/config.php
[ -f .env ] || cp .env.example .env
php runway migrate
composer start
```

Ouvrir <http://localhost:8000>. Le projet utilise SQLite par défaut. Pour recréer sa base SQLite avec le schéma et les données initiales, sauvegarder d’abord les données à conserver, puis exécuter depuis le dossier du projet :

```bash
rm -f database.sqlite
php -r '$db = new PDO("sqlite:database.sqlite"); $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $db->exec(file_get_contents("schema.sql")); $db->exec(file_get_contents("seed.sql"));'
```

Cette recréation efface les données de l’ancienne base SQLite. `schema.sql` et `seed.sql` définissent l’état complet utilisé pour une nouvelle base; `php runway migrate` reste disponible pour les migrations incrémentales et pour MySQL. Pour MySQL, configurer `DB_DRIVER=mysql`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD` dans `.env`, puis lancer les migrations.

Extensions PHP requises : `json`, `pdo`, `pdo_sqlite`, `mbstring`, `dom`, `xml` et `xmlwriter`. `pdo_mysql` est nécessaire avec MySQL. `dom`, `xml` et `xmlwriter` servent aussi aux outils de test.

## Fonctions

- Inscription avec rôle initial `utilisateur` et confirmation obligatoire de l’adresse e-mail avant connexion; renvoi du lien disponible. Un changement d’adresse reste en attente de confirmation sans remplacer l’adresse actuelle.
- Vérification d’adresse et réinitialisation de mot de passe par courriel; configurer `APP_URL`, `MAIL_FROM` et le service local `mail()`.
- Profil personnel et changement de mot de passe avec vérification du mot de passe actuel.
- Pages privées protégées par session, jeton CSRF et vérification côté serveur.
- Accueil public avec navigation vers les destinations, les offres, l’aide et la réservation.
- Destinations filtrées par ville de départ, recherche, tri par horaire disponible, tarif et nom, à partir des tables `cities` et `city_routes`; les données initiales présentent sept trajets au départ d’Antananarivo.
- Demande de réservation par les clients connectés; validation et suppression par un administrateur à `/admin/reservations`.
- Gestion des comptes réservée au rôle `administrateur` : consulter les comptes, modifier leur rôle ou les désactiver.
- Rôles disponibles : `utilisateur`, `gestionnaire`, `administrateur`. L’administrateur ne peut pas se retirer lui-même ses droits ni désactiver le dernier administrateur actif.

Le compte administrateur n’est pas créé automatiquement. Après inscription, attribuer le premier rôle depuis le terminal :

```bash
php runway user-role adresse@example.test administrateur
```

Le même outil accepte aussi les rôles `utilisateur` et `gestionnaire`. Les mots de passe ne sont jamais fournis ou conservés en clair.

Pour créer un administrateur, inscrire d’abord son compte, puis exécuter cette commande avec son adresse e-mail. Après connexion, le lien « Réservations » de la navigation ouvre la liste des réservations des clients.

## Sécurité et configuration

Les paramètres de développement sont dans `app/config/config.php`; les paramètres propres à l’environnement sont dans `.env`. En production, utiliser HTTPS, désactiver le mode debug, configurer les cookies de session selon l’hébergement et utiliser un fournisseur de courriel adapté. Ne jamais publier `.env`.

Une base SQLite déjà présente n’est pas effacée. Pour appliquer les migrations en attente, notamment le statut de validation des réservations, exécuter `php runway migrate`. Pour repartir de zéro, utiliser la procédure `schema.sql` et `seed.sql` décrite plus haut après avoir sauvegardé les données à conserver.

## Vérification

```bash
composer check
```
