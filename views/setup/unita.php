<?php
/**
 * Passo 3: la struttura vera e propria, costruita come un albero.
 * Si parte dall'associazione: "+ Aggiungi sezione" in alto, e dentro ogni elemento "+ Aggiungi nucleo".
 * Le parole seguono i livelli scelti al passo 2; la parola tecnica "unità" non compare.
 */
/** @var array $levels */
/** @var array $units */
/** @var array $input */
/** @var array $user */
/** @var bool $completed */
/** @var string $unitError */
/** @var array<int,int> $memberCounts soci per sede (vuoto finché la configurazione non è finita) */
/** @var \Assovia\Tenant\Brand $brand */

use Assovia\Core\Csrf;
use Assovia\Structure\UnitDetails;

require __DIR__ . '/_head.php';

$levelCount = count($levels);
$byParent = [];
foreach ($units as $unit) $byParent[(int) $unit['parent_id']][] = $unit;
$hasSamples = in_array(1, array_map(static fn(array $unit) => (int) $unit['is_sample'], $units), true);
$openForm = (string) ($input['form'] ?? '');
$lower = static fn(int $depth): string => mb_strtolower($levels[$depth - 1]['name'] ?? '');

/** Campi del modulo di aggiunta o modifica. $key distingue i moduli nella pagina. */
$fields = static function (string $key, string $levelName, array $values) use ($unitError, $openForm, $input): void {
    $mine = $openForm === $key;
    // Dopo un errore il modulo riapre con quello che era stato scritto.
    $value = static fn(string $field) => e((string) ($mine ? ($input[$field] ?? '') : ($values[$field] ?? '')));
    $id = static fn(string $field) => e($field . '-' . $key);
    ?>
    <?php if ($mine && $unitError !== '') { ?><p class="alert" role="alert"><?= e($unitError) ?></p><?php } ?>
    <label for="<?= $id('unit_name') ?>">Nome <?= e($levelName) ?></label>
    <p class="hint">Solo il nome, es. "Roma": la parola "<?= e($levelName) ?>" la aggiungiamo noi.</p>
    <input id="<?= $id('unit_name') ?>" name="unit_name" type="text" maxlength="150" value="<?= $value('unit_name') ?>" required>
    <fieldset class="choices choices-inline place-choice">
      <legend>Com'è? <span class="optional">(facoltativo)</span></legend>
      <label class="choice">
        <input type="radio" name="place_type" value="physical"<?= $value('place_type') === UnitDetails::PHYSICAL ? ' checked' : '' ?>>
        <span><strong>Sede fisica</strong><small>C'è un posto dove andare</small></span>
      </label>
      <label class="choice">
        <input type="radio" name="place_type" value="virtual"<?= $value('place_type') === UnitDetails::VIRTUAL ? ' checked' : '' ?>>
        <span><strong>Virtuale</strong><small>Solo online o organizzativa</small></span>
      </label>
    </fieldset>
    <div data-show-when="place_type=physical">
      <label for="<?= $id('address') ?>">Indirizzo <span class="optional">(facoltativo)</span></label>
      <input id="<?= $id('address') ?>" name="address" type="text" maxlength="190" autocomplete="off" placeholder="Via, numero civico" value="<?= $value('address') ?>">
      <div class="node-fields">
        <div>
          <label for="<?= $id('postal_code') ?>">CAP <span class="optional">(facoltativo)</span></label>
          <input id="<?= $id('postal_code') ?>" name="postal_code" type="text" inputmode="numeric" maxlength="5" autocomplete="off" value="<?= $value('postal_code') ?>">
        </div>
        <div>
          <label for="<?= $id('opening_hours') ?>">Orari <span class="optional">(facoltativi)</span></label>
          <input id="<?= $id('opening_hours') ?>" name="opening_hours" type="text" maxlength="190" autocomplete="off" placeholder="Es. mar e gio 17-19" value="<?= $value('opening_hours') ?>">
        </div>
      </div>
    </div>
    <label for="<?= $id('municipality_label') ?>">Comune <span class="optional">(facoltativo)</span></label>
    <p class="hint">Scrivi le prime lettere e scegli dall'elenco: serve a sapere in che regione si trova.</p>
    <div class="geo-field" data-geo-search="<?= e(url('/geo/comuni')) ?>">
      <input id="<?= $id('municipality_label') ?>" name="municipality_label" type="text" maxlength="120" autocomplete="off" value="<?= $value('municipality_label') ?>" role="combobox" aria-expanded="false" aria-controls="<?= $id('results') ?>">
      <input type="hidden" name="municipality_id" value="<?= $value('municipality_id') ?>">
      <ul id="<?= $id('results') ?>" class="geo-results" role="listbox" hidden></ul>
    </div>
    <div class="node-fields">
      <div>
        <label for="<?= $id('phone') ?>">Telefono <span class="optional">(facoltativo)</span></label>
        <input id="<?= $id('phone') ?>" name="phone" type="tel" maxlength="40" autocomplete="off" value="<?= $value('phone') ?>">
      </div>
      <div>
        <label for="<?= $id('email') ?>">Email <span class="optional">(facoltativa)</span></label>
        <input id="<?= $id('email') ?>" name="email" type="email" maxlength="190" autocomplete="off" value="<?= $value('email') ?>">
      </div>
      <div>
        <label for="<?= $id('website') ?>">Sito web o pagina social <span class="optional">(facoltativo)</span></label>
        <input id="<?= $id('website') ?>" name="website" type="text" inputmode="url" maxlength="255" autocomplete="off" placeholder="www.esempio.it" value="<?= $value('website') ?>">
      </div>
      <div>
        <label for="<?= $id('unit_code') ?>">Codice <span class="optional">(facoltativo, se ne usate uno)</span></label>
        <input id="<?= $id('unit_code') ?>" name="unit_code" type="text" maxlength="30" autocomplete="off" value="<?= $value('unit_code') ?>">
      </div>
    </div>
    <?php
};

