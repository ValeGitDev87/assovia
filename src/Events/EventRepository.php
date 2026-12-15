<?php
declare(strict_types=1);

namespace Assovia\Events;

use Assovia\Content\Publishing;
use Assovia\Core\Database;
use Assovia\Structure\Audience;
use Assovia\Structure\Scope;
use PDO;

/**
 * Eventi dell'associazione (doc 04 §3, R44, R45): stessi destinatari delle news. A ogni evento il socio
 * risponde "Partecipa" e può annullare; posti e scadenza facoltativi. Ogni lettura è filtrata per tenant_id e per ambito.
 */
final class EventRepository
{
    public const PAGE_SIZE = 30;
    public const VIEWS = ['prossimi' => 'In programma', 'bozze' => 'Bozze', 'passati' => 'Passati', 'annullati' => 'Annullati'];

    /** Fine dell'evento: quella scritta, altrimenti 4 ore dopo l'inizio. */
    private const END = 'COALESCE(ev.ends_at, ev.starts_at + INTERVAL 4 HOUR)';

    private const COLUMNS = 'ev.id, ev.title, ev.description, ev.link_url, ev.image_path, ev.place_name, ev.address, ev.municipality_id,
        ev.starts_at, ev.ends_at, ev.target_type, ev.target_region_id, ev.target_unit_id, ev.status, ev.publish_at,
        ev.cancelled_at, ev.cancel_reason, ev.capacity, ev.registration_deadline,
        ev.author_name, ev.created_at, ev.updated_at,
        r.name AS region_name, tu.name AS unit_name, tu.depth AS unit_depth, tu.path AS unit_path,
        gm.name AS municipality_name, gp.code AS province_code,
        (SELECT COUNT(*) FROM event_registrations er WHERE er.event_id = ev.id) AS registered';
    private const JOINS = 'LEFT JOIN geo_regions r ON r.id = ev.target_region_id
        LEFT JOIN org_units tu ON tu.id = ev.target_unit_id
        LEFT JOIN geo_municipalities gm ON gm.id = ev.municipality_id
        LEFT JOIN geo_provinces gp ON gp.id = gm.province_id';

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
    }

    /** Scheda in cui sta l'evento: in programma, bozze, passati, annullati. */
    public static function stateOf(array $event): string
    {
        if ($event['cancelled_at'] !== null) return 'annullati';
        if ($event['status'] === Publishing::DRAFT) return 'bozze';
        return self::isOver($event) ? 'passati' : 'prossimi';
    }

    public static function isOver(array $event): bool
    {
        $end = $event['ends_at'] ?? gmdate('Y-m-d H:i:s', strtotime($event['starts_at'] . ' UTC') + 4 * 3600);
        return $end < Database::now();
    }

    /** Fino a quando si può rispondere "Partecipa" o annullare (UTC): la scadenza scritta, altrimenti l'inizio. */
    public static function deadline(array $event): string
    {
        return (string) ($event['registration_deadline'] ?? $event['starts_at']);
    }

    /** Posti rimasti, oppure null se non c'è un limite. */
    public static function placesLeft(array $event): ?int
    {
        return $event['capacity'] === null ? null : max(0, (int) $event['capacity'] - (int) $event['registered']);
    }

    /**
     * Si può ancora rispondere (partecipare o annullare)? Restituisce '' se sì, altrimenti il motivo.
     * Non controlla i posti: quelli contano solo per partecipare.
     */
    public static function registrationClosedReason(array $event): string
    {
        return match (true) {
            $event['cancelled_at'] !== null => 'L\'evento è annullato.',
            !Publishing::isLive($event) => 'L\'evento non è ancora pubblicato.',
            self::deadline($event) <= Database::now() => 'Il tempo per rispondere è scaduto il ' . local_date(self::deadline($event)) . '.',
            default => '',
        };
    }

    /** @return array{rows:list<array>,total:int} */
    public function search(int $tenantId, Scope $scope, string $view, int $page): array
    {
        [$where, $params] = $this->where($tenantId, $scope);
        [$state, $stateParams] = $this->stateCondition($view);
        $order = match ($view) {
            'bozze' => 'ev.updated_at DESC',
            'prossimi' => 'ev.starts_at ASC',
            default => 'ev.starts_at DESC',
        };
        $count = $this->db->prepare('SELECT COUNT(*) FROM events ev ' . self::JOINS . " WHERE $where AND $state");
        $count->execute([...$params, ...$stateParams]);
        $statement = $this->db->prepare(
            'SELECT ' . self::COLUMNS . ' FROM events ev ' . self::JOINS . " WHERE $where AND $state ORDER BY $order, ev.id DESC LIMIT "
            . self::PAGE_SIZE . ' OFFSET ' . (max(1, $page) - 1) * self::PAGE_SIZE
        );
        $statement->execute([...$params, ...$stateParams]);
        return ['rows' => $statement->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }

    /** @return array<string,int> numero di eventi per scheda */
    public function counts(int $tenantId, Scope $scope): array
    {
        [$where, $params] = $this->where($tenantId, $scope);
        $statement = $this->db->prepare(
            "SELECT SUM(ev.cancelled_at IS NULL AND ev.status = 'published' AND " . self::END . " >= ?) AS prossimi,
                    SUM(ev.cancelled_at IS NULL AND ev.status = 'draft') AS bozze,
                    SUM(ev.cancelled_at IS NULL AND ev.status = 'published' AND " . self::END . " < ?) AS passati,
                    SUM(ev.cancelled_at IS NOT NULL) AS annullati
               FROM events ev " . self::JOINS . " WHERE $where"
        );
        $now = Database::now();
        $statement->execute([$now, $now, ...$params]);
        $row = $statement->fetch() ?: [];
        return array_map('intval', array_map(static fn($value) => $value ?? 0, $row + array_fill_keys(array_keys(self::VIEWS), 0)));
    }

    /** Evento dentro l'ambito di chi gestisce, oppure null ("non esiste"). */
    public function find(int $tenantId, Scope $scope, int $id): ?array
    {
        [$where, $params] = $this->where($tenantId, $scope);
        $statement = $this->db->prepare('SELECT ' . self::COLUMNS . ' FROM events ev ' . self::JOINS . " WHERE $where AND ev.id = ?");
        $statement->execute([...$params, $id]);
        return $statement->fetch() ?: null;
    }

    /**
     * Eventi che un socio vede, non ancora finiti: tutti oppure solo quelli a cui partecipa.
     * Ogni riga ha is_registered.
     * @return list<array>
     */
    public function forMember(int $tenantId, ?string $unitPath, ?int $regionId, int $memberId, bool $onlyMine, int $limit, int $offset = 0): array
    {
        [$where, $params] = $this->memberCondition($tenantId, $unitPath, $regionId);
        $mine = $onlyMine ? ' AND me.id IS NOT NULL' : '';
        $statement = $this->db->prepare(
            'SELECT ' . self::COLUMNS . ', me.id IS NOT NULL AS is_registered FROM events ev ' . self::JOINS . '
               LEFT JOIN event_registrations me ON me.event_id = ev.id AND me.member_id = ?
              WHERE ' . $where . ' AND ' . self::END . " >= ?$mine
              ORDER BY ev.starts_at ASC, ev.id ASC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
        $statement->execute([$memberId, ...$params, Database::now()]);
        return $statement->fetchAll();
    }

    /** Un evento che il socio vede (anche passato o annullato), con is_registered. */
    public function findForMember(int $tenantId, ?string $unitPath, ?int $regionId, int $memberId, int $id): ?array
    {
        [$where, $params] = $this->memberCondition($tenantId, $unitPath, $regionId);
        $statement = $this->db->prepare(
            'SELECT ' . self::COLUMNS . ', me.id IS NOT NULL AS is_registered FROM events ev ' . self::JOINS . '
               LEFT JOIN event_registrations me ON me.event_id = ev.id AND me.member_id = ?
              WHERE ' . $where . ' AND ev.id = ?'
        );
        $statement->execute([$memberId, ...$params, $id]);
        return $statement->fetch() ?: null;
    }

    public function create(int $tenantId, array $data, array $author): int
    {
        $now = Database::now();
        $columns = array_keys($data);
        $this->db->prepare(
            'INSERT INTO events (tenant_id, ' . implode(', ', $columns) . ', author_user_id, author_name, created_at, updated_at)
             VALUES (?' . str_repeat(', ?', count($columns)) . ', ?, ?, ?, ?)'
        )->execute([$tenantId, ...array_values($data), (int) $author['id'], (string) $author['full_name'], $now, $now]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $tenantId, int $id, array $data): void
    {
        $set = implode(', ', array_map(static fn(string $column) => "$column = ?", array_keys($data)));
        $this->db->prepare("UPDATE events SET $set, updated_at = ? WHERE tenant_id = ? AND id = ?")
            ->execute([...array_values($data), Database::now(), $tenantId, $id]);
    }

    public function setPublication(int $tenantId, int $id, string $status, ?string $publishAt): void
    {
        $this->db->prepare('UPDATE events SET status = ?, publish_at = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
            ->execute([$status, $publishAt, Database::now(), $tenantId, $id]);
    }

    public function setImage(int $tenantId, int $id, ?string $path): void
    {
        $this->db->prepare('UPDATE events SET image_path = ? WHERE tenant_id = ? AND id = ?')->execute([$path, $tenantId, $id]);
    }

    public function cancel(int $tenantId, int $id, string $reason): void
    {
        $now = Database::now();
        $this->db->prepare('UPDATE events SET cancelled_at = ?, cancel_reason = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
            ->execute([$now, $reason, $now, $tenantId, $id]);
    }

    public function delete(int $tenantId, int $id): void
    {
        $this->db->prepare('DELETE FROM events WHERE tenant_id = ? AND id = ?')->execute([$tenantId, $id]);
    }

    /**
     * Partecipanti, in ordine alfabetico, con i contatti per chi organizza.
     * @return list<array>
     */
    public function registrations(int $tenantId, int $eventId): array
    {
        $statement = $this->db->prepare(
            'SELECT m.id AS member_id, m.last_name, m.first_name, m.member_number, m.status,
                    COALESCE(m.email, us.email) AS email, m.mobile, u.name AS unit_name, er.created_at
               FROM event_registrations er
              INNER JOIN members m ON m.id = er.member_id AND m.tenant_id = er.tenant_id
               LEFT JOIN org_units u ON u.id = m.unit_id
               LEFT JOIN users us ON us.id = m.user_id
              WHERE er.tenant_id = ? AND er.event_id = ?
              ORDER BY m.last_name, m.first_name, m.id'
        );
        $statement->execute([$tenantId, $eventId]);
        return $statement->fetchAll();
    }

    /**
     * Il socio partecipa. I posti si contano dentro una transazione con l'evento bloccato,
     * così due risposte nello stesso istante non superano il limite.
     * @return string '' se fatto, altrimenti il messaggio da mostrare
     */
    public function register(int $tenantId, int $eventId, int $memberId): string
    {
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT capacity FROM events WHERE tenant_id = ? AND id = ? FOR UPDATE');
            $lock->execute([$tenantId, $eventId]);
            $capacity = $lock->fetchColumn();
            $already = $this->db->prepare('SELECT COUNT(*) FROM event_registrations WHERE event_id = ? AND member_id = ?');
            $already->execute([$eventId, $memberId]);
            if ((int) $already->fetchColumn() > 0) {
                $this->db->commit();
                return '';
            }
            if ($capacity !== null) {
                $count = $this->db->prepare('SELECT COUNT(*) FROM event_registrations WHERE event_id = ?');
                $count->execute([$eventId]);
                if ((int) $count->fetchColumn() >= (int) $capacity) {
                    $this->db->commit();
                    return 'Posti esauriti: non ci sono più posti liberi.';
                }
            }
            $this->db->prepare('INSERT INTO event_registrations (tenant_id, event_id, member_id, created_at) VALUES (?, ?, ?, ?)')
                ->execute([$tenantId, $eventId, $memberId, Database::now()]);
            $this->db->commit();
            return '';
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function unregister(int $tenantId, int $eventId, int $memberId): void
    {
        $this->db->prepare('DELETE FROM event_registrations WHERE tenant_id = ? AND event_id = ? AND member_id = ?')
            ->execute([$tenantId, $eventId, $memberId]);
    }

    /**
     * Chi partecipa a cosa: tutte le risposte "Partecipa" agli eventi dentro l'ambito di chi gestisce.
     * $when: 'prossimi' (non ancora finiti, non annullati) oppure 'passati'. Filtri facoltativi: evento e nome/matricola.
     * @return array{rows:list<array>,total:int}
     */
    public function participations(int $tenantId, Scope $scope, string $when, int $eventId, string $search, ?int $limit = self::PAGE_SIZE, int $page = 1): array
    {
        [$where, $params] = $this->where($tenantId, $scope);
        $where .= $when === 'passati'
            ? ' AND ev.cancelled_at IS NULL AND ' . self::END . ' < ?'
            : ' AND ev.cancelled_at IS NULL AND ' . self::END . ' >= ?';
        $params[] = Database::now();
        if ($eventId > 0) {
            $where .= ' AND ev.id = ?';
            $params[] = $eventId;
        }
        if ($search !== '') {
            $where .= " AND (CONCAT(m.last_name, ' ', m.first_name) LIKE ? OR CONCAT(m.first_name, ' ', m.last_name) LIKE ? OR m.member_number = ?)";
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, $like, $search);
        }
        $from = 'FROM event_registrations er
             INNER JOIN events ev ON ev.id = er.event_id AND ev.tenant_id = er.tenant_id
              LEFT JOIN org_units tu ON tu.id = ev.target_unit_id
             INNER JOIN members m ON m.id = er.member_id AND m.tenant_id = er.tenant_id
              LEFT JOIN org_units u ON u.id = m.unit_id
              LEFT JOIN users us ON us.id = m.user_id
             WHERE ' . $where;
        $count = $this->db->prepare("SELECT COUNT(*) $from");
        $count->execute($params);
        $order = $when === 'passati' ? 'ev.starts_at DESC' : 'ev.starts_at ASC';
        $statement = $this->db->prepare(
            "SELECT er.created_at, ev.id AS event_id, ev.title, ev.starts_at, ev.ends_at,
                    m.id AS member_id, m.last_name, m.first_name, m.member_number, u.name AS unit_name,
                    COALESCE(m.email, us.email) AS email, m.mobile
             $from ORDER BY $order, ev.id, m.last_name, m.first_name, m.id"
            . ($limit !== null ? ' LIMIT ' . $limit . ' OFFSET ' . (max(1, $page) - 1) * $limit : '')
        );
        $statement->execute($params);
        return ['rows' => $statement->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }

    /**
     * Eventi con almeno un partecipante, per la tendina "Quale evento".
     * @return array<int,string> id => "20/12 · Cena sociale (12)"
     */
    public function eventsWithParticipants(int $tenantId, Scope $scope, string $when): array
    {
        [$where, $params] = $this->where($tenantId, $scope);
        $where .= ' AND ev.cancelled_at IS NULL AND ' . self::END . ($when === 'passati' ? ' < ?' : ' >= ?');
        $params[] = Database::now();
        $statement = $this->db->prepare(
            "SELECT ev.id, ev.title, ev.starts_at, COUNT(er.id) AS people
               FROM events ev LEFT JOIN org_units tu ON tu.id = ev.target_unit_id
              INNER JOIN event_registrations er ON er.event_id = ev.id
              WHERE $where GROUP BY ev.id, ev.title, ev.starts_at
              ORDER BY ev.starts_at " . ($when === 'passati' ? 'DESC' : 'ASC') . ' LIMIT 300'
        );
        $statement->execute($params);
        $events = [];
        foreach ($statement->fetchAll() as $row) {
            $events[(int) $row['id']] = local_date($row['starts_at'], 'd/m') . ' · ' . $row['title'] . ' (' . $row['people'] . ')';
        }
        return $events;
    }

    /**
     * Eventi a cui un socio partecipa, dentro l'ambito di chi guarda: prima i prossimi, poi gli ultimi passati.
     * @return list<array>
     */
    public function forMemberCard(int $tenantId, Scope $scope, int $memberId, int $limit = 20): array
    {
        [$where, $params] = $this->where($tenantId, $scope);
        $statement = $this->db->prepare(
            'SELECT ev.id, ev.title, ev.starts_at, ev.ends_at, ev.cancelled_at, er.created_at AS answered_at, ' . self::END . ' < ? AS is_over
               FROM event_registrations er
              INNER JOIN events ev ON ev.id = er.event_id AND ev.tenant_id = er.tenant_id
               LEFT JOIN org_units tu ON tu.id = ev.target_unit_id
              WHERE ' . $where . ' AND er.member_id = ?
              ORDER BY is_over ASC, CASE WHEN ' . self::END . ' < ? THEN NULL ELSE ev.starts_at END ASC, ev.starts_at DESC
              LIMIT ' . max(1, $limit)
        );
        $now = Database::now();
        $statement->execute([$now, ...$params, $memberId, $now]);
        return $statement->fetchAll();
    }

    /** @return array{0:string,1:list<mixed>} */
    private function where(int $tenantId, Scope $scope): array
    {
        [$condition, $params] = $scope->postCondition('ev', 'tu');
        return ["ev.tenant_id = ? AND $condition", [$tenantId, ...$params]];
    }

    /** @return array{0:string,1:list<mixed>} */
    private function stateCondition(string $view): array
    {
        $now = Database::now();
        return match ($view) {
            'bozze' => ["ev.cancelled_at IS NULL AND ev.status = 'draft'", []],
            'passati' => ["ev.cancelled_at IS NULL AND ev.status = 'published' AND " . self::END . ' < ?', [$now]],
            'annullati' => ['ev.cancelled_at IS NOT NULL', []],
            default => ["ev.cancelled_at IS NULL AND ev.status = 'published' AND " . self::END . ' >= ?', [$now]],
        };
    }

    /** @return array{0:string,1:list<mixed>} */
    private function memberCondition(int $tenantId, ?string $unitPath, ?int $regionId): array
    {
        [$audience, $params] = Audience::memberCondition('ev', 'tu', $unitPath, $regionId);
        return ["ev.tenant_id = ? AND ev.status = 'published' AND ev.publish_at <= ? AND $audience", [$tenantId, Database::now(), ...$params]];
    }
}
