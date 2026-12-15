<?php
declare(strict_types=1);

namespace Assovia\Structure;

use Assovia\Core\Auth;
use Assovia\Core\Database;

/**
 * Cosa può vedere chi gestisce (doc 02 §2.1, R16, R18):
 * - amministratore: tutta l'associazione;
 * - responsabile di unità: quell'unità con tutto il suo ramo;
 * - responsabile regionale: soci la cui unità è in quella regione (senza unità: conta la residenza).
 * Il filtro si applica a ogni lettura e azione sui soci: fuori dall'ambito un socio "non esiste".
 */
final class Scope
{
    private function __construct(
        public readonly string $type,
        public readonly ?string $unitPath = null,
        public readonly ?int $regionId = null,
    ) {
    }

    public static function forUser(array $user): self
    {
        if (Auth::isAdmin($user)) return new self('all');
        if (Auth::isManager($user) && $user['scope_type'] === 'unit' && !empty($user['scope_unit_id'])) {
            $unit = (new UnitRepository())->find((int) $user['tenant_id'], (int) $user['scope_unit_id']);
            if ($unit !== null) return new self('unit', (string) $unit['path']);
        }
        if (Auth::isManager($user) && $user['scope_type'] === 'region' && !empty($user['scope_region_id'])) {
            return new self('region', null, (int) $user['scope_region_id']);
        }
        // Ambito non valido (es. unità eliminata): non vede niente.
        return new self('none');
    }

    /** Tutta l'associazione: per il socio che legge la propria scheda (filtrata poi per utente). */
    public static function everything(): self
    {
        return new self('all');
    }

    /** I destinatari di una news: un ramo ('unit' con il percorso) o una regione. */
    public static function forTarget(string $type, ?string $unitPath = null, ?int $regionId = null): self
    {
        return new self($type, $unitPath, $regionId);
    }

    public function isAll(): bool
    {
        return $this->type === 'all';
    }

    /**
     * Condizione SQL sui soci (alias $m) con la loro unità in LEFT JOIN (alias $u).
     * @return array{0:string,1:list<mixed>}
     */
    public function memberCondition(string $m = 'm', string $u = 'u'): array
    {
        return match ($this->type) {
            'all' => ['1 = 1', []],
            'unit' => ["$u.path LIKE ?", [$this->unitPath . '%']],
            'region' => [
                "COALESCE(
                    (SELECT gp.region_id FROM geo_municipalities gm INNER JOIN geo_provinces gp ON gp.id = gm.province_id WHERE gm.id = $u.municipality_id),
                    (SELECT gp.region_id FROM geo_municipalities gm INNER JOIN geo_provinces gp ON gp.id = gm.province_id WHERE gm.id = $m.municipality_id)
                 ) = ?",
                [$this->regionId],
            ],
            default => ['1 = 0', []],
        };
    }

    /**
     * Condizione SQL sulle news (alias $p) con l'unità destinataria in LEFT JOIN (alias $u):
     * chi gestisce vede e modifica solo le news indirizzate dentro il suo ambito.
     * @return array{0:string,1:list<mixed>}
     */
    public function postCondition(string $p = 'p', string $u = 'tu'): array
    {
        return match ($this->type) {
            'all' => ['1 = 1', []],
            'unit' => ["($p.target_type = 'unit' AND $u.path LIKE ?)", [$this->unitPath . '%']],
            'region' => [
                "(($p.target_type = 'region' AND $p.target_region_id = ?)
                  OR ($p.target_type = 'unit' AND (SELECT gp.region_id FROM geo_municipalities gm INNER JOIN geo_provinces gp ON gp.id = gm.province_id WHERE gm.id = $u.municipality_id) = ?))",
                [$this->regionId, $this->regionId],
            ],
            default => ['1 = 0', []],
        };
    }

    /** Può indirizzare qualcosa a questa regione? (l'amministratore a tutte, il responsabile regionale alla sua) */
    public function allowsRegion(int $regionId): bool
    {
        return $this->type === 'all' || ($this->type === 'region' && $this->regionId === $regionId);
    }

    /** L'unità (null = direttamente nell'associazione) è dentro l'ambito? Serve a scegliere dove iscrivere un socio. */
    public function allowsUnit(?array $unit): bool
    {
        return match ($this->type) {
            'all' => true,
            'unit' => $unit !== null && str_starts_with((string) $unit['path'], (string) $this->unitPath),
            'region' => $unit !== null && self::regionOfUnit($unit) === $this->regionId,
            default => false,
        };
    }

    private static function regionOfUnit(array $unit): ?int
    {
        if (empty($unit['municipality_id'])) return null;
        $statement = Database::pdo()->prepare(
            'SELECT gp.region_id FROM geo_municipalities gm INNER JOIN geo_provinces gp ON gp.id = gm.province_id WHERE gm.id = ?'
        );
        $statement->execute([(int) $unit['municipality_id']]);
        $region = $statement->fetchColumn();
        return $region === false ? null : (int) $region;
    }
}
