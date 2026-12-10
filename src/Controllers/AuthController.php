<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Auth\Invitations;
use Assovia\Auth\LoginThrottle;
use Assovia\Auth\TokenRepository;
use Assovia\Auth\UserRepository;
use Assovia\Members\MemberRepository;
use Assovia\Core\Auth;
use Assovia\Core\Csrf;
use Assovia\Core\Logger;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Tenant\Brand;
use Assovia\Tenant\TenantRepository;
use Flight;

/**
 * Accesso e uscita. Ogni associazione ha il suo indirizzo di accesso (/a/<nome>) con il suo marchio (R22);
 * lo staff della piattaforma entra da /accesso-staff.
 */
final class AuthController
{
    private const INVALID_REQUEST = 'Richiesta non valida. Ricarica la pagina e riprova.';
    private const MIN_PASSWORD = 10;

    /** Pagina iniziale per chi non è collegato. */
    public function landing(): void
    {
        $user = Auth::user();
        if ($user !== null) {
            Flight::redirect(Auth::homePath($user));
            return;
        }
        View::render('landing', ['title' => 'Benvenuto']);
    }

    public function showTenantLogin(string $slug): void
    {
        $tenant = $this->activeTenant($slug);
        if ($tenant === null) return;

        $user = Auth::user();
        if ($user !== null && (int) $user['tenant_id'] === (int) $tenant['id']) {
            Flight::redirect(Auth::homePath($user));
            return;
        }
        $flash = Session::takeFlash();
        $error = ($flash['kind'] ?? '') === 'error' ? (string) $flash['message'] : '';
        $this->renderLogin($tenant, '', $error, 200, $flash);
    }

    public function tenantLogin(string $slug): void
    {
        $tenant = $this->activeTenant($slug);
        if ($tenant === null) return;

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        if (!Csrf::isValidRequest()) {
            $this->renderLogin($tenant, $email, self::INVALID_REQUEST, 400);
            return;
        }
        if ($email === '' || $password === '' || strlen($email) > 190) {
            $this->renderLogin($tenant, $email, 'Inserisci email (o matricola) e password.', 422);
            return;
        }

        $throttle = new LoginThrottle($tenant['id'] . '|' . $email);
        $blockedFor = $throttle->blockedFor();
        if ($blockedFor > 0) {
            $this->renderLogin($tenant, $email, $this->blockedMessage($blockedFor), 429);
            return;
        }

        // Il socio può entrare anche con la matricola (R22): senza @ si cerca la matricola.
        $users = new UserRepository();
        if (str_contains($email, '@')) {
            $user = $users->findForLogin((int) $tenant['id'], $email);
        } else {
            $userId = (new MemberRepository())->userIdByNumber((int) $tenant['id'], $email);
            $user = $userId === null ? null : $users->findForLoginById((int) $tenant['id'], $userId);
        }
        if (!$this->checkPassword($user, $password)) {
            $this->renderLogin($tenant, $email, $this->failureMessage($throttle, true), 401);
            return;
        }

        $throttle->reset();
        $this->completeLogin($users, $user, $password, $tenant['slug']);
    }

    public function showStaffLogin(): void
    {
        $user = Auth::user();
        if (Auth::isPlatformAdmin($user)) {
            Flight::redirect('/admin/associazioni');
            return;
        }
        $flash = Session::takeFlash();
        $error = ($flash['kind'] ?? '') === 'error' ? (string) $flash['message'] : '';
        $this->renderLogin(null, '', $error, 200, $flash);
    }

    public function staffLogin(): void
    {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        if (!Csrf::isValidRequest()) {
            $this->renderLogin(null, $email, self::INVALID_REQUEST, 400);
            return;
        }
        if ($email === '' || $password === '' || strlen($email) > 190) {
            $this->renderLogin(null, $email, 'Inserisci email e password.', 422);
            return;
        }

        $throttle = new LoginThrottle('staff|' . $email);
        $blockedFor = $throttle->blockedFor();
        if ($blockedFor > 0) {
            $this->renderLogin(null, $email, $this->blockedMessage($blockedFor), 429);
            return;
        }

        $users = new UserRepository();
        $user = $users->findPlatformAdminForLogin($email);
        if (!$this->checkPassword($user, $password)) {
            $this->renderLogin(null, $email, $this->failureMessage($throttle), 401);
            return;
        }

        $throttle->reset();
        $this->completeLogin($users, $user, $password, '');
    }

