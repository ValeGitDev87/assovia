#!/usr/bin/env bash
# Prova degli eventi (R44, R45).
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
SLUG=eventi-prova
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
"$PHP" $APP/bin/create-tenant.php --name="Eventi Prova" --email=capo@eventi-prova.test --password='EventiProva2026!' --demo >/dev/null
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
 ($TID,'nord@eventi-prova.test','$HASH','Nino Nord','manager','unit',$NORD,NULL,'active',UTC_TIMESTAMP(),UTC_TIMESTAMP()),
 ($TID,'puglia@eventi-prova.test','$HASH','Pia Puglia','manager','region',NULL,$(region Puglia),'active',UTC_TIMESTAMP(),UTC_TIMESTAMP())"
r=$(login a $SLUG capo@eventi-prova.test 'EventiProva2026!'); [[ "$r" == *"/pannello" ]] && ok "login amministratore" || ko "login" "$r"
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
M1=$(member Aquilotto $AQ $(town Roma)); M2=$(member Sudista $SUD $(town Bari)); M3=$(member Lombardo 0 $(town Milano)); M4=$(member Secondo $AQ $(town Roma))
sql "UPDATE members SET email=CONCAT(LOWER(last_name),'@eventi-prova.test') WHERE id IN ($M2,$M3)"
[ -n "$M1" ] && [ -n "$M4" ] && [[ "$(loc Aquilotto "$B/app/eventi")" == "" ]] && ok "4 soci entrano nell'app" || ko "soci" "$M1 $M2 $M3 $M4"
FUT=$(date -d '+10 days' +%Y-%m-%dT10:00); FUTEND=$(date -d '+10 days' +%Y-%m-%dT13:00); DL=$(date -d '+8 days' +%Y-%m-%dT20:00); PUBL=$(date -d '+2 days' +%Y-%m-%dT09:00)
MAIL() { cat "$(ls -t $APP/storage/logs/mail-*.log | head -1)"; }

