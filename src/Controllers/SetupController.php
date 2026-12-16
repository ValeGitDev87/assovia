<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Core\Auth;
use Assovia\Core\Csrf;
use Assovia\Core\Logger;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Geo\GeoRepository;
use Assovia\Members\CategorySuggestions;
use Assovia\Members\MemberSettingsRepository;
use Assovia\Structure\LevelRepository;
use Assovia\Structure\UnitDetails;
use Assovia\Structure\UnitRepository;
use Assovia\Tenant\Brand;
use Assovia\Tenant\LogoStore;
use Assovia\Tenant\SettingsRepository;
use Flight;
use RuntimeException;

/**
 * Procedura guidata iniziale (doc 02 §4): 6 passi, ognuno si salva da solo.
 * Finché non è conclusa l'amministratore viene sempre riportato qui; dopo, gli stessi passi
 * restano disponibili come pagine di Impostazioni.
 */
final class SetupController
{
    /** I passi, con la spiegazione in alto (2-3 righe in italiano semplice). */
    public const STEPS = [
        1 => [
            'slug' => 'associazione',
            'title' => 'La tua associazione',
            'menu' => 'Associazione e tessera',
            'intro' => 'Il nome, il logo e il colore sono quelli che vedranno i soci, sul sito e sulla tessera. '
                . 'Scegli anche la grafica della tessera tra 3 modelli: l\'anteprima usa già il tuo logo e il tuo colore. Potrai cambiare tutto quando vuoi.',
        ],
        2 => [
            'slug' => 'struttura',
            'title' => 'Come è organizzata',
            'menu' => 'Come è organizzata',
            'intro' => 'Pensa a come sono raggruppati i tuoi soci. Se avete una sede in ogni città, scegli "Sezione". '
                . 'Se dentro le sezioni ci sono gruppi più piccoli, scegli "Sezione → Nucleo". Se i soci stanno tutti insieme, scegli "Nessuna suddivisione". '
                . 'Qui scegli solo i nomi: le sezioni vere (Roma, Milano...) le inserisci al passo dopo.',
        ],
        3 => [
            'slug' => 'unita',
            // Titolo e spiegazione cambiano con i nomi dei livelli scelti: vedi steps().
            'title' => 'Sezioni',
            'menu' => 'Sezioni',
            'intro' => '',
        ],
        4 => [
            'slug' => 'soci',
            'title' => 'I soci',
            'menu' => 'Categorie e matricola',
            'intro' => 'Scegli le categorie dei soci (es. Ordinario, Onorario) e i dati in più che volete sapere di ognuno, oltre a quelli di base. '
                . 'Ad esempio un\'associazione d\'arma può aggiungere il grado. Imposta anche come si scrive la matricola.',
        ],
        5 => [
            'slug' => 'approvazione',
            'title' => 'Approvazione dei nuovi soci',
            'menu' => 'Approvazione',
            'intro' => 'Decidi se un nuovo socio è subito attivo oppure se qualcuno deve approvarlo prima. '
                . 'La matricola si assegna quando il socio diventa attivo.',
        ],
        6 => [
            'slug' => 'moduli',
            'title' => 'Cosa vuoi usare',
            'menu' => 'Moduli',
            'intro' => 'Accendi le funzioni che vuoi usare. Qui sotto trovi anche il riepilogo delle tue scelte: controlla e conferma.',
        ],
    ];

    public const LOCKED_MESSAGE = 'La struttura è già fatta e non si cambia più da qui. Se serve cambiarla, chiedi all\'assistenza ASSOVIA.';
    private const INVALID_REQUEST = 'Richiesta non valida. Ricarica la pagina e riprova.';
    private const CSV_MAX_BYTES = 1024 * 1024;
    private const CSV_MAX_ROWS = 1000;

    /** Unità di prova (doc 02 §5): nomi neutri in 3 regioni, adattati al numero di livelli. */
    private const SAMPLE_UNITS = [
        ['Roma', null, 'Roma', 'RM'],
        ['Napoli', null, 'Napoli', 'NA'],
        ['Milano', null, 'Milano', 'MI'],
        ['Ostia', 'Roma', 'Roma', 'RM'],
        ['Tivoli', 'Roma', 'Tivoli', 'RM'],
        ['Pozzuoli', 'Napoli', 'Pozzuoli', 'NA'],
        ['Monza', 'Milano', 'Monza', 'MB'],
        ['Lido', 'Ostia', 'Roma', 'RM'],
        ['Centro', 'Monza', 'Monza', 'MB'],
        ['Gruppo A', 'Lido', 'Roma', 'RM'],
    ];

