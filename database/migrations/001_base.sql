-- Livello 0: associazioni (tenant), utenti con i loro ruoli, codici di invito e recupero password,
-- freno ai tentativi di accesso. Tutte le date sono in UTC.
-- Decisioni: R13 (super admin), R14 (titolare + fino a 2 amministratori), R16 (responsabili), R22 (accesso del socio).

CREATE TABLE tenants (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(150) NOT NULL,
  -- Nome breve nell'indirizzo di accesso dell'associazione: /a/<slug>
  slug VARCHAR(80) NOT NULL,
  domain VARCHAR(190) NULL,
  brand_color CHAR(7) NULL,
  logo_path VARCHAR(190) NULL,
  -- classic | modern | essential (R11)
  card_template VARCHAR(20) NOT NULL DEFAULT 'classic',
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  -- L'associazione interna a cui appartiene lo staff della piattaforma (super admin)
  is_platform TINYINT(1) NOT NULL DEFAULT 0,
  -- active | suspended. Sospesa = non entra nessuno, soci compresi (R17)
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  -- Procedura guidata iniziale: passo raggiunto e data di conclusione
  setup_step TINYINT UNSIGNED NOT NULL DEFAULT 1,
  setup_completed_at DATETIME NULL,
  -- none | admins | managers: chi approva i nuovi soci
  approval_mode VARCHAR(20) NOT NULL DEFAULT 'none',
  member_number_prefix VARCHAR(10) NULL,
  member_number_next INT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tenants_slug (slug),
  UNIQUE KEY uq_tenants_domain (domain)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  -- Unica dentro l'associazione, non in tutta la piattaforma (R22). Può mancare per i soci.
  email VARCHAR(190) NULL,
  -- Vuota finché l'utente non sceglie la password con l'invito
  password_hash VARCHAR(255) NULL,
  full_name VARCHAR(150) NOT NULL,
  -- admin | manager | member
  role VARCHAR(20) NOT NULL,
  -- 1 = titolare dell'abbonamento (uno per associazione)
  is_owner TINYINT(1) NOT NULL DEFAULT 0,
  is_platform_admin TINYINT(1) NOT NULL DEFAULT 0,
  -- Responsabili: region | unit, con la regione o l'unità di competenza
  scope_type VARCHAR(20) NULL,
  scope_region_id SMALLINT UNSIGNED NULL,
  scope_unit_id INT UNSIGNED NULL,
  -- active | suspended
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_tenant_email (tenant_id, email),
  KEY idx_users_tenant_role (tenant_id, role),
  CONSTRAINT fk_users_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Codici monouso per scegliere la password: invito (invite) e password dimenticata (reset).
-- Si salva solo l'impronta del codice: chi legge il database non può usarlo.
CREATE TABLE user_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  purpose VARCHAR(20) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_tokens_hash (token_hash),
  KEY idx_user_tokens_tenant_user (tenant_id, user_id),
  CONSTRAINT fk_user_tokens_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id),
  CONSTRAINT fk_user_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
  attempt_key CHAR(64) NOT NULL,
  failed_attempts INT UNSIGNED NOT NULL,
  first_failed_at DATETIME NOT NULL,
  blocked_until DATETIME NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (attempt_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
