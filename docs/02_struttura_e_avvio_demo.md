# ASSOVIA — 02. Struttura dell'associazione e avvio della demo

Data: 10/12/2026 · Stato: **approvato** (decisioni R9–R21)
Si basa sulle decisioni R1–R8 di `01_analisi_funzionale.md` e sulle regole tecniche di `regole_saas.txt`.
Nei nomi tecnici, il "cliente" (tenant) è **l'associazione**.

---

## 1. Concetti

| Parola | Significato | Esempio |
|---|---|---|
| **Associazione** | Il cliente. È la radice della struttura: sta sopra a tutto | "Associazione Arma Aeronautica" |
| **Livello** | Un gradino della struttura, con il nome scelto dall'associazione. Da 0 a 4 | 1 = Sezione, 2 = Nucleo |
| **Unità** | Un elemento concreto di un livello. Ogni unità sta dentro un'unità del livello sopra (quelle di livello 1 stanno direttamente nell'associazione) | Nucleo "Ostia" dentro Sezione "Roma" |
| **Ramo** | Un'unità più tutto quello che sta sotto | Ramo di "Roma" = sezione Roma + tutti i suoi nuclei |

**Esempi di struttura:**

| Associazione | Livelli scelti |
|---|---|
| Associazione d'arma | Sezione → Nucleo (2); la regione si ricava dal comune della sezione |
| Associazione nazionale con sedi | Sezione → Nucleo (2) |
| Federazione sportiva | Comitato regionale → Società (2) |
| Circolo culturale | nessun livello (0): tutti i soci stanno nell'associazione |

**Regole:**
1. Un socio appartiene a **una sola unità**, di **qualunque livello**, oppure direttamente all'associazione. Niente unità finte tipo "Nucleo assente": chi è iscritto alla sezione e non a un nucleo sta nella sezione.
2. Un'unità di livello N sta sempre dentro un'unità di livello N-1. Non si saltano livelli.
3. Il nome dell'unità è unico tra le unità con la stessa madre (due sezioni "Centro" in regioni diverse sono ammesse).

---

## 2. Chi fa cosa (ruoli)

| Ruolo | Collegato a | Vede e gestisce |
|---|---|---|
| **Super admin** (noi, staff della piattaforma) | — | Area `/admin`: le associazioni e i loro **amministratori**, i ticket di assistenza. **Non vede mai i soci** né unità, news, eventi (vedi §7) |
| **Amministratore dell'associazione** | tutta l'associazione | Tutto, comprese Impostazioni, struttura e grafica della tessera; apre ticket di assistenza. **Da 1 a 3 per associazione** (vedi sotto) |
| **Responsabile** | **un ambito**: una **regione** oppure un'**unità** (sezione, nucleo, ...) | **Solo i soci del suo ambito**: li vede, pubblica news ed eventi **solo per loro** (vedi §2.1) |
| **Socio** | la sua unità | Solo sé stesso: profilo, tessera, news ed eventi che lo riguardano |

**Gli amministratori dell'associazione:**
- Il **titolare** (amministratore generale) è chi sottoscrive l'abbonamento. L'abbonamento si fa su una piattaforma esterna, non qui (R4): da lì arriva l'associazione con il suo titolare.
- Il titolare può aggiungere **fino a 2 altri amministratori**, con gli stessi poteri, e può disattivarli o riattivarli. Un'associazione ha quindi 1, 2 o 3 amministratori.
- **Se si disattiva il titolare, si disattiva tutta l'associazione**: non entra più nessuno, amministratori, responsabili e soci compresi.
- Ogni unità (sezione, nucleo, ...) e ogni socio appartiene a **una** associazione, che ha a capo i suoi amministratori.

### 2.1 I responsabili

**Esempio.** Mario Rossi sottoscrive un abbonamento annuale per l'associazione "Pizzaioli Italiani". L'associazione ha sedi in 5 regioni e nessun nucleo. Mario attiva 5 responsabili, uno per regione. Il responsabile della Campania vede i soci della Campania e pubblica news ed eventi "regionali" che arrivano solo a loro.