    public function logout(): void
    {
        $user = Auth::user();
        $destination = Auth::loginPath($user);
        if (Csrf::isValidRequest()) {
            Auth::logout();
            Session::flash('Sei uscito. A presto!');
        }
        Flight::redirect($destination);
    }

    public function showForgot(string $slug): void
    {
        $tenant = $this->activeTenant($slug);
        if ($tenant === null) return;
        $this->renderForgot($tenant, '', '', 200);
    }

    public function showStaffForgot(): void
    {
        $this->renderForgot(null, '', '', 200);
    }

    /** Password dimenticata di amministratori, responsabili e soci di un'associazione. */
    public function forgot(string $slug): void
    {
        $tenant = $this->activeTenant($slug);
        if ($tenant === null) return;
        $this->handleForgot($tenant);
    }

    /** Password dimenticata dello staff della piattaforma. */
    public function staffForgot(): void
    {
        $this->handleForgot(null);
    }

    /**
     * Il link parte solo verso l'email registrata, e la risposta è sempre la stessa:
     * non si rivela quali email esistono. $tenant = null per lo staff della piattaforma.
     */
    private function handleForgot(?array $tenant): void
    {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if (!Csrf::isValidRequest()) {
            $this->renderForgot($tenant, $email, self::INVALID_REQUEST, 400);
            return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->renderForgot($tenant, $email, 'Scrivi l\'email con cui accedi.', 422);
            return;
        }

        $throttle = new LoginThrottle('reset|' . ($tenant['id'] ?? 'staff') . '|' . $email);
        if ($throttle->blockedFor() === 0) {
            $throttle->recordFailure();
            $users = new UserRepository();
            if ($tenant !== null) {
                $tenantId = (int) $tenant['id'];
                $tenantName = (string) $tenant['name'];
                $user = $users->findForLogin($tenantId, $email);
            } else {
                $platform = (new TenantRepository())->findPlatform();
                $tenantId = (int) ($platform['id'] ?? 0);
                $tenantName = 'ASSOVIA';
                $user = $users->findPlatformAdminForLogin($email);
            }
            if ($user !== null && $user['status'] === 'active') {
                $row = $users->findInTenant($tenantId, (int) $user['id']);
                if ($row !== null) Invitations::reset($tenantId, (int) $user['id'], $email, (string) $row['full_name'], $tenantName);
            }
        }
        Session::flash('Se l\'email è registrata, riceverai a breve un link per scegliere una nuova password.');
        Flight::redirect($tenant !== null ? '/a/' . $tenant['slug'] : '/accesso-staff');
    }

    /** Scelta della password da un link di invito o di recupero. */
    public function showPasswordForm(string $token): void
    {
        $row = (new TokenRepository())->findValid($token);
        if ($row === null) {
            $this->renderInvalidToken();
            return;
        }
        $this->renderPasswordForm($row, $token, '', 200);
    }

    public function savePassword(string $token): void
    {
        $tokens = new TokenRepository();
        $row = $tokens->findValid($token);
        if ($row === null) {
            $this->renderInvalidToken();
            return;
        }
        if (!Csrf::isValidRequest()) {
            $this->renderPasswordForm($row, $token, self::INVALID_REQUEST, 400);
            return;
        }

        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        if (mb_strlen($password) < self::MIN_PASSWORD) {
            $this->renderPasswordForm($row, $token, 'La password deve avere almeno ' . self::MIN_PASSWORD . ' caratteri.', 422);
            return;
        }
        if ($password !== $confirm) {
            $this->renderPasswordForm($row, $token, 'Le due password non sono uguali.', 422);
            return;
        }

        (new UserRepository())->updatePasswordHash((int) $row['user_id'], password_hash($password, PASSWORD_DEFAULT));
        $tokens->markUsed((int) $row['tenant_id'], (int) $row['id']);
        Logger::info('Password scelta', ['tenant_id' => $row['tenant_id'], 'by_user_id' => $row['user_id'], 'purpose' => $row['purpose']]);

        Session::flash('Password salvata. Ora puoi entrare.');
        Flight::redirect((int) $row['is_platform'] === 1 ? '/accesso-staff' : '/a/' . $row['tenant_slug']);
    }

