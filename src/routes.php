<?php
declare(strict_types=1);

// Elenco di tutti gli indirizzi dell'applicazione.

use Assovia\Controllers\Admin\TenantsController;
use Assovia\Controllers\AdminsController;
use Assovia\Controllers\AuthController;
use Assovia\Controllers\HealthController;
use Assovia\Controllers\HomeController;

Flight::route('GET /health', static fn() => (new HealthController())->show());

// Pagina iniziale e accesso. Ogni associazione ha il suo indirizzo di accesso (R22).
Flight::route('GET /', static fn() => (new AuthController())->landing());
Flight::route('GET /a/@slug:[a-z0-9-]+', static fn(string $slug) => (new AuthController())->showTenantLogin($slug));
Flight::route('POST /a/@slug:[a-z0-9-]+', static fn(string $slug) => (new AuthController())->tenantLogin($slug));
Flight::route('GET /a/@slug:[a-z0-9-]+/password-dimenticata', static fn(string $slug) => (new AuthController())->showForgot($slug));
Flight::route('POST /a/@slug:[a-z0-9-]+/password-dimenticata', static fn(string $slug) => (new AuthController())->forgot($slug));
Flight::route('GET /password/@token:[A-Za-z0-9_-]+', static fn(string $token) => (new AuthController())->showPasswordForm($token));
Flight::route('POST /password/@token:[A-Za-z0-9_-]+', static fn(string $token) => (new AuthController())->savePassword($token));
Flight::route('GET /accesso-staff/password-dimenticata', static fn() => (new AuthController())->showStaffForgot());
Flight::route('POST /accesso-staff/password-dimenticata', static fn() => (new AuthController())->staffForgot());
Flight::route('GET /accesso-staff', static fn() => (new AuthController())->showStaffLogin());
Flight::route('POST /accesso-staff', static fn() => (new AuthController())->staffLogin());
Flight::route('POST /esci', static fn() => (new AuthController())->logout());

// Gestione (amministratori e responsabili) e area del socio.
Flight::route('GET /pannello', static fn() => (new HomeController())->panel());
Flight::route('GET /app', static fn() => (new HomeController())->memberHome());

// Impostazioni: amministratori dell'associazione (li gestisce solo il titolare).
Flight::route('GET /impostazioni/amministratori', static fn() => (new AdminsController())->index());
Flight::route('POST /impostazioni/amministratori', static fn() => (new AdminsController())->create());
Flight::route('POST /impostazioni/amministratori/@id:[0-9]+/disattiva', static fn(string $id) => (new AdminsController())->suspend((int) $id));
Flight::route('POST /impostazioni/amministratori/@id:[0-9]+/riattiva', static fn(string $id) => (new AdminsController())->reactivate((int) $id));
Flight::route('POST /impostazioni/amministratori/@id:[0-9]+/elimina', static fn(string $id) => (new AdminsController())->delete((int) $id));
Flight::route('POST /impostazioni/amministratori/@id:[0-9]+/invito', static fn(string $id) => (new AdminsController())->resendInvite((int) $id));

// Area del super admin: associazioni e loro amministratori, mai i soci (R13).
Flight::route('GET /admin', static fn() => Flight::redirect('/admin/associazioni'));
Flight::route('GET /admin/associazioni', static fn() => (new TenantsController())->index());
Flight::route('GET /admin/associazioni/nuova', static fn() => (new TenantsController())->newForm());
Flight::route('POST /admin/associazioni/nuova', static fn() => (new TenantsController())->create());
Flight::route('GET /admin/associazioni/@id:[0-9]+', static fn(string $id) => (new TenantsController())->show((int) $id));
Flight::route('POST /admin/associazioni/@id:[0-9]+/disattiva', static fn(string $id) => (new TenantsController())->suspend((int) $id));
Flight::route('POST /admin/associazioni/@id:[0-9]+/riattiva', static fn(string $id) => (new TenantsController())->reactivate((int) $id));
Flight::route('POST /admin/associazioni/@id:[0-9]+/elimina', static fn(string $id) => (new TenantsController())->delete((int) $id));
Flight::route(
    'POST /admin/associazioni/@id:[0-9]+/amministratori/@user:[0-9]+/@action:disattiva|riattiva|elimina',
    static fn(string $id, string $user, string $action) => (new TenantsController())->userAction((int) $id, (int) $user, $action)
);
