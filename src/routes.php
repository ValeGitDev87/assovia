<?php
declare(strict_types=1);

// Elenco di tutti gli indirizzi dell'applicazione.

use Assovia\Controllers\Admin\TenantsController;
use Assovia\Controllers\AdminsController;
use Assovia\Controllers\AuthController;
use Assovia\Controllers\GeoController;
use Assovia\Controllers\HealthController;
use Assovia\Controllers\HomeController;
use Assovia\Controllers\LogoController;
use Assovia\Controllers\MemberAppController;
use Assovia\Controllers\MembersController;
use Assovia\Controllers\EventsController;
use Assovia\Controllers\InstallController;
use Assovia\Controllers\NewsController;
use Assovia\Controllers\PasswordController;
use Assovia\Controllers\SetupController;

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

// Logo dell'associazione: pubblico, compare anche nella pagina di accesso.
// App installabile sul telefono (R43): pubbliche come il logo.
Flight::route('GET /a/@slug:[a-z0-9-]+/manifest.webmanifest', static fn(string $slug) => (new InstallController())->manifest($slug));
Flight::route('GET /a/@slug:[a-z0-9-]+/icona/@size:[0-9]{3}', static fn(string $slug, string $size) => (new InstallController())->icon($slug, (int) $size, false));
Flight::route('GET /a/@slug:[a-z0-9-]+/icona/@size:[0-9]{3}/ritagliabile', static fn(string $slug, string $size) => (new InstallController())->icon($slug, (int) $size, true));
Flight::route('GET /sw.js', static fn() => (new InstallController())->serviceWorker());
Flight::route('GET /offline', static fn() => (new InstallController())->offline());
Flight::route('GET /logo/@slug:[a-z0-9-]+/@file:t[0-9]+-[a-f0-9]{16}\.png', static fn(string $slug, string $file) => (new LogoController())->show($slug, $file));

// Gestione (amministratori e responsabili) e area del socio.
Flight::route('GET /pannello', static fn() => (new HomeController())->panel());

// Soci dal lato di chi gestisce (doc 03): amministratori ovunque, responsabili nel loro ambito.
Flight::route('GET /soci', static fn() => (new MembersController())->index());
Flight::route('GET /soci/nuovo', static fn() => (new MembersController())->newForm());
Flight::route('POST /soci/nuovo', static fn() => (new MembersController())->create());
Flight::route('POST /soci/approva', static fn() => (new MembersController())->approveMany());
Flight::route('GET /soci/@id:[0-9]+', static fn(string $id) => (new MembersController())->show((int) $id));
Flight::route('GET /soci/@id:[0-9]+/modifica', static fn(string $id) => (new MembersController())->editForm((int) $id));
Flight::route('POST /soci/@id:[0-9]+/modifica', static fn(string $id) => (new MembersController())->update((int) $id));
Flight::route('POST /soci/@id:[0-9]+/stato', static fn(string $id) => (new MembersController())->changeStatus((int) $id));
Flight::route('POST /soci/@id:[0-9]+/pagato', static fn(string $id) => (new MembersController())->markPaid((int) $id));
Flight::route('POST /soci/@id:[0-9]+/invito', static fn(string $id) => (new MembersController())->invite((int) $id));
Flight::route('POST /soci/@id:[0-9]+/password-provvisoria', static fn(string $id) => (new MembersController())->temporaryPassword((int) $id));
Flight::route('POST /soci/@id:[0-9]+/foto', static fn(string $id) => (new MembersController())->uploadPhoto((int) $id));
Flight::route('POST /soci/@id:[0-9]+/elimina', static fn(string $id) => (new MembersController())->delete((int) $id));
Flight::route('GET /foto/@id:[0-9]+/@file:m[0-9]+-[a-f0-9]{16}\.jpg', static fn(string $id, string $file) => (new MembersController())->photo((int) $id, $file));

