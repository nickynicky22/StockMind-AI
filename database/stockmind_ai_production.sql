-- ============================================================================
-- StockMind AI — base de PRODUCTION
-- Généré le 2026-12-17 18:42 par cli/export-sql.php
-- Import : mysql -u root -p stockmind_ai < database/stockmind_ai_production.sql
-- Aucune donnée fictive : ni produits, ni clients, ni marques, ni catégories.
-- Un seul compte : admin (prénom et nom « Administrateur »).
-- E-mail de substitution à renseigner à l'installation :
--   UPDATE users SET email = 'votre.adresse@domaine.tld' WHERE username = 'admin';
-- Le mot de passe provisoire n'est PAS écrit ici : il est affiché par
-- l'export et doit être changé à la première connexion (must_change_pwd = 1).
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `ai_conversations`;
CREATE TABLE `ai_conversations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` char(36) NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `title` varchar(190) DEFAULT NULL,
  `context_scope` json DEFAULT NULL,
  `provider` varchar(40) NOT NULL DEFAULT 'gemini',
  `model` varchar(80) DEFAULT NULL,
  `message_count` int unsigned NOT NULL DEFAULT '0',
  `total_tokens` int unsigned NOT NULL DEFAULT '0',
  `is_archived` tinyint(1) NOT NULL DEFAULT '0',
  `last_message_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aiconv_uuid` (`uuid`),
  KEY `idx_aiconv_user` (`user_id`,`last_message_at`),
  CONSTRAINT `fk_aiconv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `ai_decisions`;
CREATE TABLE `ai_decisions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `recommendation_id` bigint unsigned DEFAULT NULL,
  `decision_type` varchar(60) NOT NULL,
  `title` varchar(190) NOT NULL,
  `ai_analysis` text,
  `ai_recommendation` text,
  `ai_explanation` text,
  `ai_confidence` decimal(5,2) DEFAULT NULL,
  `model_name` varchar(80) DEFAULT NULL,
  `impact_summary` text,
  `estimated_value` decimal(18,2) DEFAULT NULL,
  `risk_level` enum('LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'MEDIUM',
  `entity_type` varchar(60) DEFAULT NULL,
  `entity_id` bigint unsigned DEFAULT NULL,
  `payload` json DEFAULT NULL,
  `status` enum('PENDING','APPROVED','REJECTED','MODIFIED','EXPIRED','EXECUTED','FAILED') NOT NULL DEFAULT 'PENDING',
  `decided_by` bigint unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_comment` varchar(500) DEFAULT NULL,
  `modified_payload` json DEFAULT NULL,
  `executed_at` datetime DEFAULT NULL,
  `execution_result` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dec_reference` (`reference`),
  KEY `idx_dec_status` (`status`),
  KEY `idx_dec_type` (`decision_type`),
  KEY `idx_dec_rec` (`recommendation_id`),
  KEY `fk_dec_user` (`decided_by`),
  CONSTRAINT `fk_dec_rec` FOREIGN KEY (`recommendation_id`) REFERENCES `ai_recommendations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_dec_user` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `ai_messages`;
CREATE TABLE `ai_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint unsigned NOT NULL,
  `role` enum('USER','ASSISTANT','SYSTEM','TOOL') NOT NULL,
  `content` mediumtext NOT NULL,
  `intent` varchar(60) DEFAULT NULL,
  `tool_calls` json DEFAULT NULL,
  `tool_results` json DEFAULT NULL,
  `data_snapshot` json DEFAULT NULL,
  `model` varchar(80) DEFAULT NULL,
  `tokens_input` int unsigned DEFAULT NULL,
  `tokens_output` int unsigned DEFAULT NULL,
  `latency_ms` int unsigned DEFAULT NULL,
  `feedback` enum('NONE','HELPFUL','NOT_HELPFUL') NOT NULL DEFAULT 'NONE',
  `feedback_note` varchar(500) DEFAULT NULL,
  `error_message` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aimsg_conversation` (`conversation_id`,`created_at`),
  CONSTRAINT `fk_aimsg_conversation` FOREIGN KEY (`conversation_id`) REFERENCES `ai_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `ai_recommendations`;
CREATE TABLE `ai_recommendations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `rec_type` enum('REORDER','REDUCE_ORDER','CHANGE_SUPPLIER','TRANSFER_STOCK','INCREASE_SAFETY_STOCK','EXPEDITE_ORDER','MONITOR_PRODUCT','RUN_INVENTORY','REBALANCE_WAREHOUSE','DISCOUNT_SLOW_MOVER','EXPEDITE_SHIPMENT','CANCEL_ORDER','QUALITY_CHECK') NOT NULL,
  `title` varchar(190) NOT NULL,
  `summary` text NOT NULL,
  `justification` text,
  `confidence` decimal(5,2) DEFAULT NULL,
  `impact_level` enum('LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'MEDIUM',
  `estimated_value` decimal(18,2) DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'XOF',
  `product_id` bigint unsigned DEFAULT NULL,
  `warehouse_id` bigint unsigned DEFAULT NULL,
  `supplier_id` bigint unsigned DEFAULT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `entity_type` varchar(60) DEFAULT NULL,
  `entity_id` bigint unsigned DEFAULT NULL,
  `recommended_qty` decimal(18,4) DEFAULT NULL,
  `recommended_date` date DEFAULT NULL,
  `recommended_params` json DEFAULT NULL,
  `generator` enum('RULE_ENGINE','AI_MODEL','HYBRID','MANUAL') NOT NULL DEFAULT 'RULE_ENGINE',
  `model_name` varchar(80) DEFAULT NULL,
  `status` enum('NEW','VIEWED','ACCEPTED','REJECTED','PARTIALLY_ACCEPTED','EXPIRED','EXECUTED') NOT NULL DEFAULT 'NEW',
  `priority` enum('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  `valid_until` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rec_reference` (`reference`),
  KEY `idx_rec_status` (`status`,`priority`),
  KEY `idx_rec_type` (`rec_type`),
  KEY `idx_rec_product` (`product_id`),
  KEY `idx_rec_created` (`created_at`),
  KEY `fk_rec_warehouse` (`warehouse_id`),
  KEY `fk_rec_supplier` (`supplier_id`),
  CONSTRAINT `fk_rec_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rec_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rec_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `alerts`;
CREATE TABLE `alerts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `alert_code` varchar(80) NOT NULL,
  `alert_type` enum('STOCKOUT','STOCKOUT_RISK','LOW_STOCK','OVERSTOCK','EXPIRY_RISK','EXPIRED','SUPPLIER_DELAY','ANOMALY','URGENT_ORDER','INVENTORY_DUE','APPROVAL_REQUIRED','QUALITY_ISSUE','BACKORDER','DEAD_STOCK','PRICE_VARIANCE','SYSTEM') NOT NULL,
  `severity` enum('INFO','LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'MEDIUM',
  `title` varchar(190) NOT NULL,
  `message` text,
  `entity_type` varchar(60) DEFAULT NULL,
  `entity_id` bigint unsigned DEFAULT NULL,
  `entity_reference` varchar(80) DEFAULT NULL,
  `product_id` bigint unsigned DEFAULT NULL,
  `warehouse_id` bigint unsigned DEFAULT NULL,
  `supplier_id` bigint unsigned DEFAULT NULL,
  `metric_value` decimal(18,4) DEFAULT NULL,
  `threshold_value` decimal(18,4) DEFAULT NULL,
  `recommended_action` text,
  `status` enum('OPEN','ACKNOWLEDGED','IN_PROGRESS','RESOLVED','DISMISSED','EXPIRED') NOT NULL DEFAULT 'OPEN',
  `acknowledged_by` bigint unsigned DEFAULT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  `resolved_by` bigint unsigned DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `resolution_note` varchar(500) DEFAULT NULL,
  `source` enum('SYSTEM','AI','MANUAL','RULE_ENGINE') NOT NULL DEFAULT 'SYSTEM',
  `ai_confidence` decimal(5,2) DEFAULT NULL,
  `dedup_key` varchar(190) DEFAULT NULL,
  `triggered_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_alert_dedup` (`dedup_key`),
  KEY `idx_alert_status_sev` (`status`,`severity`),
  KEY `idx_alert_type` (`alert_type`),
  KEY `idx_alert_product` (`product_id`),
  KEY `idx_alert_triggered` (`triggered_at`),
  KEY `fk_alert_warehouse` (`warehouse_id`),
  KEY `fk_alert_supplier` (`supplier_id`),
  CONSTRAINT `fk_alert_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_alert_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_alert_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=333 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `anomaly_detections`;
CREATE TABLE `anomaly_detections` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `anomaly_type` enum('SALES_SPIKE','SALES_DROP','MOVEMENT_SPIKE','UNUSUAL_CONSUMPTION','INVENTORY_VARIANCE','SUPPLIER_DELAY_PATTERN','COST_DEVIATION','NEGATIVE_STOCK','EXCESS_ADJUSTMENTS','RETURN_SPIKE','UNUSUAL_RESERVATION','DEAD_STOCK','PRICE_ANOMALY','LEAD_TIME_DRIFT') NOT NULL,
  `title` varchar(190) NOT NULL,
  `description` text,
  `product_id` bigint unsigned DEFAULT NULL,
  `warehouse_id` bigint unsigned DEFAULT NULL,
  `supplier_id` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `entity_type` varchar(60) DEFAULT NULL,
  `entity_id` bigint unsigned DEFAULT NULL,
  `detected_value` decimal(18,4) DEFAULT NULL,
  `expected_value` decimal(18,4) DEFAULT NULL,
  `deviation_pct` decimal(10,2) DEFAULT NULL,
  `z_score` decimal(10,4) DEFAULT NULL,
  `detection_window_start` datetime DEFAULT NULL,
  `detection_window_end` datetime DEFAULT NULL,
  `method` enum('STATISTICAL','ZSCORE','IQR','ISOLATION_FOREST','RULE','AI_MODEL','GEMINI') NOT NULL DEFAULT 'ZSCORE',
  `severity` enum('INFO','LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'MEDIUM',
  `confidence` decimal(5,2) DEFAULT NULL,
  `status` enum('NEW','INVESTIGATING','CONFIRMED','FALSE_POSITIVE','RESOLVED','IGNORED') NOT NULL DEFAULT 'NEW',
  `investigation_notes` text,
  `investigated_by` bigint unsigned DEFAULT NULL,
  `investigated_at` datetime DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `alert_id` bigint unsigned DEFAULT NULL,
  `detected_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_anomaly_reference` (`reference`),
  KEY `idx_anom_type` (`anomaly_type`,`status`),
  KEY `idx_anom_severity` (`severity`,`status`),
  KEY `idx_anom_product` (`product_id`),
  KEY `idx_anom_detected` (`detected_at`),
  KEY `fk_anom_warehouse` (`warehouse_id`),
  KEY `fk_anom_supplier` (`supplier_id`),
  CONSTRAINT `fk_anom_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_anom_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_anom_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `audit_log`;
CREATE TABLE `audit_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `username` varchar(190) DEFAULT NULL,
  `action` varchar(60) NOT NULL,
  `entity_type` varchar(80) NOT NULL,
  `entity_id` varchar(60) DEFAULT NULL,
  `entity_label` varchar(255) DEFAULT NULL,
  `module` varchar(40) DEFAULT NULL,
  `severity` enum('INFO','NOTICE','WARNING','CRITICAL') NOT NULL DEFAULT 'INFO',
  `before_state` json DEFAULT NULL,
  `after_state` json DEFAULT NULL,
  `context` json DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `reference` varchar(80) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  KEY `idx_audit_user` (`user_id`,`created_at`),
  KEY `idx_audit_action` (`action`,`created_at`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `backorders`;
CREATE TABLE `backorders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sales_order_id` bigint unsigned NOT NULL,
  `sales_line_id` bigint unsigned NOT NULL,
  `product_id` bigint unsigned NOT NULL,
  `qty_backordered` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_fulfilled` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `expected_date` date DEFAULT NULL,
  `status` enum('OPEN','PARTIALLY_FULFILLED','FULFILLED','CANCELLED') NOT NULL DEFAULT 'OPEN',
  `priority` enum('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  `linked_po_id` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bo_order` (`sales_order_id`),
  KEY `idx_bo_status` (`status`),
  KEY `idx_bo_product` (`product_id`),
  KEY `fk_bo_line` (`sales_line_id`),
  CONSTRAINT `fk_bo_line` FOREIGN KEY (`sales_line_id`) REFERENCES `sales_order_lines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bo_order` FOREIGN KEY (`sales_order_id`) REFERENCES `sales_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bo_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=267 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `brands`;
CREATE TABLE `brands` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(40) NOT NULL,
  `name` varchar(150) NOT NULL,
  `country` varchar(80) DEFAULT NULL,
  `website` varchar(190) DEFAULT NULL,
  `description` varchar(500) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_brands_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` bigint unsigned DEFAULT NULL,
  `code` varchar(40) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `path` varchar(500) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_code` (`code`),
  KEY `idx_categories_parent` (`parent_id`),
  CONSTRAINT `fk_categories_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `contacts`;
CREATE TABLE `contacts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `owner_type` enum('SUPPLIER','CUSTOMER') NOT NULL,
  `owner_id` bigint unsigned NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `role` varchar(100) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_contacts_owner` (`owner_type`,`owner_id`)
) ENGINE=InnoDB AUTO_INCREMENT=68 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `customer_return_lines`;
CREATE TABLE `customer_return_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `return_id` bigint unsigned NOT NULL,
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `lot_id` bigint unsigned DEFAULT NULL,
  `qty_requested` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_received` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_accepted` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_rejected` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `unit_price` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `line_total` decimal(18,2) NOT NULL DEFAULT '0.00',
  `condition_state` enum('NEW','OPENED','USED','DAMAGED','DEFECTIVE','EXPIRED','UNKNOWN') NOT NULL DEFAULT 'UNKNOWN',
  `resolution` enum('PENDING','RESTOCK','BLOCKED','QUALITY_CONTROL','SCRAP','REPLACEMENT','REPAIR','CREDIT_NOTE') NOT NULL DEFAULT 'PENDING',
  `destination_location_id` bigint unsigned DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_crl_return` (`return_id`),
  KEY `idx_crl_product` (`product_id`),
  KEY `fk_crl_dest` (`destination_location_id`),
  CONSTRAINT `fk_crl_dest` FOREIGN KEY (`destination_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_crl_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_crl_return` FOREIGN KEY (`return_id`) REFERENCES `customer_returns` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=110 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `customer_returns`;
CREATE TABLE `customer_returns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `customer_id` bigint unsigned NOT NULL,
  `sales_order_id` bigint unsigned DEFAULT NULL,
  `delivery_id` bigint unsigned DEFAULT NULL,
  `warehouse_id` bigint unsigned NOT NULL,
  `status` enum('DRAFT','REQUESTED','APPROVED','IN_TRANSIT','RECEIVED','INSPECTED','PROCESSED','REJECTED','CLOSED') NOT NULL DEFAULT 'DRAFT',
  `return_reason` enum('DEFECTIVE','WRONG_ITEM','NOT_AS_DESCRIBED','DAMAGED_IN_TRANSIT','LATE_DELIVERY','CUSTOMER_ERROR','OVERSTOCK','WARRANTY','QUALITY_ISSUE','OTHER') NOT NULL DEFAULT 'OTHER',
  `reason_detail` varchar(500) DEFAULT NULL,
  `requested_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `received_at` datetime DEFAULT NULL,
  `inspected_by` bigint unsigned DEFAULT NULL,
  `inspected_at` datetime DEFAULT NULL,
  `processed_at` datetime DEFAULT NULL,
  `resolution` enum('PENDING','RESTOCK','BLOCKED','QUALITY_CONTROL','SCRAP','REPLACEMENT','REPAIR','CREDIT_NOTE') NOT NULL DEFAULT 'PENDING',
  `total_qty` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `total_value` decimal(18,2) NOT NULL DEFAULT '0.00',
  `restock_fee` decimal(18,2) NOT NULL DEFAULT '0.00',
  `notes` text,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_returns_reference` (`reference`),
  KEY `idx_ret_customer` (`customer_id`),
  KEY `idx_ret_status` (`status`),
  KEY `idx_ret_reason` (`return_reason`),
  KEY `idx_ret_date` (`requested_at`),
  KEY `fk_ret_order` (`sales_order_id`),
  KEY `fk_ret_delivery` (`delivery_id`),
  KEY `fk_ret_warehouse` (`warehouse_id`),
  KEY `fk_ret_inspector` (`inspected_by`),
  CONSTRAINT `fk_ret_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_ret_delivery` FOREIGN KEY (`delivery_id`) REFERENCES `deliveries` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ret_inspector` FOREIGN KEY (`inspected_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ret_order` FOREIGN KEY (`sales_order_id`) REFERENCES `sales_orders` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ret_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=54 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `customers`;
CREATE TABLE `customers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(40) NOT NULL,
  `name` varchar(190) NOT NULL,
  `customer_type` enum('COMPANY','INDIVIDUAL','RESELLER','PUBLIC') NOT NULL DEFAULT 'COMPANY',
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `tax_id` varchar(60) DEFAULT NULL,
  `address_line1` varchar(190) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `country` varchar(80) DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'XOF',
  `payment_terms_days` int unsigned NOT NULL DEFAULT '30',
  `credit_limit` decimal(18,2) NOT NULL DEFAULT '0.00',
  `outstanding_balance` decimal(18,2) NOT NULL DEFAULT '0.00',
  `segment` varchar(60) DEFAULT NULL,
  `status` enum('ACTIVE','ON_HOLD','BLOCKED','ARCHIVED') NOT NULL DEFAULT 'ACTIVE',
  `notes` text,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customers_code` (`code`),
  KEY `idx_customers_name` (`name`),
  KEY `idx_customers_status` (`status`),
  KEY `fk_customers_creator` (`created_by`),
  CONSTRAINT `fk_customers_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `deliveries`;
CREATE TABLE `deliveries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `sales_order_id` bigint unsigned NOT NULL,
  `warehouse_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `status` enum('DRAFT','PICKING','PACKED','SHIPPED','IN_TRANSIT','DELIVERED','PARTIAL','FAILED','RETURNED') NOT NULL DEFAULT 'DRAFT',
  `delivery_type` enum('STANDARD','EXPRESS','SAME_DAY','PICKUP','PALLET','PARTIAL') NOT NULL DEFAULT 'STANDARD',
  `carrier` varchar(120) DEFAULT NULL,
  `tracking_number` varchar(120) DEFAULT NULL,
  `shipped_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `delivery_address` varchar(500) DEFAULT NULL,
  `total_lines` int unsigned NOT NULL DEFAULT '0',
  `total_qty` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `proof_path` varchar(255) DEFAULT NULL,
  `notes` text,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_deliveries_reference` (`reference`),
  KEY `idx_del_order` (`sales_order_id`),
  KEY `idx_del_status` (`status`),
  KEY `idx_del_shipped` (`shipped_at`),
  KEY `fk_del_warehouse` (`warehouse_id`),
  KEY `fk_del_customer` (`customer_id`),
  KEY `fk_del_creator` (`created_by`),
  CONSTRAINT `fk_del_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_del_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_del_order` FOREIGN KEY (`sales_order_id`) REFERENCES `sales_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_del_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=828 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `delivery_lines`;
CREATE TABLE `delivery_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `delivery_id` bigint unsigned NOT NULL,
  `sales_line_id` bigint unsigned DEFAULT NULL,
  `product_id` bigint unsigned NOT NULL,
  `lot_id` bigint unsigned DEFAULT NULL,
  `location_id` bigint unsigned DEFAULT NULL,
  `qty_shipped` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dl_delivery` (`delivery_id`),
  KEY `idx_dl_product` (`product_id`),
  KEY `fk_dl_sales_line` (`sales_line_id`),
  CONSTRAINT `fk_dl_delivery` FOREIGN KEY (`delivery_id`) REFERENCES `deliveries` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_dl_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_dl_sales_line` FOREIGN KEY (`sales_line_id`) REFERENCES `sales_order_lines` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=1999 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `demand_forecasts`;
CREATE TABLE `demand_forecasts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `warehouse_id` bigint unsigned DEFAULT NULL,
  `forecast_date` date NOT NULL,
  `horizon_days` int unsigned NOT NULL DEFAULT '30',
  `period_granularity` enum('DAY','WEEK','MONTH') NOT NULL DEFAULT 'WEEK',
  `forecast_qty` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `lower_bound` decimal(18,4) DEFAULT NULL,
  `upper_bound` decimal(18,4) DEFAULT NULL,
  `confidence` decimal(5,2) DEFAULT NULL,
  `baseline_qty` decimal(18,4) DEFAULT NULL,
  `trend_factor` decimal(10,4) DEFAULT NULL,
  `seasonality_factor` decimal(10,4) DEFAULT NULL,
  `promo_factor` decimal(10,4) DEFAULT NULL,
  `actual_qty` decimal(18,4) DEFAULT NULL,
  `error_abs` decimal(18,4) DEFAULT NULL,
  `error_pct` decimal(8,2) DEFAULT NULL,
  `method` enum('MOVING_AVERAGE','EXPONENTIAL_SMOOTHING','HOLT_WINTERS','LINEAR_REGRESSION','SEASONAL_NAIVE','AI_MODEL','GEMINI') NOT NULL DEFAULT 'EXPONENTIAL_SMOOTHING',
  `model_version` varchar(40) DEFAULT NULL,
  `generated_by` enum('SYSTEM','AI','MANUAL') NOT NULL DEFAULT 'SYSTEM',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_forecast` (`product_id`,`warehouse_id`,`forecast_date`,`period_granularity`),
  KEY `idx_fc_product` (`product_id`),
  KEY `idx_fc_date` (`forecast_date`),
  KEY `fk_fc_warehouse` (`warehouse_id`),
  CONSTRAINT `fk_fc_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fc_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=529 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `documents`;
CREATE TABLE `documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `category` varchar(80) NOT NULL DEFAULT 'GENERAL',
  `content` mediumtext NOT NULL,
  `tags` varchar(255) DEFAULT NULL,
  `source` varchar(190) DEFAULT NULL,
  `version` varchar(30) NOT NULL DEFAULT '1.0',
  `is_indexed` tinyint(1) NOT NULL DEFAULT '1',
  `indexed_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_documents_category` (`category`),
  FULLTEXT KEY `ft_documents` (`title`,`content`,`tags`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `events`;
CREATE TABLE `events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_type` varchar(60) NOT NULL,
  `aggregate_type` varchar(60) DEFAULT NULL,
  `aggregate_id` bigint unsigned DEFAULT NULL,
  `payload` json DEFAULT NULL,
  `severity` enum('DEBUG','INFO','NOTICE','WARNING','ERROR','CRITICAL') NOT NULL DEFAULT 'INFO',
  `processed` tinyint(1) NOT NULL DEFAULT '0',
  `processed_at` datetime DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `occurred_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_events_type_date` (`event_type`,`occurred_at`),
  KEY `idx_events_aggregate` (`aggregate_type`,`aggregate_id`),
  KEY `idx_events_unprocessed` (`processed`,`occurred_at`)
) ENGINE=InnoDB AUTO_INCREMENT=406 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `files`;
CREATE TABLE `files` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` char(36) NOT NULL,
  `document_id` bigint unsigned DEFAULT NULL,
  `original_name` varchar(255) NOT NULL,
  `stored_name` varchar(190) NOT NULL,
  `mime_type` varchar(120) NOT NULL,
  `size_bytes` bigint unsigned NOT NULL,
  `sha256` char(64) NOT NULL,
  `category` varchar(60) NOT NULL DEFAULT 'DOCUMENT',
  `uploaded_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_files_uuid` (`uuid`),
  KEY `idx_files_document` (`document_id`),
  KEY `idx_files_uploader` (`uploaded_by`),
  CONSTRAINT `fk_files_document` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_files_uploader` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `goods_receipt_lines`;
CREATE TABLE `goods_receipt_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `receipt_id` bigint unsigned NOT NULL,
  `purchase_line_id` bigint unsigned DEFAULT NULL,
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `lot_id` bigint unsigned DEFAULT NULL,
  `qty_expected` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_received` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_accepted` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_rejected` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_damaged` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `gap_qty` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `gap_type` enum('NONE','SHORTAGE','OVERAGE','DAMAGED','WRONG_ITEM','QUALITY') NOT NULL DEFAULT 'NONE',
  `unit_cost` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `lot_number` varchar(80) DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `suggested_location_id` bigint unsigned DEFAULT NULL,
  `putaway_location_id` bigint unsigned DEFAULT NULL,
  `line_status` enum('PENDING','RECEIVED','CONTROLLED','PUTAWAY','COMPLETED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `notes` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_grl_receipt` (`receipt_id`),
  KEY `idx_grl_product` (`product_id`),
  KEY `idx_grl_lot` (`lot_id`),
  KEY `fk_grl_po_line` (`purchase_line_id`),
  KEY `fk_grl_putaway` (`putaway_location_id`),
  CONSTRAINT `fk_grl_lot` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_grl_po_line` FOREIGN KEY (`purchase_line_id`) REFERENCES `purchase_order_lines` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_grl_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_grl_putaway` FOREIGN KEY (`putaway_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_grl_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `goods_receipts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=627 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `goods_receipts`;
CREATE TABLE `goods_receipts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `purchase_order_id` bigint unsigned DEFAULT NULL,
  `supplier_id` bigint unsigned NOT NULL,
  `warehouse_id` bigint unsigned NOT NULL,
  `status` enum('DRAFT','IN_PROGRESS','PENDING_CONTROL','CONTROLLED','PUTAWAY','COMPLETED','REJECTED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  `receipt_date` date NOT NULL,
  `received_at` datetime DEFAULT NULL,
  `delivery_note_ref` varchar(80) DEFAULT NULL,
  `carrier` varchar(120) DEFAULT NULL,
  `container_ref` varchar(80) DEFAULT NULL,
  `supplier_expected_date` date DEFAULT NULL,
  `is_late` tinyint(1) NOT NULL DEFAULT '0',
  `delay_days` int NOT NULL DEFAULT '0',
  `total_lines` int unsigned NOT NULL DEFAULT '0',
  `lines_with_gap` int unsigned NOT NULL DEFAULT '0',
  `total_gap_qty` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `temperature_on_arrival` decimal(6,2) DEFAULT NULL,
  `quality_decision` enum('PENDING','ACCEPTED','ACCEPTED_WITH_RESERVE','PARTIALLY_REJECTED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `quality_notes` text,
  `received_by` bigint unsigned DEFAULT NULL,
  `controlled_by` bigint unsigned DEFAULT NULL,
  `controlled_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `notes` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gr_reference` (`reference`),
  KEY `idx_gr_po` (`purchase_order_id`),
  KEY `idx_gr_supplier` (`supplier_id`),
  KEY `idx_gr_status` (`status`),
  KEY `idx_gr_date` (`receipt_date`),
  KEY `fk_gr_warehouse` (`warehouse_id`),
  KEY `fk_gr_receiver` (`received_by`),
  KEY `fk_gr_controller` (`controlled_by`),
  CONSTRAINT `fk_gr_controller` FOREIGN KEY (`controlled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_gr_po` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_gr_receiver` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_gr_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_gr_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=194 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `inventories`;
CREATE TABLE `inventories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `warehouse_id` bigint unsigned NOT NULL,
  `zone_id` bigint unsigned DEFAULT NULL,
  `inventory_type` enum('FULL','CYCLE','SPOT','ABC','BLIND') NOT NULL DEFAULT 'CYCLE',
  `status` enum('DRAFT','IN_PROGRESS','COUNTED','REVIEW','VALIDATED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  `scope_filter` json DEFAULT NULL,
  `planned_date` date DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `validated_by` bigint unsigned DEFAULT NULL,
  `validated_at` datetime DEFAULT NULL,
  `total_lines` int unsigned NOT NULL DEFAULT '0',
  `counted_lines` int unsigned NOT NULL DEFAULT '0',
  `lines_with_gap` int unsigned NOT NULL DEFAULT '0',
  `total_gap_value` decimal(18,2) NOT NULL DEFAULT '0.00',
  `accuracy_rate` decimal(6,2) DEFAULT NULL,
  `notes` text,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventories_reference` (`reference`),
  KEY `idx_inv_warehouse` (`warehouse_id`),
  KEY `idx_inv_status` (`status`),
  KEY `fk_inv_creator` (`created_by`),
  CONSTRAINT `fk_inv_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_inv_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `inventory_lines`;
CREATE TABLE `inventory_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `inventory_id` bigint unsigned NOT NULL,
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `lot_id` bigint unsigned DEFAULT NULL,
  `location_id` bigint unsigned NOT NULL,
  `qty_expected` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_counted` decimal(18,4) DEFAULT NULL,
  `variance` decimal(18,4) DEFAULT NULL,
  `variance_value` decimal(18,4) DEFAULT NULL,
  `variance_pct` decimal(8,2) DEFAULT NULL,
  `status` enum('PENDING','COUNTED','RECOUNT','VALIDATED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `counted_by` bigint unsigned DEFAULT NULL,
  `counted_at` datetime DEFAULT NULL,
  `counted_twice` tinyint(1) NOT NULL DEFAULT '0',
  `notes` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_il_inventory` (`inventory_id`),
  KEY `idx_il_product` (`product_id`),
  KEY `idx_il_status` (`status`),
  KEY `fk_il_location` (`location_id`),
  KEY `fk_il_counter` (`counted_by`),
  CONSTRAINT `fk_il_counter` FOREIGN KEY (`counted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_il_inventory` FOREIGN KEY (`inventory_id`) REFERENCES `inventories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_il_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_il_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=269 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `kpi_snapshots`;
CREATE TABLE `kpi_snapshots` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `snapshot_date` date NOT NULL,
  `scope_type` enum('GLOBAL','WAREHOUSE','CATEGORY','PRODUCT','SUPPLIER','CUSTOMER') NOT NULL DEFAULT 'GLOBAL',
  `scope_id` bigint unsigned DEFAULT NULL,
  `metric_code` varchar(60) NOT NULL,
  `metric_value` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `metric_unit` varchar(20) DEFAULT NULL,
  `dimensions` json DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kpi` (`snapshot_date`,`scope_type`,`scope_id`,`metric_code`),
  KEY `idx_kpi_metric_date` (`metric_code`,`snapshot_date`),
  KEY `idx_kpi_scope` (`scope_type`,`scope_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `locations`;
CREATE TABLE `locations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `warehouse_id` bigint unsigned NOT NULL,
  `zone_id` bigint unsigned DEFAULT NULL,
  `rack_id` bigint unsigned DEFAULT NULL,
  `code` varchar(60) NOT NULL,
  `full_code` varchar(190) NOT NULL,
  `level_no` tinyint unsigned DEFAULT NULL,
  `bin_position` varchar(20) DEFAULT NULL,
  `location_type` enum('BULK','PALLET','SHELF','BIN','FLOOR','DOCK','STAGING') NOT NULL DEFAULT 'BIN',
  `pick_sequence` int unsigned DEFAULT NULL,
  `max_weight_kg` decimal(12,2) DEFAULT NULL,
  `max_volume_m3` decimal(12,6) DEFAULT NULL,
  `max_qty` decimal(18,4) DEFAULT NULL,
  `is_pickable` tinyint(1) NOT NULL DEFAULT '1',
  `is_receivable` tinyint(1) NOT NULL DEFAULT '1',
  `is_blocked` tinyint(1) NOT NULL DEFAULT '0',
  `block_reason` varchar(190) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_locations_code` (`code`),
  KEY `idx_locations_warehouse` (`warehouse_id`),
  KEY `idx_locations_zone` (`zone_id`),
  KEY `idx_locations_rack` (`rack_id`),
  KEY `idx_locations_pick` (`is_pickable`,`is_active`),
  CONSTRAINT `fk_locations_rack` FOREIGN KEY (`rack_id`) REFERENCES `racks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_locations_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_locations_zone` FOREIGN KEY (`zone_id`) REFERENCES `zones` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=579 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `login_attempts`;
CREATE TABLE `login_attempts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(190) NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `successful` tinyint(1) NOT NULL DEFAULT '0',
  `reason` varchar(120) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_login_username` (`username`,`created_at`),
  KEY `idx_login_ip` (`ip_address`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `lots`;
CREATE TABLE `lots` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `lot_number` varchar(80) NOT NULL,
  `supplier_id` bigint unsigned DEFAULT NULL,
  `manufacture_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `received_date` date DEFAULT NULL,
  `status` enum('AVAILABLE','QUARANTINE','BLOCKED','EXPIRED','CONSUMED') NOT NULL DEFAULT 'AVAILABLE',
  `notes` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_lot` (`product_id`,`lot_number`),
  KEY `idx_lots_expiry` (`expiry_date`),
  KEY `idx_lots_status` (`status`),
  CONSTRAINT `fk_lots_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=253 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `alert_id` bigint unsigned DEFAULT NULL,
  `title` varchar(190) NOT NULL,
  `message` text,
  `channel` enum('IN_APP','EMAIL','SMS','WEBHOOK') NOT NULL DEFAULT 'IN_APP',
  `priority` enum('LOW','NORMAL','HIGH','CRITICAL') NOT NULL DEFAULT 'NORMAL',
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `read_at` datetime DEFAULT NULL,
  `action_url` varchar(255) DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`,`is_read`),
  KEY `idx_notif_created` (`created_at`),
  KEY `fk_notif_alert` (`alert_id`),
  CONSTRAINT `fk_notif_alert` FOREIGN KEY (`alert_id`) REFERENCES `alerts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `token_hash` char(64) NOT NULL,
  `requested_ip` varchar(45) DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_resets_token` (`token_hash`),
  KEY `idx_password_resets_user` (`user_id`),
  KEY `idx_password_resets_expiry` (`expires_at`),
  CONSTRAINT `fk_password_resets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `permissions`;
CREATE TABLE `permissions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(80) NOT NULL,
  `module` varchar(40) NOT NULL,
  `action` varchar(40) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permissions_code` (`code`),
  KEY `idx_permissions_module` (`module`)
) ENGINE=InnoDB AUTO_INCREMENT=130 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (1, 'dashboard.view', 'dashboard', 'view', 'Consulter — dashboard');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (2, 'dashboard.customize', 'dashboard', 'customize', 'Personnaliser — dashboard');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (3, 'products.view', 'products', 'view', 'Consulter — products');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (4, 'products.create', 'products', 'create', 'Créer — products');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (5, 'products.update', 'products', 'update', 'Modifier — products');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (6, 'products.delete', 'products', 'delete', 'Supprimer — products');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (7, 'products.export', 'products', 'export', 'Exporter — products');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (8, 'products.import', 'products', 'import', 'Importer — products');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (9, 'categories.view', 'categories', 'view', 'Consulter — categories');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (10, 'categories.create', 'categories', 'create', 'Créer — categories');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (11, 'categories.update', 'categories', 'update', 'Modifier — categories');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (12, 'categories.delete', 'categories', 'delete', 'Supprimer — categories');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (13, 'brands.view', 'brands', 'view', 'Consulter — brands');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (14, 'brands.create', 'brands', 'create', 'Créer — brands');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (15, 'brands.update', 'brands', 'update', 'Modifier — brands');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (16, 'brands.delete', 'brands', 'delete', 'Supprimer — brands');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (17, 'units.view', 'units', 'view', 'Consulter — units');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (18, 'units.create', 'units', 'create', 'Créer — units');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (19, 'units.update', 'units', 'update', 'Modifier — units');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (20, 'units.delete', 'units', 'delete', 'Supprimer — units');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (21, 'suppliers.view', 'suppliers', 'view', 'Consulter — suppliers');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (22, 'suppliers.create', 'suppliers', 'create', 'Créer — suppliers');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (23, 'suppliers.update', 'suppliers', 'update', 'Modifier — suppliers');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (24, 'suppliers.delete', 'suppliers', 'delete', 'Supprimer — suppliers');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (25, 'suppliers.score', 'suppliers', 'score', 'Calculer le score — suppliers');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (26, 'suppliers.export', 'suppliers', 'export', 'Exporter — suppliers');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (27, 'customers.view', 'customers', 'view', 'Consulter — customers');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (28, 'customers.create', 'customers', 'create', 'Créer — customers');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (29, 'customers.update', 'customers', 'update', 'Modifier — customers');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (30, 'customers.delete', 'customers', 'delete', 'Supprimer — customers');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (31, 'customers.export', 'customers', 'export', 'Exporter — customers');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (32, 'warehouses.view', 'warehouses', 'view', 'Consulter — warehouses');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (33, 'warehouses.create', 'warehouses', 'create', 'Créer — warehouses');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (34, 'warehouses.update', 'warehouses', 'update', 'Modifier — warehouses');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (35, 'warehouses.delete', 'warehouses', 'delete', 'Supprimer — warehouses');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (36, 'locations.view', 'locations', 'view', 'Consulter — locations');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (37, 'locations.create', 'locations', 'create', 'Créer — locations');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (38, 'locations.update', 'locations', 'update', 'Modifier — locations');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (39, 'locations.delete', 'locations', 'delete', 'Supprimer — locations');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (40, 'locations.bulk', 'locations', 'bulk', 'Créer en masse — locations');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (41, 'stock.view', 'stock', 'view', 'Consulter — stock');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (42, 'stock.adjust', 'stock', 'adjust', 'Ajuster — stock');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (43, 'stock.transfer', 'stock', 'transfer', 'Transférer — stock');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (44, 'stock.reserve', 'stock', 'reserve', 'Réserver — stock');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (45, 'stock.release', 'stock', 'release', 'Libérer — stock');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (46, 'stock.block', 'stock', 'block', 'Bloquer — stock');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (47, 'stock.unblock', 'stock', 'unblock', 'Débloquer — stock');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (48, 'stock.export', 'stock', 'export', 'Exporter — stock');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (49, 'movements.view', 'movements', 'view', 'Consulter — movements');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (50, 'movements.export', 'movements', 'export', 'Exporter — movements');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (51, 'inventory.view', 'inventory', 'view', 'Consulter — inventory');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (52, 'inventory.create', 'inventory', 'create', 'Créer — inventory');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (53, 'inventory.count', 'inventory', 'count', 'Compter — inventory');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (54, 'inventory.validate', 'inventory', 'validate', 'Valider — inventory');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (55, 'inventory.cancel', 'inventory', 'cancel', 'Annuler — inventory');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (56, 'purchases.view', 'purchases', 'view', 'Consulter — purchases');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (57, 'purchases.create', 'purchases', 'create', 'Créer — purchases');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (58, 'purchases.update', 'purchases', 'update', 'Modifier — purchases');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (59, 'purchases.approve', 'purchases', 'approve', 'Approuver — purchases');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (60, 'purchases.receive', 'purchases', 'receive', 'Réceptionner — purchases');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (61, 'purchases.control', 'purchases', 'control', 'Contrôler — purchases');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (62, 'purchases.cancel', 'purchases', 'cancel', 'Annuler — purchases');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (63, 'purchases.export', 'purchases', 'export', 'Exporter — purchases');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (64, 'sales.view', 'sales', 'view', 'Consulter — sales');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (65, 'sales.create', 'sales', 'create', 'Créer — sales');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (66, 'sales.update', 'sales', 'update', 'Modifier — sales');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (67, 'sales.reserve', 'sales', 'reserve', 'Réserver — sales');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (68, 'sales.pick', 'sales', 'pick', 'Préparer — sales');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (69, 'sales.ship', 'sales', 'ship', 'Expédier — sales');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (70, 'sales.deliver', 'sales', 'deliver', 'Livrer — sales');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (71, 'sales.cancel', 'sales', 'cancel', 'Annuler — sales');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (72, 'sales.export', 'sales', 'export', 'Exporter — sales');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (73, 'returns.view', 'returns', 'view', 'Consulter — returns');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (74, 'returns.create', 'returns', 'create', 'Créer — returns');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (75, 'returns.inspect', 'returns', 'inspect', 'Contrôler un retour — returns');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (76, 'returns.process', 'returns', 'process', 'Traiter — returns');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (77, 'returns.cancel', 'returns', 'cancel', 'Annuler — returns');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (78, 'wms.view', 'wms', 'view', 'Consulter — wms');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (79, 'wms.assign', 'wms', 'assign', 'Assigner — wms');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (80, 'wms.putaway', 'wms', 'putaway', 'Ranger — wms');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (81, 'wms.pick', 'wms', 'pick', 'Préparer — wms');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (82, 'wms.pack', 'wms', 'pack', 'Coliser — wms');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (83, 'wms.ship', 'wms', 'ship', 'Expédier — wms');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (84, 'wms.replenish', 'wms', 'replenish', 'Réapprovisionner — wms');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (85, 'wms.crossdock', 'wms', 'crossdock', 'Cross-docking — wms');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (86, 'alerts.view', 'alerts', 'view', 'Consulter — alerts');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (87, 'alerts.acknowledge', 'alerts', 'acknowledge', 'Acquitter — alerts');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (88, 'alerts.resolve', 'alerts', 'resolve', 'Résoudre — alerts');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (89, 'alerts.dismiss', 'alerts', 'dismiss', 'Ignorer — alerts');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (90, 'alerts.scan', 'alerts', 'scan', 'Lancer une analyse — alerts');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (91, 'alerts.configure', 'alerts', 'configure', 'Configurer — alerts');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (92, 'analytics.view', 'analytics', 'view', 'Consulter — analytics');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (93, 'analytics.run', 'analytics', 'run', 'Exécuter — analytics');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (94, 'analytics.export', 'analytics', 'export', 'Exporter — analytics');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (95, 'ai.copilot', 'ai', 'copilot', 'Utiliser le copilote IA — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (96, 'ai.forecast_view', 'ai', 'forecast_view', 'Consulter les prévisions — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (97, 'ai.forecast_run', 'ai', 'forecast_run', 'Lancer une prévision — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (98, 'ai.anomaly_view', 'ai', 'anomaly_view', 'Consulter les anomalies — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (99, 'ai.anomaly_investigate', 'ai', 'anomaly_investigate', 'Investiguer une anomalie — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (100, 'ai.recommendation_view', 'ai', 'recommendation_view', 'Consulter les recommandations — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (101, 'ai.recommendation_manage', 'ai', 'recommendation_manage', 'Gérer les recommandations — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (102, 'ai.decision_view', 'ai', 'decision_view', 'Consulter les décisions — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (103, 'ai.decision_approve', 'ai', 'decision_approve', 'Approuver une décision IA — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (104, 'ai.decision_reject', 'ai', 'decision_reject', 'Rejeter une décision IA — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (105, 'ai.simulation_run', 'ai', 'simulation_run', 'Lancer une simulation — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (106, 'ai.configure', 'ai', 'configure', 'Configurer — ai');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (107, 'audit.view', 'audit', 'view', 'Consulter — audit');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (108, 'audit.export', 'audit', 'export', 'Exporter — audit');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (109, 'users.view', 'users', 'view', 'Consulter — users');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (110, 'users.create', 'users', 'create', 'Créer — users');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (111, 'users.update', 'users', 'update', 'Modifier — users');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (112, 'users.delete', 'users', 'delete', 'Supprimer — users');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (113, 'users.manage_roles', 'users', 'manage_roles', 'Gérer les rôles — users');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (114, 'users.reset_password', 'users', 'reset_password', 'Réinitialiser un mot de passe — users');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (115, 'roles.view', 'roles', 'view', 'Consulter — roles');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (116, 'roles.create', 'roles', 'create', 'Créer — roles');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (117, 'roles.update', 'roles', 'update', 'Modifier — roles');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (118, 'roles.delete', 'roles', 'delete', 'Supprimer — roles');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (119, 'settings.view', 'settings', 'view', 'Consulter — settings');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (120, 'settings.update', 'settings', 'update', 'Modifier — settings');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (121, 'events.view', 'events', 'view', 'Consulter — events');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (122, 'events.replay', 'events', 'replay', 'Rejouer — events');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (123, 'documents.view', 'documents', 'view', 'Consulter — documents');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (124, 'documents.create', 'documents', 'create', 'Créer — documents');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (125, 'documents.update', 'documents', 'update', 'Modifier — documents');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (126, 'documents.delete', 'documents', 'delete', 'Supprimer — documents');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (127, 'reports.view', 'reports', 'view', 'Consulter — reports');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (128, 'reports.export', 'reports', 'export', 'Exporter — reports');
INSERT INTO `permissions` (`id`, `code`, `module`, `action`, `description`) VALUES (129, 'reports.generate', 'reports', 'generate', 'Générer — reports');

DROP TABLE IF EXISTS `product_barcodes`;
CREATE TABLE `product_barcodes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `barcode` varchar(80) NOT NULL,
  `barcode_type` enum('EAN13','EAN8','UPC','CODE128','QR','INTERNAL') NOT NULL DEFAULT 'EAN13',
  `is_primary` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_barcode` (`barcode`),
  KEY `idx_barcode_product` (`product_id`),
  KEY `fk_barcode_variant` (`variant_id`),
  CONSTRAINT `fk_barcode_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_barcode_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `product_suppliers`;
CREATE TABLE `product_suppliers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `supplier_id` bigint unsigned NOT NULL,
  `supplier_sku` varchar(80) DEFAULT NULL,
  `unit_price` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `currency` char(3) NOT NULL DEFAULT 'XOF',
  `min_order_qty` decimal(18,4) NOT NULL DEFAULT '1.0000',
  `pack_size` decimal(18,4) NOT NULL DEFAULT '1.0000',
  `lead_time_days` int unsigned NOT NULL DEFAULT '7',
  `is_preferred` tinyint(1) NOT NULL DEFAULT '0',
  `last_purchase_at` datetime DEFAULT NULL,
  `last_price` decimal(18,4) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_supplier` (`product_id`,`supplier_id`),
  KEY `idx_ps_supplier` (`supplier_id`),
  CONSTRAINT `fk_ps_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ps_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=87 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `product_variants`;
CREATE TABLE `product_variants` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `sku` varchar(80) NOT NULL,
  `name` varchar(190) NOT NULL,
  `attributes` json DEFAULT NULL,
  `barcode` varchar(80) DEFAULT NULL,
  `cost_price` decimal(18,4) DEFAULT NULL,
  `selling_price` decimal(18,4) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_variants_sku` (`sku`),
  KEY `idx_variants_product` (`product_id`),
  CONSTRAINT `fk_variants_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `products`;
CREATE TABLE `products` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sku` varchar(80) NOT NULL,
  `name` varchar(190) NOT NULL,
  `description` text,
  `category_id` bigint unsigned DEFAULT NULL,
  `brand_id` bigint unsigned DEFAULT NULL,
  `unit_id` int unsigned DEFAULT NULL,
  `purchase_unit_id` int unsigned DEFAULT NULL,
  `barcode` varchar(80) DEFAULT NULL,
  `product_type` enum('GOODS','RAW_MATERIAL','CONSUMABLE','SERVICE','PACKAGING') NOT NULL DEFAULT 'GOODS',
  `weight_kg` decimal(12,4) DEFAULT NULL,
  `volume_m3` decimal(12,6) DEFAULT NULL,
  `is_perishable` tinyint(1) NOT NULL DEFAULT '0',
  `shelf_life_days` int unsigned DEFAULT NULL,
  `requires_lot` tinyint(1) NOT NULL DEFAULT '0',
  `requires_serial` tinyint(1) NOT NULL DEFAULT '0',
  `is_hazardous` tinyint(1) NOT NULL DEFAULT '0',
  `storage_conditions` varchar(255) DEFAULT NULL,
  `min_stock` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `max_stock` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `safety_stock` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `reorder_point` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `reorder_quantity` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `reorder_policy` enum('MANUAL','MIN_MAX','FIXED_QTY','EOQ','DYNAMIC_AI') NOT NULL DEFAULT 'MIN_MAX',
  `lead_time_days` int unsigned NOT NULL DEFAULT '7',
  `cost_price` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `last_cost_price` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `selling_price` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `tax_rate` decimal(6,3) NOT NULL DEFAULT '0.000',
  `currency` char(3) NOT NULL DEFAULT 'XOF',
  `valuation_method` enum('FIFO','LIFO','AVERAGE','STANDARD') NOT NULL DEFAULT 'AVERAGE',
  `abc_class` enum('A','B','C','NA') NOT NULL DEFAULT 'NA',
  `xyz_class` enum('X','Y','Z','NA') NOT NULL DEFAULT 'NA',
  `abc_xyz_class` varchar(4) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `is_sellable` tinyint(1) NOT NULL DEFAULT '1',
  `is_purchasable` tinyint(1) NOT NULL DEFAULT '1',
  `image_path` varchar(255) DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_sku` (`sku`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_brand` (`brand_id`),
  KEY `idx_products_name` (`name`),
  KEY `idx_products_abc` (`abc_class`,`xyz_class`),
  KEY `idx_products_active` (`is_active`,`deleted_at`),
  KEY `fk_products_unit` (`unit_id`),
  KEY `fk_products_punit` (`purchase_unit_id`),
  KEY `fk_products_creator` (`created_by`),
  CONSTRAINT `fk_products_brand` FOREIGN KEY (`brand_id`) REFERENCES `brands` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_punit` FOREIGN KEY (`purchase_unit_id`) REFERENCES `units` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=67 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `purchase_order_lines`;
CREATE TABLE `purchase_order_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `purchase_order_id` bigint unsigned NOT NULL,
  `line_number` int unsigned NOT NULL DEFAULT '1',
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `qty_ordered` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_received` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_rejected` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_invoiced` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `unit_price` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `discount_pct` decimal(6,3) NOT NULL DEFAULT '0.000',
  `tax_rate` decimal(6,3) NOT NULL DEFAULT '0.000',
  `line_total` decimal(18,2) NOT NULL DEFAULT '0.00',
  `expected_date` date DEFAULT NULL,
  `line_status` enum('OPEN','PARTIAL','RECEIVED','CANCELLED','DISPUTED') NOT NULL DEFAULT 'OPEN',
  `notes` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pol_order` (`purchase_order_id`),
  KEY `idx_pol_product` (`product_id`),
  KEY `idx_pol_status` (`line_status`),
  KEY `fk_pol_variant` (`variant_id`),
  CONSTRAINT `fk_pol_order` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pol_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pol_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=654 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `purchase_orders`;
CREATE TABLE `purchase_orders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `supplier_id` bigint unsigned NOT NULL,
  `warehouse_id` bigint unsigned NOT NULL,
  `request_id` bigint unsigned DEFAULT NULL,
  `status` enum('DRAFT','PENDING_APPROVAL','APPROVED','SENT','ACKNOWLEDGED','PARTIALLY_RECEIVED','RECEIVED','CLOSED','CANCELLED','DISPUTED') NOT NULL DEFAULT 'DRAFT',
  `order_date` date NOT NULL,
  `expected_date` date DEFAULT NULL,
  `confirmed_date` date DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'XOF',
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `tax_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `shipping_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `discount_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `payment_terms_days` int unsigned DEFAULT NULL,
  `delivery_address` varchar(500) DEFAULT NULL,
  `incoterm` varchar(20) DEFAULT NULL,
  `is_late` tinyint(1) NOT NULL DEFAULT '0',
  `delay_days` int NOT NULL DEFAULT '0',
  `notes` text,
  `created_by` bigint unsigned DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_po_reference` (`reference`),
  KEY `idx_po_supplier` (`supplier_id`),
  KEY `idx_po_warehouse` (`warehouse_id`),
  KEY `idx_po_status_date` (`status`,`order_date`),
  KEY `idx_po_date` (`order_date`),
  KEY `idx_po_expected` (`expected_date`),
  KEY `fk_po_request` (`request_id`),
  KEY `fk_po_creator` (`created_by`),
  KEY `fk_po_approver` (`approved_by`),
  CONSTRAINT `fk_po_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_po_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_po_request` FOREIGN KEY (`request_id`) REFERENCES `purchase_requests` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_po_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_po_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=202 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `purchase_request_lines`;
CREATE TABLE `purchase_request_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `request_id` bigint unsigned NOT NULL,
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `quantity` decimal(18,4) NOT NULL,
  `unit_price` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `line_total` decimal(18,2) NOT NULL DEFAULT '0.00',
  `needed_by_date` date DEFAULT NULL,
  `justification` varchar(500) DEFAULT NULL,
  `current_stock` decimal(18,4) DEFAULT NULL,
  `reorder_point` decimal(18,4) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_prl_request` (`request_id`),
  KEY `idx_prl_product` (`product_id`),
  CONSTRAINT `fk_prl_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_prl_request` FOREIGN KEY (`request_id`) REFERENCES `purchase_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `purchase_requests`;
CREATE TABLE `purchase_requests` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `requester_id` bigint unsigned DEFAULT NULL,
  `warehouse_id` bigint unsigned DEFAULT NULL,
  `supplier_id` bigint unsigned DEFAULT NULL,
  `status` enum('DRAFT','SUBMITTED','PENDING_APPROVAL','APPROVED','REJECTED','CONVERTED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  `priority` enum('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  `origin` enum('MANUAL','LOW_STOCK_ALERT','AI_RECOMMENDATION','FORECAST','PROJECT') NOT NULL DEFAULT 'MANUAL',
  `justification` text,
  `needed_by_date` date DEFAULT NULL,
  `estimated_total` decimal(18,2) NOT NULL DEFAULT '0.00',
  `approved_by` bigint unsigned DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `rejection_reason` varchar(500) DEFAULT NULL,
  `converted_order_id` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pr_reference` (`reference`),
  KEY `idx_pr_status` (`status`),
  KEY `idx_pr_requester` (`requester_id`),
  KEY `idx_pr_supplier` (`supplier_id`),
  KEY `fk_pr_warehouse` (`warehouse_id`),
  KEY `fk_pr_approver` (`approved_by`),
  CONSTRAINT `fk_pr_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pr_requester` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pr_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pr_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `racks`;
CREATE TABLE `racks` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `zone_id` bigint unsigned NOT NULL,
  `code` varchar(40) NOT NULL,
  `name` varchar(150) DEFAULT NULL,
  `aisle` varchar(20) DEFAULT NULL,
  `bay` varchar(20) DEFAULT NULL,
  `levels_count` tinyint unsigned NOT NULL DEFAULT '1',
  `max_weight_kg` decimal(12,2) DEFAULT NULL,
  `x_position` decimal(10,2) DEFAULT NULL,
  `y_position` decimal(10,2) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_racks_code` (`zone_id`,`code`),
  KEY `idx_racks_zone` (`zone_id`),
  CONSTRAINT `fk_racks_zone` FOREIGN KEY (`zone_id`) REFERENCES `zones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=85 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `role_permissions`;
CREATE TABLE `role_permissions` (
  `role_id` int unsigned NOT NULL,
  `permission_id` int unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `idx_rp_permission` (`permission_id`),
  CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 1);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 1);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 1);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 1);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 1);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 1);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 1);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 2);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 2);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 3);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 3);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 3);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 3);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 3);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 3);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 3);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 4);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 4);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 5);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 5);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 5);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 6);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 7);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 8);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 9);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 9);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 9);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 9);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 10);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 11);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 12);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 13);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 13);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 13);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 13);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 14);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 15);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 16);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 17);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 17);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 17);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 18);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 19);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 20);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 21);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 21);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 21);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 21);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 21);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 22);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 22);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 23);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 23);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 24);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 25);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 25);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 26);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 26);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 27);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 27);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 27);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 27);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 28);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 28);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 29);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 29);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 30);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 31);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 31);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 32);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 32);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 32);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 32);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 32);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 32);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 32);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 33);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 34);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 35);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 36);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 36);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 36);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 36);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 36);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 36);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 37);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 37);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 38);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 38);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 39);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 40);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 41);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 41);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 41);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 41);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 41);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 41);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 41);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 42);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 42);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 43);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 43);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 44);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 44);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 44);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 45);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 45);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 45);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 46);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 46);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 47);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 47);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 48);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 48);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 49);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 49);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 49);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 49);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 49);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 49);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 49);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 50);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 50);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 50);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 51);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 51);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 51);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 51);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 51);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 52);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 52);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 53);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 53);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 53);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 54);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 54);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 55);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 55);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 56);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 56);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 56);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 56);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 56);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 56);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 57);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 57);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 58);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 58);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 59);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 59);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 59);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 60);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 60);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 60);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 61);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 61);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 62);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 62);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 63);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 63);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 64);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 64);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 64);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 64);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 64);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 64);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 65);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 65);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 66);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 66);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 67);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 67);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 68);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 68);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 69);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 69);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 70);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 70);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 71);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 71);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 72);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 72);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 73);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 73);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 73);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 73);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 73);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 73);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 74);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 74);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 75);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 75);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 75);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 76);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 76);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 77);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 77);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 78);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 78);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 78);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 78);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 78);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 79);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 79);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 80);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 80);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 80);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 81);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 81);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 81);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 82);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 82);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 83);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 83);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 84);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 84);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 84);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 85);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 85);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 86);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 86);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 86);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 86);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 86);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 86);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 86);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 87);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 87);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 87);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 88);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 88);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 89);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 90);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 90);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 91);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 92);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 92);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 92);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 92);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 92);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 92);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 93);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 93);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 93);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 93);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 94);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 94);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 94);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 95);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 95);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 95);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 95);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 95);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 95);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 96);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 96);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 96);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 96);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 96);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 96);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 97);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 97);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 97);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 97);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 98);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 98);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 98);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 98);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 99);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 99);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 100);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 100);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 100);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 100);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 100);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 100);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 101);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 101);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 101);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 102);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 102);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 102);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 103);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 103);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 104);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 104);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 105);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 105);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 105);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 105);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 105);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 106);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 107);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 107);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 107);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 108);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 108);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 109);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 110);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 111);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 112);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 113);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 114);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 115);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 116);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 117);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 118);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 119);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 120);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 121);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 121);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 121);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 122);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 123);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 123);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 123);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (4, 123);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 123);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 123);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 123);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 124);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 124);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 125);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 126);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 127);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 127);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 127);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 127);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 127);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 127);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 128);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 128);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (3, 128);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (5, 128);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (6, 128);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 128);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (1, 129);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (2, 129);
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (7, 129);

DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `scope` enum('GLOBAL','SITE','WAREHOUSE') NOT NULL DEFAULT 'GLOBAL',
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  `level` tinyint unsigned NOT NULL DEFAULT '50',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `roles` (`id`, `code`, `name`, `description`, `scope`, `is_system`, `level`, `created_at`, `updated_at`) VALUES (1, 'ADMIN', 'Administrateur', 'Accès complet à la plateforme, gestion des utilisateurs, rôles et paramètres.', 'GLOBAL', 1, 100, '2026-12-17 18:42:16', '2026-12-17 18:42:16');
INSERT INTO `roles` (`id`, `code`, `name`, `description`, `scope`, `is_system`, `level`, `created_at`, `updated_at`) VALUES (2, 'DIRECTION', 'Direction', 'Vision stratégique : KPI, performances, risques, coûts, validations majeures.', 'GLOBAL', 1, 90, '2026-12-17 18:42:16', '2026-12-17 18:42:16');
INSERT INTO `roles` (`id`, `code`, `name`, `description`, `scope`, `is_system`, `level`, `created_at`, `updated_at`) VALUES (3, 'STOCK_MANAGER', 'Responsable stock', 'Pilotage des stocks, mouvements, inventaires, ajustements et alertes.', 'GLOBAL', 1, 70, '2026-12-17 18:42:16', '2026-12-17 18:42:16');
INSERT INTO `roles` (`id`, `code`, `name`, `description`, `scope`, `is_system`, `level`, `created_at`, `updated_at`) VALUES (4, 'WAREHOUSE_OPERATOR', 'Magasinier', 'Opérations physiques : réception, rangement, picking, colisage, expédition.', 'GLOBAL', 1, 40, '2026-12-17 18:42:16', '2026-12-17 18:42:16');
INSERT INTO `roles` (`id`, `code`, `name`, `description`, `scope`, `is_system`, `level`, `created_at`, `updated_at`) VALUES (5, 'PURCHASING', 'Responsable achats', 'Demandes d\'achat, commandes fournisseurs, réceptions et performance fournisseur.', 'GLOBAL', 1, 70, '2026-12-17 18:42:16', '2026-12-17 18:42:16');
INSERT INTO `roles` (`id`, `code`, `name`, `description`, `scope`, `is_system`, `level`, `created_at`, `updated_at`) VALUES (6, 'SALES', 'Responsable commercial', 'Commandes clients, disponibilités, réservations, livraisons et retours.', 'GLOBAL', 1, 70, '2026-12-17 18:42:16', '2026-12-17 18:42:16');
INSERT INTO `roles` (`id`, `code`, `name`, `description`, `scope`, `is_system`, `level`, `created_at`, `updated_at`) VALUES (7, 'ANALYST', 'Analyste / Data Analyst', 'Analyse des données, KPI, tendances, rapports et exploitation de l\'historique.', 'GLOBAL', 1, 60, '2026-12-17 18:42:16', '2026-12-17 18:42:16');

