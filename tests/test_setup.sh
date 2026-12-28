#!/usr/bin/env bash
# Prova della procedura guidata (doc 02 §4) sul server locale.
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
postf() { local tok; tok=$(csrf "$1" "$2"); loc "$1" -X POST "$B$3" -F "_csrf=$tok" "${@:4}"; }
SLUG=bersaglieri-prova

echo "== Accesso e blocco sulla procedura"
r=$(login a $SLUG capo@bersaglieri-prova.test 'Bersaglieri2026!'); [[ "$r" == *"/pannello" ]] && ok "login titolare" || ko "login" "$r"
r=$(loc a "$B/pannello"); [[ "$r" == *"/configurazione" ]] && ok "pannello -> configurazione" || ko "pannello redirect" "$r"
r=$(loc a "$B/impostazioni/amministratori"); [[ "$r" == *"/configurazione" ]] && ok "amministratori -> configurazione" || ko "admins redirect" "$r"
r=$(loc a "$B/configurazione"); [[ "$r" == *"/configurazione/associazione" ]] && ok "configurazione -> passo 1" || ko "start" "$r"
r=$(loc a "$B/configurazione/moduli"); [[ "$r" == *"/configurazione" ]] && ok "passo 6 non ancora raggiunto -> rimanda" || ko "salto passi" "$r"
p=$(page a "$B/configurazione/associazione")
echo "$p" | grep -q "Passo 1 di 6" && ok "passo 1 mostrato" || ko "passo 1" ""
echo "$p" | grep -q "tessera-modern" && echo "$p" | grep -q "tessera-essential" && ok "3 modelli di tessera in anteprima" || ko "modelli" ""
echo "$p" | grep -q "nav-label\">Configurazione<" && ok "menu: solo Configurazione" || ko "menu" ""

echo "== Passo 1: marchio"
r=$(postf a /configurazione/associazione /configurazione/associazione -F "name=Bersaglieri Prova" -F "brand_color=#zzz" -F "card_template=modern"); [ -z "$r" ] && ok "colore non valido rifiutato" || ko "colore" "$r"
r=$(postf a /configurazione/associazione /configurazione/associazione -F "name=Bersaglieri Prova" -F "brand_color=#c0392b" -F "card_template=modern" -F "logo=@$FIX/notimage.png"); [ -z "$r" ] && ok "file non immagine rifiutato" || ko "non immagine" "$r"
r=$(postf a /configurazione/associazione /configurazione/associazione -F "name=Associazione Bersaglieri Prova" -F "brand_color=#c0392b" -F "card_template=modern" -F "logo=@$FIX/logo.png"); [[ "$r" == *"/configurazione/struttura" ]] && ok "passo 1 salvato -> passo 2" || ko "passo 1" "$r"
row=$(sql "SELECT name, brand_color, card_template, logo_path, setup_step FROM tenants WHERE slug='$SLUG'"); echo "     $row"
[[ "$row" == *"#C0392B"*"modern"*"logos/t"* ]] && ok "nome, colore, modello e logo salvati" || ko "dati passo 1" "$row"
logo=$(echo "$row" | awk '{print $NF}' ); logo=$(sql "SELECT logo_path FROM tenants WHERE slug='$SLUG'")
expect anon "logo pubblico" 200 "$B/logo/$SLUG/${logo#logos/}"
expect anon "logo con nome sbagliato" 404 "$B/logo/$SLUG/t1-0000000000000000.png"
page anon "$B/a/$SLUG" | grep -q "/logo/$SLUG/" && ok "logo nella pagina di accesso" || ko "logo login" ""

