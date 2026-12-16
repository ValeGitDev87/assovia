<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Auth\PasswordChange;
use Assovia\Auth\UserRepository;
use Assovia\Core\Auth;
use Assovia\Core\Config;
use Assovia\Core\Csrf;
use Assovia\Core\Database;
use Assovia\Core\Logger;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Events\EventRepository;
use Assovia\Events\Ics;
use Assovia\Geo\GeoRepository;
use Assovia\Members\MemberForm;
use Assovia\Members\MemberRepository;
use Assovia\Members\MemberService;
use Assovia\News\PostRepository;
use Assovia\Structure\LevelRepository;
use Assovia\Structure\UnitDetails;
use Assovia\Structure\UnitRepository;
use Assovia\Tenant\SettingsRepository;
use Assovia\Tenant\Brand;
use Flight;

/**
 * La parte "app" del socio (R10, doc 03 §7, doc 04 §1), pensata per il telefono:
 * Tessera · News · Eventi · Profilo. Ognuno vede solo sé stesso e la propria associazione.
 */
final class MemberAppController
{
    private const INVALID_REQUEST = 'Richiesta non valida. Ricarica la pagina e riprova.';

    public function card(): void
    {
        $context = $this->open();
        if ($context === null) return;
        [$user, $member] = $context;
        $levels = (new LevelRepository())->forTenant((int) $user['tenant_id']);
        $this->render($user, 'app/card', 'La mia tessera', [
            'member' => $member,
            'card' => MembersController::cardData($member, $levels),
            'template' => (string) ($user['card_template'] ?? 'classic'),
            'year' => MemberRepository::currentYear(),
        ]);
    }

    /** Le news che riguardano il socio: della sua associazione, della sua regione, della sua sede e di quelle sopra. */
    public function news(): void
    {
        $context = $this->open();
        if ($context === null || !$this->moduleOn($context[0], 'news')) return;
        [$user] = $context;
        $reader = self::reader($user);
        $page = max(1, (int) (Flight::request()->query['pagina'] ?? 1));
        $perPage = 20;
        $rows = (new PostRepository())->forMember((int) $user['tenant_id'], $reader['unit_path'] ?? null, $reader['region_id'] ?? null, $perPage + 1, ($page - 1) * $perPage);
        $this->render($user, 'app/news', 'News', [
            'posts' => array_slice($rows, 0, $perPage),
            'more' => count($rows) > $perPage,
            'page' => $page,
            'levels' => (new LevelRepository())->forTenant((int) $user['tenant_id']),
        ]);
    }

    public function newsShow(int $id): void
    {
        $context = $this->open();
        if ($context === null || !$this->moduleOn($context[0], 'news')) return;
        [$user] = $context;
        $reader = self::reader($user);
        $post = (new PostRepository())->findForMember((int) $user['tenant_id'], $reader['unit_path'] ?? null, $reader['region_id'] ?? null, $id);
        if ($post === null) {
            Flight::notFound();
            return;
        }
        $this->render($user, 'app/news-show', $post['title'], [
            'post' => $post,
            'levels' => (new LevelRepository())->forTenant((int) $user['tenant_id']),
        ]);
    }

    /**
     * Dove "sta" il socio per le news: il percorso della sua sede e la sua regione
     * (quella della sede; se non ha una sede o la sede non ha il comune, quella della residenza).
     * @return array{unit_path:?string,region_id:?int}|null
     */
    public static function reader(array $user): ?array
    {
        $statement = Database::pdo()->prepare(
            'SELECT u.path,
                    COALESCE(
                      (SELECT gp.region_id FROM geo_municipalities gm INNER JOIN geo_provinces gp ON gp.id = gm.province_id WHERE gm.id = u.municipality_id),
                      (SELECT gp.region_id FROM geo_municipalities gm INNER JOIN geo_provinces gp ON gp.id = gm.province_id WHERE gm.id = m.municipality_id)
                    ) AS region_id
               FROM members m LEFT JOIN org_units u ON u.id = m.unit_id
              WHERE m.tenant_id = ? AND m.user_id = ?'
        );
        $statement->execute([(int) $user['tenant_id'], (int) $user['id']]);
        $row = $statement->fetch();
        if ($row === false) return null;
        return ['unit_path' => $row['path'] !== null ? (string) $row['path'] : null, 'region_id' => $row['region_id'] !== null ? (int) $row['region_id'] : null];
    }

