-- R45: a ogni evento il socio risponde "Partecipa" (e può annullare) con un solo tasto.
-- La partecipazione c'è sempre: la scelta "chiedi l'iscrizione" sparisce. Posti e scadenza restano facoltativi.
ALTER TABLE events DROP COLUMN registration_open;
