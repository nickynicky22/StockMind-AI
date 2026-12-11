# État du frontend — StockMind AI

**Date :** 24 octobre 2026
**Environnement de contrôle :** PHP 8.3.28 · MySQL 8.4.7 (port 3310, base
`sm_final_demo` importée depuis `database/stockmind_ai_demo.sql`) · serveur PHP
intégré `http://127.0.0.1:8081`.

## Tableau final des écrans

Méthode : `php cli/screens.php http://127.0.0.1:8081 --table`. Pour chaque route
GET non API déclarée dans `app/routes.php`, le script vérifie qu'un visiteur sans
session reçoit **401**, que le rôle ADMIN reçoit **200** avec un document HTML
complet, et qu'un rôle ne détenant pas la permission déclarée reçoit **403**.
Les routes paramétrées sont résolues avec un identifiant réel du jeu de
démonstration.

| Écran | Route | Permission | Rôles testés | Vérifié |
|---|---|---|---|---|
| Tableau de bord | `/dashboard` | `dashboard.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Alertes | `/alerts` | `alerts.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Alertes | `/alerts/1` | `alerts.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Stocks — pilotage opérationnel | `/dashboard/stock` | `stock.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Achats — approvisionnement | `/dashboard/purchases` | `purchases.view` | ADMIN (200), anonyme (401), SALES (403) | oui |
| Ventes — activité commerciale | `/dashboard/sales` | `sales.view` | ADMIN (200), anonyme (401), PURCHASING (403) | oui |
| Analytique — intelligence supply chain | `/dashboard/analytics` | `analytics.view` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Produits | `/products` | `products.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Nouveau produit | `/products/form` | `products.create` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Fournisseurs | `/suppliers` | `suppliers.view` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Score fournisseurs | `/suppliers/scorecards` | `purchases.view` | ADMIN (200), anonyme (401), SALES (403) | oui |
| SafeGuard Protection — Score | `/suppliers/5/score` | `suppliers.view` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Clients | `/customers` | `customers.view` | ADMIN (200), anonyme (401), STOCK_MANAGER (403) | oui |
| Catégories | `/categories` | `categories.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Marques | `/brands` | `brands.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Unités | `/units` | `units.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Nouveau produit | `/items/add` | `products.create` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Modifier le produit | `/products/40` | `products.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Stock | `/stock` | `stock.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Opérations | `/movements` | `movements.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Tâches WMS | `/tasks` | `wms.view` | ADMIN (200), anonyme (401), PURCHASING (403) | oui |
| Inventaires | `/inventories` | `inventory.view` | ADMIN (200), anonyme (401), PURCHASING (403) | oui |
| Entrepôts | `/warehouses` | `warehouses.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Lots | `/lots` | `stock.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Numéros de série | `/serial-numbers` | `stock.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Sites | `/sites` | `warehouses.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Zones | `/zones` | `locations.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Racks | `/racks` | `locations.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Emplacements | `/locations` | `locations.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Variantes produits | `/product-variants` | `products.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Conversions d'unités | `/unit-conversions` | `units.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Contacts | `/contacts` | `customers.view` | ADMIN (200), anonyme (401), STOCK_MANAGER (403) | oui |
| Contrats fournisseurs | `/supplier-contracts` | `suppliers.view` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Achats | `/purchases` | `purchases.view` | ADMIN (200), anonyme (401), SALES (403) | oui |
| Ventes | `/sales` | `sales.view` | ADMIN (200), anonyme (401), PURCHASING (403) | oui |
| Livraisons | `/deliveries` | `sales.view` | ADMIN (200), anonyme (401), PURCHASING (403) | oui |
| Retours clients | `/returns` | `returns.view` | ADMIN (200), anonyme (401), PURCHASING (403) | oui |
| Analytique | `/analytics` | `analytics.view` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Prédiction de rupture et de surstock | `/risks` | `analytics.view` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Recommandations IA | `/ai/recommendations` | `ai.recommendation_view` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Copilote IA | `/ai/copilot` | `ai.copilot` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Décisions IA | `/ai/decisions` | `ai.decision_view` | ADMIN (200), anonyme (401), STOCK_MANAGER (403) | oui |
| Prévisions de demande | `/forecasts` | `ai.forecast_view` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Simulation what-if | `/ai/simulations` | `ai.simulation_run` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Comparaison de scénarios | `/ai/simulations/compare?ids=3,1` | `ai.simulation_run` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Anomalies | `/anomalies` | `ai.anomaly_view` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Anomalie AN-2026-00010 | `/anomalies/10` | `ai.anomaly_view` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Documentation | `/documents` | `documents.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Rapport Stratégique IA | `/reports/ai` | `analytics.view` | ADMIN (200), anonyme (401), WAREHOUSE_OPERATOR (403) | oui |
| Utilisateurs | `/users` | `users.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Rôles & permissions | `/roles` | `roles.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Rôles & permissions | `/admin/roles` | `roles.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Journal d'audit | `/audit` | `audit.view` | ADMIN (200), anonyme (401), STOCK_MANAGER (403) | oui |
| Journal d'audit | `/admin/audit` | `audit.view` | ADMIN (200), anonyme (401), STOCK_MANAGER (403) | oui |
| Indicateurs de sécurité | `/security` | `audit.view` | ADMIN (200), anonyme (401), STOCK_MANAGER (403) | oui |
| Indicateurs de sécurité | `/admin/security` | `audit.view` | ADMIN (200), anonyme (401), STOCK_MANAGER (403) | oui |
| Santé applicative | `/health` | `settings.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Santé applicative | `/admin/health` | `settings.view` | ADMIN (200), anonyme (401), DIRECTION (403) | oui |
| Journal des événements | `/events` | `events.view` | ADMIN (200), anonyme (401), STOCK_MANAGER (403) | oui |
| Journal des événements | `/admin/events` | `events.view` | ADMIN (200), anonyme (401), STOCK_MANAGER (403) | oui |
| Paramètres | `/settings` | `dashboard.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Paramètres | `/settings/password` | `dashboard.view` | ADMIN (200), anonyme (401), aucun refus attendu (permission détenue par les 7 rôles) | oui |
| Calendrier | `/calendar` | `events.view` | ADMIN (200), anonyme (401), STOCK_MANAGER (403) | oui |