echo "== Passo 2: livelli"
r=$(post a /configurazione/struttura /configurazione/struttura -d "preset=personalizzata" -d "level_name[]=" -d "level_name[]=Nucleo" -d "level_plural[]=" -d "level_plural[]=Nuclei"); [ -z "$r" ] && ok "righe vuote in mezzo rifiutate" || ko "buchi" "$r"
r=$(post a /configurazione/struttura /configurazione/struttura -d "preset=personalizzata" -d "level_name[]=Regione militare" -d "level_name[]=Sezione" -d "level_name[]=Nucleo" -d "level_plural[]=Regioni militari" -d "level_plural[]=Sezioni" -d "level_plural[]=Nuclei"); [[ "$r" == *"/configurazione/unita" ]] && ok "3 livelli personalizzati" || ko "personalizzata" "$r"
r=$(post a /configurazione/struttura /configurazione/struttura -d "preset=sezione-nucleo"); [[ "$r" == *"/configurazione/unita" ]] && ok "modello Sezione -> Nucleo" || ko "preset" "$r"
[ "$(sql "SELECT GROUP_CONCAT(l.name ORDER BY depth) FROM org_levels l JOIN tenants t ON t.id=l.tenant_id WHERE t.slug='$SLUG'")" = "Sezione,Nucleo" ] && ok "livelli salvati: Sezione,Nucleo" || ko "livelli" ""

