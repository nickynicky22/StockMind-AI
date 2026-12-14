# Résultats des tests de performance

**Date :** 13 décembre 2026
**Cible :** `http://127.0.0.1:8080`
**Serveur :** PHP 8.3.28, serveur de développement `php -S`.
**Base :** MySQL 8.4.7, base de démonstration locale.

## Résultats

| Point de mesure | Temps | Plafond | État |
| --- | --- | --- | --- |
| `GET /api/dashboard` | 106 ms | 1 000 ms | OK |
| `GET /api/catalog/products?per_page=25` | 29 ms | 1 000 ms | OK |
| `GET /api/stock/items?per_page=25` | 16 ms | 1 000 ms | OK |
| `GET /api/stock/movements?per_page=25` | 15 ms | 1 000 ms | OK |
| `GET /api/sales/orders?per_page=25` | 33 ms | 1 000 ms | OK |
| `GET /api/purchasing/orders?per_page=25` | 14 ms | 1 000 ms | OK |
| `GET /api/alerts?per_page=25` | 15 ms | 1 000 ms | OK |
| `GET /api/admin/users?per_page=25` | 18 ms | 1 000 ms | OK |
| `GET /api/analytics/kpis` | 58 ms | 1 500 ms | OK |

## Stabilité et bornes

- 10 requêtes consécutives sur le catalogue : 10 réponses HTTP 200.
- `per_page` est borné à 200.
- Suite `php cli/test-perf.php` : 12/12.

## Méthode

1. Démarrer le serveur local.
2. Se connecter avec le compte ADMIN.
3. Mesurer chaque point critique avec `curl`.
4. Rejouer 10 fois le catalogue.
5. Vérifier la borne de pagination.

## Limites

- Un seul utilisateur, aucune concurrence.
- Serveur PHP de développement, pas PHP-FPM ni serveur de production.
- Base locale de démonstration, pas le volume de production.
- Pas de mesure de débit, de latence réseau, de mémoire ou de soak test.
- Les chiffres ne constituent pas une garantie de performance en production.

## Conclusion

Les temps locaux sont sous les plafonds. Un test de charge sur le staging reste
obligatoire avant le lancement.
