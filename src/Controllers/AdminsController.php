<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Auth\Invitations;
use Assovia\Auth\UserRepository;
use Assovia\Core\Auth;
use Assovia\Core\Csrf;
use Assovia\Core\Logger;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Tenant\Brand;
use Flight;

/**
 * Amministratori dell'associazione (R14, R17, R21): il titolare ne aggiunge fino a 2, con gli stessi poteri,
 * e può disattivarli o eliminarli. Disattivare un amministratore blocca solo lui: i soci continuano a entrare.
 */
final class AdminsController
{
    private const INVALID_REQUEST = 'Richiesta non valida. Ricarica la pagina e riprova.';

    public function index(): void
    {
        $user = Auth::requireAdmin();
        if ($user === null) return;
        $this->render($user, ['full_name' => '', 'email' => ''], '', 200);
    }

    public function create(): void
    {
        $user = Auth::requireOwner();
        if ($user === null) return;

        $tenantId = (int) $user['tenant_id'];
        $input = [
            'full_name' => trim((string) ($_POST['full_name'] ?? '')),
            'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
        ];
        if (!Csrf::isValidRequest()) {
            $this->render($user, $input, self::INVALID_REQUEST, 400);
            return;
        }

        $users = new UserRepository();
        $error = match (true) {
            count($users->admins($tenantId)) >= UserRepository::MAX_ADMINS
                => 'Hai già ' . UserRepository::MAX_ADMINS . ' amministratori: è il massimo. Elimina un amministratore per aggiungerne un altro.',
            $input['full_name'] === '' || mb_strlen($input['full_name']) > 150 => 'Scrivi nome e cognome.',
            !filter_var($input['email'], FILTER_VALIDATE_EMAIL) || strlen($input['email']) > 190 => 'Scrivi un indirizzo email valido.',
            $users->emailExists($tenantId, $input['email']) => 'Questa email è già usata da un utente della tua associazione.',
            default => '',
        };
        if ($error !== '') {
            $this->render($user, $input, $error, 422);
            return;
        }

        $newId = $users->create($tenantId, $input['email'], null, $input['full_name'], UserRepository::ROLE_ADMIN);
        $link = Invitations::invite($tenantId, $newId, $input['email'], $input['full_name'], (string) $user['tenant_name']);
        Logger::info('Amministratore aggiunto', ['tenant_id' => $tenantId, 'by_user_id' => $user['id'], 'user_id' => $newId]);

        // Il link si mostra una sola volta: il titolare può anche girarlo a mano (es. messaggio).
        $_SESSION['invite_link'] = ['user_id' => $newId, 'link' => $link];
        Session::flash($input['full_name'] . ' è stato aggiunto. Gli abbiamo mandato un\'email con il link per scegliere la password.');
        Flight::redirect('/impostazioni/amministratori');
    }

    public function suspend(int $id): void
    {
        $this->changeStatus($id, UserRepository::STATUS_SUSPENDED, 'è stato disattivato: non può più entrare. I soci continuano ad accedere.');
    }

    public function reactivate(int $id): void
    {
        $this->changeStatus($id, UserRepository::STATUS_ACTIVE, 'è di nuovo attivo.');
    }

    public function delete(int $id): void
    {
        $owner = $this->ownerAndTarget($id, $target);
        if ($owner === null) return;

        (new UserRepository())->delete((int) $owner['tenant_id'], $id);
        Logger::info('Amministratore eliminato', ['tenant_id' => $owner['tenant_id'], 'by_user_id' => $owner['id'], 'user_id' => $id]);
        Session::flash($target['full_name'] . ' è stato eliminato.');
        Flight::redirect('/impostazioni/amministratori');
    }

    /** Nuovo link di invito, per chi non ha ancora scelto la password. */
    public function resendInvite(int $id): void
    {
        $owner = $this->ownerAndTarget($id, $target);
        if ($owner === null) return;

        if ((int) $target['has_password'] === 1) {
            Session::flash($target['full_name'] . ' ha già scelto la password: può usare "Password dimenticata".', 'error');
        } else {
            $link = Invitations::invite((int) $owner['tenant_id'], $id, (string) $target['email'], $target['full_name'], (string) $owner['tenant_name']);
            $_SESSION['invite_link'] = ['user_id' => $id, 'link' => $link];
            Session::flash('Nuovo invito inviato a ' . $target['full_name'] . '.');
        }
        Flight::redirect('/impostazioni/amministratori');
    }

    /**
     * Manda all'amministratore un link per scegliere una nuova password (solo per email:
     * il titolare non vede il link, così non può entrare al suo posto).
     */
    public function sendReset(int $id): void
    {
        $owner = $this->ownerAndTarget($id, $target);
        if ($owner === null) return;

        if ((int) $target['has_password'] === 0 || $target['status'] !== UserRepository::STATUS_ACTIVE || (string) $target['email'] === '') {
            Session::flash($target['full_name'] . ' non ha ancora un accesso attivo: usa "Rimanda invito" o riattivalo.', 'error');
        } else {
            Invitations::reset((int) $owner['tenant_id'], $id, (string) $target['email'], (string) $target['full_name'], (string) $owner['tenant_name']);
            Logger::info('Link per nuova password mandato dal titolare', ['tenant_id' => $owner['tenant_id'], 'by_user_id' => $owner['id'], 'user_id' => $id]);
            Session::flash('Abbiamo mandato a ' . $target['full_name'] . ' un\'email con il link per scegliere una nuova password. La password attuale resta valida finché non la cambia.');
        }
        Flight::redirect('/impostazioni/amministratori');
    }

    private function changeStatus(int $id, string $status, string $message): void
    {
        $owner = $this->ownerAndTarget($id, $target);
        if ($owner === null) return;

        (new UserRepository())->setStatus((int) $owner['tenant_id'], $id, $status);
        Logger::info('Stato amministratore cambiato', [
            'tenant_id' => $owner['tenant_id'], 'by_user_id' => $owner['id'], 'user_id' => $id, 'status' => $status,
        ]);
        Session::flash($target['full_name'] . ' ' . $message);
        Flight::redirect('/impostazioni/amministratori');
    }

    /**
     * Controlli comuni alle azioni su un amministratore: titolare collegato, richiesta valida,
     * amministratore della stessa associazione e diverso dal titolare. Altrimenti "non esiste" (404).
     */
    private function ownerAndTarget(int $id, ?array &$target): ?array
    {
        $owner = Auth::requireOwner();
        if ($owner === null) return null;

        if (!Csrf::isValidRequest()) {
            Session::flash(self::INVALID_REQUEST, 'error');
            Flight::redirect('/impostazioni/amministratori');
            return null;
        }
        $target = (new UserRepository())->findInTenant((int) $owner['tenant_id'], $id);
        if ($target === null || $target['role'] !== UserRepository::ROLE_ADMIN || (int) $target['is_owner'] === 1) {
            Flight::notFound();
            return null;
        }
        return $owner;
    }

    private function render(array $user, array $input, string $error, int $status): void
    {
        $invite = $_SESSION['invite_link'] ?? null;
        unset($_SESSION['invite_link']);

        View::render('settings/admins', [
            'title' => 'Amministratori',
            'brand' => Brand::forUser($user),
            'user' => $user,
            'admins' => (new UserRepository())->admins((int) $user['tenant_id']),
            'max' => UserRepository::MAX_ADMINS,
            'isOwner' => Auth::isOwner($user),
            'input' => $input,
            'error' => $error,
            'invite' => is_array($invite) ? $invite : null,
            'flash' => Session::takeFlash(),
        ], $status);
    }
}