echo "== Creare eventi (amministratore)"
p=$(page a "$B/pannello"); echo "$p" | grep -q 'nav-label">Eventi<' && ok "voce Eventi nel menu" || ko "menu" ""
p=$(page a "$B/eventi/nuovo"); echo "$p" | grep -q "Quando e dove" && echo "$p" | grep -q "<strong>Partecipa</strong>" && ! echo "$p" | grep -q "registration_open" && echo "$p" | grep -q "Sede Nord › Gruppo Aquile" && echo "$p" | grep -q "Quando lo vedono i soci" && ok "modulo completo, partecipazione sempre attiva" || ko "modulo" ""
p=$(postpage a /eventi/nuovo /eventi/nuovo -d "title=" -d "description=" -d target=all -d when=now); echo "$p" | grep -q "Scrivi il titolo" && echo "$p" | grep -q "Scrivi la descrizione" && echo "$p" | grep -q "giorno e ora di inizio" && ok "titolo, descrizione e inizio obbligatori" || ko "obbligatori" ""
p=$(postpage a /eventi/nuovo /eventi/nuovo -d "title=X" -d "description=Y" -d "starts_local=2020-01-01T10:00" -d target=all -d when=now); echo "$p" | grep -q "inizio deve essere nel futuro" && ok "inizio nel passato rifiutato" || ko "passato" ""
p=$(postpage a /eventi/nuovo /eventi/nuovo -d "title=X" -d "description=Y" -d "starts_local=$FUTEND" -d "ends_local=$FUT" -d target=all -d when=now); echo "$p" | grep -q "fine deve venire dopo" && ok "fine prima dell'inizio rifiutata" || ko "fine" ""
p=$(postpage a /eventi/nuovo /eventi/nuovo -d "title=X" -d "description=Y" -d "starts_local=$FUT" -d capacity=0 -d "deadline_local=$FUTEND" -d target=all -d when=now); echo "$p" | grep -q "I posti devono essere un numero" && echo "$p" | grep -q "prima dell.#039;inizio" && ok "posti 0 e scadenza dopo l'inizio rifiutati" || ko "posti/scadenza" ""
p=$(postpage a /eventi/nuovo /eventi/nuovo -d "title=X" -d "description=Y" -d "starts_local=$FUT" -d "municipality_label=Paperopoli" -d target=all -d when=now); echo "$p" | grep -q "Scegli il comune dall.#039;elenco" && ok "comune non dall'elenco rifiutato" || ko "comune" ""
p=$(postpage a /eventi/nuovo /eventi/nuovo -d "title=X" -d "description=Y" -d "starts_local=$FUT" -d target=all -d when=later -d "publish_date=$(date -d '+20 days' +%Y-%m-%dT10:00)"); echo "$p" | grep -q "uscire prima di cominciare" && ok "pubblicazione dopo l'inizio rifiutata" || ko "pubblica dopo" ""
event() { # sessione, titolo, campi -> id
  post "$1" /eventi/nuovo /eventi/nuovo -d "title=$2" --data-urlencode $'description=Si parte alle 10.\n\nPortate la tessera.' "${@:3}" >/dev/null
  sql "SELECT MAX(id) FROM events WHERE tenant_id=$TID AND title='$2'"
}
E1=$(event a "Cena sociale" -d "starts_local=$FUT" -d "ends_local=$FUTEND" -d "place_name=Ristorante Da Mario" -d "address=Via Roma 1" -d "municipality_id=$(town Torino)" -d "municipality_label=Torino (TO)" -d capacity=2 -d "deadline_local=$DL" -d target=all -d when=now)
E2=$(event a "Riunione Nord" -d "starts_local=$FUT" -d target=unit -d target_unit_id=$NORD -d when=now)
E3=$(event a "Bozza gita" -d "starts_local=$FUT" -d target=all -d when=draft)
E4=$(event a "Programmato" -d "starts_local=$FUT" -d target=all -d when=later -d "publish_date=$PUBL")
[ -n "$E1" ] && [ -n "$E4" ] && [ "$(sql "SELECT CONCAT(capacity,'|',status) FROM events WHERE id=$E1")" = "2|published" ] && [ "$(sql "SELECT IFNULL(capacity,'-') FROM events WHERE id=$E2")" = "-" ] && ok "4 eventi creati (posti facoltativi, stato)" || ko "creazione" "$E1 $E2 $E3 $E4"
p=$(page a "$B/eventi"); echo "$p" | grep -q "Cena sociale" && echo "$p" | grep -q "Visibile dal" && echo "$p" | grep -q "Ristorante Da Mario · Via Roma 1, Torino (TO)" && echo "$p" | grep -q 'href="/eventi/partecipanti">Chi partecipa' && ok "elenco: luogo, 'Visibile dal', tasto Chi partecipa" || ko "elenco" ""
p=$(page a "$B/eventi"); echo "$p" | grep -q 'In programma <span class="seg-count">3' && echo "$p" | grep -q 'Bozze <span class="seg-count">1' && ok "conteggi per scheda" || ko "conteggi" ""
p=$(page a "$B/eventi/$E1"); echo "$p" | grep -q "Lo vedono 4 soci attivi" && echo "$p" | grep -q "Ancora nessuno" && ok "scheda: 4 destinatari, nessuno partecipa" || ko "scheda" ""

echo "== Responsabile"
r=$(login n $SLUG nord@eventi-prova.test 'Responsabile2026!')
expect n "il responsabile Nord vede l'evento del Nord" 200 "$B/eventi/$E2"
expect n "non apre l'evento per tutti" 404 "$B/eventi/$E1"
r=$(post n /eventi/nuovo /eventi/nuovo -d "title=Intruso" -d "description=x" -d "starts_local=$FUT" -d target=all -d when=now); [ "$(sql "SELECT COUNT(*) FROM events WHERE title='Intruso'")" = "0" ] && ok "non crea un evento per tutti" || ko "ambito" ""

