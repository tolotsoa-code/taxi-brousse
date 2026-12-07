# Note de recherche

Les décisions décrites ci-dessous sont celles du prototype Tsena Taxi. Elles ne remplacent pas une validation métier, un audit de sécurité ni un test d’accessibilité.

## Authentification et autorisation

### Comment stocker un mot de passe en sécurité ?

Ne jamais conserver ni journaliser le mot de passe en clair; enregistrer un hash adaptatif créé par `password_hash()` et le vérifier avec `password_verify()`. PHP génère et gère le sel; `PASSWORD_DEFAULT` permet de suivre l’algorithme recommandé par la version de PHP. Le prototype impose 15 caractères minimum, aligné sur le seuil NIST pour un mot de passe utilisé seul, sans prétendre être un système certifié. [S1][S2]

### Session ou jeton : quelle différence ?

Une session associe un identifiant opaque conservé dans un cookie à un état géré côté serveur; un jeton est une preuve portée par le client et vérifiée à chaque requête. Le site étant une application HTML rendue côté serveur, une session PHP est retenue pour l’identité et les rôles. Le lien de récupération est un cas distinct : jeton aléatoire, temporaire, à usage unique, dont seule l’empreinte est enregistrée; une demande par compte et par minute limite les répétitions. Cette fréquence et l’expiration de 60 minutes sont des choix de projet : OWASP demande une expiration appropriée mais ne fixe pas ces valeurs. [S3][S4]

### Authentification et autorisation : quelle différence ? Où vérifier les droits ?

L’authentification établit l’identité; l’autorisation décide si cette identité peut effectuer une action sur une ressource. Le rôle n’est donc jamais déduit d’un champ de formulaire : les contrôles sont faits côté serveur dans les contrôleurs, avant les opérations métier. La navigation cache les actions interdites pour l’ergonomie, mais ne remplace pas ces contrôles. [S5]

## Navigation, listes et fiches

### Que désigne une route ? Comment traiter une adresse inexistante ?

Une route relie une méthode HTTP et un chemin à une action de l’application; chaque écran possède ainsi une adresse stable et partageable. Une URL inconnue ou une ressource absente doit produire une réponse HTTP 404 avec un message utile, sans trace technique. Les routes de l’application sont déclarées dans `app/config/routes.php`. [S6]

### Pagination côté client ou côté serveur ?

La pagination client charge toute la collection puis la découpe dans le navigateur; la pagination serveur ne renvoie que la page demandée. Le serveur est retenu pour que le coût du transfert et de l’affichage reste borné quand le nombre de passagers ou de réservations croît. `LIMIT`/`OFFSET` permettent de sélectionner les résultats nécessaires en base; la taille fixe actuelle est un choix initial de projet, pas une valeur normative, à ajuster après essai. [S19][S20]

### Comment trier et filtrer sans tout charger ?

Recherche, filtres et pagination sont appliqués dans la requête SQL, avant le transfert des lignes. Les valeurs sont passées par paramètres préparés et les colonnes de tri sont choisies dans une liste blanche, car un nom de colonne ne peut pas être lié comme une valeur SQL. Les filtres disponibles dépendent de la rubrique. [S7][S8]

### En quoi consiste le problème N+1 ? Comment réagir à un identifiant inexistant ?

Le problème N+1 apparaît quand une requête charge une liste, puis qu’une requête supplémentaire est exécutée pour chaque ligne liée. Les fiches de l’application joignent les passagers, lignes, départs et créateurs nécessaires en une requête et emploient des agrégats pour les places. Si la fiche demandée n’existe pas (ou n’est pas accessible à cet utilisateur), l’application répond 404. [S9]

## Formulaires, suppression et indicateurs

### Où valider les données ? Comment éviter le double envoi ?

La validation côté navigateur aide l’utilisateur, mais la validation serveur reste obligatoire car une requête peut être fabriquée hors navigateur. Le serveur vérifie format, présence, bornes, valeurs autorisées et cohérence métier, puis utilise des requêtes préparées pour la base. Après succès, une redirection GET évite qu’un rafraîchissement ne soumette à nouveau le formulaire; les réservations sont créées dans une transaction. [S7][S8]

