#!/usr/bin/env bash
# Prova delle news (R39) e della struttura bloccata (R38).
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
SLUG=news-prova
staff_login() { local tok; tok=$(csrf staff /accesso-staff); loc staff -X POST "$B/accesso-staff" --data-urlencode "_csrf=$tok" -d "email=staff@assovia.test" --data-urlencode "password=StaffProva2026!" >/dev/null; }
drop_tenant() {
  local id; id=$(sql "SELECT id FROM tenants WHERE slug='$SLUG'")
  [ -z "$id" ] && return
  staff_login
  local tok; tok=$(csrf staff "/admin/associazioni/$id"); loc staff -X POST "$B/admin/associazioni/$id/elimina" --data-urlencode "_csrf=$tok" -d "conferma=ELIMINA" >/dev/null
}
town() { sql "SELECT id FROM geo_municipalities WHERE name='$1'"; }
region() { sql "SELECT id FROM geo_regions WHERE name='$1'"; }

echo "== Preparazione"
drop_tenant
"$PHP" $APP/bin/create-tenant.php --name="News Prova" --email=capo@news-prova.test --password='NewsProva2026!' --demo >/dev/null
TID=$(sql "SELECT id FROM tenants WHERE slug='$SLUG'")
sql "UPDATE tenants SET setup_step=6, setup_completed_at=UTC_TIMESTAMP(), approval_mode='none' WHERE id=$TID;
INSERT INTO org_levels (tenant_id, depth, name, name_plural, created_at, updated_at) VALUES ($TID,1,'Sede','Sedi',NOW(),NOW()),($TID,2,'Gruppo','Gruppi',NOW(),NOW());
INSERT INTO org_units (tenant_id, parent_id, depth, path, name, municipality_id, created_at, updated_at) VALUES ($TID,NULL,1,'/','Nord',$(town Torino),NOW(),NOW()),($TID,NULL,1,'/','Sud',$(town Bari),NOW(),NOW());
UPDATE org_units SET path=CONCAT('/',id,'/') WHERE tenant_id=$TID;
INSERT INTO member_categories (tenant_id, name, position, created_at, updated_at) VALUES ($TID,'Ordinario',1,NOW(),NOW());"
NORD=$(sql "SELECT id FROM org_units WHERE tenant_id=$TID AND name='Nord'"); SUD=$(sql "SELECT id FROM org_units WHERE tenant_id=$TID AND name='Sud'")
sql "INSERT INTO org_units (tenant_id, parent_id, depth, path, name, created_at, updated_at) VALUES ($TID,$NORD,2,'','Aquile',NOW(),NOW()); UPDATE org_units SET path=CONCAT('/$NORD/',id,'/') WHERE tenant_id=$TID AND name='Aquile'"
AQ=$(sql "SELECT id FROM org_units WHERE tenant_id=$TID AND name='Aquile'")
CAT=$(sql "SELECT id FROM member_categories WHERE tenant_id=$TID")
HASH=$("$PHP" -r 'echo password_hash("Responsabile2026!", PASSWORD_DEFAULT);')
sql "INSERT INTO users (tenant_id, email, password_hash, full_name, role, scope_type, scope_unit_id, scope_region_id, status, created_at, updated_at) VALUES
 ($TID,'nord@news-prova.test','$HASH','Nino Nord','manager','unit',$NORD,NULL,'active',UTC_TIMESTAMP(),UTC_TIMESTAMP()),
 ($TID,'puglia@news-prova.test','$HASH','Pia Puglia','manager','region',NULL,$(region Puglia),'active',UTC_TIMESTAMP(),UTC_TIMESTAMP())"