echo "== App del socio: un solo tasto Partecipa / Annulla"
answer() { # sessione, evento, azione, ritorno -> redirect
  post "$1" "/app/eventi/$2" "/app/eventi/$2/partecipazione" -d "azione=$3" -d "ritorno=$4"
}
p=$(page Aquilotto "$B/app/eventi"); echo "$p" | grep -q "Cena sociale" && echo "$p" | grep -q "Riunione Nord" && ! echo "$p" | grep -q "Bozza gita" && ! echo "$p" | grep -q "Programmato" && ok "Aquile vede tutti + Nord, non bozze né programmati" || ko "lista aquile" ""
[ "$(echo "$p" | grep -c '>Partecipa</button>')" = "2" ] && echo "$p" | grep -q "Restano 2 posti" && echo "$p" | grep -q 'name="ritorno" value="lista"' && ok "in elenco: tasto Partecipa su ogni evento, posti rimasti" || ko "tasti in elenco" "$(echo "$p" | grep -c '>Partecipa</button>')"
p=$(page Sudista "$B/app/eventi"); echo "$p" | grep -q "Cena sociale" && ! echo "$p" | grep -q "Riunione Nord" && ok "Sud non vede l'evento del Nord" || ko "lista sud" ""
expect Sudista "Sud: evento Nord 404" 404 "$B/app/eventi/$E2"
expect Aquilotto "bozza 404" 404 "$B/app/eventi/$E3"
expect Aquilotto "programmato 404" 404 "$B/app/eventi/$E4"
p=$(page Aquilotto "$B/app/eventi/$E1"); echo "$p" | grep -q "Restano 2 posti" && echo "$p" | grep -q ">Partecipa</button>" && echo "$p" | grep -q "Apri nella mappa" && ok "dettaglio: posti, Partecipa, mappa" || ko "dettaglio" ""
r=$(answer Aquilotto $E1 partecipa lista); p=$(page Aquilotto "$B/app/eventi")
[[ "$r" == *"/app/eventi" ]] && echo "$p" | grep -q "Fatto: partecipi a .#034;Cena sociale.#034;\|Fatto: partecipi a &quot;Cena sociale&quot;" && ok "Partecipa dall'elenco: torna all'elenco con 'Fatto'" || ko "partecipa lista" "$r"
p=$(page Aquilotto "$B/app/eventi/$E1"); echo "$p" | grep -q "✓ Partecipi" && echo "$p" | grep -q ">Annulla</button>" && ! echo "$p" | grep -q ">Partecipa</button>" && echo "$p" | grep -q "Se cambi idea puoi annullare fino al" && ok "dopo: '✓ Partecipi' e tasto Annulla al posto di Partecipa" || ko "stato partecipi" ""
r=$(answer Aquilotto $E1 partecipa ""); [ "$(sql "SELECT COUNT(*) FROM event_registrations WHERE event_id=$E1")" = "1" ] && [[ "$r" == *"/app/eventi/$E1" ]] && ok "Partecipa due volte: una sola riga, torna al dettaglio" || ko "doppia" "$r"
r=$(answer Aquilotto $E1 annulla miei); [ "$(sql "SELECT COUNT(*) FROM event_registrations WHERE event_id=$E1")" = "0" ] && [[ "$r" == *"/app/eventi?vista=miei" ]] && page Aquilotto "$B/app/eventi?vista=miei" | grep -q "Partecipazione annullata" && ok "Annulla: riga tolta, torna a 'Partecipo'" || ko "annulla" "$r"
r=$(answer Aquilotto $E1 partecipa lista); [ "$(sql "SELECT COUNT(*) FROM event_registrations WHERE event_id=$E1")" = "1" ] && ok "ci ripensa: partecipa di nuovo" || ko "ripensa" ""
r=$(answer Sudista $E1 partecipa "")
r=$(answer Lombardo $E1 partecipa ""); p=$(page Lombardo "$B/app/eventi/$E1"); echo "$p" | grep -q "Posti esauriti" && ! echo "$p" | grep -q ">Partecipa</button>" && [ "$(sql "SELECT COUNT(*) FROM event_registrations WHERE event_id=$E1")" = "2" ] && ok "terzo socio: posti esauriti, niente tasto" || ko "capienza" ""
p=$(page Aquilotto "$B/app/eventi?vista=miei"); echo "$p" | grep -q "Cena sociale" && ! echo "$p" | grep -q "Riunione Nord" && echo "$p" | grep -q 'name="ritorno" value="miei"' && ok "Partecipo: solo dove partecipa" || ko "miei" ""
r=$(answer Aquilotto $E2 partecipa lista); [ "$(sql "SELECT COUNT(*) FROM event_registrations WHERE event_id=$E2")" = "1" ] && ok "evento senza posti né scadenza: si partecipa" || ko "senza limiti" ""
tok=$(csrf Sudista "/app/eventi/$E1"); expect Sudista "Sud non partecipa all'evento Nord" 404 -X POST "$B/app/eventi/$E2/partecipazione" --data-urlencode "_csrf=$tok" -d azione=partecipa
expect Aquilotto "le vecchie rotte non ci sono più" 404 -X POST "$B/app/eventi/$E1/iscrivimi"
r=$(answer Aquilotto $E1 annulla ""); r=$(answer Lombardo $E1 partecipa ""); [ "$(sql "SELECT GROUP_CONCAT(member_id ORDER BY member_id) FROM event_registrations WHERE event_id=$E1")" = "$(echo -e "$M2\n$M3" | sort -n | paste -sd,)" ] && ok "Annulla libera il posto, Lombardo entra" || ko "posto liberato" "$(sql "SELECT GROUP_CONCAT(member_id) FROM event_registrations WHERE event_id=$E1")"
ics=$(curl -s -D - -b "$T/Lombardo" "$B/app/eventi/$E1/calendario.ics"); echo "$ics" | grep -qi "content-type: text/calendar" && echo "$ics" | grep -q "BEGIN:VEVENT" && echo "$ics" | grep -q "SUMMARY:Cena sociale" && echo "$ics" | grep -q 'LOCATION:Ristorante Da Mario · Via Roma 1\\, Torino (TO)' && ok "calendario .ics" || ko "ics" "$ics"

