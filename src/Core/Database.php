<?php
declare(strict_types=1);

namespace Assovia\Core;

use PDO;

/** Connessione al database, aperta una sola volta per richiesta. */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        return self::$pdo ??= self::connect();
    }

    /**
     * Apre una nuova connessione. Con $withDatabase = false si collega al solo server:
     * serve allo script di installazione per creare il database se non esiste.
     */
    public static function connect(bool $withDatabase = true): PDO
    {
        // DB_DSN è facoltativo: permette un collegamento particolare (es. socket) senza cambiare codice.
        $dsn = Env::get('DB_DSN');
        if ($dsn === '') {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;charset=utf8mb4',
                Env::get('DB_HOST', '127.0.0.1'),
                Env::int('DB_PORT', 3306)
            );
            if ($withDatabase) $dsn .= ';dbname=' . Env::required('DB_DATABASE');
        }

        $pdo = new PDO($dsn, Env::get('DB_USERNAME'), Env::get('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // SQLite (usato solo per le prove sul proprio computer) applica i vincoli tra tabelle solo se richiesto.
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    /** Data e ora corrente in UTC, nel formato usato in tutte le tabelle. */
    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
