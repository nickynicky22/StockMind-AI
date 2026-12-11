# Vérification finale — StockMind AI

**Date :** 24 octobre 2026
**Environnement :** PHP 8.3.28 · **MySQL 8.4.7** (port 3310) pour la campagne
finale ; MariaDB 11.4.9 (port 3307) pour la campagne antérieure · serveur PHP
intégré `http://127.0.0.1:8081` (`cli/dev-server.php`)
**Base :** `sm_final_demo` importée depuis `database/stockmind_ai_demo.sql` —
63 tables, 3 vues, 7 rôles, 129 permissions, 7 utilisateurs, 66 produits

Légende : ✅ page rendue (HTTP 200, HTML) · ⛔ accès refusé (403) · ↩️ redirection (302) · 🔑 non authentifié (401)

## 1. Tableaux de bord par rôle

| Écran | Route | Permission | ADMIN | Rôle métier | Refus vérifié |
|---|---|---|---|---|---|
| Tableau de bord global | `/dashboard` | `dashboard.view` | ✅ | ✅ les 7 rôles | 🔑 visiteur (401) |
| Pilotage stocks | `/dashboard/stock` | `stock.view` | ✅ | ✅ Responsable stock, Magasinier | 🔑 visiteur (401) |
| Pilotage achats | `/dashboard/purchases` | `purchases.view` | ✅ | ✅ Achats, Direction | ⛔ Commercial (403) |
| Pilotage ventes | `/dashboard/sales` | `sales.view` | ✅ | ✅ Commercial, Direction | ⛔ Achats (403) |
| Pilotage analytique | `/dashboard/analytics` | `analytics.view` | ✅ | ✅ Direction, Analyste | ⛔ Magasinier (403) |

Contenu contrôlé : alertes prioritaires, 5 KPI, 2 tableaux d'analyse, liens métier,
jeton CSRF, navigation filtrée par permissions. Les quatre écrans partagent
`app/views/dashboard/role.php` et les services existants.

## 2. Administration

| Écran | Route | Permission | ADMIN | Refus vérifié |
|---|---|---|---|---|
| Matrice rôles / permissions | `/roles` | `roles.view` | ✅ | ⛔ Commercial (403) |
| API matrice | `GET /api/admin/roles/matrix` | `roles.view` | ✅ | ⛔ Commercial (403) |
| Écriture des permissions | `PUT /api/admin/roles/{id}/permissions` | `users.manage_roles` | ✅ 200 | ⛔ ADMIN immuable (409) |
| Utilisateurs | `/users` | `users.view` | ✅ | ⛔ rôles non administrateurs |
| Journal d'audit | `/audit` | `audit.view` | ✅ | ⛔ rôles non administrateurs |
| Sécurité | `/security` | `audit.view` | ✅ | ⛔ rôles non administrateurs |
| Santé applicative | `/health` | `settings.view` | ✅ | ⛔ rôles non administrateurs |
| Événements | `/events` | `events.view` | ✅ | ⛔ rôles non administrateurs |
| Paramètres | `/settings` | `dashboard.view` | ✅ | — |

La matrice affiche 129 permissions × 7 rôles, avec filtre, compteur par colonne et
enregistrement par rôle ; le rôle ADMIN reste immuable côté API.

## 3. Écrans métier

| Écran | Route | Permission | ADMIN | Rôle métier | Refus vérifié |
|---|---|---|---|---|---|
| Alertes | `/alerts` | `alerts.view` | ✅ | ✅ Responsable stock | — |
| Produits | `/products` | `products.view` | ✅ | ✅ Achats, Commercial, Stock | — |
| Stock | `/stock` | `stock.view` | ✅ | ✅ Responsable stock | — |
| Mouvements | `/movements` | `movements.view` | ✅ | ✅ Responsable stock | — |
| Tâches WMS | `/tasks` | `wms.view` | ✅ | ✅ Magasinier | ⛔ Achats (403) |
| Retours clients | `/returns` | `returns.view` | ✅ | ✅ Commercial, Magasinier (lecture) | ⛔ Achats (403) |
| Achats | `/purchases` | `purchases.view` | ✅ | ✅ Achats | ⛔ Commercial (403) |
| Ventes | `/sales` | `sales.view` | ✅ | ✅ Commercial | — |
| Livraisons | `/deliveries` | `sales.view` | ✅ | ✅ Commercial | — |
| Inventaires | `/inventories` | `inventory.view` | ✅ | ✅ Responsable stock | — |
| Entrepôts | `/warehouses` | `warehouses.view` | ✅ | ✅ Responsable stock | — |
| Analytique | `/analytics` | `analytics.view` | ✅ | ✅ Direction, Analyste | — |
| Risques de rupture | `/risks` | `analytics.view` | ✅ | ✅ Direction, Analyste | — |
| Prévisions | `/forecasts` | `ai.forecast_view` | ✅ | ✅ Analyste, Achats | ⛔ Magasinier (403) |
| Simulation what-if | `/ai/simulations` | `ai.simulation_run` | ✅ | ✅ Analyste | ⛔ Commercial (403) |
| Comparaison de scénarios | `/ai/simulations/compare?ids=…` | `ai.simulation_run` | ✅ | ✅ Analyste (2 à 4 scénarios) | ⛔ Commercial (403) ; sélection d'un seul scénario → 422 |
| Score fournisseurs | `/suppliers/scorecards` | `purchases.view` | ✅ | ✅ Achats | — |
| Fiche score fournisseur | `/suppliers/{id}/score` | `suppliers.view` | ✅ | ✅ Achats | — |
| Anomalies | `/anomalies` | `ai.anomaly_view` | ✅ | ✅ Analyste | ⛔ Magasinier, Commercial (403) |
| Fiche d'anomalie | `/anomalies/{id}` | `ai.anomaly_view` | ✅ | ✅ Analyste, ADMIN (cycle complet) | ⛔ Magasinier (403) ; commentaire absent 422 ; anomalie close 409 ; historique ≥ 3 entrées |
| Recommandations IA | `/ai/recommendations` | `ai.recommendation_view` | ✅ | ✅ Achats, Responsable stock | — |
| Décisions IA | `/ai/decisions` | `ai.decision_view` | ✅ | ✅ Direction, Analyste | ⛔ Magasinier (403) |
| Copilote IA | `/ai/copilot` | `ai.copilot` | ✅ | ✅ — | — |
| Documentation | `/documents` | `documents.view` | ✅ | ✅ Analyste | — |
| Calendrier | `/calendar` | `events.view` | ✅ | ✅ Magasinier | — |

