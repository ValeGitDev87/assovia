# ASSOVIA — 03. Soci, approvazione, accesso del socio, anno pagato

Data: 10/12/2026 · Stato: **approvato** (R22: tutte le proposte D21–D28 confermate)
Si basa sulle decisioni R1–R21 (`01_analisi_funzionale.md`) e su `02_struttura_e_avvio_demo.md`.
"Gestore" = amministratore o responsabile, sempre limitato al suo ambito (R18).

---

## 1. Anagrafica del socio

### 1.1 Campi fissi (uguali per tutte le associazioni)

| Gruppo | Campi | Obbligatorio |
|---|---|---|
| Identità | cognome, nome, sesso, data di nascita, comune di nascita (o stato estero), codice fiscale | cognome, nome |
| Contatti | email, cellulare | no (vedi §4 per l'accesso) |
| Residenza | indirizzo, comune (dalle tabelle di base: provincia e regione si ricavano), CAP | no |
| Iscrizione | unità (o direttamente l'associazione), categoria, matricola, anno di iscrizione, **anno pagato** | unità e categoria sì; matricola automatica |
| Foto | foto tessera | no |
| Privacy | consenso al trattamento dei dati, data del consenso | sì |
| Note | note interne (le vedono solo i gestori) | no |

### 1.2 Campi aggiuntivi
Quelli scelti dall'associazione nel passo 4 della procedura (es. grado, specialità, numero brevetto). Compaiono nella scheda, nei filtri e negli export come i campi fissi.

### 1.3 Matricola
- Numero progressivo **per associazione**, con prefisso facoltativo (es. `BRS-00125`).
- Si assegna **quando il socio diventa attivo**, non prima. Non si riusa mai, nemmeno se il socio cessa.
- Per le associazioni che arrivano con soci già numerati (import, §6) si mantiene la matricola che hanno; il contatore riparte dal numero più alto.

---

## 2. Stati del socio

| Stato | Significato | Entra nel sito? | Tessera |
|---|---|---|---|
| **In attesa** | Richiesta inserita, da approvare | No | No |
| **Attivo** | Socio a tutti gli effetti | Sì | Sì |
| **Respinto** | Richiesta non approvata, con motivo | No | No |
| **Sospeso** | Fermo temporaneo deciso dal gestore, con motivo | No | No |
| **Cessato** | Non è più socio: dimissioni, decesso, morosità, altro | No | No |

**"In regola" non è uno stato**: si calcola. Un socio attivo è **in regola** se il suo anno pagato è uguale o successivo all'anno in corso, altrimenti è **non in regola**. Così non serve aggiornare nulla a mano il 1° gennaio.

Rispetto al sistema di riferimento si toglie lo stato "Modificato dalla sezione, da verificare": con R18 il responsabile gestisce tutto nel suo ambito e non serve un secondo controllo.

Ogni cambio di stato si registra nello **storico del socio** (chi, quando, da che stato a che stato, motivo).

---

## 3. Come entra un nuovo socio

### 3.1 Inserito da un gestore
1. Il gestore compila la scheda. Può scegliere solo unità del suo ambito.
2. Se l'associazione **non** usa l'approvazione (passo 5): il socio è subito **attivo** e riceve la matricola.
3. Se la usa: il socio va **in attesa**. Se chi lo inserisce può anche approvare, la pagina offre "Salva e approva" in un solo passaggio.

### 3.2 Richiesta online "Diventa socio" (proposta)
- Ogni associazione ha una pagina pubblica con il suo logo: `.../a/<nome-associazione>/diventa-socio`.
- Il visitatore compila i dati essenziali, sceglie (se vuole) l'unità più vicina, dà il consenso privacy. Protezione anti-robot.
- La richiesta arriva **in attesa** ai gestori dell'unità scelta (o agli amministratori se non ha scelto).
- Si può spegnere da Impostazioni.

### 3.3 Approvazione
- Pagina **"Da approvare"**: elenco delle richieste dell'ambito del gestore, dalla più vecchia.
- Azioni: **Approva** (diventa attivo, riceve la matricola, parte l'invito per l'accesso §4) oppure **Respingi** (motivo obbligatorio, visibile a chi l'ha inserita).
- Approvazione anche **di più richieste insieme** (selezione + "Approva selezionati").
- Un respinto si può correggere e rimandare in approvazione.

---

## 4. Accesso del socio (risposta a D14)

**Il problema.** `regole_saas.txt` chiede un'email unica in tutta la piattaforma e un login che non chiede l'associazione. Per i soci non funziona: una persona può essere socia di due associazioni, e molti soci (anziani) non hanno l'email.

**Proposta:**
- **Ogni associazione ha il suo indirizzo di accesso**, con il suo logo e colore: `.../a/<nome-associazione>`. Lo trovano su un QR stampato, sul sito dell'associazione, nell'email di invito.
- Lì il socio entra con **email oppure matricola**, più la password.
- L'email è unica **dentro l'associazione**, non in tutta la piattaforma: la stessa persona può essere socia dei Bersaglieri e dei Pizzaioli con la stessa email, con due accessi separati.
- Gli amministratori e i responsabili entrano dalla stessa pagina dell'associazione. Il super admin ha la sua pagina separata (`/admin`).
- **Primo accesso**: quando il socio diventa attivo e ha l'email, riceve un **invito** con un link per scegliere la password (valido 72 ore, rinnovabile dal gestore). **Le password non si mandano mai per email** (difetto del sistema di riferimento).
- **Password dimenticata**: link via email, solo all'email registrata del socio.
- **Socio senza email**: il gestore genera una password provvisoria, che si vede **una sola volta** e si consegna a mano; al primo accesso il socio la cambia.
- Restano le regole di `regole_saas.txt` §6: freno ai tentativi, sessione che scade, logout con POST.

Nota tecnica: è una modifica alla regola di `regole_saas.txt` §5.2 ("email unica in tutta la piattaforma"). Diventa: email unica **per associazione** (`UNIQUE (tenant_id, email)`), e il cliente si sceglie dall'indirizzo di accesso, **solo per decidere su quali utenti cercare**; dopo il login il cliente viene sempre e solo dall'utente collegato (regola d'oro 2).

---

## 5. Anno pagato e scadenze (R5)

- Nessun pagamento online: il gestore **segna a mano** l'anno pagato.
- Pulsante **"Segna pagato [anno]"** nella scheda del socio, e **su più soci insieme** dall'elenco (es. la sezione raccoglie le quote in assemblea e le segna tutte in una volta).
- Ogni registrazione va nello storico: anno, chi, quando. Nessun importo.
- **Elenco "Non in regola"**: soci attivi con anno pagato vecchio, per unità e regione, esportabile, per fare i solleciti.
- **Anno associativo** = anno solare (1 gennaio – 31 dicembre). Proposta: per ora fisso; si può rendere configurabile dopo.
- La tessera mostra **"Valida per l'anno [anno pagato]"**.

---

## 6. Elenchi, ricerca, import ed export

- **Elenco soci**: ricerca per nome, matricola, email; filtri per unità, regione, categoria, stato, in regola / non in regola, campi aggiuntivi. Filtri automatici in tabella (`data-autofilter`, `regole_saas.txt` §9).
- **Export**: Excel (CSV compatibile) dei soci filtrati, con tutte le colonne, unità e regione comprese.
- **Import da file** (fondamentale per chi arriva con migliaia di soci, come AssoAreonatica con 49.000):
  1. si scarica il modello (CSV/Excel) con le colonne dell'associazione, campi aggiuntivi compresi;
  2. si carica il file e si vede un'**anteprima** con gli errori riga per riga (unità non trovata, data sbagliata, email doppia);
  3. si conferma: si importano le righe buone, quelle con errori si scaricano in un file da correggere.
  Gli importati entrano **attivi** (sono soci già esistenti) con la loro matricola se c'è.
- **Trasferimento**: un gestore sposta un socio tra unità del suo ambito; l'amministratore ovunque. Resta nello storico.

---

## 7. Cosa fa il socio da solo (parte "app", dal telefono)

- **Il mio profilo**: vede i suoi dati; modifica email, cellulare, indirizzo; carica o cambia la foto tessera; cambia la password.
- I dati di iscrizione (unità, categoria, matricola, anno pagato) li vede ma non li modifica.
- **Cancellare i propri dati** (diritto all'oblio): il socio chiede, l'amministratore esegue (§8).

---

## 8. Cancellazione

- Un socio **non si cancella**: si mette **cessato**. Resta nello storico dell'associazione.
- **Eliminazione definitiva** (es. richiesta privacy): solo l'amministratore, scrivendo `ELIMINA`. Si cancellano dati, foto e accesso.

---

## 9. Dati (tabelle)

| Tabella | Contenuto |
|---|---|
| `members` | anagrafica (§1.1), `unit_id`, `category_id`, `member_number`, `status`, `status_reason`, `paid_year`, `user_id` (accesso), `is_sample` |
| `member_field_values` | valori dei campi aggiuntivi |
| `member_history` | storico: cambi di stato, anni pagati, trasferimenti, con chi e quando |
| `member_photos` | foto tessera (una per socio) |
| `member_invites` | inviti e link per scegliere la password (codice cifrato, scadenza, usato sì/no) |
| `users` | si aggiunge `role = 'member'`; email unica per associazione (§4) |

Tutte con `tenant_id` e in `TenantRepository::TENANT_TABLES`.

---

## 10. Da decidere

| # | Domanda | Proposta |
|---|---|---|
| D21 | Stati: In attesa, Attivo, Respinto, Sospeso, Cessato; "in regola" calcolato dall'anno pagato | Sì |
| D22 | Richiesta online "Diventa socio" dalla pagina pubblica dell'associazione | Sì, spegnibile |
| D23 | Accesso: indirizzo proprio per ogni associazione; il socio entra con email **o** matricola; email unica per associazione | Sì |
| D24 | Primo accesso con invito via email; socio senza email → password provvisoria consegnata dal gestore | Sì |
| D25 | Anno associativo = anno solare, per ora non configurabile | Sì |
| D26 | Import soci da file nella prima versione | Sì (serve per ogni cliente reale) |
| D27 | Campi obbligatori: solo cognome, nome, unità, categoria, consenso privacy | Sì |
| D28 | Il socio può cambiare da solo email, cellulare, indirizzo e foto, senza approvazione | Sì |

---

## 11. Prossimi passi
1. Revisione di questo documento → decisioni nel registro
2. `04_tessera_news_eventi.md`: i 3 modelli di tessera, verifica della tessera (QR), news ed eventi con destinatari, iscrizioni agli eventi
3. Poi si parte col codice

## 12. Cosa è stato realizzato — Rilascio 1 (10/12/2026)

Flusso completo (R31): inserimento → approvazione → matricola → accesso → tessera nell'app.

- **Tabelle** (migrazione `004_members.sql`): `members`, `member_field_values`, `member_history`. Rispetto a §9:
  - la foto è una colonna (`members.photo_path`) e non la tabella `member_photos`: c'è una sola foto per socio;
  - gli inviti usano `user_tokens`, la stessa tabella degli amministratori, al posto di `member_invites`;
  - l'accesso del socio è una riga di `users` con ruolo `member`, collegata da `members.user_id`.
- **Gestione** (`/soci`): schede Attivi, Da approvare, Non in regola, Tutti, con i numeri; ricerca per nome, matricola o email; filtro per sede (`?sede=`); approvazione di più richieste insieme. Nel menu compare "Da approvare (n)" se l'associazione usa l'approvazione.
- **Modulo del socio** (R33) e **scelta della sede** (R32), con il comune cercato scrivendo come nella struttura.
- **Scheda**: dati, stato con i passaggi ammessi (§2; motivo obbligatorio per respingere, sospendere e cessare), "Segna pagato <anno>", accesso all'app, foto, anteprima della tessera, storico con chi ha fatto cosa. Eliminazione definitiva solo per l'amministratore, scrivendo ELIMINA (§8).
- **Matricola**: prefisso + 4 cifre (es. SP-0001), assegnata all'approvazione e mai riusata; chi viene riattivato tiene la sua.
- **Accesso** (§4): all'approvazione parte l'invito se c'è l'email; altrimenti si crea una password provvisoria, che si vede una volta sola e al primo accesso va cambiata. Si entra con email o matricola. Sospesi, cessati e respinti non entrano.
- **Responsabili**: vedono e inseriscono soci solo nel loro ambito; approvano solo se il passo 5 lo prevede.
- **App del socio** (`/app`): barra in basso con Tessera, News, Eventi, Profilo. La tessera ha fronte e retro ("Gira la tessera") e la fascia "Rinnovo da fare" se manca la quota dell'anno. Nel profilo il socio cambia email, cellulare, indirizzo, foto e password (D28), e vede i dati della sua sede (R36). News ed Eventi per ora mostrano "Presto qui".
- **Foto** (R34): fuori dalla cartella pubblica (`storage/uploads/photos`); la vedono solo il socio e chi lo gestisce. Si cancella con il socio o con l'associazione.
- **Ancora da fare**: import da file (D26), richiesta online (D22), esportazione, news ed eventi, app installabile sul telefono, dati di prova con i soci per le demo.
