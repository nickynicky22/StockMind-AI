# 5. Arborescence

## 5.1 Arborescence de navigation

La barre latérale est un partial unique, filtré par permission. Un groupe dont
aucune entrée n'est autorisée disparaît.

```
StockMind AI
├── Vue générale
│   └── Tableau de bord ........................ /dashboard
├── Opérations
│   ├── Stock .................................. /stock
│   ├── Mouvements ............................. /movements
│   ├── Entrepôts .............................. /warehouses
│   ├── Calendrier ............................. /calendar
│   ├── Inventaires ............................ /inventories
│   └── Tâches WMS ............................. /tasks
├── Approvisionnement
│   ├── Achats ................................. /purchases
│   └── Score fournisseurs ..................... /suppliers/scorecards
├── Ventes
│   ├── Commandes .............................. /sales
│   └── Livraisons ............................. /deliveries
├── Catalogue
│   ├── Produits ............................... /products
│   ├── Fournisseurs ........................... /suppliers
│   ├── Clients ................................ /customers
│   ├── Catégories ............................. /categories
│   ├── Marques ................................ /brands
│   └── Unités ................................. /units
├── Référentiels
│   ├── Variantes .............................. /product-variants
│   ├── Conversions d'unités ................... /unit-conversions
│   ├── Lots ................................... /lots
│   ├── Numéros de série ....................... /serial-numbers
│   ├── Contacts ............................... /contacts
│   ├── Contrats fournisseurs .................. /supplier-contracts
│   ├── Sites .................................. /sites
│   ├── Zones .................................. /zones
│   ├── Racks .................................. /racks
│   ├── Emplacements ........................... /locations
│   └── Retours clients ........................ /returns
├── Analyse et intelligence
│   ├── Analytique ............................. /analytics
│   ├── Prévisions ............................. /forecasts
│   ├── Alertes ................................ /alerts
│   ├── Copilote IA ............................ /ai/copilot
│   ├── Recommandations IA ..................... /ai/recommendations
│   ├── Décisions IA ........................... /ai/decisions
│   ├── Simulations ............................ /ai/simulations
│   ├── Comparaison de scénarios ............... /ai/simulations/compare
│   ├── Anomalies .............................. /anomalies
│   ├── Documentation .......................... /documents
│   ├── Rapport stratégique IA ................. /reports/ai
│   └── Risques ................................ /risks
└── Administration
    ├── Utilisateurs ........................... /users
    ├── Rôles et permissions ................... /roles
    ├── Journal d'audit ........................ /audit
    ├── Sécurité ............................... /security
    ├── Santé .................................. /health
    ├── Événements ............................. /events
    ├── Paramètres ............................. /settings
    └── Mot de passe ........................... /settings/password
```

## 5.2 Tableaux de bord et rapports

| Écran | Route | Permission | PDF |
| --- | --- | --- | --- |
| Tableau de bord | `/dashboard` | `dashboard.view` | — |
| Pilotage des stocks | `/dashboard/stock` | `stock.view` | `/dashboard/stock/pdf` |
| Pilotage des achats | `/dashboard/purchases` | `purchases.view` | `/dashboard/purchases/pdf` |
| Pilotage des ventes | `/dashboard/sales` | `sales.view` | `/dashboard/sales/pdf` |
| Pilotage analytique | `/dashboard/analytics` | `analytics.view` | `/dashboard/analytics/pdf` |
| Fiche d'anomalie | `/anomalies/{id}` | `ai.anomaly_view` | — |
| Fiche fournisseur | `/suppliers/{id}/score` | `suppliers.view` | — |

## 5.3 Alias d'administration

Les alias suivants redirigent vers leur route courte (302) :
`/admin/roles`, `/admin/audit`, `/admin/security`, `/admin/health`,
`/admin/events`.

## 5.4 Arborescence API

Les 232 routes `/api` se regroupent ainsi :

```
/api
├── auth          login, logout, me, password, notifications, sessions
├── catalog       produits, variantes, catégories, marques, unités,
│                 fournisseurs, clients, contacts, contrats, entrepôts,
│                 sites, zones, racks, emplacements, lots, séries
├── stock         items, availability, adjust, transfer, block, unblock,
│                 reserve, release, movements
├── wms           tasks, assign, complete, replenishment, crossdock
├── purchasing    requests, decide, orders, receive, suppliers/{id}/score
├── sales         orders, reserve, ship, deliveries, returns
├── inventories   create, count, validate, cancel
├── analytics     kpis, trends, risks, abc-xyz, warehouses, suppliers
├── ai            copilot, forecasts, recommendations, decisions,
│                 simulate, simulations/compare, anomalies
├── alerts        liste, acquittement, résolution, scan
├── reports       ai, export
└── admin         users, roles, permissions, settings, audit, security,
                  health, events
```

## 5.5 Arborescence des fichiers

```
StockMind-AI/
├── app/
│   ├── Core/          Socle : Application, Router, Auth, Rbac, Database,
│   │                  QueryBuilder, Audit, EventBus, AlertEngine,
│   │                  Notification, Validation, exceptions
│   ├── Modules/       Contrôleurs HTTP (6)
│   ├── Services/      Règles métier (stock, WMS, ventes, achats,
│   │                  analytique, IA, PDF, export, import)
│   ├── Seeders/       Jeu de démonstration
│   ├── views/         Vues PHP (63 écrans)
│   └── routes.php     303 routes déclarées
├── bootstrap/         Autoloader PSR-4 et amorçage
├── cli/               Installation, tests, sauvegarde, archive, export
├── database/          schema.sql, scripts démo et production
├── docs/              Documentation (dont ce dossier)
├── public/            index.php, assets, openapi.json, dev/styleguide.html
├── storage/           Journaux, sauvegardes, temporaires
├── tests/             PHPUnit (unitaire et intégration)
└── dist/              Archive livrable
```

## 5.6 Règles de navigation

1. Une entrée de menu n'apparaît que si l'utilisateur porte la permission.
2. L'item actif porte trois indices : barre, teinte et graisse. Jamais la
   couleur seule.
3. La barre latérale se réduit en mode icônes sur desktop et devient un panneau
   sous 1024 px.
4. Le fil d'Ariane remplace la recherche globale sous 1024 px.
5. Le tableau de bord utilise le même partial : aucune copie figée du menu.