echo "== Chi partecipa (gestori)"
p=$(page a "$B/eventi/$E1"); echo "$p" | grep -q "Sudista Socio" && echo "$p" | grep -q "Lombardo Socio" && echo "$p" | grep -q "Scarica in Excel" && echo "$p" | grep -q "Posti esauriti" && ok "scheda evento: partecipanti, Excel, posti esauriti" || ko "partecipanti scheda" ""
curl -s -D "$T/xh" -o "$T/p.xlsx" -b "$T/a" "$B/eventi/$E1/partecipanti.xlsx"
grep -qi "spreadsheetml" "$T/xh" && grep -qi 'filename="partecipanti-cena-sociale.xlsx"' "$T/xh" && ok "Excel dell'evento" || ko "xlsx header" "$(cat $T/xh)"
"$PHP" -r '$z=new ZipArchive(); if($z->open($argv[1])!==true) exit(1); $x=$z->getFromName("xl/worksheets/sheet1.xml"); exit(str_contains($x,"Sudista") && str_contains($x,"Lombardo") && str_contains($x,"lombardo@eventi-prova.test") && str_contains($x,"Matricola") ? 0 : 1);' "$(cygpath -m $T/p.xlsx)" && ok "Excel con partecipanti e contatti" || ko "xlsx contenuto" ""
expect n "il responsabile Nord non scarica i partecipanti di tutti" 404 "$B/eventi/$E1/partecipanti.xlsx"
p=$(page a "$B/eventi/partecipanti"); echo "$p" | grep -q "<h1>Chi partecipa</h1>" && echo "$p" | grep -q "Cena sociale" && echo "$p" | grep -q "Riunione Nord" && echo "$p" | grep -q "Sudista Socio" && echo "$p" | grep -q "Aquilotto Socio" && echo "$p" | grep -q "3 partecipazioni" && echo "$p" | grep -q "href=\"/soci/$M2\"" && ok "Chi partecipa: tutti gli eventi, con link alla scheda del socio" || ko "chi partecipa" ""
p=$(page a "$B/eventi/partecipanti?evento=$E2"); echo "$p" | grep -q "Aquilotto Socio" && ! echo "$p" | grep -q "Sudista Socio" && echo "$p" | grep -q "1 partecipazione" && ok "filtro per evento" || ko "filtro evento" ""
p=$(page a "$B/eventi/partecipanti?q=lombardo"); echo "$p" | grep -q "Lombardo Socio" && ! echo "$p" | grep -q "Sudista Socio" && ok "ricerca per nome" || ko "ricerca" ""
p=$(page a "$B/eventi/partecipanti?q=zzz"); echo "$p" | grep -q "Nessuno con questi filtri" && ok "nessun risultato: messaggio chiaro" || ko "vuoto" ""
p=$(page a "$B/eventi/partecipanti?quando=passati"); echo "$p" | grep -q "Nessuna partecipazione a eventi passati" && ok "scheda Eventi passati vuota" || ko "passati vuoto" ""
curl -s -D "$T/xh2" -o "$T/chi.xlsx" -b "$T/a" "$B/eventi/partecipanti.xlsx?evento=$E1"
grep -qi 'filename="chi-partecipa-prossimi-eventi.xlsx"' "$T/xh2" && "$PHP" -r '$z=new ZipArchive(); if($z->open($argv[1])!==true) exit(1); $x=$z->getFromName("xl/worksheets/sheet1.xml"); exit(str_contains($x,"Sudista") && str_contains($x,"Cena sociale") && !str_contains($x,"Aquilotto") ? 0 : 1);' "$(cygpath -m $T/chi.xlsx)" && ok "Excel di Chi partecipa, con il filtro" || ko "xlsx chi partecipa" "$(cat $T/xh2)"
p=$(page n "$B/eventi/partecipanti"); echo "$p" | grep -q "Aquilotto Socio" && ! echo "$p" | grep -q "Sudista Socio" && ! echo "$p" | grep -q "Cena sociale" && ok "il responsabile Nord vede solo gli eventi del Nord" || ko "ambito chi partecipa" ""
p=$(page n "$B/eventi/partecipanti?evento=$E1"); ! echo "$p" | grep -q "Sudista Socio" && ok "il responsabile Nord non forza un evento fuori ambito" || ko "evento fuori ambito" ""
p=$(page a "$B/soci/$M3"); echo "$p" | grep -q "<h3>Eventi</h3>" && echo "$p" | grep -q "href=\"/eventi/$E1\">Cena sociale" && ok "scheda del socio: i suoi eventi" || ko "scheda socio eventi" ""
p=$(page a "$B/soci/$M4"); echo "$p" | grep -q "Non partecipa a nessun evento" && ok "scheda del socio senza eventi" || ko "scheda socio vuota" ""
p=$(postpage a "/eventi/$E1/modifica" "/eventi/$E1/modifica" -d "title=Cena sociale" -d "description=x" -d "starts_local=$FUT" -d capacity=1 -d target=all -d when=now); echo "$p" | grep -q "Partecipano già in 2: i posti non possono essere meno" && ok "posti sotto i partecipanti rifiutati" || ko "posti meno" ""
r=$(post a "/eventi/$E1" "/eventi/$E1/ritira"); [ "$(sql "SELECT status FROM events WHERE id=$E1")" = "published" ] && ok "con partecipanti non si ritira" || ko "ritira" ""
r=$(post a "/eventi/$E1" "/eventi/$E1/elimina"); [ "$(sql "SELECT COUNT(*) FROM events WHERE id=$E1")" = "1" ] && ok "con partecipanti non si elimina prima di annullare" || ko "elimina" ""
r=$(post a "/eventi/$E1/modifica" "/eventi/$E1/modifica" -d "title=Cena sociale" --data-urlencode $'description=Menu fisso.' -d "starts_local=$FUT" -d "ends_local=$FUTEND" -d "place_name=Ristorante Da Mario" -d capacity=3 -d "deadline_local=$DL" -d target=all -d when=now); [ "$(sql "SELECT capacity FROM events WHERE id=$E1")" = "3" ] && ok "modifica: posti aumentati" || ko "modifica" "$r"

