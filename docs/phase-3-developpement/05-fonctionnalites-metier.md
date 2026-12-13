# 3.5 — Développer les fonctionnalités métier

**Projet :** StockMind AI
**Date :** 13 décembre 2026
**Périmètre :** fonctionnalités métier, intégration entre domaines, preuves de
vérification.

## But

Cette sous-phase couvre le développement et l'intégration des fonctionnalités
métier du produit. Le cahier des charges ne fixe pas une liste de quatre
fonctionnalités : il décrit 45 exigences regroupées en domaines. Les étapes
3.5.1 à 3.5.4 reprennent donc les quatre chaînes de valeur principales, puis
3.5.5 traite les fonctions complémentaires et 3.5.6 l'intégration globale.

Le code de ces fonctionnalités existait déjà dans les phases techniques
précédentes. Cette sous-phase vérifie qu'il répond aux exigences, qu'il est
relié de bout en bout et qu'il reste couvert par les tests.

## Correspondance avec le cahier des charges

| Étape | Fonctionnalité | Exigences | État |
| --- | --- | --- | --- |
| 3.5.1 | Stock et traçabilité | RF-01 à RF-13 | Livré |
| 3.5.2 | Achats et réception | RF-14, RF-20 à RF-24 | Livré |
| 3.5.3 | Ventes, retours et livraison | RF-17, RF-18, RF-25 à RF-30 | Livré |
| 3.5.4 | Inventaire et WMS | RF-10 à RF-19, RF-31 à RF-33 | Livré |
| 3.5.5 | Fonctions complémentaires | RF-34 à RF-45, F1, F2 | Livré |
| 3.5.6 | Intégration globale | Toutes les chaînes | Livré |

## 3.5.1 Stock et traçabilité

### Règles développées

- Le stock physique, réservé, bloqué, disponible, prélevable et en transit sont
  distingués.
- Toute quantité change par un mouvement écrit par `StockService`.
- Un mouvement porte le produit, le lot ou la série éventuelle, les
  emplacements source et destination, la quantité avant et après, l'utilisateur,
  la date, le document d'origine et le motif.
- Une sortie supérieure au disponible est refusée en 409.
- Un ajustement sans motif est refusé en 422.
- Une réservation est plafonnée au disponible et idempotente.
- Un transfert écrit deux mouvements liés : sortie source, entrée destination.
- Un blocage qualité retire la quantité du prélevable ; un déblocage la remet.

### Code et interfaces

| Élément | Fichier |
| --- | --- |
| Primitive de mouvement, ajustement, transfert, réservation, blocage | `app/Services/StockService.php` |
| Contrôleur stock | `app/Modules/InventoryController.php` |
| Écrans stock et mouvements | `app/views/inventory/index.php`, `app/views/operations/list.php` |
| Routes principales | `GET /api/stock/items`, `POST /api/stock/adjust`, `POST /api/stock/transfer`, `POST /api/stock/reserve`, `POST /api/stock/block` |

### Preuves

- `php cli/test-services.php` : disponibilité, entrée, refus de sortie, motif
  obligatoire, réservation et libération, blocage et déblocage, rollback,
  traçabilité complète.
- `php cli/e2e.php` : ajustement accepté, ajustement sans motif en 422, sortie
  impossible en 409, blocage et déblocage qualité.
- `vendor/bin/phpunit` : tests du socle et du schéma.

## 3.5.2 Achats et réception

### Règles développées

- Une demande d'achat est créée avec ses lignes et son motif.
- Une demande passe par une approbation ou un rejet motivé.
- Une demande approuvée devient une commande fournisseur.
- Une commande peut être reçue en totalité ou en partie.
- Les quantités reçues, acceptées, rejetées et les écarts sont enregistrés.
- Seule la quantité conforme entre en stock.
- Une commande déjà reçue ne peut pas être reçue une seconde fois.
- Le score fournisseur est calculé, historisé et expliqué par critère.

### Code et interfaces

| Élément | Fichier |
| --- | --- |
| Cycle achat, réception, score | `app/Services/PurchasingService.php` |
| Contrôleur achats | `app/Modules/FlowController.php` |
| Écran achats, fiche de score | `app/views/purchasing/index.php`, `app/views/suppliers/` |
| Routes principales | `POST /api/purchasing/requests`, `POST /api/purchasing/requests/{id}/decide`, `POST /api/purchasing/orders`, `POST /api/purchasing/orders/{id}/receive`, `POST /api/purchasing/suppliers/{id}/score` |

