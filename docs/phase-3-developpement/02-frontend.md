# 3.2 — Développer le frontend

**Projet :** StockMind AI
**Date :** 11 décembre 2026
**Périmètre :** interface web des 63 écrans, composants partagés, formulaires,
états, interactions, responsive et qualité d'usage.

## But

Transformer les maquettes en interface utilisable dans le navigateur. Le
frontend existait déjà en grande partie. Cette sous-phase vérifie chaque étape,
corrige les défauts réels et documente les preuves.

## 3.2.1 Développer la structure

| Élément | Fichier | Rôle |
| --- | --- | --- |
| Coque applicative | `app/views/partials/sidebar.php`, `partials/topbar.php` | Navigation latérale, barre supérieure, tiroir mobile, lien d'évitement |
| Feuilles de structure | `public/assets/css/tokens.css`, `base.css`, `layout.css` | Jetons de design, remise à zéro, grille `app / app-main / app-content` |
| Navigation | `sidebar.php` | 8 groupes, 50 entrées, filtrage par permission, état actif `aria-current` |
| Thème | `partials/theme.php`, `public/assets/js/ui/theme.js` | Thème clair/sombre appliqué avant le premier rendu |
| Pages | `app/views/**/*.php` | 47 vues pour 63 écrans servis |

La navigation est filtrée côté serveur avec `Rbac::can()`. Un rôle qui n'a pas
la permission ne voit pas le lien, et l'API refuse quand même l'accès.

## 3.2.2 Développer les composants

Les composants sont décrits une seule fois dans `public/assets/css/components.css` :

- boutons : `btn`, `btn--primary`, `btn--secondary`, `btn--ghost`, `btn--icon`, tailles `btn--sm` ;
- formulaires : `field`, `field__label`, `field__input`, `field__hint`, `field__error` ;
- tableaux : `table-wrap`, `table`, en-têtes collants, défilement horizontal ;
- états : `status-pill`, `badge`, `alert`, `empty-state`, `loading`, `spinner` ;
- navigation : `nav-item`, `nav-group`, `menu`, `menu__item` ;
- surfaces : `card`, `section`, `modal`, `toast`, `tabs`, `chips` ;
- graphiques : `public/assets/js/ui/charts.js` avec Chart.js local.

Les icônes sont des SVG en ligne. Aucun composant ne dépend d'un CDN.

## 3.2.3 Développer les pages

Les 63 écrans sont répartis en sept familles :

| Famille | Exemples |
| --- | --- |
| Vue générale | tableau de bord, pilotages stock, achats, ventes, analytique |
| Opérations | stock, mouvements, entrepôts, calendrier, inventaires, tâches WMS |
| Approvisionnement | achats, fiches de score fournisseurs |
| Ventes | commandes, livraisons, retours |
| Catalogue et référentiels | produits, tiers, catégories, marques, unités, lots, emplacements |
| Analyse et IA | analytique, risques, prévisions, alertes, copilote, simulations, anomalies |
| Administration | utilisateurs, rôles, audit, sécurité, santé, événements, paramètres |

Chaque page authentifiée charge la même coque et le même module d'amorçage
`public/assets/js/ui/app.js`.

## 3.2.4 Développer les formulaires

Le formulaire produit (`app/views/products/form.php`) sert de formulaire de
référence :

- chaque champ a un `label for` et un `id` ;
- les champs obligatoires portent `required` et un astérisque lisible ;
- la validation client vérifie les champs vides et les nombres négatifs ;
- les erreurs sont écrites sous le champ, avec `aria-invalid` et `aria-describedby` ;
- le focus va au premier champ invalide ;
- la requête part en JSON vers `POST /api/catalog/products` ou
  `PUT /api/catalog/products/{id}` ;
- les erreurs `422` du serveur sont replacées sous les champs concernés ;
- le bouton passe en état `aria-busy` pendant l'envoi ;
- le jeton CSRF vient de `<meta name="csrf-token">` et du module `api.js`.

Les référentiels modifiables utilisent le même principe dans
`public/assets/js/ui/reference-crud.js` : validation locale, erreurs par champ,
confirmation de suppression et messages de succès.

## 3.2.5 Gérer les états

| État | Mise en œuvre |
| --- | --- |
| Chargement | `loading` et `spinner`, boutons désactivés avec `aria-busy` |
| Erreur | bandeau `error-summary` ou `error-banner`, `role="alert"` |
| Succès | bandeau `success-summary`, `role="status"`, redirection après confirmation |
| Vide | ligne `empty-state` ou message « Aucun … » |
| Refus | message de permission et lien de retour |
| Session expirée | redirection vers `/login` |

La liste produits affiche un état vide quand la recherche ne renvoie rien. La
pagination ne montre « Précédent » ou « Suivant » que lorsque la page existe.

## 3.2.6 Développer les interactions

- recherche produits par formulaire `GET /products?search=…`, avec réinitialisation ;
- recherche globale dans la barre supérieure, raccourci `Ctrl+K` / `Cmd+K` ;
- tiroir de navigation mobile : ouverture, voile, fermeture par clic ou `Échap`, retour du focus ;
- menus contextuels : clic, clavier, flèches, `Échap`, fermeture au clic extérieur ;
- filtres et tris des listes ;
- onglets, modales, confirmations et notifications `toast` ;
- import CSV produits avec aperçu et jeton CSRF ;
- bascule de thème mémorisée ;
- liens directs vers les alertes et le compte depuis la barre supérieure.