Les **63 routes HTML** listées ci-dessus et ci-après répondent 200 pour ADMIN
et 401 sans session (balayage anonyme complet : 63/63 et 63/63). Les 47 refus
403 par rôle ont été vérifiés par requête HTTP avec le cookie du rôle concerné
(`php cli/screens.php`).

## 4. Référentiels

Rendus pour ADMIN et modifiables selon la permission
(`reference-crud.js` + `/api/catalog/{ressource}`) :

`/products`, `/categories`, `/brands`, `/units`, `/suppliers`, `/customers`,
`/product-variants`, `/unit-conversions`, `/lots`, `/serial-numbers`, `/contacts`,
`/supplier-contracts`, `/sites`, `/zones`, `/racks`, `/locations`.

Refus vérifiés : `/contacts` et `/supplier-contracts` ⛔ Magasinier/Commercial ;
écriture de référentiel ⛔ rôle en lecture seule (403, masquage côté écran **et**
contrôle serveur).

## 5. Exports et imports

| Fonction | Route | Permission | Vérifié le 22/10/2026 |
|---|---|---|---|
| Export CSV / Excel | `GET /api/export/{resource}?format=csv\|excel` | permission de la ressource (`ExportService::PERMISSION_MAP`) | ✅ listes équipées (produits, stock, mouvements, achats, ventes, livraisons, retours, tâches, entrepôts, inventaires, alertes, audit, clients, fournisseurs) |
| Import produits — prévisualisation | `POST /api/products/import/preview` | `products.create` | ✅ CSV `sku;name` → 200, 1 ligne valide, jeton retourné ; ⛔ Commercial (403) |
| Import produits — confirmation | `POST /api/products/import/confirm` | `products.create` | ✅ route active ; jeton absent/expiré → 422 `IMPORT_FAILED` |

## 6. Socle, scripts et livrable

| Contrôle | Commande | Résultat |
|---|---|---|
| Installation sur base absente | `DROP DATABASE` puis `php cli/install.php --reset` | ✅ base créée (52 ms), schéma 63 tables (743 ms), seeders exécutés |
| Préparation production (simulation) | `php cli/prepare_production.php` | ✅ plan affiché, aucune écriture |
| Préparation production (application) | `php cli/prepare_production.php --force` | ✅ admin réinitialisé, 6 comptes démo désactivés ; API 409 `PASSWORD_CHANGE_REQUIRED`, écran ↩️ `/settings/password` |
| Restauration démo | `php cli/install.php --reset` | ✅ 7 comptes de démonstration rétablis |
| Archive livrable | `php cli/package.php` | ✅ 259 fichiers, 1,2 Mo → `dist/stockmind-ai.zip` |
| Contrôle de l'archive | `php cli/package.php --check` | ✅ 261 entrées, 0 entrée interdite, 0 fichier racine parasite, 0 dossier scratch/tmp, 0 fichier obligatoire absent |
| Import MySQL 8 des scripts SQL | `mysql sm_final_demo < …` et `mysql sm_final_prod < …` | ✅ deux bases vides, `EXIT=0`, smoke-test 12/12 sur chaque base |

L'archive exclut `.env`, `vendor/`, `dist/`, `.git/`, `.phpunit.cache/`,
`node_modules/` et le contenu de `storage/logs|backups|tmp|cache` ; elle conserve
`storage/logs/` et `storage/backups/` vides pour que l'application puisse écrire
dès la première exécution.

## 7. Suites automatisées (22/10/2026)

```
smoke-test            ✔ 12/12
test-services         ✔ 36/36
test-security         ✔ 37 vérifications
test-perf             ✔ 12 vérifications
openapi --check       ✔ 160 chemins, 230 opérations, spécification cohérente
phpunit               ✔ 87 tests, 220 assertions
e2e                   ✔ 136/136
screens               ✔ 63/63 ADMIN 200 · 63/63 anonyme 401 · 47 refus 403
package --check       ✔ 0 entrée interdite, 0 fichier obligatoire absent
```

## 8. Points restants

- Rapports **PDF** par rôle (les exports CSV/Excel sont livrés).
- Thème sombre : livré. Le bouton de la barre supérieure bascule clair/sombre et
  `partials/theme.php` est inclus par toutes les vues ; aucune copie inline ne
  subsiste.
- Campagne MySQL 8 (import des scripts, smoke-test, suites complètes) : sorties
  brutes dans `docs/TEST-RESULTS.md` § 14 ; tableau final des écrans dans
  `docs/STATE.md`.
- Les valeurs affichées dépendent du jeu de démonstration ; elles évoluent à
  chaque exécution des tests de bout en bout.
