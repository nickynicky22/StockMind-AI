# Recommandation

L'option 1 (finaliser B par blocs prioritaires) a été suivie sur les trois blocs
B1 → B3, puis les lots metier restants.

# Plan par lots

## Lot B1 : Prévisions de demande (/forecasts) — LIVRÉ
- Route `GET /forecasts` (permission `ai.forecast_view`) + vue `app/views/forecasts/index.php`
- Tableau paginé (produit, entrepôt, date, horizon, qté prévue, intervalle, confiance, méthode, réel, écart)
- Graphique Chart.js « prévu contre réel » par date de prévision (série agrégée sur 30 dates)
- Bouton « Générer les prévisions » → `POST /api/ai/forecasts/generate` (visible si `ai.forecast_run`), états 200/403/500 gérés à l'écran
- Indicateurs : prévisions à venir, quantité prévue, confiance moyenne, erreur MAPE (90 j)

## Lot B2 : Score fournisseur (/suppliers/scorecards + /suppliers/{id}/score) — LIVRÉ
- `GET /suppliers/scorecards` (permission `purchases.view`) : fiches historisées, score, ponctualité, qualité, service, fiabilité, risque
- `GET /suppliers/{id}/score` (permission `suppliers.view`) : répartition pondérée par critère, valeurs mesurées de la dernière fiche, historique des calculs
- Bouton « Recalculer le score » → `POST /api/purchasing/suppliers/{id}/score` (visible si `suppliers.score`)
- La page ne écrit rien : un GET lit le score persisté, seul le bouton déclenche le calcul

## Lot B3 : Simulation what-if (/ai/simulations) — LIVRÉ
- `GET /ai/simulations` (permission `ai.simulation_run`)
- Formulaire de scénario : type (6 scénarios du moteur), ampleur %, périmètre par catégorie, nom, enregistrement facultatif
- Résultats calculés à la demande via `POST /api/ai/simulate` : indicateurs avant / après, écart, conseil du moteur, produits les plus exposés
- Historique des simulations enregistrées avec relecture des indicateurs stockés

## Correctifs rencontrés en chemin
- `POST /api/purchasing/suppliers/{id}/score` était cassé : second insert dans `supplier_scorecards` avec `computed_by` = identifiant utilisateur (colonne `ENUM('SYSTEM','AI','MANUAL')`) et période en doublon (clé unique fournisseur + période). L'historisation revient au service, qui la fait déjà correctement.
- Le tableau de bord embarquait une copie figée de la barre latérale : les nouvelles entrées n'y apparaissaient pas et le menu n'était pas filtré par permission. Il utilise désormais le partial partagé.

## Lot C : référentiels secondaires — LIVRÉ
- Dix écrans de consultation servis par une vue unique (`app/views/references/list.php`) et pilotés par la description de colonnes de `app/routes.php` :
  - `/lots` (`stock.view`), `/serial-numbers` (`stock.view`)
  - `/sites` (`warehouses.view`), `/zones`, `/racks`, `/locations` (`locations.view`)
  - `/product-variants` (`products.view`), `/unit-conversions` (`units.view`)
  - `/contacts` (`customers.view`), `/supplier-contracts` (`suppliers.view`)
- La requête, la recherche et la pagination sont celles de l'API catalogue : `CatalogController::listResource()` (point d'entrée public ajouté au socle CRUD, `index()` l'utilise désormais).
- Groupe de menu « Référentiels », filtré par permission ; à cette étape les écrans sont en consultation, les mutations venant avec le lot E (comme fournisseurs, clients, catégories, marques, unités).
- Les trois vues orphelines d'une tentative interrompue (lots, variantes, conversions d'unités) sont supprimées : elles n'étaient reliées à aucune route et référençaient un helper de pagination inexistant.

## Lot D : jeu de démonstration des référentiels de traçabilité — LIVRÉ
- Le jeu de démonstration ne laissait `contacts`, `product_variants` et `serial_numbers` vides : les trois écrans s'ouvraient donc sur leur état vide. Les trois jeux sont désormais produits à l'installation, dans les seeders existants (aucun seeder supplémentaire) :
  - `contacts` (`NetworkSeeder::contacts()`) : deux à trois interlocuteurs par fournisseur et par client, un seul contact principal par tiers, fonction, email sur le domaine du tiers et téléphone. Les noms proviennent de viviers fixes parcourus par un curseur : le jeu reste identique d'une installation à l'autre.
  - `product_variants` (`NetworkSeeder::productVariants()`) : 21 déclinaisons sur 8 produits (finitions, coloris, pointures, conditionnements), chacune avec son SKU, ses attributs JSON, son code-barres et ses prix dérivés du produit parent.
  - `serial_numbers` (`OperationsSeeder::createSerialNumbers()`) : unités tracées des 23 produits `requires_serial`, réparties sur tout le cycle de vie (en stock, réservées, expédiées, retournées, rebutées). Une unité en stock porte l'emplacement réel du produit, une unité expédiée porte son client et sa date ; l'expédition est toujours postérieure à la réception.
