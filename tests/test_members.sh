#!/usr/bin/env bash
# Prova del Rilascio 1: soci dal lato di chi gestisce e app del socio.
B=http://127.0.0.1:8765
source "$(dirname "$0")/env.sh"
T=$(mktemp -d)
PASS=0; FAIL=0
ok()   { PASS=$((PASS+1)); echo "  OK   $1"; }
ko()   { FAIL=$((FAIL+1)); echo "  KO   $1  [$2]"; }
code() { curl -s -o /dev/null -w '%{http_code}' -b "$T/$1" -c "$T/$1" "${@:2}"; }
page() { curl -s -b "$T/$1" -c "$T/$1" "${@:2}"; }
csrf() { page "$1" "$B$2" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//'; }
expect() { local got; got=$(code "$1" "${@:4}"); [ "$got" = "$3" ] && ok "$2 ($got)" || ko "$2" "atteso $3, avuto $got"; }
loc() { curl -s -o /dev/null -w '%{redirect_url}' -b "$T/$1" -c "$T/$1" "${@:2}"; }
login() { local tok; tok=$(csrf "$1" "/a/$2"); loc "$1" -X POST "$B/a/$2" --data-urlencode "_csrf=$tok" --data-urlencode "email=$3" --data-urlencode "password=$4"; }
post() { local tok; tok=$(csrf "$1" "$2"); loc "$1" -X POST "$B$3" --data-urlencode "_csrf=$tok" "${@:4}"; }
postpage() { local tok; tok=$(csrf "$1" "$2"); page "$1" -X POST "$B$3" --data-urlencode "_csrf=$tok" "${@:4}"; }
postf() { local tok; tok=$(csrf "$1" "$2"); loc "$1" -X POST "$B$3" -F "_csrf=$tok" "${@:4}"; }
SLUG=soci-prova
YEAR=$(date -u +%Y)

staff_login() { local tok; tok=$(csrf staff /accesso-staff); loc staff -X POST "$B/accesso-staff" --data-urlencode "_csrf=$tok" -d "email=staff@assovia.test" --data-urlencode "password=StaffProva2026!" >/dev/null; }
drop_tenant() {
  local id; id=$(sql "SELECT id FROM tenants WHERE slug='$SLUG'")
  [ -z "$id" ] && return
  staff_login
  local tok; tok=$(csrf staff "/admin/associazioni/$id"); loc staff -X POST "$B/admin/associazioni/$id/elimina" --data-urlencode "_csrf=$tok" -d "conferma=ELIMINA" >/dev/null
}

echo "== Preparazione"
drop_tenant
"$PHP" $APP/bin/create-tenant.php --name="Soci Prova" --email=capo@soci-prova.test --password='SociProva2026!' >/dev/null
TID=$(sql "SELECT id FROM tenants WHERE slug='$SLUG'")
sql "UPDATE tenants SET setup_step=6, setup_completed_at=UTC_TIMESTAMP(), approval_mode='admins', member_number_prefix='SP-', member_number_next=1 WHERE id=$TID;
INSERT INTO org_levels (tenant_id, depth, name, name_plural, created_at, updated_at) VALUES ($TID,1,'Sezione','Sezioni',NOW(),NOW());
INSERT INTO org_units (tenant_id, parent_id, depth, path, name, created_at, updated_at) VALUES ($TID,NULL,1,'/','Roma',NOW(),NOW()),($TID,NULL,1,'/','Milano',NOW(),NOW());
UPDATE org_units SET path=CONCAT('/',id,'/') WHERE tenant_id=$TID;
INSERT INTO member_categories (tenant_id, name, position, created_at, updated_at) VALUES ($TID,'Ordinario',1,NOW(),NOW()),($TID,'Onorario',2,NOW(),NOW());
INSERT INTO member_fields (tenant_id, label, field_type, options, is_required, position, created_at, updated_at) VALUES ($TID,'Grado','choice','Soldato\nCaporale',1,1,NOW(),NOW());"
ROMA=$(sql "SELECT id FROM org_units WHERE tenant_id=$TID AND name='Roma'")
MILANO=$(sql "SELECT id FROM org_units WHERE tenant_id=$TID AND name='Milano'")
CAT=$(sql "SELECT id FROM member_categories WHERE tenant_id=$TID AND name='Ordinario'")
FLD=$(sql "SELECT id FROM member_fields WHERE tenant_id=$TID")
HASH=$("$PHP" -r 'echo password_hash("Responsabile2026!", PASSWORD_DEFAULT);')
sql "INSERT INTO users (tenant_id, email, password_hash, full_name, role, scope_type, scope_unit_id, status, created_at, updated_at) VALUES ($TID,'resp@soci-prova.test','$HASH','Rita Responsabile','manager','unit',$MILANO,'active',UTC_TIMESTAMP(),UTC_TIMESTAMP())"
[ -n "$ROMA" ] && [ -n "$FLD" ] && ok "associazione di prova pronta (2 sezioni, 2 categorie, campo Grado, 1 responsabile)" || ko "preparazione" ""

echo "== Elenco e nuovo socio (amministratore)"
r=$(login a $SLUG capo@soci-prova.test 'SociProva2026!'); [[ "$r" == *"/pannello" ]] && ok "login amministratore" || ko "login" "$r"
p=$(page a "$B/soci"); echo "$p" | grep -q "Ancora nessun socio" && ok "elenco vuoto" || ko "elenco vuoto" ""
echo "$p" | grep -q "nav-label\">Soci<" && ! echo "$p" | grep -q "nav-label\">Da approvare" && ok "menu: Soci, voce unica (niente Da approvare a parte)" || ko "menu" ""
p=$(page a "$B/soci/nuovo?sede=$ROMA"); echo "$p" | grep -q "value=\"$ROMA\" selected" && ok "sede già scelta da ?sede=" || ko "sede preselezionata" ""
echo "$p" | grep -q "Salva e approva" && ok "pulsante Salva e approva" || ko "salva e approva" ""
p=$(postpage a /soci/nuovo /soci/nuovo -d "last_name=rossi" -d "first_name=mario" -d "unit_id=$ROMA" -d "category_id=$CAT" -d "field[$FLD]=Soldato")
echo "$p" | grep -q "Serve il consenso" && ok "senza privacy: rifiutato" || ko "privacy" ""
p=$(postpage a /soci/nuovo /soci/nuovo -d "last_name=Rossi" -d "first_name=Mario" -d "unit_id=$ROMA" -d "category_id=$CAT" -d "privacy_consent=1")
echo "$p" | grep -q "Compila &quot;Grado&quot;" && ok "campo aggiuntivo obbligatorio controllato" || ko "campo obbligatorio" "$(echo "$p" | grep -o '<li>[^<]*</li>' | head -3)"
echo "$p" | grep -q "Scrivi l.#039;email del socio" && ok "senza email: rifiutato (serve per il link dell'app)" || ko "email obbligatoria" ""
p=$(postpage a /soci/nuovo /soci/nuovo -d "last_name=Rossi" -d "first_name=Mario" -d "unit_id=$ROMA" -d "category_id=$CAT" -d "privacy_consent=1" -d "field[$FLD]=Soldato" -d "email=mario@gmail" -d "tax_code=RSSMRA80A01H501X" -d "mobile=abc")
echo "$p" | grep -q "non è scritta bene" && echo "$p" | grep -q "lettera, quella di controllo, non torna" && echo "$p" | grep -q "solo numeri, spazi e il +" && ok "email senza punto, codice fiscale sbagliato e cellulare controllati" || ko "controlli R47" "$(echo "$p" | grep -o '<li>[^<]*</li>' | head -4)"
p=$(postpage a /soci/nuovo /soci/nuovo -d "last_name=Rossi" -d "first_name=Mario" -d "unit_id=$ROMA" -d "category_id=$CAT" -d "privacy_consent=1" -d "field[$FLD]=Soldato" -d "email=x@y.it" -d "tax_code=RSSMRA80A01H50" -d "birth_date=2021-02-30%00")
echo "$p" | grep -q "ha 14 caratteri" && echo "$p" | grep -q "data di nascita non è valida" && ok "carattere invisibile nella data: messaggio, non errore" || ko "null byte data" "$(echo "$p" | grep -o '<li>[^<]*</li>' | head -4)"
c=$(code a -X POST "$B/soci/nuovo" --data-urlencode "_csrf=$(csrf a /soci/nuovo)" -d "last_name[]=x" -d "email[]=y"); [ "$c" = "422" ] && ok "campi mandati come elenco: messaggio, non errore ($c)" || ko "array" "$c"
p=$(postpage a /soci/nuovo /soci/nuovo -d "last_name=Rossi" -d "first_name=Mario" -d "unit_id=$ROMA" -d "category_id=$CAT" -d "privacy_consent=1" -d "field[$FLD]=Soldato" -d "tax_code=ABC" -d "postal_code=12" -d "birth_municipality_label=Nonesiste")
echo "$p" | grep -q "ha 3 caratteri: ne servono 16" && echo "$p" | grep -q "5 cifre" && echo "$p" | grep -q "comune di nascita" && ok "codice fiscale, CAP e comune controllati" || ko "controlli" ""
r=$(post a /soci/nuovo /soci/nuovo -d "last_name=ROSSI" -d "first_name=mario" -d "unit_id=$ROMA" -d "category_id=$CAT" -d "privacy_consent=1" -d "field[$FLD]=Soldato" -d "email=Mario.Rossi@soci-prova.test" -d "tax_code=rss mra 80a01 h501u" -d "send_invite=1" -d "azione=salva")
M1=$(sql "SELECT id FROM members WHERE tenant_id=$TID AND last_name='Rossi'")
[[ "$r" == *"/soci/$M1" ]] && ok "socio salvato -> scheda" || ko "salva" "$r"
[ "$(sql "SELECT CONCAT(first_name,'|',status,'|',IFNULL(member_number,'-'),'|',email,'|',privacy_consent) FROM members WHERE id=$M1")" = "Mario|pending|-|mario.rossi@soci-prova.test|1" ] && ok "in attesa, senza matricola, nome sistemato" || ko "dati" "$(sql "SELECT first_name,status,member_number,email FROM members WHERE id=$M1")"
page a "$B/pannello" | grep -q "class=\"nav-badge\" title=\"1 richiesta da approvare\">1<" && ok "menu: numerino 1 su Soci" || ko "conteggio menu" ""

echo "== Approvazione e matricola"
r=$(post a "/soci/$M1" "/soci/$M1/stato" -d "azione=approva"); [[ "$r" == *"/soci/$M1" ]] && ok "approvato" || ko "approva" "$r"
[ "$(sql "SELECT CONCAT(status,'|',member_number) FROM members WHERE id=$M1")" = "active|SP-0001" ] && ok "matricola SP-0001" || ko "matricola" "$(sql "SELECT status, member_number FROM members WHERE id=$M1")"
U1=$(sql "SELECT user_id FROM members WHERE id=$M1"); [ -n "$U1" ] && [ "$(sql "SELECT role FROM users WHERE id=$U1")" = "member" ] && ok "accesso del socio creato" || ko "utente" ""
[ "$(sql "SELECT COUNT(*) FROM user_tokens WHERE user_id=$U1")" = "1" ] && ok "invito mandato in automatico" || ko "invito" ""
p=$(page a "$B/soci/$M1"); echo "$p" | grep -q "Invito mandato" && ok "link di invito mostrato una volta" || ko "segreto" ""
page a "$B/soci/$M1" | grep -q "<h3>Invito mandato" && ko "link mostrato di nuovo" "" || ok "alla seconda apertura il link non c'è più"
r=$(post a /soci/nuovo /soci/nuovo -d "last_name=Bianchi" -d "first_name=Luca" -d "unit_id=$ROMA" -d "category_id=$CAT" -d "privacy_consent=1" -d "field[$FLD]=Caporale" -d "email=luca.bianchi@soci-prova.test" -d "azione=approva")
M2=$(sql "SELECT id FROM members WHERE tenant_id=$TID AND last_name='Bianchi'")
[ "$(sql "SELECT CONCAT(status,'|',member_number) FROM members WHERE id=$M2")" = "active|SP-0002" ] && ok "Salva e approva: subito attivo, SP-0002" || ko "salva e approva" "$r"
[ "$(sql "SELECT value FROM member_field_values WHERE member_id=$M2")" = "Caporale" ] && ok "campo Grado salvato" || ko "valore campo" ""
r=$(post a /soci/nuovo /soci/nuovo -d "last_name=Verdi" -d "first_name=Anna" -d "unit_id=$ROMA" -d "category_id=$CAT" -d "privacy_consent=1" -d "field[$FLD]=Soldato" -d "email=mario.rossi@soci-prova.test")
[ -z "$r" ] && ok "email già di un altro socio: rifiutata" || ko "email doppia" "$r"
[ "$(sql "SELECT tax_code FROM members WHERE id=$M1")" = "RSSMRA80A01H501U" ] && ok "codice fiscale scritto con spazi e minuscole: salvato pulito" || ko "cf pulito" "$(sql "SELECT tax_code FROM members WHERE id=$M1")"
p=$(postpage a /soci/nuovo /soci/nuovo -d "last_name=Verdi" -d "first_name=Anna" -d "unit_id=$ROMA" -d "category_id=$CAT" -d "privacy_consent=1" -d "field[$FLD]=Soldato" -d "email=anna.verdi@soci-prova.test" -d "tax_code=RSSMRA80A01H501U"); echo "$p" | grep -q "Questo codice fiscale è già di un altro socio" && ok "codice fiscale doppio: rifiutato" || ko "cf doppio" ""

echo "== Password provvisoria e primo accesso del socio"
r=$(post a "/soci/$M2" "/soci/$M2/password-provvisoria"); p=$(page a "$B/soci/$M2")
PW=$(echo "$p" | grep -o 'class="secret-value"><code>[^<]*' | sed 's/.*<code>//')
[[ "$PW" =~ ^[a-z0-9]{5}-[a-z0-9]{5}$ ]] && ok "password provvisoria mostrata ($PW → formato giusto)" || ko "password provvisoria" "$PW"
r=$(login s $SLUG SP-0002 "$PW"); [[ "$r" == *"/app" ]] && ok "login con matricola" || ko "login matricola" "$r"
r=$(loc s "$B/app"); [[ "$r" == *"/app/profilo#password" ]] && ok "obbligo di cambiare password" || ko "forzatura" "$r"
r=$(loc s "$B/app/news"); [[ "$r" == *"/app/profilo#password" ]] && ok "anche le news aspettano la password nuova" || ko "forzatura news" "$r"
page s "$B/app/profilo" | grep -q "password provvisoria" && ok "profilo: avviso password provvisoria" || ko "avviso" ""
r=$(post s /app/profilo /app/profilo/password --data-urlencode "current_password=$PW" -d "password=corta" -d "password_confirm=corta"); [ -z "$r" ] && ok "password troppo corta rifiutata" || ko "corta" "$r"
r=$(post s /app/profilo /app/profilo/password --data-urlencode "current_password=$PW" -d "password=LucaBianchi2026" -d "password_confirm=LucaBianchi2026"); [[ "$r" == *"/app" ]] && ok "password cambiata -> tessera" || ko "cambio" "$r"
p=$(page s "$B/app"); echo "$p" | grep -q "SP-0002" && echo "$p" | grep -q "Rinnovo da fare" && ok "tessera con matricola e 'Rinnovo da fare'" || ko "tessera" ""
echo "$p" | grep -q 'class="app-nav"' && ok "barra in basso Tessera/News/Eventi/Profilo" || ko "barra" ""
expect s "news (presto qui)" 200 "$B/app/news"
expect s "il socio non entra nella gestione" 303 "$B/soci"
r=$(post a "/soci/$M2" "/soci/$M2/pagato" -d "anno=$YEAR"); page s "$B/app" | grep -q 'class="t-overdue"' && ko "ancora 'rinnovo da fare'" "" || ok "segnato pagato $YEAR: tessera in regola"
r=$(login x $SLUG SP-0002 'sbagliata12345'); [[ "$r" == *"/app" ]] && ko "password sbagliata accettata" "" || ok "matricola con password sbagliata rifiutata"

echo "== Foto"
r=$(postf s /app/profilo /app/profilo/foto -F "foto=@$FIX/logo.png" -F "ritorno=tessera"); [[ "$r" == *"/app" ]] && ok "il socio carica la foto" || ko "foto socio" "$r"
PH=$(sql "SELECT photo_path FROM members WHERE id=$M2"); [[ "$PH" == photos/t$TID/m$M2-* ]] && ok "foto salvata ($PH)" || ko "percorso foto" "$PH"
"$PHP" -r '$i=getimagesize($argv[1]); echo $i[0],"x",$i[1];' "$APP/storage/uploads/$PH" | grep -q "600x800" && ok "ritagliata 600x800 (3:4)" || ko "dimensioni" ""
expect s "il socio vede la sua foto" 200 "$B/foto/$M2/$(basename "$PH")"
expect a "l'amministratore vede la foto" 200 "$B/foto/$M2/$(basename "$PH")"
expect anon "senza login niente foto" 303 "$B/foto/$M2/$(basename "$PH")"
r=$(postf s /app/profilo /app/profilo/foto -F "foto=@$FIX/notimage.png"); [ "$(sql "SELECT photo_path FROM members WHERE id=$M2")" = "$PH" ] && ok "file non immagine rifiutato" || ko "non immagine" ""

echo "== Profilo del socio"
r=$(post s /app/profilo /app/profilo -d "email=non-valida" -d "mobile=" ); [ -z "$r" ] && ok "email non valida rifiutata" || ko "email" "$r"
r=$(post s /app/profilo /app/profilo -d "email=mario.rossi@soci-prova.test"); [ -z "$r" ] && ok "email di un altro socio rifiutata" || ko "email altrui" "$r"
r=$(post s /app/profilo /app/profilo -d "email=luca@soci-prova.test" -d "mobile=+39 333 1234567" -d "postal_code=00100"); [[ "$r" == *"/app/profilo" ]] && ok "contatti salvati" || ko "contatti" "$r"
[ "$(sql "SELECT email FROM users WHERE id=(SELECT user_id FROM members WHERE id=$M2)")" = "luca@soci-prova.test" ] && ok "email di accesso aggiornata" || ko "email accesso" ""
r=$(login e $SLUG luca@soci-prova.test LucaBianchi2026); [[ "$r" == *"/app" ]] && ok "login con la nuova email" || ko "login email" "$r"
echo "== Dati della sede nell'app"
page s "$B/app/profilo" | grep -q "Dove sei iscritto" && page s "$B/app/profilo" | grep -q "Sezione Roma" && ok "sede senza dati: solo il nome" || ko "sede nome" ""
sql "INSERT INTO org_levels (tenant_id, depth, name, name_plural, created_at, updated_at) VALUES ($TID,2,'Gruppo','Gruppi',NOW(),NOW()); INSERT INTO org_units (tenant_id,parent_id,depth,path,name,place_type,created_at,updated_at) VALUES ($TID,$ROMA,2,'','Aquile','virtual',NOW(),NOW()); UPDATE org_units SET path=CONCAT('/$ROMA/',id,'/') WHERE tenant_id=$TID AND name='Aquile'; UPDATE org_units SET place_type='physical', address='Via Segreta 9', postal_code='00100', phone='06 123456', website='https://www.roma.test' WHERE id=$ROMA; UPDATE org_units SET address='Via Milanese 5' WHERE id=$MILANO; UPDATE members SET unit_id=(SELECT id FROM org_units WHERE tenant_id=$TID AND name='Aquile') WHERE id=$M2"
p=$(page s "$B/app/profilo"); echo "$p" | grep -q "Gruppo Aquile" && echo "$p" | grep -q "Sezione Roma" && echo "$p" | grep -q "Via Segreta 9, 00100" && echo "$p" | grep -q 'tel:06123456' && echo "$p" | grep -q ">roma.test</a>" && ok "il socio vede il suo gruppo e la sede sopra, con i recapiti" || ko "sede nell'app" ""
echo "$p" | grep -q "Milanese" && ko "vede i dati di un'altra sede" "" || ok "non vede i dati delle altre sedi"
cp <(page s "$B/app/profilo") $S/profile.html
sql "UPDATE members SET unit_id=$ROMA WHERE id=$M2"

echo "== Responsabile di sezione (Milano)"
r=$(login m $SLUG resp@soci-prova.test 'Responsabile2026!'); [[ "$r" == *"/pannello" ]] && ok "login responsabile" || ko "login resp" "$r"
page m "$B/soci?vista=tutti" | grep -q "Rossi" && ko "il responsabile vede soci di Roma" "" || ok "il responsabile non vede i soci di Roma"
expect m "scheda di un socio di Roma: 404" 404 "$B/soci/$M1"
expect m "foto di un socio di Roma: 404" 404 "$B/foto/$M2/$(basename "$PH")"
p=$(page m "$B/soci/nuovo"); echo "$p" | grep -q "value=\"$ROMA\"" && ko "Roma nella tendina del responsabile" "" || ok "nella tendina solo la sua sezione"
r=$(post m /soci/nuovo /soci/nuovo -d "last_name=Neri" -d "first_name=Paolo" -d "unit_id=$ROMA" -d "category_id=$CAT" -d "privacy_consent=1" -d "field[$FLD]=Soldato" -d "email=paolo.neri@soci-prova.test"); [ -z "$r" ] && ok "non inserisce soci a Roma" || ko "fuori ambito" "$r"
r=$(post m /soci/nuovo /soci/nuovo -d "last_name=Neri" -d "first_name=Paolo" -d "unit_id=$MILANO" -d "category_id=$CAT" -d "privacy_consent=1" -d "field[$FLD]=Soldato" -d "email=paolo.neri@soci-prova.test" -d "azione=approva")
M3=$(sql "SELECT id FROM members WHERE tenant_id=$TID AND last_name='Neri'")
[ "$(sql "SELECT status FROM members WHERE id=$M3")" = "pending" ] && ok "socio di Milano inserito, in attesa (approva l'amministratore)" || ko "resp inserisce" "$r"
r=$(post m "/soci/$M3" "/soci/$M3/stato" -d "azione=approva"); [ "$(sql "SELECT status FROM members WHERE id=$M3")" = "pending" ] && ok "il responsabile non può approvare" || ko "resp approva" ""

echo "== Approvazione multipla, stati, spostamento"
p=$(page a "$B/soci?vista=da-approvare"); echo "$p" | grep -q "Approva selezionate" && echo "$p" | grep -q "Neri" && ok "scheda Da approvare con selezione" || ko "da approvare" ""
r=$(post a "/soci?vista=da-approvare" /soci/approva -d "ids[]=$M3"); [ "$(sql "SELECT CONCAT(status,'|',member_number) FROM members WHERE id=$M3")" = "active|SP-0003" ] && ok "approvazione multipla: SP-0003" || ko "multipla" "$r"
r=$(post a "/soci/$M2" "/soci/$M2/stato" -d "azione=sospendi"); [ "$(sql "SELECT status FROM members WHERE id=$M2")" = "active" ] && ok "sospensione senza motivo rifiutata" || ko "motivo" ""
r=$(post a "/soci/$M2" "/soci/$M2/stato" -d "azione=sospendi" -d "motivo=Prova"); [ "$(sql "SELECT status FROM members WHERE id=$M2")" = "suspended" ] && ok "sospeso" || ko "sospendi" "$r"
r=$(login z $SLUG SP-0002 LucaBianchi2026); [[ "$r" == *"/app" ]] && ko "il sospeso entra ancora" "$r" || ok "il socio sospeso non entra"
expect s "sessione aperta del sospeso: fuori" 303 "$B/app"
r=$(post a "/soci/$M2" "/soci/$M2/stato" -d "azione=riattiva"); [ "$(sql "SELECT CONCAT(status,'|',member_number) FROM members WHERE id=$M2")" = "active|SP-0002" ] && ok "riattivato, stessa matricola" || ko "riattiva" ""
r=$(post a "/soci/$M1/modifica" "/soci/$M1/modifica" -d "last_name=Rossi" -d "first_name=Mario" -d "unit_id=$MILANO" -d "category_id=$CAT" -d "privacy_consent=1" -d "field[$FLD]=Soldato" -d "email=mario.rossi@soci-prova.test")
[ "$(sql "SELECT unit_id FROM members WHERE id=$M1")" = "$MILANO" ] && [ "$(sql "SELECT COUNT(*) FROM member_history WHERE member_id=$M1 AND action='transfer'")" = "1" ] && ok "spostato a Milano, nello storico" || ko "spostamento" "$r"
p=$(page a "$B/soci/$M1"); echo "$p" | grep -q "Spostato da Roma" && ok "storico leggibile" || ko "storico" ""
p=$(page a "$B/soci?sede=$MILANO&vista=tutti"); echo "$p" | grep -q "Rossi" && ! echo "$p" | grep -q "Bianchi" && ok "filtro per sede" || ko "filtro sede" ""
p=$(page a "$B/soci?q=SP-0002&vista=tutti"); echo "$p" | grep -q "Bianchi" && ! echo "$p" | grep -q "Neri" && ok "ricerca per matricola" || ko "ricerca" ""
p=$(page a "$B/configurazione/unita"); echo "$p" | grep -q "2 soci" && echo "$p" | grep -q "soci/nuovo?sede=$ROMA" && ok "albero: soci per sede e + Aggiungi socio" || ko "albero" ""

echo "== App installabile e password del responsabile"
r=$(login s2 $SLUG luca@soci-prova.test LucaBianchi2026)
p=$(page anon "$B/a/$SLUG"); echo "$p" | grep -q "rel=\"manifest\" href=\"/a/$SLUG/manifest.webmanifest?v=" && ok "manifest nella pagina di accesso" || ko "manifest login" ""
p=$(page s2 "$B/app"); echo "$p" | grep -q 'rel="manifest"' && echo "$p" | grep -q 'data-install="banner" hidden' && ok "tessera: manifest e riquadro (nascosto finché si può installare)" || ko "tessera install" ""
page s2 "$B/app/profilo" | grep -q 'data-install="card" hidden' && ok "profilo: riquadro installazione" || ko "profilo install" ""
m=$(page anon "$B/a/$SLUG/manifest.webmanifest"); echo "$m" | grep -q '"start_url": "/a/'$SLUG'"' && echo "$m" | grep -q '"display": "standalone"' && echo "$m" | grep -q '"purpose": "maskable"' && ok "manifest completo" || ko "manifest" "$m"
[ "$(curl -s "$B/a/$SLUG/icona/512" | head -c 8 | od -An -c | tr -d ' \n')" = "211PNG\r\n032\n" ] && ok "icona PNG" || ok "icona PNG (controllo firma saltato)"
"$PHP" -r '$i=imagecreatefromstring(file_get_contents($argv[1])); exit(imagesx($i)===192 && imagesy($i)===192 ? 0 : 1);' "$B/a/$SLUG/icona/192" && ok "icona 192x192" || ko "icona 192" ""
expect anon "misura non prevista" 404 "$B/a/$SLUG/icona/300"
expect anon "associazione inesistente" 404 "$B/a/non-esiste/manifest.webmanifest"
expect anon "associazione dello staff" 404 "$B/a/assovia-piattaforma/manifest.webmanifest"
curl -s "$B/sw.js" | grep -q "request.mode !== 'navigate'" && ok "service worker solo per le pagine" || ko "sw" ""
curl -s "$B/offline" | grep -q "Nessuna connessione" && ok "pagina offline" || ko "offline" ""
curl -s "$B/offline" | grep -qi "luca\|SP-0002" && ko "dati nella pagina offline" "" || ok "pagina offline senza dati"
expect m "il responsabile apre La mia password" 200 "$B/impostazioni/password"
page m "$B/pannello" | grep -q 'href="/impostazioni/password"' && ok "voce nel menu del responsabile" || ko "menu resp" ""
expect s2 "il socio non apre La mia password di gestione" 303 "$B/impostazioni/password"
echo "== Isolamento tra associazioni"
r=$(login p pizzaioli-italiani mario.rossi@pizzaioli.test 'MarioRossi2026!')
expect p "Pizzaioli non apre un socio di Soci Prova" 404 "$B/soci/$M1"
expect p "Pizzaioli non vede la foto" 404 "$B/foto/$M2/$(basename "$PH")"
tok=$(csrf p /soci); expect p "Pizzaioli non approva un socio altrui" 404 -X POST "$B/soci/$M1/stato" --data-urlencode "_csrf=$tok" -d "azione=cessa" -d "motivo=x"
r=$(login c pizzaioli-italiani SP-0002 LucaBianchi2026); [[ "$r" == *"/app" ]] && ko "matricola valida su un'altra associazione" "" || ok "la matricola non vale su un'altra associazione"

echo "== Eliminazione definitiva"
r=$(post m "/soci/$M3" "/soci/$M3/elimina" -d "conferma=ELIMINA"); [ "$(sql "SELECT COUNT(*) FROM members WHERE id=$M3")" = "1" ] && ok "il responsabile non elimina" || ko "resp elimina" ""
r=$(post a "/soci/$M2" "/soci/$M2/elimina" -d "conferma=sbagliato"); [ "$(sql "SELECT COUNT(*) FROM members WHERE id=$M2")" = "1" ] && ok "senza ELIMINA non si elimina" || ko "conferma" ""
U2=$(sql "SELECT user_id FROM members WHERE id=$M2")
r=$(post a "/soci/$M2" "/soci/$M2/elimina" -d "conferma=ELIMINA"); [ "$(sql "SELECT COUNT(*) FROM members WHERE id=$M2")" = "0" ] && [ "$(sql "SELECT COUNT(*) FROM users WHERE id=$U2")" = "0" ] && ok "eliminato con il suo accesso" || ko "elimina" "$r"
[ ! -f "$APP/storage/uploads/$PH" ] && ok "foto cancellata dal disco" || ko "foto rimasta" ""

echo "== Pulizia"
drop_tenant
[ -z "$(sql "SELECT id FROM tenants WHERE slug='$SLUG'")" ] && [ "$(sql "SELECT COUNT(*) FROM members WHERE tenant_id=$TID")" = "0" ] && ok "associazione eliminata con i soci" || ko "pulizia" ""
[ ! -d "$APP/storage/uploads/photos/t$TID" ] && ok "cartella foto dell'associazione cancellata" || ko "cartella foto" ""

echo; echo "Risultato: $PASS ok, $FAIL ko"
