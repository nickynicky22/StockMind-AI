<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/assets/img/brand/logo-horizontal-sombre.png">
    <img src="public/assets/img/brand/logo-horizontal-clair.png" alt="StockMind AI — Gestion de stock intelligente" width="420">
  </picture>
</p>

# StockMind AI — Plateforme intelligente de gestion des stocks et Supply Chain

![CI](https://github.com/nickynicky22/StockMind-AI/actions/workflows/ci.yml/badge.svg)
![Version](https://img.shields.io/github/v/tag/nickynicky22/StockMind-AI)
![Licence](https://img.shields.io/github/license/nickynicky22/StockMind-AI)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4)
![MySQL](https://img.shields.io/badge/MySQL-8.4-4479A1)

Plateforme intégrée couvrant le cycle complet des stocks et de la chaîne
logistique : référentiels, entrepôts, mouvements, achats, ventes, traçabilité,
analytique et intelligence artificielle.

- **Backend** : PHP 8.1+ (aucun framework), architecture modulaire maison
- **Base de données** : MySQL 8.4 (cible testée) ; MariaDB 11.4 testé lors d'une campagne antérieure
- **API** : REST / JSON, authentification par session + RBAC (129 permissions)
- **Frontend** : HTML5 / CSS3 / JavaScript Vanilla, Chart.js — écrans métier servis par le routeur (voir `docs/INTERFACE.md`)
- **IA** : Gemini API derrière un fournisseur d'IA agnostique, avec moteur local de repli

### Identité visuelle

- **Logos** : `public/assets/img/brand/logo-horizontal-clair.*` (texte sombre, fonds clairs), `logo-horizontal-sombre.*` (texte blanc, fonds sombres), `logo-vertical.*` (symbole, nom et devise « Gestion de stock intelligente »). Le symbole de référence est `logo-symbole.svg` ; l'icône d'application est `app-icon.svg` avec ses exports PNG 1024, 512 et 192.
- **Barre latérale** : logo horizontal clair en thème clair, version fond sombre en thème sombre, cube seul en mode replié.
- **Connexion** : logo horizontal blanc en haut du panneau gauche, logo horizontal clair sur la carte mobile, visuel d'accueil `illustrations/accueil.*`.
- **Application** : 19 illustrations WebP + PNG dans `public/assets/img/illustrations/` pour les états vides, en-têtes de tableau de bord, module IA, pages 404 et 500, alertes, mouvements, commandes et fiches clients/fournisseurs, complétées par 3 SVG pour l'inscription (`inscription.svg`), la réinitialisation du mot de passe (`reinitialisation-mot-de-passe.svg`) et l'en-tête de la fiche produit (`fiche-produit.svg`). Les emplacements exacts sont décrits dans `documentation/identite_visuelle.md` et `documentation/plan_illustrations.md`. Les neuf anciens SVG historiques (`login-hero.svg`, `dashboard-flux.svg`, `etat-vide-produits.svg`, `etat-vide-ventes.svg`, `etat-vide-mouvements.svg`, `ia-assistant.svg`, `error-404.svg`, `error-403.svg`, `chargement.svg`) ont été supprimés ; le chargement du tableau de bord est un SVG inline.
- **Documentation** : le logo vertical est présenté dans `documentation/identite_visuelle.md`.

---

## Aperçu

| Tableau de bord | Copilote IA |
| --- | --- |
| ![Tableau de bord](docs/screenshots/dashboard.png) | ![Copilote IA](docs/screenshots/copilot.png) |
| **Briefing IA du jour** | **Explication d'un graphique** |
| ![Briefing IA](docs/screenshots/briefing-ia.png) | ![Explication IA](docs/screenshots/explain-ia.png) |
| **Rapport stratégique IA** | **Santé applicative** |
| ![Rapport IA](docs/screenshots/report-ia.png) | ![Santé](docs/screenshots/health.png) |

Autres captures dans `docs/screenshots/` : fiche produit avec conseils IA
(`product-ia.png`), thème sombre (`dashboard-dark.png`, `explain-dark.png`),
mobile (`dashboard-mobile.png`, `briefing-mobile.png`, `product-mobile-dark.png`),
stock, achats, ventes, WMS, recommandations IA, alertes, utilisateurs, documents.

### Fonctionnalités IA

| Fonction | Écran | Comportement |
| --- | --- | --- |
| Copilote conversationnel | `/ai/copilot` | Question en langage naturel, historique, réponse construite sur les données réelles et la documentation interne ; sources affichées |
| Explication des graphiques | Tableau de bord, `/reports/ai` | Bouton « ✦ Expliquer » : ce que montre le graphique, la tendance, les causes probables, les actions, avec les chiffres et leur source |
| Briefing quotidien | Tableau de bord, copilote | 5 à 8 points clés du jour (alertes, ruptures, retards, KPI), synthèse rédigée par Gemini |
| Suggestions proactives | Tableau de bord, fiche produit | Actions prioritaires avec lien direct vers la page concernée |
| Recommandations | `/ai/recommendations` | Suggestions justifiées, avec confiance et impact estimé ; les actions à fort impact créent une décision à valider |
| Rapport stratégique | `/reports/ai` | Rapport exécutif sur les stocks immobilisés, les retards fournisseurs et les ruptures probables |
| Prévisions et anomalies | `/forecasts`, `/risks`, `/anomalies` | Jours de stock restants, prévision de demande, détection d'anomalies, cycle d'investigation |
| Simulations | `/ai/simulations` | Scénarios *what-if* (demande, délai fournisseur) et comparaison côte à côte |
| Export de l'analyse | `/reports/ai` | Rapport texte, PDF et impression |
| Santé de l'IA | `/health` | Fournisseur actif, modèle et dernier contrôle |

Sans clé Gemini, ces écrans restent utilisables : un moteur analytique local
prend le relais, et l'écran de santé le signale.

### Comment l'IA lit les données

L'IA n'a jamais de SQL libre. Elle appelle des outils de données en lecture
seule (produits, stock, mouvements, achats, fournisseurs, ventes, entrepôts,
alertes, utilisateurs, anomalies), chacun protégé par une permission. Chaque
réponse chiffrée cite la date et la source (« stock actuel : 12 unités,
seuil 20 »). Si une donnée manque, l'IA le dit. Un magasinier n'obtient pas les
données réservées à la direction.

Garde-fous : délai borné, deux tentatives sur erreur passagère, limitation à
20 demandes par minute et par utilisateur, repli local calculé sur les données
quand Gemini est indisponible.

Détail complet : [`docs/IA.md`](docs/IA.md).

---

## 1. Démarrage rapide

### Prérequis

| Outil | Version minimale |
| --- | --- |
| PHP | 8.1 (8.3 conseillé) |
| Extensions PHP | `pdo`, `pdo_mysql`, `json`, `mbstring`, `curl`, `openssl` |
| SGBD cible | MySQL 8.4 (testé) ; MariaDB 11.4 testé lors d'une campagne antérieure — démarré et accessible (WAMP64, Laragon, MAMP…) |
| Client | Apache, Nginx ou le serveur intégré de PHP |

### Installation

```bash
# 1. Configuration
cp .env.example .env
#    Renseigner DB_USERNAME / DB_PASSWORD, puis GEMINI_API_KEY (optionnelle)
#    Modèle conseillé : GEMINI_MODEL=gemini-3.5-flash-lite
#    Sous Windows/WAMP, garder AI_CA_BUNDLE=storage/certs/cacert.pem

# 2. Création du schéma et chargement du jeu de démonstration
php cli/install.php

# 3. Diagnostic (doit afficher 12/12)
php cli/smoke-test.php

# 4. Lancement
php -S 127.0.0.1:8080 -t public cli/dev-server.php
```

L'API répond alors sur `http://127.0.0.1:8080/api/health`.
Sous WAMP64, Apache sert directement `http://localhost/StockMind-AI/public`.

### Configuration de l'IA (Gemini)

1. Créer une clé sur [Google AI Studio](https://aistudio.google.com/apikey).
2. La placer dans `.env` : `GEMINI_API_KEY=…` et `AI_ENABLED=true`.
3. Vérifier que `GEMINI_MODEL=gemini-3.5-flash-lite`.
4. Sous Windows/WAMP, garder `AI_CA_BUNDLE=storage/certs/cacert.pem` :
   ce bundle d'autorités permet à curl de vérifier le certificat HTTPS de
   Gemini. La vérification TLS reste active.
5. Ouvrir `/health` : la ligne « Moteur IA » doit afficher
   `Gemini (gemini-3.5-flash-lite)`.

Sans clé, laisser `GEMINI_API_KEY` vide : le moteur local prend le relais.

### Comptes de démonstration (environnement local uniquement)

> **Ces identifiants ne valent que pour un poste de démonstration locale.**
> Sur toute autre installation, lisez le mot de passe provisoire affiché par
> `php cli/install.php` à la fin de l'installation, puis changez-le à la
> première connexion : la plateforme bloque tout autre accès tant que ce
> n'est pas fait (réglage `SECURITY_FORCE_PASSWORD_CHANGE`).
>
> Mot de passe provisoire par défaut du jeu de démonstration : voir la sortie de
> `php cli/install.php`, ou `ReferenceSeeder::DEFAULT_PASSWORD` dans le code.
> Les tests locaux (`cli/*.php`) l'utilisent via leur propre constante.

Mot de passe commun du jeu de démonstration local : `Stockmind2026!`
(à changer sur toute installation qui n'est pas une démonstration).

| Identifiant | Rôle | Profil |
| --- | --- | --- |
| `admin` | ADMIN | Administration, rôles, permissions, audit |
| `direction` | DIRECTION | KPI, performances, risques, décisions |
| `stock` | STOCK_MANAGER | Stocks, mouvements, inventaires, ajustements |
| `magasinier` | WAREHOUSE_OPERATOR | Réception, rangement, picking, expédition |
| `achats` | PURCHASING | Demandes, commandes fournisseurs, réceptions |
| `commercial` | SALES | Commandes clients, réservations, livraisons, retours |
| `analyste` | ANALYST | Analyse, KPI, rapports, tendances |

---

## 2. Vérification

Sept suites, du socle jusqu'aux parcours utilisateur, aux contrôles de sécurité,
à la tenue sous charge légère et au rendu de tous les écrans.

```bash
php cli/smoke-test.php      # socle : PHP, connexion, schéma, vues, RBAC   (12 contrôles)
php cli/test-services.php   # services métier, en transaction annulée       (36 tests)
php cli/e2e.php             # parcours réels via l'API HTTP                 (141 contrôles)
php cli/test-security.php   # OWASP, CSRF, en-têtes, mots de passe          (37 vérifications)
php cli/test-perf.php       # temps de réponse et robustesse                (12 vérifications)
php cli/screens.php         # 66 écrans : 200 ADMIN, 401 anonyme, 403 par rôle
php cli/migrate.php --check # aucune migration en attente
composer install            # outillage de test uniquement (PHPUnit)
./vendor/bin/phpunit        # tests unitaires et d'intégration              (118 tests, 290 assertions)
```

### Qualité du code

```bash
composer install            # outils PHP de développement (PHPUnit, PHPStan)
npm ci                      # outils frontend (ESLint, Prettier)
composer analyse            # PHPStan niveau 5 (0 erreur, 15 écarts en baseline)
npm run lint:js             # ESLint, 17 fichiers JavaScript
npm run format:check        # formatage Prettier
composer lint               # syntaxe des fichiers PHP du socle
```

La CI exécute ces contrôles dans le job « Qualité du code », avant les tests.
Voir `docs/phase-3-developpement/01-environnement.md` pour les versions, les
environnements local/test/staging et les conventions Git.

### Constituer le livrable

```bash
php cli/package.php                    # écrit dist/stockmind-ai.zip
php cli/package.php --out=chemin.zip   # écrit l'archive ailleurs
php cli/package.php --check            # relit l'archive et échoue si un
                                       # fichier interdit s'y trouve
```

L'archive ne contient ni `.env`, ni journal, ni sauvegarde, ni dépendance
installée (`vendor/`), ni sortie de test ; les modèles `.env.example` et
`.env.production.example`, eux, sont livrés. `--check` vérifie les entrées
interdites et la présence des fichiers obligatoires, avec un code de sortie
non nul en cas d'écart.

### Écrans livrés

**66 pages HTML** sont servies par le routeur et balayées par `cli/screens.php` :

- **Pilotage** : `/dashboard`, `/dashboard/stock`, `/dashboard/purchases`,
  `/dashboard/sales`, `/dashboard/analytics`, `/alerts`, `/analytics`, `/risks`
- **Catalogue et référentiels** : `/products`, `/products/form`, `/suppliers`,
  `/suppliers/scorecards`, `/suppliers/{id}/score`, `/customers`, `/categories`,
  `/brands`, `/units`, `/product-variants`, `/unit-conversions`, `/lots`,
  `/serial-numbers`, `/contacts`, `/supplier-contracts`, `/sites`, `/zones`,
  `/racks`, `/locations`, `/warehouses`
- **Stock et flux** : `/stock`, `/movements`, `/tasks`, `/inventories`,
  `/purchases`, `/sales`, `/deliveries`, `/returns`, `/calendar`
- **Intelligence** : `/forecasts`, `/ai/simulations`, `/ai/simulations/compare`,
  `/ai/recommendations`, `/ai/decisions`, `/ai/copilot`, `/anomalies`,
  `/anomalies/{id}`, `/documents`, `/reports/ai`
- **Administration** : `/users`, `/roles`, `/audit`, `/security`, `/health`,
  `/events`, `/settings`, `/settings/password`, avec leurs alias `/admin/*`

Le détail par écran, route, permission, rôles testés et état de vérification est
le tableau final de [docs/STATE.md](docs/STATE.md).

Chaque tableau de bord propose un bouton **« Télécharger le PDF »** :
`/dashboard/stock/pdf`, `/dashboard/purchases/pdf`, `/dashboard/sales/pdf` et
`/dashboard/analytics/pdf`, protégés par la même permission que l'écran. Le
rapport A4 reprend le titre, les KPI, les alertes et les tableaux, avec en-tête
répété et pagination ; il est produit sans dépendance externe
(`app/Services/PdfReportService.php`).

`cli/e2e.php` exige un serveur démarré :

```bash
php -S 127.0.0.1:8080 -t public cli/dev-server.php &
php cli/e2e.php http://127.0.0.1:8080
```

Il vérifie le cloisonnement des rôles (401/403), le cycle d'investigation des
anomalies et la comparaison de scénarios, puis déroule les parcours complets :
demande d'achat → approbation → commande → réception → mise en stock ; commande
client → réservation → prélèvement → expédition → livraison ; inventaire ;
copilote ; administration. Le balayage exhaustif des 66 pages est assuré par
`php cli/screens.php http://127.0.0.1:8080`.
Les suites se terminent par un code de sortie non nul en cas d'échec : elles
sont utilisables telles quelles en intégration continue.

Les tests **ne dégradent pas** la base de démonstration : les suites PHP
encapsulent leurs écritures dans une transaction annulée, et la suite HTTP
crée uniquement des documents réels cohérents (commandes, réceptions,
mouvements) — un parcours de bout en bout doit franchir les vraies étapes.

---

## 3. Architecture

```
app/
├── Core/                 Socle : routeur, requêtes, réponses, RBAC, audit, événements
│   ├── Application.php   Amorçage, gestion centralisée des erreurs
│   ├── Router.php        Déclaration et résolution des routes + gardes RBAC
│   ├── Auth.php          Sessions, verrouillage anti-force brute, CSRF
│   ├── Rbac.php          Rôles et permissions
│   ├── Database.php      PDO, requêtes préparées, transactions imbriquées
│   ├── QueryBuilder.php  Construction de requêtes (filtres, recherche, pagination)
│   ├── BusinessException.php  Violations métier → HTTP 404/409/422
│   ├── ValidationException.php Erreurs de validation → HTTP 422
│   ├── StockService…     (voir Services)
│   ├── AlertEngine.php   Règles d'alerte
│   ├── EventBus.php      Catalogue d'événements métier persistés
│   ├── Audit.php         Journal d'audit
│   └── Notification.php  Notifications utilisateurs
├── Modules/              Contrôleurs HTTP (aucune règle métier)
│   ├── AuthController.php         Authentification, sessions, notifications
│   ├── CatalogController.php      Référentiels (produits, tiers, entrepôts…)
│   ├── InventoryController.php    Stock, mouvements, inventaires, WMS
│   ├── FlowController.php         Achats et ventes (cycle documentaire)
│   ├── IntelligenceController.php Analytique, IA, copilote, documents
│   └── AdminController.php        Utilisateurs, rôles, paramètres, audit
├── Services/             Règles métier — le cœur du système
│   ├── StockService.php      Garant de l'intégrité des quantités
│   ├── WmsService.php        Allocation FEFO, tâches, réappro, cross-docking
│   ├── SalesService.php      Commande → réservation → expédition → retour
│   ├── PurchasingService.php Demande → commande → réception → scoring
│   ├── AnalyticsService.php  KPI, ABC/XYZ, prévisions, anomalies, simulations
│   └── Ai/
│       ├── AiProvider.php       Contrat du fournisseur d'IA
│       ├── GeminiProvider.php   Implémentation Gemini (REST)
│       ├── CopilotService.php   Copilote : intention, RAG, réponse
│       └── IntelligenceEngine.php Moteur local : recommandations, décisions
├── Seeders/              Jeu de démonstration (référentiels, réseau, opérations)
└── routes.php            322 routes déclarées avec leur permission requise

bootstrap/    Autoloader PSR-4 maison + amorçage commun (web et CLI)
cli/          install.php, smoke-test.php, test-services.php, e2e.php
database/     schema.sql — 66 tables (dont le suivi des migrations), 3 vues
              migrations/ — évolutions versionnées et baseline
public/       index.php — point d'entrée unique
storage/files/ Pièces jointes documentaires, hors du dossier public
storage/logs/ Journaux applicatifs
```

### Principes de conception

**Le contrôleur ne décide rien.** Il valide la forme de l'entrée, appelle un
service, renvoie la réponse. Toute règle métier vit dans `app/Services/`, ce
qui la rend testable hors HTTP et réutilisable par un job planifié.

**L'intégrité du stock appartient à un seul service.** `StockService` est le
seul composant autorisé à modifier une quantité : chaque mouvement écrit la
quantité avant/après, l'utilisateur, le document d'origine et son motif. Un
mouvement qui rendrait le stock négatif est refusé, pas corrigé.

**Une erreur métier n'est pas une panne.** Un refus motivé (stock
insuffisant, commande déjà expédiée) lève une `BusinessException` et sort en
`409` ou `404` avec un message exploitable ; seules les défaillances réelles
produisent un `500`, journalisé comme incident.

**Le stock affiché est celui qu'on peut réellement sortir.** La disponibilité
distingue la quantité physiquement présente de la quantité *prélevable* : une
zone de transit, de quarantaine ou de réception contient du stock bien réel qui
ne peut pas être promis à un client.

---

## 4. Domaines fonctionnels

| Domaine | Capacités |
| --- | --- |
| **Référentiels** | Produits, variantes, catégories, marques, unités et conversions, fournisseurs, contrats et contacts, clients, entrepôts, zones, racks, emplacements, lots, numéros de série — écrans de consultation et de saisie (création, modification, suppression) selon les droits du rôle |
| **Stock** | Disponibilité consolidée, valorisation, mouvements tracés, ajustements motivés, transferts, réservations, blocages qualité, seuils et réappro |
| **Entrepôt (WMS)** | Réception, rangement, allocation **FEFO**, tâches avec file d'attente et assignation, prélèvement, colisage, expédition, réapprovisionnement de la zone de picking, cross-docking |
| **Achats** | Demande d'achat, circuit d'approbation, commande fournisseur, réception avec contrôle qualité, écarts et rejets, scoring fournisseur explicable |
| **Ventes** | Commande client, vérification et réservation réelle du stock, reliquats, préparation, expédition, livraison, retours clients |
| **Inventaire** | Campagnes (complet, tournant, ponctuel, ABC, à l'aveugle), snapshot du stock théorique, saisie des comptages, écarts, validation et régularisation |
| **Traçabilité** | Chaque mouvement relie produit, quantité, emplacement source et destination, date, utilisateur, document d'origine et motif ; lots et péremptions inclus |
| **Analytique** | KPI, tendances, classification ABC/XYZ, analyse de risque de rupture, surstock et capital immobilisé, valorisation, performance des entrepôts et fournisseurs, instantanés historisés |
| **Intelligence** | Prévisions de demande, détection d'anomalies, recommandations justifiées, décisions soumises à validation humaine, simulations *what-if*, moteur d'alertes, copilote conversationnel, base documentaire |
| **Pilotage par rôle** | Tableaux de bord dédiés : stocks (`/dashboard/stock`), achats (`/dashboard/purchases`), ventes (`/dashboard/sales`), analytique (`/dashboard/analytics`) — alertes prioritaires, KPI du périmètre, tableaux d'analyse et raccourcis |
| **Administration** | Utilisateurs, rôles et permissions (matrice `/roles` éditable par rôle), paramètres système, journal d'audit, indicateurs de sécurité, santé applicative |

---

## 5. API REST

- **Base** : `/api`
- **Catalogue** : `GET /api/docs` décrit les 247 routes API (méthode, chemin,
  permission requise) depuis le routeur lui-même — cette description ne peut
  donc pas dériver du code. C'est le point de départ d'une future OpenAPI.
- **Authentification** : cookie de session `HttpOnly` + `SameSite=Lax`
- **Autorisation** : chaque route porte la permission requise, vérifiée avant
  d'atteindre le contrôleur (`403` sinon, `401` sans session)
- **Pagination** : `?page=1&per_page=50`, métadonnées dans `meta`
- **Filtres** : `?status=`, `?warehouse_id=`, `?date_from=`, `?search=`…

### Format des réponses

```jsonc
// Succès
{ "success": true, "data": { … }, "message": "…" }

// Erreur
{ "success": false, "error": { "code": "VALIDATION_ERROR", "message": "…", "details": { … } } }
```

### Codes d'erreur

| Code HTTP | Signification |
| --- | --- |
| `400` | Requête mal formée |
| `401` | `UNAUTHENTICATED` — session absente ou expirée |
| `403` | `FORBIDDEN` — permission manquante |
| `404` | `NOT_FOUND` — ressource inexistante |
| `409` | `BUSINESS_RULE_VIOLATION` — état incompatible (stock insuffisant, document clôturé) |
| `422` | `VALIDATION_ERROR` / `INVALID_ARGUMENT` — données invalides |
| `500` | `SERVER_ERROR` — défaillance réelle, journalisée comme incident |

### Principaux points d'entrée

```
GET    /api/health                          Santé applicative

POST   /api/auth/login                      Connexion
GET    /api/auth/me                         Profil et permissions
POST   /api/auth/logout                     Déconnexion

GET    /api/dashboard                       Tableau de bord
GET    /api/analytics/kpis                  Indicateurs clés
GET    /api/analytics/risks                 Analyse des risques
POST   /api/analytics/abc-xyz               Classification ABC / XYZ

GET    /api/stock/items                     Stock consolidé
GET    /api/stock/availability/{productId}  Disponibilité détaillée
POST   /api/stock/adjust                    Ajustement motivé
POST   /api/stock/transfer                  Transfert entre emplacements

GET    /api/wms/tasks                       File des tâches d'entrepôt
POST   /api/wms/tasks/{id}/assign           Assignation (encadrement)
POST   /api/wms/lines/{lineId}/complete     Exécution d'une ligne
GET    /api/wms/replenishment               Besoins de réapprovisionnement
GET    /api/wms/crossdock                   Opportunités de cross-docking

POST   /api/purchasing/requests             Demande d'achat
POST   /api/purchasing/requests/{id}/decide Approbation ou rejet
POST   /api/purchasing/orders               Commande fournisseur
POST   /api/purchasing/orders/{id}/receive  Réception et contrôle

POST   /api/sales/orders                    Commande client
POST   /api/sales/orders/{id}/reserve       Réservation (idempotente)
POST   /api/sales/orders/{id}/ship          Expédition
POST   /api/sales/deliveries/{id}/confirm   Confirmation de livraison
POST   /api/sales/returns                   Retour client

POST   /api/inventories                     Ouvrir une campagne
POST   /api/inventories/{id}/count          Saisir un comptage
POST   /api/inventories/{id}/validate       Valider et régulariser

POST   /api/ai/copilot/ask                  Question au copilote
POST   /api/ai/forecasts/generate           Prévisions de demande
POST   /api/ai/recommendations/generate     Recommandations
POST   /api/ai/simulate                     Simulation what-if

GET    /api/admin/users                     Utilisateurs
PUT    /api/admin/roles/{id}/permissions    Permissions d'un rôle
GET    /api/admin/audit                     Journal d'audit
GET    /api/admin/security                  Indicateurs de sécurité
```

---

## 6. Intelligence artificielle

L'IA est isolée derrière `AiProvider`, ce qui rend le fournisseur
remplaçable sans toucher au métier.

- **Avec clé Gemini** (`GEMINI_API_KEY`) : assistance conversationnelle,
  interprétation des données et recommandations enrichies par le modèle.
- **Sans clé** : la plateforme reste pleinement opérationnelle. Le copilote
  répond en mode local à partir des analyses réelles (KPI, risques, stock) et
  toutes les fonctions analytiques — prévisions, anomalies, recommandations,
  simulations — sont actives. **Aucune fonctionnalité métier ne dépend de l'IA.**

Les recommandations sont explicables : chaque suggestion porte sa
justification, son niveau de confiance et son impact estimé. Les actions à
impact élevé créent une décision soumise à validation humaine.

---

## 7. Sécurité

- Mots de passe hachés (`password_hash` / `PASSWORD_DEFAULT`)
- Verrouillage temporaire du compte après échecs répétés de connexion
- Sessions révocables individuellement ; déconnexion invalidant la session
- Protection CSRF sur **toutes** les requêtes mutantes, pages et API
  (en-tête `X-CSRF-Token` ou `X-Requested-With`, en plus du contrôle d'origine)
- Politique de complexité des mots de passe et renouvellement obligatoire du
  mot de passe provisoire avant tout accès
- En-têtes de sécurité : Content-Security-Policy à nonce, Permissions-Policy,
  Referrer-Policy, X-Frame-Options, HSTS sous HTTPS
- Autorisation vérifiée par le routeur, avant tout traitement
- Requêtes SQL entièrement préparées ; identifiants de tables et colonnes validés
- Journal d'audit horodaté, avec utilisateur, IP et diff des valeurs modifiées
- Erreurs techniques masquées hors mode `APP_DEBUG`, incidents journalisés

---

## 8. Suite du projet

| Phase | État |
| --- | --- |
| 1 — Base de données (schéma, contraintes, index, vues) | Terminée |
| 2 — Backend PHP (architecture, RBAC, règles métier, API) | Terminée |
| 3 — Intelligence artificielle (fournisseur Gemini isolé, moteur local) | Terminée |
| 4 — Frontend (interfaces, formulaires, tableaux, graphiques Chart.js) | Terminée — 66 écrans, cycle d'anomalie complet, comparaison de scénarios, thème partagé |
| 5 — Intégration et qualité (parcours complets, sécurité, documentation) | Terminée — 7 suites, 66 écrans, 12/12 · 36/36 · 141 · 37 · 12 · 66/66 · 118 tests |
| 6 — Modèles d'IA propriétaires (Python) et déploiement | À venir |

Compatibilité SGBD vérifiée : import des deux scripts SQL et suites complètes
sur **MySQL 8.4** (testé sur base vide), et exécution historique sur
**MariaDB 11.4** testé lors d'une campagne antérieure. Les scripts n'utilisent
que des collations disponibles sur les deux serveurs (`utf8mb4_0900_ai_ci` pour
les tables, `utf8mb4_unicode_ci` pour la base).

Déploiement cible : serveur Linux, HTTPS, sauvegardes automatisées et
intégration continue exécutant les sept suites de tests.
Voir `docs/DEPLOYMENT.md` (Linux, HTTPS, sauvegardes, CI) et
`.github/workflows/ci.yml` (exécution automatique des tests).

---

## 9. Cadrage du projet

Le dossier `docs/phase-1-validation/` contient la phase « Idée et validation » :
problème, cible, analyse utilisateurs, étude de marché, proposition de valeur,
fonctionnalités et MVP, faisabilité, modèle économique, coûts et délais, plan
de validation. Lire d'abord `docs/phase-1-validation/00-index.md`.

Le dossier `docs/phase-2-conception/` contient la phase « Conception » : cahier
des charges, user stories, rôles et permissions, parcours, arborescence,
wireframes, maquettes, prototype, architecture, technologies, schéma de base,
API, règles métier, sécurité, tests et planning. Lire d'abord
`docs/phase-2-conception/00-index.md`.