- L'écran des contacts affichait le numéro interne du tiers (« Fiche n° 3 ») : le nom de l'organisation est résolu par la requête (`COALESCE` sur les jointures fournisseur/client selon `owner_type`) et la recherche libre porte aussi sur ce nom.
- Vérification finale de l'installateur enrichie des trois nouveaux référentiels.

## Lot E : référentiels modifiables — LIVRÉ
- Les treize écrans de référentiels (dix du lot C + fournisseurs, clients, catégories, marques, unités servis par leurs vues propres) gagnent la création, la modification et la suppression :
  - Vue serveur enrichie (`app/views/references/list.php`) : modale de formulaire construite à partir de la description de colonnes de `routes.php` (`create`/`update`/`delete` déclarés par ressource), boutons d'action présents seulement si le rôle porte la permission.
  - Module `public/assets/js/ui/reference-crud.js` : saisie, envoi `POST`/`PUT`/`DELETE` sur `/api/catalog/{ressource}`, erreurs 422 replacées sous le champ, confirmation avant suppression, toasts de retour.
  - Le serveur revalide les permissions à chaque écriture : masquer un bouton n'est jamais un contrôle d'accès (refus 403 vérifié par le E2E).
- Correctif socle : `public/assets/js/core/api.js` réattrapait ses propres erreurs et les requalifiait toutes en `NETWORK_ERROR`, effaçant les détails de validation 422 — elles remontent désormais à l'écran.

## Lot 6 : fiche d'anomalie et cycle d'investigation — LIVRÉ
- `GET /anomalies/{id}` (`ai.anomaly_view`) remplace le texte provisoire : mesures de détection, contexte produit (SKU, nom, entrepôt, fournisseur), disponibilité par entrepôt issue de `v_stock_availability`, derniers mouvements, journal d'investigation et historique d'audit.
- Fil d'étapes **nouvelle → analysée → investigation → résolue / rejetée** ; seules les transitions autorisées depuis l'état courant sont proposées (`IntelligenceEngine::anomalyTransitions`).
- `POST /api/ai/anomalies/{id}/status` (`ai.anomaly_investigate`) exige un commentaire de 5 caractères minimum (422 sinon), refuse les sauts d'étapes (422) et la remodification d'une anomalie close (409).
- Chaque changement met à jour `anomaly_detections` (statut, notes, enquêteur, dates), écrit une entrée d'audit avec le commentaire et émet `ANOMALY_STATUS_CHANGED`.
- La liste `/anomalies` mène à la fiche par « Consulter » ; le formulaire n'est rendu qu'avec la permission et un rôle sans droit reçoit 403.
- E2E : 422 commentaire manquant, 422 transition `NEW → RESOLVED`, 403 magasinier et responsable stock, cycle complet CONFIRMED → INVESTIGATING → RESOLVED, 409 sur anomalie close, historique ≥ 3 entrées, fiche HTML 200 avec journal et historique.

## Lot 7 : comparaison de 2 à 4 scénarios — LIVRÉ
- `/ai/simulations` gagne une sélection par cases à cocher (2 minimum, 4 maximum) et un bouton « Comparer la sélection ».
- `GET /ai/simulations/compare?ids=…` (`ai.simulation_run`) valide le nombre, l'existence et le statut `COMPLETED` (422 hors bornes, 404 si moins de deux scénarios complets).
- La vue `simulations-compare.php` place les scénarios côte à côte : indicateurs avant / après, écart, produits les plus exposés et conseil du moteur. `GET /api/ai/simulations/compare` expose le même contrat.
- E2E : rendu 200 avec les quatre blocs, sélection trop courte refusée, comparaison interdite au rôle Ventes (403).

## Lot 8 : thème partagé — LIVRÉ
- `app/views/partials/theme.php` porte l'unique script d'application anticipée du thème ; il est inclus dans les 63 vues et les copies inline ont été supprimées.
- Le bouton `#theme-selector` de la barre supérieure bascule clair / sombre ; le choix est conservé et appliqué avant les feuilles de style.