echo "== Scadenza e annullamento"
sql "UPDATE events SET registration_deadline=UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE id=$E1"
r=$(answer Aquilotto $E1 partecipa ""); p=$(page Aquilotto "$B/app/eventi/$E1"); echo "$p" | grep -q "Il tempo per rispondere è scaduto" && ! echo "$p" | grep -q ">Partecipa</button>" && [ "$(sql "SELECT COUNT(*) FROM event_registrations WHERE event_id=$E1")" = "2" ] && ok "dopo la scadenza: niente tasto, nessuna riga in più" || ko "scadenza" ""
r=$(answer Sudista $E1 annulla ""); p=$(page Sudista "$B/app/eventi/$E1"); [ "$(sql "SELECT COUNT(*) FROM event_registrations WHERE event_id=$E1 AND member_id=$M2")" = "1" ] && echo "$p" | grep -q "scrivi a chi organizza" && echo "$p" | grep -q "✓ Partecipi" && ! echo "$p" | grep -q ">Annulla</button>" && ok "dopo la scadenza non si annulla (e glielo diciamo)" || ko "annulla scaduto" ""
r=$(post a "/eventi/$E1" "/eventi/$E1/annulla" -d "motivo="); [ "$(sql "SELECT IFNULL(cancelled_at,'-') FROM events WHERE id=$E1")" = "-" ] && ok "senza motivo non si annulla" || ko "motivo" ""
before=$(MAIL | grep -c "Oggetto: Annullato: Cena sociale")
r=$(post a "/eventi/$E1" "/eventi/$E1/annulla" -d "motivo=Maltempo"); after=$(MAIL | grep -c "Oggetto: Annullato: Cena sociale")
[ "$(sql "SELECT cancel_reason FROM events WHERE id=$E1")" = "Maltempo" ] && [ $((after-before)) = 2 ] && ok "annullato: email ai 2 partecipanti" || ko "annulla" "$before -> $after"
MAIL | tail -40 | grep -q "Motivo: Maltempo" && ok "l'email dice il motivo" || ko "motivo email" ""
p=$(page Sudista "$B/app/eventi/$E1"); echo "$p" | grep -q "Evento annullato" && echo "$p" | grep -q "Maltempo" && ! echo "$p" | grep -q "event-answer" && ok "app: annullato con motivo, niente tasto" || ko "app annullato" ""
page Sudista "$B/app/eventi" | grep -q "Annullato" && ok "app: etichetta Annullato in elenco" || ko "tag annullato" ""
! page a "$B/eventi/partecipanti" | grep -q "Cena sociale" && page a "$B/soci/$M2" | grep -q "Annullato" && ok "Chi partecipa esclude gli annullati, la scheda socio lo segna" || ko "annullato in chi partecipa" ""
r=$(loc a "$B/eventi/$E1/modifica"); [[ "$r" == *"/eventi/$E1" ]] && ok "annullato: non si modifica" || ko "modifica annullato" "$r"
p=$(page a "$B/eventi?vista=annullati"); echo "$p" | grep -q "Cena sociale" && ok "scheda Annullati" || ko "annullati" ""

