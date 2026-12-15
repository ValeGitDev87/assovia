<?php
declare(strict_types=1);

namespace Assovia\Core;

/** Impostazioni dell'applicazione, lette dal file .env. */
final class Config
{
    public static function appName(): string
    {
        return Env::get('APP_NAME', 'ASSOVIA');
    }

    public static function appUrl(): string
    {
        return rtrim(Env::get('APP_URL'), '/');
    }

    /** Email dell'assistenza ASSOVIA mostrata alle associazioni (facoltativa). */
    public static function supportEmail(): string
    {
        $email = trim(Env::get('SUPPORT_EMAIL', ''));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    public static function isProduction(): bool
    {
        return strtolower(Env::get('APP_ENV', 'production')) === 'production';
    }

    public static function debug(): bool
    {
        return Env::bool('APP_DEBUG', false);
    }

    public static function timezone(): string
    {
        return Env::get('APP_TIMEZONE', 'Europe/Rome');
    }

    public static function sessionName(): string
    {
        return Env::get('SESSION_NAME', 'ASSOVIASID');
    }

    /** Indirizzo completo da mettere nei link delle email (APP_URL + percorso). */
    public static function absoluteUrl(string $path): string
    {
        return self::appUrl() . '/' . ltrim($path, '/');
    }

    /** Secondi di inattività dopo i quali l'utente deve rifare il login. */
    public static function sessionTimeout(): int
    {
        return max(300, Env::int('SESSION_TIMEOUT', 3600));
    }
}
