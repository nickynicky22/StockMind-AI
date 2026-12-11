# 3.1 — Environnement de développement

## 3.1.1 Installer les outils

### Versions installées et vérifiées le 11/12/2026

| Outil | Version | Rôle |
| --- | --- | --- |
| PHP | 8.3.28 | Exécution de l'application |
| Composer | 2.10.2 | Outils de développement uniquement |
| MySQL | 8.4.7 | Base de données |
| Node.js | 24.18.0 | Lint et formatage du frontend |
| npm | 11.16.0 | Dépendances de développement frontend |
| PHPUnit | 10.5.66 | Tests unitaires et d'intégration |
| PHPStan | 1.10.0 | Analyse statique PHP |
| ESLint | 10.17.0 | Lint JavaScript |
| Prettier | 3.10.2 | Formatage JavaScript |

### Extensions PHP requises

`pdo`, `pdo_mysql`, `json`, `mbstring`, `curl`, `openssl`.

### Installation locale (Windows, WAMP64)

```bash
# 1. Dépendances PHP de développement (PHPUnit, PHPStan)
composer install

# 2. Dépendances frontend de développement (ESLint, Prettier)
npm ci

# 3. Base de données et jeu de démonstration
php cli/install.php

# 4. Contrôle du socle
php cli/smoke-test.php
```

### Installation Linux

```bash
sudo apt-get install -y php8.3-cli php8.3-mysql php8.3-mbstring php8.3-curl \
     php8.3-xml composer mysql-server nodejs npm
composer install
npm ci
```

L'application elle-même n'a besoin d'aucune dépendance Composer ou npm à
l'exécution. Ces outils ne servent qu'au développement et à la CI.

## 3.1.2 Configurer l'environnement

### Fichiers de configuration

| Fichier | Usage | Versionné |
| --- | --- | --- |
| `.env` | Configuration réelle du poste | Non |
| `.env.example` | Modèle local (WAMP64) | Oui |
| `.env.testing.example` | Modèle de test (base séparée) | Oui |
| `.env.staging.example` | Modèle de pré-production | Oui |
| `.env.production.example` | Modèle de production durci | Oui |

### Variables principales

| Variable | Rôle | Local | Test | Staging |
| --- | --- | --- | --- | --- |
| `APP_ENV` | Mode d'exécution | `local` | `testing` | `staging` |
| `APP_DEBUG` | Détail des erreurs | `true` | `false` | `false` |
| `APP_URL` | URL de base | `http://localhost/...` | `http://127.0.0.1:8080` | `https://staging...` |
| `DB_DATABASE` | Base utilisée | `stockmind_ai` | `stockmind_ai_test` | `stockmind_ai_staging` |
| `SECURITY_FORCE_PASSWORD_CHANGE` | Renouvellement obligatoire | `true` | `false` | `true` |
| `AI_ENABLED` | Appels Gemini | selon la clé | `false` | `false` |

Règles :

1. `.env` n'est jamais versionné ni livré.
2. Chaque environnement a sa propre base.
3. La CI construit son `.env` à partir de valeurs non secrètes.
4. Une clé Gemini absente laisse la plateforme pleinement fonctionnelle.

## 3.1.3 Initialiser le projet

### Structure

```
app/
├── Core/        Socle : routeur, auth, RBAC, base, audit, événements
├── Middleware/  En-têtes de sécurité
├── Modules/     Contrôleurs HTTP
├── Services/    Règles métier
├── Seeders/     Jeu de démonstration
├── views/       Vues PHP
└── routes.php   303 routes
bootstrap/       Autoloader PSR-4 et amorçage
cli/             Installation, tests, archive, sauvegarde
database/        Schéma et scripts SQL
docs/            Documentation
public/          Point d'entrée et assets
storage/         Journaux et sauvegardes
tests/           PHPUnit
```

### Règles d'initialisation

1. Aucun framework : autoloader PSR-4 maison.
2. `public/` est la seule racine web.
3. `storage/` est le seul dossier inscriptible.
4. Les secrets restent dans `.env`.
5. Un seul point d'entrée : `public/index.php`.

## 3.1.4 Configurer Git

### État

| Élément | Valeur |
| --- | --- |
| Dépôt local | Oui |
| Branche principale | `main` |
| Remote | `origin` |
| Dépôt distant | `nickynicky22/StockMind-AI` (privé) |
| Premier commit | `41a1f75` |

### Fichiers de configuration

| Fichier | Rôle |
| --- | --- |
| `.gitignore` | Exclut secrets, journaux, sauvegardes, `vendor/`, `node_modules/`, `dist/` |
| `.gitattributes` | Normalise les fins de ligne en LF |

### Conventions de commit

Format : `type(portée): description`.

Types : `feat`, `fix`, `docs`, `test`, `refactor`, `chore`, `ci`.

Exemple : `docs(phase-2): ajoute le cahier des charges`.

Règles :

1. Un commit = un sujet.
2. Le message dit pourquoi, pas seulement quoi.
3. Aucun secret dans un commit.
4. Les tests passent avant la poussée.

### Branches

| Branche | Usage |
| --- | --- |
| `main` | Version stable, toujours testée |
| `feat/<sujet>` | Nouvelle fonctionnalité |
| `fix/<sujet>` | Correction |
| `docs/<sujet>` | Documentation |

## 3.1.5 Créer le dépôt

```bash
git init -b main
git add -A
git commit -m "docs: documente les phases 1 et 2"
gh repo create StockMind-AI --private --source=. --remote=origin --push
```

Le dépôt est privé. Il contient le code, les tests, la documentation et les
maquettes. Il ne contient ni `.env`, ni `vendor/`, ni `node_modules/`, ni
`dist/`, ni journaux.

## 3.1.6 Règles de code

