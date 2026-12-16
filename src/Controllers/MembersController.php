<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Core\Auth;
use Assovia\Core\Csrf;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Events\EventRepository;
use Assovia\Geo\GeoRepository;
use Assovia\Members\MemberForm;
use Assovia\Members\MemberRepository;
use Assovia\Members\MemberService;
use Assovia\Members\MemberSettingsRepository;
use Assovia\Members\PhotoStore;
use Assovia\Structure\LevelRepository;
use Assovia\Structure\Scope;
use Assovia\Structure\UnitRepository;
use Assovia\Tenant\Brand;
use Assovia\Tenant\SettingsRepository;
use Flight;
use RuntimeException;

/**
 * Soci dal lato di chi gestisce (doc 03): elenco, nuovo socio, scheda, stati, anno pagato, accesso all'app.
 * Amministratori su tutta l'associazione, responsabili solo nel loro ambito (Scope).
 */
final class MembersController
{
    private const INVALID_REQUEST = 'Richiesta non valida. Ricarica la pagina e riprova.';
    private const VIEWS = ['attivi' => 'Attivi', 'da-approvare' => 'Da approvare', 'non-in-regola' => 'Non in regola', 'tutti' => 'Tutti'];
    private const DELETE_WORD = 'ELIMINA';

    public function index(): void
    {
        $user = Auth::requireManagement();
        if ($user === null) return;
        $tenantId = (int) $user['tenant_id'];
        $scope = Scope::forUser($user);
        $query = Flight::request()->query;

        $view = (string) ($query['vista'] ?? 'attivi');
        if (!array_key_exists($view, self::VIEWS)) $view = 'attivi';
        $filters = ['view' => $view, 'q' => mb_substr(trim((string) ($query['q'] ?? '')), 0, 80)];
        $unit = null;
        if ((int) ($query['sede'] ?? 0) > 0) {
            $unit = (new UnitRepository())->find($tenantId, (int) $query['sede']);
            if ($unit !== null && $scope->allowsUnit($unit)) {
                $filters['unit_path'] = $unit['path'];
            } else {
                $unit = null;
            }
        }
        $page = max(1, (int) ($query['pagina'] ?? 1));
        $members = new MemberRepository();
        $result = $members->search($tenantId, $scope, $filters, $page);
        $levels = (new LevelRepository())->forTenant($tenantId);

        View::render('members/index', [
            'title' => 'Soci',
            'brand' => Brand::forUser($user),
            'user' => $user,
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / MemberRepository::PAGE_SIZE)),
            'counts' => $members->counts($tenantId, $scope),
            'views' => self::VIEWS,
            'view' => $view,
            'filters' => $filters,
            'unit' => $unit,
            'unitLabel' => $unit !== null ? $this->unitLabels($tenantId, $levels)[(int) $unit['id']] ?? '' : '',
            'levels' => $levels,
            'canApprove' => MemberService::canApprove($user),
            'needsApproval' => MemberService::needsApproval($user),
            'flash' => Session::takeFlash(),
        ]);
    }

    public function newForm(): void
    {
        $user = Auth::requireManagement();
        if ($user === null) return;
        $input = ['joined_year' => MemberRepository::currentYear(), 'unit_id' => (int) (Flight::request()->query['sede'] ?? 0), 'send_invite' => 1];
        $this->renderForm($user, null, $input, [], 200);
    }

    public function create(): void
    {
        $user = Auth::requireManagement();
        if ($user === null) return;
        $tenantId = (int) $user['tenant_id'];
        if (!Csrf::isValidRequest()) {
            $this->renderForm($user, null, $_POST, [self::INVALID_REQUEST], 400);
            return;
        }
        $settings = new MemberSettingsRepository();
        $form = MemberForm::fromPost($_POST, $tenantId, Scope::forUser($user), $settings->categoryMap($tenantId), $settings->fields($tenantId));
        if (!$form->ok()) {
            $this->renderForm($user, null, $form->input, $form->errors, 422);
            return;
        }
        $result = (new MemberService())->create(
            $user, $form->data, $form->values,
            ($_POST['azione'] ?? '') === 'approva',
            !empty($_POST['send_invite'])
        );
        $name = $form->data['first_name'] . ' ' . $form->data['last_name'];
        if ($result['link'] !== null) $this->keepSecret($result['id'], 'link', $result['link']);
        Session::flash($result['status'] === MemberRepository::STATUS_ACTIVE
            ? "$name è socio attivo, matricola {$result['number']}." . match (true) {
                $result['link'] !== null => ' Gli abbiamo mandato l\'invito per l\'app.',
                !empty($_POST['send_invite']) => ' L\'invito per l\'app non è partito: la sua email è già usata per entrare come amministratore o responsabile.',
                default => '',
            }
            : "$name è in attesa di approvazione.");
        Flight::redirect('/soci/' . $result['id']);
    }

    public function show(int $id): void
    {
        $context = $this->member($id);
        if ($context === null) return;
        [$user, $member] = $context;
        $tenantId = (int) $user['tenant_id'];
        $members = new MemberRepository();
        $levels = (new LevelRepository())->forTenant($tenantId);
        $secret = $_SESSION['member_secret'] ?? null;
        unset($_SESSION['member_secret']);

        View::render('members/show', [
            'title' => $member['first_name'] . ' ' . $member['last_name'],
            'brand' => Brand::forUser($user),
            'user' => $user,
            'member' => $member,
            'unitLabel' => $member['unit_id'] !== null ? ($this->unitLabels($tenantId, $levels)[(int) $member['unit_id']] ?? '') : 'Direttamente nell\'associazione',
            'fields' => (new MemberSettingsRepository())->fields($tenantId),
            'values' => $members->fieldValues($tenantId, $id),
            'history' => $members->history($tenantId, $id),
            'levels' => $levels,
            'canApprove' => MemberService::canApprove($user),
            'isAdmin' => Auth::isAdmin($user),
            'secret' => is_array($secret) && (int) ($secret['member_id'] ?? 0) === $id ? $secret : null,
            'flash' => Session::takeFlash(),
            'year' => MemberRepository::currentYear(),
            'cardSample' => $this->cardData($member, $levels),
            'events' => (new SettingsRepository())->modules($tenantId)['events']
                ? (new EventRepository())->forMemberCard($tenantId, Scope::forUser($user), $id)
                : null,
        ]);
    }

    public function editForm(int $id): void
    {
        $context = $this->member($id);
        if ($context === null) return;
        [$user, $member] = $context;
        $tenantId = (int) $user['tenant_id'];
        $input = MemberForm::inputFromMember($member, (new MemberRepository())->fieldValues($tenantId, $id), new GeoRepository());
        $this->renderForm($user, $member, $input, [], 200);
    }

    public function update(int $id): void
    {
        $context = $this->member($id, true);
        if ($context === null) return;
        [$user, $member] = $context;
        $tenantId = (int) $user['tenant_id'];
        $settings = new MemberSettingsRepository();
        $form = MemberForm::fromPost($_POST, $tenantId, Scope::forUser($user), $settings->categoryMap($tenantId), $settings->fields($tenantId), $id);
        $service = new MemberService();
        if ($form->ok() && $form->data['email'] !== null && !empty($member['user_id'])
            && !$service->emailFreeForAccess($tenantId, (string) $form->data['email'], (int) $member['user_id'])) {
            $form->errors[] = 'Questa email è già usata da un altro accesso dell\'associazione (es. un amministratore).';
        }
        if (!$form->ok()) {
            $this->renderForm($user, $member, $form->input, $form->errors, 422);
            return;
        }
        $members = new MemberRepository();
        $members->transaction(function () use ($members, $tenantId, $id, $form, $member, $user, $service): void {
            $members->update($tenantId, $id, $form->data);
            $members->saveFieldValues($tenantId, $id, $form->values);
            if ((int) $member['unit_id'] !== (int) $form->data['unit_id']) {
                $members->addHistory($tenantId, $id, 'transfer', (string) ($member['unit_name'] ?? ''), null, null, $user);
            }
            $members->addHistory($tenantId, $id, 'edited', null, null, null, $user);
            $service->syncUser($tenantId, $member, $form->data['email'], $form->data['first_name'] . ' ' . $form->data['last_name']);
        });
        Session::flash('Scheda salvata.');
        Flight::redirect('/soci/' . $id);
    }

    /** Approva, respingi, sospendi, riattiva, cessa, rimanda in approvazione. */
    public function changeStatus(int $id): void
    {
        $context = $this->member($id, true);
        if ($context === null) return;
        [$user, $member] = $context;
        $action = (string) ($_POST['azione'] ?? '');
        $reason = mb_substr(trim((string) ($_POST['motivo'] ?? '')), 0, 255);
        try {
            $result = (new MemberService())->changeStatus($user, $member, $action, $reason);
        } catch (RuntimeException $error) {
            Session::flash($error->getMessage(), 'error');
            Flight::redirect('/soci/' . $id);
            return;
        }
        if ($result['link'] !== null) $this->keepSecret($id, 'link', $result['link']);
        $name = $member['first_name'] . ' ' . $member['last_name'];
        Session::flash(match ($action) {
            'approva' => "$name approvato: matricola {$result['number']}." . ($result['link'] !== null ? ' Gli abbiamo mandato l\'invito per l\'app.' : ''),
            'respingi' => "Richiesta di $name respinta.",
            'rimanda' => "$name è di nuovo in attesa di approvazione.",
            'sospendi' => "$name è sospeso: non può entrare nell'app.",
            'riattiva' => "$name è di nuovo attivo.",
            'cessa' => "$name non è più socio (cessato).",
            default => 'Fatto.',
        });
        Flight::redirect(($_POST['ritorno'] ?? '') === 'elenco' ? '/soci?vista=da-approvare' : '/soci/' . $id);
    }

    /** Approvazione di più richieste insieme (doc 03 §3.3). */
    public function approveMany(): void
    {
        $user = Auth::requireManagement();
        if ($user === null) return;
        if (!Csrf::isValidRequest()) {
            Session::flash(self::INVALID_REQUEST, 'error');
            Flight::redirect('/soci?vista=da-approvare');
            return;
        }
        $tenantId = (int) $user['tenant_id'];
        $scope = Scope::forUser($user);
        $members = new MemberRepository();
        $service = new MemberService();
        $done = 0;
        foreach (array_slice(array_unique(array_map('intval', (array) ($_POST['ids'] ?? []))), 0, 500) as $id) {
            $member = $members->find($tenantId, $scope, $id);
            if ($member === null) continue;
            try {
                $service->changeStatus($user, $member, 'approva', '');
                $done++;
            } catch (RuntimeException $error) {
                Session::flash($error->getMessage(), 'error');
                Flight::redirect('/soci?vista=da-approvare');
                return;
            }
        }
        Session::flash($done === 0 ? 'Non hai selezionato nessuna richiesta.' : ($done === 1 ? 'Approvata 1 richiesta.' : "Approvate $done richieste."), $done === 0 ? 'error' : 'ok');
        Flight::redirect('/soci?vista=da-approvare');
    }

    public function markPaid(int $id): void
    {
        $context = $this->member($id, true);
        if ($context === null) return;
        [$user, $member] = $context;
        $year = (int) ($_POST['anno'] ?? 0);
        $current = MemberRepository::currentYear();
        if ($year < $current - 5 || $year > $current + 1) {
            Session::flash('Anno non valido.', 'error');
        } elseif ($member['status'] !== MemberRepository::STATUS_ACTIVE) {
            Session::flash('L\'anno pagato si segna solo ai soci attivi.', 'error');
        } else {
            (new MemberService())->markPaid($user, $member, $year);
            Session::flash("Segnato: quota $year pagata.");
        }
        Flight::redirect('/soci/' . $id);
    }

    public function invite(int $id): void
    {
        $context = $this->member($id, true);
        if ($context === null) return;
        [$user, $member] = $context;
        try {
            $link = (new MemberService())->sendInvite($user, $member);
            $this->keepSecret($id, 'link', $link);
            Session::flash('Invito mandato a ' . $member['email'] . '.');
        } catch (RuntimeException $error) {
            Session::flash($error->getMessage(), 'error');
        }
        Flight::redirect('/soci/' . $id);
    }

    public function temporaryPassword(int $id): void
    {
        $context = $this->member($id, true);
        if ($context === null) return;
        [$user, $member] = $context;
        try {
            $password = (new MemberService())->temporaryPassword($user, $member);
            $this->keepSecret($id, 'password', $password);
            Session::flash('Password provvisoria creata: consegnala al socio. Al primo accesso dovrà cambiarla.');
        } catch (RuntimeException $error) {
            Session::flash($error->getMessage(), 'error');
        }
        Flight::redirect('/soci/' . $id);
    }

    public function uploadPhoto(int $id): void
    {
        $context = $this->member($id, true);
        if ($context === null) return;
        [$user, $member] = $context;
        self::savePhoto($user, $member, $_FILES['foto'] ?? []);
        Flight::redirect('/soci/' . $id);
    }

    /** Foto tessera: comune a chi gestisce e al socio (dall'app). Mette il messaggio da mostrare. */
    public static function savePhoto(array $by, array $member, array $upload): void
    {
        $tenantId = (int) $by['tenant_id'];
        try {
            $path = PhotoStore::store($tenantId, (int) $member['id'], $upload);
        } catch (RuntimeException $error) {
            Session::flash($error->getMessage(), 'error');
            return;
        }
        $members = new MemberRepository();
        $members->setPhoto($tenantId, (int) $member['id'], $path);
        $members->addHistory($tenantId, (int) $member['id'], 'photo', null, null, null, $by);
        PhotoStore::remove($member['photo_path'] ?? null);
        Session::flash('Foto salvata.');
    }

    /** Eliminazione definitiva: solo l'amministratore, scrivendo ELIMINA (doc 03 §8). */
    public function delete(int $id): void
    {
        $context = $this->member($id, true);
        if ($context === null) return;
        [$user, $member] = $context;
        if (!Auth::isAdmin($user)) {
            Session::flash('Solo un amministratore può eliminare definitivamente un socio.', 'error');
            Flight::redirect('/soci/' . $id);
            return;
        }
        if (strtoupper(trim((string) ($_POST['conferma'] ?? ''))) !== self::DELETE_WORD) {
            Session::flash('Per eliminare scrivi ' . self::DELETE_WORD . '.', 'error');
            Flight::redirect('/soci/' . $id);
            return;
        }
        (new MemberService())->delete($user, $member);
        Session::flash($member['first_name'] . ' ' . $member['last_name'] . ' è stato eliminato definitivamente.');
        Flight::redirect('/soci?vista=tutti');
    }

    /** Foto tessera: la vede chi gestisce quel socio, oppure il socio stesso. */
    public function photo(int $id, string $file): void
    {
        $user = Auth::requireUser();
        if ($user === null) return;
        $tenantId = (int) $user['tenant_id'];
        $members = new MemberRepository();
        if (Auth::isMember($user)) {
            $member = $members->findByUser($tenantId, (int) $user['id']);
            if ($member !== null && (int) $member['id'] !== $id) $member = null;
        } elseif (Auth::isAdmin($user) || Auth::isManager($user)) {
            $member = $members->find($tenantId, Scope::forUser($user), $id);
        } else {
            $member = null;
        }
        $disk = $member !== null && basename((string) $member['photo_path']) === $file ? PhotoStore::file($member['photo_path']) : null;
        if ($disk === null) {
            Flight::notFound();
            return;
        }
        Flight::response()
            ->header('Content-Type', 'image/jpeg')
            ->header('Cache-Control', 'private, max-age=86400')
            ->write((string) file_get_contents($disk));
    }

    /** Indirizzo della foto tessera di un socio, vuoto se non c'è. */
    public static function photoUrl(array $member): string
    {
        return empty($member['photo_path']) ? '' : url('/foto/' . (int) $member['id'] . '/' . basename((string) $member['photo_path']));
    }

    /** Dati per la tessera del socio (stesso disegno dell'anteprima della configurazione). */
    public static function cardData(array $member, array $levels): array
    {
        $unit = $member['unit_id'] !== null
            ? trim(($levels[(int) $member['unit_depth'] - 1]['name'] ?? '') . ' ' . $member['unit_name'])
            : 'Sede nazionale';
        return [
            'name' => $member['first_name'] . ' ' . $member['last_name'],
            'number' => (string) ($member['member_number'] ?? '—'),
            'unit' => $unit,
            'category' => 'Socio ' . mb_strtolower((string) ($member['category_name'] ?? '')),
            'year' => (int) ($member['paid_year'] ?? 0),
            'photo' => self::photoUrl($member),
            'overdue' => !MemberRepository::isInGoodStanding($member),
        ];
    }

    // ---- Supporto ----

    /**
     * Socio dentro l'ambito di chi gestisce, oppure 404. Con $post controlla anche la richiesta.
     * @return array{0:array,1:array}|null
     */
    private function member(int $id, bool $post = false): ?array
    {
        $user = Auth::requireManagement();
        if ($user === null) return null;
        $member = (new MemberRepository())->find((int) $user['tenant_id'], Scope::forUser($user), $id);
        if ($member === null) {
            Flight::notFound();
            return null;
        }
        if ($post && !Csrf::isValidRequest()) {
            Session::flash(self::INVALID_REQUEST, 'error');
            Flight::redirect('/soci/' . $id);
            return null;
        }
        return [$user, $member];
    }

    /** Il link di invito o la password provvisoria si mostrano una volta sola, nella pagina successiva. */
    private function keepSecret(int $memberId, string $kind, string $value): void
    {
        $_SESSION['member_secret'] = ['member_id' => $memberId, 'kind' => $kind, 'value' => $value];
    }

    /** @return array<int,string> id dell'unità => "Sede Roma › Gruppo Ostia" */
    private function unitLabels(int $tenantId, array $levels): array
    {
        $labels = [];
        foreach ((new UnitRepository())->tree($tenantId) as $unit) {
            $own = trim(($levels[(int) $unit['depth'] - 1]['name'] ?? '') . ' ' . $unit['name']);
            $parent = $unit['parent_id'] !== null ? ($labels[(int) $unit['parent_id']] ?? '') : '';
            $labels[(int) $unit['id']] = $parent !== '' ? $parent . ' › ' . $own : $own;
        }
        return $labels;
    }

    private function renderForm(array $user, ?array $member, array $input, array $errors, int $status): void
    {
        $tenantId = (int) $user['tenant_id'];
        $scope = Scope::forUser($user);
        $levels = (new LevelRepository())->forTenant($tenantId);
        $labels = $this->unitLabels($tenantId, $levels);
        $units = [];
        foreach ((new UnitRepository())->tree($tenantId) as $unit) {
            if ($scope->allowsUnit($unit)) $units[(int) $unit['id']] = $labels[(int) $unit['id']];
        }
        $settings = new MemberSettingsRepository();
        View::render('members/form', [
            'title' => $member === null ? 'Nuovo socio' : 'Modifica ' . $member['first_name'] . ' ' . $member['last_name'],
            'brand' => Brand::forUser($user),
            'user' => $user,
            'member' => $member,
            'input' => $input,
            'errors' => $errors,
            'units' => $units,
            'canChooseAssociation' => $scope->isAll(),
            'levels' => $levels,
            'categories' => $settings->categoryMap($tenantId),
            'fields' => $settings->fields($tenantId),
            'needsApproval' => MemberService::needsApproval($user),
            'canApprove' => MemberService::canApprove($user),
        ], $status);
    }
}