## Lot 9 : scripts SQL de production et de démonstration — LIVRÉ
- `database/stockmind_ai_production.sql` : schéma, référentiels, rôles et permissions, **un seul compte** `admin` (prénom et nom « Administrateur », e-mail `a-renseigner@example.invalid` à remplacer, mot de passe provisoire hors documentation, `must_change_pwd = 1`), **aucune** marque, catégorie, produit, client, simulation ni autre donnée fictive.
- `database/stockmind_ai_demo.sql` régénéré depuis la base courante : 7 comptes, 66 produits, 12 marques, 19 catégories, 2 transferts, 3 simulations, 5 codes-barres, 184 prévisions.
- Preuve du 24/10/2026 sur **MySQL 8.4.7** (pas MariaDB) : deux bases vides créées, imports `EXIT=0`, smoke-test `12/12` sur chaque base importée. Sorties brutes dans `docs/TEST-RESULTS.md` § 14.

## Lot 10 : archive et intégration continue — LIVRÉ
- Fichiers parasites supprimés (`query`, `queryex`, `start`, `scratch/`, générateurs SQL de la racine) ; `FINAL_VERIFICATION.md` déplacé dans `docs/`.
- `php cli/package.php --check` refuse tout fichier racine hors liste blanche et tout dossier `scratch/` ou `tmp/`, dans l'archive comme dans l'espace de travail. Livrable unique : `dist/stockmind-ai.zip` (259 fichiers, 261 entrées, 1,2 Mo).
- CI : étape `php cli/screens.php` (63 écrans, 200 ADMIN, 401 anonyme, 47 refus 403) et étape archive (`php cli/package.php` puis `--check`).

# Validation
- `php cli/smoke-test.php`, `php cli/test-services.php` (36/36), `php cli/test-security.php` (37 vérifications), `php cli/test-perf.php` (12 vérifications), `php cli/openapi.php --check`, `vendor/bin/phpunit` (87 tests, 220 assertions) : tous OK
- `php cli/e2e.php` : 141 contrôles, dont le rendu des quatre tableaux de bord par rôle, de la matrice `/roles`, des quatre écrans du lot B, des dix référentiels du lot C et des trois référentiels du lot D, la recherche et l'état vide, ainsi que les refus RBAC (`/forecasts` magasinier, `/ai/simulations` ventes, `/contacts` magasinier, `/supplier-contracts` ventes, `/dashboard/purchases` ventes, `/dashboard/sales` achats, `/dashboard/analytics` magasinier, `/roles` ventes), le cycle d'anomalie (422 commentaire, 403, 409, historique) et la comparaison de scénarios (200, 422, 403)
- `php cli/screens.php` : 63/63 écrans en 200 pour ADMIN, 63/63 en 401 sans session, 47 refus 403 par rôle
- Réinstallation complète (`php cli/install.php --reset`) puis contrôle des volumes : 67 contacts, 21 variantes, 239 numéros de série ; aucune unité en stock sans emplacement, aucun numéro expédié sans client ni date
- Rendu vérifié dans le navigateur : scénario de simulation exécuté, score recalculé, recherche et pagination des référentiels
- Le parcours ventes du E2E dépend du stock de démonstration : après plusieurs exécutions, `ELEC-NET-004` tombe sous la quantité demandée et le prélèvement échoue. Remise à zéro : `php cli/install.php --reset`

## Artefacts SQL tranchés — DÉCIDÉ
- Décision : **suppression** des générateurs de la racine (`gen_demo_sql.php`, `gen_demo_clean.php`, `gen_prod_sql.php`, `tmp_gen_prod.php`, `gen_sql.php`). Ils n'étaient référencés nulle part et dérivaient de requêtes ad hoc. Le schéma de vérité reste `database/schema.sql` ; le jeu de démonstration est produit par `cli/install.php --reset --seed` (seeders PHP).

## Lot 3 : prédiction rupture/surstock, retours clients, WMS détaillé — LIVRÉ
- (a) `/risks` (`analytics.view`) : écran conforme dès le départ (4 niveaux de risque, facteurs explicatifs, filtres), aucun changement nécessaire.
- (b) Retours clients : `GET /returns` (`returns.view`) + vue `app/views/returns/index.php` — liste filtrable (statut, motif, recherche libre conservée en pagination), indicateurs par état et valeur déclarée, modale de détail alimentée par `GET /api/sales/returns/{id}` (en-tête + lignes).
  - Transitions exposées selon le rôle et l'état : réception (`returns.inspect`) et traitement ligne à ligne (`returns.process`, décisions `resolution` + `qty_accepted` par ligne) via `public/assets/js/ui/returns.js`.
  - Côté serveur, seuls les états conformes au circuit ouvrent l'action : réception depuis REQUESTED/APPROVED/IN_TRANSIT, traitement depuis RECEIVED/INSPECTED (conflit 409 sinon).