    /** Eventi che riguardano il socio e non sono ancora finiti: tutti, oppure solo quelli a cui partecipa. */
    public function events(): void
    {
        $context = $this->open();
        if ($context === null || !$this->moduleOn($context[0], 'events')) return;
        [$user, $member] = $context;
        $reader = self::reader($user);
        $mine = (string) (Flight::request()->query['vista'] ?? '') === 'miei';
        $page = max(1, (int) (Flight::request()->query['pagina'] ?? 1));
        $perPage = 20;
        $rows = (new EventRepository())->forMember((int) $user['tenant_id'], $reader['unit_path'] ?? null, $reader['region_id'] ?? null, (int) $member['id'], $mine, $perPage + 1, ($page - 1) * $perPage);
        $this->render($user, 'app/events', 'Eventi', [
            'events' => array_slice($rows, 0, $perPage),
            'more' => count($rows) > $perPage,
            'page' => $page,
            'mine' => $mine,
            'levels' => (new LevelRepository())->forTenant((int) $user['tenant_id']),
        ]);
    }

    public function eventShow(int $id): void
    {
        $context = $this->eventContext($id);
        if ($context === null) return;
        [$user, , $event] = $context;
        $this->render($user, 'app/event-show', $event['title'], [
            'event' => $event,
            'levels' => (new LevelRepository())->forTenant((int) $user['tenant_id']),
        ]);
    }

    /**
     * Il tasto unico dell'evento: "Partecipa" oppure "Annulla". Fino alla scadenza si cambia idea quante volte si vuole.
     * Torna dove si era: l'elenco (ritorno=lista o miei) oppure la pagina dell'evento.
     */
    public function eventAnswer(int $id): void
    {
        $context = $this->eventContext($id, true);
        if ($context === null) return;
        [$user, $member, $event] = $context;
        $back = match ((string) ($_POST['ritorno'] ?? '')) {
            'lista' => '/app/eventi',
            'miei' => '/app/eventi?vista=miei',
            default => '/app/eventi/' . $id,
        };
        $join = (string) ($_POST['azione'] ?? '') === 'partecipa';
        $closed = EventRepository::registrationClosedReason($event);
        $events = new EventRepository();
        if ($join) {
            $error = $closed !== '' ? $closed : ((int) $event['is_registered'] === 1 ? '' : $events->register((int) $user['tenant_id'], $id, (int) $member['id']));
            if ($error === '') {
                Logger::info('Partecipa a un evento', ['tenant_id' => $user['tenant_id'], 'by_user_id' => $user['id'], 'event_id' => $id]);
                Session::flash('Fatto: partecipi a "' . $event['title'] . '". Ti aspettiamo!');
            } else {
                Session::flash($error, 'error');
            }
        } elseif ($closed !== '' && $event['cancelled_at'] === null) {
            Session::flash($closed . ' Per annullare ora scrivi a chi organizza.', 'error');
        } else {
            $events->unregister((int) $user['tenant_id'], $id, (int) $member['id']);
            Logger::info('Partecipazione a un evento annullata', ['tenant_id' => $user['tenant_id'], 'by_user_id' => $user['id'], 'event_id' => $id]);
            Session::flash('Partecipazione annullata.');
        }
        Flight::redirect($back);
    }

    /** File .ics da aggiungere al calendario del telefono. */
    public function eventCalendar(int $id): void
    {
        $context = $this->eventContext($id);
        if ($context === null) return;
        [$user, , $event] = $context;
        Flight::response()
            ->header('Content-Type', 'text/calendar; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="evento-' . $id . '.ics"')
            ->header('Cache-Control', 'no-store')
            ->write(Ics::forEvent($event, (string) $user['tenant_name'], Config::absoluteUrl('/app/eventi/' . $id)));
    }

