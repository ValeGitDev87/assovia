<?php
declare(strict_types=1);

namespace Assovia\Members;

use Assovia\Auth\Invitations;
use Assovia\Auth\UserRepository;
use Assovia\Core\Auth;
use Assovia\Core\Logger;
use RuntimeException;

/**
 * Cosa succede a un socio (doc 03): inserimento, approvazione, stati, anno pagato, accesso all'app.
 * Ogni passaggio finisce nello storico del socio, con chi l'ha fatto.
 */
final class MemberService
{
    /** Passaggi di stato ammessi: azione => [stati di partenza, stato di arrivo, motivo obbligatorio]. */
    public const ACTIONS = [
        'approva' => [[MemberRepository::STATUS_PENDING], MemberRepository::STATUS_ACTIVE, false],
        'respingi' => [[MemberRepository::STATUS_PENDING], MemberRepository::STATUS_REJECTED, true],
        'rimanda' => [[MemberRepository::STATUS_REJECTED], MemberRepository::STATUS_PENDING, false],
        'sospendi' => [[MemberRepository::STATUS_ACTIVE], MemberRepository::STATUS_SUSPENDED, true],
        'riattiva' => [[MemberRepository::STATUS_SUSPENDED, MemberRepository::STATUS_CEASED], MemberRepository::STATUS_ACTIVE, false],
        'cessa' => [[MemberRepository::STATUS_ACTIVE, MemberRepository::STATUS_SUSPENDED], MemberRepository::STATUS_CEASED, true],
    ];

    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    private MemberRepository $members;
    private UserRepository $users;

    public function __construct()
    {
        $this->members = new MemberRepository();
        $this->users = new UserRepository();
    }

    /** Chi può approvare: l'amministratore sempre; il responsabile se l'associazione lo prevede (passo 5). */
    public static function canApprove(array $user): bool
    {
        return Auth::isAdmin($user) || (Auth::isManager($user) && ($user['approval_mode'] ?? '') === 'managers');
    }

    /** Senza approvazione il socio è subito attivo (doc 03 §3.1). */
    public static function needsApproval(array $user): bool
    {
        return ($user['approval_mode'] ?? 'none') !== 'none';
    }

    /**
     * Nuovo socio. Attivo subito se l'associazione non usa l'approvazione, o se chi lo inserisce
     * sceglie "Salva e approva"; altrimenti in attesa.
     * @return array{id:int,status:string,number:?string,link:?string}
     */
    public function create(array $by, array $data, array $fieldValues, bool $approveNow, bool $invite): array
    {
        $tenantId = (int) $by['tenant_id'];
        $active = !self::needsApproval($by) || ($approveNow && self::canApprove($by));
        $status = $active ? MemberRepository::STATUS_ACTIVE : MemberRepository::STATUS_PENDING;

        $id = $this->members->transaction(function () use ($tenantId, $data, $fieldValues, $status, $by): int {
            $id = $this->members->create($tenantId, $data, $status, (int) $by['id']);
            $this->members->saveFieldValues($tenantId, $id, $fieldValues);
            $this->members->addHistory($tenantId, $id, 'created', null, $status, null, $by);
            return $id;
        });
        Logger::info('Socio inserito', ['tenant_id' => $tenantId, 'by_user_id' => $by['id'], 'member_id' => $id, 'status' => $status]);

        $number = null;
        $link = null;
        if ($active) [$number, $link] = $this->afterActivation($by, $id, $invite);
        return ['id' => $id, 'status' => $status, 'number' => $number, 'link' => $link];
    }

    /**
     * Cambio di stato (approva, respingi, sospendi, riattiva, cessa, rimanda in approvazione).
     * @return array{number:?string,link:?string}
     * @throws RuntimeException con un messaggio da mostrare
     */
    public function changeStatus(array $by, array $member, string $action, string $reason, bool $invite = true): array
    {
        if (!isset(self::ACTIONS[$action])) throw new RuntimeException('Azione non valida.');
        [$from, $to, $needsReason] = self::ACTIONS[$action];
        if (!in_array($member['status'], $from, true)) throw new RuntimeException('Questa azione non si può fare sullo stato attuale del socio.');
        if (in_array($action, ['approva', 'respingi'], true) && !self::canApprove($by)) {
            throw new RuntimeException('In questa associazione i nuovi soci li approva l\'amministratore.');
        }
        if ($needsReason && $reason === '') throw new RuntimeException('Scrivi il motivo: resta nello storico del socio.');

        $tenantId = (int) $by['tenant_id'];
        $id = (int) $member['id'];
        $this->members->setStatus($tenantId, $id, $to, $reason !== '' ? $reason : null);
        $this->members->addHistory($tenantId, $id, 'status', $member['status'], $to, $reason !== '' ? $reason : null, $by);
        Logger::info('Stato del socio cambiato', ['tenant_id' => $tenantId, 'by_user_id' => $by['id'], 'member_id' => $id, 'status' => $to]);

        if ($to === MemberRepository::STATUS_ACTIVE) {
            // Alla prima attivazione arriva l'invito per l'app; chi rientra ha già il suo accesso.
            [$number, $link] = $this->afterActivation($by, $id, $invite && empty($member['user_id']));
            return ['number' => $number, 'link' => $link];
        }
        return ['number' => null, 'link' => null];
    }