## 3.2.7 Adapter le responsive

Points de rupture dans `layout.css` et `components.css` :

| Largeur | Adaptation |
| --- | --- |
| ≤ 1535 px | réduction des marges de contenu |
| ≤ 1279 px | passage des grilles à deux colonnes en une colonne |
| ≤ 1023 px | navigation en tiroir, barre supérieure condensée, contenu sans hauteur fixe |
| ≤ 767 px | en-têtes de page empilés, grilles resserrées |
| ≤ 639 px | libellés de barre supérieure masqués visuellement, boutons compacts |
| ≤ 479 px | marges réduites, KPI sur une colonne |

Vérifications dans le navigateur :

| Largeur | Écran | Débordement horizontal |
| --- | --- | --- |
| 390 px | tableau de bord | aucun (`scrollWidth` = 390) |
| 390 px | liste produits | aucun au niveau page ; le tableau défile dans `table-wrap` |
| 768 px | formulaire produit | aucun (`scrollWidth` = 768) |
| 1440 px | formulaire produit | aucun (`scrollWidth` = 1440) |

Le tiroir mobile a été ouvert puis fermé avec `Échap` : `aria-expanded` passe à
`false` et le focus revient sur le bouton de menu.

## 3.2.8 Optimiser l'interface

### Accessibilité

- lien d'évitement « Aller au contenu » sur chaque page ;
- `lang="fr"`, titres uniques, repères `header`, `nav`, `main`, `aside` ;
- libellés explicites pour les boutons icônes ;
- navigation au clavier et focus visible ;
- `aria-current="page"` sur l'entrée active ;
- `aria-label` sur chaque entrée de navigation, y compris en mode compact ;
- `prefers-reduced-motion` respecté dans `base.css` et `components.css` ;
- messages d'erreur annoncés par `role="alert"` ;
- en-têtes de colonnes `scope="col"` ; légende masquée sur la liste produits.

### Performance et indépendance

- aucune police distante ni CDN : polices système ;
- Chart.js servi localement ;
- CSS : environ 128 Ko, JavaScript : environ 328 Ko, dont le vendeur Chart.js ;
- scripts en modules, chargés sans bloquer le rendu ;
- CSP avec nonce sur chaque script en ligne ;
- cache et compression à configurer sur le serveur de production.

### Vérifications navigateur

- connexion réelle : `/login` → `/dashboard`, console sans erreur ;
- création d'un produit depuis le formulaire : `POST /api/catalog/products` → 201,
  produit visible par la recherche, puis supprimé ;
- validation à vide : deux erreurs affichées, focus sur le premier champ ;
- liste produits : catégorie, stock disponible, valeur et pagination corrects ;
- console sans erreur sur tableau de bord, liste produits et formulaire produit.

## Corrections apportées pendant cette sous-phase

| Défaut | Correction |
| --- | --- |
| Le menu affichait toutes les entrées, même sans permission | Condition `$perm === null || $can($perm)` |
| Entrées de navigation sans nom accessible en mode compact | `aria-label` sur chaque lien |
| Recherche produits inerte | Formulaire `GET` avec `name="search"` et bouton |
| Pagination toujours visible, liens vers pages inexistantes | Bornes `page > 1` et `page < total_pages` |
| Liste produits sans catégorie, stock ni valeur | Agrégat `stock_items` dans la requête serveur |
| Liste produits sans état vide | Ligne « Aucun produit ne correspond… » |
| Formulaire produit pointait vers une route HTML | Action JSON `/api/catalog/products` et `PUT /api/catalog/products/{id}` |
| Champs produit sans `label for`, sans validation client | Formulaire réécrit avec ids, `required`, erreurs par champ |
| Import CSV sans jeton CSRF | En-tête `X-CSRF-Token` ajouté |
| Boutons barre supérieure sans action | Liens vers `/alerts` et `/settings`, recherche avec `Ctrl+K` |

## Limites

- Aucun audit automatisé WCAG (axe ou Lighthouse) n'a été exécuté. Les contrôles
  portent sur la structure, les libellés, le clavier, le focus et le responsive.
- Le contraste des couleurs est défini dans `docs/INTERFACE.md` ; il n'a pas été
  revérifié avec un mesureur automatique.
- Le serveur de staging n'est pas provisionné.

## Vérifications de référence

| Contrôle | Commande | Résultat |
| --- | --- | --- |
| Tous les écrans | `php cli/screens.php` | 63/63 en 200, 47 refus par rôle |
| Tests de bout en bout | `php cli/e2e.php` | 141/141 |
| Tests PHP | `vendor/bin/phpunit` | 87 tests, 220 assertions |
| Lint JavaScript | `npm run lint:js` | 0 erreur |
| Formatage | `npm run format:check` | conforme |
| Analyse PHP | `composer analyse` | 0 erreur |
| Archive | `php cli/package.php --check` | conforme |