### Preuves

- `php cli/test-services.php` : création et approbation d'une commande,
  réception avec écart qualité et mise en stock, score fournisseur.
- `php cli/e2e.php` : demande → approbation → commande → réception → stock.
- `php cli/e2e.php` : refus du recalcul de score au rôle Ventes (403).

## 3.5.3 Ventes, retours et livraison

### Règles développées

- Une commande client vérifie la disponibilité commercialisable.
- Le stock est réservé à la création, de façon idempotente.
- Si le stock manque, la commande est partielle et un reliquat est créé.
- Une tâche de prélèvement est générée pour la quantité réservée.
- Le prélèvement écrit un mouvement réel.
- L'expédition écrit les mouvements de sortie et crée la livraison.
- La confirmation de livraison clôture la commande.
- Un retour suit le circuit demandé → reçu → inspecté → traité.
- Le traitement décide ligne par ligne : remise en stock, rebut ou avoir.
- Seule la quantité acceptée est remise en stock.
- Un retour clos ne peut plus être retraité (409).

### Code et interfaces

| Élément | Fichier |
| --- | --- |
| Cycle vente, réservation, expédition, retour | `app/Services/SalesService.php` |
| Allocation et tâche de prélèvement | `app/Services/WmsService.php` |
| Contrôleur ventes | `app/Modules/FlowController.php` |
| Écrans ventes, livraisons, retours | `app/views/sales/index.php`, `app/views/deliveries/index.php`, `app/views/returns/index.php` |
| Routes principales | `POST /api/sales/orders`, `POST /api/sales/orders/{id}/reserve`, `POST /api/sales/orders/{id}/ship`, `POST /api/sales/deliveries/{id}/confirm`, `POST /api/sales/returns/{id}/process` |

### Preuves

- `php cli/test-services.php` : commande avec vérification de disponibilité,
  réservation puis expédition avec mouvements, retour reçu puis traité.
- `php cli/e2e.php` : commande → réservation idempotente → tâche → prélèvement
  → clôture → expédition → livraison → confirmation.
- `php cli/e2e.php` : page retours, transitions selon le rôle, refus 403.

## 3.5.4 Inventaire et WMS

### Règles développées

- Une campagne d'inventaire peut être complète, tournante, ponctuelle, ABC ou
  à l'aveugle.
- L'ouverture fige le stock théorique.
- Les comptages sont saisis ligne par ligne.
- La validation écrit les mouvements de régularisation avec un motif.
- Une campagne validée ou annulée n'accepte plus de comptage.
- L'inventaire à l'aveugle masque le stock théorique au compteur.
- L'allocation suit le FEFO ; un lot expiré n'est pas allouable.
- Les tâches d'entrepôt sont créées, assignées, démarrées, exécutées et
  clôturées.
- Une ligne validée écrit un mouvement réel et une quantité manquante est
  enregistrée.
- Le réapprovisionnement de picking et le cross-docking sont proposés.

### Code et interfaces

| Élément | Fichier |
| --- | --- |
| Campagnes, comptages, validation | `app/Modules/InventoryController.php` |
| FEFO, tâches, réappro, cross-docking | `app/Services/WmsService.php` |
| Écrans inventaires et tâches | `app/views/inventories/index.php`, `app/views/operations/tasks.php` |
| Routes principales | `POST /api/inventories`, `POST /api/inventories/{id}/count`, `POST /api/inventories/{id}/validate`, `POST /api/wms/lines/{lineId}/complete`, `GET /api/wms/replenishment`, `GET /api/wms/crossdock` |

### Preuves

- `php cli/test-services.php` : FEFO, file de tâches, réapprovisionnement,
  cross-docking.
- `php cli/e2e.php` : ouverture d'inventaire, génération des lignes, saisie,
  validation ; tâche assignée, démarrée, prélevée et clôturée.
- `php cli/e2e.php` : un magasinier ne peut pas s'auto-assigner une tâche (403).

## 3.5.5 Fonctionnalités secondaires

### Référentiels et administration

- Produits, variantes, codes-barres, catégories, marques, unités et conversions.
- Fournisseurs, clients, contacts, contrats et scorecards.
- Sites, entrepôts, zones, racks, emplacements.
- Lots et numéros de série.
- CRUD catalogue protégé par permission, validation 422 et audit.
- Utilisateurs, rôles, 129 permissions, matrice éditable, ADMIN immuable.
- Paramètres, audit, sécurité, santé, événements.
- Authentification, sessions, CSRF, anti-force brute, mot de passe provisoire.
- Exports CSV/Excel, rapports PDF, import produits.