    /**
     * Evento che il socio vede, oppure 404. Con $post controlla anche la richiesta.
     * @return array{0:array,1:array,2:array}|null
     */
    private function eventContext(int $id, bool $post = false): ?array
    {
        $context = $this->open();
        if ($context === null || !$this->moduleOn($context[0], 'events')) return null;
        [$user, $member] = $context;
        $reader = self::reader($user);
        $event = (new EventRepository())->findForMember((int) $user['tenant_id'], $reader['unit_path'] ?? null, $reader['region_id'] ?? null, (int) $member['id'], $id);
        if ($event === null) {
            Flight::notFound();
            return null;
        }
        if ($post && !Csrf::isValidRequest()) {
            Session::flash(self::INVALID_REQUEST, 'error');
            Flight::redirect('/app/eventi/' . $id);
            return null;
        }
        return [$user, $member, $event];
    }

    public function profile(): void
    {
        $context = $this->open(true);
        if ($context === null) return;
        [$user, $member] = $context;
        $this->renderProfile($user, $member, [], '', 200);
    }

    /** Il socio cambia da solo email, cellulare e indirizzo (D28). */
    public function saveContacts(): void
    {
        $context = $this->open(false, true);
        if ($context === null) return;
        [$user, $member] = $context;
        $tenantId = (int) $user['tenant_id'];
        $input = $_POST;
        $email = MemberForm::email((string) ($_POST['email'] ?? ''));
        $mobile = trim((string) preg_replace('/\s+/u', ' ', (string) ($_POST['mobile'] ?? '')));
        $address = mb_substr(trim((string) ($_POST['address'] ?? '')), 0, 190);
        $postal = str_replace(' ', '', (string) ($_POST['postal_code'] ?? ''));
        $municipalityId = (int) ($_POST['municipality_id'] ?? 0);
        $municipalityLabel = trim((string) ($_POST['municipality_label'] ?? ''));
        $geo = new GeoRepository();

        $error = match (true) {
            $email === '' => 'L\'email serve per entrare e per recuperare la password: non si può togliere.',
            !MemberForm::validEmail($email) => 'L\'email non è scritta bene: controlla che ci siano la @ e il punto (es. mario.rossi@gmail.com).',
            $email !== '' && (new MemberRepository())->emailTaken($tenantId, $email, (int) $member['id']) => 'Questa email è già usata da un altro socio.',
            $email !== '' && !(new MemberService())->emailFreeForAccess($tenantId, $email, (int) $user['id']) => 'Questa email è già usata da un altro accesso dell\'associazione.',
            $mobile !== '' && !MemberForm::validPhone($mobile) => 'Il cellulare può contenere solo numeri, spazi e il + iniziale (es. +39 333 1234567).',
            $postal !== '' && !preg_match('/^[0-9]{5}$/', $postal) => 'Il CAP deve avere 5 cifre.',
            $municipalityId !== 0 && $geo->municipality($municipalityId) === null,
            $municipalityId === 0 && $municipalityLabel !== '' => 'Scegli il comune dall\'elenco che compare mentre scrivi.',
            default => '',
        };
        if (!Csrf::isValidRequest()) $error = self::INVALID_REQUEST;
        if ($error !== '') {
            $this->renderProfile($user, $member, $input, $error, 422);
            return;
        }
        $members = new MemberRepository();
        $members->transaction(function () use ($members, $tenantId, $member, $user, $email, $mobile, $address, $municipalityId, $postal): void {
            $members->updateContacts($tenantId, (int) $member['id'], $email ?: null, $mobile ?: null, $address ?: null, $municipalityId ?: null, $postal ?: null);
            (new UserRepository())->updateEmailAndName($tenantId, (int) $user['id'], $email ?: null, (string) $user['full_name']);
            $members->addHistory($tenantId, (int) $member['id'], 'self_edit', null, null, null, $user);
        });
        Session::flash('Dati salvati.');
        Flight::redirect('/app/profilo');
    }

