<?php
declare(strict_types=1);

namespace Assovia\Auth;

use Assovia\Core\Database;
use PDO;

/**
 * Codici monouso per scegliere la password: invito (invite) e password dimenticata (reset).
 * Il codice in chiaro va solo nel link; nel database c'è la sua impronta (sha256).
 */
final class TokenRepository
{
    public const INVITE = 'invite';
    public const RESET = 'reset';

    public const INVITE_HOURS = 72;
    public const RESET_HOURS = 1;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
    }

    /** Crea un nuovo codice e annulla quelli precedenti dello stesso tipo. Restituisce il codice in chiaro. */
    public function issue(int $tenantId, int $userId, string $purpose): string
    {
        $hours = $purpose === self::INVITE ? self::INVITE_HOURS : self::RESET_HOURS;
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = Database::now();

        $this->db->prepare(
            'UPDATE user_tokens SET used_at = ? WHERE tenant_id = ? AND user_id = ? AND purpose = ? AND used_at IS NULL'
        )->execute([$now, $tenantId, $userId, $purpose]);
        $this->db->prepare(
            'INSERT INTO user_tokens (tenant_id, user_id, purpose, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$tenantId, $userId, $purpose, hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + $hours * 3600), $now]);
        return $token;
    }

    /** Codice ancora valido, con l'utente e la sua associazione. Null se scaduto, usato o inesistente. */
    public function findValid(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{40,64}$/', $token)) return null;
        $statement = $this->db->prepare(
            "SELECT k.id, k.tenant_id, k.user_id, k.purpose, u.full_name, u.email, t.name AS tenant_name, t.slug AS tenant_slug,
                    t.brand_color, t.logo_path, t.is_platform
               FROM user_tokens k
              INNER JOIN users u ON u.id = k.user_id AND u.tenant_id = k.tenant_id
              INNER JOIN tenants t ON t.id = k.tenant_id
              WHERE k.token_hash = ? AND k.used_at IS NULL AND k.expires_at > ?
                AND u.status = 'active' AND t.status = 'active'"
        );
        $statement->execute([hash('sha256', $token), Database::now()]);
        return $statement->fetch() ?: null;
    }

    public function markUsed(int $tenantId, int $id): void
    {
        $this->db->prepare('UPDATE user_tokens SET used_at = ? WHERE tenant_id = ? AND id = ?')
            ->execute([Database::now(), $tenantId, $id]);
    }
}
