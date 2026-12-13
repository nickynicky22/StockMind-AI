# Phase 3 — Développement

**Projet :** StockMind AI
**Date :** 13 décembre 2026
**Sous-phases traitées :** 3.1 — Environnement, 3.2 — Frontend, 3.3 — Backend, 3.4 — Base de données, 3.5 — Fonctionnalités métier, 3.6 — Fonctionnalités transversales

## But

Transformer la conception en une application exécutable, avec un environnement
reproductible, des règles de code vérifiées, un dépôt versionné, une interface
web vérifiée et un backend contrôlé sur la validation, les erreurs, les
permissions, les sessions et les services.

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

## Livrables de la sous-phase 3.2

| Étape | Livrable | Fichier / preuve | État |
| --- | --- | --- | --- |
| 3.2.1 Structure | Coque, navigation, 63 écrans | `02-frontend.md` § 3.2.1 | Fait |
| 3.2.2 Composants | Boutons, formulaires, tableaux, menus, états | `02-frontend.md` § 3.2.2 | Fait |
| 3.2.3 Pages | 47 vues pour 63 écrans | `02-frontend.md` § 3.2.3 | Fait |
| 3.2.4 Formulaires | Formulaire produit, référentiels, validation | `02-frontend.md` § 3.2.4 | Fait |
| 3.2.5 États | Chargement, erreur, succès, vide | `02-frontend.md` § 3.2.5 | Fait |
| 3.2.6 Interactions | Recherche, filtres, tiroir, menus, thème | `02-frontend.md` § 3.2.6 | Fait |
| 3.2.7 Responsive | Mobile, tablette, ordinateur | `02-frontend.md` § 3.2.7 | Fait |
| 3.2.8 Optimisation | Accessibilité, performance, CSP | `02-frontend.md` § 3.2.8 | Fait ; audit WCAG automatisé non exécuté |

## Livrables de la sous-phase 3.3

| Étape | Livrable | Fichier / preuve | État |
| --- | --- | --- | --- |
| 3.3.1 Configurer le backend | Amorçage, modules, base | `03-backend.md` § 3.3.1 | Fait |
| 3.3.2 Logique métier | Services stock, achats, ventes, WMS, IA | `03-backend.md` § 3.3.2 | Fait |
| 3.3.3 API | 240 routes REST | `03-backend.md` § 3.3.3 | Fait |
| 3.3.4 Validation | Validator, 422 par champ, politique mot de passe | `03-backend.md` § 3.3.4 | Fait |
| 3.3.5 Erreurs | Exceptions et réponses normalisées | `03-backend.md` § 3.3.5 | Fait |
| 3.3.6 Permissions | RBAC sur 226 routes métier | `03-backend.md` § 3.3.6 | Fait |
| 3.3.7 Sessions | Cookie sûr, CSRF, expiration, suivi | `03-backend.md` § 3.3.7 | Fait |
| 3.3.8 Services | E-mails, réinitialisation, notifications | `03-backend.md` § 3.3.8 | Fait ; paiement non applicable |

## Livrables de la sous-phase 3.4

| Étape | Livrable | Fichier / preuve | État |
| --- | --- | --- | --- |
| 3.4.1 Configurer la base | MySQL 8.4, schéma, sauvegarde | `04-database.md` § 3.4.1 | Fait |
| 3.4.2 Créer les tables | 65 tables métier, 3 vues, table de suivi | `04-database.md` § 3.4.2 | Fait |
| 3.4.3 Créer les relations | 136 clés étrangères | `04-database.md` § 3.4.3 | Fait |
| 3.4.4 Définir les contraintes | Clés, unicité, ENUM, règles métier | `04-database.md` § 3.4.4 | Fait |
| 3.4.5 Créer les migrations | Runner, baseline, empreintes, CI | `04-database.md` § 3.4.5 | Fait |
| 3.4.6 Développer les requêtes | PDO préparé, QueryBuilder, transactions | `04-database.md` § 3.4.6 | Fait |
| 3.4.7 Optimiser les données | 317 index, 2 index composites, EXPLAIN | `04-database.md` § 3.4.7 | Fait |
| 3.4.8 Préparer les données de test | Seeders et tests transactionnels | `04-database.md` § 3.4.8 | Fait |

