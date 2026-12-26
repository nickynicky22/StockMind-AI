# 12. Documentation API

## 12.1 Principes

- **Base :** `/api`.
- **Format :** JSON, UTF-8.
- **Authentification :** cookie de session `HttpOnly` + `SameSite=Lax`.
- **CSRF :** jeton `X-CSRF-Token` ou en-tête `X-Requested-With` sur toute
  mutation, plus contrôle d'origine.
- **Autorisation :** une permission par route, vérifiée par le routeur.
- **Pagination :** `?page=1&per_page=50`, plafonnée à 200.
- **Filtres :** `?status=`, `?warehouse_id=`, `?date_from=`, `?search=`.
- **Version :** pas de préfixe de version à ce jour.

## 12.2 Volumétrie

| Élément | Valeur |
| --- | --- |
| Routes déclarées | 303 |
| Routes `/api` | 234 |
| GET | 182 |
| POST | 79 |
| PUT | 22 |
| DELETE | 20 |

Le catalogue complet est exposé par `GET /api/docs`, construit depuis le
routeur. Une description OpenAPI est disponible dans `documentation/openapi.json`,
régénérable avec :

```bash
php cli/openapi.php --out=documentation/openapi.json --check
```

## 12.3 Format des réponses

```jsonc
// Succès
{ "success": true, "data": { }, "message": "…" }

// Succès paginé
{ "success": true, "data": [ ], "meta": { "page": 1, "per_page": 50, "total": 123 } }

// Erreur
{ "success": false, "error": { "code": "VALIDATION_ERROR", "message": "…", "details": { } } }
```

## 12.4 Codes HTTP

| Code | Code d'erreur | Signification |
| --- | --- | --- |
| 400 | `BAD_REQUEST` | Requête mal formée |
| 401 | `UNAUTHENTICATED` | Session absente ou expirée |
| 403 | `FORBIDDEN` | Permission manquante |
| 404 | `NOT_FOUND` | Ressource inexistante |
| 409 | `BUSINESS_RULE_VIOLATION` | État incompatible |
| 409 | `PASSWORD_CHANGE_REQUIRED` | Mot de passe provisoire à changer |
| 419 | `CSRF_INVALID` | Jeton ou origine invalide |
| 422 | `VALIDATION_ERROR` | Données invalides |
| 500 | `SERVER_ERROR` | Défaillance réelle, journalisée |

## 12.5 Authentification

| Méthode | Route | Permission | Rôle |
| --- | --- | --- | --- |
| POST | `/api/auth/login` | publique | Connexion |
| POST | `/api/auth/logout` | session | Déconnexion |
| GET | `/api/auth/me` | session | Profil et permissions |
| POST | `/api/auth/password` | session | Changement de mot de passe |
| GET | `/api/auth/sessions` | session | Sessions actives |
| GET | `/api/auth/notifications` | session | Notifications |
| POST | `/api/auth/notifications/read` | session | Marquer comme lues |

## 12.6 Stock

| Méthode | Route | Permission |
| --- | --- | --- |
| GET | `/api/stock/items` | `stock.view` |
| GET | `/api/stock/availability/{productId}` | `stock.view` |
| POST | `/api/stock/adjust` | `stock.adjust` |
| POST | `/api/stock/transfer` | `stock.transfer` |
| POST | `/api/stock/reserve` | `stock.reserve` |
| POST | `/api/stock/release` | `stock.release` |
| POST | `/api/stock/block` | `stock.block` |
| POST | `/api/stock/unblock` | `stock.unblock` |
| GET | `/api/stock/movements` | `movements.view` |

## 12.7 Entrepôt

| Méthode | Route | Permission |
| --- | --- | --- |
| GET | `/api/wms/tasks` | `wms.view` |
| POST | `/api/wms/tasks/{id}/assign` | `wms.assign` |
| POST | `/api/wms/tasks/{id}/start` | `wms.pick` |
| POST | `/api/wms/lines/{lineId}/complete` | `wms.pick` |
| POST | `/api/wms/tasks/{id}/complete` | `wms.pick` |
| GET | `/api/wms/replenishment` | `wms.replenish` |
| GET | `/api/wms/crossdock` | `wms.crossdock` |

## 12.8 Achats

| Méthode | Route | Permission |
| --- | --- | --- |
| GET | `/api/purchasing/requests` | `purchases.view` |
| POST | `/api/purchasing/requests` | `purchases.create` |
| POST | `/api/purchasing/requests/{id}/decide` | `purchases.approve` |
| GET | `/api/purchasing/orders` | `purchases.view` |
| POST | `/api/purchasing/orders` | `purchases.create` |
| POST | `/api/purchasing/orders/{id}/receive` | `purchases.receive` |
| POST | `/api/purchasing/suppliers/{id}/score` | `suppliers.score` |

