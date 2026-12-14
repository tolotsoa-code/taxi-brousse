# Étape 6 — Gestion des clients

## Organisation du code

- Les clients sont les lignes de `users` ayant le rôle `utilisateur` : aucune
  table parallèle n’est créée.
- `ClientController` gère les routes HTTP, les droits administrateur, les jetons
  CSRF et les redirections.
- `AuthService` lit et écrit les données avec des requêtes PDO préparées. Il
  contient aussi les validations métier et ne renvoie jamais le hachage du mot
  de passe dans les pages.
- Les pages de liste, détail et formulaire sont des vues Twig ; la liste montre
  dix clients par page.

## Erreurs et sécurité

- Toutes les routes `/admin/clients` exigent un compte administrateur.
- Les formulaires de création, modification et suppression vérifient un jeton
  CSRF. La suppression demande aussi une confirmation dans le navigateur.
- Un identifiant numérique qui ne correspond pas à un client renvoie une vraie
  réponse HTTP 404 avec une page dédiée.
- La suppression est définitive. Les contraintes `ON DELETE CASCADE` suppriment
  aussi les réservations et les jetons de réinitialisation liés au compte ; le
  formulaire de confirmation l’indique.

## Validation

- Le nom doit contenir de 2 à 160 caractères après suppression des espaces
  superflus.
- L’adresse e-mail doit être valide et unique ; elle est normalisée en minuscules.
- La création exige un mot de passe d’au moins 15 caractères et une confirmation
  identique. Seul son hachage est enregistré.
- La modification valide le nom et l’e-mail côté serveur, même si le navigateur
  applique aussi des attributs HTML aux champs.
- La liste et les opérations ciblent uniquement les comptes ayant le rôle
  `utilisateur`, afin que cette interface client ne modifie pas les comptes
  administrateur ou gestionnaire.