    public function uploadPhoto(): void
    {
        $context = $this->open(false, true);
        if ($context === null) return;
        [$user, $member] = $context;
        MembersController::savePhoto($user, $member, $_FILES['foto'] ?? []);
        Flight::redirect(($_POST['ritorno'] ?? '') === 'tessera' ? '/app' : '/app/profilo');
    }

    /** Cambio password. Obbligatorio al primo accesso con la password provvisoria (D24). */
    public function changePassword(): void
    {
        $context = $this->open(true, true);
        if ($context === null) return;
        [$user, $member] = $context;
        $error = PasswordChange::fromPost($user);
        if ($error !== '') {
            $this->renderProfile($user, $member, [], '', 422, $error);
            return;
        }
        Session::flash('Password cambiata.');
        Flight::redirect(!empty($user['must_change_password']) ? '/app' : '/app/profilo');
    }

    /**
     * Socio collegato con la sua scheda. Con la password provvisoria si va solo al profilo per cambiarla.
     * @return array{0:array,1:array}|null
     */
    private function open(bool $passwordPage = false, bool $post = false): ?array
    {
        $user = Auth::requireMember();
        if ($user === null) return null;
        $member = (new MemberRepository())->findByUser((int) $user['tenant_id'], (int) $user['id']);
        if ($member === null) {
            Flight::notFound();
            return null;
        }
        if (!empty($user['must_change_password']) && !$passwordPage) {
            Flight::redirect('/app/profilo#password');
            return null;
        }
        if ($post && !Csrf::isValidRequest() && !$passwordPage) {
            Session::flash(self::INVALID_REQUEST, 'error');
            Flight::redirect('/app/profilo');
            return null;
        }
        return [$user, $member];
    }

    /** Sezione dell'app spenta dall'associazione: non esiste. */
    private function moduleOn(array $user, string $module): bool
    {
        if ((new SettingsRepository())->modules((int) $user['tenant_id'])[$module] ?? false) return true;
        Flight::notFound();
        return false;
    }

    private function renderProfile(array $user, array $member, array $input, string $error, int $status, string $passwordError = ''): void
    {
        $geo = new GeoRepository();
        $levels = (new LevelRepository())->forTenant((int) $user['tenant_id']);
        // La sede del socio e quelle che la contengono: queste ultime solo se hanno dei dati da mostrare.
        $places = [];
        if (!empty($member['unit_path'])) {
            foreach ((new UnitRepository())->withAncestors((int) $user['tenant_id'], (string) $member['unit_path']) as $unit) {
                if ((int) $unit['id'] !== (int) $member['unit_id'] && !UnitDetails::hasAny($unit)) continue;
                $places[] = $unit + ['label' => trim(($levels[(int) $unit['depth'] - 1]['name'] ?? '') . ' ' . $unit['name'])];
            }
        }
        $this->render($user, 'app/profile', 'Profilo', [
            'member' => $member,
            'places' => $places,
            'card' => MembersController::cardData($member, $levels),
            'input' => $input + [
                'email' => $member['email'], 'mobile' => $member['mobile'], 'address' => $member['address'],
                'postal_code' => $member['postal_code'], 'municipality_id' => $member['municipality_id'],
                'municipality_label' => $geo->label($member['municipality_id'] !== null ? (int) $member['municipality_id'] : null),
            ],
            'error' => $error,
            'passwordError' => $passwordError,
            'mustChange' => !empty($user['must_change_password']),
            'minPassword' => PasswordChange::MIN_LENGTH,
        ], $status);
    }

    private function render(array $user, string $template, string $title, array $data, int $status = 200): void
    {
        View::render($template, $data + [
            'title' => $title,
            'brand' => Brand::forUser($user),
            'user' => $user,
            'flash' => Session::takeFlash(),
        ], $status);
    }
}
