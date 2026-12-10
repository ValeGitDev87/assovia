<?php
declare(strict_types=1);

namespace Assovia\Auth;

use Assovia\Core\Database;
use PDO;

/** Lettura e scrittura degli utenti: super admin, amministratori, responsabili, soci. */
final class UserRepository
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_MANAGER = 'manager';
    public const ROLE_MEMBER = 'member';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    /** Amministratori per associazione: il titolare più fino a 2 (R14). */
    public const MAX_ADMINS = 3;

    /** Un socio entra solo se la sua scheda è attiva (doc 03 §2): in attesa, sospeso, cessato restano fuori. */
    private const MEMBER_ACTIVE = "(u.role <> 'member' OR EXISTS (SELECT 1 FROM members ms WHERE ms.user_id = u.id AND ms.status = 'active'))";

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
    }

    /** Utente per il login dentro un'associazione: comprende la password cifrata e gli stati. */
    public function findForLogin(int $tenantId, string $email): ?array
    {
        $statement = $this->db->prepare(
            'SELECT u.id, u.password_hash, u.status, t.status AS tenant_status
               FROM users u
              INNER JOIN tenants t ON t.id = u.tenant_id
              WHERE u.tenant_id = ? AND u.email = ? AND u.is_platform_admin = 0 AND ' . self::MEMBER_ACTIVE
        );
        $statement->execute([$tenantId, $email]);
        return $statement->fetch() ?: null;
    }

    /** Come findForLogin, partendo dall'id (accesso del socio con la matricola). */
    public function findForLoginById(int $tenantId, int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT u.id, u.password_hash, u.status, t.status AS tenant_status
               FROM users u
              INNER JOIN tenants t ON t.id = u.tenant_id
              WHERE u.tenant_id = ? AND u.id = ? AND u.is_platform_admin = 0 AND ' . self::MEMBER_ACTIVE
        );
        $statement->execute([$tenantId, $id]);
        return $statement->fetch() ?: null;
    }

    /** Super admin per il login dell'area staff. */
    public function findPlatformAdminForLogin(string $email): ?array
    {
        $statement = $this->db->prepare(
            "SELECT u.id, u.password_hash, u.status, t.status AS tenant_status
               FROM users u
              INNER JOIN tenants t ON t.id = u.tenant_id
              WHERE u.email = ? AND u.is_platform_admin = 1 AND t.is_platform = 1"
        );
        $statement->execute([$email]);
        return $statement->fetch() ?: null;
    }

    /**
     * Utente attivo di un'associazione attiva, con i dati dell'associazione. Mai la password.
     * Riletto a ogni richiesta: se l'associazione viene disattivata, tutti escono subito (R17).
     */
    public function findActiveById(int $id): ?array
    {
        $statement = $this->db->prepare(
            "SELECT u.id, u.tenant_id, u.email, u.full_name, u.role, u.is_owner, u.is_platform_admin,
                    u.scope_type, u.scope_region_id, u.scope_unit_id,
                    t.name AS tenant_name, t.slug AS tenant_slug, t.brand_color, t.logo_path, t.card_template,
                    t.is_demo, t.is_platform, t.setup_step, t.setup_completed_at, t.approval_mode, u.must_change_password
               FROM users u
              INNER JOIN tenants t ON t.id = u.tenant_id
              WHERE u.id = ? AND u.status = 'active' AND t.status = 'active' AND u.password_hash IS NOT NULL AND " . self::MEMBER_ACTIVE
        );
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    public function emailExists(int $tenantId, string $email): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM users WHERE tenant_id = ? AND email = ?');
        $statement->execute([$tenantId, $email]);
        return (bool) $statement->fetchColumn();
    }

    public function idByEmail(int $tenantId, string $email): ?int
    {
        $statement = $this->db->prepare('SELECT id FROM users WHERE tenant_id = ? AND email = ?');
        $statement->execute([$tenantId, $email]);
        $id = $statement->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public function create(
        int $tenantId,
        ?string $email,
        ?string $passwordHash,
        string $fullName,
        string $role,
        bool $isOwner = false,
        bool $isPlatformAdmin = false,
    ): int {
        $now = Database::now();
        $statement = $this->db->prepare(
            'INSERT INTO users (tenant_id, email, password_hash, full_name, role, is_owner, is_platform_admin, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $tenantId, $email, $passwordHash, $fullName, $role,
            $isOwner ? 1 : 0, $isPlatformAdmin ? 1 : 0, self::STATUS_ACTIVE, $now, $now,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** Un utente dell'associazione indicata. Null se non è suo: per chi chiama "non esiste". */
    public function findInTenant(int $tenantId, int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, tenant_id, email, full_name, role, is_owner, status, password_hash IS NOT NULL AS has_password,
                    last_login_at, created_at
               FROM users WHERE tenant_id = ? AND id = ?'
        );
        $statement->execute([$tenantId, $id]);
        return $statement->fetch() ?: null;
    }

    /** Amministratori di un'associazione, titolare per primo. */
    public function admins(int $tenantId): array
    {
        $statement = $this->db->prepare(
            "SELECT id, email, full_name, is_owner, status, password_hash IS NOT NULL AS has_password, last_login_at, created_at
               FROM users WHERE tenant_id = ? AND role = 'admin'
              ORDER BY is_owner DESC, created_at"
        );
        $statement->execute([$tenantId]);
        return $statement->fetchAll();
    }

    public function setStatus(int $tenantId, int $id, string $status): void
    {
        $this->db->prepare('UPDATE users SET status = ?, updated_at = ? WHERE tenant_id = ? AND id = ? AND is_owner = 0')
            ->execute([$status, Database::now(), $tenantId, $id]);
    }

    /** Elimina un utente. Il titolare non si elimina mai: si elimina l'associazione. */
    public function delete(int $tenantId, int $id): void
    {
        $this->db->prepare('DELETE FROM users WHERE tenant_id = ? AND id = ? AND is_owner = 0')->execute([$tenantId, $id]);
    }

    public function updateEmailAndName(int $tenantId, int $id, ?string $email, string $fullName): void
    {
        $this->db->prepare('UPDATE users SET email = ?, full_name = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
            ->execute([$email, $fullName, Database::now(), $tenantId, $id]);
    }

    /** Password provvisoria consegnata a mano: al primo accesso va cambiata. */
    public function setTemporaryPassword(int $tenantId, int $id, string $passwordHash): void
    {
        $this->db->prepare('UPDATE users SET password_hash = ?, must_change_password = 1, updated_at = ? WHERE tenant_id = ? AND id = ?')
            ->execute([$passwordHash, Database::now(), $tenantId, $id]);
    }

    /** Elimina l'accesso di un socio (con i suoi codici di invito). */
    public function deleteMemberUser(int $tenantId, int $id): void
    {
        $this->db->prepare('DELETE FROM user_tokens WHERE tenant_id = ? AND user_id = ?')->execute([$tenantId, $id]);
        $this->db->prepare("DELETE FROM users WHERE tenant_id = ? AND id = ? AND role = 'member'")->execute([$tenantId, $id]);
    }

    public function recordLogin(int $id): void
    {
        $this->db->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([Database::now(), $id]);
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->db->prepare('UPDATE users SET password_hash = ?, must_change_password = 0, updated_at = ? WHERE id = ?')
            ->execute([$passwordHash, Database::now(), $id]);
    }
}
