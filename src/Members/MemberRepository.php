<?php
declare(strict_types=1);

namespace Assovia\Members;

use Assovia\Core\Database;
use Assovia\Structure\Scope;
use PDO;

/**
 * Soci di un'associazione (doc 03). Ogni lettura passa da tenant_id e dall'ambito di chi guarda (Scope):
 * un socio fuori dall'ambito "non esiste".
 */
final class MemberRepository
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_CEASED = 'ceased';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'In attesa',
        self::STATUS_ACTIVE => 'Attivo',
        self::STATUS_REJECTED => 'Respinto',
        self::STATUS_SUSPENDED => 'Sospeso',
        self::STATUS_CEASED => 'Cessato',
    ];

    public const PAGE_SIZE = 50;

    /** Campi dell'anagrafica che arrivano dal modulo (doc 03 §1.1). */
    public const FIELDS = [
        'unit_id', 'category_id', 'last_name', 'first_name', 'gender', 'birth_date', 'birth_municipality_id', 'birth_abroad',
        'tax_code', 'email', 'mobile', 'address', 'municipality_id', 'postal_code', 'joined_year', 'privacy_consent', 'notes',
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
    }

    /** Anno associativo in corso (anno solare, D25). */
    public static function currentYear(): int
    {
        return (int) gmdate('Y');
    }

    /** "In regola": attivo con anno pagato uguale o successivo all'anno in corso (doc 03 §2). */
    public static function isInGoodStanding(array $member): bool
    {
        return $member['status'] === self::STATUS_ACTIVE && (int) ($member['paid_year'] ?? 0) >= self::currentYear();
    }

    /**
     * Elenco filtrato e diviso in pagine.
     * Filtri: q (nome, matricola, email), view (attivi | da-approvare | non-in-regola | tutti), unit (ramo).
     * @return array{rows:list<array>,total:int}
     */
    public function search(int $tenantId, Scope $scope, array $filters, int $page = 1): array
    {
        [$where, $params] = $this->where($tenantId, $scope, $filters);
        $count = $this->db->prepare("SELECT COUNT(*) FROM members m LEFT JOIN org_units u ON u.id = m.unit_id WHERE $where");
        $count->execute($params);
        $offset = (max(1, $page) - 1) * self::PAGE_SIZE;
        $statement = $this->db->prepare(
            "SELECT m.id, m.last_name, m.first_name, m.member_number, m.status, m.paid_year, m.email, m.unit_id,
                    m.user_id, m.photo_path, c.name AS category_name, u.name AS unit_name, u.depth AS unit_depth
               FROM members m
               LEFT JOIN org_units u ON u.id = m.unit_id
               LEFT JOIN member_categories c ON c.id = m.category_id
              WHERE $where
              ORDER BY m.last_name, m.first_name, m.id
              LIMIT " . self::PAGE_SIZE . " OFFSET $offset"
        );
        $statement->execute($params);
        return ['rows' => $statement->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }

    /** Numeri per le schede dell'elenco: attivi, da approvare, non in regola, tutti. */
    public function counts(int $tenantId, Scope $scope): array
    {
        [$where, $params] = $this->where($tenantId, $scope, []);
        $statement = $this->db->prepare(
            "SELECT SUM(m.status = 'active') AS active, SUM(m.status = 'pending') AS pending,
                    SUM(m.status = 'active' AND COALESCE(m.paid_year, 0) < ?) AS overdue, COUNT(*) AS total
               FROM members m LEFT JOIN org_units u ON u.id = m.unit_id WHERE $where"
        );
        $statement->execute([self::currentYear(), ...$params]);
        $row = $statement->fetch() ?: [];
        return array_map('intval', $row + ['active' => 0, 'pending' => 0, 'overdue' => 0, 'total' => 0]);
    }

    /** Numero di soci per unità (solo l'unità, non il ramo), per la pagina della struttura. */
    public function countByUnit(int $tenantId): array
    {
        $statement = $this->db->prepare(
            "SELECT unit_id, COUNT(*) FROM members WHERE tenant_id = ? AND unit_id IS NOT NULL AND status <> 'rejected' GROUP BY unit_id"
        );
        $statement->execute([$tenantId]);
        return array_map('intval', $statement->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    public function countInTenant(int $tenantId): int
    {
        $statement = $this->db->prepare('SELECT COUNT(*) FROM members WHERE tenant_id = ?');
        $statement->execute([$tenantId]);
        return (int) $statement->fetchColumn();
    }

    public function countInUnit(int $tenantId, int $unitId): int
    {
        $statement = $this->db->prepare('SELECT COUNT(*) FROM members WHERE tenant_id = ? AND unit_id = ?');
        $statement->execute([$tenantId, $unitId]);
        return (int) $statement->fetchColumn();
    }

    public function countInCategory(int $tenantId, int $categoryId): int
    {
        $statement = $this->db->prepare('SELECT COUNT(*) FROM members WHERE tenant_id = ? AND category_id = ?');
        $statement->execute([$tenantId, $categoryId]);
        return (int) $statement->fetchColumn();
    }

    /** Scheda completa di un socio dentro l'ambito, con unità, categoria e comuni. Null = "non esiste". */
    public function find(int $tenantId, Scope $scope, int $id): ?array
    {
        [$where, $params] = $this->where($tenantId, $scope, []);
        $statement = $this->db->prepare(
            "SELECT m.*, c.name AS category_name, u.name AS unit_name, u.depth AS unit_depth, u.path AS unit_path,
                    bm.name AS birth_municipality_name, bp.code AS birth_province_code,
                    rm.name AS municipality_name, rp.code AS province_code,
                    us.email AS user_email, us.password_hash IS NOT NULL AS has_password, us.must_change_password, us.last_login_at
               FROM members m
               LEFT JOIN org_units u ON u.id = m.unit_id
               LEFT JOIN member_categories c ON c.id = m.category_id
               LEFT JOIN geo_municipalities bm ON bm.id = m.birth_municipality_id
               LEFT JOIN geo_provinces bp ON bp.id = bm.province_id
               LEFT JOIN geo_municipalities rm ON rm.id = m.municipality_id
               LEFT JOIN geo_provinces rp ON rp.id = rm.province_id
               LEFT JOIN users us ON us.id = m.user_id
              WHERE $where AND m.id = ?"
        );
        $statement->execute([...$params, $id]);
        return $statement->fetch() ?: null;
    }

    /** Il socio collegato a un accesso (per la parte "app" del socio). */
    public function findByUser(int $tenantId, int $userId): ?array
    {
        $statement = $this->db->prepare('SELECT id FROM members WHERE tenant_id = ? AND user_id = ?');
        $statement->execute([$tenantId, $userId]);
        $id = $statement->fetchColumn();
        return $id === false ? null : $this->find($tenantId, Scope::everything(), (int) $id);
    }

    public function create(int $tenantId, array $data, string $status, ?int $createdBy): int
    {
        $now = Database::now();
        $columns = self::FIELDS;
        $values = array_map(static fn(string $field) => $data[$field] ?? null, $columns);
        $columns = [...$columns, 'tenant_id', 'status', 'privacy_consent_at', 'created_by_user_id', 'created_at', 'updated_at'];
        $values = [...$values, $tenantId, $status, !empty($data['privacy_consent']) ? $now : null, $createdBy, $now, $now];
        $marks = implode(', ', array_fill(0, count($columns), '?'));
        $this->db->prepare('INSERT INTO members (' . implode(', ', $columns) . ") VALUES ($marks)")->execute($values);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $tenantId, int $id, array $data): void
    {
        $sets = implode(', ', array_map(static fn(string $field) => "$field = ?", self::FIELDS));
        $values = array_map(static fn(string $field) => $data[$field] ?? null, self::FIELDS);
        $this->db->prepare(
            "UPDATE members SET $sets,
                    privacy_consent_at = CASE WHEN privacy_consent = 1 THEN COALESCE(privacy_consent_at, ?) ELSE NULL END,
                    updated_at = ?
              WHERE tenant_id = ? AND id = ?"
        )->execute([...$values, Database::now(), Database::now(), $tenantId, $id]);
    }

    /** Il socio modifica da solo i suoi contatti (D28). */
    public function updateContacts(int $tenantId, int $id, ?string $email, ?string $mobile, ?string $address, ?int $municipalityId, ?string $postalCode): void
    {
        $this->db->prepare(
            'UPDATE members SET email = ?, mobile = ?, address = ?, municipality_id = ?, postal_code = ?, updated_at = ? WHERE tenant_id = ? AND id = ?'
        )->execute([$email, $mobile, $address, $municipalityId, $postalCode, Database::now(), $tenantId, $id]);
    }

    public function setStatus(int $tenantId, int $id, string $status, ?string $reason): void
    {
        $this->db->prepare('UPDATE members SET status = ?, status_reason = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
            ->execute([$status, $reason, Database::now(), $tenantId, $id]);
    }

    public function setPaidYear(int $tenantId, int $id, int $year): void
    {
        $this->db->prepare('UPDATE members SET paid_year = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
            ->execute([$year, Database::now(), $tenantId, $id]);
    }

    public function setUser(int $tenantId, int $id, ?int $userId): void
    {
        $this->db->prepare('UPDATE members SET user_id = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
            ->execute([$userId, Database::now(), $tenantId, $id]);
    }

    public function setPhoto(int $tenantId, int $id, ?string $path): void
    {
        $this->db->prepare('UPDATE members SET photo_path = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
            ->execute([$path, Database::now(), $tenantId, $id]);
    }

    /**
     * Matricola al socio, se non ce l'ha: prefisso + numero progressivo dell'associazione, mai riusato.
     * Il contatore si blocca durante l'assegnazione, così due approvazioni insieme non prendono lo stesso numero.
     */
    public function assignNumber(int $tenantId, int $id): string
    {
        $owned = !$this->db->inTransaction();
        if ($owned) $this->db->beginTransaction();
        try {
            $current = $this->db->prepare('SELECT member_number FROM members WHERE tenant_id = ? AND id = ? FOR UPDATE');
            $current->execute([$tenantId, $id]);
            $existing = $current->fetchColumn();
            if ($existing !== false && $existing !== null && $existing !== '') {
                if ($owned) $this->db->commit();
                return (string) $existing;
            }
            $tenant = $this->db->prepare('SELECT member_number_prefix, member_number_next FROM tenants WHERE id = ? FOR UPDATE');
            $tenant->execute([$tenantId]);
            $row = $tenant->fetch();
            $next = max(1, (int) $row['member_number_next']);
            $exists = $this->db->prepare('SELECT 1 FROM members WHERE tenant_id = ? AND member_number = ?');
            do {
                $number = ($row['member_number_prefix'] ?? '') . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
                $exists->execute([$tenantId, $number]);
                $taken = (bool) $exists->fetchColumn();
                $next++;
            } while ($taken);
            $this->db->prepare('UPDATE members SET member_number = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
                ->execute([$number, Database::now(), $tenantId, $id]);
            $this->db->prepare('UPDATE tenants SET member_number_next = ? WHERE id = ?')->execute([$next, $tenantId]);
            if ($owned) $this->db->commit();
            return $number;
        } catch (\Throwable $error) {
            if ($owned) $this->db->rollBack();
            throw $error;
        }
    }

    /** Socio con la matricola data (per l'accesso con la matricola). */
    public function userIdByNumber(int $tenantId, string $number): ?int
    {
        $statement = $this->db->prepare('SELECT user_id FROM members WHERE tenant_id = ? AND member_number = ? AND user_id IS NOT NULL');
        $statement->execute([$tenantId, $number]);
        $id = $statement->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** Un'altra scheda (diversa da $exceptId) usa già questa email? */
    public function emailTaken(int $tenantId, string $email, int $exceptId = 0): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM members WHERE tenant_id = ? AND email = ? AND id <> ?');
        $statement->execute([$tenantId, $email, $exceptId]);
        return (bool) $statement->fetchColumn();
    }

    public function taxCodeTaken(int $tenantId, string $taxCode, int $exceptId = 0): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM members WHERE tenant_id = ? AND tax_code = ? AND id <> ?');
        $statement->execute([$tenantId, $taxCode, $exceptId]);
        return (bool) $statement->fetchColumn();
    }

    /** @return array<int,string> campo => valore */
    public function fieldValues(int $tenantId, int $memberId): array
    {
        $statement = $this->db->prepare('SELECT field_id, value FROM member_field_values WHERE tenant_id = ? AND member_id = ?');
        $statement->execute([$tenantId, $memberId]);
        return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** @param array<int,string> $values campo => valore; i vuoti si tolgono */
    public function saveFieldValues(int $tenantId, int $memberId, array $values): void
    {
        $delete = $this->db->prepare('DELETE FROM member_field_values WHERE tenant_id = ? AND member_id = ? AND field_id = ?');
        $upsert = $this->db->prepare(
            'INSERT INTO member_field_values (tenant_id, member_id, field_id, value) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value)'
        );
        foreach ($values as $fieldId => $value) {
            if ($value === '') {
                $delete->execute([$tenantId, $memberId, $fieldId]);
            } else {
                $upsert->execute([$tenantId, $memberId, $fieldId, $value]);
            }
        }
    }

    public function addHistory(int $tenantId, int $memberId, string $action, ?string $from, ?string $to, ?string $reason, ?array $by): void
    {
        $this->db->prepare(
            'INSERT INTO member_history (tenant_id, member_id, action, from_value, to_value, reason, by_user_id, by_user_name, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $tenantId, $memberId, $action, $from, $to, $reason,
            $by === null ? null : (int) $by['id'], $by === null ? null : (string) $by['full_name'], Database::now(),
        ]);
    }

    public function history(int $tenantId, int $memberId): array
    {
        $statement = $this->db->prepare(
            'SELECT action, from_value, to_value, reason, by_user_name, created_at
               FROM member_history WHERE tenant_id = ? AND member_id = ? ORDER BY created_at DESC, id DESC'
        );
        $statement->execute([$tenantId, $memberId]);
        return $statement->fetchAll();
    }

    /** Eliminazione definitiva (doc 03 §8): scheda, valori, storico. L'accesso lo toglie chi chiama. */
    public function delete(int $tenantId, int $id): void
    {
        $this->db->prepare('DELETE FROM members WHERE tenant_id = ? AND id = ?')->execute([$tenantId, $id]);
    }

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

    /** @return array{0:string,1:list<mixed>} */
    private function where(int $tenantId, Scope $scope, array $filters): array
    {
        [$scopeSql, $params] = $scope->memberCondition();
        $where = "m.tenant_id = ? AND $scopeSql";
        $params = [$tenantId, ...$params];

        $view = (string) ($filters['view'] ?? '');
        if ($view === 'attivi') {
            $where .= " AND m.status = 'active'";
        } elseif ($view === 'da-approvare') {
            $where .= " AND m.status = 'pending'";
        } elseif ($view === 'non-in-regola') {
            $where .= " AND m.status = 'active' AND COALESCE(m.paid_year, 0) < ?";
            $params[] = self::currentYear();
        }
        if (!empty($filters['unit_path'])) {
            $where .= ' AND u.path LIKE ?';
            $params[] = $filters['unit_path'] . '%';
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where .= " AND (CONCAT(m.last_name, ' ', m.first_name) LIKE ? OR CONCAT(m.first_name, ' ', m.last_name) LIKE ?
                         OR m.member_number LIKE ? OR m.email LIKE ?)";
            array_push($params, $like, $like, $like, $like);
        }
        return [$where, $params];
    }
}