DROP TABLE IF EXISTS `sales_order_lines`;
CREATE TABLE `sales_order_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sales_order_id` bigint unsigned NOT NULL,
  `line_number` int unsigned NOT NULL DEFAULT '1',
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `lot_id` bigint unsigned DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `qty_ordered` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_reserved` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_backordered` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_picked` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_shipped` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_returned` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `unit_price` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `unit_cost` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `discount_pct` decimal(6,3) NOT NULL DEFAULT '0.000',
  `tax_rate` decimal(6,3) NOT NULL DEFAULT '0.000',
  `line_total` decimal(18,2) NOT NULL DEFAULT '0.00',
  `margin_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `line_status` enum('OPEN','PARTIALLY_RESERVED','RESERVED','PICKED','PACKED','SHIPPED','BACKORDER','CANCELLED','RETURNED') NOT NULL DEFAULT 'OPEN',
  `notes` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sol_order` (`sales_order_id`),
  KEY `idx_sol_product` (`product_id`),
  KEY `idx_sol_status` (`line_status`),
  KEY `fk_sol_variant` (`variant_id`),
  CONSTRAINT `fk_sol_order` FOREIGN KEY (`sales_order_id`) REFERENCES `sales_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sol_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sol_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2179 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sales_orders`;
CREATE TABLE `sales_orders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `customer_id` bigint unsigned NOT NULL,
  `warehouse_id` bigint unsigned NOT NULL,
  `status` enum('DRAFT','CONFIRMED','RESERVED','PARTIALLY_RESERVED','PICKING','PACKING','READY_TO_SHIP','SHIPPED','DELIVERED','PARTIALLY_DELIVERED','INVOICED','CANCELLED','ON_HOLD','RETURNED') NOT NULL DEFAULT 'DRAFT',
  `channel` enum('DIRECT','WEB','PHONE','EDI','B2B','RETAIL') NOT NULL DEFAULT 'DIRECT',
  `priority` enum('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  `order_date` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `requested_date` date DEFAULT NULL,
  `promised_date` date DEFAULT NULL,
  `shipped_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'XOF',
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `tax_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `shipping_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `discount_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `margin_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `stock_checked` tinyint(1) NOT NULL DEFAULT '0',
  `fully_reserved` tinyint(1) NOT NULL DEFAULT '0',
  `has_backorder` tinyint(1) NOT NULL DEFAULT '0',
  `shipping_address` varchar(500) DEFAULT NULL,
  `shipping_city` varchar(100) DEFAULT NULL,
  `shipping_postal_code` varchar(20) DEFAULT NULL,
  `shipping_country` varchar(80) DEFAULT NULL,
  `carrier` varchar(120) DEFAULT NULL,
  `tracking_number` varchar(120) DEFAULT NULL,
  `notes` text,
  `internal_notes` text,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_so_reference` (`reference`),
  KEY `idx_so_customer` (`customer_id`),
  KEY `idx_so_status_date` (`status`,`order_date`),
  KEY `idx_so_date` (`order_date`),
  KEY `idx_so_warehouse` (`warehouse_id`),
  KEY `fk_so_creator` (`created_by`),
  CONSTRAINT `fk_so_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_so_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_so_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=888 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `schema_migrations`;
CREATE TABLE `schema_migrations` (
  `version` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `checksum` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `serial_numbers`;
CREATE TABLE `serial_numbers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `lot_id` bigint unsigned DEFAULT NULL,
  `serial` varchar(120) NOT NULL,
  `status` enum('IN_STOCK','RESERVED','SHIPPED','RETURNED','SCRAPPED','LOST') NOT NULL DEFAULT 'IN_STOCK',
  `location_id` bigint unsigned DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `shipped_at` datetime DEFAULT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_serial` (`serial`),
  KEY `idx_serial_product` (`product_id`),
  KEY `idx_serial_status` (`status`),
  KEY `fk_serial_lot` (`lot_id`),
  CONSTRAINT `fk_serial_lot` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_serial_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=242 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(120) NOT NULL,
  `setting_value` text,
  `value_type` enum('STRING','INTEGER','DECIMAL','BOOLEAN','JSON') NOT NULL DEFAULT 'STRING',
  `category` varchar(60) NOT NULL DEFAULT 'general',
  `label` varchar(190) DEFAULT NULL,
  `description` varchar(500) DEFAULT NULL,
  `is_editable` tinyint(1) NOT NULL DEFAULT '1',
  `updated_by` bigint unsigned DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_settings_key` (`setting_key`),
  KEY `idx_settings_category` (`category`)
) ENGINE=InnoDB AUTO_INCREMENT=31 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (1, 'company_name', 'Ivoire Distribution', 'STRING', 'general', 'Raison sociale', 'Nom affiché dans l\'interface', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (2, 'company_currency', 'XOF', 'STRING', 'general', 'Devise', 'Devise par défaut de la plateforme', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (3, 'company_timezone', 'Africa/Abidjan', 'STRING', 'general', 'Fuseau horaire', 'Fuseau de référence', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (4, 'stock.valuation_method', 'AVERAGE', 'STRING', 'stock', 'Méthode de valorisation', 'AVERAGE, FIFO, LIFO ou STANDARD', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (5, 'stock.low_stock_ratio', '1.0', 'DECIMAL', 'stock', 'Ratio de seuil bas', 'Multiplicateur appliqué au point de commande', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (6, 'stock.overstock_days', '90', 'INTEGER', 'stock', 'Seuil de surstock (jours)', 'Couverture au-delà de laquelle le stock est jugé excédentaire', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (7, 'stock.dead_stock_days', '90', 'INTEGER', 'stock', 'Seuil de stock dormant (jours)', 'Durée sans mouvement déclenchant une alerte', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (8, 'stock.expiry_warning_days', '30', 'INTEGER', 'stock', 'Alerte expiration (jours)', 'Délai avant expiration déclenchant une alerte', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (9, 'stock.allow_negative', 'false', 'BOOLEAN', 'stock', 'Autoriser le stock négatif', 'Déconseillé : garantit l\'intégrité des quantités', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (10, 'abc.a_threshold', '80', 'DECIMAL', 'analytics', 'Seuil classe A (%)', 'Part cumulée de valeur définissant la classe A', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (11, 'abc.b_threshold', '95', 'DECIMAL', 'analytics', 'Seuil classe B (%)', 'Part cumulée de valeur définissant la classe B', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (12, 'xyz.x_threshold', '0.25', 'DECIMAL', 'analytics', 'Seuil classe X (CV)', 'Coefficient de variation maximal pour la classe X', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (13, 'xyz.y_threshold', '0.5', 'DECIMAL', 'analytics', 'Seuil classe Y (CV)', 'Coefficient de variation maximal pour la classe Y', 1, NULL, '2026-12-17 18:42:16');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (14, 'abc.refresh_days', '7', 'INTEGER', 'analytics', 'Période de recalcul ABC/XYZ (jours)', 'Fréquence de reclassification', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (15, 'forecast.default_horizon', '30', 'INTEGER', 'ai', 'Horizon de prévision (jours)', 'Horizon par défaut des prévisions de demande', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (16, 'forecast.history_days', '365', 'INTEGER', 'ai', 'Profondeur historique (jours)', 'Volume d\'historique utilisé par les modèles', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (17, 'forecast.min_observations', '14', 'INTEGER', 'ai', 'Observations minimales', 'Nombre minimal de points pour produire une prévision fiable', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (18, 'ai.confidence_threshold', '60', 'DECIMAL', 'ai', 'Seuil de confiance IA (%)', 'En dessous, la recommandation est signalée comme incertaine', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (19, 'ai.auto_execute_threshold', '85', 'DECIMAL', 'ai', 'Seuil d\'automatisation (%)', 'Au-dessus, une automatisation peut être envisagée (avec validation)', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (20, 'ai.require_human_validation', 'true', 'BOOLEAN', 'ai', 'Validation humaine obligatoire', 'Conserve le contrôle humain sur les décisions à impact', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (21, 'alert.dedup_window_hours', '24', 'INTEGER', 'alerts', 'Fenêtre d\'anti-doublon (heures)', 'Délai avant de re-signaler une alerte identique', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (22, 'alert.max_per_scan', '500', 'INTEGER', 'alerts', 'Alertes maximales par analyse', 'Protection contre les tempêtes d\'alertes', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (23, 'purchasing.approval_threshold', '3000000', 'DECIMAL', 'purchasing', 'Seuil d\'approbation (montant)', 'Au-dessus, une validation supplémentaire est requise', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (24, 'wms.pick_strategy', 'FEFO', 'STRING', 'wms', 'Stratégie de prélèvement', 'FIFO, FEFO ou LIFO', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (25, 'wms.auto_putaway', 'true', 'BOOLEAN', 'wms', 'Rangement automatique suggéré', 'Propose un emplacement à la réception', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (26, 'wms.crossdock_enabled', 'true', 'BOOLEAN', 'wms', 'Cross-docking activé', 'Permet l\'expédition directe sans stockage', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (27, 'sales.allow_backorder', 'true', 'BOOLEAN', 'sales', 'Backorders autorisés', 'Accepte les commandes au-delà du stock disponible', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (28, 'sales.reservation_ttl_hours', '72', 'INTEGER', 'sales', 'Durée de validité d\'une réservation (heures)', 'Au-delà, la réservation peut être libérée', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (29, 'returns.auto_restock', 'false', 'BOOLEAN', 'returns', 'Remise en stock automatique', 'Déconseillé : préférer un contrôle qualité', 1, NULL, '2026-12-17 18:42:17');
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `value_type`, `category`, `label`, `description`, `is_editable`, `updated_by`, `updated_at`) VALUES (30, 'audit.retention_days', '730', 'INTEGER', 'audit', 'Durée de conservation du journal (jours)', 'Conformité et analyse des incidents', 1, NULL, '2026-12-17 18:42:17');

DROP TABLE IF EXISTS `simulations`;
CREATE TABLE `simulations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `name` varchar(190) NOT NULL,
  `scenario_type` enum('DEMAND_CHANGE','SUPPLIER_DELAY','WAREHOUSE_DOWN','LEAD_TIME_CHANGE','COST_CHANGE','STOCK_POLICY_CHANGE','CUSTOM') NOT NULL,
  `parameters` json NOT NULL,
  `scope_filter` json DEFAULT NULL,
  `results` json DEFAULT NULL,
  `baseline_metrics` json DEFAULT NULL,
  `impact_summary` text,
  `recommendation` text,
  `risk_score` decimal(5,2) DEFAULT NULL,
  `status` enum('PENDING','RUNNING','COMPLETED','FAILED') NOT NULL DEFAULT 'PENDING',
  `created_by` bigint unsigned DEFAULT NULL,
  `run_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sim_reference` (`reference`),
  KEY `idx_sim_status` (`status`),
  KEY `fk_sim_user` (`created_by`),
  CONSTRAINT `fk_sim_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `sites`;
CREATE TABLE `sites` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(40) NOT NULL,
  `name` varchar(150) NOT NULL,
  `site_type` enum('HEADQUARTERS','WAREHOUSE','FACTORY','STORE','OFFICE','TRANSIT') NOT NULL DEFAULT 'WAREHOUSE',
  `address_line1` varchar(190) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `country` varchar(80) DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `timezone` varchar(60) NOT NULL DEFAULT 'Africa/Abidjan',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sites_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `stock_items`;
CREATE TABLE `stock_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `lot_id` bigint unsigned DEFAULT NULL,
  `location_id` bigint unsigned NOT NULL,
  `warehouse_id` bigint unsigned NOT NULL,
  `qty_on_hand` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_reserved` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_blocked` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_in_transit` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_in_receiving` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_in_preparation` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `unit_cost` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `last_movement_at` datetime DEFAULT NULL,
  `last_count_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_stock_slot` (`product_id`,`variant_id`,`lot_id`,`location_id`),
  KEY `idx_stock_product` (`product_id`),
  KEY `idx_stock_warehouse` (`warehouse_id`),
  KEY `idx_stock_location` (`location_id`),
  KEY `idx_stock_lot` (`lot_id`),
  KEY `fk_stock_variant` (`variant_id`),
  CONSTRAINT `fk_stock_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_stock_lot` FOREIGN KEY (`lot_id`) REFERENCES `lots` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_stock_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_stock_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_stock_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=135 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `stock_movements`;
CREATE TABLE `stock_movements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `movement_type` enum('RECEIPT','PUTAWAY','TRANSFER_OUT','TRANSFER_IN','PICK','SHIPMENT','ADJUSTMENT_IN','ADJUSTMENT_OUT','RETURN_IN','SCRAP','PRODUCTION','CROSSDOCK','REPLENISH_OUT','REPLENISH_IN','INVENTORY_GAIN','INVENTORY_LOSS','RESERVATION','RELEASE','BLOCK','UNBLOCK') NOT NULL,
  `direction` enum('IN','OUT','NEUTRAL') NOT NULL,
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `lot_id` bigint unsigned DEFAULT NULL,
  `serial_id` bigint unsigned DEFAULT NULL,
  `from_location_id` bigint unsigned DEFAULT NULL,
  `to_location_id` bigint unsigned DEFAULT NULL,
  `from_warehouse_id` bigint unsigned DEFAULT NULL,
  `to_warehouse_id` bigint unsigned DEFAULT NULL,
  `quantity` decimal(18,4) NOT NULL,
  `quantity_before` decimal(18,4) DEFAULT NULL,
  `quantity_after` decimal(18,4) DEFAULT NULL,
  `unit_cost` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `total_cost` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `source_type` enum('GOODS_RECEIPT','SALES_ORDER','TRANSFER','INVENTORY','ADJUSTMENT','RETURN','PURCHASE_ORDER','MANUAL','SYSTEM','SHIPMENT') NOT NULL DEFAULT 'MANUAL',
  `source_id` bigint unsigned DEFAULT NULL,
  `source_reference` varchar(80) DEFAULT NULL,
  `reason_code` varchar(60) DEFAULT NULL,
  `reason_label` varchar(190) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `username` varchar(190) DEFAULT NULL,
  `performed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_movement_reference` (`reference`),
  KEY `idx_mv_product_date` (`product_id`,`performed_at`),
  KEY `idx_mv_type_date` (`movement_type`,`performed_at`),
  KEY `idx_mv_source` (`source_type`,`source_id`),
  KEY `idx_mv_performed` (`performed_at`),
  KEY `idx_mv_warehouse` (`from_warehouse_id`,`to_warehouse_id`),
  KEY `fk_mv_from_loc` (`from_location_id`),
  KEY `fk_mv_to_loc` (`to_location_id`),
  KEY `fk_mv_user` (`user_id`),
  CONSTRAINT `fk_mv_from_loc` FOREIGN KEY (`from_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mv_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mv_to_loc` FOREIGN KEY (`to_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2701 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `stock_reservations`;
CREATE TABLE `stock_reservations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `lot_id` bigint unsigned DEFAULT NULL,
  `location_id` bigint unsigned NOT NULL,
  `warehouse_id` bigint unsigned NOT NULL,
  `quantity` decimal(18,4) NOT NULL,
  `released_qty` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `source_type` enum('SALES_ORDER','TRANSFER','PRODUCTION','MANUAL') NOT NULL DEFAULT 'SALES_ORDER',
  `source_id` bigint unsigned DEFAULT NULL,
  `source_reference` varchar(80) DEFAULT NULL,
  `status` enum('ACTIVE','PARTIALLY_RELEASED','RELEASED','CONSUMED','EXPIRED') NOT NULL DEFAULT 'ACTIVE',
  `expires_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reservation_ref` (`reference`),
  KEY `idx_res_product` (`product_id`,`status`),
  KEY `idx_res_source` (`source_type`,`source_id`),
  KEY `idx_res_location` (`location_id`),
  KEY `fk_res_user` (`created_by`),
  CONSTRAINT `fk_res_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_res_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_res_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `supplier_contracts`;
CREATE TABLE `supplier_contracts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint unsigned NOT NULL,
  `reference` varchar(80) NOT NULL,
  `title` varchar(190) NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `value` decimal(18,2) DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'XOF',
  `status` enum('DRAFT','ACTIVE','EXPIRED','TERMINATED') NOT NULL DEFAULT 'DRAFT',
  `file_path` varchar(255) DEFAULT NULL,
  `terms` text,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_contract_ref` (`reference`),
  KEY `idx_contract_supplier` (`supplier_id`),
  CONSTRAINT `fk_contract_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `supplier_scorecards`;
CREATE TABLE `supplier_scorecards` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint unsigned NOT NULL,
  `period_start` date NOT NULL,
  `period_end` date NOT NULL,
  `orders_total` int unsigned NOT NULL DEFAULT '0',
  `orders_on_time` int unsigned NOT NULL DEFAULT '0',
  `orders_late` int unsigned NOT NULL DEFAULT '0',
  `avg_delay_days` decimal(8,2) NOT NULL DEFAULT '0.00',
  `qty_ordered` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_delivered` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_rejected` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `returns_count` int unsigned NOT NULL DEFAULT '0',
  `incidents_count` int unsigned NOT NULL DEFAULT '0',
  `fill_rate` decimal(6,2) DEFAULT NULL,
  `on_time_rate` decimal(6,2) DEFAULT NULL,
  `quality_rate` decimal(6,2) DEFAULT NULL,
  `score_timeliness` decimal(5,2) DEFAULT NULL,
  `score_quality` decimal(5,2) DEFAULT NULL,
  `score_quantity` decimal(5,2) DEFAULT NULL,
  `score_reliability` decimal(5,2) DEFAULT NULL,
  `score_global` decimal(5,2) DEFAULT NULL,
  `computed_by` enum('SYSTEM','AI','MANUAL') NOT NULL DEFAULT 'SYSTEM',
  `computed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_scorecard_period` (`supplier_id`,`period_start`,`period_end`),
  KEY `idx_scorecard_supplier` (`supplier_id`),
  CONSTRAINT `fk_scorecard_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `suppliers`;
CREATE TABLE `suppliers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(40) NOT NULL,
  `name` varchar(190) NOT NULL,
  `legal_name` varchar(190) DEFAULT NULL,
  `tax_id` varchar(60) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `website` varchar(190) DEFAULT NULL,
  `address_line1` varchar(190) DEFAULT NULL,
  `address_line2` varchar(190) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `country` varchar(80) DEFAULT NULL,
  `currency` char(3) NOT NULL DEFAULT 'XOF',
  `payment_terms_days` int unsigned NOT NULL DEFAULT '30',
  `incoterm` varchar(20) DEFAULT NULL,
  `default_lead_time` int unsigned NOT NULL DEFAULT '7',
  `min_order_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `rating` decimal(3,2) DEFAULT NULL,
  `score_global` decimal(5,2) DEFAULT NULL,
  `score_timeliness` decimal(5,2) DEFAULT NULL,
  `score_quality` decimal(5,2) DEFAULT NULL,
  `score_quantity` decimal(5,2) DEFAULT NULL,
  `score_reliability` decimal(5,2) DEFAULT NULL,
  `score_computed_at` datetime DEFAULT NULL,
  `risk_level` enum('LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'LOW',
  `status` enum('ACTIVE','ON_HOLD','SUSPENDED','BLACKLISTED','ARCHIVED') NOT NULL DEFAULT 'ACTIVE',
  `is_preferred` tinyint(1) NOT NULL DEFAULT '0',
  `notes` text,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_suppliers_code` (`code`),
  KEY `idx_suppliers_name` (`name`),
  KEY `idx_suppliers_status` (`status`),
  KEY `idx_suppliers_score` (`score_global`),
  KEY `fk_suppliers_creator` (`created_by`),
  CONSTRAINT `fk_suppliers_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `transfer_lines`;
CREATE TABLE `transfer_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `transfer_id` bigint unsigned NOT NULL,
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `lot_id` bigint unsigned DEFAULT NULL,
  `from_location_id` bigint unsigned DEFAULT NULL,
  `to_location_id` bigint unsigned DEFAULT NULL,
  `qty_requested` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_shipped` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_received` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `unit_cost` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `line_status` enum('PENDING','READY','SHIPPED','RECEIVED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tl_transfer` (`transfer_id`),
  KEY `idx_tl_product` (`product_id`),
  KEY `fk_tl_from` (`from_location_id`),
  KEY `fk_tl_to` (`to_location_id`),
  CONSTRAINT `fk_tl_from` FOREIGN KEY (`from_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tl_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tl_to` FOREIGN KEY (`to_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tl_transfer` FOREIGN KEY (`transfer_id`) REFERENCES `transfers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `transfers`;
CREATE TABLE `transfers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `transfer_type` enum('INTERNAL','INTER_WAREHOUSE','INTER_SITE','REPLENISHMENT','RETURN_TO_SUPPLIER') NOT NULL DEFAULT 'INTERNAL',
  `from_warehouse_id` bigint unsigned NOT NULL,
  `to_warehouse_id` bigint unsigned NOT NULL,
  `status` enum('DRAFT','PENDING_APPROVAL','APPROVED','IN_TRANSIT','PARTIALLY_RECEIVED','RECEIVED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  `priority` enum('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  `requested_by` bigint unsigned DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `shipped_at` datetime DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `expected_date` date DEFAULT NULL,
  `reason` varchar(500) DEFAULT NULL,
  `notes` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transfers_reference` (`reference`),
  KEY `idx_transfers_from` (`from_warehouse_id`),
  KEY `idx_transfers_to` (`to_warehouse_id`),
  KEY `idx_transfers_status` (`status`),
  KEY `fk_transfers_req` (`requested_by`),
  KEY `fk_transfers_appr` (`approved_by`),
  CONSTRAINT `fk_transfers_appr` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_transfers_from` FOREIGN KEY (`from_warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_transfers_req` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_transfers_to` FOREIGN KEY (`to_warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `unit_conversions`;
CREATE TABLE `unit_conversions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `from_unit_id` int unsigned NOT NULL,
  `to_unit_id` int unsigned NOT NULL,
  `factor` decimal(20,8) NOT NULL,
  `product_id` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_conv` (`from_unit_id`,`to_unit_id`,`product_id`),
  KEY `idx_conv_product` (`product_id`),
  KEY `fk_conv_to` (`to_unit_id`),
  CONSTRAINT `fk_conv_from` FOREIGN KEY (`from_unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conv_to` FOREIGN KEY (`to_unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `unit_conversions` (`id`, `from_unit_id`, `to_unit_id`, `factor`, `product_id`, `created_at`) VALUES (1, 2, 1, '12.00000000', NULL, '2026-12-17 18:42:16');
INSERT INTO `unit_conversions` (`id`, `from_unit_id`, `to_unit_id`, `factor`, `product_id`, `created_at`) VALUES (2, 3, 2, '48.00000000', NULL, '2026-12-17 18:42:16');
INSERT INTO `unit_conversions` (`id`, `from_unit_id`, `to_unit_id`, `factor`, `product_id`, `created_at`) VALUES (3, 6, 4, '1000.00000000', NULL, '2026-12-17 18:42:16');
INSERT INTO `unit_conversions` (`id`, `from_unit_id`, `to_unit_id`, `factor`, `product_id`, `created_at`) VALUES (4, 4, 5, '1000.00000000', NULL, '2026-12-17 18:42:16');
INSERT INTO `unit_conversions` (`id`, `from_unit_id`, `to_unit_id`, `factor`, `product_id`, `created_at`) VALUES (5, 7, 8, '1000.00000000', NULL, '2026-12-17 18:42:16');

DROP TABLE IF EXISTS `units`;
CREATE TABLE `units` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `name` varchar(80) NOT NULL,
  `symbol` varchar(20) NOT NULL,
  `category` enum('QUANTITY','WEIGHT','VOLUME','LENGTH','TIME','SURFACE') NOT NULL DEFAULT 'QUANTITY',
  `is_base` tinyint(1) NOT NULL DEFAULT '0',
  `decimal_places` tinyint unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_units_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (1, 'PCE', 'Pièce', 'pce', 'QUANTITY', 1, 0, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (2, 'BOX', 'Carton', 'ctn', 'QUANTITY', 0, 0, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (3, 'PLT', 'Palette', 'plt', 'QUANTITY', 0, 0, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (4, 'KG', 'Kilogramme', 'kg', 'WEIGHT', 1, 3, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (5, 'G', 'Gramme', 'g', 'WEIGHT', 0, 0, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (6, 'T', 'Tonne', 't', 'WEIGHT', 0, 3, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (7, 'L', 'Litre', 'L', 'VOLUME', 1, 3, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (8, 'ML', 'Millilitre', 'mL', 'VOLUME', 0, 0, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (9, 'M', 'Mètre', 'm', 'LENGTH', 1, 2, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (10, 'M2', 'Mètre carré', 'm²', 'SURFACE', 1, 2, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (11, 'M3', 'Mètre cube', 'm³', 'VOLUME', 0, 4, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (12, 'H', 'Heure', 'h', 'TIME', 1, 2, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (13, 'J', 'Jour', 'j', 'TIME', 0, 0, 1);
INSERT INTO `units` (`id`, `code`, `name`, `symbol`, `category`, `is_base`, `decimal_places`, `is_active`) VALUES (14, 'LOT', 'Lot', 'lot', 'QUANTITY', 0, 0, 1);

DROP TABLE IF EXISTS `user_roles`;
CREATE TABLE `user_roles` (
  `user_id` bigint unsigned NOT NULL,
  `role_id` int unsigned NOT NULL,
  `granted_by` bigint unsigned DEFAULT NULL,
  `granted_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`,`role_id`),
  KEY `idx_ur_role` (`role_id`),
  KEY `fk_ur_granted` (`granted_by`),
  CONSTRAINT `fk_ur_granted` FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ur_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ur_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `user_roles` (`user_id`, `role_id`, `granted_by`, `granted_at`) VALUES (1, 1, NULL, '2026-12-17 18:42:16');

DROP TABLE IF EXISTS `user_sessions`;
CREATE TABLE `user_sessions` (
  `id` char(64) NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `payload` mediumtext,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_activity` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sessions_user` (`user_id`),
  KEY `idx_sessions_expiry` (`expires_at`),
  CONSTRAINT `fk_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` char(36) NOT NULL,
  `username` varchar(60) NOT NULL,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `first_name` varchar(80) DEFAULT NULL,
  `last_name` varchar(80) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `job_title` varchar(120) DEFAULT NULL,
  `department` varchar(120) DEFAULT NULL,
  `avatar_color` varchar(20) NOT NULL DEFAULT '#2563eb',
  `locale` varchar(10) NOT NULL DEFAULT 'fr',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `must_change_pwd` tinyint(1) NOT NULL DEFAULT '0',
  `failed_attempts` int unsigned NOT NULL DEFAULT '0',
  `locked_until` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `last_login_ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_uuid` (`uuid`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_active` (`is_active`,`deleted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `users` (`id`, `uuid`, `username`, `email`, `password_hash`, `first_name`, `last_name`, `phone`, `job_title`, `department`, `avatar_color`, `locale`, `is_active`, `must_change_pwd`, `failed_attempts`, `locked_until`, `last_login_at`, `last_login_ip`, `created_at`, `updated_at`, `deleted_at`) VALUES (1, 'abe408fa-eecd-4061-9e2b-19971d79dd68', 'admin', 'a-renseigner@example.invalid', '$2y$10$IrXlaUYROHJ7JlmiyXZFcOnrlKTnYSMAb0xhsXJc9RBoAcsxam.4a', 'Administrateur', 'Administrateur', NULL, 'Administrateur de la plateforme', 'Systèmes', '#4f46e5', 'fr', 1, 1, 0, NULL, NULL, NULL, '2026-12-17 18:42:16', '2026-12-17 18:42:16', NULL);

DROP TABLE IF EXISTS `warehouse_task_lines`;
CREATE TABLE `warehouse_task_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `line_number` int unsigned NOT NULL DEFAULT '1',
  `product_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned DEFAULT NULL,
  `lot_id` bigint unsigned DEFAULT NULL,
  `from_location_id` bigint unsigned DEFAULT NULL,
  `to_location_id` bigint unsigned DEFAULT NULL,
  `qty_expected` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_done` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `qty_short` decimal(18,4) NOT NULL DEFAULT '0.0000',
  `scanner_code` varchar(120) DEFAULT NULL,
  `sequence_no` int unsigned DEFAULT NULL,
  `status` enum('PENDING','PICKED','PLACED','SHORT','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `completed_at` datetime DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tskline_task` (`task_id`),
  KEY `idx_tskline_product` (`product_id`),
  KEY `idx_tskline_status` (`status`),
  KEY `fk_tskline_from` (`from_location_id`),
  KEY `fk_tskline_to` (`to_location_id`),
  CONSTRAINT `fk_tskline_from` FOREIGN KEY (`from_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tskline_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tskline_task` FOREIGN KEY (`task_id`) REFERENCES `warehouse_tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tskline_to` FOREIGN KEY (`to_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `warehouse_tasks`;
CREATE TABLE `warehouse_tasks` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(60) NOT NULL,
  `task_type` enum('PUTAWAY','PICK','PACK','SHIP','REPLENISH','CROSSDOCK','COUNT','TRANSFER','INSPECT') NOT NULL,
  `warehouse_id` bigint unsigned NOT NULL,
  `status` enum('PENDING','ASSIGNED','IN_PROGRESS','PARTIAL','COMPLETED','CANCELLED','BLOCKED') NOT NULL DEFAULT 'PENDING',
  `priority` enum('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  `assigned_to` bigint unsigned DEFAULT NULL,
  `assigned_at` datetime DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `due_at` datetime DEFAULT NULL,
  `source_type` enum('GOODS_RECEIPT','SALES_ORDER','DELIVERY','TRANSFER','REPLENISHMENT','INVENTORY','MANUAL') NOT NULL,
  `source_id` bigint unsigned DEFAULT NULL,
  `source_reference` varchar(80) DEFAULT NULL,
  `from_location_id` bigint unsigned DEFAULT NULL,
  `to_location_id` bigint unsigned DEFAULT NULL,
  `total_lines` int unsigned NOT NULL DEFAULT '0',
  `completed_lines` int unsigned NOT NULL DEFAULT '0',
  `estimated_minutes` int unsigned DEFAULT NULL,
  `actual_minutes` int unsigned DEFAULT NULL,
  `notes` text,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_task_reference` (`reference`),
  KEY `idx_task_type_status` (`task_type`,`status`),
  KEY `idx_task_assignee` (`assigned_to`,`status`),
  KEY `idx_task_source` (`source_type`,`source_id`),
  KEY `idx_task_warehouse` (`warehouse_id`),
  KEY `fk_task_creator` (`created_by`),
  CONSTRAINT `fk_task_assignee` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_task_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_task_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `warehouses`;
CREATE TABLE `warehouses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `site_id` bigint unsigned NOT NULL,
  `code` varchar(40) NOT NULL,
  `name` varchar(150) NOT NULL,
  `warehouse_type` enum('CENTRAL','REGIONAL','TRANSIT','COLD','HAZMAT','BONDED') NOT NULL DEFAULT 'CENTRAL',
  `manager_id` bigint unsigned DEFAULT NULL,
  `address_line1` varchar(190) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `country` varchar(80) DEFAULT NULL,
  `total_area_m2` decimal(12,2) DEFAULT NULL,
  `usable_area_m2` decimal(12,2) DEFAULT NULL,
  `max_pallet_positions` int unsigned DEFAULT NULL,
  `temperature_min` decimal(6,2) DEFAULT NULL,
  `temperature_max` decimal(6,2) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_warehouses_code` (`code`),
  KEY `idx_warehouses_site` (`site_id`),
  KEY `fk_warehouses_manager` (`manager_id`),
  CONSTRAINT `fk_warehouses_manager` FOREIGN KEY (`manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_warehouses_site` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP TABLE IF EXISTS `zones`;
CREATE TABLE `zones` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `warehouse_id` bigint unsigned NOT NULL,
  `code` varchar(40) NOT NULL,
  `name` varchar(150) NOT NULL,
  `zone_type` enum('RECEIVING','STORAGE','PICKING','PACKING','SHIPPING','QUARANTINE','RETURNS','CROSSDOCK','DANGER') NOT NULL DEFAULT 'STORAGE',
  `pick_priority` int unsigned NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_zones_code` (`warehouse_id`,`code`),
  KEY `idx_zones_warehouse` (`warehouse_id`),
  KEY `idx_zones_type` (`zone_type`),
  CONSTRAINT `fk_zones_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=33 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP VIEW IF EXISTS `v_expiring_stock`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_expiring_stock` AS select `l`.`id` AS `lot_id`,`l`.`lot_number` AS `lot_number`,`l`.`expiry_date` AS `expiry_date`,(to_days(`l`.`expiry_date`) - to_days(curdate())) AS `days_to_expiry`,`p`.`id` AS `product_id`,`p`.`sku` AS `sku`,`p`.`name` AS `product_name`,`si`.`warehouse_id` AS `warehouse_id`,`si`.`location_id` AS `location_id`,`si`.`qty_on_hand` AS `qty_on_hand`,`si`.`unit_cost` AS `unit_cost`,(`si`.`qty_on_hand` * `si`.`unit_cost`) AS `value_at_risk` from ((`lots` `l` join `products` `p` on((`p`.`id` = `l`.`product_id`))) join `stock_items` `si` on(((`si`.`lot_id` = `l`.`id`) and (`si`.`qty_on_hand` > 0)))) where (`l`.`expiry_date` is not null);

DROP VIEW IF EXISTS `v_stock_availability`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_stock_availability` AS select `si`.`product_id` AS `product_id`,`si`.`variant_id` AS `variant_id`,`si`.`warehouse_id` AS `warehouse_id`,`p`.`sku` AS `sku`,`p`.`name` AS `product_name`,`p`.`min_stock` AS `min_stock`,`p`.`max_stock` AS `max_stock`,`p`.`safety_stock` AS `safety_stock`,`p`.`reorder_point` AS `reorder_point`,`p`.`cost_price` AS `cost_price`,`p`.`selling_price` AS `selling_price`,`p`.`abc_class` AS `abc_class`,`p`.`xyz_class` AS `xyz_class`,sum(`si`.`qty_on_hand`) AS `qty_on_hand`,sum(`si`.`qty_reserved`) AS `qty_reserved`,sum(`si`.`qty_blocked`) AS `qty_blocked`,sum(`si`.`qty_in_transit`) AS `qty_in_transit`,sum(`si`.`qty_in_receiving`) AS `qty_in_receiving`,sum(`si`.`qty_in_preparation`) AS `qty_in_preparation`,sum(((`si`.`qty_on_hand` - `si`.`qty_reserved`) - `si`.`qty_blocked`)) AS `qty_available`,sum((((`si`.`qty_on_hand` - `si`.`qty_reserved`) - `si`.`qty_blocked`) * `si`.`unit_cost`)) AS `stock_value`,max(`si`.`last_movement_at`) AS `last_movement_at` from (`stock_items` `si` join `products` `p` on((`p`.`id` = `si`.`product_id`))) group by `si`.`product_id`,`si`.`variant_id`,`si`.`warehouse_id`;

DROP VIEW IF EXISTS `v_supplier_performance`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_supplier_performance` AS select `s`.`id` AS `supplier_id`,`s`.`code` AS `code`,`s`.`name` AS `supplier_name`,count(distinct `po`.`id`) AS `total_orders`,sum((case when (`po`.`is_late` = 1) then 1 else 0 end)) AS `late_orders`,sum((case when (`po`.`status` in ('RECEIVED','CLOSED')) then 1 else 0 end)) AS `completed_orders`,round(avg((case when (`po`.`is_late` = 1) then `po`.`delay_days` end)),2) AS `avg_delay_days`,coalesce(sum(`po`.`total_amount`),0) AS `total_purchase_value`,sum((case when (`gr`.`quality_decision` in ('REJECTED','PARTIALLY_REJECTED')) then 1 else 0 end)) AS `quality_incidents`,coalesce(avg(`gr`.`delay_days`),0) AS `avg_receipt_delay` from ((`suppliers` `s` left join `purchase_orders` `po` on((`po`.`supplier_id` = `s`.`id`))) left join `goods_receipts` `gr` on((`gr`.`purchase_order_id` = `po`.`id`))) where (`s`.`deleted_at` is null) group by `s`.`id`,`s`.`code`,`s`.`name`;

SET FOREIGN_KEY_CHECKS = 1;
