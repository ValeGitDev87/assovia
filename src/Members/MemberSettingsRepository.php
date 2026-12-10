<?php
declare(strict_types=1);

namespace Assovia\Members;

use Assovia\Core\Database;
use PDO;

/** Categorie dei soci e campi aggiuntivi dell'anagrafica, scelti da ogni associazione (doc 02 §3.3). */
final class MemberSettingsRepository
{
    public const DEFAULT_CATEGORIES = ['Ordinario', 'Sostenitore', 'Familiare', 'Onorario'];

    public const FIELD_TYPES = [
        'text' => 'Testo',
        'date' => 'Data',
        'number' => 'Numero',
        'choice' => 'Elenco di scelte',
    ];

    public const MAX_FIELDS = 20;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
    }

    /** @return list<string> */
    public function categories(int $tenantId): array
    {
        $statement = $this->db->prepare('SELECT name FROM member_categories WHERE tenant_id = ? ORDER BY position, id');
        $statement->execute([$tenantId]);
        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return array<int,string> id => nome, nell'ordine scelto */
    public function categoryMap(int $tenantId): array
    {
        $statement = $this->db->prepare('SELECT id, name FROM member_categories WHERE tenant_id = ? ORDER BY position, id');
        $statement->execute([$tenantId]);
        return array_map('strval', $statement->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** Categorie che verrebbero tolte ma hanno dei soci: non si possono togliere. @param list<string> $names */
    public function categoriesInUseOutside(int $tenantId, array $names): array
    {
        $keep = array_map('mb_strtolower', $names);
        $statement = $this->db->prepare(
            'SELECT DISTINCT c.name FROM member_categories c INNER JOIN members m ON m.category_id = c.id WHERE c.tenant_id = ?'
        );
        $statement->execute([$tenantId]);
        return array_values(array_filter($statement->fetchAll(PDO::FETCH_COLUMN), static fn(string $name) => !in_array(mb_strtolower($name), $keep, true)));
    }

    /**
     * Le categorie diventano esattamente quelle date, nell'ordine dato. Le esistenti con lo stesso nome restano
     * (stesso id), le altre si aggiungono o si tolgono.
     * @param list<string> $names
     */
    public function syncCategories(int $tenantId, array $names): void
    {
        $now = Database::now();
        $this->db->beginTransaction();
        try {
            $existing = $this->db->prepare('SELECT id, name FROM member_categories WHERE tenant_id = ?');
            $existing->execute([$tenantId]);
            $byName = [];
            foreach ($existing->fetchAll() as $row) $byName[mb_strtolower($row['name'])] = (int) $row['id'];

            $keep = [];
            $update = $this->db->prepare('UPDATE member_categories SET name = ?, position = ?, updated_at = ? WHERE id = ? AND tenant_id = ?');
            $insert = $this->db->prepare('INSERT INTO member_categories (tenant_id, name, position, created_at, updated_at) VALUES (?, ?, ?, ?, ?)');
            foreach (array_values($names) as $position => $name) {
                $id = $byName[mb_strtolower($name)] ?? null;
                if ($id !== null) {
                    $update->execute([$name, $position, $now, $id, $tenantId]);
                    $keep[] = $id;
                } else {
                    $insert->execute([$tenantId, $name, $position, $now, $now]);
                    $keep[] = (int) $this->db->lastInsertId();
                }
            }
            $remove = array_diff(array_values($byName), $keep);
            if ($remove !== []) {
                $marks = implode(',', array_fill(0, count($remove), '?'));
                $this->db->prepare("DELETE FROM member_categories WHERE tenant_id = ? AND id IN ($marks)")
                    ->execute([$tenantId, ...array_values($remove)]);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function fields(int $tenantId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, label, field_type, options, is_required FROM member_fields WHERE tenant_id = ? ORDER BY position, id'
        );
        $statement->execute([$tenantId]);
        return $statement->fetchAll();
    }

    public function fieldExists(int $tenantId, string $label): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM member_fields WHERE tenant_id = ? AND label = ?');
        $statement->execute([$tenantId, $label]);
        return (bool) $statement->fetchColumn();
    }

    public function addField(int $tenantId, string $label, string $type, ?string $options, bool $required): void
    {
        $now = Database::now();
        $position = $this->db->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM member_fields WHERE tenant_id = ?');
        $position->execute([$tenantId]);
        $this->db->prepare(
            'INSERT INTO member_fields (tenant_id, label, field_type, options, is_required, position, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$tenantId, $label, $type, $options, $required ? 1 : 0, (int) $position->fetchColumn(), $now, $now]);
    }

    /** Restituisce false se il campo non è di questa associazione. */
    public function deleteField(int $tenantId, int $id): bool
    {
        $statement = $this->db->prepare('DELETE FROM member_fields WHERE tenant_id = ? AND id = ?');
        $statement->execute([$tenantId, $id]);
        return $statement->rowCount() > 0;
    }
}