r=$(login a $SLUG capo@news-prova.test 'NewsProva2026!'); [[ "$r" == *"/pannello" ]] && ok "login amministratore" || ko "login" "$r"
member() { # cognome, unità (0 = associazione), comune di residenza
  post a /soci/nuovo /soci/nuovo -d "last_name=$1" -d "first_name=Socio" -d "unit_id=$2" -d "category_id=$CAT" -d "privacy_consent=1" -d "email=$(echo $1 | tr A-Z a-z)@$SLUG.test" -d "municipality_id=$3" -d "municipality_label=x" >/dev/null
  local id; id=$(sql "SELECT id FROM members WHERE tenant_id=$TID AND last_name='$1'")
  post a "/soci/$id" "/soci/$id/password-provvisoria" >/dev/null
  local pw; pw=$(page a "$B/soci/$id" | grep -o 'class="secret-value"><code>[^<]*' | sed 's/.*<code>//')
  local num; num=$(sql "SELECT member_number FROM members WHERE id=$id")
  login "$1" $SLUG "$num" "$pw" >/dev/null
  post "$1" /app/profilo /app/profilo/password --data-urlencode "current_password=$pw" -d "password=SocioProva2026" -d "password_confirm=SocioProva2026" >/dev/null
  echo "$id"
}
M1=$(member Aquilotto $AQ $(town Roma)); M2=$(member Sudista $SUD $(town Bari)); M3=$(member Lombardo 0 $(town Milano))
[ -n "$M1" ] && [ -n "$M2" ] && [ -n "$M3" ] && [[ "$(loc Aquilotto "$B/app/news")" == "" ]] && ok "3 soci (gruppo Aquile, sede Sud, associazione) entrano nell'app" || ko "soci" "$M1 $M2 $M3"

echo "== Scrivere le news (amministratore)"
p=$(page a "$B/pannello"); echo "$p" | grep -q "nav-label\">News<" && ok "voce News nel menu" || ko "menu" ""
p=$(page a "$B/news/nuova"); echo "$p" | grep -q "Tutta l'associazione" && echo "$p" | grep -q "Una regione" && echo "$p" | grep -q "Sede Nord › Gruppo Aquile" && ok "modulo: tutti, una regione, sedi e gruppi" || ko "modulo" ""
p=$(postpage a /news/nuova /news/nuova -d "title=" -d "body=" -d target=all -d when=now); echo "$p" | grep -q "Scrivi il titolo" && echo "$p" | grep -q "Scrivi il testo" && ok "titolo e testo obbligatori" || ko "obbligatori" ""
p=$(postpage a /news/nuova /news/nuova -d "title=X" -d "body=Y" -d target=all -d when=now -d "link_url=javascript:alert(1)"); echo "$p" | grep -q "Il link non è valido" && ok "link pericoloso rifiutato" || ko "link" ""
p=$(postpage a /news/nuova /news/nuova -d "title=X" -d "body=Y" -d target=all -d when=later -d "publish_date=2020-01-01T10:00"); echo "$p" | grep -q "nel futuro" && ok "programmazione nel passato rifiutata" || ko "passato" ""
news() { # sessione, titolo, altri campi -> id
  post "$1" /news/nuova /news/nuova -d "title=$2" --data-urlencode $'body=Primo paragrafo https://esempio.it/x.\n\nSecondo <b>paragrafo</b>' "${@:3}" >/dev/null
  sql "SELECT MAX(id) FROM posts WHERE tenant_id=$TID AND title='$2'"
}
A=$(news a "Per tutti" -d target=all -d when=now -d "link_url=www.esempio.it")
Bn=$(news a "Solo Nord" -d target=unit -d target_unit_id=$NORD -d when=now)
C=$(news a "Solo Lombardia" -d target=region -d target_region_id=$(region Lombardia) -d when=now)
D=$(news a "Solo Sud" -d target=unit -d target_unit_id=$SUD -d when=now)
E=$(news a "Bozza" -d target=all -d when=draft)
F=$(news a "Futura" -d target=all -d when=later -d "publish_date=$(date -d '+2 days' +%Y-%m-%dT10:00)")
[ -n "$A" ] && [ -n "$F" ] && [ "$(sql "SELECT link_url FROM posts WHERE id=$A")" = "https://www.esempio.it" ] && ok "6 news salvate, link completato" || ko "salvataggio" "$A $F"
[ "$(sql "SELECT CONCAT(status,'|',IFNULL(publish_at,'-')) FROM posts WHERE id=$E")" = "draft|-" ] && [ "$(sql "SELECT status FROM posts WHERE id=$F")" = "published" ] && ok "bozza e programmata" || ko "stati" ""
p=$(page a "$B/news?vista=pubblicate"); echo "$p" | grep -q "Pubblicate <span class=\"seg-count\">4" && echo "$p" | grep -q "Programmate <span class=\"seg-count\">1" && echo "$p" | grep -q "Bozze <span class=\"seg-count\">1" && ok "schede con i conteggi 4 / 1 / 1" || ko "conteggi" "$(echo "$p" | grep -o 'seg-count">[0-9]*' | tr '\n' ' ')"
p=$(page a "$B/news/$Bn"); echo "$p" | grep -q "Sede Nord, con tutto quello che contiene" && echo "$p" | grep -q "La vedono 1 socio attivo" && ok "anteprima: destinatari e numero di soci" || ko "anteprima" ""

