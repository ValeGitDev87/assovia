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
slogin() { local tok; tok=$(csrf "$1" /accesso-staff); loc "$1" -X POST "$B/accesso-staff" --data-urlencode "_csrf=$tok" -d "email=staff@assovia.test" --data-urlencode "password=$2"; }
chpw() { post staff /admin/password /admin/password --data-urlencode "current_password=$1" --data-urlencode "password=$2" --data-urlencode "password_confirm=$3"; }
OLD='StaffProva2026!'; NEW='UnaNuovaFrase2026'
echo "== Password dello staff"
expect anon "senza accesso -> redirect" 303 "$B/admin/password"
r=$(login owner pizzaioli-italiani mario.rossi@pizzaioli.test 'MarioRossi2026!'); expect owner "il titolare di un'associazione non entra" 403 "$B/admin/password"
r=$(slogin staff "$OLD"); [[ "$r" == *"/admin/associazioni" ]] && ok "login staff" || ko "login staff" "$r"
page staff "$B/admin/associazioni" | grep -q 'href="/admin/password"' && ok "voce nel menu" || ko "voce menu" ""
expect staff "pagina" 200 "$B/admin/password"
tok=$(csrf staff /admin/password); expect staff "senza CSRF rifiutato" 422 -X POST "$B/admin/password" --data-urlencode "_csrf=x" --data-urlencode "current_password=$OLD" --data-urlencode "password=$NEW" --data-urlencode "password_confirm=$NEW"
tok=$(csrf staff /admin/password); out=$(page staff -X POST "$B/admin/password" --data-urlencode "_csrf=$tok" --data-urlencode "current_password=sbagliata" --data-urlencode "password=$NEW" --data-urlencode "password_confirm=$NEW"); echo "$out" | grep -q "attuale non è corretta. Tentativi rimasti: 4" && ok "password attuale sbagliata, tentativi contati" || ko "attuale sbagliata" ""
tok=$(csrf staff /admin/password); out=$(page staff -X POST "$B/admin/password" --data-urlencode "_csrf=$tok" --data-urlencode "current_password=$OLD" --data-urlencode "password=corta" --data-urlencode "password_confirm=corta"); echo "$out" | grep -q "almeno 10" && ok "troppo corta" || ko "corta" ""
tok=$(csrf staff /admin/password); out=$(page staff -X POST "$B/admin/password" --data-urlencode "_csrf=$tok" --data-urlencode "current_password=$OLD" --data-urlencode "password=$NEW" --data-urlencode "password_confirm=${NEW}x"); echo "$out" | grep -q "non sono uguali" && ok "conferma diversa" || ko "conferma" ""
r=$(chpw "$OLD" "$NEW" "$NEW"); [[ "$r" == *"/admin/password" ]] && ok "password cambiata" || ko "cambio" "$r"
page staff "$B/admin/password" | grep -q "Password cambiata" && ok "messaggio di conferma" || ko "messaggio" ""
expect staff "sessione ancora valida dopo il cambio" 200 "$B/admin/associazioni"
r=$(slogin s2 "$OLD"); [[ "$r" == *"/admin/associazioni" ]] && ko "la vecchia entra ancora" "$r" || ok "la vecchia non entra più"
r=$(slogin s3 "$NEW"); [[ "$r" == *"/admin/associazioni" ]] && ok "la nuova entra" || ko "nuova" "$r"
r=$(post s3 /admin/password /admin/password --data-urlencode "current_password=$NEW" --data-urlencode "password=$OLD" --data-urlencode "password_confirm=$OLD"); [[ "$r" == *"/admin/password" ]] && ok "rimessa la password di prova" || ko "ripristino" "$r"
r=$(slogin s4 "$OLD"); for i in 1 2 3 4 5; do tok=$(csrf s4 /admin/password); out=$(page s4 -X POST "$B/admin/password" --data-urlencode "_csrf=$tok" --data-urlencode "current_password=no$i" --data-urlencode "password=$NEW" --data-urlencode "password_confirm=$NEW"); done; echo "$out" | grep -q "Troppi tentativi" && ok "bloccato dopo 5 errori" || ko "blocco" ""
tok=$(csrf s4 /admin/password); out=$(page s4 -X POST "$B/admin/password" --data-urlencode "_csrf=$tok" --data-urlencode "current_password=$OLD" --data-urlencode "password=$NEW" --data-urlencode "password_confirm=$NEW"); echo "$out" | grep -q "Troppi tentativi" && ok "bloccato anche con quella giusta" || ko "blocco giusta" ""
sql "DELETE FROM login_attempts"
grep -rq "$NEW" $APP/storage/logs/ && ko "password nei log" "" || ok "password non nei log"
MAIL() { cat "$(ls -t $APP/storage/logs/mail-*.log | head -1)"; }
lastlink() { MAIL | grep -o "http://127.0.0.1:8765/password/[A-Za-z0-9_-]*" | tail -1; }
setpw() { # jar link password
  local tok; tok=$(page "$1" "$2" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//'); loc "$1" -X POST "$2" --data-urlencode "_csrf=$tok" --data-urlencode "password=$3" --data-urlencode "password_confirm=$3"; }
MOLD='MarioRossi2026!'; MNEW='MarioNuova2026xx'
echo "== Password di amministratori e titolare"
page owner "$B/pannello" | grep -q 'href="/impostazioni/password"' && ok "voce nel menu del titolare" || ko "menu titolare" ""
p=$(page owner "$B/configurazione/soci"); echo "$p" | grep -q 'aria-current="page">Categorie e matricola<' && echo "$p" | grep -q '<h1>Come è organizzata</h1>' && ok "Come è organizzata: scheda Categorie e matricola" || ko "menu rinominato" ""
expect owner "pagina del titolare" 200 "$B/impostazioni/password"
expect staff "lo staff non apre la pagina delle associazioni" 303 "$B/impostazioni/password"
r=$(post owner /impostazioni/password /impostazioni/password --data-urlencode "current_password=$MOLD" --data-urlencode "password=$MNEW" --data-urlencode "password_confirm=$MNEW"); [[ "$r" == *"/impostazioni/password" ]] && ok "titolare cambia la password" || ko "cambio titolare" "$r"
r=$(login m2 pizzaioli-italiani mario.rossi@pizzaioli.test "$MNEW"); [[ "$r" == *"/pannello" ]] && ok "titolare entra con la nuova" || ko "nuova titolare" "$r"
r=$(post m2 /impostazioni/password /impostazioni/password --data-urlencode "current_password=$MNEW" --data-urlencode "password=$MOLD" --data-urlencode "password_confirm=$MOLD"); [[ "$r" == *"/impostazioni/password" ]] && ok "rimessa quella di prova" || ko "ripristino titolare" "$r"
# Luigi: amministratore aggiunto dal titolare
r=$(post owner /impostazioni/amministratori /impostazioni/amministratori --data-urlencode "full_name=Luigi Bianchi" --data-urlencode "email=luigi@pizzaioli.test")
luigi=$(sql "select id from users where email='luigi@pizzaioli.test'")
page owner "$B/impostazioni/amministratori" | grep -q "/impostazioni/amministratori/$luigi/password" && ko "nuova password prima dell'invito accettato" "" || ok "senza invito accettato niente 'Nuova password'"
r=$(setpw l1 "$(lastlink)" 'LuigiPrimo2026'); ok "Luigi sceglie la password"
page owner "$B/impostazioni/amministratori" | grep -q "/impostazioni/amministratori/$luigi/password" && ok "pulsante Nuova password per Luigi" || ko "pulsante luigi" ""
before=$(MAIL | grep -c "Oggetto: Nuova password per Pizzaioli")
r=$(post owner /impostazioni/amministratori "/impostazioni/amministratori/$luigi/password"); [[ "$r" == *"/impostazioni/amministratori" ]] && ok "titolare manda il link a Luigi" || ko "reset luigi" "$r"
after=$(MAIL | grep -c "Oggetto: Nuova password per Pizzaioli"); [ $((after-before)) = 1 ] && ok "email partita" || ko "email" "$before -> $after"
page owner "$B/impostazioni/amministratori" | grep -q "/password/" && ko "il link si vede a schermo" "" || ok "il titolare non vede il link"
r=$(login l2 pizzaioli-italiani luigi@pizzaioli.test 'LuigiPrimo2026'); [[ "$r" == *"/pannello" ]] && ok "la vecchia resta valida finché non la cambia" || ko "vecchia luigi" "$r"
r=$(setpw l3 "$(lastlink)" 'LuigiSecondo2026'); r=$(login l4 pizzaioli-italiani luigi@pizzaioli.test 'LuigiSecondo2026'); [[ "$r" == *"/pannello" ]] && ok "Luigi entra con quella scelta dal link" || ko "nuova luigi" "$r"
page l4 "$B/pannello" | grep -q 'href="/impostazioni/password"' && ok "anche Luigi ha La mia password" || ko "menu luigi" ""
tok=$(csrf l4 /impostazioni/amministratori); expect l4 "un amministratore non titolare non manda link" 403 -X POST "$B/impostazioni/amministratori/2/password" --data-urlencode "_csrf=$tok"
echo "== Staff manda il link"
before=$(MAIL | grep -c "A: Mario Rossi <mario.rossi@pizzaioli.test>")
pid=$(sql "select id from tenants where slug='pizzaioli-italiani'")
r=$(slogin st "$OLD"); r=$(post st "/admin/associazioni/$pid" "/admin/associazioni/$pid/amministratori/2/password"); [[ "$r" == *"/admin/associazioni/$pid" ]] && ok "staff manda il link al titolare" || ko "staff reset" "$r"
after=$(MAIL | grep -c "A: Mario Rossi <mario.rossi@pizzaioli.test>"); [ $((after-before)) = 1 ] && ok "email al titolare partita" || ko "email titolare" "$before -> $after"
page st "$B/admin/associazioni/$pid" | grep -q "/password/" && ko "lo staff vede il link" "" || ok "lo staff non vede il link"
tok=$(csrf st "/admin/associazioni/$pid"); expect st "titolare non si elimina comunque" 404 -X POST "$B/admin/associazioni/$pid/amministratori/2/elimina" --data-urlencode "_csrf=$tok"
r=$(post owner /impostazioni/amministratori "/impostazioni/amministratori/$luigi/elimina")
sql "DELETE FROM login_attempts"
echo; echo "Risultato: $PASS ok, $FAIL ko"; rm -rf "$T"
