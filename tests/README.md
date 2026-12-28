# Prove automatiche

Le prove usano l'app in locale, come farebbe una persona con il browser: entrano, compilano i moduli e
controllano le risposte e il database. Non vanno mai lanciate contro il server vero.

## Cosa serve

- MariaDB locale con il database indicato in `.env`. Le credenziali si leggono da lì, non sono scritte nelle prove.
- Il server PHP locale, avviato dalla cartella del progetto: `php -S 127.0.0.1:8765 index.php`
- I dati di prova di base: l'utente dello staff `staff@assovia.test` e l'associazione `pizzaioli-italiani`
  con il socio `mario.rossi@pizzaioli.test`.

## Come si lanciano

    bash tests/run.sh                 # tutte
    bash tests/run.sh news events     # solo alcune

| Prova     | Cosa controlla |
|-----------|----------------|
| `base`    | accesso, password, inviti, sicurezza di base |
| `staffpw` | password dello staff e degli amministratori |
| `setup`   | procedura guidata di configurazione |
| `members` | soci: inserimento, approvazione, foto, app, responsabili |
| `news`    | news: destinatari, immagini, pubblicazione |
| `events`  | eventi: Partecipa/Annulla, posti, scadenza, Excel |
| `fuzz`    | collaudo dei campi: rimanda ogni modulo con valori difficili e cerca errori |

Prima di ogni prova `reset.php` cancella le associazioni di prova lasciate dalle precedenti.
Pagine e immagini prodotte finiscono in `tests/out/`, che non va in git.

PHP e il client MariaDB si cercano da soli; si possono indicare con `ASSOVIA_TEST_PHP` e `ASSOVIA_TEST_MARIADB`.