echo "== Cosa vede ogni socio"
seen() { page "$1" "$B/app/news" | grep -o 'class="news-card-title">[^<]*' | sed 's/.*">//' | sort | tr '\n' ','; }
[ "$(seen Aquilotto)" = "Per tutti,Solo Nord," ] && ok "socio del gruppo Aquile: tutti + sede Nord (quella sopra)" || ko "Aquile vede" "$(seen Aquilotto)"
[ "$(seen Sudista)" = "Per tutti,Solo Sud," ] && ok "socio della sede Sud: tutti + Sud" || ko "Sud vede" "$(seen Sudista)"
[ "$(seen Lombardo)" = "Per tutti,Solo Lombardia," ] && ok "socio senza sede, residente a Milano: tutti + Lombardia" || ko "Lombardo vede" "$(seen Lombardo)"
expect Aquilotto "il socio di Aquile non apre la news di Sud" 404 "$B/app/news/$D"
expect Aquilotto "nessuno apre una bozza" 404 "$B/app/news/$E"
expect Aquilotto "nessuno apre una news programmata" 404 "$B/app/news/$F"
p=$(page Aquilotto "$B/app/news/$Bn"); echo "$p" | grep -q '<a href="https://esempio.it/x" target="_blank"' && echo "$p" | grep -q "&lt;b&gt;paragrafo" && [ "$(echo "$p" | grep -c '<p>Primo paragrafo')" = "1" ] && ok "testo: link cliccabile, paragrafi, niente HTML del redattore" || ko "testo" ""
page Aquilotto "$B/app/news/$A" | grep -q 'href="https://www.esempio.it"' && ok "pulsante Apri il link" || ko "link pulsante" ""
expect Aquilotto "il socio non entra nella gestione news" 303 "$B/news"

echo "== Immagine"
r=$(postf a "/news/$Bn/modifica" "/news/$Bn/modifica" -F "title=Solo Nord" -F "body=Testo" -F target=unit -F target_unit_id=$NORD -F when=now -F "image=@$FIX/logo.png")
IMG=$(sql "SELECT image_path FROM posts WHERE id=$Bn"); [[ "$IMG" == news/t$TID/p$Bn-* ]] && ok "immagine salvata ($IMG)" || ko "immagine" "$r"
URL="$B/news/$Bn/immagine/$(basename "$IMG")"
expect Aquilotto "il destinatario vede l'immagine" 200 "$URL"
expect Sudista "chi non è destinatario no" 404 "$URL"
expect anon "senza login no" 303 "$URL"
[ "$(sql "SELECT publish_at = (SELECT publish_at FROM posts WHERE id=$Bn) FROM posts WHERE id=$Bn")" = "1" ] && ok "modifica: la data di uscita resta quella" || ko "data" ""
r=$(postf a "/news/$Bn/modifica" "/news/$Bn/modifica" -F "title=Solo Nord" -F "body=Testo" -F target=unit -F target_unit_id=$NORD -F when=now -F remove_image=1)
[ "$(sql "SELECT IFNULL(image_path,'-') FROM posts WHERE id=$Bn")" = "-" ] && [ ! -f "$APP/storage/uploads/$IMG" ] && ok "immagine tolta e cancellata" || ko "togli immagine" ""

