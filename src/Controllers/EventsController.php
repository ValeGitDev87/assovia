<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Content\ContentImageStore;
use Assovia\Content\Publishing;
use Assovia\Core\Auth;
use Assovia\Core\Csrf;
use Assovia\Core\Database;
use Assovia\Core\Logger;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Core\XlsxWriter;
use Assovia\Events\EventFormat;
use Assovia\Events\EventRepository;
use Assovia\Geo\GeoRepository;
use Assovia\Mail\Mailer;
use Assovia\Structure\Audience;
use Assovia\Structure\LevelRepository;
use Assovia\Structure\Scope;
use Assovia\Structure\UnitDetails;
use Assovia\Tenant\Brand;
use Assovia\Tenant\SettingsRepository;
use Flight;
use RuntimeException;

/**
 * Eventi dal lato di chi gestisce (doc 04 §3, R44, R45). Destinatari come le news; i soci rispondono "Partecipa"
 * (posti e scadenza facoltativi); chi partecipa a cosa si vede e si scarica in Excel; annullare avvisa i partecipanti.
 */
final class EventsController
{
    private const INVALID_REQUEST = 'Richiesta non valida. Ricarica la pagina e riprova.';
    private const MAX_DESCRIPTION = 20000;
    private const MAX_CAPACITY = 100000;