- Li crea un amministratore. **L'amministratore decide** che tipo di responsabile creare:
  - **regionale**: l'ambito è una regione (dalle tabelle di base, R15);
  - **di unità**: l'ambito è una sezione, un nucleo o un'unità di qualunque livello, con tutto ciò che sta sotto.

  Può usare un tipo solo o entrambi, insieme. Esempio: un responsabile per la Lombardia e, dentro la Lombardia, un responsabile per la sezione di Milano.
- Un responsabile ha **un solo ambito**. Non c'è un numero massimo di responsabili.
- **Nel suo ambito il responsabile gestisce tutto** (R18): soci (inserisce, modifica, segna l'anno pagato, approva se previsto), unità (crea, rinomina, sposta dentro il suo ambito), news ed eventi. Non tocca: impostazioni dell'associazione, grafica della tessera, amministratori, altri responsabili.
- **Soci di una regione**: sono i soci la cui unità (la sede a cui sono iscritti) si trova in quella regione. Se un socio non è iscritto a nessuna unità conta il comune di residenza.
- **Unità di una regione**: le unità il cui comune si trova in quella regione.
- Un responsabile della sezione "Roma" vede Roma e tutti i suoi nuclei; un responsabile del nucleo "Ostia" vede solo Ostia. Non vede le unità sorelle né quelle sopra di lui.
- News ed eventi possono essere indirizzati a: **tutta l'associazione** (solo gli amministratori), **una regione**, **un'unità** (con il suo ramo). Il responsabile sceglie solo dentro il suo ambito.

**Regole valide per tutti:**
- La parte "app" del sito (tessera, news, eventi, profilo, pensata per il telefono) è **solo per i soci**. Responsabili e amministratori usano l'area di gestione.
- Ognuno vede **solo la propria associazione**: un socio dei Bersaglieri non vede nulla di un'altra associazione, nemmeno il nome.
- Il controllo si fa **su ogni pagina e ogni azione**, non solo nel menu (errore del sistema di riferimento da non ripetere). Un socio o un'unità fuori dal ramo dell'utente **non esiste** (404).
- Se servirà distinguere altri ruoli (es. "redattore" che pubblica solo news) si aggiungono dopo.

**Dati dei responsabili** (in `users`): `role = 'manager'`, `scope_type` (`region` | `unit`), `scope_region_id` oppure `scope_unit_id`. Per gli amministratori: `role = 'admin'` e `is_owner = 1` per il titolare.

---

## 3. Dati (tabelle nuove)

Seguono il modello di `regole_saas.txt` §5.3: `tenant_id` ovunque, date UTC, migrazioni numerate.

### 3.1 Struttura

**`org_levels`** — i livelli scelti dall'associazione
| Campo | Note |
|---|---|
| `tenant_id` | |
| `depth` | 1–4. Unico per associazione |
| `name` | singolare, es. "Sezione" |
| `name_plural` | plurale, es. "Sezioni" (per menu e titoli) |

**`org_units`** — le unità
| Campo | Note |
|---|---|
| `tenant_id` | |
| `parent_id` | unità madre; vuoto per le unità di livello 1 |
| `depth` | livello dell'unità (copia, per filtrare veloce) |
| `path` | percorso degli id, es. `/3/17/52/`. Serve a trovare un ramo con una sola condizione (`path LIKE '/3/17/%'`) |
| `name` | es. "Roma" |
| `code` | facoltativo, es. "S-12" |
| `municipality_id` | comune, facoltativo: da qui provincia e regione |
| `place_type` | `physical`, `virtual` o vuoto (R35) |
| `address`, `postal_code`, `opening_hours` | facoltativi, solo per le sedi fisiche |
| `phone`, `email`, `website` | facoltativi |
| `is_sample` | 1 = dato di prova della demo (vedi §5) |

Unicità: `(tenant_id, parent_id, name)`.

**Spostare un'unità** (R8): cambia la madre (che deve essere del livello sopra) e in una transazione si riscrive il `path` di tutto il ramo. Soci, news ed eventi la seguono da soli perché sono legati all'unità, non al percorso.

**Eliminare un'unità**: solo se è vuota (niente sotto-unità, niente soci). Altrimenti si chiede prima di spostare il contenuto.

### 3.1-bis Regioni, province e comuni (tabelle di base comuni)

Le **forniamo noi**, sono **uguali per tutte le associazioni** e i clienti **non le modificano**. Sono l'unica eccezione alla regola "`tenant_id` ovunque": non contengono dati di un cliente.

| Tabella | Contenuto |
|---|---|
| `geo_regions` | 20 regioni + "Estero" |
| `geo_provinces` | province e città metropolitane, con sigla, legate alla regione |
| `geo_municipalities` | comuni, con CAP e codice ISTAT, legati alla provincia |

- Si caricano con una migrazione dai dati ISTAT e si aggiornano solo da noi, con una nuova migrazione.
- Unità e soci scelgono il **comune** da queste tabelle (indirizzo); provincia e regione si ricavano da lì.
- **La regione non è un livello della struttura**: è un dato geografico. Report e filtri "per regione" e "per provincia" funzionano per tutte le associazioni, qualunque struttura abbiano scelto.

### 3.2 Impostazioni dell'associazione

Si aggiungono alla tabella `tenants`:
| Campo | Note |
|---|---|
| `logo_path` | logo caricato |
| `card_template` | modello di tessera scelto: `classic` \| `modern` \| `essential` |
| `setup_step` | a che passo della procedura guidata è arrivata |
| `setup_completed_at` | vuoto = procedura non finita: l'amministratore viene sempre riportato lì |
| `approval_depth` | chi approva i nuovi soci: vuoto = nessuna approvazione; 0 = amministratore; 1–4 = responsabili di quel livello |
| `member_number_next` | prossima matricola |
| `member_number_prefix` | facoltativo, es. "AAA-" |

**`tenant_modules`** — moduli accesi per l'associazione (`news`, `events`, `card`; poi `conventions`, `magazine`). Nella fase conclusiva il valore arriverà dalla piattaforma degli abbonamenti (R4); per ora lo imposta lo staff o la procedura guidata.

### 3.3 Soci (solo quanto serve alla struttura; il dettaglio va nel documento 03)

**`member_categories`**: categorie scelte dall'associazione (es. Effettivo, Aggregato, Familiare, Onorario).

**`member_fields`** + **`member_field_values`**: campi aggiuntivi dell'anagrafica decisi dall'associazione (es. "Grado" con elenco di scelte, "Specialità", "Numero brevetto"). Tipo: testo, data, numero, elenco di scelte. Così un'associazione d'arma ha il grado e una sportiva no, senza cambiare il programma.

**`members`**: anagrafica di base con `unit_id` (vuoto = direttamente nell'associazione), `category_id`, `member_number`, `status`, `paid_year` (R5), `is_sample`.

---

## 4. Procedura guidata all'avvio della demo

**Chi la vede:** l'amministratore dell'associazione al primo accesso, **sia nella demo sia in produzione** (un cliente nuovo, es. "Associazione Bersaglieri", parte sempre da qui). Finché non è conclusa, ogni pagina lo riporta lì. Ogni passo si salva: si può uscire e riprendere, e tornare indietro.

**Come nasce la demo:** lo staff crea l'associazione demo e il primo amministratore (`bin/create-tenant.php --demo`, oppure dall'area `/admin`), e manda le credenziali. Più avanti si potrà collegare alla richiesta "prova" da unibu.it.

### Passo 1 — La tua associazione
- Nome dell'associazione (quello che vedono i soci)
- Logo (PNG/JPG, facoltativo; se manca si usa il nome)
- Colore principale (con anteprima di un pulsante e della tessera)
- **Grafica della tessera**: si sceglie tra **3 modelli** già pronti, mostrati subito **con il logo e il colore dell'associazione** e un socio d'esempio (fronte e retro). Proposta di modelli:
  - **Classica**: fascia in alto col colore, logo a sinistra, foto a destra, dati sotto
  - **Moderna**: sfondo pieno col colore sfumato, logo grande in filigrana, dati in bianco
  - **Essenziale**: fondo chiaro, logo piccolo, linea col colore, molto leggibile
- Il modello si può cambiare in ogni momento da Impostazioni → Tessera. Il dettaglio dei campi della tessera va nel documento 04.

### Passo 2 — Come è organizzata
- Scelta rapida tra modelli già pronti, modificabili:
  - "Sezione → Nucleo" (consigliata per le associazioni d'arma)
  - "Sezione"
  - "Sede → Gruppo"
  - "Nessuna suddivisione"
  - "Personalizzata" (da 1 a 4 livelli, nomi liberi)
- Per ogni livello: nome singolare e plurale
- Anteprima: un piccolo albero d'esempio con i nomi scelti
- Nota a schermo: "Regioni, province e comuni sono già inclusi: non serve crearli come livelli."

### Passo 3 — Le prime unità
Tre modi, anche insieme:
- **A mano**: albero con "aggiungi" sotto ogni unità
- **Da file**: modello CSV scaricabile (una riga per unità: nome, codice, nome della madre)
- **Esempio**: "Crea unità di prova" (vedi §5)

Si può saltare: le unità si aggiungono anche dopo, da Impostazioni → Struttura.

### Passo 4 — I soci
- Categorie dei soci (proposte pronte: Ordinario, Sostenitore, Familiare, Onorario; modificabili)
- Campi aggiuntivi dell'anagrafica (nome, tipo, obbligatorio sì/no)
- Matricola: numero di partenza e prefisso facoltativo

### Passo 5 — Approvazione dei nuovi soci
- "Nessuna approvazione: il socio inserito è subito attivo"
- "Approva l'amministratore dell'associazione"
- "Approvano i responsabili" (regionali o di unità), per i soci del loro ambito; l'amministratore può sempre approvare

La matricola si assegna quando il socio diventa attivo.

### Passo 6 — Cosa vuoi provare
- Moduli: News, Eventi, Tessera digitale (tutti accesi di default nella demo)
- Nella demo i **dati di prova** si caricano sempre (§5); in produzione no
- Riepilogo di tutte le scelte → **"Avvia la demo"**

Dopo "Avvia la demo" si apre il **percorso guidato** (§5-bis).

**Ogni passo della procedura** ha in alto una spiegazione di 2–3 righe in italiano semplice: cosa si sceglie, a cosa serve, un esempio. Es. passo 2: "Dicci come è divisa la tua associazione. Se avete sezioni e dentro le sezioni dei nuclei, scegli Sezione → Nucleo. Potrai aggiungere sezioni e nuclei quando vuoi."

---

## 5. Dati di prova (R19)

- **Un unico insieme di dati di prova, uguale per tutte le demo**, preparato da noi (stessi nomi, stesse news, stessi eventi). Si adatta solo ai nomi dei livelli scelti dall'associazione.
- **Massimo 50 soci**: pochi, così è facile capire come funziona tutto.
- Contenuto:
  - unità di prova con nomi neutri, se l'associazione non ne ha create (es. "Sezione Roma", "Sezione Napoli", "Nucleo Ostia"), in 3 regioni diverse;
  - 50 soci distribuiti nelle unità, in stati diversi: attivi in regola, attivi non in regola (anno pagato vecchio), in attesa di approvazione, respinti, cessati;
  - 3 news (una per tutta l'associazione, una regionale, una di unità) e 3 eventi (uno con iscrizione aperta e qualche partecipante);
  - un **responsabile regionale di prova**, un **responsabile di unità di prova** e un **socio di prova**.
- Pulsante **"Entra come…"** (solo nelle demo): l'amministratore vede il sito con gli occhi del responsabile o del socio di prova, e torna indietro con un clic.
- Ogni riga di prova ha `is_sample = 1`.
- **Quando l'associazione passa da demo a reale, i dati di prova spariscono da soli** (tutte le righe con `is_sample = 1`, in una transazione). Resta tutto quello che il cliente ha inserito lui.

## 5-bis. Percorso guidato della demo (R20)

Nella demo, la pagina iniziale dell'amministratore mostra un **elenco numerato dei passaggi da provare**, semplice e in ordine. Ogni voce ha:
- titolo corto;
- spiegazione di 1–2 righe: cosa si fa e perché serve all'associazione;
- pulsante **"Prova ora"** che apre la pagina giusta;
- spunta automatica quando il passaggio è fatto, con una barra "3 di 10 completati".

Sulla pagina aperta compare un riquadro "Passo 4 di 10 — …" con cosa fare lì, e un pulsante "Torna al percorso".

**Passaggi proposti:**
1. **Guarda la tua struttura**: sezioni e nuclei, e come trovare i soci di ognuno.
2. **Apri la scheda di un socio**: i suoi dati, l'unità, l'anno pagato.
3. **Approva un nuovo socio**: c'è una richiesta in attesa; approvandola riceve la matricola.
4. **Segna una quota pagata**: un socio non in regola diventa in regola.
5. **Guarda la tessera di un socio**: con il tuo logo e la grafica che hai scelto.
6. **Crea un responsabile**: regionale o di sezione, e cosa potrà vedere.
7. **Pubblica una news per una regione**: arriverà solo ai soci di quella regione.
8. **Crea un evento con iscrizione**.
9. **Entra come responsabile**: vedi solo il suo pezzo di associazione.
10. **Entra come socio**: tessera, news, iscrizione all'evento, dal telefono.
11. **Apri una richiesta di assistenza**: come ci contatti se serve aiuto.

Il percorso si può nascondere e riaprire dal menu ("Percorso guidato").

---

## 6. Menu (prima versione)

I nomi dei livelli entrano nel menu: un'associazione vede "Sezioni", un'altra "Società".

**Amministratore**
- Pannello
- Soci · Da approvare
- [Livelli]: una voce per livello, es. Regioni / Sezioni / Nuclei
- News · Eventi
- Impostazioni: Associazione, Tessera, Struttura, Soci (categorie e campi), Utenti e responsabili, Moduli, Dati di prova
- Assistenza: apri un ticket, i miei ticket
- Percorso guidato (solo nelle demo)

**Responsabile**
- Pannello (solo il suo ambito)
- Soci · Da approvare (se l'associazione fa approvare ai responsabili)
- Unità del suo ambito
- News · Eventi (pubblica per il suo ambito)
- Assistenza

**Socio** (pensato per il telefono)
- La mia tessera
- News · Eventi · Le mie partecipazioni
- Il mio profilo

---

## 7. Area dello staff della piattaforma (`/admin`)

Riservata a noi (staff), protetta da `Auth::requirePlatformAdmin()`. Lo staff non vede soci, news o eventi delle associazioni.

### 7.1 Clienti (associazioni)
Il super admin vede **solo le associazioni e i loro amministratori**. Non vede soci, unità, news o eventi: solo il **numero** dei soci (R21).

- **Elenco**: nome dell'associazione, titolare, demo sì/no, data di attivazione, numero di amministratori (1–3), ticket aperti, ultimo accesso, stato.
- **Scheda dell'associazione**: dati e marchio, moduli attivi, **i suoi amministratori** (titolare + fino a 2) con ultimo accesso e stato, i suoi ticket.
- **Azioni sull'associazione**:
  - **Disattiva**: nessuno dell'associazione entra più, **né gli amministratori né i soci**; chi è dentro viene fatto uscire alla richiesta successiva. I dati restano.
  - **Riattiva**: tutto torna come prima.
  - **Elimina**: cancella l'associazione e tutti i suoi dati; bisogna scrivere `ELIMINA` per confermare (`regole_saas.txt` §5.6).
- **Azioni su un singolo amministratore**: disattiva / riattiva / elimina. Disattivare il **titolare** equivale a disattivare l'associazione (tutti fuori, R17); disattivare un altro amministratore blocca solo lui. Il titolare non si può eliminare: si elimina l'associazione.
- **Crea associazione**: nome, demo sì/no, titolare (email); la password generata si mostra una sola volta. In produzione, nella fase conclusiva, l'associazione e il titolare arriveranno in automatico dalla piattaforma degli abbonamenti (R4).
- **La mia password** (R40, R41): ognuno dello staff cambia la propria password da `/admin/password` (amministratori e responsabili da `/impostazioni/password`), scrivendo quella attuale. Dalla scheda dell'associazione lo staff può mandare a un amministratore, titolare compreso, un'email con il link per una nuova password. Dopo 5 errori sulla password attuale la pagina si blocca per 15 minuti. Se la password è dimenticata: "Password dimenticata" nella pagina di accesso staff.

### 7.2 Assistenza (ticket)
- **Chi apre il ticket**: amministratori e responsabili di un'associazione, da "Assistenza". I soci no: si rivolgono alla loro associazione.
- **Campi**: oggetto, categoria (Accesso, Soci, Tessera, News/Eventi, Struttura, Altro), priorità (Bassa, Media, Alta), descrizione, allegato facoltativo.
- **Stati**: Aperto → In lavorazione → Chiuso (oppure Rifiutato). Per chiudere o rifiutare lo staff scrive una risposta finale obbligatoria.
- **Conversazione**: messaggi tra chi ha aperto il ticket e lo staff, in ordine di tempo.
- **Vista dello staff**: elenco di tutti i ticket **con il nome dell'associazione**, filtro per stato, priorità e associazione; per primi gli aperti e i più vecchi. Numero dei ticket aperti nel menu.
- **Email**: allo staff quando si apre un ticket; a chi l'ha aperto quando lo staff risponde o cambia lo stato.

Tabelle: `tickets` (con `tenant_id`, `opened_by_user_id`, `user_name` del momento) e `ticket_messages` (con `tenant_id`). Vanno anche in `TenantRepository::TENANT_TABLES`.

---

## 8. Da decidere in questo documento

| # | Domanda | Proposta / esito |
|---|---|---|
| D10 | Livelli: va bene "da 0 a 4"? | **deciso** → R9 |
| D11 | Un responsabile può essere collegato a più unità? | **deciso** → R10, R16 (un solo ambito: una regione o un'unità) |
| D12 | Il responsabile può creare sotto-unità nel suo ramo? | **deciso** → R18 (gestisce tutto nel suo ambito) |
| D20 | Cosa fa il responsabile sui soci del suo ambito? | **deciso** → R18 |
| D13 | Dati di prova e "Entra come…" | **deciso** → R19 |
| D14 | Il socio entra con l'email (unica in tutta la piattaforma, `regole_saas.txt` §5.2). E se un socio non ha l'email o la stessa persona è socia di due associazioni? | Da discutere nel documento 03 (soci) |
| D15 | Nell'area staff, chi è il "gestore"? | **deciso** → R13: il super admin vede solo associazioni e amministratori |
| D16 | Esistono i responsabili? | **deciso** → R16 |
| D17 | Cosa succede se si disattiva un amministratore? | **deciso** → R17 |
| D18 | Il super admin vede il **numero** dei soci (senza nomi)? | **deciso** → R21 (sì) |
| D19 | Chi gestisce gli amministratori aggiunti? | **deciso** → R21 (solo il titolare) |

---

## 9. Prossimi passi

1. ~~Revisione di questo documento~~ fatto (R9–R21)
2. `03_soci_e_approvazione.md`: anagrafica, stati, approvazione, accesso del socio, quote (R5)
3. `04_tessera_news_eventi.md`
4. Poi si parte col codice: base tecnica di `regole_saas.txt` + struttura + procedura guidata

---

## 10. Cosa è stato realizzato (10/12/2026)

Procedura guidata dei 6 passi (§4), con le tabelle di §3.1, §3.1-bis, §3.2 e le impostazioni dei soci di §3.3.

- **Passo 3 come albero** (R30): si parte dall'associazione; "+ Aggiungi <primo livello>" in alto, "+ Aggiungi <livello sotto> in <nome>" dentro ogni elemento, "Modifica" ed "Elimina" su ognuno. Titolo e testi usano i nomi dei livelli (es. "Sedi e gruppi"); la parola "unità" resta solo nei nomi tecnici.
- **Indirizzi**: `/configurazione/associazione`, `/struttura`, `/unita`, `/soci`, `/approvazione`, `/moduli`. Finché la procedura non è conclusa, ogni pagina di gestione riporta l'amministratore a `/configurazione`. Dopo la conclusione le stesse pagine compaiono nel menu **Impostazioni**.
- **Tabelle ISTAT** (migrazione `002_geo.sql`): 20 regioni + Estero, 107 province, 7.896 comuni, dall'elenco ufficiale ISTAT scaricato il 10/12/2026. Gli id sono i codici ISTAT. **Il CAP non è nel file ISTAT**: per ora manca e si aggiungerà da un'altra fonte quando servirà (indirizzi dei soci, doc 03).
- **Unità** (`003_structure.sql`): al posto di città e provincia c'è `municipality_id`, il comune scelto dall'elenco; provincia e regione si ricavano da lì. Il comune si cerca scrivendo le prime lettere.
- **Unità di prova** (solo nelle demo): Roma, Napoli e Milano, con i livelli sotto, segnate `is_sample = 1`.
- **Unità da file CSV**: colonne `nome;codice;dentro a;comune;provincia;tipo;indirizzo;cap;orari;telefono;email;sito web`, modello scaricabile. È obbligatorio solo il nome; i file con le sole prime 5 colonne vanno bene lo stesso. O si caricano tutte, o non se ne carica nessuna, con l'elenco delle righe da correggere.
- **Approvazione**: il campo è `tenants.approval_mode` con i valori `none` | `admins` | `managers` (i 3 casi del passo 5). Prende il posto di `approval_depth` di §3.2.
- **Logo**: viene ridotto a 512 px e salvato come PNG fuori dalla cartella pubblica (`storage/uploads/logos`). Si mostra da `/logo/<slug>/<file>`, anche nella pagina di accesso. Quando si elimina l'associazione, il file si cancella.
- **Tessera**: le anteprime dei 3 modelli (fronte e retro) sono in HTML e CSS, con il logo, il colore e un socio d'esempio. L'immagine generata sul server (doc 04 §1.3) arriverà con il modulo tessera.
- **Livelli**: durante la procedura si possono cambiare liberamente (un livello si toglie solo se non ha unità). **Conclusa la procedura sono bloccati** (R38, colonna `tenants.structure_unlocked`): la pagina "Come è organizzata" li mostra soltanto e invita a chiedere all'assistenza (indirizzo da `SUPPORT_EMAIL` nel `.env`, se impostato). Lo staff può riaprire la modifica dalla scheda dell'associazione in `/admin`; dopo un salvataggio si blocca di nuovo.
- **Ancora da fare**: dati di prova completi (50 soci, news, eventi, responsabili di prova), "Entra come…" e il percorso guidato (§5, §5-bis), che si basano sui soci (doc 03).