echo "== Passo 3: unità"
p=$(page a "$B/configurazione/unita"); echo "$p" | grep -q "Inserisci i dati di prova" && ok "pulsante dati di prova (demo)" || ko "pulsante prova" ""
echo "$p" | grep -q "<title>Sezioni e nuclei" && ok "passo 3 si chiama Sezioni e nuclei" || ko "titolo dinamico" ""
echo "$p" | grep -q "+ Aggiungi sezione" && ok "pulsante + Aggiungi sezione" || ko "aggiungi sezione" ""
echo "$p" | grep -qi "unità" && ko "la parola unità compare ancora" "$(echo "$p" | grep -i -o ".\{30\}unità.\{30\}" | head -2)" || ok "nessuna parola unità nella pagina"
r=$(post a /configurazione/unita /configurazione/unita/prova); [[ "$r" == *"/configurazione/unita" ]] && ok "unità di prova create" || ko "prova" "$r"
[ "$(sql "SELECT COUNT(*) FROM org_units u JOIN tenants t ON t.id=u.tenant_id WHERE t.slug='$SLUG' AND is_sample=1")" = "7" ] && ok "7 unità di prova (3 sezioni, 4 nuclei)" || ko "conteggio prova" "$(sql "SELECT COUNT(*) FROM org_units")"
json=$(curl -s -b "$T/a" -H "Accept: application/json" "$B/geo/comuni?q=ostu"); echo "     $json"
[[ "$json" == *"Ostuni (BR)"* ]] && ok "ricerca comune" || ko "geo" "$json"
expect anon "ricerca comune senza login" 401 -H "Accept: application/json" "$B/geo/comuni?q=roma"
mid=$(sql "SELECT m.id FROM geo_municipalities m WHERE m.name='Torino'")
r=$(post a /configurazione/unita /configurazione/unita/aggiungi --data-urlencode "unit_name=Torino" -d "parent_id=0" -d "municipality_id=$mid" -d "municipality_label=Torino (TO)" -d "unit_code=S-10"); [[ "$r" == *"/configurazione/unita" ]] && ok "sezione Torino aggiunta" || ko "aggiungi" "$r"
r=$(post a /configurazione/unita /configurazione/unita/aggiungi --data-urlencode "unit_name=Torino" -d "parent_id=0"); [ -z "$r" ] && ok "doppione rifiutato" || ko "doppione" "$r"
tid=$(sql "SELECT u.id FROM org_units u JOIN tenants t ON t.id=u.tenant_id WHERE t.slug='$SLUG' AND u.name='Torino'")
r=$(post a /configurazione/unita /configurazione/unita/aggiungi --data-urlencode "unit_name=Moncalieri" -d "parent_id=$tid"); [[ "$r" == *"/configurazione/unita" ]] && ok "nucleo dentro Torino" || ko "nucleo" "$r"
nid=$(sql "SELECT u.id FROM org_units u JOIN tenants t ON t.id=u.tenant_id WHERE t.slug='$SLUG' AND u.name='Moncalieri'")
r=$(post a /configurazione/unita /configurazione/unita/aggiungi --data-urlencode "unit_name=Troppo giù" -d "parent_id=$nid"); [ -z "$r" ] && ok "niente unità sotto l'ultimo livello" || ko "profondità" "$r"
[ "$(sql "SELECT path FROM org_units WHERE id=$nid")" = "/$tid/$nid/" ] && ok "percorso dell'albero corretto" || ko "path" ""
page a "$B/configurazione/unita" | grep -q "+ Aggiungi nucleo in Torino" && ok "pulsante + Aggiungi nucleo in Torino" || ko "aggiungi nucleo" ""
r=$(post a /configurazione/unita "/configurazione/unita/$nid/modifica" --data-urlencode "unit_name=Moncalieri Centro" -d "unit_code=N-11"); [[ "$r" == *"/configurazione/unita" ]] && [ "$(sql "SELECT name FROM org_units WHERE id=$nid")" = "Moncalieri Centro" ] && ok "nucleo rinominato" || ko "modifica" "$r"
r=$(post a /configurazione/unita "/configurazione/unita/$nid/modifica" --data-urlencode "unit_name="); [ -z "$r" ] && ok "nome vuoto rifiutato in modifica" || ko "modifica vuota" "$r"
U=/configurazione/unita
det() { sql "SELECT CONCAT_WS('|',IFNULL(place_type,'-'),IFNULL(address,'-'),IFNULL(postal_code,'-'),IFNULL(opening_hours,'-'),IFNULL(phone,'-'),IFNULL(email,'-'),IFNULL(website,'-')) FROM org_units WHERE id=$nid"; }
ed() { post a $U "$U/$nid/modifica" --data-urlencode "unit_name=Moncalieri Centro" "$@"; }
[ "$(det)" = "-|-|-|-|-|-|-" ] && ok "dati facoltativi: tutti vuoti vanno bene" || ko "vuoti" "$(det)"
r=$(ed -d place_type=physical -d "address=Via Po 1" -d postal_code=10024 -d "opening_hours=mar 17-19" -d "phone=011 123456" -d "email=Info@Nucleo.test" -d "website=www.nucleo.test"); [ "$(det)" = "physical|Via Po 1|10024|mar 17-19|011 123456|info@nucleo.test|https://www.nucleo.test" ] && ok "sede fisica con tutti i dati" || ko "fisica" "$(det)"
p=$(page a "$B$U"); echo "$p" | grep -q "Via Po 1, 10024" && echo "$p" | grep -q 'href="https://www.nucleo.test"' && ok "indirizzo e sito nell'albero" || ko "albero dettagli" ""
for bad in postal_code=12 email=sbagliata phone=abcdefgh "website=javascript:alert(1)" "website=ftp://x.it"; do r=$(ed -d place_type=physical --data-urlencode "$bad"); [ -z "$r" ] && ok "rifiutato $bad" || ko "accettato $bad" "$r"; done
r=$(ed -d place_type=virtual -d "address=Via Po 1" -d "website=https://meet.nucleo.test/x"); [ "$(det)" = "virtual|-|-|-|-|-|https://meet.nucleo.test/x" ] && ok "virtuale: niente indirizzo, sito salvato" || ko "virtuale" "$(det)"
page a "$B$U" | grep -q ">Virtuale</span>" && ok "etichetta Virtuale" || ko "etichetta" ""
r=$(ed -d place_type=boh); [ "$(det)" = "-|-|-|-|-|-|-" ] && ok "tipo sconosciuto ignorato, campi svuotati" || ko "tipo" "$(det)"
printf 'nome;codice;dentro a;comune;provincia;tipo;indirizzo;cap;orari;telefono;email;sito web\nLatina;S-30;;Latina;LT;Fisica;Via Appia 2;00100;;;;latina.test\nOnline;;;;;virtuale;;;;;;\n' > "$T/det.csv"
r=$(postf a $U $U/importa -F "file=@$T/det.csv"); [ "$(sql "SELECT GROUP_CONCAT(CONCAT_WS('|',name,place_type,IFNULL(postal_code,'-'),IFNULL(website,'-')) ORDER BY name) FROM org_units WHERE name IN ('Latina','Online')")" = "Latina|physical|00100|https://latina.test,Online|virtual|-|-" ] && ok "dettagli dal file CSV" || ko "csv dettagli" "$r"
printf 'nome;codice;dentro a;comune;provincia;tipo\nRieti;;;;;boh\n' > "$T/bad.csv"
r=$(postf a $U $U/importa -F "file=@$T/bad.csv"); [ -z "$r" ] && ok "tipo sbagliato nel file rifiutato" || ko "csv tipo" "$r"
printf 'nome;codice;dentro a;comune;provincia\nBari;S-20;;Bari;BA\nMolfetta;N-21;Bari;Molfetta;BA\n' > "$T/ok.csv"
r=$(postf a /configurazione/unita /configurazione/unita/importa -F "file=@$T/ok.csv"); [[ "$r" == *"/configurazione/unita" ]] && ok "caricamento da file" || ko "csv" "$r"
printf 'nome;codice;dentro a;comune;provincia\nLecce;;;Lecce;LE\nX;;Inesistente;;\nY;;;Comune Finto;ZZ\n' > "$T/ko.csv"
out=$(page a -X POST "$B/configurazione/unita/importa" -F "_csrf=$(csrf a /configurazione/unita)" -F "file=@$T/ko.csv")
echo "$out" | grep -q "Riga 3" && echo "$out" | grep -q "Riga 4" && ok "file con errori: righe indicate" || ko "csv errori" ""
[ "$(sql "SELECT COUNT(*) FROM org_units WHERE name='Lecce'")" = "0" ] && ok "file con errori: niente caricato" || ko "csv parziale" ""
r=$(post a /configurazione/unita "/configurazione/unita/$tid/elimina"); [[ "$r" == *"/configurazione/unita" ]] && [ "$(sql "SELECT COUNT(*) FROM org_units WHERE id=$tid")" = "1" ] && ok "unità con figlie non si elimina" || ko "elimina piena" "$r"
r=$(post a /configurazione/struttura /configurazione/struttura -d "preset=sezione"); [ -z "$r" ] && ok "non si toglie un livello con unità" || ko "togli livello" "$r"
expect anon "modello CSV senza login" 303 "$B/configurazione/unita/modello.csv"
page a "$B/configurazione/unita/modello.csv" | grep -q "dentro a" && ok "modello CSV scaricabile" || ko "modello" ""
r=$(post a /configurazione/unita /configurazione/unita); [[ "$r" == *"/configurazione/soci" ]] && ok "passo 3 -> passo 4" || ko "avanti 3" "$r"

