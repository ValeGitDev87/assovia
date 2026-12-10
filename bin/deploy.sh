#!/usr/bin/env bash
# Aggiorna il sito sul server: scarica il codice da GitHub, pubblica i file statici, aggiorna il database.
# Va lanciato sul server:  bash ~/assovia-app/bin/deploy.sh   (dal PC: ssh assovia 'bash ~/assovia-app/bin/deploy.sh')
#
# Il codice sta in ~/assovia-app, non raggiungibile dal web; nella cartella pubblica (httpdocs di Plesk)
# ci sono solo index.php e .htaccess, che passano tutto all'applicazione, e la copia di assets.
set -euo pipefail

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
WEB_DIR="${ASSOVIA_WEB_DIR:-$HOME/httpdocs}"
# Sul server il comando "php" è una versione vecchia: si usa sempre PHP 8.5 di Plesk.
PHP="${ASSOVIA_PHP:-/opt/plesk/php/8.5/bin/php}"
cd "$APP_DIR"

# Primo giro: scarica il codice e riparte da capo, così i passi successivi sono quelli
# della versione appena scaricata e non di quella vecchia già in esecuzione.
if [ "${1:-}" != "--dopo-il-pull" ]; then
  git pull --ff-only
  exec bash "$APP_DIR/bin/deploy.sh" --dopo-il-pull
fi

# Cartella pubblica: ingresso, regole e file statici.
mkdir -p "$WEB_DIR/assets"
cp "$APP_DIR/public/index.php" "$WEB_DIR/index.php"
cp "$APP_DIR/public/.htaccess" "$WEB_DIR/.htaccess"
rsync -a --delete "$APP_DIR/assets/" "$WEB_DIR/assets/"
# La pagina di benvenuto di Plesk non serve più.
rm -f "$WEB_DIR/index.html"

mkdir -p "$APP_DIR/storage/logs" "$APP_DIR/storage/uploads"

# Crea la chiave di cifratura solo se manca: una chiave esistente non viene mai sostituita.
"$PHP" bin/generate-key.php --write

"$PHP" bin/migrate.php

echo "Versione pubblicata: $(git log -1 --format='%h %s')"
