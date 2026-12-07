# Maquettes fonctionnelles — Tsena Taxi

## Utilisateurs et parcours

| Persona | Besoin principal | Parcours représentatif |
|---|---|---|
| Visiteur / nouvel agent | Obtenir un compte sans privilèges de gestion | Inscription → validation → accueil connecté |
| Agent de guichet | Retrouver un départ et saisir une réservation | Tableau de bord → recherche de départ → nouvelle réservation → fiche et confirmation |
| Gestionnaire | Tenir les données opérationnelles et corriger une erreur | Liste filtrée → détail → modification ou suppression confirmée → restauration éventuelle |
| Administrateur | Maintenir les comptes et comprendre les changements | Comptes → attribution du rôle/activation → journal d’audit |

## Écrans basse fidélité

### Tableau de bord (connecté)

```text
+ Tsena Taxi     Tableau de bord | Réservations | Départs | Passagers | Lignes | Véhicules   [Profil]
| Bonjour, [nom]                                                                  [Déconnexion]
| [Passagers actifs]   [Départs programmés]   [Réservations confirmées]   [Recettes du mois]
| Activité récente / recettes (graphique horizontal)     | Raccourcis : départs, réservations
| Tables d’accès selon le rôle                                                   |
+-----------------------------------------------------------------------------------------------+
```

### Liste et recherche

```text
+ Passagers                                                   [Ajouter] (gestionnaire)
| [Recherche nom/téléphone________________] [Trier par v] [Filtrer] [Effacer]
| Nom              Téléphone        E-mail             Ajouté le         Actions
| Rakoto Mamy      034...           ...                ...               [Voir]
| ... (page de résultats)                                      [Précédent] 1 / n [Suivant]
+-----------------------------------------------------------------------------------------------+
```

### Fiche / formulaire de réservation

```text
+ Réservation TB-...                                        [Modifier] (si autorisé)
| Passager : ...       Ligne : Antananarivo – Antsirabe
| Départ : ...          Places : ...      Tarif total : ... Ar
| Statut : Confirmée
| [Retour à la liste]                                      [Supprimer] (gestionnaire)
+-----------------------------------------------------------------------------------------------+

Nouvelle réservation :
| Passager [choisir v]   Départ [choisir v]   Nombre de places [1]
| Erreurs près des champs; montant recalculé côté serveur; [Enregistrer]
```

## Principes visuels et états

- Navigation persistante et libellés métier explicites; les actions non autorisées ne sont pas proposées dans le menu.
- Cartes d’indicateurs pour le tableau de bord; tableaux avec recherche/filtres pour les données structurées; formulaires regroupés par tâche.
- Palette vert profond, fond clair et accent lime; typographie système et grille responsive.
- Les retours de succès/erreur apparaissent en haut du contenu. Une liste sans résultats présente un état vide; une suppression demande confirmation; les formulaires indiquent les erreurs de validation.
- Contrôles clavier visibles, labels associés aux champs, tableaux défilables sur petit écran et zones de saisie/actions principales d’au moins 44 px dans la feuille de style (cible élargie, voir [WCAG 2.2, Target Size](https://www.w3.org/TR/WCAG22/#target-size-enhanced)). Le contraste reste à vérifier avec un outil sur les couleurs effectivement rendues.
- La pagination actuelle utilise une limite fixe par page, choisie comme valeur initiale d’implémentation et non comme recommandation normative; elle reste à valider avec le volume réel et les agents.

Ces maquettes décrivent l’organisation retenue et non une validation utilisateur. Un test de tâche avec des agents de guichet et un gestionnaire est à mener avant déploiement; les rôles, libellés, parcours et règles de réservation doivent être confirmés par la compagnie.