    /**
     * I passi con le parole dell'associazione: il passo 3 si chiama come i suoi livelli
     * ("Sedi e gruppi", "Sezioni"...). Niente "unità": è una parola tecnica.
     */
    public static function steps(array $levels): array
    {
        $steps = self::STEPS;
        if ($levels === []) {
            $steps[3]['title'] = $steps[3]['menu'] = 'Suddivisioni';
            $steps[3]['intro'] = 'Hai scelto "Nessuna suddivisione": tutti i soci stanno direttamente nell\'associazione e qui non c\'è niente da inserire.';
            return $steps;
        }
        $words = self::levelsWords($levels);
        $steps[3]['title'] = $steps[3]['menu'] = mb_strtoupper(mb_substr($words, 0, 1)) . mb_substr($words, 1);
        $top = mb_strtolower($levels[0]['name']);
        $intro = 'Qui costruisci la struttura vera e propria. Premi "+ Aggiungi ' . $top . '", scrivi il nome (es. Roma) e il comune. ';
        if (count($levels) > 1) {
            $intro .= 'Poi, accanto a ogni ' . $top . ', trovi "+ Aggiungi ' . mb_strtolower($levels[1]['name']) . '" per inserire cosa c\'è dentro. ';
        }
        $steps[3]['intro'] = $intro . 'Il comune serve a sapere in che regione si trova. Puoi anche saltare questo passo e farlo dopo.';
        return $steps;
    }

    /** "sezioni" · "sedi e gruppi" · "comitati, società e squadre" */
    public static function levelsWords(array $levels): string
    {
        $plurals = array_map(static fn(array $level) => mb_strtolower($level['name_plural']), $levels);
        if ($plurals === []) return 'suddivisioni';
        $last = array_pop($plurals);
        return $plurals === [] ? $last : implode(', ', $plurals) . ' e ' . $last;
    }

    /** "Sezione Roma": nome del livello + nome. */
    private static function unitLabel(array $levels, array $unit): string
    {
        return trim(($levels[(int) $unit['depth'] - 1]['name'] ?? '') . ' ' . $unit['name']);
    }

    /** /configurazione: porta al passo a cui si è arrivati. */
    public function start(): void
    {
        $user = Auth::requireAdmin(true);
        if ($user === null) return;
        $settings = $this->settings($user);
        $step = empty($settings['setup_completed_at']) ? min(count(self::STEPS), max(1, (int) $settings['setup_step'])) : 1;
        Flight::redirect('/configurazione/' . self::STEPS[$step]['slug']);
    }

    public function show(string $slug): void
    {
        $context = $this->open($slug);
        if ($context === null) return;
        [$user, $step] = $context;
        $this->render($user, $step);
    }

    /** Il pulsante principale di ogni passo: salva e va avanti (o, a configurazione finita, salva e resta). */
    public function save(string $slug): void
    {
        $context = $this->open($slug, true);
        if ($context === null) return;
        [$user, $step] = $context;

        $error = match ($step) {
            1 => $this->saveBrand($user),
            2 => $this->saveLevels($user),
            3 => '',
            4 => $this->saveMembers($user),
            5 => $this->saveApproval($user),
            6 => $this->saveModules($user),
        };
        if ($error !== '') {
            $this->render($user, $step, ['error' => $error, 'input' => $_POST], 422);
            return;
        }
        $this->advance($user, $step);
    }

    public function addUnit(): void
    {
        $context = $this->open('unita', true);
        if ($context === null) return;
        [$user] = $context;
        $tenantId = (int) $user['tenant_id'];

        $input = [
            'unit_name' => $this->clean($_POST['unit_name'] ?? ''),
            'unit_code' => $this->clean($_POST['unit_code'] ?? ''),
            'parent_id' => (int) ($_POST['parent_id'] ?? 0),
            'municipality_id' => (int) ($_POST['municipality_id'] ?? 0),
            'municipality_label' => $this->clean($_POST['municipality_label'] ?? ''),
        ] + UnitDetails::clean($_POST);
        $input['form'] = 'add-' . $input['parent_id'];
        $units = new UnitRepository();
        $levels = (new LevelRepository())->forTenant($tenantId);
        $levelCount = count($levels);
        $parent = $input['parent_id'] > 0 ? $units->find($tenantId, $input['parent_id']) : null;
        $depth = $parent === null ? 1 : (int) $parent['depth'] + 1;

        $error = match (true) {
            $levelCount === 0 => 'Hai scelto "Nessuna suddivisione": qui non c\'è niente da inserire.',
            $input['parent_id'] > 0 && $parent === null => 'Non trovo più dove inserirlo: ricarica la pagina.',
            $depth > $levelCount => 'Qui dentro non si può aggiungere altro: è l\'ultimo livello della struttura.',
            $input['unit_name'] === '' || mb_strlen($input['unit_name']) > 150 => 'Scrivi il nome (al massimo 150 caratteri).',
            default => $this->unitDetailsError($tenantId, $input, $parent === null ? null : (int) $parent['id'], 0),
        };
        if ($error !== '') {
            $this->render($user, 3, ['unitError' => $error, 'input' => $input], 422);
            return;
        }

        $units->create($tenantId, $parent, $input['unit_name'], $input['unit_code'] ?: null, $input['municipality_id'] ?: null, false, $input);
        Logger::info('Unità creata', ['tenant_id' => $tenantId, 'by_user_id' => $user['id']]);
        Session::flash('Hai aggiunto ' . trim($levels[$depth - 1]['name'] . ' ' . $input['unit_name']) . '.');
        Flight::redirect('/configurazione/unita');
    }

