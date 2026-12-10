<?php
declare(strict_types=1);

// Unico punto di ingresso dell'applicazione: ogni richiesta passa da qui.

// Con il server di sviluppo di PHP (php -S) i file statici di /assets vengono serviti direttamente.
if (PHP_SAPI === 'cli-server') {
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (
        preg_match('#^/assets/[A-Za-z0-9_./-]+\.(?:css|js|map|png|jpg|svg|ico|woff2)$#', $path)
        && !str_contains($path, '..')
        && is_file(__DIR__ . $path)
    ) {
        return false;
    }
}

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/web.php';
require __DIR__ . '/src/routes.php';

Flight::start();
