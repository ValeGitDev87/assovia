<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Core\Auth;
use Assovia\Core\Csrf;
use Assovia\Core\Database;
use Assovia\Core\Logger;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\News\NewsImageStore;
use Assovia\News\PostRepository;
use Assovia\Structure\LevelRepository;
use Assovia\Structure\Scope;
use Assovia\Structure\UnitDetails;
use Assovia\Structure\UnitRepository;
use Assovia\Tenant\Brand;
use Assovia\Tenant\SettingsRepository;
use DateTimeImmutable;
use DateTimeZone;
use Flight;
use PDO;
use RuntimeException;

/**
 * News dal lato di chi gestisce (doc 04 §2, R39). L'amministratore scrive a tutta l'associazione,
 * a una regione o a una sede/gruppo; il responsabile solo dentro il suo ambito.
 */
final class NewsController
{
    private const INVALID_REQUEST = 'Richiesta non valida. Ricarica la pagina e riprova.';
    private const MAX_BODY = 20000;

    public function index(): void
    {
        $user = $this->open();
        if ($user === null) return;
        $tenantId = (int) $user['tenant_id'];
        $scope = Scope::forUser($user);
        $query = Flight::request()->query;
        $view = (string) ($query['vista'] ?? 'pubblicate');
        if (!array_key_exists($view, PostRepository::VIEWS)) $view = 'pubblicate';
        $page = max(1, (int) ($query['pagina'] ?? 1));
        $posts = new PostRepository();
        $result = $posts->search($tenantId, $scope, $view, $page);
        View::render('news/index', [
            'title' => 'News',
            'brand' => Brand::forUser($user),
            'user' => $user,
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / PostRepository::PAGE_SIZE)),
            'counts' => $posts->counts($tenantId, $scope),
            'view' => $view,
            'levels' => (new LevelRepository())->forTenant($tenantId),
            'flash' => Session::takeFlash(),
        ]);
    }

    public function newForm(): void
    {
        $user = $this->open();
        if ($user === null) return;
        $scope = Scope::forUser($user);
        $input = ['when' => 'now', 'target' => $scope->isAll() ? 'all' : ($scope->type === 'region' ? 'region' : 'unit')];
        if ($scope->type === 'region') $input['target_region_id'] = $scope->regionId;
        $this->renderForm($user, null, $input, [], 200);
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
        $posts = new PostRepository();
        $id = $posts->create($tenantId, $data, $user);
        if ($image !== null) $this->attachImage($tenantId, $id, $image, null);
        Logger::info('News creata', ['tenant_id' => $tenantId, 'by_user_id' => $user['id'], 'post_id' => $id, 'status' => $data['status']]);
        Session::flash($this->savedMessage($data));
        Flight::redirect('/news/' . $id);
    }

    public function show(int $id): void
    {
        $context = $this->post($id);
        if ($context === null) return;
        [$user, $post] = $context;
        $tenantId = (int) $user['tenant_id'];
        $levels = (new LevelRepository())->forTenant($tenantId);
        View::render('news/show', [
            'title' => $post['title'],
            'brand' => Brand::forUser($user),
            'user' => $user,
            'post' => $post,
            'state' => PostRepository::stateOf($post),
            'audience' => self::audienceLabel($post, $levels, true),
            'levels' => $levels,
            'recipients' => (new PostRepository())->recipients($tenantId, $post),
            'flash' => Session::takeFlash(),
        ]);
    }

    public function editForm(int $id): void
    {
        $context = $this->post($id);
        if ($context === null) return;
        [$user, $post] = $context;
        $state = PostRepository::stateOf($post);
        $input = [
            'title' => $post['title'], 'body' => $post['body'], 'link_url' => (string) $post['link_url'],
            'target' => $post['target_type'], 'target_unit_id' => $post['target_unit_id'], 'target_region_id' => $post['target_region_id'],
            'when' => $state === 'bozze' ? 'draft' : ($state === 'programmate' ? 'later' : 'now'),
            'publish_date' => $state === 'programmate' ? local_date($post['publish_at'], 'Y-m-d\TH:i') : '',
        ];
        $this->renderForm($user, $post, $input, [], 200);
    }

    public function update(int $id): void
    {
        $context = $this->post($id, true);
        if ($context === null) return;
        [$user, $post] = $context;
        [$data, $image, $errors] = $this->validate($user, $_POST, $post);
        if ($errors !== []) {
            $this->renderForm($user, $post, $_POST, $errors, 422);
            return;
        }
        $tenantId = (int) $user['tenant_id'];
        $posts = new PostRepository();
        $posts->update($tenantId, $id, $data);
        if ($image !== null) {
            $this->attachImage($tenantId, $id, $image, $post['image_path']);
        } elseif (!empty($_POST['remove_image']) && $post['image_path'] !== null) {
            $posts->setImage($tenantId, $id, null);
            NewsImageStore::remove($post['image_path']);
        }
        Logger::info('News modificata', ['tenant_id' => $tenantId, 'by_user_id' => $user['id'], 'post_id' => $id]);
        Session::flash($this->savedMessage($data));
        Flight::redirect('/news/' . $id);
    }

    /** Pubblica subito una bozza o una news programmata. */
    public function publishNow(int $id): void
    {
        $context = $this->post($id, true);
        if ($context === null) return;
        [$user, $post] = $context;
        (new PostRepository())->setPublication((int) $user['tenant_id'], $id, PostRepository::PUBLISHED, Database::now());
        Logger::info('News pubblicata', ['tenant_id' => $user['tenant_id'], 'by_user_id' => $user['id'], 'post_id' => $id]);
        Session::flash('Pubblicata: i destinatari la vedono già nell\'app.');
        Flight::redirect('/news/' . $id);
    }

    /** Toglie la news dall'app dei soci e la rimette tra le bozze. */
    public function withdraw(int $id): void
    {
        $context = $this->post($id, true);
        if ($context === null) return;
        [$user] = $context;
        (new PostRepository())->setPublication((int) $user['tenant_id'], $id, PostRepository::DRAFT, null);
        Logger::info('News ritirata', ['tenant_id' => $user['tenant_id'], 'by_user_id' => $user['id'], 'post_id' => $id]);
        Session::flash('Ritirata: i soci non la vedono più. È tra le bozze.');
        Flight::redirect('/news/' . $id);
    }

    public function delete(int $id): void
    {
        $context = $this->post($id, true);
        if ($context === null) return;
        [$user, $post] = $context;
        (new PostRepository())->delete((int) $user['tenant_id'], $id);
        NewsImageStore::remove($post['image_path']);
        Logger::info('News eliminata', ['tenant_id' => $user['tenant_id'], 'by_user_id' => $user['id'], 'post_id' => $id]);
        Session::flash('News "' . $post['title'] . '" eliminata.');
        Flight::redirect('/news?vista=' . PostRepository::stateOf($post));
    }

    /** Immagine di una news: la vede chi la gestisce, oppure il socio a cui è indirizzata (già pubblicata). */
    public function image(int $id, string $file): void
    {
        $user = Auth::requireUser();
        if ($user === null) return;
        $tenantId = (int) $user['tenant_id'];
        $post = null;
        if (Auth::isMember($user)) {
            $reader = MemberAppController::reader($user);
            if ($reader !== null) $post = (new PostRepository())->findForMember($tenantId, $reader['unit_path'], $reader['region_id'], $id);
        } elseif (Auth::isAdmin($user) || Auth::isManager($user)) {
            $post = (new PostRepository())->find($tenantId, Scope::forUser($user), $id);
        }
        $disk = $post !== null && basename((string) $post['image_path']) === $file ? NewsImageStore::file($post['image_path']) : null;
        if ($disk === null) {
            Flight::notFound();
            return;
        }
        Flight::response()
            ->header('Content-Type', 'image/jpeg')
            ->header('Cache-Control', 'private, max-age=86400')
            ->write((string) file_get_contents($disk));
    }

    public static function imageUrl(array $post): string
    {
        return empty($post['image_path']) ? '' : url('/news/' . (int) $post['id'] . '/immagine/' . basename((string) $post['image_path']));
    }

    /**
     * A chi è indirizzata: "Tutta l'associazione", "Regione Lazio", "Sede Nord".
     * Con $full per chi gestisce: "Sede Nord e tutto quello che contiene".
     */
    public static function audienceLabel(array $post, array $levels, bool $full = false): string
    {
        return match ($post['target_type']) {
            PostRepository::TARGET_REGION => 'Regione ' . $post['region_name'],
            PostRepository::TARGET_UNIT => trim(($levels[(int) $post['unit_depth'] - 1]['name'] ?? '') . ' ' . $post['unit_name'])
                . ($full && (int) $post['unit_depth'] < count($levels) ? ', con tutto quello che contiene' : ''),
            default => 'Tutta l\'associazione',
        };
    }

    // ---- Supporto ----

    /** Chi gestisce, con il modulo News acceso. */
    private function open(): ?array
    {
        $user = Auth::requireManagement();
        if ($user === null) return null;
        if (!(new SettingsRepository())->modules((int) $user['tenant_id'])['news']) {
            Session::flash('Il modulo News non è attivo: si accende da Impostazioni → Moduli.', 'error');
            Flight::redirect('/pannello');
            return null;
        }
        return $user;
    }

    /**
     * News dentro l'ambito di chi gestisce, oppure 404. Con $post controlla anche la richiesta.
     * @return array{0:array,1:array}|null
     */
    private function post(int $id, bool $post = false): ?array
    {
        $user = $this->open();
        if ($user === null) return null;
        $found = (new PostRepository())->find((int) $user['tenant_id'], Scope::forUser($user), $id);
        if ($found === null) {
            Flight::notFound();
            return null;
        }
        if ($post && !Csrf::isValidRequest()) {
            Session::flash(self::INVALID_REQUEST, 'error');
            Flight::redirect('/news/' . $id);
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
        $scope = Scope::forUser($user);
        $errors = [];
        $text = static fn(string $key, int $max) => mb_substr(trim((string) preg_replace('/[ \t]+/u', ' ', (string) ($input[$key] ?? ''))), 0, $max);

        $title = $text('title', 150);
        if ($title === '') $errors[] = 'Scrivi il titolo.';
        $body = trim(str_replace("\r\n", "\n", (string) ($input['body'] ?? '')));
        if ($body === '') $errors[] = 'Scrivi il testo della news.';
        if (mb_strlen($body) > self::MAX_BODY) $errors[] = 'Il testo è troppo lungo: al massimo ' . number_it(self::MAX_BODY) . ' caratteri.';
        $link = UnitDetails::normalizeWebAddress($text('link_url', 255));
        if ($link !== '' && !UnitDetails::isWebAddress($link)) $errors[] = 'Il link non è valido: scrivilo così, www.esempio.it';

        // Destinatari: sempre dentro l'ambito di chi scrive.
        $target = (string) ($input['target'] ?? '');
        $unitId = null;
        $regionId = null;
        if ($target === PostRepository::TARGET_ALL) {
            if (!$scope->isAll()) $errors[] = 'Solo un amministratore può scrivere a tutta l\'associazione.';
        } elseif ($target === PostRepository::TARGET_UNIT) {
            $unit = (new UnitRepository())->find($tenantId, (int) ($input['target_unit_id'] ?? 0));
            if ($unit === null || !$scope->allowsUnit($unit)) {
                $errors[] = 'Scegli a chi è indirizzata tra quelli dell\'elenco.';
            } else {
                $unitId = (int) $unit['id'];
            }
        } elseif ($target === PostRepository::TARGET_REGION) {
            $regionId = (int) ($input['target_region_id'] ?? 0);
            if (!array_key_exists($regionId, $this->regions()) || !$scope->allowsRegion($regionId)) {
                $errors[] = 'Scegli la regione dall\'elenco.';
                $regionId = null;
            }
        } else {
            $errors[] = 'Scegli a chi è indirizzata.';
        }

        // Quando: subito, in una data, oppure bozza.
        $when = (string) ($input['when'] ?? '');
        $status = PostRepository::PUBLISHED;
        $publishAt = null;
        if ($when === 'draft') {
            $status = PostRepository::DRAFT;
        } elseif ($when === 'later') {
            $publishAt = $this->toUtc((string) ($input['publish_date'] ?? ''));
            if ($publishAt === null) {
                $errors[] = 'Scrivi giorno e ora della pubblicazione.';
            } elseif ($publishAt <= Database::now()) {
                $errors[] = 'La data di pubblicazione deve essere nel futuro. Per pubblicare adesso scegli "Subito".';
            } elseif ($publishAt > gmdate('Y-m-d H:i:s', strtotime('+1 year'))) {
                $errors[] = 'Si può programmare al massimo un anno avanti.';
            }
        } elseif ($when === 'now') {
            // Una news già uscita tiene la sua data; le altre escono adesso.
            $keep = $existing !== null && $existing['status'] === PostRepository::PUBLISHED && $existing['publish_at'] <= Database::now();
            $publishAt = $keep ? $existing['publish_at'] : Database::now();
        } else {
            $errors[] = 'Scegli quando pubblicarla.';
        }

        $image = null;
        $upload = $_FILES['image'] ?? [];
        if ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $image = NewsImageStore::prepare($upload);
            } catch (RuntimeException $error) {
                $errors[] = $error->getMessage();
            }
        }
        if ($errors !== [] && $image !== null) {
            $image = null;
            $errors[] = 'Per sicurezza, l\'immagine va scelta di nuovo.';
        }

        return [[
            'title' => $title, 'body' => $body, 'link_url' => $link !== '' ? $link : null,
            'target_type' => $target, 'target_region_id' => $regionId, 'target_unit_id' => $unitId,
            'status' => $status, 'publish_at' => $publishAt,
        ], $image, $errors];
    }

    private function attachImage(int $tenantId, int $postId, \GdImage $image, ?string $old): void
    {
        try {
            $path = NewsImageStore::save($image, $tenantId, $postId);
        } catch (RuntimeException $error) {
            Session::flash($error->getMessage(), 'error');
            return;
        }
        (new PostRepository())->setImage($tenantId, $postId, $path);
        NewsImageStore::remove($old);
    }

    private function savedMessage(array $data): string
    {
        if ($data['status'] === PostRepository::DRAFT) return 'Bozza salvata: i soci non la vedono finché non la pubblichi.';
        if ($data['publish_at'] > Database::now()) return 'Programmata: i soci la vedranno dal ' . local_date($data['publish_at']) . '.';
        return 'Pubblicata: i destinatari la vedono già nell\'app.';
    }

    /** Data e ora scritte nel modulo (ora italiana) in UTC, oppure null se non valide. */
    private function toUtc(string $local): ?string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim($local), new DateTimeZone(date_default_timezone_get()));
        if ($date === false || $date->format('Y-m-d\TH:i') !== trim($local)) return null;
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** @return array<int,string> id => nome */
    private function regions(): array
    {
        return Database::pdo()->query('SELECT id, name FROM geo_regions WHERE id < 99 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    private function renderForm(array $user, ?array $post, array $input, array $errors, int $status): void
    {
        $tenantId = (int) $user['tenant_id'];
        $scope = Scope::forUser($user);
        $levels = (new LevelRepository())->forTenant($tenantId);
        $labels = [];
        $units = [];
        foreach ((new UnitRepository())->tree($tenantId) as $unit) {
            $own = trim(($levels[(int) $unit['depth'] - 1]['name'] ?? '') . ' ' . $unit['name']);
            $parent = $unit['parent_id'] !== null ? ($labels[(int) $unit['parent_id']] ?? '') : '';
            $labels[(int) $unit['id']] = $parent !== '' ? $parent . ' › ' . $own : $own;
            if ($scope->allowsUnit($unit)) $units[(int) $unit['id']] = $labels[(int) $unit['id']];
        }
        $regions = array_filter($this->regions(), static fn(string $name, int $id) => $scope->allowsRegion($id), ARRAY_FILTER_USE_BOTH);
        View::render('news/form', [
            'title' => $post === null ? 'Nuova news' : 'Modifica news',
            'brand' => Brand::forUser($user),
            'user' => $user,
            'post' => $post,
            'input' => $input,
            'errors' => $errors,
            'canAll' => $scope->isAll(),
            'units' => $units,
            'regions' => $regions,
            'levels' => $levels,
            'imageUrl' => $post !== null ? self::imageUrl($post) : '',
        ], $status);
    }
}