## Synthèse

- **63 pages HTML** balayées : 63/63 en 200 pour ADMIN, 63/63 en 401 sans
  session, 47 refus 403 par rôle. Les 16 pages restantes correspondent à des
  permissions détenues par les sept rôles : aucun refus n'est attendu.
- Les alias d'administration (`/admin/roles`, `/admin/audit`, `/admin/security`,
  `/admin/health`, `/admin/events`) et les formulaires (`/products/form`,
  `/items/add`, `/settings/password`) sont inclus dans le balayage.
- **Anomalies** : `/anomalies/{id}` affiche le contexte produit, la disponibilité
  par entrepôt, les derniers mouvements, le journal d'investigation et
  l'historique d'audit. Le cycle nouvelle → analysée → investigation → résolue
  ou rejetée exige un commentaire et passe par
  `POST /api/ai/anomalies/{id}/status` (`ai.anomaly_investigate`).
- **Simulations** : `/ai/simulations/compare?ids=…` compare 2 à 4 scénarios
  enregistrés sélectionnés par cases à cocher (indicateurs avant/après, écart,
  produits les plus exposés, conseil du moteur).
- **Thème** : `app/views/partials/theme.php` est inclus par toutes les vues ;
  aucune copie inline du script ne subsiste.
- **Suites** : smoke 12/12, services 36/36, e2e 141/141, sécurité 37, perf 12,
  PHPUnit 87 tests / 220 assertions, OpenAPI cohérente, archive 259 fichiers
  (261 entrées) et `package.php --check` sans écart.

## Limites connues

- Les rapports **PDF** par rôle restent à produire (les exports CSV/Excel sont
  livrés).
- La revue visuelle (polices Windows, sélecteur de date natif, lecteur d'écran)
  reste à faire sur un poste réel ; le rendu et les accès sont vérifiés par les
  suites HTTP.
- Les valeurs affichées dépendent du jeu de démonstration et évoluent avec les
  exécutions de bout en bout.
