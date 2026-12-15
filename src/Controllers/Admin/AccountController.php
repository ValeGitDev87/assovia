<?php
declare(strict_types=1);

namespace Assovia\Controllers\Admin;

use Assovia\Auth\LoginThrottle;
use Assovia\Auth\UserRepository;
use Assovia\Core\Auth;
use Assovia\Core\Csrf;
use Assovia\Core\Database;
use Assovia\Core\Logger;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Tenant\Brand;
use Flight;

/**
 * Staff della piattaforma: cambio della propria password (serve quella attuale).
 * Troppi errori sulla password attuale bloccano la pagina per un po', come l'accesso.
 */
final class AccountController
{
    private const INVALID_REQUEST = 'Richiesta non valida. Ricarica la pagina e riprova.';
    private const MIN_PASSWORD = 10;

    public function passwordForm(): void
    {
        $admin = Auth::requirePlatformAdmin();
        if ($admin === null) return;
        $this->render($admin, '', 200);
    }

    public function changePassword(): void
    {
        $admin = Auth::requirePlatformAdmin();
        if ($admin === null) return;
        $current = (string) ($_POST['current_password'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $statement = Database::pdo()->prepare('SELECT password_hash FROM users WHERE id = ? AND is_platform_admin = 1');
        $statement->execute([(int) $admin['id']]);
        $hash = (string) $statement->fetchColumn();

        $throttle = new LoginThrottle('staff-password|' . (int) $admin['id']);
        $blockedFor = $throttle->blockedFor();
        $wrongCurrent = static function () use ($throttle): string {
            $remaining = $throttle->recordFailure();
            return $remaining > 0
                ? 'La password attuale non è corretta. Tentativi rimasti: ' . $remaining . '.'
                : 'Troppi tentativi. Riprova tra ' . (int) ceil(LoginThrottle::WINDOW_SECONDS / 60) . ' minuti.';
        };

        $error = match (true) {
            !Csrf::isValidRequest() => self::INVALID_REQUEST,
            $blockedFor > 0 => 'Troppi tentativi. Riprova tra ' . max(1, (int) ceil($blockedFor / 60)) . ' minuti.',
            $hash === '' || !password_verify($current, $hash) => $wrongCurrent(),
            mb_strlen($password) < self::MIN_PASSWORD => 'La nuova password deve avere almeno ' . self::MIN_PASSWORD . ' caratteri.',
            $password !== $confirm => 'Le due password nuove non sono uguali.',
            $password === $current => 'La nuova password deve essere diversa da quella attuale.',
            default => '',
        };
        if ($error !== '') {
            $this->render($admin, $error, 422);
            return;
        }
        $throttle->reset();
        (new UserRepository())->updatePasswordHash((int) $admin['id'], password_hash($password, PASSWORD_DEFAULT));
        session_regenerate_id(true);
        Logger::info('Password cambiata dallo staff', ['by_user_id' => $admin['id']]);
        Session::flash('Password cambiata. Dal prossimo accesso usa quella nuova.');
        Flight::redirect('/admin/password');
    }

    private function render(array $admin, string $error, int $status): void
    {
        View::render('admin/password', [
            'title' => 'La mia password',
            'brand' => Brand::default(),
            'user' => $admin,
            'error' => $error,
            'minPassword' => self::MIN_PASSWORD,
            'flash' => Session::takeFlash(),
        ], $status);
    }
}
