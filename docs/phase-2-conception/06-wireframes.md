# 6. Wireframes

## 6.1 Objet

Les wireframes fixent la structure des écrans clés, sans couleur ni style
final. Ils servent de référence pour vérifier que chaque zone a un rôle et que
l'ordre des blocs suit les priorités de l'utilisateur.

Ils sont en **basse fidélité** : rectangles, libellés, hiérarchie. Le design
final est décrit dans `07-maquettes-ui-ux.md`.

## 6.2 Règles communes

- Barre latérale de 264 px, barre supérieure de 56 px.
- Zone de contenu seule défilante ; en-têtes de tableau collants.
- Titre H1 unique par page.
- Actions principales en haut à droite, une seule action primaire.
- Filtres au-dessus du tableau, état actif toujours visible.
- Pagination en bas, nombre de lignes affiché.
- États vide, erreur, chargement et accès refusé prévus dès la structure.
- Aucune information portée par la seule couleur.

## 6.3 Écran de connexion

![Wireframe de la connexion](wireframes/login.svg)

Structure : carte centrée, logo, titre, deux champs, bouton principal, lien
d'aide. Aucun menu avant authentification.

## 6.4 Tableau de bord

![Wireframe du tableau de bord](wireframes/dashboard.svg)

Ordre : où en sommes-nous (KPI), qu'est-ce qui a changé (courbe), quels risques
(alertes), que faire (recommandations). Une seule carte KPI mise en avant.

## 6.5 Liste du stock

![Wireframe de la liste du stock](wireframes/stock-list.svg)

Structure : recherche, filtres, export, action principale. Le tableau montre
physique, réservé, disponible et prélevable, avec une pastille d'état.

## 6.6 Tâches d'entrepôt

![Wireframe des tâches d'entrepôt](wireframes/wms-tasks.svg)

Chaque tâche est un bloc autonome : référence, type, entrepôt, priorité,
source, assignation, échéance, actions, puis la table des lignes.

## 6.7 Formulaire produit

![Wireframe du formulaire produit](wireframes/product-form.svg)

Structure : formulaire en deux colonnes, résumé à droite, aide contextuelle,
actions en bas. Les champs obligatoires sont marqués.

## 6.8 Wireframes non produits

Les écrans suivants réutilisent une structure déjà couverte :

| Écran | Structure de référence |
| --- | --- |
| Achats, ventes, livraisons, retours | Liste du stock (filtres + tableau) |
| Inventaires | Liste + formulaire de comptage |
| Prévisions, risques, anomalies | Tableau de bord + tableau |
| Rôles et permissions | Matrice à en-têtes collants (doc 03) |
| Paramètres, utilisateurs | Formulaire produit |
| Copilote | Zone de conversation + sources |

Créer un wireframe pour chaque écran n'apporterait pas d'information : la
structure est déjà fixée par ces cinq modèles.

## 6.9 Validation

| Contrôle | Résultat |
| --- | --- |
| Chaque zone a un rôle identifiable | Oui |
| Ordre des blocs suit la priorité utilisateur | Oui |
| Actions principales visibles sans défilement | Oui |
| États vide et erreur prévus | Oui |
| Aucune information par la couleur seule | Oui |
| Wireframes ouverts dans un navigateur | À faire lors de la revue visuelle |