echo "== Passo 4: soci"
r=$(post a /configurazione/soci /configurazione/soci/campi -d "field_label=Grado" -d "field_type=choice" -d "field_options=Solo una"); [ -z "$r" ] && ok "elenco con una sola scelta rifiutato" || ko "scelte" "$r"
r=$(post a /configurazione/soci /configurazione/soci/campi -d "field_label=Grado" -d "field_type=choice" --data-urlencode $'field_options=Bersagliere\nCaporale\nSergente' -d "field_required=1"); [[ "$r" == *"/configurazione/soci" ]] && ok "campo Grado aggiunto" || ko "campo" "$r"
r=$(post a /configurazione/soci /configurazione/soci -d "categories=" -d "number_next=1"); [ -z "$r" ] && ok "senza categorie rifiutato" || ko "categorie vuote" "$r"
r=$(post a /configurazione/soci /configurazione/soci --data-urlencode $'categories=Effettivo\nAggregato\nOnorario\neffettivo' -d "number_prefix=BP-" -d "number_next=100"); [[ "$r" == *"/configurazione/approvazione" ]] && ok "passo 4 salvato" || ko "passo 4" "$r"
[ "$(sql "SELECT GROUP_CONCAT(c.name ORDER BY position) FROM member_categories c JOIN tenants t ON t.id=c.tenant_id WHERE t.slug='$SLUG'")" = "Effettivo,Aggregato,Onorario" ] && ok "categorie senza doppioni" || ko "categorie" ""