    /** Modifica di nome, comune, codice e dati facoltativi di un elemento della struttura. */
    public function editUnit(int $id): void
    {
        $context = $this->open('unita', true);
        if ($context === null) return;
        [$user] = $context;
        $tenantId = (int) $user['tenant_id'];

        $units = new UnitRepository();
        $unit = $units->find($tenantId, $id);
        if ($unit === null) {
            Flight::notFound();
            return;
        }
        $input = [
            'form' => 'edit-' . $id,
            'unit_name' => $this->clean($_POST['unit_name'] ?? ''),
            'unit_code' => $this->clean($_POST['unit_code'] ?? ''),
            'municipality_id' => (int) ($_POST['municipality_id'] ?? 0),
            'municipality_label' => $this->clean($_POST['municipality_label'] ?? ''),
        ] + UnitDetails::clean($_POST);
        $error = $input['unit_name'] === '' || mb_strlen($input['unit_name']) > 150
            ? 'Scrivi il nome (al massimo 150 caratteri).'
            : $this->unitDetailsError($tenantId, $input, $unit['parent_id'] === null ? null : (int) $unit['parent_id'], $id);
        if ($error !== '') {
            $this->render($user, 3, ['unitError' => $error, 'input' => $input], 422);
            return;
        }
        $units->update($tenantId, $id, $input['unit_name'], $input['unit_code'] ?: null, $input['municipality_id'] ?: null, $input);
        Logger::info('Unità modificata', ['tenant_id' => $tenantId, 'by_user_id' => $user['id'], 'unit_id' => $id]);
        $levels = (new LevelRepository())->forTenant($tenantId);
        Session::flash('Hai modificato ' . self::unitLabel($levels, ['depth' => $unit['depth'], 'name' => $input['unit_name']]) . '.');
        Flight::redirect('/configurazione/unita');
    }

    /** Controlli comuni ad aggiunta e modifica: codice, comune, nome unico tra gli elementi vicini, dati facoltativi. */
    private function unitDetailsError(int $tenantId, array $input, ?int $parentId, int $exceptId): string
    {
        $sameName = array_filter(
            (new UnitRepository())->tree($tenantId),
            static fn(array $unit) => (int) $unit['parent_id'] === (int) $parentId && (int) $unit['id'] !== $exceptId
                && mb_strtolower($unit['name']) === mb_strtolower($input['unit_name'])
        );
        return match (true) {
            mb_strlen($input['unit_code']) > 30 => 'Il codice può avere al massimo 30 caratteri.',
            $input['municipality_id'] !== 0 && (new GeoRepository())->municipality($input['municipality_id']) === null => 'Scegli il comune dall\'elenco che compare mentre scrivi.',
            $input['municipality_id'] === 0 && $input['municipality_label'] !== '' => 'Scegli il comune dall\'elenco che compare mentre scrivi, oppure lascia vuoto.',
            $sameName !== [] => 'C\'è già "' . $input['unit_name'] . '" nello stesso posto: usa un nome diverso.',
            default => UnitDetails::error($input),
        };
    }

    public function deleteUnit(int $id): void
    {
        $context = $this->open('unita', true);
        if ($context === null) return;
        [$user] = $context;
        $tenantId = (int) $user['tenant_id'];

        $units = new UnitRepository();
        $unit = $units->find($tenantId, $id);
        if ($unit === null) {
            Flight::notFound();
            return;
        }
        $label = self::unitLabel((new LevelRepository())->forTenant($tenantId), $unit);
        if ($units->deleteIfEmpty($tenantId, $id)) {
            Logger::info('Unità eliminata', ['tenant_id' => $tenantId, 'by_user_id' => $user['id'], 'unit_id' => $id]);
            Session::flash('Hai eliminato ' . $label . '.');
        } else {
            Session::flash($label . ' non è vuota: prima sposta o elimina quello che contiene (anche i soci, le news e gli eventi indirizzati lì).', 'error');
        }
        Flight::redirect('/configurazione/unita');
    }

