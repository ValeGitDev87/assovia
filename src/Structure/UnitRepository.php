<?php
declare(strict_types=1);

namespace Assovia\Structure;

use Assovia\Core\Database;
use PDO;

/**
 * Unità della struttura (sezioni, nuclei, ...): un albero per associazione.
 * Ogni lettura e scrittura è filtrata per tenant_id: un'unità di un'altra associazione "non esiste".
 */
final class UnitRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
    }

    /**
     * Tutte le unità in ordine di albero (ogni unità seguita dalle sue figlie, in ordine alfabetico),
     * con il comune e il numero di unità figlie.
     */
    public function tree(int $tenantId): array
    {
        $statement = $this->db->prepare(
            'SELECT u.id, u.parent_id, u.depth, u.path, u.name, u.code, u.municipality_id, u.is_sample,
                    u.place_type, u.address, u.postal_code, u.opening_hours, u.phone, u.email, u.website,
                    m.name AS municipality_name, p.code AS province_code,
                    (SELECT COUNT(*) FROM org_units c WHERE c.parent_id = u.id) AS children
               FROM org_units u
               LEFT JOIN geo_municipalities m ON m.id = u.municipality_id
               LEFT JOIN geo_provinces p ON p.id = m.province_id
              WHERE u.tenant_id = ?'
        );
        $statement->execute([$tenantId]);
        $byParent = [];
        foreach ($statement->fetchAll() as $row) {
            $byParent[(int) $row['parent_id']][] = $row;
        }
        $ordered = [];
        $walk = static function (int $parentId) use (&$walk, &$byParent, &$ordered): void {
            $children = $byParent[$parentId] ?? [];
            usort($children, static fn(array $a, array $b) => strnatcasecmp($a['name'], $b['name']));
            foreach ($children as $child) {
                $ordered[] = $child;
                $walk((int) $child['id']);
            }
        };
        $walk(0);
        return $ordered;
    }

    public function find(int $tenantId, int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, parent_id, depth, path, name, code, municipality_id, is_sample FROM org_units WHERE tenant_id = ? AND id = ?'
        );
        $statement->execute([$tenantId, $id]);
        return $statement->fetch() ?: null;
    }

    /**
     * L'unità con questo percorso e quelle che la contengono, dalla più vicina alla più alta,
     * con comune e dati facoltativi (es. Gruppo Aquile, poi Sede Nord).
     */
    public function withAncestors(int $tenantId, string $path): array
    {
        $ids = array_map('intval', array_filter(explode('/', $path), 'strlen'));
        if ($ids === []) return [];
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->db->prepare(
            "SELECT u.id, u.depth, u.name, u.place_type, u.address, u.postal_code, u.opening_hours, u.phone, u.email, u.website,
                    m.name AS municipality_name, p.code AS province_code
               FROM org_units u
               LEFT JOIN geo_municipalities m ON m.id = u.municipality_id
               LEFT JOIN geo_provinces p ON p.id = m.province_id
              WHERE u.tenant_id = ? AND u.id IN ($marks)
              ORDER BY u.depth DESC"
        );
        $statement->execute([$tenantId, ...$ids]);
        return $statement->fetchAll();
    }

    public function count(int $tenantId): int
    {
        $statement = $this->db->prepare('SELECT COUNT(*) FROM org_units WHERE tenant_id = ?');
        $statement->execute([$tenantId]);
        return (int) $statement->fetchColumn();
    }

    /** Livello più basso usato dalle unità (0 = nessuna unità). */
    public function maxDepth(int $tenantId): int
    {
        $statement = $this->db->prepare('SELECT COALESCE(MAX(depth), 0) FROM org_units WHERE tenant_id = ?');
        $statement->execute([$tenantId]);
        return (int) $statement->fetchColumn();
    }

    public function siblingExists(int $tenantId, ?int $parentId, string $name): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM org_units WHERE tenant_id = ? AND parent_key = ? AND name = ?');
        $statement->execute([$tenantId, $parentId ?? 0, $name]);
        return (bool) $statement->fetchColumn();
    }

    /**
     * Nuova unità dentro $parent (null = direttamente nell'associazione, livello 1).
     * Il percorso si scrive dopo l'inserimento, quando si conosce l'id.
     * $details: dati facoltativi puliti da UnitDetails::clean().
     */
    public function create(int $tenantId, ?array $parent, string $name, ?string $code, ?int $municipalityId, bool $isSample = false, array $details = []): int
    {
        $now = Database::now();
        $depth = $parent === null ? 1 : (int) $parent['depth'] + 1;
        $parentPath = $parent === null ? '/' : (string) $parent['path'];

        $owned = !$this->db->inTransaction();
        if ($owned) $this->db->beginTransaction();
        try {
            $this->db->prepare(
                'INSERT INTO org_units (tenant_id, parent_id, depth, path, name, code, municipality_id, is_sample, created_at, updated_at)
                 VALUES (?, ?, ?, \'\', ?, ?, ?, ?, ?, ?)'
            )->execute([
                $tenantId, $parent === null ? null : (int) $parent['id'], $depth, $name,
                $code, $municipalityId, $isSample ? 1 : 0, $now, $now,
            ]);
            $id = (int) $this->db->lastInsertId();
            $this->db->prepare('UPDATE org_units SET path = ? WHERE id = ? AND tenant_id = ?')
                ->execute([$parentPath . $id . '/', $id, $tenantId]);
            if ($details !== []) $this->saveDetails($tenantId, $id, $details);
            if ($owned) $this->db->commit();
            return $id;
        } catch (\Throwable $error) {
            if ($owned) $this->db->rollBack();
            throw $error;
        }
    }

    /** Nome, codice, comune e dati facoltativi. Il posto nell'albero non cambia. */
    public function update(int $tenantId, int $id, string $name, ?string $code, ?int $municipalityId, array $details): void
    {
        $this->db->prepare('UPDATE org_units SET name = ?, code = ?, municipality_id = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
            ->execute([$name, $code, $municipalityId, Database::now(), $tenantId, $id]);
        $this->saveDetails($tenantId, $id, $details);
    }

    /** Dati facoltativi (UnitDetails): quelli vuoti si salvano come NULL. */
    private function saveDetails(int $tenantId, int $id, array $details): void
    {
        $set = implode(', ', array_map(static fn(string $field) => "$field = ?", UnitDetails::FIELDS));
        $values = array_map(static fn(string $field) => ($details[$field] ?? '') !== '' ? $details[$field] : null, UnitDetails::FIELDS);
        $this->db->prepare("UPDATE org_units SET $set WHERE tenant_id = ? AND id = ?")->execute([...$values, $tenantId, $id]);
    }

    /** Elimina un'unità solo se è vuota (nessuna unità, nessun socio e nessuna news o evento indirizzati lì). Restituisce false se non è vuota. */
    public function deleteIfEmpty(int $tenantId, int $id): bool
    {
        $statement = $this->db->prepare(
            'SELECT (SELECT COUNT(*) FROM org_units WHERE tenant_id = ? AND parent_id = ?) + (SELECT COUNT(*) FROM members WHERE tenant_id = ? AND unit_id = ?)
                  + (SELECT COUNT(*) FROM posts WHERE tenant_id = ? AND target_unit_id = ?)
                  + (SELECT COUNT(*) FROM events WHERE tenant_id = ? AND target_unit_id = ?)'
        );
        $statement->execute([$tenantId, $id, $tenantId, $id, $tenantId, $id, $tenantId, $id]);
        if ((int) $statement->fetchColumn() > 0) return false;
        $this->db->prepare('DELETE FROM org_units WHERE tenant_id = ? AND id = ?')->execute([$tenantId, $id]);
        return true;
    }

    /** Esegue $work in una transazione: tutto o niente (es. caricamento da file). */
    public function transaction(callable $work): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();
            return $result;
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }
}
