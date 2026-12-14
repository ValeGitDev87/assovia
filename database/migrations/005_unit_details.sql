-- Dati facoltativi di ogni elemento della struttura (R35): sede fisica o virtuale, recapiti.
-- Indirizzo, email e telefono c'erano già (003). Tutto può restare vuoto.

ALTER TABLE org_units
  -- 'physical' = c'è un posto dove andare, 'virtual' = solo online o organizzativa, vuoto = non indicato
  ADD COLUMN place_type VARCHAR(20) NULL AFTER code,
  ADD COLUMN postal_code VARCHAR(10) NULL AFTER address,
  ADD COLUMN opening_hours VARCHAR(190) NULL AFTER postal_code,
  ADD COLUMN website VARCHAR(255) NULL AFTER phone;