/** "+ Aggiungi ..." dentro $parent (null = direttamente nell'associazione). */
$addForm = static function (?array $parent) use ($fields, $lower, $openForm): void {
    $parentId = $parent === null ? 0 : (int) $parent['id'];
    $depth = $parent === null ? 1 : (int) $parent['depth'] + 1;
    $key = 'add-' . $parentId;
    ?>
    <details class="tree-add<?= $parent === null ? ' tree-add-root' : '' ?>"<?= $openForm === $key ? ' open' : '' ?>>
      <summary>+ Aggiungi <?= e($lower($depth)) ?><?= $parent !== null ? ' in ' . e($parent['name']) : '' ?></summary>
      <form class="form" method="post" action="<?= e(url('/configurazione/unita/aggiungi')) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="parent_id" value="<?= $parentId ?>">
        <?php $fields($key, $lower($depth), []); ?>
        <div class="form-actions"><button type="submit" class="btn btn-primary btn-auto">Aggiungi <?= e($lower($depth)) ?></button></div>
      </form>
    </details>
    <?php
};

/** Un ramo dell'albero: gli elementi dentro $parentId, ognuno con i suoi pulsanti e il suo ramo. */
$branch = static function (int $parentId) use (&$branch, $byParent, $levels, $levelCount, $lower, $fields, $addForm, $openForm, $memberCounts, $completed): void {
    $children = $byParent[$parentId] ?? [];
    if ($children === []) return;
    ?>
    <ul class="tree">
      <?php foreach ($children as $unit) {
          $id = (int) $unit['id'];
          $depth = (int) $unit['depth'];
          $label = trim(($levels[$depth - 1]['name'] ?? '') . ' ' . $unit['name']);
          $town = $unit['municipality_name'] ? $unit['municipality_name'] . ' (' . $unit['province_code'] . ')' : ''; ?>
        <li class="tree-node">
          <div class="node-row">
            <span class="node-level"><?= e($levels[$depth - 1]['name'] ?? '') ?></span>
            <strong><?= e($unit['name']) ?></strong>
            <?php if ($unit['code']) { ?><span class="muted"><?= e($unit['code']) ?></span><?php } ?>
            <?php if ((int) $unit['is_sample'] === 1) { ?><span class="tag tag-soft">Prova</span><?php } ?>
            <?php if ($unit['place_type'] === UnitDetails::VIRTUAL) { ?><span class="tag tag-soft">Virtuale</span><?php } ?>
            <span class="muted node-town"><?= e(UnitDetails::addressLine($unit)) ?></span>
          </div>
          <?php if ($unit['opening_hours'] || $unit['phone'] || $unit['email'] || $unit['website']) { ?>
          <div class="node-contacts">
            <?php if ($unit['opening_hours']) { ?><span><?= e($unit['opening_hours']) ?></span><?php } ?>
            <?php if ($unit['phone']) { ?><span><?= e($unit['phone']) ?></span><?php } ?>
            <?php if ($unit['email']) { ?><a href="mailto:<?= e($unit['email']) ?>"><?= e($unit['email']) ?></a><?php } ?>
            <?php if ($unit['website']) { ?><a href="<?= e($unit['website']) ?>" target="_blank" rel="noopener noreferrer"><?= e(UnitDetails::shortWebsite($unit['website'])) ?></a><?php } ?>
          </div>
          <?php } ?>
          <div class="node-tools">
            <?php if ($completed) {
                $memberCount = $memberCounts[$id] ?? 0; ?>
              <a href="<?= e(url('/soci?vista=tutti&sede=' . $id)) ?>"><?= $memberCount === 1 ? '1 socio' : $memberCount . ' soci' ?></a>
              <a href="<?= e(url('/soci/nuovo?sede=' . $id)) ?>">+ Aggiungi socio</a>
            <?php } ?>
            <details class="node-edit"<?= $openForm === 'edit-' . $id ? ' open' : '' ?>>
              <summary>Modifica</summary>
              <form class="form" method="post" action="<?= e(url('/configurazione/unita/' . $id . '/modifica')) ?>">
                <?= Csrf::field() ?>
                <?php $fields('edit-' . $id, $lower($depth), [
                    'unit_name' => $unit['name'], 'unit_code' => (string) $unit['code'],
                    'municipality_id' => $unit['municipality_id'] ? (string) $unit['municipality_id'] : '', 'municipality_label' => $town,
                ] + array_intersect_key($unit, array_flip(UnitDetails::FIELDS))); ?>
                <div class="form-actions"><button type="submit" class="btn btn-primary btn-auto">Salva</button></div>
              </form>
            </details>
            <?php if ((int) $unit['children'] === 0 && ($memberCounts[$id] ?? 0) === 0) { ?>
              <form method="post" action="<?= e(url('/configurazione/unita/' . $id . '/elimina')) ?>" data-confirm="Eliminare <?= e($label) ?>?">
                <?= Csrf::field() ?>
                <button type="submit" class="link-button">Elimina</button>
              </form>
            <?php } ?>
          </div>
          <?php $branch($id); ?>
          <?php if ($depth < $levelCount) $addForm($unit); ?>
        </li>
      <?php } ?>
    </ul>
    <?php
};
?>
<?php if ($levelCount === 0) { ?>
  <section class="card">
    <p>Hai scelto <strong>Nessuna suddivisione</strong>: tutti i soci stanno direttamente nell'associazione, quindi qui non c'è niente da inserire.</p>
    <p class="muted">Se cambi idea, torna al passo "Come è organizzata".</p>
  </section>
<?php } else { ?>

<section class="card tree-card">
  <p class="tree-legend">
    La tua struttura:
    <strong>Associazione</strong>
    <?php foreach ($levels as $level) { ?> → <strong><?= e($level['name']) ?></strong><?php } ?>
    <?php if (empty($structureLocked)) { ?><a href="<?= e(url('/configurazione/struttura')) ?>">cambia</a><?php } ?>
  </p>
  <div class="tree-root">
    <img src="<?= e($brand->logoUrl !== '' ? $brand->logoUrl : asset('img/mark.svg')) ?>" alt="" width="32" height="32">
    <strong><?= e($brand->name) ?></strong>
  </div>
  <?php if ($units === []) { ?>
    <p class="tree-empty">Ancora vuota. Inizia da qui sotto con "+ Aggiungi <?= e($lower(1)) ?>".</p>
  <?php } ?>
  <?php $branch(0); ?>
  <?php $addForm(null); ?>
</section>

<details class="card more-ways"<?= in_array($openForm, ['csv'], true) ? ' open' : '' ?>>
  <summary>Altri modi per inserire <?= e(\Assovia\Controllers\SetupController::levelsWords($levels)) ?>: da file Excel<?= !empty($user['is_demo']) ? ' o con dati di prova' : '' ?></summary>
  <div class="grid-2 setup-more">
    <section>
      <h3>Da file Excel o CSV</h3>
      <p class="hint">Scarica il modello, compilalo con una riga per ogni elemento e caricalo. Nella colonna "dentro a" scrivi dove si trova (es. Roma); lasciala vuota se è al primo livello (<?= e($levels[0]['name']) ?>). Obbligatorio è solo il nome: tipo ("fisica" o "virtuale"), indirizzo e recapiti si possono lasciare vuoti.</p>
      <p><a class="btn btn-quiet btn-small" href="<?= e(url('/configurazione/unita/modello.csv')) ?>">Scarica il modello</a></p>
      <form class="form" method="post" action="<?= e(url('/configurazione/unita/importa')) ?>" enctype="multipart/form-data" data-busy="Caricamento…">
        <?= Csrf::field() ?>
        <label for="file">File CSV</label>
        <input id="file" name="file" type="file" accept=".csv,text/csv" required>
        <div class="form-actions"><button type="submit" class="btn btn-quiet btn-auto">Carica il file</button></div>
      </form>
    </section>
    <?php if (!empty($user['is_demo'])) { ?>
    <section>
      <h3>Dati di prova</h3>
      <p class="hint">Per vedere subito come funziona: Roma, Napoli e Milano<?= $levelCount >= 2 ? ', con dentro qualche ' . e($lower(2)) : '' ?>. Li riconosci dall'etichetta "Prova".</p>
      <form method="post" action="<?= e(url('/configurazione/unita/prova')) ?>">
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn-quiet btn-auto"<?= $hasSamples ? ' disabled' : '' ?>><?= $hasSamples ? 'Dati di prova già inseriti' : 'Inserisci i dati di prova' ?></button>
      </form>
    </section>
    <?php } ?>
  </div>
</details>
<?php } ?>

<?php if (!$completed) { ?>
<form class="setup-form" method="post" action="<?= e(url('/configurazione/unita')) ?>">
  <?= Csrf::field() ?>
  <?php if ($levelCount > 0) { ?><p class="hint">Puoi andare avanti anche senza inserire niente: si aggiunge tutto anche dopo.</p><?php } ?>
  <?php $nextLabel = 'Continua'; require __DIR__ . '/_actions.php'; ?>
</form>
<?php } ?>
