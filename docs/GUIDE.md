# Guide complet d'utilisation et de manipulation - StockMind AI

## Sommaire

- [Vue d'ensemble](#vue-densemble)
- [Prérequis](#prérequis)
- [Installation et configuration](#installation-et-configuration)
- [Démarrage de l'application](#démarrage-de-lapplication)
- [Structure du projet](#structure-du-projet)
- [Tests et vérification](#tests-et-vérification)
- [Sécurité](#sécurité)
- [Performance](#performance)
- [Utilisation de l'application](#utilisation-de-lapplication)
- [Maintenance et dépannage](#maintenance-et-dépannage)
- [Où trouver les fichiers importants](#où-trouver-les-fichiers-importants)

## Vue d'ensemble

StockMind AI est une plateforme de gestion d'inventaire et d'opérations logistiques (ERP/WMS) développée en PHP. Elle propose un tableau de bord analytique, la gestion des produits, des commandes (achats/ventes), le suivi des mouvements de stock, l'inventaire physique, les alertes, l'audit et des fonctionnalités IA.

## Prérequis

- PHP 8.1+ (8.3 recommandé)
- MySQL 8.4 (testé, cible) ; MariaDB 11.4 testé lors d'une campagne antérieure
- Serveur web Apache/Nginx (ou serveur PHP intégré pour développement)
- cURL, PDO MySQL
- Extensibles PHP requis : `pdo_mysql`, `mbstring`, `json`, `curl`

## Installation et configuration

### 1. Cloner/accéder au projet

Le projet se trouve dans : `C:\wamp64\www\StockMind-AI\`

### 2. Configuration de la base de données

Créer une base de données et un utilisateur :

```sql
CREATE DATABASE stockmind_ai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'stockmind'@'localhost' IDENTIFIED BY 'votre_mot_de_passe';
GRANT ALL PRIVILEGES ON stockmind_ai.* TO 'stockmind'@'localhost';
FLUSH PRIVILEGES;
```

### 3. Configuration du fichier .env

Copier et configurer l'environnement :

```bash
cd C:\wamp64\www\StockMind-AI
cp .env.example .env  # Si .env.example existe, sinon créer .env
```

Éditer `.env` avec vos paramètres :

```env
APP_ENV=development
APP_DEBUG=true
APP_URL=http://localhost/StockMind-AI/public

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=stockmind_ai
DB_USERNAME=stockmind
DB_PASSWORD=votre_mot_de_passe
DB_CHARSET=utf8mb4

SESSION_NAME=stockmind_session
SECURITY_MAX_LOGIN_ATTEMPTS=5
SECURITY_LOCK_MINUTES=15
```

### 4. Installation du schéma et des données

```bash
cd C:\wamp64\www\StockMind-AI
php cli/install.php
```

Cet outil crée la base si elle n'existe pas, applique le schéma complet, puis insère rôles, permissions, utilisateurs de démonstration et données de référence. `php cli/install.php --reset` repart d'une base vide ; `--schema` ou `--seed` limitent l'opération à une moitié.

### 4 bis. Préparer une base de production

Ne partez pas d'un jeu de démonstration pour la production : importez
`database/stockmind_ai_production.sql` (schéma + référentiels + rôles, sans
données fictives). Sur une base existante, le script de préparation remet
l'administrateur en état et ferme les comptes de démonstration :

```bash
php cli/prepare_production.php            # affiche le plan, aucune écriture
php cli/prepare_production.php --force    # applique
php cli/prepare_production.php --force --keep-demo-users  # conserve les comptes de démo
```

Il crée ou met à jour le compte `admin` avec un mot de passe provisoire affiché
une seule fois, `must_change_pwd = 1`, le rôle ADMIN comme seul rôle, et
désactive les six comptes de démonstration.

Le script `database/stockmind_ai_production.sql` contient déjà ce compte
générique : identifiant `admin`, prénom et nom « Administrateur », e-mail
`a-renseigner@example.invalid` à remplacer à l'installation, mot de passe
provisoire communiqué hors documentation (`must_change_pwd = 1`). Aucune
marque, catégorie, produit, client ni simulation fictive n'y figure. Les étapes sont journalisées dans
`audit_log` et exécutées dans une transaction. Le script **ne supprime aucune
donnée métier** : aucune colonne ne distingue une donnée fictive d'une donnée
réelle.

Vérifié le 22/10/2026 sur la base de démonstration : `--force` réinitialise le
compte `admin`, désactive les six comptes de démonstration et laisse le compte
avec `must_change_pwd = 1` (API `409 PASSWORD_CHANGE_REQUIRED`, écran redirigé
vers `/settings/password`). `php cli/install.php --reset` restaure ensuite le
jeu de démonstration.

### 4 ter. Constituer le livrable

```bash
php cli/package.php                    # crée dist/stockmind-ai.zip
php cli/package.php --out=chemin.zip   # écrit l'archive ailleurs
php cli/package.php --check            # vérifie l'archive existante
```

L'archive exclut `.env`, `vendor/`, `dist/`, `.git/`, `.phpunit.cache/`,
`node_modules/`, le contenu de `storage/logs|backups|tmp|cache` et les fichiers
temporaires. Les répertoires `storage/logs` et `storage/backups` restent livrés
vides pour que l'application puisse écrire dès la première exécution.
`--check` échoue (code 1) si une entrée interdite subsiste ou si un fichier
obligatoire manque. État vérifié le 24/10/2026 : 259 fichiers (261 entrées avec
les deux répertoires vides), 1,2 Mo, 0 entrée interdite, 0 fichier parasite,
0 fichier manquant.

### 5. Comptes de démonstration

Après installation, les comptes suivants sont disponibles :

| Rôle | Nom d'utilisateur | Mot de passe |
|---|---|---|
| Administrateur | `admin` | *(défini à l'installation ou communiqué hors document)* |
| Direction | `direction` | *(défini à l'installation ou communiqué hors document)* |
| Responsable stock | `stock` | *(défini à l'installation ou communiqué hors document)* |
| Magasinier | `magasinier` | *(défini à l'installation ou communiqué hors document)* |
| Achats | `achats` | *(défini à l'installation ou communiqué hors document)* |
| Commercial | `commercial` | *(défini à l'installation ou communiqué hors document)* |
| Analyste | `analyste` | *(défini à l'installation ou communiqué hors document)* |

> Remarque : aucun mot de passe de démonstration n'est publié dans ce document. Il est défini lors de l'installation ou communiqué hors document. Le renouvellement forcé à la première connexion est piloté par `SECURITY_FORCE_PASSWORD_CHANGE` (actif par défaut ; il peut être désactivé sur un poste de démonstration).

## Démarrage de l'application

### Option 1 : Serveur PHP intégré (développement, recommandé)

```bash
cd C:\wamp64\www\StockMind-AI
php -S 127.0.0.1:8080 -t public cli/dev-server.php
```

L'application est alors accessible sur [http://127.0.0.1:8080](http://127.0.0.1:8080)

### Option 2 : Apache (WAMP/XAMPP)

Placer le projet dans le répertoire web (ex. `www/StockMind-AI`) et pointer vers le dossier `public/`. Apache doit avoir `mod_rewrite` activé.

## Structure du projet

```
StockMind-AI/
├── app/                # Logique applicative (Core, Modules, Services, Views)
├── bootstrap/          # Initialisation (autoload, app)
├── cli/                # Scripts CLI (tests, install, dev-server)
├── database/           # Schéma SQL et migrations
├── docs/               # Documentation (INTERFACE.md, GUIDE.md)
├── public/             # Point d'entrée web, assets (CSS/JS)
├── .env               # Configuration environnement
└── README.md          # Documentation sommaire
```

## Tests et vérification

Le projet dispose de plusieurs suites de tests exécutables en CLI.

### 1. Tests de bout en bout (E2E)

Teste l'ensemble des parcours métier (auth, achats, ventes, stock, WMS, inventaire, IA, admin).

```bash
cd C:\wamp64\www\StockMind-AI
php cli/e2e.php
```

Résultat attendu : `✔ TOUS LES TESTS DE BOUT EN BOUT ONT RÉUSSI (141)`

### 2. Tests de sécurité

Vérifie authentification, RBAC, CSRF, injections SQL, XSS, verrouillage anti-brute force, en-têtes de sécurité, robustesse, traçabilité.

```bash
cd C:\wamp64\www\StockMind-AI
php cli/test-security.php
```

Résultat attendu : `✔ SÉCURITÉ ET ROBUSTESSE CONFORMES (37 vérifications)`

### 3. Tests de performance

Vérifie les temps de réponse des endpoints critiques, stabilité sous requêtes consécutives, pagination bornée.

```bash
cd C:\wamp64\www\StockMind-AI
php cli/test-perf.php
```

Résultat attendu : `✔ TESTS DE PERFORMANCE CONFORMES (12 vérifications)`

### 4. Tests de services

Tests unitaires/intégration des services métier.

```bash
cd C:\wamp64\www\StockMind-AI
php cli/test-services.php
```

### 5. Smoke tests

Vérification rapide de l'état de base.

```bash
cd C:\wamp64\www\StockMind-AI
php cli/smoke-test.php
```

### 6. Balayage des écrans HTML

Vérifie, pour chaque page déclarée dans `app/routes.php`, le rendu ADMIN et le
cloisonnement des rôles. Le serveur doit être démarré.

```bash
php cli/screens.php http://127.0.0.1:8080
```

Résultat attendu : 63 écrans, 63/63 en 200 pour ADMIN, 63/63 en 401 sans
session et 47 refus 403 par rôle. L'option `--table` ajoute le tableau final
(écran, route, permission, rôles testés, vérifié).

### 7. Rapports PDF de pilotage

Les quatre tableaux de bord (`/dashboard/stock`, `/dashboard/purchases`,
`/dashboard/sales`, `/dashboard/analytics`) exposent un bouton
« Télécharger le PDF ». Les routes `/dashboard/{stock|purchases|sales|analytics}/pdf`
réutilisent la permission de l'écran et produisent un document A4 paginé avec
KPI, alertes et tableaux. Exemple :

```bash
curl -b cookies.txt -o rapport.pdf http://127.0.0.1:8080/dashboard/stock/pdf
file rapport.pdf   # PDF document, version 1.4
```

### 8. Contrôle de l'archive

```bash
php cli/package.php
php cli/package.php --check
```

`--check` refuse toute entrée interdite, tout fichier racine hors liste
blanche (`query`, `queryex`, `start`, brouillon…) et tout dossier `scratch/`
ou `tmp/`, dans l'archive comme dans l'espace de travail.

### Exécuter toutes les suites (recommandé avant mise en prod)

Dans un terminal avec le serveur démarré (dans un autre onglet/terminal) :

```bash
cd C:\wamp64\www\StockMind-AI
php cli/smoke-test.php && php cli/test-services.php \
  && php cli/e2e.php && php cli/screens.php http://127.0.0.1:8080 \
  && php cli/test-security.php && php cli/test-perf.php
```

**Code de sortie** : `0` signifie succès (toutes les vérifications passent).

## Sécurité

Les mesures de sécurité implémentées et validées :

- **Authentification** : Sessions sécurisées (HttpOnly, SameSite=Lax), mots de passe hashés avec bcrypt
- **RBAC** : Contrôle d'accès granulaire par rôles et permissions
- **Anti-brute force** : Verrouillage temporaire des comptes après échecs consécutifs
- **CSRF** : Protection sur toutes les requêtes mutantes avec vérification d'origine
- **SQL Injection** : Requêtes préparées avec placeholders uniques (PDO)
- **XSS** : Échappement systématique des données dans les vues
- **Headers de sécurité** : X-Content-Type-Options, X-Frame-Options (SAMEORIGIN), Referrer-Policy
- **Pagination bornée** : Limitation per_page (≤ 200)
- **Audit trail** : Traçabilité complète des actions sensibles
- **Soft delete** : Suppression logique des utilisateurs

## Performance

Seuils de performance validés (tests automatisés) :

- Endpoints critiques (dashboard, listings) : < 1000ms
- KPI analytics : < 1500ms
- Requêtes de listing (25 éléments) : généralement 25-60ms
- Stabilité : 10 requêtes consécutives sans échec
- Pagination correctement bornée

## Utilisation de l'application

### Interface web

1. Ouvrir [http://127.0.0.1:8080](http://127.0.0.1:8080)
2. Se connecter avec un des comptes de démonstration
3. Naviguer via la sidebar (Tableau de bord, Produits, Stock, Achats, Ventes, Entrepôts, Alertes, Analytique, IA, Administration, Paramètres)

### Principales fonctionnalités

- **Tableau de bord** : KPIs, graphiques (Chart.js), alertes critiques, tendances
- **Tableaux de bord par rôle** : `/dashboard/stock`, `/dashboard/purchases`, `/dashboard/sales`, `/dashboard/analytics` — alertes prioritaires en tête, KPI du périmètre, tableaux d'analyse, raccourcis vers l'écran métier
- **Matrice des permissions** : `/roles` présente les 7 rôles et les 129 permissions ; chaque colonne s'enregistre par rôle (`PUT /api/admin/roles/{id}/permissions`), le rôle ADMIN reste immuable
- **Catalogue** : Gestion produits, catégories, marques, fournisseurs, clients
- **Stock** : Niveaux, mouvements, emplacements, lots, réservations
- **Achats** : Demandes d'achat, bons de commande, réceptions
- **Ventes** : Devis, commandes clients, expéditions, livraisons
- **WMS** : Tâches de prélèvement/conditionnement, emplacements
- **Inventaire** : Sessions d'inventaire physique avec régularisation
- **Alertes** : Alertes automatiques (ruptures, surstocks, expirations, retards)
- **Analytique** : KPIs avancés, prévisions, classification ABC/XYZ
- **IA** : Copilote (question/réponse), détection d'anomalies, recommandations explicables, simulations
- **Administration** : Gestion utilisateurs/rôles/permissions, audit, paramètres système

## Maintenance et dépannage

### Problèmes courants

**Serveur ne démarre pas** : Vérifier que le port 8080 est libre (`netstat -ano | findstr :8080`)

**Erreurs DB** : Vérifier .env, que MySQL tourne, et exécuter `php cli/install.php` pour réinitialiser si besoin

**Sessions/cookies** : Vider le cache navigateur, vérifier que l'application tourne en HTTP (pas HTTPS) en dev

**Permissions** : S'assurer que PHP peut lire/écrire les logs (le cas échéant)

### Logs

L'application enregistre les logs via `App\Core\Logger`. En mode développement, les erreurs sont affichées (APP_DEBUG=true). En production, préférer APP_DEBUG=false.

## Où trouver les fichiers importants

| Fichier/Répertoire | Utilisation |
|---|---|
| `docs/GUIDE.md` | **Ce guide complet** (à lire en premier) |
| `docs/INTERFACE.md` | Spécifications d'interface, design system, tokens CSS |
| `README.md` | Vue d'ensemble rapide du projet |
| `cli/install.php` | Installation initiale (schéma + seed) |
| `cli/e2e.php` | Suite de tests bout-en-bout (70 tests) |
| `cli/test-security.php` | Suite de tests sécurité (37 vérifications) |
| `cli/test-perf.php` | Suite de tests performance (12 vérifications) |
| `cli/test-services.php` | Tests des services métier |
| `cli/smoke-test.php` | Smoke tests rapides |
| `cli/dev-server.php` | Routeur pour serveur PHP intégré |
| `cli/backup.php` | Sauvegarde / restauration de la base |
| `cli/package.php` | Constitution du livrable (archive sans .env ni journal) |
| `cli/openapi.php` | Génération de la spécification OpenAPI |
| `docs/DEPLOYMENT.md` | Déploiement Linux, HTTPS, sauvegardes, CI/CD |
| `tests/` | Tests PHPUnit (voir `phpunit.xml`) |
| `.env` | Configuration (DB, app, sécurité) |
| `database/schema.sql` | Schéma complet de la base de données |
| `app/routes.php` | Définition de toutes les routes |
| `public/index.php` | Point d'entrée unique (front controller) |

## Comment tester en local

### Étape 1 : Démarrer le serveur

Dans un terminal :

```bash
cd C:\wamp64\www\StockMind-AI
php -S 127.0.0.1:8080 -t public cli/dev-server.php
```

Laisser ce terminal tourner.

### Étape 2 : Lancer les tests (nouveau terminal)

Dans un second terminal :

```bash
cd C:\wamp64\www\StockMind-AI
# Tests de sécurité
php cli/test-security.php

# Tests de performance
php cli/test-perf.php

# Tests bout-en-bout (complet)
php cli/e2e.php
```

Tous doivent retourner un code 0 (succès). Les messages de synthèse confirment le passage.

### Étape 3 : Tester l'interface manuellement

- Ouvrir [http://127.0.0.1:8080](http://127.0.0.1:8080)
- Se connecter avec un compte de démonstration (mot de passe défini lors de l'installation ou communiqué hors document). Les comptes à mot de passe initial doivent obligatoirement le modifier à la première connexion.
- Parcourir quelques pages (Dashboard, Produits, Stock, Alertes)
- Vérifier que les graphiques s'affichent (Chart.js)

**Le projet est complet, testé et prêt à être utilisé.**