### Analytique et intelligence

- KPI, tendances, ABC/XYZ, risque de rupture, surstock et valorisation.
- Prévisions de demande avec modèle local et Gemini facultatif.
- Détection d'anomalies et cycle d'investigation contrôlé.
- Recommandations justifiées et décisions à validation humaine.
- Simulations *what-if* et comparaison de 2 à 4 scénarios.
- Copilote conversationnel avec recherche documentaire.
- Alertes métier et catalogue d'événements.

### Preuves

- `php cli/test-services.php` : KPI, ABC/XYZ, risques, surstock, prévisions,
  anomalies, recommandations, simulations, RAG, copilote, alertes, événements,
  RBAC et audit.
- `php cli/test-security.php` : 37 vérifications de sécurité.
- `php cli/e2e.php` : administration, sécurité, audit, documents, exports.
- `php cli/screens.php` : 63 écrans contrôlés par rôle.

## 3.5.6 Intégration globale

Les domaines ne sont pas des silos. Les liens vérifiés sont les suivants :

```text
Demande d'achat
  → approbation
  → commande fournisseur
  → réception avec contrôle qualité
  → mouvement d'entrée
  → stock disponible
  → commande client
  → réservation réelle
  → tâche de prélèvement
  → mouvement de sortie
  → expédition et livraison
  → retour client
  → inspection et traitement
  → remise en stock ou rebut
```

Chaque étape passe par le service du domaine. Le contrôleur ne modifie jamais
une quantité et ne décide jamais d'une transition. Les événements métier,
l'audit et les alertes sont émis au fil du parcours.

### Contrats d'intégration

| Contrat | Mise en œuvre |
| --- | --- |
| Une seule porte pour le stock | `StockService::applyMovement()` |
| Réservation réelle et idempotente | `SalesService::reserveOrder()` |
| Allocation FEFO partagée | `WmsService::allocate()` |
| Réception qui alimente le stock | `PurchasingService::receiveOrder()` |
| Retour qui remet en stock | `SalesService::processReturn()` |
| Validation et erreurs métier | `Validator`, `BusinessException`, `ValidationException` |
| Permission avant traitement | `Router` + `Rbac` |
| Traçabilité | `Audit`, `EventBus`, `stock_movements` |

### Preuve de bout en bout

`php cli/e2e.php` exécute les parcours réels par HTTP, avec les rôles et les
permissions réelles :

- achat : demande, approbation, commande, réception et mise en stock ;
- vente : disponibilité, commande, réservation, tâche, prélèvement,
  expédition, livraison et confirmation ;
- stock : ajustement, blocage, déblocage, refus de sortie ;
- inventaire : ouverture, comptage et validation ;
- intelligence : copilote, prévisions, anomalies, recommandations,
  classification ABC/XYZ et simulation ;
- administration : rôles, sécurité, audit, paramètres et déconnexion.

Résultat observé le 13 décembre 2026 : **141/141 contrôles réussis**.

## Vérifications observées

| Contrôle | Commande | Résultat |
| --- | --- | --- |
| Tests unitaires et d'intégration | `vendor/bin/phpunit` | 95 tests, 233 assertions |
| Services métier | `php cli/test-services.php` | 36/36 |
| Parcours HTTP de bout en bout | `php cli/e2e.php` | 141/141 |
| Écrans et permissions | `php cli/screens.php` | 63/63 en 200, 47 refus par rôle |
| Sécurité | `php cli/test-security.php` | 37 vérifications |
| Performance | `php cli/test-perf.php` | 12 vérifications |
| Socle | `php cli/smoke-test.php` | 12/12 |
| Migrations | `php cli/migrate.php --check` | 0 en attente |

## Limites

- Aucun connecteur e-commerce, EDI ou mobile natif : ces fonctions sont hors
  MVP et classées « à venir » (F31 à F36).
- Le pilote d'e-mail par défaut est `log` ; aucun serveur SMTP authentifié
  n'est configuré.
- Aucun paiement en ligne : le domaine ne traite pas l'encaissement.
- Le staging n'est pas provisionné.
- L'IA enrichit l'analyse mais ne conditionne aucune fonction métier ; sans clé
  Gemini, le moteur local reste actif.
