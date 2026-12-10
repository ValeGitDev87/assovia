<?php
declare(strict_types=1);

// Chiave di cifratura (APP_KEY) per il file .env.
// Uso:  php bin/generate-key.php            mostra una nuova chiave
//       php bin/generate-key.php --write    la scrive nel file .env, solo se APP_KEY manca o è vuota
// Una chiave già presente non viene mai sostituita: cambiarla renderebbe illeggibili le credenziali salvate.

use Assovia\Core\Crypto;

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/src/bootstrap.php';

if (!in_array('--write', $argv, true)) {
    echo Crypto::generateKey() . PHP_EOL;
    exit(0);
}

$file = dirname(__DIR__) . '/.env';
if (!is_file($file) || !is_writable($file)) {
    fwrite(STDERR, 'File .env non trovato o non scrivibile.' . PHP_EOL);
    exit(1);
}

$content = (string) file_get_contents($file);
if (preg_match('/^APP_KEY=\S+/m', $content)) {
    echo 'APP_KEY è già presente: non la cambio.' . PHP_EOL;
    exit(0);
}

$line = 'APP_KEY=' . Crypto::generateKey();
$content = preg_match('/^APP_KEY=\s*$/m', $content)
    ? (string) preg_replace('/^APP_KEY=\s*$/m', $line, $content, 1)
    : rtrim($content) . PHP_EOL . PHP_EOL . '# Chiave di cifratura dei dati riservati. Non cambiarla.' . PHP_EOL . $line . PHP_EOL;
file_put_contents($file, $content, LOCK_EX);
echo 'APP_KEY scritta nel file .env.' . PHP_EOL;
