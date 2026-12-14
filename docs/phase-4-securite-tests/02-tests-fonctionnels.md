# Phase 4.2 — Tests fonctionnels

**Date :** 13 décembre 2026
**Environnement :** PHP 8.3.28, MySQL 8.4.7, base `stockmind_ai`,
serveur `php -S 127.0.0.1:8080 -t public cli/dev-server.php`.

## Résultats

| Suite | Commande | Résultat |
| --- | --- | --- |
| Bout en bout API | `php cli/e2e.php` | **141/141** |
| Écrans HTML | `php cli/screens.php` | **63/63** en 200, 63/63 en 401, **47** refus 403 |
| Sécurité et robustesse | `php cli/test-security.php` | **39/39** |
| Services métier | `php cli/test-services.php` | **36/36** |
| Performance | `php cli/test-perf.php` | **12/12** |
| Diagnostic du socle | `php cli/smoke-test.php` | **12/12** |

## Couverture fonctionnelle

### Authentification et rôles

- Connexion des 7 rôles : ADMIN, DIRECTION, STOCK_MANAGER, WAREHOUSE_OPERATOR,
  PURCHASING, SALES, ANALYST.
- Mot de passe erroné refusé en 401, sans révéler si le compte existe.
- Accès anonyme refusé en 401.
- Cookie de session falsifié refusé en 401.
- Cloisonnement vérifié : magasinier sans gestion des comptes, commercial sans
  achats, analyste en lecture seule sur les ajustements.
- Mot de passe provisoire : accès bloqué en 409 tant qu'il n'est pas changé.

### Parcours métier

- **Achats :** demande, approbation, commande fournisseur, réception et mise en
  stock.
- **Ventes :** commande client, réservation réelle et idempotente, prélèvement,
  expédition, livraison, confirmation.
- **Stock :** ajustement justifié, refus sans motif, blocage et déblocage
  qualité, refus de sortie supérieure au stock en 409.
- **Inventaire :** ouverture, génération des lignes, saisie, validation et
  régularisation.
- **WMS :** tâches, assignation, démarrage, prélèvement et clôture.
- **Référentiels :** contacts, emplacements, variantes, numéros de série,
  conversions d'unités, création, modification et suppression.
- **IA et analytique :** copilote, prévisions, anomalies, recommandations,
  classification ABC/XYZ, simulation what-if, comparaison de scénarios, score
  fournisseur, recherche documentaire et alertes.

### Sécurité fonctionnelle

- 8 routes protégées refusent les visiteurs en 401.
- 5 contrôles RBAC refusent le mauvais rôle en 403.
- Origine étrangère refusée en 403 sur les mutations.
- Mutation sans en-tête ni jeton CSRF refusée en 419.
- 15 entrées malformées ne produisent aucun 500.
- Pagination bornée à 200.
- Journal d'audit alimenté par les connexions et les actions sensibles.

### Écrans

- 63 écrans rendus en 200 pour ADMIN.
- 63 écrans refusés en 401 sans session.
- 47 refus 403 vérifiés par rôle.
- Pages sans données : état vide explicite, sans pagination trompeuse.
- Modales de détail, formulaires et actions conditionnés par les permissions.

## Performance observée

| Point | Temps | Seuil |
| --- | --- | --- |
| `/api/dashboard` | 105 ms | 1 000 ms |
| `/api/catalog/products` | 48 ms | 1 000 ms |
| `/api/stock/items` | 14 ms | 1 000 ms |
| `/api/analytics/kpis` | 76 ms | 1 500 ms |
| 10 requêtes consécutives catalogue | toutes 200 | stabilité |

Ces mesures sont locales, avec un serveur PHP de développement et une base de
démonstration. Elles ne remplacent pas un test de charge.

## Non couvert

- Navigateur réel : rendu visuel, responsive, clavier et lecteur d'écran.
- Compatibilité Chrome, Firefox, Safari et Edge.
- Envoi réel d'e-mails de réinitialisation.
- Appels réels au fournisseur d'IA ; le mode local sans clé est testé.
- Utilisateurs humains et scénarios métier complets du pilote.
- Test de charge concurrent et réseau lent.

Ces points sont préparés dans `04-mise-en-situation.md` mais **non exécutés**.