echo "== Immagine, bozza, programmato"
r=$(postf a "/eventi/$E2/modifica" "/eventi/$E2/modifica" -F "title=Riunione Nord" -F "description=x" -F "starts_local=$FUT" -F target=unit -F target_unit_id=$NORD -F when=now -F "image=@$FIX/logo.png")
IMG=$(sql "SELECT image_path FROM events WHERE id=$E2"); [[ "$IMG" == events/t$TID/e$E2-*.jpg ]] && [ -f "$APP/storage/uploads/$IMG" ] && ok "immagine salvata" || ko "immagine" "$IMG"
expect Aquilotto "il socio del Nord vede l'immagine" 200 "$B/eventi/$E2/immagine/$(basename "$IMG")"
expect Sudista "il socio del Sud no" 404 "$B/eventi/$E2/immagine/$(basename "$IMG")"
r=$(post a "/eventi/$E3" "/eventi/$E3/pubblica"); expect Aquilotto "bozza pubblicata adesso: il socio la vede" 200 "$B/app/eventi/$E3"
r=$(post a "/eventi/$E3" "/eventi/$E3/ritira"); expect Aquilotto "ritirata (senza partecipanti): sparisce" 404 "$B/app/eventi/$E3"
sql "UPDATE events SET publish_at=UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id=$E4"; expect Aquilotto "programmato: arrivata l'ora, si vede" 200 "$B/app/eventi/$E4"
r=$(post a "/eventi/$E1" "/eventi/$E1/elimina"); [ "$(sql "SELECT COUNT(*) FROM events WHERE id=$E1")" = "0" ] && [ "$(sql "SELECT COUNT(*) FROM event_registrations WHERE event_id=$E1")" = "0" ] && ok "annullato: si elimina con le partecipazioni" || ko "elimina annullato" ""