echo "== Passo 5 e 6"
r=$(post a /configurazione/approvazione /configurazione/approvazione -d "approval_mode=managers"); [[ "$r" == *"/configurazione/moduli" ]] && ok "passo 5 salvato" || ko "passo 5" "$r"
p=$(page a "$B/configurazione/moduli"); echo "$p" | grep -q "Avvia la demo" && echo "$p" | grep -q "Sezione → Nucleo" && ok "riepilogo e pulsante Avvia la demo" || ko "riepilogo" ""
r=$(post a /configurazione/moduli /configurazione/moduli -d "modules[]=card" -d "modules[]=news"); [[ "$r" == *"/pannello" ]] && ok "demo avviata -> pannello" || ko "fine" "$r"
[ "$(sql "SELECT GROUP_CONCAT(CONCAT(module,'=',enabled) ORDER BY module) FROM tenant_modules m JOIN tenants t ON t.id=m.tenant_id WHERE t.slug='$SLUG'")" = "card=1,events=0,news=1" ] && ok "moduli salvati" || ko "moduli" ""
p=$(page a "$B/pannello"); echo "$p" | grep -q "La demo è pronta" && ok "pannello raggiungibile" || ko "pannello" ""
echo "$p" | grep -q "Associazione e tessera" && echo "$p" | grep -q "Amministratori" && ok "menu Impostazioni completo" || ko "menu dopo" ""
r=$(post a /configurazione/approvazione /configurazione/approvazione -d "approval_mode=admins"); [[ "$r" == *"/configurazione/approvazione" ]] && ok "dopo la fine: salva e resta" || ko "salva dopo" "$r"

echo "== Isolamento tra associazioni"
r=$(login p pizzaioli-italiani mario.rossi@pizzaioli.test 'MarioRossi2026!')
r=$(post p /configurazione/unita "/configurazione/unita/$nid/elimina"); [ "$(sql "SELECT COUNT(*) FROM org_units WHERE id=$nid")" = "1" ] && ok "Pizzaioli non elimina un nucleo dei Bersaglieri" || ko "isolamento unità" "$r"
fid=$(sql "SELECT f.id FROM member_fields f JOIN tenants t ON t.id=f.tenant_id WHERE t.slug='$SLUG'")
tok=$(csrf p /configurazione/associazione); expect p "Pizzaioli non elimina un campo dei Bersaglieri (404)" 404 -X POST "$B/configurazione/soci/campi/$fid/elimina" --data-urlencode "_csrf=$tok"
r=$(post p /configurazione/unita /configurazione/unita/aggiungi --data-urlencode "unit_name=Intrusa" -d "parent_id=$tid"); [ "$(sql "SELECT COUNT(*) FROM org_units WHERE name='Intrusa'")" = "0" ] && ok "Pizzaioli non crea unità sotto i Bersaglieri" || ko "isolamento parent" "$r"

echo "== Eliminazione dell'associazione"
tok=$(csrf staff /accesso-staff); loc staff -X POST "$B/accesso-staff" --data-urlencode "_csrf=$tok" -d "email=staff@assovia.test" --data-urlencode "password=StaffProva2026!" >/dev/null
bid=$(sql "SELECT id FROM tenants WHERE slug='$SLUG'")
logofile=$APP/storage/uploads/$logo
tok=$(csrf staff "/admin/associazioni/$bid"); r=$(loc staff -X POST "$B/admin/associazioni/$bid/elimina" --data-urlencode "_csrf=$tok" -d "conferma=ELIMINA")
[ "$(sql "SELECT COUNT(*) FROM tenants WHERE id=$bid")" = "0" ] && ok "associazione eliminata con unità e impostazioni" || ko "eliminazione" "$r"
[ ! -f "$logofile" ] && ok "file del logo cancellato" || ko "logo rimasto" "$logofile"

echo; echo "Risultato: $PASS ok, $FAIL ko"
