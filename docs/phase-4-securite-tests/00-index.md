# Phase 4 — Sécurité et tests

**Projet :** StockMind AI
**Date :** 13 décembre 2026
**Périmètre :** audit de sécurité, tests fonctionnels, tests techniques,
performance, tests utilisateurs, préproduction et décision de lancement.

## Les huit livrables

| # | Livrable | Fichier | État |
| --- | --- | --- | --- |
| 1 | Rapport de sécurité | `01-audit-securite.md` | Présent, 10 faiblesses corrigées |
| 2 | Rapport de tests | `05-rapport-de-tests.md` | Présent, tests locaux et navigateur réussis |
| 3 | Liste de bugs | `06-liste-bugs.md` | Présent, 12 corrigés, 0 ouvert |
| 4 | Liste de corrections | `07-liste-corrections.md` | Présent, non commité |
| 5 | Résultats de performance | `08-performance.md` | Présent, 12/12 en local |
| 6 | Résultats des tests utilisateurs | `09-tests-utilisateurs.md` | **Non exécuté**, 0 participant |
| 7 | Validation de préproduction | `10-validation-preproduction.md` | **Non validée** |
| 8 | Décision de lancement | `11-decision-lancement.md` | **NO-GO** |

## Annexes

| Fichier | Contenu |
| --- | --- |
| `02-tests-fonctionnels.md` | parcours métier, rôles, écrans |
| `03-tests-techniques.md` | unitaires, intégration, analyse statique, archive |
| `04-mise-en-situation.md` | scénarios pilotes et checklists staging |
| `12-staging-local-navigateur.md` | staging local, navigateur, responsive, accessibilité |

## Résumé

- Sécurité : les faiblesses élevées trouvées sont corrigées.
- Tests : 104 tests PHPUnit, 141 tests E2E, 39 contrôles de sécurité.
- Performance locale : 12/12, sans test de charge.
- Navigateur : 8 écrans sur Chromium, Firefox et WebKit, 0 violation axe.
- Utilisateurs : aucun test réel, faute de participants et de staging réel.
- Préproduction : non validée, faute d'environnement.
- Lancement : refusé jusqu'à la validation réelle.

## Limites

- Aucun staging réel avec domaine, HTTPS ou fournisseur d'e-mail.
- Le staging local `127.0.0.1:8081` sert aux tests navigateur, pas à la recette.
- Aucun test de charge ni audit d'intrusion externe.
- Aucun test d'accessibilité manuel avec lecteur d'écran.
- Les corrections ne sont pas encore commitées.

## Commandes de reprise

```bash
php cli/migrate.php --status
./vendor/bin/phpunit
./vendor/bin/phpstan analyse --no-progress
php cli/e2e.php
php cli/test-security.php
php cli/screens.php
php cli/test-services.php
php cli/test-perf.php
php cli/smoke-test.php
php cli/package.php --check
```