echo "== Passati, struttura, moduli, isolamento"
r=$(answer Secondo $E4 partecipa "")
sql "UPDATE events SET starts_at=UTC_TIMESTAMP() - INTERVAL 2 DAY, ends_at=NULL WHERE id=$E4"
page a "$B/eventi?vista=passati" | grep -q "Programmato" && ! page Aquilotto "$B/app/eventi" | grep -q "Programmato" && ok "evento passato: tra i Passati, non più nell'app" || ko "passati" ""
p=$(page a "$B/eventi/partecipanti?quando=passati"); echo "$p" | grep -q "Secondo Socio" && ! page a "$B/eventi/partecipanti" | grep -q "Secondo Socio" && ok "Chi partecipa: l'evento finito passa tra gli Eventi passati" || ko "passati chi partecipa" ""
page a "$B/soci/$M4" | grep -q '<span class="tag">Passato</span>' && ok "scheda socio: evento passato segnato" || ko "passato scheda" ""
sql "INSERT INTO org_units (tenant_id, parent_id, depth, path, name, created_at, updated_at) VALUES ($TID,NULL,1,'','Centro',NOW(),NOW()); UPDATE org_units SET path=CONCAT('/',id,'/') WHERE tenant_id=$TID AND name='Centro'"
CEN=$(sql "SELECT id FROM org_units WHERE tenant_id=$TID AND name='Centro'"); E5=$(event a "Solo Centro" -d "starts_local=$FUT" -d target=unit -d target_unit_id=$CEN -d when=now)
r=$(post a /configurazione/unita "/configurazione/unita/$CEN/elimina"); [ "$(sql "SELECT COUNT(*) FROM org_units WHERE id=$CEN")" = "1" ] && ok "una sede con eventi non si elimina" || ko "elimina sede" ""
sql "INSERT INTO tenant_modules (tenant_id, module, enabled, updated_at) VALUES ($TID,'events',0,NOW()) ON DUPLICATE KEY UPDATE enabled=0"
r=$(loc a "$B/eventi"); [[ "$r" == *"/pannello" ]] && ok "modulo spento: gestione -> pannello" || ko "spento" "$r"
r=$(loc a "$B/eventi/partecipanti"); [[ "$r" == *"/pannello" ]] && ok "modulo spento: Chi partecipa -> pannello" || ko "spento chi" "$r"
expect Aquilotto "modulo spento: app 404" 404 "$B/app/eventi"
! page a "$B/pannello" | grep -q 'nav-label">Eventi<' && ! page Aquilotto "$B/app/profilo" | grep -q '/app/eventi"' && ! page a "$B/soci/$M4" | grep -q "<h3>Eventi</h3>" && ok "modulo spento: voci e sezione nella scheda sparite" || ko "voci" ""
sql "UPDATE tenant_modules SET enabled=1 WHERE tenant_id=$TID AND module='events'"
r=$(login p pizzaioli-italiani mario.rossi@pizzaioli.test 'MarioRossi2026!'); expect p "un'altra associazione: 404" 404 "$B/eventi/$E2"
expect p "un'altra associazione: niente Excel" 404 "$B/eventi/$E2/partecipanti.xlsx"
! page p "$B/eventi/partecipanti" | grep -q "Aquilotto" && ok "un'altra associazione: Chi partecipa non mostra i nostri" || ko "isolamento chi partecipa" ""
staff_login; expect staff "lo staff non vede gli eventi" 303 "$B/eventi"; expect staff "lo staff non vede Chi partecipa" 303 "$B/eventi/partecipanti"