    /** Segna l'anno pagato (R5): senza importi, solo l'anno. */
    public function markPaid(array $by, array $member, int $year): void
    {
        $tenantId = (int) $by['tenant_id'];
        $this->members->setPaidYear($tenantId, (int) $member['id'], $year);
        $this->members->addHistory($tenantId, (int) $member['id'], 'paid', $member['paid_year'] !== null ? (string) $member['paid_year'] : null, (string) $year, null, $by);
    }

    /**
     * Invito per scegliere la password (serve l'email). Crea l'accesso se non c'è ancora.
     * @return string il link, da mostrare una volta a chi gestisce (se l'email non arriva)
     */
    public function sendInvite(array $by, array $member): string
    {
        if (empty($member['email'])) throw new RuntimeException('Il socio non ha l\'email: usa la password provvisoria.');
        if ($member['status'] !== MemberRepository::STATUS_ACTIVE) throw new RuntimeException('Solo un socio attivo può entrare nell\'app.');
        $userId = $this->ensureUser($by, $member);
        $tenantId = (int) $by['tenant_id'];
        $link = Invitations::invite($tenantId, $userId, (string) $member['email'], $member['first_name'] . ' ' . $member['last_name'], (string) $by['tenant_name']);
        $this->members->addHistory($tenantId, (int) $member['id'], 'invite', null, (string) $member['email'], null, $by);
        return $link;
    }

    /**
     * Password provvisoria per chi non ha l'email (D24): si vede una volta sola e si consegna a mano.
     * Al primo accesso il socio deve cambiarla.
     */
    public function temporaryPassword(array $by, array $member): string
    {
        if ($member['status'] !== MemberRepository::STATUS_ACTIVE) throw new RuntimeException('Solo un socio attivo può entrare nell\'app.');
        $userId = $this->ensureUser($by, $member);
        $password = '';
        for ($i = 0; $i < 10; $i++) {
            $password .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            if ($i === 4) $password .= '-';
        }
        $this->users->setTemporaryPassword((int) $by['tenant_id'], $userId, password_hash($password, PASSWORD_DEFAULT));
        $this->members->addHistory((int) $by['tenant_id'], (int) $member['id'], 'temp_password', null, null, null, $by);
        return $password;
    }

    /** Dopo una modifica della scheda: email e nome dell'accesso seguono quelli del socio. */
    public function syncUser(int $tenantId, array $member, ?string $email, string $fullName): void
    {
        if (!empty($member['user_id'])) $this->users->updateEmailAndName($tenantId, (int) $member['user_id'], $email, $fullName);
    }

    /** L'email è libera per l'accesso? (unica dentro l'associazione, anche rispetto ad amministratori e responsabili) */
    public function emailFreeForAccess(int $tenantId, string $email, ?int $ownUserId): bool
    {
        $id = $this->users->idByEmail($tenantId, $email);
        return $id === null || $id === $ownUserId;
    }

    /** Eliminazione definitiva (doc 03 §8): dati, foto e accesso. */
    public function delete(array $by, array $member): void
    {
        $tenantId = (int) $by['tenant_id'];
        $this->members->transaction(function () use ($tenantId, $member): void {
            $this->members->delete($tenantId, (int) $member['id']);
            if (!empty($member['user_id'])) $this->users->deleteMemberUser($tenantId, (int) $member['user_id']);
        });
        PhotoStore::remove($member['photo_path'] ?? null);
        Logger::warning('Socio eliminato definitivamente', ['tenant_id' => $tenantId, 'by_user_id' => $by['id'], 'member_id' => $member['id']]);
    }

    /** @return array{0:string,1:?string} matricola e link di invito (se mandato) */
    private function afterActivation(array $by, int $id, bool $invite): array
    {
        $tenantId = (int) $by['tenant_id'];
        $number = $this->members->assignNumber($tenantId, $id);
        $member = $this->members->find($tenantId, \Assovia\Structure\Scope::everything(), $id);
        $link = null;
        if ($invite && $member !== null && !empty($member['email'])) {
            try {
                $link = $this->sendInvite($by, $member);
            } catch (RuntimeException) {
                $link = null; // es. email già usata da un amministratore: si sistema dalla scheda
            }
        }
        return [$number, $link];
    }

    /** Accesso del socio: lo crea la prima volta (ruolo socio, senza password). */
    private function ensureUser(array $by, array $member): int
    {
        if (!empty($member['user_id'])) return (int) $member['user_id'];
        $tenantId = (int) $by['tenant_id'];
        $email = !empty($member['email']) ? strtolower((string) $member['email']) : null;
        if ($email !== null && $this->users->emailExists($tenantId, $email)) {
            throw new RuntimeException('Questa email è già usata da un altro accesso dell\'associazione (es. un amministratore).');
        }
        $userId = $this->users->create($tenantId, $email, null, $member['first_name'] . ' ' . $member['last_name'], UserRepository::ROLE_MEMBER);
        $this->members->setUser($tenantId, (int) $member['id'], $userId);
        return $userId;
    }
}