    public function index(): void
    {
        $user = $this->open();
        if ($user === null) return;
        $tenantId = (int) $user['tenant_id'];
        $scope = Scope::forUser($user);
        $query = Flight::request()->query;
        $view = (string) ($query['vista'] ?? 'prossimi');
        if (!array_key_exists($view, EventRepository::VIEWS)) $view = 'prossimi';
        $page = max(1, (int) ($query['pagina'] ?? 1));
        $events = new EventRepository();
        $result = $events->search($tenantId, $scope, $view, $page);
        View::render('events/index', [
            'title' => 'Eventi',
            'brand' => Brand::forUser($user),
            'user' => $user,
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / EventRepository::PAGE_SIZE)),
            'counts' => $events->counts($tenantId, $scope),
            'view' => $view,
            'levels' => (new LevelRepository())->forTenant($tenantId),
            'flash' => Session::takeFlash(),
        ]);
    }

    public function newForm(): void
    {
        $user = $this->open();
        if ($user === null) return;
        $this->renderForm($user, null, ['when' => 'now'] + Audience::defaultInput(Scope::forUser($user)), [], 200);
    }

    public function create(): void
    {
        $user = $this->open();
        if ($user === null) return;
        if (!Csrf::isValidRequest()) {
            $this->renderForm($user, null, $_POST, [self::INVALID_REQUEST], 400);
            return;
        }
        [$data, $image, $errors] = $this->validate($user, $_POST, null);
        if ($errors !== []) {
            $this->renderForm($user, null, $_POST, $errors, 422);
            return;
        }
        $tenantId = (int) $user['tenant_id'];
        $id = (new EventRepository())->create($tenantId, $data, $user);
        if ($image !== null) $this->attachImage($tenantId, $id, $image, null);
        Logger::info('Evento creato', ['tenant_id' => $tenantId, 'by_user_id' => $user['id'], 'event_id' => $id, 'status' => $data['status']]);
        Session::flash($this->savedMessage($data));
        Flight::redirect('/eventi/' . $id);
    }

    public function show(int $id): void
    {
        $context = $this->event($id);
        if ($context === null) return;
        [$user, $event] = $context;
        $tenantId = (int) $user['tenant_id'];
        $levels = (new LevelRepository())->forTenant($tenantId);
        View::render('events/show', [
            'title' => $event['title'],
            'brand' => Brand::forUser($user),
            'user' => $user,
            'event' => $event,
            'state' => EventRepository::stateOf($event),
            'audience' => Audience::label($event, $levels, true),
            'levels' => $levels,
            'recipients' => Audience::recipients($tenantId, $event),
            'registrations' => (new EventRepository())->registrations($tenantId, $id),
            'flash' => Session::takeFlash(),
        ]);
    }

    public function editForm(int $id): void
    {
        $context = $this->event($id);
        if ($context === null) return;
        [$user, $event] = $context;
        if ($event['cancelled_at'] !== null) {
            Session::flash('Un evento annullato non si modifica più.', 'error');
            Flight::redirect('/eventi/' . $id);
            return;
        }
        $geo = new GeoRepository();
        $input = [
            'title' => $event['title'], 'description' => $event['description'], 'link_url' => (string) $event['link_url'],
            'place_name' => (string) $event['place_name'], 'address' => (string) $event['address'],
            'municipality_id' => (string) ($event['municipality_id'] ?? ''),
            'municipality_label' => $geo->label($event['municipality_id'] !== null ? (int) $event['municipality_id'] : null),
            'starts_local' => local_date($event['starts_at'], 'Y-m-d\TH:i'),
            'ends_local' => local_date($event['ends_at'], 'Y-m-d\TH:i'),
            'capacity' => (string) ($event['capacity'] ?? ''),
            'deadline_local' => local_date($event['registration_deadline'], 'Y-m-d\TH:i'),
            'target' => $event['target_type'], 'target_unit_id' => $event['target_unit_id'], 'target_region_id' => $event['target_region_id'],
        ] + Publishing::editInput($event);
        $this->renderForm($user, $event, $input, [], 200);
    }

    public function update(int $id): void
    {
        $context = $this->event($id, true);
        if ($context === null) return;
        [$user, $event] = $context;
        if ($event['cancelled_at'] !== null) {
            Session::flash('Un evento annullato non si modifica più.', 'error');
            Flight::redirect('/eventi/' . $id);
            return;
        }
        [$data, $image, $errors] = $this->validate($user, $_POST, $event);
        if ($errors !== []) {
            $this->renderForm($user, $event, $_POST, $errors, 422);
            return;
        }
        $tenantId = (int) $user['tenant_id'];
        $events = new EventRepository();
        $events->update($tenantId, $id, $data);
        if ($image !== null) {
            $this->attachImage($tenantId, $id, $image, $event['image_path']);
        } elseif (!empty($_POST['remove_image']) && $event['image_path'] !== null) {
            $events->setImage($tenantId, $id, null);
            ContentImageStore::remove($event['image_path']);
        }
        Logger::info('Evento modificato', ['tenant_id' => $tenantId, 'by_user_id' => $user['id'], 'event_id' => $id]);
        Session::flash($this->savedMessage($data));
        Flight::redirect('/eventi/' . $id);
    }

    /** Pubblica subito una bozza o un evento programmato. */
    public function publishNow(int $id): void
    {
        $context = $this->event($id, true);
        if ($context === null) return;
        [$user, $event] = $context;
        if ($event['cancelled_at'] === null) {
            (new EventRepository())->setPublication((int) $user['tenant_id'], $id, Publishing::PUBLISHED, Database::now());
            Logger::info('Evento pubblicato', ['tenant_id' => $user['tenant_id'], 'by_user_id' => $user['id'], 'event_id' => $id]);
            Session::flash('Pubblicato: i destinatari lo vedono già nell\'app.');
        }
        Flight::redirect('/eventi/' . $id);
    }

    /** Rimette tra le bozze un evento senza partecipanti. Con dei partecipanti si annulla, così vengono avvisati. */
    public function withdraw(int $id): void
    {
        $context = $this->event($id, true);
        if ($context === null) return;
        [$user, $event] = $context;
        if ((int) $event['registered'] > 0) {
            Session::flash('Ci sono già dei partecipanti: per toglierlo usa "Annulla l\'evento", così ricevono un avviso.', 'error');
        } elseif ($event['cancelled_at'] === null) {
            (new EventRepository())->setPublication((int) $user['tenant_id'], $id, Publishing::DRAFT, null);
            Logger::info('Evento ritirato', ['tenant_id' => $user['tenant_id'], 'by_user_id' => $user['id'], 'event_id' => $id]);
            Session::flash('Ritirato: i soci non lo vedono più. È tra le bozze.');
        }
        Flight::redirect('/eventi/' . $id);
    }

    /** Annulla l'evento: resta visibile come "Annullato" e i partecipanti ricevono un'email con il motivo. */
    public function cancel(int $id): void
    {
        $context = $this->event($id, true);
        if ($context === null) return;
        [$user, $event] = $context;
        $reason = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($_POST['motivo'] ?? ''))), 0, 255);
        if ($event['cancelled_at'] !== null || $event['status'] !== Publishing::PUBLISHED || EventRepository::isOver($event)) {
            Session::flash('Si annullano solo gli eventi pubblicati e non ancora passati.', 'error');
            Flight::redirect('/eventi/' . $id);
            return;
        }
        if ($reason === '') {
            Session::flash('Scrivi il motivo: lo leggeranno i partecipanti.', 'error');
            Flight::redirect('/eventi/' . $id);
            return;
        }
        $tenantId = (int) $user['tenant_id'];
        $events = new EventRepository();
        $events->cancel($tenantId, $id, $reason);
        $sent = 0;
        foreach ($events->registrations($tenantId, $id) as $person) {
            if (empty($person['email'])) continue;
            $name = $person['first_name'] . ' ' . $person['last_name'];
            $sent += Mailer::send(
                (string) $person['email'],
                $name,
                'Annullato: ' . $event['title'],
                "Ciao {$person['first_name']},\n\n"
                . "l'evento \"{$event['title']}\" di " . EventFormat::when($event) . " è stato annullato.\n\n"
                . "Motivo: $reason\n\n"
                . "Avevi detto che partecipavi: non devi fare niente. Trovi i dettagli nell'app.\n",
                (string) $user['tenant_name'],
            ) ? 1 : 0;
        }
        Logger::info('Evento annullato', ['tenant_id' => $tenantId, 'by_user_id' => $user['id'], 'event_id' => $id, 'emails' => $sent]);
        Session::flash('Evento annullato.' . ((int) $event['registered'] > 0 ? ' Abbiamo mandato un\'email a ' . $sent . ' partecipant' . ($sent === 1 ? 'e' : 'i') . '.' : ''));
        Flight::redirect('/eventi/' . $id);
    }

    public function delete(int $id): void
    {
        $context = $this->event($id, true);
        if ($context === null) return;
        [$user, $event] = $context;
        $state = EventRepository::stateOf($event);
        if ((int) $event['registered'] > 0 && $state === 'prossimi') {
            Session::flash('Ci sono dei partecipanti: prima annulla l\'evento, così ricevono un avviso. Poi potrai eliminarlo.', 'error');
            Flight::redirect('/eventi/' . $id);
            return;
        }
        (new EventRepository())->delete((int) $user['tenant_id'], $id);
        ContentImageStore::remove($event['image_path']);
        Logger::info('Evento eliminato', ['tenant_id' => $user['tenant_id'], 'by_user_id' => $user['id'], 'event_id' => $id]);
        Session::flash('Evento "' . $event['title'] . '" eliminato.');
        Flight::redirect('/eventi?vista=' . $state);
    }

    /** Partecipanti di un evento in Excel. */
    public function export(int $id): void
    {
        $context = $this->event($id);
        if ($context === null) return;
        [$user, $event] = $context;
        $rows = [];
        foreach ((new EventRepository())->registrations((int) $user['tenant_id'], $id) as $person) {
            $rows[] = [
                $person['last_name'], $person['first_name'], (string) $person['member_number'], (string) $person['unit_name'],
                (string) $person['email'], (string) $person['mobile'], local_date($person['created_at']),
            ];
        }
        $bytes = XlsxWriter::build('Partecipanti', ['Cognome', 'Nome', 'Matricola', 'Sede', 'Email', 'Cellulare', 'Ha risposto il'], $rows, [18, 18, 12, 24, 30, 16, 17]);
        $name = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $event['title']) ?: 'evento')), '-');
        Logger::info('Partecipanti scaricati', ['tenant_id' => $user['tenant_id'], 'by_user_id' => $user['id'], 'event_id' => $id, 'rows' => count($rows)]);
        Flight::response()
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition', 'attachment; filename="partecipanti-' . ($name !== '' ? substr($name, 0, 60) : 'evento') . '.xlsx"')
            ->header('Cache-Control', 'no-store')
            ->write($bytes);
    }

    /** Chi partecipa a cosa: tutte le risposte "Partecipa", filtrabili per evento e per socio. */
    public function participants(): void
    {
        $user = $this->open();
        if ($user === null) return;
        $tenantId = (int) $user['tenant_id'];
        $scope = Scope::forUser($user);
        [$when, $eventId, $search, $page] = $this->participantFilters();
        $events = new EventRepository();
        $result = $events->participations($tenantId, $scope, $when, $eventId, $search, EventRepository::PAGE_SIZE * 2, $page);
        View::render('events/participants', [
            'title' => 'Chi partecipa',
            'brand' => Brand::forUser($user),
            'user' => $user,
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / (EventRepository::PAGE_SIZE * 2))),
            'when' => $when,
            'eventId' => $eventId,
            'search' => $search,
            'eventOptions' => $events->eventsWithParticipants($tenantId, $scope, $when),
        ]);
    }

    /** Le stesse righe di "Chi partecipa" (con i filtri scelti) in Excel. */
    public function participantsExport(): void
    {
        $user = $this->open();
        if ($user === null) return;
        [$when, $eventId, $search] = $this->participantFilters();
        $result = (new EventRepository())->participations((int) $user['tenant_id'], Scope::forUser($user), $when, $eventId, $search, null);
        $rows = [];
        foreach ($result['rows'] as $row) {
            $rows[] = [
                local_date($row['starts_at'], 'd/m/Y H:i'), $row['title'], $row['last_name'], $row['first_name'], (string) $row['member_number'],
                (string) $row['unit_name'], (string) $row['email'], (string) $row['mobile'], local_date($row['created_at']),
            ];
        }
        $bytes = XlsxWriter::build('Chi partecipa', ['Quando', 'Evento', 'Cognome', 'Nome', 'Matricola', 'Sede', 'Email', 'Cellulare', 'Ha risposto il'], $rows, [17, 30, 18, 18, 12, 24, 30, 16, 17]);
        Logger::info('Partecipanti scaricati', ['tenant_id' => $user['tenant_id'], 'by_user_id' => $user['id'], 'rows' => count($rows)]);
        Flight::response()
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition', 'attachment; filename="chi-partecipa-' . ($when === 'passati' ? 'eventi-passati' : 'prossimi-eventi') . '.xlsx"')
            ->header('Cache-Control', 'no-store')
            ->write($bytes);
    }

    /** @return array{0:string,1:int,2:string,3:int} quando, evento, ricerca, pagina */
    private function participantFilters(): array
    {
        $query = Flight::request()->query;
        $when = (string) ($query['quando'] ?? '') === 'passati' ? 'passati' : 'prossimi';
        $search = mb_substr(trim((string) ($query['q'] ?? '')), 0, 80);
        return [$when, max(0, (int) ($query['evento'] ?? 0)), $search, max(1, (int) ($query['pagina'] ?? 1))];
    }

    /** Immagine di un evento: la vede chi lo gestisce, oppure il socio a cui è indirizzato (già pubblicato). */
    public function image(int $id, string $file): void
    {
        $user = Auth::requireUser();
        if ($user === null) return;
        $tenantId = (int) $user['tenant_id'];
        $event = null;
        if (Auth::isMember($user)) {
            $reader = MemberAppController::reader($user);
            if ($reader !== null) $event = (new EventRepository())->findForMember($tenantId, $reader['unit_path'], $reader['region_id'], 0, $id);
        } elseif (Auth::isAdmin($user) || Auth::isManager($user)) {
            $event = (new EventRepository())->find($tenantId, Scope::forUser($user), $id);
        }
        $disk = $event !== null && basename((string) $event['image_path']) === $file ? ContentImageStore::file($event['image_path']) : null;
        if ($disk === null) {
            Flight::notFound();
            return;
        }
        Flight::response()
            ->header('Content-Type', 'image/jpeg')
            ->header('Cache-Control', 'private, max-age=86400')
            ->write((string) file_get_contents($disk));
    }

    public static function imageUrl(array $event): string
    {
        return empty($event['image_path']) ? '' : url('/eventi/' . (int) $event['id'] . '/immagine/' . basename((string) $event['image_path']));
    }

    // ---- Supporto ----

    /** Chi gestisce, con il modulo Eventi acceso. */
    private function open(): ?array
    {
        $user = Auth::requireManagement();
        if ($user === null) return null;
        if (!(new SettingsRepository())->modules((int) $user['tenant_id'])['events']) {
            Session::flash('Il modulo Eventi non è attivo: si accende da Impostazioni → Moduli.', 'error');
            Flight::redirect('/pannello');
            return null;
        }
        return $user;
    }

    /**
     * Evento dentro l'ambito di chi gestisce, oppure 404. Con $post controlla anche la richiesta.
     * @return array{0:array,1:array}|null
     */
    private function event(int $id, bool $post = false): ?array
    {
        $user = $this->open();
        if ($user === null) return null;
        $found = (new EventRepository())->find((int) $user['tenant_id'], Scope::forUser($user), $id);
        if ($found === null) {
            Flight::notFound();
            return null;
        }
        if ($post && !Csrf::isValidRequest()) {
            Session::flash(self::INVALID_REQUEST, 'error');
            Flight::redirect('/eventi/' . $id);
            return null;
        }
        return [$user, $found];
    }

    /**
     * Controlla il modulo. Restituisce i dati da salvare, l'immagine già preparata (o null) e gli errori.
     * @return array{0:array,1:?\GdImage,2:list<string>}
     */
    private function validate(array $user, array $input, ?array $existing): array
    {
        $tenantId = (int) $user['tenant_id'];
        $errors = [];
        $text = static fn(string $key, int $max) => mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($input[$key] ?? ''))), 0, $max);

        $title = $text('title', 150);
        if ($title === '') $errors[] = 'Scrivi il titolo.';
        $description = trim(str_replace("\r\n", "\n", (string) ($input['description'] ?? '')));
        if ($description === '') $errors[] = 'Scrivi la descrizione: cosa si fa, cosa portare...';
        if (mb_strlen($description) > self::MAX_DESCRIPTION) $errors[] = 'La descrizione è troppo lunga: al massimo ' . number_it(self::MAX_DESCRIPTION) . ' caratteri.';
        $link = UnitDetails::normalizeWebAddress($text('link_url', 255));
        if ($link !== '' && !UnitDetails::isWebAddress($link)) $errors[] = 'Il link non è valido: scrivilo così, www.esempio.it';

        // Dove: tutto facoltativo. Il comune si sceglie dall'elenco.
        $placeName = $text('place_name', 150);
        $address = $text('address', 190);
        $municipalityId = (int) ($input['municipality_id'] ?? 0);
        $municipalityLabel = $text('municipality_label', 120);
        if ($municipalityLabel === '') {
            $municipalityId = 0;
        } elseif ($municipalityId <= 0 || (new GeoRepository())->municipality($municipalityId) === null) {
            $errors[] = 'Scegli il comune dall\'elenco che compare mentre scrivi.';
            $municipalityId = 0;
        }

        // Quando si svolge.
        $startsAt = Publishing::toUtc((string) ($input['starts_local'] ?? ''));
        $endsAt = null;
        if ($startsAt === null) {
            $errors[] = 'Scrivi giorno e ora di inizio.';
        } else {
            $startChanged = $existing === null || $existing['starts_at'] !== $startsAt;
            if ($startChanged && $startsAt <= Database::now()) $errors[] = 'L\'inizio deve essere nel futuro.';
            if ($startsAt > gmdate('Y-m-d H:i:s', strtotime('+3 years'))) $errors[] = 'L\'inizio è troppo lontano: al massimo tre anni avanti.';
            if (trim((string) ($input['ends_local'] ?? '')) !== '') {
                $endsAt = Publishing::toUtc((string) $input['ends_local']);
                if ($endsAt === null) {
                    $errors[] = 'La fine non è valida: scrivi giorno e ora, oppure lasciala vuota.';
                } elseif ($endsAt <= $startsAt) {
                    $errors[] = 'La fine deve venire dopo l\'inizio.';
                    $endsAt = null;
                } elseif ($endsAt > gmdate('Y-m-d H:i:s', strtotime($startsAt . ' UTC +31 days'))) {
                    $errors[] = 'Un evento dura al massimo un mese.';
                    $endsAt = null;
                }
            }
        }

        // Partecipazione: c'è sempre. Posti e scadenza per rispondere sono facoltativi.
        $registered = (int) ($existing['registered'] ?? 0);
        $capacity = null;
        $deadline = null;
        $capacityText = trim((string) ($input['capacity'] ?? ''));
        if ($capacityText !== '') {
            if (!ctype_digit($capacityText) || (int) $capacityText < 1 || (int) $capacityText > self::MAX_CAPACITY) {
                $errors[] = 'I posti devono essere un numero, almeno 1. Lascia vuoto se non c\'è un limite.';
            } elseif ((int) $capacityText < $registered) {
                $errors[] = 'Partecipano già in ' . $registered . ': i posti non possono essere meno di così.';
            } else {
                $capacity = (int) $capacityText;
            }
        }
        if (trim((string) ($input['deadline_local'] ?? '')) !== '') {
            $deadline = Publishing::toUtc((string) $input['deadline_local']);
            if ($deadline === null) {
                $errors[] = 'La scadenza per rispondere non è valida: scrivi giorno e ora, oppure lasciala vuota.';
            } elseif ($startsAt !== null && $deadline > $startsAt) {
                $errors[] = 'La scadenza per rispondere deve essere prima dell\'inizio.';
                $deadline = null;
            } elseif (($existing === null || $existing['registration_deadline'] !== $deadline) && $deadline <= Database::now()) {
                $errors[] = 'La scadenza per rispondere deve essere nel futuro.';
                $deadline = null;
            }
        }

        $audience = Audience::fromInput($tenantId, Scope::forUser($user), $input, 'o');
        $publishing = Publishing::fromInput($input, $existing);
        $errors = [...$errors, ...$audience['errors'], ...$publishing['errors']];
        if ($startsAt !== null && $publishing['publish_at'] !== null && $publishing['publish_at'] > $startsAt) {
            $errors[] = 'L\'evento deve uscire prima di cominciare: scegli una data di pubblicazione precedente.';
        }

        $image = null;
        $upload = $_FILES['image'] ?? [];
        if ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $image = ContentImageStore::prepare($upload);
            } catch (RuntimeException $error) {
                $errors[] = $error->getMessage();
            }
        }
        if ($errors !== [] && $image !== null) {
            $image = null;
            $errors[] = 'Per sicurezza, l\'immagine va scelta di nuovo.';
        }

        return [[
            'title' => $title, 'description' => $description, 'link_url' => $link !== '' ? $link : null,
            'place_name' => $placeName !== '' ? $placeName : null, 'address' => $address !== '' ? $address : null,
            'municipality_id' => $municipalityId > 0 ? $municipalityId : null,
            'starts_at' => $startsAt, 'ends_at' => $endsAt,
            'capacity' => $capacity, 'registration_deadline' => $deadline,
            'target_type' => $audience['type'], 'target_region_id' => $audience['region_id'], 'target_unit_id' => $audience['unit_id'],
            'status' => $publishing['status'], 'publish_at' => $publishing['publish_at'],
        ], $image, $errors];
    }

    private function attachImage(int $tenantId, int $eventId, \GdImage $image, ?string $old): void
    {
        try {
            $path = ContentImageStore::save($image, ContentImageStore::EVENTS, $tenantId, $eventId);
        } catch (RuntimeException $error) {
            Session::flash($error->getMessage(), 'error');
            return;
        }
        (new EventRepository())->setImage($tenantId, $eventId, $path);
        ContentImageStore::remove($old);
    }

    private function savedMessage(array $data): string
    {
        if ($data['status'] === Publishing::DRAFT) return 'Bozza salvata: i soci non lo vedono finché non lo pubblichi.';
        if ($data['publish_at'] > Database::now()) return 'Programmato: i soci lo vedranno dal ' . local_date($data['publish_at']) . '.';
        return 'Pubblicato: i destinatari lo vedono già nell\'app.';
    }

    private function renderForm(array $user, ?array $event, array $input, array $errors, int $status): void
    {
        $tenantId = (int) $user['tenant_id'];
        $levels = (new LevelRepository())->forTenant($tenantId);
        $options = Audience::formOptions($tenantId, Scope::forUser($user), $levels);
        View::render('events/form', [
            'title' => $event === null ? 'Nuovo evento' : 'Modifica evento',
            'brand' => Brand::forUser($user),
            'user' => $user,
            'event' => $event,
            'input' => $input,
            'errors' => $errors,
            'canAll' => $options['canAll'],
            'units' => $options['units'],
            'regions' => $options['regions'],
            'levels' => $levels,
            'imageUrl' => $event !== null ? self::imageUrl($event) : '',
        ], $status);
    }
}