    /** "Crea unità di prova": unità con nomi neutri in 3 regioni, segnate come dati di prova. */
    public function sampleUnits(): void
    {
        $context = $this->open('unita', true);
        if ($context === null) return;
        [$user] = $context;
        $tenantId = (int) $user['tenant_id'];

        $levelCount = count((new LevelRepository())->forTenant($tenantId));
        if ($levelCount === 0) {
            Session::flash('Hai scelto "Nessuna suddivisione": qui non c\'è niente da inserire.', 'error');
            Flight::redirect('/configurazione/unita');
            return;
        }
        $units = new UnitRepository();
        $geo = new GeoRepository();
        $created = $units->transaction(function () use ($units, $geo, $tenantId, $levelCount): int {
            $byName = [];
            $count = 0;
            foreach (self::SAMPLE_UNITS as [$name, $parentName, $town, $province]) {
                $parent = $parentName === null ? null : ($byName[$parentName] ?? null);
                if ($parentName !== null && $parent === null) continue;
                if ((($parent['depth'] ?? 0) + 1) > $levelCount) continue;
                $parentId = $parent === null ? null : (int) $parent['id'];
                if ($units->siblingExists($tenantId, $parentId, $name)) {
                    $byName[$name] = $this->findSibling($tenantId, $parentId, $name);
                    continue;
                }
                $id = $units->create($tenantId, $parent, $name, null, $geo->findMunicipality($town, $province), true);
                $byName[$name] = $units->find($tenantId, $id);
                $count++;
            }
            return $count;
        });
        Logger::info('Unità di prova create', ['tenant_id' => $tenantId, 'by_user_id' => $user['id'], 'count' => $created]);
        $words = self::levelsWords((new LevelRepository())->forTenant($tenantId));
        Session::flash($created > 0 ? "Aggiunti $created elementi di prova ($words): li riconosci dall'etichetta \"Prova\"." : 'I dati di prova ci sono già.');
        Flight::redirect('/configurazione/unita');
    }

    /** Modello del file per caricare le unità, con un esempio adatto ai livelli scelti. */
    public function unitsTemplate(): void
    {
        $user = Auth::requireAdmin(true);
        if ($user === null) return;
        $levels = (new LevelRepository())->forTenant((int) $user['tenant_id']);
        $rows = [
            'nome;codice;dentro a;comune;provincia;tipo;indirizzo;cap;orari;telefono;email;sito web',
            'Roma;S-01;;Roma;RM;fisica;Via Esempio 1;00100;lun-ven 9-13;06 0000000;roma@esempio.it;www.esempio.it',
            'Milano;S-02;;Milano;MI;virtuale;;;;;;',
        ];
        if (count($levels) >= 2) {
            $rows[] = 'Ostia;N-01;Roma;Roma;RM;;;;;;;';
            $rows[] = 'Monza;N-02;Milano;Monza;MB;;;;;;;';
        }
        Flight::response()
            ->header('Content-Type', 'text/csv; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="unita-modello.csv"')
            ->write("\xEF\xBB\xBF" . implode("\r\n", $rows) . "\r\n");
    }

