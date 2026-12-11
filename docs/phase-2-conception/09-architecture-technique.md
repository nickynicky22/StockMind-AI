# 9. Architecture technique

## 9.1 Vue d'ensemble

```
Navigateur (HTML/CSS/JS + Chart.js)
        │  HTTP, cookie de session, jeton CSRF
        ▼
Apache / Nginx / serveur PHP intégré
        │
        ▼
public/index.php  (contrôleur frontal unique)
        │
        ▼
Application (bootstrap, configuration)
        │
        ├── Router ......... route + permission
        ├── Auth ........... session, verrouillage, CSRF
        ├── Rbac ........... 7 rôles, 129 permissions
        ├── Middleware ..... sécurité, en-têtes, CORS/origine
        │
        ▼
Modules (6 contrôleurs HTTP)
        │  valide la forme, appelle un service
        ▼
Services métier
        ├── StockService
        ├── WmsService
        ├── SalesService
        ├── PurchasingService
        ├── AnalyticsService
        ├── Ai (AiProvider, GeminiProvider, CopilotService,
        │       IntelligenceEngine)
        ├── PdfReportService
        ├── ExportService
        └── ProductImportService
        │
        ▼
Core (Database PDO, QueryBuilder, Audit, EventBus,
      AlertEngine, Notification, Validation)
        │
        ▼
MySQL 8.4 / MariaDB 11.4
        ├── 63 tables
        └── 3 vues analytiques
```

## 9.2 Règles d'architecture

1. **Le contrôleur ne décide rien.** Il valide la forme, appelle un service,
   renvoie une réponse.
2. **Une règle métier vit dans un service.** Elle est testable hors HTTP et
   réutilisable par un job planifié.
3. **Un seul service modifie le stock.** `StockService` écrit les mouvements.
   Aucun autre composant ne change une quantité.
4. **Une erreur métier n'est pas une panne.** `BusinessException` sort en 404
   ou 409 avec un message exploitable. Seule une défaillance réelle produit un
   500, journalisé.
5. **La permission est vérifiée avant le contrôleur.** Le routeur applique la
   garde RBAC.
6. **La réponse est enveloppée.** `{success, data, meta}` ou
   `{success:false, error:{code,message,details}}`.
7. **Aucune dépendance obligatoire à un service externe.** Gemini est
   facultatif.

## 9.3 Flux d'une requête

1. `.htaccess` ou le routeur de développement envoie tout à `public/index.php`.
2. `bootstrap/app.php` charge l'autoloader, la configuration et les routes.
3. `Application` crée la requête, applique les en-têtes de sécurité.
4. `Router` résout la route, vérifie la session et la permission.
5. Le contrôleur valide l'entrée, appelle le service.
6. Le service ouvre une transaction si nécessaire.
7. `Response` renvoie le JSON, le HTML ou le PDF.
8. `Audit` et `EventBus` enregistrent l'action si elle est significative.

## 9.4 Composants du socle

| Composant | Rôle |
| --- | --- |
| `Application` | Amorçage, gestion centralisée des erreurs |
| `Router` | Déclaration, résolution, gardes RBAC |
| `Auth` | Session, verrouillage anti-force brute, CSRF |
| `Rbac` | Rôles, permissions, jokers, matrice |
| `Database` | PDO, requêtes préparées, transactions imbriquées |
| `QueryBuilder` | Filtres, recherche, tri, pagination |
| `Validation` | Règles de forme, erreurs 422 |
| `BusinessException` | Violation métier 409/404 |
| `ValidationException` | Erreurs de validation 422 |
| `Audit` | Journal horodaté, utilisateur, IP, diff |
| `EventBus` | Catalogue d'événements persistés |
| `AlertEngine` | 9 règles d'alerte |
| `Notification` | Notifications utilisateurs |

## 9.5 Services métier

| Service | Responsabilité |
| --- | --- |
| `StockService` | Intégrité des quantités, mouvements, réservations, blocages |
| `WmsService` | FEFO, tâches, réapprovisionnement, cross-docking |
| `SalesService` | Commande → réservation → expédition → retour |
| `PurchasingService` | Demande → commande → réception → score |
| `AnalyticsService` | KPI, ABC/XYZ, prévisions, anomalies, simulations |
| `CopilotService` | Intention, RAG documentaire, réponse |
| `IntelligenceEngine` | Recommandations, décisions, transitions d'anomalie |
| `PdfReportService` | Rapports A4 sans dépendance externe |
| `ExportService` | CSV / Excel |
| `ProductImportService` | Import de produits |

## 9.6 Contrôleurs

| Contrôleur | Périmètre |
| --- | --- |
| `AuthController` | Connexion, sessions, mot de passe, notifications |
| `CatalogController` | Référentiels et CRUD catalogue |
| `InventoryController` | Stock, mouvements, inventaires, WMS |
| `FlowController` | Achats et ventes |
| `IntelligenceController` | Analytique, IA, copilote, documents |
| `AdminController` | Utilisateurs, rôles, paramètres, audit |

## 9.7 Frontend

- Vues PHP côté serveur, servies par le routeur.
- CSS en 7 feuilles : jetons, base, structure, composants, utilitaires et deux
  feuilles de page.
- JavaScript vanilla organisé en `core/` et `ui/`.
- Chart.js local pour trois graphiques.
- Sprite SVG local de 90 icônes.
- Aucun CDN.

## 9.8 Base de données

- 63 tables, 3 vues.
- InnoDB, clés étrangères, index sur les colonnes de filtre et de jointure.
- Transactions pour toute opération multi-tables.
- Détail dans `11-schema-base-de-donnees.md`.

## 9.9 Services externes

| Service | Usage | Obligatoire |
| --- | --- | --- |
| Gemini API | Copilote, enrichissement des recommandations | Non |
| SMTP | Aucun envoi automatique dans le socle | Non |
| Aucun autre service | — | — |

Sans clé Gemini, le copilote répond en mode local à partir des KPI, des risques
et du stock réels. Toutes les fonctions analytiques restent actives.

## 9.10 Déploiement

| Élément | Choix |
| --- | --- |
| Serveur | Linux, Apache ou Nginx |
| PHP | 8.1 minimum, 8.3 conseillé |
| Base | MySQL 8.4 |
| HTTPS | Let's Encrypt |
| Sauvegarde | `cli/backup.php`, quotidienne, externalisée |
| CI | GitHub Actions, 7 suites |
| Livrable | `dist/stockmind-ai.zip` |

Voir `docs/DEPLOYMENT.md`.

## 9.11 Limites de l'architecture

- Pas de file de messages : les traitements longs sont synchrones.
- Pas de cache distribué.
- Une seule base, pas de réplication.
- Pas d'API versionnée formellement (`/api` sans `/v1`).
- Pas de multi-tenant natif.

Ces limites sont acceptables pour une PME à un ou trois entrepôts. Elles
deviennent bloquantes pour un grand compte ou un éditeur SaaS multi-clients.
