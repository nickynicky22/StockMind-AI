# 11. Schéma de base de données

## 11.1 Vue d'ensemble

- **SGBD :** MySQL 8.4 (MariaDB 11.4 vérifié).
- **Moteur :** InnoDB.
- **Jeu de caractères :** `utf8mb4`.
- **Collation des tables :** `utf8mb4_0900_ai_ci`.
- **Collation de la base :** `utf8mb4_unicode_ci`.
- **63 tables**, **3 vues analytiques**.
- Source de vérité : `database/schema.sql`.
- Scripts livrés : `database/stockmind_ai_demo.sql` et
  `database/stockmind_ai_production.sql`.

## 11.2 Domaines

### Socle et sécurité (9 tables)

`users`, `roles`, `permissions`, `role_permissions`, `user_roles`,
`user_sessions`, `login_attempts`, `audit_log`, `settings`.

Relations principales :
- `user_roles` relie `users` et `roles`.
- `role_permissions` relie `roles` et `permissions`.
- `user_sessions` porte le jeton de session et sa révocation.
- `login_attempts` porte le compteur de verrouillage.

### Catalogue (9 tables)

`categories`, `brands`, `units`, `unit_conversions`, `products`,
`product_variants`, `product_barcodes`, `lots`, `serial_numbers`.

Relations :
- `products` → `categories`, `brands`, `units`.
- `product_variants` → `products`.
- `product_barcodes` → `products`, `product_variants`.
- `lots` → `products`.
- `serial_numbers` → `products`, `lots`, `locations`, `customers`.

### Tiers (6 tables)

`suppliers`, `customers`, `contacts`, `product_suppliers`,
`supplier_contracts`, `supplier_scorecards`.

Relations :
- `contacts` → `suppliers` ou `customers` selon `owner_type`.
- `product_suppliers` relie produits et fournisseurs.
- `supplier_scorecards` porte l'historique des scores.

### Réseau logistique (5 tables)

`sites`, `warehouses`, `zones`, `racks`, `locations`.

Hiérarchie :
```
sites → warehouses → zones → racks → locations
```

### Stock (5 tables)

`stock_items`, `stock_movements`, `stock_reservations`, `transfers`,
`transfer_lines`.

Relations :
- `stock_items` est l'état courant par produit, entrepôt, emplacement et lot.
- `stock_movements` est le journal des variations.
- `stock_reservations` relie une commande et une quantité.
- `transfers` et `transfer_lines` portent les transferts.

### Inventaire (2 tables)

`inventories`, `inventory_lines`.

- `inventories` porte la campagne et son type.
- `inventory_lines` porte le stock théorique, le compté et l'écart.

### Achats (6 tables)

`purchase_requests`, `purchase_request_lines`, `purchase_orders`,
`purchase_order_lines`, `goods_receipts`, `goods_receipt_lines`.

Circuit :
```
purchase_requests → purchase_orders → goods_receipts → stock_movements
```

### Ventes (7 tables)

`sales_orders`, `sales_order_lines`, `backorders`, `deliveries`,
`delivery_lines`, `customer_returns`, `customer_return_lines`.

Circuit :
```
sales_orders → deliveries → stock_movements
sales_orders → backorders
customer_returns → customer_return_lines → stock_movements
```

### Entrepôt (2 tables)

`warehouse_tasks`, `warehouse_task_lines`.

- Une tâche porte le type, la priorité, l'assignation et l'état.
- Une ligne porte le produit, les emplacements et les quantités.

### Événements et alertes (3 tables)

`events`, `alerts`, `notifications`.

### Intelligence (6 tables)

`ai_conversations`, `ai_messages`, `ai_recommendations`, `ai_decisions`,
`demand_forecasts`, `anomaly_detections`.

Relations :
- `ai_messages` → `ai_conversations`.
- `ai_decisions` → `ai_recommendations`.
- `demand_forecasts` → `products`, `warehouses`.
- `anomaly_detections` → `products`, `warehouses`.

### Analytique (1 table)

`kpi_snapshots` : historique des indicateurs.

### Simulation (1 table)

`simulations` : scénarios, paramètres, résultats.

### Documents (1 table)

`documents` : base documentaire du copilote et pièces jointes.

## 11.3 Vues analytiques

| Vue | Contenu |
| --- | --- |
| `v_stock_availability` | Disponibilité par produit, entrepôt et emplacement |
| `v_expiring_stock` | Lots proches de la péremption ou expirés |
| `v_supplier_performance` | Performance fournisseur |

Elles sont utilisées par l'analytique, les écrans de disponibilité et le suivi
des péremptions.

## 11.4 Contraintes et index

- **Clés primaires :** auto-incrémentées, sauf tables de liaison.
- **Clés étrangères :** `ON DELETE RESTRICT` ou `CASCADE` selon la dépendance.
- **Unicité :** SKU produit, code rôle, code permission, référence de document,
  numéro de série, combinaison fournisseur + période de score.
- **Index :** colonnes de filtre (`status`, `warehouse_id`, `date`), clés
  étrangères, colonnes de recherche (`sku`, `name`).
- **Montants :** `DECIMAL(15,2)`.
- **Quantités :** `DECIMAL(15,3)` pour gérer les unités fractionnaires.
- **Dates :** `DATETIME` en UTC pour les horodatages techniques.
- **JSON :** attributs de variantes et paramètres de simulation.

## 11.5 Règles d'intégrité

1. Aucune quantité de stock négative.
2. Un mouvement référence toujours un produit et un utilisateur.
3. Un document clôturé ne peut plus être modifié.
4. Une réservation ne peut pas dépasser la quantité disponible.
5. Un lot expiré ne peut pas être alloué par FEFO.
6. Un numéro de série est unique et suit un seul cycle de vie.
7. Une période de score fournisseur est unique par fournisseur.
8. Un rôle ADMIN ne peut pas perdre ses permissions.

## 11.6 Volumétrie indicative

| Table | Volume estimé à 3 ans (PME) |
| --- | --- |
| `products` | 1 000 à 20 000 |
| `stock_items` | 5 000 à 60 000 |
| `stock_movements` | 100 000 à 2 000 000 |
| `sales_orders` | 10 000 à 150 000 |
| `purchase_orders` | 2 000 à 30 000 |
| `audit_log` | 200 000 à 3 000 000 |
| `demand_forecasts` | 50 000 à 1 000 000 |

Une purge ou un archivage de `audit_log` et `stock_movements` est à prévoir
au-delà de 3 ans.

## 11.7 Sauvegarde et restauration

- `cli/backup.php` produit une sauvegarde SQL.
- La restauration se fait sur une base vierge.
- Une restauration doit être testée avant la mise en production.
- Les scripts de démonstration et de production permettent de recréer une base
  propre.

## 11.8 Évolutions prévues

| Évolution | Impact |
| --- | --- |
| Multi-sociétés | Colonne `company_id` sur les tables métier |
| Connecteurs e-commerce | Tables de mapping et de file d'attente |
| Application mobile | API token, table de jetons |
| Modèles Python | Table de versions de modèles et de prédictions |
| Archivage | Tables d'historique et purge planifiée |
