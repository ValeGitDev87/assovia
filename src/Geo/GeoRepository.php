<?php
declare(strict_types=1);

namespace Assovia\Geo;

use Assovia\Core\Database;
use PDO;

/**
 * Regioni, province e comuni (R15): tabelle di base uguali per tutte le associazioni, in sola lettura.
 * Sono l'unica eccezione alla regola "tenant_id ovunque": non contengono dati dei clienti.
 */
final class GeoRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
    }

    /**
     * Comuni il cui nome contiene il testo cercato: prima quelli che iniziano così, poi i capoluoghi.
     * @return list<array{id:int,label:string}>
     */
    public function searchMunicipalities(string $query, int $limit = 12): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) return [];
        $like = '%' . addcslashes($query, '%_\\') . '%';
        $prefix = addcslashes($query, '%_\\') . '%';
        $statement = $this->db->prepare(
            'SELECT m.id, m.name, p.code
               FROM geo_municipalities m
               INNER JOIN geo_provinces p ON p.id = m.province_id
              WHERE m.name LIKE ?
              ORDER BY (m.name LIKE ?) DESC, m.is_capital DESC, m.name
              LIMIT ' . max(1, min(50, $limit))
        );
        $statement->execute([$like, $prefix]);
        return array_map(
            static fn(array $row) => ['id' => (int) $row['id'], 'label' => $row['name'] . ' (' . $row['code'] . ')'],
            $statement->fetchAll()
        );
    }

    /** Comune con provincia e regione, oppure null se l'id non esiste. */
    public function municipality(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT m.id, m.name, p.code AS province_code, p.name AS province_name, r.id AS region_id, r.name AS region_name
               FROM geo_municipalities m
               INNER JOIN geo_provinces p ON p.id = m.province_id
               INNER JOIN geo_regions r ON r.id = p.region_id
              WHERE m.id = ?'
        );
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    /** Comune dal nome esatto e dalla sigla della provincia (es. "Roma", "RM"). */
    public function findMunicipality(string $name, string $provinceCode): ?int
    {
        $statement = $this->db->prepare(
            'SELECT m.id FROM geo_municipalities m INNER JOIN geo_provinces p ON p.id = m.province_id
              WHERE m.name = ? AND p.code = ? LIMIT 1'
        );
        $statement->execute([$name, strtoupper($provinceCode)]);
        $id = $statement->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** Etichetta "Roma (RM)" di un comune, vuota se l'id manca. */
    public function label(?int $id): string
    {
        if ($id === null || $id <= 0) return '';
        $row = $this->municipality($id);
        return $row === null ? '' : $row['name'] . ' (' . $row['province_code'] . ')';
    }
}
