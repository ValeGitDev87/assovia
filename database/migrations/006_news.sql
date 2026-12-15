-- News (doc 04 §2, R39) e blocco della struttura (R38).

-- R38: finita la configurazione i livelli non si cambiano più; lo staff può riaprire la modifica una volta.
ALTER TABLE tenants ADD COLUMN structure_unlocked TINYINT(1) NOT NULL DEFAULT 0 AFTER setup_completed_at;

-- News con i destinatari: tutta l'associazione, una regione, oppure un'unità con tutto il suo ramo.
CREATE TABLE posts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  body TEXT NOT NULL,
  link_url VARCHAR(255) NULL,
  image_path VARCHAR(190) NULL,
  -- all | region | unit
  target_type VARCHAR(10) NOT NULL,
  target_region_id SMALLINT UNSIGNED NULL,
  target_unit_id INT UNSIGNED NULL,
  -- draft | published. Una news pubblicata con publish_at nel futuro è "programmata".
  status VARCHAR(12) NOT NULL,
  publish_at DATETIME NULL,
  author_user_id INT UNSIGNED NULL,
  -- Nome di chi l'ha scritta, com'era in quel momento
  author_name VARCHAR(150) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_posts_list (tenant_id, status, publish_at),
  KEY idx_posts_unit (target_unit_id),
  CONSTRAINT fk_posts_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id),
  CONSTRAINT fk_posts_region FOREIGN KEY (target_region_id) REFERENCES geo_regions (id),
  CONSTRAINT fk_posts_unit FOREIGN KEY (target_unit_id) REFERENCES org_units (id),
  CONSTRAINT fk_posts_author FOREIGN KEY (author_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
