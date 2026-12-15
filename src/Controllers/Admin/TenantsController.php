<?php
declare(strict_types=1);

namespace Assovia\Controllers\Admin;

use Assovia\Auth\Invitations;
use Assovia\Auth\UserRepository;
use Assovia\Core\Auth;
use Assovia\Core\Csrf;
use Assovia\Core\Database;
use Assovia\Core\Logger;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Tenant\Brand;
use Assovia\Tenant\TenantRepository;
use Flight;

/**
 * Area del super admin (doc 02 §7.1): le associazioni e i loro amministratori. Mai i soci (R13).
 * Disattivare l'associazione (o il suo titolare, R17) ferma tutti, soci compresi.
 */
final class TenantsController
{
    private const INVALID_REQUEST = 'Richiesta non valida. Ricarica la pagina e riprova.';

    /** Parola da scrivere per confermare l'eliminazione: un clic per sbaglio non basta. */
    public const DELETE_WORD = 'ELIMINA';

    public function index(): void
    {
        $admin = Auth::requirePlatformAdmin();
        if ($admin === null) return;

        View::render('admin/tenants', [
            'title' => 'Associazioni',
            'brand' => Brand::default(),
            'user' => $admin,
            'tenants' => (new TenantRepository())->allForPlatformAdmin(),
            'flash' => Session::takeFlash(),
        ]);
    }

    public function newForm(): void
    {
        $admin = Auth::requirePlatformAdmin();
        if ($admin === null) return;
        $this->renderNew($admin, ['name' => '', 'owner_name' => '', 'owner_email' => '', 'is_demo' => '1'], '', 200);
    }

    /** Nuova associazione con il suo titolare. La password generata si mostra una sola volta. */
    public function create(): void
    {
        $admin = Auth::requirePlatformAdmin();
        if ($admin === null) return;

        $input = [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'owner_name' => trim((string) ($_POST['owner_name'] ?? '')),
            'owner_email' => strtolower(trim((string) ($_POST['owner_email'] ?? ''))),
            'is_demo' => !empty($_POST['is_demo']) ? '1' : '',
        ];
        if (!Csrf::isValidRequest()) {
            $this->renderNew($admin, $input, self::INVALID_REQUEST, 400);
            return;
        }
        $error = match (true) {
            $input['name'] === '' || mb_strlen($input['name']) > 150 => 'Scrivi il nome dell\'associazione (massimo 150 caratteri).',
            $input['owner_name'] === '' || mb_strlen($input['owner_name']) > 150 => 'Scrivi nome e cognome del titolare.',
            !filter_var($input['owner_email'], FILTER_VALIDATE_EMAIL) || strlen($input['owner_email']) > 190 => 'Scrivi un\'email valida per il titolare.',
            default => '',
        };
        if ($error !== '') {
            $this->renderNew($admin, $input, $error, 422);
            return;
        }

        $password = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
        $pdo = Database::pdo();
        $tenants = new TenantRepository($pdo);
        $pdo->beginTransaction();
        try {
            $slug = $tenants->uniqueSlug($input['name']);
            $tenantId = $tenants->create($input['name'], $slug, $input['is_demo'] === '1');
            (new UserRepository($pdo))->create(
                $tenantId, $input['owner_email'], password_hash($password, PASSWORD_DEFAULT), $input['owner_name'], UserRepository::ROLE_ADMIN, true
            );
            $pdo->commit();
        } catch (\Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }

        Logger::info('Associazione creata', ['tenant_id' => $tenantId, 'by_user_id' => $admin['id'], 'is_demo' => $input['is_demo'] === '1']);
        $_SESSION['new_tenant_secret'] = ['tenant_id' => $tenantId, 'email' => $input['owner_email'], 'password' => $password, 'slug' => $slug];
        Flight::redirect('/admin/associazioni/' . $tenantId);
    }

    public function show(int $id): void
    {
        $admin = Auth::requirePlatformAdmin();
        if ($admin === null) return;

        $tenant = $this->findTenant($id);
        if ($tenant === null) return;

        $secret = $_SESSION['new_tenant_secret'] ?? null;
        unset($_SESSION['new_tenant_secret']);
        if (!is_array($secret) || (int) $secret['tenant_id'] !== $id) $secret = null;

        View::render('admin/tenant', [
            'title' => $tenant['name'],
            'brand' => Brand::default(),
            'user' => $admin,
            'tenant' => $tenant,
            'admins' => (new UserRepository())->admins($id),
            'secret' => $secret,
            'flash' => Session::takeFlash(),
        ]);
    }

    public function suspend(int $id): void
    {
        $this->changeTenantStatus($id, TenantRepository::STATUS_SUSPENDED,
            'è disattivata: non entra più nessuno, soci compresi. I dati restano.');
    }

    public function reactivate(int $id): void
    {
        $this->changeTenantStatus($id, TenantRepository::STATUS_ACTIVE, 'è di nuovo attiva.');
    }