### PHP

| Règle | Outil | Commande |
| --- | --- | --- |
| Syntaxe | `php -l` | `composer lint` |
| Analyse statique niveau 5 | PHPStan | `composer analyse` |
| Style | PSR-12, 4 espaces, `declare(strict_types=1)` | revue |
| Nommage | PascalCase classes, camelCase méthodes, UPPER_SNAKE constantes | revue |

PHPStan part d'une base de 15 écarts historiques, enregistrés dans
`phpstan-baseline.neon`. Toute nouvelle erreur échoue.

### JavaScript et CSS

| Règle | Outil | Commande |
| --- | --- | --- |
| Lint | ESLint 10, modules ES, globals navigateur | `npm run lint:js` |
| Formatage | Prettier 3 | `npm run format:check` |
| Application du format | Prettier | `npm run format` |
| Indentation et fins de ligne | EditorConfig | éditeur |

Les 17 fichiers de `public/assets/js/` passent ESLint et Prettier. Le dossier
`public/assets/js/vendor/` est exclu.

### Corrections faites pour rendre le lint vert

| Fichier | Défaut | Correction |
| --- | --- | --- |
| `core/api.js` | Appels à une globale `notification` inexistante | Branches mortes supprimées ; validation 422 marque `aria-invalid` et pose le message en `title` |
| `core/api.js` | Variable `data` initialisée inutilement | Déclaration sans valeur initiale |
| `core/api.js` | Message de validation mal extrait | Premier message du champ correctement lu |
| `ui/charts.js` | Constante `DEFAULT_COLORS` inutilisée | Supprimée |
| `ui/tabs.js` | `next` initialisé inutilement | Déclaration sans valeur initiale |
| `ui/charts.js` | `Chart` global non déclaré pour ESLint | Global `Chart` déclaré en lecture seule |
| Tous les JS | Formatage hétérogène | Prettier appliqué aux 17 fichiers |

### EditorConfig

`.editorconfig` fixe : UTF-8, LF, 4 espaces, nouvelle ligne finale, suppression
des espaces de fin. JSON, YAML et NEON utilisent 2 espaces.

## 3.1.7 Préparer les environnements

### Local

| Élément | Valeur |
| --- | --- |
| Serveur | WAMP64 ou `php -S 127.0.0.1:8080` |
| Base | `stockmind_ai` |
| Données | Jeu de démonstration |
| Debug | Activé |
| Usage | Développement et démonstration |

```bash
cp .env.example .env
php cli/install.php
php -S 127.0.0.1:8080 -t public cli/dev-server.php
```

### Test

| Élément | Valeur |
| --- | --- |
| Base | `stockmind_ai_test` |
| Configuration | `.env.testing.example` |
| Debug | Désactivé |
| IA | Désactivée |
| Usage | PHPUnit, suites métier, CI |

```bash
cp .env.testing.example .env
php cli/install.php --reset
php cli/smoke-test.php
./vendor/bin/phpunit
```

La CI GitHub Actions exécute les 7 suites sur PHP 8.1 et 8.3, avec MySQL 8.0,
puis un job de qualité (PHPStan, ESLint, Prettier).

### Staging

| Élément | Valeur |
| --- | --- |
| Configuration | `.env.staging.example` |
| Base | `stockmind_ai_staging` |
| Debug | Désactivé |
| HTTPS | Obligatoire |
| Accès | Restreint (VPN ou liste d'adresses) |
| IA | Désactivée par défaut |
| Usage | Recette avant production |

**État : modèle prêt, serveur non provisionné.** Aucun hôte de staging n'existe
à ce jour. La procédure de mise en place est celle de `docs/DEPLOYMENT.md`,
avec les différences suivantes :

1. `APP_ENV=staging`, `APP_DEBUG=false`.
2. Base dédiée, jamais la base de production.
3. Accès protégé par VPN ou authentification supplémentaire.
4. Données anonymisées ou jeu de démonstration, jamais de données client.
5. `SECURITY_FORCE_PASSWORD_CHANGE=true`.
6. Sauvegarde quotidienne et test de restauration.
7. Déploiement depuis la branche `main` uniquement après CI verte.

### Production

Voir `docs/DEPLOYMENT.md` : Linux, Nginx ou Apache, HTTPS, compte MySQL dédié,
sauvegarde planifiée et restauration testée.

## 3.1.8 CI

`.github/workflows/ci.yml` exécute :

1. **Qualité** : PHPStan niveau 5, ESLint, Prettier.
2. **Tests** : PHP 8.1 et 8.3, MySQL 8, installation, smoke test, services,
   e2e, écrans, sécurité, performance, OpenAPI, archive, sauvegarde, PHPUnit.

Une poussée qui casse le lint ou un test est refusée par la CI.

## 3.1.9 Checklist de la sous-phase

- [x] Outils installés et versions notées.
- [x] Modèles `.env` local, test, staging et production.
- [x] Structure du projet documentée.
- [x] Dépôt Git initialisé avec `.gitignore` et `.gitattributes`.
- [x] Dépôt distant privé créé et poussé.
- [x] EditorConfig, PHPStan, ESLint et Prettier configurés.
- [x] Lint PHP, lint JS et formatage verts.
- [x] CI quality job ajouté.
- [x] Environnements local et test opérationnels.
- [ ] Serveur de staging provisionné.

## 3.1.10 Commandes utiles

```bash
composer install          # outils PHP
npm ci                    # outils frontend
composer lint             # syntaxe PHP
composer analyse          # PHPStan
npm run lint:js           # ESLint
npm run format:check      # Prettier, contrôle
npm run format            # Prettier, écriture
./vendor/bin/phpunit      # tests
php cli/smoke-test.php    # socle
php cli/package.php --check
```
