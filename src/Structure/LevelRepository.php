<?php
declare(strict_types=1);

namespace Assovia\Structure;

use Assovia\Core\Database;
use PDO;

/** Livelli della struttura scelti dall'associazione (R2, R9): da 0 a 4, con nome singolare e plurale. */
final class LevelRepository
{
    public const MAX_LEVELS = 4;

    /** Modelli pronti del passo 2 della procedura guidata (doc 02 §4). */
    public const PRESETS = [
        'sezione-nucleo' => ['label' => 'Sezione → Nucleo', 'hint' => 'Consigliata per le associazioni d\'arma.', 'levels' => [['Sezione', 'Sezioni'], ['Nucleo', 'Nuclei']]],
        'sezione' => ['label' => 'Sezione', 'hint' => 'Un solo livello: le sezioni.', 'levels' => [['Sezione', 'Sezioni']]],
        'sede-gruppo' => ['label' => 'Sede → Gruppo', 'hint' => 'Sedi sul territorio, con dei gruppi dentro.', 'levels' => [['Sede', 'Sedi'], ['Gruppo', 'Gruppi']]],
        'nessuna' => ['label' => 'Nessuna suddivisione', 'hint' => 'Tutti i soci stanno direttamente nell\'associazione.', 'levels' => []],
        'personalizzata' => ['label' => 'Personalizzata', 'hint' => 'Da 1 a 4 livelli, con i nomi che volete voi.', 'levels' => null],
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
    }

    /** @return list<array{depth:int,name:string,name_plural:string}> dal più alto al più basso */
    public function forTenant(int $tenantId): array
    {
        $statement = $this->db->prepare('SELECT depth, name, name_plural FROM org_levels WHERE tenant_id = ? ORDER BY depth');
        $statement->execute([$tenantId]);
        return array_map(
            static fn(array $row) => ['depth' => (int) $row['depth'], 'name' => $row['name'], 'name_plural' => $row['name_plural']],
            $statement->fetchAll()
        );
    }

    /** Modello pronto che corrisponde ai livelli salvati, oppure "personalizzata". */
    public static function presetFor(array $levels): string
    {
        $pairs = array_map(static fn(array $level) => [$level['name'], $level['name_plural']], $levels);
        foreach (self::PRESETS as $key => $preset) {
            if ($preset['levels'] === $pairs) return $key;
        }
        return 'personalizzata';
    }

    /**
     * Sostituisce i livelli dell'associazione. Chi chiama ha già controllato che le unità esistenti
     * stiano tutte nei livelli che restano.
     * @param list<array{0:string,1:string}> $levels nome singolare e plurale, dal più alto
     */
    public function replace(int $tenantId, array $levels): void
    {
        $now = Database::now();
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM org_levels WHERE tenant_id = ? AND depth > ?')->execute([$tenantId, count($levels)]);
            $upsert = $this->db->prepare(
                'INSERT INTO org_levels (tenant_id, depth, name, name_plural, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE name = VALUES(name), name_plural = VALUES(name_plural), updated_at = VALUES(updated_at)'
            );
            foreach (array_values($levels) as $index => [$name, $plural]) {
                $upsert->execute([$tenantId, $index + 1, $name, $plural, $now, $now]);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }
}