### Suppression logique ou définitive ? Que devient une donnée liée ?

La suppression logique marque l’enregistrement comme retiré et permet la restauration depuis la corbeille; elle conserve l’historique des réservations. Les clés étrangères empêchent d’effacer physiquement une ligne encore référencée; les relations ont des règles explicites plutôt qu’une suppression implicite en chaîne. Une politique de purge définitive et une durée de conservation restent à décider avec l’exploitant. [S10]

### Quels indicateurs choisir pour le métier ? Quel graphique pour quelle donnée ?

Le tableau de bord expose le nombre de passagers actifs, les départs programmés, les réservations confirmées et les montants confirmés du mois, choisis pour les tâches quotidiennes de l’agent et du gestionnaire. Une série temporelle de montants par jour est représentée par des barres pour faciliter la comparaison; elle ne prétend pas à une analyse statistique. Les montants n’incluent que les réservations confirmées et non supprimées. [S12][S20]

### Quelles modifications du profil demandent une vérification supplémentaire ?

Changer le mot de passe exige le mot de passe actuel; l’identité doit être réauthentifiée avant une action qui remplace un secret. Le changement d’adresse e-mail est validé et l’unicité est contrôlée, mais le prototype n’envoie pas encore de lien de confirmation à la nouvelle adresse. Cette confirmation est à ajouter avant une utilisation réelle. [S11]

### Quels états prévoir pour chaque écran ? Comment afficher une erreur sans détail technique ?

Chaque écran doit traiter au minimum succès, erreur de validation, absence de résultat et accès interdit; les actions destructives ajoutent une confirmation. Les messages destinés à l’utilisateur décrivent la correction possible sans exposer SQL, chemins locaux ni traces d’exception, tandis que les détails opérationnels restent dans les journaux côté serveur. Les notifications utilisent des rôles sémantiques pour les technologies d’assistance. [S12]

## Conception d’interface

### Que désignent un persona et un parcours utilisateur ?

Un persona est une représentation synthétique d’un type d’utilisateur fondée sur les besoins observés; un parcours décrit ses étapes et difficultés pour atteindre un objectif. Les personas du prototype — visiteur, agent, gestionnaire, administrateur — servent à structurer les écrans, mais doivent être confrontés à de vrais agents. Le parcours de démonstration prioritaire est la recherche d’un départ puis la réservation. [S13]

### Comment organiser un menu ? Que montre un tri par cartes ?

Le menu regroupe les destinations par tâche et rôle, avec les destinations fréquentes visibles et les actions d’administration séparées. Le tri par cartes est une méthode de recherche où des participants regroupent des libellés afin d’évaluer leur organisation; ce n’est pas une visualisation de données. Le prototype utilise une navigation directe et des tableaux, et non un menu validé par tri de cartes. [S14]

### Que contient une charte graphique ?

Elle fixe les couleurs, la typographie, les espacements, les composants, les règles de logo et les usages des états afin de garder une interface cohérente. Tsena Taxi définit dans sa feuille de style une palette verte, des fonds clairs, une typographie système et des styles communs de boutons, tableaux et messages. La palette n’a pas encore été soumise à un audit complet de contraste. [S15]

### Grille, échelle d’espacement et hiérarchie typographique : quelles pratiques courantes ?

Une grille rend les alignements prévisibles; une échelle d’espacement réutilisable évite les écarts arbitraires; une hiérarchie de titres distingue page, section et libellés. L’application utilise des grilles CSS responsives, des espacements basés sur `rem` et des titres différenciés. Les valeurs sont des choix d’interface du prototype, non une norme universelle. [S15]

### Quel contraste minimal recommandé ? Quelle taille pour une zone tactile ?

