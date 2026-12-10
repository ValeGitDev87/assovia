<?php
declare(strict_types=1);

namespace Assovia\Core;

/** Codice segreto che ogni modulo deve rimandare indietro: blocca invii fatti da altri siti. */
final class Csrf
{
    private const SESSION_KEY = 'csrf_token';
    public const FIELD = '_csrf';

    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY])) self::rotate();
        return (string) $_SESSION[self::SESSION_KEY];
    }

    public static function rotate(): void
    {
        $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
    }

    /** Controlla il codice arrivato con il modulo (o con l'intestazione X-CSRF-Token per le chiamate da script). */
    public static function isValidRequest(): bool
    {
        $provided = $_POST[self::FIELD] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $expected = $_SESSION[self::SESSION_KEY] ?? '';
        return is_string($provided) && $provided !== '' && is_string($expected) && $expected !== ''
            && hash_equals($expected, $provided);
    }

    /** Campo nascosto da inserire in ogni modulo. */
    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD . '" value="' . e(self::token()) . '">';
    }
}
