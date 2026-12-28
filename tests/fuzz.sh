#!/usr/bin/env bash
# Preparazione per il collaudo dei campi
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
SLUG=fuzz-prova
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
"$PHP" $APP/bin/create-tenant.php --name="Fuzz Prova" --email=capo@fuzz-prova.test --password='FuzzProva2026!' --demo >/dev/null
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
 ($TID,'nord@fuzz-prova.test','$HASH','Nino Nord','manager','unit',$NORD,NULL,'active',UTC_TIMESTAMP(),UTC_TIMESTAMP()),
 ($TID,'puglia@fuzz-prova.test','$HASH','Pia Puglia','manager','region',NULL,$(region Puglia),'active',UTC_TIMESTAMP(),UTC_TIMESTAMP())"
r=$(login a $SLUG capo@fuzz-prova.test 'FuzzProva2026!'); [[ "$r" == *"/pannello" ]] && ok "login amministratore" || ko "login" "$r"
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
sql "UPDATE members SET email=CONCAT(LOWER(last_name),'@fuzz-prova.test') WHERE id IN ($M2,$M3)"
[ -n "$M1" ] && [ -n "$M4" ] && [[ "$(loc Aquilotto "$B/app/eventi")" == "" ]] && ok "4 soci entrano nell'app" || ko "soci" "$M1 $M2 $M3 $M4"
FUT=$(date -d '+10 days' +%Y-%m-%dT10:00); FUTEND=$(date -d '+10 days' +%Y-%m-%dT13:00); DL=$(date -d '+8 days' +%Y-%m-%dT20:00); PUBL=$(date -d '+2 days' +%Y-%m-%dT09:00)
MAIL() { cat "$(ls -t $APP/storage/logs/mail-*.log | head -1)"; }

E1=$(post a /eventi/nuovo /eventi/nuovo -d "title=Cena" -d "description=x" -d "starts_local=$FUT" -d target=all -d when=now >/dev/null; sql "SELECT MAX(id) FROM events WHERE tenant_id=$TID")
post a /news/nuova /news/nuova -d "title=Notizia" -d "body=x" -d target=all -d when=now >/dev/null; N1=$(sql "SELECT MAX(id) FROM posts WHERE tenant_id=$TID")
login n $SLUG nord@fuzz-prova.test "Responsabile2026!" >/dev/null; staff_login
echo "TID=$TID M1=$M4 E1=$E1 N1=$N1 NORD=$NORD AQ=$AQ COOKIES=$T"

echo "== Collaudo dei campi (fuzz.php)"
J=$(cygpath -m "$T" 2>/dev/null || echo "$T")
out=$("$PHP" "$TESTS/fuzz.php" "$J" "$E1" "$N1" "$M4" "$NORD" 2>&1); echo "$out" | tail -30
echo "$out" | grep -q "^Nessun problema" && ok "nessun errore sui campi" || ko "collaudo dei campi" "vedi sopra"
echo; echo "Risultato: $PASS ok, $FAIL ko"
rm -rf "${T:?}"