    /** Associazione attiva dal nome breve; altrimenti pagina "non trovata" (sospesa = come inesistente per chi entra). */
    private function activeTenant(string $slug): ?array
    {
        $tenant = (new TenantRepository())->findBySlug($slug);
        if ($tenant === null || $tenant['status'] !== TenantRepository::STATUS_ACTIVE) {
            View::render('error', [
                'title' => 'Associazione non disponibile',
                'message' => 'L\'indirizzo non corrisponde a nessuna associazione attiva. Controlla il link che hai ricevuto.',
            ], 404);
            return null;
        }
        return $tenant;
    }

    private function checkPassword(?array $user, string $password): bool
    {
        if ($user !== null && $user['password_hash'] !== null) {
            $ok = password_verify($password, $user['password_hash']);
        } else {
            // Utente inesistente o senza password: stesso lavoro di calcolo, così dai tempi
            // di risposta non si capisce quali email sono registrate.
            password_hash($password, PASSWORD_DEFAULT);
            $ok = false;
        }
        return $ok && $user['status'] === 'active' && $user['tenant_status'] === 'active';
    }

    private function completeLogin(UserRepository $users, array $user, string $password, string $slug): void
    {
        $userId = (int) $user['id'];
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $users->updatePasswordHash($userId, password_hash($password, PASSWORD_DEFAULT));
        }
        $users->recordLogin($userId);
        Auth::login($user, $slug);
        $current = Auth::user();
        Flight::redirect($current !== null ? Auth::homePath($current) : '/');
    }

    private function failureMessage(LoginThrottle $throttle, bool $withNumber = false): string
    {
        $remaining = $throttle->recordFailure();
        return $remaining > 0
            ? ($withNumber ? 'Email (o matricola) o password non corretti.' : 'Email o password non corretti.') . ' Tentativi rimasti: ' . $remaining . '.'
            : $this->blockedMessage(LoginThrottle::WINDOW_SECONDS);
    }

    private function renderLogin(?array $tenant, string $email, string $error, int $status, ?array $flash = null): void
    {
        View::render('login', [
            'title' => 'Accesso',
            'brand' => $tenant !== null ? Brand::fromRow($tenant) : Brand::default(),
            'tenant' => $tenant,
            'email' => $email,
            'error' => $error,
            'notice' => ($flash['kind'] ?? '') === 'ok' ? $flash['message'] : '',
        ], $status);
    }

    private function renderForgot(?array $tenant, string $email, string $error, int $status): void
    {
        View::render('forgot', [
            'title' => 'Password dimenticata',
            'brand' => $tenant !== null ? Brand::fromRow($tenant) : Brand::default(),
            'tenant' => $tenant,
            'email' => $email,
            'error' => $error,
        ], $status);
    }

    private function renderPasswordForm(array $row, string $token, string $error, int $status): void
    {
        View::render('password', [
            'title' => $row['purpose'] === TokenRepository::INVITE ? 'Benvenuto' : 'Nuova password',
            'brand' => Brand::fromRow(['name' => $row['tenant_name'], 'slug' => $row['tenant_slug'],
                'brand_color' => $row['brand_color'], 'logo_path' => $row['logo_path']]),
            'row' => $row,
            'token' => $token,
            'error' => $error,
            'minLength' => self::MIN_PASSWORD,
        ], $status);
    }

    private function renderInvalidToken(): void
    {
        View::render('error', [
            'title' => 'Link non più valido',
            'message' => 'Il link è scaduto o è già stato usato. Chiedi un nuovo invito, oppure usa "Password dimenticata" nella pagina di accesso.',
        ], 410);
    }

    private function blockedMessage(int $seconds): string
    {
        return 'Troppi tentativi. Riprova tra ' . max(1, (int) ceil($seconds / 60)) . ' minuti.';
    }
}
