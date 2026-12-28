# Impostazioni comuni delle prove, lette da ogni script con: source "$(dirname "$0")/env.sh"
# Le credenziali del database si leggono dal file .env del progetto: qui non c'è nessun segreto.
TESTS="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP="$(cd "$TESTS/.." && pwd)"
S="$TESTS/out"            # pagine e immagini prodotte dalle prove (non va in git)
FIX="$TESTS/fixtures"     # file di prova: logo.png e notimage.png
mkdir -p "$S"

# Programmi: si possono cambiare con le variabili ASSOVIA_TEST_PHP e ASSOVIA_TEST_MARIADB.
if [ -n "$ASSOVIA_TEST_PHP" ]; then PHP="$ASSOVIA_TEST_PHP"
elif [ -x /c/php85/php.exe ]; then PHP=/c/php85/php.exe
else PHP=php; fi
if [ -n "$ASSOVIA_TEST_MARIADB" ]; then MARIADB="$ASSOVIA_TEST_MARIADB"
elif [ -x /c/mariadb1011/bin/mariadb.exe ]; then MARIADB=/c/mariadb1011/bin/mariadb.exe
else MARIADB=mariadb; fi

envval() { sed -n "s/^$1=//p" "$APP/.env" | tail -1 | tr -d '\r' | sed "s/^[\"']//; s/[\"']\$//"; }
DB_HOST_T=$(envval DB_HOST); DB_PORT_T=$(envval DB_PORT); DB_NAME_T=$(envval DB_DATABASE); DB_USER_T=$(envval DB_USERNAME)
sql() { MYSQL_PWD="$(envval DB_PASSWORD)" "$MARIADB" -h"${DB_HOST_T:-127.0.0.1}" -P"${DB_PORT_T:-3306}" -u"$DB_USER_T" -N -e "$1" "$DB_NAME_T"; }
