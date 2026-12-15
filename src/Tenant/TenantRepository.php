<?php
declare(strict_types=1);

namespace Assovia\Tenant;

use Assovia\Core\Database;
use PDO;

/** Lettura e scrittura delle associazioni (tenant). */
final class TenantRepository
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    /** Tabelle con i dati di un'associazione, dalle più "figlie" alle più "madri": si cancellano in quest'ordine. */
    public const TENANT_TABLES = ['event_registrations', 'events', 'posts', 'user_tokens', 'member_history', 'member_field_values', 'members', 'users', 'member_fields', 'member_categories', 'tenant_modules', 'org_units', 'org_levels'];

    /** Tabelle ad albero: si cancella dal basso, altrimenti il legame con la riga madre blocca la cancellazione. */
    private const DELETE_ORDER = ['org_units' => ' ORDER BY depth DESC'];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
    }

    /** Associazione dal nome breve dell'indirizzo di accesso (/a/<slug>). Anche se sospesa: lo decide chi chiama. */
    public function findBySlug(string $slug): ?array
    {
        if (!preg_match('/^[a-z0-9-]{1,80}$/', $slug)) return null;
        $statement = $this->db->prepare(
            'SELECT id, name, slug, brand_color, logo_path, status, is_demo, is_platform FROM tenants WHERE slug = ? AND is_platform = 0'
        );
        $statement->execute([$slug]);
        return $statement->fetch() ?: null;
    }

    public function findById(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, name, slug, brand_color, logo_path, status, is_demo, is_platform, setup_step, setup_completed_at, structure_unlocked, created_at
               FROM tenants WHERE id = ?'
        );
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    /** L'associazione interna a cui appartiene lo staff della piattaforma. */
    public function findPlatform(): ?array
    {
        $row = $this->db->query('SELECT id, name, status FROM tenants WHERE is_platform = 1 ORDER BY id LIMIT 1')->fetch();
        return $row ?: null;
    }

    /**
     * Tutte le associazioni con titolare, amministratori, numero di soci e ultimo accesso.
     * Lettura trasversale: solo per l'area del super admin, che non vede mai i dati dei soci (R13, R21).
     */
    public function allForPlatformAdmin(): array
    {
        return $this->db->query(
            "SELECT t.id, t.name, t.slug, t.is_demo, t.status, t.created_at, t.setup_completed_at,
                    (SELECT o.full_name FROM users o WHERE o.tenant_id = t.id AND o.is_owner = 1 LIMIT 1) AS owner_name,
                    (SELECT o.email FROM users o WHERE o.tenant_id = t.id AND o.is_owner = 1 LIMIT 1) AS owner_email,
                    SUM(u.role = 'admin') AS admins_count,
                    SUM(u.role = 'manager') AS managers_count,
                    SUM(u.role = 'member') AS members_count,
                    MAX(CASE WHEN u.role IN ('admin', 'manager') THEN u.last_login_at END) AS last_login_at
               FROM tenants t
               LEFT JOIN users u ON u.tenant_id = t.id
              WHERE t.is_platform = 0
              GROUP BY t.id, t.name, t.slug, t.is_demo, t.status, t.created_at, t.setup_completed_at
              ORDER BY t.name"
        )->fetchAll();
    }

    public function slugExists(string $slug): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM tenants WHERE slug = ?');
        $statement->execute([$slug]);
        return (bool) $statement->fetchColumn();
    }

    /** Nome breve unico ricavato dal nome: minuscole, numeri e trattini, con un numero in coda se serve. */
    public function uniqueSlug(string $name): string
    {
        $ascii = (string) (function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT', $name) : $name);
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
        $base = substr($base !== '' ? $base : 'associazione', 0, 70);
        $slug = $base;
        for ($i = 2; $this->slugExists($slug); $i++) $slug = $base . '-' . $i;
        return $slug;
    }

    public function create(string $name, string $slug, bool $isDemo, bool $isPlatform = false): int
    {
        $now = Database::now();
        $statement = $this->db->prepare(
            'INSERT INTO tenants (name, slug, is_demo, is_platform, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([$name, $slug, $isDemo ? 1 : 0, $isPlatform ? 1 : 0, self::STATUS_ACTIVE, $now, $now]);
        return (int) $this->db->lastInsertId();
    }

    public function setStatus(int $id, string $status): void
    {
        $this->db->prepare('UPDATE tenants SET status = ?, updated_at = ? WHERE id = ? AND is_platform = 0')
            ->execute([$status, Database::now(), $id]);
    }

    /** Cancella per sempre un'associazione con tutti i suoi dati. Tutto insieme o niente. */
    public function delete(int $id): void
    {
        $logo = $this->findById($id)['logo_path'] ?? null;
        $this->db->beginTransaction();
        try {
            foreach (self::TENANT_TABLES as $table) {
                $this->db->prepare("DELETE FROM {$table} WHERE tenant_id = ?" . (self::DELETE_ORDER[$table] ?? ''))->execute([$id]);
            }
            $this->db->prepare('DELETE FROM tenants WHERE id = ? AND is_platform = 0')->execute([$id]);
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        LogoStore::remove($logo);
        \Assovia\Members\PhotoStore::removeTenant($id);
        \Assovia\Content\ContentImageStore::removeTenant($id);
    }
}
