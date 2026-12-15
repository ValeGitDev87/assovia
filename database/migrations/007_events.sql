-- Eventi con iscrizione facoltativa (doc 04 §3, R44).

CREATE TABLE events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  link_url VARCHAR(255) NULL,
  image_path VARCHAR(190) NULL,
  -- Dove: nome del posto (es. "Sede Nord", "Palazzetto"), indirizzo e comune, tutti facoltativi
  place_name VARCHAR(150) NULL,
  address VARCHAR(190) NULL,
  municipality_id INT UNSIGNED NULL,
  -- Inizio obbligatorio, fine facoltativa (UTC)
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NULL,
  -- all | region | unit, come le news
  target_type VARCHAR(10) NOT NULL,
  target_region_id SMALLINT UNSIGNED NULL,
  target_unit_id INT UNSIGNED NULL,
  -- draft | published. Pubblicato con publish_at nel futuro = programmato.
  status VARCHAR(12) NOT NULL,
  publish_at DATETIME NULL,
  -- Annullato: resta visibile con la scritta "Annullato" e il motivo; gli iscritti ricevono un'email
  cancelled_at DATETIME NULL,
  cancel_reason VARCHAR(255) NULL,
  -- Iscrizione: facoltativa; posti e scadenza facoltativi (senza scadenza: fino all'inizio)
  registration_open TINYINT(1) NOT NULL DEFAULT 0,
  capacity INT UNSIGNED NULL,
  registration_deadline DATETIME NULL,
  author_user_id INT UNSIGNED NULL,
  author_name VARCHAR(150) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_events_list (tenant_id, status, starts_at),
  KEY idx_events_unit (target_unit_id),
  CONSTRAINT fk_events_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id),
  CONSTRAINT fk_events_region FOREIGN KEY (target_region_id) REFERENCES geo_regions (id),
  CONSTRAINT fk_events_unit FOREIGN KEY (target_unit_id) REFERENCES org_units (id),
  CONSTRAINT fk_events_municipality FOREIGN KEY (municipality_id) REFERENCES geo_municipalities (id),
  CONSTRAINT fk_events_author FOREIGN KEY (author_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un socio si iscrive una volta sola a un evento. Si cancella togliendo la riga.
CREATE TABLE event_registrations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  event_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_event_member (event_id, member_id),
  KEY idx_registrations_member (tenant_id, member_id),
  CONSTRAINT fk_registrations_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id),
  CONSTRAINT fk_registrations_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE,
  CONSTRAINT fk_registrations_member FOREIGN KEY (member_id) REFERENCES members (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
