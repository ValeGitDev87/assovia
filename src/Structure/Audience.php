<?php
declare(strict_types=1);

namespace Assovia\Structure;

use Assovia\Core\Database;
use PDO;

/**
 * Destinatari di news ed eventi (doc 04 §2-3): tutta l'associazione, una regione,
 * oppure un'unità con tutto il suo ramo. Chi scrive sceglie sempre dentro il suo ambito.
 * Le tabelle hanno le colonne target_type, target_region_id, target_unit_id.
 */
final class Audience
{
    public const ALL = 'all';
    public const REGION = 'region';
    public const UNIT = 'unit';

    /**
     * Legge e controlla i destinatari scelti nel modulo.
     * @return array{type:string,region_id:?int,unit_id:?int,errors:list<string>}
     */
    public static function fromInput(int $tenantId, Scope $scope, array $input, string $what): array
    {
        $type = (string) ($input['target'] ?? '');
        $unitId = null;
        $regionId = null;
        $errors = [];
        if ($type === self::ALL) {
            if (!$scope->isAll()) $errors[] = 'Solo un amministratore può scrivere a tutta l\'associazione.';
        } elseif ($type === self::UNIT) {
            $unit = (new UnitRepository())->find($tenantId, (int) ($input['target_unit_id'] ?? 0));
            if ($unit === null || !$scope->allowsUnit($unit)) {
                $errors[] = 'Scegli a chi è indirizzat' . $what . ' tra quelli dell\'elenco.';
            } else {
                $unitId = (int) $unit['id'];
            }
        } elseif ($type === self::REGION) {
            $regionId = (int) ($input['target_region_id'] ?? 0);
            if (!array_key_exists($regionId, self::regions()) || !$scope->allowsRegion($regionId)) {
                $errors[] = 'Scegli la regione dall\'elenco.';
                $regionId = null;
            }
        } else {
            $errors[] = 'Scegli a chi è indirizzat' . $what . '.';
        }
        return ['type' => $type, 'region_id' => $regionId, 'unit_id' => $unitId, 'errors' => $errors];
    }

    /** Scelta iniziale nel modulo, in base all'ambito di chi scrive. */
    public static function defaultInput(Scope $scope): array
    {
        $input = ['target' => $scope->isAll() ? self::ALL : ($scope->type === 'region' ? self::REGION : self::UNIT)];
        if ($scope->type === 'region') $input['target_region_id'] = $scope->regionId;
        return $input;
    }

    /**
     * Voci per il modulo: sedi e gruppi dentro l'ambito ("Sede Nord › Gruppo Aquile") e regioni.
     * @return array{units:array<int,string>,regions:array<int,string>,canAll:bool}
     */
    public static function formOptions(int $tenantId, Scope $scope, array $levels): array
    {
        $labels = [];
        $units = [];
        foreach ((new UnitRepository())->tree($tenantId) as $unit) {
            $own = trim(($levels[(int) $unit['depth'] - 1]['name'] ?? '') . ' ' . $unit['name']);
            $parent = $unit['parent_id'] !== null ? ($labels[(int) $unit['parent_id']] ?? '') : '';
            $labels[(int) $unit['id']] = $parent !== '' ? $parent . ' › ' . $own : $own;
            if ($scope->allowsUnit($unit)) $units[(int) $unit['id']] = $labels[(int) $unit['id']];
        }
        $regions = array_filter(self::regions(), static fn(string $name, int $id) => $scope->allowsRegion($id), ARRAY_FILTER_USE_BOTH);
        return ['units' => $units, 'regions' => $regions, 'canAll' => $scope->isAll()];
    }

    /**
     * "Tutta l'associazione", "Regione Lazio", "Sede Nord". Con $full per chi gestisce:
     * "Sede Nord, con tutto quello che contiene". La riga ha region_name, unit_name, unit_depth.
     */
    public static function label(array $row, array $levels, bool $full = false): string
    {
        return match ($row['target_type']) {
            self::REGION => 'Regione ' . $row['region_name'],
            self::UNIT => trim(($levels[(int) $row['unit_depth'] - 1]['name'] ?? '') . ' ' . $row['unit_name'])
                . ($full && (int) $row['unit_depth'] < count($levels) ? ', con tutto quello che contiene' : ''),
            default => 'Tutta l\'associazione',
        };
    }

    /**
     * Condizione SQL: la riga (alias $t, con l'unità destinataria in LEFT JOIN alias $u) riguarda il socio
     * che sta in $unitPath e nella regione $regionId? Vale per tutti, per la sua regione, per la sua sede e quelle sopra.
     * @return array{0:string,1:list<mixed>}
     */
    public static function memberCondition(string $t, string $u, ?string $unitPath, ?int $regionId): array
    {
        return [
            "($t.target_type = 'all'
              OR ($t.target_type = 'region' AND $t.target_region_id = ?)
              OR ($t.target_type = 'unit' AND ? LIKE CONCAT($u.path, '%')))",
            [$regionId ?? 0, $unitPath ?? '-'],
        ];
    }

    /** Ambito dei destinatari, per contare o elencare i soci a cui arriva. La riga ha unit_path. */
    public static function scopeOf(array $row): Scope
    {
        return match ($row['target_type']) {
            self::UNIT => Scope::forTarget('unit', (string) $row['unit_path']),
            self::REGION => Scope::forTarget('region', null, (int) $row['target_region_id']),
            default => Scope::everything(),
        };
    }

    /** Soci attivi a cui arriva. */
    public static function recipients(int $tenantId, array $row): int
    {
        [$condition, $params] = self::scopeOf($row)->memberCondition('m', 'u');
        $statement = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM members m LEFT JOIN org_units u ON u.id = m.unit_id
              WHERE m.tenant_id = ? AND m.status = 'active' AND $condition"
        );
        $statement->execute([$tenantId, ...$params]);
        return (int) $statement->fetchColumn();
    }

    /** @return array<int,string> id => nome (senza "Estero") */
    public static function regions(): array
    {
        static $regions = null;
        return $regions ??= Database::pdo()->query('SELECT id, name FROM geo_regions WHERE id < 99 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}
