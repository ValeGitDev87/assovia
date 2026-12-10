# ASSOVIA — 05. Ambiente di sviluppo e server

Data: 10/12/2026 · Decisioni R25 (versioni aggiornate) e R26 (git e server).
**In questo file non si scrivono password**: stanno solo nei file indicati, fuori da git.

---

## 1. Server di produzione

| Voce | Valore |
|---|---|
| Dominio | **assovia.it** |
| Pannello | Plesk, `web.saturno.vhosting-it.com:8443` |
| IP | 37.156.244.12 |
| Utente di sistema | `assovia` (home `/data/vhosts/assovia.it`, cartella pubblica `httpdocs`) |
| Accesso SSH | solo con chiave (la password non è accettata). Dal PC: **`ssh assovia`** |
| Chiave | `~/.ssh/assovia_deploy_ed25519` (privata, solo sul PC), autorizzata in `~/.ssh/authorized_keys` sul server. Impronta `SHA256:4Vsq2qUrqzgSKALAzElyAWlyDdUtLSK3YyMV36iOFv4` |
| PHP | **8.5.13** in `/opt/plesk/php/8.5/bin/php`. Attenzione: il comando `php` da SSH è il vecchio **7.2**: usare sempre il percorso completo. Estensioni: curl, exif, fileinfo, gd, imagick, intl, json, mbstring, openssl, pdo_mysql, sodium, zip |
| Database | **MariaDB 10.11.19** |
| Git | 2.43.7 |
| Composer | non installato: da mettere in `~/bin/composer.phar` al primo rilascio |

**Da fare in Plesk al primo rilascio:** versione PHP del dominio → 8.5; database e utente MySQL dedicati; cron ogni 5 minuti (`regole_saas.txt` §11–12).

---

## 2. PC di sviluppo (Windows)

Installati **accanto** a quelli già presenti, senza toccare gli altri progetti.

| Voce | Dove | Note |
|---|---|---|
| PHP 8.5.13 | `C:\php85` | stesse estensioni del server. Comando: `C:\php85\php.exe` (o `php85.bat`) |
| Composer 2.11.4 | `C:\php85\composer.phar` | comando: `C:\php85\composer85.bat` |
| MariaDB 10.11.19 | `C:\mariadb1011` | porta **3307**, solo 127.0.0.1, utf8mb4, fuso UTC. Avvio: `C:\mariadb1011\avvia-assovia-db.bat` |
| Database locale | `assovia`, utente `assovia` | password in `C:\mariadb1011\ASSOVIA_DB_PASSWORD.txt`; root in `C:\mariadb1011\ROOT_PASSWORD.txt` |

Restano sul PC, non usati da ASSOVIA: PHP 8.2 in `C:\php`, Composer 2.7.7 globale, MySQL 9.7 (servizio `MySQL97`).

**Prova in locale:** `C:\php85\php.exe -S 127.0.0.1:8765 index.php` dalla cartella dell'app, con il `.env` locale.

---

## 3. Codice

**Si lavora solo via git (R29).** Niente file caricati a mano sul server.

| Voce | Valore |
|---|---|
| Repository | `https://github.com/ValeGitDev87/assovia` (privato), ramo `main` |
| Sul PC | la cartella `ASSOVIA/` è la radice del repository: codice dell'app + `docs/` |
| Sul server | `~/assovia-app` (fuori da `httpdocs`, non raggiungibile dal web) |
| Server → GitHub | **deploy key** di sola lettura `~/.ssh/github_assovia_deploy` sul server, nome breve `github-assovia` in `~/.ssh/config` del server. Impronta `SHA256:rxKIKGaQrog9HdynyrIw/xG+08u+EHBfR6R2Gah68Js` |

**Flusso:**
1. PC: `git push origin main`
2. Server: `ssh assovia 'bash ~/assovia-app/bin/deploy.sh'` → `git pull --ff-only`, copia di `assets` in `httpdocs`, migrazioni (`regole_saas.txt` §12)

Fine riga: `.gitattributes` forza LF (il codice gira su Linux).

**Librerie (`vendor/`) dentro git**, come ELEVIS: il server non ha bisogno di Composer. Si aggiornano sul PC con `C:\php85\composer85.bat update` e si fa commit.

---

## 4. Pubblicazione sul server

**Struttura:**
- `~/assovia-app` = il repository (codice, `.env`, `storage/`), non raggiungibile dal web.
- `~/httpdocs` = solo `index.php` e `.htaccess` (copiati da `public/`) e la copia di `assets/`. Li scrive `bin/deploy.sh`.

**Primo rilascio — da fare una volta:**
1. Plesk → assovia.it → **Impostazioni PHP** → versione **8.5**.
2. Plesk → **Database** → nuovo database e utente dedicati.
3. Sul server, in `~/assovia-app/.env` (già creato, permessi 600, produzione, HTTPS): compilare `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
4. `ssh assovia 'bash ~/assovia-app/bin/deploy.sh'`
5. Super admin: `ssh assovia 'cd ~/assovia-app && /opt/plesk/php/8.5/bin/php bin/create-admin.php --email=...'`
6. Più avanti: casella SMTP (`MAIL_DRIVER=smtp` e dati `SMTP_*`), cron ogni 5 minuti.

**Prova in locale:**
1. `C:\mariadb1011\avvia-assovia-db.bat`
2. dalla cartella `ASSOVIA`: `C:\php85\php.exe -S 127.0.0.1:8765 index.php`
3. le email finiscono in `storage/logs/mail-AAAA-MM-GG.log`