- (c) WMS détaillé : `/tasks` (`wms.view`) gagne une vue dédiée `app/views/operations/tasks.php` — chaque tâche est un bloc (référence, type, entrepôt, priorité, source, assignation, échéance, avancement) avec sa table de lignes (produit + SKU + lot, emplacements de/vers, quantités prévue / faite / manquant, état).
  - Actions d'exécution (`public/assets/js/ui/wms-tasks.js`) : s'assigner (`wms.assign`), démarrer, valider une ligne (mouvement de stock réel), terminer (`wms.pick`). Les lignes sont chargées en une seule requête pour la page courante (pas de N+1).
  - La vue `operations/list.php` reste en service pour `/movements`.

## Lot 4 : scripts SQL livrables — LIVRÉ
- `php cli/export-sql.php` produit `database/stockmind_ai_demo.sql` (7,4 Mo) et `database/stockmind_ai_production.sql` (161 Ko) depuis la base courante ; `--check` valide leur présence.
- Le script de démo purge les artefacts de test, ne garde qu'une génération de prévisions/recommandations et injecte des exemples dans `transfers`, `simulations` et `product_barcodes` pour qu'aucun écran ne s'ouvre vide ; le script de production ne contient que schéma, référentiels, rôles et un seul administrateur.
- Restauration vérifiée en base vierge (`mysql sm_demo_check < database/stockmind_ai_demo.sql`) ; preuve enregistrée dans `docs/TEST-RESULTS.md`.

## Lot 5 : tableaux de bord par rôle, matrice des permissions, socle d'installation — LIVRÉ
- Quatre écrans remplacent des placeholders vides : `/dashboard/stock`, `/dashboard/purchases`, `/dashboard/sales`, `/dashboard/analytics`.
  - Vue unique `app/views/dashboard/role.php` : alertes graves d'abord, cinq KPI du périmètre, deux tableaux d'analyse, raccourcis métier ; chaque page porte le jeton CSRF et la navigation partagée.
  - Données réelles via `DashboardController` (services existants) ; aucune écriture, aucun calcul dupliqué.
  - Permissions existantes réutilisées (`stock.view`, `purchases.view`, `sales.view`, `analytics.view`) et vérifiées par le routeur : 403 pour un autre périmètre.
- `/roles` : la page était cassée (HTML autonome, `admin.css` et `admin-matrix.js` inexistants, données ignorées, aucun moyen d'enregistrer). Reconstruction avec la mise en page partagée : 129 permissions × 7 rôles, en-tête et première colonne collants, filtre libre, compteur par colonne, enregistrement par rôle (`PUT /api/admin/roles/{id}/permissions`) et rôle ADMIN immuable (409 côté API).
- Scaffolding supprimé : routes `/anomalies` et `/simulations` dupliquées (la première masquait l'écran `/anomalies` réel et pointait vers des vues absentes), `AnomalyController`, `SimulationController`, vues `dashboard/{stock,purchases,sales,analytics}.php`, `cli/add_permissions.php`, `cli/add_missing_permissions.php` (permissions inventées, jamais utilisées par une route).
- Socle corrigé :
  - `cli/install.php` ne pouvait pas créer la base sur un serveur vierge (connexion avec `dbname` avant le `CREATE DATABASE`) et utilisait une collation absente de MariaDB.
  - `cli/package.php` n'excluait `vendor/`, `dist/` et les journaux que sous Unix : les chemins Windows (`\`) ne matchaient pas les motifs (`/`). Chemins normalisés, `--out=` et `--check` ajoutés.
  - `cli/prepare_production.php` ciblait des colonnes inexistantes (`is_fake`, `users.password`, `users.role`) : réécrit pour le schéma réel, simulation par défaut, `--force` requis, rôle ADMIN unique, comptes de démonstration désactivés, audit.

# Reste à faire
- Rapports PDF par rôle (les exports CSV/Excel existent déjà sur les listes) et revue visuelle sur poste réel. La phase 4 est terminée : les écrans, le cycle d'anomalie, la comparaison de scénarios et le thème partagé sont livrés.

[STATE.md](C:\wamp64\www\StockMind-AI\docs\STATE.md)
[dist/stockmind-ai.zip](C:\wamp64\www\StockMind-AI\dist\stockmind-ai.zip)
