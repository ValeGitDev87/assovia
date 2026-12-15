<?php
declare(strict_types=1);

namespace Assovia\Auth;

use Assovia\Core\Csrf;
use Assovia\Core\Database;
use Assovia\Core\Logger;

/**
 * Cambio della propria password da collegati (staff, amministratori, responsabili, soci).
 * Serve la password attuale; dopo 5 errori la funzione si blocca per 15 minuti, come l'accesso.
 */
final class PasswordChange
{
    public const MIN_LENGTH = 10;
    private const INVALID_REQUEST = 'Richiesta non valida. Ricarica la pagina e riprova.';

    /** Prova a cambiare la password. Restituisce il messaggio d'errore, oppure '' se è cambiata. */
    public static function attempt(array $user, string $current, string $password, string $confirm): string
    {
        $userId = (int) $user['id'];
        $statement = Database::pdo()->prepare('SELECT password_hash FROM users WHERE id = ? AND tenant_id = ?');
        $statement->execute([$userId, (int) $user['tenant_id']]);
        $hash = (string) $statement->fetchColumn();

        $throttle = new LoginThrottle('password-change|' . $userId);
        $blockedFor = $throttle->blockedFor();
        $wrongCurrent = static function () use ($throttle): string {
            $remaining = $throttle->recordFailure();
            return $remaining > 0
                ? 'La password attuale non è corretta. Tentativi rimasti: ' . $remaining . '.'
                : self::blocked(LoginThrottle::WINDOW_SECONDS);
        };

        $error = match (true) {
            !Csrf::isValidRequest() => self::INVALID_REQUEST,
            $blockedFor > 0 => self::blocked($blockedFor),
            $hash === '' || !password_verify($current, $hash) => $wrongCurrent(),
            mb_strlen($password) < self::MIN_LENGTH => 'La nuova password deve avere almeno ' . self::MIN_LENGTH . ' caratteri.',
            $password !== $confirm => 'Le due password nuove non sono uguali.',
            $password === $current => 'La nuova password deve essere diversa da quella attuale.',
            default => '',
        };
        if ($error !== '') return $error;

        $throttle->reset();
        (new UserRepository())->updatePasswordHash($userId, password_hash($password, PASSWORD_DEFAULT));
        session_regenerate_id(true);
        Logger::info('Password cambiata', ['tenant_id' => $user['tenant_id'], 'by_user_id' => $userId]);
        return '';
    }

    /** Legge i tre campi del modulo e prova a cambiare la password. */
    public static function fromPost(array $user): string
    {
        return self::attempt(
            $user,
            (string) ($_POST['current_password'] ?? ''),
            (string) ($_POST['password'] ?? ''),
            (string) ($_POST['password_confirm'] ?? ''),
        );
    }

    private static function blocked(int $seconds): string
    {
        return 'Troppi tentativi. Riprova tra ' . max(1, (int) ceil($seconds / 60)) . ' minuti.';
    }
}
