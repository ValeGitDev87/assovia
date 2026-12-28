# ASSOVIA — 01. Analisi funzionale di partenza

Data: 10/12/2026
Fonti: `docs/regole_saas.txt`, `docs/Presentazione commerciale ASSOVIA.pptx`, logo, progetto di riferimento `../AssoAreonatica` (gestionale `asso`, API `api_asso_app`, app Expo `assoaeronauticaapp`).
Da AssoAreonatica si prendono **solo le funzionalità**: niente codice, pattern o struttura.

---

## 1. Cosa promette la presentazione commerciale

1. Anagrafica soci, sezioni, nuclei e ruoli
2. Workflow di approvazione prima del tesseramento
3. Tesseramento, pagamento quote, scadenzario
4. App mobile con tessera virtuale
5. Calendario attività con modulo di partecipazione e pagamento
6. Convenzioni e sconti per i soci
7. News e redattori
8. Rivista web e abbonamenti
9. Modello SaaS in abbonamento (catalogo UNIBU)

## 2. Cosa fa oggi AssoAreonatica (solo funzioni)

### Gestionale web (backoffice)
- **Accesso**: login con blocco dopo 5 tentativi, password dimenticata, reimpostazione password, menu costruito sui permessi del profilo.
- **Profili**: Amministratore, Supervisore nazionale, Sezione (un profilo per sezione). Permessi = quali voci di menu vede.
- **Tabelle di riferimento**: gradi, titoli, qualifiche, ruoli, specialità, categorie.
- **Struttura**: Nazionale → Regione (solo geografica) → Sezione → Nucleo → Socio. Nucleo fittizio "Assente" per i soci diretti della sezione.
- **Anagrafica soci**: dati anagrafici, militari, struttura, residenza, rivista, anno di iscrizione e di pagamento, note, motivo di disattivazione, tracciamento dei campi modificati.
- **Stati del socio**: P in attesa → A attivo; M modificato dalla sezione (da verificare); R respinto; D disattivato; C cessato.
- **Workflow**: la sezione inserisce o modifica → il nazionale approva (P→A assegna la matricola) o respinge.
- **Altre anagrafiche**: enti, soci omaggio.
- **Riorganizzazione**: nucleo che diventa sezione, sezione che diventa nucleo, spostamento di un nucleo in un'altra sezione.
- **Report**: pagamenti per regione/sezione/nucleo, confronto anno su anno, indirizzario per la spedizione della rivista (CSV).
- **News ed eventi**: nazionali o di sezione, pubblicazione, RSVP con scadenza, elenco delle conferme.
- **Notifiche push** automatiche alla pubblicazione (nazionali a tutti, di sezione solo alla sezione).
- **Tessera**: PDF A4 fronte/retro da stampare.
- **Export**: Excel, PDF e CSV da ogni elenco.

### App del socio
- Login con matricola, password dimenticata, "Diventa socio" (richiesta di iscrizione).
- Profilo: visualizza i dati, modifica i contatti, cambia la password, carica la foto tessera.
- Tessera digitale: fronte e retro generati con foto, anno di validità e sezione; condivisione e stampa.
- News ed eventi nazionali e di sezione; partecipazione e annullamento; "le mie partecipazioni".
- Notifiche push che aprono la sezione giusta dell'app.
- "Profilo limitato" per chi non ha ancora sezione o nucleo.

### Cosa manca nel riferimento rispetto alla presentazione
- Pagamenti delle quote (oggi c'è solo l'anno di pagamento), scadenzario, solleciti
- Pagamento degli eventi
- Convenzioni
- Rivista web e abbonamenti
- QR code sulla tessera, verifica della tessera
- Ruoli redazionali per le news

### Difetti del riferimento da non ripetere
- Cambio password possibile con la sola matricola; recupero password verso un'email qualsiasi
- Permessi controllati solo nel menu e non sulla pagina
- Credenziali scritte nel codice; password in chiaro
- "Diventa socio" e "profilo limitato" che non funzionano

---

## 3. Requisito chiave: gerarchia scelta dal cliente