    /** R38: l'associazione chiede di cambiare la struttura; lo staff riapre la modifica per un salvataggio. */
    public function unlockStructure(int $id): void
    {
        $admin = $this->guardPost($id, $tenant);
        if ($admin === null) return;
        $unlock = ($_POST['azione'] ?? '') !== 'blocca';
        (new \Assovia\Tenant\SettingsRepository())->setStructureUnlocked($id, $unlock);
        Logger::info($unlock ? 'Struttura riaperta dallo staff' : 'Struttura richiusa dallo staff', ['tenant_id' => $id, 'by_user_id' => $admin['id']]);
        Session::flash($unlock
            ? 'Struttura riaperta: l\'associazione può cambiarla una volta da "Come è organizzata". Dopo il salvataggio si richiude da sola.'
            : 'Struttura di nuovo bloccata.');
        Flight::redirect('/admin/associazioni/' . $id);
    }

    public function delete(int $id): void
    {
        $admin = $this->guardPost($id, $tenant);
        if ($admin === null) return;

        if (strtoupper(trim((string) ($_POST['conferma'] ?? ''))) !== self::DELETE_WORD) {
            Session::flash('Per eliminare scrivi ELIMINA nella casella di conferma.', 'error');
            Flight::redirect('/admin/associazioni/' . $id);
            return;
        }
        (new TenantRepository())->delete($id);
        Logger::warning('Associazione eliminata', ['tenant_id' => $id, 'by_user_id' => $admin['id'], 'name' => $tenant['name']]);
        Session::flash('L\'associazione ' . $tenant['name'] . ' è stata eliminata con tutti i suoi dati.');
        Flight::redirect('/admin/associazioni');
    }

    /** Disattiva, riattiva o elimina un amministratore che non è il titolare; a tutti (titolare compreso) può mandare il link per una nuova password. */
    public function userAction(int $id, int $userId, string $action): void
    {
        $admin = $this->guardPost($id, $tenant);
        if ($admin === null) return;

        $users = new UserRepository();
        $target = $users->findInTenant($id, $userId);
        if ($target === null || $target['role'] !== UserRepository::ROLE_ADMIN || ((int) $target['is_owner'] === 1 && $action !== 'password')) {
            Flight::notFound();
            return;
        }

        if ($action === 'password') {
            // Solo per email: lo staff non vede né il link né la password.
            if ((int) $target['has_password'] === 0 || $target['status'] !== UserRepository::STATUS_ACTIVE || (string) $target['email'] === '') {
                Session::flash($target['full_name'] . ' non ha un accesso attivo: il link non è stato mandato.', 'error');
            } else {
                Invitations::reset($id, $userId, (string) $target['email'], (string) $target['full_name'], (string) $tenant['name']);
                Logger::info('Link per nuova password mandato dallo staff', ['tenant_id' => $id, 'by_user_id' => $admin['id'], 'user_id' => $userId]);
                Session::flash('Abbiamo mandato a ' . $target['full_name'] . ' un\'email con il link per scegliere una nuova password.');
            }
            Flight::redirect('/admin/associazioni/' . $id);
            return;
        }

        match ($action) {
            'disattiva' => $users->setStatus($id, $userId, UserRepository::STATUS_SUSPENDED),
            'riattiva' => $users->setStatus($id, $userId, UserRepository::STATUS_ACTIVE),
            'elimina' => $users->delete($id, $userId),
        };
        Logger::info('Amministratore modificato dallo staff', [
            'tenant_id' => $id, 'by_user_id' => $admin['id'], 'user_id' => $userId, 'action' => $action,
        ]);
        $messages = ['disattiva' => 'è stato disattivato (i soci continuano ad accedere).', 'riattiva' => 'è di nuovo attivo.', 'elimina' => 'è stato eliminato.'];
        Session::flash($target['full_name'] . ' ' . $messages[$action]);
        Flight::redirect('/admin/associazioni/' . $id);
    }

    private function changeTenantStatus(int $id, string $status, string $message): void
    {
        $admin = $this->guardPost($id, $tenant);
        if ($admin === null) return;

        (new TenantRepository())->setStatus($id, $status);
        Logger::info('Stato associazione cambiato', ['tenant_id' => $id, 'by_user_id' => $admin['id'], 'status' => $status]);
        Session::flash('L\'associazione ' . $tenant['name'] . ' ' . $message);
        Flight::redirect('/admin/associazioni/' . $id);
    }

    private function guardPost(int $id, ?array &$tenant): ?array
    {
        $admin = Auth::requirePlatformAdmin();
        if ($admin === null) return null;

        $tenant = $this->findTenant($id);
        if ($tenant === null) return null;

        if (!Csrf::isValidRequest()) {
            Session::flash(self::INVALID_REQUEST, 'error');
            Flight::redirect('/admin/associazioni/' . $id);
            return null;
        }
        return $admin;
    }

    /** Associazione cliente; l'associazione interna dello staff non si apre né si modifica da qui. */
    private function findTenant(int $id): ?array
    {
        $tenant = (new TenantRepository())->findById($id);
        if ($tenant === null || (int) $tenant['is_platform'] === 1) {
            Flight::notFound();
            return null;
        }
        return $tenant;
    }

    private function renderNew(array $admin, array $input, string $error, int $status): void
    {
        View::render('admin/tenant-new', [
            'title' => 'Nuova associazione',
            'brand' => Brand::default(),
            'user' => $admin,
            'input' => $input,
            'error' => $error,
        ], $status);
    }
}
