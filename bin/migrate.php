<?php
declare(strict_types=1);

// Crea o aggiorna le tabelle del database.
// Uso:  php bin/migrate.php
// Esegue, in ordine, i file di database/migrations non ancora applicati.
// Un file già applicato non si modifica mai: per correggere si aggiunge un file nuovo.

use Assovia\Core\Database;
use Assovia\Core\Env;

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/src/bootstrap.php';

try {
    $pdo = Database::pdo();
} catch (PDOException $error) {
    // 1049 = il database non esiste ancora: si prova a crearlo.
    if ((int) ($error->errorInfo[1] ?? 0) !== 1049) {
        fwrite(STDERR, 'Connessione al database non riuscita: ' . $error->getMessage() . PHP_EOL);
        exit(1);
    }
    $name = Env::required('DB_DATABASE');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        fwrite(STDERR, 'Nome del database non valido: usa solo lettere, numeri e _' . PHP_EOL);
        exit(1);
    }
    Database::connect(false)->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "Database $name creato." . PHP_EOL;
    $pdo = Database::pdo();
}

$pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(190) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL
)');
$applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);

$files = glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [];
sort($files);
$count = 0;

foreach ($files as $file) {
    $version = basename($file, '.sql');
    if (in_array($version, $applied, true)) continue;

    // Toglie le righe di commento e separa le istruzioni sul punto e virgola a fine riga.
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file));
    $statements = array_filter(array_map('trim', preg_split('/;\s*$/m', (string) $sql) ?: []));

    try {
        foreach ($statements as $statement) $pdo->exec($statement);
    } catch (PDOException $error) {
        fwrite(STDERR, "Errore in $version: " . $error->getMessage() . PHP_EOL);
        fwrite(STDERR, 'Il file potrebbe essere stato applicato solo in parte: controlla il database prima di riprovare.' . PHP_EOL);
        exit(1);
    }
    $pdo->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)')
        ->execute([$version, Database::now()]);
    echo "Applicato: $version" . PHP_EOL;
    $count++;
}

echo $count === 0 ? 'Il database è già aggiornato.' . PHP_EOL : "Il database: $count file applicati." . PHP_EOL;
