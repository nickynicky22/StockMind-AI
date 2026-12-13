# 3.4 — Développer la base de données

**Projet :** StockMind AI
**Date :** 11 décembre 2026
**Périmètre :** MySQL, schéma, relations, contraintes, migrations, requêtes,
index et données de test.

## But

La base existait déjà avec 64 tables métier et 3 vues ; la sous-phase 3.6 a ajouté `files`. Cette sous-phase vérifie les
structures, ajoute le versionnement des évolutions, mesure les index et
contrôle la création d'une base neuve.

## 3.4.1 Configurer la base

| Élément | Valeur |
| --- | --- |
| SGBD | MySQL 8.4 (MySQL 8.0 en CI) |
| Moteur | InnoDB |
| Jeu de caractères | `utf8mb4` |
| Collation des tables | `utf8mb4_0900_ai_ci` |
| Collation de la base | `utf8mb4_unicode_ci` |
| Base locale | `stockmind_ai` sur `127.0.0.1:3306` |
| Configuration | `.env` (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`) |

`php cli/install.php` crée la base si elle manque, applique le schéma, lance les
migrations et charge le jeu de démonstration. `php cli/install.php --reset`
repart d'une base vide. `php cli/backup.php` sauvegarde et vérifie une
restauration dans une base jetable.

## 3.4.2 Créer les tables

La source de vérité est `database/schema.sql` : 65 tables métier et 3 vues
analytiques. Le suivi des migrations ajoute la table `schema_migrations`, soit
66 tables dans une base à jour. Les scripts `stockmind_ai_demo.sql` et
`stockmind_ai_production.sql` ont été régénérés depuis ce schéma.

| Domaine | Tables |
| --- | --- |
| Sécurité | `users`, `roles`, `permissions`, `role_permissions`, `user_roles`, `user_sessions`, `password_resets`, `login_attempts`, `audit_log`, `settings` |
| Catalogue | `categories`, `brands`, `units`, `unit_conversions`, `products`, `product_variants`, `product_barcodes`, `lots`, `serial_numbers` |
| Tiers | `suppliers`, `customers`, `contacts`, `product_suppliers`, `supplier_contracts`, `supplier_scorecards` |
| Réseau | `sites`, `warehouses`, `zones`, `racks`, `locations` |
| Stock | `stock_items`, `stock_movements`, `stock_reservations`, `transfers`, `transfer_lines` |
| Achats | `purchase_requests`, `purchase_orders`, `goods_receipts` et leurs lignes |
| Ventes | `sales_orders`, `deliveries`, `customer_returns`, `backorders` et leurs lignes |
| WMS | `warehouse_tasks`, `warehouse_task_lines` |
| Inventaire | `inventories`, `inventory_lines` |
| Événements | `events`, `alerts`, `notifications` |
| Intelligence | `ai_conversations`, `ai_messages`, `ai_recommendations`, `ai_decisions`, `demand_forecasts`, `anomaly_detections`, `simulations`, `kpi_snapshots` |
| Documents | `documents`, `files` |

Les vues sont `v_stock_availability`, `v_expiring_stock` et
`v_supplier_performance`.

## 3.4.3 Créer les relations

La base contient 136 clés étrangères. Les chaînes principales sont :

```text
sites → warehouses → zones → racks → locations
categories / brands / units → products → product_variants / lots
suppliers → purchase_orders → goods_receipts → stock_movements
customers → sales_orders → deliveries → stock_movements
warehouse_tasks → warehouse_task_lines
ai_conversations → ai_messages
ai_recommendations → ai_decisions
```

Les règles de suppression sont choisies selon la dépendance :

- `CASCADE` pour une ligne fille qui n'a pas de sens sans son parent
  (`sales_order_lines`, `inventory_lines`, `ai_messages`) ;
- `RESTRICT` pour un référentiel encore utilisé (produit, entrepôt) ;
- `SET NULL` pour un auteur ou un document facultatif, afin de garder
  l'historique.

## 3.4.4 Définir les contraintes

| Contrainte | Mise en œuvre |
| --- | --- |
| Clé primaire | Toutes les tables en ont une (`BIGINT UNSIGNED` auto-incrémenté ou clé de liaison) |
| Unicité | Références de documents, SKU, code rôle, code permission, numéro de série, jeton de reset |
| Clés étrangères | 136 contraintes InnoDB vérifiées par le serveur |
| Valeurs fermées | `ENUM` pour les statuts, types, priorités et sévérités |
| Montants | `DECIMAL(15,2)` ou `DECIMAL(18,4)` |
| Quantités | `DECIMAL(18,4)` |
| Dates techniques | `DATETIME` en UTC |
| Intégrité métier | Stock non négatif, réservation plafonnée, document clôturé non modifiable, lot expiré non alloué |

Les règles qui dépendent de plusieurs tables sont contrôlées dans les services
et dans une transaction, pas seulement par un `CHECK` SQL.

## 3.4.5 Créer les migrations

Le dossier `database/migrations/` contient les évolutions versionnées. Le nom
suit `AAAAMMJJ_HHMMSS_description`.

| Fichier | Rôle |
| --- | --- |
| `20261211_000001_baseline.sql` | Baseline : inclut `schema.sql` sans le dupliquer |
| `20261211_000002_index_commandes_statut_date.php` | Index composites des commandes, migration conditionnelle |
| `20261213_000001_document_files.sql` | Table `files` des pièces jointes documentaires |

Commandes :

```bash
php cli/migrate.php            # applique les migrations en attente
php cli/migrate.php --status   # état, code 1 si une migration attend
php cli/migrate.php --check    # contrôle pour la CI
```

Fonctionnement :

- la table `schema_migrations` enregistre la version, l'empreinte SHA-256 et la date ;
- une migration déjà appliquée ne peut plus être modifiée : l'empreinte est vérifiée ;
- la baseline est marquée automatiquement sur une base déjà installée, sans rejouer le schéma ;
- sur une base vide, la baseline crée les 64 tables initiales et les 3 vues, puis les migrations suivantes s'appliquent ;
- `cli/install.php` applique les migrations après le schéma ; la CI lance `--check` après l'installation.

Les migrations sont forward-only. Une correction passe par une nouvelle
migration. MySQL valide implicitement le DDL : une migration doit donc rester
simple et idempotente quand c'est possible.

## 3.4.6 Développer les requêtes

- `Database` centralise PDO, les requêtes préparées, les transactions et le compteur de requêtes.
- Les valeurs passent toujours par des paramètres liés. Les noms de tables et de colonnes sont validés par `assertIdentifier()`.
- `QueryBuilder` gère les filtres, la recherche, le tri whitelisté et la pagination.
- La pagination est limitée entre 1 et 200 lignes par page.
- Les écritures métier utilisent `Database::transaction()` : rollback automatique sur exception.
- Les lectures complexes des tableaux de bord restent en SQL explicite, sans concaténation de valeurs.

## 3.4.7 Optimiser les données

État mesuré :

| Contrôle | Résultat |
| --- | --- |
| Index | 317 index, aucune table sans clé primaire |
| Index dupliqués | 0 |
| Clés étrangères non indexées | 0 |
| Pagination | `perPage` plafonné à 200 |
| Requêtes préparées | 100 % des valeurs |

Deux index simples ont été remplacés par des index composites :

| Table | Avant | Après |
| --- | --- | --- |
| `sales_orders` | `(status)` → `Using filesort` | `(status, order_date)` → `Backward index scan`, plus de tri temporaire |
| `purchase_orders` | `(status)` → `Using filesort` | `(status, order_date)` → `Backward index scan`, plus de tri temporaire |

Les colonnes `date` seules gardent leurs index dédiés. Les index de recherche
sur `stock_movements`, `audit_log`, `events`, `notifications` et
`demand_forecasts` couvrent déjà les filtres et les tris observés.

## 3.4.8 Préparer les données de test

Trois seeders créent un jeu fictif cohérent :

| Seeder | Contenu |
| --- | --- |
| `ReferenceSeeder` | 7 rôles, 129 permissions, 7 comptes, paramètres |
| `NetworkSeeder` | sites, entrepôts, zones, emplacements, fournisseurs, clients, produits |
| `OperationsSeeder` | 12 mois de mouvements, achats, ventes, retours, inventaires, alertes, prévisions |

Le jeu de démonstration contient environ 2 900 mouvements de stock, 950
commandes client, 190 commandes fournisseur et 1 030 événements. Les tests
PHP encapsulent leurs écritures dans une transaction annulée. Les suites HTTP
créent des documents réels et cohérents pour traverser tout le circuit. Un
compte temporaire de test de réinitialisation a été créé puis supprimé.

## Vérifications observées

| Contrôle | Résultat |
| --- | --- |
| `php cli/migrate.php --status` | 3 migrations appliquées, 0 en attente |
| `php cli/migrate.php --check` | code 0 |
| Base neuve `stockmind_migrate_test` | 66 tables, 3 vues, 3 migrations, seconde exécution : 0 |
| `EXPLAIN` commandes filtrées par statut | index composite utilisé, aucun `filesort` |
| Index dupliqués | 0 |
| `php cli/install.php --schema` | OK |
| Import du dump de production | 66 tables, 3 vues, 1 compte admin |
| Import du dump de démonstration | 66 tables, 3 vues, 7 comptes |
| `vendor/bin/phpunit` | 95 tests, 233 assertions |

## Limites

- Les migrations sont forward-only, sans `down`.
- Le DDL MySQL n'est pas transactionnel : une migration interrompue doit être reprise ou corrigée par une nouvelle migration.
- Le découpage SQL accepte les instructions simples séparées par `;` en fin de ligne. Les routines complexes avec `DELIMITER` ne sont pas prises en charge.
- La restauration est vérifiée dans une base jetable, mais aucun exercice de reprise après sinistre n'a été réalisé sur un serveur réel.
