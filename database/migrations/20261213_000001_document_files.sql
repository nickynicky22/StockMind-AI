-- Fichiers joints à la base documentaire.
--
-- Les octets restent hors du dossier public, dans storage/files/ ; la base ne
-- porte que les métadonnées et le nom de stockage généré. La table est créée
-- avec IF NOT EXISTS pour rester rejouable sur une base déjà installée.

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