Ogni associazione decide all'inizio della demo come è fatta la propria struttura. Non è detto che usi sezioni, regioni e nuclei.

**Proposta (da confermare):**
- Il cliente sceglie **da 1 a 4 livelli** e il **nome** di ognuno (es. "Nazionale / Regione / Sezione / Nucleo", oppure "Sede / Circolo", oppure nessun livello).
- Le unità formano un **albero unico** per cliente: ogni unità ha un livello e un'unità madre.
- Un utente del gestionale è collegato a **un'unità** e vede quella e tutto ciò che sta sotto.
- News, eventi e notifiche hanno come destinatario **un'unità** (e quindi tutto il suo ramo).
- Il socio appartiene a un'unità di qualunque livello: non servono più unità fittizie come "Nucleo Assente".

## 4. Configurazione all'avvio della demo (proposta)

Procedura guidata in pochi passi:
1. Nome, logo e colore dell'associazione
2. Livelli della struttura e i loro nomi
3. Prime unità (anche importate da CSV)
4. Categorie di socio e campi facoltativi dell'anagrafica (es. grado, specialità: sì/no)
5. Workflow di approvazione: sì/no, e a quale livello si approva
6. Moduli attivi (quote, eventi, news, convenzioni, rivista)

Poi parte la demo con dati di prova coerenti con le scelte fatte.

---

## 5. Decisioni aperte

| # | Domanda | Stato |
|---|---|---|
| D1 | "Web app stile app": un'unica web app installabile sul telefono (PWA) per i soci, al posto dell'app nativa? | **deciso** → R1 |
| D2 | La stessa web app serve anche il backoffice (amministratori e responsabili), con un'interfaccia diversa? | **deciso** → R6 |
| D3 | Gerarchia configurabile come al punto 3: va bene? Livelli massimi? | **deciso** → R2 |
| D4 | La struttura si può cambiare dopo la demo (aggiungere o togliere livelli)? | **deciso** → R8 |
| D5 | Moduli della prima versione (MVP) | **deciso** → R3 |
| D6 | Pagamenti: online (quale circuito) o solo registrazione dei pagamenti? | **deciso** → R4 |
| D9 | Quote dei soci: nell'MVP si registra solo "anno pagato / in regola" a mano? | **deciso** → R5 |
| D7 | Stack: si segue `regole_saas.txt` (PHP 8.2 + Flight, MariaDB, pagine dal server, JS semplice)? | **deciso** → R7 |
| D8 | La demo: dati di prova generati in automatico o cliente demo vuoto? | proposta in `02_struttura_e_avvio_demo.md` |

## 6. Registro delle decisioni

