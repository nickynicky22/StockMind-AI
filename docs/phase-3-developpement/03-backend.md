# 3.3 — Développer le backend

**Projet :** StockMind AI
**Date :** 11 décembre 2026
**Périmètre :** serveur PHP, logique métier, API REST, validation, erreurs,
permissions, sessions et services transactionnels.

## But

Le backend existait déjà. Cette sous-phase vérifie chaque étape sur le code
réel, corrige les manques et documente les preuves. Les ajouts principaux sont
le service d'e-mail, la réinitialisation de mot de passe et l'expiration des
sessions par inactivité.

## 3.3.1 Configurer le backend

| Élément | Fichier | Rôle |
| --- | --- | --- |
| Point d'entrée | `public/index.php` | Charge l'autoload, démarre l'application |
| Amorçage | `app/Core/Application.php` | Configuration, erreurs, session, routes, envoi |
| Configuration | `app/Core/Config.php`, `.env` | Valeurs par défaut et surcharge par environnement |
| Routeur | `app/Core/Router.php` | Routes REST, permissions, CSRF, paramètres |
| Base de données | `app/Core/Database.php`, `database/schema.sql` | PDO, transactions, 65 tables |
| Modules | `app/Modules/` | 7 contrôleurs : Auth, Admin, Catalogue, Stock, Flux, IA, Dashboard |
| Services | `app/Services/` | 15 classes métier, dont 2 ajoutées ici |

Le schéma contient 65 tables. Les scripts `cli/install.php --schema` et
`--seed` installent la base de développement et le jeu de démonstration.

## 3.3.2 Développer la logique métier

| Domaine | Service | Responsabilités |
| --- | --- | --- |
| Stock | `StockService` | mouvements, réservations, valorisation, disponibilité |
| Achats | `PurchasingService` | commandes, réceptions, coûts, score fournisseur |
| Ventes | `SalesService` | commandes, livraisons, retours, réservations |
| Entreposage | `WmsService` | tâches PUTAWAY, PICK, PACK, SHIP, inventaires |
| Analytique | `AnalyticsService` | KPI, tendances, risques de rupture |
| Import/export | `ProductImportService`, `ExportService` | CSV produits, exports |
| Documents | `PdfReportService`, `AiReportService` | rapports PDF et rapports IA |
| Intelligence | `IntelligenceEngine`, `CopilotService` | prévisions, anomalies, recommandations |
| Messagerie | `MailService` | e-mails transactionnels, pilotes log et mail |
| Comptes | `PasswordResetService` | jetons de réinitialisation, expiration, usage unique |

Les règles métier lèvent `BusinessException` avec un statut HTTP précis. Les
contrôleurs ne contiennent pas les calculs de stock : ils délèguent aux services.

## 3.3.3 Développer les API

- 240 routes `/api`, toutes en JSON.
- Méthodes REST : `GET`, `POST`, `PUT`, `PATCH`, `DELETE`.
- Réponses normalisées : `{success, data, meta, message}` ou `{success:false, error}`.
- Pagination par `page`, `per_page`, `meta.total_pages`.
- Filtres par requête, recherche plein texte simple, tri contrôlé.
- Export CSV/Excel et rapports PDF.
- Documentation générée par `GET /api/docs` et `cli/openapi.php`.

Toutes les routes d'API sont authentifiées, sauf les routes publiques de santé,
de connexion et de réinitialisation.

## 3.3.4 Valider les données

`app/Core/Validator.php` fournit les règles suivantes :

`required`, `nullable`, `sometimes`, `string`, `integer`, `numeric`, `boolean`,
`email`, `url`, `date`, `array`, `min`, `max`, `size`, `in`, `same`, `regex`,
`password_strength`, `unique`, `exists`, `arrayof`.

La validation est appliquée côté serveur dans chaque contrôleur et dans le CRUD
générique (`CrudController`). Une erreur renvoie HTTP 422 avec le détail par
champ :

```json
{"success":false,"error":{"code":"VALIDATION_ERROR","details":{"sku":["..."]}}}
```

La politique de mot de passe est centralisée dans `PasswordPolicy`. Elle refuse
les mots courants, les variantes de l'identifiant et les mots de passe trop
courts. Elle s'applique à la création, au changement et à la réinitialisation.

## 3.3.5 Gérer les erreurs

| Type | Classe / mécanisme | Réponse |
| --- | --- | --- |
| Validation | `ValidationException` | 422 avec détails |
| Règle métier | `BusinessException` | 404 ou 409 avec message |
| Non authentifié | `Response::unauthorized` | 401 |
| Permission refusée | `Response::forbidden` | 403 |
| Ressource absente | `Response::notFound` | 404 |
| Conflit | `Response::conflict` | 409 |
| CSRF | `Response::error` | 419 |
| Base de données | `PDOException` | 500, détail masqué hors debug |
| Erreur inattendue | `Throwable` | 500, incident journalisé |

