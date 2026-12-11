# Phase 3 — Développement

**Projet :** StockMind AI
**Date :** 11 décembre 2026
**Sous-phase traitée :** 3.1 — Préparer l'environnement de développement

## But

Transformer la conception en une application exécutable, avec un environnement
reproductible, des règles de code vérifiées et un dépôt versionné.

Le produit est déjà développé (phases techniques 1 à 5 du `README.md`). Cette
sous-phase **outille et sécurise** le développement existant : outils, règles,
environnements et CI.

## Livrables de la sous-phase 3.1

| Étape | Livrable | Fichier / preuve | État |
| --- | --- | --- | --- |
| 3.1.1 Installer les outils | Versions et procédure | `01-environnement.md` § 3.1.1 | Fait |
| 3.1.2 Configurer l'environnement | Modèles `.env`, variables | `.env.example`, `.env.testing.example`, `.env.staging.example` | Fait |
| 3.1.3 Initialiser le projet | Structure documentée | `01-environnement.md` § 3.1.3 | Fait |
| 3.1.4 Configurer Git | Dépôt, `.gitignore`, `.gitattributes` | `.git/`, `main` | Fait |
| 3.1.5 Créer le dépôt | Dépôt distant privé | https://github.com/nickynicky22/StockMind-AI | Fait |
| 3.1.6 Règles de code | PHPStan, ESLint, Prettier, EditorConfig | `phpstan.neon`, `eslint.config.js`, `.prettierrc.json`, `.editorconfig` | Fait |
| 3.1.7 Environnements | Local, test, staging | `01-environnement.md` § 3.1.7 | Local et test prêts ; staging à provisionner |

## Vérifications de référence

| Contrôle | Commande | Résultat |
| --- | --- | --- |
| Analyse statique PHP | `composer analyse` | 0 erreur (15 écarts historiques en baseline) |
| Lint JavaScript | `npm run lint:js` | 0 erreur |
| Formatage JavaScript | `npm run format:check` | conforme |
| Tests PHP | `./vendor/bin/phpunit` | 87 tests, 220 assertions |
| Socle | `php cli/smoke-test.php` | 12/12 |
| Archive | `php cli/package.php --check` | conforme |

## Suite

Les sous-phases suivantes de la phase 3 (développement des modules, itérations
et corrections) sont déjà livrées dans le code. Les prochaines étapes sont la
phase 6 (modèles Python), le déploiement et le pilote client.

## Limite

Le serveur de staging n'est pas encore provisionné. Le modèle `.env` et la
procédure sont prêts, mais aucun hôte distant n'est configuré.