## Livrables de la sous-phase 3.5

| Étape | Livrable | Fichier / preuve | État |
| --- | --- | --- | --- |
| 3.5.1 Fonctionnalité 1 | Stock et traçabilité (RF-01 à RF-13) | `05-fonctionnalites-metier.md` § 3.5.1 | Fait |
| 3.5.2 Fonctionnalité 2 | Achats et réception (RF-14, RF-20 à RF-24) | `05-fonctionnalites-metier.md` § 3.5.2 | Fait |
| 3.5.3 Fonctionnalité 3 | Ventes, retours et livraison (RF-17, RF-18, RF-25 à RF-30) | `05-fonctionnalites-metier.md` § 3.5.3 | Fait |
| 3.5.4 Fonctionnalité 4 | Inventaire et WMS (RF-10 à RF-19, RF-31 à RF-33) | `05-fonctionnalites-metier.md` § 3.5.4 | Fait |
| 3.5.5 Fonctionnalités secondaires | Référentiels, analytique, IA, administration, exports | `05-fonctionnalites-metier.md` § 3.5.5 | Fait |
| 3.5.6 Intégration globale | Chaîne achat → stock → vente → retour | `05-fonctionnalites-metier.md` § 3.5.6 | Fait |

## Livrables de la sous-phase 3.6

| Étape | Livrable | Fichier / preuve | État |
| --- | --- | --- | --- |
| 3.6.1 Authentification | Connexion, déconnexion, inscription administrée et optionnelle | `06-transversal.md` § 3.6.1 | Fait |
| 3.6.2 Gestion des comptes | Profils, paramètres, récupération de compte | `06-transversal.md` § 3.6.2 | Fait |
| 3.6.3 Notifications | E-mails, notifications internes, préférences | `06-transversal.md` § 3.6.3 | Fait |
| 3.6.4 Gestion des fichiers | Upload, stockage hors public, téléchargement, suppression | `06-transversal.md` § 3.6.4 | Fait |
| 3.6.5 Gestion des erreurs | Messages normalisés, statuts HTTP, validation | `06-transversal.md` § 3.6.5 | Fait |
| 3.6.6 Logs | Audit, événements, logs techniques, tentatives | `06-transversal.md` § 3.6.6 | Fait |
| 3.6.7 Administration | Utilisateurs, rôles, audit, sécurité, santé | `06-transversal.md` § 3.6.7 | Fait |

## Livrables de la phase 3

Le tableau complet des dix livrables, avec leur preuve et leur état, est dans
`07-livrables.md` : application fonctionnelle, frontend, backend, API, base de
données, authentification, fonctionnalités métier, administration,
documentation technique et code versionné.

## Vérifications de référence

| Contrôle | Commande | Résultat |
| --- | --- | --- |
| Analyse statique PHP | `composer analyse` | 0 erreur (15 écarts historiques en baseline) |
| Lint JavaScript | `npm run lint:js` | 0 erreur |
| Formatage JavaScript | `npm run format:check` | conforme |
| Tests PHP | `./vendor/bin/phpunit` | 95 tests, 233 assertions |
| Tests de bout en bout | `php cli/e2e.php` | 141/141 |
| Tous les écrans | `php cli/screens.php` | 63/63 en 200, 47 refus par rôle |
| Sécurité | `php cli/test-security.php` | 37 vérifications |
| Services | `php cli/test-services.php` | 36/36 |
| Socle | `php cli/smoke-test.php` | 12/12 |
| Migrations | `php cli/migrate.php --check` | 0 en attente |
| Fichiers joints | `POST /api/documents/{id}/files` | upload, download, suppression vérifiés |
| Inscription libre | `ALLOW_SELF_REGISTRATION=false` | 403 ; compte actif créé uniquement par l’administrateur |
| Archive | `php cli/package.php --check` | conforme |

## Suite

Les sous-phases 3.1 à 3.6 sont traitées. Les prochaines étapes connues sont la
phase 6 (modèles Python), le déploiement et le pilote client.

## Limite

Le serveur de staging n'est pas encore provisionné. Le modèle `.env` et la
procédure sont prêts, mais aucun hôte distant n'est configuré.
