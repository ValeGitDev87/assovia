-- Soci (doc 03): anagrafica, valori dei campi aggiuntivi, storico.
-- L'accesso del socio è un utente (users, role = 'member') collegato da members.user_id.
-- Inviti e password dimenticata usano user_tokens, come per gli amministratori.
-- Decisioni: R5 (anno pagato a mano), R22 (accesso con email o matricola), R31-R34.

CREATE TABLE members (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  -- Dove è iscritto: vuoto = direttamente nell'associazione
  unit_id INT UNSIGNED NULL,
  category_id INT UNSIGNED NULL,
  -- Si assegna quando il socio diventa attivo e non si riusa mai (doc 03 §1.3)
  member_number VARCHAR(30) NULL,
  -- pending | active | rejected | suspended | ceased. "In regola" non è uno stato: si calcola da paid_year.
  status VARCHAR(20) NOT NULL,
  status_reason VARCHAR(255) NULL,
  last_name VARCHAR(80) NOT NULL,
  first_name VARCHAR(80) NOT NULL,
  -- M | F
  gender CHAR(1) NULL,
  birth_date DATE NULL,
  birth_municipality_id INT UNSIGNED NULL,
  -- Se nato all'estero: lo stato, scritto a mano
  birth_abroad VARCHAR(80) NULL,
  tax_code CHAR(16) NULL,
  email VARCHAR(190) NULL,
  mobile VARCHAR(40) NULL,
  address VARCHAR(190) NULL,
  municipality_id INT UNSIGNED NULL,
  postal_code VARCHAR(10) NULL,
  joined_year SMALLINT UNSIGNED NULL,
  paid_year SMALLINT UNSIGNED NULL,
  privacy_consent TINYINT(1) NOT NULL DEFAULT 0,
  privacy_consent_at DATETIME NULL,
  -- Note interne: le vedono solo i gestori
  notes TEXT NULL,
  -- Foto tessera, in storage/uploads/photos (fuori dalla cartella pubblica)
  photo_path VARCHAR(190) NULL,
  user_id INT UNSIGNED NULL,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_by_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_members_number (tenant_id, member_number),
  UNIQUE KEY uq_members_user (user_id),
  KEY idx_members_status (tenant_id, status),
  KEY idx_members_unit (tenant_id, unit_id),
  KEY idx_members_name (tenant_id, last_name, first_name),
  CONSTRAINT fk_members_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id),
  CONSTRAINT fk_members_unit FOREIGN KEY (unit_id) REFERENCES org_units (id),
  CONSTRAINT fk_members_category FOREIGN KEY (category_id) REFERENCES member_categories (id),
  CONSTRAINT fk_members_birth_municipality FOREIGN KEY (birth_municipality_id) REFERENCES geo_municipalities (id),
  CONSTRAINT fk_members_municipality FOREIGN KEY (municipality_id) REFERENCES geo_municipalities (id),
  CONSTRAINT fk_members_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Valori dei campi aggiuntivi scelti dall'associazione (member_fields). Si cancellano con il campo.
CREATE TABLE member_field_values (
  tenant_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  field_id INT UNSIGNED NOT NULL,
  value VARCHAR(500) NOT NULL,
  PRIMARY KEY (member_id, field_id),
  KEY idx_member_field_values_tenant (tenant_id),
  CONSTRAINT fk_member_field_values_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id),
  CONSTRAINT fk_member_field_values_member FOREIGN KEY (member_id) REFERENCES members (id) ON DELETE CASCADE,
  CONSTRAINT fk_member_field_values_field FOREIGN KEY (field_id) REFERENCES member_fields (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Storico del socio: inserimento, cambi di stato, anni pagati, trasferimenti, accessi creati.
-- Il nome di chi ha agito si copia: resta leggibile anche se quell'utente viene eliminato.
CREATE TABLE member_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  action VARCHAR(30) NOT NULL,
  from_value VARCHAR(190) NULL,
  to_value VARCHAR(190) NULL,
  reason VARCHAR(255) NULL,
  by_user_id INT UNSIGNED NULL,
  by_user_name VARCHAR(150) NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_member_history_member (tenant_id, member_id, created_at),
  CONSTRAINT fk_member_history_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id),
  CONSTRAINT fk_member_history_member FOREIGN KEY (member_id) REFERENCES members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
