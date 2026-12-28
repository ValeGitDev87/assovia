#!/usr/bin/env bash
# Prova dei flussi della base ASSOVIA sul server locale.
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
login() { # jar slug email password
  local tok; tok=$(csrf "$1" "/a/$2"); loc "$1" -X POST "$B/a/$2" --data-urlencode "_csrf=$tok" --data-urlencode "email=$3" --data-urlencode "password=$4"; }
post() { # jar path-for-csrf action [data...]
  local tok; tok=$(csrf "$1" "$2"); loc "$1" -X POST "$B$3" --data-urlencode "_csrf=$tok" "${@:4}"; }

echo "== Pagine pubbliche"
expect anon "home" 200 "$B/"
expect anon "health" 200 "$B/health"
expect anon "login associazione" 200 "$B/a/pizzaioli-italiani"
expect anon "associazione inesistente" 404 "$B/a/non-esiste"
expect anon "pannello senza login -> redirect" 303 "$B/pannello"
expect anon "file .env non raggiungibile" 404 "$B/.env"
page anon "$B/a/pizzaioli-italiani" | grep -q "Pizzaioli Italiani" && ok "marchio dell'associazione nel login" || ko "marchio nel login" ""

echo "== Titolare"
r=$(login owner pizzaioli-italiani mario.rossi@pizzaioli.test 'MarioRossi2026!'); [[ "$r" == *"/pannello" ]] && ok "login titolare -> pannello" || ko "login titolare" "$r"
page owner "$B/pannello" | grep -q "Ciao Mario" && ok "pannello mostra il nome" || ko "pannello" ""
expect owner "titolare non entra nell'area staff" 403 "$B/admin/associazioni"
expect owner "titolare non entra nell'area socio (redirect)" 303 "$B/app"
r=$(login bad pizzaioli-italiani mario.rossi@pizzaioli.test 'sbagliata'); page bad "$B/a/pizzaioli-italiani" >/dev/null
out=$(curl -s -b "$T/bad2" -c "$T/bad2" "$B/a/pizzaioli-italiani" | grep -o 'name="_csrf" value="[^"]*"' | sed 's/.*value="//;s/"$//'); msg=$(curl -s -b "$T/bad2" -c "$T/bad2" -X POST "$B/a/pizzaioli-italiani" --data-urlencode "_csrf=$out" -d "email=mario.rossi@pizzaioli.test&password=sbagliata")
echo "$msg" | grep -q "Tentativi rimasti" && ok "password sbagliata: messaggio con tentativi" || ko "password sbagliata" ""

