# 3. Rôles et permissions

## 3.1 Principes

- Une permission suit la convention `module.action` : `products.view`,
  `stock.adjust`, `wms.pick`.
- Une route déclare **une** permission. Le routeur la vérifie avant d'atteindre
  le contrôleur. Un refus renvoie 403, un défaut de session 401.
- Un rôle cumule des permissions via `role_permissions`.
- ADMIN reçoit `*` et détient donc les 129 permissions. Ses permissions ne
  peuvent pas être modifiées (409).
- Un utilisateur peut porter plusieurs rôles.
- Masquer un bouton n'est pas une protection : le serveur revérifie toujours.
- Le joker `module.*` est supporté pour les permissions déclarées en base.

## 3.2 Rôles

| Code | Nom | Niveau | Permissions | Usage |
| --- | --- | --- | --- | --- |
| `ADMIN` | Administrateur | 100 | 129 | Administration complète |
| `DIRECTION` | Direction | 90 | 31 | KPI, risques, validations |
| `STOCK_MANAGER` | Responsable stock | 70 | 50 | Stock, inventaires, WMS |
| `PURCHASING` | Responsable achats | 70 | 36 | Achats, réceptions, scores |
| `SALES` | Responsable commercial | 70 | 33 | Commandes, livraisons, retours |
| `ANALYST` | Analyste | 60 | 37 | Analyse, prévisions, audit |
| `WAREHOUSE_OPERATOR` | Magasinier | 40 | 23 | Opérations physiques |

Les comptes de démonstration sont décrits dans `README.md` (admin, direction,
stock, magasinier, achats, commercial, analyste).

## 3.3 Modules de permissions

26 modules, 129 permissions.

| Module | Permissions | Actions |
| --- | --- | --- |
| `ai` | 12 | anomaly_investigate, anomaly_view, configure, copilot, decision_approve, decision_reject, decision_view, forecast_run, forecast_view, recommendation_manage, recommendation_view, simulation_run |
| `alerts` | 6 | acknowledge, configure, dismiss, resolve, scan, view |
| `analytics` | 3 | export, run, view |
| `audit` | 2 | export, view |
| `brands` | 4 | create, delete, update, view |
| `categories` | 4 | create, delete, update, view |
| `customers` | 5 | create, delete, export, update, view |
| `dashboard` | 2 | customize, view |
| `documents` | 4 | create, delete, update, view |
| `events` | 2 | replay, view |
| `inventory` | 5 | cancel, count, create, validate, view |
| `locations` | 5 | bulk, create, delete, update, view |
| `movements` | 2 | export, view |
| `products` | 6 | create, delete, export, import, update, view |
| `purchases` | 8 | approve, cancel, control, create, export, receive, update, view |
| `reports` | 3 | export, generate, view |
| `returns` | 5 | cancel, create, inspect, process, view |
| `roles` | 4 | create, delete, update, view |
| `sales` | 9 | cancel, create, deliver, export, pick, reserve, ship, update, view |
| `settings` | 2 | update, view |
| `stock` | 8 | adjust, block, export, release, reserve, transfer, unblock, view |
| `suppliers` | 6 | create, delete, export, score, update, view |
| `units` | 4 | create, delete, update, view |
| `users` | 6 | create, delete, manage_roles, reset_password, update, view |
| `warehouses` | 4 | create, delete, update, view |
| `wms` | 8 | assign, crossdock, pack, pick, putaway, replenish, ship, view |

La matrice complète et éditable est visible sur `/roles` (permission
`roles.view`), groupée par module, avec un compteur par rôle.

## 3.4 Matrice de synthèse par module

Légende : **—** aucun accès · **L** lecture · **É** lecture et écriture ·
**A** administration complète.

| Module | ADMIN | DIRECTION | STOCK_MANAGER | PURCHASING | SALES | ANALYST | WAREHOUSE_OPERATOR |
| --- | --- | --- | --- | --- | --- | --- | --- |
| ai | A | L + décisions | L + recommandations | L + prévisions | L | L + investigation | — |
| alerts | A | L | É | L + acquittement | L | L | L |
| analytics | A | É | É | L | L | É | — |
| audit | A | L | — | — | — | É | — |
| brands | A | — | L | L | — | L | — |
| categories | A | — | L | L | — | L | — |
| customers | A | L | — | — | É | L | — |
| dashboard | A | L | L | L | L | L + personnalisation | L |
| documents | A | L | L | L | L | É | L |
| events | A | L | — | — | — | L | — |
| inventory | A | L | É | — | — | L | L + comptage |
| locations | A | — | É | L | L | L | L |
| movements | A | L | L + export | L | L | L + export | L |
| products | A | L | L + modification | É | L | L | L |
| purchases | A | L + approbation | L | É | — | L | L + réception |
| reports | A | É | É | É | É | É | — |
| returns | A | L | L | — | É | L | L + inspection |
| roles | A | — | — | — | — | — | — |
| sales | A | L | L | — | É | L | L + prélèvement |
| settings | A | — | — | — | — | — | — |
| stock | A | L | É | L | L + réservation | L | L |
| suppliers | A | L | L | É | — | L | L |
| units | A | — | L | L | — | L | — |
| users | A | — | — | — | — | — | — |
| warehouses | A | L | L | L | L | L | L |
| wms | A | L | É | — | — | L | É |

## 3.5 Règles de contrôle d'accès

1. **Défaut refusé :** une route sans permission déclarée est publique
   uniquement si elle est explicitement marquée publique (connexion, santé).
2. **Vérification avant le contrôleur :** le routeur applique la permission,
   puis appelle le contrôleur. Le contrôleur ne refait pas le contrôle.
3. **Contrôle côté écriture :** les boutons d'action sont masqués sans
   permission, mais l'API vérifie à nouveau.
4. **ADMIN immuable :** `PUT /api/admin/roles/{id}/permissions` refuse de
   modifier le rôle ADMIN (409).
5. **Journalisation :** un refus est journalisé (`Audit::denied`) avec la
   permission et la route.
6. **Sessions :** cookie `HttpOnly`, `SameSite=Lax`, session révocable.
7. **CSRF :** toute mutation exige un jeton `X-CSRF-Token` ou l'en-tête
   `X-Requested-With`, plus un contrôle d'origine.
8. **Verrouillage :** après plusieurs échecs de connexion, le compte est
   verrouillé temporairement.

## 3.6 Cas de test de référence

| Cas | Attendu |
| --- | --- |
| Anonyme sur `/dashboard` | 401 |
| Magasinier sur `/users` | 403 |
| Commercial sur `/purchases` | 403 |
| Analyste sur `POST /api/stock/adjust` | 403 |
| Commercial sur `PUT /api/catalog/products/1` | 403 |
| ADMIN sur `/roles` | 200 |
| Modification des permissions ADMIN | 409 |
| Magasinier qui s'auto-assigne une tâche | 403 |

Ces cas sont couverts par `cli/e2e.php`, `cli/test-security.php` et
`cli/screens.php`.