echo "== Responsabili"
r=$(login n $SLUG nord@news-prova.test 'Responsabile2026!'); [[ "$r" == *"/pannello" ]] && ok "login responsabile Nord" || ko "login nord" "$r"
p=$(page n "$B/news"); echo "$p" | grep -q "Solo Nord" && ! echo "$p" | grep -q "Per tutti" && ok "vede solo le news del suo ramo" || ko "elenco nord" ""
expect n "news per tutti: 404 per lui" 404 "$B/news/$A"
p=$(page n "$B/news/nuova"); ! echo "$p" | grep -q 'value="all"' && ! echo "$p" | grep -q "Sede Sud" && ok "nel modulo niente 'tutti' e niente Sud" || ko "modulo nord" ""
r=$(post n /news/nuova /news/nuova -d "title=Intrusa" -d "body=x" -d target=all -d when=now); r2=$(post n /news/nuova /news/nuova -d "title=Intrusa" -d "body=x" -d target=unit -d target_unit_id=$SUD -d when=now)
[ "$(sql "SELECT COUNT(*) FROM posts WHERE title='Intrusa'")" = "0" ] && ok "non scrive a tutti né a Sud" || ko "fuori ambito" ""
G=$(news n "Gruppo Aquile" -d target=unit -d target_unit_id=$AQ -d when=now); [ "$(sql "SELECT author_name FROM posts WHERE id=$G")" = "Nino Nord" ] && ok "scrive al gruppo Aquile (autore salvato)" || ko "nord scrive" ""
r=$(post n "/news/$A" "/news/$A/elimina"); [ "$(sql "SELECT COUNT(*) FROM posts WHERE id=$A")" = "1" ] && ok "non elimina la news per tutti" || ko "nord elimina" ""
r=$(login g $SLUG puglia@news-prova.test 'Responsabile2026!')
p=$(page g "$B/news"); echo "$p" | grep -q "Solo Sud" && ! echo "$p" | grep -q "Solo Lombardia" && ok "regionale Puglia: vede la news della sede Sud (in Puglia)" || ko "puglia elenco" ""
p=$(page g "$B/news/nuova"); echo "$p" | grep -q ">Puglia<" && ! echo "$p" | grep -q ">Lombardia<" && ok "regionale: solo la sua regione" || ko "puglia regioni" ""
r=$(post g /news/nuova /news/nuova -d "title=Altra regione" -d "body=x" -d target=region -d target_region_id=$(region Lombardia) -d when=now); [ "$(sql "SELECT COUNT(*) FROM posts WHERE title='Altra regione'")" = "0" ] && ok "regionale: non scrive alla Lombardia" || ko "puglia lombardia" ""

echo "== Pubblica, ritira, elimina"
r=$(post a "/news/$E" "/news/$E/pubblica"); seen Lombardo | grep -q "Bozza" && ok "bozza pubblicata adesso: il socio la vede" || ko "pubblica" ""
r=$(post a "/news/$E" "/news/$E/ritira"); seen Lombardo | grep -q "Bozza" && ko "ritirata ma visibile" "" || ok "ritirata: il socio non la vede più"
r=$(post a "/news/$E" "/news/$E/elimina"); [ "$(sql "SELECT COUNT(*) FROM posts WHERE id=$E")" = "0" ] && ok "eliminata" || ko "elimina" ""
r=$(post a /configurazione/unita "/configurazione/unita/$SUD/elimina"); [ "$(sql "SELECT COUNT(*) FROM org_units WHERE id=$SUD")" = "1" ] && ok "una sede con news indirizzate non si elimina" || ko "elimina sede" ""

echo "== Modulo News spento"
sql "INSERT INTO tenant_modules (tenant_id, module, enabled, updated_at) VALUES ($TID,'news',0,NOW()) ON DUPLICATE KEY UPDATE enabled=0"
r=$(loc a "$B/news"); [[ "$r" == *"/pannello" ]] && ok "gestione news -> pannello" || ko "news spente" "$r"
expect Aquilotto "app: news 404" 404 "$B/app/news"
p=$(page Aquilotto "$B/app/profilo"); ! echo "$p" | grep -q '/app/news"' && echo "$p" | grep -q -- "--tabs: 3" && ok "app: la voce News sparisce" || ko "tab" ""
sql "UPDATE tenant_modules SET enabled=1 WHERE tenant_id=$TID AND module='news'"