echo "== Amministratori aggiunti dal titolare"
r=$(post owner /impostazioni/amministratori /impostazioni/amministratori --data-urlencode "full_name=Luigi Bianchi" --data-urlencode "email=luigi@pizzaioli.test"); [[ "$r" == *"/impostazioni/amministratori" ]] && ok "aggiunto Luigi" || ko "aggiunta admin" "$r"
page owner "$B/impostazioni/amministratori" | grep -q "/password/" && ok "link di invito mostrato una volta" || ko "link invito" ""
page owner "$B/impostazioni/amministratori" | grep -q "/password/" && ko "link invito ancora visibile" "" || ok "link invito non più visibile"
link=$(grep -o "http://127.0.0.1:8765/password/[A-Za-z0-9_-]*" "$(ls -t $APP/storage/logs/mail-*.log | head -1)" | tail -1)
tokpath=${link#http://127.0.0.1:8765}
expect luigi "pagina invito" 200 "$B$tokpath"
r=$(post luigi "$tokpath" "$tokpath" --data-urlencode "password=corta" --data-urlencode "password_confirm=corta"); [ -z "$r" ] && ok "password troppo corta rifiutata" || ko "password corta" "$r"
r=$(post luigi "$tokpath" "$tokpath" --data-urlencode "password=LuigiBianchi26" --data-urlencode "password_confirm=LuigiBianchi26"); [[ "$r" == *"/a/pizzaioli-italiani" ]] && ok "password scelta" || ko "scelta password" "$r"
expect luigi2 "link invito già usato" 410 "$B$tokpath"
r=$(login luigi pizzaioli-italiani luigi@pizzaioli.test LuigiBianchi26); [[ "$r" == *"/pannello" ]] && ok "login Luigi" || ko "login Luigi" "$r"
page luigi "$B/impostazioni/amministratori" | grep -q "Solo il titolare" && ok "Luigi vede gli amministratori ma non li gestisce" || ko "vista Luigi" ""
mario_id=$(sql "SELECT id FROM users WHERE email='mario.rossi@pizzaioli.test'")
luigi_id=$(sql "SELECT id FROM users WHERE email='luigi@pizzaioli.test'")
tok=$(csrf luigi /pannello); expect luigi "Luigi non può disattivare il titolare" 403 -X POST "$B/impostazioni/amministratori/$mario_id/disattiva" --data-urlencode "_csrf=$tok"
tok=$(csrf owner /pannello); expect owner "il titolare non può disattivare sé stesso" 404 -X POST "$B/impostazioni/amministratori/$mario_id/disattiva" --data-urlencode "_csrf=$tok"
expect owner "POST senza CSRF rifiutato (redirect con errore)" 303 -X POST "$B/impostazioni/amministratori/$luigi_id/disattiva"
page luigi "$B/pannello" | grep -q "Ciao Luigi" && ok "Luigi ancora attivo dopo POST senza CSRF" || ko "CSRF" ""
r=$(post owner /impostazioni/amministratori "/impostazioni/amministratori/$luigi_id/disattiva"); ok "titolare disattiva Luigi"
expect luigi "Luigi disattivato esce subito" 303 "$B/pannello"
r=$(post owner /impostazioni/amministratori "/impostazioni/amministratori/$luigi_id/riattiva"); ok "titolare riattiva Luigi"

echo "== Seconda associazione: isolamento"
"$PHP" $APP/bin/create-tenant.php --name="Bersaglieri Test" --email=capo@bersaglieri.test --password=Bersaglieri2026 >/dev/null
sql "UPDATE tenants SET setup_step=6, setup_completed_at=UTC_TIMESTAMP() WHERE slug='bersaglieri-test'"
r=$(login other bersaglieri-test capo@bersaglieri.test Bersaglieri2026); [[ "$r" == *"/pannello" ]] && ok "login titolare Bersaglieri" || ko "login Bersaglieri" "$r"
tok=$(csrf other /pannello); expect other "Bersaglieri non tocca Luigi dei Pizzaioli (404)" 404 -X POST "$B/impostazioni/amministratori/$luigi_id/elimina" --data-urlencode "_csrf=$tok"
page other "$B/impostazioni/amministratori" | grep -q "Luigi" && ko "Bersaglieri vede Luigi" "" || ok "Bersaglieri non vede gli amministratori dei Pizzaioli"
r=$(login cross pizzaioli-italiani capo@bersaglieri.test Bersaglieri2026); [[ "$r" == *"/pannello" ]] && ko "login incrociato riuscito" "$r" || ok "credenziali Bersaglieri non valgono sulla pagina Pizzaioli"

echo "== Super admin"
tok=$(csrf staff /accesso-staff); r=$(loc staff -X POST "$B/accesso-staff" --data-urlencode "_csrf=$tok" -d "email=staff@assovia.test" --data-urlencode "password=StaffProva2026!"); [[ "$r" == *"/admin/associazioni" ]] && ok "login staff" || ko "login staff" "$r"
page staff "$B/admin/associazioni" | grep -q "Pizzaioli Italiani" && ok "elenco associazioni" || ko "elenco" ""
expect staff "staff non entra nel pannello di un'associazione (redirect)" 303 "$B/pannello"
pid=$(sql "SELECT id FROM tenants WHERE slug='pizzaioli-italiani'")
expect staff "scheda associazione" 200 "$B/admin/associazioni/$pid"
r=$(post staff "/admin/associazioni/$pid" "/admin/associazioni/$pid/amministratori/$luigi_id/disattiva"); ok "staff disattiva Luigi"
page owner "$B/pannello" | grep -q "Ciao Mario" && ok "il titolare resta dentro (soci e titolare non toccati)" || ko "titolare" ""
tok=$(csrf staff "/admin/associazioni/$pid"); expect staff "staff non disattiva il titolare da solo (404)" 404 -X POST "$B/admin/associazioni/$pid/amministratori/$mario_id/disattiva" --data-urlencode "_csrf=$tok"
r=$(post staff "/admin/associazioni/$pid" "/admin/associazioni/$pid/disattiva"); ok "staff disattiva l'associazione"
expect owner "titolare fuori dopo disattivazione associazione" 303 "$B/pannello"
expect anon "pagina di accesso dell'associazione sospesa" 404 "$B/a/pizzaioli-italiani"
r=$(post staff "/admin/associazioni/$pid" "/admin/associazioni/$pid/riattiva"); ok "staff riattiva"
r=$(login owner pizzaioli-italiani mario.rossi@pizzaioli.test 'MarioRossi2026!'); [[ "$r" == *"/pannello" ]] && ok "titolare rientra dopo riattivazione" || ko "rientro" "$r"
tok=$(csrf staff /admin/associazioni/nuova); r=$(loc staff -X POST "$B/admin/associazioni/nuova" --data-urlencode "_csrf=$tok" --data-urlencode "name=Alpini d'Italia" --data-urlencode "owner_name=Anna Verdi" -d "owner_email=anna@alpini.test&is_demo=1")
[[ "$r" == *"/admin/associazioni/"* ]] && ok "staff crea associazione dal sito" || ko "creazione" "$r"
page staff "$r" | grep -q "La password non verrà più mostrata" && ok "password del titolare mostrata" || ko "password mostrata" ""
page staff "$r" | grep -q "La password non verrà più mostrata" && ko "password mostrata due volte" "" || ok "password non più mostrata"
bid=$(sql "SELECT id FROM tenants WHERE slug='bersaglieri-test'")
r=$(post staff "/admin/associazioni/$bid" "/admin/associazioni/$bid/elimina" -d "conferma=sbagliato"); expect anon "eliminazione senza ELIMINA non fatta" 200 "$B/a/bersaglieri-test"
r=$(post staff "/admin/associazioni/$bid" "/admin/associazioni/$bid/elimina" -d "conferma=ELIMINA"); expect anon "eliminazione con ELIMINA fatta" 404 "$B/a/bersaglieri-test"

echo "== Uscita"
r=$(post owner /pannello /esci); [[ "$r" == *"/a/pizzaioli-italiani" ]] && ok "uscita torna alla pagina dell'associazione" || ko "uscita" "$r"

echo; echo "Risultato: $PASS ok, $FAIL ko"
rm -rf "$T"