| # | Data | Decisione |
|---|---|---|
| R1 | 10/12/2026 | **Solo web app (sito)**, usabile bene da telefono, inclusa nel canone. **Nessuna app nativa** per ora: si farà solo se un cliente specifico la richiede, come lavoro a parte. |
| R2 | 10/12/2026 | **Gerarchia scelta dal cliente** come al punto 3: da 1 a 4 livelli con nome libero, unità ad albero, il responsabile vede la sua unità e tutto ciò che sta sotto, contenuti e notifiche indirizzati a un'unità. Si sceglie nella procedura guidata all'avvio della demo. |
| R3 | 10/12/2026 | **Moduli della prima versione**: struttura, soci con approvazione, tessera digitale, news ed eventi (+ assistenza e area staff, vedi R12). Convenzioni e rivista dopo. |
| R4 | 10/12/2026 | **ASSOVIA non gestisce pagamenti.** Abbonamenti dei clienti (a quali moduli e per quanto tempo) gestiti da un'**unica piattaforma esterna**, da collegare nella fase conclusiva. |
| R5 | 10/12/2026 | **Quote**: nessun pagamento; il responsabile segna a mano l'anno pagato. Il socio risulta "in regola" o "non in regola"; la tessera mostra l'anno di validità. |
| R6 | 10/12/2026 | **Un solo sito** per soci e responsabili: stesso indirizzo, ognuno vede le pagine del proprio ruolo. |
| R7 | 10/12/2026 | **Tecnologie**: si segue `regole_saas.txt` così com'è (PHP 8.2 + Flight, MariaDB, pagine dal server, JS semplice, modello ELEVIS). |
| R8 | 10/12/2026 | **Struttura dopo la demo**: si possono aggiungere, spostare e rinominare unità e rinominare i livelli; il **numero di livelli non si cambia** se ci sono già soci. |
| R9 | 10/12/2026 | **Livelli da 0 a 4** (0 = associazione senza suddivisioni). |
| R10 | 10/12/2026 | **Responsabile** collegato a una sola unità: vede **solo i soci e le unità del suo ramo**. La parte "app" del sito è **solo per i soci**; ognuno vede **solo la propria associazione**. |
| R11 | 10/12/2026 | **Grafica della tessera**: all'attivazione (demo **e** produzione) l'associazione carica il logo e sceglie tra **3 modelli di tessera**, mostrati già con il suo logo. |
| R12 | 10/12/2026 | **Area staff**: ticket di assistenza aperti con l'associazione di provenienza; gestione dei clienti e dei loro gestori (non dei soci), con disattiva / riattiva / elimina. **Associazione disattivata = nessuno entra, soci compresi.** |
| R13 | 10/12/2026 | **Super admin (noi)**: vede solo le associazioni e i loro **amministratori**, mai i soci (né unità, news, eventi). |
| R14 | 10/12/2026 | **Amministratori dell'associazione**: il **titolare** è chi sottoscrive l'abbonamento (sulla piattaforma esterna). Può aggiungere **fino a 2** altri amministratori con gli stessi poteri e disattivarli. Ogni associazione ha da 1 a 3 amministratori; ogni unità e ogni socio appartiene a una sola associazione. |
| R15 | 10/12/2026 | **Regioni, province e comuni**: tabelle di base fornite da noi, uguali per tutti e non modificabili dai clienti. La regione **non** è un livello della struttura ma un dato geografico (dal comune). |
| R16 | 10/12/2026 | **Responsabili**: li crea l'amministratore, che decide il tipo: **regionale** (una regione) o **di unità** (sezione, nucleo, ...), uno o entrambi i tipi. Il responsabile vede i soci del suo ambito e pubblica news ed eventi solo per loro. Esempio: "Pizzaioli Italiani", sedi in 5 regioni senza nuclei, 5 responsabili regionali. |
| R17 | 10/12/2026 | **Disattivare il titolare disattiva tutta l'associazione** (amministratori, responsabili, soci). Disattivare un altro amministratore o un responsabile blocca solo lui: **i soci continuano ad accedere**. |
| R18 | 10/12/2026 | **Il responsabile gestisce tutto nel suo ambito**: soci (anche anno pagato e approvazione se prevista), unità, news ed eventi. Non tocca impostazioni, tessera, amministratori, altri responsabili. |
| R19 | 10/12/2026 | **Dati di prova**: un unico insieme **uguale per tutte le demo**, **massimo 50 soci**. Quando l'associazione **passa da demo a reale, i dati di prova spariscono da soli**. Pulsante "Entra come…" (responsabile, socio) solo nelle demo. |
| R20 | 10/12/2026 | **Percorso guidato nella demo**: elenco semplice e numerato dei passaggi da provare, ognuno spiegato, con "Prova ora" e spunta quando è fatto. Ogni passo della procedura iniziale ha la sua spiegazione. |
| R21 | 10/12/2026 | Il super admin vede **solo il numero** dei soci di un'associazione. **Solo il titolare** aggiunge e disattiva gli altri 2 amministratori. |
| R22 | 10/12/2026 | **Documento 03 approvato per intero** (D21–D28): stati In attesa / Attivo / Respinto / Sospeso / Cessato con "in regola" calcolato; "Diventa socio" pubblico e spegnibile; indirizzo di accesso per associazione, login con email o matricola, email unica per associazione; invito via email o password provvisoria consegnata a mano; anno solare; import da file nella prima versione; obbligatori solo cognome, nome, unità, categoria, privacy; il socio modifica da solo contatti e foto. |
| R23 | 10/12/2026 | **Tessera come in AssoAreonatica**: lo scopo è mostrare la tessera **intera, fronte e retro**, dal telefono o stampata. Il QR di verifica è secondario: **facoltativo**, spento di default. |
| R24 | 10/12/2026 | **Avvisi ai soci**: email + notifiche dal sito (web push). **Al primo accesso** il socio vede una spiegazione passo passo su come ricevere le notifiche (aggiungi alla schermata Home, attiva le notifiche). |
| R25 | 10/12/2026 | **Versioni aggiornate**: si parte dalle ultime versioni stabili (PHP, librerie), allineate al server; niente versioni vecchie. |
| R26 | 10/12/2026 | **Git e server**: repository GitHub creato da te; accesso al server via SSH con chiave dedicata `~/.ssh/assovia_deploy_ed25519` (nome breve `assovia`, come per ELEVIS). |
| R27 | 10/12/2026 | **Documento 04 approvato** (D29–D32): retro con testo libero, bollino dell'anno, firma e QR facoltativi; socio non in regola vede la tessera con la fascia "Rinnovo da fare"; eventi con posti e scadenza facoltativi, elenco iscritti in Excel, niente accompagnatori; news ed eventi programmabili. |
| R28 | 10/12/2026 | **Base tecnica ripresa da ELEVIS** (`../elevis`): accesso, sicurezza, database, menu, stile, adattati ad ASSOVIA. Da AssoAreonatica solo le funzionalità. |
| R29 | 10/12/2026 | **Si lavora solo via git**: repository `github.com/ValeGitDev87/assovia` (ramo `main`). Dal PC `git push`; il server fa `git pull` con una sua **deploy key** di sola lettura. Niente file caricati a mano sul server. |
| R30 | 10/12/2026 | **Struttura più intuitiva** (prova del titolare): niente parola "unità" e niente tendina "Dove si trova". Il passo 3 prende i nomi scelti (es. "Sedi e gruppi"); la struttura si costruisce come un albero che parte dall'associazione, con "+ Aggiungi sede" in alto e "+ Aggiungi gruppo in Roma" dentro ogni sede. Ogni elemento si può modificare o eliminare. Se cambiano i nomi dei livelli, quello che è già inserito si adegua da solo. |
| R31 | 10/12/2026 | **Soci e app in rilasci.** Rilascio 1 = flusso completo: chi gestisce inserisce il socio, lo approva (matricola), il socio riceve l'invito o la password provvisoria, entra nell'app e vede la tessera. Dopo: import da file, richiesta online "Diventa socio", news ed eventi, installazione sul telefono. |
| R32 | 10/12/2026 | **Due modi per scegliere la sede del nuovo socio**: nel modulo (tendina con ricerca per nome) e con "+ Aggiungi socio" da ogni sede dell'albero, che arriva con la sede già scelta. Nell'albero ogni sede mostra anche quanti soci ha. |
| R33 | 10/12/2026 | **Modulo del socio su una sola pagina**, diviso in blocchi (Dati personali, Contatti, Residenza, Iscrizione, Altri dati, Note e privacy). Obbligatori solo cognome, nome, categoria e consenso privacy (più i campi aggiuntivi segnati obbligatori). |
| R34 | 10/12/2026 | **Foto tessera ritagliata da sola**: formato 3:4 (600×800), centrata poco sopra la metà, girata nel verso giusto. La carica chi gestisce o il socio dall'app. |
| R35 | 14/12/2026 | **Più dati per ogni sede, gruppo, ecc., tutti facoltativi**: si sceglie se è una **sede fisica** o **virtuale**. Solo se è fisica compaiono indirizzo, CAP e orari; per tutte ci sono comune, telefono, email, sito web o pagina social e codice. Vale per ogni livello della struttura e anche per il caricamento da file. |
| R36 | 14/12/2026 | **Anche i soci vedono i dati della loro sede**: nel Profilo dell'app, riquadro "Dove sei iscritto", con indirizzo, orari e recapiti. Se il socio è in un gruppo vede anche la sede che lo contiene, se ha dei dati. Le altre sedi non si vedono. |
| R37 | 14/12/2026 | **Esempi di categorie in base alla struttura**: al passo "I soci" si vedono categorie adatte (sezioni e nuclei → Effettivo, Aggregato...; sedi e gruppi → Ordinario, Volontario...; squadre → Atleta, Tecnico...), ognuna con una spiegazione breve, da aggiungere o togliere con un tocco. Sotto, tre soci inventati mostrano il risultato con le sedi e i gruppi veri. Sono solo proposte: fa fede lo statuto. |
| R38 | 15/12/2026 | **Struttura bloccata dopo la configurazione** (sostituisce in parte R8): conclusa la procedura, i livelli (quanti sono e come si chiamano) non si cambiano più dall'associazione, né in demo né nella versione vera. Sedi e gruppi si possono sempre aggiungere, modificare ed eliminare (se vuoti). Per cambiare i livelli si chiede all'assistenza: lo staff riapre la modifica dalla scheda dell'associazione, e dopo un salvataggio si blocca di nuovo da sola. |
| R39 | 15/12/2026 | **News** (doc 04 §2): titolo, testo, link e immagine facoltativi; destinatari tutta l'associazione (solo amministratori), una sede o un gruppo con tutto quello che contiene, oppure una regione; subito, programmata o bozza. Il responsabile scrive solo dentro il suo ambito. Il socio vede le news che lo riguardano nella scheda News dell'app. Gli avvisi via email o notifica arriveranno con i promemoria (doc 04 §4). |
| R40 | 15/12/2026 | **Cambio password dello staff**: nell'area dello staff c'è "La mia password"; serve la password attuale, la nuova ha almeno 10 caratteri, e dopo 5 errori la pagina si blocca per 15 minuti. |
| R41 | 15/12/2026 | **Password per tutti**: "La mia password" (nel menu, sotto "Il mio accesso") anche per amministratori e responsabili, con le stesse regole di R40; i soci la cambiano dal Profilo. **Nuova password**: il titolare la può chiedere per gli altri amministratori, lo staff per tutti gli amministratori, titolare compreso. Parte solo un'email con il link: chi la chiede non vede né il link né la password, e la vecchia resta valida finché non viene cambiata. |
| R42 | 15/12/2026 | Nelle Impostazioni la voce "Soci" (categorie e matricola) si chiama **"Categorie e matricola"**, per non confonderla con l'elenco dei soci. |
| R43 | 15/12/2026 | **App installabile sul telefono** (R1): ogni associazione ha la sua app con nome, colore e icona propri; l'icona si fa dal logo, o dal marchio ASSOVIA se il logo manca. Nell'app del socio il riquadro "Metti l'app sul telefono" mostra il pulsante "Installa" su Android e i passaggi su iPhone; sulla tessera si può chiudere con "Non ora" (torna dopo 30 giorni), nel Profilo resta sempre. Senza rete compare "Nessuna connessione": sul telefono non si salvano mai pagine con dati dei soci. |
| R44 | 15/12/2026 | **Eventi** (doc 04 §3): titolo, descrizione, link e immagine facoltativi, inizio (fine facoltativa), posto, indirizzo e comune facoltativi; destinatari e pubblicazione come le news. **Iscrizione** facoltativa per ogni evento, con posti e scadenza facoltativi (senza scadenza: fino all'inizio). Fino alla scadenza il socio si iscrive o si cancella con un tocco; finiti i posti compare "Posti esauriti". Chi organizza vede gli iscritti e li scarica in Excel (.xlsx). Un evento con iscritti non si ritira né si elimina: si **annulla** con un motivo, resta nell'app come "Annullato" e gli iscritti ricevono un'email. Il socio può aggiungere l'evento al calendario del telefono (.ics) e aprire il posto nella mappa. Senza fine scritta, l'evento conta come finito 4 ore dopo l'inizio. |
| R45 | 15/12/2026 | **Partecipazione agli eventi con un tasto solo** (sostituisce l'iscrizione facoltativa di R44): ogni evento ha nell'app il tasto **Partecipa**; toccato, il socio vede "✓ Partecipi" e al posto del tasto compare **Annulla** (e viceversa), sia nell'elenco sia nella pagina dell'evento. Posti e scadenza restano facoltativi: finiti i posti compare "Posti esauriti", dopo la scadenza non si risponde e non si annulla più (si scrive a chi organizza). Nell'app la scheda "I miei" diventa **Partecipo**. Per chi gestisce: pagina **Chi partecipa** (dal menu Eventi) con tutte le partecipazioni, raggruppate per evento, prossimi eventi o passati, filtro per evento e ricerca per socio, scaricabile in Excel; ognuno vede solo gli eventi del proprio ambito. La scheda del socio mostra gli eventi a cui partecipa. |
| R46 | 15/12/2026 | **Menu e pannello più semplici** per chi gestisce. Menu: **Pannello**, **Soci** (una voce sola: le richieste da approvare sono una scheda della pagina Soci e il loro numero compare come pallino rosso sulla voce), gruppo **Comunicazione** (News, Eventi: solo i moduli accesi), gruppo **Impostazioni** (Associazione e tessera, Come è organizzata, Approvazione, Moduli, Amministratori). **Come è organizzata** riunisce in una pagina con schede in alto le sedi/gruppi, le categorie e matricola e i livelli. **Amministratori** ha le schede "Chi amministra" e "La mia password". "La mia password" è anche un tasto con la chiave in alto, accanto a Esci, per tutti (responsabili e staff compresi). Le voci del menu hanno un'icona. Il **Pannello** non è più un segnaposto: scorciatoie (Aggiungi socio, Scrivi una news, Nuovo evento), numeri (soci attivi, da approvare, non in regola, eventi in programma, news pubblicate), "Da fare" (richieste da approvare, quote non pagate, bozze) e prossimi eventi con quanti partecipano; ognuno vede solo il proprio ambito. La procedura guidata iniziale resta a passi come prima. |
| R47 | 16/12/2026 | **Email del socio obbligatoria e controlli sui campi** (cambia D27). L'email del socio è obbligatoria (nuovo socio, modifica e profilo nell'app): è dove arriva il link per entrare nell'app e scegliere la password; deve avere la @ e il punto nel dominio. Il **codice fiscale** si può scrivere con spazi, punti o minuscole (si salva pulito) e viene controllato davvero: 16 caratteri, forma giusta e lettera di controllo finale; due soci della stessa associazione non possono avere lo stesso codice. Messaggi precisi (es. "ha 15 caratteri: ne servono 16"). Cellulare con un solo + iniziale e almeno 6 cifre. Tutto quello che arriva dai moduli viene pulito all'ingresso: niente caratteri invisibili, testo sempre UTF-8 valido, e un campo mandato in forma strana dà il messaggio del campo invece di un errore della pagina. Se l'email del nuovo socio è già usata da un amministratore o responsabile, il messaggio dice che l'invito non è partito. Collaudo automatico di tutti i moduli (circa 2.500 invii con valori lunghi, strani o sbagliati): nessun errore. |
| R48 | 28/12/2026 | **Versione e Powered by** solo nella pagina iniziale di assovia.it, in basso: "ASSOVIA v1.0.0 · Powered by Stonewall Capital". La versione sta nel file `VERSION` (si parte da **1.0.0**) e si cambia a mano a ogni rilascio. Le pagine delle associazioni, la gestione e l'app del socio non la mostrano. |
| R49 | 28/12/2026 | **Prove automatiche nel progetto**: le prove (accesso, staff, configurazione, soci, news, eventi e collaudo dei campi) stanno nella cartella `tests/` e si salvano su GitHub con il resto del codice, così non si perdono più. Si lanciano in locale con `bash tests/run.sh`; leggono le credenziali del database da `.env` e non contengono segreti. Vanno rilanciate prima di ogni rilascio. |