WCAG 2.2 niveau AA demande un ratio de contraste d’au moins 4,5:1 pour le texte courant et 3:1 pour le grand texte; le critère de cible minimale fixe généralement 24 × 24 pixels CSS, avec exceptions. Les contrôles principaux du prototype font 44 px de haut, au-dessus du seuil minimal de cible, mais cela ne garantit pas à lui seul la conformité. Les couleurs doivent être mesurées et les exceptions examinées. [S16]

### Que désigne un design system ?

Un design system rassemble des composants réutilisables, leurs règles visuelles, leurs états et leurs recommandations d’usage. Il évite que boutons, formulaires, navigation et messages changent de comportement d’un écran à l’autre. Le prototype applique une petite base CSS commune; ce n’est pas encore un système documenté ni testé comme bibliothèque indépendante. [S15]

### Quels états dessiner pour un composant ?

Un contrôle interactif doit rendre perceptibles ses états normal, survol, focus clavier, activé/sélectionné, désactivé et erreur lorsque ces états s’appliquent. Un retour visible permet de comprendre le résultat d’une action et de corriger une erreur. Tsena Taxi ajoute un contour de focus, un état désactivé, des badges de statut et des messages de formulaire. [S12][S17]

### Quels outils de maquette existent ? Comment tester avec peu d’utilisateurs ?

Papier, Figma et Penpot permettent de prototyper des écrans avant de développer; le choix retenu ici est une maquette basse fidélité documentée puis les vues Twig réelles. Un test formatif demande à quelques utilisateurs représentatifs d’effectuer des tâches réalistes, observe les hésitations et note les erreurs sans les guider. Un petit échantillon révèle des problèmes d’utilisabilité, mais ne constitue pas une preuve statistique ni une validation métier complète. [S18]

## Sources

- [S1] PHP, `password_hash()` : <https://www.php.net/manual/en/function.password-hash.php>
- [S2] NIST SP 800-63B, Digital Identity Guidelines, section Passwords : <https://pages.nist.gov/800-63-4/sp800-63b.html>
- [S3] PHP, Session Handling : <https://www.php.net/manual/en/book.session.php>
- [S4] OWASP, Forgot Password Cheat Sheet : <https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html>
- [S5] OWASP, Authorization Cheat Sheet : <https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html>
- [S6] MDN, HTTP 404 Not Found : <https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Status/404>
- [S7] OWASP, Input Validation Cheat Sheet : <https://cheatsheetseries.owasp.org/cheatsheets/Input_Validation_Cheat_Sheet.html>
- [S8] OWASP, SQL Injection Prevention Cheat Sheet : <https://cheatsheetseries.owasp.org/cheatsheets/SQL_Injection_Prevention_Cheat_Sheet.html>
- [S9] Django documentation, Database access optimization : <https://docs.djangoproject.com/en/stable/topics/db/optimization/>
- [S10] PostgreSQL documentation, Constraints / Foreign Keys : <https://www.postgresql.org/docs/current/ddl-constraints.html>
- [S11] OWASP, Authentication Cheat Sheet : <https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html>
- [S12] Nielsen Norman Group, 10 Usability Heuristics : <https://www.nngroup.com/articles/ten-usability-heuristics/>
- [S13] Nielsen Norman Group, Personas : <https://www.nngroup.com/articles/persona/>
- [S14] Nielsen Norman Group, Card Sorting : <https://www.nngroup.com/articles/card-sorting-definition/>
- [S15] Material Design 3 : <https://m3.material.io/>
- [S16] W3C, WCAG 2.2, Contrast Minimum (1.4.3) and Target Size Minimum (2.5.8) : <https://www.w3.org/TR/WCAG22/>
- [S17] Material Design 3, States : <https://m3.material.io/foundations/interaction/states/overview>
- [S18] Nielsen Norman Group, Usability Testing with 5 Users : <https://www.nngroup.com/articles/why-you-only-need-to-test-with-5-users/>
- [S19] PostgreSQL documentation, `LIMIT` and `OFFSET` : <https://www.postgresql.org/docs/current/queries-limit.html>
- [S20] Nielsen Norman Group, Data Tables: Four Major User Tasks : <https://www.nngroup.com/articles/data-tables/>