    /** Caricamento delle unità da file CSV: tutte o nessuna, con l'elenco delle righe sbagliate. */
    public function importUnits(): void
    {
        $context = $this->open('unita', true);
        if ($context === null) return;
        [$user] = $context;
        $tenantId = (int) $user['tenant_id'];
        $levelCount = count((new LevelRepository())->forTenant($tenantId));

        $file = $_FILES['file'] ?? null;
        $error = match (true) {
            $levelCount === 0 => 'Hai scelto "Nessuna suddivisione": qui non c\'è niente da inserire.',
            !is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE => 'Scegli il file da caricare.',
            (int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name']) => 'Il file non è arrivato. Riprova.',
            (int) $file['size'] > self::CSV_MAX_BYTES => 'Il file è troppo grande: al massimo 1 MB.',
            default => '',
        };
        if ($error !== '') {
            $this->render($user, 3, ['error' => $error], 422);
            return;
        }

        $rows = $this->readCsv((string) file_get_contents((string) $file['tmp_name']));
        if ($rows === []) {
            $this->render($user, 3, ['error' => 'Il file è vuoto o non è un CSV. Parti dal modello scaricabile.'], 422);
            return;
        }
        if (count($rows) > self::CSV_MAX_ROWS) {
            $this->render($user, 3, ['error' => 'Il file ha troppe righe: al massimo ' . self::CSV_MAX_ROWS . '.'], 422);
            return;
        }

        $units = new UnitRepository();
        $geo = new GeoRepository();
        $problems = [];
        try {
            $result = $units->transaction(function () use ($rows, $units, $geo, $tenantId, $levelCount, &$problems): array {
                $created = 0;
                $skipped = 0;
                foreach ($rows as $line => $cells) {
                    // Le colonne dopo la provincia sono facoltative: i file con le prime 5 vanno bene lo stesso.
                    [$name, $code, $parentName, $town, $province, $kind, $address, $postal, $hours, $phone, $email, $website]
                        = array_pad(array_map([$this, 'clean'], $cells), 12, '');
                    if ($name === '') continue;
                    if (mb_strlen($name) > 150 || mb_strlen($code) > 30) {
                        $problems[] = "Riga $line: nome o codice troppo lungo.";
                        continue;
                    }
                    $placeType = ['' => '', 'fisica' => UnitDetails::PHYSICAL, 'virtuale' => UnitDetails::VIRTUAL][mb_strtolower($kind)] ?? null;
                    if ($placeType === null) {
                        $problems[] = "Riga $line: nella colonna tipo scrivi \"fisica\" o \"virtuale\", oppure lasciala vuota.";
                        continue;
                    }
                    // Excel toglie gli zeri iniziali: 100 diventa 00100.
                    if (ctype_digit($postal)) $postal = str_pad($postal, 5, '0', STR_PAD_LEFT);
                    $details = UnitDetails::clean([
                        'place_type' => $placeType, 'address' => $address, 'postal_code' => $postal, 'opening_hours' => $hours,
                        'phone' => $phone, 'email' => $email, 'website' => $website,
                    ]);
                    if (($detailsError = UnitDetails::error($details)) !== '') {
                        $problems[] = "Riga $line: $detailsError";
                        continue;
                    }
                    $parent = null;
                    if ($parentName !== '') {
                        $matches = array_values(array_filter(
                            $units->tree($tenantId),
                            static fn(array $unit) => mb_strtolower($unit['name']) === mb_strtolower($parentName)
                        ));
                        if (count($matches) !== 1) {
                            $problems[] = count($matches) === 0
                                ? "Riga $line: non trovo l'unità \"$parentName\" (deve stare più in alto nel file o essere già inserita)."
                                : "Riga $line: ci sono più unità che si chiamano \"$parentName\".";
                            continue;
                        }
                        $parent = $matches[0];
                        if ((int) $parent['depth'] >= $levelCount) {
                            $problems[] = "Riga $line: \"$parentName\" è all'ultimo livello, non può contenere altre unità.";
                            continue;
                        }
                    }
                    $municipalityId = null;
                    if ($town !== '') {
                        $municipalityId = $geo->findMunicipality($town, $province);
                        if ($municipalityId === null) {
                            $problems[] = "Riga $line: non trovo il comune \"$town\"" . ($province !== '' ? " ($province)" : '') . ': controlla nome e sigla della provincia.';
                            continue;
                        }
                    }
                    if ($units->siblingExists($tenantId, $parent === null ? null : (int) $parent['id'], $name)) {
                        $skipped++;
                        continue;
                    }
                    $units->create($tenantId, $parent, $name, $code !== '' ? $code : null, $municipalityId, false, $details);
                    $created++;
                }
                if ($problems !== []) throw new RuntimeException('righe non valide');
                return [$created, $skipped];
            });
        } catch (RuntimeException) {
            $shown = array_slice($problems, 0, 10);
            if (count($problems) > 10) $shown[] = 'e altre ' . (count($problems) - 10) . ' righe.';
            $this->render($user, 3, ['error' => 'Non ho caricato niente: correggi il file e riprova.', 'problems' => $shown], 422);
            return;
        }

        [$created, $skipped] = $result;
        Logger::info('Unità caricate da file', ['tenant_id' => $tenantId, 'by_user_id' => $user['id'], 'count' => $created]);
        Session::flash("Dal file ho aggiunto $created elementi." . ($skipped > 0 ? " $skipped c'erano già e li ho saltati." : ''));
        Flight::redirect('/configurazione/unita');
    }

    public function addField(): void
    {
        $context = $this->open('soci', true);
        if ($context === null) return;
        [$user] = $context;
        $tenantId = (int) $user['tenant_id'];

        $input = [
            'field_label' => $this->clean($_POST['field_label'] ?? ''),
            'field_type' => (string) ($_POST['field_type'] ?? ''),
            'field_options' => (string) ($_POST['field_options'] ?? ''),
            'field_required' => !empty($_POST['field_required']),
        ];
        $options = $this->lines($input['field_options']);
        $repository = new MemberSettingsRepository();
        $error = match (true) {
            count($repository->fields($tenantId)) >= MemberSettingsRepository::MAX_FIELDS => 'Puoi avere al massimo ' . MemberSettingsRepository::MAX_FIELDS . ' campi aggiuntivi.',
            $input['field_label'] === '' || mb_strlen($input['field_label']) > 80 => 'Scrivi il nome del campo (al massimo 80 caratteri).',
            !array_key_exists($input['field_type'], MemberSettingsRepository::FIELD_TYPES) => 'Scegli il tipo del campo.',
            $input['field_type'] === 'choice' && (count($options) < 2 || count($options) > 50) => 'Per un elenco di scelte scrivi da 2 a 50 voci, una per riga.',
            $input['field_type'] === 'choice' && max(array_map('mb_strlen', $options)) > 80 => 'Ogni voce dell\'elenco può avere al massimo 80 caratteri.',
            $repository->fieldExists($tenantId, $input['field_label']) => 'Esiste già un campo con questo nome.',
            default => '',
        };
        if ($error !== '') {
            $this->render($user, 4, ['fieldError' => $error, 'input' => $input], 422);
            return;
        }
        $repository->addField(
            $tenantId,
            $input['field_label'],
            $input['field_type'],
            $input['field_type'] === 'choice' ? implode("\n", $options) : null,
            $input['field_required']
        );
        Session::flash('Campo "' . $input['field_label'] . '" aggiunto.');
        Flight::redirect('/configurazione/soci');
    }

    public function deleteField(int $id): void
    {
        $context = $this->open('soci', true);
        if ($context === null) return;
        [$user] = $context;
        if (!(new MemberSettingsRepository())->deleteField((int) $user['tenant_id'], $id)) {
            Flight::notFound();
            return;
        }
        Session::flash('Campo eliminato.');
        Flight::redirect('/configurazione/soci');
    }

    // ---- Salvataggio dei singoli passi: restituiscono il messaggio di errore, vuoto se va tutto bene ----

    private function saveBrand(array $user): string
    {
        $tenantId = (int) $user['tenant_id'];
        $name = $this->clean($_POST['name'] ?? '');
        $color = strtoupper(trim((string) ($_POST['brand_color'] ?? '')));
        $template = (string) ($_POST['card_template'] ?? '');
        $logo = $_FILES['logo'] ?? null;
        $newLogo = is_array($logo) && (int) ($logo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        $error = match (true) {
            mb_strlen($name) < 2 || mb_strlen($name) > 150 => 'Scrivi il nome dell\'associazione (da 2 a 150 caratteri).',
            !preg_match('/^#[0-9A-F]{6}$/', $color) => 'Scegli un colore valido.',
            !array_key_exists($template, SettingsRepository::TEMPLATES) => 'Scegli uno dei 3 modelli di tessera.',
            default => '',
        };
        if ($error !== '') return $error;

        $settings = new SettingsRepository();
        $current = $settings->find($tenantId);
        if ($newLogo) {
            try {
                $path = LogoStore::store($tenantId, $logo);
            } catch (RuntimeException $exception) {
                return $exception->getMessage();
            }
            $settings->setLogo($tenantId, $path);
            LogoStore::remove($current['logo_path'] ?? null);
        } elseif (!empty($_POST['remove_logo']) && !empty($current['logo_path'])) {
            $settings->setLogo($tenantId, null);
            LogoStore::remove($current['logo_path']);
        }
        $settings->updateBrand($tenantId, $name, $color, $template);
        Logger::info('Marchio aggiornato', ['tenant_id' => $tenantId, 'by_user_id' => $user['id']]);
        return '';
    }

    private function saveLevels(array $user): string
    {
        $tenantId = (int) $user['tenant_id'];
        $preset = (string) ($_POST['preset'] ?? '');
        if (SettingsRepository::structureLocked($this->settings($user))) return self::LOCKED_MESSAGE;
        if (!array_key_exists($preset, LevelRepository::PRESETS)) return 'Scegli come è organizzata l\'associazione.';

        $levels = LevelRepository::PRESETS[$preset]['levels'];
        if ($levels === null) {
            $names = array_map([$this, 'clean'], (array) ($_POST['level_name'] ?? []));
            $plurals = array_map([$this, 'clean'], (array) ($_POST['level_plural'] ?? []));
            $levels = [];
            $ended = false;
            for ($i = 0; $i < LevelRepository::MAX_LEVELS; $i++) {
                $name = (string) ($names[$i] ?? '');
                if ($name === '') {
                    $ended = true;
                    continue;
                }
                if ($ended) return 'Compila i livelli in ordine, dal più alto, senza lasciare righe vuote in mezzo.';
                $plural = (string) ($plurals[$i] ?? '');
                if (mb_strlen($name) > 60 || mb_strlen($plural) > 60) return 'I nomi dei livelli possono avere al massimo 60 caratteri.';
                $levels[] = [$name, $plural !== '' ? $plural : $name];
            }
            if ($levels === []) return 'Scrivi almeno un livello, oppure scegli "Nessuna suddivisione".';
            $lower = array_map(static fn(array $level) => mb_strtolower($level[0]), $levels);
            if (count(array_unique($lower)) !== count($lower)) return 'Ogni livello deve avere un nome diverso.';
        }

        // R8: con dei soci inseriti il numero di livelli resta quello (i nomi si possono sempre cambiare).
        $currentCount = count((new LevelRepository())->forTenant($tenantId));
        if (count($levels) !== $currentCount && (new \Assovia\Members\MemberRepository())->countInTenant($tenantId) > 0) {
            return 'Ci sono già dei soci: il numero di livelli non si può più cambiare. Puoi solo cambiarne i nomi (scegli "Personalizzata").';
        }
        $deepest = (new UnitRepository())->maxDepth($tenantId);
        if ($deepest > count($levels)) {
            $current = (new LevelRepository())->forTenant($tenantId);
            return 'Con questa scelta sparirebbe il livello "' . ($current[$deepest - 1]['name'] ?? $deepest) . '", che non è vuoto. '
                . 'Elimina prima quello che c\'è dentro, dal passo "' . self::steps($current)[3]['title'] . '", oppure tieni un modello con più livelli.';
        }
        (new LevelRepository())->replace($tenantId, $levels);
        // Se lo staff aveva riaperto la modifica, dopo questo salvataggio si richiude.
        if (!empty($this->settings($user)['setup_completed_at'])) (new SettingsRepository())->setStructureUnlocked($tenantId, false);
        Logger::info('Livelli della struttura salvati', ['tenant_id' => $tenantId, 'by_user_id' => $user['id'], 'levels' => count($levels)]);
        return '';
    }

    private function saveMembers(array $user): string
    {
        $tenantId = (int) $user['tenant_id'];
        $categories = [];
        foreach ($this->lines((string) ($_POST['categories'] ?? '')) as $category) {
            $categories[mb_strtolower($category)] ??= $category;
        }
        $prefix = trim((string) ($_POST['number_prefix'] ?? ''));
        $next = trim((string) ($_POST['number_next'] ?? ''));

        $error = match (true) {
            $categories === [] => 'Scrivi almeno una categoria di soci.',
            count($categories) > 30 => 'Puoi avere al massimo 30 categorie.',
            max(array_map('mb_strlen', $categories)) > 80 => 'Ogni categoria può avere al massimo 80 caratteri.',
            !preg_match('/^[A-Za-z0-9\/\-\. ]{0,10}$/', $prefix) => 'Il prefisso della matricola può avere al massimo 10 caratteri tra lettere, numeri, - / e punto.',
            !ctype_digit($next) || (int) $next < 1 || (int) $next > 99999999 => 'Il numero di partenza della matricola deve essere un numero da 1 in su.',
            default => '',
        };
        if ($error !== '') return $error;
        $inUse = (new MemberSettingsRepository())->categoriesInUseOutside($tenantId, array_values($categories));
        if ($inUse !== []) return 'Non puoi togliere "' . implode('", "', $inUse) . '": ci sono soci in quella categoria. Spostali prima in un\'altra.';

        (new MemberSettingsRepository())->syncCategories($tenantId, array_values($categories));
        (new SettingsRepository())->setNumbering($tenantId, $prefix !== '' ? $prefix : null, (int) $next);
        return '';
    }

    private function saveApproval(array $user): string
    {
        $mode = (string) ($_POST['approval_mode'] ?? '');
        if (!array_key_exists($mode, SettingsRepository::APPROVAL_MODES)) return 'Scegli chi approva i nuovi soci.';
        (new SettingsRepository())->setApproval((int) $user['tenant_id'], $mode);
        return '';
    }

    private function saveModules(array $user): string
    {
        $chosen = array_values(array_intersect(array_keys(SettingsRepository::MODULES), (array) ($_POST['modules'] ?? [])));
        (new SettingsRepository())->setModules((int) $user['tenant_id'], $chosen);
        return '';
    }

    // ---- Supporto ----

    /**
     * Controlli comuni: amministratore collegato, passo esistente e già raggiunto, richiesta valida (POST).
     * @return array{0:array,1:int}|null
     */
    private function open(string $slug, bool $post = false): ?array
    {
        $user = Auth::requireAdmin(true);
        if ($user === null) return null;

        $step = self::stepNumber($slug);
        if ($step === null) {
            Flight::notFound();
            return null;
        }
        $settings = $this->settings($user);
        if (empty($settings['setup_completed_at']) && $step > (int) $settings['setup_step']) {
            Flight::redirect('/configurazione');
            return null;
        }
        if ($post && !Csrf::isValidRequest()) {
            Session::flash(self::INVALID_REQUEST, 'error');
            Flight::redirect('/configurazione/' . $slug);
            return null;
        }
        return [$user, $step];
    }

    private function advance(array $user, int $step): void
    {
        $tenantId = (int) $user['tenant_id'];
        $settings = new SettingsRepository();
        $completed = !empty($settings->find($tenantId)['setup_completed_at']);

        if ($completed) {
            Session::flash('Modifiche salvate.');
            Flight::redirect('/configurazione/' . self::STEPS[$step]['slug']);
            return;
        }
        if ($step < count(self::STEPS)) {
            $settings->reachStep($tenantId, $step + 1);
            Flight::redirect('/configurazione/' . self::STEPS[$step + 1]['slug']);
            return;
        }
        $settings->completeSetup($tenantId);
        Logger::info('Procedura guidata conclusa', ['tenant_id' => $tenantId, 'by_user_id' => $user['id']]);
        Session::flash(!empty($user['is_demo'])
            ? 'La demo è pronta. Da qui gestisci la tua associazione; le scelte fatte restano modificabili da Impostazioni.'
            : 'Configurazione completata. Le scelte fatte restano modificabili da Impostazioni.');
        Flight::redirect('/pannello');
    }

    public static function stepNumber(string $slug): ?int
    {
        foreach (self::STEPS as $number => $step) {
            if ($step['slug'] === $slug) return $number;
        }
        return null;
    }

    private function settings(array $user): array
    {
        return (new SettingsRepository())->find((int) $user['tenant_id']) ?? [];
    }

    private function render(array $user, int $step, array $extra = [], int $status = 200): void
    {
        $tenantId = (int) $user['tenant_id'];
        $settings = $this->settings($user);
        $levels = (new LevelRepository())->forTenant($tenantId);
        $members = new MemberSettingsRepository();
        $categories = $members->categories($tenantId);
        $completed = !empty($settings['setup_completed_at']);
        $unitRepository = new UnitRepository();
        $units = $unitRepository->tree($tenantId);

        // Marchio della pagina: quello salvato, così il colore si vede subito dopo il salvataggio.
        $brand = Brand::fromRow($settings);
        $input = $extra['input'] ?? [];
        $input = is_array($input) ? $input : [];

        $steps = self::steps($levels);
        View::render('setup/' . self::STEPS[$step]['slug'], $extra + [
            'title' => $steps[$step]['title'],
            'brand' => $brand,
            'user' => $user,
            'step' => $step,
            'steps' => $steps,
            'reached' => $completed ? count(self::STEPS) : max(1, (int) $settings['setup_step']),
            'completed' => $completed,
            'settings' => $settings,
            'levels' => $levels,
            'units' => $units,
            // Soci per sede, nell'albero: solo a configurazione finita (prima i soci non si inseriscono).
            'structureLocked' => SettingsRepository::structureLocked($settings),
            'supportEmail' => \Assovia\Core\Config::supportEmail(),
            'memberCounts' => $completed && $step === 3 ? (new \Assovia\Members\MemberRepository())->countByUnit($tenantId) : [],
            'categories' => $categories !== [] ? $categories : CategorySuggestions::defaults($levels),
            'categoriesSaved' => $categories !== [],
            'fields' => $members->fields($tenantId),
            'modules' => (new SettingsRepository())->modules($tenantId),
            'input' => $input,
            'error' => '',
            'fieldError' => '',
            'unitError' => '',
            'problems' => [],
            'flash' => Session::takeFlash(),
            'sample' => self::sampleMember($settings, $levels, $categories),
            'loginUrl' => \Assovia\Core\Config::absoluteUrl('/a/' . $settings['slug']),
        ], $status);
    }

    /** Socio d'esempio per l'anteprima della tessera. */
    public static function sampleMember(array $settings, array $levels, array $categories): array
    {
        $year = (int) gmdate('Y') + ((int) gmdate('n') >= 11 ? 1 : 0);
        return [
            'name' => 'Giulia Esposito',
            'number' => ($settings['member_number_prefix'] ?? '') . str_pad((string) max(42, (int) ($settings['member_number_next'] ?? 1)), 4, '0', STR_PAD_LEFT),
            'unit' => $levels !== [] ? $levels[0]['name'] . ' Roma' : 'Sede nazionale',
            'category' => 'Socio ' . mb_strtolower($categories[0] ?? CategorySuggestions::defaults($levels)[0]),
            'year' => $year,
        ];
    }

    private function findSibling(int $tenantId, ?int $parentId, string $name): ?array
    {
        foreach ((new UnitRepository())->tree($tenantId) as $unit) {
            if ((int) $unit['parent_id'] === (int) $parentId && $unit['name'] === $name) return $unit;
        }
        return null;
    }

    /** @return array<int,list<string>> numero di riga => celle. Salta l'intestazione se c'è. */
    private function readCsv(string $content): array
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) $content = substr($content, 3);
        // Excel in italiano salva spesso in Windows-1252: si converte in UTF-8.
        if (!mb_check_encoding($content, 'UTF-8')) $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $first = (string) ($lines[0] ?? '');
        $delimiter = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';

        $rows = [];
        foreach ($lines as $index => $line) {
            if (trim($line) === '') continue;
            $cells = str_getcsv($line, $delimiter, '"', '');
            if ($index === 0 && mb_strtolower(trim((string) $cells[0])) === 'nome') continue;
            $rows[$index + 1] = array_map(static fn($cell) => (string) $cell, $cells);
        }
        return $rows;
    }

    /** @return list<string> righe non vuote, senza spazi in più */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map([$this, 'clean'], preg_split('/\r\n|\r|\n/', $text) ?: []), 'strlen'));
    }

    private function clean(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }
}
