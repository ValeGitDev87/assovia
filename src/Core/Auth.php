<?php
declare(strict_types=1);

namespace Assovia\Core;

use Assovia\Auth\UserRepository;
use Assovia\Tenant\Brand;
use Flight;

/**
 * Chi è l'utente collegato, a quale associazione appartiene e cosa può fare.
 * Ruoli (doc 02 §2): super admin (staff), amministratore (titolare + fino a 2), responsabile, socio.
 * I controlli si fanno su ogni pagina e ogni azione, non solo nel menu.
 */
final class Auth
{
    private static ?array $user = null;
    private static bool $resolved = false;

    /**
     * Utente collegato, riletto dal database a ogni richiesta: se l'utente o la sua associazione
     * vengono disattivati, l'accesso si chiude subito e non alla scadenza della sessione.
     */
    public static function user(): ?array
    {
        if (self::$resolved) return self::$user;
        self::$resolved = true;

        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) return null;

        self::$user = (new UserRepository())->findActiveById($userId);
        if (self::$user === null) self::forget();
        return self::$user;
    }

    /**
     * Associazione dell'utente collegato. È l'unica fonte ammessa per filtrare i dati:
     * l'associazione non si legge mai da un parametro della richiesta.
     */
    public static function tenantId(): int
    {
        return (int) (self::user()['tenant_id'] ?? 0);
    }

    public static function isPlatformAdmin(?array $user): bool
    {
        return $user !== null && !empty($user['is_platform_admin']);
    }

    public static function isAdmin(?array $user): bool
    {
        return $user !== null && empty($user['is_platform_admin']) && $user['role'] === UserRepository::ROLE_ADMIN;
    }

    public static function isOwner(?array $user): bool
    {
        return self::isAdmin($user) && !empty($user['is_owner']);
    }

    public static function isManager(?array $user): bool
    {
        return $user !== null && empty($user['is_platform_admin']) && $user['role'] === UserRepository::ROLE_MANAGER;
    }

    public static function isMember(?array $user): bool
    {
        return $user !== null && empty($user['is_platform_admin']) && $user['role'] === UserRepository::ROLE_MEMBER;
    }

    /** Pagina iniziale di ciascun ruolo. */
    public static function homePath(array $user): string
    {
        if (self::isPlatformAdmin($user)) return '/admin/associazioni';
        if (self::isMember($user)) return '/app';
        return '/pannello';
    }

    /** Pagina di accesso a cui tornare: quella dell'associazione, o quella dello staff. */
    public static function loginPath(?array $user): string
    {
        if ($user !== null && empty($user['is_platform_admin']) && !empty($user['tenant_slug'])) {
            return '/a/' . $user['tenant_slug'];
        }
        return $user !== null ? '/accesso-staff' : '/';
    }

    /** Ferma la richiesta se nessuno è collegato. Restituisce l'utente negli altri casi. */
    public static function requireUser(): ?array
    {
        $user = self::user();
        if ($user !== null) return $user;

        if (Session::wantsJson()) {
            Flight::response()->header('X-Session-Expired', '1');
            Flight::json(['error' => true, 'message' => 'Sessione non valida o scaduta.'], 401);
        } else {
            $slug = (string) ($_SESSION['last_tenant_slug'] ?? '');
            Flight::redirect($slug !== '' ? '/a/' . $slug : '/');
        }
        return null;
    }

    /** Solo il super admin (staff della piattaforma). */
    public static function requirePlatformAdmin(): ?array
    {
        $user = self::requireUser();
        if ($user === null) return null;
        if (self::isPlatformAdmin($user)) return $user;
        return self::deny($user, 'Questa pagina è riservata allo staff della piattaforma.');
    }

    /**
     * Area di gestione: amministratori e responsabili dell'associazione.
     * $duringSetup = true per le pagine usabili anche prima di finire la procedura guidata.
     */
    public static function requireManagement(bool $duringSetup = false): ?array
    {
        $user = self::requireUser();
        if ($user === null) return null;
        if (!self::isAdmin($user) && !self::isManager($user)) return self::elsewhere($user);
        return $duringSetup ? $user : self::unlessSetupPending($user);
    }

    /** Solo gli amministratori dell'associazione (titolare compreso). */
    public static function requireAdmin(bool $duringSetup = false): ?array
    {
        $user = self::requireUser();
        if ($user === null) return null;
        if (self::isAdmin($user)) return $duringSetup ? $user : self::unlessSetupPending($user);
        if (self::isManager($user)) return self::deny($user, 'Questa pagina è riservata agli amministratori dell\'associazione.');
        return self::elsewhere($user);
    }

    /** Solo il titolare dell'abbonamento: gestisce gli altri amministratori (R14, R21). */
    public static function requireOwner(): ?array
    {
        $user = self::requireAdmin();
        if ($user === null) return null;
        if (self::isOwner($user)) return $user;
        return self::deny($user, 'Solo il titolare dell\'abbonamento può gestire gli amministratori.');
    }

    /** Area del socio (parte "app" del sito, R10). */
    public static function requireMember(): ?array
    {
        $user = self::requireUser();
        if ($user === null) return null;
        if (self::isMember($user)) return $user;
        return self::elsewhere($user);
    }

    public static function login(array $userRow, string $tenantSlug = ''): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $userRow['id'];
        $_SESSION['heartbeat'] = time();
        if ($tenantSlug !== '') $_SESSION['last_tenant_slug'] = $tenantSlug;
        Csrf::rotate();
        self::$resolved = false;
        self::$user = null;
    }

    public static function logout(): void
    {
        $slug = (string) ($_SESSION['last_tenant_slug'] ?? '');
        Session::destroy();
        Session::start();
        if ($slug !== '') $_SESSION['last_tenant_slug'] = $slug;
        self::$resolved = true;
        self::$user = null;
    }

    /** Procedura guidata non ancora conclusa: l'amministratore viene riportato lì da ogni pagina (doc 02 §4). */
    public static function setupPending(?array $user): bool
    {
        return self::isAdmin($user) && empty($user['setup_completed_at']);
    }

    private static function unlessSetupPending(array $user): ?array
    {
        if (!self::setupPending($user)) return $user;
        if (Session::wantsJson()) {
            Flight::json(['error' => true, 'message' => 'Prima concludi la configurazione dell\'associazione.'], 409);
        } else {
            Flight::redirect('/configurazione');
        }
        return null;
    }

    /** Chi apre una pagina non sua viene riportato alla sua pagina iniziale. */
    private static function elsewhere(array $user): ?array
    {
        Flight::redirect(self::homePath($user));
        return null;
    }

    private static function deny(array $user, string $message): ?array
    {
        Logger::warning('Accesso negato', ['user_id' => $user['id'], 'uri' => $_SERVER['REQUEST_URI'] ?? '']);
        if (Session::wantsJson()) {
            Flight::json(['error' => true, 'message' => $message], 403);
        } else {
            View::render('error', [
                'title' => 'Accesso non consentito',
                'message' => $message,
                'brand' => Brand::forUser($user),
                'user' => $user,
            ], 403);
        }
        return null;
    }

    private static function forget(): void
    {
        unset($_SESSION['user_id'], $_SESSION['heartbeat']);
    }
}