Les erreurs sont journalisées dans `storage/logs/application-YYYY-MM-DD.log`.
Les secrets sont masqués par `Logger`. En production, le détail technique n'est
jamais renvoyé au client.

## 3.3.6 Gérer les permissions

- Contrôle centralisé dans `Router::dispatch` avant l'appel du contrôleur.
- Convention `module.action` : `products.view`, `stock.adjust`, `users.reset_password`.
- Joker `*` et préfixes `products.*` supportés.
- Rôle `ADMIN` : toutes les permissions.
- Routes sans permission métier : seulement les routes personnelles
  (`/api/auth/me`, notifications, sessions, mot de passe) et la documentation.
- Chaque refus est audité par `Audit::denied`.
- Les boutons du frontend sont masqués, mais l'API revérifie toujours.

Vérification : 240 routes API, 226 protégées par une permission métier, 14 routes
personnelles authentifiées, 4 routes publiques (santé, connexion, mot de passe
oublié, réinitialisation). La suite E2E vérifie la matrice des rôles.

## 3.3.7 Gérer les sessions

| Mesure | Mise en œuvre |
| --- | --- |
| Cookie | `HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS |
| Fixation | `session_regenerate_id(true)` à la connexion |
| CSRF | jeton de session, en-tête ou champ `_csrf` |
| Verrouillage | 5 échecs, 15 minutes |
| Expiration | `SESSION_LIFETIME`, contrôle à chaque requête |
| Suivi | table `user_sessions`, dernière activité et expiration |
| Déconnexion | suppression de la session et de son enregistrement |
| Réinitialisation | toutes les sessions du compte sont fermées |

L'expiration par inactivité est contrôlée dans `Auth::user()`. La dernière
activité est aussi mise à jour en base au plus une fois par minute pour limiter
les écritures.

## 3.3.8 Développer les services

### E-mails

`App\Services\MailService` accepte deux pilotes :

- `log` (défaut) : écrit un fichier `.eml` dans `storage/logs/mail/` ;
- `mail` : utilise la fonction `mail()` du serveur.

Le sujet et le nom d'affichage sont encodés en UTF-8. Les adresses sont
validées et les retours à la ligne sont retirés des en-têtes. Le corps n'est
pas écrit dans le journal applicatif.

### Réinitialisation de mot de passe

- `POST /api/auth/forgot-password` : réponse générique, aucune énumération ;
- jeton aléatoire de 32 octets, stocké en SHA-256 ;
- validité 60 minutes (`PASSWORD_RESET_TTL`) ;
- usage unique, une demande par minute et par compte ;
- `POST /api/auth/reset-password` : politique de mot de passe, puis fermeture
  de toutes les sessions ;
- page `/reset-password` avec les deux formulaires.

### Notifications

`App\Core\Notification` gère le canal `IN_APP` et délègue le canal `EMAIL` à
`MailService`. Les canaux `SMS` et `WEBHOOK` restent journalisés en attente d'un
fournisseur.

### Paiements

Aucun paiement en ligne n'est traité : le produit gère les commandes, les
factures et la valorisation, pas l'encaissement. Aucun service de paiement n'est
donc nécessaire. Cette absence est volontaire, pas un oubli.

## Vérifications observées

| Contrôle | Résultat |
| --- | --- |
| `php cli/e2e.php` | 141/141 |
| `php cli/test-security.php` | 37 vérifications conformes |
| `php cli/test-services.php` | 36/36 |
| `vendor/bin/phpunit` | 95 tests, 233 assertions |
| `php cli/screens.php` | 63/63 écrans en 200 |
| `composer analyse` | 0 erreur |
| Réinitialisation réelle | e-mail `.eml` créé, jeton accepté, connexion réussie |
| Réutilisation du jeton | HTTP 422 |
| Mot de passe courant refusé | HTTP 422 avec message de politique |
| Session expirée | HTTP 401 après `SESSION_LIFETIME` |
| Notification EMAIL | fichier `.eml` créé avec le sujet encodé |

## Limites

- Le pilote `mail` dépend du serveur local. Aucun connecteur SMTP authentifié
  n'est fourni : pour la production, brancher un fournisseur (Brevo, Mailgun,
  SES…) derrière `MailService`.
- Les canaux SMS et WEBHOOK restent des points d'extension.
- Aucun paiement en ligne n'est implémenté, conformément au périmètre.
- Le staging n'est pas provisionné.
