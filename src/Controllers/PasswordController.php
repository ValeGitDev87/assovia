<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Auth\PasswordChange;
use Assovia\Core\Auth;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Tenant\Brand;
use Flight;

/**
 * "La mia password" per chi gestisce: staff della piattaforma (/admin/password)
 * e amministratori e responsabili dell'associazione (/impostazioni/password).
 * I soci la cambiano dal Profilo dell'app.
 */
final class PasswordController
{
    public const STAFF_PATH = '/admin/password';
    public const MANAGEMENT_PATH = '/impostazioni/password';

    public function staffForm(): void
    {
        $user = Auth::requirePlatformAdmin();
        if ($user !== null) $this->render($user, true, '', 200);
    }

    public function staffSave(): void
    {
        $user = Auth::requirePlatformAdmin();
        if ($user !== null) $this->save($user, true);
    }

    public function managementForm(): void
    {
        $user = Auth::requireManagement(true);
        if ($user !== null) $this->render($user, false, '', 200);
    }

    public function managementSave(): void
    {
        $user = Auth::requireManagement(true);
        if ($user !== null) $this->save($user, false);
    }

    private function save(array $user, bool $staff): void
    {
        $error = PasswordChange::fromPost($user);
        if ($error !== '') {
            $this->render($user, $staff, $error, 422);
            return;
        }
        Session::flash('Password cambiata. Dal prossimo accesso usa quella nuova.');
        Flight::redirect($staff ? self::STAFF_PATH : self::MANAGEMENT_PATH);
    }

    private function render(array $user, bool $staff, string $error, int $status): void
    {
        View::render('account/password', [
            'title' => 'La mia password',
            'brand' => $staff ? Brand::default() : Brand::forUser($user),
            'user' => $user,
            'action' => $staff ? self::STAFF_PATH : self::MANAGEMENT_PATH,
            'loginPlace' => $staff ? '"Accesso staff"' : 'la pagina di accesso di ' . $user['tenant_name'],
            'error' => $error,
            'minPassword' => PasswordChange::MIN_LENGTH,
            'flash' => Session::takeFlash(),
        ], $status);
    }
}
