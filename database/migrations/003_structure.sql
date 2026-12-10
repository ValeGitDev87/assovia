-- Struttura dell'associazione (doc 02 §3): livelli scelti dal cliente (0-4, R9) e unità ad albero.
-- Più le scelte della procedura guidata: moduli accesi, categorie dei soci, campi aggiuntivi dell'anagrafica.
-- Decisioni: R2, R8, R9, R11, R15.

-- I livelli: 1 = il più alto (es. Sezione), fino a 4. Nessuna riga = nessuna suddivisione.
CREATE TABLE org_levels (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  depth TINYINT UNSIGNED NOT NULL,
  name VARCHAR(60) NOT NULL,
  name_plural VARCHAR(60) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_org_levels_depth (tenant_id, depth),
  CONSTRAINT fk_org_levels_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Le unità. path = percorso degli id (/3/17/52/): un ramo si trova con path LIKE '/3/17/%'.
CREATE TABLE org_units (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  parent_id INT UNSIGNED NULL,
  -- Serve solo all'unicità del nome tra le unità sorelle (con parent_id vuoto l'indice non funzionerebbe)
  parent_key INT UNSIGNED AS (IFNULL(parent_id, 0)) PERSISTENT,
  depth TINYINT UNSIGNED NOT NULL,
  path VARCHAR(255) NOT NULL DEFAULT '',
  name VARCHAR(150) NOT NULL,
  code VARCHAR(30) NULL,
  -- Comune della sede, dalle tabelle di base: da qui si ricavano provincia e regione
  municipality_id INT UNSIGNED NULL,
  address VARCHAR(190) NULL,
  email VARCHAR(190) NULL,
  phone VARCHAR(40) NULL,
  -- 1 = dato di prova della demo: sparisce quando l'associazione diventa reale (R19)
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_org_units_sibling_name (tenant_id, parent_key, name),
  KEY idx_org_units_path (tenant_id, path),
  KEY idx_org_units_parent (parent_id),
  CONSTRAINT fk_org_units_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id),
  CONSTRAINT fk_org_units_parent FOREIGN KEY (parent_id) REFERENCES org_units (id),
  CONSTRAINT fk_org_units_municipality FOREIGN KEY (municipality_id) REFERENCES geo_municipalities (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Moduli accesi per l'associazione: news, events, card. Più avanti arriveranno dalla piattaforma degli abbonamenti (R4).
CREATE TABLE tenant_modules (
  tenant_id INT UNSIGNED NOT NULL,
  module VARCHAR(30) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (tenant_id, module),
  CONSTRAINT fk_tenant_modules_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Categorie dei soci scelte dall'associazione (es. Ordinario, Sostenitore, Familiare, Onorario)
CREATE TABLE member_categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_member_categories_name (tenant_id, name),
  CONSTRAINT fk_member_categories_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Campi aggiuntivi dell'anagrafica decisi dall'associazione (es. Grado con elenco di scelte)
CREATE TABLE member_fields (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  label VARCHAR(80) NOT NULL,
  -- text | date | number | choice
  field_type VARCHAR(20) NOT NULL,
  -- Solo per choice: le scelte, una per riga
  options TEXT NULL,
  is_required TINYINT(1) NOT NULL DEFAULT 0,
  position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_member_fields_label (tenant_id, label),
  CONSTRAINT fk_member_fields_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
