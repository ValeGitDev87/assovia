# ASSOVIA — 04. Tessera, news, eventi, avvisi ai soci

Data: 10/12/2026 · Stato: **approvato** (R23, R24, R27: D29–D32 confermate)
Si basa su R1–R22 (`01_analisi_funzionale.md`), `02_struttura_e_avvio_demo.md`, `03_soci_e_approvazione.md`.

---

## 1. Tessera digitale (R23)

**Scopo:** il socio **mostra la tessera intera, fronte e retro**, dal telefono a chi gliela chiede, oppure la stampa. Come nell'app di AssoAreonatica.

### 1.1 Cosa vede il socio ("La mia tessera")
- La tessera a **tutta larghezza**, in orizzontale, ben leggibile.
- Pulsante **"Gira"**: passa dal fronte al retro e viceversa.
- **"Scarica"**: immagine del fronte e del retro, da tenere nella galleria del telefono e mostrare anche senza internet.
- **"Stampa"**: PDF A4 con fronte e retro affiancati e linea di taglio, da ritagliare e piegare.
- Se il socio **non è in regola**, la tessera mostra l'ultimo anno pagato e una fascia "Rinnovo da fare"; se non è attivo, la tessera non si vede.
- Se manca la foto, un invito a caricarla ("Carica la foto per completare la tessera").

### 1.2 Cosa c'è sulla tessera

| Fronte | Retro |
|---|---|
| Logo e nome dell'associazione | Testo libero dell'associazione (motto, contatti, sito) |
| Foto del socio | **Bollino dell'anno di validità** (come in AssoAreonatica) |
| Cognome e nome | Firma o timbro del presidente (immagine facoltativa) |
| Matricola | QR di verifica (**facoltativo**, vedi 1.4) |
| Unità di appartenenza (es. "Sezione Roma") | |
| Categoria (es. "Socio ordinario") | |
| "Valida per l'anno 2027" | |
| Un campo aggiuntivo a scelta (es. grado) | |

### 1.3 Grafica
- I **3 modelli** (Classica, Moderna, Essenziale) scelti nella procedura iniziale (R11), con il logo e il colore dell'associazione.
- Formato carta di credito (85,6 × 54 mm), proporzioni uguali su schermo e su carta.
- La tessera si genera **sul server come immagine**: è la stessa sullo schermo, in download e in stampa.
- Impostazioni → Tessera: modello, testo del retro, firma del presidente, campo aggiuntivo, QR sì/no. Anteprima con un socio d'esempio.

### 1.4 QR di verifica (facoltativo, spento di default)
- Serve solo se l'associazione vuole che qualcuno controlli le tessere (es. all'ingresso di un evento, un esercente convenzionato).
- Chi lo inquadra con la fotocamera del telefono vede una pagina con logo, nome, foto e "Valida per il 2027" oppure "Non valida". Nessun altro dato.
- Lo accende l'amministratore in Impostazioni → Tessera.

### 1.5 Tessera dal lato gestore
- Dalla scheda del socio: vedi tessera, scarica il PDF da stampare.
- Dall'elenco soci: **"Stampa tessere"** per più soci insieme (un PDF con più tessere per foglio), per chi le consegna su carta.

---

## 2. News

- **Campi**: titolo, testo, immagine facoltativa, link facoltativo, data di pubblicazione.
- **Destinatari**: tutta l'associazione (solo gli amministratori), una regione, un'unità con tutto il suo ramo (R16). Il responsabile sceglie solo dentro il suo ambito.
- **Stato**: bozza o pubblicata. Si può programmare la pubblicazione per una data e un'ora.
- **Socio**: vede un'unica lista con le news che lo riguardano (della sua associazione, della sua regione, della sua unità e di quelle sopra), dalla più recente, con l'etichetta "Associazione" / "Regione Lazio" / "Sezione Roma".
- Alla pubblicazione parte l'avviso ai destinatari (§4).

**Realizzato (15/12/2026, R39)**: tabella `posts` (migrazione `006_news.sql`), menu **News** per amministratori e responsabili, scheda **News** nell'app del socio. Una news resta "programmata" finché non arriva la sua ora, poi esce da sola. Prima di pubblicare si vede quanti soci attivi la riceveranno. L'immagine si rimpicciolisce a 1200 px e si salva fuori dalla cartella pubblica; si mostra solo a chi può leggere la news. Se il modulo News è spento, menu e scheda spariscono. **Ancora da fare**: avviso via email o notifica alla pubblicazione e pallino "non letta".

---

## 3. Eventi

