<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Core\Database;
use Assovia\Core\Logger;
use Flight;
use Throwable;

/** Controllo rapido: l'applicazione risponde? Il database è raggiungibile? */
final class HealthController
{
    public function show(): void
    {
        $database = true;
        try {
            Database::pdo()->query('SELECT 1');
        } catch (Throwable $error) {
            $database = false;
            Logger::error('Controllo database fallito', ['message' => $error->getMessage()]);
        }

        Flight::json([
            'ok' => $database,
            'app' => true,
            'database' => $database,
            'time' => gmdate('c'),
        ], $database ? 200 : 503);
    }
}