echo "== Menu, schede e pannello (R46)"
p=$(page a "$B/pannello")
echo "$p" | grep -q '<p class="nav-group">Comunicazione</p>' && echo "$p" | grep -q '<p class="nav-group">Impostazioni</p>' && ! echo "$p" | grep -q 'Il mio accesso' && ok "menu: gruppi Comunicazione e Impostazioni" || ko "gruppi menu" ""
[ "$(echo "$p" | grep -o 'nav-label">[^<]*' | sed 's/nav-label">//' | paste -sd'|')" = "Pannello|Soci|News|Eventi|Associazione e tessera|Come è organizzata|Approvazione|Moduli|Amministratori" ] && ok "menu: voci nell'ordine giusto, niente sottopagine sparse" || ko "voci menu" "$(echo "$p" | grep -o 'nav-label">[^<]*' | sed 's/nav-label">//' | paste -sd'|')"
echo "$p" | grep -q 'href="/impostazioni/password" title="La mia password"' && ok "in alto: tasto La mia password" || ko "tasto password" ""
echo "$p" | grep -q "Tutto in ordine\|Da fare" && echo "$p" | grep -q "Prossimi eventi" && echo "$p" | grep -q "Riunione Nord" && echo "$p" | grep -q "Solo Centro" && echo "$p" | grep -q "Soci attivi" && ! echo "$p" | grep -q "Prossimamente" && ok "pannello: numeri, da fare, prossimi eventi" || ko "pannello" ""
sql "UPDATE tenants SET approval_mode='admins' WHERE id=$TID; UPDATE members SET status='pending' WHERE id=$M4"
p=$(page a "$B/pannello"); echo "$p" | grep -q 'class="nav-badge"' && echo "$p" | grep -q "1 nuovo socio aspetta l.#039;approvazione" && echo "$p" | grep -q 'kpi-card is-attention' && ok "pannello: richiesta da approvare in evidenza, numerino su Soci" || ko "da approvare" ""
sql "UPDATE tenants SET approval_mode='none' WHERE id=$TID; UPDATE members SET status='active' WHERE id=$M4"
p=$(page n "$B/pannello"); echo "$p" | grep -q "Riunione Nord" && ! echo "$p" | grep -q "Solo Centro" && ! echo "$p" | grep -q 'nav-group">Impostazioni' && echo "$p" | grep -q "sei responsabile" && ok "pannello del responsabile: solo il suo ambito, niente Impostazioni" || ko "pannello responsabile" ""
p=$(page a "$B/configurazione/unita"); echo "$p" | grep -q '<h1>Come è organizzata</h1>' && echo "$p" | grep -q 'class="page-tabs"' && echo "$p" | grep -q 'aria-current="page">Sedi e gruppi<' && echo "$p" | grep -q 'href="/configurazione/struttura">Livelli<' && echo "$p" | grep -q 'class="nav-item" href="/configurazione/unita" aria-current="page"' && ok "Come è organizzata: schede Sedi e gruppi, Categorie, Livelli" || ko "schede organizzazione" ""
p=$(page a "$B/configurazione/struttura"); echo "$p" | grep -q 'aria-current="page">Livelli<' && ok "scheda Livelli" || ko "livelli" ""
p=$(page a "$B/impostazioni/password"); echo "$p" | grep -q '<h1>Amministratori</h1>' && echo "$p" | grep -q 'aria-current="page">La mia password<' && echo "$p" | grep -q 'href="/impostazioni/amministratori">Chi amministra<' && ok "Amministratori: schede Chi amministra e La mia password" || ko "schede amministratori" ""
p=$(page n "$B/impostazioni/password"); echo "$p" | grep -q '<h1>La mia password</h1>' && ! echo "$p" | grep -q 'page-tabs' && ok "responsabile: La mia password senza schede" || ko "password responsabile" ""

if [ -n "$KEEP" ]; then
  E6=$(event a "Torneo di calcetto" -d "starts_local=$FUT" -d "ends_local=$FUTEND" -d "place_name=Palazzetto dello sport" -d "address=Corso Francia 12" -d "municipality_id=$(town Torino)" -d "municipality_label=Torino (TO)" -d capacity=20 -d "deadline_local=$DL" -d target=all -d when=now)
  r=$(answer Aquilotto $E6 partecipa ""); r=$(answer Sudista $E6 partecipa ""); r=$(answer Sudista $E5 partecipa "")
  E="/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe"
  shot(){ page $1 "$B$3" | sed "s#<head>#<head><base href=\"$B/\">#; s# autofocus##" > $S/$2.html; "$E" --headless --disable-gpu --hide-scrollbars --window-size=$5,$4 --virtual-time-budget=3000 --screenshot="$(cygpath -w $S/$2.png)" "file:///$(cygpath -m $S/$2.html)" 2>/dev/null; }
  shot a ev-chi /eventi/partecipanti 900 1200; shot a ev-socio "/soci/$M2" 1400 1200
  shot Sudista ev-app /app/eventi 1100 500; shot Sudista ev-read "/app/eventi/$E6" 1100 500
  echo "(dati tenuti: $SLUG)"; echo "Risultato: $PASS ok, $FAIL ko"; exit
fi
echo "== Pulizia"
drop_tenant
[ -z "$(sql "SELECT id FROM tenants WHERE slug='$SLUG'")" ] && [ "$(sql "SELECT COUNT(*) FROM events WHERE tenant_id=$TID")" = "0" ] && ok "associazione eliminata con gli eventi" || ko "pulizia" ""
[ ! -d "$APP/storage/uploads/events/t$TID" ] && ok "cartella immagini eventi cancellata" || ko "cartella" ""
echo; echo "Risultato: $PASS ok, $FAIL ko"; rm -rf "$T"
