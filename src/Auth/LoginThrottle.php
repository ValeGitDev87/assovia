<?php
declare(strict_types=1);

namespace Assovia\Auth;

use Assovia\Core\Database;
use PDO;

/**
 * Freno ai tentativi di accesso: dopo troppi errori dalla stessa coppia email + indirizzo IP,
 * il login resta bloccato per un po'. I conteggi stanno nella tabella login_attempts.
 */
final class LoginThrottle
{
    public const MAX_ATTEMPTS = 5;
    public const WINDOW_SECONDS = 900;

    private PDO $db;
    private string $key;

    public function __construct(string $email, ?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
        $this->key = hash('sha256', strtolower(trim($email)) . '|' . $ip);
    }

    /** Secondi di blocco rimanenti; 0 se il login è consentito. */
    public function blockedFor(): int
    {
        $row = $this->row();
        if ($row === null || empty($row['blocked_until'])) return 0;
        return max(0, (int) strtotime($row['blocked_until'] . ' UTC') - time());
    }

    /** Registra un tentativo fallito. Restituisce quanti tentativi restano prima del blocco. */
    public function recordFailure(): int
    {
        $now = time();
        $row = $this->row();
        $first = $row !== null ? (int) strtotime($row['first_failed_at'] . ' UTC') : 0;
        $insideWindow = $row !== null && ($now - $first) < self::WINDOW_SECONDS;

        $failures = $insideWindow ? (int) $row['failed_attempts'] + 1 : 1;
        $firstAt = $insideWindow ? $first : $now;
        $blockedUntil = $failures >= self::MAX_ATTEMPTS ? gmdate('Y-m-d H:i:s', $now + self::WINDOW_SECONDS) : null;
        $values = [$failures, gmdate('Y-m-d H:i:s', $firstAt), $blockedUntil, Database::now(), $this->key];

        if ($row !== null) {
            $this->db->prepare(
                'UPDATE login_attempts SET failed_attempts = ?, first_failed_at = ?, blocked_until = ?, updated_at = ?
                  WHERE attempt_key = ?'
            )->execute($values);
        } else {
            $this->db->prepare(
                'INSERT INTO login_attempts (failed_attempts, first_failed_at, blocked_until, updated_at, attempt_key)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute($values);
        }
        return max(0, self::MAX_ATTEMPTS - $failures);
    }

    public function reset(): void
    {
        $this->db->prepare('DELETE FROM login_attempts WHERE attempt_key = ?')->execute([$this->key]);
    }

    private function row(): ?array
    {
        $statement = $this->db->prepare(
            'SELECT failed_attempts, first_failed_at, blocked_until FROM login_attempts WHERE attempt_key = ?'
        );
        $statement->execute([$this->key]);
        return $statement->fetch() ?: null;
    }
}
