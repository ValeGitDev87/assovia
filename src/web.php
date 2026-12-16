<?php
declare(strict_types=1);

// Avvio della parte web: HTTPS, intestazioni di sicurezza, sessione, pagine di errore.

use Assovia\Core\Config;
use Assovia\Core\Input;
use Assovia\Core\Logger;
use Assovia\Core\Session;
use Assovia\Core\View;

// In produzione si lavora solo in HTTPS. La destinazione viene da APP_URL, mai dall'indirizzo richiesto.
if (Config::isProduction() && !Session::isHttps()) {
    $appUrl = Config::appUrl();
    if (str_starts_with($appUrl, 'https://')) {
        header('Location: ' . $appUrl . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; "
    . "frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
header('Cache-Control: no-store');

// Tutto quello che arriva dai moduli e dagli indirizzi passa da qui prima di essere usato (R47).
Input::cleanRequest();

Session::start();
Session::enforceTimeout(Config::sessionTimeout());

Flight::map('notFound', static function (): void {
    View::send('error', [
        'title' => 'Pagina non trovata',
        'message' => 'L\'indirizzo richiesto non esiste.',
    ], 404);
});

Flight::map('error', static function (Throwable $error): void {
    Logger::critical('Errore non gestito', [
        'exception' => get_class($error),
        'message' => $error->getMessage(),
        'file' => $error->getFile(),
        'line' => $error->getLine(),
    ]);

    $database = $error instanceof PDOException;
    View::send('error', [
        'title' => $database ? 'Servizio non disponibile' : 'Errore interno',
        'message' => $database
            ? 'Il database non è raggiungibile. Riprova tra qualche minuto.'
            : 'Si è verificato un errore. Riprova tra qualche minuto.',
        'detail' => Config::debug() ? get_class($error) . ': ' . $error->getMessage() : '',
        'reference' => Logger::requestId(),
    ], $database ? 503 : 500);
});
