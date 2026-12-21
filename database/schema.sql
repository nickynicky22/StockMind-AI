-- ============================================================================
--  STOCKMIND AI  —  Plateforme intelligente de gestion des stocks & Supply Chain
--  Schéma de base de données MySQL 8+
--  ---------------------------------------------------------------------------
--  Organisation du schéma :
--    01. Sécurité, rôles, permissions, audit
--    02. Référentiels produits (catégories, marques, unités, produits, lots)
--    03. Tiers (fournisseurs, clients, contacts, contrats, scoring)
--    04. Structure logistique (sites, entrepôts, zones, racks, emplacements)
--    05. Stocks (niveaux, mouvements, réservations, transferts, inventaires)
--    06. Achats (demandes, commandes, réceptions, contrôles)
--    07. Ventes (commandes, livraisons, retours, backorders)
--    08. WMS (tâches : put-away, picking, packing, réappro, cross-docking)
--    09. Événements, alertes, notifications
--    10. Intelligence artificielle (conversations, recommandations, prévisions,
--        anomalies, décisions, instantanés KPI)
--    11. Vues analytiques
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- 01. SÉCURITÉ, RÔLES, PERMISSIONS, AUDIT
-- ============================================================================

CREATE TABLE IF NOT EXISTS users (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid              CHAR(36)        NOT NULL,
  username          VARCHAR(60)     NOT NULL,
  email             VARCHAR(190)    NOT NULL,
  password_hash     VARCHAR(255)    NOT NULL,
  first_name        VARCHAR(80)     NULL,
  last_name         VARCHAR(80)     NULL,
  phone             VARCHAR(40)     NULL,
  job_title         VARCHAR(120)    NULL,
  department        VARCHAR(120)    NULL,
  avatar_color      VARCHAR(20)     NOT NULL DEFAULT '#2563eb',
  locale            VARCHAR(10)     NOT NULL DEFAULT 'fr',
  is_active         TINYINT(1)      NOT NULL DEFAULT 1,
  must_change_pwd   TINYINT(1)      NOT NULL DEFAULT 0,
  failed_attempts   INT UNSIGNED    NOT NULL DEFAULT 0,
  locked_until      DATETIME        NULL,
  last_login_at     DATETIME        NULL,
  last_login_ip     VARCHAR(45)     NULL,
  created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at        DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_uuid (uuid),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_active (is_active, deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS roles (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code         VARCHAR(50)  NOT NULL,
  name         VARCHAR(100) NOT NULL,
  description  VARCHAR(255) NULL,
  scope        ENUM('GLOBAL','SITE','WAREHOUSE') NOT NULL DEFAULT 'GLOBAL',
  is_system    TINYINT(1)   NOT NULL DEFAULT 0,
  level        TINYINT UNSIGNED NOT NULL DEFAULT 50,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS permissions (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code         VARCHAR(80)  NOT NULL,
  module       VARCHAR(40)  NOT NULL,
  action       VARCHAR(40)  NOT NULL,
  description  VARCHAR(255) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_permissions_code (code),
  KEY idx_permissions_module (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_id        INT UNSIGNED NOT NULL,
  permission_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  KEY idx_rp_permission (permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS user_roles (
  user_id     BIGINT UNSIGNED NOT NULL,
  role_id     INT UNSIGNED    NOT NULL,
  granted_by  BIGINT UNSIGNED NULL,
  granted_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, role_id),
  KEY idx_ur_role (role_id),
  CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
  CONSTRAINT fk_ur_granted FOREIGN KEY (granted_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS user_sessions (
  id            CHAR(64)        NOT NULL,
  user_id       BIGINT UNSIGNED NOT NULL,
  ip_address    VARCHAR(45)     NULL,
  user_agent    VARCHAR(255)    NULL,
  payload       MEDIUMTEXT      NULL,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_activity DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at    DATETIME        NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sessions_user (user_id),
  KEY idx_sessions_expiry (expires_at),
  CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS password_resets (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       BIGINT UNSIGNED NOT NULL,
  token_hash    CHAR(64)        NOT NULL,
  requested_ip  VARCHAR(45)     NULL,
  expires_at    DATETIME        NOT NULL,
  used_at       DATETIME        NULL,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_password_resets_token (token_hash),
  KEY idx_password_resets_user (user_id),
  KEY idx_password_resets_expiry (expires_at),
  CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  username    VARCHAR(190)    NOT NULL,
  ip_address  VARCHAR(45)     NULL,
  successful  TINYINT(1)      NOT NULL DEFAULT 0,
  reason      VARCHAR(120)    NULL,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_login_username (username, created_at),
  KEY idx_login_ip (ip_address, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Journal d'audit : « Qui a fait quoi, quand, sur quelle donnée, dans quel contexte ? »
CREATE TABLE IF NOT EXISTS audit_log (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       BIGINT UNSIGNED NULL,
  username      VARCHAR(190)    NULL,
  action        VARCHAR(60)     NOT NULL,
  entity_type   VARCHAR(80)     NOT NULL,
  entity_id     VARCHAR(60)     NULL,
  entity_label  VARCHAR(255)    NULL,
  module        VARCHAR(40)     NULL,
  severity      ENUM('INFO','NOTICE','WARNING','CRITICAL') NOT NULL DEFAULT 'INFO',
  before_state  JSON            NULL,
  after_state   JSON            NULL,
  context       JSON            NULL,
  ip_address    VARCHAR(45)     NULL,
  user_agent    VARCHAR(255)    NULL,
  reference     VARCHAR(80)     NULL,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_entity (entity_type, entity_id),
  KEY idx_audit_user (user_id, created_at),
  KEY idx_audit_action (action, created_at),
  KEY idx_audit_created (created_at),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS settings (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  setting_key   VARCHAR(120) NOT NULL,
  setting_value TEXT         NULL,
  value_type    ENUM('STRING','INTEGER','DECIMAL','BOOLEAN','JSON') NOT NULL DEFAULT 'STRING',
  category      VARCHAR(60)  NOT NULL DEFAULT 'general',
  label         VARCHAR(190) NULL,
  description   VARCHAR(500) NULL,
  is_editable   TINYINT(1)   NOT NULL DEFAULT 1,
  updated_by    BIGINT UNSIGNED NULL,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_settings_key (setting_key),
  KEY idx_settings_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================================
-- 02. RÉFÉRENTIELS PRODUITS
-- ============================================================================

CREATE TABLE IF NOT EXISTS categories (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  parent_id   BIGINT UNSIGNED NULL,
  code        VARCHAR(40)     NOT NULL,
  name        VARCHAR(150)    NOT NULL,
  description VARCHAR(500)    NULL,
  path        VARCHAR(500)    NULL,
  is_active   TINYINT(1)      NOT NULL DEFAULT 1,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at  DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_code (code),
  KEY idx_categories_parent (parent_id),
  CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS brands (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(40)     NOT NULL,
  name        VARCHAR(150)    NOT NULL,
  country     VARCHAR(80)     NULL,
  website     VARCHAR(190)    NULL,
  description VARCHAR(500)    NULL,
  is_active   TINYINT(1)      NOT NULL DEFAULT 1,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at  DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_brands_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Unités de mesure et conversions (pièce, carton, palette, kg, litre...)
CREATE TABLE IF NOT EXISTS units (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code          VARCHAR(20)  NOT NULL,
  name          VARCHAR(80)  NOT NULL,
  symbol        VARCHAR(20)  NOT NULL,
  category      ENUM('QUANTITY','WEIGHT','VOLUME','LENGTH','TIME','SURFACE') NOT NULL DEFAULT 'QUANTITY',
  is_base       TINYINT(1)   NOT NULL DEFAULT 0,
  decimal_places TINYINT UNSIGNED NOT NULL DEFAULT 0,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_units_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS unit_conversions (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  from_unit_id   INT UNSIGNED    NOT NULL,
  to_unit_id     INT UNSIGNED    NOT NULL,
  factor         DECIMAL(20,8)  NOT NULL,
  product_id     BIGINT UNSIGNED NULL,
  created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_conv (from_unit_id, to_unit_id, product_id),
  KEY idx_conv_product (product_id),
  CONSTRAINT fk_conv_from FOREIGN KEY (from_unit_id) REFERENCES units (id) ON DELETE CASCADE,
  CONSTRAINT fk_conv_to FOREIGN KEY (to_unit_id) REFERENCES units (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS products (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sku                 VARCHAR(80)     NOT NULL,
  name                VARCHAR(190)    NOT NULL,
  description         TEXT            NULL,
  category_id         BIGINT UNSIGNED NULL,
  brand_id            BIGINT UNSIGNED NULL,
  unit_id             INT UNSIGNED    NULL,
  purchase_unit_id    INT UNSIGNED    NULL,
  barcode             VARCHAR(80)     NULL,
  product_type        ENUM('GOODS','RAW_MATERIAL','CONSUMABLE','SERVICE','PACKAGING') NOT NULL DEFAULT 'GOODS',
  -- Physique & logistique
  weight_kg           DECIMAL(12,4)   NULL,
  volume_m3           DECIMAL(12,6)   NULL,
  is_perishable       TINYINT(1)      NOT NULL DEFAULT 0,
  shelf_life_days     INT UNSIGNED    NULL,
  requires_lot        TINYINT(1)      NOT NULL DEFAULT 0,
  requires_serial     TINYINT(1)      NOT NULL DEFAULT 0,
  is_hazardous        TINYINT(1)      NOT NULL DEFAULT 0,
  storage_conditions  VARCHAR(255)    NULL,
  -- Politique de stock (règles de réapprovisionnement)
  min_stock           DECIMAL(18,4)   NOT NULL DEFAULT 0,
  max_stock           DECIMAL(18,4)   NOT NULL DEFAULT 0,
  safety_stock        DECIMAL(18,4)   NOT NULL DEFAULT 0,
  reorder_point       DECIMAL(18,4)   NOT NULL DEFAULT 0,
  reorder_quantity    DECIMAL(18,4)   NOT NULL DEFAULT 0,
  reorder_policy      ENUM('MANUAL','MIN_MAX','FIXED_QTY','EOQ','DYNAMIC_AI') NOT NULL DEFAULT 'MIN_MAX',
  lead_time_days      INT UNSIGNED    NOT NULL DEFAULT 7,
  -- Valorisation
  cost_price          DECIMAL(18,4)   NOT NULL DEFAULT 0,
  last_cost_price     DECIMAL(18,4)   NOT NULL DEFAULT 0,
  selling_price       DECIMAL(18,4)   NOT NULL DEFAULT 0,
  tax_rate            DECIMAL(6,3)    NOT NULL DEFAULT 0,
  currency            CHAR(3)         NOT NULL DEFAULT 'XOF',
  valuation_method    ENUM('FIFO','LIFO','AVERAGE','STANDARD') NOT NULL DEFAULT 'AVERAGE',
  -- Classification ABC / XYZ (recalculée par le moteur analytique)
  abc_class           ENUM('A','B','C','NA') NOT NULL DEFAULT 'NA',
  xyz_class           ENUM('X','Y','Z','NA') NOT NULL DEFAULT 'NA',
  abc_xyz_class       VARCHAR(4)      NULL,
  -- Suivi
  is_active           TINYINT(1)      NOT NULL DEFAULT 1,
  is_sellable         TINYINT(1)      NOT NULL DEFAULT 1,
  is_purchasable      TINYINT(1)      NOT NULL DEFAULT 1,
  image_path          VARCHAR(255)    NULL,
  created_by          BIGINT UNSIGNED NULL,
  created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at          DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_products_sku (sku),
  KEY idx_products_category (category_id),
  KEY idx_products_brand (brand_id),
  KEY idx_products_name (name),
  KEY idx_products_abc (abc_class, xyz_class),
  KEY idx_products_active (is_active, deleted_at),
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL,
  CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands (id) ON DELETE SET NULL,
  CONSTRAINT fk_products_unit FOREIGN KEY (unit_id) REFERENCES units (id) ON DELETE SET NULL,
  CONSTRAINT fk_products_punit FOREIGN KEY (purchase_unit_id) REFERENCES units (id) ON DELETE SET NULL,
  CONSTRAINT fk_products_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS product_variants (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id     BIGINT UNSIGNED NOT NULL,
  sku            VARCHAR(80)     NOT NULL,
  name           VARCHAR(190)    NOT NULL,
  attributes     JSON            NULL,
  barcode        VARCHAR(80)     NULL,
  cost_price     DECIMAL(18,4)   NULL,
  selling_price  DECIMAL(18,4)   NULL,
  is_active      TINYINT(1)      NOT NULL DEFAULT 1,
  created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_variants_sku (sku),
  KEY idx_variants_product (product_id),
  CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS product_barcodes (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id  BIGINT UNSIGNED NOT NULL,
  variant_id  BIGINT UNSIGNED NULL,
  barcode     VARCHAR(80)     NOT NULL,
  barcode_type ENUM('EAN13','EAN8','UPC','CODE128','QR','INTERNAL') NOT NULL DEFAULT 'EAN13',
  is_primary  TINYINT(1)      NOT NULL DEFAULT 1,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_barcode (barcode),
  KEY idx_barcode_product (product_id),
  CONSTRAINT fk_barcode_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_barcode_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Lots : traçabilité et gestion des dates d'expiration
CREATE TABLE IF NOT EXISTS lots (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id     BIGINT UNSIGNED NOT NULL,
  lot_number     VARCHAR(80)     NOT NULL,
  supplier_id    BIGINT UNSIGNED NULL,
  manufacture_date DATE          NULL,
  expiry_date    DATE            NULL,
  received_date  DATE            NULL,
  status         ENUM('AVAILABLE','QUARANTINE','BLOCKED','EXPIRED','CONSUMED') NOT NULL DEFAULT 'AVAILABLE',
  notes          VARCHAR(500)    NULL,
  created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lot (product_id, lot_number),
  KEY idx_lots_expiry (expiry_date),
  KEY idx_lots_status (status),
  CONSTRAINT fk_lots_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS serial_numbers (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id    BIGINT UNSIGNED NOT NULL,
  lot_id        BIGINT UNSIGNED NULL,
  serial        VARCHAR(120)    NOT NULL,
  status        ENUM('IN_STOCK','RESERVED','SHIPPED','RETURNED','SCRAPPED','LOST') NOT NULL DEFAULT 'IN_STOCK',
  location_id   BIGINT UNSIGNED NULL,
  received_at   DATETIME        NULL,
  shipped_at    DATETIME        NULL,
  customer_id   BIGINT UNSIGNED NULL,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_serial (serial),
  KEY idx_serial_product (product_id),
  KEY idx_serial_status (status),
  CONSTRAINT fk_serial_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_serial_lot FOREIGN KEY (lot_id) REFERENCES lots (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Documentation interne exploitable par le copilote IA (RAG)
CREATE TABLE IF NOT EXISTS documents (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title        VARCHAR(255)    NOT NULL,
  category     VARCHAR(80)     NOT NULL DEFAULT 'GENERAL',
  content      MEDIUMTEXT      NOT NULL,
  tags         VARCHAR(255)    NULL,
  source       VARCHAR(190)    NULL,
  version      VARCHAR(30)     NOT NULL DEFAULT '1.0',
  is_indexed   TINYINT(1)      NOT NULL DEFAULT 1,
  indexed_at   DATETIME        NULL,
  created_by   BIGINT UNSIGNED NULL,
  created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_documents_category (category),
  FULLTEXT KEY ft_documents (title, content, tags)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Fichiers joints à la base documentaire. Les octets sont stockés hors du
-- dossier public ; la base ne conserve que les métadonnées.
CREATE TABLE IF NOT EXISTS files (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid          CHAR(36)        NOT NULL,
  document_id   BIGINT UNSIGNED NULL,
  original_name VARCHAR(255)    NOT NULL,
  stored_name   VARCHAR(190)    NOT NULL,
  mime_type     VARCHAR(120)    NOT NULL,
  size_bytes    BIGINT UNSIGNED NOT NULL,
  sha256        CHAR(64)        NOT NULL,
  category      VARCHAR(60)     NOT NULL DEFAULT 'DOCUMENT',
  uploaded_by   BIGINT UNSIGNED NULL,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at    DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_files_uuid (uuid),
  KEY idx_files_document (document_id),
  KEY idx_files_uploader (uploaded_by),
  CONSTRAINT fk_files_document FOREIGN KEY (document_id) REFERENCES documents (id) ON DELETE CASCADE,
  CONSTRAINT fk_files_uploader FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================================
-- 03. TIERS : FOURNISSEURS, CLIENTS, CONTACTS
-- ============================================================================

CREATE TABLE IF NOT EXISTS suppliers (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code               VARCHAR(40)     NOT NULL,
  name               VARCHAR(190)    NOT NULL,
  legal_name         VARCHAR(190)    NULL,
  tax_id             VARCHAR(60)     NULL,
  email              VARCHAR(190)    NULL,
  phone              VARCHAR(40)     NULL,
  website            VARCHAR(190)    NULL,
  address_line1      VARCHAR(190)    NULL,
  address_line2      VARCHAR(190)    NULL,
  city               VARCHAR(100)    NULL,
  postal_code        VARCHAR(20)     NULL,
  country            VARCHAR(80)     NULL,
  -- Conditions commerciales
  currency           CHAR(3)         NOT NULL DEFAULT 'XOF',
  payment_terms_days INT UNSIGNED    NOT NULL DEFAULT 30,
  incoterm           VARCHAR(20)     NULL,
  default_lead_time  INT UNSIGNED    NOT NULL DEFAULT 7,
  min_order_amount   DECIMAL(18,2)   NOT NULL DEFAULT 0,
  -- Évaluation
  rating             DECIMAL(3,2)    NULL,
  score_global       DECIMAL(5,2)    NULL,
  score_timeliness   DECIMAL(5,2)    NULL,
  score_quality      DECIMAL(5,2)    NULL,
  score_quantity     DECIMAL(5,2)    NULL,
  score_reliability  DECIMAL(5,2)    NULL,
  score_computed_at  DATETIME        NULL,
  risk_level         ENUM('LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'LOW',
  status             ENUM('ACTIVE','ON_HOLD','SUSPENDED','BLACKLISTED','ARCHIVED') NOT NULL DEFAULT 'ACTIVE',
  is_preferred       TINYINT(1)      NOT NULL DEFAULT 0,
  notes              TEXT            NULL,
  created_by         BIGINT UNSIGNED NULL,
  created_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at         DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_suppliers_code (code),
  KEY idx_suppliers_name (name),
  KEY idx_suppliers_status (status),
  KEY idx_suppliers_score (score_global),
  CONSTRAINT fk_suppliers_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS customers (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code               VARCHAR(40)     NOT NULL,
  name               VARCHAR(190)    NOT NULL,
  customer_type      ENUM('COMPANY','INDIVIDUAL','RESELLER','PUBLIC') NOT NULL DEFAULT 'COMPANY',
  email              VARCHAR(190)    NULL,
  phone              VARCHAR(40)     NULL,
  tax_id             VARCHAR(60)     NULL,
  address_line1      VARCHAR(190)    NULL,
  city               VARCHAR(100)    NULL,
  postal_code        VARCHAR(20)     NULL,
  country            VARCHAR(80)     NULL,
  currency           CHAR(3)         NOT NULL DEFAULT 'XOF',
  payment_terms_days INT UNSIGNED    NOT NULL DEFAULT 30,
  credit_limit       DECIMAL(18,2)   NOT NULL DEFAULT 0,
  outstanding_balance DECIMAL(18,2)  NOT NULL DEFAULT 0,
  segment            VARCHAR(60)     NULL,
  status             ENUM('ACTIVE','ON_HOLD','BLOCKED','ARCHIVED') NOT NULL DEFAULT 'ACTIVE',
  notes              TEXT            NULL,
  created_by         BIGINT UNSIGNED NULL,
  created_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at         DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customers_code (code),
  KEY idx_customers_name (name),
  KEY idx_customers_status (status),
  CONSTRAINT fk_customers_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS contacts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_type   ENUM('SUPPLIER','CUSTOMER') NOT NULL,
  owner_id     BIGINT UNSIGNED NOT NULL,
  full_name    VARCHAR(150)    NOT NULL,
  role         VARCHAR(100)    NULL,
  email        VARCHAR(190)    NULL,
  phone        VARCHAR(40)     NULL,
  is_primary   TINYINT(1)      NOT NULL DEFAULT 0,
  created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_contacts_owner (owner_type, owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Association produit <-> fournisseur : prix négociés, délais, MOQ
CREATE TABLE IF NOT EXISTS product_suppliers (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id       BIGINT UNSIGNED NOT NULL,
  supplier_id      BIGINT UNSIGNED NOT NULL,
  supplier_sku     VARCHAR(80)     NULL,
  unit_price       DECIMAL(18,4)   NOT NULL DEFAULT 0,
  currency         CHAR(3)         NOT NULL DEFAULT 'XOF',
  min_order_qty    DECIMAL(18,4)   NOT NULL DEFAULT 1,
  pack_size        DECIMAL(18,4)   NOT NULL DEFAULT 1,
  lead_time_days   INT UNSIGNED    NOT NULL DEFAULT 7,
  is_preferred     TINYINT(1)      NOT NULL DEFAULT 0,
  last_purchase_at DATETIME        NULL,
  last_price       DECIMAL(18,4)   NULL,
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_product_supplier (product_id, supplier_id),
  KEY idx_ps_supplier (supplier_id),
  CONSTRAINT fk_ps_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_ps_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS supplier_contracts (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  supplier_id   BIGINT UNSIGNED NOT NULL,
  reference     VARCHAR(80)     NOT NULL,
  title         VARCHAR(190)    NOT NULL,
  start_date    DATE            NULL,
  end_date      DATE            NULL,
  value         DECIMAL(18,2)   NULL,
  currency      CHAR(3)         NOT NULL DEFAULT 'XOF',
  status        ENUM('DRAFT','ACTIVE','EXPIRED','TERMINATED') NOT NULL DEFAULT 'DRAFT',
  file_path     VARCHAR(255)    NULL,
  terms         TEXT            NULL,
  created_by    BIGINT UNSIGNED NULL,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_contract_ref (reference),
  KEY idx_contract_supplier (supplier_id),
  CONSTRAINT fk_contract_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Historique des scores fournisseurs (alimente la tendance de fiabilité)
CREATE TABLE IF NOT EXISTS supplier_scorecards (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  supplier_id         BIGINT UNSIGNED NOT NULL,
  period_start        DATE            NOT NULL,
  period_end          DATE            NOT NULL,
  orders_total        INT UNSIGNED    NOT NULL DEFAULT 0,
  orders_on_time      INT UNSIGNED    NOT NULL DEFAULT 0,
  orders_late         INT UNSIGNED    NOT NULL DEFAULT 0,
  avg_delay_days      DECIMAL(8,2)    NOT NULL DEFAULT 0,
  qty_ordered         DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_delivered       DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_rejected        DECIMAL(18,4)   NOT NULL DEFAULT 0,
  returns_count       INT UNSIGNED    NOT NULL DEFAULT 0,
  incidents_count     INT UNSIGNED    NOT NULL DEFAULT 0,
  fill_rate           DECIMAL(6,2)    NULL,
  on_time_rate        DECIMAL(6,2)    NULL,
  quality_rate        DECIMAL(6,2)    NULL,
  score_timeliness    DECIMAL(5,2)    NULL,
  score_quality       DECIMAL(5,2)    NULL,
  score_quantity      DECIMAL(5,2)    NULL,
  score_reliability   DECIMAL(5,2)    NULL,
  score_global        DECIMAL(5,2)    NULL,
  computed_by         ENUM('SYSTEM','AI','MANUAL') NOT NULL DEFAULT 'SYSTEM',
  computed_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_scorecard_period (supplier_id, period_start, period_end),
  KEY idx_scorecard_supplier (supplier_id),
  CONSTRAINT fk_scorecard_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================================
-- 04. STRUCTURE LOGISTIQUE : ENTREPRISE > SITE > ENTREPÔT > ZONE > RACK > EMPLACEMENT
-- ============================================================================

CREATE TABLE IF NOT EXISTS sites (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(40)     NOT NULL,
  name        VARCHAR(150)    NOT NULL,
  site_type   ENUM('HEADQUARTERS','WAREHOUSE','FACTORY','STORE','OFFICE','TRANSIT') NOT NULL DEFAULT 'WAREHOUSE',
  address_line1 VARCHAR(190)  NULL,
  city        VARCHAR(100)    NULL,
  postal_code VARCHAR(20)     NULL,
  country     VARCHAR(80)     NULL,
  latitude    DECIMAL(10,7)   NULL,
  longitude   DECIMAL(10,7)   NULL,
  timezone    VARCHAR(60)     NOT NULL DEFAULT 'Africa/Abidjan',
  is_active   TINYINT(1)      NOT NULL DEFAULT 1,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at  DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sites_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS warehouses (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  site_id           BIGINT UNSIGNED NOT NULL,
  code              VARCHAR(40)     NOT NULL,
  name              VARCHAR(150)    NOT NULL,
  warehouse_type    ENUM('CENTRAL','REGIONAL','TRANSIT','COLD','HAZMAT','BONDED') NOT NULL DEFAULT 'CENTRAL',
  manager_id        BIGINT UNSIGNED NULL,
  address_line1     VARCHAR(190)    NULL,
  city              VARCHAR(100)    NULL,
  country           VARCHAR(80)     NULL,
  total_area_m2     DECIMAL(12,2)   NULL,
  usable_area_m2    DECIMAL(12,2)   NULL,
  max_pallet_positions INT UNSIGNED NULL,
  temperature_min   DECIMAL(6,2)    NULL,
  temperature_max   DECIMAL(6,2)    NULL,
  is_active         TINYINT(1)      NOT NULL DEFAULT 1,
  created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at        DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_warehouses_code (code),
  KEY idx_warehouses_site (site_id),
  CONSTRAINT fk_warehouses_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE,
  CONSTRAINT fk_warehouses_manager FOREIGN KEY (manager_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS zones (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  warehouse_id   BIGINT UNSIGNED NOT NULL,
  code           VARCHAR(40)     NOT NULL,
  name           VARCHAR(150)    NOT NULL,
  zone_type      ENUM('RECEIVING','STORAGE','PICKING','PACKING','SHIPPING','QUARANTINE','RETURNS','CROSSDOCK','DANGER') NOT NULL DEFAULT 'STORAGE',
  pick_priority  INT UNSIGNED    NOT NULL DEFAULT 100,
  is_active      TINYINT(1)      NOT NULL DEFAULT 1,
  created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_zones_code (warehouse_id, code),
  KEY idx_zones_warehouse (warehouse_id),
  KEY idx_zones_type (zone_type),
  CONSTRAINT fk_zones_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS racks (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  zone_id      BIGINT UNSIGNED NOT NULL,
  code         VARCHAR(40)     NOT NULL,
  name         VARCHAR(150)    NULL,
  aisle        VARCHAR(20)     NULL,
  bay          VARCHAR(20)     NULL,
  levels_count TINYINT UNSIGNED NOT NULL DEFAULT 1,
  max_weight_kg DECIMAL(12,2)  NULL,
  x_position   DECIMAL(10,2)   NULL,
  y_position   DECIMAL(10,2)   NULL,
  is_active    TINYINT(1)      NOT NULL DEFAULT 1,
  created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_racks_code (zone_id, code),
  KEY idx_racks_zone (zone_id),
  CONSTRAINT fk_racks_zone FOREIGN KEY (zone_id) REFERENCES zones (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS locations (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  warehouse_id     BIGINT UNSIGNED NOT NULL,
  zone_id          BIGINT UNSIGNED NULL,
  rack_id          BIGINT UNSIGNED NULL,
  code             VARCHAR(60)     NOT NULL,
  full_code        VARCHAR(190)    NOT NULL,
  level_no         TINYINT UNSIGNED NULL,
  bin_position     VARCHAR(20)     NULL,
  location_type    ENUM('BULK','PALLET','SHELF','BIN','FLOOR','DOCK','STAGING') NOT NULL DEFAULT 'BIN',
  pick_sequence    INT UNSIGNED    NULL,
  max_weight_kg    DECIMAL(12,2)   NULL,
  max_volume_m3    DECIMAL(12,6)   NULL,
  max_qty          DECIMAL(18,4)   NULL,
  is_pickable      TINYINT(1)      NOT NULL DEFAULT 1,
  is_receivable    TINYINT(1)      NOT NULL DEFAULT 1,
  is_blocked       TINYINT(1)      NOT NULL DEFAULT 0,
  block_reason     VARCHAR(190)    NULL,
  is_active        TINYINT(1)      NOT NULL DEFAULT 1,
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_locations_code (code),
  KEY idx_locations_warehouse (warehouse_id),
  KEY idx_locations_zone (zone_id),
  KEY idx_locations_rack (rack_id),
  KEY idx_locations_pick (is_pickable, is_active),
  CONSTRAINT fk_locations_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE,
  CONSTRAINT fk_locations_zone FOREIGN KEY (zone_id) REFERENCES zones (id) ON DELETE SET NULL,
  CONSTRAINT fk_locations_rack FOREIGN KEY (rack_id) REFERENCES racks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================================
-- 05. STOCKS
-- ============================================================================

-- Niveau de stock par produit / variante / lot / emplacement
-- qty_on_hand  = physique présent
-- qty_reserved = engagé sur commandes clients
-- qty_blocked  = bloqué (qualité, litige, quarantaine)
-- qty_available = qty_on_hand - qty_reserved - qty_blocked
CREATE TABLE IF NOT EXISTS stock_items (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id      BIGINT UNSIGNED NOT NULL,
  variant_id      BIGINT UNSIGNED NULL,
  lot_id          BIGINT UNSIGNED NULL,
  location_id     BIGINT UNSIGNED NOT NULL,
  warehouse_id    BIGINT UNSIGNED NOT NULL,
  qty_on_hand     DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_reserved    DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_blocked     DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_in_transit  DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_in_receiving DECIMAL(18,4)  NOT NULL DEFAULT 0,
  qty_in_preparation DECIMAL(18,4) NOT NULL DEFAULT 0,
  unit_cost       DECIMAL(18,4)   NOT NULL DEFAULT 0,
  last_movement_at DATETIME       NULL,
  last_count_at   DATETIME        NULL,
  created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stock_slot (product_id, variant_id, lot_id, location_id),
  KEY idx_stock_product (product_id),
  KEY idx_stock_warehouse (warehouse_id),
  KEY idx_stock_location (location_id),
  KEY idx_stock_lot (lot_id),
  CONSTRAINT fk_stock_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_stock_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE CASCADE,
  CONSTRAINT fk_stock_lot FOREIGN KEY (lot_id) REFERENCES lots (id) ON DELETE SET NULL,
  CONSTRAINT fk_stock_location FOREIGN KEY (location_id) REFERENCES locations (id) ON DELETE CASCADE,
  CONSTRAINT fk_stock_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Journal de tous les mouvements : la source de vérité de la traçabilité
CREATE TABLE IF NOT EXISTS stock_movements (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference          VARCHAR(60)     NOT NULL,
  movement_type      ENUM('RECEIPT','PUTAWAY','TRANSFER_OUT','TRANSFER_IN','PICK','SHIPMENT',
                          'ADJUSTMENT_IN','ADJUSTMENT_OUT','RETURN_IN','SCRAP','PRODUCTION',
                          'CROSSDOCK','REPLENISH_OUT','REPLENISH_IN','INVENTORY_GAIN','INVENTORY_LOSS',
                          'RESERVATION','RELEASE','BLOCK','UNBLOCK') NOT NULL,
  direction          ENUM('IN','OUT','NEUTRAL') NOT NULL,
  product_id         BIGINT UNSIGNED NOT NULL,
  variant_id         BIGINT UNSIGNED NULL,
  lot_id             BIGINT UNSIGNED NULL,
  serial_id          BIGINT UNSIGNED NULL,
  from_location_id   BIGINT UNSIGNED NULL,
  to_location_id     BIGINT UNSIGNED NULL,
  from_warehouse_id  BIGINT UNSIGNED NULL,
  to_warehouse_id    BIGINT UNSIGNED NULL,
  quantity           DECIMAL(18,4)   NOT NULL,
  quantity_before    DECIMAL(18,4)   NULL,
  quantity_after     DECIMAL(18,4)   NULL,
  unit_cost          DECIMAL(18,4)   NOT NULL DEFAULT 0,
  total_cost         DECIMAL(18,4)   NOT NULL DEFAULT 0,
  -- Contexte de l'opération (traçabilité documentaire)
  source_type        ENUM('GOODS_RECEIPT','SALES_ORDER','TRANSFER','INVENTORY','ADJUSTMENT',
                          'RETURN','PURCHASE_ORDER','MANUAL','SYSTEM','SHIPMENT') NOT NULL DEFAULT 'MANUAL',
  source_id          BIGINT UNSIGNED NULL,
  source_reference   VARCHAR(80)     NULL,
  reason_code        VARCHAR(60)     NULL,
  reason_label       VARCHAR(190)    NULL,
  notes              VARCHAR(500)    NULL,
  user_id            BIGINT UNSIGNED NULL,
  username           VARCHAR(190)    NULL,
  performed_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_movement_reference (reference),
  KEY idx_mv_product_date (product_id, performed_at),
  KEY idx_mv_type_date (movement_type, performed_at),
  KEY idx_mv_source (source_type, source_id),
  KEY idx_mv_performed (performed_at),
  KEY idx_mv_warehouse (from_warehouse_id, to_warehouse_id),
  CONSTRAINT fk_mv_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_mv_from_loc FOREIGN KEY (from_location_id) REFERENCES locations (id) ON DELETE SET NULL,
  CONSTRAINT fk_mv_to_loc FOREIGN KEY (to_location_id) REFERENCES locations (id) ON DELETE SET NULL,
  CONSTRAINT fk_mv_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS stock_reservations (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference      VARCHAR(60)     NOT NULL,
  product_id     BIGINT UNSIGNED NOT NULL,
  variant_id     BIGINT UNSIGNED NULL,
  lot_id         BIGINT UNSIGNED NULL,
  location_id    BIGINT UNSIGNED NOT NULL,
  warehouse_id   BIGINT UNSIGNED NOT NULL,
  quantity       DECIMAL(18,4)   NOT NULL,
  released_qty   DECIMAL(18,4)   NOT NULL DEFAULT 0,
  source_type    ENUM('SALES_ORDER','TRANSFER','PRODUCTION','MANUAL') NOT NULL DEFAULT 'SALES_ORDER',
  source_id      BIGINT UNSIGNED NULL,
  source_reference VARCHAR(80)   NULL,
  status         ENUM('ACTIVE','PARTIALLY_RELEASED','RELEASED','CONSUMED','EXPIRED') NOT NULL DEFAULT 'ACTIVE',
  expires_at     DATETIME        NULL,
  created_by     BIGINT UNSIGNED NULL,
  created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reservation_ref (reference),
  KEY idx_res_product (product_id, status),
  KEY idx_res_source (source_type, source_id),
  KEY idx_res_location (location_id),
  CONSTRAINT fk_res_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_res_location FOREIGN KEY (location_id) REFERENCES locations (id) ON DELETE CASCADE,
  CONSTRAINT fk_res_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS transfers (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference           VARCHAR(60)     NOT NULL,
  transfer_type       ENUM('INTERNAL','INTER_WAREHOUSE','INTER_SITE','REPLENISHMENT','RETURN_TO_SUPPLIER') NOT NULL DEFAULT 'INTERNAL',
  from_warehouse_id   BIGINT UNSIGNED NOT NULL,
  to_warehouse_id     BIGINT UNSIGNED NOT NULL,
  status              ENUM('DRAFT','PENDING_APPROVAL','APPROVED','IN_TRANSIT','PARTIALLY_RECEIVED','RECEIVED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  priority            ENUM('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  requested_by        BIGINT UNSIGNED NULL,
  approved_by         BIGINT UNSIGNED NULL,
  approved_at         DATETIME        NULL,
  shipped_at          DATETIME        NULL,
  received_at         DATETIME        NULL,
  expected_date       DATE            NULL,
  reason              VARCHAR(500)    NULL,
  notes               TEXT            NULL,
  created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_transfers_reference (reference),
  KEY idx_transfers_from (from_warehouse_id),
  KEY idx_transfers_to (to_warehouse_id),
  KEY idx_transfers_status (status),
  CONSTRAINT fk_transfers_from FOREIGN KEY (from_warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE,
  CONSTRAINT fk_transfers_to FOREIGN KEY (to_warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE,
  CONSTRAINT fk_transfers_req FOREIGN KEY (requested_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_transfers_appr FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS transfer_lines (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  transfer_id    BIGINT UNSIGNED NOT NULL,
  product_id     BIGINT UNSIGNED NOT NULL,
  variant_id     BIGINT UNSIGNED NULL,
  lot_id         BIGINT UNSIGNED NULL,
  from_location_id BIGINT UNSIGNED NULL,
  to_location_id BIGINT UNSIGNED NULL,
  qty_requested  DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_shipped    DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_received   DECIMAL(18,4)   NOT NULL DEFAULT 0,
  unit_cost      DECIMAL(18,4)   NOT NULL DEFAULT 0,
  line_status    ENUM('PENDING','READY','SHIPPED','RECEIVED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tl_transfer (transfer_id),
  KEY idx_tl_product (product_id),
  CONSTRAINT fk_tl_transfer FOREIGN KEY (transfer_id) REFERENCES transfers (id) ON DELETE CASCADE,
  CONSTRAINT fk_tl_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_tl_from FOREIGN KEY (from_location_id) REFERENCES locations (id) ON DELETE SET NULL,
  CONSTRAINT fk_tl_to FOREIGN KEY (to_location_id) REFERENCES locations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS inventories (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference        VARCHAR(60)     NOT NULL,
  warehouse_id     BIGINT UNSIGNED NOT NULL,
  zone_id          BIGINT UNSIGNED NULL,
  inventory_type   ENUM('FULL','CYCLE','SPOT','ABC','BLIND') NOT NULL DEFAULT 'CYCLE',
  status           ENUM('DRAFT','IN_PROGRESS','COUNTED','REVIEW','VALIDATED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  scope_filter     JSON            NULL,
  planned_date     DATE            NULL,
  started_at       DATETIME        NULL,
  completed_at     DATETIME        NULL,
  validated_by     BIGINT UNSIGNED NULL,
  validated_at     DATETIME        NULL,
  total_lines      INT UNSIGNED    NOT NULL DEFAULT 0,
  counted_lines    INT UNSIGNED    NOT NULL DEFAULT 0,
  lines_with_gap   INT UNSIGNED    NOT NULL DEFAULT 0,
  total_gap_value  DECIMAL(18,2)   NOT NULL DEFAULT 0,
  accuracy_rate    DECIMAL(6,2)    NULL,
  notes            TEXT            NULL,
  created_by       BIGINT UNSIGNED NULL,
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventories_reference (reference),
  KEY idx_inv_warehouse (warehouse_id),
  KEY idx_inv_status (status),
  CONSTRAINT fk_inv_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE,
  CONSTRAINT fk_inv_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS inventory_lines (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  inventory_id    BIGINT UNSIGNED NOT NULL,
  product_id      BIGINT UNSIGNED NOT NULL,
  variant_id      BIGINT UNSIGNED NULL,
  lot_id          BIGINT UNSIGNED NULL,
  location_id     BIGINT UNSIGNED NOT NULL,
  qty_expected    DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_counted     DECIMAL(18,4)   NULL,
  variance        DECIMAL(18,4)   NULL,
  variance_value  DECIMAL(18,4)   NULL,
  variance_pct    DECIMAL(8,2)    NULL,
  status          ENUM('PENDING','COUNTED','RECOUNT','VALIDATED','REJECTED') NOT NULL DEFAULT 'PENDING',
  counted_by      BIGINT UNSIGNED NULL,
  counted_at      DATETIME        NULL,
  counted_twice   TINYINT(1)      NOT NULL DEFAULT 0,
  notes           VARCHAR(500)    NULL,
  created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_il_inventory (inventory_id),
  KEY idx_il_product (product_id),
  KEY idx_il_status (status),
  CONSTRAINT fk_il_inventory FOREIGN KEY (inventory_id) REFERENCES inventories (id) ON DELETE CASCADE,
  CONSTRAINT fk_il_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_il_location FOREIGN KEY (location_id) REFERENCES locations (id) ON DELETE CASCADE,
  CONSTRAINT fk_il_counter FOREIGN KEY (counted_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================================
-- 06. ACHATS : BESOIN > DEMANDE > APPROBATION > COMMANDE > RÉCEPTION > CONTRÔLE > STOCK
-- ============================================================================

CREATE TABLE IF NOT EXISTS purchase_requests (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference        VARCHAR(60)     NOT NULL,
  requester_id     BIGINT UNSIGNED NULL,
  warehouse_id     BIGINT UNSIGNED NULL,
  supplier_id      BIGINT UNSIGNED NULL,
  status           ENUM('DRAFT','SUBMITTED','PENDING_APPROVAL','APPROVED','REJECTED','CONVERTED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  priority         ENUM('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  origin           ENUM('MANUAL','LOW_STOCK_ALERT','AI_RECOMMENDATION','FORECAST','PROJECT') NOT NULL DEFAULT 'MANUAL',
  justification    TEXT            NULL,
  needed_by_date   DATE            NULL,
  estimated_total  DECIMAL(18,2)   NOT NULL DEFAULT 0,
  approved_by      BIGINT UNSIGNED NULL,
  approved_at      DATETIME        NULL,
  rejection_reason VARCHAR(500)    NULL,
  converted_order_id BIGINT UNSIGNED NULL,
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pr_reference (reference),
  KEY idx_pr_status (status),
  KEY idx_pr_requester (requester_id),
  KEY idx_pr_supplier (supplier_id),
  CONSTRAINT fk_pr_requester FOREIGN KEY (requester_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_pr_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE SET NULL,
  CONSTRAINT fk_pr_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE SET NULL,
  CONSTRAINT fk_pr_approver FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS purchase_request_lines (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id          BIGINT UNSIGNED NOT NULL,
  product_id          BIGINT UNSIGNED NOT NULL,
  variant_id          BIGINT UNSIGNED NULL,
  quantity            DECIMAL(18,4)   NOT NULL,
  unit_price          DECIMAL(18,4)   NOT NULL DEFAULT 0,
  line_total          DECIMAL(18,2)   NOT NULL DEFAULT 0,
  needed_by_date      DATE            NULL,
  justification       VARCHAR(500)    NULL,
  current_stock       DECIMAL(18,4)   NULL,
  reorder_point       DECIMAL(18,4)   NULL,
  created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_prl_request (request_id),
  KEY idx_prl_product (product_id),
  CONSTRAINT fk_prl_request FOREIGN KEY (request_id) REFERENCES purchase_requests (id) ON DELETE CASCADE,
  CONSTRAINT fk_prl_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS purchase_orders (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference           VARCHAR(60)     NOT NULL,
  supplier_id         BIGINT UNSIGNED NOT NULL,
  warehouse_id        BIGINT UNSIGNED NOT NULL,
  request_id          BIGINT UNSIGNED NULL,
  status              ENUM('DRAFT','PENDING_APPROVAL','APPROVED','SENT','ACKNOWLEDGED','PARTIALLY_RECEIVED',
                           'RECEIVED','CLOSED','CANCELLED','DISPUTED') NOT NULL DEFAULT 'DRAFT',
  order_date          DATE            NOT NULL,
  expected_date       DATE            NULL,
  confirmed_date      DATE            NULL,
  closed_at           DATETIME        NULL,
  currency            CHAR(3)         NOT NULL DEFAULT 'XOF',
  subtotal            DECIMAL(18,2)   NOT NULL DEFAULT 0,
  tax_amount          DECIMAL(18,2)   NOT NULL DEFAULT 0,
  shipping_amount     DECIMAL(18,2)   NOT NULL DEFAULT 0,
  discount_amount     DECIMAL(18,2)   NOT NULL DEFAULT 0,
  total_amount        DECIMAL(18,2)   NOT NULL DEFAULT 0,
  payment_terms_days  INT UNSIGNED    NULL,
  delivery_address    VARCHAR(500)    NULL,
  incoterm            VARCHAR(20)     NULL,
  is_late             TINYINT(1)      NOT NULL DEFAULT 0,
  delay_days          INT             NOT NULL DEFAULT 0,
  notes               TEXT            NULL,
  created_by          BIGINT UNSIGNED NULL,
  approved_by         BIGINT UNSIGNED NULL,
  approved_at         DATETIME        NULL,
  created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_po_reference (reference),
  KEY idx_po_supplier (supplier_id),
  KEY idx_po_warehouse (warehouse_id),
  KEY idx_po_status_date (status, order_date),
  KEY idx_po_date (order_date),
  KEY idx_po_expected (expected_date),
  CONSTRAINT fk_po_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE RESTRICT,
  CONSTRAINT fk_po_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE RESTRICT,
  CONSTRAINT fk_po_request FOREIGN KEY (request_id) REFERENCES purchase_requests (id) ON DELETE SET NULL,
  CONSTRAINT fk_po_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_po_approver FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS purchase_order_lines (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  purchase_order_id BIGINT UNSIGNED NOT NULL,
  line_number       INT UNSIGNED    NOT NULL DEFAULT 1,
  product_id        BIGINT UNSIGNED NOT NULL,
  variant_id        BIGINT UNSIGNED NULL,
  description       VARCHAR(255)    NULL,
  qty_ordered       DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_received      DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_rejected      DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_invoiced      DECIMAL(18,4)   NOT NULL DEFAULT 0,
  unit_price        DECIMAL(18,4)   NOT NULL DEFAULT 0,
  discount_pct      DECIMAL(6,3)    NOT NULL DEFAULT 0,
  tax_rate          DECIMAL(6,3)    NOT NULL DEFAULT 0,
  line_total        DECIMAL(18,2)   NOT NULL DEFAULT 0,
  expected_date     DATE            NULL,
  line_status       ENUM('OPEN','PARTIAL','RECEIVED','CANCELLED','DISPUTED') NOT NULL DEFAULT 'OPEN',
  notes             VARCHAR(500)    NULL,
  created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pol_order (purchase_order_id),
  KEY idx_pol_product (product_id),
  KEY idx_pol_status (line_status),
  CONSTRAINT fk_pol_order FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_pol_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT,
  CONSTRAINT fk_pol_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS goods_receipts (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference          VARCHAR(60)     NOT NULL,
  purchase_order_id  BIGINT UNSIGNED NULL,
  supplier_id        BIGINT UNSIGNED NOT NULL,
  warehouse_id       BIGINT UNSIGNED NOT NULL,
  status             ENUM('DRAFT','IN_PROGRESS','PENDING_CONTROL','CONTROLLED','PUTAWAY','COMPLETED','REJECTED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  receipt_date       DATE            NOT NULL,
  received_at        DATETIME        NULL,
  delivery_note_ref  VARCHAR(80)     NULL,
  carrier            VARCHAR(120)    NULL,
  container_ref      VARCHAR(80)     NULL,
  supplier_expected_date DATE        NULL,
  is_late            TINYINT(1)      NOT NULL DEFAULT 0,
  delay_days         INT             NOT NULL DEFAULT 0,
  total_lines        INT UNSIGNED    NOT NULL DEFAULT 0,
  lines_with_gap     INT UNSIGNED    NOT NULL DEFAULT 0,
  total_gap_qty      DECIMAL(18,4)   NOT NULL DEFAULT 0,
  temperature_on_arrival DECIMAL(6,2) NULL,
  quality_decision   ENUM('PENDING','ACCEPTED','ACCEPTED_WITH_RESERVE','PARTIALLY_REJECTED','REJECTED') NOT NULL DEFAULT 'PENDING',
  quality_notes      TEXT            NULL,
  received_by        BIGINT UNSIGNED NULL,
  controlled_by      BIGINT UNSIGNED NULL,
  controlled_at      DATETIME        NULL,
  completed_at       DATETIME        NULL,
  notes              TEXT            NULL,
  created_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gr_reference (reference),
  KEY idx_gr_po (purchase_order_id),
  KEY idx_gr_supplier (supplier_id),
  KEY idx_gr_status (status),
  KEY idx_gr_date (receipt_date),
  CONSTRAINT fk_gr_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_gr_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE RESTRICT,
  CONSTRAINT fk_gr_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE RESTRICT,
  CONSTRAINT fk_gr_receiver FOREIGN KEY (received_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_gr_controller FOREIGN KEY (controlled_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS goods_receipt_lines (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  receipt_id        BIGINT UNSIGNED NOT NULL,
  purchase_line_id  BIGINT UNSIGNED NULL,
  product_id        BIGINT UNSIGNED NOT NULL,
  variant_id        BIGINT UNSIGNED NULL,
  lot_id            BIGINT UNSIGNED NULL,
  qty_expected      DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_received      DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_accepted      DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_rejected      DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_damaged       DECIMAL(18,4)   NOT NULL DEFAULT 0,
  gap_qty           DECIMAL(18,4)   NOT NULL DEFAULT 0,
  gap_type          ENUM('NONE','SHORTAGE','OVERAGE','DAMAGED','WRONG_ITEM','QUALITY') NOT NULL DEFAULT 'NONE',
  unit_cost         DECIMAL(18,4)   NOT NULL DEFAULT 0,
  lot_number        VARCHAR(80)     NULL,
  expiry_date       DATE            NULL,
  suggested_location_id BIGINT UNSIGNED NULL,
  putaway_location_id BIGINT UNSIGNED NULL,
  line_status       ENUM('PENDING','RECEIVED','CONTROLLED','PUTAWAY','COMPLETED','REJECTED') NOT NULL DEFAULT 'PENDING',
  notes             VARCHAR(500)    NULL,
  created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_grl_receipt (receipt_id),
  KEY idx_grl_product (product_id),
  KEY idx_grl_lot (lot_id),
  CONSTRAINT fk_grl_receipt FOREIGN KEY (receipt_id) REFERENCES goods_receipts (id) ON DELETE CASCADE,
  CONSTRAINT fk_grl_po_line FOREIGN KEY (purchase_line_id) REFERENCES purchase_order_lines (id) ON DELETE SET NULL,
  CONSTRAINT fk_grl_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT,
  CONSTRAINT fk_grl_lot FOREIGN KEY (lot_id) REFERENCES lots (id) ON DELETE SET NULL,
  CONSTRAINT fk_grl_putaway FOREIGN KEY (putaway_location_id) REFERENCES locations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================================
-- 07. VENTES : COMMANDE > VÉRIFICATION > RÉSERVATION > PRÉPARATION > EXPÉDITION > LIVRAISON
-- ============================================================================

CREATE TABLE IF NOT EXISTS sales_orders (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference          VARCHAR(60)     NOT NULL,
  customer_id        BIGINT UNSIGNED NOT NULL,
  warehouse_id       BIGINT UNSIGNED NOT NULL,
  status             ENUM('DRAFT','CONFIRMED','RESERVED','PARTIALLY_RESERVED','PICKING','PACKING',
                          'READY_TO_SHIP','SHIPPED','DELIVERED','PARTIALLY_DELIVERED','INVOICED',
                          'CANCELLED','ON_HOLD','RETURNED') NOT NULL DEFAULT 'DRAFT',
  channel            ENUM('DIRECT','WEB','PHONE','EDI','B2B','RETAIL') NOT NULL DEFAULT 'DIRECT',
  priority           ENUM('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  order_date         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  requested_date     DATE            NULL,
  promised_date      DATE            NULL,
  shipped_at         DATETIME        NULL,
  delivered_at       DATETIME        NULL,
  currency           CHAR(3)         NOT NULL DEFAULT 'XOF',
  subtotal           DECIMAL(18,2)   NOT NULL DEFAULT 0,
  tax_amount         DECIMAL(18,2)   NOT NULL DEFAULT 0,
  shipping_amount    DECIMAL(18,2)   NOT NULL DEFAULT 0,
  discount_amount    DECIMAL(18,2)   NOT NULL DEFAULT 0,
  total_amount       DECIMAL(18,2)   NOT NULL DEFAULT 0,
  margin_amount      DECIMAL(18,2)   NOT NULL DEFAULT 0,
  stock_checked      TINYINT(1)      NOT NULL DEFAULT 0,
  fully_reserved     TINYINT(1)      NOT NULL DEFAULT 0,
  has_backorder      TINYINT(1)      NOT NULL DEFAULT 0,
  shipping_address   VARCHAR(500)    NULL,
  shipping_city      VARCHAR(100)    NULL,
  shipping_postal_code VARCHAR(20)   NULL,
  shipping_country   VARCHAR(80)     NULL,
  carrier            VARCHAR(120)    NULL,
  tracking_number    VARCHAR(120)    NULL,
  notes              TEXT            NULL,
  internal_notes     TEXT            NULL,
  created_by         BIGINT UNSIGNED NULL,
  created_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_so_reference (reference),
  KEY idx_so_customer (customer_id),
  KEY idx_so_status_date (status, order_date),
  KEY idx_so_date (order_date),
  KEY idx_so_warehouse (warehouse_id),
  CONSTRAINT fk_so_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE RESTRICT,
  CONSTRAINT fk_so_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE RESTRICT,
  CONSTRAINT fk_so_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS sales_order_lines (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sales_order_id      BIGINT UNSIGNED NOT NULL,
  line_number         INT UNSIGNED    NOT NULL DEFAULT 1,
  product_id          BIGINT UNSIGNED NOT NULL,
  variant_id          BIGINT UNSIGNED NULL,
  lot_id              BIGINT UNSIGNED NULL,
  description         VARCHAR(255)    NULL,
  qty_ordered         DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_reserved        DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_backordered     DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_picked          DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_shipped         DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_returned        DECIMAL(18,4)   NOT NULL DEFAULT 0,
  unit_price          DECIMAL(18,4)   NOT NULL DEFAULT 0,
  unit_cost           DECIMAL(18,4)   NOT NULL DEFAULT 0,
  discount_pct        DECIMAL(6,3)    NOT NULL DEFAULT 0,
  tax_rate            DECIMAL(6,3)    NOT NULL DEFAULT 0,
  line_total          DECIMAL(18,2)   NOT NULL DEFAULT 0,
  margin_amount       DECIMAL(18,2)   NOT NULL DEFAULT 0,
  line_status         ENUM('OPEN','PARTIALLY_RESERVED','RESERVED','PICKED','PACKED','SHIPPED',
                           'BACKORDER','CANCELLED','RETURNED') NOT NULL DEFAULT 'OPEN',
  notes               VARCHAR(500)    NULL,
  created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_sol_order (sales_order_id),
  KEY idx_sol_product (product_id),
  KEY idx_sol_status (line_status),
  CONSTRAINT fk_sol_order FOREIGN KEY (sales_order_id) REFERENCES sales_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_sol_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT,
  CONSTRAINT fk_sol_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Backorders : reliquats de commandes non servis
CREATE TABLE IF NOT EXISTS backorders (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sales_order_id    BIGINT UNSIGNED NOT NULL,
  sales_line_id     BIGINT UNSIGNED NOT NULL,
  product_id        BIGINT UNSIGNED NOT NULL,
  qty_backordered   DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_fulfilled     DECIMAL(18,4)   NOT NULL DEFAULT 0,
  expected_date     DATE            NULL,
  status            ENUM('OPEN','PARTIALLY_FULFILLED','FULFILLED','CANCELLED') NOT NULL DEFAULT 'OPEN',
  priority          ENUM('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  linked_po_id      BIGINT UNSIGNED NULL,
  created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bo_order (sales_order_id),
  KEY idx_bo_status (status),
  KEY idx_bo_product (product_id),
  CONSTRAINT fk_bo_order FOREIGN KEY (sales_order_id) REFERENCES sales_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_bo_line FOREIGN KEY (sales_line_id) REFERENCES sales_order_lines (id) ON DELETE CASCADE,
  CONSTRAINT fk_bo_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS deliveries (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference       VARCHAR(60)     NOT NULL,
  sales_order_id  BIGINT UNSIGNED NOT NULL,
  warehouse_id    BIGINT UNSIGNED NOT NULL,
  customer_id     BIGINT UNSIGNED NULL,
  status          ENUM('DRAFT','PICKING','PACKED','SHIPPED','IN_TRANSIT','DELIVERED','PARTIAL','FAILED','RETURNED') NOT NULL DEFAULT 'DRAFT',
  delivery_type   ENUM('STANDARD','EXPRESS','SAME_DAY','PICKUP','PALLET','PARTIAL') NOT NULL DEFAULT 'STANDARD',
  carrier         VARCHAR(120)    NULL,
  tracking_number VARCHAR(120)    NULL,
  shipped_at      DATETIME        NULL,
  delivered_at    DATETIME        NULL,
  delivery_address VARCHAR(500)   NULL,
  total_lines     INT UNSIGNED    NOT NULL DEFAULT 0,
  total_qty       DECIMAL(18,4)   NOT NULL DEFAULT 0,
  proof_path      VARCHAR(255)    NULL,
  notes           TEXT            NULL,
  created_by      BIGINT UNSIGNED NULL,
  created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_deliveries_reference (reference),
  KEY idx_del_order (sales_order_id),
  KEY idx_del_status (status),
  KEY idx_del_shipped (shipped_at),
  CONSTRAINT fk_del_order FOREIGN KEY (sales_order_id) REFERENCES sales_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_del_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE RESTRICT,
  CONSTRAINT fk_del_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_del_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS delivery_lines (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  delivery_id    BIGINT UNSIGNED NOT NULL,
  sales_line_id  BIGINT UNSIGNED NULL,
  product_id     BIGINT UNSIGNED NOT NULL,
  lot_id         BIGINT UNSIGNED NULL,
  location_id    BIGINT UNSIGNED NULL,
  qty_shipped    DECIMAL(18,4)   NOT NULL DEFAULT 0,
  created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dl_delivery (delivery_id),
  KEY idx_dl_product (product_id),
  CONSTRAINT fk_dl_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries (id) ON DELETE CASCADE,
  CONSTRAINT fk_dl_sales_line FOREIGN KEY (sales_line_id) REFERENCES sales_order_lines (id) ON DELETE SET NULL,
  CONSTRAINT fk_dl_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS customer_returns (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference          VARCHAR(60)     NOT NULL,
  customer_id        BIGINT UNSIGNED NOT NULL,
  sales_order_id     BIGINT UNSIGNED NULL,
  delivery_id        BIGINT UNSIGNED NULL,
  warehouse_id       BIGINT UNSIGNED NOT NULL,
  status             ENUM('DRAFT','REQUESTED','APPROVED','IN_TRANSIT','RECEIVED','INSPECTED','PROCESSED','REJECTED','CLOSED') NOT NULL DEFAULT 'DRAFT',
  return_reason      ENUM('DEFECTIVE','WRONG_ITEM','NOT_AS_DESCRIBED','DAMAGED_IN_TRANSIT','LATE_DELIVERY',
                          'CUSTOMER_ERROR','OVERSTOCK','WARRANTY','QUALITY_ISSUE','OTHER') NOT NULL DEFAULT 'OTHER',
  reason_detail      VARCHAR(500)    NULL,
  requested_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  received_at        DATETIME        NULL,
  inspected_by       BIGINT UNSIGNED NULL,
  inspected_at       DATETIME        NULL,
  processed_at       DATETIME        NULL,
  resolution         ENUM('PENDING','RESTOCK','BLOCKED','QUALITY_CONTROL','SCRAP','REPLACEMENT','REPAIR','CREDIT_NOTE') NOT NULL DEFAULT 'PENDING',
  total_qty          DECIMAL(18,4)   NOT NULL DEFAULT 0,
  total_value        DECIMAL(18,2)   NOT NULL DEFAULT 0,
  restock_fee        DECIMAL(18,2)   NOT NULL DEFAULT 0,
  notes              TEXT            NULL,
  created_by         BIGINT UNSIGNED NULL,
  created_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_returns_reference (reference),
  KEY idx_ret_customer (customer_id),
  KEY idx_ret_status (status),
  KEY idx_ret_reason (return_reason),
  KEY idx_ret_date (requested_at),
  CONSTRAINT fk_ret_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE RESTRICT,
  CONSTRAINT fk_ret_order FOREIGN KEY (sales_order_id) REFERENCES sales_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_ret_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries (id) ON DELETE SET NULL,
  CONSTRAINT fk_ret_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE RESTRICT,
  CONSTRAINT fk_ret_inspector FOREIGN KEY (inspected_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS customer_return_lines (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  return_id     BIGINT UNSIGNED NOT NULL,
  product_id    BIGINT UNSIGNED NOT NULL,
  variant_id    BIGINT UNSIGNED NULL,
  lot_id        BIGINT UNSIGNED NULL,
  qty_requested DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_received  DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_accepted  DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_rejected  DECIMAL(18,4)   NOT NULL DEFAULT 0,
  unit_price    DECIMAL(18,4)   NOT NULL DEFAULT 0,
  line_total    DECIMAL(18,2)   NOT NULL DEFAULT 0,
  condition_state ENUM('NEW','OPENED','USED','DAMAGED','DEFECTIVE','EXPIRED','UNKNOWN') NOT NULL DEFAULT 'UNKNOWN',
  resolution    ENUM('PENDING','RESTOCK','BLOCKED','QUALITY_CONTROL','SCRAP','REPLACEMENT','REPAIR','CREDIT_NOTE') NOT NULL DEFAULT 'PENDING',
  destination_location_id BIGINT UNSIGNED NULL,
  notes         VARCHAR(500)    NULL,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_crl_return (return_id),
  KEY idx_crl_product (product_id),
  CONSTRAINT fk_crl_return FOREIGN KEY (return_id) REFERENCES customer_returns (id) ON DELETE CASCADE,
  CONSTRAINT fk_crl_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT,
  CONSTRAINT fk_crl_dest FOREIGN KEY (destination_location_id) REFERENCES locations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================================
-- 08. WMS : TÂCHES D'ENTREPÔT
--    PUTAWAY (rangement) | PICK | PACK | SHIP | REPLENISH | CROSSDOCK | COUNT | TRANSFER
-- ============================================================================

CREATE TABLE IF NOT EXISTS warehouse_tasks (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference          VARCHAR(60)     NOT NULL,
  task_type          ENUM('PUTAWAY','PICK','PACK','SHIP','REPLENISH','CROSSDOCK','COUNT','TRANSFER','INSPECT') NOT NULL,
  warehouse_id       BIGINT UNSIGNED NOT NULL,
  status             ENUM('PENDING','ASSIGNED','IN_PROGRESS','PARTIAL','COMPLETED','CANCELLED','BLOCKED') NOT NULL DEFAULT 'PENDING',
  priority           ENUM('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  assigned_to        BIGINT UNSIGNED NULL,
  assigned_at        DATETIME        NULL,
  started_at         DATETIME        NULL,
  completed_at       DATETIME        NULL,
  due_at             DATETIME        NULL,
  -- Rattachement à l'opération d'origine
  source_type        ENUM('GOODS_RECEIPT','SALES_ORDER','DELIVERY','TRANSFER','REPLENISHMENT','INVENTORY','MANUAL') NOT NULL,
  source_id          BIGINT UNSIGNED NULL,
  source_reference   VARCHAR(80)     NULL,
  from_location_id   BIGINT UNSIGNED NULL,
  to_location_id     BIGINT UNSIGNED NULL,
  total_lines        INT UNSIGNED    NOT NULL DEFAULT 0,
  completed_lines    INT UNSIGNED    NOT NULL DEFAULT 0,
  estimated_minutes  INT UNSIGNED    NULL,
  actual_minutes     INT UNSIGNED    NULL,
  notes              TEXT            NULL,
  created_by         BIGINT UNSIGNED NULL,
  created_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_task_reference (reference),
  KEY idx_task_type_status (task_type, status),
  KEY idx_task_assignee (assigned_to, status),
  KEY idx_task_source (source_type, source_id),
  KEY idx_task_warehouse (warehouse_id),
  CONSTRAINT fk_task_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE,
  CONSTRAINT fk_task_assignee FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_task_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS warehouse_task_lines (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_id          BIGINT UNSIGNED NOT NULL,
  line_number      INT UNSIGNED    NOT NULL DEFAULT 1,
  product_id       BIGINT UNSIGNED NOT NULL,
  variant_id       BIGINT UNSIGNED NULL,
  lot_id           BIGINT UNSIGNED NULL,
  from_location_id BIGINT UNSIGNED NULL,
  to_location_id   BIGINT UNSIGNED NULL,
  qty_expected     DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_done         DECIMAL(18,4)   NOT NULL DEFAULT 0,
  qty_short        DECIMAL(18,4)   NOT NULL DEFAULT 0,
  scanner_code     VARCHAR(120)    NULL,
  sequence_no      INT UNSIGNED    NULL,
  status           ENUM('PENDING','PICKED','PLACED','SHORT','CANCELLED') NOT NULL DEFAULT 'PENDING',
  completed_at     DATETIME        NULL,
  notes            VARCHAR(500)    NULL,
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tskline_task (task_id),
  KEY idx_tskline_product (product_id),
  KEY idx_tskline_status (status),
  CONSTRAINT fk_tskline_task FOREIGN KEY (task_id) REFERENCES warehouse_tasks (id) ON DELETE CASCADE,
  CONSTRAINT fk_tskline_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_tskline_from FOREIGN KEY (from_location_id) REFERENCES locations (id) ON DELETE SET NULL,
  CONSTRAINT fk_tskline_to FOREIGN KEY (to_location_id) REFERENCES locations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================================
-- 09. ÉVÉNEMENTS, ALERTES, NOTIFICATIONS
-- ============================================================================

-- Architecture événementielle : chaque opération métier importante produit un événement
CREATE TABLE IF NOT EXISTS events (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_type    VARCHAR(60)     NOT NULL,
  aggregate_type VARCHAR(60)    NULL,
  aggregate_id  BIGINT UNSIGNED NULL,
  payload       JSON            NULL,
  severity      ENUM('DEBUG','INFO','NOTICE','WARNING','ERROR','CRITICAL') NOT NULL DEFAULT 'INFO',
  processed     TINYINT(1)      NOT NULL DEFAULT 0,
  processed_at  DATETIME        NULL,
  user_id       BIGINT UNSIGNED NULL,
  occurred_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_events_type_date (event_type, occurred_at),
  KEY idx_events_aggregate (aggregate_type, aggregate_id),
  KEY idx_events_unprocessed (processed, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS alerts (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  alert_code       VARCHAR(80)     NOT NULL,
  alert_type       ENUM('STOCKOUT','STOCKOUT_RISK','LOW_STOCK','OVERSTOCK','EXPIRY_RISK','EXPIRED',
                        'SUPPLIER_DELAY','ANOMALY','URGENT_ORDER','INVENTORY_DUE','APPROVAL_REQUIRED',
                        'QUALITY_ISSUE','BACKORDER','DEAD_STOCK','PRICE_VARIANCE','SYSTEM') NOT NULL,
  severity         ENUM('INFO','LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'MEDIUM',
  title            VARCHAR(190)    NOT NULL,
  message          TEXT            NULL,
  entity_type      VARCHAR(60)     NULL,
  entity_id        BIGINT UNSIGNED NULL,
  entity_reference VARCHAR(80)     NULL,
  product_id       BIGINT UNSIGNED NULL,
  warehouse_id     BIGINT UNSIGNED NULL,
  supplier_id      BIGINT UNSIGNED NULL,
  metric_value     DECIMAL(18,4)   NULL,
  threshold_value  DECIMAL(18,4)   NULL,
  recommended_action TEXT          NULL,
  status           ENUM('OPEN','ACKNOWLEDGED','IN_PROGRESS','RESOLVED','DISMISSED','EXPIRED') NOT NULL DEFAULT 'OPEN',
  acknowledged_by  BIGINT UNSIGNED NULL,
  acknowledged_at  DATETIME        NULL,
  resolved_by      BIGINT UNSIGNED NULL,
  resolved_at      DATETIME        NULL,
  resolution_note  VARCHAR(500)    NULL,
  source           ENUM('SYSTEM','AI','MANUAL','RULE_ENGINE') NOT NULL DEFAULT 'SYSTEM',
  ai_confidence    DECIMAL(5,2)    NULL,
  dedup_key        VARCHAR(190)    NULL,
  triggered_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at       DATETIME        NULL,
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_alert_dedup (dedup_key),
  KEY idx_alert_status_sev (status, severity),
  KEY idx_alert_type (alert_type),
  KEY idx_alert_product (product_id),
  KEY idx_alert_triggered (triggered_at),
  CONSTRAINT fk_alert_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_alert_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE,
  CONSTRAINT fk_alert_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      BIGINT UNSIGNED NOT NULL,
  alert_id     BIGINT UNSIGNED NULL,
  title        VARCHAR(190)    NOT NULL,
  message      TEXT            NULL,
  channel      ENUM('IN_APP','EMAIL','SMS','WEBHOOK') NOT NULL DEFAULT 'IN_APP',
  priority     ENUM('LOW','NORMAL','HIGH','CRITICAL') NOT NULL DEFAULT 'NORMAL',
  is_read      TINYINT(1)      NOT NULL DEFAULT 0,
  read_at      DATETIME        NULL,
  action_url   VARCHAR(255)    NULL,
  sent_at      DATETIME        NULL,
  created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notif_user_read (user_id, is_read),
  KEY idx_notif_created (created_at),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_notif_alert FOREIGN KEY (alert_id) REFERENCES alerts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================================
-- 10. INTELLIGENCE ARTIFICIELLE
-- ============================================================================

CREATE TABLE IF NOT EXISTS ai_conversations (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid          CHAR(36)        NOT NULL,
  user_id       BIGINT UNSIGNED NOT NULL,
  title         VARCHAR(190)    NULL,
  context_scope JSON            NULL,
  provider      VARCHAR(40)     NOT NULL DEFAULT 'gemini',
  model         VARCHAR(80)     NULL,
  message_count INT UNSIGNED    NOT NULL DEFAULT 0,
  total_tokens  INT UNSIGNED    NOT NULL DEFAULT 0,
  is_archived   TINYINT(1)      NOT NULL DEFAULT 0,
  last_message_at DATETIME      NULL,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_aiconv_uuid (uuid),
  KEY idx_aiconv_user (user_id, last_message_at),
  CONSTRAINT fk_aiconv_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS ai_messages (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id  BIGINT UNSIGNED NOT NULL,
  role             ENUM('USER','ASSISTANT','SYSTEM','TOOL') NOT NULL,
  content          MEDIUMTEXT      NOT NULL,
  intent           VARCHAR(60)     NULL,
  tool_calls       JSON            NULL,
  tool_results     JSON            NULL,
  data_snapshot    JSON            NULL,
  model            VARCHAR(80)     NULL,
  tokens_input     INT UNSIGNED    NULL,
  tokens_output    INT UNSIGNED    NULL,
  latency_ms       INT UNSIGNED    NULL,
  feedback         ENUM('NONE','HELPFUL','NOT_HELPFUL') NOT NULL DEFAULT 'NONE',
  feedback_note    VARCHAR(500)    NULL,
  error_message    VARCHAR(500)    NULL,
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_aimsg_conversation (conversation_id, created_at),
  CONSTRAINT fk_aimsg_conversation FOREIGN KEY (conversation_id) REFERENCES ai_conversations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Recommandations intelligentes, avec justification et traçabilité de la source
CREATE TABLE IF NOT EXISTS ai_recommendations (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference         VARCHAR(60)     NOT NULL,
  rec_type          ENUM('REORDER','REDUCE_ORDER','CHANGE_SUPPLIER','TRANSFER_STOCK','INCREASE_SAFETY_STOCK',
                         'EXPEDITE_ORDER','MONITOR_PRODUCT','RUN_INVENTORY','REBALANCE_WAREHOUSE',
                         'DISCOUNT_SLOW_MOVER','EXPEDITE_SHIPMENT','CANCEL_ORDER','QUALITY_CHECK') NOT NULL,
  title             VARCHAR(190)    NOT NULL,
  summary           TEXT            NOT NULL,
  justification     TEXT            NULL,
  confidence        DECIMAL(5,2)    NULL,
  impact_level      ENUM('LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'MEDIUM',
  estimated_value   DECIMAL(18,2)   NULL,
  currency          CHAR(3)         NOT NULL DEFAULT 'XOF',
  product_id        BIGINT UNSIGNED NULL,
  warehouse_id      BIGINT UNSIGNED NULL,
  supplier_id       BIGINT UNSIGNED NULL,
  customer_id       BIGINT UNSIGNED NULL,
  entity_type       VARCHAR(60)     NULL,
  entity_id         BIGINT UNSIGNED NULL,
  recommended_qty   DECIMAL(18,4)   NULL,
  recommended_date  DATE            NULL,
  recommended_params JSON           NULL,
  generator         ENUM('RULE_ENGINE','AI_MODEL','HYBRID','MANUAL') NOT NULL DEFAULT 'RULE_ENGINE',
  model_name        VARCHAR(80)     NULL,
  status            ENUM('NEW','VIEWED','ACCEPTED','REJECTED','PARTIALLY_ACCEPTED','EXPIRED','EXECUTED') NOT NULL DEFAULT 'NEW',
  priority          ENUM('LOW','NORMAL','HIGH','URGENT') NOT NULL DEFAULT 'NORMAL',
  valid_until       DATETIME        NULL,
  created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rec_reference (reference),
  KEY idx_rec_status (status, priority),
  KEY idx_rec_type (rec_type),
  KEY idx_rec_product (product_id),
  KEY idx_rec_created (created_at),
  CONSTRAINT fk_rec_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_rec_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE,
  CONSTRAINT fk_rec_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Validation humaine obligatoire sur les décisions à impact (AI ne décide pas seule)
CREATE TABLE IF NOT EXISTS ai_decisions (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference         VARCHAR(60)     NOT NULL,
  recommendation_id BIGINT UNSIGNED NULL,
  decision_type     VARCHAR(60)     NOT NULL,
  title             VARCHAR(190)    NOT NULL,
  ai_analysis       TEXT            NULL,
  ai_recommendation TEXT            NULL,
  ai_explanation    TEXT            NULL,
  ai_confidence     DECIMAL(5,2)    NULL,
  model_name        VARCHAR(80)     NULL,
  impact_summary    TEXT            NULL,
  estimated_value   DECIMAL(18,2)   NULL,
  risk_level        ENUM('LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'MEDIUM',
  entity_type       VARCHAR(60)     NULL,
  entity_id         BIGINT UNSIGNED NULL,
  payload           JSON            NULL,
  status            ENUM('PENDING','APPROVED','REJECTED','MODIFIED','EXPIRED','EXECUTED','FAILED') NOT NULL DEFAULT 'PENDING',
  decided_by        BIGINT UNSIGNED NULL,
  decided_at        DATETIME        NULL,
  decision_comment  VARCHAR(500)    NULL,
  modified_payload  JSON            NULL,
  executed_at       DATETIME        NULL,
  execution_result  VARCHAR(500)    NULL,
  created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dec_reference (reference),
  KEY idx_dec_status (status),
  KEY idx_dec_type (decision_type),
  KEY idx_dec_rec (recommendation_id),
  CONSTRAINT fk_dec_rec FOREIGN KEY (recommendation_id) REFERENCES ai_recommendations (id) ON DELETE SET NULL,
  CONSTRAINT fk_dec_user FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Prévisions de demande
CREATE TABLE IF NOT EXISTS demand_forecasts (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id       BIGINT UNSIGNED NOT NULL,
  warehouse_id     BIGINT UNSIGNED NULL,
  forecast_date    DATE            NOT NULL,
  horizon_days     INT UNSIGNED    NOT NULL DEFAULT 30,
  period_granularity ENUM('DAY','WEEK','MONTH') NOT NULL DEFAULT 'WEEK',
  forecast_qty     DECIMAL(18,4)   NOT NULL DEFAULT 0,
  lower_bound      DECIMAL(18,4)   NULL,
  upper_bound      DECIMAL(18,4)   NULL,
  confidence       DECIMAL(5,2)    NULL,
  -- Composantes du modèle
  baseline_qty     DECIMAL(18,4)   NULL,
  trend_factor     DECIMAL(10,4)   NULL,
  seasonality_factor DECIMAL(10,4) NULL,
  promo_factor     DECIMAL(10,4)   NULL,
  actual_qty       DECIMAL(18,4)   NULL,
  error_abs        DECIMAL(18,4)   NULL,
  error_pct        DECIMAL(8,2)    NULL,
  method           ENUM('MOVING_AVERAGE','EXPONENTIAL_SMOOTHING','HOLT_WINTERS','LINEAR_REGRESSION',
                        'SEASONAL_NAIVE','AI_MODEL','GEMINI') NOT NULL DEFAULT 'EXPONENTIAL_SMOOTHING',
  model_version    VARCHAR(40)     NULL,
  generated_by     ENUM('SYSTEM','AI','MANUAL') NOT NULL DEFAULT 'SYSTEM',
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_forecast (product_id, warehouse_id, forecast_date, period_granularity),
  KEY idx_fc_product (product_id),
  KEY idx_fc_date (forecast_date),
  CONSTRAINT fk_fc_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_fc_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Détection d'anomalies : Détection > Analyse > Alerte > Investigation > Action
CREATE TABLE IF NOT EXISTS anomaly_detections (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference        VARCHAR(60)     NOT NULL,
  anomaly_type     ENUM('SALES_SPIKE','SALES_DROP','MOVEMENT_SPIKE','UNUSUAL_CONSUMPTION','INVENTORY_VARIANCE',
                        'SUPPLIER_DELAY_PATTERN','COST_DEVIATION','NEGATIVE_STOCK','EXCESS_ADJUSTMENTS',
                        'RETURN_SPIKE','UNUSUAL_RESERVATION','DEAD_STOCK','PRICE_ANOMALY','LEAD_TIME_DRIFT') NOT NULL,
  title            VARCHAR(190)    NOT NULL,
  description      TEXT            NULL,
  product_id       BIGINT UNSIGNED NULL,
  warehouse_id     BIGINT UNSIGNED NULL,
  supplier_id      BIGINT UNSIGNED NULL,
  user_id          BIGINT UNSIGNED NULL,
  entity_type      VARCHAR(60)     NULL,
  entity_id        BIGINT UNSIGNED NULL,
  detected_value   DECIMAL(18,4)   NULL,
  expected_value   DECIMAL(18,4)   NULL,
  deviation_pct    DECIMAL(10,2)   NULL,
  z_score          DECIMAL(10,4)   NULL,
  detection_window_start DATETIME  NULL,
  detection_window_end   DATETIME  NULL,
  method           ENUM('STATISTICAL','ZSCORE','IQR','ISOLATION_FOREST','RULE','AI_MODEL','GEMINI') NOT NULL DEFAULT 'ZSCORE',
  severity         ENUM('INFO','LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'MEDIUM',
  confidence       DECIMAL(5,2)    NULL,
  status           ENUM('NEW','INVESTIGATING','CONFIRMED','FALSE_POSITIVE','RESOLVED','IGNORED') NOT NULL DEFAULT 'NEW',
  investigation_notes TEXT         NULL,
  investigated_by  BIGINT UNSIGNED NULL,
  investigated_at  DATETIME        NULL,
  resolved_at      DATETIME        NULL,
  alert_id         BIGINT UNSIGNED NULL,
  detected_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_anomaly_reference (reference),
  KEY idx_anom_type (anomaly_type, status),
  KEY idx_anom_severity (severity, status),
  KEY idx_anom_product (product_id),
  KEY idx_anom_detected (detected_at),
  CONSTRAINT fk_anom_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_anom_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE,
  CONSTRAINT fk_anom_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Instantanés KPI : alimente les tendances et sert de dataset aux futurs modèles propriétaires
CREATE TABLE IF NOT EXISTS kpi_snapshots (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  snapshot_date  DATE            NOT NULL,
  scope_type     ENUM('GLOBAL','WAREHOUSE','CATEGORY','PRODUCT','SUPPLIER','CUSTOMER') NOT NULL DEFAULT 'GLOBAL',
  scope_id       BIGINT UNSIGNED NULL,
  metric_code    VARCHAR(60)     NOT NULL,
  metric_value   DECIMAL(20,6)   NOT NULL DEFAULT 0,
  metric_unit    VARCHAR(20)     NULL,
  dimensions     JSON            NULL,
  created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_kpi (snapshot_date, scope_type, scope_id, metric_code),
  KEY idx_kpi_metric_date (metric_code, snapshot_date),
  KEY idx_kpi_scope (scope_type, scope_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Simulation « What-if » : comparer des scénarios avant décision
CREATE TABLE IF NOT EXISTS simulations (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference        VARCHAR(60)     NOT NULL,
  name             VARCHAR(190)    NOT NULL,
  scenario_type    ENUM('DEMAND_CHANGE','SUPPLIER_DELAY','WAREHOUSE_DOWN','LEAD_TIME_CHANGE',
                        'COST_CHANGE','STOCK_POLICY_CHANGE','CUSTOM') NOT NULL,
  parameters       JSON            NOT NULL,
  scope_filter     JSON            NULL,
  results          JSON            NULL,
  baseline_metrics JSON            NULL,
  impact_summary   TEXT            NULL,
  recommendation   TEXT            NULL,
  risk_score       DECIMAL(5,2)    NULL,
  status           ENUM('PENDING','RUNNING','COMPLETED','FAILED') NOT NULL DEFAULT 'PENDING',
  created_by       BIGINT UNSIGNED NULL,
  run_at           DATETIME        NULL,
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sim_reference (reference),
  KEY idx_sim_status (status),
  CONSTRAINT fk_sim_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================================
-- 11. VUES ANALYTIQUES
-- ============================================================================

-- Vue : disponibilité consolidée par produit / entrepôt
CREATE OR REPLACE VIEW v_stock_availability AS
SELECT
  si.product_id,
  si.variant_id,
  si.warehouse_id,
  p.sku,
  p.name                AS product_name,
  p.min_stock,
  p.max_stock,
  p.safety_stock,
  p.reorder_point,
  p.cost_price,
  p.selling_price,
  p.abc_class,
  p.xyz_class,
  SUM(si.qty_on_hand)                                   AS qty_on_hand,
  SUM(si.qty_reserved)                                  AS qty_reserved,
  SUM(si.qty_blocked)                                   AS qty_blocked,
  SUM(si.qty_in_transit)                                AS qty_in_transit,
  SUM(si.qty_in_receiving)                              AS qty_in_receiving,
  SUM(si.qty_in_preparation)                            AS qty_in_preparation,
  SUM(si.qty_on_hand - si.qty_reserved - si.qty_blocked) AS qty_available,
  SUM((si.qty_on_hand - si.qty_reserved - si.qty_blocked) * si.unit_cost) AS stock_value,
  MAX(si.last_movement_at)                              AS last_movement_at
FROM stock_items si
JOIN products p ON p.id = si.product_id
GROUP BY si.product_id, si.variant_id, si.warehouse_id;

-- Vue : produits en risque d'expiration (paramétrable par seuil de jours)
CREATE OR REPLACE VIEW v_expiring_stock AS
SELECT
  l.id                    AS lot_id,
  l.lot_number,
  l.expiry_date,
  DATEDIFF(l.expiry_date, CURDATE()) AS days_to_expiry,
  p.id                    AS product_id,
  p.sku,
  p.name                  AS product_name,
  si.warehouse_id,
  si.location_id,
  si.qty_on_hand,
  si.unit_cost,
  (si.qty_on_hand * si.unit_cost) AS value_at_risk
FROM lots l
JOIN products p ON p.id = l.product_id
JOIN stock_items si ON si.lot_id = l.id AND si.qty_on_hand > 0
WHERE l.expiry_date IS NOT NULL;

-- Vue : performance fournisseur en temps réel (base du scoring)
CREATE OR REPLACE VIEW v_supplier_performance AS
SELECT
  s.id                    AS supplier_id,
  s.code,
  s.name                  AS supplier_name,
  COUNT(DISTINCT po.id)                                        AS total_orders,
  SUM(CASE WHEN po.is_late = 1 THEN 1 ELSE 0 END)              AS late_orders,
  SUM(CASE WHEN po.status IN ('RECEIVED','CLOSED') THEN 1 ELSE 0 END) AS completed_orders,
  ROUND(AVG(CASE WHEN po.is_late = 1 THEN po.delay_days END), 2) AS avg_delay_days,
  COALESCE(SUM(po.total_amount), 0)                            AS total_purchase_value,
  SUM(CASE WHEN gr.quality_decision IN ('REJECTED','PARTIALLY_REJECTED') THEN 1 ELSE 0 END) AS quality_incidents,
  COALESCE(AVG(gr.delay_days), 0)                              AS avg_receipt_delay
FROM suppliers s
LEFT JOIN purchase_orders po ON po.supplier_id = s.id
LEFT JOIN goods_receipts gr ON gr.purchase_order_id = po.id
WHERE s.deleted_at IS NULL
GROUP BY s.id, s.code, s.name;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
--  FIN DU SCHÉMA
-- ============================================================================