// News (doc 04 §2): chi gestisce le scrive, il socio le legge nell'app.
Flight::route('GET /news', static fn() => (new NewsController())->index());
Flight::route('GET /news/nuova', static fn() => (new NewsController())->newForm());
Flight::route('POST /news/nuova', static fn() => (new NewsController())->create());
Flight::route('GET /news/@id:[0-9]+', static fn(string $id) => (new NewsController())->show((int) $id));
Flight::route('GET /news/@id:[0-9]+/modifica', static fn(string $id) => (new NewsController())->editForm((int) $id));
Flight::route('POST /news/@id:[0-9]+/modifica', static fn(string $id) => (new NewsController())->update((int) $id));
Flight::route('POST /news/@id:[0-9]+/pubblica', static fn(string $id) => (new NewsController())->publishNow((int) $id));
Flight::route('POST /news/@id:[0-9]+/ritira', static fn(string $id) => (new NewsController())->withdraw((int) $id));
Flight::route('POST /news/@id:[0-9]+/elimina', static fn(string $id) => (new NewsController())->delete((int) $id));
Flight::route('GET /news/@id:[0-9]+/immagine/@file:p[0-9]+-[a-f0-9]{16}\.jpg', static fn(string $id, string $file) => (new NewsController())->image((int) $id, $file));

// Eventi (doc 04 §3, R44): chi gestisce, dentro il suo ambito.
Flight::route('GET /eventi', static fn() => (new EventsController())->index());
Flight::route('GET /eventi/nuovo', static fn() => (new EventsController())->newForm());
Flight::route('GET /eventi/partecipanti', static fn() => (new EventsController())->participants());
Flight::route('GET /eventi/partecipanti.xlsx', static fn() => (new EventsController())->participantsExport());
Flight::route('POST /eventi/nuovo', static fn() => (new EventsController())->create());
Flight::route('GET /eventi/@id:[0-9]+', static fn(string $id) => (new EventsController())->show((int) $id));
Flight::route('GET /eventi/@id:[0-9]+/modifica', static fn(string $id) => (new EventsController())->editForm((int) $id));
Flight::route('POST /eventi/@id:[0-9]+/modifica', static fn(string $id) => (new EventsController())->update((int) $id));
Flight::route('POST /eventi/@id:[0-9]+/pubblica', static fn(string $id) => (new EventsController())->publishNow((int) $id));
Flight::route('POST /eventi/@id:[0-9]+/ritira', static fn(string $id) => (new EventsController())->withdraw((int) $id));
Flight::route('POST /eventi/@id:[0-9]+/annulla', static fn(string $id) => (new EventsController())->cancel((int) $id));
Flight::route('POST /eventi/@id:[0-9]+/elimina', static fn(string $id) => (new EventsController())->delete((int) $id));
Flight::route('GET /eventi/@id:[0-9]+/partecipanti.xlsx', static fn(string $id) => (new EventsController())->export((int) $id));
Flight::route('GET /eventi/@id:[0-9]+/immagine/@file:e[0-9]+-[a-f0-9]{16}\.jpg', static fn(string $id, string $file) => (new EventsController())->image((int) $id, $file));

// La parte "app" del socio, pensata per il telefono (R10): Tessera · News · Eventi · Profilo.
Flight::route('GET /app', static fn() => (new MemberAppController())->card());
Flight::route('GET /app/news', static fn() => (new MemberAppController())->news());
Flight::route('GET /app/news/@id:[0-9]+', static fn(string $id) => (new MemberAppController())->newsShow((int) $id));
Flight::route('GET /app/eventi/@id:[0-9]+', static fn(string $id) => (new MemberAppController())->eventShow((int) $id));
Flight::route('POST /app/eventi/@id:[0-9]+/partecipazione', static fn(string $id) => (new MemberAppController())->eventAnswer((int) $id));
Flight::route('GET /app/eventi/@id:[0-9]+/calendario.ics', static fn(string $id) => (new MemberAppController())->eventCalendar((int) $id));
Flight::route('GET /app/eventi', static fn() => (new MemberAppController())->events());
Flight::route('GET /app/profilo', static fn() => (new MemberAppController())->profile());
Flight::route('POST /app/profilo', static fn() => (new MemberAppController())->saveContacts());
Flight::route('POST /app/profilo/foto', static fn() => (new MemberAppController())->uploadPhoto());
Flight::route('POST /app/profilo/password', static fn() => (new MemberAppController())->changePassword());

