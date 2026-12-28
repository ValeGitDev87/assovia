#!/usr/bin/env bash
# Esegue le prove sul server locale (http://127.0.0.1:8765) e riassume i risultati.
# Uso: bash tests/run.sh              tutte le prove
#      bash tests/run.sh news events  solo quelle indicate (base, staffpw, setup, members, news, events, fuzz)
source "$(dirname "$0")/env.sh"
SUITES=("$@"); [ ${#SUITES[@]} -eq 0 ] && SUITES=(base staffpw setup members news events fuzz)

if ! curl -s -o /dev/null --max-time 5 http://127.0.0.1:8765/; then
  echo "Il server locale non risponde: avvialo con  php -S 127.0.0.1:8765 index.php  dalla cartella del progetto."; exit 2
fi

summary=(); failed=0
for t in "${SUITES[@]}"; do
  script="$TESTS/test_$t.sh"; [ "$t" = fuzz ] && script="$TESTS/fuzz.sh"
  [ -f "$script" ] || { echo "Prova sconosciuta: $t"; failed=1; continue; }
  "$PHP" "$TESTS/reset.php" >/dev/null
  sql "DELETE FROM login_attempts"
  if [ "$t" = setup ]; then
    "$PHP" "$APP/bin/create-tenant.php" --name="Bersaglieri Prova" --email=capo@bersaglieri-prova.test --password='Bersaglieri2026!' --demo >/dev/null
  fi
  echo "########## $t"
  out=$(bash "$script" 2>&1); echo "$out"
  res=$(echo "$out" | grep "^Risultato:" | tail -1)
  summary+=("$(printf '%-8s %s' "$t" "${res:-nessun risultato}")")
  [[ "$res" == *", 0 ko" ]] || failed=1
done
"$PHP" "$TESTS/reset.php" >/dev/null

echo; echo "========== Riepilogo"; printf '%s\n' "${summary[@]}"
exit $failed