- **Campi**: titolo, descrizione, immagine facoltativa, luogo (indirizzo e comune), data e ora di inizio e fine, link facoltativo.
- **Destinatari**: come le news.
- **Iscrizione** (facoltativa per ogni evento):
  - numero massimo di posti (facoltativo): quando sono finiti, "Posti esauriti";
  - scadenza per iscriversi;
  - il socio si iscrive e si cancella con un tocco fino alla scadenza;
  - solo i soci destinatari dell'evento possono iscriversi (difetto del sistema di riferimento: non lo controllava).
- **Gestore**: elenco degli iscritti con contatti, scaricabile in Excel; numero di iscritti in tempo reale.
- **Socio**: elenco dei prossimi eventi, "I miei eventi" con le iscrizioni, aggiungi al calendario del telefono (file .ics).
- Niente accompagnatori e niente pagamenti nella prima versione (R4).
- Un evento annullato avvisa gli iscritti.

**Realizzato (15/12/2026, R44)**: tabelle `events` ed `event_registrations` (migrazione `007_events.sql`), menu **Eventi** per amministratori e responsabili (schede In programma, Bozze, Passati, Annullati), scheda **Eventi** nell'app del socio (In arrivo, I miei). I posti si contano in una transazione con l'evento bloccato: due iscrizioni nello stesso istante non superano il limite. Destinatari e pubblicazione programmata sono in comune con le news (`Audience`, `Publishing`). **Aggiornato (R45)**: niente più iscrizione facoltativa: ogni evento ha il tasto unico Partecipa/Annulla (migrazione `008_event_participation.sql`), la scheda dell'app "I miei" si chiama Partecipo, chi gestisce ha la pagina **Chi partecipa** (`/eventi/partecipanti`, con Excel) e la scheda del socio elenca i suoi eventi. **Ancora da fare**: avviso alla pubblicazione (email o notifica) e promemoria prima dell'evento (§4).

---

## 4. Avvisi ai soci (R24)

Due canali, entrambi nella prima versione:

**Email**
- Alla pubblicazione di una news o di un evento, ai destinatari con email.
- Il socio può spegnerla dal profilo ("Ricevi le novità via email").

**Notifiche sul telefono dal sito (web push)**
- **App installabile realizzata (R43)**: manifest per associazione (`/a/<slug>/manifest.webmanifest`), icone da `/a/<slug>/icona/<misura>`, service worker `/sw.js` che salva solo la pagina `/offline`. Le notifiche push si appoggeranno a questo.
- Funzionano senza app nativa: su Android con Chrome, su iPhone (iOS 16.4 o successivo) solo se il sito è stato **aggiunto alla schermata Home**.
- **Al primo accesso** il socio vede una breve **spiegazione passo passo**, diversa per Android e iPhone (con immagini):
  1. "Aggiungi ASSOVIA alla schermata Home" (come si fa sul suo telefono);
  2. "Apri dall'icona e tocca Attiva le notifiche".
- La spiegazione si può chiudere e riaprire dal profilo ("Come ricevere le notifiche").
- Se il socio ha le notifiche attive, riceve la notifica; toccandola si apre la news o l'evento.
- Se le notifiche non sono attive, resta l'email.

**Nel sito**: un pallino sulle voci News ed Eventi indica le novità non ancora lette.

---

## 5. Dati (tabelle)

| Tabella | Contenuto |
|---|---|
| `card_settings` | modello, testo del retro, firma, campo aggiuntivo, QR sì/no (una riga per associazione) |
| `posts` | news: destinatario (`target_type` = all / region / unit, `target_region_id`, `target_unit_id`), stato, data di pubblicazione |
| `events` | eventi: destinatario come sopra, date, luogo, iscrizione sì/no, posti, scadenza |
| `event_registrations` | iscrizioni: evento, socio, data; unica per coppia evento–socio |
| `push_subscriptions` | dispositivi del socio abilitati alle notifiche |
| `notifications_queue` | avvisi da inviare (email e push), inviati dal lavoro automatico ogni 5 minuti |
| `content_reads` | cosa il socio ha già letto (per il pallino delle novità) |

---

## 6. Da decidere

| # | Domanda | Proposta |
|---|---|---|
| D29 | Retro della tessera come al §1.2 (testo libero, bollino dell'anno, firma facoltativa, QR facoltativo) | Sì |
| D30 | Il socio non in regola vede la tessera con la fascia "Rinnovo da fare" (invece di non vederla) | Sì |
| D31 | Eventi: posti massimi e scadenza facoltativi, elenco iscritti in Excel, niente accompagnatori | **deciso** → R44 |
| D32 | News ed eventi programmabili per data e ora | Sì |