## 12.9 Ventes

| Méthode | Route | Permission |
| --- | --- | --- |
| GET | `/api/sales/orders` | `sales.view` |
| POST | `/api/sales/orders` | `sales.create` |
| POST | `/api/sales/orders/{id}/reserve` | `sales.reserve` |
| POST | `/api/sales/orders/{id}/ship` | `sales.ship` |
| POST | `/api/sales/deliveries/{id}/confirm` | `sales.deliver` |
| GET | `/api/sales/returns` | `returns.view` |
| POST | `/api/sales/returns` | `returns.create` |
| POST | `/api/sales/returns/{id}/receive` | `returns.inspect` |
| POST | `/api/sales/returns/{id}/process` | `returns.process` |

## 12.10 Inventaires

| Méthode | Route | Permission |
| --- | --- | --- |
| GET | `/api/inventories` | `inventory.view` |
| POST | `/api/inventories` | `inventory.create` |
| POST | `/api/inventories/{id}/count` | `inventory.count` |
| POST | `/api/inventories/{id}/validate` | `inventory.validate` |
| POST | `/api/inventories/{id}/cancel` | `inventory.cancel` |

## 12.11 Analytique et IA

| Méthode | Route | Permission |
| --- | --- | --- |
| GET | `/api/dashboard` | `dashboard.view` |
| GET | `/api/analytics/kpis` | `analytics.view` |
| GET | `/api/analytics/trends` | `analytics.view` |
| GET | `/api/analytics/risks` | `analytics.view` |
| POST | `/api/analytics/abc-xyz` | `analytics.run` |
| POST | `/api/ai/copilot/ask` | `ai.copilot` |
| POST | `/api/ai/forecasts/generate` | `ai.forecast_run` |
| POST | `/api/ai/recommendations/generate` | `ai.recommendation_manage` |
| POST | `/api/ai/simulate` | `ai.simulation_run` |
| GET | `/api/ai/simulations/compare` | `ai.simulation_run` |
| POST | `/api/ai/anomalies/{id}/status` | `ai.anomaly_investigate` |
| POST | `/api/ai/decisions/{id}/decide` | `ai.decision_approve` |

## 12.12 Administration

| Méthode | Route | Permission |
| --- | --- | --- |
| GET | `/api/admin/users` | `users.view` |
| POST | `/api/admin/users` | `users.create` |
| PUT | `/api/admin/users/{id}` | `users.update` |
| POST | `/api/admin/users/{id}/reset-password` | `users.reset_password` |
| GET | `/api/admin/roles` | `roles.view` |
| PUT | `/api/admin/roles/{id}/permissions` | `users.manage_roles` |
| GET | `/api/admin/audit` | `audit.view` |
| GET | `/api/admin/security` | `audit.view` |
| GET | `/api/admin/settings` | `settings.view` |
| PUT | `/api/admin/settings` | `settings.update` |
| GET | `/api/admin/health` | `settings.view` |
| GET | `/api/health` | publique |

## 12.13 Exemple de requête

```bash
curl -s -c cookies.txt \
  -H 'Content-Type: application/json' \
  -d '{"username":"admin","password":"…"}' \
  http://127.0.0.1:8080/api/auth/login

curl -s -b cookies.txt \
  'http://127.0.0.1:8080/api/stock/items?warehouse_id=1&per_page=25'
```

Mutation avec CSRF :

```bash
curl -s -b cookies.txt \
  -H 'Content-Type: application/json' \
  -H 'X-CSRF-Token: <jeton>' \
  -d '{"product_id":1,"warehouse_id":1,"quantity":5,"reason":"Inventaire tournant"}' \
  http://127.0.0.1:8080/api/stock/adjust
```

## 12.14 Validation

- Les champs obligatoires sont vérifiés côté serveur.
- Les erreurs sont renvoyées sous `details`, par champ.
- Une permission manquante renvoie 403, même si l'appel est bien formé.
- Une règle métier violée renvoie 409, pas 500.
- `per_page` est borné à 200.

## 12.15 Limites connues

- Pas de version d'API (`/v1`).
- Pas de limitation de débit (rate limit) par client.
- Pas de webhooks sortants.
- Pas de documentation OpenAPI générée à la main : elle dérive du routeur.
- Les réponses d'erreur ne sont pas traduites.

## 12.16 Vérification

```bash
php cli/openapi.php --check
php cli/test-security.php
php cli/e2e.php http://127.0.0.1:8080
```