// Procedura guidata iniziale (doc 02 §4); a configurazione finita le stesse pagine sono le Impostazioni.
$steps = 'associazione|struttura|unita|soci|approvazione|moduli';
Flight::route('GET /configurazione', static fn() => (new SetupController())->start());
Flight::route('GET /configurazione/unita/modello.csv', static fn() => (new SetupController())->unitsTemplate());
Flight::route('POST /configurazione/unita/aggiungi', static fn() => (new SetupController())->addUnit());
Flight::route('POST /configurazione/unita/prova', static fn() => (new SetupController())->sampleUnits());
Flight::route('POST /configurazione/unita/importa', static fn() => (new SetupController())->importUnits());
Flight::route('POST /configurazione/unita/@id:[0-9]+/modifica', static fn(string $id) => (new SetupController())->editUnit((int) $id));
Flight::route('POST /configurazione/unita/@id:[0-9]+/elimina', static fn(string $id) => (new SetupController())->deleteUnit((int) $id));
Flight::route('POST /configurazione/soci/campi', static fn() => (new SetupController())->addField());
Flight::route('POST /configurazione/soci/campi/@id:[0-9]+/elimina', static fn(string $id) => (new SetupController())->deleteField((int) $id));
Flight::route("GET /configurazione/@step:{$steps}", static fn(string $step) => (new SetupController())->show($step));
Flight::route("POST /configurazione/@step:{$steps}", static fn(string $step) => (new SetupController())->save($step));
Flight::route('GET /geo/comuni', static fn() => (new GeoController())->municipalities());

// Impostazioni: amministratori dell'associazione (li gestisce solo il titolare).
Flight::route('GET /impostazioni/amministratori', static fn() => (new AdminsController())->index());
Flight::route('POST /impostazioni/amministratori', static fn() => (new AdminsController())->create());
Flight::route('POST /impostazioni/amministratori/@id:[0-9]+/disattiva', static fn(string $id) => (new AdminsController())->suspend((int) $id));
Flight::route('POST /impostazioni/amministratori/@id:[0-9]+/riattiva', static fn(string $id) => (new AdminsController())->reactivate((int) $id));
Flight::route('POST /impostazioni/amministratori/@id:[0-9]+/elimina', static fn(string $id) => (new AdminsController())->delete((int) $id));
Flight::route('POST /impostazioni/amministratori/@id:[0-9]+/password', static fn(string $id) => (new AdminsController())->sendReset((int) $id));
Flight::route('GET /impostazioni/password', static fn() => (new PasswordController())->managementForm());
Flight::route('POST /impostazioni/password', static fn() => (new PasswordController())->managementSave());
Flight::route('POST /impostazioni/amministratori/@id:[0-9]+/invito', static fn(string $id) => (new AdminsController())->resendInvite((int) $id));

// Area del super admin: associazioni e loro amministratori, mai i soci (R13).
Flight::route('GET /admin', static fn() => Flight::redirect('/admin/associazioni'));
Flight::route('GET /admin/password', static fn() => (new PasswordController())->staffForm());
Flight::route('POST /admin/password', static fn() => (new PasswordController())->staffSave());
Flight::route('GET /admin/associazioni', static fn() => (new TenantsController())->index());
Flight::route('GET /admin/associazioni/nuova', static fn() => (new TenantsController())->newForm());
Flight::route('POST /admin/associazioni/nuova', static fn() => (new TenantsController())->create());
Flight::route('GET /admin/associazioni/@id:[0-9]+', static fn(string $id) => (new TenantsController())->show((int) $id));
Flight::route('POST /admin/associazioni/@id:[0-9]+/disattiva', static fn(string $id) => (new TenantsController())->suspend((int) $id));
Flight::route('POST /admin/associazioni/@id:[0-9]+/riattiva', static fn(string $id) => (new TenantsController())->reactivate((int) $id));
Flight::route('POST /admin/associazioni/@id:[0-9]+/struttura', static fn(string $id) => (new TenantsController())->unlockStructure((int) $id));
Flight::route('POST /admin/associazioni/@id:[0-9]+/elimina', static fn(string $id) => (new TenantsController())->delete((int) $id));
Flight::route(
    'POST /admin/associazioni/@id:[0-9]+/amministratori/@user:[0-9]+/@action:disattiva|riattiva|elimina|password',
    static fn(string $id, string $user, string $action) => (new TenantsController())->userAction((int) $id, (int) $user, $action)
);
