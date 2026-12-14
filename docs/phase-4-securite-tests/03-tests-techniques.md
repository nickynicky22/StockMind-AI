# Phase 4.3 — Tests techniques

**Date :** 13 décembre 2026
**Environnement :** PHP 8.3.28, MySQL 8.4.7, PHPUnit 10.5.66,
PHPStan, ESLint et Prettier.

## Résultats

| Contrôle | Commande | Résultat |
| --- | --- | --- |
| Syntaxe PHP | `php -l` sur les fichiers modifiés | 0 erreur |
| Tests unitaires | `./vendor/bin/phpunit --testsuite Unitaire` | **64 tests, 191 assertions** |
| Tests d'intégration | `./vendor/bin/phpunit --testsuite Integration` | **40 tests, 59 assertions** |
| Suite complète | `./vendor/bin/phpunit` | **104 tests, 250 assertions** |
| Analyse statique | `./vendor/bin/phpstan analyse --no-progress` | **0 erreur** |
| Lint JavaScript | `npm run lint:js` | 0 erreur |
| Formatage | `npm run format:check` | conforme |
| Dépendances PHP | `composer audit` | aucune alerte |
| Dépendances JS | `npm audit --omit=dev` | 0 vulnérabilité |
| Archive | `php cli/package.php --check` | conforme, 338 fichiers (340 entrées), 1,4 Mo |
| Migrations | `php cli/migrate.php --status` | 3 appliquées, 0 en attente |
| Base | `php cli/smoke-test.php` | 66 tables, 3 vues, 129 permissions |

## Nouveaux tests

### `tests/Unit/ClientIpTest.php`

- En-têtes `X-Forwarded-For` et `X-Real-IP` ignorés sans proxy déclaré.
- HTTPS direct détecté.
- HTTPS annoncé par un proxy non déclaré refusé.
- Origine refusée si le port ou le schéma diffère.
- Origine identique acceptée ; absence d'origine acceptée.

### `tests/Unit/ExportServiceTest.php`

- CSV : `=`, `+`, `@` et `-1+cmd` neutralisés.
- CSV : `-42` reste un nombre.
- Excel : les formules ne sont plus écrites comme texte exécutable.

### `tests/Unit/SecurityHeadersTest.php`

- HSTS présent en HTTPS direct.
- HSTS absent sans TLS et derrière un proxy non déclaré.
- CSP complète : `frame-ancestors`, `form-action`, `img-src`, `font-src`,
  `connect-src`.

## Intégration et base

- Les tests d'intégration utilisent la base réelle et annulent leurs écritures.
- Schéma vérifié : 66 tables, 3 vues analytiques, 136 clés étrangères.
- Migration `20261213_000001_document_files` appliquée.
- Les 40 tests d'intégration passent aussi seuls ; un premier passage groupé a
  signalé des tests ignorés lors d'une indisponibilité passagère de la base,
  puis la suite complète a réussi sans échec.

## Hypothèses et limites

- La base doit être installée et migrée avant les tests d'intégration.
- Les tests utilisent le compte `admin` et les comptes de démonstration.
- Les mesures PHPStan portent sur `app/`, pas sur les vues.
- Aucun test de charge, de soak test ou de test de reprise après sinistre n'a
  été exécuté.
- La couverture de code n'est pas mesurée dans ce passage.