echo "== Struttura bloccata (R38)"
p=$(page a "$B/configurazione/struttura"); echo "$p" | grep -q "chiedi all'assistenza" && ! echo "$p" | grep -q 'name="preset"' && ok "dopo la configurazione: si vede, non si cambia" || ko "bloccata pagina" ""
page a "$B/configurazione/unita" | grep -q ">cambia</a>" && ko "link cambia ancora presente" "" || ok "nell'albero niente link 'cambia'"
p=$(postpage a /configurazione/unita /configurazione/struttura -d preset=sezione); echo "$p" | grep -q "non si cambia più da qui" && [ "$(sql "SELECT GROUP_CONCAT(name) FROM org_levels WHERE tenant_id=$TID")" = "Sede,Gruppo" ] && ok "salvataggio forzato rifiutato" || ko "forzato" ""
staff_login; r=$(post staff "/admin/associazioni/$TID" "/admin/associazioni/$TID/struttura" -d azione=sblocca)
[ "$(sql "SELECT structure_unlocked FROM tenants WHERE id=$TID")" = "1" ] && ok "lo staff riapre la modifica" || ko "sblocca" "$r"
page a "$B/configurazione/struttura" | grep -q 'name="preset"' && ok "l'associazione vede di nuovo le scelte" || ko "riaperta" ""
r=$(post a /configurazione/struttura /configurazione/struttura -d preset=personalizzata -d "level_name[]=Sede" -d "level_name[]=Squadra" -d "level_plural[]=Sedi" -d "level_plural[]=Squadre")
[ "$(sql "SELECT GROUP_CONCAT(name ORDER BY depth) FROM org_levels WHERE tenant_id=$TID")" = "Sede,Squadra" ] && [ "$(sql "SELECT structure_unlocked FROM tenants WHERE id=$TID")" = "0" ] && ok "cambiata una volta, poi si richiude da sola" || ko "richiusa" "$r"

echo "== Isolamento"
r=$(login p pizzaioli-italiani mario.rossi@pizzaioli.test 'MarioRossi2026!')
if [ -n "$(sql "SELECT id FROM tenants WHERE slug='pizzaioli-italiani' AND setup_completed_at IS NOT NULL")" ]; then
  expect p "un'altra associazione non apre la news" 404 "$B/news/$A"
else ok "(Pizzaioli non c'è: salto)"; fi
expect staff "lo staff non vede le news (solo associazioni)" 303 "$B/news"

if [ -n "$KEEP" ]; then
  postf a "/news/$Bn/modifica" "/news/$Bn/modifica" -F "title=Raduno della sede Nord" -F $'body=Sabato ci troviamo in sede alle 10.\n\nPortate la tessera: https://esempio.it/programma' -F target=unit -F target_unit_id=$NORD -F when=now -F "image=@$FIX/logo.png" >/dev/null
  E="/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe"
  shot(){ page $1 "$B$3" | sed "s#<head>#<head><base href=\"$B/\">#; s# autofocus##" > $S/$2.html; "$E" --headless --disable-gpu --hide-scrollbars --window-size=$5,$4 --virtual-time-budget=3000 --screenshot="$(cygpath -w $S/$2.png)" "file:///$(cygpath -m $S/$2.html)" 2>/dev/null; }
  shot a n-form /news/nuova 1900 1200; shot a n-list "/news" 700 1200; shot a n-show "/news/$Bn" 1000 1200; shot Aquilotto n-app /app/news 1000 500; shot Aquilotto n-read "/app/news/$Bn" 1100 500
  exit
fi
echo "== Pulizia"
mkdir -p "$APP/storage/uploads/news/t$TID"; touch "$APP/storage/uploads/news/t$TID/p1-0000000000000000.jpg"
drop_tenant
[ -z "$(sql "SELECT id FROM tenants WHERE slug='$SLUG'")" ] && [ "$(sql "SELECT COUNT(*) FROM posts WHERE tenant_id=$TID")" = "0" ] && ok "associazione eliminata con le news" || ko "pulizia" ""
[ ! -d "$APP/storage/uploads/news/t$TID" ] && ok "cartella immagini cancellata" || ko "cartella" ""

echo; echo "Risultato: $PASS ok, $FAIL ko"
