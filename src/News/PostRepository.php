<?php
declare(strict_types=1);

namespace Assovia\News;

use Assovia\Core\Database;
use Assovia\Structure\Scope;
use PDO;

/**
 * News dell'associazione (doc 04 §2). Destinatari: tutta l'associazione, una regione,
 * oppure un'unità con tutto il suo ramo. Ogni lettura è filtrata per tenant_id e per ambito.
 */
final class PostRepository
{
    public const TARGET_ALL = 'all';
    public const TARGET_REGION = 'region';
    public const TARGET_UNIT = 'unit';
    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';
    public const PAGE_SIZE = 30;
    public const VIEWS = ['pubblicate' => 'Pubblicate', 'programmate' => 'Programmate', 'bozze' => 'Bozze'];

    private const COLUMNS = 'p.id, p.title, p.body, p.link_url, p.image_path, p.target_type, p.target_region_id, p.target_unit_id,
        p.status, p.publish_at, p.author_name, p.created_at, p.updated_at,
        r.name AS region_name, tu.name AS unit_name, tu.depth AS unit_depth, tu.path AS unit_path';
    private const JOINS = 'LEFT JOIN geo_regions r ON r.id = p.target_region_id LEFT JOIN org_units tu ON tu.id = p.target_unit_id';

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
    }

    /** Bozza, programmata (pubblicata con data futura) o pubblicata. */
    public static function stateOf(array $post): string
    {
        if ($post['status'] === self::DRAFT) return 'bozze';
        return $post['publish_at'] !== null && $post['publish_at'] > Database::now() ? 'programmate' : 'pubblicate';
    }

    /** @return array{rows:list<array>,total:int} */
    public function search(int $tenantId, Scope $scope, string $view, int $page): array
    {
        [$where, $params] = $this->where($tenantId, $scope);
        [$state, $stateParams] = $this->stateCondition($view);
        $order = $view === 'bozze' ? 'p.updated_at DESC' : ($view === 'programmate' ? 'p.publish_at ASC' : 'p.publish_at DESC');
        $count = $this->db->prepare("SELECT COUNT(*) FROM posts p " . self::JOINS . " WHERE $where AND $state");
        $count->execute([...$params, ...$stateParams]);
        $statement = $this->db->prepare(
            'SELECT ' . self::COLUMNS . " FROM posts p " . self::JOINS . " WHERE $where AND $state ORDER BY $order, p.id DESC LIMIT "
            . self::PAGE_SIZE . ' OFFSET ' . (max(1, $page) - 1) * self::PAGE_SIZE
        );
        $statement->execute([...$params, ...$stateParams]);
        return ['rows' => $statement->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }

    /** @return array<string,int> numero di news per scheda */
    public function counts(int $tenantId, Scope $scope): array
    {
        [$where, $params] = $this->where($tenantId, $scope);
        $statement = $this->db->prepare(
            "SELECT SUM(p.status = 'published' AND p.publish_at <= ?) AS pubblicate,
                    SUM(p.status = 'published' AND p.publish_at > ?) AS programmate,
                    SUM(p.status = 'draft') AS bozze
               FROM posts p " . self::JOINS . " WHERE $where"
        );
        $now = Database::now();
        $statement->execute([$now, $now, ...$params]);
        $row = $statement->fetch() ?: [];
        return array_map('intval', $row + ['pubblicate' => 0, 'programmate' => 0, 'bozze' => 0]);
    }

    /** News dentro l'ambito di chi gestisce, oppure null ("non esiste"). */
    public function find(int $tenantId, Scope $scope, int $id): ?array
    {
        [$where, $params] = $this->where($tenantId, $scope);
        $statement = $this->db->prepare('SELECT ' . self::COLUMNS . " FROM posts p " . self::JOINS . " WHERE $where AND p.id = ?");
        $statement->execute([...$params, $id]);
        return $statement->fetch() ?: null;
    }

    /**
     * News che un socio può leggere: pubblicate, già uscite, indirizzate a tutti, alla sua regione
     * o a un'unità che contiene la sua (la sua sede e quelle sopra).
     * @return list<array>
     */
    public function forMember(int $tenantId, ?string $unitPath, ?int $regionId, int $limit, int $offset = 0): array
    {
        [$where, $params] = $this->memberCondition($tenantId, $unitPath, $regionId);
        $statement = $this->db->prepare(
            'SELECT ' . self::COLUMNS . " FROM posts p " . self::JOINS . " WHERE $where ORDER BY p.publish_at DESC, p.id DESC LIMIT "
            . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
        $statement->execute($params);
        return $statement->fetchAll();
    }

    public function findForMember(int $tenantId, ?string $unitPath, ?int $regionId, int $id): ?array
    {
        [$where, $params] = $this->memberCondition($tenantId, $unitPath, $regionId);
        $statement = $this->db->prepare('SELECT ' . self::COLUMNS . " FROM posts p " . self::JOINS . " WHERE $where AND p.id = ?");
        $statement->execute([...$params, $id]);
        return $statement->fetch() ?: null;
    }

    /** @param array{title:string,body:string,link_url:?string,target_type:string,target_region_id:?int,target_unit_id:?int,status:string,publish_at:?string} $data */
    public function create(int $tenantId, array $data, array $author): int
    {
        $now = Database::now();
        $this->db->prepare(
            'INSERT INTO posts (tenant_id, title, body, link_url, target_type, target_region_id, target_unit_id, status, publish_at,
                                author_user_id, author_name, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $tenantId, $data['title'], $data['body'], $data['link_url'], $data['target_type'], $data['target_region_id'],
            $data['target_unit_id'], $data['status'], $data['publish_at'], (int) $author['id'], (string) $author['full_name'], $now, $now,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $tenantId, int $id, array $data): void
    {
        $this->db->prepare(
            'UPDATE posts SET title = ?, body = ?, link_url = ?, target_type = ?, target_region_id = ?, target_unit_id = ?,
                              status = ?, publish_at = ?, updated_at = ?
              WHERE tenant_id = ? AND id = ?'
        )->execute([
            $data['title'], $data['body'], $data['link_url'], $data['target_type'], $data['target_region_id'], $data['target_unit_id'],
            $data['status'], $data['publish_at'], Database::now(), $tenantId, $id,
        ]);
    }

    public function setPublication(int $tenantId, int $id, string $status, ?string $publishAt): void
    {
        $this->db->prepare('UPDATE posts SET status = ?, publish_at = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
            ->execute([$status, $publishAt, Database::now(), $tenantId, $id]);
    }

    public function setImage(int $tenantId, int $id, ?string $path): void
    {
        $this->db->prepare('UPDATE posts SET image_path = ? WHERE tenant_id = ? AND id = ?')->execute([$path, $tenantId, $id]);
    }

    public function delete(int $tenantId, int $id): void
    {
        $this->db->prepare('DELETE FROM posts WHERE tenant_id = ? AND id = ?')->execute([$tenantId, $id]);
    }

    /** Soci attivi che vedono la news (per "La vedono N soci"). */
    public function recipients(int $tenantId, array $post): int
    {
        $scope = match ($post['target_type']) {
            self::TARGET_UNIT => Scope::forTarget('unit', (string) $post['unit_path']),
            self::TARGET_REGION => Scope::forTarget('region', null, (int) $post['target_region_id']),
            default => Scope::everything(),
        };
        [$condition, $params] = $scope->memberCondition('m', 'u');
        $statement = $this->db->prepare(
            "SELECT COUNT(*) FROM members m LEFT JOIN org_units u ON u.id = m.unit_id
              WHERE m.tenant_id = ? AND m.status = 'active' AND $condition"
        );
        $statement->execute([$tenantId, ...$params]);
        return (int) $statement->fetchColumn();
    }

    /** @return array{0:string,1:list<mixed>} */
    private function where(int $tenantId, Scope $scope): array
    {
        [$condition, $params] = $scope->postCondition('p', 'tu');
        return ["p.tenant_id = ? AND $condition", [$tenantId, ...$params]];
    }

    /** @return array{0:string,1:list<mixed>} */
    private function stateCondition(string $view): array
    {
        return match ($view) {
            'bozze' => ["p.status = 'draft'", []],
            'programmate' => ["p.status = 'published' AND p.publish_at > ?", [Database::now()]],
            default => ["p.status = 'published' AND p.publish_at <= ?", [Database::now()]],
        };
    }

    /** @return array{0:string,1:list<mixed>} */
    private function memberCondition(int $tenantId, ?string $unitPath, ?int $regionId): array
    {
        return [
            "p.tenant_id = ? AND p.status = 'published' AND p.publish_at <= ?
             AND (p.target_type = 'all'
                  OR (p.target_type = 'region' AND p.target_region_id = ?)
                  OR (p.target_type = 'unit' AND ? LIKE CONCAT(tu.path, '%')))",
            [$tenantId, Database::now(), $regionId ?? 0, $unitPath ?? '-'],
        ];
    }
}
